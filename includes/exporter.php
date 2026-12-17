<?php
declare(strict_types=1);

/**
 * Insurance Asset Register Exporter
 * - Formatted multi-sheet Excel (.xlsx) via phpoffice/phpspreadsheet
 * - Native PHP CSV (.csv) export fallback
 */

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Returns true if PhpSpreadsheet and ZipArchive are ready for .xlsx generation.
 */
function can_export_xlsx(): bool
{
    return class_exists(Spreadsheet::class) && class_exists(ZipArchive::class);
}

/**
 * Build the formatted Insurance-Ready PhpSpreadsheet Workbook with 2 sheets:
 *   Sheet 1: "Asset Register"
 *   Sheet 2: "Category Summary"
 */
function build_insurance_spreadsheet(array $assets, array $settings, string $scopeLabel = 'All Assets'): Spreadsheet
{
    $spreadsheet = new Spreadsheet();
    $currency    = trim((string) ($settings['currency_symbol'] ?? 'LKR'));
    $safeCurr    = str_replace('"', '', $currency);
    $moneyFormat = '"' . $safeCurr . ' "#,##0.00';

    $spreadsheet->getProperties()
        ->setCreator((string) ($settings['shop_name'] ?? 'Print Shop Asset System'))
        ->setTitle('Insurance Asset Register - ' . ($settings['shop_name'] ?? ''))
        ->setSubject('Dual Insurance Asset Valuation Report')
        ->setDescription('Generated on ' . date('Y-m-d H:i:s'));

    // =========================================================================
    // SHEET 1: Asset Register
    // =========================================================================
    $sheet1 = $spreadsheet->getActiveSheet();
    $sheet1->setTitle('Asset Register');

    // Report Banner Rows
    $sheet1->setCellValue('A1', (string) ($settings['shop_name'] ?? 'Danuji Book Shop') . ' — Insurance Asset Register');
    $sheet1->mergeCells('A1:N1');
    $sheet1->getStyle('A1')->applyFromArray([
        'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '0F172A']],
    ]);

    $metaLine = sprintf(
        'Generated: %s | Scope: %s | Insurer: %s | Policy #: %s',
        date('Y-m-d H:i'),
        $scopeLabel,
        $settings['insurance_provider'] ?: 'N/A',
        $settings['policy_number'] ?: 'N/A'
    );
    $sheet1->setCellValue('A2', $metaLine);
    $sheet1->mergeCells('A2:N2');
    $sheet1->getStyle('A2')->applyFromArray([
        'font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '475569']],
    ]);

    $headers1 = [
        'Asset Code',
        'Parent Asset Code',
        'Name',
        'Description',
        'Category',
        'Location',
        'Brand/Model',
        'Serial Number',
        'Purchase Date',
        'Purchase Price',
        'Depreciated Value (ACV)',
        'Current Replacement Value',
        'Status',
        'Invoice Number',
    ];

    $headerRow = 4;
    foreach ($headers1 as $idx => $label) {
        $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
        $sheet1->setCellValue($colLetter . $headerRow, $label);
    }

    $sheet1->getStyle("A{$headerRow}:N{$headerRow}")->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']],
        'alignment' => [
            'vertical'   => Alignment::VERTICAL_CENTER,
            'horizontal' => Alignment::HORIZONTAL_LEFT,
            'wrapText'   => true,
        ],
        'borders' => [
            'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '334155']],
        ],
    ]);
    $sheet1->getStyle("J{$headerRow}:L{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    $sheet1->getRowDimension($headerRow)->setRowHeight(24);

    $rowNum       = $headerRow + 1;
    $firstDataRow = $rowNum;

    foreach ($assets as $i => $asset) {
        $sheet1->setCellValue('A' . $rowNum, (string) $asset['asset_code']);
        $sheet1->setCellValue('B' . $rowNum, (string) ($asset['parent_asset_code'] ?? ''));
        $sheet1->setCellValue('C' . $rowNum, (string) $asset['name']);
        $sheet1->setCellValue('D' . $rowNum, (string) ($asset['description'] ?? ''));
        $sheet1->setCellValue('E' . $rowNum, (string) $asset['category_name']);
        $sheet1->setCellValue('F' . $rowNum, (string) $asset['location_name']);
        $sheet1->setCellValue('G' . $rowNum, (string) ($asset['brand_model'] ?? ''));
        $sheet1->setCellValue('H' . $rowNum, (string) ($asset['serial_number'] ?? ''));
        $sheet1->setCellValue('I' . $rowNum, (string) ($asset['purchase_date'] ?? ''));
        $sheet1->setCellValue('J' . $rowNum, (float) $asset['purchase_price']);
        $sheet1->setCellValue('K' . $rowNum, (float) $asset['depreciated_value']);
        $sheet1->setCellValue('L' . $rowNum, (float) $asset['current_replacement_value']);
        $sheet1->setCellValue('M' . $rowNum, (string) $asset['status']);
        $sheet1->setCellValue('N' . $rowNum, (string) ($asset['invoice_number'] ?? ''));

        if ($i % 2 === 1) {
            $sheet1->getStyle("A{$rowNum}:N{$rowNum}")->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB('F8FAFC');
        }
        $rowNum++;
    }

    $lastDataRow = $rowNum - 1;

    if ($lastDataRow >= $firstDataRow) {
        $sheet1->getStyle("A{$firstDataRow}:N{$lastDataRow}")->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
            'alignment' => ['vertical' => Alignment::VERTICAL_TOP],
        ]);
        $sheet1->getStyle("J{$firstDataRow}:L{$lastDataRow}")->getNumberFormat()->setFormatCode($moneyFormat);
        $sheet1->getStyle("J{$firstDataRow}:L{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet1->getStyle("D{$firstDataRow}:D{$lastDataRow}")->getAlignment()->setWrapText(true);
    }

    // Grand Totals Row
    $totalRow = $rowNum;
    $sheet1->setCellValue("A{$totalRow}", 'GRAND TOTALS');
    $sheet1->setCellValue("C{$totalRow}", count($assets) . ' Asset(s)');

    if ($lastDataRow >= $firstDataRow) {
        $sheet1->setCellValue("J{$totalRow}", "=SUM(J{$firstDataRow}:J{$lastDataRow})");
        $sheet1->setCellValue("K{$totalRow}", "=SUM(K{$firstDataRow}:K{$lastDataRow})");
        $sheet1->setCellValue("L{$totalRow}", "=SUM(L{$firstDataRow}:L{$lastDataRow})");
    } else {
        $sheet1->setCellValue("J{$totalRow}", 0);
        $sheet1->setCellValue("K{$totalRow}", 0);
        $sheet1->setCellValue("L{$totalRow}", 0);
    }

    $sheet1->getStyle("A{$totalRow}:N{$totalRow}")->applyFromArray([
        'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '0F172A']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
        'borders' => [
            'top'        => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '1E293B']],
            'bottom'     => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => '1E293B']],
            'left'       => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
            'right'      => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
            'vertical'   => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
        ],
    ]);
    $sheet1->getStyle("J{$totalRow}:L{$totalRow}")->getNumberFormat()->setFormatCode($moneyFormat);
    $sheet1->getStyle("J{$totalRow}:L{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    $sheet1->getRowDimension($totalRow)->setRowHeight(22);

    // Freeze header row and auto-size columns (cap Description width cleanly)
    $sheet1->freezePane('A5');
    for ($colIdx = 1; $colIdx <= 14; $colIdx++) {
        $colLetter = Coordinate::stringFromColumnIndex($colIdx);
        if ($colLetter === 'D') {
            $sheet1->getColumnDimension('D')->setWidth(36);
        } else {
            $sheet1->getColumnDimension($colLetter)->setAutoSize(true);
        }
    }

    // =========================================================================
    // SHEET 2: Category Summary
    // =========================================================================
    $sheet2 = $spreadsheet->createSheet();
    $sheet2->setTitle('Category Summary');

    $summary     = summarize_asset_valuations($assets);
    $byCategory  = $summary['by_category'];

    $sheet2->setCellValue('A1', (string) ($settings['shop_name'] ?? 'Print & Communication Shop') . ' — Category Valuation Summary');
    $sheet2->mergeCells('A1:F1');
    $sheet2->getStyle('A1')->applyFromArray([
        'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '0F172A']],
    ]);

    $sheet2->setCellValue('A2', $metaLine);
    $sheet2->mergeCells('A2:F2');
    $sheet2->getStyle('A2')->applyFromArray([
        'font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '475569']],
    ]);

    $headers2 = [
        'Category',
        'Prefix',
        'Asset Count',
        'Total Purchase Price',
        'Total Depreciated Value (ACV)',
        'Total Replacement Value',
    ];

    $hRow2 = 4;
    foreach ($headers2 as $idx => $label) {
        $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
        $sheet2->setCellValue($colLetter . $hRow2, $label);
    }

    $sheet2->getStyle("A{$hRow2}:F{$hRow2}")->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F766E']],
        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        'borders' => [
            'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '115E59']],
        ],
    ]);
    $sheet2->getStyle("C{$hRow2}:F{$hRow2}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    $sheet2->getRowDimension($hRow2)->setRowHeight(24);

    $r2 = $hRow2 + 1;
    $firstCatRow = $r2;

    foreach ($byCategory as $idx => $cat) {
        $sheet2->setCellValue('A' . $r2, (string) $cat['category_name']);
        $sheet2->setCellValue('B' . $r2, (string) $cat['code_prefix']);
        $sheet2->setCellValue('C' . $r2, (int) $cat['count']);
        $sheet2->setCellValue('D' . $r2, (float) $cat['purchase_price']);
        $sheet2->setCellValue('E' . $r2, (float) $cat['depreciated_value']);
        $sheet2->setCellValue('F' . $r2, (float) $cat['replacement_value']);

        if ($idx % 2 === 1) {
            $sheet2->getStyle("A{$r2}:F{$r2}")->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB('F8FAFC');
        }
        $r2++;
    }

    $lastCatRow = $r2 - 1;
    if ($lastCatRow >= $firstCatRow) {
        $sheet2->getStyle("A{$firstCatRow}:F{$lastCatRow}")->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
        ]);
        $sheet2->getStyle("C{$firstCatRow}:C{$lastCatRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet2->getStyle("D{$firstCatRow}:F{$lastCatRow}")->getNumberFormat()->setFormatCode($moneyFormat);
        $sheet2->getStyle("D{$firstCatRow}:F{$lastCatRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    }

    // Grand Totals Row on Sheet 2
    $catTotalRow = $r2;
    $sheet2->setCellValue("A{$catTotalRow}", 'GRAND TOTALS');
    $sheet2->setCellValue("B{$catTotalRow}", '');

    if ($lastCatRow >= $firstCatRow) {
        $sheet2->setCellValue("C{$catTotalRow}", "=SUM(C{$firstCatRow}:C{$lastCatRow})");
        $sheet2->setCellValue("D{$catTotalRow}", "=SUM(D{$firstCatRow}:D{$lastCatRow})");
        $sheet2->setCellValue("E{$catTotalRow}", "=SUM(E{$firstCatRow}:E{$lastCatRow})");
        $sheet2->setCellValue("F{$catTotalRow}", "=SUM(F{$firstCatRow}:F{$lastCatRow})");
    } else {
        $sheet2->setCellValue("C{$catTotalRow}", 0);
        $sheet2->setCellValue("D{$catTotalRow}", 0);
        $sheet2->setCellValue("E{$catTotalRow}", 0);
        $sheet2->setCellValue("F{$catTotalRow}", 0);
    }

    $sheet2->getStyle("A{$catTotalRow}:F{$catTotalRow}")->applyFromArray([
        'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '0F172A']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
        'borders' => [
            'top'      => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '0F766E']],
            'bottom'   => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => '0F766E']],
            'left'     => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
            'right'    => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
            'vertical' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
        ],
    ]);
    $sheet2->getStyle("C{$catTotalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    $sheet2->getStyle("D{$catTotalRow}:F{$catTotalRow}")->getNumberFormat()->setFormatCode($moneyFormat);
    $sheet2->getStyle("D{$catTotalRow}:F{$catTotalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    $sheet2->getRowDimension($catTotalRow)->setRowHeight(22);

    $sheet2->freezePane('A5');
    for ($colIdx = 1; $colIdx <= 6; $colIdx++) {
        $sheet2->getColumnDimension(Coordinate::stringFromColumnIndex($colIdx))->setAutoSize(true);
    }

    $spreadsheet->setActiveSheetIndex(0);
    return $spreadsheet;
}

/**
 * Render the Excel workbook to a file path on disk (used for backup ZIPs and testing).
 */
function save_insurance_xlsx_to_file(array $assets, array $settings, string $destPath, string $scopeLabel = 'All Assets'): void
{
    $spreadsheet = build_insurance_spreadsheet($assets, $settings, $scopeLabel);
    $writer      = new Xlsx($spreadsheet);
    $writer->save($destPath);
}

/**
 * Stream the Excel workbook directly to the browser for download.
 */
function stream_insurance_xlsx(array $assets, array $settings, string $filename, string $scopeLabel = 'All Assets'): never
{
    $spreadsheet = build_insurance_spreadsheet($assets, $settings, $scopeLabel);
    $writer      = new Xlsx($spreadsheet);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    $writer->save('php://output');
    exit;
}

/**
 * Generate CSV content string for the asset register (native PHP fallback, UTF-8 BOM included).
 */
function generate_insurance_csv_string(array $assets, array $settings): string
{
    $currency = trim((string) ($settings['currency_symbol'] ?? 'LKR'));
    $summary  = summarize_asset_valuations($assets);

    $fh = fopen('php://temp', 'r+');
    // UTF-8 BOM for clean Excel import
    fwrite($fh, "\xEF\xBB\xBF");

    fputcsv($fh, [
        'Asset Code',
        'Parent Asset Code',
        'Name',
        'Description',
        'Category',
        'Location',
        'Brand/Model',
        'Serial Number',
        'Purchase Date',
        'Purchase Price (' . $currency . ')',
        'Depreciated Value ACV (' . $currency . ')',
        'Current Replacement Value (' . $currency . ')',
        'Status',
        'Invoice Number',
    ]);

    foreach ($assets as $asset) {
        fputcsv($fh, [
            $asset['asset_code'],
            $asset['parent_asset_code'] ?? '',
            $asset['name'],
            $asset['description'] ?? '',
            $asset['category_name'],
            $asset['location_name'],
            $asset['brand_model'] ?? '',
            $asset['serial_number'] ?? '',
            $asset['purchase_date'],
            number_format((float) $asset['purchase_price'], 2, '.', ''),
            number_format((float) $asset['depreciated_value'], 2, '.', ''),
            number_format((float) $asset['current_replacement_value'], 2, '.', ''),
            $asset['status'],
            $asset['invoice_number'] ?? '',
        ]);
    }

    fputcsv($fh, [
        'GRAND TOTALS',
        '',
        count($assets) . ' Asset(s)',
        '',
        '',
        '',
        '',
        '',
        '',
        number_format((float) $summary['totals']['purchase_price'], 2, '.', ''),
        number_format((float) $summary['totals']['depreciated_value'], 2, '.', ''),
        number_format((float) $summary['totals']['replacement_value'], 2, '.', ''),
        '',
        '',
    ]);

    rewind($fh);
    $csv = stream_get_contents($fh);
    fclose($fh);

    return (string) $csv;
}

/**
 * Stream CSV directly to the browser.
 */
function stream_insurance_csv(array $assets, array $settings, string $filename): never
{
    $csv = generate_insurance_csv_string($assets, $settings);

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . (string) strlen($csv));
    header('Cache-Control: max-age=0');

    echo $csv;
    exit;
}
