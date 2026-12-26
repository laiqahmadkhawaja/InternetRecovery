<?php
/**
 * Application Entry Router
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = current_user();
if (!$user) {
    redirect('login.php');
}

if ($user['role'] === 'agent') {
    redirect('agent/index.php');
}

redirect('dashboard.php');
