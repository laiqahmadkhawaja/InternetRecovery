<?php
/**
 * Payments & Receipts History (Admin, Manager, Accountant)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/finance.php';

$user = require_role(['admin', 'manager', 'accountant']);
$canReverse = has_role(['admin', 'accountant']);

$payments = db_fetch_all(
    "SELECT p.*, c.account_no, c.full_name AS customer_name, u.full_name AS collector_name
     FROM payments p
     INNER JOIN customers c ON c.id = p.customer_id
     INNER JOIN users u ON u.id = p.collected_by
     ORDER BY p.id DESC
     LIMIT 150"
);

$pageTitle = 'Payments & Receipts';
$activeNav = 'payments';
require __DIR__ . '/includes/header.php';
?>

<div class="irms-card">
  <div class="irms-card-header">
    <h2 class="h6 mb-0 fw-bold">Recent Payments</h2>
    <span class="badge bg-light text-dark border"><?= count($payments) ?> Records</span>
  </div>
  <div class="irms-card-body p-0">
    <?php if (empty($payments)): ?>
      <div class="p-4 text-center text-muted">No payments recorded yet.</div>
    <?php else: ?>
      <div class="table-responsive p-3">
        <table class="table table-hover align-middle mb-0 irms-datatable">
          <thead class="table-light">
            <tr>
              <th class="ps-3">Receipt #</th>
              <th>Customer</th>
              <th>Collected By</th>
              <th>Method</th>
              <th class="text-end">Amount</th>
              <th>Status</th>
              <th class="text-end pe-3">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($payments as $p): ?>
              <tr>
                <td class="ps-3">
                  <div class="fw-semibold small"><?= e($p['receipt_no']) ?></div>
                  <div class="text-muted" style="font-size:11px;"><?= e(format_dt($p['payment_date'], 'd M Y, h:i A')) ?></div>
                </td>
                <td>
                  <div class="fw-medium small"><?= e($p['customer_name']) ?></div>
                  <div class="text-muted" style="font-size:11px;"><?= e($p['account_no']) ?></div>
                </td>
                <td class="small"><?= e($p['collector_name']) ?></td>
                <td class="small text-capitalize"><?= e(str_replace('_', ' ', $p['payment_method'])) ?></td>
                <td class="text-end fw-bold"><?= e(format_pkr($p['amount'])) ?></td>
                <td>
                  <?php if ($p['status'] === 'posted'): ?>
                    <span class="badge bg-success bg-opacity-10 text-success">Posted</span>
                  <?php else: ?>
                    <span class="badge bg-danger bg-opacity-10 text-danger">Reversed</span>
                  <?php endif; ?>
                </td>
                <td class="text-end pe-3">
                  <div class="btn-group btn-group-sm">
                    <a href="<?= e(url('receipt.php?id=' . (int)$p['id'])) ?>" class="btn btn-outline-primary">Receipt</a>
                    <?php if ($canReverse && $p['status'] === 'posted'): ?>
                      <button type="button" class="btn btn-outline-danger reverse-btn" data-id="<?= (int)$p['id'] ?>" data-rcp="<?= e($p['receipt_no']) ?>">
                        Reverse
                      </button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($canReverse): ?>
<script>
document.querySelectorAll('.reverse-btn').forEach((btn) => {
  btn.addEventListener('click', async () => {
    const rcp = btn.dataset.rcp;
    const reason = prompt(`Enter reason to reverse ${rcp}:`);
    if (!reason || !reason.trim()) return;
    try {
      const res = await window.irmsFetch('api/payments.php', {
        method: 'POST',
        body: { action: 'reverse', payment_id: Number(btn.dataset.id), reason: reason.trim() },
      });
      alert(res.message);
      window.location.reload();
    } catch (err) {
      alert(err.message);
    }
  });
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
