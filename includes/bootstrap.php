<?php
declare(strict_types=1);

/**
 * Application Bootstrap
 * Loads configuration, Composer autoloader (if installed), security helpers,
 * valuation engine, and shared repositories.
 */

define('APP_ROOT', dirname(__DIR__));
define('UPLOADS_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'uploads');
define('SQL_SCHEMA_PATH', APP_ROOT . DIRECTORY_SEPARATOR . 'sql' . DIRECTORY_SEPARATOR . 'schema.sql');

// Security-hardened session startup
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Security headers for web requests
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
}

// Optional Composer autoloader (used for PhpSpreadsheet)
$autoloadPath = APP_ROOT . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
}

require_once APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'i18n.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'helpers.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'valuation.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'uploads.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'assets_repo.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'migrations.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'updater.php';
