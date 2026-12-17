<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('assets.php');
}

verify_csrf();

$id    = (int) ($_POST['id'] ?? 0);
$asset = $id > 0 ? fetch_asset_by_id($id) : null;

if (!$asset) {
    set_flash('danger', t('messages.assets.not_found'));
    redirect('assets.php');
}

$pdo  = get_db();
$stmt = $pdo->prepare('DELETE FROM assets WHERE id = ?');
$stmt->execute([$id]);

delete_uploaded_file($asset['photo_path'] ?? null);
delete_uploaded_file($asset['receipt_path'] ?? null);

set_flash('success', t('messages.assets.deleted', ['code' => $asset['asset_code']]));
redirect('assets.php');
