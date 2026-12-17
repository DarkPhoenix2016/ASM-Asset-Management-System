<?php
declare(strict_types=1);

/**
 * Shared Escaping, CSRF, Flash Message, Formatting, and Settings Helpers
 */

/**
 * Strict HTML escaping helper.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Generate or return the current session's CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

/**
 * Render a hidden CSRF input field for HTML forms.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify CSRF token from POST data. Exits with 403 on failure.
 */
function verify_csrf(): void
{
    $submitted = $_POST['_csrf_token'] ?? '';
    $expected  = $_SESSION['_csrf_token'] ?? '';

    if (!is_string($submitted) || !is_string($expected) || $expected === '' || !hash_equals($expected, $submitted)) {
        http_response_code(403);
        exit(t('messages.csrf_invalid'));
    }
}

/**
 * Store a flash notification in the session.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['_flashes'][] = [
        'type'    => $type, // success, danger, warning, info
        'message' => $message,
    ];
}

/**
 * Retrieve and clear all pending flash notifications.
 */
function get_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($flashes) ? $flashes : [];
}

/**
 * Redirect cleanly and stop execution.
 */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Fetch the shop & insurance settings row (cached per request).
 */
function get_settings(bool $refresh = false): array
{
    static $settings = null;

    if ($settings !== null && !$refresh) {
        return $settings;
    }

    $defaults = [
        'id'                     => 1,
        'shop_name'              => 'Danuji Book Shop',
        'currency_symbol'        => 'LKR',
        'insurance_provider'     => '',
        'policy_number'          => '',
        'default_valuation_type' => 'depreciated',
        'theme_mode'             => 'auto',
        'font_size_px'           => 15,
        'github_repo'            => 'DarkPhoenix2016/ASM-Asset-Management-System',
        'update_branch'          => 'release',
        'auto_update_enabled'    => 1,
        'installed_commit_sha'   => null,
        'last_update_check'      => null,
        'last_updated_at'        => null,
    ];

    try {
        $pdo = get_db();
        ensure_hierarchy_schema($pdo);
        $stmt = $pdo->query('SELECT * FROM settings ORDER BY id ASC LIMIT 1');
        $row  = $stmt->fetch();
        if ($row && ($row['shop_name'] ?? '') === 'Metro Print & Communication Hub') {
            $upd = $pdo->prepare('UPDATE settings SET shop_name = ? WHERE id = ?');
            $upd->execute(['Danuji Book Shop', $row['id']]);
            $row['shop_name'] = 'Danuji Book Shop';
        }
        $settings = $row ? array_merge($defaults, $row) : $defaults;
        $settings['font_size_px'] = max(12, min(20, (int) ($settings['font_size_px'] ?? 15)));
        if (!in_array($settings['theme_mode'] ?? 'auto', ['light', 'dark', 'auto'], true)) {
            $settings['theme_mode'] = 'auto';
        }
    } catch (Throwable) {
        $settings = $defaults;
    }

    return $settings;
}

/**
 * Format a numeric amount using the shop's configured currency symbol.
 */
function format_money(float|int|string|null $amount, ?string $currency = null): string
{
    $num = (float) ($amount ?? 0);
    $sym = $currency ?? (get_settings()['currency_symbol'] ?? 'LKR');
    return trim($sym) . ' ' . number_format($num, 2, '.', ',');
}

/**
 * Format a date string safely for display.
 */
function format_date(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date('Y-m-d', $ts) : e($date);
}

/**
 * Translate internal DB asset status enum into localized label from JSON.
 */
function status_label(string $status): string
{
    $key   = 'common.status.' . $status;
    $label = t($key);
    return $label !== $key ? $label : $status;
}

/**
 * Translate user role enum into localized label from JSON.
 */
function role_label(string $role): string
{
    $key   = 'common.role.' . $role;
    $label = t($key);
    return $label !== $key ? $label : $role;
}

/**
 * Translate valuation type enum into localized label from JSON.
 */
function valuation_type_label(string $type): string
{
    return $type === 'replacement'
        ? t('common.valuation_type.replacement')
        : t('common.valuation_type.depreciated');
}

/**
 * Return modern pill status badge HTML in Sinhala for an asset status.
 */
function status_badge(string $status): string
{
    $cls = match ($status) {
        'Active'       => 'status-active',
        'Under Repair' => 'status-repair',
        'Retired'      => 'status-retired',
        'Disposed'     => 'status-disposed',
        default        => 'status-retired',
    };
    return '<span class="status-pill ' . $cls . '"><span class="status-dot"></span>' . e(status_label($status)) . '</span>';
}

