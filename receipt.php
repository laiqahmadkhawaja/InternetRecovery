<?php
/**
 * Printable Digital Receipt
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/finance.php';

$user = require_login();
$paymentId = (int)($_GET['id'] ?? 0);

if ($paymentId <= 0) {
    redirect('index.php');
}

$payment = db_fetch_one(
    "SELECT p.*, c.account_no, c.full_name AS customer_name, c.phone AS customer_phone, c.address AS customer_address,
            a.name AS area_name, pkg.name AS package_name, u.full_name AS collector_name
     FROM payments p
     INNER JOIN customers c ON c.id = p.customer_id
     INNER JOIN areas a ON a.id = c.area_id
     INNER JOIN packages pkg ON pkg.id = c.package_id
     INNER JOIN users u ON u.id = p.collected_by
     WHERE p.id = ? LIMIT 1",
    'i',
    [$paymentId]
);

if (!$payment) {
    set_flash('warning', 'Receipt not found.');
    redirect('index.php');
}

// Agents can only view receipts they collected
if ($user['role'] === 'agent' && (int)$payment['collected_by'] !== (int)$user['id']) {
    http_response_code(403);
    redirect('agent/index.php');
}

$allocs = db_fetch_all(
    "SELECT pa.*, i.invoice_no, i.billing_month
     FROM payment_allocations pa
     LEFT JOIN invoices i ON i.id = pa.invoice_id
     WHERE pa.payment_id = ?",
    'i',
    [$paymentId]
);

$ispName = get_setting('isp_name', 'IRMS FiberNet ISP');
$backUrl = $user['role'] === 'agent' ? 'agent/customer.php?id=' . (int)$payment['customer_id'] : 'payments.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Receipt <?= e($payment['receipt_no']) ?> | <?= e($ispName) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    body { background: #F1F5F9; font-family: 'Inter', -apple-system, sans-serif; }
    .receipt-card { max-width: 440px; margin: 24px auto; background: #fff; border-radius: 14px; border: 1px solid #E2E8F0; overflow: hidden; }
    .receipt-head { background: #0A192F; color: #fff; padding: 20px; text-align: center; }
    @media print {
      body { background: #fff; }
      .no-print { display: none !important; }
      .receipt-card { margin: 0 auto; border: none; box-shadow: none; }
    }
  </style>
</head>
<body>
  <div class="receipt-card shadow-sm">
    <div class="receipt-head">
      <div class="small text-white-50 text-uppercase fw-semibold"><?= e($ispName) ?></div>
      <h1 class="h5 fw-bold mb-1 mt-1">Payment Receipt</h1>
      <div class="small"><?= e($payment['receipt_no']) ?></div>
      <?php if ($payment['status'] === 'reversed'): ?>
        <span class="badge bg-danger mt-2">REVERSED</span>
      <?php else: ?>
        <span class="badge bg-success mt-2">PAID</span>
      <?php endif; ?>
    </div>

    <div class="p-4">
      <div class="text-center pb-3 mb-3 border-bottom">
        <div class="small text-muted">Amount Received</div>
        <div class="h3 fw-bold text-primary mb-0"><?= e(format_pkr($payment['amount'])) ?></div>
        <div class="small text-muted text-capitalize mt-1"><?= e(str_replace('_', ' ', $payment['payment_method'])) ?></div>
      </div>

      <dl class="row small mb-3">
        <dt class="col-5 text-muted">Customer</dt>
        <dd class="col-7 fw-semibold"><?= e($payment['customer_name']) ?></dd>
        <dt class="col-5 text-muted">Account #</dt>
        <dd class="col-7"><?= e($payment['account_no']) ?></dd>
        <dt class="col-5 text-muted">Area</dt>
        <dd class="col-7"><?= e($payment['area_name']) ?></dd>
        <dt class="col-5 text-muted">Package</dt>
        <dd class="col-7"><?= e($payment['package_name']) ?></dd>
        <dt class="col-5 text-muted">Date &amp; Time</dt>
        <dd class="col-7"><?= e(format_dt($payment['payment_date'])) ?></dd>
        <dt class="col-5 text-muted">Collected By</dt>
        <dd class="col-7"><?= e($payment['collector_name']) ?></dd>
      </dl>

      <?php if (!empty($allocs)): ?>
        <div class="border-top pt-2 mb-3">
          <div class="small fw-semibold text-muted mb-1">Allocation</div>
          <?php foreach ($allocs as $al): ?>
            <div class="d-flex justify-content-between small">
              <span>
                <?= $al['allocation_type'] === 'advance'
                    ? 'Advance Balance'
                    : ('Bill ' . e($al['billing_month'] ?? '') . ' (' . e($al['invoice_no'] ?? '') . ')') ?>
              </span>
              <span class="fw-semibold"><?= e(format_pkr($al['amount'])) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="d-flex gap-2 no-print mt-4">
        <a href="<?= e(url($backUrl)) ?>" class="btn btn-outline-secondary btn-sm flex-fill">Back</a>
        <button type="button" onclick="window.print()" class="btn btn-primary btn-sm flex-fill fw-semibold">
          <i class="bi bi-printer me-1"></i> Print Receipt
        </button>
      </div>
    </div>
  </div>
</body>
</html>
