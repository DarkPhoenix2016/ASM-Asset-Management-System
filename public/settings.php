<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$admin = require_admin();
$pdo   = get_db();

// Allow admin to download an automatic pre-update SQL backup safely
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['download_backup'])) {
    $fileName = basename((string) $_GET['download_backup']);
    if (preg_match('/^[A-Za-z0-9._-]+\.sql$/', $fileName)) {
        $fullPath = APP_ROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . $fileName;
        if (is_file($fullPath)) {
            header('Content-Type: application/sql; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $fileName . '"');
            header('Content-Length: ' . (string) filesize($fullPath));
            readfile($fullPath);
            exit;
        }
    }
    redirect('settings.php?tab=updater');
}

$activeTab = (string) ($_GET['tab'] ?? $_POST['active_tab'] ?? 'general');
if (!in_array($activeTab, ['general', 'appearance', 'updater', 'users'], true)) {
    $activeTab = 'general';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_settings') {
        $shopName     = trim((string) ($_POST['shop_name'] ?? ''));
        $currency     = trim((string) ($_POST['currency_symbol'] ?? 'LKR'));
        $provider     = trim((string) ($_POST['insurance_provider'] ?? ''));
        $policyNumber = trim((string) ($_POST['policy_number'] ?? ''));
        $valType      = in_array((string) ($_POST['default_valuation_type'] ?? ''), ['depreciated', 'replacement'], true)
            ? (string) $_POST['default_valuation_type']
            : 'depreciated';

        if ($shopName === '' || $currency === '') {
            set_flash('danger', t('pages.settings.err_shop_required'));
        } else {
            $exists = $pdo->query('SELECT id FROM settings ORDER BY id ASC LIMIT 1')->fetchColumn();
            if ($exists) {
                $stmt = $pdo->prepare('
                    UPDATE settings
                    SET shop_name = ?, currency_symbol = ?, insurance_provider = ?, policy_number = ?, default_valuation_type = ?
                    WHERE id = ?
                ');
                $stmt->execute([$shopName, $currency, $provider !== '' ? $provider : null, $policyNumber !== '' ? $policyNumber : null, $valType, $exists]);
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO settings (shop_name, currency_symbol, insurance_provider, policy_number, default_valuation_type)
                    VALUES (?, ?, ?, ?, ?)
                ');
                $stmt->execute([$shopName, $currency, $provider !== '' ? $provider : null, $policyNumber !== '' ? $policyNumber : null, $valType]);
            }
            get_settings(true);
            set_flash('success', t('pages.settings.settings_saved'));
        }
        redirect('settings.php?tab=general');
    } elseif ($action === 'save_appearance') {
        $themeMode  = in_array((string) ($_POST['theme_mode'] ?? ''), ['light', 'dark', 'auto'], true)
            ? (string) $_POST['theme_mode']
            : 'auto';
        $fontSizePx = max(12, min(20, (int) ($_POST['font_size_px'] ?? 15)));

        $exists = $pdo->query('SELECT id FROM settings ORDER BY id ASC LIMIT 1')->fetchColumn();
        if ($exists) {
            $stmt = $pdo->prepare('UPDATE settings SET theme_mode = ?, font_size_px = ? WHERE id = ?');
            $stmt->execute([$themeMode, $fontSizePx, $exists]);
        }
        get_settings(true);
        set_flash('success', t('pages.settings.appearance_saved'));
        redirect('settings.php?tab=appearance');
    } elseif ($action === 'save_updater_config') {
        $repo        = trim((string) ($_POST['github_repo'] ?? DEFAULT_GITHUB_REPO), "/ \t\n\r");
        $branch      = trim((string) ($_POST['update_branch'] ?? DEFAULT_UPDATE_BRANCH));
        $autoEnabled = !empty($_POST['auto_update_enabled']) ? 1 : 0;

        if (!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
            $repo = DEFAULT_GITHUB_REPO;
        }
        if (!preg_match('/^[A-Za-z0-9._\/-]+$/', $branch)) {
            $branch = DEFAULT_UPDATE_BRANCH;
        }

        $exists = $pdo->query('SELECT id FROM settings ORDER BY id ASC LIMIT 1')->fetchColumn();
        if ($exists) {
            $stmt = $pdo->prepare('UPDATE settings SET github_repo = ?, update_branch = ?, auto_update_enabled = ? WHERE id = ?');
            $stmt->execute([$repo, $branch, $autoEnabled, $exists]);
        }
        unset($_SESSION['_last_update_check_ts'], $_SESSION['_last_update_result']);
        get_settings(true);
        set_flash('success', t('pages.settings.updater_config_saved'));
        redirect('settings.php?tab=updater');
    } elseif ($action === 'check_updates') {
        $check = check_for_updates(true);
        if (!$check['ok']) {
            set_flash('danger', t('pages.settings.updater_check_failed', ['error' => $check['error']]));
        } elseif ($check['update_available']) {
            set_flash('info', t('pages.settings.updater_available_flash', ['sha' => $check['remote_short']]));
        } else {
            set_flash('success', t('pages.settings.updater_up_to_date_flash', ['sha' => $check['remote_short']]));
        }
        redirect('settings.php?tab=updater');
    } elseif ($action === 'apply_update') {
        $res = perform_auto_update();
        if ($res['ok']) {
            set_flash('success', t('pages.settings.updater_applied_flash', [
                'sha'   => $res['new_sha'],
                'files' => $res['files_updated'],
            ]));
        } else {
            set_flash('danger', t('pages.settings.updater_failed_flash', ['error' => $res['error']]));
        }
        redirect('settings.php?tab=updater');
    } elseif ($action === 'create_user') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role     = in_array((string) ($_POST['role'] ?? ''), ['admin', 'staff'], true) ? (string) $_POST['role'] : 'staff';

        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
            set_flash('danger', t('pages.settings.err_username_format'));
        } elseif (strlen($password) < 8) {
            set_flash('danger', t('pages.settings.err_password_length'));
        } else {
            $dup = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $dup->execute([$username]);
            if ($dup->fetch()) {
                set_flash('danger', t('pages.settings.err_username_dup', ['username' => $username]));
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('INSERT INTO users (username, password_hash, role, must_change_password) VALUES (?, ?, ?, 0)');
                $stmt->execute([$username, $hash, $role]);
                set_flash('success', t('pages.settings.user_created', ['username' => $username]));
            }
        }
        redirect('settings.php?tab=users');
    } elseif ($action === 'reset_user_password') {
        $uid     = (int) ($_POST['user_id'] ?? 0);
        $newPass = (string) ($_POST['new_password'] ?? '');
        if ($uid <= 0 || strlen($newPass) < 8) {
            set_flash('danger', t('pages.settings.err_password_length'));
        } else {
            $uStmt = $pdo->prepare('SELECT username FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([$uid]);
            $uName = (string) $uStmt->fetchColumn();
            if ($uName !== '') {
                $hash = password_hash($newPass, PASSWORD_DEFAULT);
                $upd  = $pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?');
                $upd->execute([$hash, $uid]);
                set_flash('success', t('pages.settings.password_reset_success', ['username' => $uName]));
            }
        }
        redirect('settings.php?tab=users');
    } elseif ($action === 'delete_user') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        if ($uid === (int) $admin['id']) {
            set_flash('warning', t('pages.settings.err_delete_self'));
        } else {
            $del = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $del->execute([$uid]);
            set_flash('success', t('pages.settings.user_deleted'));
        }
        redirect('settings.php?tab=users');
    }

    redirect('settings.php');
}

