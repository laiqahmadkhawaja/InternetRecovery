<?php
/**
 * Cash Accounts & Agent Handovers API
 * Submit handover: agent
 * Verify / Reject handover: admin, manager, accountant
 * Create cash account: admin, accountant
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/finance.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$actor = api_require_login();
require_csrf(true);

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = (string)($input['action'] ?? '');

try {
    if ($action === 'submit_handover') {
        if (!has_role('agent')) {
            json_response(['ok' => false, 'error' => 'Only recovery agents can submit handovers.'], 403);
        }

        $toAccountId = (int)($input['to_account_id'] ?? 0);
        $amount = round((float)($input['amount'] ?? 0), 2);
        $notes = trim((string)($input['notes'] ?? ''));

        if ($toAccountId <= 0 || $amount <= 0) {
            json_response(['ok' => false, 'error' => 'Select a destination account and positive amount (PKR).'], 422);
        }

        $fromAccountId = get_default_cash_account_id((int)$actor['id'], 'agent');
        $fromAcc = db_fetch_one("SELECT id, current_balance FROM cash_accounts WHERE id = ? LIMIT 1", 'i', [$fromAccountId]);
        $toAcc = db_fetch_one("SELECT id, name FROM cash_accounts WHERE id = ? AND account_type != 'agent_float' AND is_active = 1 LIMIT 1", 'i', [$toAccountId]);

        if (!$fromAcc || !$toAcc) {
            json_response(['ok' => false, 'error' => 'Invalid source or destination cash account.'], 422);
        }
        if ($amount > (float)$fromAcc['current_balance']) {
            json_response(['ok' => false, 'error' => 'Handover amount exceeds your current cash float balance.'], 422);
        }

        $prefix = get_setting('handover_prefix', 'HND-');
        $seq = db_fetch_one("SELECT COALESCE(MAX(id), 0) + 1 AS next_id FROM agent_handovers");
        $handoverNo = $prefix . date('Ymd') . '-' . str_pad((string)($seq['next_id'] ?? 1), 4, '0', STR_PAD_LEFT);

        db_begin();
        $id = db_insert(
            "INSERT INTO agent_handovers (handover_no, agent_id, from_account_id, to_account_id, amount, status, submitted_at, notes)
             VALUES (?, ?, ?, ?, ?, 'pending', NOW(), ?)",
            'siiids',
            [$handoverNo, (int)$actor['id'], $fromAccountId, $toAccountId, $amount, $notes ?: null]
        );
        audit_log('handover.submit', 'agent_handovers', $id, null, [
            'handover_no' => $handoverNo,
            'amount' => $amount,
            'to_account_id' => $toAccountId,
        ], (int)$actor['id']);
        db_commit();

        json_response(['ok' => true, 'id' => $id, 'handover_no' => $handoverNo, 'message' => "Handover {$handoverNo} submitted for verification."], 201);
    }

    if ($action === 'verify_handover') {
        if (!has_role(['admin', 'manager', 'accountant'])) {
            json_response(['ok' => false, 'error' => 'Insufficient permissions.'], 403);
        }

        $handoverId = (int)($input['id'] ?? 0);
        if ($handoverId <= 0) {
            json_response(['ok' => false, 'error' => 'Invalid handover ID.'], 422);
        }

        db_begin();
        $h = db_fetch_one("SELECT * FROM agent_handovers WHERE id = ? FOR UPDATE", 'i', [$handoverId]);
        if (!$h || $h['status'] !== 'pending') {
            db_rollback();
            json_response(['ok' => false, 'error' => 'Pending handover not found.'], 404);
        }

        $amt = round((float)$h['amount'], 2);
        $fromAcc = db_fetch_one("SELECT id, current_balance, name FROM cash_accounts WHERE id = ? FOR UPDATE", 'i', [(int)$h['from_account_id']]);
        $toAcc = db_fetch_one("SELECT id, current_balance, name FROM cash_accounts WHERE id = ? FOR UPDATE", 'i', [(int)$h['to_account_id']]);

        if (!$fromAcc || !$toAcc || (float)$fromAcc['current_balance'] < $amt) {
            db_rollback();
            json_response(['ok' => false, 'error' => 'Insufficient agent float balance for verification.'], 422);
        }

        db_query("UPDATE cash_accounts SET current_balance = current_balance - ? WHERE id = ?", 'di', [$amt, (int)$fromAcc['id']]);
        db_query("UPDATE cash_accounts SET current_balance = current_balance + ? WHERE id = ?", 'di', [$amt, (int)$toAcc['id']]);

        db_insert(
            "INSERT INTO cash_transactions (cash_account_id, tx_type, amount, direction, reference_type, reference_id, description, created_by)
             VALUES (?, 'handover_out', ?, 'out', 'agent_handovers', ?, ?, ?)",
            'idisi',
            [(int)$fromAcc['id'], $amt, $handoverId, "Handover {$h['handover_no']} to {$toAcc['name']}", (int)$actor['id']]
        );
        db_insert(
            "INSERT INTO cash_transactions (cash_account_id, tx_type, amount, direction, reference_type, reference_id, description, created_by)
             VALUES (?, 'handover_in', ?, 'in', 'agent_handovers', ?, ?, ?)",
            'idisi',
            [(int)$toAcc['id'], $amt, $handoverId, "Handover {$h['handover_no']} from {$fromAcc['name']}", (int)$actor['id']]
        );

        db_query(
            "UPDATE agent_handovers SET status = 'verified', received_by = ?, verified_at = NOW() WHERE id = ?",
            'ii',
            [(int)$actor['id'], $handoverId]
        );
        db_insert(
            "INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)",
            'iss',
            [(int)$h['agent_id'], 'Handover Verified', "Your handover {$h['handover_no']} of " . format_pkr($amt) . " has been verified."]
        );
        audit_log('handover.verify', 'agent_handovers', $handoverId, ['status' => 'pending'], ['status' => 'verified'], (int)$actor['id']);
        db_commit();

        json_response(['ok' => true, 'message' => "Handover {$h['handover_no']} verified and cash reconciled."]);
    }

    if ($action === 'reject_handover') {
        if (!has_role(['admin', 'manager', 'accountant'])) {
            json_response(['ok' => false, 'error' => 'Insufficient permissions.'], 403);
        }

        $handoverId = (int)($input['id'] ?? 0);
        $reason = trim((string)($input['reason'] ?? ''));
        if ($handoverId <= 0 || $reason === '') {
            json_response(['ok' => false, 'error' => 'Handover ID and rejection reason are required.'], 422);
        }

        db_begin();
        $h = db_fetch_one("SELECT * FROM agent_handovers WHERE id = ? FOR UPDATE", 'i', [$handoverId]);
        if (!$h || $h['status'] !== 'pending') {
            db_rollback();
            json_response(['ok' => false, 'error' => 'Pending handover not found.'], 404);
        }

        db_query(
            "UPDATE agent_handovers SET status = 'rejected', received_by = ?, verified_at = NOW(), rejection_reason = ? WHERE id = ?",
            'isi',
            [(int)$actor['id'], $reason, $handoverId]
        );
        db_insert(
            "INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)",
            'iss',
            [(int)$h['agent_id'], 'Handover Rejected', "Handover {$h['handover_no']} was rejected: {$reason}"]
        );
        audit_log('handover.reject', 'agent_handovers', $handoverId, ['status' => 'pending'], ['status' => 'rejected', 'reason' => $reason], (int)$actor['id']);
        db_commit();

        json_response(['ok' => true, 'message' => "Handover {$h['handover_no']} rejected."]);
    }

    if ($action === 'create_account') {
        if (!has_role(['admin', 'accountant'])) {
            json_response(['ok' => false, 'error' => 'Only Admin or Accountant can create cash accounts.'], 403);
        }

        $name = trim((string)($input['name'] ?? ''));
        $type = (string)($input['account_type'] ?? '');
        if ($name === '' || !in_array($type, ['cash_in_hand', 'bank', 'mobile_wallet'], true)) {
            json_response(['ok' => false, 'error' => 'Valid account name and type are required.'], 422);
        }

        $id = db_insert(
            "INSERT INTO cash_accounts (name, account_type, current_balance, is_active) VALUES (?, ?, 0.00, 1)",
            'ss',
            [$name, $type]
        );
        audit_log('cash_account.create', 'cash_accounts', $id, null, ['name' => $name, 'account_type' => $type], (int)$actor['id']);
        json_response(['ok' => true, 'id' => $id, 'message' => 'Cash account created.'], 201);
    }

    json_response(['ok' => false, 'error' => 'Unsupported action.'], 400);
} catch (Throwable $e) {
    try { db_rollback(); } catch (Throwable) {}
    error_log('api/handovers.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'An internal error occurred.'], 500);
}
