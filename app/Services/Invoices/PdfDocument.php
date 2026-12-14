<?php

namespace App\Services\Invoices;

/**
 * A minimal PDF writer for simple business documents (text, lines and shaded boxes on A4 pages,
 * portrait or landscape), so invoices and reports can be downloaded as PDF without an extra package.
 *
 * Uses the built-in Helvetica fonts with Windows-1252 encoding: Latin text, digits and common
 * punctuation print as expected; other scripts are replaced with "?". Coordinates are in points
 * measured from the top-left corner of the page.
 */
class PdfDocument
{
    public const WIDTH = 595.28;

    public const HEIGHT = 841.89;

    /**
     * Helvetica glyph widths (1/1000 em) for ASCII 32–126.
     *
     * @var list<int>
     */
    private const REGULAR = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    /**
     * Helvetica-Bold glyph widths (1/1000 em) for ASCII 32–126.
     *
     * @var list<int>
     */
    private const BOLD = [
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
        611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584,
    ];

    /**
     * Content stream of each page.
     *
     * @var list<string>
     */
    private array $pages = [];

    /**
     * Page width in points (A4, turned sideways when landscape).
     */
    public readonly float $pageWidth;

    /**
     * Page height in points.
     */
    public readonly float $pageHeight;

    public function __construct(private readonly string $title = '', bool $landscape = false)
    {
        $this->pageWidth = $landscape ? self::HEIGHT : self::WIDTH;
        $this->pageHeight = $landscape ? self::WIDTH : self::HEIGHT;
    }

    public function addPage(): void
    {
        $this->pages[] = '';
    }

    /**
     * Write text. With a width, "right" and "center" align it inside the box starting at $x.
     *
     * @param  array{0: float, 1: float, 2: float}  $color  RGB, each 0–1.
     */
    public function text(float $x, float $y, string $text, float $size = 9, bool $bold = false, array $color = [0.12, 0.16, 0.23], string $align = 'left', ?float $width = null): void
    {
        $encoded = $this->encode($text);

        if ($width !== null && $align !== 'left') {
            $offset = $width - $this->measure($encoded, $size, $bold);
            $x += $align === 'right' ? $offset : $offset / 2;
        }

        $this->append(sprintf(
            "BT /%s %.2F Tf %.3F %.3F %.3F rg %.2F %.2F Td (%s) Tj ET\n",
            $bold ? 'F2' : 'F1',
            $size,
            ...$color,
            ...[$x, $this->pageHeight - $y - $size * 0.8, $this->escape($encoded)],
        ));
    }

    /**
     * Width of a text in points.
     */
    public function width(string $text, float $size = 9, bool $bold = false): float
    {
        return $this->measure($this->encode($text), $size, $bold);
    }

    /**
     * Break a text into lines no wider than $maxWidth.
     *
     * @return list<string>
     */
    public function wrap(string $text, float $maxWidth, float $size = 9, bool $bold = false): array
    {
        $lines = [];

        foreach (preg_split('/\R/u', trim($text)) ?: [] as $paragraph) {
            $line = '';

            foreach (preg_split('/\s+/u', trim($paragraph)) ?: [] as $word) {
                $candidate = $line === '' ? $word : "{$line} {$word}";

                if ($line !== '' && $this->width($candidate, $size, $bold) > $maxWidth) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $candidate;
                }
            }

            $lines[] = $line;
        }

        return $lines;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $gray = 0.8, float $thickness = 0.6): void
    {
        $this->append(sprintf("%.2F w %.3F G %.2F %.2F m %.2F %.2F l S\n", $thickness, $gray, $x1, $this->pageHeight - $y1, $x2, $this->pageHeight - $y2));
    }

    /**
     * A filled box.
     *
     * @param  array{0: float, 1: float, 2: float}  $color  RGB, each 0–1.
     */
    public function box(float $x, float $y, float $width, float $height, array $color = [0.95, 0.96, 0.98]): void
    {
        $this->append(sprintf("%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n", ...$color, ...[$x, $this->pageHeight - $y - $height, $width, $height]));
    }

    /**
     * The finished PDF file.
     */
    public function output(): string
    {
        if ($this->pages === []) {
            $this->addPage();
        }

        $pageCount = count($this->pages);
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            5 => '<< /Title ('.$this->escape($this->encode($this->title)).') /Producer (Store) >>',
        ];
        $kids = [];

        foreach ($this->pages as $index => $content) {
            $pageId = 6 + $index * 2;
            $kids[] = "{$pageId} 0 R";
            $objects[$pageId] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', $this->pageWidth, $this->pageHeight, $pageId + 1);
            $objects[$pageId + 1] = '<< /Length '.strlen($content)." >>\nstream\n{$content}endstream";
        }

        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids)."] /Count {$pageCount} >>";
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref
0 '.(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer
<< /Size '.(count($objects) + 1)." /Root 1 0 R /Info 5 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private function append(string $operations): void
    {
        if ($this->pages === []) {
            $this->addPage();
        }

        $this->pages[array_key_last($this->pages)] .= $operations;
    }

    /**
     * UTF-8 to Windows-1252 (characters it lacks become "?").
     */
    private function encode(string $text): string
    {
        $text = strtr($text, ['−' => '-', '‐' => '-', '·' => '·', '৳' => 'Tk']);
        $converted = @mb_convert_encoding($text, 'Windows-1252', 'UTF-8');

        return is_string($converted) ? $converted : preg_replace('/[^\x20-\x7E]/', '?', $text);
    }

    private function measure(string $encoded, float $size, bool $bold): float
    {
        $widths = $bold ? self::BOLD : self::REGULAR;
        $units = 0;

        foreach (str_split($encoded) as $character) {
            $code = ord($character);
            $units += $code >= 32 && $code <= 126 ? $widths[$code - 32] : 556;
        }

        return $units * $size / 1000;
    }

    private function escape(string $encoded): string
    {
        return strtr($encoded, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }
}
