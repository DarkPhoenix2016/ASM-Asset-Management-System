<?php
declare(strict_types=1);

/**
 * Off-Site Backup Generator
 * 1. Pure-PHP PDO SQL Dump (no mysqldump shell dependency)
 * 2. Complete Insurance ZIP Archive (SQL dump + Excel/CSV asset register + uploads/ photos & receipts)
 */

require_once __DIR__ . DIRECTORY_SEPARATOR . 'exporter.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'zip_fallback.php';

/**
 * Generate a complete, clean SQL dump of the current database using PDO.
 */
function generate_sql_backup_string(): string
{
    $pdo  = get_db();
    $out  = [];

    $out[] = '-- ==========================================================================';
    $out[] = '-- Print Shop Insurance-Ready Asset Management System — SQL Database Backup';
    $out[] = '-- Generated: ' . date('Y-m-d H:i:s');
    $out[] = '-- Database : `' . DB_NAME . '`';
    $out[] = '-- ==========================================================================';
    $out[] = '';
    $out[] = 'CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;';
    $out[] = 'USE `' . DB_NAME . '`;';
    $out[] = '';
    $out[] = 'SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";';
    $out[] = 'SET FOREIGN_KEY_CHECKS = 0;';
    $out[] = '';

    // Dump tables in dependency-safe order
    $preferredOrder = ['users', 'settings', 'categories', 'locations', 'assets'];
    $allTables      = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_COLUMN);
    $tables         = array_values(array_unique(array_merge(
        array_intersect($preferredOrder, $allTables),
        array_diff($allTables, $preferredOrder)
    )));

    foreach ($tables as $table) {
        $safeTable = str_replace('`', '``', (string) $table);
        $out[] = '-- --------------------------------------------------------------------------';
        $out[] = "-- Table structure for `{$safeTable}`";
        $out[] = '-- --------------------------------------------------------------------------';
        $out[] = "DROP TABLE IF EXISTS `{$safeTable}`;";

        $createRow = $pdo->query("SHOW CREATE TABLE `{$safeTable}`")->fetch(PDO::FETCH_NUM);
        $out[]     = ($createRow[1] ?? '') . ';';
        $out[]     = '';

        $rows = $pdo->query("SELECT * FROM `{$safeTable}`")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($rows)) {
            $out[]   = "-- Dumping data for table `{$safeTable}` (" . count($rows) . ' rows)';
            $columns = array_keys($rows[0]);
            $colList = implode(', ', array_map(static fn(string $c): string => '`' . str_replace('`', '``', $c) . '`', $columns));

            // Chunk inserts into batches of 50 rows for readability and speed
            foreach (array_chunk($rows, 50) as $batch) {
                $valueLines = [];
                foreach ($batch as $row) {
                    $vals = [];
                    foreach ($columns as $col) {
                        $val = $row[$col];
                        if ($val === null) {
                            $vals[] = 'NULL';
                        } else {
                            $vals[] = $pdo->quote((string) $val);
                        }
                    }
                    $valueLines[] = '  (' . implode(', ', $vals) . ')';
                }
                $out[] = "INSERT INTO `{$safeTable}` ({$colList}) VALUES\n" . implode(",\n", $valueLines) . ';';
            }
            $out[] = '';
        }
    }

    $out[] = 'SET FOREIGN_KEY_CHECKS = 1;';
    $out[] = '';

    return implode("\n", $out);
}

/**
 * Collect statistics about uploads/ directory (file count and total size).
 */
function get_uploads_stats(): array
{
    $count = 0;
    $bytes = 0;

    foreach (['photos', 'receipts'] as $sub) {
        $dir = UPLOADS_DIR . DIRECTORY_SEPARATOR . $sub;
        if (!is_dir($dir)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile() && !str_starts_with($file->getFilename(), '.')) {
                $count++;
                $bytes += $file->getSize();
            }
        }
    }

    return ['count' => $count, 'bytes' => $bytes];
}

/**
 * Create a Complete Insurance Backup ZIP archive containing:
 *   - SQL database dump (.sql)
 *   - Latest formatted Excel asset register (.xlsx) + CSV copy (.csv)
 *   - Full uploads/ folder (photos & receipts)
 *   - BACKUP_SUMMARY.txt manifest
 *
 * Returns the path to a temporary ZIP file (caller must unlink after streaming).
 */
