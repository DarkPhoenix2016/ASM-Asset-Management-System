<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    logout_user();
    session_start();
    set_flash('info', t('messages.auth.logged_out'));
}

redirect('login.php');