$settings        = get_settings(true);
$users           = $pdo->query('SELECT id, username, role, must_change_password, created_at FROM users ORDER BY id ASC')->fetchAll();
$localSha        = get_local_installed_sha($settings);
$lastCheckResult = $_SESSION['_last_update_result'] ?? null;
$preBackups      = list_pre_update_backups();
$updateLogs      = get_update_logs();
$curTheme        = (string) ($settings['theme_mode'] ?? 'auto');
$curFontPx       = max(12, min(20, (int) ($settings['font_size_px'] ?? 15)));

$pageTitle = t('pages.settings.title');
$activeNav = 'settings';
require_once APP_ROOT . '/includes/header.php';
?>

<div class="mb-4">
    <h1 class="h4 fw-bold mb-1"><?= te('pages.settings.heading') ?></h1>
    <p class="text-muted small mb-0"><?= te('pages.settings.subheading') ?></p>
</div>

<!-- Modern Settings Navigation Tabs -->
<ul class="nav nav-pills gap-2 mb-4" id="settingsTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <a class="nav-link border px-3 py-2 <?= $activeTab === 'general' ? 'active' : 'bg-white text-dark' ?>" href="settings.php?tab=general">
            <i class="bi bi-building-gear me-1"></i><?= te('pages.settings.tab_general') ?>
        </a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link border px-3 py-2 <?= $activeTab === 'appearance' ? 'active' : 'bg-white text-dark' ?>" href="settings.php?tab=appearance">
            <i class="bi bi-palette2 me-1"></i><?= te('pages.settings.tab_appearance') ?>
        </a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link border px-3 py-2 <?= $activeTab === 'updater' ? 'active' : 'bg-white text-dark' ?>" href="settings.php?tab=updater">
            <i class="bi bi-cloud-arrow-down-fill me-1"></i><?= te('pages.settings.tab_updater') ?>
            <?php if (!empty($lastCheckResult['update_available'])): ?>
                <span class="badge bg-warning text-dark rounded-pill ms-1">!</span>
            <?php endif; ?>
        </a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link border px-3 py-2 <?= $activeTab === 'users' ? 'active' : 'bg-white text-dark' ?>" href="settings.php?tab=users">
            <i class="bi bi-people-fill me-1"></i><?= te('pages.settings.tab_users') ?>
            <span class="badge <?= $activeTab === 'users' ? 'bg-white text-primary' : 'bg-secondary-subtle text-dark' ?> rounded-pill ms-1"><?= count($users) ?></span>
        </a>
    </li>
