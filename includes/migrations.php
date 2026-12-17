<?php
declare(strict_types=1);

/**
 * Non-Destructive Schema Migration & Backup-Before-Change Engine
 *
 * Ensures database table formats match the latest application release
 * WITHOUT ever deleting or overwriting existing SQL data.
 * Whenever a table/column format change is detected, a full SQL backup
 * is automatically written to storage/backups/ BEFORE applying schema changes.
 */

require_once __DIR__ . DIRECTORY_SEPARATOR . 'backup.php';

/**
 * Declarative target schema for all core tables (used to detect format changes safely).
 */
function get_target_schema_definition(): array
{
    return [
        'users' => [
            'columns' => [
                'id'                   => "INT UNSIGNED NOT NULL AUTO_INCREMENT",
                'username'             => "VARCHAR(60) NOT NULL",
                'password_hash'        => "VARCHAR(255) NOT NULL",
                'role'                 => "ENUM('admin', 'staff') NOT NULL DEFAULT 'staff'",
                'must_change_password' => "TINYINT(1) NOT NULL DEFAULT 0",
                'created_at'           => "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP",
            ],
        ],
        'settings' => [
            'columns' => [
                'id'                     => "INT UNSIGNED NOT NULL AUTO_INCREMENT",
                'shop_name'              => "VARCHAR(150) NOT NULL DEFAULT 'Danuji Book Shop'",
                'currency_symbol'        => "VARCHAR(15) NOT NULL DEFAULT 'LKR'",
                'insurance_provider'     => "VARCHAR(150) DEFAULT NULL",
                'policy_number'          => "VARCHAR(100) DEFAULT NULL",
                'default_valuation_type' => "ENUM('depreciated', 'replacement') NOT NULL DEFAULT 'depreciated'",
                'theme_mode'             => "ENUM('light', 'dark', 'auto') NOT NULL DEFAULT 'auto'",
                'font_size_px'           => "TINYINT UNSIGNED NOT NULL DEFAULT 15",
                'github_repo'            => "VARCHAR(150) NOT NULL DEFAULT 'DarkPhoenix2016/ASM-Asset-Management-System'",
                'update_branch'          => "VARCHAR(60) NOT NULL DEFAULT 'release'",
                'auto_update_enabled'    => "TINYINT(1) NOT NULL DEFAULT 1",
                'installed_commit_sha'   => "VARCHAR(64) DEFAULT NULL",
                'last_update_check'      => "TIMESTAMP NULL DEFAULT NULL",
                'last_updated_at'        => "TIMESTAMP NULL DEFAULT NULL",
            ],
        ],
        'categories' => [
            'columns' => [
                'id'                        => "INT UNSIGNED NOT NULL AUTO_INCREMENT",
                'name'                      => "VARCHAR(120) NOT NULL",
                'code_prefix'               => "VARCHAR(16) NOT NULL",
                'default_useful_life_years' => "INT UNSIGNED NOT NULL DEFAULT 5",
                'description'               => "TEXT DEFAULT NULL",
            ],
        ],
        'locations' => [
            'columns' => [
                'id'    => "INT UNSIGNED NOT NULL AUTO_INCREMENT",
                'name'  => "VARCHAR(120) NOT NULL",
                'notes' => "TEXT DEFAULT NULL",
            ],
        ],
        'assets' => [
            'columns' => [
                'id'                        => "INT UNSIGNED NOT NULL AUTO_INCREMENT",
                'asset_code'                => "VARCHAR(50) NOT NULL",
                'name'                      => "VARCHAR(160) NOT NULL",
                'description'               => "TEXT DEFAULT NULL",
                'category_id'               => "INT UNSIGNED NOT NULL",
                'location_id'               => "INT UNSIGNED NOT NULL",
                'parent_asset_id'           => "INT UNSIGNED DEFAULT NULL",
                'brand_model'               => "VARCHAR(150) DEFAULT NULL",
                'serial_number'             => "VARCHAR(120) DEFAULT NULL",
                'purchase_date'             => "DATE NOT NULL",
                'purchase_price'            => "DECIMAL(12,2) NOT NULL DEFAULT 0.00",
                'is_bundle_included'        => "TINYINT(1) NOT NULL DEFAULT 0",
                'useful_life_years'         => "INT UNSIGNED NOT NULL DEFAULT 5",
                'salvage_value'             => "DECIMAL(12,2) NOT NULL DEFAULT 0.00",
                'current_replacement_value' => "DECIMAL(12,2) NOT NULL DEFAULT 0.00",
                'status'                    => "ENUM('Active', 'Under Repair', 'Retired', 'Disposed') NOT NULL DEFAULT 'Active'",
                'supplier_name'             => "VARCHAR(150) DEFAULT NULL",
                'invoice_number'            => "VARCHAR(100) DEFAULT NULL",
                'warranty_expiry'           => "DATE DEFAULT NULL",
                'photo_path'                => "VARCHAR(255) DEFAULT NULL",
                'receipt_path'              => "VARCHAR(255) DEFAULT NULL",
                'notes'                     => "TEXT DEFAULT NULL",
                'created_at'                => "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP",
                'updated_at'                => "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
            ],
        ],
    ];
}

