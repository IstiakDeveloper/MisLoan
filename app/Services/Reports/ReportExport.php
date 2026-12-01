<?php

namespace App\Services\Reports;

use DateTimeImmutable;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportExport
{
    public function response(array $report, string $format)
    {
        $report['landscape'] = count($report['columns']) >= 8;
        $headers = ['Cache-Control' => 'private, no-store'];
        if ($format === 'pdf') {
            return response($this->pdf($report), 200, $headers + ['Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$report['filename'].'.pdf"']);
        }
        $report['grid'] = $this->grid($report);
        if ($format === 'excel') {
            return response()->streamDownload(function () use ($report) {
                $book = $this->workbook($report);
                try {
                    (new Xlsx($book))->save('php://output');
                } finally {
                    $book->disconnectWorksheets();
                }
            }, $report['filename'].'.xlsx', $headers + ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }
        if ($format === 'print' && isset($report['detail_count'])) {
            $report['sections'] = $this->printSections($report['grid']);
        }
        $html = view('reports.operational', $report + ['autoPrint' => $format === 'print'])->render();
        return response($html, 200, $headers + ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    private function pdf(array $report): string
    {
        $pdf = new Mpdf(['format' => $report['landscape'] ? 'A4-L' : 'A4', 'default_font' => 'freeserif',
            'autoScriptToLang' => true, 'autoLangToFont' => true, 'tempDir' => storage_path('framework/cache/report-pdf')]);
        $pdf->SetTitle($report['title']);
        $pdf->SetFooter('{PAGENO} / {nbpg}');
        // mPDF retains all cells until a table closes. Finish each batch before rendering the next.
        $rows = $report['rows'];
        $note = $report['note'] ?? null;
        $size = 150;
        $count = $report['detail_count'] ?? count($rows);
        for ($offset = 0; $offset < max(1, $count); $offset += $size) {
            $report['rows'] = isset($report['detail_count'])
                ? AppRegistrationTable::window($rows, $offset, $size)
                : array_slice($rows, $offset, $size);
            $report['grid'] = $this->grid($report);
            if (isset($report['detail_count'])) {
                $report['sections'] = $this->printSections($report['grid']);
            }
            $report['note'] = $offset + $size >= $count ? $note : null;
            $html = view('reports.operational', $report)->render();
            if ($offset === 0) {
                preg_match('~<style>(.*?)</style>~s', $html, $style);
                $pdf->WriteHTML($style[1], HTMLParserMode::HEADER_CSS);
            } else {
                $pdf->AddPage();
            }
            preg_match('~<body>(.*)</body>~s', $html, $body);
            $pdf->WriteHTML($body[1], HTMLParserMode::HTML_BODY);
        }
        return $pdf->OutputBinaryData();
    }

    /** Keep each location's heading with its columns on subsequent printed pages. */
    private function printSections(array $grid): array
    {
        $sections = [];
        $headings = [];
        $body = [];
        foreach ($grid as $row) {
            if ($row['kind'] === 'group') {
                if ($body) {
                    $sections[] = ['headings' => $headings, 'body' => $body];
                    $headings = [];
                    $body = [];
                }
                $headings[] = $row['cells'][0]['value'];
            } else {
                $body[] = $row;
            }
        }
        $sections[] = ['headings' => $headings, 'body' => $body];
        return $sections;
    }

    private function grid(array $report): array
    {
        $grid = [];
        $keys = array_keys($report['columns']);
        foreach ($report['rows'] as $row) {
            $values = $row['values'] ?? [];
            $cells = [];
            $skip = 0;
            if (isset($row['label'])) {
                while ($skip < count($keys) && ! array_key_exists($keys[$skip], $values)) {
                    $skip++;
                }
                $cells[] = ['value' => $row['label'], 'type' => 'text', 'span' => max(1, $skip)];
            }
            foreach (array_slice($keys, $skip) as $key) {
                $value = $values[$key] ?? null;
                $type = match (true) {
                    in_array($key, $report['amounts'], true) => 'money',
                    in_array($key, $report['percentages'] ?? [], true) => 'percent',
                    in_array($key, ['date', 'first', 'sent_date'], true) => 'date',
                    is_int($value) => 'integer',
                    default => 'text',
                };
                $cells[] = ['value' => $value, 'type' => $type, 'span' => 1, 'link' => $row['links'][$key] ?? null];
            }
            $grid[] = ['kind' => $row['kind'], 'cells' => $cells];
        }
        if (! $grid) {
            $grid[] = ['kind' => 'empty', 'cells' => [['value' => 'No records for the selected filters.', 'type' => 'text', 'span' => count($keys)]]];
        }

        return $grid;
    }

    private function workbook(array $report): Spreadsheet
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Report');
        $n = count($report['columns']);
        $last = Coordinate::stringFromColumnIndex($n);
        $head = [$report['organization'], 'Office: '.$report['office'], $report['title'], 'Reporting date: '.$report['period'].'    Print date: '.$report['printed']];
        foreach ($report['metadata'] as $key => $value) {
            $head[] = $key.': '.$value;
        }
        foreach ($head as $i => $text) {
            $r = $i + 1;
            $sheet->mergeCells("A$r:$last$r")->setCellValueExplicit("A$r", $text, DataType::TYPE_STRING);
        }
        $sheet->getStyle('A1:A3')->getAlignment()->setHorizontal('center');
        $sheet->getStyle('A3')->getFont()->setBold(true)->setUnderline(true);
        $r = count($head) + 2;
        $headingRow = $r;
        $sheet->fromArray(array_values($report['columns']), null, "A$r");
        $sheet->getStyle("A$r:$last$r")->getFont()->setBold(true);
        $sheet->freezePane('A'.($r + 1));
        foreach ($report['grid'] as $row) {
            $r++;
            $c = 1;
            foreach ($row['cells'] as $cell) {
                $addr = Coordinate::stringFromColumnIndex($c).$r;
                $c += $cell['span'];
                if ($cell['span'] > 1) {
                    $sheet->mergeCells($addr.':'.Coordinate::stringFromColumnIndex($c - 1).$r);
                }
                $v = $cell['value'];
                if ($v === null) {
                    continue;
                }
                if (in_array($cell['type'], ['money', 'integer', 'percent'], true)) {
                    $sheet->setCellValueExplicit($addr, $cell['type'] === 'money' ? $v / 100 : $v, DataType::TYPE_NUMERIC);
                    if ($cell['type'] === 'money') {
                        $sheet->getStyle($addr)->getNumberFormat()->setFormatCode('#,##0.00');
                    } elseif ($cell['type'] === 'percent') {
                        $sheet->getStyle($addr)->getNumberFormat()->setFormatCode('0.00%');
                    }
                } elseif ($cell['type'] === 'date') {
                    $sheet->setCellValue($addr, Date::PHPToExcel(new DateTimeImmutable($v)));
                    $sheet->getStyle($addr)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                } else {
                    $sheet->setCellValueExplicit($addr, (string) $v, DataType::TYPE_STRING);
                }
            }
            if ($row['kind'] !== 'data') {
                $sheet->getStyle("A$r:$last$r")->getFont()->setBold(true);
            }
        }
        for ($c = 1; $c <= $n; $c++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
        }
        $sheet->getStyle("A$headingRow:$last$r")->getBorders()->getAllBorders()->setBorderStyle('thin');
        if (! empty($report['note'])) {
            $r += 2;
            $sheet->mergeCells("A$r:$last$r")->setCellValueExplicit("A$r", $report['note'], DataType::TYPE_STRING);
            $sheet->getStyle("A$r")->getAlignment()->setWrapText(true);
            $sheet->getRowDimension($r)->setRowHeight(65);
        }
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headingRow, $headingRow)
            ->setOrientation($report['landscape'] ? 'landscape' : 'portrait')->setPaperSize(9)->setFitToWidth(1)->setFitToHeight(0);

        return $book;
    }
}
