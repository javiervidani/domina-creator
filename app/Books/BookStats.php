<?php

namespace App\Books;

// Pages from words, for the progress bar. All numbers live in config/books.php.
class BookStats
{
    /** @param iterable<int> $wordCounts one entry per chapter */
    public static function pages(iterable $wordCounts): float
    {
        $pages = 0.0;
        foreach ($wordCounts as $words) {
            $pages += $words / config('books.words_per_page') + config('books.chapter_overhead_pages');
        }

        return $pages;
    }

    public static function summary(float $pages): array
    {
        $min = (int) config('books.min_pages');

        return ['pages' => round($pages, 1), 'min' => $min, 'percent' => (int) min(100, round($pages / $min * 100)), 'done' => $pages >= $min,
            'front_back' => (int) config('books.front_back_pages'), 'words_to_go' => (int) max(0, round(($min - $pages) * config('books.words_per_page') / 100) * 100)];
    }

    /** The length asked for: the post's words times the choice, kept inside the chapter bounds. */
    public static function targetWords(int $sourceWords, int $times): int
    {
        $b = config('books.chapter_words');

        return (int) round(max($b['min'], min($b['max'], $sourceWords * $times)), -1);
    }
}
