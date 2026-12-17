<?php
declare(strict_types=1);

/**
 * Session-based Authentication & Role Access Control
 */

/**
 * Returns the currently logged-in user array from the session, or null.
 */
function current_user(): ?array
{
    if (empty($_SESSION['user']['id'])) {
        return null;
    }
    return $_SESSION['user'];
}

/**
 * Attempt login with username and password.
 * Returns [bool $success, string $errorMessage].
 */
function attempt_login(string $username, string $password): array
{
    $username = trim($username);
    if ($username === '' || $password === '') {
        return [false, t('messages.auth.missing_credentials')];
    }

    try {
        $pdo  = get_db();
        $stmt = $pdo->prepare('SELECT id, username, password_hash, role, must_change_password FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
    } catch (Throwable $e) {
        return [false, t('messages.auth.db_error')];
    }

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        return [false, t('messages.auth.invalid_credentials')];
    }

    // Rehash password automatically if algorithm/cost changes
    if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $upd->execute([$newHash, $user['id']]);
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'                   => (int) $user['id'],
        'username'             => (string) $user['username'],
        'role'                 => (string) $user['role'],
        'must_change_password' => (bool) $user['must_change_password'],
    ];

    // Rotate CSRF token upon authentication
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

    return [true, ''];
}

/**
 * Destroy the current session cleanly.
 */
function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Require a logged-in user; redirect to login page otherwise.
 */
function require_login(): array
{
    if (!is_database_initialized()) {
        redirect('setup.php');
    }

    $user = current_user();
    if (!$user) {
        set_flash('warning', t('messages.auth.login_required'));
        redirect('login.php');
    }

    return $user;
}

/**
 * Check whether the current user has admin role.
 */
function is_admin(): bool
{
    $user = current_user();
    return $user !== null && ($user['role'] ?? '') === 'admin';
}

/**
 * Require an administrator role; redirect with warning if unauthorized.
 */
function require_admin(): array
{
    $user = require_login();
    if (($user['role'] ?? '') !== 'admin') {
        set_flash('danger', t('messages.auth.admin_required'));
        redirect('index.php');
    }
    return $user;
}
