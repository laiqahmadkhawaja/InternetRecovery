<?php
/**
 * Agent-Customer Assignments API (Admin, Manager)
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    api_require_role(['admin', 'manager']);
    $agentId = (int)($_GET['agent_id'] ?? 0);
    $sql = "SELECT aca.id, aca.agent_id, aca.customer_id, aca.assigned_at,
                   u.full_name AS agent_name, c.account_no, c.full_name AS customer_name, c.phone,
                   a.name AS area_name
            FROM agent_customer_assignments aca
            INNER JOIN users u ON u.id = aca.agent_id
            INNER JOIN customers c ON c.id = aca.customer_id
            INNER JOIN areas a ON a.id = c.area_id
            WHERE aca.is_active = 1";
    $types = '';
    $params = [];
    if ($agentId > 0) {
        $sql .= " AND aca.agent_id = ?";
        $types .= 'i';
        $params[] = $agentId;
    }
    $sql .= " ORDER BY aca.id DESC LIMIT 300";
    $rows = db_fetch_all($sql, $types, $params);
    json_response(['ok' => true, 'assignments' => $rows]);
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
    if ($action === 'assign_bulk') {
        $agentId = (int)($input['agent_id'] ?? 0);
        $customerIds = $input['customer_ids'] ?? [];
        if ($agentId <= 0 || !is_array($customerIds) || empty($customerIds)) {
            json_response(['ok' => false, 'error' => 'Select an agent and at least one customer.'], 422);
        }

        $agent = db_fetch_one("SELECT id, full_name FROM users WHERE id = ? AND role = 'agent' AND is_active = 1 LIMIT 1", 'i', [$agentId]);
        if (!$agent) {
            json_response(['ok' => false, 'error' => 'Selected recovery agent is invalid or inactive.'], 422);
        }

        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $customerIds), fn($v) => $v > 0)));
        if (empty($cleanIds)) {
            json_response(['ok' => false, 'error' => 'No valid customer IDs provided.'], 422);
        }

        db_begin();
        $assignedCount = 0;
        foreach ($cleanIds as $cid) {
            $cust = db_fetch_one("SELECT id FROM customers WHERE id = ? AND is_active = 1 LIMIT 1", 'i', [$cid]);
            if (!$cust) {
                continue;
            }
            db_query(
                "UPDATE agent_customer_assignments SET is_active = 0, unassigned_at = NOW()
                 WHERE customer_id = ? AND is_active = 1",
                'i',
                [$cid]
            );
            db_insert(
                "INSERT INTO agent_customer_assignments (agent_id, customer_id, assigned_by, is_active)
                 VALUES (?, ?, ?, 1)",
                'iii',
                [$agentId, $cid, $actor['id']]
            );
            $assignedCount++;
        }

        audit_log('assignment.bulk_assign', 'agent_customer_assignments', $agentId, null, [
            'agent_id' => $agentId,
            'customer_count' => $assignedCount,
        ], $actor['id']);
        db_commit();

        json_response(['ok' => true, 'assigned_count' => $assignedCount, 'message' => "Assigned {$assignedCount} customer(s) to {$agent['full_name']}."]);
    }

    if ($action === 'unassign') {
        $assignmentId = (int)($input['id'] ?? 0);
        if ($assignmentId <= 0) {
            json_response(['ok' => false, 'error' => 'Invalid assignment ID.'], 422);
        }

        $existing = db_fetch_one("SELECT id, agent_id, customer_id FROM agent_customer_assignments WHERE id = ? AND is_active = 1 LIMIT 1", 'i', [$assignmentId]);
        if (!$existing) {
            json_response(['ok' => false, 'error' => 'Active assignment not found.'], 404);
        }

        db_begin();
        db_query("UPDATE agent_customer_assignments SET is_active = 0, unassigned_at = NOW() WHERE id = ?", 'i', [$assignmentId]);
        audit_log('assignment.unassign', 'agent_customer_assignments', $assignmentId, $existing, ['is_active' => 0], $actor['id']);
        db_commit();

        json_response(['ok' => true, 'message' => 'Customer unassigned.']);
    }

    json_response(['ok' => false, 'error' => 'Unsupported action.'], 400);
} catch (Throwable $e) {
    try { db_rollback(); } catch (Throwable) {}
    error_log('api/assignments.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'An internal error occurred.'], 500);
}
