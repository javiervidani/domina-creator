<?php

namespace Tests\Unit;

use App\Books\Export\DocxBuilder;
use App\Books\Export\EpubBuilder;
use Tests\TestCase;
use ZipArchive;

class BookExportTest extends TestCase
{
    private function manuscript(): array
    {
        return ['title' => 'שם הספר', 'subtitle' => null, 'author' => 'Author & <Co>', 'lang' => 'he', 'dir' => 'rtl', 'intro' => ['הקדמה קצרה'], 'about' => [],
            'labels' => config('books.labels.he'), 'gaps' => 0,
            'chapters' => [['title' => 'פרק "ראשון"', 'paras' => ['שורה א', "שורה ב\nשורה ג"], 'gaps' => 0], ['title' => 'Second', 'paras' => ['Text'], 'gaps' => 0]]];
    }

    public function test_the_epub_is_a_valid_package_written_right_to_left(): void
    {
        $path = (new EpubBuilder)->build($this->manuscript());
        $zip = new ZipArchive;
        $zip->open($path);

        $this->assertSame('mimetype', $zip->getNameIndex(0));          // first, as the format requires
        $this->assertSame(0, $zip->statName('mimetype')['comp_method']); // and stored, not compressed
        $this->assertStringContainsString('page-progression-direction="rtl"', $zip->getFromName('OEBPS/content.opf'));
        $this->assertStringContainsString('הקדמה', $zip->getFromName('OEBPS/nav.xhtml'));
        foreach (['OEBPS/content.opf', 'OEBPS/nav.xhtml', 'OEBPS/chapter1.xhtml', 'OEBPS/title.xhtml'] as $part) {
            $this->assertNotFalse(simplexml_load_string($zip->getFromName($part)), "$part is not well-formed");
        }
        $this->assertStringContainsString('Author &amp; &lt;Co&gt;', $zip->getFromName('OEBPS/content.opf')); // escaped
        $zip->close();
        unlink($path);
    }

    public function test_the_word_file_marks_every_paragraph_right_to_left_and_escapes_text(): void
    {
        $path = (new DocxBuilder)->build($this->manuscript());
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('word/document.xml');

        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertGreaterThan(5, substr_count($xml, '<w:bidi/>'));
        $this->assertStringContainsString('<w:rtl/>', $xml);
        $this->assertStringContainsString('פרק &quot;ראשון&quot;', $xml);
        $this->assertStringContainsString('<w:br/>', $xml);          // a line break inside a paragraph
        $this->assertStringContainsString('תוכן העניינים', $xml);    // the contents list, in the book's language
        $zip->close();
        unlink($path);
    }
}
