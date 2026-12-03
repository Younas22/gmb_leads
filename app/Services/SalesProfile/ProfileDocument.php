<?php

namespace App\Services\SalesProfile;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Word (.docx) and text files for the AI Sales Profile: writes the template as a .docx
 * and turns an uploaded .docx / .txt / .md file into plain text. Uses only ZipArchive and
 * DOM (no extra Composer package).
 */
class ProfileDocument
{
    public const EXTENSIONS = ['docx', 'txt', 'md'];

    /** Largest document.xml / text we read (protects against zip bombs). */
    private const MAX_XML_BYTES = 8 * 1024 * 1024;
    public const MAX_TEXT_CHARS = 60000;

    // ── Read ─────────────────────────────────────────────────────────────

    /** @throws RuntimeException with a message that can be shown to the user */
    public static function toText(string $path, string $extension): string
    {
        $extension = strtolower($extension);
        $text = match ($extension) {
            'docx' => self::docxText($path),
            'txt', 'md' => self::plainText((string) file_get_contents($path, false, null, 0, self::MAX_XML_BYTES)),
            default => throw new RuntimeException('Please upload a Word (.docx) or text (.txt) file.'),
        };

        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '') {
            throw new RuntimeException('The file is empty: no text was found in it.');
        }

        return mb_substr($text, 0, self::MAX_TEXT_CHARS);
    }

    private static function plainText(string $raw): string
    {
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        } elseif (str_starts_with($raw, "\xFF\xFE") || str_starts_with($raw, "\xFE\xFF")) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-16');
        }
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }

        return str_replace("\0", '', $raw);
    }

    private static function docxText(string $path): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('This Word file could not be opened. Save it as .docx (Word 2007 or newer) and try again.');
        }
        $stat = $zip->statName('word/document.xml');
        if ($stat === false) {
            $zip->close();
            throw new RuntimeException('This does not look like a Word (.docx) file.');
        }
        if ($stat['size'] > self::MAX_XML_BYTES) {
            $zip->close();
            throw new RuntimeException('This Word file is too large to read.');
        }
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        $dom = new DOMDocument();
        if (!@$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('This Word file could not be read.');
        }
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $lines = [];
        foreach ($xp->query('//w:body//w:p') as $p) {
            /** @var DOMElement $p */
            $text = '';
            foreach ($xp->query('.//w:t | .//w:tab | .//w:br | .//w:cr', $p) as $node) {
                $text .= match ($node->localName) {
                    't' => $node->textContent,
                    'tab' => "\t",
                    default => "\n",
                };
            }
            // Word's own bullet / numbered lists carry no "-" in the text
            if ($xp->query('./w:pPr/w:numPr', $p)->length > 0 && trim($text) !== '') {
                $text = '- ' . ltrim($text);
            }
            $lines[] = $text;
        }

        return implode("\n", $lines);
    }

    // ── Write ────────────────────────────────────────────────────────────

    /** @param list<array{0: string, 1: string}> $lines from ProfileTemplate::lines() */
    public static function docx(array $lines): string
    {
        $body = '';
        foreach ($lines as [$kind, $text]) {
            $body .= self::paragraph($kind, $text);
        }

        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            . $body
            . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="567" w:footer="567" w:gutter="0"/></w:sectPr>'
            . '</w:body></w:document>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:after="40" w:line="264" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            . '</w:styles>';

        $tmp = tempnam(sys_get_temp_dir(), 'asp');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>');
        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');
        $zip->addFromString('word/document.xml', $document);
        $zip->addFromString('word/styles.xml', $styles);
        $zip->close();

        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }

    private static function paragraph(string $kind, string $text): string
    {
        $run = fn (string $t, string $rPr = '') => '<w:r>' . ($rPr !== '' ? "<w:rPr>{$rPr}</w:rPr>" : '')
            . '<w:t xml:space="preserve">' . htmlspecialchars($t, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t></w:r>';

        return match ($kind) {
            'title' => '<w:p><w:pPr><w:spacing w:after="120"/></w:pPr>' . $run($text, '<w:b/><w:color w:val="C2410C"/><w:sz w:val="32"/>') . '</w:p>',
            'section' => '<w:p><w:pPr><w:spacing w:before="200" w:after="80"/></w:pPr>' . $run($text, '<w:b/><w:color w:val="EA580C"/><w:sz w:val="26"/>') . '</w:p>',
            'help' => '<w:p>' . $run($text, '<w:i/><w:color w:val="64748B"/><w:sz w:val="18"/>') . '</w:p>',
            'separator' => '<w:p><w:pPr><w:spacing w:before="120"/></w:pPr>' . $run($text, '<w:b/><w:color w:val="334155"/>') . '</w:p>',
            'label' => (function () use ($text, $run) {
                $pos = strpos($text, ':');
                $label = substr($text, 0, $pos + 1);
                $value = substr($text, $pos + 1);

                return '<w:p>' . $run($label, '<w:b/>') . ($value !== '' ? $run($value) : '') . '</w:p>';
            })(),
            default => '<w:p>' . ($text !== '' ? $run($text) : '') . '</w:p>',
        };
    }
}
