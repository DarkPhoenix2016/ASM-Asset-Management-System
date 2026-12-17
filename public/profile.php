<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user   = require_login();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $currentPass = (string) ($_POST['current_password'] ?? '');
    $newPass     = (string) ($_POST['new_password'] ?? '');
    $confirmPass = (string) ($_POST['confirm_password'] ?? '');

    if ($currentPass === '' || $newPass === '' || $confirmPass === '') {
        $errors[] = t('pages.profile.err_required');
    } elseif (strlen($newPass) < 8) {
        $errors[] = t('pages.profile.err_length');
    } elseif ($newPass !== $confirmPass) {
        $errors[] = t('pages.profile.err_mismatch');
    } elseif ($newPass === 'admin123') {
        $errors[] = t('pages.profile.err_default');
    } else {
        $pdo  = get_db();
        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$user['id']]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($currentPass, (string) $row['password_hash'])) {
            $errors[] = t('pages.profile.err_incorrect');
        } else {
            $hash = password_hash($newPass, PASSWORD_DEFAULT);
            $upd  = $pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?');
            $upd->execute([$hash, $user['id']]);

            $_SESSION['user']['must_change_password'] = false;
            set_flash('success', t('pages.profile.updated_success'));
            redirect('index.php');
        }
    }
}

$pageTitle = t('pages.profile.title');
$activeNav = 'profile';
require_once APP_ROOT . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-8 col-lg-5">
        <div class="card">
            <div class="card-body p-4">
                <div class="d-flex align-items-center gap-3 mb-4">
                    <div class="kpi-icon kpi-icon-indigo">
                        <i class="bi bi-shield-lock-fill"></i>
                    </div>
                    <div>
                        <h1 class="h5 fw-bold mb-0"><?= te('pages.profile.title') ?></h1>
                        <div class="text-muted small">
                            <?= te('pages.profile.account_label') ?> <strong class="text-dark"><?= e($user['username']) ?></strong> (<?= e(role_label((string) $user['role'])) ?>)
                        </div>
                    </div>
                </div>

                <?php if (!empty($user['must_change_password'])): ?>
                    <div class="alert alert-warning border-0 rounded-3 small">
                        <i class="bi bi-shield-exclamation me-1"></i>
                        <?= te('pages.profile.default_password_notice') ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger border-0 rounded-3 small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="current_password" class="form-label small fw-semibold"><?= te('pages.profile.current_password') ?></label>
                        <input type="password" class="form-control" id="current_password" name="current_password" required>
                    </div>
                    <div class="mb-3">
                        <label for="new_password" class="form-label small fw-semibold"><?= te('pages.profile.new_password') ?></label>
                        <input type="password" class="form-control" id="new_password" name="new_password" minlength="8" required>
                        <div class="form-text"><?= te('pages.profile.min_length_hint') ?></div>
                    </div>
                    <div class="mb-4">
                        <label for="confirm_password" class="form-label small fw-semibold"><?= te('pages.profile.confirm_password') ?></label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="8" required>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary px-4">
                            <i class="bi bi-check2-circle me-1"></i><?= te('pages.profile.submit') ?>
                        </button>
                        <a href="index.php" class="btn btn-outline-secondary"><?= te('common.cancel') ?></a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
