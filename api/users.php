<?php
/**
 * Users & Roles API Endpoint (Admin Only)
 * Supports GET (list) and POST (create, update, toggle_status)
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

$admin = api_require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $users = db_fetch_all(
        "SELECT id, username, full_name, phone, email, role, customer_scope, is_active, last_login_at, created_at
         FROM users ORDER BY id ASC"
    );
    json_response(['ok' => true, 'users' => $users]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

require_csrf(true);

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = (string)($input['action'] ?? '');
$allowedRoles = ['admin', 'manager', 'accountant', 'agent'];

try {
    if ($action === 'create') {
        $username = trim((string)($input['username'] ?? ''));
        $fullName = trim((string)($input['full_name'] ?? ''));
        $phone = trim((string)($input['phone'] ?? ''));
        $email = trim((string)($input['email'] ?? ''));
        $role = (string)($input['role'] ?? 'agent');
        $customerScope = in_array((string)($input['customer_scope'] ?? 'assigned'), ['assigned', 'all'], true)
            ? (string)$input['customer_scope']
            : 'assigned';
        $password = (string)($input['password'] ?? '');

        if ($username === '' || !preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
            json_response(['ok' => false, 'error' => 'Username must be 3-50 alphanumeric characters (._- allowed).'], 422);
        }
        if ($fullName === '') {
            json_response(['ok' => false, 'error' => 'Full name is required.'], 422);
        }
        if (!in_array($role, $allowedRoles, true)) {
            json_response(['ok' => false, 'error' => 'Invalid role selected.'], 422);
        }
        if (strlen($password) < 8) {
            json_response(['ok' => false, 'error' => 'Password must be at least 8 characters.'], 422);
        }

        $exists = db_fetch_one("SELECT id FROM users WHERE username = ? LIMIT 1", 's', [$username]);
        if ($exists) {
            json_response(['ok' => false, 'error' => 'Username already exists.'], 409);
        }

        db_begin();
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $newId = db_insert(
            "INSERT INTO users (username, full_name, phone, email, password_hash, role, customer_scope, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)",
            'sssssss',
            [$username, $fullName, $phone ?: null, $email ?: null, $hash, $role, $customerScope]
        );

        // If creating an agent, also provision their agent_float cash account
        if ($role === 'agent') {
            $floatName = $fullName . ' Float';
            db_insert(
                "INSERT INTO cash_accounts (name, account_type, owner_user_id, current_balance, is_active)
                 VALUES (?, 'agent_float', ?, 0.00, 1)",
                'si',
                [$floatName, $newId]
            );
        }

        audit_log('user.create', 'users', $newId, null, [
            'username' => $username,
            'full_name' => $fullName,
            'role' => $role,
        ], $admin['id']);
        db_commit();

        json_response(['ok' => true, 'id' => $newId, 'message' => 'User created successfully.'], 201);
    }

    if ($action === 'update') {
        $id = (int)($input['id'] ?? 0);
        $fullName = trim((string)($input['full_name'] ?? ''));
        $phone = trim((string)($input['phone'] ?? ''));
        $email = trim((string)($input['email'] ?? ''));
        $role = (string)($input['role'] ?? '');
        $customerScope = in_array((string)($input['customer_scope'] ?? 'assigned'), ['assigned', 'all'], true)
            ? (string)$input['customer_scope']
            : 'assigned';
        $password = (string)($input['password'] ?? '');

        if ($id <= 0 || $fullName === '' || !in_array($role, $allowedRoles, true)) {
            json_response(['ok' => false, 'error' => 'Valid user ID, full name, and role are required.'], 422);
        }

        $existing = db_fetch_one("SELECT id, username, full_name, phone, email, role FROM users WHERE id = ? LIMIT 1", 'i', [$id]);
        if (!$existing) {
            json_response(['ok' => false, 'error' => 'User not found.'], 404);
        }

        if ($id === (int)$admin['id'] && $role !== 'admin') {
            json_response(['ok' => false, 'error' => 'You cannot demote your own admin role.'], 422);
        }

        if ($password !== '' && strlen($password) < 8) {
            json_response(['ok' => false, 'error' => 'New password must be at least 8 characters.'], 422);
        }

        db_begin();
        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            db_query(
                "UPDATE users SET full_name = ?, phone = ?, email = ?, role = ?, customer_scope = ?, password_hash = ? WHERE id = ?",
                'ssssssi',
                [$fullName, $phone ?: null, $email ?: null, $role, $customerScope, $hash, $id]
            );
        } else {
            db_query(
                "UPDATE users SET full_name = ?, phone = ?, email = ?, role = ?, customer_scope = ? WHERE id = ?",
                'sssssi',
                [$fullName, $phone ?: null, $email ?: null, $role, $customerScope, $id]
            );
        }

        if ($role === 'agent') {
            $hasFloat = db_fetch_one("SELECT id FROM cash_accounts WHERE owner_user_id = ? AND account_type = 'agent_float' LIMIT 1", 'i', [$id]);
            if (!$hasFloat) {
                $floatName = $fullName . ' Float';
                db_insert(
                    "INSERT INTO cash_accounts (name, account_type, owner_user_id, current_balance, is_active)
                     VALUES (?, 'agent_float', ?, 0.00, 1)",
                    'si',
                    [$floatName, $id]
                );
            }
        }

        audit_log('user.update', 'users', $id, $existing, [
            'full_name' => $fullName,
            'phone' => $phone,
            'email' => $email,
            'role' => $role,
            'password_changed' => $password !== '',
        ], $admin['id']);
        db_commit();

        json_response(['ok' => true, 'message' => 'User updated successfully.']);
    }

    if ($action === 'toggle_status') {
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            json_response(['ok' => false, 'error' => 'Invalid user ID.'], 422);
        }
        if ($id === (int)$admin['id']) {
            json_response(['ok' => false, 'error' => 'You cannot deactivate your own account.'], 422);
        }

        $existing = db_fetch_one("SELECT id, is_active FROM users WHERE id = ? LIMIT 1", 'i', [$id]);
        if (!$existing) {
            json_response(['ok' => false, 'error' => 'User not found.'], 404);
        }

        $newStatus = ((int)$existing['is_active'] === 1) ? 0 : 1;
        db_begin();
        db_query("UPDATE users SET is_active = ? WHERE id = ?", 'ii', [$newStatus, $id]);
        audit_log('user.toggle_status', 'users', $id, ['is_active' => (int)$existing['is_active']], ['is_active' => $newStatus], $admin['id']);
        db_commit();

        json_response(['ok' => true, 'is_active' => $newStatus, 'message' => $newStatus ? 'User activated.' : 'User deactivated.']);
    }

    json_response(['ok' => false, 'error' => 'Unsupported action.'], 400);
} catch (Throwable $e) {
    try { db_rollback(); } catch (Throwable) {}
    error_log('api/users.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'An internal error occurred.'], 500);
}
