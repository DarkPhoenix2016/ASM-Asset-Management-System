<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/excel_io.php';

require_admin();

$xlsxReady = can_export_xlsx();

// Handle GET downloads (Full Multi-Sheet Workbook or Sample Template)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['download'])) {
    $dl = (string) $_GET['download'];
    if (!$xlsxReady) {
        set_flash('warning', t('pages.excel_io.engine_missing'));
        redirect('excel_io.php');
    }
    if ($dl === 'full') {
        stream_full_multisheet_workbook('danuji_full_data_' . date('Y-m-d') . '.xlsx', false);
    } elseif ($dl === 'template') {
        stream_full_multisheet_workbook('danuji_import_template.xlsx', true);
    }
}

// Handle POST Actions: Upload & Preview, Confirm Import (Append/Clean), Cancel Preview
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'cancel_preview') {
        clear_import_preview();
        redirect('excel_io.php');
    }

    if ($action === 'upload_preview') {
        if (!$xlsxReady) {
            set_flash('danger', t('pages.excel_io.engine_missing'));
            redirect('excel_io.php');
        }

        $file = $_FILES['excel_file'] ?? null;
        if (!$file || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            set_flash('danger', t('pages.excel_io.err_no_file'));
            redirect('excel_io.php');
        }

        if ((int) $file['error'] !== UPLOAD_ERR_OK) {
            set_flash('danger', t('messages.uploads.err_generic', ['code' => (int) $file['error']]));
            redirect('excel_io.php');
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > EXCEL_IMPORT_MAX_BYTES) {
            set_flash('danger', t('pages.excel_io.err_too_large'));
            redirect('excel_io.php');
        }

        $origName = (string) ($file['name'] ?? 'workbook.xlsx');
        $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            set_flash('danger', t('pages.excel_io.err_bad_ext'));
            redirect('excel_io.php');
        }

        $parsed = parse_multisheet_excel((string) $file['tmp_name'], $origName);
        if (!$parsed['ok']) {
            set_flash('danger', (string) $parsed['error']);
            redirect('excel_io.php');
        }

        save_import_preview($parsed['payload']);
        redirect('excel_io.php#previewSection');
    }

    if ($action === 'confirm_import') {
        $token   = (string) ($_POST['preview_token'] ?? '');
        $mode    = ((string) ($_POST['import_mode'] ?? 'append')) === 'clean' ? 'clean' : 'append';
        $preview = load_import_preview($token);

        if (!$preview) {
            set_flash('danger', t('pages.excel_io.err_token_expired'));
            redirect('excel_io.php');
        }

        if ((int) ($preview['total_errors'] ?? 0) > 0) {
            set_flash('danger', t('pages.excel_io.err_fix_errors_first', ['count' => (int) $preview['total_errors']]));
            redirect('excel_io.php#previewSection');
        }

        $result = execute_multisheet_import($preview, $mode);
        if ($result['ok']) {
            clear_import_preview();
            $c         = $result['counts'];
            $modeLabel = $mode === 'clean' ? t('pages.excel_io.mode_clean_title') : t('pages.excel_io.mode_append_title');
            set_flash('success', t('pages.excel_io.import_success', [
                'mode'       => $modeLabel,
                'settings'   => $c['settings'],
                'categories' => $c['categories'],
                'locations'  => $c['locations'],
                'assets'     => $c['assets'],
            ]));
            redirect('excel_io.php');
        }

        set_flash('danger', t('pages.excel_io.import_failed', ['error' => $result['error']]));
        redirect('excel_io.php#previewSection');
    }
}

