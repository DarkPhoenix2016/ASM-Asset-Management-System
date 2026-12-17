<?php
declare(strict_types=1);

/**
 * GitHub Release-Branch Auto-Updater Engine
 *
 * Workflow: dev -> main -> release
 * Checks the configured public GitHub repository's `release` branch for new commits.
 * Safely downloads & applies application file updates while NEVER overwriting
 * user SQL data, uploads/, config/database.php, storage/, or vendor/.
 * If DB table formats changed, automatically backs up the DB and migrates/restores safely.
 */

require_once __DIR__ . DIRECTORY_SEPARATOR . 'migrations.php';

const DEFAULT_GITHUB_REPO   = 'DarkPhoenix2016/ASM-Asset-Management-System';
const DEFAULT_UPDATE_BRANCH = 'release';
const UPDATE_CHECK_INTERVAL = 900; // 15 minutes throttle for automatic open-checks

/**
 * Return local installed commit SHA from settings, config/version.json, or .git HEAD.
 */
function get_local_installed_sha(?array $settings = null): string
{
    $settings = $settings ?? get_settings();
    $sha      = trim((string) ($settings['installed_commit_sha'] ?? ''));
    if ($sha !== '') {
        return $sha;
    }

    $versionFile = APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'version.json';
    if (is_file($versionFile)) {
        $v = json_decode((string) file_get_contents($versionFile), true);
        if (!empty($v['commit_sha'])) {
            return trim((string) $v['commit_sha']);
        }
    }

    // Fallback: inspect local .git HEAD if running inside a git clone
    $gitHead = APP_ROOT . DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR . 'HEAD';
    if (is_file($gitHead)) {
        $head = trim((string) file_get_contents($gitHead));
        if (str_starts_with($head, 'ref:')) {
            $refRel  = trim(substr($head, 4));
            $refPath = APP_ROOT . DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $refRel);
            if (is_file($refPath)) {
                return trim((string) file_get_contents($refPath));
            }
        } elseif (preg_match('/^[a-f0-9]{40}$/i', $head)) {
            return $head;
        }
    }

    return '';
}

/**
 * Perform an HTTP GET request with short timeout and GitHub-compatible User-Agent.
 */
function updater_http_get(string $url, int $timeoutSec = 6, bool $binary = false): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => $timeoutSec,
            CURLOPT_CONNECTTIMEOUT => min(4, $timeoutSec),
            CURLOPT_USERAGENT      => 'ASM-Asset-Management-System-Updater/1.0',
            CURLOPT_HTTPHEADER     => $binary
                ? ['Accept: application/octet-stream']
                : ['Accept: application/vnd.github+json'],
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 300) {
            return ['ok' => false, 'status' => $code, 'error' => $err ?: ('HTTP ' . $code)];
        }
        return ['ok' => true, 'status' => $code, 'body' => (string) $body];
    }

    $ctx = stream_context_create([
        'http' => [
            'method'          => 'GET',
            'timeout'         => $timeoutSec,
            'follow_location' => 1,
            'header'          => "User-Agent: ASM-Asset-Management-System-Updater/1.0\r\n"
                               . ($binary ? "Accept: application/octet-stream\r\n" : "Accept: application/vnd.github+json\r\n"),
        ],
    ]);

    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        return ['ok' => false, 'status' => 0, 'error' => 'Network request failed or offline.'];
    }
    return ['ok' => true, 'status' => 200, 'body' => $body];
}

/**
 * Query GitHub API for the latest commit on the target release branch.
 */
