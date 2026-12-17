<?php
declare(strict_types=1);

/**
 * Asset, Category, Location & Parent-Child Hierarchy Repository
 */

const ASSET_STATUSES = ['Active', 'Under Repair', 'Retired', 'Disposed'];

/**
 * Fetch all categories ordered by name.
 */
function fetch_categories(): array
{
    $pdo = get_db();
    return $pdo->query('
        SELECT c.*, COUNT(a.id) AS asset_count
        FROM categories c
        LEFT JOIN assets a ON a.category_id = c.id
        GROUP BY c.id
        ORDER BY c.name ASC
    ')->fetchAll();
}

/**
 * Fetch all locations ordered by name.
 */
function fetch_locations(): array
{
    $pdo = get_db();
    return $pdo->query('
        SELECT l.*, COUNT(a.id) AS asset_count
        FROM locations l
        LEFT JOIN assets a ON a.location_id = l.id
        GROUP BY l.id
        ORDER BY l.name ASC
    ')->fetchAll();
}

/**
 * Extract clean filter parameters from GET/request array.
 */
function extract_asset_filters(array $source): array
{
    $hierarchy = (string) ($source['hierarchy'] ?? '');
    if (!in_array($hierarchy, ['parents', 'children'], true)) {
        $hierarchy = '';
    }

    return [
        'q'           => trim((string) ($source['q'] ?? '')),
        'category_id' => (int) ($source['category_id'] ?? 0),
        'location_id' => (int) ($source['location_id'] ?? 0),
        'status'      => in_array((string) ($source['status'] ?? ''), ASSET_STATUSES, true) ? (string) $source['status'] : '',
        'hierarchy'   => $hierarchy,
        'date_from'   => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($source['date_from'] ?? '')) ? (string) $source['date_from'] : '',
        'date_to'     => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($source['date_to'] ?? '')) ? (string) $source['date_to'] : '',
    ];
}

/**
 * Fetch assets joined with category, location, parent asset, and child count,
 * optionally filtered and enriched with dual insurance valuations.
 */
