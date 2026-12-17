<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$user = require_login();
$pdo  = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'save_category') {
            $id     = (int) ($_POST['id'] ?? 0);
            $name   = trim((string) ($_POST['name'] ?? ''));
            $prefix = strtoupper(trim((string) ($_POST['code_prefix'] ?? '')));
            $life   = (int) ($_POST['default_useful_life_years'] ?? 5);
            $desc   = trim((string) ($_POST['description'] ?? ''));

            if ($name === '' || $prefix === '') {
                set_flash('danger', t('pages.categories.err_cat_required'));
            } elseif (!preg_match('/^[A-Z0-9]{2,12}$/', $prefix)) {
                set_flash('danger', t('pages.categories.err_prefix_format'));
            } elseif ($life < 1 || $life > 100) {
                set_flash('danger', t('pages.categories.err_life_range'));
            } else {
                $dup = $pdo->prepare('SELECT id FROM categories WHERE code_prefix = ? AND id != ? LIMIT 1');
                $dup->execute([$prefix, $id]);
                if ($dup->fetch()) {
                    set_flash('danger', t('pages.categories.err_prefix_dup', ['prefix' => $prefix]));
                } elseif ($id > 0) {
                    $stmt = $pdo->prepare('UPDATE categories SET name = ?, code_prefix = ?, default_useful_life_years = ?, description = ? WHERE id = ?');
                    $stmt->execute([$name, $prefix, $life, $desc !== '' ? $desc : null, $id]);
                    set_flash('success', t('pages.categories.cat_updated', ['name' => $name]));
                } else {
                    $stmt = $pdo->prepare('INSERT INTO categories (name, code_prefix, default_useful_life_years, description) VALUES (?, ?, ?, ?)');
                    $stmt->execute([$name, $prefix, $life, $desc !== '' ? $desc : null]);
                    set_flash('success', t('pages.categories.cat_added', ['name' => $name]));
                }
            }
        } elseif ($action === 'delete_category') {
            if (!is_admin()) {
                set_flash('danger', t('pages.categories.err_cat_delete_admin'));
            } else {
                $id  = (int) ($_POST['id'] ?? 0);
                $cnt = $pdo->prepare('SELECT COUNT(*) FROM assets WHERE category_id = ?');
                $cnt->execute([$id]);
                if ((int) $cnt->fetchColumn() > 0) {
                    set_flash('warning', t('pages.categories.err_cat_in_use'));
                } else {
                    $del = $pdo->prepare('DELETE FROM categories WHERE id = ?');
                    $del->execute([$id]);
                    set_flash('success', t('pages.categories.cat_deleted'));
                }
            }
        } elseif ($action === 'save_location') {
            $id    = (int) ($_POST['id'] ?? 0);
            $name  = trim((string) ($_POST['name'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            if ($name === '') {
                set_flash('danger', t('pages.categories.err_loc_required'));
            } else {
                $dup = $pdo->prepare('SELECT id FROM locations WHERE name = ? AND id != ? LIMIT 1');
                $dup->execute([$name, $id]);
                if ($dup->fetch()) {
                    set_flash('danger', t('pages.categories.err_loc_dup', ['name' => $name]));
                } elseif ($id > 0) {
                    $stmt = $pdo->prepare('UPDATE locations SET name = ?, notes = ? WHERE id = ?');
                    $stmt->execute([$name, $notes !== '' ? $notes : null, $id]);
                    set_flash('success', t('pages.categories.loc_updated', ['name' => $name]));
                } else {
                    $stmt = $pdo->prepare('INSERT INTO locations (name, notes) VALUES (?, ?)');
                    $stmt->execute([$name, $notes !== '' ? $notes : null]);
                    set_flash('success', t('pages.categories.loc_added', ['name' => $name]));
                }
            }
        } elseif ($action === 'delete_location') {
            if (!is_admin()) {
                set_flash('danger', t('pages.categories.err_loc_delete_admin'));
            } else {
                $id  = (int) ($_POST['id'] ?? 0);
                $cnt = $pdo->prepare('SELECT COUNT(*) FROM assets WHERE location_id = ?');
                $cnt->execute([$id]);
                if ((int) $cnt->fetchColumn() > 0) {
                    set_flash('warning', t('pages.categories.err_loc_in_use'));
                } else {
                    $del = $pdo->prepare('DELETE FROM locations WHERE id = ?');
                    $del->execute([$id]);
                    set_flash('success', t('pages.categories.loc_deleted'));
                }
            }
        }
    } catch (Throwable $e) {
        set_flash('danger', t('pages.categories.op_failed', ['error' => $e->getMessage()]));
    }

    redirect('categories.php');
}

$categories = fetch_categories();
$locations  = fetch_locations();

$pageTitle = t('pages.categories.title');
$activeNav = 'categories';
require_once APP_ROOT . '/includes/header.php';
?>

<div class="mb-4">
    <h1 class="h4 fw-bold mb-1"><?= te('pages.categories.heading') ?></h1>
    <p class="text-muted small mb-0"><?= te('pages.categories.subheading') ?></p>
</div>

<div class="row g-4">
    <!-- Categories Column -->
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-tags-fill me-2 text-primary"></i><?= te('pages.categories.categories_card') ?></h2>
                <button type="button" class="btn btn-primary btn-sm px-3" data-bs-toggle="modal" data-bs-target="#categoryModal" onclick="openCategoryModal()">
                    <i class="bi bi-plus-lg me-1"></i><?= te('pages.categories.add_category') ?>
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-asset">
                    <thead>
                        <tr>
                            <th><?= te('common.fields.category') ?></th>
                            <th class="text-center"><?= te('pages.categories.col_prefix') ?></th>
                            <th class="text-center"><?= te('pages.categories.col_life') ?></th>
                            <th class="text-center"><?= te('pages.categories.col_assets') ?></th>
                            <th class="text-end"><?= te('common.fields.actions_short') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($cat['name']) ?></div>
                                    <?php if (!empty($cat['description'])): ?>
                                        <div class="small text-muted"><?= e($cat['description']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-light text-dark border asset-code-badge px-2 py-1"><?= e($cat['code_prefix']) ?></span>
                                </td>
                                <td class="text-center text-nowrap num-tabular"><?= te('common.years_short') ?> <?= (int) $cat['default_useful_life_years'] ?></td>
                                <td class="text-center">
                                    <a href="assets.php?category_id=<?= (int) $cat['id'] ?>" class="badge bg-primary-subtle text-primary text-decoration-none rounded-pill px-2">
                                        <?= (int) $cat['asset_count'] ?>
                                    </a>
                                </td>
                                <td class="text-end text-nowrap">
                                    <button
                                        type="button"
                                        class="btn btn-light border text-primary btn-sm"
                                        data-bs-toggle="modal"
                                        data-bs-target="#categoryModal"
                                        title="<?= te('common.edit') ?>"
                                        onclick='openCategoryModal(<?= json_encode($cat, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                    >
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <?php if (is_admin()): ?>
                                        <form method="post" class="d-inline" onsubmit="return confirm(<?= e(json_encode(t('pages.categories.delete_cat_confirm', ['name' => $cat['name']]))) ?>);">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_category">
                                            <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                            <button type="submit" class="btn btn-light border text-danger btn-sm" <?= (int) $cat['asset_count'] > 0 ? 'disabled title="' . te('pages.categories.cannot_delete_assigned') . '"' : 'title="' . te('common.delete') . '"' ?>>
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Locations Column -->
    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-geo-alt-fill me-2 text-success"></i><?= te('pages.categories.locations_card') ?></h2>
                <button type="button" class="btn btn-success btn-sm px-3" data-bs-toggle="modal" data-bs-target="#locationModal" onclick="openLocationModal()">
                    <i class="bi bi-plus-lg me-1"></i><?= te('pages.categories.add_location') ?>
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-asset">
                    <thead>
                        <tr>
                            <th><?= te('common.fields.location') ?></th>
                            <th class="text-center"><?= te('pages.categories.col_assets') ?></th>
                            <th class="text-end"><?= te('common.fields.actions_short') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($locations as $loc): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold text-dark"><?= e($loc['name']) ?></div>
                                    <?php if (!empty($loc['notes'])): ?>
                                        <div class="small text-muted"><?= e($loc['notes']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <a href="assets.php?location_id=<?= (int) $loc['id'] ?>" class="badge bg-success-subtle text-success text-decoration-none rounded-pill px-2">
                                        <?= (int) $loc['asset_count'] ?>
                                    </a>
                                </td>
                                <td class="text-end text-nowrap">
                                    <button
                                        type="button"
                                        class="btn btn-light border text-primary btn-sm"
                                        data-bs-toggle="modal"
                                        data-bs-target="#locationModal"
                                        title="<?= te('common.edit') ?>"
                                        onclick='openLocationModal(<?= json_encode($loc, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                    >
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <?php if (is_admin()): ?>
                                        <form method="post" class="d-inline" onsubmit="return confirm(<?= e(json_encode(t('pages.categories.delete_loc_confirm', ['name' => $loc['name']]))) ?>);">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_location">
                                            <input type="hidden" name="id" value="<?= (int) $loc['id'] ?>">
                                            <button type="submit" class="btn btn-light border text-danger btn-sm" <?= (int) $loc['asset_count'] > 0 ? 'disabled title="' . te('pages.categories.cannot_delete_assigned') . '"' : 'title="' . te('common.delete') . '"' ?>>
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Category Add/Edit Modal -->
<div class="modal fade" id="categoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content rounded-4 border-0 shadow-lg">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_category">
            <input type="hidden" name="id" id="cat_id" value="0">
            <div class="modal-header border-bottom">
                <h3 class="modal-title h5 fw-bold" id="catModalTitle"><?= te('pages.categories.modal_cat_add') ?></h3>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= te('common.close') ?>"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="cat_name" class="form-label small fw-semibold"><?= te('pages.categories.cat_name') ?> <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="cat_name" name="name" required maxlength="120">
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label for="cat_prefix" class="form-label small fw-semibold"><?= te('pages.categories.cat_prefix') ?> <span class="text-danger">*</span></label>
                        <input type="text" class="form-control font-monospace text-uppercase" id="cat_prefix" name="code_prefix" required maxlength="12" placeholder="<?= te('pages.categories.cat_prefix_placeholder') ?>">
                    </div>
                    <div class="col-6">
                        <label for="cat_life" class="form-label small fw-semibold"><?= te('pages.categories.cat_life') ?> <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="cat_life" name="default_useful_life_years" min="1" max="100" value="5" required>
                    </div>
                </div>
                <div class="mb-0">
                    <label for="cat_desc" class="form-label small fw-semibold"><?= te('common.fields.description') ?></label>
                    <textarea class="form-control" id="cat_desc" name="description" rows="2" placeholder="<?= te('pages.categories.cat_desc_placeholder') ?>"></textarea>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= te('common.cancel') ?></button>
                <button type="submit" class="btn btn-primary px-4"><?= te('pages.categories.save_category') ?></button>
            </div>
        </form>
    </div>
</div>

<!-- Location Add/Edit Modal -->
<div class="modal fade" id="locationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content rounded-4 border-0 shadow-lg">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_location">
            <input type="hidden" name="id" id="loc_id" value="0">
            <div class="modal-header border-bottom">
                <h3 class="modal-title h5 fw-bold" id="locModalTitle"><?= te('pages.categories.modal_loc_add') ?></h3>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= te('common.close') ?>"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="loc_name" class="form-label small fw-semibold"><?= te('pages.categories.loc_name') ?> <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="loc_name" name="name" required maxlength="120" placeholder="<?= te('pages.categories.loc_name_placeholder') ?>">
                </div>
                <div class="mb-0">
                    <label for="loc_notes" class="form-label small fw-semibold"><?= te('common.fields.notes') ?></label>
                    <textarea class="form-control" id="loc_notes" name="notes" rows="2" placeholder="<?= te('pages.categories.loc_notes_placeholder') ?>"></textarea>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= te('common.cancel') ?></button>
                <button type="submit" class="btn btn-success px-4"><?= te('pages.categories.save_location') ?></button>
            </div>
        </form>
    </div>
</div>

<script>
const i18nCategories = {
    catAdd:  <?= json_encode(t('pages.categories.modal_cat_add')) ?>,
    catEdit: <?= json_encode(t('pages.categories.modal_cat_edit')) ?>,
    locAdd:  <?= json_encode(t('pages.categories.modal_loc_add')) ?>,
    locEdit: <?= json_encode(t('pages.categories.modal_loc_edit')) ?>
};

function openCategoryModal(cat) {
    document.getElementById('catModalTitle').textContent = cat ? i18nCategories.catEdit : i18nCategories.catAdd;
    document.getElementById('cat_id').value     = cat ? cat.id : 0;
    document.getElementById('cat_name').value   = cat ? cat.name : '';
    document.getElementById('cat_prefix').value = cat ? cat.code_prefix : '';
    document.getElementById('cat_life').value   = cat ? cat.default_useful_life_years : 5;
    document.getElementById('cat_desc').value   = cat ? (cat.description || '') : '';
}

function openLocationModal(loc) {
    document.getElementById('locModalTitle').textContent = loc ? i18nCategories.locEdit : i18nCategories.locAdd;
    document.getElementById('loc_id').value    = loc ? loc.id : 0;
    document.getElementById('loc_name').value  = loc ? loc.name : '';
    document.getElementById('loc_notes').value = loc ? (loc.notes || '') : '';
}
</script>

<?php require_once APP_ROOT . '/includes/footer.php'; ?>
