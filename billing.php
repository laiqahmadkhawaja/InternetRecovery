<?php
/**
 * Monthly Billing & Pending vs. Paid Sheet ("Paper" View)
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

$sql = "SELECT i.*, c.account_no, c.full_name, c.phone, c.address,
               a.name AS area_name, p.name AS package_name,
               (i.amount - i.paid_amount) AS balance_due
        FROM invoices i
        INNER JOIN customers c ON c.id = i.customer_id
        INNER JOIN areas a ON a.id = c.area_id
        INNER JOIN packages p ON p.id = i.package_id
        WHERE i.billing_month = ? AND i.status != 'void'";
$types = 's';
$params = [$month];

if ($areaFilter > 0) {
    $sql .= " AND c.area_id = ?";
    $types .= 'i';
    $params[] = $areaFilter;
}
if ($statusFilter === 'pending') {
    $sql .= " AND i.status IN ('unpaid','partial')";
} elseif ($statusFilter === 'paid') {
    $sql .= " AND i.status = 'paid'";
}
$sql .= " ORDER BY a.name ASC, c.full_name ASC";
$invoices = db_fetch_all($sql, $types, $params);

$totalBilled = 0.0;
$totalPaid = 0.0;
$totalPending = 0.0;
foreach ($invoices as $inv) {
    $totalBilled += (float)$inv['amount'];
    $totalPaid += (float)$inv['paid_amount'];
    $totalPending += max(0.0, (float)$inv['balance_due']);
}

$pageTitle = 'Monthly Billing & Recovery Sheet';
$activeNav = 'billing';
require __DIR__ . '/includes/header.php';
?>

<style>
@media print {
  .irms-sidebar, .irms-topbar, .irms-mobile-nav, .no-print { display: none !important; }
  .irms-main { margin-left: 0 !important; padding: 0 !important; }
  .irms-content { padding: 0 !important; }
  .irms-card { border: none !important; box-shadow: none !important; }
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
  <form method="get" class="d-flex flex-wrap gap-2 align-items-center">
    <input type="month" name="month" value="<?= e($month) ?>" class="form-control form-control-sm" style="width:160px;">
    <select name="area_id" class="form-select form-select-sm" style="width:160px;">
      <option value="">All Areas</option>
      <?php foreach ($areas as $a): ?>
        <option value="<?= (int)$a['id'] ?>" <?= $areaFilter === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="status" class="form-select form-select-sm" style="width:150px;">
      <option value="">All (Paid &amp; Pending)</option>
      <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending Only</option>
      <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : '' ?>>Paid Only</option>
    </select>
    <button type="submit" class="btn btn-sm btn-outline-primary">View</button>
  </form>

  <div class="d-flex gap-2">
    <button type="button" onclick="window.irmsPrint ? window.irmsPrint() : window.print()" class="btn btn-sm btn-outline-secondary">
      <i class="bi bi-printer me-1"></i> Print Sheet
    </button>
    <button type="button" id="generateBillsBtn" class="btn btn-sm btn-primary fw-semibold">
      <i class="bi bi-lightning-charge-fill me-1"></i> Generate <?= e($month) ?> Bills
    </button>
  </div>
</div>

<div id="billingAlert" class="alert d-none py-2 small no-print"></div>

<div class="row g-3 mb-3">
  <div class="col-4">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Billed (<?= e($month) ?>)</div>
        <div class="irms-stat-value fs-5"><?= e(format_pkr($totalBilled)) ?></div>
      </div>
    </div>
  </div>
  <div class="col-4">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Received</div>
        <div class="irms-stat-value fs-5 text-success"><?= e(format_pkr($totalPaid)) ?></div>
      </div>
    </div>
  </div>
  <div class="col-4">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Pending</div>
        <div class="irms-stat-value fs-5 text-danger"><?= e(format_pkr($totalPending)) ?></div>
      </div>
    </div>
  </div>
</div>

<div class="irms-card">
  <div class="irms-card-header">
    <div>
      <h2 class="h6 mb-0 fw-bold">Recovery Sheet &mdash; <?= e($month) ?></h2>
      <div class="small text-muted">Complete list of paid and pending customer fees</div>
    </div>
    <span class="badge bg-light text-dark border"><?= count($invoices) ?> Bills</span>
  </div>
  <div class="irms-card-body p-0">
    <?php if (empty($invoices)): ?>
      <div class="p-4 text-center text-muted">
        No invoices generated for <?= e($month) ?> yet. Click <strong>Generate <?= e($month) ?> Bills</strong> above.
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="ps-3">Customer</th>
              <th>Area / Package</th>
              <th class="text-end">Bill Fee</th>
              <th class="text-end">Paid</th>
              <th class="text-end">Pending</th>
              <th>Status</th>
              <th class="text-end pe-3 no-print">Action</th>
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
                <td class="ps-3">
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
                <td class="text-end small"><?= e(format_pkr($inv['amount'])) ?></td>
                <td class="text-end small text-success fw-semibold"><?= e(format_pkr($inv['paid_amount'])) ?></td>
                <td class="text-end small <?= (float)$inv['balance_due'] > 0 ? 'text-danger fw-bold' : 'text-muted' ?>">
                  <?= e(format_pkr($inv['balance_due'])) ?>
                </td>
                <td>
                  <span class="badge bg-<?= $stBadge ?> bg-opacity-10 text-<?= $stBadge ?> text-capitalize">
                    <?= e($inv['status']) ?>
                  </span>
                </td>
                <td class="text-end pe-3 no-print">
                  <a href="<?= e(url('customer_view.php?id=' . (int)$inv['customer_id'])) ?>" class="btn btn-sm btn-outline-primary">
                    <?= (float)$inv['balance_due'] > 0 ? 'Collect' : 'Ledger' ?>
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
