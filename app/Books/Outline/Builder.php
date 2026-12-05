<?php

namespace App\Books\Outline;

use App\Ai\StyleContext;
use App\Books\ChapterSaver;
use App\Books\FlowRunner;
use App\Books\Memory\Digester;
use App\Books\Retriever;
use App\Books\SourceProfile;
use App\Books\SourceSet;
use App\Content\VersionRecorder;
use App\Models\AiKey;
use App\Models\Book;
use App\Models\BookChapter;
use App\Models\BookDraft;
use App\Models\BookOutline;
use App\Models\BookRun;
use App\Models\BookRunStep;
use App\Models\Setting;
use Throwable;

// Makes the approved outline into chapters, one after another. Each chapter is an ordinary auto run (Context, Plan, Draft, Check);
// the finished draft is saved as a chapter and the book makes its notes before the next one starts, so the next chapter knows the earlier ones.
// The creator says how many to make, so the cost is capped; Stop ends it at once. Every tick moves one chapter one move forward and is safe to repeat.
class Builder
{
    public const KEY = 'outline_build';

    // What each treatment asks of the AI. Words, not code, so changing them needs no logic change.
    public const TREATMENT = [
        'keep' => 'Keep this close to the creator\'s own words. Edit lightly: smooth the flow and remove what only belongs to a social post. Add no new material.',
        'restructure' => 'Keep the creator\'s ideas and wording where you can, but put them in a clear order and structure for a book chapter.',
        'develop' => 'Build the chapter up from the source: explain the ideas, link them, and leave gaps where only the creator\'s own story will do. Add no facts that are not in the source.',
    ];

    public static function state(): array
    {
        return (json_decode((string) Setting::text(self::KEY), true) ?: []) + ['status' => 'idle', 'left' => 0, 'error' => null];
    }

    public static function put(string $status, int $left = 0, ?string $error = null): void
    {
        Setting::putText(self::KEY, json_encode(['status' => $status, 'left' => $left, 'error' => $error]));
    }

    public function start(int $count): void
    {
        self::put('building', $count);
    }

    public function stop(): void
    {
        $row = BookOutline::where('status', 'running')->first();
        if ($row && ($run = $this->run($row))) {
            app(FlowRunner::class)->stop($run);
        }
        $row?->update(['status' => 'planned', 'error' => null]); // the half-made draft stays in the chat, nothing is saved
        self::put('stopped');
    }

    /** One move forward. @return bool true when it did something */
    public function tick(): bool
    {
        $s = self::state();
        if ($s['status'] !== 'building') {
            return false;
        }
        $book = Book::first();
        if ($row = BookOutline::where('book_id', $book->id)->where('status', 'running')->first()) {
            return $this->follow($row, $s);
        }
        $next = BookOutline::where('book_id', $book->id)->where('status', 'planned')->orderBy('position')->first();
        if ($s['left'] < 1 || ! $next) {
            self::put('finished');

            return false;
        }
        if (! AiKey::usable() || $this->dailyLimitReached()) {
            self::put('stopped', $s['left'], AiKey::usable() ? 'Daily limit of '.config('books.daily_drafts').' AI calls reached. It protects your key from running up costs.' : 'Add an AI key first: Settings, AI keys.');

            return false;
        }

        return $this->begin($book, $next, $s['left']);
    }

