<?php
/**
 * Payments API (Collection & Reversals)
 * Collect: admin, manager, accountant, agent
 * Reverse: admin, accountant
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/finance.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$actor = api_require_role(['admin', 'manager', 'accountant', 'agent']);
require_csrf(true);

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = (string)($input['action'] ?? 'collect');

try {
    if ($action === 'collect') {
        $res = record_payment($input, $actor);
        json_response([
            'ok' => true,
            'duplicate' => $res['duplicate'],
            'payment_id' => $res['payment_id'],
            'receipt_no' => $res['receipt_no'],
            'amount' => $res['amount'],
            'message' => $res['duplicate']
                ? "Payment already recorded ({$res['receipt_no']})."
                : "Payment collected! Receipt: {$res['receipt_no']}.",
        ], $res['duplicate'] ? 200 : 201);
    }

    if ($action === 'reverse') {
        if (!has_role(['admin', 'accountant'])) {
            json_response(['ok' => false, 'error' => 'Only Admin or Accountant can reverse payments.'], 403);
        }
        $paymentId = (int)($input['payment_id'] ?? 0);
        $reason = trim((string)($input['reason'] ?? ''));
        reverse_payment($paymentId, $reason, $actor);
        json_response(['ok' => true, 'message' => 'Payment reversed with compensating ledger entry.']);
    }

    json_response(['ok' => false, 'error' => 'Unsupported action.'], 400);
} catch (InvalidArgumentException $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (RuntimeException $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    error_log('api/payments.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'An internal error occurred while processing payment.'], 500);
}
