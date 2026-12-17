<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (!is_database_initialized()) {
    redirect('setup.php');
}

if (current_user() !== null) {
    redirect('index.php');
}

$error    = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    [$ok, $msg] = attempt_login($username, $password);
    if ($ok) {
        $user = current_user();
        if (!empty($user['must_change_password'])) {
            set_flash('warning', t('messages.auth.first_login_password'));
            redirect('profile.php');
        }
        set_flash('success', t('messages.auth.login_success'));
        redirect('index.php');
    }

    $error = $msg;
}

$settings   = get_settings();
$flashes    = get_flashes();
$themeMode  = (string) ($settings['theme_mode'] ?? 'auto');
$fontSizePx = max(12, min(20, (int) ($settings['font_size_px'] ?? 15)));
?>
<!DOCTYPE html>
<html lang="<?= te('meta.code') ?>" style="--ams-font-size: <?= $fontSizePx ?>px;">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= te('pages.login.title') ?> — <?= e($settings['shop_name']) ?></title>
    <script>
    (function () {
        var mode = <?= json_encode($themeMode) ?>;
        var resolved = (mode === 'auto')
            ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
            : mode;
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
        <div class="col-md-7 col-lg-5 col-xl-4">
            <div class="text-center mb-4">
                <img src="assets/img/danuji-logo.svg" alt="<?= e($settings['shop_name']) ?>" class="auth-logo-img mb-3">
                <h1 class="h4 fw-bold mb-1 text-dark"><?= e($settings['shop_name']) ?></h1>
                <p class="text-muted small mb-0"><?= te('common.app_full_subtitle') ?></p>
            </div>

            <div class="card auth-card">
                <div class="card-body p-4">
                    <div class="mb-4">
                        <h2 class="h5 fw-bold mb-1"><?= te('pages.login.heading') ?></h2>
                        <p class="text-muted small mb-0"><?= te('pages.login.subheading') ?></p>
                    </div>

                    <?php foreach ($flashes as $flash): ?>
                        <div class="alert alert-<?= e($flash['type']) ?> border-0 rounded-3 py-2 small"><?= e($flash['message']) ?></div>
                    <?php endforeach; ?>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger border-0 rounded-3 py-2 small">
                            <i class="bi bi-exclamation-circle-fill me-1"></i><?= e($error) ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" autocomplete="off">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label for="username" class="form-label small fw-semibold"><?= te('pages.login.username_label') ?></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-person"></i></span>
                                <input type="text" class="form-control border-start-0 ps-0" id="username" name="username" value="<?= e($username) ?>" placeholder="admin" required autofocus>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="password" class="form-label small fw-semibold"><?= te('pages.login.password_label') ?></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light border-end-0 text-muted"><i class="bi bi-lock"></i></span>
                                <input type="password" class="form-control border-start-0 ps-0" id="password" name="password" placeholder="••••••••" required>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                            <i class="bi bi-box-arrow-in-right me-1"></i><?= te('pages.login.submit') ?>
                        </button>
                    </form>
                </div>
            </div>

            <div class="text-center mt-3 text-muted small">
                <?= te('pages.login.default_hint') ?> <code>admin</code> / <code>admin123</code>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>
