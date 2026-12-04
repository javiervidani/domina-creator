<?php

namespace App\Http\Controllers;

use App\Jobs\DigestChapterJob;
use App\Models\AiKey;
use App\Models\BookChapter;
use App\Models\BookMemory;
use App\Models\Content;
use Illuminate\Http\Request;

// The Book map: what the book remembers about each chapter. The creator can read it, correct it, add a note, or have it made again.
class BookMemoryController extends Controller
{
    public function index()
    {
        $book = BooksController::book();
        $chapters = BookChapter::where('book_id', $book->id)->orderBy('position')->get();
        $contents = Content::whereIn('id', $chapters->pluck('content_id'))->get()->keyBy('id');
        $memory = BookMemory::where('book_id', $book->id)->get()->keyBy('chapter_id');

        return response()->json(['key' => AiKey::usable() !== null, 'chapters' => $chapters->filter(fn ($c) => $contents->has($c->content_id))->values()->map(function ($c, $i) use ($contents, $memory) {
            $m = $memory[$c->id] ?? null;
            $text = $contents[$c->content_id]->master_text;

            return ['id' => $c->id, 'n' => $i + 1, 'title' => $contents[$c->content_id]->title, 'status' => $m?->status ?? 'none', 'error' => $m?->error,
                'stale' => $m && $m->status === 'ready' && $m->text_hash !== sha1($text)] + ($m ? $m->notes() : []);
        })]);
    }

    public function update(Request $request, BookChapter $chapter)
    {
        $d = $request->validate(['summary' => ['required', 'string', 'max:1200'], 'concepts' => ['array', 'max:12'], 'concepts.*.term' => ['required', 'string', 'max:80'], 'concepts.*.note' => ['nullable', 'string', 'max:200'],
            'threads' => ['array', 'max:6'], 'threads.*' => ['string', 'max:200'], 'comments' => ['array', 'max:10'], 'comments.*' => ['string', 'max:300']]);
        $m = BookMemory::where('chapter_id', $chapter->id)->where('status', 'ready')->firstOrFail();
        $m->update(['summary' => $d['summary'], 'emb_summary' => null, // the saved numbers no longer match the words
            'meta' => ['concepts' => collect($d['concepts'] ?? [])->map(fn ($c) => ['term' => $c['term'], 'note' => (string) ($c['note'] ?? '')])->values()->all(), 'threads' => array_values($d['threads'] ?? []),
                'comments' => array_values($d['comments'] ?? [])] + (array) $m->meta]);

        return response()->json(['saved' => true]);
    }

    public function refresh(Request $request, BookChapter $chapter)
    {
        return $this->queue($request, $chapter) ? response()->json(['queued' => 1]) : response()->json(['error' => 'Add an AI key first: Settings, AI keys.'], 422);
    }

    // Every chapter that has no notes yet (chapters saved before the book had a memory).
    public function all(Request $request)
    {
        $done = BookMemory::where('status', 'ready')->pluck('chapter_id');
        $todo = BookChapter::where('book_id', BooksController::book()->id)->whereNotIn('id', $done)->get();
        $n = AiKey::usable() ? $todo->filter(fn ($c) => $this->queue($request, $c))->count() : 0;

        return $n ? response()->json(['queued' => $n]) : response()->json(['error' => 'Nothing to do, or no AI key is set.'], 422);
    }

    private function queue(Request $request, BookChapter $chapter): bool
    {
        if (! AiKey::usable()) {
            return false;
        }
        BookMemory::updateOrCreate(['chapter_id' => $chapter->id], ['book_id' => $chapter->book_id, 'status' => 'pending', 'error' => null]);
        DigestChapterJob::dispatch($request->attributes->get('creator_id'), $chapter->id)->afterResponse();

        return true;
    }
}
