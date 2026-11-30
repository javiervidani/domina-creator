<?php

namespace App\Http\Controllers;

use App\Books\Export\BookManuscript;
use App\Books\Export\DocxBuilder;
use App\Books\Export\EpubBuilder;
use Illuminate\Http\Request;

// The book as a file. All three formats come from the same manuscript, so they always agree. Gaps the creator has not filled
// are exported as they are (the page warns first), because only the creator can fill them.
class BookExportController extends Controller
{
    public function print()
    {
        return view('books.print', ['m' => BookManuscript::of(BooksController::book())]);
    }

    public function epub(EpubBuilder $epub)
    {
        return $this->download($epub->build($this->manuscript()), 'epub', 'application/epub+zip');
    }

    public function docx(DocxBuilder $docx)
    {
        return $this->download($docx->build($this->manuscript()), 'docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    }

    // Front and back pages: the title page and the two texts around the chapters.
    public function details(Request $request)
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:255'], 'subtitle' => ['nullable', 'string', 'max:255'], 'author' => ['nullable', 'string', 'max:255'],
            'intro' => ['nullable', 'string', 'max:20000'], 'about' => ['nullable', 'string', 'max:20000'], 'type' => ['required', 'in:'.implode(',', array_keys(config('books.types')))]]);
        BooksController::book()->update($data);

        return response()->json(['saved' => true]);
    }

    private function manuscript(): array
    {
        $m = BookManuscript::of(BooksController::book());
        abort_if($m['chapters'] === [], 422, 'Save at least one chapter first.');

        return $m;
    }

    private function download(string $path, string $extension, string $type)
    {
        return response()->download($path, BookManuscript::fileName($extension), ['Content-Type' => $type])->deleteFileAfterSend();
    }
}