function create_complete_insurance_backup_zip(): string
{
    $dateTag  = date('Y-m-d_His');
    $settings = get_settings();
    $assets   = fetch_assets();
    $summary  = summarize_asset_valuations($assets);
    $sqlDump  = generate_sql_backup_string();
    $csvDump  = generate_insurance_csv_string($assets, $settings);

    // Optional .xlsx generation into temp file
    $tmpXlsx = null;
    if (can_export_xlsx()) {
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'ams_xlsx_');
        if ($tmpXlsx !== false) {
            save_insurance_xlsx_to_file($assets, $settings, $tmpXlsx, 'All Assets (Backup Snapshot)');
        } else {
            $tmpXlsx = null;
        }
    }

    // Build human-readable backup manifest
    $manifest = implode("\r\n", [
        'INSURANCE-READY ASSET BACKUP MANIFEST',
        '==================================================',
        'Generated At      : ' . date('Y-m-d H:i:s'),
        'Shop Name         : ' . ($settings['shop_name'] ?? ''),
        'Insurance Provider: ' . ($settings['insurance_provider'] ?: 'Not set'),
        'Policy Number     : ' . ($settings['policy_number'] ?: 'Not set'),
        'Currency          : ' . ($settings['currency_symbol'] ?? 'LKR'),
        'Total Assets      : ' . $summary['totals']['count'] . ' (' . $summary['totals']['active_count'] . ' Active, ' . $summary['totals']['repair_count'] . ' Under Repair)',
        'Total Purchase    : ' . format_money($summary['totals']['purchase_price']),
        'Total ACV (Depr.) : ' . format_money($summary['totals']['depreciated_value']),
        'Total Replacement : ' . format_money($summary['totals']['replacement_value']),
        '',
        'ARCHIVE CONTENTS:',
        '  1. database/printshop_assets_' . $dateTag . '.sql  (Full SQL database restore file)',
        $tmpXlsx ? '  2. reports/asset_register_' . $dateTag . '.xlsx    (Formatted 2-sheet Excel register)' : '  2. (Note: .xlsx skipped — enable PHP ext-zip and run composer install)',
        '  3. reports/asset_register_' . $dateTag . '.csv     (Universal CSV register copy)',
        '  4. uploads/photos/ & uploads/receipts/            (Equipment photos & scanned invoices)',
        '',
        'Recommended Action: Upload this ZIP archive to Google Drive, OneDrive, or another off-site cloud storage folder.',
    ]);

    $zipPath = tempnam(sys_get_temp_dir(), 'ams_backup_');
    if ($zipPath === false) {
        if ($tmpXlsx && is_file($tmpXlsx)) {
            @unlink($tmpXlsx);
        }
        throw new RuntimeException('Unable to create temporary backup file.');
    }

    // Gather all upload files
    $uploadFiles = [];
    foreach (['photos', 'receipts'] as $sub) {
        $dir = UPLOADS_DIR . DIRECTORY_SEPARATOR . $sub;
        if (!is_dir($dir)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile() && !str_starts_with($file->getFilename(), '.')) {
                $relPath = 'uploads/' . $sub . '/' . str_replace('\\', '/', $it->getSubPathName());
                $uploadFiles[] = [$file->getPathname(), $relPath];
            }
        }
    }

    if (class_exists(ZipArchive::class)) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            if ($tmpXlsx && is_file($tmpXlsx)) {
                @unlink($tmpXlsx);
            }
            @unlink($zipPath);
            throw new RuntimeException('Failed to open ZIP archive for writing.');
        }

        $zip->addFromString('BACKUP_SUMMARY.txt', $manifest);
        $zip->addFromString("database/printshop_assets_{$dateTag}.sql", $sqlDump);
        $zip->addFromString("reports/asset_register_{$dateTag}.csv", $csvDump);

        if ($tmpXlsx && is_file($tmpXlsx)) {
            $zip->addFile($tmpXlsx, "reports/asset_register_{$dateTag}.xlsx");
        }

        foreach ($uploadFiles as [$fullPath, $relPath]) {
            $zip->addFile($fullPath, $relPath);
        }

        $zip->close();
    } else {
        // Pure-PHP ZIP fallback when ext-zip is not enabled
        $builder = new SimpleZipBuilder();
        $builder->addFromString('BACKUP_SUMMARY.txt', $manifest);
        $builder->addFromString("database/printshop_assets_{$dateTag}.sql", $sqlDump);
        $builder->addFromString("reports/asset_register_{$dateTag}.csv", $csvDump);

        if ($tmpXlsx && is_file($tmpXlsx)) {
            $builder->addFile($tmpXlsx, "reports/asset_register_{$dateTag}.xlsx");
        }

        foreach ($uploadFiles as [$fullPath, $relPath]) {
            $builder->addFile($fullPath, $relPath);
        }

        file_put_contents($zipPath, $builder->buildToString());
    }

    if ($tmpXlsx && is_file($tmpXlsx)) {
        @unlink($tmpXlsx);
    }

    return $zipPath;
}
