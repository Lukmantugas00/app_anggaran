<?php

namespace App\Http\Controllers\Api;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Writes RecapReport definitions to an .xlsx workbook: title block, filter info, a frozen
 * header with auto filter, Rupiah/percent/date formats, a total row and a per-status summary.
 */
class RecapExcel
{
    public const RUPIAH = '"Rp" #,##0;[Red]-"Rp" #,##0';

    public const PERCENT = '0.00"%";[Red]-0.00"%"';

    public const DATE = 'dd/mm/yyyy hh:mm';

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, string>  $identity
     */
    public static function build(array $report, array $identity, string $userName): Spreadsheet
    {
        return self::buildMany([$report], $identity, $userName);
    }

    /**
     * @param  array<int, array<string, mixed>>  $reports
     * @param  array<string, string>  $identity
     */
    public static function buildMany(array $reports, array $identity, string $userName): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setCreator($identity['aplikasi'])->setTitle($reports[0]['title'] ?? 'Laporan');

        foreach (array_values($reports) as $index => $report) {
            $sheet = $index === 0 ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
            $sheetName = $report['sheet_title'] ?? $report['title'];
            $sheet->setTitle(self::sheetTitle($sheetName, $spreadsheet, $sheet));
            self::fillSheet($sheet, $report, $identity, $userName);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    protected static function sheetTitle(string $name, Spreadsheet $spreadsheet, Worksheet $current): string
    {
        $base = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $name) ?: 'Sheet', 0, 31);
        $title = $base;
        $n = 2;
        while (self::titleUsedByOther($spreadsheet, $title, $current)) {
            $suffix = ' '.$n;
            $title = mb_substr($base, 0, 31 - mb_strlen($suffix)).$suffix;
            $n++;
        }

