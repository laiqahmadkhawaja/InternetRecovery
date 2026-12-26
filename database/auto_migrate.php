<?php
/**
 * Automatic Database Initializer & Migration Runner (MySQL & SQLite3)
 * - Auto-creates `irms_db` and all tables on first run
 * - Tracks applied migrations in `migrations` table
 * - Auto-seeds default users, settings, areas, packages, and demo data once
 */
declare(strict_types=1);

function run_mysql_auto_migrations(mysqli $conn): void
{
    static $ran = false;
    if ($ran) {
        return;
    }
    $ran = true;

    // 1. Ensure migrations table exists
    $conn->query(
        "CREATE TABLE IF NOT EXISTS `migrations` (
          `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `migration_name` VARCHAR(120) NOT NULL,
          `batch` INT UNSIGNED NOT NULL DEFAULT 1,
          `executed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uk_migrations_name` (`migration_name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $applied = [];
    $res = $conn->query("SELECT migration_name FROM migrations");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $applied[$row['migration_name']] = true;
        }
        $res->free();
    }

    $record = function (string $name, int $batch = 1) use ($conn): void {
        $stmt = $conn->prepare("INSERT IGNORE INTO migrations (migration_name, batch) VALUES (?, ?)");
        $stmt->bind_param('si', $name, $batch);
        $stmt->execute();
        $stmt->close();
    };

    // Migration 001: Initial schema & base seed
    if (!isset($applied['001_initial_schema'])) {
        $schemaSql = file_get_contents(__DIR__ . '/schema.sql');
        if ($schemaSql !== false) {
            $schemaSql = preg_replace('/^\s*CREATE\s+DATABASE\b[^;]*;/im', '', $schemaSql);
            $schemaSql = preg_replace('/^\s*USE\s+[^;]+;/im', '', $schemaSql);
            if ($conn->multi_query($schemaSql)) {
                do {
                    if ($r = $conn->store_result()) {
                        $r->free();
                    }
                } while ($conn->more_results() && $conn->next_result());
            }
        }

        $countUsers = (int)$conn->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c'];
        if ($countUsers === 0) {
            $defaultUsers = [
                ['admin', 'System Administrator', '0300-0000001', 'admin@irms.local', 'Admin@1234', 'admin', 'all'],
                ['manager', 'Recovery Manager', '0300-0000002', 'manager@irms.local', 'Manager@1234', 'manager', 'all'],
                ['accountant', 'Senior Accountant', '0300-0000003', 'accountant@irms.local', 'Account@1234', 'accountant', 'all'],
                ['agent1', 'Ali Raza (Field Agent)', '0300-0000004', 'agent1@irms.local', 'Agent@1234', 'agent', 'assigned'],
            ];
            $stmt = $conn->prepare(
                "INSERT INTO users (username, full_name, phone, email, password_hash, role, customer_scope, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)"
            );
            foreach ($defaultUsers as $u) {
                $hash = password_hash($u[4], PASSWORD_DEFAULT);
                $stmt->bind_param('sssssss', $u[0], $u[1], $u[2], $u[3], $hash, $u[5], $u[6]);
                $stmt->execute();
            }
            $stmt->close();
        }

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
        $stmtSet = $conn->prepare("INSERT IGNORE INTO app_settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)");
        foreach ($settings as $s) {
            $stmtSet->bind_param('sss', $s[0], $s[1], $s[2]);
            $stmtSet->execute();
        }
        $stmtSet->close();

        $countAccounts = (int)$conn->query("SELECT COUNT(*) AS c FROM cash_accounts")->fetch_assoc()['c'];
        if ($countAccounts === 0) {
            $conn->query("INSERT INTO cash_accounts (name, account_type, owner_user_id, current_balance) VALUES
                ('Main Office Cash', 'cash_in_hand', NULL, 0.00),
                ('ISP Business Bank Account', 'bank', NULL, 0.00)");
            $agentRow = $conn->query("SELECT id, full_name FROM users WHERE username = 'agent1' LIMIT 1")->fetch_assoc();
            if ($agentRow) {
                $stmtAcc = $conn->prepare("INSERT INTO cash_accounts (name, account_type, owner_user_id, current_balance) VALUES (?, 'agent_float', ?, 0.00)");
                $floatName = $agentRow['full_name'] . ' Float';
                $agentId = (int)$agentRow['id'];
                $stmtAcc->bind_param('si', $floatName, $agentId);
                $stmtAcc->execute();
                $stmtAcc->close();
            }
        }

        $countAreas = (int)$conn->query("SELECT COUNT(*) AS c FROM areas")->fetch_assoc()['c'];
        if ($countAreas === 0) {
            $conn->query("INSERT INTO areas (name, code, description) VALUES
                ('Model Town', 'MTN', 'Model Town Blocks A-F'),
                ('Gulberg', 'GLB', 'Gulberg Sectors 1-3'),
                ('Johar Town', 'JHT', 'Johar Town Main Boulevard')");
        }

        $countPackages = (int)$conn->query("SELECT COUNT(*) AS c FROM packages")->fetch_assoc()['c'];
        if ($countPackages === 0) {
            $conn->query("INSERT INTO packages (name, speed_label, monthly_price, description) VALUES
                ('Basic Home 5Mbps', '5 Mbps', 1500.00, 'Standard home internet package'),
                ('Family Plus 10Mbps', '10 Mbps', 2500.00, 'High-speed family internet package'),
                ('Ultra Fiber 20Mbps', '20 Mbps', 4000.00, 'Ultra-fast fiber package'),
                ('Business Pro 50Mbps', '50 Mbps', 7500.00, 'Dedicated business connectivity')");
        }

        $record('001_initial_schema', 1);
    }

    // Migration 002: customer_scope, staff_salaries, expenses
    if (!isset($applied['002_customer_scope_salaries_expenses'])) {
        try {
            $colCheck = $conn->query("SHOW COLUMNS FROM users LIKE 'customer_scope'");
            if ($colCheck && $colCheck->num_rows === 0) {
                $conn->query("ALTER TABLE users ADD COLUMN customer_scope ENUM('assigned','all') NOT NULL DEFAULT 'assigned' AFTER role");
            }
        } catch (Throwable) {}
        $schemaSql = file_get_contents(__DIR__ . '/schema.sql');
        if ($schemaSql !== false) {
            $schemaSql = preg_replace('/^\s*CREATE\s+DATABASE\b[^;]*;/im', '', $schemaSql);
            $schemaSql = preg_replace('/^\s*USE\s+[^;]+;/im', '', $schemaSql);
            if ($conn->multi_query($schemaSql)) {
                do {
                    if ($r = $conn->store_result()) {
                        $r->free();
                    }
                } while ($conn->more_results() && $conn->next_result());
            }
        }
        $record('002_customer_scope_salaries_expenses', 1);
    }

    // Migration 003: Demo dummy data (only if customers table is empty)
    if (!isset($applied['003_demo_seed_data'])) {
        $custCount = (int)$conn->query("SELECT COUNT(*) AS c FROM customers")->fetch_assoc()['c'];
        if ($custCount === 0 && is_file(__DIR__ . '/seed_demo.php')) {
            require_once __DIR__ . '/seed_demo.php';
            seed_demo_data();
        }
        $record('003_demo_seed_data', 1);
    }
}
