<?php
/**
 * Fixed Packages API (Admin, Manager for write; Admin, Manager, Accountant for read)
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    api_require_role(['admin', 'manager', 'accountant']);
    $rows = db_fetch_all("SELECT id, name, speed_label, monthly_price, description, is_active, created_at FROM packages ORDER BY monthly_price ASC");
    json_response(['ok' => true, 'packages' => $rows]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$actor = api_require_role(['admin', 'manager']);
require_csrf(true);

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = (string)($input['action'] ?? '');

try {
    if ($action === 'create') {
        $name = trim((string)($input['name'] ?? ''));
        $speedLabel = trim((string)($input['speed_label'] ?? ''));
        $price = (float)($input['monthly_price'] ?? 0);
        $description = trim((string)($input['description'] ?? ''));

        if ($name === '' || $speedLabel === '' || $price <= 0) {
            json_response(['ok' => false, 'error' => 'Package name, speed label, and positive monthly price (PKR) are required.'], 422);
        }

        db_begin();
        $id = db_insert(
            "INSERT INTO packages (name, speed_label, monthly_price, description, is_active) VALUES (?, ?, ?, ?, 1)",
            'ssds',
            [$name, $speedLabel, $price, $description ?: null]
        );
        audit_log('package.create', 'packages', $id, null, ['name' => $name, 'speed_label' => $speedLabel, 'monthly_price' => $price], $actor['id']);
        db_commit();

        json_response(['ok' => true, 'id' => $id, 'message' => 'Package created successfully.'], 201);
    }

    if ($action === 'update') {
        $id = (int)($input['id'] ?? 0);
        $name = trim((string)($input['name'] ?? ''));
        $speedLabel = trim((string)($input['speed_label'] ?? ''));
        $price = (float)($input['monthly_price'] ?? 0);
        $description = trim((string)($input['description'] ?? ''));

        if ($id <= 0 || $name === '' || $speedLabel === '' || $price <= 0) {
            json_response(['ok' => false, 'error' => 'Valid package ID, name, speed label, and positive monthly price are required.'], 422);
        }

        $existing = db_fetch_one("SELECT id, name, speed_label, monthly_price, description FROM packages WHERE id = ? LIMIT 1", 'i', [$id]);
        if (!$existing) {
            json_response(['ok' => false, 'error' => 'Package not found.'], 404);
        }

        db_begin();
        db_query(
            "UPDATE packages SET name = ?, speed_label = ?, monthly_price = ?, description = ? WHERE id = ?",
            'ssdsi',
            [$name, $speedLabel, $price, $description ?: null, $id]
        );
        audit_log('package.update', 'packages', $id, $existing, ['name' => $name, 'speed_label' => $speedLabel, 'monthly_price' => $price], $actor['id']);
        db_commit();

        json_response(['ok' => true, 'message' => 'Package updated successfully.']);
    }

    if ($action === 'toggle_status') {
        $id = (int)($input['id'] ?? 0);
        $existing = db_fetch_one("SELECT id, is_active FROM packages WHERE id = ? LIMIT 1", 'i', [$id]);
        if (!$existing) {
            json_response(['ok' => false, 'error' => 'Package not found.'], 404);
        }

        $newStatus = ((int)$existing['is_active'] === 1) ? 0 : 1;
        db_begin();
        db_query("UPDATE packages SET is_active = ? WHERE id = ?", 'ii', [$newStatus, $id]);
        audit_log('package.toggle_status', 'packages', $id, ['is_active' => (int)$existing['is_active']], ['is_active' => $newStatus], $actor['id']);
        db_commit();

        json_response(['ok' => true, 'is_active' => $newStatus, 'message' => $newStatus ? 'Package activated.' : 'Package deactivated.']);
    }

    json_response(['ok' => false, 'error' => 'Unsupported action.'], 400);
} catch (Throwable $e) {
    try { db_rollback(); } catch (Throwable) {}
    error_log('api/packages.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'An internal error occurred.'], 500);
}
