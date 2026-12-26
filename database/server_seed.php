<?php
/**
 * Server CLI Seed Script
 * Creates/updates user `agent` / `Agent1234` + sample customers, assignments, and current-month bills.
 * Run: php database/server_seed.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && ($_GET['key'] ?? '') !== 'irms2026') {
    http_response_code(403);
    exit('Forbidden. Append ?key=irms2026 to run from browser, or run via CLI.');
}

require_once dirname(__DIR__) . '/includes/finance.php';

$agent = db_fetch_one("SELECT id FROM users WHERE username = 'agent' LIMIT 1");
$hash = password_hash('Agent1234', PASSWORD_DEFAULT);

if ($agent) {
    $agentId = (int)$agent['id'];
    db_query(
        "UPDATE users SET password_hash = ?, role = 'agent', customer_scope = 'all', is_active = 1 WHERE id = ?",
        'si',
        [$hash, $agentId]
    );
} else {
    $agentId = db_insert(
        "INSERT INTO users (username, full_name, phone, email, password_hash, role, customer_scope, is_active)
         VALUES ('agent', 'Field Recovery Agent', '0300-1234567', 'agent@irms.local', ?, 'agent', 'all', 1)",
        's',
        [$hash]
    );
    db_insert(
        "INSERT INTO cash_accounts (name, account_type, owner_user_id, current_balance, is_active)
         VALUES ('Field Recovery Agent Float', 'agent_float', ?, 0.00, 1)",
        'i',
        [$agentId]
    );
}

$area = db_fetch_one("SELECT id FROM areas ORDER BY id ASC LIMIT 1");
$pkg1 = db_fetch_one("SELECT id FROM packages ORDER BY monthly_price ASC LIMIT 1");
$pkg2 = db_fetch_one("SELECT id FROM packages ORDER BY monthly_price DESC LIMIT 1");

$areaId = $area ? (int)$area['id'] : 1;
$pkg1Id = $pkg1 ? (int)$pkg1['id'] : 1;
$pkg2Id = $pkg2 ? (int)$pkg2['id'] : $pkg1Id;

$customers = [
    ['CUST-1001', 'Hamza Tariq', '0300-4455661', 'House 10, Block B, Model Town', $areaId, $pkg1Id],
    ['CUST-1002', 'Saad Malik', '0321-5566772', 'Flat 4, Gulberg Sector 2', $areaId, $pkg2Id],
    ['CUST-1003', 'Kashif Mehmood', '0333-6677883', 'Street 8, Johar Town', $areaId, $pkg1Id],
    ['CUST-1004', 'Awais Raza', '0345-7788994', 'House 19, Model Town', $areaId, $pkg2Id],
];

$added = 0;
foreach ($customers as $c) {
    $ex = db_fetch_one("SELECT id FROM customers WHERE account_no = ? LIMIT 1", 's', [$c[0]]);
    if ($ex) {
        $cid = (int)$ex['id'];
    } else {
        $cid = db_insert(
            "INSERT INTO customers (account_no, full_name, phone, address, area_id, package_id, connection_status, billing_day, is_active)
             VALUES (?, ?, ?, ?, ?, ?, 'active', 1, 1)",
            'ssssii',
            [$c[0], $c[1], $c[2], $c[3], $c[4], $c[5]]
        );
        $added++;
    }

    $hasAssign = db_fetch_one("SELECT id FROM agent_customer_assignments WHERE customer_id = ? AND is_active = 1 LIMIT 1", 'i', [$cid]);
    if (!$hasAssign) {
        db_insert(
            "INSERT INTO agent_customer_assignments (agent_id, customer_id, is_active) VALUES (?, ?, 1)",
            'ii',
            [$agentId, $cid]
        );
    }
}

$bills = generate_monthly_bills(date('Y-m'), $agentId);
echo "Server seed complete: agent/Agent1234 ready, new_customers={$added}, bills_generated={$bills['created_count']}\n";
