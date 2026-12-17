<?php
declare(strict_types=1);
$settings = get_settings();
$user     = current_user();
?>
        </main>

<?php if ($user): ?>
        <footer class="app-footer no-print">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <img src="assets/img/danuji-logo.svg" alt="<?= e($settings['shop_name']) ?>" width="20" height="20">
                    <div>
                        <strong class="text-dark"><?= e($settings['shop_name']) ?></strong> &middot; <?= te('common.app_footer_tagline') ?>
                        <?php if (!empty($settings['policy_number'])): ?>
                            &middot; <?= te('common.fields.policy_number') ?>: <span class="fw-semibold text-dark font-monospace"><?= e($settings['policy_number']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <?= te('common.fields.default_valuation_basis') ?>:
                    <span class="badge bg-light text-dark border rounded-pill px-3">
                        <?= e(valuation_type_label((string) ($settings['default_valuation_type'] ?? 'depreciated'))) ?>
                    </span>
                </div>
            </div>
        </footer>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>
</html>
