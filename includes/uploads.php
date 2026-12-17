<?php
declare(strict_types=1);

/**
 * Secure File Upload Validation & Storage Helper
 * Validates upload status, file size, extension allowlist, and real MIME type via finfo.
 */

const PHOTO_MAX_BYTES   = 5 * 1024 * 1024;  // 5 MB
const RECEIPT_MAX_BYTES = 10 * 1024 * 1024; // 10 MB

const ALLOWED_PHOTO_TYPES = [
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
    'webp' => ['image/webp'],
];

const ALLOWED_RECEIPT_TYPES = [
    'pdf'  => ['application/pdf'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
];

/**
 * Process a single uploaded file (photo or receipt).
 *
 * @param array $file $_FILES['...'] entry
 * @param string $kind 'photo' or 'receipt'
 * @return array{ok: bool, path: ?string, error: ?string}
 */
function handle_asset_upload(array $file, string $kind): array
{
    $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'error' => null];
    }

    if ($errCode !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE   => t('messages.uploads.err_ini_size'),
            UPLOAD_ERR_FORM_SIZE  => t('messages.uploads.err_form_size'),
            UPLOAD_ERR_PARTIAL    => t('messages.uploads.err_partial'),
            UPLOAD_ERR_NO_TMP_DIR => t('messages.uploads.err_no_tmp'),
            UPLOAD_ERR_CANT_WRITE => t('messages.uploads.err_cant_write'),
            UPLOAD_ERR_EXTENSION  => t('messages.uploads.err_extension'),
        ];
        return ['ok' => false, 'path' => null, 'error' => $messages[$errCode] ?? t('messages.uploads.err_generic', ['code' => $errCode])];
    }

    $tmpPath  = (string) ($file['tmp_name'] ?? '');
    $origName = (string) ($file['name'] ?? '');
    $size     = (int) ($file['size'] ?? 0);

    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'path' => null, 'error' => t('messages.uploads.invalid_source')];
    }

    $isPhoto      = ($kind === 'photo');
    $maxBytes     = $isPhoto ? PHOTO_MAX_BYTES : RECEIPT_MAX_BYTES;
    $allowedMap   = $isPhoto ? ALLOWED_PHOTO_TYPES : ALLOWED_RECEIPT_TYPES;
    $subDir       = $isPhoto ? 'photos' : 'receipts';
    $label        = $isPhoto ? t('messages.uploads.photo_label') : t('messages.uploads.receipt_label');

    if ($size <= 0 || $size > $maxBytes) {
        return [
            'ok'    => false,
            'path'  => null,
            'error' => t('messages.uploads.too_large', ['label' => $label, 'max' => format_bytes($maxBytes)]),
        ];
    }

    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if ($ext === '' || !isset($allowedMap[$ext])) {
        $allowedList = strtoupper(implode(', ', array_keys($allowedMap)));
        return [
            'ok'    => false,
            'path'  => null,
            'error' => t('messages.uploads.bad_extension', ['label' => $label, 'allowed' => $allowedList]),
        ];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string) $finfo->file($tmpPath);
    if (!in_array($mime, $allowedMap[$ext], true)) {
        return [
            'ok'    => false,
            'path'  => null,
            'error' => t('messages.uploads.bad_mime', ['label' => $label, 'mime' => $mime]),
        ];
    }

    // Extra verification for images
    if (str_starts_with($mime, 'image/') && @getimagesize($tmpPath) === false) {
        return [
            'ok'    => false,
            'path'  => null,
            'error' => t('messages.uploads.invalid_image', ['label' => $label]),
        ];
    }

    $targetDir = UPLOADS_DIR . DIRECTORY_SEPARATOR . $subDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
        return ['ok' => false, 'path' => null, 'error' => t('messages.uploads.mkdir_failed')];
    }

    $safeName = sprintf('%s_%s_%s.%s', $kind, date('Ymd_His'), bin2hex(random_bytes(8)), $ext);
    $destPath = $targetDir . DIRECTORY_SEPARATOR . $safeName;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'path' => null, 'error' => t('messages.uploads.save_failed')];
    }

    return [
        'ok'    => true,
        'path'  => $subDir . '/' . $safeName,
        'error' => null,
    ];
}

/**
 * Safely delete a previously uploaded file given its relative DB path (e.g., photos/xyz.jpg).
 */
function delete_uploaded_file(?string $relativePath): void
{
    if (!$relativePath) {
        return;
    }

    $normalized = str_replace(['\\', '..'], ['/', ''], ltrim($relativePath, '/'));
    if (!preg_match('#^(photos|receipts)/[A-Za-z0-9._-]+$#', $normalized)) {
        return;
    }

    $fullPath = UPLOADS_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

/**
 * Resolve a safe absolute path for an uploaded file, or null if invalid/missing.
 */
function resolve_uploaded_file(?string $relativePath): ?string
{
    if (!$relativePath) {
        return null;
    }

    $normalized = str_replace('\\', '/', ltrim($relativePath, '/'));
    if (!preg_match('#^(photos|receipts)/[A-Za-z0-9._-]+$#', $normalized)) {
        return null;
    }

    $fullPath = UPLOADS_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    $realBase = realpath(UPLOADS_DIR);
    $realFile = realpath($fullPath);

    if ($realBase === false || $realFile === false || !str_starts_with($realFile, $realBase)) {
        return null;
    }

    return is_file($realFile) ? $realFile : null;
}
