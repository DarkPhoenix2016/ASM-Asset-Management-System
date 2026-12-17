<?php
declare(strict_types=1);

/**
 * Database Configuration & PDO Connection Factory
 *
 * Defaults configured for local XAMPP / Laragon / WAMP MySQL/MariaDB:
 * Host: 127.0.0.1, Port: 3306, User: root, Password: "" (empty)
 */

const DB_HOST    = '127.0.0.1';
const DB_PORT    = 3306;
const DB_NAME    = 'printshop_assets';
const DB_USER    = 'root';
const DB_PASS    = '';
const DB_CHARSET = 'utf8mb4';

/**
 * Returns a shared PDO instance connected to the application database.
 */
function get_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}

/**
 * Returns a PDO instance connected to the MySQL server without selecting a database.
 * Used by setup.php / public/setup.php for initial database creation.
 */
function get_server_pdo(): PDO
{
    $dsn = sprintf(
        'mysql:host=%s;port=%d;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_CHARSET
    );

    return new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}
