<?php
/**
 * APK Local Sync Bridge (runs inside Android APK / local PHP)
 * Pushes unsynced local payments & visits to Office PC XAMPP over local Wi-Fi,
 * and pulls updated customers, assignments, packages, areas, and open invoices.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/finance.php';

$actor = api_require_role(['agent', 'manager', 'admin']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}
require_csrf(true);

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
$officeUrl = rtrim(trim((string)($input['office_url'] ?? '')), '/');
$username = trim((string)($input['username'] ?? $actor['username']));
$password = (string)($input['password'] ?? '');

if ($officeUrl === '' || !preg_match('#^https?://#i', $officeUrl) || $password === '') {
    json_response(['ok' => false, 'error' => 'Office PC URL and password are required.'], 422);
}

function post_office_json(string $url, array $payload): array
{
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'content' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'timeout' => 8,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        throw new RuntimeException('Cannot reach Office PC at ' . $url . '. Check Wi-Fi and IP.');
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['ok'])) {
        throw new RuntimeException($data['error'] ?? 'Office PC returned an error.');
    }
    return $data;
}

try {
    $endpoint = $officeUrl . '/api/office_sync.php';

    // 1. Push unsynced local payments & visits to Office PC
    $unsyncedPayments = db_fetch_all(
        "SELECT p.id, p.client_uuid, p.amount, p.payment_method, p.notes, c.account_no AS customer_account_no
         FROM payments p
         INNER JOIN customers c ON c.id = p.customer_id
         WHERE p.status = 'posted' AND p.synced_at IS NULL AND p.client_uuid IS NOT NULL"
    );
    $unsyncedVisits = db_fetch_all(
        "SELECT rv.id, rv.client_uuid, rv.visit_status, rv.promised_date, rv.remarks, c.account_no AS customer_account_no
         FROM recovery_visits rv
         INNER JOIN customers c ON c.id = rv.customer_id
         WHERE rv.synced_at IS NULL AND rv.client_uuid IS NOT NULL"
    );

    $pushedPay = 0;
    $pushedVis = 0;
    if (!empty($unsyncedPayments) || !empty($unsyncedVisits)) {
        $pushRes = post_office_json($endpoint, [
            'username' => $username,
            'password' => $password,
            'action' => 'push',
            'payments' => $unsyncedPayments,
            'visits' => $unsyncedVisits,
        ]);
        $pushedPay = (int)($pushRes['pushed_payments'] ?? 0);
        $pushedVis = (int)($pushRes['pushed_visits'] ?? 0);

        foreach ($unsyncedPayments as $up) {
            db_query("UPDATE payments SET synced_at = NOW() WHERE id = ?", 'i', [(int)$up['id']]);
        }
        foreach ($unsyncedVisits as $uv) {
            db_query("UPDATE recovery_visits SET synced_at = NOW() WHERE id = ?", 'i', [(int)$uv['id']]);
        }
    }

    // 2. Pull latest customers, areas, packages, assignments, and open invoices from Office PC
    $pullRes = post_office_json($endpoint, [
        'username' => $username,
        'password' => $password,
        'action' => 'pull',
    ]);

    db_begin();

    $areaMap = [];
    foreach ($pullRes['areas'] ?? [] as $a) {
        $ex = db_fetch_one("SELECT id FROM areas WHERE code = ? LIMIT 1", 's', [$a['code']]);
        if ($ex) {
            $aid = (int)$ex['id'];
            db_query("UPDATE areas SET name = ?, description = ?, is_active = ? WHERE id = ?", 'ssii', [$a['name'], $a['description'], (int)$a['is_active'], $aid]);
        } else {
            $aid = db_insert("INSERT INTO areas (name, code, description, is_active) VALUES (?, ?, ?, ?)", 'sssi', [$a['name'], $a['code'], $a['description'], (int)$a['is_active']]);
        }
        $areaMap[$a['code']] = $aid;
    }

    $pkgMap = [];
    foreach ($pullRes['packages'] ?? [] as $p) {
        $ex = db_fetch_one("SELECT id FROM packages WHERE name = ? LIMIT 1", 's', [$p['name']]);
        if ($ex) {
            $pid = (int)$ex['id'];
            db_query("UPDATE packages SET speed_label = ?, monthly_price = ?, description = ?, is_active = ? WHERE id = ?", 'sdsii', [$p['speed_label'], (float)$p['monthly_price'], $p['description'], (int)$p['is_active'], $pid]);
        } else {
            $pid = db_insert("INSERT INTO packages (name, speed_label, monthly_price, description, is_active) VALUES (?, ?, ?, ?, ?)", 'ssdsi', [$p['name'], $p['speed_label'], (float)$p['monthly_price'], $p['description'], (int)$p['is_active']]);
        }
        $pkgMap[$p['name']] = $pid;
    }

    $custMap = [];
    $pulledCustomers = 0;
    foreach ($pullRes['customers'] ?? [] as $c) {
        $aid = $areaMap[$c['area_code']] ?? 1;
        $pid = $pkgMap[$c['package_name']] ?? 1;
        $ex = db_fetch_one("SELECT id FROM customers WHERE account_no = ? LIMIT 1", 's', [$c['account_no']]);
        if ($ex) {
            $cid = (int)$ex['id'];
            db_query(
                "UPDATE customers SET full_name = ?, phone = ?, address = ?, area_id = ?, package_id = ?, custom_price = ?, connection_status = ?, advance_balance = ?, is_active = ? WHERE id = ?",
                'sssiidsdii',
                [$c['full_name'], $c['phone'], $c['address'], $aid, $pid, $c['custom_price'], $c['connection_status'], (float)$c['advance_balance'], (int)$c['is_active'], $cid]
            );
        } else {
            $cid = db_insert(
                "INSERT INTO customers (account_no, full_name, phone, address, area_id, package_id, custom_price, connection_status, billing_day, advance_balance, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                'ssssiidsidi',
                [$c['account_no'], $c['full_name'], $c['phone'], $c['address'], $aid, $pid, $c['custom_price'], $c['connection_status'], (int)$c['billing_day'], (float)$c['advance_balance'], (int)$c['is_active']]
            );
        }
        $custMap[$c['account_no']] = $cid;
        $pulledCustomers++;
    }

    // Sync active assignments
    db_query("UPDATE agent_customer_assignments SET is_active = 0 WHERE is_active = 1");
    foreach ($pullRes['assignments'] ?? [] as $as) {
        $ag = db_fetch_one("SELECT id FROM users WHERE username = ? LIMIT 1", 's', [$as['agent_username']]);
        $cid = $custMap[$as['customer_account_no']] ?? 0;
        if ($ag && $cid > 0) {
            db_insert(
                "INSERT INTO agent_customer_assignments (agent_id, customer_id, is_active) VALUES (?, ?, 1)",
                'ii',
                [(int)$ag['id'], $cid]
            );
        }
    }

    // Sync open invoices
    foreach ($pullRes['invoices'] ?? [] as $inv) {
        $cid = $custMap[$inv['customer_account_no']] ?? 0;
        $pid = $pkgMap[$inv['package_name']] ?? 1;
        if ($cid <= 0) {
            continue;
        }
        $ex = db_fetch_one("SELECT id FROM invoices WHERE invoice_no = ? LIMIT 1", 's', [$inv['invoice_no']]);
        if ($ex) {
            db_query("UPDATE invoices SET amount = ?, paid_amount = ?, status = ? WHERE id = ?", 'ddsi', [(float)$inv['amount'], (float)$inv['paid_amount'], $inv['status'], (int)$ex['id']]);
        } else {
            db_insert(
                "INSERT INTO invoices (invoice_no, customer_id, billing_month, package_id, amount, paid_amount, status, due_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                'sisiddss',
                [$inv['invoice_no'], $cid, $inv['billing_month'], $pid, (float)$inv['amount'], (float)$inv['paid_amount'], $inv['status'], $inv['due_date']]
            );
        }
    }

    db_commit();

    json_response([
        'ok' => true,
        'message' => "Synced with Office PC! Pushed {$pushedPay} payment(s), {$pushedVis} visit(s); Pulled {$pulledCustomers} customer(s).",
    ]);
} catch (Throwable $e) {
    try { db_rollback(); } catch (Throwable) {}
    error_log('api/apk_local_sync.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => $e->getMessage()], 500);
}
