<?php

namespace App\Books\Export;

use App\Ai\PromptBuilder;
use App\Books\Memory\ChapterRefs;
use App\Books\Refiner;
use App\Models\Book;
use App\Models\BookChapter;
use App\Models\Content;

// The book as plain data, in reading order. Every export format (print view, EPUB, Word) is made from this one list,
// so they always agree. Paragraphs are the text split on blank lines, as in the editor.
class BookManuscript
{
    public const RTL = ['he', 'ar', 'fa', 'ur'];

    /** @return array{title: string, subtitle: ?string, author: ?string, lang: string, dir: string, intro: array<string>, about: array<string>, labels: array<string, string>, chapters: array<array{title: string, paras: array<string>, gaps: int}>, gaps: int} */
    public static function of(Book $book): array
    {
        $contents = Content::whereIn('id', BookChapter::where('book_id', $book->id)->pluck('content_id'))->get()->keyBy('id');
        $numbers = ChapterRefs::numbers($book->id);
        $word = (config('books.labels.'.$book->language) ?? config('books.labels.en'))['chapter'];
        $chapters = BookChapter::where('book_id', $book->id)->orderBy('position')->orderBy('id')->get()->map(function ($ch) use ($contents, $numbers, $word) {
            $c = $contents[$ch->content_id] ?? null;

            return $c ? ['title' => $c->title, 'paras' => array_map(fn ($p) => ChapterRefs::resolve($p, $numbers, $word), Refiner::paragraphs($c->master_text)), 'gaps' => count(PromptBuilder::gaps($c->master_text))] : null;
        })->filter()->values()->all();

        return ['title' => $book->title, 'subtitle' => $book->subtitle ?: null, 'author' => $book->author ?: null, 'lang' => $book->language,
            'dir' => in_array($book->language, self::RTL, true) ? 'rtl' : 'ltr', 'intro' => Refiner::paragraphs((string) $book->intro), 'about' => Refiner::paragraphs((string) $book->about),
            'chapters' => $chapters, 'gaps' => array_sum(array_column($chapters, 'gaps')),
            'labels' => config('books.labels.'.$book->language) ?? config('books.labels.en')];
    }

    /** A file name that is safe everywhere: ASCII only, so a Hebrew title never breaks a download header. */
    public static function fileName(string $extension): string
    {
        return 'book-'.now()->format('Y-m-d').'.'.$extension;
    }
}
