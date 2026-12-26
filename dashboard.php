<?php
/**
 * Office Dashboard (Admin, Manager, Accountant)
 * Live database-backed metrics: Today's Collection, Month's Pending, Active Customers, Cash Balance.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/finance.php';

$user = require_role(['admin', 'manager', 'accountant']);
$currentMonth = date('Y-m');

$stats = [
    'today_collection' => (float)(db_fetch_one("SELECT COALESCE(SUM(amount), 0) AS s FROM payments WHERE status = 'posted' AND DATE(payment_date) = CURDATE()")['s'] ?? 0),
    'month_collection' => (float)(db_fetch_one("SELECT COALESCE(SUM(amount), 0) AS s FROM payments WHERE status = 'posted' AND DATE_FORMAT(payment_date, '%Y-%m') = ?", 's', [$currentMonth])['s'] ?? 0),
    'total_pending' => (float)(db_fetch_one("SELECT COALESCE(SUM(amount - paid_amount), 0) AS s FROM invoices WHERE status IN ('unpaid','partial')")['s'] ?? 0),
    'total_customers' => (int)(db_fetch_one("SELECT COUNT(*) AS c FROM customers WHERE is_active = 1")['c'] ?? 0),
    'active_connections' => (int)(db_fetch_one("SELECT COUNT(*) AS c FROM customers WHERE is_active = 1 AND connection_status = 'active'")['c'] ?? 0),
    'cash_balance' => (float)(db_fetch_one("SELECT COALESCE(SUM(current_balance), 0) AS s FROM cash_accounts WHERE is_active = 1")['s'] ?? 0),
];

$recentPayments = db_fetch_all(
    "SELECT p.id, p.receipt_no, p.amount, p.payment_method, p.payment_date, c.full_name AS customer_name, u.full_name AS collector_name
     FROM payments p
     INNER JOIN customers c ON c.id = p.customer_id
     INNER JOIN users u ON u.id = p.collected_by
     WHERE p.status = 'posted'
     ORDER BY p.id DESC LIMIT 8"
);

$packages = db_fetch_all("SELECT id, name, speed_label, monthly_price FROM packages WHERE is_active = 1 ORDER BY monthly_price ASC");

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Today's Collection</div>
        <div class="irms-stat-value fs-5 text-success"><?= e(format_pkr($stats['today_collection'])) ?></div>
        <div class="small text-muted mt-1">Month: <?= e(format_pkr($stats['month_collection'])) ?></div>
      </div>
      <span class="irms-stat-icon bg-success bg-opacity-10 text-success">
        <i class="bi bi-cash-coin"></i>
      </span>
    </div>
  </div>

  <div class="col-6 col-xl-3">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Pending Fees</div>
        <div class="irms-stat-value fs-5 text-danger"><?= e(format_pkr($stats['total_pending'])) ?></div>
        <div class="small text-muted mt-1"><a href="<?= e(url('billing.php?status=pending')) ?>" class="text-decoration-none">View Pending Sheet</a></div>
      </div>
      <span class="irms-stat-icon bg-danger bg-opacity-10 text-danger">
        <i class="bi bi-hourglass-split"></i>
      </span>
    </div>
  </div>

  <div class="col-6 col-xl-3">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Customers</div>
        <div class="irms-stat-value"><?= e((string)$stats['total_customers']) ?></div>
        <div class="small text-muted mt-1"><?= (int)$stats['active_connections'] ?> active connections</div>
      </div>
      <span class="irms-stat-icon bg-primary bg-opacity-10 text-primary">
        <i class="bi bi-people-fill"></i>
      </span>
    </div>
  </div>

  <div class="col-6 col-xl-3">
    <div class="irms-stat-card">
      <div>
        <div class="irms-stat-label">Total Cash Balance</div>
        <div class="irms-stat-value fs-5"><?= e(format_pkr($stats['cash_balance'])) ?></div>
      </div>
      <span class="irms-stat-icon bg-info bg-opacity-10 text-info">
        <i class="bi bi-wallet2"></i>
      </span>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="irms-card h-100">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold">Latest Collections</h2>
        <a href="<?= e(url('payments.php')) ?>" class="btn btn-sm btn-outline-primary">View All</a>
      </div>
      <div class="irms-card-body p-0">
        <?php if (empty($recentPayments)): ?>
          <div class="p-4 text-center text-muted">No payments collected yet.</div>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($recentPayments as $rp): ?>
              <a href="<?= e(url('receipt.php?id=' . (int)$rp['id'])) ?>" class="list-group-item list-group-item-action px-3 py-2 d-flex justify-content-between align-items-center">
                <div>
                  <div class="fw-semibold small"><?= e($rp['customer_name']) ?></div>
                  <div class="text-muted" style="font-size:11px;">
                    <?= e($rp['receipt_no']) ?> &middot; By <?= e($rp['collector_name']) ?> &middot; <?= e(format_dt($rp['payment_date'], 'd M, h:i A')) ?>
                  </div>
                </div>
                <span class="fw-bold text-success small"><?= e(format_pkr($rp['amount'])) ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="irms-card h-100">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold">Fixed Packages</h2>
        <span class="badge bg-light text-dark border"><?= count($packages) ?> Plans</span>
      </div>
      <div class="irms-card-body p-0">
        <?php if (empty($packages)): ?>
          <div class="p-4 text-center text-muted">No active packages configured yet.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th class="ps-3">Package</th>
                  <th>Speed</th>
                  <th class="text-end pe-3">Fee</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($packages as $pkg): ?>
                  <tr>
                    <td class="ps-3 fw-medium small"><?= e($pkg['name']) ?></td>
                    <td><span class="badge bg-primary bg-opacity-10 text-primary"><?= e($pkg['speed_label']) ?></span></td>
                    <td class="text-end pe-3 fw-semibold small"><?= e(format_pkr($pkg['monthly_price'])) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