</ul>

<!-- TAB 1: General Shop & Insurance Settings -->
<?php if ($activeTab === 'general'): ?>
<div class="row g-4">
    <div class="col-lg-8 col-xl-7">
        <div class="card">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-building-gear me-2 text-primary"></i><?= te('pages.settings.shop_card_title') ?></h2>
            </div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_settings">

                    <div class="mb-3">
                        <label for="shop_name" class="form-label small fw-semibold"><?= te('pages.settings.shop_name') ?> <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="shop_name" name="shop_name" value="<?= e($settings['shop_name']) ?>" required maxlength="150">
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-5">
                            <label for="currency_symbol" class="form-label small fw-semibold"><?= te('pages.settings.currency_symbol') ?> <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="currency_symbol" name="currency_symbol" value="<?= e($settings['currency_symbol']) ?>" required maxlength="15" placeholder="LKR">
                            <div class="form-text"><?= te('pages.settings.currency_hint') ?></div>
                        </div>
                        <div class="col-md-7">
                            <label for="default_valuation_type" class="form-label small fw-semibold"><?= te('pages.settings.default_valuation') ?></label>
                            <select class="form-select" id="default_valuation_type" name="default_valuation_type">
                                <option value="depreciated" <?= ($settings['default_valuation_type'] ?? '') === 'depreciated' ? 'selected' : '' ?>>
                                    <?= te('common.valuation_type.depreciated') ?>
                                </option>
                                <option value="replacement" <?= ($settings['default_valuation_type'] ?? '') === 'replacement' ? 'selected' : '' ?>>
                                    <?= te('pages.settings.valuation_replacement_opt') ?>
                                </option>
                            </select>
                            <div class="form-text"><?= te('pages.settings.valuation_hint') ?></div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="insurance_provider" class="form-label small fw-semibold"><?= te('pages.settings.insurance_company') ?></label>
                        <input type="text" class="form-control" id="insurance_provider" name="insurance_provider" value="<?= e($settings['insurance_provider']) ?>" maxlength="150" placeholder="<?= te('pages.settings.insurance_placeholder') ?>">
                    </div>

                    <div class="mb-4">
                        <label for="policy_number" class="form-label small fw-semibold"><?= te('pages.settings.policy_number_label') ?></label>
                        <input type="text" class="form-control font-monospace" id="policy_number" name="policy_number" value="<?= e($settings['policy_number']) ?>" maxlength="100" placeholder="<?= te('pages.settings.policy_placeholder') ?>">
                    </div>

                    <button type="submit" class="btn btn-primary fw-semibold px-4">
                        <i class="bi bi-check2-circle me-1"></i><?= te('pages.settings.save_settings') ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- TAB 2: Appearance (Dark / Light / Auto Theme & Customizable Font Size) -->
