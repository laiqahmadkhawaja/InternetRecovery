<?php
/**
 * Financial Reports & Analytics (Chart.js)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/finance.php';

$user = require_role(['admin', 'manager', 'accountant']);
$month = trim((string)($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = date('Y-m');
}

// Daily collections for last 14 days
$dailyRows = db_fetch_all(
    "SELECT DATE(payment_date) AS pay_date, COALESCE(SUM(amount), 0) AS total
     FROM payments
     WHERE status = 'posted' AND payment_date >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
     GROUP BY DATE(payment_date)
     ORDER BY pay_date ASC"
);
$dailyLabels = array_column($dailyRows, 'pay_date');
$dailyTotals = array_map('floatval', array_column($dailyRows, 'total'));

// Area-wise billing summary for selected month
$areaRows = db_fetch_all(
    "SELECT a.name AS area_name,
            COALESCE(SUM(i.amount), 0) AS billed,
            COALESCE(SUM(i.paid_amount), 0) AS collected,
            COALESCE(SUM(i.amount - i.paid_amount), 0) AS pending
     FROM areas a
     LEFT JOIN customers c ON c.area_id = a.id
     LEFT JOIN invoices i ON i.customer_id = c.id AND i.billing_month = ? AND i.status != 'void'
     WHERE a.is_active = 1
     GROUP BY a.id, a.name
     ORDER BY a.name ASC",
    's',
    [$month]
);

// Agent collection summary for selected month
$agentRows = db_fetch_all(
    "SELECT u.full_name, COUNT(p.id) AS receipt_count, COALESCE(SUM(p.amount), 0) AS collected
     FROM users u
     LEFT JOIN payments p ON p.collected_by = u.id AND p.status = 'posted' AND DATE_FORMAT(p.payment_date, '%Y-%m') = ?
     WHERE u.role = 'agent' AND u.is_active = 1
     GROUP BY u.id, u.full_name
     ORDER BY collected DESC",
    's',
    [$month]
);

$pageTitle = 'Financial Reports';
$activeNav = 'reports';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <form method="get" class="d-flex gap-2 align-items-center">
    <input type="month" name="month" value="<?= e($month) ?>" class="form-control form-control-sm" style="width:160px;">
    <button type="submit" class="btn btn-sm btn-primary">Apply</button>
  </form>
  <button type="button" onclick="window.irmsPrint ? window.irmsPrint() : window.print()" class="btn btn-sm btn-outline-secondary">
    <i class="bi bi-printer me-1"></i> Print Report
  </button>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-7">
    <div class="irms-card h-100">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold">Daily Collections (Last 14 Days)</h2>
      </div>
      <div class="irms-card-body">
        <canvas id="dailyChart" height="140"></canvas>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="irms-card h-100">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold">Area-Wise Recovery (<?= e($month) ?>)</h2>
      </div>
      <div class="irms-card-body">
        <canvas id="areaChart" height="140"></canvas>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="irms-card">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Area Summary (<?= e($month) ?>)</h3>
      </div>
      <div class="irms-card-body p-0">
        <div class="table-responsive p-3">
          <table class="table table-sm align-middle mb-0 irms-datatable">
            <thead class="table-light">
              <tr>
                <th class="ps-3">Area</th>
                <th class="text-end">Billed</th>
                <th class="text-end">Collected</th>
                <th class="text-end pe-3">Pending</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($areaRows as $ar): ?>
                <tr>
                  <td class="ps-3 fw-medium small"><?= e($ar['area_name']) ?></td>
                  <td class="text-end small"><?= e(format_pkr($ar['billed'])) ?></td>
                  <td class="text-end small text-success fw-semibold"><?= e(format_pkr($ar['collected'])) ?></td>
                  <td class="text-end pe-3 small text-danger fw-semibold"><?= e(format_pkr($ar['pending'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="irms-card">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Agent Recovery Performance (<?= e($month) ?>)</h3>
      </div>
      <div class="irms-card-body p-0">
        <div class="table-responsive p-3">
          <table class="table table-sm align-middle mb-0 irms-datatable">
            <thead class="table-light">
              <tr>
                <th class="ps-3">Agent</th>
                <th class="text-end">Receipts</th>
                <th class="text-end pe-3">Total Collected</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($agentRows as $ag): ?>
                <tr>
                  <td class="ps-3 fw-medium small"><?= e($ag['full_name']) ?></td>
                  <td class="text-end small"><?= (int)$ag['receipt_count'] ?></td>
                  <td class="text-end pe-3 small text-success fw-bold"><?= e(format_pkr($ag['collected'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  new Chart(document.getElementById('dailyChart'), {
    type: 'bar',
    data: {
      labels: <?= json_encode($dailyLabels) ?>,
      datasets: [{
        label: 'PKR Collected',
        data: <?= json_encode($dailyTotals) ?>,
        backgroundColor: '#2563EB',
        borderRadius: 6,
      }]
    },
    options: { responsive: true, plugins: { legend: { display: false } } }
  });

  new Chart(document.getElementById('areaChart'), {
    type: 'bar',
    data: {
      labels: <?= json_encode(array_column($areaRows, 'area_name')) ?>,
      datasets: [
        { label: 'Collected', data: <?= json_encode(array_map('floatval', array_column($areaRows, 'collected'))) ?>, backgroundColor: '#10B981' },
        { label: 'Pending', data: <?= json_encode(array_map('floatval', array_column($areaRows, 'pending'))) ?>, backgroundColor: '#EF4444' }
      ]
    },
    options: { responsive: true, scales: { x: { stacked: true }, y: { stacked: true } } }
  });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