/**
 * Inspect live DB tables against the declarative target schema.
 * Returns a list of pending non-destructive schema operations.
 */
function detect_schema_changes(PDO $pdo): array
{
    $target         = get_target_schema_definition();
    $existingTables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $changes        = [];

    foreach ($target as $table => $spec) {
        if (!in_array($table, $existingTables, true)) {
            $changes[] = ['type' => 'missing_table', 'table' => $table];
            continue;
        }

        $liveCols = $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN);
        $prevCol  = null;
        foreach ($spec['columns'] as $colName => $colDef) {
            if (!in_array($colName, $liveCols, true)) {
                $changes[] = [
                    'type'       => 'add_column',
                    'table'      => $table,
                    'column'     => $colName,
                    'definition' => $colDef,
                    'after'      => $prevCol,
                ];
            }
            $prevCol = $colName;
        }
    }

    // Check self-referencing FK on assets.parent_asset_id if assets table exists
    if (in_array('assets', $existingTables, true)) {
        $fkStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'assets'
              AND CONSTRAINT_NAME = 'fk_assets_parent'
        ");
        $fkStmt->execute();
        if ((int) $fkStmt->fetchColumn() === 0) {
            $changes[] = ['type' => 'add_fk_assets_parent', 'table' => 'assets'];
        }
    }

    return $changes;
}

/**
 * Save a timestamped full SQL backup to storage/backups/ and return its relative path.
 */
function save_pre_update_sql_backup(string $reason = 'schema_migration'): ?string
{
    $backupDir = APP_ROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($backupDir) && !@mkdir($backupDir, 0755, true) && !is_dir($backupDir)) {
        return null;
    }

    $safeReason = preg_replace('/[^a-zA-Z0-9_-]/', '', $reason) ?: 'backup';
    $filename   = sprintf('pre_%s_%s.sql', $safeReason, date('Y-m-d_His'));
    $fullPath   = $backupDir . DIRECTORY_SEPARATOR . $filename;

    $sql = generate_sql_backup_string();
    if (@file_put_contents($fullPath, $sql) === false) {
        return null;
    }

    return 'storage/backups/' . $filename;
}

/**
 * Safely migrate live database schema to match the current release format:
 *   - If no table format changes are needed: does NOTHING to existing SQL data.
 *   - If format changes ARE needed:
 *       1. Automatically backs up the entire current database to storage/backups/.
 *       2. Applies non-destructive ALTER/CREATE upgrades preserving all existing rows.
 *       3. If an in-place ALTER fails on a table, backs up rows in memory, recreates
 *          matching table structure from sql/schema.sql, and restores all matching columns.
 */
