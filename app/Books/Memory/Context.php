<?php

namespace App\Books\Memory;

use App\Books\PostIndex;
use App\Books\Vectors;
use App\Models\BookDraft;
use App\Models\BookMemory;
use App\Models\BookRun;
use App\Models\BookRunStep;
use Illuminate\Support\Collection;

// "Earlier in the book": a short note for the Plan and Draft prompts, so a new chapter fits the ones before it. Built from the memory
// rows with no AI call: the spine (every chapter in a line), the ideas of the most related chapters, what earlier chapters left open,
// and how the last chapter ended. It goes in the user message, after the cached part of the prompt.
class Context
{
    private const RELATED = 3;
    private const ITEMS = 8;

    public static function available(int $bookId): bool
    {
        return BookMemory::where('book_id', $bookId)->where('status', 'ready')->exists();
    }

    /** @param array<int> $sourceIds the posts the new chapter is made from */
    public function block(int $bookId, array $sourceIds): string
    {
        $rows = $this->rows($bookId);
        if ($rows->isEmpty()) {
            return '';
        }
        $spine = $rows->map(fn ($m) => $m->n.'. '.$m->title.' '.ChapterRefs::token($m->ch).': '.mb_substr((string) $m->summary, 0, 160))->implode("\n");
        $near = $this->related($rows, $sourceIds);
        $ideas = $near->flatMap(fn ($m) => collect($m->meta['concepts'] ?? [])->map(fn ($c) => $c['term'].': '.$c['note'].' (chapter '.$m->n.')'));
        $open = $rows->flatMap(fn ($m) => collect($m->meta['threads'] ?? [])->map(fn ($t) => $t.' (chapter '.$m->n.')'));
        $notes = $near->flatMap(fn ($m) => collect($m->meta['comments'] ?? [])->map(fn ($t) => $t.' (chapter '.$m->n.')'));

        $passages = collect($this->passages($bookId, $sourceIds, $rows))->map(fn ($p) => '(chapter '.$p['n'].') '.str_replace("\n", ' ', $p['text']));

        return trim("To point back to a chapter, write its token exactly as shown (like {{ch:12}}); it becomes \"chapter 3\" in the book. Never type a chapter number.\n\nThe book so far:\n".$spine
            .$this->section('Ideas from related chapters', $ideas->take(self::ITEMS))
            .$this->section('Passages from earlier chapters that may connect', $passages)
            .$this->section('Left open by earlier chapters', $open->take(3))
            .$this->section("The author's notes", $notes->take(3))
            .$this->ending($rows->last()));
    }

    /** The context the creator approved for the run of this draft, if the run had the step. */
    public static function forDraft(BookDraft $draft): ?string
    {
        $step = $draft->run_id ? BookRunStep::where('run_id', $draft->run_id)->where('key', 'context')->where('status', 'done')->first() : null;

        return $step && trim((string) $step->output) !== '' ? trim($step->output) : null;
    }

    public static function forRun(BookRun $run): ?string
    {
        $step = BookRunStep::where('run_id', $run->id)->where('key', 'context')->where('status', 'done')->first();

        return $step && trim((string) $step->output) !== '' ? trim($step->output) : null;
    }

    /** The block as the AI is given it, or nothing. */
    public static function wrap(?string $text): string
    {
        return $text ? "\n\n<earlier>\n".$text."\n</earlier>" : '';
    }

    /** @return Collection<int, BookMemory> in book order */
    public function rows(int $bookId): Collection
    {
        // title, text and n (the chapter's number in the book now) are added for the notes; they are not columns of the memory table
        return BookMemory::join('book_chapters', 'book_chapters.id', '=', 'book_memory.chapter_id')->join('contents', 'contents.id', '=', 'book_chapters.content_id')
            ->where('book_memory.book_id', $bookId)->where('book_memory.status', 'ready')->whereNull('contents.deleted_at')->orderBy('book_chapters.position')
            ->get(['book_memory.*', 'book_chapters.id as ch', 'contents.title as title', 'contents.master_text as text'])->values()->each(fn ($m, $i) => $m->n = $i + 1);
    }

    // Most alike by the stored summary embeddings; chapters without one rank after, newest first.
    private function related(Collection $rows, array $sourceIds): Collection
    {
        $have = $sourceIds ? PostIndex::vectors($sourceIds) : [];
        $query = $have ? Vectors::centroid(array_values($have)) : null;
        $score = fn ($m) => $query && $m->emb_summary ? Vectors::dot($query, $m->emb_summary) : -1;

        return $rows->sortByDesc(fn ($m) => $score($m) * 1000 + $m->n)->take(self::RELATED)->values();
    }

    private function passages(int $bookId, array $sourceIds, Collection $rows): array
    {
        $have = $sourceIds ? PostIndex::vectors($sourceIds) : [];

        return $have ? app(Chunks::class)->nearest($bookId, Vectors::centroid(array_values($have)), $rows->pluck('n', 'ch')->all(), 3) : [];
    }

    private function section(string $title, Collection $items): string
    {
        return $items->isEmpty() ? '' : "\n\n".$title.":\n- ".$items->implode("\n- ");
    }

    private function ending(BookMemory $last): string
    {
        $words = preg_split('/\s+/u', trim((string) $last->text), -1, PREG_SPLIT_NO_EMPTY);

        return $words ? "\n\nThe last chapter ends:\n...".implode(' ', array_slice($words, -120)) : '';
    }
}
