<?php
declare(strict_types=1);

/**
 * Fallback entry point when Apache mod_rewrite is disabled.
 * When mod_rewrite is enabled, .htaccess routes requests transparently into public/.
 */
header('Location: public/index.php');
exit;
