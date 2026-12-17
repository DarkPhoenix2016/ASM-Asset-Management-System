<?php
declare(strict_types=1);

/**
 * Authenticated File Serving Endpoint
 * Serves uploaded equipment photos and scanned invoices/receipts only to logged-in users.
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_login();

$relativePath = (string) ($_GET['path'] ?? '');
$fullPath     = resolve_uploaded_file($relativePath);

if ($fullPath === null) {
    http_response_code(404);
    exit('File not found.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = (string) $finfo->file($fullPath);

$safeMimes = [
    'image/jpeg',
    'image/png',
    'image/webp',
    'application/pdf',
];

if (!in_array($mime, $safeMimes, true)) {
    http_response_code(403);
    exit('Forbidden file type.');
}

$disposition = !empty($_GET['download']) ? 'attachment' : 'inline';
$filename    = basename($fullPath);

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($fullPath));
header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
header('Cache-Control: private, max-age=3600');

readfile($fullPath);
exit;
