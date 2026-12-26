<?php
/**
 * Field Recovery Agent Customer Search & Directory API
 * Respects `agent_hide_total_counts` (no total customer count exposed to agents).
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

$user = api_require_role(['agent', 'admin', 'manager']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$q = trim((string)($_GET['q'] ?? ''));
$mode = (string)($_GET['mode'] ?? 'search'); // 'search' or 'assigned'
$hideTotals = get_setting('agent_hide_total_counts', '1') === '1';

// Check if agent has explicit assignments; if mode === 'assigned', filter strictly to assigned
$sql = "SELECT c.id, c.account_no, c.full_name, c.phone, c.address, c.connection_status,
               c.advance_balance, a.name AS area_name, p.name AS package_name, p.speed_label,
               COALESCE(c.custom_price, p.monthly_price) AS monthly_fee,
               COALESCE((SELECT SUM(i.amount - i.paid_amount)
                         FROM invoices i
                         WHERE i.customer_id = c.id AND i.status IN ('unpaid','partial')), 0) AS pending_amount,
               CASE WHEN aca.id IS NOT NULL THEN 1 ELSE 0 END AS is_assigned_to_me
        FROM customers c
        INNER JOIN areas a ON a.id = c.area_id
        INNER JOIN packages p ON p.id = c.package_id
        LEFT JOIN agent_customer_assignments aca
               ON aca.customer_id = c.id AND aca.agent_id = ? AND aca.is_active = 1
        WHERE c.is_active = 1";
$types = 'i';
$params = [(int)$user['id']];

if ($mode === 'assigned') {
    $sql .= " AND aca.id IS NOT NULL";
} elseif ($q === '' && $user['role'] === 'agent') {
    // When no search query is typed yet, show assigned customers first (or empty prompt if hideTotals)
    $sql .= " AND aca.id IS NOT NULL";
}

if ($q !== '') {
    $like = '%' . $q . '%';
    $sql .= " AND (c.full_name LIKE ? OR c.phone LIKE ? OR c.account_no LIKE ?)";
    $types .= 'sss';
    array_push($params, $like, $like, $like);
}

$sql .= " ORDER BY is_assigned_to_me DESC, c.full_name ASC LIMIT 30";
$rows = db_fetch_all($sql, $types, $params);

json_response([
    'ok' => true,
    'hide_totals' => $hideTotals,
    'customers' => $rows,
]);
