<?php
/**
 * Notifications API (Mark Read)
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

$user = api_require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

require_csrf(true);
$input = json_decode(file_get_contents('php://input') ?: '{}', true);
$id = (int)($input['id'] ?? 0);

if ($id > 0) {
    db_query(
        "UPDATE notifications SET is_read = 1 WHERE id = ? AND (user_id = ? OR role_target = ?)",
        'iis',
        [$id, (int)$user['id'], $user['role']]
    );
} else {
    db_query(
        "UPDATE notifications SET is_read = 1 WHERE user_id = ? OR role_target = ?",
        'is',
        [(int)$user['id'], $user['role']]
    );
}

json_response(['ok' => true]);
