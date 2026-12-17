<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/backup.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action  = (string) ($_POST['action'] ?? '');
    $dateTag = date('Y-m-d_His');

    if ($action === 'download_sql') {
        $sql      = generate_sql_backup_string();
        $filename = "printshop_assets_backup_{$dateTag}.sql";

        header('Content-Type: application/sql; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . (string) strlen($sql));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo $sql;
        exit;
    }

    if ($action === 'download_zip') {
        try {
            $zipPath  = create_complete_insurance_backup_zip();
            $filename = "printshop_insurance_backup_{$dateTag}.zip";

            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . (string) filesize($zipPath));
            header('Cache-Control: no-store, no-cache, must-revalidate');

            readfile($zipPath);
            @unlink($zipPath);
            exit;
        } catch (Throwable $e) {
            set_flash('danger', t('pages.backup.failed', ['error' => $e->getMessage()]));
            redirect('backup.php');
        }
    }
}

$pdo         = get_db();
$settings    = get_settings();
$assetCount  = (int) $pdo->query('SELECT COUNT(*) FROM assets')->fetchColumn();
$catCount    = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
$locCount    = (int) $pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn();
$uploadStats = get_uploads_stats();
$xlsxReady   = can_export_xlsx();
$zipNative   = class_exists(ZipArchive::class);

$pageTitle = t('pages.backup.title');
$activeNav = 'backup';
require_once APP_ROOT . '/includes/header.php';
?>

<div class="mb-4">
    <h1 class="h4 fw-bold mb-1"><?= te('pages.backup.heading') ?></h1>
    <p class="text-muted small mb-0"><?= te('pages.backup.subheading') ?></p>
</div>

<?php if (!$xlsxReady): ?>
    <div class="alert alert-warning border-0 rounded-4 shadow-sm mb-4">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>
        <strong><?= te('pages.backup.xlsx_notice_title') ?></strong>
        <?php if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)): ?>
            <?= te('pages.backup.xlsx_notice_composer') ?>
        <?php endif; ?>
        <?php if (!$zipNative): ?>
            <?= te('pages.backup.xlsx_notice_zip') ?>
        <?php endif; ?>
        <?= te('pages.backup.xlsx_notice_fallback') ?>
    </div>
<?php endif; ?>

<!-- Current System Snapshot -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold"><?= te('pages.backup.kpi_assets') ?></div>
                <div class="kpi-value num-tabular mt-2 mb-0"><?= $assetCount ?></div>
                <div class="small text-muted"><?= te('pages.backup.kpi_assets_meta', ['cats' => $catCount, 'locs' => $locCount]) ?></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold"><?= te('pages.backup.kpi_uploads') ?></div>
                <div class="kpi-value num-tabular mt-2 mb-0"><?= (int) $uploadStats['count'] ?></div>
                <div class="small text-muted"><?= te('pages.backup.kpi_uploads_meta', ['size' => format_bytes((int) $uploadStats['bytes'])]) ?></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold"><?= te('pages.backup.kpi_xlsx') ?></div>
                <div class="mt-2">
                    <?php if ($xlsxReady): ?>
                        <span class="status-pill status-active"><span class="status-dot"></span><?= te('pages.backup.kpi_xlsx_ready') ?></span>
                    <?php else: ?>
                        <span class="status-pill status-repair"><span class="status-dot"></span><?= te('pages.backup.kpi_xlsx_fallback') ?></span>
                    <?php endif; ?>
                </div>
                <div class="small text-muted mt-2"><?= te('pages.backup.kpi_xlsx_meta') ?></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card kpi-card h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold"><?= te('pages.backup.kpi_zip') ?></div>
                <div class="mt-2">
                    <span class="status-pill status-active">
                        <span class="status-dot"></span><?= te($zipNative ? 'pages.backup.kpi_zip_native' : 'pages.backup.kpi_zip_fallback') ?>
                    </span>
                </div>
                <div class="small text-muted mt-2"><?= te('pages.backup.kpi_zip_meta') ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Primary Backup Actions -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-body p-4 d-flex flex-column">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="kpi-icon kpi-icon-indigo">
                        <i class="bi bi-database-down"></i>
                    </div>
                    <div>
                        <h2 class="h5 fw-bold mb-0"><?= te('pages.backup.sql_card_title') ?></h2>
                        <div class="text-muted small"><?= te('pages.backup.sql_card_sub') ?></div>
                    </div>
                </div>
                <p class="text-muted small flex-grow-1"><?= te('pages.backup.sql_card_desc') ?></p>
                <form method="post" class="mt-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="download_sql">
                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                        <i class="bi bi-download me-2"></i><?= te('pages.backup.sql_download_btn') ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100" style="border-top: 4px solid #10b981 !important;">
            <div class="card-body p-4 d-flex flex-column">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="kpi-icon kpi-icon-emerald">
                        <i class="bi bi-file-earmark-zip-fill"></i>
                    </div>
                    <div>
                        <h2 class="h5 fw-bold mb-0"><?= te('pages.backup.zip_card_title') ?></h2>
                        <div class="text-muted small"><?= te('pages.backup.zip_card_sub') ?></div>
                    </div>
                </div>
                <p class="text-muted small mb-2"><?= te('pages.backup.zip_card_intro') ?></p>
                <ul class="small text-muted mb-3 flex-grow-1">
                    <li><?= te('pages.backup.zip_item_sql') ?></li>
                    <li><?= te('pages.backup.zip_item_xlsx') ?></li>
                    <li><?= te('pages.backup.zip_item_uploads') ?></li>
                    <li><?= te('pages.backup.zip_item_summary') ?></li>
                </ul>
                <form method="post" class="mt-2">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="download_zip">
                    <button type="submit" class="btn btn-success w-100 py-2 fw-semibold">
                        <i class="bi bi-cloud-arrow-down-fill me-2"></i><?= te('pages.backup.zip_download_btn') ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Direct Insurance Spreadsheet Downloads -->
<div class="card">
    <div class="card-header">
        <h2 class="h6 fw-bold mb-0"><i class="bi bi-file-earmark-spreadsheet-fill me-2 text-success"></i><?= te('pages.backup.direct_reports_title') ?></h2>
    </div>
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="small text-muted">
            <?= te('pages.backup.direct_reports_desc', ['insurer' => $settings['insurance_provider'] ?: t('pages.backup.default_insurer_name')]) ?>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="excel_io.php?download=full" class="btn btn-success">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i><?= te('pages.excel_io.export_full_btn') ?>
            </a>
            <a href="export.php?format=xlsx&amp;scope=all" class="btn btn-outline-success">
                <i class="bi bi-file-earmark-excel me-1"></i><?= te('pages.backup.download_full_xlsx') ?>
            </a>
            <a href="export.php?format=csv&amp;scope=all" class="btn btn-outline-secondary">
                <i class="bi bi-filetype-csv me-1"></i><?= te('pages.backup.download_full_csv') ?>
            </a>
        </div>
    </div>
</div>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
