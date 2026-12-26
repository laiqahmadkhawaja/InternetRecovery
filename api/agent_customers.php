<?php
/**
 * Field Recovery Agent Customer Search API
 * - Search-only: returns [] when query is empty (never dumps all customers at once)
 * - Per-agent scope: 'assigned' (default) vs 'all' configured on users.customer_scope
 * - Respects `agent_hide_total_counts`
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

$user = api_require_role(['agent', 'admin', 'manager']);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$q = trim((string)($_GET['q'] ?? ''));
$hideTotals = get_setting('agent_hide_total_counts', '1') === '1';

// Search-only: do not list customers unless a search query is entered
if ($q === '') {
    json_response([
        'ok' => true,
        'hide_totals' => $hideTotals,
        'customers' => [],
    ]);
}

$scope = 'all';
if ($user['role'] === 'agent') {
    $uRow = db_fetch_one("SELECT customer_scope FROM users WHERE id = ? LIMIT 1", 'i', [(int)$user['id']]);
    $scope = ($uRow && ($uRow['customer_scope'] ?? 'assigned') === 'all') ? 'all' : 'assigned';
}

$like = '%' . $q . '%';
$sql = "SELECT c.id, c.account_no, c.full_name, c.phone, c.address, c.connection_status,
               c.advance_balance, a.name AS area_name, p.name AS package_name, p.speed_label,
               COALESCE(c.custom_price, p.monthly_price) AS monthly_fee,
               COALESCE((SELECT SUM(i.amount - i.paid_amount)
                         FROM invoices i
                         WHERE i.customer_id = c.id AND i.status IN ('unpaid','partial')), 0) AS pending_amount
        FROM customers c
        INNER JOIN areas a ON a.id = c.area_id
        INNER JOIN packages p ON p.id = c.package_id
        LEFT JOIN agent_customer_assignments aca
               ON aca.customer_id = c.id AND aca.agent_id = ? AND aca.is_active = 1
        WHERE c.is_active = 1";
$types = 'i';
$params = [(int)$user['id']];

if ($scope === 'assigned') {
    $sql .= " AND aca.id IS NOT NULL";
}

$sql .= " AND (c.full_name LIKE ? OR c.phone LIKE ? OR c.account_no LIKE ?)
          ORDER BY c.full_name ASC LIMIT 30";
$types .= 'sss';
array_push($params, $like, $like, $like);

$rows = db_fetch_all($sql, $types, $params);

json_response([
    'ok' => true,
    'hide_totals' => $hideTotals,
    'scope' => $scope,
    'customers' => $rows,
]);
