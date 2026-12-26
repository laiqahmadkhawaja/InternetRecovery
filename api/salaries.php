<?php
/**
 * Staff Salaries API (Admin, Accountant)
 * Deducts paid salary from selected Cash/Bank account and logs cash_transactions + audit_logs.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/finance.php';

$actor = api_require_role(['admin', 'accountant']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

require_csrf(true);

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = (string)($input['action'] ?? 'pay');

try {
    if ($action === 'pay') {
        $staffId = (int)($input['user_id'] ?? 0);
        $salaryMonth = trim((string)($input['salary_month'] ?? date('Y-m')));
        $amount = round((float)($input['amount'] ?? 0), 2);
        $cashAccountId = (int)($input['cash_account_id'] ?? 0);
        $method = (string)($input['payment_method'] ?? 'cash');
        $notes = trim((string)($input['notes'] ?? ''));

        $allowedMethods = ['cash', 'bank_transfer', 'jazzcash', 'easypaisa'];
        if ($staffId <= 0 || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $salaryMonth) || $amount <= 0 || $cashAccountId <= 0 || !in_array($method, $allowedMethods, true)) {
            json_response(['ok' => false, 'error' => 'Valid staff member, month, positive amount (PKR), and cash account are required.'], 422);
        }

        $staff = db_fetch_one("SELECT id, full_name, role FROM users WHERE id = ? AND is_active = 1 LIMIT 1", 'i', [$staffId]);
        if (!$staff) {
            json_response(['ok' => false, 'error' => 'Selected staff member not found or inactive.'], 404);
        }

        db_begin();
        $acc = db_fetch_one("SELECT id, name, current_balance FROM cash_accounts WHERE id = ? AND is_active = 1 FOR UPDATE", 'i', [$cashAccountId]);
        if (!$acc) {
            db_rollback();
            json_response(['ok' => false, 'error' => 'Cash account not found or inactive.'], 404);
        }
        if ((float)$acc['current_balance'] < $amount) {
            db_rollback();
            json_response(['ok' => false, 'error' => "Insufficient balance in {$acc['name']} (" . format_pkr($acc['current_balance']) . ")."], 422);
        }

        $seq = db_fetch_one("SELECT COALESCE(MAX(id), 0) + 1 AS next_id FROM staff_salaries");
        $salaryNo = 'SAL-' . str_replace('-', '', $salaryMonth) . '-' . str_pad((string)($seq['next_id'] ?? 1), 4, '0', STR_PAD_LEFT);

        $salaryId = db_insert(
            "INSERT INTO staff_salaries (salary_no, user_id, salary_month, amount, cash_account_id, payment_method, paid_by, paid_at, status, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 'posted', ?)",
            'sisdisis',
            [$salaryNo, $staffId, $salaryMonth, $amount, $cashAccountId, $method, (int)$actor['id'], $notes ?: null]
        );

        db_query("UPDATE cash_accounts SET current_balance = current_balance - ? WHERE id = ?", 'di', [$amount, $cashAccountId]);
        db_insert(
            "INSERT INTO cash_transactions (cash_account_id, tx_type, amount, direction, reference_type, reference_id, description, created_by)
             VALUES (?, 'expense', ?, 'out', 'staff_salaries', ?, ?, ?)",
            'idisi',
            [$cashAccountId, $amount, $salaryId, "Salary {$salaryNo}: {$staff['full_name']} ({$salaryMonth})", (int)$actor['id']]
        );

        db_insert(
            "INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)",
            'iss',
            [$staffId, 'Salary Paid', "Your salary for {$salaryMonth} (" . format_pkr($amount) . ") has been paid ({$salaryNo})."]
        );

        audit_log('salary.pay', 'staff_salaries', $salaryId, null, [
            'salary_no' => $salaryNo,
            'staff_id' => $staffId,
            'salary_month' => $salaryMonth,
            'amount' => $amount,
        ], (int)$actor['id']);

        db_commit();
        json_response(['ok' => true, 'id' => $salaryId, 'salary_no' => $salaryNo, 'message' => "Salary paid ({$salaryNo})."], 201);
    }

    json_response(['ok' => false, 'error' => 'Unsupported action.'], 400);
} catch (Throwable $e) {
    try { db_rollback(); } catch (Throwable) {}
    error_log('api/salaries.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Failed to process salary payment.'], 500);
}
