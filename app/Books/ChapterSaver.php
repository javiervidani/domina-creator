<?php

namespace App\Books;

use App\Content\VersionRecorder;
use App\Models\BookChapter;
use App\Models\BookDraft;
use App\Models\Content;
use Illuminate\Support\Facades\DB;

// "Save as chapter": the draft becomes a Content (kind article, status draft) and takes the last place in the book.
// The source post is never touched. The text is saved exactly as the creator sees it, gaps included.
class ChapterSaver
{
    public function save(BookDraft $draft, string $title, string $body, VersionRecorder $versions, array $drewOn = []): BookChapter
    {
        return DB::transaction(function () use ($draft, $title, $body, $versions, $drewOn) {
            $source = Content::withTrashed()->find($draft->source_content_id);
            $content = Content::create(['title' => mb_substr(trim($title) ?: ($source?->title ?? 'Chapter'), 0, 255), 'master_text' => $body, 'status' => 'draft', 'kind' => 'article']);
            $versions->record($content, $body, 'Created from '.($draft->source_ids ? SourceSet::label(SourceSet::ids($draft->source_ids)) : ($source?->platformId() ?? 'a post')).' with AI'.($drewOn ? '; also drew on '.implode(', ', array_map(fn ($i) => 'CNT-'.$i, $drewOn)) : ''));

            $chapter = BookChapter::create(['book_id' => $draft->book_id, 'content_id' => $content->id, 'source_content_id' => $draft->source_content_id, 'source_ids' => $draft->source_ids,
                'position' => (int) BookChapter::where('book_id', $draft->book_id)->max('position') + 1]);
            $draft->update(['saved_content_id' => $content->id]);

            return $chapter;
        });
    }
}