<?php elseif ($activeTab === 'appearance'): ?>
<div class="row g-4">
    <div class="col-lg-9 col-xl-8">
        <div class="card">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-palette2 me-2 text-primary"></i><?= te('pages.settings.appearance_title') ?></h2>
                <div class="text-muted small mt-1"><?= te('pages.settings.appearance_sub') ?></div>
            </div>
            <div class="card-body">
                <form method="post" id="appearanceForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_appearance">

                    <div class="mb-4">
                        <label class="form-label fw-semibold mb-2"><?= te('pages.settings.theme_label') ?></label>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="theme-option-card d-block h-100 <?= $curTheme === 'light' ? 'selected' : '' ?>" for="theme_light">
                                    <input class="form-check-input d-none theme-radio" type="radio" name="theme_mode" id="theme_light" value="light" <?= $curTheme === 'light' ? 'checked' : '' ?>>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <i class="bi bi-sun-fill fs-5 text-warning"></i>
                                        <span class="fw-bold"><?= te('pages.settings.theme_light_title') ?></span>
                                    </div>
                                    <div class="small text-muted"><?= te('pages.settings.theme_light_desc') ?></div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="theme-option-card d-block h-100 <?= $curTheme === 'dark' ? 'selected' : '' ?>" for="theme_dark">
                                    <input class="form-check-input d-none theme-radio" type="radio" name="theme_mode" id="theme_dark" value="dark" <?= $curTheme === 'dark' ? 'checked' : '' ?>>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <i class="bi bi-moon-stars-fill fs-5 text-primary"></i>
                                        <span class="fw-bold"><?= te('pages.settings.theme_dark_title') ?></span>
                                    </div>
                                    <div class="small text-muted"><?= te('pages.settings.theme_dark_desc') ?></div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="theme-option-card d-block h-100 <?= $curTheme === 'auto' ? 'selected' : '' ?>" for="theme_auto">
                                    <input class="form-check-input d-none theme-radio" type="radio" name="theme_mode" id="theme_auto" value="auto" <?= $curTheme === 'auto' ? 'checked' : '' ?>>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <i class="bi bi-circle-half fs-5 text-info"></i>
                                        <span class="fw-bold"><?= te('pages.settings.theme_auto_title') ?></span>
                                    </div>
                                    <div class="small text-muted"><?= te('pages.settings.theme_auto_desc') ?></div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label for="font_size_px" class="form-label fw-semibold mb-0"><?= te('pages.settings.font_size_label') ?></label>
                            <span class="badge bg-primary rounded-pill px-3 py-1 num-tabular" id="fontSizeBadge"><?= $curFontPx ?>px</span>
                        </div>
                        <input type="range" class="form-range" min="12" max="20" step="1" id="font_size_px" name="font_size_px" value="<?= $curFontPx ?>">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-2">
                            <span class="small text-muted"><?= te('pages.settings.font_size_range') ?></span>
                            <div class="btn-group btn-group-sm" role="group">
                                <?php foreach ([12, 14, 15, 16, 18, 20] as $preset): ?>
                                    <button type="button" class="btn btn-outline-secondary font-preset-btn num-tabular" data-px="<?= $preset ?>"><?= $preset ?>px</button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Live Font & Theme Preview Box -->
                    <div class="p-3 rounded-4 border bg-light mb-4">
                        <div class="small text-muted fw-semibold mb-1"><?= te('pages.settings.font_preview_label') ?></div>
                        <div id="liveFontPreview" class="fw-medium"><?= te('pages.settings.font_preview_sample') ?></div>
                    </div>

                    <button type="submit" class="btn btn-primary fw-semibold px-4">
                        <i class="bi bi-check2-circle me-1"></i><?= te('pages.settings.save_appearance') ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const radios    = document.querySelectorAll('.theme-radio');
    const slider    = document.getElementById('font_size_px');
    const badge     = document.getElementById('fontSizeBadge');
    const presets   = document.querySelectorAll('.font-preset-btn');

    function previewTheme(mode) {
        const resolved = (mode === 'auto')
            ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
            : mode;
        document.documentElement.setAttribute('data-theme', resolved);
        document.documentElement.setAttribute('data-bs-theme', resolved);
        document.querySelectorAll('.theme-option-card').forEach(c => c.classList.remove('selected'));
        const activeRadio = document.querySelector('.theme-radio:checked');
        if (activeRadio) {
            activeRadio.closest('.theme-option-card').classList.add('selected');
        }
    }

    function previewFont(px) {
        const val = Math.max(12, Math.min(20, parseInt(px, 10) || 15));
        slider.value = val;
        badge.textContent = val + 'px';
        document.documentElement.style.setProperty('--ams-font-size', val + 'px');
    }

    radios.forEach(r => r.addEventListener('change', () => previewTheme(r.value)));
    slider.addEventListener('input', () => previewFont(slider.value));
    presets.forEach(btn => btn.addEventListener('click', () => previewFont(btn.dataset.px)));
})();
</script>

