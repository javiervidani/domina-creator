<?php

namespace App\Http\Controllers;

use App\Ai\StyleContext;
use App\Books\Flows;
use App\Books\FlowRunner;
use App\Books\SourceProfile;
use App\Books\SourceSet;
use App\Jobs\AdvanceRunJob;
use App\Models\AiKey;
use App\Models\BookDraft;
use App\Models\BookRun;
use App\Models\BookRunStep;
use App\Models\Content;
use App\Models\Setting;
use Illuminate\Http\Request;

// Start a run and control it: continue, redo, skip the plan, stop, edit the plan. The work itself happens in the background
// (AdvanceRunJob right after the response, flows:advance every minute), so none of these waits for the AI.
class BookRunsController extends Controller
{
    public function start(Request $request, FlowRunner $runner)
    {
        $data = $request->validate(['source_ids' => ['required', 'array', 'min:1', 'max:'.config('books.max_sources')], 'source_ids.*' => ['integer'], 'text' => ['required', 'string', 'max:800'], 'mode' => ['required', 'in:step,auto'],
            'times' => ['required', 'integer', 'in:'.implode(',', config('books.lengths'))], 'style' => ['nullable', 'boolean'], 'strip_social' => ['nullable', 'boolean'], 'pauses' => ['nullable', 'array']]);

        $ids = SourceSet::ids($data['source_ids']);
        if (SourceSet::contents($ids)->count() !== count($ids)) {
            return response()->json(['error' => 'Pick the posts again: one of them is gone.'], 422);
        }
        if (! AiKey::usable()) {
            return response()->json(['error' => 'Add an AI key first: Settings, AI keys.'], 422);
        }
        if (! Flows::for(SourceProfile::of(SourceSet::text($ids, false)))['ready']) {
            return response()->json(['error' => 'Together these are too long ('.number_format(SourceProfile::countWords(SourceSet::text($ids, false))).' words; the limit is '.number_format((int) config('books.max_source_words')).'). Pick fewer or shorter posts. A lecture or podcast needs another flow, which is not built yet.'], 422);
        }
        if (BookRun::where('source_ids', SourceSet::key($ids))->whereIn('status', ['running', 'waiting'])->exists()) {
            return response()->json(['error' => 'A run for these posts is still going. Stop it or let it finish first.'], 422);
        }
        $used = BookDraft::where('created_at', '>=', now()->startOfDay())->count() + BookRunStep::where('key', 'plan')->where('created_at', '>=', now()->startOfDay())->count();
        if ($used >= (int) config('books.daily_drafts')) {
            return response()->json(['error' => 'Daily limit of '.config('books.daily_drafts').' AI calls reached. It protects your key from running up costs.'], 429);
        }

        Setting::putText('books_run_mode', $data['mode']); // remembered for next time
        Setting::putText('books_strip_social', $request->boolean('strip_social') ? '1' : '0');
        $run = $runner->start(BooksController::book(), $ids, ['mode' => $data['mode'], 'prompt' => $data['text'], 'times' => $data['times'],
            'use_style' => $request->boolean('style') && StyleContext::available(), 'strip_social' => $request->boolean('strip_social'),
            'pauses' => array_values(array_intersect((array) ($data['pauses'] ?? []), array_keys(Flows::STEPS)))]);
        $this->go($request, $run);

        return response()->json(['run' => $run->id]);
    }

    // The open page calls this every few seconds while a run is going: it gives the background a push at once.
    public function advance(Request $request, BookRun $run)
    {
        $this->go($request, $run);

        return response()->json(['status' => $run->status]);
    }

    public function proceed(Request $request, BookRun $run, FlowRunner $runner)
    {
        $runner->proceed($run);

        return $this->done($request, $run);
    }

    public function redo(Request $request, BookRun $run, FlowRunner $runner)
    {
        $runner->redo($run);

        return $this->done($request, $run);
    }

    public function skip(Request $request, BookRun $run, FlowRunner $runner)
    {
        $runner->skip($run);

        return $this->done($request, $run);
    }

    public function stop(Request $request, BookRun $run, FlowRunner $runner)
    {
        $runner->stop($run);

        return response()->json(['status' => $run->refresh()->status]);
    }

    // The creator may rewrite the plan while the run waits, before the draft uses it.
    public function plan(Request $request, BookRun $run)
    {
        $text = (string) $request->validate(['text' => ['required', 'string', 'max:4000']])['text'];
        $step = BookRunStep::where('run_id', $run->id)->where('key', 'plan')->where('status', 'done')->first();
        abort_unless($step && BookRunStep::where('run_id', $run->id)->where('key', 'draft')->where('status', 'pending')->exists(), 404);
        $step->update(['output' => $text]);

        return response()->json(['saved' => true]);
    }

    // The "Earlier in the book" notes can be edited while the run waits, before the plan or the draft uses them.
    public function context(Request $request, BookRun $run)
    {
        $text = (string) $request->validate(['text' => ['present', 'nullable', 'string', 'max:6000']])['text'];
        $step = BookRunStep::where('run_id', $run->id)->where('key', 'context')->where('status', 'done')->first();
        abort_unless($step && BookRunStep::where('run_id', $run->id)->whereIn('key', ['plan', 'draft'])->where('status', 'pending')->exists(), 404);
        $step->update(['output' => $text]);

        return response()->json(['saved' => true]);
    }

    private function done(Request $request, BookRun $run)
    {
        $this->go($request, $run->refresh());

        return response()->json(['status' => $run->status]);
    }

    private function go(Request $request, BookRun $run): void
    {
        if ($run->status === 'running') {
            AdvanceRunJob::dispatch($request->attributes->get('creator_id'), $run->id)->afterResponse();
        }
    }
}
