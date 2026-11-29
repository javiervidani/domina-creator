<?php

namespace App\Books\Export;

use ZipArchive;

// A minimal Word file written by hand (no package to install). Right to left books get a bidi paragraph and an rtl run on
// every line, with a complex-script font and size, which is what Word needs to show Hebrew correctly. Each chapter starts
// on a new page; the title page and the sections around the chapters are plain pages.
class DocxBuilder
{
    /** @return string path of a temporary file; the caller deletes it */
    public function build(array $m): string
    {
        $rtl = $m['dir'] === 'rtl';
        $body = $this->p($m['title'], 'Title', $rtl).($m['subtitle'] ? $this->p($m['subtitle'], 'Subtitle', $rtl) : '').($m['author'] ? $this->p($m['author'], 'Subtitle', $rtl) : '');
        // A plain contents list (titles only): Word's own table of contents needs a field update that a hand-written file cannot do.
        $titles = array_merge($m['intro'] ? [$m['labels']['intro']] : [], array_column($m['chapters'], 'title'), $m['about'] ? [$m['labels']['about']] : []);
        $body .= $this->heading($m['labels']['contents'], $rtl).$this->paras($titles, $rtl);
        if ($m['intro']) {
            $body .= $this->heading($m['labels']['intro'], $rtl).$this->paras($m['intro'], $rtl);
        }
        foreach ($m['chapters'] as $c) {
            $body .= $this->heading($c['title'], $rtl).$this->paras($c['paras'], $rtl);
        }
        if ($m['about']) {
            $body .= $this->heading($m['labels']['about'], $rtl).$this->paras($m['about'], $rtl);
        }

        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('word/styles.xml', $this->styles());
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body
            .'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1417" w:right="1417" w:bottom="1417" w:left="1417" w:header="708" w:footer="708" w:gutter="0"/>'.($rtl ? '<w:bidi/>' : '').'</w:sectPr></w:body></w:document>');
        $zip->close();

        return $path;
    }

    private function heading(string $text, bool $rtl): string
    {
        return $this->p($text, 'Heading1', $rtl);
    }

    private function paras(array $paras, bool $rtl): string
    {
        return implode('', array_map(fn ($t) => $this->p($t, null, $rtl), $paras));
    }

    private function p(string $text, ?string $style, bool $rtl): string
    {
        $lines = explode("\n", $text);
        $runs = '';
        foreach ($lines as $i => $line) {
            $runs .= ($i ? '<w:r><w:br/></w:r>' : '').'<w:r><w:rPr>'.($rtl ? '<w:rtl/>' : '').'<w:lang w:val="'.($rtl ? 'he-IL' : 'en-US').'" w:bidi="he-IL"/></w:rPr><w:t xml:space="preserve">'.$this->e($line).'</w:t></w:r>';
        }

        return '<w:p><w:pPr>'.($style ? '<w:pStyle w:val="'.$style.'"/>' : '').($rtl ? '<w:bidi/>' : '').'</w:pPr>'.$runs.'</w:p>';
    }

    private function styles(): string
    {
        $font = '<w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:docDefaults><w:rPrDefault><w:rPr>'.$font.'<w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="160" w:line="360" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:pPr><w:spacing w:before="4000" w:after="240"/><w:jc w:val="center"/></w:pPr><w:rPr><w:b/><w:bCs/><w:sz w:val="56"/><w:szCs w:val="56"/></w:rPr></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Subtitle"><w:name w:val="Subtitle"/><w:basedOn w:val="Normal"/><w:pPr><w:jc w:val="center"/></w:pPr><w:rPr><w:sz w:val="32"/><w:szCs w:val="32"/></w:rPr></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:pPr><w:keepNext/><w:pageBreakBefore/><w:spacing w:before="240" w:after="240"/><w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:bCs/><w:sz w:val="36"/><w:szCs w:val="36"/></w:rPr></w:style></w:styles>';
    }

    private function e(string $s): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
