<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user  = require_login();
$id    = (int) ($_GET['id'] ?? 0);
$asset = $id > 0 ? fetch_asset_by_id($id) : null;

if (!$asset) {
    set_flash('danger', t('messages.assets.not_found'));
    redirect('assets.php');
}

$val           = $asset['valuation'];
$childAssets   = fetch_child_assets((int) $asset['id']);
$hasParent     = !empty($asset['parent_asset_id']) && !empty($asset['parent_asset_code']);
$isBundleInc   = $hasParent && !empty($asset['is_bundle_included']);

// Combined Setup Value (this asset + all linked child sub-assets)
$combinedSummary = summarize_asset_valuations(array_merge([$asset], $childAssets));

$pageTitle = $asset['asset_code'] . ' — ' . $asset['name'];
$activeNav = 'assets';
require_once APP_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <span class="badge bg-dark asset-code-badge px-2 py-1"><?= e($asset['asset_code']) ?></span>
            <?= status_badge($asset['status']) ?>
            <?php if ($hasParent): ?>
                <a href="asset_view.php?id=<?= (int) $asset['parent_asset_id'] ?>" class="badge bg-primary-subtle text-primary border border-primary-subtle text-decoration-none rounded-pill px-3 py-2">
                    <i class="bi bi-diagram-3 me-1"></i><?= te('pages.asset_view.belongs_to_label') ?>
                    <strong class="font-monospace ms-1"><?= e($asset['parent_asset_code']) ?></strong>
                    (<?= e($asset['parent_asset_name']) ?>)
                </a>
            <?php endif; ?>
        </div>
        <h1 class="h4 fw-bold mb-0"><?= e($asset['name']) ?></h1>
        <?php if (!empty($asset['brand_model'])): ?>
            <div class="text-muted small mt-1"><?= e($asset['brand_model']) ?></div>
        <?php endif; ?>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="assets.php" class="btn btn-outline-secondary btn-sm px-3">
            <i class="bi bi-arrow-left me-1"></i><?= te('pages.asset_view.back_register') ?>
        </a>
        <a href="labels.php?id=<?= (int) $asset['id'] ?>" class="btn btn-outline-dark btn-sm px-3">
            <i class="bi bi-qr-code me-1"></i><?= te('pages.asset_view.print_label') ?>
        </a>
        <a href="asset_form.php?id=<?= (int) $asset['id'] ?>" class="btn btn-primary btn-sm px-3">
            <i class="bi bi-pencil me-1"></i><?= te('common.edit') ?>
        </a>
        <?php if (is_admin()): ?>
            <form method="post" action="asset_delete.php" class="d-inline" onsubmit="return confirm(<?= e(json_encode(t('pages.asset_view.delete_confirm', ['code' => $asset['asset_code']]))) ?>);">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $asset['id'] ?>">
                <button type="submit" class="btn btn-outline-danger btn-sm px-3">
                    <i class="bi bi-trash me-1"></i><?= te('common.delete') ?>
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- Dual Valuation Highlight Row -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold"><?= te('pages.asset_view.card_purchase_price') ?></div>
                <?php if ($isBundleInc): ?>
                    <div class="h5 fw-bold text-primary mt-2 mb-1">
                        <a href="asset_view.php?id=<?= (int) $asset['parent_asset_id'] ?>" class="text-decoration-none">
                            <?= te('common.fields.included_in_parent', ['code' => $asset['parent_asset_code']]) ?>
                        </a>
                    </div>
                    <div class="small text-muted"><?= te('pages.asset_view.bundle_included_note', ['code' => $asset['parent_asset_code']]) ?></div>
                <?php else: ?>
                    <div class="kpi-value num-tabular text-dark mt-2 mb-1"><?= e(format_money($val['purchase_price'])) ?></div>
                    <div class="small text-muted"><?= te('pages.asset_view.purchased_on', ['date' => format_date($asset['purchase_date'])]) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold"><?= te('common.fields.depreciated_value_full') ?></div>
                <?php if ($isBundleInc): ?>
                    <div class="h5 fw-bold text-primary mt-2 mb-1">
                        <?= te('common.fields.included_in_parent', ['code' => $asset['parent_asset_code']]) ?>
                    </div>
                    <div class="small text-muted">
                        <?= te('pages.asset_view.elapsed_of_life', ['elapsed' => number_format($val['years_elapsed'], 2), 'life' => (int) $val['useful_life_years']]) ?>
                    </div>
                <?php else: ?>
                    <div class="kpi-value num-tabular text-primary mt-2 mb-1"><?= e(format_money($val['depreciated_value'])) ?></div>
                    <div class="small text-muted">
                        <?= e(format_money($val['annual_depreciation'])) ?> <?= te('common.per_year') ?> &middot;
                        <?= te('pages.asset_view.elapsed_of_life', ['elapsed' => number_format($val['years_elapsed'], 2), 'life' => (int) $val['useful_life_years']]) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold"><?= te('pages.asset_view.card_replacement') ?></div>
                <div class="kpi-value num-tabular text-success mt-2 mb-1"><?= e(format_money($val['replacement_value'])) ?></div>
                <div class="small text-muted">
                    <?= te('pages.asset_view.acv_diff', ['diff' => ($val['replacement_gap'] >= 0 ? '+' : '') . format_money($val['replacement_gap'])]) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Linked Sub-Assets / Components Section (Parent -> Children) -->
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="h6 fw-bold mb-0">
                <i class="bi bi-diagram-3-fill me-2 text-primary"></i><?= te('pages.asset_view.sub_assets_title') ?>
                <span class="badge bg-primary-subtle text-primary rounded-pill ms-1"><?= count($childAssets) ?></span>
            </h2>
            <div class="text-muted small"><?= te('pages.asset_view.sub_assets_sub') ?></div>
        </div>
        <a href="asset_form.php?parent_id=<?= (int) $asset['id'] ?>" class="btn btn-primary btn-sm px-3">
            <i class="bi bi-plus-lg me-1"></i><?= te('pages.asset_view.add_sub_asset') ?>
        </a>
    </div>

    <?php if (empty($childAssets)): ?>
        <div class="card-body text-center text-muted small py-4">
            <i class="bi bi-pc-display-horizontal fs-3 d-block mb-1 opacity-50"></i>
            <?= te('pages.asset_view.no_sub_assets') ?>
        </div>
    <?php else: ?>
        <!-- Combined Setup Value Banner -->
        <div class="px-3 py-3 bg-light border-bottom">
            <div class="small fw-bold text-dark mb-2">
                <i class="bi bi-layers-fill text-primary me-1"></i>
                <?= te('pages.asset_view.combined_setup_title', ['count' => count($childAssets)]) ?>
            </div>
            <div class="row g-2">
                <div class="col-md-4">
                    <div class="bg-white border rounded-3 px-3 py-2 d-flex justify-content-between align-items-center">
                        <span class="small text-muted"><?= te('pages.asset_view.combined_purchase') ?></span>
                        <strong class="num-tabular text-dark"><?= e(format_money($combinedSummary['totals']['purchase_price'])) ?></strong>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="bg-white border rounded-3 px-3 py-2 d-flex justify-content-between align-items-center">
                        <span class="small text-muted"><?= te('pages.asset_view.combined_acv') ?></span>
                        <strong class="num-tabular text-primary"><?= e(format_money($combinedSummary['totals']['depreciated_value'])) ?></strong>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="bg-white border rounded-3 px-3 py-2 d-flex justify-content-between align-items-center">
                        <span class="small text-muted"><?= te('pages.asset_view.combined_replacement') ?></span>
                        <strong class="num-tabular text-success"><?= e(format_money($combinedSummary['totals']['replacement_value'])) ?></strong>
                    </div>
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-asset">
                <thead>
                    <tr>
                        <th><?= te('common.fields.asset_code') ?></th>
                        <th><?= te('common.fields.name') ?></th>
                        <th><?= te('common.fields.serial_number') ?></th>
                        <th class="text-center"><?= te('common.fields.status') ?></th>
                        <th class="text-end"><?= te('common.fields.purchase_price') ?></th>
                        <th class="text-end"><?= te('common.fields.depreciated_value') ?></th>
                        <th class="text-end"><?= te('common.fields.replacement_value') ?></th>
                        <th class="text-end"><?= te('common.fields.actions_short') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($childAssets as $ch): ?>
                        <?php $chBundled = !empty($ch['is_bundle_included']); ?>
                        <tr>
                            <td class="text-nowrap">
                                <a href="asset_view.php?id=<?= (int) $ch['id'] ?>" class="text-decoration-none asset-code-badge text-primary">
                                    <i class="bi bi-arrow-return-right text-muted me-1"></i><?= e($ch['asset_code']) ?>
                                </a>
                            </td>
                            <td>
                                <a href="asset_view.php?id=<?= (int) $ch['id'] ?>" class="fw-semibold text-dark text-decoration-none">
                                    <?= e($ch['name']) ?>
                                </a>
                                <?php if (!empty($ch['brand_model'])): ?>
                                    <div class="small text-muted"><?= e($ch['brand_model']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="small font-monospace"><?= e($ch['serial_number'] ?: '—') ?></td>
                            <td class="text-center"><?= status_badge($ch['status']) ?></td>
                            <td class="text-end text-nowrap small num-tabular">
                                <?php if ($chBundled): ?>
                                    <span class="badge bg-light text-muted border fw-normal"><?= te('common.fields.included_in_parent', ['code' => $asset['asset_code']]) ?></span>
                                <?php else: ?>
                                    <?= e(format_money($ch['purchase_price'])) ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap small fw-semibold text-primary num-tabular">
                                <?php if ($chBundled): ?>
                                    <span class="text-muted fw-normal">—</span>
                                <?php else: ?>
                                    <?= e(format_money($ch['depreciated_value'])) ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap small fw-semibold text-success num-tabular">
                                <?= e(format_money($ch['current_replacement_value'])) ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="btn-group btn-group-sm">
                                    <a href="asset_view.php?id=<?= (int) $ch['id'] ?>" class="btn btn-light border" title="<?= te('pages.assets.action_view') ?>">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <a href="asset_form.php?id=<?= (int) $ch['id'] ?>" class="btn btn-light border text-primary" title="<?= te('pages.assets.action_edit') ?>">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <a href="labels.php?id=<?= (int) $ch['id'] ?>" class="btn btn-light border text-dark" title="<?= te('pages.assets.action_label') ?>">
                                        <i class="bi bi-qr-code"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <!-- Equipment Specifications -->
        <div class="card mb-4">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-info-circle-fill me-2 text-primary"></i><?= te('pages.asset_view.section_profile') ?></h2>
            </div>
            <div class="card-body">
                <div class="row g-3 small">
                    <div class="col-sm-6">
                        <div class="text-muted"><?= te('common.fields.asset_category') ?></div>
                        <div class="fw-semibold fs-6"><?= e($asset['category_name']) ?> (<?= e($asset['category_prefix']) ?>)</div>
                    </div>
                    <div class="col-sm-6">
                        <div class="text-muted"><?= te('common.fields.shop_location') ?></div>
                        <div class="fw-semibold fs-6"><?= e($asset['location_name']) ?></div>
                    </div>
                    <div class="col-sm-6">
                        <div class="text-muted"><?= te('common.fields.brand_model') ?></div>
                        <div class="fw-semibold"><?= e($asset['brand_model'] ?: '—') ?></div>
                    </div>
                    <div class="col-sm-6">
                        <div class="text-muted"><?= te('common.fields.serial_number') ?></div>
                        <div class="fw-semibold font-monospace"><?= e($asset['serial_number'] ?: '—') ?></div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted"><?= te('pages.asset_view.supplier') ?></div>
                        <div class="fw-semibold"><?= e($asset['supplier_name'] ?: '—') ?></div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted"><?= te('pages.asset_view.invoice_number') ?></div>
                        <div class="fw-semibold"><?= e($asset['invoice_number'] ?: '—') ?></div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted"><?= te('pages.asset_view.warranty_expiry') ?></div>
                        <div class="fw-semibold num-tabular"><?= e(format_date($asset['warranty_expiry'])) ?></div>
                    </div>
                    <div class="col-12">
                        <div class="text-muted"><?= te('common.fields.description') ?></div>
                        <div><?= nl2br(e($asset['description'] ?: t('pages.asset_view.no_description'))) ?></div>
                    </div>
                    <div class="col-12">
                        <div class="text-muted"><?= te('pages.asset_view.notes_heading') ?></div>
                        <div><?= nl2br(e($asset['notes'] ?: t('pages.asset_view.no_notes'))) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Straight-Line Depreciation Schedule Summary -->
        <div class="card">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-graph-down me-2 text-primary"></i><?= te('pages.asset_view.section_depreciation') ?></h2>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <div class="d-flex justify-content-between small mb-1">
                        <span><?= te('pages.asset_view.depreciated_percent') ?></span>
                        <strong class="num-tabular"><?= number_format($val['depreciation_percent'], 1) ?>%</strong>
                    </div>
                    <div class="progress" style="height: 10px; border-radius: 99px;">
                        <div class="progress-bar bg-primary" style="width: <?= number_format($val['depreciation_percent'], 1) ?>%; border-radius: 99px;"></div>
                    </div>
                </div>
                <div class="row g-3 small">
                    <div class="col-sm-4">
                        <div class="text-muted"><?= te('pages.asset_view.useful_life') ?></div>
                        <div class="fw-semibold"><?= te('common.years_word') ?> <?= (int) $val['useful_life_years'] ?></div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted"><?= te('pages.asset_view.remaining_life') ?></div>
                        <div class="fw-semibold num-tabular"><?= te('common.years_word') ?> <?= number_format($val['remaining_life_years'], 2) ?></div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted"><?= te('pages.asset_view.salvage_value') ?></div>
                        <div class="fw-semibold num-tabular"><?= e(format_money($val['salvage_value'])) ?></div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted"><?= te('pages.asset_view.annual_depreciation') ?></div>
                        <div class="fw-semibold num-tabular"><?= e(format_money($val['annual_depreciation'])) ?></div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted"><?= te('pages.asset_view.accumulated_depreciation') ?></div>
                        <div class="fw-semibold text-danger num-tabular"><?= e(format_money($val['accumulated_depreciation'])) ?></div>
                    </div>
                    <div class="col-sm-4">
                        <div class="text-muted"><?= te('pages.asset_view.last_updated') ?></div>
                        <div class="fw-semibold num-tabular"><?= e($asset['updated_at']) ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Photo & Invoice Documents -->
    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-camera-fill me-2 text-primary"></i><?= te('pages.asset_view.section_photo') ?></h2>
            </div>
            <div class="card-body text-center">
                <?php if (!empty($asset['photo_path'])): ?>
                    <a href="file.php?path=<?= urlencode($asset['photo_path']) ?>" target="_blank">
                        <img src="file.php?path=<?= urlencode($asset['photo_path']) ?>" alt="<?= e($asset['name']) ?>" class="img-fluid rounded-3 border" style="max-height: 280px;">
                    </a>
                <?php else: ?>
                    <div class="py-5 text-muted bg-light rounded-4 border">
                        <i class="bi bi-image fs-1 d-block mb-2 opacity-50"></i>
                        <div class="small"><?= te('pages.asset_view.no_photo') ?></div>
                        <a href="asset_form.php?id=<?= (int) $asset['id'] ?>" class="btn btn-outline-primary btn-sm mt-2"><?= te('pages.asset_view.add_photo') ?></a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-file-earmark-text-fill me-2 text-success"></i><?= te('pages.asset_view.section_receipt') ?></h2>
            </div>
            <div class="card-body">
                <?php if (!empty($asset['receipt_path'])): ?>
                    <div class="d-grid gap-2">
                        <a href="file.php?path=<?= urlencode($asset['receipt_path']) ?>" target="_blank" class="btn btn-outline-primary">
                            <i class="bi bi-box-arrow-up-right me-1"></i><?= te('pages.asset_view.view_receipt') ?>
                        </a>
                        <a href="file.php?path=<?= urlencode($asset['receipt_path']) ?>&amp;download=1" class="btn btn-light border btn-sm">
                            <i class="bi bi-download me-1"></i><?= te('pages.asset_view.download_copy') ?>
                        </a>
                    </div>
                <?php else: ?>
                    <div class="text-center py-3 text-muted small">
                        <i class="bi bi-file-earmark-x fs-2 d-block mb-1 opacity-50"></i>
                        <?= te('pages.asset_view.no_receipt') ?>
                        <div class="mt-2">
                            <a href="asset_form.php?id=<?= (int) $asset['id'] ?>" class="btn btn-outline-secondary btn-sm"><?= te('pages.asset_view.attach_receipt') ?></a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
