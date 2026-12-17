<?php
declare(strict_types=1);

/**
 * Shared Hover-Expandable Collapsed Side Icon Rail + Full-Width Layout
 * All UI strings loaded dynamically from lang/si.json via t() / te().
 */

$pageTitle = $pageTitle ?? t('common.nav.dashboard');
$activeNav = $activeNav ?? '';
$user      = current_user();
$settings  = get_settings();

// Automatically check GitHub `release` branch for updates once per session/interval when opened
if ($user && $activeNav !== 'settings') {
    run_startup_update_check();
    $settings = get_settings();
}

$flashes       = get_flashes();
$themeMode     = in_array((string) ($settings['theme_mode'] ?? 'auto'), ['light', 'dark', 'auto'], true)
    ? (string) $settings['theme_mode']
    : 'auto';
$fontSizePx    = max(12, min(20, (int) ($settings['font_size_px'] ?? 15)));
$pendingUpdate = $_SESSION['_pending_update_banner'] ?? null;

$navItems = [
    ['key' => 'dashboard',  'href' => 'index.php',      'icon' => 'bi-grid-1x2-fill',         'label' => t('common.nav.dashboard')],
    ['key' => 'assets',     'href' => 'assets.php',     'icon' => 'bi-pc-display',            'label' => t('common.nav.assets')],
    ['key' => 'asset_add',  'href' => 'asset_form.php', 'icon' => 'bi-plus-circle-fill',      'label' => t('common.nav.asset_add')],
    ['key' => 'categories', 'href' => 'categories.php', 'icon' => 'bi-tags-fill',             'label' => t('common.nav.categories')],
    ['key' => 'labels',     'href' => 'labels.php',     'icon' => 'bi-qr-code-scan',          'label' => t('common.nav.labels')],
];

$adminNavItems = [
    ['key' => 'excel_io',   'href' => 'excel_io.php',   'icon' => 'bi-file-earmark-spreadsheet-fill', 'label' => t('common.nav.excel_io')],
    ['key' => 'backup',     'href' => 'backup.php',     'icon' => 'bi-cloud-arrow-down-fill',         'label' => t('common.nav.backup')],
    ['key' => 'settings',   'href' => 'settings.php',   'icon' => 'bi-sliders2',                      'label' => t('common.nav.settings')],
];

$userInitial = $user ? strtoupper(substr((string) $user['username'], 0, 1)) : 'U';
?>
<!DOCTYPE html>
<html lang="<?= te('meta.code') ?>" data-theme-mode="<?= e($themeMode) ?>" style="--ams-font-size: <?= $fontSizePx ?>px;">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e($settings['shop_name']) ?></title>
    <script>
    (function () {
        var mode = <?= json_encode($themeMode) ?>;
        var fontPx = <?= (int) $fontSizePx ?>;
        var root = document.documentElement;
        root.style.setProperty('--ams-font-size', Math.max(12, Math.min(20, fontPx)) + 'px');
        function applyTheme(m) {
            var resolved = (m === 'auto')
                ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
                : m;
            root.setAttribute('data-theme', resolved);
            root.setAttribute('data-bs-theme', resolved);
        }
        applyTheme(mode);
        if (mode === 'auto' && window.matchMedia) {
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
                applyTheme('auto');
            });
        }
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
<body>

