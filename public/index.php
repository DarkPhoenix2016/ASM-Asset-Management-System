<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user     = require_login();
$settings = get_settings();

$allAssets = fetch_assets();

// Insurable on-premises assets (Active + Under Repair)
$insurableAssets = array_values(array_filter(
    $allAssets,
    static fn(array $a): bool => in_array($a['status'], ['Active', 'Under Repair'], true)
));

$allSummary       = summarize_asset_valuations($allAssets);
$insurableSummary = summarize_asset_valuations($insurableAssets);
$totals           = $insurableSummary['totals'];
$categoriesTable  = $insurableSummary['by_category'];

$allCategories = fetch_categories();
$catMap        = [];
foreach ($categoriesTable as $row) {
    $catMap[$row['category_id']] = $row;
}
$completeCategoryBreakdown = [];
foreach ($allCategories as $cat) {
    $cid = (int) $cat['id'];
    $completeCategoryBreakdown[] = $catMap[$cid] ?? [
        'category_id'       => $cid,
        'category_name'     => $cat['name'],
        'code_prefix'       => $cat['code_prefix'],
        'count'             => 0,
        'purchase_price'    => 0.0,
        'depreciated_value' => 0.0,
        'replacement_value' => 0.0,
    ];
}

// Location distribution (insurable assets)
$byLocation = [];
foreach ($insurableAssets as $a) {
    $loc = (string) $a['location_name'];
    if (!isset($byLocation[$loc])) {
        $byLocation[$loc] = ['name' => $loc, 'location_id' => $a['location_id'], 'count' => 0, 'replacement_value' => 0.0];
    }
    $byLocation[$loc]['count']++;
    $byLocation[$loc]['replacement_value'] += (float) $a['current_replacement_value'];
}
usort($byLocation, static fn($a, $b) => $b['replacement_value'] <=> $a['replacement_value']);

// Assets needing attention: Under Repair or Warranty expiring within 90 days
$today      = new DateTimeImmutable('today');
$plus90Days = $today->modify('+90 days');
$alerts     = [];
foreach ($insurableAssets as $a) {
    if ($a['status'] === 'Under Repair') {
        $alerts[] = ['asset' => $a, 'cls' => 'status-repair', 'label' => status_label('Under Repair')];
    } elseif (!empty($a['warranty_expiry'])) {
        try {
            $wDate = new DateTimeImmutable($a['warranty_expiry']);
            if ($wDate >= $today && $wDate <= $plus90Days) {
                $alerts[] = ['asset' => $a, 'cls' => 'status-retired', 'label' => t('pages.dashboard.warranty_ends', ['date' => $a['warranty_expiry']])];
            }
        } catch (Throwable) {
        }
    }
}

$pageTitle = t('pages.dashboard.title');
$activeNav = 'dashboard';
require_once APP_ROOT . '/includes/header.php';
?>

<!-- Modern Hero Banner -->
<div class="hero-banner mb-4">
    <div class="row align-items-center g-3 position-relative" style="z-index: 1;">
        <div class="col-lg-7">
            <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill mb-2 small fw-medium" style="background: rgba(255,255,255,0.12); color: #e0e7ff;">
                <i class="bi bi-shield-check text-info"></i>
                <span><?= te('common.fields.default_valuation_basis') ?>: <?= e(valuation_type_label((string) ($settings['default_valuation_type'] ?? 'depreciated'))) ?></span>
            </div>
            <h1 class="h3 fw-bold mb-1 text-white"><?= e($settings['shop_name']) ?></h1>
            <div class="small" style="color: #cbd5e1;">
                <?= te('common.fields.insurance_provider') ?>: <strong class="text-white"><?= e($settings['insurance_provider'] ?: t('common.not_set')) ?></strong>
                &middot; <?= te('common.fields.policy_number') ?>: <strong class="text-white font-monospace"><?= e($settings['policy_number'] ?: t('common.none')) ?></strong>
            </div>
        </div>
        <div class="col-lg-5 d-flex flex-wrap justify-content-lg-end gap-2">
            <a href="asset_form.php" class="btn btn-primary btn-sm px-3 py-2">
                <i class="bi bi-plus-lg me-1"></i><?= te('common.nav.asset_add') ?>
            </a>
            <a href="export.php?format=xlsx&amp;scope=all" class="btn btn-success btn-sm px-3 py-2">
                <i class="bi bi-file-earmark-excel me-1"></i><?= te('pages.dashboard.export_excel') ?>
            </a>
            <a href="labels.php" class="btn btn-light btn-sm px-3 py-2">
                <i class="bi bi-qr-code me-1"></i><?= te('common.nav.labels') ?>
            </a>
        </div>
    </div>
