<?php
declare(strict_types=1);

/**
 * JSON Endpoint: Returns the next sequential asset_code and default useful life for a category.
 */

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');

if (current_user() === null) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$categoryId = (int) ($_GET['category_id'] ?? 0);
if ($categoryId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid category_id']);
    exit;
}

echo json_encode(generate_next_asset_code($categoryId));