<?php if ($user): ?>
<div class="app-shell">
    <!-- Default-Collapsed Hover-Expandable Side Rail (Desktop) -->
    <aside class="rail-sidebar no-print" aria-label="<?= te('common.main_menu') ?>">
        <a href="index.php" class="rail-brand" title="<?= e($settings['shop_name']) ?>">
            <img src="assets/img/danuji-logo.svg" alt="<?= e($settings['shop_name']) ?>" class="rail-logo-img">
            <div class="rail-label min-w-0">
                <div class="rail-brand-title text-truncate"><?= e($settings['shop_name']) ?></div>
                <div class="rail-brand-sub text-truncate"><?= te('common.app_subtitle') ?></div>
            </div>
        </a>

        <nav class="rail-nav">
            <div class="rail-section-label"><?= te('common.main_menu') ?></div>
            <?php foreach ($navItems as $item): ?>
                <a href="<?= e($item['href']) ?>" class="rail-link <?= $activeNav === $item['key'] ? 'active' : '' ?>" title="<?= e($item['label']) ?>">
                    <span class="rail-icon"><i class="bi <?= e($item['icon']) ?>"></i></span>
                    <span class="rail-label"><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>

            <?php if (is_admin()): ?>
                <div class="rail-divider"></div>
                <div class="rail-section-label"><?= te('common.admin_menu') ?></div>
                <?php foreach ($adminNavItems as $item): ?>
                    <a href="<?= e($item['href']) ?>" class="rail-link <?= $activeNav === $item['key'] ? 'active' : '' ?>" title="<?= e($item['label']) ?>">
                        <span class="rail-icon"><i class="bi <?= e($item['icon']) ?>"></i></span>
                        <span class="rail-label"><?= e($item['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </nav>

        <div class="rail-footer">
            <div class="rail-policy-box" title="<?= te('common.fields.policy_number') ?>: <?= e($settings['policy_number'] ?: t('common.none')) ?>">
                <span class="rail-icon text-info"><i class="bi bi-file-earmark-lock2-fill"></i></span>
                <div class="rail-label min-w-0">
                    <div class="text-white fw-semibold text-truncate" style="font-size: 13px;"><?= e($settings['insurance_provider'] ?: t('common.fields.insurance_provider')) ?></div>
                    <div class="text-secondary font-monospace text-truncate" style="font-size: 12px;"><?= e($settings['policy_number'] ?: t('common.fields.no_policy')) ?></div>
                </div>
            </div>
        </div>
    </aside>

    <!-- Mobile Offcanvas Drawer -->
    <div class="offcanvas offcanvas-start mobile-drawer no-print" tabindex="-1" id="mobileNavDrawer" aria-labelledby="mobileNavLabel">
        <div class="offcanvas-header border-bottom border-secondary border-opacity-25">
            <div class="d-flex align-items-center gap-2" id="mobileNavLabel">
                <img src="assets/img/danuji-logo.svg" alt="<?= e($settings['shop_name']) ?>" width="34" height="34" class="rounded-3">
                <span class="fw-bold text-white small"><?= e($settings['shop_name']) ?></span>
            </div>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="<?= te('common.close') ?>"></button>
        </div>
        <div class="offcanvas-body p-3">
            <div class="mobile-section-label"><?= te('common.main_menu') ?></div>
            <?php foreach ($navItems as $item): ?>
                <a href="<?= e($item['href']) ?>" class="mobile-link <?= $activeNav === $item['key'] ? 'active' : '' ?>">
                    <i class="bi <?= e($item['icon']) ?>"></i>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
            <?php if (is_admin()): ?>
                <div class="mobile-section-label mt-3"><?= te('common.admin_menu') ?></div>
                <?php foreach ($adminNavItems as $item): ?>
                    <a href="<?= e($item['href']) ?>" class="mobile-link <?= $activeNav === $item['key'] ? 'active' : '' ?>">
                        <i class="bi <?= e($item['icon']) ?>"></i>
                        <span><?= e($item['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Full-Width Main Content Wrapper -->
    <div class="app-main-wrap">
        <header class="app-topbar no-print">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button class="btn btn-light border d-lg-none px-2 py-1" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileNavDrawer" aria-controls="mobileNavDrawer" aria-label="<?= te('common.menu') ?>">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <img src="assets/img/danuji-logo.svg" alt="<?= e($settings['shop_name']) ?>" width="28" height="28" class="d-lg-none rounded-2">
                <div class="min-w-0 d-flex align-items-center gap-2">
                    <span class="fw-bold text-dark text-truncate" style="font-size: 17px;"><?= e($pageTitle) ?></span>
                    <span class="text-muted small d-none d-md-inline">&middot; <?= e($settings['shop_name']) ?></span>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2">
                <a href="asset_form.php" class="btn btn-primary btn-sm d-none d-sm-inline-flex align-items-center gap-1 px-3">
                    <i class="bi bi-plus-lg"></i>
                    <span><?= te('common.nav.asset_add_short') ?></span>
                </a>

                <div class="dropdown">
                    <button class="user-pill-btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="user-avatar"><?= e($userInitial) ?></span>
                        <span class="d-none d-sm-inline"><?= e($user['username']) ?></span>
                        <span class="badge bg-primary-subtle text-primary rounded-pill" style="font-size: 12px;">
                            <?= e(role_label((string) $user['role'])) ?>
                        </span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0 rounded-4 p-2 mt-2">
                        <li>
                            <a class="dropdown-item rounded-3 py-2" href="profile.php">
                                <i class="bi bi-key me-2 text-primary"></i><?= te('common.nav.change_password') ?>
                            </a>
                        </li>
                        <?php if (is_admin()): ?>
                        <li>
                            <a class="dropdown-item rounded-3 py-2" href="settings.php">
                                <i class="bi bi-gear me-2 text-secondary"></i><?= te('common.nav.shop_settings') ?>
                            </a>
                        </li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <form method="post" action="logout.php" class="m-0">
                                <?= csrf_field() ?>
                                <button type="submit" class="dropdown-item rounded-3 py-2 text-danger">
                                    <i class="bi bi-box-arrow-right me-2"></i><?= te('common.nav.logout') ?>
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="app-content">
<?php else: ?>
<main class="container-fluid py-4">
<?php endif; ?>

            <?php if ($user && is_admin() && is_array($pendingUpdate) && $activeNav !== 'settings'): ?>
                <div class="alert alert-info border-0 shadow-sm rounded-4 d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 no-print" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-cloud-download-fill fs-5 text-primary"></i>
                        <div>
                            <strong><?= te('pages.settings.update_banner_title') ?></strong>
                            <?= te('pages.settings.update_banner_body', ['sha' => $pendingUpdate['remote_short']]) ?>
                        </div>
                    </div>
                    <a href="settings.php?tab=updater" class="btn btn-primary btn-sm fw-semibold px-3">
                        <i class="bi bi-arrow-repeat me-1"></i><?= te('pages.settings.update_banner_cta') ?>
                    </a>
                </div>
            <?php endif; ?>

            <?php if ($user && !empty($user['must_change_password']) && $activeNav !== 'profile'): ?>
                <div class="alert alert-warning border-0 shadow-sm rounded-4 d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 no-print" role="alert">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-shield-exclamation fs-5 text-warning-emphasis"></i>
                        <div>
                            <strong><?= te('common.security_notice.title') ?></strong> <?= te('common.security_notice.body') ?>
                        </div>
                    </div>
                    <a href="profile.php" class="btn btn-warning btn-sm fw-semibold px-3">
                        <i class="bi bi-key me-1"></i><?= te('common.security_notice.cta') ?>
                    </a>
                </div>
            <?php endif; ?>

            <?php foreach ($flashes as $flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> border-0 alert-dismissible fade show shadow-sm rounded-4 mb-3 no-print" role="alert">
                    <?= e($flash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= te('common.close') ?>"></button>
                </div>
            <?php endforeach; ?>
