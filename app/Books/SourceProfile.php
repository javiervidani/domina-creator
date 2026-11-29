<?php

namespace App\Books;

// What kind of material a source is, from its text alone. The flow is chosen from this (see Flows).
class SourceProfile
{
    public function __construct(public readonly int $words, public readonly bool $spoken)
    {
    }

    public static function of(string $text, bool $spoken = false): self
    {
        return new self(self::countWords($text), $spoken);
    }

    public static function countWords(string $text): int
    {
        return preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\'’"-]*/u', $text);
    }

    /** short: a post to grow into a chapter. long: a lecture or podcast to cut and structure (a later flow). */
    public function size(): string
    {
        return $this->words > (int) config('books.max_source_words') ? 'long' : 'short';
    }
}
