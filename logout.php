<?php
/**
 * Logout Handler (POST + CSRF)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

require_csrf(false);
logout_user();
set_flash('info', 'You have been signed out.');
redirect('login.php');