$pdo          = get_db();
$dbCounts     = [
    'Settings'   => (int) $pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn(),
    'Categories' => (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn(),
    'Locations'  => (int) $pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn(),
    'Assets'     => (int) $pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn(),
];
$preview      = load_import_preview();
$sheetLabels  = [
    'Settings'   => t('pages.excel_io.sheet_settings'),
    'Categories' => t('pages.excel_io.sheet_categories'),
    'Locations'  => t('pages.excel_io.sheet_locations'),
    'Assets'     => t('pages.excel_io.sheet_assets'),
];

// Choose default active preview tab (Assets if non-empty, else first tab with rows)
$defaultTab = 'Assets';
if ($preview) {
    if (empty($preview['tables']['Assets']['rows'])) {
        foreach (['Categories', 'Locations', 'Settings', 'Assets'] as $sn) {
            if (!empty($preview['tables'][$sn]['rows'])) {
                $defaultTab = $sn;
                break;
            }
        }
    }
}

$pageTitle = t('pages.excel_io.title');
$activeNav = 'excel_io';
require_once APP_ROOT . '/includes/header.php';
?>

<div class="mb-4">
    <h1 class="h4 fw-bold mb-1"><?= te('pages.excel_io.heading') ?></h1>
    <p class="text-muted small mb-0"><?= te('pages.excel_io.subheading') ?></p>
</div>

<?php if (!$xlsxReady): ?>
    <div class="alert alert-warning border-0 rounded-4 shadow-sm mb-4">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>
        <?= te('pages.excel_io.engine_missing') ?>
    </div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <!-- Card 1: Full Multi-Sheet Export & Template Download -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-file-earmark-arrow-down-fill me-2 text-success"></i><?= te('pages.excel_io.export_card_title') ?></h2>
            </div>
            <div class="card-body d-flex flex-column">
                <p class="text-muted small mb-3"><?= te('pages.excel_io.export_card_sub') ?></p>

                <div class="bg-light rounded-4 p-3 border mb-4">
                    <div class="small fw-bold text-dark mb-2"><?= te('pages.excel_io.sheets_overview_title') ?></div>
                    <div class="row g-2">
                        <?php foreach ($sheetLabels as $sheetKey => $sheetLabel): ?>
                            <div class="col-sm-6">
                                <div class="bg-white border rounded-3 px-3 py-2 d-flex justify-content-between align-items-center">
                                    <span class="small fw-medium text-dark"><?= e($sheetLabel) ?></span>
                                    <span class="badge bg-primary-subtle text-primary rounded-pill num-tabular"><?= $dbCounts[$sheetKey] ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="d-grid gap-2 mt-auto">
                    <a href="excel_io.php?download=full" class="btn btn-success py-2 fw-semibold <?= !$xlsxReady ? 'disabled' : '' ?>">
                        <i class="bi bi-file-earmark-spreadsheet me-2"></i><?= te('pages.excel_io.export_full_btn') ?>
                    </a>
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <a href="excel_io.php?download=template" class="btn btn-outline-primary w-100 <?= !$xlsxReady ? 'disabled' : '' ?>">
                                <i class="bi bi-download me-1"></i><?= te('pages.excel_io.template_btn') ?>
                            </a>
                        </div>
                        <div class="col-sm-6">
                            <a href="export.php?format=xlsx&amp;scope=all" class="btn btn-outline-secondary w-100">
                                <i class="bi bi-file-earmark-excel me-1"></i><?= te('pages.excel_io.insurer_report_btn') ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 2: Upload Multi-Sheet Excel Workbook -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-file-earmark-arrow-up-fill me-2 text-primary"></i><?= te('pages.excel_io.upload_card_title') ?></h2>
            </div>
            <div class="card-body d-flex flex-column">
                <p class="text-muted small mb-3"><?= te('pages.excel_io.upload_card_sub') ?></p>

                <form method="post" enctype="multipart/form-data" class="d-flex flex-column flex-grow-1">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="upload_preview">

                    <div class="mb-3">
                        <label for="excel_file" class="form-label small fw-semibold"><?= te('pages.excel_io.file_label') ?> <span class="text-danger">*</span></label>
                        <input type="file" class="form-control" id="excel_file" name="excel_file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required <?= !$xlsxReady ? 'disabled' : '' ?>>
                        <div class="form-text"><?= te('pages.excel_io.file_hint') ?></div>
                    </div>

                    <div class="mt-auto pt-2">
                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold" <?= !$xlsxReady ? 'disabled' : '' ?>>
                            <i class="bi bi-eye-fill me-2"></i><?= te('pages.excel_io.preview_btn') ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Preview & Import Confirmation Section -->
<?php if ($preview): ?>
<div class="card mb-4" id="previewSection">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="h5 fw-bold mb-1">
                <i class="bi bi-table me-2 text-primary"></i><?= te('pages.excel_io.preview_card_title') ?>
            </h2>
            <div class="text-muted small">
                <?= te('pages.excel_io.preview_file_label') ?> <strong class="text-dark"><?= e($preview['filename']) ?></strong>
                &middot;
                <?= te('pages.excel_io.preview_rows_summary', [
                    'valid' => (int) $preview['total_valid'],
                    'total' => (int) $preview['total_valid'] + (int) $preview['total_errors'],
                ]) ?>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <?php if ((int) $preview['total_errors'] > 0): ?>
                <span class="status-pill status-disposed"><span class="status-dot"></span><?= te('pages.excel_io.preview_errors_badge', ['count' => (int) $preview['total_errors']]) ?></span>
            <?php else: ?>
                <span class="status-pill status-active"><span class="status-dot"></span><?= te('pages.excel_io.preview_ok_badge') ?></span>
            <?php endif; ?>
            <form method="post" class="m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="cancel_preview">
                <button type="submit" class="btn btn-outline-secondary btn-sm px-3">
                    <i class="bi bi-x-lg me-1"></i><?= te('pages.excel_io.cancel_preview_btn') ?>
                </button>
            </form>
        </div>
    </div>

    <div class="card-body">
        <?php if ((int) $preview['total_errors'] > 0): ?>
            <div class="alert alert-danger border-0 rounded-4 mb-4">
                <i class="bi bi-exclamation-octagon-fill me-2"></i>
                <?= te('pages.excel_io.preview_errors_warning', ['count' => (int) $preview['total_errors']]) ?>
            </div>
        <?php endif; ?>

        <!-- Table-by-Table Preview Tabs -->
        <ul class="nav nav-pills gap-2 mb-3" id="previewTabs" role="tablist">
            <?php foreach (['Settings', 'Categories', 'Locations', 'Assets'] as $sheetName): ?>
                <?php
                $tData     = $preview['tables'][$sheetName] ?? ['rows' => [], 'valid' => 0, 'errors' => 0];
                $rowCount  = count($tData['rows']);
                $errCount  = (int) $tData['errors'];
                $isActive  = ($sheetName === $defaultTab);
                ?>
                <li class="nav-item" role="presentation">
                    <button
                        class="nav-link border <?= $isActive ? 'active' : 'bg-light text-dark' ?>"
                        id="tab-<?= e($sheetName) ?>"
                        data-bs-toggle="pill"
                        data-bs-target="#pane-<?= e($sheetName) ?>"
                        type="button"
                        role="tab"
                    >
                        <span><?= e($sheetLabels[$sheetName]) ?></span>
                        <span class="badge <?= $isActive ? 'bg-white text-primary' : 'bg-secondary-subtle text-dark' ?> rounded-pill ms-1 num-tabular"><?= $rowCount ?></span>
                        <?php if ($errCount > 0): ?>
                            <span class="badge bg-danger text-white rounded-pill ms-1 num-tabular">!<?= $errCount ?></span>
                        <?php endif; ?>
                    </button>
                </li>
            <?php endforeach; ?>
        </ul>

        <!-- Tab Panes -->
        <div class="tab-content border rounded-4 overflow-hidden mb-4">
            <?php foreach (['Settings', 'Categories', 'Locations', 'Assets'] as $sheetName): ?>
                <?php
                $tData    = $preview['tables'][$sheetName] ?? ['rows' => [], 'valid' => 0, 'errors' => 0];
                $rows     = $tData['rows'];
                $cols     = EXCEL_SHEET_COLUMNS[$sheetName];
                $isActive = ($sheetName === $defaultTab);
                ?>
                <div class="tab-pane fade <?= $isActive ? 'show active' : '' ?>" id="pane-<?= e($sheetName) ?>" role="tabpanel">
                    <?php if (empty($rows)): ?>
                        <div class="p-4 text-center text-muted"><?= te('pages.excel_io.preview_empty_sheet') ?></div>
                    <?php else: ?>
                        <div class="table-responsive" style="max-height: 440px;">
                            <table class="table table-hover align-middle mb-0 table-asset">
                                <thead class="sticky-top">
                                    <tr>
                                        <th><?= te('pages.excel_io.preview_col_row') ?></th>
                                        <th><?= te('pages.excel_io.preview_col_status') ?></th>
                                        <?php foreach ($cols as $colName): ?>
                                            <th class="font-monospace"><?= e($colName) ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($rows as $r): ?>
                                        <?php $hasErr = !empty($r['errors']); ?>
                                        <tr class="<?= $hasErr ? 'table-danger' : '' ?>">
                                            <td class="num-tabular fw-semibold">#<?= (int) $r['excel_row'] ?></td>
                                            <td class="text-nowrap">
                                                <?php if ($hasErr): ?>
                                                    <span class="status-pill status-disposed">
                                                        <span class="status-dot"></span><?= e(implode(' | ', $r['errors'])) ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="status-pill status-active">
                                                        <span class="status-dot"></span><?= te('pages.excel_io.preview_row_ok') ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <?php foreach ($cols as $colName): ?>
                                                <?php
                                                $val = $r['data'][$colName] ?? '';
                                                if (in_array($colName, ['purchase_price', 'salvage_value', 'current_replacement_value'], true)) {
                                                    $display = number_format((float) $val, 2, '.', ',');
                                                } else {
                                                    $display = (string) $val;
                                                }
                                                ?>
                                                <td class="<?= in_array($colName, ['asset_code', 'parent_asset_code', 'code_prefix', 'category_prefix', 'serial_number'], true) ? 'font-monospace' : '' ?>">
                                                    <?= e($display !== '' ? $display : '—') ?>
                                                </td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Step 3: Select Append or Clean Mode & Execute Import -->
        <form method="post" id="confirmImportForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="confirm_import">
            <input type="hidden" name="preview_token" value="<?= e($preview['token']) ?>">

            <h3 class="h6 fw-bold mb-3"><?= te('pages.excel_io.mode_heading') ?></h3>
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="d-block border rounded-4 p-3 h-100 cursor-pointer bg-light" for="mode_append" style="cursor: pointer;">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="import_mode" id="mode_append" value="append" checked>
                            <span class="form-check-label fw-bold text-primary d-block mb-1">
                                <i class="bi bi-plus-circle-fill me-1"></i><?= te('pages.excel_io.mode_append_title') ?>
                            </span>
                            <span class="text-muted small d-block"><?= te('pages.excel_io.mode_append_desc') ?></span>
                        </div>
                    </label>
                </div>
                <div class="col-md-6">
                    <label class="d-block border border-danger-subtle rounded-4 p-3 h-100 bg-danger bg-opacity-10" for="mode_clean" style="cursor: pointer;">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="import_mode" id="mode_clean" value="clean">
                            <span class="form-check-label fw-bold text-danger d-block mb-1">
                                <i class="bi bi-trash3-fill me-1"></i><?= te('pages.excel_io.mode_clean_title') ?>
                            </span>
                            <span class="text-muted small d-block"><?= te('pages.excel_io.mode_clean_desc') ?></span>
                        </div>
                    </label>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button
                    type="submit"
                    class="btn btn-primary btn-lg px-4 fw-semibold"
                    <?= (int) $preview['total_errors'] > 0 ? 'disabled' : '' ?>
                >
                    <i class="bi bi-cloud-check-fill me-2"></i><?= te('pages.excel_io.confirm_import_btn') ?>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const form = document.getElementById('confirmImportForm');
    const cleanRadio = document.getElementById('mode_clean');
    const cleanConfirmMsg = <?= json_encode(t('pages.excel_io.clean_confirm_js')) ?>;
    if (form && cleanRadio) {
        form.addEventListener('submit', function (ev) {
            if (cleanRadio.checked && !confirm(cleanConfirmMsg)) {
                ev.preventDefault();
            }
        });
    }
})();
</script>
<?php endif; ?>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
