<?php
/**
 * Service Areas API (Admin, Manager for write; Admin, Manager, Accountant for read)
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    api_require_role(['admin', 'manager', 'accountant']);
    $rows = db_fetch_all("SELECT id, name, code, description, is_active, created_at FROM areas ORDER BY name ASC");
    json_response(['ok' => true, 'areas' => $rows]);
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
        $code = strtoupper(trim((string)($input['code'] ?? '')));
        $description = trim((string)($input['description'] ?? ''));

        if ($name === '' || $code === '' || !preg_match('/^[A-Z0-9_-]{2,20}$/', $code)) {
            json_response(['ok' => false, 'error' => 'Area name and valid code (2-20 uppercase alphanumeric) are required.'], 422);
        }

        $dup = db_fetch_one("SELECT id FROM areas WHERE code = ? LIMIT 1", 's', [$code]);
        if ($dup) {
            json_response(['ok' => false, 'error' => 'Area code already exists.'], 409);
        }

        db_begin();
        $id = db_insert(
            "INSERT INTO areas (name, code, description, is_active) VALUES (?, ?, ?, 1)",
            'sss',
            [$name, $code, $description ?: null]
        );
        audit_log('area.create', 'areas', $id, null, ['name' => $name, 'code' => $code], $actor['id']);
        db_commit();

        json_response(['ok' => true, 'id' => $id, 'message' => 'Area created successfully.'], 201);
    }

    if ($action === 'update') {
        $id = (int)($input['id'] ?? 0);
        $name = trim((string)($input['name'] ?? ''));
        $code = strtoupper(trim((string)($input['code'] ?? '')));
        $description = trim((string)($input['description'] ?? ''));

        if ($id <= 0 || $name === '' || $code === '' || !preg_match('/^[A-Z0-9_-]{2,20}$/', $code)) {
            json_response(['ok' => false, 'error' => 'Valid area ID, name, and code are required.'], 422);
        }

        $existing = db_fetch_one("SELECT id, name, code, description FROM areas WHERE id = ? LIMIT 1", 'i', [$id]);
        if (!$existing) {
            json_response(['ok' => false, 'error' => 'Area not found.'], 404);
        }

        $dup = db_fetch_one("SELECT id FROM areas WHERE code = ? AND id != ? LIMIT 1", 'si', [$code, $id]);
        if ($dup) {
            json_response(['ok' => false, 'error' => 'Another area already uses this code.'], 409);
        }

        db_begin();
        db_query(
            "UPDATE areas SET name = ?, code = ?, description = ? WHERE id = ?",
            'sssi',
            [$name, $code, $description ?: null, $id]
        );
        audit_log('area.update', 'areas', $id, $existing, ['name' => $name, 'code' => $code, 'description' => $description], $actor['id']);
        db_commit();

        json_response(['ok' => true, 'message' => 'Area updated successfully.']);
    }

    if ($action === 'toggle_status') {
        $id = (int)($input['id'] ?? 0);
        $existing = db_fetch_one("SELECT id, is_active FROM areas WHERE id = ? LIMIT 1", 'i', [$id]);
        if (!$existing) {
            json_response(['ok' => false, 'error' => 'Area not found.'], 404);
        }

        $newStatus = ((int)$existing['is_active'] === 1) ? 0 : 1;
        db_begin();
        db_query("UPDATE areas SET is_active = ? WHERE id = ?", 'ii', [$newStatus, $id]);
        audit_log('area.toggle_status', 'areas', $id, ['is_active' => (int)$existing['is_active']], ['is_active' => $newStatus], $actor['id']);
        db_commit();

        json_response(['ok' => true, 'is_active' => $newStatus, 'message' => $newStatus ? 'Area activated.' : 'Area deactivated.']);
    }

    json_response(['ok' => false, 'error' => 'Unsupported action.'], 400);
} catch (Throwable $e) {
    try { db_rollback(); } catch (Throwable) {}
    error_log('api/areas.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'An internal error occurred.'], 500);
}
