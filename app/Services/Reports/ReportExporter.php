<?php

namespace App\Services\Reports;

use App\Services\Invoices\PdfDocument;
use App\Services\StoreSettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Downloads a report (see ReportService) as CSV, Excel (.xlsx) or PDF, without extra packages.
 */
class ReportExporter
{
    /**
     * @var list<string>
     */
    public const FORMATS = ['csv', 'xlsx', 'pdf'];

    private const PDF_MARGIN = 36.0;

    private const PDF_FONT = 7.5;

    private const PDF_ROW = 14.0;

    public function __construct(private readonly StoreSettingsService $settings) {}

    /**
     * @param  array<string, mixed>  $report
     */
    public function download(array $report, string $format): Response
    {
        $name = "{$report['key']}-report-{$report['period']['from']}-to-{$report['period']['to']}";

        return match ($format) {
            'csv' => $this->csv($report, "{$name}.csv"),
            'xlsx' => $this->xlsx($report, "{$name}.xlsx"),
            default => response($this->pdf($report), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$name}.pdf\"",
            ]),
        };
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function csv(array $report, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $multiple = count($report['tables']) > 1;

            foreach ($report['tables'] as $index => $table) {
                if ($index > 0) {
                    fputcsv($out, []);
                }

                if ($multiple && $table['title'] !== null) {
                    fputcsv($out, [$table['title']]);
                }

                fputcsv($out, array_column($table['columns'], 'label'));

                foreach ([...$table['rows'], ...($table['totals'] !== null ? [$table['totals']] : [])] as $row) {
                    fputcsv($out, array_map(fn (array $column): string => $this->csvValue($row[$column['key']] ?? null, $column['type']), $table['columns']));
                }
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Text that a spreadsheet would run as a formula ("=", "+", "-", "@" first) is prefixed with
     * an apostrophe.
     */
    private function csvValue(mixed $value, string $type): string
    {
        if ($value === null) {
            return '';
        }

        $value = (string) $value;

        if (in_array($type, ['text', 'date'], true) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function xlsx(array $report, string $filename): BinaryFileResponse
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is needed for Excel exports.');
        }

        $path = tempnam(sys_get_temp_dir(), 'report');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $sheets = [];

        foreach ($report['tables'] as $index => $table) {
            $sheets[] = $this->sheetName($table['title'] ?? $report['title'], $index, $sheets);
            $zip->addFromString('xl/worksheets/sheet'.($index + 1).'.xml', $this->sheet($report, $table));
        }

        $overrides = '';
        $sheetList = '';
        $relations = '';

        foreach ($sheets as $index => $sheet) {
            $number = $index + 1;
            $overrides .= "<Override PartName=\"/xl/worksheets/sheet{$number}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $sheetList .= '<sheet name="'.$this->xml($sheet)."\" sheetId=\"{$number}\" r:id=\"rId{$number}\"/>";
            $relations .= "<Relationship Id=\"rId{$number}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$number}.xml\"/>";
        }

        $stylesId = count($sheets) + 1;

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides.'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            ."<sheets>{$sheetList}</sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$relations
            ."<Relationship Id=\"rId{$stylesId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>"
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', $this->styles());
        $zip->close();

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /**
     * Styles: 0 text, 1 bold, 2 money, 3 bold money, 4 percent, 5 bold percent, 6 title.
     */
    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="2"><numFmt numFmtId="164" formatCode="#,##0.00"/><numFmt numFmtId="165" formatCode="0.0&quot;%&quot;"/></numFmts>'
            .'<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="7">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
            .'<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="165" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'</cellXfs></styleSheet>';
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $table
     */
    private function sheet(array $report, array $table): string
    {
        $columns = $table['columns'];
        $rows = [];
        $rows[1] = [$this->cell(0, 1, $report['title'].($table['title'] !== null ? " – {$table['title']}" : ''), 'text', 6)];
        $rows[2] = [$this->cell(0, 2, $this->periodText($report).' · '.$this->settings->get('store_name').' · '.$this->settings->get('currency'), 'text', 0)];
        $header = [];

        foreach ($columns as $index => $column) {
            $header[] = $this->cell($index, 4, $column['label'], 'text', 1);
        }

        $rows[4] = $header;
        $number = 5;

        foreach ([...$table['rows'], ...($table['totals'] !== null ? [$table['totals']] : [])] as $position => $row) {
            $bold = $table['totals'] !== null && $position === count($table['rows']);
            $cells = [];

            foreach ($columns as $index => $column) {
                $cells[] = $this->cell($index, $number, $row[$column['key']] ?? null, $column['type'], $bold ? 1 : 0);
            }

            $rows[$number++] = $cells;
        }

        $xml = '';

        foreach ($rows as $rowNumber => $cells) {
            $xml .= "<row r=\"{$rowNumber}\">".implode('', $cells).'</row>';
        }

        $widths = '';

        foreach ($columns as $index => $column) {
            $longest = max([mb_strlen($column['label']), ...array_map(fn (array $row): int => mb_strlen((string) ($row[$column['key']] ?? '')), array_slice($table['rows'], 0, 500))]);
            $width = min(60, max(8, $longest + 2));
            $widths .= '<col min="'.($index + 1).'" max="'.($index + 1)."\" width=\"{$width}\" customWidth=\"1\"/>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            ."<cols>{$widths}</cols><sheetData>{$xml}</sheetData></worksheet>";
    }

    /**
     * One cell; numbers, money and percentages are real numbers so they can be added up.
     *
     * @param  int  $style  0 normal or 1 bold (money and percent cells pick their own variant); 6 title.
     */
    private function cell(int $column, int $row, mixed $value, string $type, int $style): string
    {
        $reference = $this->columnLetter($column).$row;

        if ($value === null || $value === '') {
            return "<c r=\"{$reference}\"".($style > 0 ? " s=\"{$style}\"" : '').'/>';
        }

        if (in_array($type, ['money', 'number', 'percent'], true) && is_numeric($value)) {
            $numberStyle = match ($type) {
                'money' => $style === 1 ? 3 : 2,
                'percent' => $style === 1 ? 5 : 4,
                default => $style === 1 ? 1 : 0,
            };

            return "<c r=\"{$reference}\" s=\"{$numberStyle}\"><v>".(0 + $value).'</v></c>';
        }

        return "<c r=\"{$reference}\" t=\"inlineStr\"".($style > 0 ? " s=\"{$style}\"" : '').'><is><t xml:space="preserve">'.$this->xml((string) $value).'</t></is></c>';
    }

    private function columnLetter(int $index): string
    {
        $letters = '';

        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $letters = chr(65 + ($index - 1) % 26).$letters;
        }

        return $letters;
    }

    /**
     * A valid, unique sheet name (31 characters, no []:*?/\).
     *
     * @param  list<string>  $taken
     */
    private function sheetName(string $title, int $index, array $taken): string
    {
        $name = Str::limit(trim(preg_replace('/[\[\]:*?\/\\\\]/', ' ', $title) ?? ''), 28, '') ?: 'Sheet';

        return in_array($name, $taken, true) ? Str::limit($name, 25, '').' '.($index + 1) : $name;
    }

    private function xml(string $value): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function pdf(array $report): string
    {
        $pdf = new PdfDocument($report['title'].' report', true);
        $width = $pdf->pageWidth - 2 * self::PDF_MARGIN;
        $pdf->addPage();
        $y = $this->pdfHeader($pdf, $report, $width);

        if ($report['summary'] !== []) {
            $boxWidth = ($width - 8 * (count($report['summary']) - 1)) / count($report['summary']);

            foreach ($report['summary'] as $index => $figure) {
                $x = self::PDF_MARGIN + $index * ($boxWidth + 8);
                $pdf->box($x, $y, $boxWidth, 34);
                $pdf->text($x + 8, $y + 6, strtoupper($figure['label']), 6.5, false, [0.39, 0.45, 0.55]);
                $pdf->text($x + 8, $y + 17, $this->display($figure['value'], $figure['type']), 11, true);
            }

            $y += 48;
        }

        foreach ($report['tables'] as $table) {
            $y = $this->pdfTable($pdf, $report, $table, $y, $width);
            $y += 14;
        }

        foreach ($report['notes'] as $note) {
            foreach ($pdf->wrap($note, $width, 7) as $line) {
                if ($y > $pdf->pageHeight - self::PDF_MARGIN - 10) {
                    $pdf->addPage();
                    $y = $this->pdfHeader($pdf, $report, $width);
                }

                $pdf->text(self::PDF_MARGIN, $y, $line, 7, false, [0.39, 0.45, 0.55]);
                $y += 10;
            }
        }

        return $pdf->output();
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function pdfHeader(PdfDocument $pdf, array $report, float $width): float
    {
        $pdf->text(self::PDF_MARGIN, self::PDF_MARGIN, $report['title'].' report', 15, true);
        $pdf->text(self::PDF_MARGIN, self::PDF_MARGIN, (string) $this->settings->get('store_name'), 10, true, [0.39, 0.45, 0.55], 'right', $width);
        $pdf->text(self::PDF_MARGIN, self::PDF_MARGIN + 20, $this->periodText($report), 8.5, false, [0.39, 0.45, 0.55]);
        $pdf->text(self::PDF_MARGIN, self::PDF_MARGIN + 20, 'Generated '.now()->format('j M Y, H:i'), 8, false, [0.39, 0.45, 0.55], 'right', $width);
        $pdf->line(self::PDF_MARGIN, self::PDF_MARGIN + 34, self::PDF_MARGIN + $width, self::PDF_MARGIN + 34);

        return self::PDF_MARGIN + 44;
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $table
     */
    private function pdfTable(PdfDocument $pdf, array $report, array $table, float $y, float $width): float
    {
        $columns = $table['columns'];
        $rows = $table['rows'];
        $natural = [];

        foreach ($columns as $index => $column) {
            $widest = $pdf->width($column['label'], self::PDF_FONT, true);

            foreach (array_slice([...$rows, ...($table['totals'] !== null ? [$table['totals']] : [])], 0, 300) as $row) {
                $widest = max($widest, $pdf->width($this->display($row[$column['key']] ?? null, $column['type']), self::PDF_FONT, true));
            }

            $natural[$index] = min($widest, 220) + 10;
        }

        $scale = min(1.0, $width / array_sum($natural));
        $widths = array_map(fn (float $natural): float => $natural * $scale, $natural);

        if ($scale >= 1.0) {
            $widths[0] += $width - array_sum($widths);
        }

        $drawHeader = function (float $y) use ($pdf, $columns, $widths, $width, $table): float {
            if ($table['title'] !== null) {
                $pdf->text(self::PDF_MARGIN, $y, $table['title'], 10, true);
                $y += 16;
            }

            $pdf->box(self::PDF_MARGIN, $y - 3, $width, self::PDF_ROW);
            $x = self::PDF_MARGIN;

            foreach ($columns as $index => $column) {
                $pdf->text($x + 4, $y, $this->fit($pdf, $column['label'], $widths[$index] - 8, true), self::PDF_FONT, true, [0.28, 0.33, 0.41], $this->align($column['type']), $widths[$index] - 8);
                $x += $widths[$index];
            }

            return $y + self::PDF_ROW;
        };

        if ($y > $pdf->pageHeight - self::PDF_MARGIN - 3 * self::PDF_ROW) {
            $pdf->addPage();
            $y = $this->pdfHeader($pdf, $report, $width);
        }

        $y = $drawHeader($y);
        $all = [...$rows, ...($table['totals'] !== null ? [$table['totals']] : [])];

        if ($rows === []) {
            $pdf->text(self::PDF_MARGIN + 4, $y, 'Nothing to show for this period.', self::PDF_FONT, false, [0.39, 0.45, 0.55]);

            return $y + self::PDF_ROW;
        }

        foreach ($all as $position => $row) {
            if ($y > $pdf->pageHeight - self::PDF_MARGIN - self::PDF_ROW) {
                $pdf->addPage();
                $y = $drawHeader($this->pdfHeader($pdf, $report, $width));
            }

            $isTotal = $table['totals'] !== null && $position === count($rows);

            if ($isTotal) {
                $pdf->line(self::PDF_MARGIN, $y - 3, self::PDF_MARGIN + $width, $y - 3, 0.5, 0.8);
            }

            $x = self::PDF_MARGIN;

            foreach ($columns as $index => $column) {
                $text = $this->fit($pdf, $this->display($row[$column['key']] ?? null, $column['type']), $widths[$index] - 8, $isTotal);
                $pdf->text($x + 4, $y, $text, self::PDF_FONT, $isTotal, [0.12, 0.16, 0.23], $this->align($column['type']), $widths[$index] - 8);
                $x += $widths[$index];
            }

            $y += self::PDF_ROW;

            if (! $isTotal) {
                $pdf->line(self::PDF_MARGIN, $y - 3.5, self::PDF_MARGIN + $width, $y - 3.5, 0.92, 0.4);
            }
        }

        return $y;
    }

    /**
     * Shorten text with "…" until it fits.
     */
    private function fit(PdfDocument $pdf, string $text, float $width, bool $bold): string
    {
        if ($pdf->width($text, self::PDF_FONT, $bold) <= $width) {
            return $text;
        }

        while ($text !== '' && $pdf->width($text.'...', self::PDF_FONT, $bold) > $width) {
            $text = mb_substr($text, 0, -1);
        }

        return $text.'...';
    }

    private function align(string $type): string
    {
        return in_array($type, ['money', 'number', 'percent'], true) ? 'right' : 'left';
    }

    private function display(mixed $value, string $type): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($type) {
            'money' => is_numeric($value) ? $this->settings->formatMoney($value) : (string) $value,
            'percent' => is_numeric($value) ? rtrim(rtrim(number_format((float) $value, 1), '0'), '.').'%' : (string) $value,
            'number' => is_numeric($value) ? number_format((float) $value) : (string) $value,
            default => (string) $value,
        };
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function periodText(array $report): string
    {
        $period = new ReportPeriod(
            Carbon::parse($report['period']['from']),
            Carbon::parse($report['period']['to']),
            $report['period']['group'],
        );

        return $report['key'] === 'low-stock' ? 'Stock as of '.now()->format('j M Y') : $period->description();
    }
}
