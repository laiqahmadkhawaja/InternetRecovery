<?php
/**
 * End-of-Day (Daily Closing) Report
 * Complete daily summary: Collections, Agent Breakdown, Expenses, Salaries, Handovers & Visits.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/finance.php';

$user = require_role(['admin', 'manager', 'accountant']);
$date = trim((string)($_GET['date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}

// 1. Payments collected on $date
$payments = db_fetch_all(
    "SELECT p.*, c.account_no, c.full_name AS customer_name, a.name AS area_name, u.full_name AS collector_name
     FROM payments p
     INNER JOIN customers c ON c.id = p.customer_id
     INNER JOIN areas a ON a.id = c.area_id
     INNER JOIN users u ON u.id = p.collected_by
     WHERE p.status = 'posted' AND DATE(p.payment_date) = ?
     ORDER BY p.id DESC",
    's',
    [$date]
);

$totalCollected = 0.0;
$byMethod = ['cash' => 0.0, 'bank_transfer' => 0.0, 'jazzcash' => 0.0, 'easypaisa' => 0.0];
foreach ($payments as $p) {
    $amt = (float)$p['amount'];
    $totalCollected += $amt;
    $m = $p['payment_method'];
    if (isset($byMethod[$m])) {
        $byMethod[$m] += $amt;
    }
}

// 2. Agent-wise collection breakdown on $date
$agentSummary = db_fetch_all(
    "SELECT u.id, u.full_name,
            COUNT(p.id) AS receipt_count,
            COALESCE(SUM(p.amount), 0) AS collected,
            COALESCE((SELECT SUM(ah.amount) FROM agent_handovers ah
                      WHERE ah.agent_id = u.id AND ah.status = 'verified' AND DATE(ah.submitted_at) = ?), 0) AS handed_over,
            COALESCE((SELECT ca.current_balance FROM cash_accounts ca
                      WHERE ca.owner_user_id = u.id AND ca.account_type = 'agent_float' LIMIT 1), 0) AS current_float
     FROM users u
     LEFT JOIN payments p ON p.collected_by = u.id AND p.status = 'posted' AND DATE(p.payment_date) = ?
     WHERE u.role = 'agent' AND u.is_active = 1
     GROUP BY u.id, u.full_name
     ORDER BY collected DESC, u.full_name ASC",
    'ss',
    [$date, $date]
);

// 3. Expenses on $date
$expenses = db_fetch_all(
    "SELECT e.*, ca.name AS account_name, u.full_name AS created_by_name
     FROM expenses e
     INNER JOIN cash_accounts ca ON ca.id = e.cash_account_id
     INNER JOIN users u ON u.id = e.created_by
     WHERE e.status = 'posted' AND e.expense_date = ?
     ORDER BY e.id DESC",
    's',
    [$date]
);
$totalExpenses = array_sum(array_map(fn($r) => (float)$r['amount'], $expenses));

// 4. Salaries paid on $date
$salaries = db_fetch_all(
    "SELECT s.*, u.full_name AS staff_name, ca.name AS account_name
     FROM staff_salaries s
     INNER JOIN users u ON u.id = s.user_id
     INNER JOIN cash_accounts ca ON ca.id = s.cash_account_id
     WHERE s.status = 'posted' AND DATE(s.paid_at) = ?
     ORDER BY s.id DESC",
    's',
    [$date]
);
$totalSalaries = array_sum(array_map(fn($r) => (float)$r['amount'], $salaries));

// 5. Handovers submitted on $date
$handovers = db_fetch_all(
    "SELECT ah.*, ag.full_name AS agent_name, ta.name AS to_name
     FROM agent_handovers ah
     INNER JOIN users ag ON ag.id = ah.agent_id
     INNER JOIN cash_accounts ta ON ta.id = ah.to_account_id
     WHERE DATE(ah.submitted_at) = ?
     ORDER BY ah.id DESC",
    's',
    [$date]
);
$totalVerifiedHandovers = 0.0;
foreach ($handovers as $h) {
    if ($h['status'] === 'verified') {
        $totalVerifiedHandovers += (float)$h['amount'];
    }
}

// 6. Recovery Visits on $date
$visits = db_fetch_all(
    "SELECT rv.*, c.account_no, c.full_name AS customer_name, u.full_name AS agent_name
     FROM recovery_visits rv
     INNER JOIN customers c ON c.id = rv.customer_id
     INNER JOIN users u ON u.id = rv.agent_id
     WHERE DATE(rv.visited_at) = ?
     ORDER BY rv.id DESC",
    's',
    [$date]
);

$totalOutflow = $totalExpenses + $totalSalaries;
$netDayFlow = $totalCollected - $totalOutflow;

$pageTitle = 'Daily Closing Report';
$activeNav = 'daily_report';
require __DIR__ . '/includes/header.php';
?>

<style>
@media print {
  .irms-sidebar, .irms-topbar, .irms-mobile-nav, .no-print,
  .dt-search, .dt-length, .dt-info, .dt-paging { display: none !important; }
  .irms-main { margin-left: 0 !important; padding: 0 !important; }
  .irms-content { padding: 0 !important; }
  .print-only { display: block !important; }
}
.print-only { display: none; }
</style>

<!-- Header / Date Picker -->
<div class="irms-card mb-4 no-print" style="background: linear-gradient(135deg, #0A192F 0%, #1E3A8A 100%); color:#fff; border:none;">
  <div class="irms-card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <div class="small text-white-50 text-uppercase fw-semibold">End-of-Day Statement</div>
      <h2 class="h5 fw-bold mb-1">Daily Closing Report &mdash; <?= e(date('d M Y', strtotime($date))) ?></h2>
      <div class="small text-white-50">Complete breakdown of collections, agent floats, handovers, expenses, salaries &amp; field visits</div>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <form method="get" class="d-flex gap-2 align-items-center">
        <input type="date" name="date" value="<?= e($date) ?>" class="form-control form-control-sm" style="width:150px;">
        <button type="submit" class="btn btn-light btn-sm fw-semibold">Load Date</button>
      </form>
      <button type="button" onclick="window.irmsExportCsv('table.irms-datatable', 'daily-closing-<?= e($date) ?>.csv')" class="btn btn-outline-light btn-sm fw-semibold">
        <i class="bi bi-file-earmark-spreadsheet me-1"></i> Excel (CSV)
      </button>
      <button type="button" onclick="window.irmsPrint ? window.irmsPrint() : window.print()" class="btn btn-primary btn-sm fw-semibold border border-white border-opacity-25">
        <i class="bi bi-printer me-1"></i> Print Day Sheet
      </button>
    </div>
  </div>
</div>

<div class="print-only mb-3 text-center border-bottom pb-2">
  <h2 class="h5 fw-bold mb-0"><?= e(get_setting('isp_name', 'IRMS FiberNet ISP')) ?> &mdash; Daily Closing Report</h2>
  <div class="small text-muted">Date: <?= e(date('d M Y', strtotime($date))) ?> &middot; Generated by <?= e($user['full_name']) ?></div>
</div>

<!-- Top KPI Summary -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Total Collections</div>
        <div class="irms-stat-value fs-5 text-success"><?= e(format_pkr($totalCollected)) ?></div>
        <div class="small text-muted mt-1"><?= count($payments) ?> receipt(s)</div>
      </div>
      <span class="irms-stat-icon bg-success bg-opacity-10 text-success"><i class="bi bi-cash-coin"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Expenses + Salaries</div>
        <div class="irms-stat-value fs-5 text-danger"><?= e(format_pkr($totalOutflow)) ?></div>
        <div class="small text-muted mt-1">Exp: <?= e(format_pkr($totalExpenses)) ?> &middot; Sal: <?= e(format_pkr($totalSalaries)) ?></div>
      </div>
      <span class="irms-stat-icon bg-danger bg-opacity-10 text-danger"><i class="bi bi-credit-card-2-back-fill"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Net Day Balance</div>
        <div class="irms-stat-value fs-5 <?= $netDayFlow >= 0 ? 'text-primary' : 'text-danger' ?>"><?= e(format_pkr($netDayFlow)) ?></div>
        <div class="small text-muted mt-1">Cash: <?= e(format_pkr($byMethod['cash'])) ?></div>
      </div>
      <span class="irms-stat-icon bg-primary bg-opacity-10 text-primary"><i class="bi bi-calculator-fill"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Verified Handovers</div>
        <div class="irms-stat-value fs-5 text-info"><?= e(format_pkr($totalVerifiedHandovers)) ?></div>
        <div class="small text-muted mt-1"><?= count($visits) ?> field visit(s)</div>
      </div>
      <span class="irms-stat-icon bg-info bg-opacity-10 text-info"><i class="bi bi-safe2-fill"></i></span>
    </div>
  </div>
</div>

<!-- Agent-Wise Summary + Payment Method Breakdown -->
<div class="row g-4 mb-4">
  <div class="col-lg-8">
    <div class="irms-card h-100">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Agent-Wise Daily Summary</h3>
      </div>
      <div class="irms-card-body p-0">
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="ps-3">Recovery Agent</th>
                <th class="text-end">Receipts</th>
                <th class="text-end">Collected</th>
                <th class="text-end">Handed Over</th>
                <th class="text-end pe-3">Cash Float</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($agentSummary as $ag): ?>
                <tr>
                  <td class="ps-3 fw-medium small"><?= e($ag['full_name']) ?></td>
                  <td class="text-end small"><?= (int)$ag['receipt_count'] ?></td>
                  <td class="text-end small text-success fw-semibold"><?= e(format_pkr($ag['collected'])) ?></td>
                  <td class="text-end small text-primary"><?= e(format_pkr($ag['handed_over'])) ?></td>
                  <td class="text-end pe-3 small fw-bold"><?= e(format_pkr($ag['current_float'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="irms-card h-100">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Collections by Method</h3>
      </div>
      <div class="irms-card-body">
        <div class="d-flex justify-content-between py-2 border-bottom small">
          <span class="text-muted">Cash</span>
          <span class="fw-bold"><?= e(format_pkr($byMethod['cash'])) ?></span>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom small">
          <span class="text-muted">JazzCash</span>
          <span class="fw-bold"><?= e(format_pkr($byMethod['jazzcash'])) ?></span>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom small">
          <span class="text-muted">Easypaisa</span>
          <span class="fw-bold"><?= e(format_pkr($byMethod['easypaisa'])) ?></span>
        </div>
        <div class="d-flex justify-content-between py-2 small">
          <span class="text-muted">Bank Transfer</span>
          <span class="fw-bold"><?= e(format_pkr($byMethod['bank_transfer'])) ?></span>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Detailed Payments Table -->
<div class="irms-card mb-4">
  <div class="irms-card-header">
    <h3 class="h6 mb-0 fw-bold">All Payments Collected (<?= count($payments) ?>)</h3>
  </div>
  <div class="irms-card-body p-0">
    <?php if (empty($payments)): ?>
      <div class="p-4 text-center text-muted small">No payments collected on <?= e($date) ?>.</div>
    <?php else: ?>
      <div class="table-responsive p-3">
        <table class="table table-sm table-hover align-middle mb-0 irms-datatable">
          <thead class="table-light">
            <tr>
              <th>Receipt #</th>
              <th>Customer</th>
              <th>Area</th>
              <th>Collector</th>
              <th>Method</th>
              <th class="text-end">Amount</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($payments as $p): ?>
              <tr>
                <td class="small">
                  <a href="<?= e(url('receipt.php?id=' . (int)$p['id'])) ?>" class="fw-semibold text-decoration-none"><?= e($p['receipt_no']) ?></a>
                  <div class="text-muted" style="font-size:11px;"><?= e(format_dt($p['payment_date'], 'h:i A')) ?></div>
                </td>
                <td class="small">
                  <div class="fw-medium"><?= e($p['customer_name']) ?></div>
                  <div class="text-muted" style="font-size:11px;"><?= e($p['account_no']) ?></div>
                </td>
                <td class="small"><?= e($p['area_name']) ?></td>
                <td class="small"><?= e($p['collector_name']) ?></td>
                <td class="small text-capitalize"><?= e(str_replace('_', ' ', $p['payment_method'])) ?></td>
                <td class="text-end fw-bold text-success small"><?= e(format_pkr($p['amount'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Expenses, Salaries & Visits -->
<div class="row g-4 mb-4">
  <div class="col-lg-6">
    <div class="irms-card h-100">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Expenses &amp; Salaries Paid</h3>
      </div>
      <div class="irms-card-body p-0">
        <?php if (empty($expenses) && empty($salaries)): ?>
          <div class="p-4 text-center text-muted small">No expenses or salaries paid on <?= e($date) ?>.</div>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($expenses as $ex): ?>
              <div class="list-group-item px-3 py-2 d-flex justify-content-between align-items-center small">
                <div>
                  <div class="fw-medium"><?= e($ex['title']) ?> <span class="badge bg-light text-dark border"><?= e($ex['category']) ?></span></div>
                  <div class="text-muted" style="font-size:11px;"><?= e($ex['expense_no']) ?> &middot; <?= e($ex['account_name']) ?></div>
                </div>
                <span class="fw-bold text-danger"><?= e(format_pkr($ex['amount'])) ?></span>
              </div>
            <?php endforeach; ?>
            <?php foreach ($salaries as $sa): ?>
              <div class="list-group-item px-3 py-2 d-flex justify-content-between align-items-center small">
                <div>
                  <div class="fw-medium">Salary: <?= e($sa['staff_name']) ?></div>
                  <div class="text-muted" style="font-size:11px;"><?= e($sa['salary_no']) ?> &middot; <?= e($sa['account_name']) ?></div>
                </div>
                <span class="fw-bold text-danger"><?= e(format_pkr($sa['amount'])) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="irms-card h-100">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Field Recovery Visits (<?= count($visits) ?>)</h3>
      </div>
      <div class="irms-card-body p-0">
        <?php if (empty($visits)): ?>
          <div class="p-4 text-center text-muted small">No recovery visits logged on <?= e($date) ?>.</div>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($visits as $v): ?>
              <div class="list-group-item px-3 py-2 d-flex justify-content-between align-items-center small">
                <div>
                  <div class="fw-medium"><?= e($v['customer_name']) ?> (<?= e($v['account_no']) ?>)</div>
                  <div class="text-muted" style="font-size:11px;">
                    By <?= e($v['agent_name']) ?>
                    <?= $v['remarks'] ? ' &middot; ' . e($v['remarks']) : '' ?>
                  </div>
                </div>
                <span class="badge bg-primary bg-opacity-10 text-primary text-capitalize"><?= e(str_replace('_', ' ', $v['visit_status'])) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="print-only mt-5 pt-4">
  <div class="row text-center small">
    <div class="col-6">
      <div class="border-top d-inline-block px-5 pt-2">Prepared By (Accountant)</div>
    </div>
    <div class="col-6">
      <div class="border-top d-inline-block px-5 pt-2">Verified By (Manager / Admin)</div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
