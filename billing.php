<?php
/**
 * Monthly Billing & Recovery Sheet (Fintech SaaS UI + DataTables + Arrears/Advance Carry-Forward)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/finance.php';

$user = require_role(['admin', 'manager', 'accountant']);

$month = trim((string)($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = date('Y-m');
}
$areaFilter = (int)($_GET['area_id'] ?? 0);
$statusFilter = trim((string)($_GET['status'] ?? ''));

$areas = db_fetch_all("SELECT id, name FROM areas WHERE is_active = 1 ORDER BY name ASC");

$sql = "SELECT i.*, c.account_no, c.full_name, c.phone, c.address, c.advance_balance,
               a.name AS area_name, p.name AS package_name, p.speed_label,
               (i.amount - i.paid_amount) AS current_due,
               COALESCE((SELECT SUM(prev.amount - prev.paid_amount)
                         FROM invoices prev
                         WHERE prev.customer_id = c.id
                           AND prev.billing_month < ?
                           AND prev.status IN ('unpaid','partial')), 0) AS prev_arrears
        FROM invoices i
        INNER JOIN customers c ON c.id = i.customer_id
        INNER JOIN areas a ON a.id = c.area_id
        INNER JOIN packages p ON p.id = i.package_id
        WHERE i.billing_month = ? AND i.status != 'void'";
$types = 'ss';
$params = [$month, $month];

if ($areaFilter > 0) {
    $sql .= " AND c.area_id = ?";
    $types .= 'i';
    $params[] = $areaFilter;
}
if ($statusFilter === 'pending') {
    $sql .= " AND (i.status IN ('unpaid','partial') OR EXISTS (SELECT 1 FROM invoices prev2 WHERE prev2.customer_id = c.id AND prev2.billing_month < ? AND prev2.status IN ('unpaid','partial')))";
    $types .= 's';
    $params[] = $month;
} elseif ($statusFilter === 'paid') {
    $sql .= " AND i.status = 'paid'";
}
$sql .= " ORDER BY a.name ASC, c.full_name ASC";
$invoices = db_fetch_all($sql, $types, $params);

$totalBilled = 0.0;
$totalPrevArrears = 0.0;
$totalPaid = 0.0;
$totalNetDue = 0.0;
$paidCount = 0;
$pendingCount = 0;

foreach ($invoices as &$inv) {
    $curDue = max(0.0, (float)$inv['current_due']);
    $prevArr = max(0.0, (float)$inv['prev_arrears']);
    $inv['total_payable'] = round($curDue + $prevArr, 2);

    $totalBilled += (float)$inv['amount'];
    $totalPrevArrears += $prevArr;
    $totalPaid += (float)$inv['paid_amount'];
    $totalNetDue += $inv['total_payable'];

    if ($inv['total_payable'] <= 0) {
        $paidCount++;
    } else {
        $pendingCount++;
    }
}
unset($inv);

$pageTitle = 'Monthly Billing & Recovery Sheet';
$activeNav = 'billing';
require __DIR__ . '/includes/header.php';
?>

<style>
@media print {
  .irms-sidebar, .irms-topbar, .irms-mobile-nav, .no-print,
  .dt-search, .dt-length, .dt-info, .dt-paging { display: none !important; }
  .irms-main { margin-left: 0 !important; padding: 0 !important; }
  .irms-content { padding: 0 !important; }
  .irms-card { border: none !important; box-shadow: none !important; }
}
</style>

<!-- Top Action Bar -->
<div class="irms-card mb-4 no-print" style="background: linear-gradient(135deg, #0A192F 0%, #1E3A8A 100%); color:#fff; border:none;">
  <div class="irms-card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <div class="small text-white-50 text-uppercase fw-semibold">Monthly Billing Engine</div>
      <h2 class="h5 fw-bold mb-1">Recovery Sheet &mdash; <?= e(date('F Y', strtotime($month . '-01'))) ?></h2>
      <div class="small text-white-50">
        Previous unpaid arrears carry forward automatically &middot; Advance balances auto-deduct on bill generation
      </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <button type="button" onclick="window.irmsExportCsv('table.irms-datatable', 'recovery-sheet-<?= e($month) ?>.csv')" class="btn btn-outline-light btn-sm fw-semibold">
        <i class="bi bi-file-earmark-spreadsheet me-1"></i> Excel (CSV)
      </button>
      <button type="button" onclick="window.irmsPrint ? window.irmsPrint() : window.print()" class="btn btn-light btn-sm fw-semibold">
        <i class="bi bi-printer me-1"></i> Print Sheet
      </button>
      <button type="button" id="generateBillsBtn" class="btn btn-primary btn-sm fw-semibold border border-white border-opacity-25">
        <i class="bi bi-lightning-charge-fill me-1"></i> Generate <?= e($month) ?> Bills
      </button>
    </div>
  </div>
</div>

<!-- Filters -->
<div class="irms-card mb-3 no-print">
  <div class="irms-card-body py-2">
    <form method="get" class="row g-2 align-items-center">
      <div class="col-auto">
        <label class="small fw-semibold text-muted me-1">Month:</label>
        <input type="month" name="month" value="<?= e($month) ?>" class="form-control form-control-sm d-inline-block" style="width:155px;">
      </div>
      <div class="col-auto">
        <select name="area_id" class="form-select form-select-sm" style="width:165px;">
          <option value="">All Service Areas</option>
          <?php foreach ($areas as $a): ?>
            <option value="<?= (int)$a['id'] ?>" <?= $areaFilter === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-auto">
        <select name="status" class="form-select form-select-sm" style="width:165px;">
          <option value="">All (<?= count($invoices) ?>)</option>
          <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending Only</option>
          <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : '' ?>>Paid Only</option>
        </select>
      </div>
      <div class="col-auto">
        <button type="submit" class="btn btn-sm btn-primary px-3">Apply</button>
      </div>
    </form>
  </div>
</div>

<div id="billingAlert" class="alert d-none py-2 small no-print"></div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Current Month Billed</div>
        <div class="irms-stat-value fs-5"><?= e(format_pkr($totalBilled)) ?></div>
        <div class="small text-muted mt-1"><?= count($invoices) ?> invoice(s)</div>
      </div>
      <span class="irms-stat-icon bg-primary bg-opacity-10 text-primary"><i class="bi bi-receipt"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Previous Arrears</div>
        <div class="irms-stat-value fs-5 text-warning"><?= e(format_pkr($totalPrevArrears)) ?></div>
        <div class="small text-muted mt-1">Carried forward</div>
      </div>
      <span class="irms-stat-icon bg-warning bg-opacity-10 text-warning"><i class="bi bi-clock-history"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Received (<?= e($month) ?>)</div>
        <div class="irms-stat-value fs-5 text-success"><?= e(format_pkr($totalPaid)) ?></div>
        <div class="small text-muted mt-1"><?= $paidCount ?> cleared</div>
      </div>
      <span class="irms-stat-icon bg-success bg-opacity-10 text-success"><i class="bi bi-check-circle-fill"></i></span>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Total Pending Due</div>
        <div class="irms-stat-value fs-5 text-danger"><?= e(format_pkr($totalNetDue)) ?></div>
        <div class="small text-muted mt-1"><?= $pendingCount ?> customer(s) due</div>
      </div>
      <span class="irms-stat-icon bg-danger bg-opacity-10 text-danger"><i class="bi bi-exclamation-triangle-fill"></i></span>
    </div>
  </div>
</div>

<!-- Recovery Table (DataTable) -->
<div class="irms-card">
  <div class="irms-card-header">
    <div>
      <h3 class="h6 mb-0 fw-bold">Customer Billing &amp; Recovery Register &mdash; <?= e($month) ?></h3>
      <div class="small text-muted">Complete breakdown of arrears, current fee, payments, advance, and remaining balance</div>
    </div>
    <span class="badge bg-light text-dark border"><?= count($invoices) ?> Records</span>
  </div>
  <div class="irms-card-body p-0">
    <?php if (empty($invoices)): ?>
      <div class="p-5 text-center text-muted">
        <i class="bi bi-receipt-cutoff fs-1 d-block mb-2 text-primary opacity-50"></i>
        No invoices generated for <strong><?= e($month) ?></strong> yet. Click <strong>Generate <?= e($month) ?> Bills</strong> above.
      </div>
    <?php else: ?>
      <div class="table-responsive p-3">
        <table class="table table-hover align-middle mb-0 irms-datatable">
          <thead class="table-light">
            <tr>
              <th>Customer</th>
              <th>Area / Package</th>
              <th class="text-end">Prev. Arrears</th>
              <th class="text-end">Month Bill</th>
              <th class="text-end">Paid</th>
              <th class="text-end">Advance</th>
              <th class="text-end">Total Due</th>
              <th>Status</th>
              <th class="text-end no-print">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($invoices as $inv): ?>
              <?php
                $stBadge = match ($inv['status']) {
                    'paid' => 'success',
                    'partial' => 'warning',
                    default => 'danger',
                };
              ?>
              <tr>
                <td>
                  <div class="fw-semibold">
                    <a href="<?= e(url('customer_view.php?id=' . (int)$inv['customer_id'])) ?>" class="text-decoration-none">
                      <?= e($inv['full_name']) ?>
                    </a>
                  </div>
                  <div class="small text-muted"><?= e($inv['account_no']) ?> &middot; <?= e($inv['phone']) ?></div>
                </td>
                <td>
                  <div class="small fw-medium"><?= e($inv['area_name']) ?></div>
                  <div class="small text-muted"><?= e($inv['package_name']) ?></div>
                </td>
                <td class="text-end small <?= (float)$inv['prev_arrears'] > 0 ? 'text-warning fw-semibold' : 'text-muted' ?>">
                  <?= e(format_pkr($inv['prev_arrears'])) ?>
                </td>
                <td class="text-end small"><?= e(format_pkr($inv['amount'])) ?></td>
                <td class="text-end small text-success fw-semibold"><?= e(format_pkr($inv['paid_amount'])) ?></td>
                <td class="text-end small <?= (float)$inv['advance_balance'] > 0 ? 'text-info fw-semibold' : 'text-muted' ?>">
                  <?= e(format_pkr($inv['advance_balance'])) ?>
                </td>
                <td class="text-end small <?= $inv['total_payable'] > 0 ? 'text-danger fw-bold' : 'text-success fw-semibold' ?>">
                  <?= e(format_pkr($inv['total_payable'])) ?>
                </td>
                <td>
                  <span class="badge bg-<?= $stBadge ?> bg-opacity-10 text-<?= $stBadge ?> text-capitalize">
                    <?= e($inv['status']) ?>
                  </span>
                </td>
                <td class="text-end no-print">
                  <a href="<?= e(url('customer_view.php?id=' . (int)$inv['customer_id'])) ?>" class="btn btn-sm btn-outline-primary">
                    <?= $inv['total_payable'] > 0 ? 'Collect' : 'Ledger' ?>
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
document.getElementById('generateBillsBtn').addEventListener('click', async () => {
  if (!confirm('Generate monthly bills for all active customers for <?= e($month) ?>?')) return;
  const alertBox = document.getElementById('billingAlert');
  try {
    const res = await window.irmsFetch('api/billing.php', {
      method: 'POST',
      body: { action: 'generate', billing_month: '<?= e($month) ?>' },
    });
    alertBox.className = 'alert alert-success py-2 small no-print';
    alertBox.textContent = res.message;
    alertBox.classList.remove('d-none');
    setTimeout(() => window.location.reload(), 500);
  } catch (err) {
    alertBox.className = 'alert alert-danger py-2 small no-print';
    alertBox.textContent = err.message;
    alertBox.classList.remove('d-none');
  }
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
