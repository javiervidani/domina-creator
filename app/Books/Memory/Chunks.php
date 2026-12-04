<?php

namespace App\Books\Memory;

use App\Ai\AiException;
use App\Ai\Embedder;
use App\Books\PostIndex;
use App\Books\Refiner;
use App\Books\Vectors;
use App\Models\BookChapter;
use Illuminate\Support\Facades\DB;

// A saved chapter split into paragraphs, each with its embedding, so a new chapter can be shown the passages it may connect to.
// Only when Similar posts is on; a failure leaves the chapter without chunks, which only means fewer suggestions.
class Chunks
{
    private const MAX = 40;
    private const MIN_WORDS = 12;

    public function index(BookChapter $chapter, string $text): void
    {
        DB::table('book_chunks')->where('chapter_id', $chapter->id)->delete();
        if (! PostIndex::enabled()) {
            return;
        }
        $paras = array_slice(array_values(array_filter(Refiner::paragraphs($text), fn ($p) => str_word_count($p, 0) >= self::MIN_WORDS || mb_strlen($p) > 60)), 0, self::MAX);
        try {
            $vectors = $paras ? app(Embedder::class)->embed(array_map(fn ($p) => mb_substr($p, 0, 1500), $paras)) : [];
        } catch (AiException) {
            return;
        }
        foreach ($paras as $i => $p) {
            DB::table('book_chunks')->insert(['chapter_id' => $chapter->id, 'position' => $i, 'text' => $p, 'embedding' => json_encode($vectors[$i])]);
        }
    }

    /** The passages nearest to a vector. @param array<int, int> $numbers chapter id => number @return array<array{n: int, text: string}> */
    public function nearest(int $bookId, array $query, array $numbers, int $limit = 3): array
    {
        $rows = DB::table('book_chunks')->join('book_chapters', 'book_chapters.id', '=', 'book_chunks.chapter_id')->where('book_chapters.book_id', $bookId)->get(['book_chunks.id', 'book_chunks.chapter_id', 'book_chunks.text', 'book_chunks.embedding']);
        $hits = Vectors::nearest($query, $rows->mapWithKeys(fn ($r) => [$r->id => json_decode($r->embedding, true)])->all(), $limit, (float) config('books.chunk_threshold'));

        return collect($hits)->map(fn ($s, $id) => $rows->firstWhere('id', $id))->map(fn ($r) => ['n' => $numbers[$r->chapter_id] ?? 0, 'text' => mb_substr($r->text, 0, 240)])->values()->all();
    }
}