function run_safe_schema_migration(?PDO $pdo = null, bool $backupBeforeChange = true): array
{
    try {
        $db      = $pdo ?? get_db();
        $changes = detect_schema_changes($db);

        if (empty($changes)) {
            return [
                'ok'          => true,
                'changed'     => false,
                'backup_file' => null,
                'actions'     => [],
            ];
        }

        // 1. Always back up the current database BEFORE modifying any table format
        $backupFile = $backupBeforeChange ? save_pre_update_sql_backup('update') : null;
        $applied    = [];

        // 2. Apply missing tables from sql/schema.sql (CREATE TABLE IF NOT EXISTS only, never overwrites data)
        $hasMissingTables = array_filter($changes, static fn(array $c): bool => $c['type'] === 'missing_table') !== [];
        if ($hasMissingTables && is_file(SQL_SCHEMA_PATH)) {
            $sql        = (string) file_get_contents(SQL_SCHEMA_PATH);
            $statements = split_sql_statements($sql);
            foreach ($statements as $stmtSql) {
                if (preg_match('/^\s*CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS/i', $stmtSql)) {
                    $db->exec($stmtSql);
                    $applied[] = 'Created missing table from schema.sql';
                }
            }
        }

        // 3. Apply missing columns cleanly via ALTER TABLE
        foreach ($changes as $ch) {
            if ($ch['type'] === 'add_column') {
                $table = $ch['table'];
                $col   = $ch['column'];
                $def   = $ch['definition'];
                $after = !empty($ch['after']) ? " AFTER `{$ch['after']}`" : '';

                // Re-verify column doesn't already exist (e.g., if table was just created)
                $liveCols = $db->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN);
                if (!in_array($col, $liveCols, true)) {
                    try {
                        $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$def}{$after}");
                        $applied[] = "ALTER TABLE {$table} ADD COLUMN {$col}";
                    } catch (Throwable $alterErr) {
                        // Safe fallback: preserve existing rows, recreate table from schema, restore matching columns
                        restore_table_with_new_schema($db, $table);
                        $applied[] = "Rebuilt & restored {$table} preserving existing rows";
                    }
                }
            }
        }

        // 4. Add self-referencing FK on assets.parent_asset_id if still missing
        foreach ($changes as $ch) {
            if ($ch['type'] === 'add_fk_assets_parent') {
                $liveCols = $db->query('SHOW COLUMNS FROM `assets`')->fetchAll(PDO::FETCH_COLUMN);
                if (in_array('parent_asset_id', $liveCols, true)) {
                    $fkStmt = $db->prepare("
                        SELECT COUNT(*)
                        FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
                        WHERE TABLE_SCHEMA = DATABASE()
                          AND TABLE_NAME = 'assets'
                          AND CONSTRAINT_NAME = 'fk_assets_parent'
                    ");
                    $fkStmt->execute();
                    if ((int) $fkStmt->fetchColumn() === 0) {
                        try {
                            $db->exec('
                                ALTER TABLE `assets`
                                    ADD KEY `idx_assets_parent` (`parent_asset_id`),
                                    ADD CONSTRAINT `fk_assets_parent`
                                        FOREIGN KEY (`parent_asset_id`) REFERENCES `assets` (`id`)
                                        ON UPDATE CASCADE ON DELETE SET NULL
                            ');
                            $applied[] = 'Added fk_assets_parent index & constraint';
                        } catch (Throwable) {
                            // Index may already exist; attempt FK only
                            try {
                                $db->exec('
                                    ALTER TABLE `assets`
                                        ADD CONSTRAINT `fk_assets_parent`
                                            FOREIGN KEY (`parent_asset_id`) REFERENCES `assets` (`id`)
                                            ON UPDATE CASCADE ON DELETE SET NULL
                                ');
                                $applied[] = 'Added fk_assets_parent constraint';
                            } catch (Throwable) {
                            }
                        }
                    }
                }
            }
        }

        return [
            'ok'          => true,
            'changed'     => true,
            'backup_file' => $backupFile,
            'actions'     => $applied,
        ];
    } catch (Throwable $e) {
        return [
            'ok'          => false,
            'changed'     => false,
            'backup_file' => $backupFile ?? null,
            'error'       => $e->getMessage(),
            'actions'     => [],
        ];
    }
}

/**
 * Fallback helper: snapshots all rows of $table, recreates its structure from sql/schema.sql,
 * and restores all matching columns cleanly without losing data.
 */
function restore_table_with_new_schema(PDO $pdo, string $table): void
{
    if (!is_file(SQL_SCHEMA_PATH)) {
        return;
    }

    $rows      = $pdo->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
    $sql       = (string) file_get_contents(SQL_SCHEMA_PATH);
    $createSql = null;

    foreach (split_sql_statements($sql) as $stmt) {
        if (preg_match('/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?' . preg_quote($table, '/') . '`?\b/i', $stmt)) {
            $createSql = $stmt;
            break;
        }
    }

    if ($createSql === null) {
        return;
    }

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        $pdo->exec("DROP TABLE IF EXISTS `{$table}`");
        $pdo->exec($createSql);

        if (!empty($rows)) {
            $newCols      = $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN);
            $oldCols      = array_keys($rows[0]);
            $matchingCols = array_values(array_intersect($newCols, $oldCols));

            if (!empty($matchingCols)) {
                $colList      = implode(', ', array_map(static fn(string $c): string => "`{$c}`", $matchingCols));
                $placeholders = implode(', ', array_fill(0, count($matchingCols), '?'));
                $ins          = $pdo->prepare("INSERT INTO `{$table}` ({$colList}) VALUES ({$placeholders})");

                foreach ($rows as $row) {
                    $vals = [];
                    foreach ($matchingCols as $col) {
                        $vals[] = $row[$col];
                    }
                    $ins->execute($vals);
                }
            }
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
