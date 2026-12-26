<?php
/**
 * Expense Management API (Admin, Manager, Accountant for add; Admin, Accountant for void)
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/finance.php';

$actor = api_require_role(['admin', 'manager', 'accountant']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

require_csrf(true);

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = (string)($input['action'] ?? 'add');

try {
    if ($action === 'add') {
        $expenseDate = trim((string)($input['expense_date'] ?? date('Y-m-d')));
        $category = trim((string)($input['category'] ?? ''));
        $title = trim((string)($input['title'] ?? ''));
        $amount = round((float)($input['amount'] ?? 0), 2);
        $cashAccountId = (int)($input['cash_account_id'] ?? 0);
        $method = (string)($input['payment_method'] ?? 'cash');
        $notes = trim((string)($input['notes'] ?? ''));

        $allowedMethods = ['cash', 'bank_transfer', 'jazzcash', 'easypaisa'];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expenseDate) || $category === '' || $title === '' || $amount <= 0 || $cashAccountId <= 0 || !in_array($method, $allowedMethods, true)) {
            json_response(['ok' => false, 'error' => 'Valid date, category, title, positive amount (PKR), and account are required.'], 422);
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

        $seq = db_fetch_one("SELECT COALESCE(MAX(id), 0) + 1 AS next_id FROM expenses");
        $expenseNo = 'EXP-' . str_replace('-', '', $expenseDate) . '-' . str_pad((string)($seq['next_id'] ?? 1), 4, '0', STR_PAD_LEFT);

        $expId = db_insert(
            "INSERT INTO expenses (expense_no, expense_date, category, title, amount, cash_account_id, payment_method, created_by, status, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'posted', ?)",
            'ssssdisis',
            [$expenseNo, $expenseDate, $category, $title, $amount, $cashAccountId, $method, (int)$actor['id'], $notes ?: null]
        );

        db_query("UPDATE cash_accounts SET current_balance = current_balance - ? WHERE id = ?", 'di', [$amount, $cashAccountId]);
        db_insert(
            "INSERT INTO cash_transactions (cash_account_id, tx_type, amount, direction, reference_type, reference_id, description, created_by)
             VALUES (?, 'expense', ?, 'out', 'expenses', ?, ?, ?)",
            'idisi',
            [$cashAccountId, $amount, $expId, "Expense {$expenseNo}: {$title}", (int)$actor['id']]
        );

        audit_log('expense.add', 'expenses', $expId, null, [
            'expense_no' => $expenseNo,
            'category' => $category,
            'title' => $title,
            'amount' => $amount,
        ], (int)$actor['id']);

        db_commit();
        json_response(['ok' => true, 'id' => $expId, 'expense_no' => $expenseNo, 'message' => "Expense recorded ({$expenseNo})."], 201);
    }

    if ($action === 'void') {
        if (!has_role(['admin', 'accountant'])) {
            json_response(['ok' => false, 'error' => 'Only Admin or Accountant can void expenses.'], 403);
        }
        $expId = (int)($input['id'] ?? 0);
        if ($expId <= 0) {
            json_response(['ok' => false, 'error' => 'Invalid expense ID.'], 422);
        }

        db_begin();
        $exp = db_fetch_one("SELECT * FROM expenses WHERE id = ? FOR UPDATE", 'i', [$expId]);
        if (!$exp || $exp['status'] !== 'posted') {
            db_rollback();
            json_response(['ok' => false, 'error' => 'Posted expense not found.'], 404);
        }

        $amt = round((float)$exp['amount'], 2);
        $accId = (int)$exp['cash_account_id'];
        db_query("UPDATE expenses SET status = 'void' WHERE id = ?", 'i', [$expId]);
        db_query("UPDATE cash_accounts SET current_balance = current_balance + ? WHERE id = ?", 'di', [$amt, $accId]);
        db_insert(
            "INSERT INTO cash_transactions (cash_account_id, tx_type, amount, direction, reference_type, reference_id, description, created_by)
             VALUES (?, 'reversal', ?, 'in', 'expenses', ?, ?, ?)",
            'idisi',
            [$accId, $amt, $expId, "Voided Expense {$exp['expense_no']}", (int)$actor['id']]
        );

        audit_log('expense.void', 'expenses', $expId, ['status' => 'posted'], ['status' => 'void'], (int)$actor['id']);
        db_commit();

        json_response(['ok' => true, 'message' => "Expense {$exp['expense_no']} voided and cash refunded."]);
    }

    json_response(['ok' => false, 'error' => 'Unsupported action.'], 400);
} catch (Throwable $e) {
    try { db_rollback(); } catch (Throwable) {}
    error_log('api/expenses.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Failed to process expense.'], 500);
}
