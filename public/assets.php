<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user       = require_login();
$filters    = extract_asset_filters($_GET);
$assets     = fetch_assets($filters);
$summary    = summarize_asset_valuations($assets);
$categories = fetch_categories();
$locations  = fetch_locations();

$hasFilters           = array_filter($filters, static fn($v) => $v !== '' && $v !== 0) !== [];
$exportParamsFiltered = array_merge(['scope' => 'filtered'], $filters);

$pageTitle = t('pages.assets.title');
$activeNav = 'assets';
require_once APP_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1"><?= te('pages.assets.title') ?></h1>
        <p class="text-muted small mb-0">
            <?= te($hasFilters ? 'pages.assets.showing_filtered' : 'pages.assets.showing_all', ['count' => count($assets)]) ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="asset_form.php" class="btn btn-primary btn-sm px-3">
            <i class="bi bi-plus-lg me-1"></i><?= te('common.nav.asset_add_short') ?>
        </a>
        <div class="btn-group">
            <a href="<?= e(build_url('export.php', array_merge(['format' => 'xlsx'], $exportParamsFiltered))) ?>" class="btn btn-success btn-sm px-3">
                <i class="bi bi-file-earmark-excel me-1"></i><?= te($hasFilters ? 'pages.assets.export_filtered_xlsx' : 'pages.assets.export_all_xlsx') ?>
            </a>
            <button type="button" class="btn btn-success btn-sm dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="visually-hidden"><?= te('pages.assets.export_options') ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0 rounded-4 p-2">
                <li>
                    <a class="dropdown-item rounded-3 py-2" href="<?= e(build_url('export.php', array_merge(['format' => 'xlsx'], $exportParamsFiltered))) ?>">
                        <i class="bi bi-file-earmark-excel text-success me-2"></i><?= te('pages.assets.export_filtered_xlsx_menu') ?>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-3 py-2" href="<?= e(build_url('export.php', array_merge(['format' => 'csv'], $exportParamsFiltered))) ?>">
                        <i class="bi bi-filetype-csv text-primary me-2"></i><?= te('pages.assets.export_filtered_csv_menu') ?>
                    </a>
                </li>
                <li><hr class="dropdown-divider my-1"></li>
                <li>
                    <a class="dropdown-item rounded-3 py-2" href="export.php?format=xlsx&amp;scope=all">
                        <i class="bi bi-file-earmark-spreadsheet text-success me-2"></i><?= te('pages.assets.export_all_xlsx_menu') ?>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-3 py-2" href="export.php?format=csv&amp;scope=all">
                        <i class="bi bi-filetype-csv text-secondary me-2"></i><?= te('pages.assets.export_all_csv_menu') ?>
                    </a>
                </li>
                <?php if (is_admin()): ?>
                <li><hr class="dropdown-divider my-1"></li>
                <li>
                    <a class="dropdown-item rounded-3 py-2 fw-semibold text-primary" href="excel_io.php?download=full">
                        <i class="bi bi-layers text-primary me-2"></i><?= te('pages.excel_io.export_full_btn') ?>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item rounded-3 py-2" href="excel_io.php">
                        <i class="bi bi-file-earmark-arrow-up text-primary me-2"></i><?= te('common.nav.excel_io') ?>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </div>
        <a href="<?= e(build_url('labels.php', $filters)) ?>" class="btn btn-outline-dark btn-sm px-3">
            <i class="bi bi-qr-code me-1"></i><?= te('common.nav.labels') ?>
        </a>
    </div>
</div>