    private function begin(Book $book, BookOutline $row, int $left): bool
    {
        if (! BookOutline::whereKey($row->id)->where('status', 'planned')->update(['status' => 'running', 'error' => null])) {
            return false; // another tick took it
        }
        $ids = array_slice($row->postIds(), 0, SourceSet::MAX);
        $words = SourceProfile::countWords(SourceSet::text($ids, false));
        $problem = ! SourceSet::contents($ids)->count() ? 'No posts in this chapter yet. Add a post to it in the outline, then try again.'
            : ($words > (int) config('books.max_source_words') ? 'Its posts are too long together ('.number_format($words).' words; the limit is '.number_format((int) config('books.max_source_words')).'). Move some to another chapter.' : null);
        if ($problem) {
            $row->update(['status' => 'needs_you', 'error' => $problem]);

            return true; // it does not use up one of the chapters asked for
        }
        $prompt = mb_substr('Chapter title: '.$row->title.'. '.trim((string) $row->brief)."\n".(self::TREATMENT[$row->treatment] ?? self::TREATMENT['develop']), 0, 800);
        app(FlowRunner::class)->start($book, $ids, ['mode' => 'auto', 'pauses' => [], 'prompt' => $prompt, 'times' => $row->treatment === 'keep' ? 2 : 3,
            'archive' => true, 'use_style' => StyleContext::available(), 'strip_social' => Setting::text('books_strip_social') !== '0']);
        self::put('building', $left - 1);

        return true;
    }

    private function follow(BookOutline $row, array $s): bool
    {
        $run = $this->run($row);
        if (! $run) {
            $row->update(['status' => 'failed', 'error' => 'The run is gone.']);
        } elseif ($run->status === 'running') {
            app(FlowRunner::class)->advanceAll($run);
            $run->refresh();
        }
        if ($run && $run->status === 'done') {
            $this->finish($row, $run);
        } elseif ($run && in_array($run->status, ['failed', 'stopped'], true)) {
            $row->update(['status' => 'failed', 'error' => $run->error ?: 'The run was stopped.']);
            self::put('stopped', $s['left'], 'Stopped: chapter "'.$row->title.'" failed. '.$run->error);
        } elseif ($run && $run->status === 'waiting') {
            app(FlowRunner::class)->proceed($run);
        }

        return true;
    }

    private function finish(BookOutline $row, BookRun $run): void
    {
        if (! BookOutline::whereKey($row->id)->where('status', 'running')->update(['status' => 'saving'])) {
            return;
        }
        $draft = BookDraft::where('run_id', $run->id)->where('status', 'ready')->latest('id')->first();
        if (! $draft) {
            $row->update(['status' => 'failed', 'error' => 'No draft was made.']);

            return;
        }
        try {
            $chapter = app(ChapterSaver::class)->save($draft, $row->title, (string) $draft->body, app(VersionRecorder::class), Retriever::forRun($run)['ids']);
        } catch (Throwable $e) {
            report($e);
            $row->update(['status' => 'failed', 'error' => 'The chapter could not be saved.']);

            return;
        }
        $notes = $this->notes($run);
        $row->update(['status' => $notes ? 'needs_you' : 'done', 'chapter_id' => $chapter->id, 'error' => $notes ?: null]);
        app(Digester::class)->run(BookChapter::find($chapter->id)); // the next chapter reads these notes
    }

    // What the Check step found that the creator should look at, in one line; empty when the chapter is clean.
    private function notes(BookRun $run): string
    {
        $c = json_decode((string) BookRunStep::where('run_id', $run->id)->where('key', 'check')->value('output'), true) ?: [];
        $out = array_filter([($c['gaps'] ?? 0) ? $c['gaps'].' gap(s) for your own story' : null, ! empty($c['overlap']) ? 'repeats phrases of an earlier chapter' : null,
            ! empty($c['social']) ? 'post leftovers (hashtags, calls to action)' : null, ! empty($c['foreign']) ? 'foreign words in the text' : null]);

        return implode(', ', $out);
    }

    private function run(BookOutline $row): ?BookRun
    {
        $key = SourceSet::key(array_slice($row->postIds(), 0, SourceSet::MAX));

        return BookRun::where('book_id', $row->book_id)->where('source_ids', $key)->where('created_at', '>=', $row->updated_at)->latest('id')->first();
    }

    private function dailyLimitReached(): bool
    {
        $today = now()->startOfDay();

        return BookDraft::where('created_at', '>=', $today)->count() + BookRunStep::where('key', 'plan')->where('created_at', '>=', $today)->count() >= (int) config('books.daily_drafts');
    }
}
