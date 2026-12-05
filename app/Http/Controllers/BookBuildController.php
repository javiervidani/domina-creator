<?php

namespace App\Http\Controllers;

use App\Books\Outline\Builder;
use App\Jobs\BuildOutlineJob;
use App\Models\AiKey;
use App\Models\BookOutline;
use App\Models\Setting;
use Illuminate\Http\Request;

// Make the approved outline into chapters: start (for a number of chapters), stop, a push from the open page, and try a failed chapter again.
class BookBuildController extends Controller
{
    public function start(Request $request)
    {
        $max = (int) config('books.outline_max_chapters');
        $count = (int) $request->validate(['count' => ['required', 'integer', 'min:1', 'max:'.$max]])['count'];
        if (Builder::state()['status'] === 'building') {
            return response()->json(['error' => 'The book is already being made.'], 422);
        }
        if ((json_decode((string) Setting::text('outline_state'), true)['status'] ?? '') !== 'approved') {
            return response()->json(['error' => 'Approve the outline first.'], 422);
        }
        if (! AiKey::usable()) {
            return response()->json(['error' => 'Add an AI key first: Settings, AI keys.'], 422);
        }
        app(Builder::class)->start($count);
        $this->push($request);

        return response()->json(['started' => $count]);
    }

    public function stop()
    {
        app(Builder::class)->stop();

        return response()->json(['stopped' => true]);
    }

    // The open page calls this every few seconds while the book is being made.
    public function advance(Request $request)
    {
        $this->push($request);

        return response()->json(Builder::state());
    }

    public function retry(BookOutline $row)
    {
        abort_unless(in_array($row->status, ['failed', 'needs_you'], true) && ! $row->chapter_id, 404);
        $row->update(['status' => 'planned', 'error' => null]);

        return response()->json(['retry' => true]);
    }

    private function push(Request $request): void
    {
        if (Builder::state()['status'] === 'building') {
            BuildOutlineJob::dispatch($request->attributes->get('creator_id'))->afterResponse();
        }
    }
}
