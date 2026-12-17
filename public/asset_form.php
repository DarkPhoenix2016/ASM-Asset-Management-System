<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user       = require_login();
$settings   = get_settings();
$categories = fetch_categories();
$locations  = fetch_locations();

$editId   = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit   = $editId > 0;
$existing = null;

if ($isEdit) {
    $existing = fetch_asset_by_id($editId);
    if (!$existing) {
        set_flash('danger', t('messages.assets.not_found'));
        redirect('assets.php');
    }
}

$parentCandidates = fetch_parent_candidates($isEdit ? $editId : null);

// Optional prefill when adding a sub-asset directly from a Parent Asset page (?parent_id=X)
$prefillParentId = (!$isEdit && isset($_GET['parent_id'])) ? (int) $_GET['parent_id'] : 0;
$prefillParent   = $prefillParentId > 0 ? fetch_asset_by_id($prefillParentId) : null;

$defaultCategoryId = $prefillParent
    ? (int) $prefillParent['category_id']
    : (!empty($categories) ? (int) $categories[0]['id'] : 0);
$suggested = (!$isEdit && $defaultCategoryId > 0)
    ? generate_next_asset_code($defaultCategoryId)
    : ['code' => '', 'default_useful_life_years' => 5];

$form = $existing ?? [
    'asset_code'                => $suggested['code'],
    'name'                      => '',
    'description'               => '',
    'category_id'               => $defaultCategoryId,
    'location_id'               => $prefillParent ? (int) $prefillParent['location_id'] : (!empty($locations) ? (int) $locations[0]['id'] : 0),
    'parent_asset_id'           => $prefillParent ? (int) $prefillParent['id'] : null,
    'is_bundle_included'        => 0,
    'brand_model'               => '',
    'serial_number'             => '',
    'purchase_date'             => $prefillParent ? (string) $prefillParent['purchase_date'] : date('Y-m-d'),
    'purchase_price'            => '',
    'useful_life_years'         => $suggested['default_useful_life_years'],
    'salvage_value'             => '0.00',
    'current_replacement_value' => '',
    'status'                    => 'Active',
    'supplier_name'             => $prefillParent ? (string) ($prefillParent['supplier_name'] ?? '') : '',
    'invoice_number'            => $prefillParent ? (string) ($prefillParent['invoice_number'] ?? '') : '',
    'warranty_expiry'           => $prefillParent ? (string) ($prefillParent['warranty_expiry'] ?? '') : '',
    'photo_path'                => null,
    'receipt_path'              => null,
    'notes'                     => '',
];

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $rawParentId     = (int) ($_POST['parent_asset_id'] ?? 0);
    $parentAssetId   = $rawParentId > 0 ? $rawParentId : null;
    $isBundleInc     = !empty($_POST['is_bundle_included']) ? 1 : 0;

    $form = [
        'asset_code'                => strtoupper(trim((string) ($_POST['asset_code'] ?? ''))),
        'name'                      => trim((string) ($_POST['name'] ?? '')),
        'description'               => trim((string) ($_POST['description'] ?? '')),
        'category_id'               => (int) ($_POST['category_id'] ?? 0),
        'location_id'               => (int) ($_POST['location_id'] ?? 0),
        'parent_asset_id'           => $parentAssetId,
        'is_bundle_included'        => $isBundleInc,
        'brand_model'               => trim((string) ($_POST['brand_model'] ?? '')),
        'serial_number'             => trim((string) ($_POST['serial_number'] ?? '')),
        'purchase_date'             => trim((string) ($_POST['purchase_date'] ?? '')),
        'purchase_price'            => $isBundleInc ? '0.00' : trim((string) ($_POST['purchase_price'] ?? '')),
        'useful_life_years'         => (int) ($_POST['useful_life_years'] ?? 0),
        'salvage_value'             => $isBundleInc ? '0.00' : trim((string) ($_POST['salvage_value'] ?? '0')),
        'current_replacement_value' => trim((string) ($_POST['current_replacement_value'] ?? '')),
        'status'                    => (string) ($_POST['status'] ?? 'Active'),
        'supplier_name'             => trim((string) ($_POST['supplier_name'] ?? '')),
        'invoice_number'            => trim((string) ($_POST['invoice_number'] ?? '')),
        'warranty_expiry'           => trim((string) ($_POST['warranty_expiry'] ?? '')),
        'photo_path'                => $existing['photo_path'] ?? null,
        'receipt_path'              => $existing['receipt_path'] ?? null,
        'notes'                     => trim((string) ($_POST['notes'] ?? '')),
    ];

    if ($form['asset_code'] === '') {
        $errors[] = t('pages.asset_form.err_code_required');
    } elseif (!preg_match('/^[A-Z0-9._-]{2,50}$/', $form['asset_code'])) {
        $errors[] = t('pages.asset_form.err_code_format');
    }

    if ($form['name'] === '') {
        $errors[] = t('pages.asset_form.err_name_required');
    }

    if ($form['category_id'] <= 0) {
        $errors[] = t('pages.asset_form.err_category_required');
    }

    if ($form['location_id'] <= 0) {
        $errors[] = t('pages.asset_form.err_location_required');
    }

    if ($parentAssetId !== null) {
        if ($isEdit && would_create_hierarchy_cycle($editId, $parentAssetId)) {
            $errors[] = t('pages.asset_form.err_parent_cycle');
        } else {
            $pdo     = get_db();
            $chkStmt = $pdo->prepare('SELECT id FROM assets WHERE id = ? LIMIT 1');
            $chkStmt->execute([$parentAssetId]);
            if (!$chkStmt->fetch()) {
                $errors[] = t('pages.asset_form.err_parent_invalid');
            }
        }
    }

    if ($isBundleInc && $parentAssetId === null) {
        $errors[] = t('pages.asset_form.err_bundle_needs_parent');
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['purchase_date'])) {
        $errors[] = t('pages.asset_form.err_purchase_date');
    }

    if (!$isBundleInc && (!is_numeric($form['purchase_price']) || (float) $form['purchase_price'] < 0)) {
        $errors[] = t('pages.asset_form.err_purchase_price');
    }

    if ($form['useful_life_years'] < 1 || $form['useful_life_years'] > 100) {
        $errors[] = t('pages.asset_form.err_useful_life');
    }

    if ($form['salvage_value'] === '') {
        $form['salvage_value'] = '0.00';
    }
    if (!$isBundleInc) {
        if (!is_numeric($form['salvage_value']) || (float) $form['salvage_value'] < 0) {
            $errors[] = t('pages.asset_form.err_salvage_invalid');
        } elseif (is_numeric($form['purchase_price']) && (float) $form['salvage_value'] > (float) $form['purchase_price']) {
            $errors[] = t('pages.asset_form.err_salvage_gt_price');
        }
    }

    if (!is_numeric($form['current_replacement_value']) || (float) $form['current_replacement_value'] < 0) {
        $errors[] = t('pages.asset_form.err_replacement_invalid');
    }

    if (!in_array($form['status'], ASSET_STATUSES, true)) {
        $errors[] = t('pages.asset_form.err_status_invalid');
    }

    if ($form['warranty_expiry'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['warranty_expiry'])) {
        $errors[] = t('pages.asset_form.err_warranty_date');
    }

    if (empty($errors)) {
        $pdo     = get_db();
        $dupStmt = $pdo->prepare('SELECT id FROM assets WHERE asset_code = ? AND id != ? LIMIT 1');
        $dupStmt->execute([$form['asset_code'], $editId]);
        if ($dupStmt->fetch()) {
            $errors[] = t('pages.asset_form.err_code_duplicate', ['code' => $form['asset_code']]);
        }
    }

    $newPhotoPath   = null;
    $newReceiptPath = null;
    $removePhoto    = !empty($_POST['remove_photo']);
    $removeReceipt  = !empty($_POST['remove_receipt']);

    if (empty($errors) && isset($_FILES['photo'])) {
        $photoRes = handle_asset_upload($_FILES['photo'], 'photo');
        if (!$photoRes['ok']) {
            $errors[] = $photoRes['error'];
        } else {
            $newPhotoPath = $photoRes['path'];
        }
    }

    if (empty($errors) && isset($_FILES['receipt'])) {
        $receiptRes = handle_asset_upload($_FILES['receipt'], 'receipt');
        if (!$receiptRes['ok']) {
            $errors[] = $receiptRes['error'];
            if ($newPhotoPath) {
                delete_uploaded_file($newPhotoPath);
            }
        } else {
            $newReceiptPath = $receiptRes['path'];
        }
    }

    if (empty($errors)) {
        $finalPhotoPath   = $existing['photo_path'] ?? null;
        $finalReceiptPath = $existing['receipt_path'] ?? null;

        if ($newPhotoPath !== null) {
            if ($finalPhotoPath) {
                delete_uploaded_file($finalPhotoPath);
            }
            $finalPhotoPath = $newPhotoPath;
        } elseif ($removePhoto && $finalPhotoPath) {
            delete_uploaded_file($finalPhotoPath);
            $finalPhotoPath = null;
        }

        if ($newReceiptPath !== null) {
            if ($finalReceiptPath) {
                delete_uploaded_file($finalReceiptPath);
            }
            $finalReceiptPath = $newReceiptPath;
        } elseif ($removeReceipt && $finalReceiptPath) {
            delete_uploaded_file($finalReceiptPath);
            $finalReceiptPath = null;
        }

        $pdo    = get_db();
        $params = [
            $form['asset_code'],
            $form['name'],
            $form['description'] !== '' ? $form['description'] : null,
            $form['category_id'],
            $form['location_id'],
            $parentAssetId,
            $form['brand_model'] !== '' ? $form['brand_model'] : null,
            $form['serial_number'] !== '' ? $form['serial_number'] : null,
            $form['purchase_date'],
            number_format((float) $form['purchase_price'], 2, '.', ''),
            $isBundleInc,
            $form['useful_life_years'],
            number_format((float) $form['salvage_value'], 2, '.', ''),
            number_format((float) $form['current_replacement_value'], 2, '.', ''),
            $form['status'],
            $form['supplier_name'] !== '' ? $form['supplier_name'] : null,
            $form['invoice_number'] !== '' ? $form['invoice_number'] : null,
            $form['warranty_expiry'] !== '' ? $form['warranty_expiry'] : null,
            $finalPhotoPath,
            $finalReceiptPath,
            $form['notes'] !== '' ? $form['notes'] : null,
        ];

        if ($isEdit) {
            $params[] = $editId;
            $stmt     = $pdo->prepare('
                UPDATE assets SET
                    asset_code = ?, name = ?, description = ?, category_id = ?, location_id = ?,
                    parent_asset_id = ?, brand_model = ?, serial_number = ?, purchase_date = ?,
                    purchase_price = ?, is_bundle_included = ?, useful_life_years = ?,
                    salvage_value = ?, current_replacement_value = ?, status = ?,
                    supplier_name = ?, invoice_number = ?, warranty_expiry = ?,
                    photo_path = ?, receipt_path = ?, notes = ?
                WHERE id = ?
            ');
            $stmt->execute($params);
            set_flash('success', t('pages.asset_form.flash_updated', ['code' => $form['asset_code']]));
            redirect('asset_view.php?id=' . $editId);
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO assets (
                    asset_code, name, description, category_id, location_id,
                    parent_asset_id, brand_model, serial_number, purchase_date,
                    purchase_price, is_bundle_included, useful_life_years,
                    salvage_value, current_replacement_value, status,
                    supplier_name, invoice_number, warranty_expiry,
                    photo_path, receipt_path, notes
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute($params);
            $newId = (int) $pdo->lastInsertId();
            set_flash('success', t('pages.asset_form.flash_created', ['code' => $form['asset_code']]));
            redirect('asset_view.php?id=' . $newId);
        }
    }
}

$pageTitle = $isEdit ? t('pages.asset_form.title_edit', ['code' => $form['asset_code']]) : t('pages.asset_form.title_add');
$activeNav = $isEdit ? 'assets' : 'asset_add';
require_once APP_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">
            <?= $isEdit ? te('pages.asset_form.heading_edit', ['code' => $form['asset_code']]) : te('pages.asset_form.heading_add') ?>
        </h1>
        <p class="text-muted small mb-0"><?= te('pages.asset_form.subheading') ?></p>
    </div>
    <a href="<?= $isEdit ? 'asset_view.php?id=' . $editId : ($prefillParent ? 'asset_view.php?id=' . (int) $prefillParent['id'] : 'assets.php') ?>" class="btn btn-outline-secondary btn-sm px-3">
        <i class="bi bi-arrow-left me-1"></i><?= te('common.back') ?>
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger border-0 rounded-4 shadow-sm mb-4">
        <strong><?= te('pages.asset_form.error_heading') ?></strong>
        <ul class="mb-0 mt-1 ps-3 small">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="row g-4" id="assetForm">
    <?= csrf_field() ?>
    <?php if ($isEdit): ?>
        <input type="hidden" name="id" value="<?= $editId ?>">
    <?php endif; ?>

    <!-- Left Column -->
    <div class="col-lg-8">
        <!-- Identification Section -->
        <div class="card mb-4">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-tag-fill me-2 text-primary"></i><?= te('pages.asset_form.section_identification') ?></h2>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="category_id" class="form-label small fw-semibold"><?= te('common.fields.asset_category') ?> <span class="text-danger">*</span></label>
                        <select class="form-select" id="category_id" name="category_id" required>
                            <option value=""><?= te('pages.asset_form.select_category') ?></option>
                            <?php foreach ($categories as $cat): ?>
                                <option
                                    value="<?= (int) $cat['id'] ?>"
                                    data-prefix="<?= e($cat['code_prefix']) ?>"
                                    data-life="<?= (int) $cat['default_useful_life_years'] ?>"
                                    <?= (int) $form['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($cat['name']) ?> (<?= e($cat['code_prefix']) ?> — <?= te('common.years_short') ?> <?= (int) $cat['default_useful_life_years'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="asset_code" class="form-label small fw-semibold"><?= te('common.fields.asset_code') ?> <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="text" class="form-control font-monospace text-uppercase" id="asset_code" name="asset_code" value="<?= e($form['asset_code']) ?>" required maxlength="50">
                            <button type="button" class="btn btn-outline-secondary" id="btnSuggestCode" title="<?= te('pages.asset_form.suggest_code_title') ?>">
                                <i class="bi bi-magic"></i>
                            </button>
                        </div>
                        <div class="form-text"><?= te('pages.asset_form.code_hint') ?></div>
                    </div>

                    <div class="col-md-8">
                        <label for="name" class="form-label small fw-semibold"><?= te('common.fields.name') ?> <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="name" name="name" value="<?= e($form['name']) ?>" placeholder="<?= te('pages.asset_form.name_placeholder') ?>" required maxlength="160">
                    </div>
                    <div class="col-md-4">
                        <label for="status" class="form-label small fw-semibold"><?= te('common.fields.status') ?> <span class="text-danger">*</span></label>
                        <select class="form-select" id="status" name="status" required>
                            <?php foreach (ASSET_STATUSES as $st): ?>
                                <option value="<?= e($st) ?>" <?= $form['status'] === $st ? 'selected' : '' ?>><?= e(status_label($st)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="brand_model" class="form-label small fw-semibold"><?= te('common.fields.brand_model') ?></label>
                        <input type="text" class="form-control" id="brand_model" name="brand_model" value="<?= e($form['brand_model']) ?>" placeholder="<?= te('pages.asset_form.brand_placeholder') ?>" maxlength="150">
                    </div>
                    <div class="col-md-6">
                        <label for="serial_number" class="form-label small fw-semibold"><?= te('pages.asset_form.serial_label') ?></label>
                        <input type="text" class="form-control font-monospace" id="serial_number" name="serial_number" value="<?= e($form['serial_number']) ?>" placeholder="<?= te('pages.asset_form.serial_placeholder') ?>" maxlength="120">
                    </div>

                    <div class="col-md-6">
                        <label for="location_id" class="form-label small fw-semibold"><?= te('common.fields.shop_location') ?> <span class="text-danger">*</span></label>
                        <select class="form-select" id="location_id" name="location_id" required>
                            <option value=""><?= te('pages.asset_form.select_location') ?></option>
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= (int) $loc['id'] ?>" <?= (int) $form['location_id'] === (int) $loc['id'] ? 'selected' : '' ?>>
                                    <?= e($loc['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Parent-Child Hierarchy Link -->
                    <div class="col-md-6">
                        <label for="parent_asset_id" class="form-label small fw-semibold">
                            <i class="bi bi-diagram-3 me-1 text-primary"></i><?= te('pages.asset_form.parent_asset_label') ?>
                        </label>
                        <select class="form-select" id="parent_asset_id" name="parent_asset_id">
                            <option value="" data-code=""><?= te('pages.asset_form.parent_asset_none') ?></option>
                            <?php foreach ($parentCandidates as $cand): ?>
                                <option
                                    value="<?= (int) $cand['id'] ?>"
                                    data-code="<?= e($cand['asset_code']) ?>"
                                    <?= (int) ($form['parent_asset_id'] ?? 0) === (int) $cand['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($cand['asset_code']) ?> — <?= e($cand['name']) ?> (<?= e($cand['location_name']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text"><?= te('pages.asset_form.parent_asset_hint') ?></div>
                    </div>

                    <div class="col-12">
                        <label for="description" class="form-label small fw-semibold"><?= te('pages.asset_form.desc_label') ?></label>
                        <textarea class="form-control" id="description" name="description" rows="2" placeholder="<?= te('pages.asset_form.desc_placeholder') ?>"><?= e($form['description']) ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <!-- Purchase & Dual Insurance Valuation Section -->
        <div class="card mb-4">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-calculator-fill me-2 text-success"></i><?= te('pages.asset_form.section_valuation') ?></h2>
            </div>
            <div class="card-body">
                <!-- Parent-Only Bundle Pricing Toggle (shown when Parent Asset selected) -->
                <div id="bundlePricingWrap" class="alert alert-primary bg-primary-subtle border-0 rounded-3 mb-3 py-2 px-3 <?= empty($form['parent_asset_id']) ? 'd-none' : '' ?>">
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" value="1" id="is_bundle_included" name="is_bundle_included" <?= !empty($form['is_bundle_included']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold small text-dark" for="is_bundle_included">
                            <?= te('pages.asset_form.bundle_included_label') ?>
                        </label>
                    </div>
                    <div class="small text-muted" id="bundleIncludedHint"><?= te('pages.asset_form.bundle_pricing_tip') ?></div>
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="purchase_date" class="form-label small fw-semibold"><?= te('common.fields.purchase_date') ?> <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" id="purchase_date" name="purchase_date" value="<?= e($form['purchase_date']) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label for="purchase_price" class="form-label small fw-semibold"><?= te('common.fields.purchase_price') ?> (<?= e($settings['currency_symbol']) ?>) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0" class="form-control num-tabular" id="purchase_price" name="purchase_price" value="<?= e($form['purchase_price']) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label for="current_replacement_value" class="form-label small fw-semibold"><?= te('pages.asset_form.replacement_label') ?> (<?= e($settings['currency_symbol']) ?>) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0" class="form-control border-success num-tabular" id="current_replacement_value" name="current_replacement_value" value="<?= e($form['current_replacement_value']) ?>" required>
                        <div class="form-text"><?= te('pages.asset_form.replacement_hint') ?></div>
                    </div>

                    <div class="col-md-4">
                        <label for="useful_life_years" class="form-label small fw-semibold"><?= te('pages.asset_form.useful_life_label') ?> <span class="text-danger">*</span></label>
                        <input type="number" min="1" max="100" class="form-control num-tabular" id="useful_life_years" name="useful_life_years" value="<?= e($form['useful_life_years']) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label for="salvage_value" class="form-label small fw-semibold"><?= te('pages.asset_form.salvage_label') ?> (<?= e($settings['currency_symbol']) ?>)</label>
                        <input type="number" step="0.01" min="0" class="form-control num-tabular" id="salvage_value" name="salvage_value" value="<?= e($form['salvage_value']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label for="warranty_expiry" class="form-label small fw-semibold"><?= te('pages.asset_form.warranty_label') ?></label>
                        <input type="date" class="form-control" id="warranty_expiry" name="warranty_expiry" value="<?= e($form['warranty_expiry']) ?>">
                    </div>

                    <div class="col-md-6">
                        <label for="supplier_name" class="form-label small fw-semibold"><?= te('pages.asset_form.supplier_label') ?></label>
                        <input type="text" class="form-control" id="supplier_name" name="supplier_name" value="<?= e($form['supplier_name']) ?>" maxlength="150">
                    </div>
                    <div class="col-md-6">
                        <label for="invoice_number" class="form-label small fw-semibold"><?= te('pages.asset_form.invoice_label') ?></label>
                        <input type="text" class="form-control" id="invoice_number" name="invoice_number" value="<?= e($form['invoice_number']) ?>" maxlength="100">
                    </div>

                    <div class="col-12">
                        <label for="notes" class="form-label small fw-semibold"><?= te('pages.asset_form.notes_label') ?></label>
                        <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="<?= te('pages.asset_form.notes_placeholder') ?>"><?= e($form['notes']) ?></textarea>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Live Valuation Preview & Attachments -->
    <div class="col-lg-4">
        <div class="card mb-4 overflow-hidden">
            <div class="p-3 text-white" style="background: linear-gradient(135deg, #0f172a 0%, #312e81 100%);">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-shield-check text-info me-2"></i><?= te('pages.asset_form.preview_heading') ?></h2>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between py-2 border-bottom small">
                    <span class="text-muted"><?= te('pages.asset_form.preview_annual_dep') ?></span>
                    <strong class="num-tabular" id="previewAnnualDep">—</strong>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom small">
                    <span class="text-muted"><?= te('pages.asset_form.preview_years_elapsed') ?></span>
                    <strong class="num-tabular" id="previewYearsElapsed">—</strong>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted small"><?= te('pages.asset_form.preview_acv') ?></span>
                    <strong class="text-primary fs-6 num-tabular" id="previewACV">—</strong>
                </div>
                <div class="d-flex justify-content-between py-2">
                    <span class="text-muted small"><?= te('pages.asset_form.preview_replacement') ?></span>
                    <strong class="text-success fs-6 num-tabular" id="previewReplacement">—</strong>
                </div>
                <div class="bg-light border rounded-3 p-2 small mt-2 text-muted">
                    <?= te('pages.asset_form.preview_formula') ?>
                </div>
            </div>
        </div>

        <!-- Secure File Uploads -->
        <div class="card mb-4">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-paperclip me-2 text-primary"></i><?= te('pages.asset_form.section_attachments') ?></h2>
            </div>
            <div class="card-body">
                <div class="mb-4">
                    <label for="photo" class="form-label small fw-semibold"><?= te('pages.asset_form.photo_label') ?></label>
                    <input type="file" class="form-control form-control-sm" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                    <div class="form-text"><?= te('pages.asset_form.photo_hint') ?></div>
                    <?php if (!empty($form['photo_path'])): ?>
                        <div class="mt-2 p-2 bg-light rounded-3 border">
                            <img src="file.php?path=<?= urlencode($form['photo_path']) ?>" alt="<?= te('pages.asset_form.photo_current_alt') ?>" class="img-fluid rounded mb-2" style="max-height: 150px;">
                            <div class="form-check small">
                                <input class="form-check-input" type="checkbox" value="1" id="remove_photo" name="remove_photo">
                                <label class="form-check-label text-danger" for="remove_photo"><?= te('pages.asset_form.photo_remove') ?></label>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div>
                    <label for="receipt" class="form-label small fw-semibold"><?= te('pages.asset_form.receipt_label') ?></label>
                    <input type="file" class="form-control form-control-sm" id="receipt" name="receipt" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
                    <div class="form-text"><?= te('pages.asset_form.receipt_hint') ?></div>
                    <?php if (!empty($form['receipt_path'])): ?>
                        <div class="mt-2 p-2 bg-light rounded-3 border d-flex flex-column gap-1">
                            <a href="file.php?path=<?= urlencode($form['receipt_path']) ?>" target="_blank" class="small text-decoration-none">
                                <i class="bi bi-file-earmark-check me-1"></i><?= te('pages.asset_form.receipt_view') ?>
                            </a>
                            <div class="form-check small">
                                <input class="form-check-input" type="checkbox" value="1" id="remove_receipt" name="remove_receipt">
                                <label class="form-check-label text-danger" for="remove_receipt"><?= te('pages.asset_form.receipt_remove') ?></label>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="d-grid gap-2">
            <button type="submit" class="btn btn-primary btn-lg fw-semibold">
                <i class="bi bi-check2-circle me-1"></i><?= te($isEdit ? 'pages.asset_form.submit_edit' : 'pages.asset_form.submit_add') ?>
            </button>
            <a href="<?= $isEdit ? 'asset_view.php?id=' . $editId : 'assets.php' ?>" class="btn btn-outline-secondary"><?= te('common.cancel') ?></a>
        </div>
    </div>
</form>

<script>
(function () {
    const isEdit          = <?= $isEdit ? 'true' : 'false' ?>;
    const currency        = <?= json_encode($settings['currency_symbol']) ?>;
    const perYearTxt      = <?= json_encode(t('common.per_year')) ?>;
    const yrsShort        = <?= json_encode(t('common.years_short')) ?>;
    const includedTpl     = <?= json_encode(t('common.fields.included_in_parent')) ?>;
    const bundleHintTpl   = <?= json_encode(t('pages.asset_form.bundle_included_hint')) ?>;
    const bundleTipTxt    = <?= json_encode(t('pages.asset_form.bundle_pricing_tip')) ?>;

    const categoryEl      = document.getElementById('category_id');
    const codeEl          = document.getElementById('asset_code');
    const lifeEl          = document.getElementById('useful_life_years');
    const btnSuggest      = document.getElementById('btnSuggestCode');
    const dateEl          = document.getElementById('purchase_date');
    const priceEl         = document.getElementById('purchase_price');
    const salvageEl       = document.getElementById('salvage_value');
    const replacementEl   = document.getElementById('current_replacement_value');
    const parentEl        = document.getElementById('parent_asset_id');
    const bundleWrap      = document.getElementById('bundlePricingWrap');
    const bundleCheck     = document.getElementById('is_bundle_included');
    const bundleHintEl    = document.getElementById('bundleIncludedHint');

    function formatMoney(num) {
        return currency + ' ' + Number(num || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function selectedParentCode() {
        const opt = parentEl.options[parentEl.selectedIndex];
        return (opt && opt.dataset.code) ? opt.dataset.code : '';
    }

    function syncBundleState() {
        const hasParent = parentEl.value !== '';
        bundleWrap.classList.toggle('d-none', !hasParent);
        if (!hasParent) {
            bundleCheck.checked = false;
        }
        const included = hasParent && bundleCheck.checked;
        priceEl.readOnly   = included;
        salvageEl.readOnly = included;
        if (included) {
            priceEl.value   = '0.00';
            salvageEl.value = '0.00';
            bundleHintEl.textContent = bundleHintTpl.replace('{code}', selectedParentCode());
        } else {
            bundleHintEl.textContent = bundleTipTxt;
        }
        updatePreview();
    }

    async function fetchNextCode(updateLife) {
        const catId = categoryEl.value;
        if (!catId) return;
        try {
            const resp = await fetch('api/next_code.php?category_id=' + encodeURIComponent(catId));
            if (!resp.ok) return;
            const data = await resp.json();
            if (data.code) {
                codeEl.value = data.code;
            }
            if (updateLife && data.default_useful_life_years) {
                lifeEl.value = data.default_useful_life_years;
                updatePreview();
            }
        } catch (err) {
            console.error(err);
        }
    }

    categoryEl.addEventListener('change', function () {
        if (!isEdit) {
            fetchNextCode(true);
        } else {
            const opt = categoryEl.options[categoryEl.selectedIndex];
            if (opt && opt.dataset.life && !lifeEl.value) {
                lifeEl.value = opt.dataset.life;
            }
        }
    });

    btnSuggest.addEventListener('click', function () {
        fetchNextCode(false);
    });

    parentEl.addEventListener('change', syncBundleState);
    bundleCheck.addEventListener('change', syncBundleState);

    function updatePreview() {
        const included    = parentEl.value !== '' && bundleCheck.checked;
        const price       = included ? 0 : Math.max(0, parseFloat(priceEl.value) || 0);
        const salvage     = included ? 0 : Math.min(price, Math.max(0, parseFloat(salvageEl.value) || 0));
        const life        = Math.max(1, parseInt(lifeEl.value, 10) || 1);
        const replacement = Math.max(0, parseFloat(replacementEl.value) || 0);

        let yearsElapsed = 0;
        if (dateEl.value) {
            const pDate = new Date(dateEl.value + 'T00:00:00');
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            if (!isNaN(pDate.getTime()) && today > pDate) {
                const diffDays = Math.floor((today - pDate) / (1000 * 60 * 60 * 24));
                yearsElapsed = diffDays / 365.25;
            }
        }

        const annualDep = (price - salvage) / life;
        const acv = Math.max(salvage, price - (annualDep * yearsElapsed));

        if (included) {
            const pCode = selectedParentCode();
            document.getElementById('previewAnnualDep').textContent    = includedTpl.replace('{code}', pCode);
            document.getElementById('previewYearsElapsed').textContent = yrsShort + ' ' + yearsElapsed.toFixed(2);
            document.getElementById('previewACV').textContent          = includedTpl.replace('{code}', pCode);
        } else {
            document.getElementById('previewAnnualDep').textContent    = formatMoney(annualDep) + ' ' + perYearTxt;
            document.getElementById('previewYearsElapsed').textContent = yrsShort + ' ' + yearsElapsed.toFixed(2);
            document.getElementById('previewACV').textContent          = formatMoney(acv);
        }
        document.getElementById('previewReplacement').textContent = formatMoney(replacement);
    }

    [dateEl, priceEl, salvageEl, lifeEl, replacementEl].forEach(el => {
        el.addEventListener('input', updatePreview);
        el.addEventListener('change', updatePreview);
    });

    syncBundleState();
})();
</script>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
