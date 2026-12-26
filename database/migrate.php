<?php
/**
 * Database Migration & Seeder Runner (CLI Only)
 * Run: php database/migrate.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

date_default_timezone_set('Asia/Karachi');

$host = '127.0.0.1';
$user = 'root';
$pass = '';
$port = 3306;

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $mysqli = new mysqli($host, $user, $pass, '', $port);
    $mysqli->set_charset('utf8mb4');

    $schemaFile = __DIR__ . '/schema.sql';
    if (!is_file($schemaFile)) {
        throw new RuntimeException('schema.sql not found.');
    }

    $sql = file_get_contents($schemaFile);
    if ($sql === false) {
        throw new RuntimeException('Failed to read schema.sql.');
    }

    echo "Applying schema.sql...\n";
    if ($mysqli->multi_query($sql)) {
        do {
            if ($res = $mysqli->store_result()) {
                $res->free();
            }
        } while ($mysqli->more_results() && $mysqli->next_result());
    }

    $mysqli->select_db('irms_db');
    $mysqli->query("SET time_zone = '+05:00'");

    // Seed default users if empty
    $countUsers = (int)$mysqli->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c'];
    if ($countUsers === 0) {
        echo "Seeding default users...\n";
        $defaultUsers = [
            ['admin', 'System Administrator', '0300-0000001', 'admin@irms.local', 'Admin@1234', 'admin'],
            ['manager', 'Recovery Manager', '0300-0000002', 'manager@irms.local', 'Manager@1234', 'manager'],
            ['accountant', 'Senior Accountant', '0300-0000003', 'accountant@irms.local', 'Account@1234', 'accountant'],
            ['agent1', 'Ali Raza (Field Agent)', '0300-0000004', 'agent1@irms.local', 'Agent@1234', 'agent'],
        ];

        $stmt = $mysqli->prepare(
            "INSERT INTO users (username, full_name, phone, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)"
        );
        foreach ($defaultUsers as $u) {
            $hash = password_hash($u[4], PASSWORD_DEFAULT);
            $stmt->bind_param('ssssss', $u[0], $u[1], $u[2], $u[3], $hash, $u[5]);
            $stmt->execute();
        }
        $stmt->close();
    }

    // Seed default app settings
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
    $stmtSet = $mysqli->prepare(
        "INSERT IGNORE INTO app_settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)"
    );
    foreach ($settings as $s) {
        $stmtSet->bind_param('sss', $s[0], $s[1], $s[2]);
        $stmtSet->execute();
    }
    $stmtSet->close();

    // Seed default cash accounts
    $countAccounts = (int)$mysqli->query("SELECT COUNT(*) AS c FROM cash_accounts")->fetch_assoc()['c'];
    if ($countAccounts === 0) {
        echo "Seeding default cash accounts...\n";
        $mysqli->query("INSERT INTO cash_accounts (name, account_type, owner_user_id, current_balance) VALUES
            ('Main Office Cash', 'cash_in_hand', NULL, 0.00),
            ('ISP Business Bank Account', 'bank', NULL, 0.00)");

        $agentRow = $mysqli->query("SELECT id, full_name FROM users WHERE username = 'agent1' LIMIT 1")->fetch_assoc();
        if ($agentRow) {
            $stmtAcc = $mysqli->prepare(
                "INSERT INTO cash_accounts (name, account_type, owner_user_id, current_balance) VALUES (?, 'agent_float', ?, 0.00)"
            );
            $floatName = $agentRow['full_name'] . ' Float';
            $agentId = (int)$agentRow['id'];
            $stmtAcc->bind_param('si', $floatName, $agentId);
            $stmtAcc->execute();
            $stmtAcc->close();
        }
    }

    // Seed sample areas
    $countAreas = (int)$mysqli->query("SELECT COUNT(*) AS c FROM areas")->fetch_assoc()['c'];
    if ($countAreas === 0) {
        echo "Seeding sample areas...\n";
        $mysqli->query("INSERT INTO areas (name, code, description) VALUES
            ('Model Town', 'MTN', 'Model Town Blocks A-F'),
            ('Gulberg', 'GLB', 'Gulberg Sectors 1-3'),
            ('Johar Town', 'JHT', 'Johar Town Main Boulevard')");
    }

    // Seed sample fixed packages
    $countPackages = (int)$mysqli->query("SELECT COUNT(*) AS c FROM packages")->fetch_assoc()['c'];
    if ($countPackages === 0) {
        echo "Seeding fixed packages...\n";
        $mysqli->query("INSERT INTO packages (name, speed_label, monthly_price, description) VALUES
            ('Basic Home 5Mbps', '5 Mbps', 1500.00, 'Standard home internet package'),
            ('Family Plus 10Mbps', '10 Mbps', 2500.00, 'High-speed family internet package'),
            ('Ultra Fiber 20Mbps', '20 Mbps', 4000.00, 'Ultra-fast fiber package'),
            ('Business Pro 50Mbps', '50 Mbps', 7500.00, 'Dedicated business connectivity')");
    }

    echo "Migration and seeding completed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Migration error: " . $e->getMessage() . "\n");
    exit(1);
}
