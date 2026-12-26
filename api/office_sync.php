<?php
/**
 * Office PC Sync Endpoint (runs on XAMPP MySQL)
 * Authenticates agent credentials in JSON body and handles two-way sync with Android APK:
 *   - pull: returns areas, packages, customers, assignments, and open invoices
 *   - push: records offline payments & recovery visits with UUID deduplication
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/finance.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    json_response(['ok' => false, 'error' => 'Invalid JSON payload.'], 422);
}

$username = trim((string)($input['username'] ?? ''));
$password = (string)($input['password'] ?? '');
$action = (string)($input['action'] ?? '');

if ($username === '' || $password === '') {
    json_response(['ok' => false, 'error' => 'Username and password are required for Office Sync.'], 401);
}

$user = db_fetch_one(
    "SELECT id, username, full_name, password_hash, role, is_active FROM users WHERE username = ? LIMIT 1",
    's',
    [$username]
);

if (!$user || !password_verify($password, $user['password_hash']) || (int)$user['is_active'] !== 1) {
    json_response(['ok' => false, 'error' => 'Invalid or inactive credentials.'], 401);
}

$actor = [
    'id' => (int)$user['id'],
    'username' => $user['username'],
    'full_name' => $user['full_name'],
    'role' => $user['role'],
];

try {
    if ($action === 'pull') {
        $areas = db_fetch_all("SELECT id, name, code, description, is_active FROM areas");
        $packages = db_fetch_all("SELECT id, name, speed_label, monthly_price, description, is_active FROM packages");
        $customers = db_fetch_all(
            "SELECT c.account_no, c.full_name, c.father_name, c.phone, c.alt_phone, c.cnic, c.address,
                    a.code AS area_code, p.name AS package_name, c.custom_price, c.connection_status,
                    c.billing_day, c.advance_balance, c.notes, c.is_active
             FROM customers c
             INNER JOIN areas a ON a.id = c.area_id
             INNER JOIN packages p ON p.id = c.package_id"
        );
        $assignments = db_fetch_all(
            "SELECT u.username AS agent_username, c.account_no AS customer_account_no, aca.is_active
             FROM agent_customer_assignments aca
             INNER JOIN users u ON u.id = aca.agent_id
             INNER JOIN customers c ON c.id = aca.customer_id
             WHERE aca.is_active = 1"
        );
        $invoices = db_fetch_all(
            "SELECT i.invoice_no, c.account_no AS customer_account_no, i.billing_month, p.name AS package_name,
                    i.amount, i.paid_amount, i.status, i.due_date
             FROM invoices i
             INNER JOIN customers c ON c.id = i.customer_id
             INNER JOIN packages p ON p.id = i.package_id
             WHERE i.status IN ('unpaid','partial')"
        );

        json_response([
            'ok' => true,
            'areas' => $areas,
            'packages' => $packages,
            'customers' => $customers,
            'assignments' => $assignments,
            'invoices' => $invoices,
        ]);
    }

    if ($action === 'push') {
        $payments = is_array($input['payments'] ?? null) ? $input['payments'] : [];
        $visits = is_array($input['visits'] ?? null) ? $input['visits'] : [];

        $pushedPayments = 0;
        $pushedVisits = 0;

        foreach ($payments as $p) {
            $acct = trim((string)($p['customer_account_no'] ?? ''));
            $cust = db_fetch_one("SELECT id FROM customers WHERE account_no = ? LIMIT 1", 's', [$acct]);
            if (!$cust) {
                continue;
            }
            $res = record_payment([
                'customer_id' => (int)$cust['id'],
                'amount' => (float)($p['amount'] ?? 0),
                'payment_method' => (string)($p['payment_method'] ?? 'cash'),
                'client_uuid' => (string)($p['client_uuid'] ?? ''),
                'notes' => (string)($p['notes'] ?? ''),
            ], $actor);
            if (empty($res['duplicate'])) {
                $pushedPayments++;
            }
        }

        foreach ($visits as $v) {
            $uuid = trim((string)($v['client_uuid'] ?? ''));
            $acct = trim((string)($v['customer_account_no'] ?? ''));
            if ($uuid === '' || $acct === '') {
                continue;
            }
            $dup = db_fetch_one("SELECT id FROM recovery_visits WHERE client_uuid = ? LIMIT 1", 's', [$uuid]);
            if ($dup) {
                continue;
            }
            $cust = db_fetch_one("SELECT id FROM customers WHERE account_no = ? LIMIT 1", 's', [$acct]);
            if (!$cust) {
                continue;
            }
            db_insert(
                "INSERT INTO recovery_visits (client_uuid, customer_id, agent_id, visit_status, promised_date, remarks, visited_at, synced_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())",
                'siisss',
                [$uuid, (int)$cust['id'], $actor['id'], (string)$v['visit_status'], ($v['promised_date'] ?? null) ?: null, ($v['remarks'] ?? null) ?: null]
            );
            $pushedVisits++;
        }

        json_response([
            'ok' => true,
            'pushed_payments' => $pushedPayments,
            'pushed_visits' => $pushedVisits,
        ]);
    }

    json_response(['ok' => false, 'error' => 'Unsupported action.'], 400);
} catch (Throwable $e) {
    error_log('api/office_sync.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => $e->getMessage()], 500);
}
