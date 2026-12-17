<?php
declare(strict_types=1);

/**
 * Multi-Sheet Excel (.xlsx) Workbook Import & Export Engine
 *
 * Unified 4-sheet workbook format (round-trip compatible):
 *   1. Settings   (shop_name, currency_symbol, insurance_provider, policy_number, default_valuation_type)
 *   2. Categories (code_prefix, name, default_useful_life_years, description)
 *   3. Locations  (name, notes)
 *   4. Assets     (asset_code, parent_asset_code, name, description, category_prefix, location_name,
 *                  brand_model, serial_number, purchase_date, purchase_price, is_bundle_included,
 *                  useful_life_years, salvage_value, current_replacement_value, status,
 *                  supplier_name, invoice_number, warranty_expiry, notes)
 */

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once __DIR__ . DIRECTORY_SEPARATOR . 'exporter.php';

const EXCEL_IMPORT_MAX_BYTES = 15 * 1024 * 1024; // 15 MB

const EXCEL_SHEET_COLUMNS = [
    'Settings' => [
        'shop_name',
        'currency_symbol',
        'insurance_provider',
        'policy_number',
        'default_valuation_type',
    ],
    'Categories' => [
        'code_prefix',
        'name',
        'default_useful_life_years',
        'description',
    ],
    'Locations' => [
        'name',
        'notes',
    ],
    'Assets' => [
        'asset_code',
        'parent_asset_code',
        'name',
        'description',
        'category_prefix',
        'location_name',
        'brand_model',
        'serial_number',
        'purchase_date',
        'purchase_price',
        'is_bundle_included',
        'useful_life_years',
        'salvage_value',
        'current_replacement_value',
        'status',
        'supplier_name',
        'invoice_number',
        'warranty_expiry',
        'notes',
    ],
];

/**
 * Helper to style a data sheet header and auto-size columns cleanly.
 */
function style_multisheet_table($sheet, int $colCount, int $lastRow, string $headerHex): void
{
    $lastCol = Coordinate::stringFromColumnIndex($colCount);

    $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $headerHex]],
        'alignment' => [
            'vertical'   => Alignment::VERTICAL_CENTER,
            'horizontal' => Alignment::HORIZONTAL_LEFT,
        ],
        'borders' => [
            'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '334155']],
        ],
    ]);
    $sheet->getRowDimension(1)->setRowHeight(24);
    $sheet->freezePane('A2');

    if ($lastRow >= 2) {
        $sheet->getStyle("A2:{$lastCol}{$lastRow}")->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
            'alignment' => ['vertical' => Alignment::VERTICAL_TOP],
        ]);
    }

    for ($c = 1; $c <= $colCount; $c++) {
        $colLetter = Coordinate::stringFromColumnIndex($c);
        $sheet->getColumnDimension($colLetter)->setAutoSize(true);
    }
}

/**
 * Build a unified Multi-Sheet Excel workbook containing all tables:
 *   - $templateMode = false: exports live database data (round-trip importable)
 *   - $templateMode = true : generates a clean sample template + Instructions sheet
 */
