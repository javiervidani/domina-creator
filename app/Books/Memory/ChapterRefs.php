<?php

namespace App\Books\Memory;

use App\Models\BookChapter;

// A reference to another chapter is written as a token ({{ch:12}}, 12 being the chapter's id), never as a typed number, so moving
// chapters around never breaks "as we saw in chapter 1". The exports turn each token into the chapter's number as it is then.
class ChapterRefs
{
    public const PATTERN = '/\{\{ch:(\d+)\}\}/';

    public static function token(int $chapterId): string
    {
        return '{{ch:'.$chapterId.'}}';
    }

    /** @return array<int, int> chapter id => its number in the book now */
    public static function numbers(int $bookId): array
    {
        return BookChapter::where('book_id', $bookId)->orderBy('position')->orderBy('id')->pluck('id')->values()->mapWithKeys(fn ($id, $i) => [$id => $i + 1])->all();
    }

    /** "chapter 3" in place of each token; a token for a chapter that is gone is dropped. @param array<int, int> $numbers */
    public static function resolve(string $text, array $numbers, string $word): string
    {
        return trim((string) preg_replace('/ {2,}/', ' ', (string) preg_replace_callback(self::PATTERN, fn ($m) => isset($numbers[(int) $m[1]]) ? $word.' '.$numbers[(int) $m[1]] : '', $text)));
    }

    /** Tokens that point at no chapter of the book. @param array<int, int> $numbers @return array<int> */
    public static function unknown(string $text, array $numbers): array
    {
        preg_match_all(self::PATTERN, $text, $m);

        return array_values(array_unique(array_filter(array_map('intval', $m[1]), fn ($id) => ! isset($numbers[$id]))));
    }
}
