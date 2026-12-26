<?php
/**
 * Monthly Billing API (Admin, Manager, Accountant)
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/finance.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$actor = api_require_role(['admin', 'manager', 'accountant']);
require_csrf(true);

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = (string)($input['action'] ?? '');
$month = trim((string)($input['billing_month'] ?? date('Y-m')));

try {
    if ($action === 'generate') {
        $res = generate_monthly_bills($month, (int)$actor['id']);
        json_response([
            'ok' => true,
            'created_count' => $res['created_count'],
            'total_billed' => $res['total_billed'],
            'message' => "Generated {$res['created_count']} invoice(s) totaling " . format_pkr($res['total_billed']) . ".",
        ]);
    }

    json_response(['ok' => false, 'error' => 'Unsupported action.'], 400);
} catch (InvalidArgumentException $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('api/billing.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Failed to generate monthly bills.'], 500);
}
