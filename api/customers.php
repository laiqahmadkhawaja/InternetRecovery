<?php
/**
 * Customer Management API
 * GET: admin, manager, accountant
 * POST (create, update, change_status, toggle_active): admin, manager
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    api_require_role(['admin', 'manager', 'accountant']);

    $q = trim((string)($_GET['q'] ?? ''));
    $areaId = (int)($_GET['area_id'] ?? 0);
    $packageId = (int)($_GET['package_id'] ?? 0);
    $status = trim((string)($_GET['status'] ?? ''));

    $sql = "SELECT c.*, a.name AS area_name, p.name AS package_name, p.speed_label, p.monthly_price,
                   COALESCE(c.custom_price, p.monthly_price) AS effective_price,
                   aca.agent_id AS assigned_agent_id,
                   u.full_name AS assigned_agent_name
            FROM customers c
            INNER JOIN areas a ON a.id = c.area_id
            INNER JOIN packages p ON p.id = c.package_id
            LEFT JOIN agent_customer_assignments aca ON aca.customer_id = c.id AND aca.is_active = 1
            LEFT JOIN users u ON u.id = aca.agent_id
            WHERE 1=1";
    $types = '';
    $params = [];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $sql .= " AND (c.full_name LIKE ? OR c.phone LIKE ? OR c.account_no LIKE ? OR c.address LIKE ?)";
        $types .= 'ssss';
        array_push($params, $like, $like, $like, $like);
    }
    if ($areaId > 0) {
        $sql .= " AND c.area_id = ?";
        $types .= 'i';
        $params[] = $areaId;
    }
    if ($packageId > 0) {
        $sql .= " AND c.package_id = ?";
        $types .= 'i';
        $params[] = $packageId;
    }
    if (in_array($status, ['active', 'suspended', 'disconnected'], true)) {
        $sql .= " AND c.connection_status = ?";
        $types .= 's';
        $params[] = $status;
    }

    $sql .= " ORDER BY c.id DESC LIMIT 200";
    $rows = db_fetch_all($sql, $types, $params);
    json_response(['ok' => true, 'customers' => $rows]);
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
        $accountNo = strtoupper(trim((string)($input['account_no'] ?? '')));
        $fullName = trim((string)($input['full_name'] ?? ''));
        $fatherName = trim((string)($input['father_name'] ?? ''));
        $phone = trim((string)($input['phone'] ?? ''));
        $altPhone = trim((string)($input['alt_phone'] ?? ''));
        $cnic = trim((string)($input['cnic'] ?? ''));
        $address = trim((string)($input['address'] ?? ''));
        $areaId = (int)($input['area_id'] ?? 0);
        $packageId = (int)($input['package_id'] ?? 0);
        $customPriceRaw = $input['custom_price'] ?? '';
        $customPrice = ($customPriceRaw !== '' && $customPriceRaw !== null) ? (float)$customPriceRaw : null;
        $billingDay = max(1, min(28, (int)($input['billing_day'] ?? 1)));
        $agentId = (int)($input['agent_id'] ?? 0);
        $notes = trim((string)($input['notes'] ?? ''));

        if ($fullName === '' || $phone === '' || $address === '' || $areaId <= 0 || $packageId <= 0) {
            json_response(['ok' => false, 'error' => 'Full name, phone, address, area, and package are required.'], 422);
        }
        if ($customPrice !== null && $customPrice <= 0) {
            json_response(['ok' => false, 'error' => 'Custom price must be greater than zero.'], 422);
        }

        $area = db_fetch_one("SELECT id FROM areas WHERE id = ? AND is_active = 1 LIMIT 1", 'i', [$areaId]);
        $pkg = db_fetch_one("SELECT id FROM packages WHERE id = ? AND is_active = 1 LIMIT 1", 'i', [$packageId]);
        if (!$area || !$pkg) {
            json_response(['ok' => false, 'error' => 'Selected area or package is invalid or inactive.'], 422);
        }

        db_begin();
        if ($accountNo === '') {
            $nextRow = db_fetch_one("SELECT COALESCE(MAX(id), 0) + 1 AS next_id FROM customers");
            $accountNo = 'CUST-' . str_pad((string)($nextRow['next_id'] ?? 1), 4, '0', STR_PAD_LEFT);
        } else {
            $dup = db_fetch_one("SELECT id FROM customers WHERE account_no = ? LIMIT 1", 's', [$accountNo]);
            if ($dup) {
                db_rollback();
                json_response(['ok' => false, 'error' => 'Account number already exists.'], 409);
            }
        }

        $newId = db_insert(
            "INSERT INTO customers
             (account_no, full_name, father_name, phone, alt_phone, cnic, address, area_id, package_id, custom_price, connection_status, billing_day, notes, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, 1)",
            'sssssssiidis',
            [
                $accountNo,
                $fullName,
                $fatherName ?: null,
                $phone,
                $altPhone ?: null,
                $cnic ?: null,
                $address,
                $areaId,
                $packageId,
                $customPrice,
                $billingDay,
                $notes ?: null,
            ]
        );

        if ($agentId > 0) {
            $ag = db_fetch_one("SELECT id FROM users WHERE id = ? AND role = 'agent' AND is_active = 1 LIMIT 1", 'i', [$agentId]);
            if ($ag) {
                db_insert(
                    "INSERT INTO agent_customer_assignments (agent_id, customer_id, assigned_by, is_active) VALUES (?, ?, ?, 1)",
                    'iii',
                    [$agentId, $newId, $actor['id']]
                );
            }
        }

        audit_log('customer.create', 'customers', $newId, null, [
            'account_no' => $accountNo,
            'full_name' => $fullName,
            'area_id' => $areaId,
            'package_id' => $packageId,
        ], $actor['id']);
        db_commit();

        json_response(['ok' => true, 'id' => $newId, 'account_no' => $accountNo, 'message' => 'Customer created successfully.'], 201);
    }

    if ($action === 'update') {
        $id = (int)($input['id'] ?? 0);
        $fullName = trim((string)($input['full_name'] ?? ''));
        $fatherName = trim((string)($input['father_name'] ?? ''));
        $phone = trim((string)($input['phone'] ?? ''));
        $altPhone = trim((string)($input['alt_phone'] ?? ''));
        $cnic = trim((string)($input['cnic'] ?? ''));
        $address = trim((string)($input['address'] ?? ''));
        $areaId = (int)($input['area_id'] ?? 0);
        $packageId = (int)($input['package_id'] ?? 0);
        $customPriceRaw = $input['custom_price'] ?? '';
        $customPrice = ($customPriceRaw !== '' && $customPriceRaw !== null) ? (float)$customPriceRaw : null;
        $billingDay = max(1, min(28, (int)($input['billing_day'] ?? 1)));
        $agentId = (int)($input['agent_id'] ?? 0);
        $notes = trim((string)($input['notes'] ?? ''));

        if ($id <= 0 || $fullName === '' || $phone === '' || $address === '' || $areaId <= 0 || $packageId <= 0) {
            json_response(['ok' => false, 'error' => 'Valid customer ID, name, phone, address, area, and package are required.'], 422);
        }
        if ($customPrice !== null && $customPrice <= 0) {
            json_response(['ok' => false, 'error' => 'Custom price must be greater than zero.'], 422);
        }

        $existing = db_fetch_one("SELECT id, full_name, phone, address, area_id, package_id, custom_price FROM customers WHERE id = ? LIMIT 1", 'i', [$id]);
        if (!$existing) {
            json_response(['ok' => false, 'error' => 'Customer not found.'], 404);
        }

        db_begin();
        db_query(
            "UPDATE customers
             SET full_name = ?, father_name = ?, phone = ?, alt_phone = ?, cnic = ?, address = ?,
                 area_id = ?, package_id = ?, custom_price = ?, billing_day = ?, notes = ?
             WHERE id = ?",
            'ssssssiidisi',
            [
                $fullName,
                $fatherName ?: null,
                $phone,
                $altPhone ?: null,
                $cnic ?: null,
                $address,
                $areaId,
                $packageId,
                $customPrice,
                $billingDay,
                $notes ?: null,
                $id,
            ]
        );
        if (array_key_exists('agent_id', $input)) {
            db_query(
                "UPDATE agent_customer_assignments SET is_active = 0, unassigned_at = NOW() WHERE customer_id = ? AND is_active = 1",
                'i',
                [$id]
            );
            if ($agentId > 0) {
                $ag = db_fetch_one("SELECT id FROM users WHERE id = ? AND role = 'agent' AND is_active = 1 LIMIT 1", 'i', [$agentId]);
                if ($ag) {
                    db_insert(
                        "INSERT INTO agent_customer_assignments (agent_id, customer_id, assigned_by, is_active) VALUES (?, ?, ?, 1)",
                        'iii',
                        [$agentId, $id, $actor['id']]
                    );
                }
            }
        }

        audit_log('customer.update', 'customers', $id, $existing, [
            'full_name' => $fullName,
            'phone' => $phone,
            'area_id' => $areaId,
            'package_id' => $packageId,
            'custom_price' => $customPrice,
        ], $actor['id']);
        db_commit();

        json_response(['ok' => true, 'message' => 'Customer updated successfully.']);
    }

    if ($action === 'change_status') {
        $id = (int)($input['id'] ?? 0);
        $newStatus = (string)($input['connection_status'] ?? '');
        $reason = trim((string)($input['reason'] ?? ''));

        if ($id <= 0 || !in_array($newStatus, ['active', 'suspended', 'disconnected'], true)) {
            json_response(['ok' => false, 'error' => 'Valid customer ID and connection status are required.'], 422);
        }
        if ($reason === '') {
            json_response(['ok' => false, 'error' => 'A reason is required when changing connection status.'], 422);
        }

        db_begin();
        $existing = db_fetch_one("SELECT id, connection_status FROM customers WHERE id = ? FOR UPDATE", 'i', [$id]);
        if (!$existing) {
            db_rollback();
            json_response(['ok' => false, 'error' => 'Customer not found.'], 404);
        }

        $prevStatus = $existing['connection_status'];
        if ($prevStatus === $newStatus) {
            db_rollback();
            json_response(['ok' => true, 'message' => 'Connection status is already ' . $newStatus . '.']);
        }

        db_query("UPDATE customers SET connection_status = ? WHERE id = ?", 'si', [$newStatus, $id]);
        db_insert(
            "INSERT INTO connection_logs (customer_id, previous_status, new_status, reason, changed_by) VALUES (?, ?, ?, ?, ?)",
            'isssi',
            [$id, $prevStatus, $newStatus, $reason, $actor['id']]
        );
        audit_log('customer.connection_status', 'customers', $id, ['connection_status' => $prevStatus], ['connection_status' => $newStatus, 'reason' => $reason], $actor['id']);
        db_commit();

        json_response(['ok' => true, 'connection_status' => $newStatus, 'message' => 'Connection status updated to ' . ucfirst($newStatus) . '.']);
    }

    json_response(['ok' => false, 'error' => 'Unsupported action.'], 400);
} catch (Throwable $e) {
    try { db_rollback(); } catch (Throwable) {}
    error_log('api/customers.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'An internal error occurred.'], 500);
}