function fetch_remote_release_info(string $repo, string $branch = DEFAULT_UPDATE_BRANCH): array
{
    $repo   = trim($repo, "/ \t\n\r");
    $branch = trim($branch);

    if (!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo) || !preg_match('/^[A-Za-z0-9._\/-]+$/', $branch)) {
        return ['ok' => false, 'error' => 'Invalid GitHub repository or branch format.'];
    }

    $apiUrl = sprintf('https://api.github.com/repos/%s/commits/%s', $repo, rawurlencode($branch));
    $resp   = updater_http_get($apiUrl, 6, false);

    if (!$resp['ok']) {
        return ['ok' => false, 'error' => $resp['error']];
    }

    $data = json_decode((string) $resp['body'], true);
    if (!is_array($data) || empty($data['sha'])) {
        return ['ok' => false, 'error' => 'Unexpected GitHub API response.'];
    }

    $sha = (string) $data['sha'];
    return [
        'ok'        => true,
        'sha'       => $sha,
        'short_sha' => substr($sha, 0, 7),
        'message'   => trim((string) ($data['commit']['message'] ?? '')),
        'date'      => (string) ($data['commit']['committer']['date'] ?? ''),
        'html_url'  => (string) ($data['html_url'] ?? "https://github.com/{$repo}/tree/{$branch}"),
    ];
}

/**
 * Check whether a newer commit is available on the configured release branch.
 */
function check_for_updates(bool $force = false): array
{
    $settings = get_settings(true);
    $repo     = trim((string) ($settings['github_repo'] ?? DEFAULT_GITHUB_REPO)) ?: DEFAULT_GITHUB_REPO;
    $branch   = trim((string) ($settings['update_branch'] ?? DEFAULT_UPDATE_BRANCH)) ?: DEFAULT_UPDATE_BRANCH;
    $localSha = get_local_installed_sha($settings);

    if (!$force && !empty($_SESSION['_last_update_check_ts'])) {
        $elapsed = time() - (int) $_SESSION['_last_update_check_ts'];
        if ($elapsed < UPDATE_CHECK_INTERVAL && !empty($_SESSION['_last_update_result'])) {
            return $_SESSION['_last_update_result'];
        }
    }

    $remote = fetch_remote_release_info($repo, $branch);
    $_SESSION['_last_update_check_ts'] = time();

    try {
        $pdo = get_db();
        $pdo->exec('UPDATE settings SET last_update_check = NOW()');
    } catch (Throwable) {
    }

    if (!$remote['ok']) {
        $res = [
            'ok'               => false,
            'update_available' => false,
            'local_sha'        => $localSha,
            'error'            => $remote['error'],
        ];
        $_SESSION['_last_update_result'] = $res;
        return $res;
    }

    // If local SHA is empty on very first boot, record current remote SHA without forcing an overwrite
    if ($localSha === '') {
        record_installed_version($remote['sha'], $repo, $branch);
        $localSha = $remote['sha'];
    }

    $isNewer = strcasecmp($localSha, $remote['sha']) !== 0;

    $res = [
        'ok'               => true,
        'update_available' => $isNewer,
        'repo'             => $repo,
        'branch'           => $branch,
        'local_sha'        => $localSha,
        'local_short'      => substr($localSha, 0, 7),
        'remote_sha'       => $remote['sha'],
        'remote_short'     => $remote['short_sha'],
        'remote_message'   => $remote['message'],
        'remote_date'      => $remote['date'],
        'remote_url'       => $remote['html_url'],
    ];

    $_SESSION['_last_update_result'] = $res;
    return $res;
}

/**
 * Persist installed commit SHA in DB settings & config/version.json.
 */