function fetch_assets(array $filters = [], ?array $onlyIds = null): array
{
    ensure_hierarchy_schema();

    $pdo    = get_db();
    $where  = [];
    $params = [];

    if (!empty($filters['q'])) {
        $like    = '%' . $filters['q'] . '%';
        $where[] = '(a.asset_code LIKE ? OR a.name LIKE ? OR a.brand_model LIKE ? OR a.serial_number LIKE ? OR a.invoice_number LIKE ? OR a.supplier_name LIKE ? OR p.asset_code LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like, $like, $like);
    }

    if (!empty($filters['category_id'])) {
        $where[]  = 'a.category_id = ?';
        $params[] = (int) $filters['category_id'];
    }

    if (!empty($filters['location_id'])) {
        $where[]  = 'a.location_id = ?';
        $params[] = (int) $filters['location_id'];
    }

    if (!empty($filters['status'])) {
        $where[]  = 'a.status = ?';
        $params[] = (string) $filters['status'];
    }

    if (($filters['hierarchy'] ?? '') === 'parents') {
        $where[] = 'a.parent_asset_id IS NULL';
    } elseif (($filters['hierarchy'] ?? '') === 'children') {
        $where[] = 'a.parent_asset_id IS NOT NULL';
    }

    if (!empty($filters['date_from'])) {
        $where[]  = 'a.purchase_date >= ?';
        $params[] = (string) $filters['date_from'];
    }

    if (!empty($filters['date_to'])) {
        $where[]  = 'a.purchase_date <= ?';
        $params[] = (string) $filters['date_to'];
    }

    if ($onlyIds !== null) {
        $cleanIds = array_values(array_filter(array_map('intval', $onlyIds), static fn(int $id): bool => $id > 0));
        if (empty($cleanIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $where[]      = "a.id IN ($placeholders)";
        $params       = array_merge($params, $cleanIds);
    }

    $sql = '
        SELECT
            a.*,
            c.name AS category_name,
            c.code_prefix AS category_prefix,
            c.default_useful_life_years AS category_default_life,
            l.name AS location_name,
            p.asset_code AS parent_asset_code,
            p.name AS parent_asset_name,
            (SELECT COUNT(*) FROM assets ch WHERE ch.parent_asset_id = a.id) AS child_count
        FROM assets a
        INNER JOIN categories c ON c.id = a.category_id
        INNER JOIN locations l ON l.id = a.location_id
        LEFT JOIN assets p ON p.id = a.parent_asset_id
    ';

    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    // Group linked sub-assets directly underneath their parent asset
    $sql .= ' ORDER BY COALESCE(p.asset_code, a.asset_code) ASC, (a.parent_asset_id IS NOT NULL) ASC, a.asset_code ASC, a.id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    return enrich_assets_with_valuation($rows);
}

/**
 * Fetch a single asset by ID with category, location, parent info, child count, and valuation data.
 */
function fetch_asset_by_id(int $id): ?array
{
    ensure_hierarchy_schema();

    $pdo  = get_db();
    $stmt = $pdo->prepare('
        SELECT
            a.*,
            c.name AS category_name,
            c.code_prefix AS category_prefix,
            c.default_useful_life_years AS category_default_life,
            l.name AS location_name,
            p.asset_code AS parent_asset_code,
            p.name AS parent_asset_name,
            (SELECT COUNT(*) FROM assets ch WHERE ch.parent_asset_id = a.id) AS child_count
        FROM assets a
        INNER JOIN categories c ON c.id = a.category_id
        INNER JOIN locations l ON l.id = a.location_id
        LEFT JOIN assets p ON p.id = a.parent_asset_id
        WHERE a.id = ?
        LIMIT 1
    ');
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    return $row ? enrich_asset_with_valuation($row) : null;
}

/**
 * Fetch all child sub-assets linked to a specific parent asset ID.
 */
function fetch_child_assets(int $parentId): array
{
    ensure_hierarchy_schema();

    $pdo  = get_db();
    $stmt = $pdo->prepare('
        SELECT
            a.*,
            c.name AS category_name,
            c.code_prefix AS category_prefix,
            c.default_useful_life_years AS category_default_life,
            l.name AS location_name,
            p.asset_code AS parent_asset_code,
            p.name AS parent_asset_name
        FROM assets a
        INNER JOIN categories c ON c.id = a.category_id
        INNER JOIN locations l ON l.id = a.location_id
        LEFT JOIN assets p ON p.id = a.parent_asset_id
        WHERE a.parent_asset_id = ?
        ORDER BY a.asset_code ASC, a.id ASC
    ');
    $stmt->execute([$parentId]);
    $rows = $stmt->fetchAll();

    return enrich_assets_with_valuation($rows);
}

/**
 * Collect all descendant IDs of an asset to prevent circular parent-child loops.
 */
function fetch_descendant_asset_ids(int $rootId): array
{
    $pdo         = get_db();
    $rows        = $pdo->query('SELECT id, parent_asset_id FROM assets WHERE parent_asset_id IS NOT NULL')->fetchAll();
    $childrenMap = [];
    foreach ($rows as $r) {
        $pid = (int) $r['parent_asset_id'];
        $childrenMap[$pid][] = (int) $r['id'];
    }

    $descendants = [];
    $queue       = $childrenMap[$rootId] ?? [];
    while (!empty($queue)) {
        $cur = array_shift($queue);
        if (!isset($descendants[$cur])) {
            $descendants[$cur] = true;
            foreach ($childrenMap[$cur] ?? [] as $childId) {
                $queue[] = $childId;
            }
        }
    }

    return array_keys($descendants);
}

/**
 * Check if setting $newParentId as the parent of $assetId would create a self-link or cycle.
 */
function would_create_hierarchy_cycle(int $assetId, ?int $newParentId): bool
{
    if ($newParentId === null || $newParentId <= 0 || $assetId <= 0) {
        return false;
    }
    if ($assetId === $newParentId) {
        return true;
    }
    $descendants = fetch_descendant_asset_ids($assetId);
    return in_array($newParentId, $descendants, true);
}

/**
 * Fetch candidate parent assets for the Add/Edit dropdown (excluding self & descendants).
 */
function fetch_parent_candidates(?int $excludeAssetId = null): array
{
    ensure_hierarchy_schema();

    $excluded = [];
    if ($excludeAssetId !== null && $excludeAssetId > 0) {
        $excluded   = fetch_descendant_asset_ids($excludeAssetId);
        $excluded[] = $excludeAssetId;
    }

    $pdo  = get_db();
    $sql  = '
        SELECT a.id, a.asset_code, a.name, a.location_id, l.name AS location_name, a.parent_asset_id
        FROM assets a
        INNER JOIN locations l ON l.id = a.location_id
    ';
    $params = [];

    if (!empty($excluded)) {
        $placeholders = implode(',', array_fill(0, count($excluded), '?'));
        $sql         .= " WHERE a.id NOT IN ($placeholders)";
        $params       = array_values($excluded);
    }

    $sql .= ' ORDER BY (a.parent_asset_id IS NOT NULL) ASC, a.asset_code ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Suggest the next sequential asset code for a category (e.g., HPM-0005).
 */
function generate_next_asset_code(int $categoryId): array
{
    $pdo  = get_db();
    $stmt = $pdo->prepare('SELECT id, name, code_prefix, default_useful_life_years FROM categories WHERE id = ? LIMIT 1');
    $stmt->execute([$categoryId]);
    $cat = $stmt->fetch();

    if (!$cat) {
        return ['code' => '', 'default_useful_life_years' => 5];
    }

    $prefix = strtoupper(trim((string) $cat['code_prefix']));
    $like   = $prefix . '-%';

    $codeStmt = $pdo->prepare('SELECT asset_code FROM assets WHERE asset_code LIKE ?');
    $codeStmt->execute([$like]);
    $existingCodes = $codeStmt->fetchAll(PDO::FETCH_COLUMN);

    $maxNumber = 0;
    $pattern   = '/^' . preg_quote($prefix, '/') . '-(\d+)$/i';
    foreach ($existingCodes as $code) {
        if (preg_match($pattern, (string) $code, $matches)) {
            $num = (int) $matches[1];
            if ($num > $maxNumber) {
                $maxNumber = $num;
            }
        }
    }

    $nextCode = sprintf('%s-%04d', $prefix, $maxNumber + 1);

    return [
        'code'                      => $nextCode,
        'prefix'                    => $prefix,
        'default_useful_life_years' => (int) $cat['default_useful_life_years'],
    ];
}
