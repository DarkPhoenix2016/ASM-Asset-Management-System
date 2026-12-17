<?php
declare(strict_types=1);

/**
 * Asset Register Export Endpoint (.xlsx via PhpSpreadsheet or native .csv fallback)
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/exporter.php';

require_login();

$format = strtolower((string) ($_GET['format'] ?? 'xlsx'));
$scope  = strtolower((string) ($_GET['scope'] ?? 'all'));

if (!in_array($format, ['xlsx', 'csv'], true)) {
    $format = 'xlsx';
}

$filters = ($scope === 'filtered') ? extract_asset_filters($_GET) : extract_asset_filters([]);
$hasFilters = array_filter($filters, static fn($v) => $v !== '' && $v !== 0) !== [];
$scopeLabel = $hasFilters ? 'Filtered Assets' : 'All Assets';

$assets   = fetch_assets($filters);
$settings = get_settings();
$dateStr  = date('Y-m-d');
$prefix   = $hasFilters ? 'insurance_assets_filtered_' : 'insurance_assets_all_';

if ($format === 'xlsx') {
    if (!can_export_xlsx()) {
        set_flash('warning', t('messages.export.xlsx_fallback'));
        stream_insurance_csv($assets, $settings, $prefix . $dateStr . '.csv');
    }

    stream_insurance_xlsx($assets, $settings, $prefix . $dateStr . '.xlsx', $scopeLabel);
}

stream_insurance_csv($assets, $settings, $prefix . $dateStr . '.csv');