<!-- TAB 3: GitHub Release Auto-Updater & Pre-Update Backups -->
<?php elseif ($activeTab === 'updater'): ?>
<div class="row g-4" id="updaterSection">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-git me-2 text-primary"></i><?= te('pages.settings.updater_title') ?></h2>
                <div class="text-muted small mt-1"><?= te('pages.settings.updater_sub') ?></div>
            </div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_updater_config">

                    <div class="mb-3">
                        <label for="github_repo" class="form-label small fw-semibold"><?= te('pages.settings.updater_repo_label') ?></label>
                        <input type="text" class="form-control font-monospace" id="github_repo" name="github_repo" value="<?= e($settings['github_repo'] ?: DEFAULT_GITHUB_REPO) ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="update_branch" class="form-label small fw-semibold"><?= te('pages.settings.updater_branch_label') ?></label>
                        <input type="text" class="form-control font-monospace" id="update_branch" name="update_branch" value="<?= e($settings['update_branch'] ?: DEFAULT_UPDATE_BRANCH) ?>" required>
                    </div>

                    <div class="p-3 rounded-4 border bg-light mb-4">
                        <div class="form-check form-switch mb-1">
                            <input class="form-check-input" type="checkbox" role="switch" id="auto_update_enabled" name="auto_update_enabled" value="1" <?= !empty($settings['auto_update_enabled']) ? 'checked' : '' ?>>
                            <label class="form-check-label fw-semibold" for="auto_update_enabled"><?= te('pages.settings.updater_auto_toggle') ?></label>
                        </div>
                        <div class="small text-muted"><?= te('pages.settings.updater_auto_hint') ?></div>
                    </div>

                    <button type="submit" class="btn btn-primary px-4 fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i><?= te('pages.settings.save_updater_config') ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-cloud-check-fill me-2 text-success"></i><?= te('pages.settings.updater_status_title') ?></h2>
                <?php if (!empty($lastCheckResult['update_available'])): ?>
                    <span class="status-pill status-repair"><span class="status-dot"></span><?= te('pages.settings.updater_new_available', ['sha' => $lastCheckResult['remote_short']]) ?></span>
                <?php else: ?>
                    <span class="status-pill status-active"><span class="status-dot"></span><?= te('pages.settings.updater_up_to_date') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div class="row g-3 small mb-4">
                    <div class="col-6">
                        <div class="text-muted"><?= te('pages.settings.updater_installed_sha') ?></div>
                        <div class="fw-bold font-monospace"><?= e($localSha ? substr($localSha, 0, 7) : '—') ?></div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted"><?= te('pages.settings.updater_remote_sha') ?></div>
                        <div class="fw-bold font-monospace"><?= e($lastCheckResult['remote_short'] ?? '—') ?></div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted"><?= te('pages.settings.updater_last_check') ?></div>
                        <div class="fw-semibold num-tabular"><?= e($settings['last_update_check'] ?: '—') ?></div>
                    </div>
                    <div class="col-6">
                        <div class="text-muted"><?= te('pages.settings.updater_last_update') ?></div>
                        <div class="fw-semibold num-tabular"><?= e($settings['last_updated_at'] ?: '—') ?></div>
                    </div>
                </div>

                <?php if (!class_exists(ZipArchive::class)): ?>
                    <div class="alert alert-warning border-0 rounded-3 small mb-3">
                        <i class="bi bi-exclamation-triangle me-1"></i><?= te('pages.settings.updater_zip_missing') ?>
                    </div>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-2">
                    <form method="post" class="m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="check_updates">
                        <button type="submit" class="btn btn-outline-primary">
                            <i class="bi bi-arrow-clockwise me-1"></i><?= te('pages.settings.updater_check_btn') ?>
                        </button>
                    </form>
                    <form method="post" class="m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="apply_update">
                        <button type="submit" class="btn btn-success fw-semibold" <?= !class_exists(ZipArchive::class) ? 'disabled' : '' ?>>
                            <i class="bi bi-cloud-download me-1"></i><?= te('pages.settings.updater_apply_btn') ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Automatic Pre-Update Backups -->
        <div class="card">
            <div class="card-header">
                <h3 class="h6 fw-bold mb-0"><i class="bi bi-shield-lock-fill me-2 text-info"></i><?= te('pages.settings.updater_backups_title') ?></h3>
            </div>
            <div class="list-group list-group-flush">
                <?php if (empty($preBackups)): ?>
                    <div class="list-group-item text-muted small py-3 text-center"><?= te('pages.settings.updater_backups_empty') ?></div>
                <?php else: ?>
                    <?php foreach (array_slice($preBackups, 0, 6) as $bk): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center gap-2 py-2">
                            <div class="min-w-0">
                                <div class="font-monospace small text-truncate"><?= e($bk['name']) ?></div>
                                <div class="small text-muted num-tabular"><?= e(format_bytes($bk['size'])) ?> &middot; <?= e(date('Y-m-d H:i', $bk['mtime'])) ?></div>
                            </div>
                            <a href="settings.php?download_backup=<?= urlencode($bk['name']) ?>" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-download me-1"></i><?= te('pages.settings.updater_download_backup') ?>
                            </a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Update History Log -->
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h3 class="h6 fw-bold mb-0"><i class="bi bi-clock-history me-2 text-primary"></i><?= te('pages.settings.updater_logs_title') ?></h3>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-asset">
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>Branch</th>
                            <th>Commit</th>
                            <th>Files</th>
                            <th>Schema</th>
                            <th>Backup</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($updateLogs)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-3"><?= te('pages.settings.updater_logs_empty') ?></td></tr>
                        <?php else: ?>
                            <?php foreach ($updateLogs as $lg): ?>
                                <tr>
                                    <td class="num-tabular small"><?= e($lg['timestamp'] ?? '') ?></td>
                                    <td class="font-monospace small"><?= e($lg['branch'] ?? '') ?></td>
                                    <td class="font-monospace small"><?= e(($lg['from_sha'] ?? '') . ' → ' . ($lg['to_sha'] ?? '')) ?></td>
                                    <td class="num-tabular"><?= (int) ($lg['files_updated'] ?? 0) ?></td>
                                    <td><?= !empty($lg['schema_changed']) ? '<span class="badge bg-info text-dark">Migrated</span>' : '<span class="badge bg-light text-muted border">Unchanged</span>' ?></td>
                                    <td class="font-monospace small"><?= e(basename((string) ($lg['backup_file'] ?? '—'))) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- TAB 4: User Management -->