/**
 * Build a relative URL preserving query parameters cleanly.
 */
function build_url(string $path, array $params = []): string
{
    $filtered = array_filter($params, static fn($v) => $v !== null && $v !== '');
    if (empty($filtered)) {
        return $path;
    }
    return $path . '?' . http_build_query($filtered);
}

/**
 * Check if the application database and core tables exist.
 */
function is_database_initialized(): bool
{
    try {
        $pdo = get_db();
        $stmt = $pdo->query("SHOW TABLES LIKE 'assets'");
        $exists = (bool) $stmt->fetchColumn();
        if ($exists) {
            ensure_hierarchy_schema($pdo);
        }
        return $exists;
    } catch (Throwable) {
        return false;
    }
}

/**
 * Automatically reconcile live database schema against the current release definition
 * once per session (backing up the database first whenever table formats change).
 */
function ensure_hierarchy_schema(?PDO $pdo = null): void
{
    static $checked = false;
    if ($checked || !empty($_SESSION['_schema_v3_ready'])) {
        return;
    }
    $checked = true;

    try {
        if (function_exists('run_safe_schema_migration')) {
            $res = run_safe_schema_migration($pdo ?? get_db(), true);
            if (!empty($res['ok']) && session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_schema_v3_ready'] = true;
            }
        }
    } catch (Throwable) {
        // Silently ignore if database/tables do not exist yet (handled by setup.php)
    }
}

/**
 * Execute the SQL schema file to initialize/seed the database.
 * Returns an array with status and message.
 */
function run_database_setup(): array
{
    if (!file_exists(SQL_SCHEMA_PATH)) {
        return ['ok' => false, 'message' => 'Schema file not found at ' . SQL_SCHEMA_PATH];
    }

    try {
        $pdo = get_server_pdo();
        $sql = file_get_contents(SQL_SCHEMA_PATH);
        if ($sql === false) {
            return ['ok' => false, 'message' => 'Unable to read sql/schema.sql.'];
        }

        // Split SQL script cleanly on statement-terminating semicolons outside quotes
        $statements = split_sql_statements($sql);
        foreach ($statements as $statement) {
            $trimmed = trim($statement);
            if ($trimmed !== '') {
                $pdo->exec($trimmed);
            }
        }

        return [
            'ok'      => true,
            'message' => t('messages.db.setup_success', ['db' => DB_NAME]),
        ];
    } catch (Throwable $e) {
        return [
            'ok'      => false,
            'message' => t('messages.db.setup_failed', ['error' => $e->getMessage()]),
        ];
    }
}

/**
 * Split a multi-statement SQL script safely while respecting quoted strings and comments.
 */
function split_sql_statements(string $sql): array
{
    $statements = [];
    $buffer     = '';
    $inSingle   = false;
    $inDouble   = false;
    $inBacktick = false;
    $length     = strlen($sql);

    for ($i = 0; $i < $length; $i++) {
        $ch   = $sql[$i];
        $next = ($i + 1 < $length) ? $sql[$i + 1] : '';

        // Skip -- single-line comments when not inside quotes
        if (!$inSingle && !$inDouble && !$inBacktick && $ch === '-' && $next === '-') {
            while ($i < $length && $sql[$i] !== "\n") {
                $i++;
            }
            continue;
        }

        // Skip /* ... */ block comments
        if (!$inSingle && !$inDouble && !$inBacktick && $ch === '/' && $next === '*') {
            $i += 2;
            while ($i < $length - 1 && !($sql[$i] === '*' && $sql[$i + 1] === '/')) {
                $i++;
            }
            $i++;
            continue;
        }

        // Handle escaped quotes
        if (($inSingle || $inDouble) && $ch === '\\' && $i + 1 < $length) {
            $buffer .= $ch . $next;
            $i++;
            continue;
        }

        if ($ch === "'" && !$inDouble && !$inBacktick) {
            $inSingle = !$inSingle;
        } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
            $inDouble = !$inDouble;
        } elseif ($ch === '`' && !$inSingle && !$inDouble) {
            $inBacktick = !$inBacktick;
        }

        if ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick) {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buffer = '';
        } else {
            $buffer .= $ch;
        }
    }

    $trimmed = trim($buffer);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }

    return $statements;
}

/**
 * Format bytes to human-readable string.
 */
function format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $units = ['KB', 'MB', 'GB'];
    $value = $bytes / 1024;
    foreach ($units as $unit) {
        if ($value < 1024 || $unit === 'GB') {
            return number_format($value, 2) . ' ' . $unit;
        }
        $value /= 1024;
    }
    return number_format($value, 2) . ' GB';
}
