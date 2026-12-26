<?php
/**
 * Idempotent Demo Data Seeder (Works on both MySQL and SQLite3)
 * CLI: php database/seed_demo.php
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/finance.php';

function seed_demo_data(): array
{
    $admin = db_fetch_one("SELECT id, username, role FROM users WHERE username = 'admin' LIMIT 1");
    $adminId = $admin ? (int)$admin['id'] : 1;

    // Ensure second field agent exists
    $agent2 = db_fetch_one("SELECT id, username, role FROM users WHERE username = 'agent2' LIMIT 1");
    if (!$agent2) {
        $hash = password_hash('Agent@1234', PASSWORD_DEFAULT);
        $a2Id = db_insert(
            "INSERT INTO users (username, full_name, phone, email, password_hash, role, is_active)
             VALUES (?, ?, ?, ?, ?, 'agent', 1)",
            'sssss',
            ['agent2', 'Usman Tariq (Field Agent)', '0300-0000005', 'agent2@irms.local', $hash]
        );
        db_insert(
            "INSERT INTO cash_accounts (name, account_type, owner_user_id, current_balance, is_active)
             VALUES (?, 'agent_float', ?, 0.00, 1)",
            'si',
            ['Usman Tariq (Field Agent) Float', $a2Id]
        );
        $agent2 = ['id' => $a2Id, 'username' => 'agent2', 'role' => 'agent'];
    }

    $agent1 = db_fetch_one("SELECT id, username, role FROM users WHERE username = 'agent1' LIMIT 1");
    $agent1Id = $agent1 ? (int)$agent1['id'] : 4;
    $agent2Id = (int)$agent2['id'];

    $demoCustomers = [
        ['CUST-0001', 'Tariq Mehmood', '0301-5551234', 'House 12, Street 4, Model Town', 1, 2, $agent1Id],
        ['CUST-0002', 'Bilal Ahmed', '0302-4411223', 'Flat 3B, Gulberg Sector 2', 2, 2, $agent1Id],
        ['CUST-0003', 'Kamran Siddiqui', '0321-7788990', 'House 45, Block C, Model Town', 1, 1, $agent1Id],
        ['CUST-0004', 'Salman Qureshi', '0333-8899001', 'Plot 18, Main Blvd, Johar Town', 3, 3, $agent1Id],
        ['CUST-0005', 'Nadia Hussain', '0345-6677882', 'House 9, Gulberg Sector 1', 2, 2, $agent2Id],
        ['CUST-0006', 'Faisal Mahmood', '0300-9988773', 'Office 4, Commercial Area, Model Town', 1, 4, $agent2Id],
        ['CUST-0007', 'Zubair Khan', '0312-3344556', 'Street 7, Block F, Johar Town', 3, 1, $agent2Id],
        ['CUST-0008', 'Imran Sheikh', '0306-2233445', 'House 22, Block A, Model Town', 1, 3, $agent2Id],
    ];

    $insertedCustomers = 0;
    $custMap = [];
    foreach ($demoCustomers as $dc) {
        $existing = db_fetch_one("SELECT id FROM customers WHERE account_no = ? LIMIT 1", 's', [$dc[0]]);
        if ($existing) {
            $cid = (int)$existing['id'];
        } else {
            $cid = db_insert(
                "INSERT INTO customers (account_no, full_name, phone, address, area_id, package_id, connection_status, billing_day, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, 'active', 1, 1)",
                'ssssii',
                [$dc[0], $dc[1], $dc[2], $dc[3], $dc[4], $dc[5]]
            );
            $insertedCustomers++;
        }
        $custMap[$dc[0]] = $cid;

        // Assign if not already assigned
        $assigned = db_fetch_one(
            "SELECT id FROM agent_customer_assignments WHERE customer_id = ? AND is_active = 1 LIMIT 1",
            'i',
            [$cid]
        );
        if (!$assigned) {
            db_insert(
                "INSERT INTO agent_customer_assignments (agent_id, customer_id, assigned_by, is_active) VALUES (?, ?, ?, 1)",
                'iii',
                [$dc[6], $cid, $adminId]
            );
        }
    }

    // Generate bills for current month (2026-12 or date('Y-m'))
    $month = date('Y-m');
    $billRes = generate_monthly_bills($month, $adminId);

    // Record sample payments (idempotent via deterministic client_uuid)
    $samplePayments = [
        ['CUST-0002', 2500, 'cash', $agent1, 'd0000001-0000-4000-8000-000000000002'],
        ['CUST-0004', 2000, 'jazzcash', $agent1, 'd0000001-0000-4000-8000-000000000004'], // partial
        ['CUST-0005', 2500, 'easypaisa', $agent2, 'd0000001-0000-4000-8000-000000000005'],
        ['CUST-0008', 4000, 'cash', $agent2, 'd0000001-0000-4000-8000-000000000008'],
    ];

    $paymentsCreated = 0;
    foreach ($samplePayments as $sp) {
        $cid = $custMap[$sp[0]] ?? 0;
        if ($cid > 0 && $sp[3]) {
            $res = record_payment([
                'customer_id' => $cid,
                'amount' => $sp[1],
                'payment_method' => $sp[2],
                'client_uuid' => $sp[4],
                'notes' => 'Demo collection',
            ], $sp[3]);
            if (empty($res['duplicate'])) {
                $paymentsCreated++;
            }
        }
    }

    return [
        'customers_added' => $insertedCustomers,
        'bills_generated' => $billRes['created_count'],
        'payments_created' => $paymentsCreated,
    ];
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $res = seed_demo_data();
    echo "Demo data seeded: customers={$res['customers_added']}, bills={$res['bills_generated']}, payments={$res['payments_created']}\n";
}
