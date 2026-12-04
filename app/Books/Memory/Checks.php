<?php

namespace App\Books\Memory;

use App\Models\BookMemory;

// What the Check step says about a draft in light of the earlier chapters. Plain code, no AI, and it only warns.
class Checks
{
    private const SHINGLE = 5;
    private const OVERLAP = 0.2;

    /** @return array{refs_unknown: int, overlap: array<array{n: int, percent: int}>, open_threads: int} */
    public static function of(string $body, int $bookId): array
    {
        $rows = app(Context::class)->rows($bookId);
        $mine = self::shingles($body);
        $overlap = $rows->map(fn ($m) => ['n' => $m->n, 'percent' => (int) round(100 * self::shared($mine, self::shingles((string) $m->text)))])
            ->filter(fn ($o) => $o['percent'] >= self::OVERLAP * 100)->sortByDesc('percent')->take(2)->values()->all();

        return ['refs_unknown' => count(ChapterRefs::unknown($body, ChapterRefs::numbers($bookId))), 'overlap' => $overlap,
            'open_threads' => $rows->sum(fn ($m) => count($m->meta['threads'] ?? []))];
    }

    /** @return array<int, true> */
    private static function shingles(string $text): array
    {
        $w = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
        $set = [];
        for ($i = 0; $i + self::SHINGLE <= count($w); $i++) {
            $set[crc32(implode(' ', array_slice($w, $i, self::SHINGLE)))] = true;
        }

        return $set;
    }

    // The share of the draft's phrases that an earlier chapter already has.
    private static function shared(array $draft, array $chapter): float
    {
        return $draft ? count(array_intersect_key($draft, $chapter)) / count($draft) : 0.0;
    }
}
