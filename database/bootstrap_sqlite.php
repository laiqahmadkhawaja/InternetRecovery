<?php
/**
 * Automatic SQLite3 Schema & Seed Bootstrap (called once on first APK launch)
 */
declare(strict_types=1);

function bootstrap_sqlite_db(SqliteMysqliConn $conn): void
{
    $check = $conn->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'");
    if ($check && $check->num_rows > 0) {
        return;
    }

    $schemaFile = __DIR__ . '/schema_sqlite.sql';
    $sql = file_get_contents($schemaFile);
    if ($sql !== false) {
        $conn->execRaw($sql);
    }

    $usersRes = $conn->query("SELECT COUNT(*) AS c FROM users");
    $userCount = (int)($usersRes->fetch_assoc()['c'] ?? 0);
    if ($userCount === 0) {
        $defaultUsers = [
            ['admin', 'System Administrator', '0300-0000001', 'admin@irms.local', 'Admin@1234', 'admin'],
            ['manager', 'Recovery Manager', '0300-0000002', 'manager@irms.local', 'Manager@1234', 'manager'],
            ['accountant', 'Senior Accountant', '0300-0000003', 'accountant@irms.local', 'Account@1234', 'accountant'],
            ['agent1', 'Ali Raza (Field Agent)', '0300-0000004', 'agent1@irms.local', 'Agent@1234', 'agent'],
        ];
        $stmt = $conn->prepare(
            "INSERT INTO users (username, full_name, phone, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)"
        );
        foreach ($defaultUsers as $u) {
            $hash = password_hash($u[4], PASSWORD_DEFAULT);
            $stmt->bind_param('ssssss', $u[0], $u[1], $u[2], $u[3], $hash, $u[5]);
            $stmt->execute();
        }
        $stmt->close();

        $settings = [
            ['isp_name', 'IRMS FiberNet ISP', 'general'],
            ['currency_code', 'PKR', 'general'],
            ['timezone', 'Asia/Karachi', 'general'],
            ['invoice_prefix', 'INV-', 'billing'],
            ['receipt_prefix', 'RCP-', 'billing'],
            ['handover_prefix', 'HND-', 'billing'],
            ['default_due_day', '10', 'billing'],
            ['agent_hide_total_counts', '1', 'agent'],
        ];
        $stmtSet = $conn->prepare(
            "INSERT OR IGNORE INTO app_settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)"
        );
        foreach ($settings as $s) {
            $stmtSet->bind_param('sss', $s[0], $s[1], $s[2]);
            $stmtSet->execute();
        }
        $stmtSet->close();

        $conn->query("INSERT INTO cash_accounts (name, account_type, owner_user_id, current_balance) VALUES
            ('Main Office Cash', 'cash_in_hand', NULL, 0.00),
            ('ISP Business Bank Account', 'bank', NULL, 0.00),
            ('Ali Raza (Field Agent) Float', 'agent_float', 4, 0.00)");

        $conn->query("INSERT INTO areas (name, code, description) VALUES
            ('Model Town', 'MTN', 'Model Town Blocks A-F'),
            ('Gulberg', 'GLB', 'Gulberg Sectors 1-3'),
            ('Johar Town', 'JHT', 'Johar Town Main Boulevard')");

        $conn->query("INSERT INTO packages (name, speed_label, monthly_price, description) VALUES
            ('Basic Home 5Mbps', '5 Mbps', 1500.00, 'Standard home internet package'),
            ('Family Plus 10Mbps', '10 Mbps', 2500.00, 'High-speed family internet package'),
            ('Ultra Fiber 20Mbps', '20 Mbps', 4000.00, 'Ultra-fast fiber package'),
            ('Business Pro 50Mbps', '50 Mbps', 7500.00, 'Dedicated business connectivity')");
    }

    // Seed demo customers, bills, and sample payments if customers table is empty
    $custRes = $conn->query("SELECT COUNT(*) AS c FROM customers");
    $custCount = (int)($custRes->fetch_assoc()['c'] ?? 0);
    if ($custCount === 0 && is_file(__DIR__ . '/seed_demo.php')) {
        require_once __DIR__ . '/seed_demo.php';
        seed_demo_data();
    }

    // Record migrations in SQLite migrations table
    foreach (['001_initial_schema', '002_customer_scope_salaries_expenses', '003_demo_seed_data'] as $mName) {
        $stmtM = $conn->prepare("INSERT OR IGNORE INTO migrations (migration_name, batch) VALUES (?, 1)");
        $stmtM->bind_param('s', $mName);
        $stmtM->execute();
        $stmtM->close();
    }
}