function record_installed_version(string $sha, string $repo, string $branch): void
{
    try {
        $pdo  = get_db();
        $stmt = $pdo->prepare('UPDATE settings SET installed_commit_sha = ?, last_updated_at = NOW()');
        $stmt->execute([$sha]);
        get_settings(true);
    } catch (Throwable) {
    }

    $versionFile = APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'version.json';
    @file_put_contents($versionFile, json_encode([
        'repo'       => $repo,
        'branch'     => $branch,
        'commit_sha' => $sha,
        'updated_at' => date('Y-m-d H:i:s'),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

/**
 * Append an entry to storage/update_log.json for admin visibility.
 */
function append_update_log(array $entry): void
{
    $storageDir = APP_ROOT . DIRECTORY_SEPARATOR . 'storage';
    if (!is_dir($storageDir)) {
        @mkdir($storageDir, 0755, true);
    }
    $logFile = $storageDir . DIRECTORY_SEPARATOR . 'update_log.json';
    $logs    = [];
    if (is_file($logFile)) {
        $decoded = json_decode((string) file_get_contents($logFile), true);
        if (is_array($decoded)) {
            $logs = $decoded;
        }
    }
    array_unshift($logs, $entry);
    $logs = array_slice($logs, 0, 20);
    @file_put_contents($logFile, json_encode($logs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/**
 * Read update history log entries.
 */
function get_update_logs(): array
{
    $logFile = APP_ROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'update_log.json';
    if (!is_file($logFile)) {
        return [];
    }
    $decoded = json_decode((string) file_get_contents($logFile), true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * List pre-update SQL backup files stored in storage/backups/.
 */
function list_pre_update_backups(): array
{
    $dir = APP_ROOT . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($dir)) {
        return [];
    }
    $files = [];
    foreach (scandir($dir) ?: [] as $name) {
        if (!str_ends_with(strtolower($name), '.sql')) {
            continue;
        }
        $full = $dir . DIRECTORY_SEPARATOR . $name;
        if (is_file($full)) {
            $files[] = [
                'name'  => $name,
                'size'  => (int) filesize($full),
                'mtime' => (int) filemtime($full),
            ];
        }
    }
    usort($files, static fn(array $a, array $b): int => $b['mtime'] <=> $a['mtime']);
    return $files;
}

/**
 * Check whether a relative file path inside the repo must be protected from overwrite.
 */
function is_protected_update_path(string $relPath): bool
{
    $norm = ltrim(str_replace('\\', '/', $relPath), '/');
    if ($norm === '' || $norm === 'config/database.php' || $norm === 'config/version.json') {
        return true;
    }

    $protectedPrefixes = ['uploads/', 'storage/', 'vendor/', '.git/'];
    foreach ($protectedPrefixes as $prefix) {
        if (str_starts_with($norm, $prefix) || rtrim($norm, '/') === rtrim($prefix, '/')) {
            return true;
        }
    }

    return false;
}

/**
 * Recursively remove a temporary staging directory.
 */
function updater_rmdir_recursive(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($dir);
}

/**
 * Download & apply the latest `release` branch archive safely:
 *   1. Always takes a pre-update SQL backup first.
 *   2. Downloads the release branch ZIP from GitHub and extracts to temp staging.
 *   3. Syncs updated PHP/CSS/JSON/SQL files into APP_ROOT, NEVER touching database.php, uploads/, storage/, vendor/, .git/.
 *   4. Runs non-destructive schema migration (preserving all existing SQL data; backing up & restoring if table formats changed).
 *   5. Records installed commit SHA and writes update log.
 */
function perform_auto_update(?string $repo = null, ?string $branch = null): array
{
    $settings = get_settings(true);
    $repo     = trim((string) ($repo ?? $settings['github_repo'] ?? DEFAULT_GITHUB_REPO)) ?: DEFAULT_GITHUB_REPO;
    $branch   = trim((string) ($branch ?? $settings['update_branch'] ?? DEFAULT_UPDATE_BRANCH)) ?: DEFAULT_UPDATE_BRANCH;
    $oldSha   = get_local_installed_sha($settings);

    if (!class_exists(ZipArchive::class)) {
        return ['ok' => false, 'error' => t('pages.settings.updater_zip_missing')];
    }

    $remote = fetch_remote_release_info($repo, $branch);
    if (!$remote['ok']) {
        return ['ok' => false, 'error' => $remote['error']];
    }

    // 1. Always capture a pre-update SQL backup before applying any files or migrations
    $backupFile = save_pre_update_sql_backup('update');

    // 2. Download branch ZIP archive from GitHub
    $zipUrl  = sprintf('https://github.com/%s/archive/refs/heads/%s.zip', $repo, rawurlencode($branch));
    $dlResp  = updater_http_get($zipUrl, 30, true);
    if (!$dlResp['ok']) {
        return ['ok' => false, 'error' => 'Archive download failed: ' . $dlResp['error']];
    }

    $tmpZip     = tempnam(sys_get_temp_dir(), 'ams_upd_zip_');
    $stagingDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ams_upd_stage_' . bin2hex(random_bytes(6));

    if ($tmpZip === false || file_put_contents($tmpZip, (string) $dlResp['body']) === false) {
        return ['ok' => false, 'error' => 'Failed to write downloaded update archive.'];
    }

    try {
        $zip = new ZipArchive();
        if ($zip->open($tmpZip) !== true) {
            throw new RuntimeException('Failed to open downloaded ZIP archive.');
        }

        if (!mkdir($stagingDir, 0755, true) && !is_dir($stagingDir)) {
            $zip->close();
            throw new RuntimeException('Unable to create temporary staging directory.');
        }

        $zip->extractTo($stagingDir);
        $zip->close();

        // GitHub archive extracts into a single top-level directory (e.g. ASM-Asset-Management-System-release/)
        $entries = array_values(array_filter(
            scandir($stagingDir) ?: [],
            static fn(string $n): bool => $n !== '.' && $n !== '..' && is_dir($stagingDir . DIRECTORY_SEPARATOR . $n)
        ));

        if (empty($entries)) {
            throw new RuntimeException('Downloaded archive structure was empty.');
        }

        $sourceRoot   = $stagingDir . DIRECTORY_SEPARATOR . $entries[0];
        $filesUpdated = 0;

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($it as $item) {
            $relPath = str_replace('\\', '/', $it->getSubPathName());
            if (is_protected_update_path($relPath)) {
                continue;
            }

            $destPath = APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
            if ($item->isDir()) {
                if (!is_dir($destPath)) {
                    @mkdir($destPath, 0755, true);
                }
            } else {
                $parentDir = dirname($destPath);
                if (!is_dir($parentDir)) {
                    @mkdir($parentDir, 0755, true);
                }
                if (@copy($item->getPathname(), $destPath)) {
                    $filesUpdated++;
                }
            }
        }

        // 4. Run non-destructive schema migration if the updated release modified any DB table formats
        // (existing SQL data is NEVER wiped; backup was already created above)
        $migration = run_safe_schema_migration(get_db(), false);

        // 5. Record installed SHA & write update log
        record_installed_version($remote['sha'], $repo, $branch);
        unset($_SESSION['_last_update_result'], $_SESSION['_last_update_check_ts'], $_SESSION['_schema_checked']);

        $logEntry = [
            'timestamp'      => date('Y-m-d H:i:s'),
            'repo'           => $repo,
            'branch'         => $branch,
            'from_sha'       => $oldSha ? substr($oldSha, 0, 7) : 'initial',
            'to_sha'         => $remote['short_sha'],
            'commit_message' => $remote['message'],
            'files_updated'  => $filesUpdated,
            'schema_changed' => (bool) ($migration['changed'] ?? false),
            'schema_actions' => $migration['actions'] ?? [],
            'backup_file'    => $backupFile,
        ];
        append_update_log($logEntry);

        return [
            'ok'             => true,
            'new_sha'        => $remote['short_sha'],
            'files_updated'  => $filesUpdated,
            'schema_changed' => (bool) ($migration['changed'] ?? false),
            'backup_file'    => $backupFile,
        ];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage(), 'backup_file' => $backupFile];
    } finally {
        @unlink($tmpZip);
        updater_rmdir_recursive($stagingDir);
    }
}

/**
 * Automatic open-time release check (called once per session/interval when app opens).
 * If auto_update_enabled = 1 and a newer commit exists on `release`, applies it safely.
 */
function run_startup_update_check(): void
{
    if (PHP_SAPI === 'cli' || !current_user()) {
        return;
    }

    $settings = get_settings();
    $check    = check_for_updates(false);

    if (empty($check['ok']) || empty($check['update_available'])) {
        unset($_SESSION['_pending_update_banner']);
        return;
    }

    if (!empty($settings['auto_update_enabled']) && class_exists(ZipArchive::class)) {
        $result = perform_auto_update($check['repo'], $check['branch']);
        if (!empty($result['ok'])) {
            set_flash('success', t('pages.settings.auto_updated_flash', [
                'sha'   => $result['new_sha'],
                'files' => $result['files_updated'],
            ]));
            unset($_SESSION['_pending_update_banner']);
            return;
        }
    }

    $_SESSION['_pending_update_banner'] = [
        'remote_short'   => $check['remote_short'],
        'remote_message' => $check['remote_message'],
    ];
}