</div>

<!-- KPI Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card kpi-card h-100">
            <div class="card-body d-flex align-items-start justify-content-between gap-2">
                <div>
                    <div class="text-muted small fw-semibold"><?= te('pages.dashboard.kpi_active_assets') ?></div>
                    <div class="kpi-value num-tabular text-dark mt-2 mb-1"><?= (int) $allSummary['totals']['active_count'] ?></div>
                    <div class="small text-muted">
                        <?= te('pages.dashboard.kpi_active_meta', [
                            'repair' => (int) $allSummary['totals']['repair_count'],
                            'total'  => (int) $allSummary['totals']['count'],
                        ]) ?>
                    </div>
                </div>
                <div class="kpi-icon kpi-icon-indigo">
                    <i class="bi bi-box-seam-fill"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card kpi-card h-100">
            <div class="card-body d-flex align-items-start justify-content-between gap-2">
                <div>
                    <div class="text-muted small fw-semibold"><?= te('pages.dashboard.kpi_purchase_cost') ?></div>
                    <div class="kpi-value num-tabular text-dark mt-2 mb-1"><?= e(format_money($totals['purchase_price'])) ?></div>
                    <div class="small text-muted"><?= te('pages.dashboard.kpi_purchase_meta') ?></div>
                </div>
                <div class="kpi-icon kpi-icon-slate">
                    <i class="bi bi-receipt-cutoff"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card kpi-card h-100">
            <div class="card-body d-flex align-items-start justify-content-between gap-2">
                <div>
                    <div class="text-muted small fw-semibold"><?= te('pages.dashboard.kpi_acv') ?></div>
                    <div class="kpi-value num-tabular text-primary mt-2 mb-1"><?= e(format_money($totals['depreciated_value'])) ?></div>
                    <div class="small text-muted"><?= te('pages.dashboard.kpi_acv_meta') ?></div>
                </div>
                <div class="kpi-icon kpi-icon-sky">
                    <i class="bi bi-graph-down-arrow"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card kpi-card h-100">
            <div class="card-body d-flex align-items-start justify-content-between gap-2">
                <div>
                    <div class="text-muted small fw-semibold"><?= te('pages.dashboard.kpi_replacement') ?></div>
                    <div class="kpi-value num-tabular text-success mt-2 mb-1"><?= e(format_money($totals['replacement_value'])) ?></div>
                    <div class="small text-muted"><?= te('pages.dashboard.kpi_replacement_meta') ?></div>
                </div>
                <div class="kpi-icon kpi-icon-emerald">
                    <i class="bi bi-shield-fill-check"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Category Valuation Breakdown -->
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="h6 fw-bold mb-0"><?= te('pages.dashboard.category_summary_title') ?></h2>
            <div class="text-muted small"><?= te('pages.dashboard.category_summary_sub') ?></div>
        </div>
        <a href="assets.php" class="btn btn-outline-primary btn-sm px-3">
            <?= te('pages.dashboard.view_full_register') ?> <i class="bi bi-arrow-right ms-1"></i>
        </a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 table-asset">
            <thead>
                <tr>
                    <th><?= te('common.fields.asset_category') ?></th>
                    <th class="text-center"><?= te('pages.dashboard.col_prefix') ?></th>
                    <th class="text-center"><?= te('pages.dashboard.col_count') ?></th>
                    <th class="text-end"><?= te('common.fields.purchase_price') ?></th>
                    <th class="text-end"><?= te('common.fields.depreciated_value_full') ?></th>
                    <th class="text-end"><?= te('common.fields.replacement_value_full') ?></th>
                    <th class="text-end"><?= te('pages.dashboard.col_share') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($completeCategoryBreakdown as $row): ?>
                    <?php
                    $share = $totals['replacement_value'] > 0
                        ? ($row['replacement_value'] / $totals['replacement_value']) * 100
                        : 0.0;
                    ?>
                    <tr>
                        <td>
                            <a href="assets.php?category_id=<?= (int) $row['category_id'] ?>" class="text-decoration-none fw-semibold text-dark">
                                <?= e($row['category_name']) ?>
                            </a>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-light text-dark border asset-code-badge px-2 py-1"><?= e($row['code_prefix']) ?></span>
                        </td>
                        <td class="text-center fw-bold num-tabular"><?= (int) $row['count'] ?></td>
                        <td class="text-end num-tabular"><?= e(format_money($row['purchase_price'])) ?></td>
                        <td class="text-end num-tabular text-primary fw-semibold"><?= e(format_money($row['depreciated_value'])) ?></td>
                        <td class="text-end num-tabular text-success fw-semibold"><?= e(format_money($row['replacement_value'])) ?></td>
                        <td class="text-end" style="min-width: 140px;">
                            <div class="d-flex align-items-center justify-content-end gap-2">
                                <div class="progress flex-grow-1" style="height: 7px; max-width: 78px; border-radius: 99px;">
                                    <div class="progress-bar bg-success" style="width: <?= number_format($share, 1) ?>%; border-radius: 99px;"></div>
                                </div>
                                <span class="small text-muted num-tabular"><?= number_format($share, 1) ?>%</span>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="fw-bold">
                <tr>
                    <td colspan="2"><?= te('pages.dashboard.grand_total_insurable') ?></td>
                    <td class="text-center num-tabular"><?= (int) $totals['count'] ?></td>
                    <td class="text-end num-tabular"><?= e(format_money($totals['purchase_price'])) ?></td>
                    <td class="text-end num-tabular text-primary"><?= e(format_money($totals['depreciated_value'])) ?></td>
                    <td class="text-end num-tabular text-success"><?= e(format_money($totals['replacement_value'])) ?></td>
                    <td class="text-end num-tabular">100.0%</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<div class="row g-4">
    <!-- Valuation by Location -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-geo-alt-fill me-2 text-primary"></i><?= te('pages.dashboard.location_card_title') ?></h2>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($byLocation)): ?>
                    <div class="list-group-item text-muted small py-4 text-center"><?= te('pages.dashboard.location_empty') ?></div>
                <?php else: ?>
                    <?php foreach ($byLocation as $loc): ?>
                        <a href="assets.php?location_id=<?= (int) $loc['location_id'] ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3 border-light">
                            <div>
                                <div class="fw-semibold text-dark"><?= e($loc['name']) ?></div>
                                <div class="small text-muted"><?= te('pages.dashboard.location_items', ['count' => (int) $loc['count']]) ?></div>
                            </div>
                            <div class="fw-bold text-success num-tabular"><?= e(format_money($loc['replacement_value'])) ?></div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Repair & Warranty Notices -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-bell-fill me-2 text-warning"></i><?= te('pages.dashboard.alerts_card_title') ?></h2>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($alerts)): ?>
                    <div class="list-group-item text-muted small py-4 text-center">
                        <i class="bi bi-check-circle-fill text-success me-1"></i><?= te('pages.dashboard.alerts_empty') ?>
                    </div>
                <?php else: ?>
                    <?php foreach ($alerts as $item): ?>
                        <a href="asset_view.php?id=<?= (int) $item['asset']['id'] ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 py-3 border-light">
                            <div class="min-w-0">
                                <span class="asset-code-badge text-primary me-2"><?= e($item['asset']['asset_code']) ?></span>
                                <span class="fw-semibold text-dark"><?= e($item['asset']['name']) ?></span>
                                <div class="small text-muted text-truncate"><?= e($item['asset']['location_name']) ?> &middot; <?= e($item['asset']['brand_model']) ?></div>
                            </div>
                            <span class="status-pill <?= e($item['cls']) ?>"><span class="status-dot"></span><?= e($item['label']) ?></span>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
