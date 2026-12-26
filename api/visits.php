<?php
/**
 * Recovery Visits API (Agent, Manager, Admin)
 * Supports UUID deduplication for offline sync.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $user = api_require_role(['admin', 'manager', 'agent']);
    $customerId = (int)($_GET['customer_id'] ?? 0);

    $sql = "SELECT rv.*, c.full_name AS customer_name, c.account_no, u.full_name AS agent_name
            FROM recovery_visits rv
            INNER JOIN customers c ON c.id = rv.customer_id
            INNER JOIN users u ON u.id = rv.agent_id
            WHERE 1=1";
    $types = '';
    $params = [];

    if ($user['role'] === 'agent') {
        $sql .= " AND rv.agent_id = ?";
        $types .= 'i';
        $params[] = (int)$user['id'];
    }
    if ($customerId > 0) {
        $sql .= " AND rv.customer_id = ?";
        $types .= 'i';
        $params[] = $customerId;
    }
    $sql .= " ORDER BY rv.visited_at DESC LIMIT 100";
    $rows = db_fetch_all($sql, $types, $params);
    json_response(['ok' => true, 'visits' => $rows]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$actor = api_require_role(['agent', 'manager', 'admin']);
require_csrf(true);

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = $_POST;
}

$customerId = (int)($input['customer_id'] ?? 0);
$visitStatus = (string)($input['visit_status'] ?? '');
$promisedDate = trim((string)($input['promised_date'] ?? ''));
$remarks = trim((string)($input['remarks'] ?? ''));
$clientUuid = trim((string)($input['client_uuid'] ?? ''));

$allowedStatuses = ['promised', 'not_home', 'refused', 'paid', 'disconnected_confirmed'];
if ($customerId <= 0 || !in_array($visitStatus, $allowedStatuses, true)) {
    json_response(['ok' => false, 'error' => 'Valid customer and visit status are required.'], 422);
}
if ($promisedDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $promisedDate)) {
    json_response(['ok' => false, 'error' => 'Invalid promised date format.'], 422);
}
if ($clientUuid !== '' && !preg_match('/^[0-9a-fA-F-]{36}$/', $clientUuid)) {
    json_response(['ok' => false, 'error' => 'Invalid client UUID.'], 422);
}
if ($clientUuid === '') {
    $clientUuid = sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        random_int(0, 0xffff), random_int(0, 0xffff),
        random_int(0, 0xffff),
        random_int(0, 0x0fff) | 0x4000,
        random_int(0, 0x3fff) | 0x8000,
        random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
    );
}

try {
    $dup = db_fetch_one("SELECT id FROM recovery_visits WHERE client_uuid = ? LIMIT 1", 's', [$clientUuid]);
    if ($dup) {
        json_response(['ok' => true, 'duplicate' => true, 'visit_id' => (int)$dup['id'], 'message' => 'Visit already recorded.']);
    }

    $cust = db_fetch_one("SELECT id FROM customers WHERE id = ? LIMIT 1", 'i', [$customerId]);
    if (!$cust) {
        json_response(['ok' => false, 'error' => 'Customer not found.'], 404);
    }

    $visitId = db_insert(
        "INSERT INTO recovery_visits (client_uuid, customer_id, agent_id, visit_status, promised_date, remarks, visited_at, synced_at)
         VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())",
        'siisss',
        [$clientUuid, $customerId, (int)$actor['id'], $visitStatus, $promisedDate ?: null, $remarks ?: null]
    );

    audit_log('visit.create', 'recovery_visits', $visitId, null, [
        'customer_id' => $customerId,
        'visit_status' => $visitStatus,
    ], (int)$actor['id']);

    json_response(['ok' => true, 'duplicate' => false, 'visit_id' => $visitId, 'message' => 'Recovery visit logged.'], 201);
} catch (Throwable $e) {
    error_log('api/visits.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Failed to log recovery visit.'], 500);
}
