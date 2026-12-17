<?php
declare(strict_types=1);

/**
 * CLI Database Setup & Seed Script
 * Usage: php setup.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script must be run from the command line, or visit public/setup.php in your browser.');
}

require_once __DIR__ . '/includes/bootstrap.php';

echo "=== Print Shop Asset Management System - Database Setup ===" . PHP_EOL;
echo sprintf("Target MySQL: %s:%d (user: %s, db: %s)", DB_HOST, DB_PORT, DB_USER, DB_NAME) . PHP_EOL;

$result = run_database_setup();

if ($result['ok']) {
    echo "[OK] " . $result['message'] . PHP_EOL;
    echo "Default Admin Login: admin / admin123 (change password after first login)" . PHP_EOL;
    exit(0);
}

fwrite(STDERR, "[ERROR] " . $result['message'] . PHP_EOL);
exit(1);