<?php elseif ($activeTab === 'users'): ?>
<div class="row g-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-people-fill me-2 text-success"></i><?= te('pages.settings.users_card_title') ?></h2>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-asset">
                    <thead>
                        <tr>
                            <th><?= te('common.fields.username') ?></th>
                            <th><?= te('common.fields.role') ?></th>
                            <th><?= te('pages.settings.col_created') ?></th>
                            <th class="text-end"><?= te('common.fields.actions_short') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                            <tr>
                                <td class="fw-semibold text-dark">
                                    <?= e($u['username']) ?>
                                    <?php if ((int) $u['id'] === (int) $admin['id']): ?>
                                        <span class="badge bg-primary-subtle text-primary rounded-pill ms-1"><?= te('common.you') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= $u['role'] === 'admin' ? 'bg-dark' : 'bg-secondary' ?> rounded-pill px-2">
                                        <?= e(role_label((string) $u['role'])) ?>
                                    </span>
                                </td>
                                <td class="small text-muted num-tabular"><?= e(format_date($u['created_at'])) ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if ((int) $u['id'] !== (int) $admin['id']): ?>
                                        <button
                                            type="button"
                                            class="btn btn-light border text-primary btn-sm"
                                            title="<?= te('pages.settings.reset_password_btn') ?>"
                                            onclick='resetUserPassword(<?= (int) $u['id'] ?>, <?= json_encode($u['username']) ?>)'
                                        >
                                            <i class="bi bi-key"></i>
                                        </button>
                                        <form method="post" class="d-inline" onsubmit="return confirm(<?= e(json_encode(t('pages.settings.delete_user_confirm', ['username' => $u['username']]))) ?>);">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_user">
                                            <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                            <button type="submit" class="btn btn-light border text-danger btn-sm" title="<?= te('common.delete') ?>">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <a href="profile.php" class="btn btn-outline-secondary btn-sm"><?= te('common.fields.password') ?></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header">
                <h3 class="h6 fw-bold mb-0"><i class="bi bi-person-plus-fill me-2 text-primary"></i><?= te('pages.settings.add_user_title') ?></h3>
            </div>
            <div class="card-body">
                <form method="post" class="row g-3">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_user">
                    <div class="col-12">
                        <label for="new_username" class="form-label small fw-semibold"><?= te('common.fields.username') ?></label>
                        <input type="text" class="form-control" id="new_username" name="username" required maxlength="50">
                    </div>
                    <div class="col-12">
                        <label for="new_password" class="form-label small fw-semibold"><?= te('pages.settings.password_min') ?></label>
                        <input type="password" class="form-control" id="new_password" name="password" required minlength="8">
                    </div>
                    <div class="col-12">
                        <label for="new_role" class="form-label small fw-semibold"><?= te('common.fields.role') ?></label>
                        <select class="form-select" id="new_role" name="role">
                            <option value="staff"><?= te('common.role.staff') ?></option>
                            <option value="admin"><?= te('common.role.admin') ?></option>
                        </select>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-success fw-semibold px-4">
                            <i class="bi bi-plus-lg me-1"></i><?= te('pages.settings.create_account') ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Hidden form for quick admin password reset -->
<form method="post" id="resetPassForm" class="d-none">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="reset_user_password">
    <input type="hidden" name="user_id" id="reset_user_id">
    <input type="hidden" name="new_password" id="reset_new_password">
</form>

<script>
function resetUserPassword(uid, username) {
    const tpl = <?= json_encode(t('pages.settings.reset_password_prompt')) ?>;
    const val = prompt(tpl.replace('{username}', username));
    if (val === null || val.trim().length < 8) {
        return;
    }
    document.getElementById('reset_user_id').value = uid;
    document.getElementById('reset_new_password').value = val;
    document.getElementById('resetPassForm').submit();
}
</script>
<?php endif; ?>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
