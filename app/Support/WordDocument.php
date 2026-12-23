<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * A small Word (.docx) document: headings, paragraphs and tables, written with PHP's zip extension so that no Composer
 * package is needed (the live vendor folder is uploaded by hand, see docs/DEPLOYMENT.md). Opens in Word, LibreOffice
 * and Google Docs. Used for the feature summary of the Maintenance page.
 */
class WordDocument
{
    /** @var list<string> Body XML, one block per paragraph or table */
    private array $blocks = [];

    public function __construct(private bool $landscape = false) {}

    public function heading(string $text, int $level = 1): static
    {
        $size = [1 => 36, 2 => 28, 3 => 24][$level] ?? 24; // Half-points

        $this->blocks[] = '<w:p><w:pPr><w:spacing w:before="240" w:after="120"/></w:pPr>'
            . $this->run($text, ['bold' => true, 'size' => $size]) . '</w:p>';

        return $this;
    }

    /**
     * @param  array{bold?: bool, italic?: bool, color?: string, size?: int, shading?: string}  $style
     */
    public function paragraph(string $text, array $style = []): static
    {
        $shading = isset($style['shading']) ? '<w:shd w:val="clear" w:color="auto" w:fill="' . $style['shading'] . '"/>' : '';

        $this->blocks[] = '<w:p><w:pPr>' . $shading . '<w:spacing w:after="120"/></w:pPr>' . $this->run($text, $style) . '</w:p>';

        return $this;
    }

    /**
     * A table with a shaded header row repeated on every page. A cell is text, or [text, style] for a styled cell
     * (style as paragraph(), plus 'fill' for the cell's background colour).
     *
     * @param  list<string>  $headers
     * @param  list<list<string|array{0: string, 1: array}>>  $rows
     * @param  list<int>  $widths  Column widths in twentieths of a point (1440 = 1 inch)
     */
    public function table(array $headers, array $rows, array $widths = []): static
    {
        $border = '<w:top w:val="single" w:sz="4" w:color="A6A6A6"/><w:left w:val="single" w:sz="4" w:color="A6A6A6"/>'
            . '<w:bottom w:val="single" w:sz="4" w:color="A6A6A6"/><w:right w:val="single" w:sz="4" w:color="A6A6A6"/>'
            . '<w:insideH w:val="single" w:sz="4" w:color="A6A6A6"/><w:insideV w:val="single" w:sz="4" w:color="A6A6A6"/>';

        $xml = '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>' . $border . '</w:tblBorders>'
            . '<w:tblCellMar><w:top w:w="60" w:type="dxa"/><w:left w:w="100" w:type="dxa"/><w:bottom w:w="60" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar>'
            . '</w:tblPr><w:tblGrid>';

        foreach ($headers as $i => $header) {
            $xml .= '<w:gridCol w:w="' . ($widths[$i] ?? 2000) . '"/>';
        }
        $xml .= '</w:tblGrid>';

        $xml .= '<w:tr><w:trPr><w:tblHeader/></w:trPr>';
        foreach ($headers as $i => $header) {
            $xml .= $this->cell($header, ['bold' => true, 'fill' => 'D9E2F3'], $widths[$i] ?? null);
        }
        $xml .= '</w:tr>';

        foreach ($rows as $row) {
            $xml .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
            foreach ($row as $i => $cell) {
                [$text, $style] = is_array($cell) ? $cell : [$cell, []];
                $xml .= $this->cell($text, $style, $widths[$i] ?? null);
            }
            $xml .= '</w:tr>';
        }

        // Word needs a paragraph after a table
        $this->blocks[] = $xml . '</w:tbl><w:p/>';

        return $this;
    }

    /**
     * Writes the document to a new temporary file and returns its path (the caller deletes it).
     */
    public function save(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the Word document.');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>');

        // Letter size, 0.75 inch margins
        $page = $this->landscape
            ? '<w:pgSz w:w="15840" w:h="12240" w:orient="landscape"/>'
            : '<w:pgSz w:w="12240" w:h="15840"/>';

        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            . implode('', $this->blocks)
            . '<w:sectPr>' . $page . '<w:pgMar w:top="1080" w:right="1080" w:bottom="1080" w:left="1080" w:header="720" w:footer="720" w:gutter="0"/></w:sectPr>'
            . '</w:body></w:document>');

        $zip->close();

        return $path;
    }

    private function cell(string $text, array $style, ?int $width): string
    {
        $fill = isset($style['fill']) ? '<w:shd w:val="clear" w:color="auto" w:fill="' . $style['fill'] . '"/>' : '';
        $size = $width ? '<w:tcW w:w="' . $width . '" w:type="dxa"/>' : '';

        return '<w:tc><w:tcPr>' . $size . $fill . '</w:tcPr><w:p>' . $this->run($text, $style + ['size' => 18]) . '</w:p></w:tc>';
    }

    /**
     * A run of text in Calibri; line breaks in the text become line breaks in Word.
     */
    private function run(string $text, array $style): string
    {
        $properties = '<w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/>'
            . (! empty($style['bold']) ? '<w:b/>' : '')
            . (! empty($style['italic']) ? '<w:i/>' : '')
            . (isset($style['color']) ? '<w:color w:val="' . $style['color'] . '"/>' : '')
            . '<w:sz w:val="' . ($style['size'] ?? 22) . '"/>';

        $lines = array_map(
            fn (string $line) => '<w:t xml:space="preserve">' . htmlspecialchars($line, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t>',
            preg_split('/\R/', $text)
        );

        return '<w:r><w:rPr>' . $properties . '</w:rPr>' . implode('<w:br/>', $lines) . '</w:r>';
    }
}
