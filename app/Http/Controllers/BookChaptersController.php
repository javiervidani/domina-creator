<?php

namespace App\Http\Controllers;

use App\Books\ChapterSaver;
use App\Content\VersionRecorder;
use App\Jobs\DigestChapterJob;
use App\Models\AiKey;
use App\Models\BookChapter;
use App\Models\BookDraft;
use Illuminate\Http\Request;

// Chapters of the book: save a draft as one, reorder, take one out. Taking one out never deletes the text (it stays in the Library).
class BookChaptersController extends Controller
{
    public function save(Request $request, BookDraft $draft, ChapterSaver $saver, VersionRecorder $versions)
    {
        abort_unless($draft->status === 'ready' && ! $draft->saved_content_id, 404);
        $data = $request->validate(['title' => ['nullable', 'string', 'max:255'], 'body' => ['nullable', 'string', 'max:60000']]);

        $chapter = $saver->save($draft, (string) ($data['title'] ?? ''), (string) ($data['body'] ?? $draft->body), $versions);
        if (AiKey::usable()) { // the book remembers the new chapter, in the background
            DigestChapterJob::dispatch($request->attributes->get('creator_id'), $chapter->id)->afterResponse();
        }

        return response()->json(['saved' => true]);
    }

    public function move(Request $request, BookChapter $chapter)
    {
        $direction = $request->input('direction') === 'up' ? -1 : 1;
        $all = BookChapter::where('book_id', $chapter->book_id)->orderBy('position')->orderBy('id')->get()->values();
        $i = $all->search(fn ($c) => $c->id === $chapter->id);
        $j = $i + $direction;
        if ($j >= 0 && $j < $all->count()) {
            $order = $all->all();
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
            foreach ($order as $position => $c) {
                $c->update(['position' => $position + 1]);
            }
        }

        return response()->json(['moved' => true]);
    }

    public function destroy(BookChapter $chapter)
    {
        $chapter->delete();

        return response()->json(['removed' => true]);
    }
}
