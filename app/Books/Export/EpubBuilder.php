<?php

namespace App\Books\Export;

use ZipArchive;

// EPUB 3 written by hand: a zip of XHTML pages, a navigation file and a package file. Right to left books get
// dir="rtl" on every page and page-progression-direction="rtl", which is what e-readers need for Hebrew.
class EpubBuilder
{
    /** @return string path of a temporary file; the caller deletes it */
    public function build(array $m): string
    {
        $path = tempnam(sys_get_temp_dir(), 'epub');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('mimetype', 'application/epub+zip'); // first and not compressed, as the format requires
        $zip->setCompressionName('mimetype', ZipArchive::CM_STORE);
        $zip->addFromString('META-INF/container.xml', '<?xml version="1.0" encoding="UTF-8"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>');

        $pages = [['id' => 'title', 'file' => 'title.xhtml', 'name' => $m['title'], 'body' => $this->titlePage($m)]];
        if ($m['intro']) {
            $pages[] = ['id' => 'intro', 'file' => 'intro.xhtml', 'name' => $m['labels']['intro'], 'body' => $this->section($m['labels']['intro'], $m['intro'])];
        }
        foreach ($m['chapters'] as $i => $c) {
            $pages[] = ['id' => 'c'.($i + 1), 'file' => 'chapter'.($i + 1).'.xhtml', 'name' => $c['title'], 'body' => $this->section($c['title'], $c['paras'])];
        }
        if ($m['about']) {
            $pages[] = ['id' => 'about', 'file' => 'about.xhtml', 'name' => $m['labels']['about'], 'body' => $this->section($m['labels']['about'], $m['about'])];
        }

        foreach ($pages as $p) {
            $zip->addFromString('OEBPS/'.$p['file'], $this->page($m, $p['name'], $p['body']));
        }
        $zip->addFromString('OEBPS/nav.xhtml', $this->page($m, $m['labels']['contents'], '<nav epub:type="toc" id="toc"><h1>'.$this->e($m['labels']['contents']).'</h1><ol>'.implode('', array_map(fn ($p) => '<li><a href="'.$p['file'].'">'.$this->e($p['name']).'</a></li>', $pages)).'</ol></nav>', true));
        $zip->addFromString('OEBPS/style.css', "body { font-family: serif; line-height: 1.6; margin: 5%; }\nh1 { font-size: 1.6em; margin: 1.2em 0 .8em; }\n.title-page { text-align: center; margin-top: 25%; }\n.title-page h1 { font-size: 2.2em; }\np { margin: 0 0 .9em; text-align: start; }\n");
        $zip->addFromString('OEBPS/content.opf', $this->opf($m, $pages));
        $zip->close();

        return $path;
    }

    private function opf(array $m, array $pages): string
    {
        $manifest = '<item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/><item id="css" href="style.css" media-type="text/css"/>';
        $spine = '';
        foreach ($pages as $p) {
            $manifest .= '<item id="'.$p['id'].'" href="'.$p['file'].'" media-type="application/xhtml+xml"/>';
            $spine .= '<itemref idref="'.$p['id'].'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?><package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="bookid" xml:lang="'.$this->e($m['lang']).'"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/">'
            .'<dc:identifier id="bookid">urn:uuid:'.$this->uuid().'</dc:identifier><dc:title>'.$this->e($m['title']).'</dc:title><dc:language>'.$this->e($m['lang']).'</dc:language>'
            .($m['author'] ? '<dc:creator>'.$this->e($m['author']).'</dc:creator>' : '').'<meta property="dcterms:modified">'.gmdate('Y-m-d\TH:i:s\Z').'</meta></metadata>'
            .'<manifest>'.$manifest.'</manifest><spine page-progression-direction="'.$m['dir'].'" >'.$spine.'</spine></package>';
    }

    private function titlePage(array $m): string
    {
        return '<div class="title-page"><h1>'.$this->e($m['title']).'</h1>'.($m['subtitle'] ? '<p>'.$this->e($m['subtitle']).'</p>' : '').($m['author'] ? '<p>'.$this->e($m['author']).'</p>' : '').'</div>';
    }

    private function section(string $title, array $paras): string
    {
        return '<h1>'.$this->e($title).'</h1>'.implode('', array_map(fn ($p) => '<p>'.nl2br($this->e($p), false).'</p>', $paras));
    }

    private function page(array $m, string $title, string $body, bool $nav = false): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE html><html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" lang="'.$this->e($m['lang']).'" xml:lang="'.$this->e($m['lang']).'" dir="'.$m['dir'].'">'
            .'<head><meta charset="utf-8"/><title>'.$this->e($title).'</title><link rel="stylesheet" type="text/css" href="style.css"/></head><body>'.$body.'</body></html>';
    }

    private function e(string $s): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