<!-- Filter & Search Bar -->
<div class="card mb-4">
    <div class="card-body">
        <form method="get" action="assets.php" class="row g-3 align-items-end">
            <div class="col-md-4 col-xl-3">
                <label for="q" class="form-label small fw-semibold mb-1"><?= te('pages.assets.search') ?></label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" id="q" name="q" placeholder="<?= te('pages.assets.search_placeholder') ?>" value="<?= e($filters['q']) ?>">
                </div>
            </div>
            <div class="col-sm-6 col-md-4 col-xl-2">
                <label for="category_id" class="form-label small fw-semibold mb-1"><?= te('common.fields.category') ?></label>
                <select class="form-select form-select-sm" id="category_id" name="category_id">
                    <option value=""><?= te('pages.assets.all_categories') ?></option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['id'] ?>" <?= $filters['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?> (<?= e($cat['code_prefix']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-6 col-md-4 col-xl-2">
                <label for="location_id" class="form-label small fw-semibold mb-1"><?= te('common.fields.location') ?></label>
                <select class="form-select form-select-sm" id="location_id" name="location_id">
                    <option value=""><?= te('pages.assets.all_locations') ?></option>
                    <?php foreach ($locations as $loc): ?>
                        <option value="<?= (int) $loc['id'] ?>" <?= $filters['location_id'] === (int) $loc['id'] ? 'selected' : '' ?>>
                            <?= e($loc['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-xl-1">
                <label for="status" class="form-label small fw-semibold mb-1"><?= te('common.fields.status') ?></label>
                <select class="form-select form-select-sm" id="status" name="status">
                    <option value=""><?= te('common.all') ?></option>
                    <?php foreach (ASSET_STATUSES as $st): ?>
                        <option value="<?= e($st) ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>><?= e(status_label($st)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-xl-2">
                <label for="hierarchy" class="form-label small fw-semibold mb-1"><?= te('pages.assets.hierarchy_label') ?></label>
                <select class="form-select form-select-sm" id="hierarchy" name="hierarchy">
                    <option value=""><?= te('pages.assets.hierarchy_all') ?></option>
                    <option value="parents" <?= $filters['hierarchy'] === 'parents' ? 'selected' : '' ?>><?= te('pages.assets.hierarchy_parents') ?></option>
                    <option value="children" <?= $filters['hierarchy'] === 'children' ? 'selected' : '' ?>><?= te('pages.assets.hierarchy_children') ?></option>
                </select>
            </div>
            <div class="col-sm-4 col-xl-1">
                <label for="date_from" class="form-label small fw-semibold mb-1"><?= te('pages.assets.date_from') ?></label>
                <input type="date" class="form-control form-control-sm" id="date_from" name="date_from" value="<?= e($filters['date_from']) ?>">
            </div>
            <div class="col-sm-4 col-xl-1">
                <label for="date_to" class="form-label small fw-semibold mb-1"><?= te('pages.assets.date_to') ?></label>
                <input type="date" class="form-control form-control-sm" id="date_to" name="date_to" value="<?= e($filters['date_to']) ?>">
            </div>
            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm px-3">
                    <i class="bi bi-funnel me-1"></i><?= te('pages.assets.apply_filters') ?>
                </button>
                <?php if ($hasFilters): ?>
                    <a href="assets.php" class="btn btn-outline-secondary btn-sm px-3">
                        <i class="bi bi-x-circle me-1"></i><?= te('pages.assets.clear_filters') ?>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Asset Register Table -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 table-asset">
            <thead>
                <tr>
                    <th><?= te('common.fields.asset_code') ?></th>
                    <th><?= te('common.fields.parent_code') ?></th>
                    <th><?= te('common.fields.name') ?></th>
                    <th><?= te('common.fields.category') ?></th>
                    <th><?= te('common.fields.location') ?></th>
                    <th><?= te('common.fields.serial_number') ?></th>
                    <th><?= te('common.fields.purchase_date') ?></th>
                    <th class="text-end"><?= te('common.fields.purchase_price') ?></th>
                    <th class="text-end"><?= te('common.fields.depreciated_value') ?></th>
                    <th class="text-end"><?= te('common.fields.replacement_value') ?></th>
                    <th class="text-center"><?= te('common.fields.status') ?></th>
                    <th class="text-end"><?= te('common.fields.actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assets)): ?>
                    <tr>
                        <td colspan="12" class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                            <?= te('pages.assets.empty_message') ?>
                            <?php if ($hasFilters): ?>
                                <div class="mt-3"><a href="assets.php" class="btn btn-sm btn-outline-primary"><?= te('pages.assets.clear_filters') ?></a></div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($assets as $asset): ?>
                        <?php
                        $isChild      = !empty($asset['parent_asset_id']) && !empty($asset['parent_asset_code']);
                        $isBundled    = $isChild && !empty($asset['is_bundle_included']);
                        $childCount   = (int) ($asset['child_count'] ?? 0);
                        ?>
                        <tr class="<?= $isChild ? 'bg-light bg-opacity-50' : '' ?>">
                            <td class="text-nowrap">
                                <a href="asset_view.php?id=<?= (int) $asset['id'] ?>" class="text-decoration-none asset-code-badge text-primary <?= $isChild ? 'ps-2' : '' ?>">
                                    <?php if ($isChild): ?>
                                        <i class="bi bi-arrow-return-right text-muted me-1"></i>
                                    <?php endif; ?>
                                    <?= e($asset['asset_code']) ?>
                                </a>
                            </td>
                            <td class="text-nowrap">
                                <?php if ($isChild): ?>
                                    <a href="asset_view.php?id=<?= (int) $asset['parent_asset_id'] ?>" class="badge bg-primary-subtle text-primary border border-primary-subtle text-decoration-none asset-code-badge" title="<?= e($asset['parent_asset_name']) ?>">
                                        <i class="bi bi-diagram-3 me-1"></i><?= e($asset['parent_asset_code']) ?>
                                    </a>
                                <?php elseif ($childCount > 0): ?>
                                    <a href="asset_view.php?id=<?= (int) $asset['id'] ?>" class="badge bg-light text-dark border text-decoration-none rounded-pill" style="font-size: 12.5px;">
                                        <i class="bi bi-diagram-3-fill text-primary me-1"></i><?= te('pages.assets.sub_assets_badge', ['count' => $childCount]) ?>
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <?php if (!empty($asset['photo_path'])): ?>
                                        <img src="file.php?path=<?= urlencode($asset['photo_path']) ?>" alt="<?= e($asset['name']) ?>" class="asset-thumb">
                                    <?php else: ?>
                                        <span class="asset-thumb-placeholder"><i class="bi <?= $isChild ? 'bi-cpu' : 'bi-printer' ?>"></i></span>
                                    <?php endif; ?>
                                    <div>
                                        <a href="asset_view.php?id=<?= (int) $asset['id'] ?>" class="fw-semibold text-dark text-decoration-none">
                                            <?= e($asset['name']) ?>
                                        </a>
                                        <?php if (!empty($asset['brand_model'])): ?>
                                            <div class="small text-muted"><?= e($asset['brand_model']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td class="small fw-medium"><?= e($asset['category_name']) ?></td>
                            <td class="small text-muted"><?= e($asset['location_name']) ?></td>
                            <td class="small font-monospace"><?= e($asset['serial_number'] ?: '—') ?></td>
                            <td class="small text-nowrap num-tabular"><?= e(format_date($asset['purchase_date'])) ?></td>
                            <td class="text-end text-nowrap small num-tabular">
                                <?php if ($isBundled): ?>
                                    <span class="badge bg-light text-muted border fw-normal">
                                        <?= te('common.fields.included_in_parent', ['code' => $asset['parent_asset_code']]) ?>
                                    </span>
                                <?php else: ?>
                                    <?= e(format_money($asset['purchase_price'])) ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap fw-semibold text-primary num-tabular">
                                <?php if ($isBundled): ?>
                                    <span class="text-muted fw-normal small">—</span>
                                <?php else: ?>
                                    <?= e(format_money($asset['depreciated_value'])) ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap fw-semibold text-success num-tabular"><?= e(format_money($asset['current_replacement_value'])) ?></td>
                            <td class="text-center"><?= status_badge($asset['status']) ?></td>
                            <td class="text-end text-nowrap">
                                <div class="btn-group btn-group-sm">
                                    <a href="asset_view.php?id=<?= (int) $asset['id'] ?>" class="btn btn-light border" title="<?= te('pages.assets.action_view') ?>">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <a href="asset_form.php?id=<?= (int) $asset['id'] ?>" class="btn btn-light border text-primary" title="<?= te('pages.assets.action_edit') ?>">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <a href="labels.php?id=<?= (int) $asset['id'] ?>" class="btn btn-light border text-dark" title="<?= te('pages.assets.action_label') ?>">
                                        <i class="bi bi-qr-code"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($assets)): ?>
            <tfoot class="fw-bold">
                <tr>
                    <td colspan="7"><?= te('pages.assets.totals_shown', ['count' => count($assets)]) ?></td>
                    <td class="text-end text-nowrap num-tabular"><?= e(format_money($summary['totals']['purchase_price'])) ?></td>
                    <td class="text-end text-nowrap text-primary num-tabular"><?= e(format_money($summary['totals']['depreciated_value'])) ?></td>
                    <td class="text-end text-nowrap text-success num-tabular"><?= e(format_money($summary['totals']['replacement_value'])) ?></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
