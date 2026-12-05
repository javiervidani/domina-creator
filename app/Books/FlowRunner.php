<?php

namespace App\Books;

use App\Books\Memory\Context;
use App\Models\Book;
use App\Models\BookDraft;
use App\Models\BookRun;
use App\Models\BookRunStep;
use App\Models\Content;
use RuntimeException;

// Moves a run forward one step at a time and decides after each step whether to go on or wait for the creator.
// It can be driven by the open page, by a queued job or by the scheduler (flows:advance): the lock lets only one of them
// work on a run at a time, so a run keeps going in the background with the page closed.
class FlowRunner
{
    public const LOCK_MINUTES = 5;
    public const MAX_ATTEMPTS = 2;

    /** @param array{mode: string, pauses: array<string>, prompt: string, times: int, use_style: bool, strip_social?: bool} $o */
    public function start(Book $book, array $ids, array $o): BookRun
    {
        $key = SourceSet::key($ids);
        $revise = BookDraft::where('book_id', $book->id)->where('source_ids', $key)->where('status', 'ready')->exists();
        $run = BookRun::create(['book_id' => $book->id, 'source_content_id' => $ids[0], 'source_ids' => $key, 'mode' => $o['mode'], 'pauses' => implode(',', $o['pauses']),
            'prompt' => $o['prompt'], 'times' => $o['times'], 'use_style' => $o['use_style'], 'strip_social' => $o['strip_social'] ?? true]);
        foreach (Flows::stepKeys(SourceProfile::of(SourceSet::text($ids, false)), $revise, Context::available($book->id), (bool) ($o['archive'] ?? false)) as $i => $stepKey) {
            BookRunStep::create(['run_id' => $run->id, 'position' => $i + 1, 'key' => $stepKey]);
        }

        return $run->refresh(); // so the status the database defaulted to (running) is on the model
    }

    /** Runs steps until the run waits, finishes, stops or fails. */
    public function advanceAll(BookRun $run, int $max = 6): void
    {
        for ($i = 0; $i < $max && $this->advance($run); $i++);
    }

    /** @return bool true when a step was run and the run is still going */
    public function advance(BookRun $run): bool
    {
        if (! BookRun::where('id', $run->id)->where(fn ($q) => $q->whereNull('locked_until')->orWhere('locked_until', '<', now()))
            ->update(['locked_until' => now()->addMinutes(self::LOCK_MINUTES)])) {
            return false; // another runner has it
        }
        try {
            $run->refresh();
            if ($run->status !== 'running') {
                return false;
            }
            $this->recover($run);
            if ($run->refresh()->status !== 'running') {
                return false;
            }
            $step = BookRunStep::where('run_id', $run->id)->where('status', 'pending')->orderBy('position')->first();
            if (! $step) {
                $run->update(['status' => 'done']);

                return false;
            }

            $step->update(['status' => 'running', 'attempts' => $step->attempts + 1]);
            try {
                $source = Content::find($run->source_content_id) ?? throw new RuntimeException('The post is gone.');
                Flows::handler($step->key)->run($run, $step, $source);
                $step->update(['status' => 'done', 'error' => null]);
            } catch (RuntimeException $e) {
                $message = mb_substr($e->getMessage(), 0, 300);
                $step->update(['status' => 'failed', 'error' => $message]);
                $run->update(['status' => 'failed', 'error' => $message]);

                return false;
            }

            return $this->after($run, $step);
        } finally {
            BookRun::where('id', $run->id)->update(['locked_until' => null]);
        }
    }

    public function proceed(BookRun $run): void
    {
        if ($run->status === 'waiting') {
            $run->update(['status' => BookRunStep::where('run_id', $run->id)->where('status', 'pending')->exists() ? 'running' : 'done']);
        }
    }

    /** Runs the most recent finished (or failed) step again. A draft that was not saved is replaced. */
    public function redo(BookRun $run): void
    {
        $step = BookRunStep::where('run_id', $run->id)->whereIn('status', ['done', 'failed', 'skipped'])->orderByDesc('position')->first();
        if (! $step || $run->status === 'stopped') {
            return;
        }
        if ($step->key === 'draft') {
            BookDraft::where('run_id', $run->id)->whereNull('saved_content_id')->delete();
        }
        $step->update(['status' => 'pending', 'attempts' => 0, 'output' => null, 'error' => null]);
        $run->update(['status' => 'running', 'error' => null]);
    }

    public function skip(BookRun $run): void
    {
        $step = BookRunStep::where('run_id', $run->id)->where('status', 'pending')->orderBy('position')->first();
        if ($step && Flows::STEPS[$step->key]['skippable'] && in_array($run->status, ['waiting', 'running'], true)) {
            $step->update(['status' => 'skipped']);
            $run->update(['status' => 'running']);
        }
    }

    public function stop(BookRun $run): void
    {
        if (in_array($run->status, ['running', 'waiting'], true)) {
            $run->update(['status' => 'stopped']);
        }
    }

    private function after(BookRun $run, BookRunStep $step): bool
    {
        $run->refresh();
        if ($run->status !== 'running') {
            return false; // stopped while the step was working
        }
        if (! BookRunStep::where('run_id', $run->id)->where('status', 'pending')->exists()) {
            $run->update(['status' => 'done']);

            return false;
        }
        if ($run->mode === 'step' || in_array($step->key, array_filter(explode(',', (string) $run->pauses)), true)) {
            $run->update(['status' => 'waiting']);

            return false;
        }

        return true;
    }

    // A step still marked running while we hold the lock means an earlier request died in the middle of it: try again once.
    private function recover(BookRun $run): void
    {
        foreach (BookRunStep::where('run_id', $run->id)->where('status', 'running')->get() as $step) {
            if ($step->attempts >= self::MAX_ATTEMPTS) {
                $step->update(['status' => 'failed', 'error' => 'The step was interrupted twice.']);
                $run->update(['status' => 'failed', 'error' => 'The step was interrupted twice.']);
            } else {
                $step->update(['status' => 'pending']);
            }
        }
    }
}
