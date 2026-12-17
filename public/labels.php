<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user       = require_login();
$settings   = get_settings();
$categories = fetch_categories();
$locations  = fetch_locations();

$singleId = (int) ($_GET['id'] ?? 0);
$layout   = ($_GET['layout'] ?? 'standard') === 'compact' ? 'compact' : 'standard';

if ($singleId > 0) {
    $one     = fetch_asset_by_id($singleId);
    $assets  = $one ? [$one] : [];
    $filters = extract_asset_filters([]);
} else {
    $filters = extract_asset_filters($_GET);
    $assets  = fetch_assets($filters);
}

// Compute base URL for QR code payload so scanning opens or identifies the item
$scheme      = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host        = $_SERVER['HTTP_HOST'] ?? 'localhost';
$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$pathSource  = is_string($requestPath) && $requestPath !== '' ? $requestPath : (string) ($_SERVER['SCRIPT_NAME'] ?? '/labels.php');
$baseDir     = rtrim(str_replace('\\', '/', dirname($pathSource)), '/');
$baseUrl     = $scheme . '://' . $host . $baseDir;

$pageTitle = t('pages.labels.title');
$activeNav = 'labels';
require_once APP_ROOT . '/includes/header.php';
?>

<div class="no-print">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1"><?= te('pages.labels.heading') ?></h1>
            <p class="text-muted small mb-0"><?= te('pages.labels.subheading') ?></p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary px-3" onclick="window.print()">
                <i class="bi bi-printer-fill me-1"></i><?= te('pages.labels.print_btn', ['count' => count($assets)]) ?>
            </button>
            <a href="assets.php" class="btn btn-outline-secondary px-3">
                <i class="bi bi-arrow-left me-1"></i><?= te('common.nav.assets') ?>
            </a>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <form method="get" action="labels.php" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="category_id" class="form-label small fw-semibold mb-1"><?= te('common.fields.category') ?></label>
                    <select class="form-select form-select-sm" id="category_id" name="category_id">
                        <option value=""><?= te('pages.assets.all_categories') ?></option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $filters['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
                                <?= e($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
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
                <div class="col-md-2">
                    <label for="status" class="form-label small fw-semibold mb-1"><?= te('common.fields.status') ?></label>
                    <select class="form-select form-select-sm" id="status" name="status">
                        <option value=""><?= te('pages.labels.all_statuses') ?></option>
                        <?php foreach (ASSET_STATUSES as $st): ?>
                            <option value="<?= e($st) ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>><?= e(status_label($st)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="layout" class="form-label small fw-semibold mb-1"><?= te('pages.labels.layout_label') ?></label>
                    <select class="form-select form-select-sm" id="layout" name="layout">
                        <option value="standard" <?= $layout === 'standard' ? 'selected' : '' ?>><?= te('pages.labels.layout_standard') ?></option>
                        <option value="compact" <?= $layout === 'compact' ? 'selected' : '' ?>><?= te('pages.labels.layout_compact') ?></option>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-dark btn-sm flex-grow-1"><?= te('pages.labels.filter_btn') ?></button>
                    <a href="labels.php" class="btn btn-outline-secondary btn-sm"><?= te('common.all') ?></a>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (empty($assets)): ?>
    <div class="alert alert-info border-0 rounded-4 no-print"><?= te('pages.labels.empty_message') ?></div>
<?php else: ?>
    <div class="label-grid <?= $layout === 'compact' ? 'compact-3' : '' ?>">
        <?php foreach ($assets as $asset): ?>
            <?php
            $qrPayload = sprintf(
                "%s | %s | SN:%s | %s/asset_view.php?id=%d",
                $asset['asset_code'],
                $asset['name'],
                $asset['serial_number'] ?: 'N/A',
                $baseUrl,
                (int) $asset['id']
            );
            ?>
            <div class="asset-label-card">
                <div class="asset-label-meta">
                    <div class="asset-label-shop"><?= e($settings['shop_name']) ?></div>
                    <div class="asset-label-code"><?= e($asset['asset_code']) ?></div>
                    <div class="asset-label-name"><?= e($asset['name']) ?></div>
                    <div class="asset-label-details">
                        <?php if (!empty($asset['parent_asset_code'])): ?>
                            <div><strong><?= te('pages.labels.parent_prefix') ?></strong> <?= e($asset['parent_asset_code']) ?></div>
                        <?php endif; ?>
                        <div><strong><?= te('common.fields.category') ?>:</strong> <?= e($asset['category_name']) ?></div>
                        <div><strong><?= te('common.fields.serial_number') ?>:</strong> <?= e($asset['serial_number'] ?: t('common.none')) ?></div>
                        <div><strong><?= te('common.fields.location') ?>:</strong> <?= e($asset['location_name']) ?></div>
                    </div>
                </div>
                <div class="asset-label-qr" data-qr="<?= e($qrPayload) ?>" aria-label="<?= te('pages.labels.qr_alt', ['code' => $asset['asset_code']]) ?>"></div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js" crossorigin="anonymous"></script>
<script>
(function () {
    const qrErrorMsg = <?= json_encode(t('pages.labels.qr_error')) ?>;
    const targets = document.querySelectorAll('.asset-label-qr[data-qr]');
    targets.forEach(function (el) {
        const text = el.getAttribute('data-qr') || '';
        if (typeof qrcode === 'function') {
            try {
                const qr = qrcode(0, 'M');
                qr.addData(text);
                qr.make();
                el.innerHTML = qr.createSvgTag({ scalable: true, margin: 1 });
            } catch (err) {
                el.innerHTML = '<span class="small text-muted">' + qrErrorMsg + '</span>';
            }
        } else {
            el.innerHTML = '<span class="small text-muted text-center">QR</span>';
        }
    });
})();
</script>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
