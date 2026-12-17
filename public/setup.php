<?php
declare(strict_types=1);

/**
 * Web Database Setup & Auto-Initialization Utility
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$alreadyReady = is_database_initialized();
$statusMsg    = null;
$statusOk     = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if ($alreadyReady && !is_admin()) {
        $statusOk  = false;
        $statusMsg = t('pages.setup.already_admin_error');
    } else {
        $result       = run_database_setup();
        $statusOk     = $result['ok'];
        $statusMsg    = $result['message'];
        $alreadyReady = is_database_initialized();
    }
}

if (!$alreadyReady && $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['init'])) {
    $result       = run_database_setup();
    $statusOk     = $result['ok'];
    $statusMsg    = $result['message'];
    $alreadyReady = is_database_initialized();
}
?>
<!DOCTYPE html>
<html lang="<?= te('meta.code') ?>" style="--ams-font-size: 15px;">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= te('pages.setup.title') ?> — Danuji Book Shop</title>
    <script>
    (function () {
        var resolved = (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', resolved);
        document.documentElement.setAttribute('data-bs-theme', resolved);
    })();
    </script>
    <link rel="icon" type="image/svg+xml" href="assets/img/danuji-logo.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Noto+Sans+Sinhala:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="assets/css/app.css" rel="stylesheet">
</head>
<body class="auth-bg d-flex align-items-center min-vh-100 py-5">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-6 col-md-8">
            <div class="card auth-card">
                <div class="card-body p-4 p-md-5">
                    <div class="d-flex align-items-center gap-3 mb-4">
                        <img src="assets/img/danuji-logo.svg" alt="Danuji Book Shop" class="brand-logo-img" style="width: 54px; height: 54px;">
                        <div>
                            <h1 class="h4 fw-bold mb-1">Danuji Book Shop — <?= te('pages.setup.heading') ?></h1>
                            <p class="text-muted small mb-0"><?= te('pages.setup.subheading') ?></p>
                        </div>
                    </div>

                    <?php if ($statusMsg !== null): ?>
                        <div class="alert alert-<?= $statusOk ? 'success' : 'danger' ?> border-0 rounded-3" role="alert">
                            <i class="bi bi-<?= $statusOk ? 'check-circle-fill' : 'exclamation-octagon-fill' ?> me-2"></i>
                            <?= e($statusMsg) ?>
                        </div>
                    <?php endif; ?>

                    <div class="bg-light rounded-4 p-3 mb-4 small border">
                        <div class="fw-semibold mb-2 text-dark"><?= te('pages.setup.config_heading') ?> (<code>config/database.php</code>)</div>
                        <div class="row g-2">
                            <div class="col-6"><span class="text-muted"><?= te('pages.setup.host') ?></span> <code><?= e(DB_HOST) ?>:<?= e(DB_PORT) ?></code></div>
                            <div class="col-6"><span class="text-muted"><?= te('pages.setup.database') ?></span> <code><?= e(DB_NAME) ?></code></div>
                            <div class="col-6"><span class="text-muted"><?= te('pages.setup.user') ?></span> <code><?= e(DB_USER) ?></code></div>
                            <div class="col-6"><span class="text-muted"><?= te('pages.setup.password') ?></span> <code><?= DB_PASS === '' ? te('common.empty') : '••••••' ?></code></div>
                        </div>
                    </div>

                    <?php if ($alreadyReady): ?>
                        <div class="alert alert-info border-0 rounded-4 mb-4">
                            <i class="bi bi-check-circle-fill me-2"></i>
                            <strong><?= te('pages.setup.ready_title') ?></strong> <code><?= e(DB_NAME) ?></code> <?= te('pages.setup.ready_body') ?>
                            <div class="mt-2 small">
                                <?= te('pages.setup.ready_default_creds') ?> <code>admin</code> / <code>admin123</code> <?= te('pages.setup.ready_change_note') ?>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <a href="login.php" class="btn btn-primary flex-grow-1 py-2">
                                <i class="bi bi-box-arrow-in-right me-1"></i><?= te('pages.setup.go_login') ?>
                            </a>
                            <a href="index.php" class="btn btn-outline-secondary py-2"><?= te('common.nav.dashboard') ?></a>
                        </div>
                    <?php else: ?>
                        <p class="text-muted small mb-4">
                            <code><?= e(DB_NAME) ?></code> <?= te('pages.setup.init_desc') ?>
                        </p>
                        <form method="post">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                                <i class="bi bi-magic me-2"></i><?= te('pages.setup.init_btn') ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
