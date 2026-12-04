<?php

namespace App\Http\Controllers;

use App\Books\Refiner;
use App\Jobs\RefineJob;
use App\Models\BookDraft;
use App\Models\BookRefinement;
use App\Models\BookRunStep;
use Illuminate\Http\Request;
use RuntimeException;

// Refine a draft before it becomes a chapter: ask for a change, apply or discard it, undo the last one, edit the text by hand.
class BookRefineController extends Controller
{
    public function request(Request $request, BookDraft $draft, Refiner $refiner)
    {
        $data = $request->validate(['action' => ['required', 'in:'.implode(',', array_keys(Refiner::ACTIONS))], 'paragraph' => ['nullable', 'integer', 'min:0'], 'instruction' => ['nullable', 'string', 'max:300']]);
        $used = BookDraft::where('created_at', '>=', now()->startOfDay())->count() + BookRunStep::where('key', 'plan')->where('created_at', '>=', now()->startOfDay())->count()
            + BookRefinement::where('created_at', '>=', now()->startOfDay())->count();
        if (Refiner::ACTIONS[$data['action']][1] && $used >= (int) config('books.daily_drafts')) {
            return response()->json(['error' => 'Daily limit of '.config('books.daily_drafts').' AI calls reached. It protects your key from running up costs.'], 429);
        }
        try {
            $r = $refiner->request($draft, $data['action'], isset($data['paragraph']) ? (int) $data['paragraph'] : null, $data['instruction'] ?? null);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
        if ($r->status === 'pending') {
            RefineJob::dispatch($request->attributes->get('creator_id'), $r->id)->afterResponse();
        }

        return response()->json(['refinement' => $r->id]);
    }

    public function apply(BookRefinement $refinement, Refiner $refiner)
    {
        $refiner->apply($refinement);

        return response()->json(['applied' => true]);
    }

    public function discard(BookRefinement $refinement, Refiner $refiner)
    {
        $refiner->discard($refinement);

        return response()->json(['discarded' => true]);
    }

    public function undo(BookDraft $draft, Refiner $refiner)
    {
        $refiner->undo($draft);

        return response()->json(['undone' => true]);
    }

    // "Done editing": the creator's own edits are kept on the draft, so the AI works on their version.
    public function body(Request $request, BookDraft $draft)
    {
        abort_unless($draft->status === 'ready' && ! $draft->saved_content_id, 404);
        $draft->update(['body' => (string) $request->validate(['body' => ['required', 'string', 'max:60000']])['body']]);

        return response()->json(['saved' => true]);
    }
}