        return $title;
    }

    protected static function titleUsedByOther(Spreadsheet $spreadsheet, string $title, Worksheet $current): bool
    {
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            if ($sheet !== $current && strcasecmp($sheet->getTitle(), $title) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, string>  $identity
     */
    protected static function fillSheet(Worksheet $sheet, array $report, array $identity, string $userName): void
    {
        if (($report['kind'] ?? null) === 'prioritas_matrix') {
            self::fillPrioritasMatrixSheet($sheet, $report, $identity, $userName);

            return;
        }

        if (($report['kind'] ?? null) === 'sinkronisasi') {
            self::fillSinkronisasiSheet($sheet, $report, $identity, $userName);

            return;
        }

        $columns = $report['columns'];
        $lastCol = Coordinate::stringFromColumnIndex(count($columns));

        // Kop surat (logo + identitas instansi)
        $row = 1;
        $sheet->getRowDimension(1)->setRowHeight(18);
        $sheet->getRowDimension(2)->setRowHeight(18);
        $sheet->getRowDimension(3)->setRowHeight(14);

        $kopLines = [
            [mb_strtoupper((string) ($identity['kop_line1'] ?? $identity['instansi'])), 13, true],
            [mb_strtoupper((string) ($identity['kop_line2'] ?? '')), 13, true],
            [(string) ($identity['kop_line3'] ?? ''), 9, false],
        ];
        foreach ($kopLines as [$text, $size, $bold]) {
            if ($text === '' && $row === 2) {
                $row++;

                continue;
            }
            $sheet->setCellValue("A{$row}", $text);
            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
            $sheet->getStyle("A{$row}")->getFont()->setBold($bold)->setSize($size);
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $row++;
        }

        if (! empty($identity['logo_path']) && is_file($identity['logo_path'])) {
            $drawing = new Drawing;
            $drawing->setName('Logo');
            $drawing->setPath($identity['logo_path']);
            $drawing->setHeight(58);
            $drawing->setCoordinates('A1');
            $drawing->setOffsetX(4);
            $drawing->setOffsetY(2);
            $drawing->setWorksheet($sheet);
        }

        // Garis kop
        $sheet->getStyle("A3:{$lastCol}3")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE)->getColor()->setRGB('0F172A');

        // Judul laporan
        $row = 5;
        $sheet->setCellValue("A{$row}", mb_strtoupper($report['title']));
        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $row++;

        if (($report['subtitle'] ?? '') !== '') {
            $sheet->setCellValue("A{$row}", $report['subtitle']);
            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
            $sheet->getStyle("A{$row}")->getFont()->setSize(9);
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $row++;
        }

        $row++;
        foreach ($report['filters'] as $label => $value) {
            // Label and value share one cell so the text can overflow the narrow "No" column.
            $sheet->setCellValueExplicit("A{$row}", "{$label}: {$value}", DataType::TYPE_STRING);
            $row++;
        }
        $sheet->setCellValue("A{$row}", 'Dibuat: '.now()->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB oleh '.$userName);
        $row += 2;

        // Header
        $headerRow = $row;
        foreach ($columns as $i => $col) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1).$headerRow, $col['label']);
        }
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F213E']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        // Data
        $row = $headerRow + 1;
        $firstData = $row;
        $maxLen = array_fill(0, count($columns), 0);
        foreach ($report['rows'] as $data) {
            foreach ($columns as $i => $col) {
                $value = $data[$col['key']] ?? null;
                self::write($sheet, Coordinate::stringFromColumnIndex($i + 1).$row, $value, $col['type']);
                if ($col['type'] === 'text') {
                    $len = mb_strlen((string) ($value ?? ''));
                    if ($len > $maxLen[$i]) {
                        $maxLen[$i] = $len;
                    }
                }
            }
            if (($data['depth'] ?? null) === 0 || ($data['depth'] ?? null) === 1) {
                $sheet->getStyle("A{$row}:{$lastCol}{$row}")->getFont()->setBold(true);
            }
            $row++;
        }
        $lastData = max($firstData, $row - 1);

        // Total row
        $totalRow = $row;
        $sheet->setCellValue("A{$totalRow}", $report['totals_label']);
        foreach ($columns as $i => $col) {
            if ($i > 0 && array_key_exists($col['key'], $report['totals'])) {
                self::write($sheet, Coordinate::stringFromColumnIndex($i + 1).$totalRow, $report['totals'][$col['key']], $col['type']);
            }
        }
        $sheet->getStyle("A{$totalRow}:{$lastCol}{$totalRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
        ]);
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$totalRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('CBD5E1');

        // Per-status summary (always labelled separately)
        $row = $totalRow + 2;
        $sheet->setCellValue("A{$row}", 'Ringkasan per status (pagu Subkegiatan, tanpa filter status)');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;
        foreach (['Status', 'Jumlah Usulan', 'KUA-PPAS', 'RAPBD Perubahan'] as $i => $label) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1).$row, $label);
        }
        $sheet->getStyle("A{$row}:D{$row}")->getFont()->setBold(true);
        foreach (RecapQuery::printableSummary($report['status_summary']) as $status => $s) {
            $row++;
            $sheet->setCellValue("A{$row}", $status);
            $sheet->setCellValue("B{$row}", $s['jumlah']);
            self::write($sheet, "C{$row}", $s['kua_ppas'], 'rupiah');
            self::write($sheet, "D{$row}", $s['rapbd_perubahan'], 'rupiah');
        }
        $row += 2;
        foreach ($report['notes'] as $note) {
            $sheet->setCellValue("A{$row}", 'Catatan: '.$note);
            $sheet->getStyle("A{$row}")->getFont()->setItalic(true)->setSize(9);
            $row++;
        }

        // Signature block
        $row += 2;
        $sigStartIdx = max(1, count($columns) - 3); // 1-based column index
        $sigEndIdx = count($columns);
        $sigStart = Coordinate::stringFromColumnIndex($sigStartIdx);
        $sigEnd = Coordinate::stringFromColumnIndex($sigEndIdx);
        $sigLines = [
            ['Mengetahui,', false],
            ['Ketua Tim Anggaran Pemerintah Daerah', true],
            ['', false],
            ['Pejabat Penandatangan', true],
            ['NIP. ........................................', false],
        ];
        foreach ($sigLines as [$text, $bold]) {
            if ($sigStart !== $sigEnd) {
                $sheet->mergeCells("{$sigStart}{$row}:{$sigEnd}{$row}");
            }
            $sheet->setCellValue("{$sigStart}{$row}", $text);
            $sheet->getStyle("{$sigStart}{$row}:{$sigEnd}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("{$sigStart}{$row}")->getFont()->setBold($bold)->setSize(10);
            if ($text === 'Pejabat Penandatangan') {
                $sheet->getStyle("{$sigStart}{$row}:{$sigEnd}{$row}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('64748B');
            }
            $row++;
        }

        // Layout
        $sheet->freezePane('A'.($headerRow + 1));
        $sheet->setAutoFilter("A{$headerRow}:{$lastCol}{$lastData}");
        foreach ($columns as $i => $col) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $width = match ($col['type']) {
                'rupiah' => 22,
                'pct', 'int', 'number' => max(10, mb_strlen($col['label']) + 2),
                'date' => 18,
                default => min(60, max(12, mb_strlen($col['label']) + 4)),
            };
            if ($col['type'] === 'text') {
                $width = min(60, max($width, ($maxLen[$i] ?? 0) + 2));
            }
            $sheet->getColumnDimension($letter)->setWidth($width);
        }
        $sheet->getStyle("A{$firstData}:{$lastCol}{$lastData}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        $sheet->getPageSetup()->setOrientation($report['orientation'])->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);
    }

    /**
     * Matrix layout for prioritas reports (matches "daftar tindak lanjut" reference):
     * Row1: NO | NAMA SKPD | PRIORITAS ... TAHUN (merged over priority cols) | JUMLAH
     * Row2: (merged)        | priority names...                              | (merged)
     * Row3: (merged)        | 1..n                                          | (merged)
     *
     * @param  array<string, mixed>  $report
     * @param  array<string, string>  $identity
     */
    protected static function fillPrioritasMatrixSheet(Worksheet $sheet, array $report, array $identity, string $userName): void
    {
        $priorities = $report['matrix_priorities'] ?? [];
        $priorityCount = count($priorities);
        // Columns: A=NO, B=NAMA SKPD, C..(C+priorityCount-1)=priorities, last=JUMLAH
        $lastColIdx = 2 + $priorityCount + 1;
        $lastCol = Coordinate::stringFromColumnIndex($lastColIdx);
        $firstPriCol = Coordinate::stringFromColumnIndex(3);
        $lastPriCol = Coordinate::stringFromColumnIndex(2 + $priorityCount);
        $jumlahCol = Coordinate::stringFromColumnIndex($lastColIdx);

        // Kop surat
        $row = 1;
        $sheet->getRowDimension(1)->setRowHeight(18);
        $sheet->getRowDimension(2)->setRowHeight(18);
        $sheet->getRowDimension(3)->setRowHeight(14);

        $kopLines = [
            [mb_strtoupper((string) ($identity['kop_line1'] ?? $identity['instansi'])), 13, true],
            [mb_strtoupper((string) ($identity['kop_line2'] ?? '')), 13, true],
            [(string) ($identity['kop_line3'] ?? ''), 9, false],
        ];
        foreach ($kopLines as [$text, $size, $bold]) {
            if ($text === '' && $row === 2) {
                $row++;

                continue;
            }
            $sheet->setCellValue("A{$row}", $text);
            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
            $sheet->getStyle("A{$row}")->getFont()->setBold($bold)->setSize($size);
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $row++;
        }

        if (! empty($identity['logo_path']) && is_file($identity['logo_path'])) {
            $drawing = new Drawing;
            $drawing->setName('Logo');
            $drawing->setPath($identity['logo_path']);
            $drawing->setHeight(58);
            $drawing->setCoordinates('A1');
            $drawing->setOffsetX(4);
            $drawing->setOffsetY(2);
            $drawing->setWorksheet($sheet);
        }

        $sheet->getStyle("A3:{$lastCol}3")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE)->getColor()->setRGB('0F172A');

        // Title
        $row = 5;
        $sheet->setCellValue("A{$row}", mb_strtoupper((string) $report['title']));
        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $row += 2;

        foreach ($report['filters'] as $label => $value) {
            $sheet->setCellValueExplicit("A{$row}", "{$label}: {$value}", DataType::TYPE_STRING);
            $row++;
        }
        $sheet->setCellValue("A{$row}", 'Dibuat: '.now()->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB oleh '.$userName);
        $row += 2;

        // Matrix header (3 rows like reference)
        $h1 = $row;
        $h2 = $row + 1;
        $h3 = $row + 2;

        // Row 1
        $sheet->setCellValue("A{$h1}", 'NO');
        $sheet->setCellValue("B{$h1}", 'NAMA SKPD');
        $sheet->setCellValue("{$firstPriCol}{$h1}", (string) ($report['matrix_group_label'] ?? mb_strtoupper((string) $report['title'])));
        if ($priorityCount > 0) {
            $sheet->mergeCells("{$firstPriCol}{$h1}:{$lastPriCol}{$h1}");
        }
        $sheet->setCellValue("{$jumlahCol}{$h1}", 'JUMLAH');

        // Row 2: priority names
        foreach ($priorities as $i => $p) {
            $col = Coordinate::stringFromColumnIndex(3 + $i);
            $sheet->setCellValue("{$col}{$h2}", $p['label']);
            $sheet->setCellValue("{$col}{$h3}", $i + 1);
        }

        // Merge A/B/JUMLAH vertically across header rows
        $sheet->mergeCells("A{$h1}:A{$h3}");
        $sheet->mergeCells("B{$h1}:B{$h3}");
        $sheet->mergeCells("{$jumlahCol}{$h1}:{$jumlahCol}{$h3}");

        $headerStyle = [
            'font' => ['bold' => true, 'size' => 9],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9E2F3']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '7F7F7F']]],
        ];
        $sheet->getStyle("A{$h1}:{$lastCol}{$h3}")->applyFromArray($headerStyle);
        $sheet->getStyle("B{$h1}:B{$h3}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getRowDimension($h1)->setRowHeight(18);
        $sheet->getRowDimension($h2)->setRowHeight(34);
        $sheet->getRowDimension($h3)->setRowHeight(16);

        // Data
        $row = $h3 + 1;
        $firstData = $row;
        $maxName = 10;
        foreach ($report['rows'] as $data) {
            $sheet->setCellValue("A{$row}", $data['no'] ?? '');
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $name = (string) ($data['nama_skpd'] ?? '');
            $sheet->setCellValueExplicit("B{$row}", $name, DataType::TYPE_STRING);
            $maxName = max($maxName, mb_strlen($name));

            foreach ($priorities as $i => $p) {
                $col = Coordinate::stringFromColumnIndex(3 + $i);
                $val = $data['p_'.$p['id']] ?? null;
                if ($val !== null && (int) $val !== 0) {
                    $sheet->setCellValueExplicit("{$col}{$row}", (int) $val, DataType::TYPE_NUMERIC);
                    $sheet->getStyle("{$col}{$row}")->getNumberFormat()->setFormatCode('#,##0');
                }
            }

            $jumlah = $data['jumlah'] ?? null;
            if ($jumlah !== null && (int) $jumlah !== 0) {
                $sheet->setCellValueExplicit("{$jumlahCol}{$row}", (int) $jumlah, DataType::TYPE_NUMERIC);
                $sheet->getStyle("{$jumlahCol}{$row}")->getNumberFormat()->setFormatCode('#,##0');
            }
            $row++;
        }
        $lastData = max($firstData, $row - 1);

        // Total row
        $totalRow = $row;
        $sheet->setCellValue("A{$totalRow}", '');
        $sheet->setCellValue("B{$totalRow}", 'JUMLAH');
        $sheet->getStyle("B{$totalRow}")->getFont()->setBold(true);
        foreach ($priorities as $i => $p) {
            $col = Coordinate::stringFromColumnIndex(3 + $i);
            $val = $report['totals']['p_'.$p['id']] ?? 0;
            $sheet->setCellValueExplicit("{$col}{$totalRow}", (int) $val, DataType::TYPE_NUMERIC);
            $sheet->getStyle("{$col}{$totalRow}")->getNumberFormat()->setFormatCode('#,##0');
        }
        $sheet->setCellValueExplicit("{$jumlahCol}{$totalRow}", (int) ($report['totals']['jumlah'] ?? 0), DataType::TYPE_NUMERIC);
        $sheet->getStyle("{$jumlahCol}{$totalRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("A{$totalRow}:{$lastCol}{$totalRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FDE9D9']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '7F7F7F']]],
        ]);

        $sheet->getStyle("A{$firstData}:{$lastCol}{$lastData}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('BFBFBF');
        $sheet->getStyle("A{$firstData}:A{$lastData}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("C{$firstData}:{$lastCol}{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // Status summary
        $row = $totalRow + 2;
        $sheet->setCellValue("A{$row}", 'Ringkasan per status (pagu Subkegiatan, tanpa filter status)');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;
        foreach (['Status', 'Jumlah Usulan', 'KUA-PPAS', 'RAPBD Perubahan'] as $i => $label) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1).$row, $label);
        }
        $sheet->getStyle("A{$row}:D{$row}")->getFont()->setBold(true);
        foreach (RecapQuery::printableSummary($report['status_summary']) as $status => $s) {
            $row++;
            $sheet->setCellValue("A{$row}", $status);
            $sheet->setCellValue("B{$row}", $s['jumlah']);
            self::write($sheet, "C{$row}", $s['kua_ppas'], 'rupiah');
            self::write($sheet, "D{$row}", $s['rapbd_perubahan'], 'rupiah');
        }

        // Signature
        $row += 3;
        $sigStartIdx = max(1, $lastColIdx - 2);
        $sigStart = Coordinate::stringFromColumnIndex($sigStartIdx);
        $sigEnd = $lastCol;
        $sigLines = [
            ['Mengetahui,', false],
            ['Ketua Tim Anggaran Pemerintah Daerah', true],
            ['', false],
            ['Pejabat Penandatangan', true],
            ['NIP. ........................................', false],
        ];
        foreach ($sigLines as [$text, $bold]) {
            if ($sigStart !== $sigEnd) {
                $sheet->mergeCells("{$sigStart}{$row}:{$sigEnd}{$row}");
            }
            $sheet->setCellValue("{$sigStart}{$row}", $text);
            $sheet->getStyle("{$sigStart}{$row}:{$sigEnd}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("{$sigStart}{$row}")->getFont()->setBold($bold)->setSize(10);
            if ($text === 'Pejabat Penandatangan') {
                $sheet->getStyle("{$sigStart}{$row}:{$sigEnd}{$row}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('64748B');
            }
            $row++;
        }

        // Layout
        $sheet->freezePane('C'.($h3 + 1));
        $sheet->setAutoFilter("A{$h3}:{$lastCol}{$lastData}");
        $sheet->getColumnDimension('A')->setWidth(5);
        $sheet->getColumnDimension('B')->setWidth(min(60, max(28, $maxName + 2)));
        foreach ($priorities as $i => $p) {
            $col = Coordinate::stringFromColumnIndex(3 + $i);
            $sheet->getColumnDimension($col)->setWidth(18);
        }
        $sheet->getColumnDimension($jumlahCol)->setWidth(20);
        $sheet->getStyle("B{$firstData}:B{$lastData}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        $sheet->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($h1, $h3);
    }

    /**
     * Sinkronisasi RAPBD layout (matches "daftar tindak lanjut.xlsx" sheet Sinkronisasi).
     * 3-row grouped header: No/Prioritas/Program-Kegiatan-Sub+indikator (single cols) + PAGU KUA PPAS group + PAGU RAPBD (RKA) group + SKPD Pelaksana + Keterangan.
     *
     * @param  array<string, mixed>  $report
     * @param  array<string, string>  $identity
     */
    protected static function fillSinkronisasiSheet(Worksheet $sheet, array $report, array $identity, string $userName): void
    {
        $columns = $report['columns'];
        $lastColIdx = count($columns);
        $lastCol = Coordinate::stringFromColumnIndex($lastColIdx);

        // Kop surat
        $row = 1;
        $sheet->getRowDimension(1)->setRowHeight(18);
        $sheet->getRowDimension(2)->setRowHeight(18);
        $sheet->getRowDimension(3)->setRowHeight(14);

        $kopLines = [
            [mb_strtoupper((string) ($identity['kop_line1'] ?? $identity['instansi'])), 13, true],
            [mb_strtoupper((string) ($identity['kop_line2'] ?? '')), 13, true],
            [(string) ($identity['kop_line3'] ?? ''), 9, false],
        ];
        foreach ($kopLines as [$text, $size, $bold]) {
            if ($text === '' && $row === 2) {
                $row++;

                continue;
            }
            $sheet->setCellValue("A{$row}", $text);
            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
            $sheet->getStyle("A{$row}")->getFont()->setBold($bold)->setSize($size);
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $row++;
        }

        if (! empty($identity['logo_path']) && is_file($identity['logo_path'])) {
            $drawing = new Drawing;
            $drawing->setName('Logo');
            $drawing->setPath($identity['logo_path']);
            $drawing->setHeight(58);
            $drawing->setCoordinates('A1');
            $drawing->setOffsetX(4);
            $drawing->setOffsetY(2);
            $drawing->setWorksheet($sheet);
        }
        $sheet->getStyle("A3:{$lastCol}3")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE)->getColor()->setRGB('0F172A');

        // Title
        $row = 5;
        $sheet->setCellValue("A{$row}", mb_strtoupper((string) $report['title']));
        $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
        $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $row++;
        if (($report['subtitle'] ?? '') !== '') {
            $sheet->setCellValue("A{$row}", (string) $report['subtitle']);
            $sheet->mergeCells("A{$row}:{$lastCol}{$row}");
            $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(10);
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $row++;
        }
        $row++;

        foreach ($report['filters'] as $label => $value) {
            $sheet->setCellValueExplicit("A{$row}", "{$label}: {$value}", DataType::TYPE_STRING);
            $row++;
        }
        $sheet->setCellValue("A{$row}", 'Dibuat: '.now()->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB oleh '.$userName);
        $row += 2;

        // Grouped header (3 rows)
        $h1 = $row;
        $h2 = $row + 1;
        $h3 = $row + 2;

        // Map key -> column index (1-based)
        $keyIndex = [];
        foreach ($columns as $i => $col) {
            $keyIndex[$col['key']] = $i + 1;
        }

        $groupedKeys = [];
        foreach (($report['header_groups'] ?? []) as $group) {
            foreach ($group['keys'] as $k) {
                $groupedKeys[$k] = true;
            }
        }

        // Write single (non-grouped) headers vertically merged across h1-h3
        foreach ($columns as $i => $col) {
            if (isset($groupedKeys[$col['key']])) {
                continue;
            }
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$letter}{$h1}", $col['label']);
            $sheet->mergeCells("{$letter}{$h1}:{$letter}{$h3}");
        }

        // Write grouped headers
        foreach (($report['header_groups'] ?? []) as $group) {
            $keys = $group['keys'];
            $firstIdx = $keyIndex[$keys[0]] ?? null;
            $lastIdx = $keyIndex[$keys[count($keys) - 1]] ?? null;
            if ($firstIdx === null || $lastIdx === null) {
                continue;
            }
            $firstLetter = Coordinate::stringFromColumnIndex($firstIdx);
            $lastLetter = Coordinate::stringFromColumnIndex($lastIdx);
            $sheet->setCellValue("{$firstLetter}{$h1}", $group['label']);
            $sheet->mergeCells("{$firstLetter}{$h1}:{$lastLetter}{$h1}");

            foreach ($keys as $j => $key) {
                $idx = $keyIndex[$key] ?? null;
                if ($idx === null) {
                    continue;
                }
                $letter = Coordinate::stringFromColumnIndex($idx);
                $sub = $group['sublabels'][$j] ?? $columns[$idx - 1]['label'];
                $sheet->setCellValue("{$letter}{$h2}", $sub);
                $sheet->setCellValue("{$letter}{$h3}", $idx); // column number
            }
        }

        // Number row for non-grouped columns
        foreach ($columns as $i => $col) {
            if (isset($groupedKeys[$col['key']])) {
                continue;
            }
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$letter}{$h3}", '('.($i + 1).')');
        }

        $headerStyle = [
            'font' => ['bold' => true, 'size' => 8],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9E2F3']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '7F7F7F']]],
        ];
        $sheet->getStyle("A{$h1}:{$lastCol}{$h3}")->applyFromArray($headerStyle);
        $sheet->getRowDimension($h1)->setRowHeight(20);
        $sheet->getRowDimension($h2)->setRowHeight(18);
        $sheet->getRowDimension($h3)->setRowHeight(16);

        // Data
        $row = $h3 + 1;
        $firstData = $row;
        $maxLen = array_fill(0, count($columns), 0);
        foreach ($report['rows'] as $data) {
            foreach ($columns as $i => $col) {
                $value = $data[$col['key']] ?? null;
                $letter = Coordinate::stringFromColumnIndex($i + 1);
                self::write($sheet, "{$letter}{$row}", $value, $col['type']);
                if (in_array($col['type'], ['text', 'string'], true) || $col['type'] === null) {
                    $len = mb_strlen((string) ($value ?? ''));
                    if ($len > $maxLen[$i]) {
                        $maxLen[$i] = $len;
                    }
                }
            }
            $row++;
        }
        $lastData = max($firstData, $row - 1);

        // Total row
        $totalRow = $row;
        $sheet->setCellValue("A{$totalRow}", $report['totals_label'] ?? 'TOTAL');
        foreach ($columns as $i => $col) {
            if ($i > 0 && array_key_exists($col['key'], $report['totals'] ?? [])) {
                self::write($sheet, Coordinate::stringFromColumnIndex($i + 1).$totalRow, $report['totals'][$col['key']], $col['type']);
            }
        }
        $sheet->getStyle("A{$totalRow}:{$lastCol}{$totalRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FDE9D9']],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '7F7F7F']]],
        ]);

        $sheet->getStyle("A{$firstData}:{$lastCol}{$lastData}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('BFBFBF');
        $sheet->getStyle("A{$firstData}:{$lastCol}{$lastData}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);

        // Status summary
        $row = $totalRow + 2;
        $sheet->setCellValue("A{$row}", 'Ringkasan per status (pagu Subkegiatan, tanpa filter status)');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;
        foreach (['Status', 'Jumlah Usulan', 'KUA-PPAS', 'RAPBD Perubahan'] as $i => $label) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1).$row, $label);
        }
        $sheet->getStyle("A{$row}:D{$row}")->getFont()->setBold(true);
        foreach (RecapQuery::printableSummary($report['status_summary']) as $status => $s) {
            $row++;
            $sheet->setCellValue("A{$row}", $status);
            $sheet->setCellValue("B{$row}", $s['jumlah']);
            self::write($sheet, "C{$row}", $s['kua_ppas'], 'rupiah');
            self::write($sheet, "D{$row}", $s['rapbd_perubahan'], 'rupiah');
        }

        // Signature
        $row += 3;
        $sigStartIdx = max(1, $lastColIdx - 3);
        $sigStart = Coordinate::stringFromColumnIndex($sigStartIdx);
        $sigEnd = $lastCol;
        $sigLines = [
            ['Mengetahui,', false],
            ['Ketua Tim Anggaran Pemerintah Daerah', true],
            ['', false],
            ['Pejabat Penandatangan', true],
            ['NIP. ........................................', false],
        ];
        foreach ($sigLines as [$text, $bold]) {
            if ($sigStart !== $sigEnd) {
                $sheet->mergeCells("{$sigStart}{$row}:{$sigEnd}{$row}");
            }
            $sheet->setCellValue("{$sigStart}{$row}", $text);
            $sheet->getStyle("{$sigStart}{$row}:{$sigEnd}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("{$sigStart}{$row}")->getFont()->setBold($bold)->setSize(10);
            if ($text === 'Pejabat Penandatangan') {
                $sheet->getStyle("{$sigStart}{$row}:{$sigEnd}{$row}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('64748B');
            }
            $row++;
        }

        // Layout
        $sheet->freezePane('E'.($h3 + 1));
        $sheet->setAutoFilter("A{$h3}:{$lastCol}{$lastData}");

        $widths = [
            'no' => 5,
            'prioritas_nasional' => 22, 'prioritas_provinsi' => 28, 'prioritas_kabupaten' => 28,
            'program' => 30, 'indikator_program' => 28,
            'kegiatan' => 30, 'indikator_kegiatan' => 28,
            'subkegiatan' => 30, 'indikator_subkegiatan' => 28,
            'kua_program' => 16, 'kua_kegiatan' => 16, 'kua_subkegiatan' => 16,
            'rapbd_program' => 16, 'rapbd_kegiatan' => 16, 'rapbd_subkegiatan' => 16,
            'skpd_pelaksana' => 26, 'keterangan' => 22,
        ];
        foreach ($columns as $i => $col) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->getColumnDimension($letter)->setWidth($widths[$col['key']] ?? 16);
        }

        $sheet->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($h1, $h3);
    }

    protected static function write(Worksheet $sheet, string $cell, mixed $value, string $type): void
    {
        if ($value === null || $value === '') {
            $sheet->setCellValue($cell, $type === 'pct' ? '-' : ($type === 'rupiah' ? '-' : ''));
            $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            return;
        }

        switch ($type) {
            case 'rupiah':
                $sheet->setCellValueExplicit($cell, (int) $value, DataType::TYPE_NUMERIC);
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(self::RUPIAH);
                break;
            case 'pct':
                $sheet->setCellValue($cell, (float) $value);
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(self::PERCENT);
                break;
            case 'int':
                $sheet->setCellValue($cell, (int) $value);
                break;
            case 'number':
                $sheet->setCellValue($cell, (float) $value);
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('#,##0.##');
                break;
            case 'date':
                $sheet->setCellValue($cell, ExcelDate::PHPToExcel(Carbon::parse($value)->timezone('Asia/Jakarta')->toDateTime()));
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(self::DATE);
                break;
            default:
                $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
        }
    }
}