function build_full_multisheet_workbook(bool $templateMode = false): Spreadsheet
{
    ensure_hierarchy_schema();

    $spreadsheet = new Spreadsheet();
    $settings    = get_settings();

    $spreadsheet->getProperties()
        ->setCreator((string) ($settings['shop_name'] ?? 'Danuji Book Shop'))
        ->setTitle($templateMode ? 'Asset Import Template (Multi-Sheet)' : 'Full Asset System Data Export (Multi-Sheet)')
        ->setDescription('Generated on ' . date('Y-m-d H:i:s'));

    if ($templateMode) {
        $settingsRows = [[
            'shop_name'              => $settings['shop_name'] ?: 'Danuji Book Shop',
            'currency_symbol'        => $settings['currency_symbol'] ?: 'LKR',
            'insurance_provider'     => $settings['insurance_provider'] ?: 'Ceylinco General Insurance PLC',
            'policy_number'          => $settings['policy_number'] ?: 'FIRE-BIZ-2026-04821',
            'default_valuation_type' => $settings['default_valuation_type'] ?: 'replacement',
        ]];
        $categoryRows = [
            ['code_prefix' => 'HPM', 'name' => 'Heavy Print Machinery', 'default_useful_life_years' => 7, 'description' => 'Photocopiers, wide-format printers, guillotines, laminators'],
            ['code_prefix' => 'ITC', 'name' => 'IT & Counter Equipment', 'default_useful_life_years' => 4, 'description' => 'PCs, monitors, UPS units, barcode scanners, POS'],
            ['code_prefix' => 'FFX', 'name' => 'Furniture & Fixtures', 'default_useful_life_years' => 10, 'description' => 'Walk-in counters, glass display cabinets, AC units'],
            ['code_prefix' => 'SEC', 'name' => 'Security & Networking', 'default_useful_life_years' => 5, 'description' => 'CCTV DVRs, cameras, routers, switches'],
        ];
        $locationRows = [
            ['name' => 'Walk-in Counter 1', 'notes' => 'Primary customer service & quick-print desk'],
            ['name' => 'Print Room', 'notes' => 'Main digital production & wide-format printing floor'],
        ];
        $assetRows = [
            [
                'asset_code' => 'ITC-0001', 'parent_asset_code' => '', 'name' => 'Counter 1 PC (System Unit)',
                'description' => 'Core i7 workstation tower', 'category_prefix' => 'ITC', 'location_name' => 'Walk-in Counter 1',
                'brand_model' => 'Dell OptiPlex 7010', 'serial_number' => 'DL-7010-SAMPLE1',
                'purchase_date' => '2024-06-12', 'purchase_price' => 250000.00, 'is_bundle_included' => 0,
                'useful_life_years' => 4, 'salvage_value' => 25000.00, 'current_replacement_value' => 290000.00,
                'status' => 'Active', 'supplier_name' => 'Barclays Computers', 'invoice_number' => 'INV-2024-001',
                'warranty_expiry' => '2027-06-12', 'notes' => 'Parent PC tower',
            ],
            [
                'asset_code' => 'ITC-0002', 'parent_asset_code' => 'ITC-0001', 'name' => 'Dell 24" Monitor',
                'description' => 'Linked monitor included in PC bundle invoice', 'category_prefix' => 'ITC', 'location_name' => 'Walk-in Counter 1',
                'brand_model' => 'Dell P2422H', 'serial_number' => 'DL-MON-SAMPLE2',
                'purchase_date' => '2024-06-12', 'purchase_price' => 0.00, 'is_bundle_included' => 1,
                'useful_life_years' => 4, 'salvage_value' => 0.00, 'current_replacement_value' => 65000.00,
                'status' => 'Active', 'supplier_name' => 'Barclays Computers', 'invoice_number' => 'INV-2024-001',
                'warranty_expiry' => '2027-06-12', 'notes' => 'Bundle-included pricing example',
            ],
        ];
    } else {
        $pdo          = get_db();
        $settingsRows = $pdo->query('SELECT shop_name, currency_symbol, insurance_provider, policy_number, default_valuation_type FROM settings ORDER BY id ASC LIMIT 1')->fetchAll();
        $categoryRows = $pdo->query('SELECT code_prefix, name, default_useful_life_years, description FROM categories ORDER BY id ASC')->fetchAll();
        $locationRows = $pdo->query('SELECT name, notes FROM locations ORDER BY id ASC')->fetchAll();
        $assetRows    = $pdo->query('
            SELECT
                a.asset_code,
                COALESCE(p.asset_code, "") AS parent_asset_code,
                a.name,
                a.description,
                c.code_prefix AS category_prefix,
                l.name AS location_name,
                a.brand_model,
                a.serial_number,
                a.purchase_date,
                a.purchase_price,
                a.is_bundle_included,
                a.useful_life_years,
                a.salvage_value,
                a.current_replacement_value,
                a.status,
                a.supplier_name,
                a.invoice_number,
                a.warranty_expiry,
                a.notes
            FROM assets a
            INNER JOIN categories c ON c.id = a.category_id
            INNER JOIN locations l ON l.id = a.location_id
            LEFT JOIN assets p ON p.id = a.parent_asset_id
            ORDER BY COALESCE(p.asset_code, a.asset_code) ASC, (a.parent_asset_id IS NOT NULL) ASC, a.asset_code ASC
        ')->fetchAll();
    }

    // ---- Sheet 1: Settings ----
    $sSettings = $spreadsheet->getActiveSheet();
    $sSettings->setTitle('Settings');
    $cols = EXCEL_SHEET_COLUMNS['Settings'];
    foreach ($cols as $idx => $h) {
        $sSettings->setCellValue(Coordinate::stringFromColumnIndex($idx + 1) . '1', $h);
    }
    $r = 2;
    foreach ($settingsRows as $row) {
        foreach ($cols as $idx => $key) {
            $sSettings->setCellValue(Coordinate::stringFromColumnIndex($idx + 1) . $r, (string) ($row[$key] ?? ''));
        }
        $r++;
    }
    style_multisheet_table($sSettings, count($cols), $r - 1, '312E81');

    // ---- Sheet 2: Categories ----
    $sCat = $spreadsheet->createSheet();
    $sCat->setTitle('Categories');
    $cols = EXCEL_SHEET_COLUMNS['Categories'];
    foreach ($cols as $idx => $h) {
        $sCat->setCellValue(Coordinate::stringFromColumnIndex($idx + 1) . '1', $h);
    }
    $r = 2;
    foreach ($categoryRows as $row) {
        $sCat->setCellValue('A' . $r, (string) ($row['code_prefix'] ?? ''));
        $sCat->setCellValue('B' . $r, (string) ($row['name'] ?? ''));
        $sCat->setCellValue('C' . $r, (int) ($row['default_useful_life_years'] ?? 5));
        $sCat->setCellValue('D' . $r, (string) ($row['description'] ?? ''));
        $r++;
    }
    style_multisheet_table($sCat, count($cols), $r - 1, '0F766E');

    // ---- Sheet 3: Locations ----
    $sLoc = $spreadsheet->createSheet();
    $sLoc->setTitle('Locations');
    $cols = EXCEL_SHEET_COLUMNS['Locations'];
    foreach ($cols as $idx => $h) {
        $sLoc->setCellValue(Coordinate::stringFromColumnIndex($idx + 1) . '1', $h);
    }
    $r = 2;
    foreach ($locationRows as $row) {
        $sLoc->setCellValue('A' . $r, (string) ($row['name'] ?? ''));
        $sLoc->setCellValue('B' . $r, (string) ($row['notes'] ?? ''));
        $r++;
    }
    style_multisheet_table($sLoc, count($cols), $r - 1, '0369A1');

    // ---- Sheet 4: Assets ----
    $sAssets = $spreadsheet->createSheet();
    $sAssets->setTitle('Assets');
    $cols = EXCEL_SHEET_COLUMNS['Assets'];
    foreach ($cols as $idx => $h) {
        $sAssets->setCellValue(Coordinate::stringFromColumnIndex($idx + 1) . '1', $h);
    }
    $r = 2;
    foreach ($assetRows as $row) {
        $sAssets->setCellValue('A' . $r, (string) ($row['asset_code'] ?? ''));
        $sAssets->setCellValue('B' . $r, (string) ($row['parent_asset_code'] ?? ''));
        $sAssets->setCellValue('C' . $r, (string) ($row['name'] ?? ''));
        $sAssets->setCellValue('D' . $r, (string) ($row['description'] ?? ''));
        $sAssets->setCellValue('E' . $r, (string) ($row['category_prefix'] ?? ''));
        $sAssets->setCellValue('F' . $r, (string) ($row['location_name'] ?? ''));
        $sAssets->setCellValue('G' . $r, (string) ($row['brand_model'] ?? ''));
        $sAssets->setCellValue('H' . $r, (string) ($row['serial_number'] ?? ''));
        $sAssets->setCellValue('I' . $r, (string) ($row['purchase_date'] ?? ''));
        $sAssets->setCellValue('J' . $r, (float) ($row['purchase_price'] ?? 0));
        $sAssets->setCellValue('K' . $r, (int) ($row['is_bundle_included'] ?? 0));
        $sAssets->setCellValue('L' . $r, (int) ($row['useful_life_years'] ?? 5));
        $sAssets->setCellValue('M' . $r, (float) ($row['salvage_value'] ?? 0));
        $sAssets->setCellValue('N' . $r, (float) ($row['current_replacement_value'] ?? 0));
        $sAssets->setCellValue('O' . $r, (string) ($row['status'] ?? 'Active'));
        $sAssets->setCellValue('P' . $r, (string) ($row['supplier_name'] ?? ''));
        $sAssets->setCellValue('Q' . $r, (string) ($row['invoice_number'] ?? ''));
        $sAssets->setCellValue('R' . $r, (string) ($row['warranty_expiry'] ?? ''));
        $sAssets->setCellValue('S' . $r, (string) ($row['notes'] ?? ''));
        $r++;
    }
    style_multisheet_table($sAssets, count($cols), $r - 1, '1E293B');
    if ($r > 2) {
        $lastAssetRow = $r - 1;
        $sAssets->getStyle("J2:J{$lastAssetRow}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sAssets->getStyle("M2:N{$lastAssetRow}")->getNumberFormat()->setFormatCode('#,##0.00');
    }

    // ---- Optional Sheet 5: Instructions (template mode only) ----
    if ($templateMode) {
        $sGuide = $spreadsheet->createSheet();
        $sGuide->setTitle('Instructions');
        $guideRows = [
            ['Sheet Name', 'Required?', 'Notes & Valid Values'],
            ['Settings', 'Optional', 'default_valuation_type must be "depreciated" or "replacement".'],
            ['Categories', 'Required for Clean mode', 'code_prefix must be unique uppercase (e.g. HPM, ITC, FFX, SEC). default_useful_life_years: 1-100.'],
            ['Locations', 'Required for Clean mode', 'name must be unique (e.g. Walk-in Counter 1, Print Room).'],
            ['Assets', 'Optional', 'category_prefix must match Categories.code_prefix; location_name must match Locations.name.'],
            ['Assets -> parent_asset_code', 'Optional', 'Leave blank for top-level assets, or put Parent asset_code (e.g. ITC-0001) to link sub-assets.'],
            ['Assets -> is_bundle_included', 'Optional (0 or 1)', 'Set to 1 if Purchase Price is already included in the parent PC (sets purchase_price & salvage_value to 0.00).'],
            ['Assets -> status', 'Required', 'Allowed: Active, Under Repair, Retired, Disposed.'],
            ['Assets -> dates', 'YYYY-MM-DD', 'purchase_date is required (e.g. 2024-06-12). warranty_expiry is optional.'],
        ];
        foreach ($guideRows as $idx => $gRow) {
            $rn = $idx + 1;
            $sGuide->setCellValue('A' . $rn, $gRow[0]);
            $sGuide->setCellValue('B' . $rn, $gRow[1]);
            $sGuide->setCellValue('C' . $rn, $gRow[2]);
        }
        style_multisheet_table($sGuide, 3, count($guideRows), '4F46E5');
        $spreadsheet->setActiveSheetIndexByName('Assets');
    } else {
        $spreadsheet->setActiveSheetIndexByName('Assets');
    }

    return $spreadsheet;
}

/**
 * Stream the unified multi-sheet workbook directly to the browser.
 */
function stream_full_multisheet_workbook(string $filename, bool $templateMode = false): never
{
    $spreadsheet = build_full_multisheet_workbook($templateMode);
    $writer      = new Xlsx($spreadsheet);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    $writer->save('php://output');
    exit;
}

/**
 * Normalize an Excel date cell (numeric Excel date serial or string) into YYYY-MM-DD, or null.
 */
function normalize_excel_date(mixed $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }

    if (is_numeric($value) && (float) $value > 20000 && (float) $value < 90000) {
        try {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    $str = trim((string) $value);
    if ($str === '') {
        return null;
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
        return $str;
    }

    $ts = strtotime($str);
    return $ts !== false ? date('Y-m-d', $ts) : null;
}

/**
 * Normalize numeric currency/decimal values from Excel cells (strips currency symbols & commas).
 */
function normalize_excel_number(mixed $value): ?float
{
    if ($value === null || $value === '') {
        return 0.0;
    }
    if (is_int($value) || is_float($value)) {
        return (float) $value;
    }
    $clean = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', (string) $value));
    if ($clean === '' || !is_numeric($clean)) {
        return null;
    }
    return (float) $clean;
}

/**
 * Normalize boolean flags like is_bundle_included (0/1, Yes/No, True/False).
 */
function normalize_excel_bool(mixed $value): int
{
    if (is_bool($value)) {
        return $value ? 1 : 0;
    }
    $str = strtolower(trim((string) ($value ?? '')));
    return in_array($str, ['1', 'true', 'yes', 'y'], true) ? 1 : 0;
}

/**
 * Normalize status string from English or Sinhala display label to DB enum.
 */
function normalize_excel_status(mixed $value): string
{
    $raw = trim((string) ($value ?? ''));
    if ($raw === '') {
        return 'Active';
    }
    foreach (ASSET_STATUSES as $st) {
        if (strcasecmp($raw, $st) === 0 || $raw === status_label($st)) {
            return $st;
        }
    }
    return 'Active';
}

/**
 * Read a worksheet into an array of associative rows using normalized column headers.
 */
function read_sheet_assoc($sheet): array
{
    $raw = $sheet->toArray(null, true, false, false);
    if (count($raw) < 2) {
        return [];
    }

    $headers = [];
    foreach ($raw[0] as $idx => $h) {
        $norm = strtolower(trim((string) ($h ?? '')));
        $norm = preg_replace('/[^a-z0-9]+/', '_', $norm);
        $norm = trim((string) $norm, '_');
        $headers[$idx] = $norm;
    }

    $rows = [];
    for ($i = 1; $i < count($raw); $i++) {
        $line     = $raw[$i];
        $assoc    = [];
        $hasValue = false;
        foreach ($headers as $idx => $colName) {
            if ($colName === '') {
                continue;
            }
            $val = $line[$idx] ?? null;
            if ($val !== null && trim((string) $val) !== '') {
                $hasValue = true;
            }
            $assoc[$colName] = $val;
        }
        if ($hasValue) {
            $rows[] = ['excel_row' => $i + 1, 'raw' => $assoc];
        }
    }

    return $rows;
}

/**
 * Parse and validate an uploaded multi-sheet Excel (.xlsx) workbook for preview before import.
 *
 * @return array{ok: bool, error?: string, payload?: array}
 */
function parse_multisheet_excel(string $tmpPath, string $originalName): array
{
    ensure_hierarchy_schema();

    try {
        $spreadsheet = IOFactory::load($tmpPath);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => t('pages.excel_io.err_parse_failed', ['error' => $e->getMessage()])];
    }

    // Map existing sheets case-insensitively
    $sheetMap = [];
    foreach ($spreadsheet->getSheetNames() as $name) {
        $sheetMap[strtolower(trim($name))] = $spreadsheet->getSheetByName($name);
    }

    $recognized = array_intersect(['settings', 'categories', 'locations', 'assets'], array_keys($sheetMap));
    if (empty($recognized)) {
        return ['ok' => false, 'error' => t('pages.excel_io.err_no_sheets')];
    }

    // Load current DB reference maps for Append-mode cross-validation
    $pdo           = get_db();
    $dbCategories  = [];
    foreach ($pdo->query('SELECT code_prefix, name, default_useful_life_years FROM categories')->fetchAll() as $c) {
        $dbCategories[strtoupper($c['code_prefix'])] = (int) $c['default_useful_life_years'];
    }
    $dbLocations = [];
    foreach ($pdo->query('SELECT name FROM locations')->fetchAll(PDO::FETCH_COLUMN) as $ln) {
        $dbLocations[strtolower(trim((string) $ln))] = (string) $ln;
    }
    $dbAssetCodes = [];
    foreach ($pdo->query('SELECT asset_code FROM assets')->fetchAll(PDO::FETCH_COLUMN) as $ac) {
        $dbAssetCodes[strtoupper(trim((string) $ac))] = true;
    }

    $tables = [
        'Settings'   => ['rows' => [], 'valid' => 0, 'errors' => 0],
        'Categories' => ['rows' => [], 'valid' => 0, 'errors' => 0],
        'Locations'  => ['rows' => [], 'valid' => 0, 'errors' => 0],
        'Assets'     => ['rows' => [], 'valid' => 0, 'errors' => 0],
    ];

    $fileCatPrefixes = [];
    $fileCatLives    = [];
    $fileLocations   = [];

    // 1. Parse Settings
    if (isset($sheetMap['settings'])) {
        foreach (read_sheet_assoc($sheetMap['settings']) as $item) {
            $r     = $item['raw'];
            $valTy = strtolower(trim((string) ($r['default_valuation_type'] ?? 'depreciated')));
            if (!in_array($valTy, ['depreciated', 'replacement'], true)) {
                $valTy = 'depreciated';
            }
            $data = [
                'shop_name'              => trim((string) ($r['shop_name'] ?? '')),
                'currency_symbol'        => trim((string) ($r['currency_symbol'] ?? 'LKR')) ?: 'LKR',
                'insurance_provider'     => trim((string) ($r['insurance_provider'] ?? '')),
                'policy_number'          => trim((string) ($r['policy_number'] ?? '')),
                'default_valuation_type' => $valTy,
            ];
            $rowErrors = [];
            if ($data['shop_name'] === '') {
                $rowErrors[] = t('pages.settings.err_shop_required');
            }
            $tables['Settings']['rows'][] = ['excel_row' => $item['excel_row'], 'data' => $data, 'errors' => $rowErrors];
            if (empty($rowErrors)) {
                $tables['Settings']['valid']++;
            } else {
                $tables['Settings']['errors']++;
            }
        }
    }

    // 2. Parse Categories
    if (isset($sheetMap['categories'])) {
        foreach (read_sheet_assoc($sheetMap['categories']) as $item) {
            $r      = $item['raw'];
            $prefix = strtoupper(trim((string) ($r['code_prefix'] ?? '')));
            $name   = trim((string) ($r['name'] ?? ''));
            $life   = (int) ($r['default_useful_life_years'] ?? 5);
            $desc   = trim((string) ($r['description'] ?? ''));

            $rowErrors = [];
            if ($prefix === '') {
                $rowErrors[] = t('pages.excel_io.err_val_prefix_req');
            }
            if ($name === '') {
                $rowErrors[] = t('pages.excel_io.err_val_cat_name_req');
            }
            if ($life < 1 || $life > 100) {
                $rowErrors[] = t('pages.excel_io.err_val_life_range');
            }

            $data = [
                'code_prefix'               => $prefix,
                'name'                      => $name,
                'default_useful_life_years' => $life,
                'description'               => $desc,
            ];

            $tables['Categories']['rows'][] = ['excel_row' => $item['excel_row'], 'data' => $data, 'errors' => $rowErrors];
            if (empty($rowErrors)) {
                $tables['Categories']['valid']++;
                $fileCatPrefixes[$prefix] = true;
                $fileCatLives[$prefix]    = $life;
            } else {
                $tables['Categories']['errors']++;
            }
        }
    }

    // 3. Parse Locations
    if (isset($sheetMap['locations'])) {
        foreach (read_sheet_assoc($sheetMap['locations']) as $item) {
            $r    = $item['raw'];
            $name = trim((string) ($r['name'] ?? ''));
            $note = trim((string) ($r['notes'] ?? ''));

            $rowErrors = [];
            if ($name === '') {
                $rowErrors[] = t('pages.excel_io.err_val_loc_name_req');
            }

            $data = ['name' => $name, 'notes' => $note];
            $tables['Locations']['rows'][] = ['excel_row' => $item['excel_row'], 'data' => $data, 'errors' => $rowErrors];
            if (empty($rowErrors)) {
                $tables['Locations']['valid']++;
                $fileLocations[strtolower($name)] = $name;
            } else {
                $tables['Locations']['errors']++;
            }
        }
    }

    // 4. Parse Assets (two sub-passes to validate parent_asset_code & duplicate asset_code within workbook)
    if (isset($sheetMap['assets'])) {
        $rawAssets     = read_sheet_assoc($sheetMap['assets']);
        $fileAssetSet  = [];
        $seenAssetCode = [];

        foreach ($rawAssets as $item) {
            $c = strtoupper(trim((string) ($item['raw']['asset_code'] ?? '')));
            if ($c !== '') {
                $fileAssetSet[$c] = true;
            }
        }

        foreach ($rawAssets as $item) {
            $r          = $item['raw'];
            $code       = strtoupper(trim((string) ($r['asset_code'] ?? '')));
            $parentCode = strtoupper(trim((string) ($r['parent_asset_code'] ?? '')));
            $name       = trim((string) ($r['name'] ?? ''));
            $catPrefix  = strtoupper(trim((string) ($r['category_prefix'] ?? ($r['category'] ?? ''))));
            $locName    = trim((string) ($r['location_name'] ?? ($r['location'] ?? '')));
            $pDate      = normalize_excel_date($r['purchase_date'] ?? null);
            $wDateRaw   = $r['warranty_expiry'] ?? null;
            $wDate      = normalize_excel_date($wDateRaw);
            $isBundled  = ($parentCode !== '') ? normalize_excel_bool($r['is_bundle_included'] ?? 0) : 0;
            $pPrice     = $isBundled ? 0.0 : normalize_excel_number($r['purchase_price'] ?? 0);
            $salvage    = $isBundled ? 0.0 : normalize_excel_number($r['salvage_value'] ?? 0);
            $replVal    = normalize_excel_number($r['current_replacement_value'] ?? 0);
            $defaultLife = $fileCatLives[$catPrefix] ?? $dbCategories[$catPrefix] ?? 5;
            $lifeRaw    = (int) ($r['useful_life_years'] ?? 0);
            $life       = $lifeRaw > 0 ? $lifeRaw : $defaultLife;
            $status     = normalize_excel_status($r['status'] ?? 'Active');

            $rowErrors = [];
            if ($code === '') {
                $rowErrors[] = t('pages.excel_io.err_val_asset_code_req');
            } elseif (isset($seenAssetCode[$code])) {
                $rowErrors[] = t('pages.excel_io.err_val_dup_code', ['val' => $code]);
            } else {
                $seenAssetCode[$code] = true;
            }

            if ($name === '') {
                $rowErrors[] = t('pages.excel_io.err_val_asset_name_req');
            }

            if ($catPrefix === '' || (!isset($fileCatPrefixes[$catPrefix]) && !isset($dbCategories[$catPrefix]))) {
                $rowErrors[] = t('pages.excel_io.err_val_cat_missing', ['val' => $catPrefix ?: '—']);
            }

            $locKey = strtolower($locName);
            if ($locName === '' || (!isset($fileLocations[$locKey]) && !isset($dbLocations[$locKey]))) {
                $rowErrors[] = t('pages.excel_io.err_val_loc_missing', ['val' => $locName ?: '—']);
            }

            if ($pDate === null) {
                $rowErrors[] = t('pages.excel_io.err_val_date_invalid');
            }

            if ($wDateRaw !== null && trim((string) $wDateRaw) !== '' && $wDate === null) {
                $rowErrors[] = t('pages.excel_io.err_val_warranty_invalid');
            }

            if ($pPrice === null || $pPrice < 0) {
                $rowErrors[] = t('pages.excel_io.err_val_price_invalid');
            }

            if ($replVal === null || $replVal < 0) {
                $rowErrors[] = t('pages.excel_io.err_val_replacement_invalid');
            }

            if ($parentCode !== '') {
                if ($parentCode === $code) {
                    $rowErrors[] = t('pages.excel_io.err_val_self_parent');
                } elseif (!isset($fileAssetSet[$parentCode]) && !isset($dbAssetCodes[$parentCode])) {
                    $rowErrors[] = t('pages.excel_io.err_val_parent_missing', ['val' => $parentCode]);
                }
            }

            $data = [
                'asset_code'                => $code,
                'parent_asset_code'         => $parentCode,
                'name'                      => $name,
                'description'               => trim((string) ($r['description'] ?? '')),
                'category_prefix'           => $catPrefix,
                'location_name'             => $locName,
                'brand_model'               => trim((string) ($r['brand_model'] ?? '')),
                'serial_number'             => trim((string) ($r['serial_number'] ?? '')),
                'purchase_date'             => $pDate ?? '',
                'purchase_price'            => $pPrice ?? 0.0,
                'is_bundle_included'        => $isBundled,
                'useful_life_years'         => max(1, min(100, $life)),
                'salvage_value'             => max(0.0, $salvage ?? 0.0),
                'current_replacement_value' => $replVal ?? 0.0,
                'status'                    => $status,
                'supplier_name'             => trim((string) ($r['supplier_name'] ?? '')),
                'invoice_number'            => trim((string) ($r['invoice_number'] ?? '')),
                'warranty_expiry'           => $wDate ?? '',
                'notes'                     => trim((string) ($r['notes'] ?? '')),
            ];

            $tables['Assets']['rows'][] = ['excel_row' => $item['excel_row'], 'data' => $data, 'errors' => $rowErrors];
            if (empty($rowErrors)) {
                $tables['Assets']['valid']++;
            } else {
                $tables['Assets']['errors']++;
            }
        }
    }

    $totalValid  = $tables['Settings']['valid'] + $tables['Categories']['valid'] + $tables['Locations']['valid'] + $tables['Assets']['valid'];
    $totalErrors = $tables['Settings']['errors'] + $tables['Categories']['errors'] + $tables['Locations']['errors'] + $tables['Assets']['errors'];

    if ($totalValid === 0 && $totalErrors === 0) {
        return ['ok' => false, 'error' => t('pages.excel_io.err_no_valid_data')];
    }

    return [
        'ok'      => true,
        'payload' => [
            'filename'     => $originalName,
            'uploaded_at'  => date('Y-m-d H:i:s'),
            'total_valid'  => $totalValid,
            'total_errors' => $totalErrors,
            'tables'       => $tables,
        ],
    ];
}

/**
 * Save parsed preview payload to a temporary session-bound staging file.
 */
function save_import_preview(array $payload): string
{
    clear_import_preview();

    $token = bin2hex(random_bytes(16));
    $path  = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ams_excel_preview_' . $token . '.json';
    file_put_contents($path, json_encode($payload, JSON_UNESCAPED_UNICODE));

    $_SESSION['_excel_import_token'] = $token;
    return $token;
}

/**
 * Load the currently staged preview payload for this session, or null.
 */
function load_import_preview(?string $expectedToken = null): ?array
{
    $sessionToken = $_SESSION['_excel_import_token'] ?? null;
    if (!is_string($sessionToken) || !preg_match('/^[a-f0-9]{32}$/', $sessionToken)) {
        return null;
    }
    if ($expectedToken !== null && !hash_equals($sessionToken, $expectedToken)) {
        return null;
    }

    $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ams_excel_preview_' . $sessionToken . '.json';
    if (!is_file($path)) {
        unset($_SESSION['_excel_import_token']);
        return null;
    }

    $raw = file_get_contents($path);
    if ($raw === false) {
        return null;
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return null;
    }
    $decoded['token'] = $sessionToken;
    return $decoded;
}

/**
 * Clear and delete any temporary preview file for this session.
 */
function clear_import_preview(): void
{
    $sessionToken = $_SESSION['_excel_import_token'] ?? null;
    if (is_string($sessionToken) && preg_match('/^[a-f0-9]{32}$/', $sessionToken)) {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ams_excel_preview_' . $sessionToken . '.json';
        if (is_file($path)) {
            @unlink($path);
        }
    }
    unset($_SESSION['_excel_import_token']);
}

/**
 * Execute the staged multi-sheet Excel import atomically inside a DB transaction.
 *
 * @param array  $payload Parsed preview payload
 * @param string $mode    'append' or 'clean'
 * @return array{ok: bool, counts?: array, error?: string}
 */
function execute_multisheet_import(array $payload, string $mode): array
{
    ensure_hierarchy_schema();

    $mode   = ($mode === 'clean') ? 'clean' : 'append';
    $tables = $payload['tables'] ?? [];
    $pdo    = get_db();

    $counts = [
        'settings'   => 0,
        'categories' => 0,
        'locations'  => 0,
        'assets'     => 0,
    ];

    try {
        $pdo->beginTransaction();

        if ($mode === 'clean') {
            // FK-safe deletion preserving users table
            $pdo->exec('UPDATE assets SET parent_asset_id = NULL');
            $pdo->exec('DELETE FROM assets');
            $pdo->exec('DELETE FROM categories');
            $pdo->exec('DELETE FROM locations');
        }

        // 1. Settings
        foreach ($tables['Settings']['rows'] ?? [] as $row) {
            if (!empty($row['errors'])) {
                continue;
            }
            $d      = $row['data'];
            $exists = $pdo->query('SELECT id FROM settings ORDER BY id ASC LIMIT 1')->fetchColumn();
            if ($exists) {
                $stmt = $pdo->prepare('
                    UPDATE settings
                    SET shop_name = ?, currency_symbol = ?, insurance_provider = ?, policy_number = ?, default_valuation_type = ?
                    WHERE id = ?
                ');
                $stmt->execute([
                    $d['shop_name'],
                    $d['currency_symbol'],
                    $d['insurance_provider'] !== '' ? $d['insurance_provider'] : null,
                    $d['policy_number'] !== '' ? $d['policy_number'] : null,
                    $d['default_valuation_type'],
                    $exists,
                ]);
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO settings (shop_name, currency_symbol, insurance_provider, policy_number, default_valuation_type)
                    VALUES (?, ?, ?, ?, ?)
                ');
                $stmt->execute([
                    $d['shop_name'],
                    $d['currency_symbol'],
                    $d['insurance_provider'] !== '' ? $d['insurance_provider'] : null,
                    $d['policy_number'] !== '' ? $d['policy_number'] : null,
                    $d['default_valuation_type'],
                ]);
            }
            $counts['settings']++;
            break; // Single settings row
        }

        // 2. Categories
        $catUpsert = $pdo->prepare('
            INSERT INTO categories (name, code_prefix, default_useful_life_years, description)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                name = VALUES(name),
                default_useful_life_years = VALUES(default_useful_life_years),
                description = VALUES(description)
        ');
        foreach ($tables['Categories']['rows'] ?? [] as $row) {
            if (!empty($row['errors'])) {
                continue;
            }
            $d = $row['data'];
            $catUpsert->execute([
                $d['name'],
                $d['code_prefix'],
                (int) $d['default_useful_life_years'],
                $d['description'] !== '' ? $d['description'] : null,
            ]);
            $counts['categories']++;
        }

        // 3. Locations
        $locUpsert = $pdo->prepare('
            INSERT INTO locations (name, notes)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE
                notes = VALUES(notes)
        ');
        foreach ($tables['Locations']['rows'] ?? [] as $row) {
            if (!empty($row['errors'])) {
                continue;
            }
            $d = $row['data'];
            $locUpsert->execute([
                $d['name'],
                $d['notes'] !== '' ? $d['notes'] : null,
            ]);
            $counts['locations']++;
        }

        // Build fresh lookup maps after Categories & Locations are inserted
        $catMap = [];
        foreach ($pdo->query('SELECT id, code_prefix FROM categories')->fetchAll() as $c) {
            $catMap[strtoupper(trim((string) $c['code_prefix']))] = (int) $c['id'];
        }
        $locMap = [];
        foreach ($pdo->query('SELECT id, name FROM locations')->fetchAll() as $l) {
            $locMap[strtolower(trim((string) $l['name']))] = (int) $l['id'];
        }

        // 4. Assets — Pass 1: Upsert all assets (parent_asset_id linked in Pass 2)
        $assetUpsert = $pdo->prepare('
            INSERT INTO assets (
                asset_code, name, description, category_id, location_id,
                parent_asset_id, brand_model, serial_number, purchase_date,
                purchase_price, is_bundle_included, useful_life_years,
                salvage_value, current_replacement_value, status,
                supplier_name, invoice_number, warranty_expiry, notes
            ) VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                name = VALUES(name),
                description = VALUES(description),
                category_id = VALUES(category_id),
                location_id = VALUES(location_id),
                brand_model = VALUES(brand_model),
                serial_number = VALUES(serial_number),
                purchase_date = VALUES(purchase_date),
                purchase_price = VALUES(purchase_price),
                is_bundle_included = VALUES(is_bundle_included),
                useful_life_years = VALUES(useful_life_years),
                salvage_value = VALUES(salvage_value),
                current_replacement_value = VALUES(current_replacement_value),
                status = VALUES(status),
                supplier_name = VALUES(supplier_name),
                invoice_number = VALUES(invoice_number),
                warranty_expiry = VALUES(warranty_expiry),
                notes = VALUES(notes)
        ');

        $pendingParents = [];
        foreach ($tables['Assets']['rows'] ?? [] as $row) {
            if (!empty($row['errors'])) {
                continue;
            }
            $d     = $row['data'];
            $catId = $catMap[strtoupper($d['category_prefix'])] ?? null;
            $locId = $locMap[strtolower($d['location_name'])] ?? null;

            if ($catId === null) {
                throw new RuntimeException(t('pages.excel_io.err_val_cat_missing', ['val' => $d['category_prefix']]));
            }
            if ($locId === null) {
                throw new RuntimeException(t('pages.excel_io.err_val_loc_missing', ['val' => $d['location_name']]));
            }

            $assetUpsert->execute([
                $d['asset_code'],
                $d['name'],
                $d['description'] !== '' ? $d['description'] : null,
                $catId,
                $locId,
                $d['brand_model'] !== '' ? $d['brand_model'] : null,
                $d['serial_number'] !== '' ? $d['serial_number'] : null,
                $d['purchase_date'],
                number_format((float) $d['purchase_price'], 2, '.', ''),
                (int) $d['is_bundle_included'],
                (int) $d['useful_life_years'],
                number_format((float) $d['salvage_value'], 2, '.', ''),
                number_format((float) $d['current_replacement_value'], 2, '.', ''),
                $d['status'],
                $d['supplier_name'] !== '' ? $d['supplier_name'] : null,
                $d['invoice_number'] !== '' ? $d['invoice_number'] : null,
                $d['warranty_expiry'] !== '' ? $d['warranty_expiry'] : null,
                $d['notes'] !== '' ? $d['notes'] : null,
            ]);

            $pendingParents[$d['asset_code']] = $d['parent_asset_code'];
            $counts['assets']++;
        }

        // 5. Assets — Pass 2: Resolve Parent-Child links safely
        if (!empty($pendingParents)) {
            $codeToId = [];
            foreach ($pdo->query('SELECT id, asset_code FROM assets')->fetchAll() as $a) {
                $codeToId[strtoupper(trim((string) $a['asset_code']))] = (int) $a['id'];
            }

            $linkStmt = $pdo->prepare('UPDATE assets SET parent_asset_id = ? WHERE id = ?');
            foreach ($pendingParents as $childCode => $parentCode) {
                $childId = $codeToId[$childCode] ?? null;
                if ($childId === null) {
                    continue;
                }
                if ($parentCode === '') {
                    $linkStmt->execute([null, $childId]);
                    continue;
                }
                $parentId = $codeToId[$parentCode] ?? null;
                if ($parentId === null) {
                    throw new RuntimeException(t('pages.excel_io.err_val_parent_missing', ['val' => $parentCode]));
                }
                if ($parentId === $childId) {
                    throw new RuntimeException(t('pages.excel_io.err_val_self_parent'));
                }
                $linkStmt->execute([$parentId, $childId]);
            }
        }

        $pdo->commit();
        get_settings(true);

        return ['ok' => true, 'counts' => $counts];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}
