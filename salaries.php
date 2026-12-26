<?php
/**
 * Staff Salaries Management (Admin, Accountant)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/finance.php';

$user = require_role(['admin', 'accountant']);
$month = trim((string)($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = date('Y-m');
}

$staffList = db_fetch_all("SELECT id, full_name, username, role FROM users WHERE is_active = 1 ORDER BY full_name ASC");
$cashAccounts = db_fetch_all("SELECT id, name, current_balance FROM cash_accounts WHERE account_type != 'agent_float' AND is_active = 1 ORDER BY id ASC");

$salaries = db_fetch_all(
    "SELECT s.*, u.full_name AS staff_name, u.role AS staff_role, ca.name AS account_name, p.full_name AS paid_by_name
     FROM staff_salaries s
     INNER JOIN users u ON u.id = s.user_id
     INNER JOIN cash_accounts ca ON ca.id = s.cash_account_id
     INNER JOIN users p ON p.id = s.paid_by
     WHERE s.salary_month = ? AND s.status = 'posted'
     ORDER BY s.id DESC",
    's',
    [$month]
);

$totalMonthSalaries = 0.0;
foreach ($salaries as $s) {
    $totalMonthSalaries += (float)$s['amount'];
}

$pageTitle = 'Staff Salaries';
$activeNav = 'salaries';
require __DIR__ . '/includes/header.php';
?>

<style>
@media print {
  .irms-sidebar, .irms-topbar, .irms-mobile-nav, .no-print { display: none !important; }
  .irms-main { margin-left: 0 !important; padding: 0 !important; }
}
</style>

<div class="row g-4">
  <div class="col-lg-4 no-print">
    <div class="irms-card">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold">Pay Staff Salary</h2>
      </div>
      <div class="irms-card-body">
        <div id="salAlert" class="alert d-none py-2 small"></div>
        <form id="salaryForm" class="row g-2">
          <div class="col-12">
            <label class="form-label small fw-semibold" for="salStaff">Staff Member *</label>
            <select class="form-select" id="salStaff" required>
              <option value="">Select Staff...</option>
              <?php foreach ($staffList as $st): ?>
                <option value="<?= (int)$st['id'] ?>"><?= e($st['full_name']) ?> (<?= e(ucfirst($st['role'])) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold" for="salMonth">Month *</label>
            <input type="month" class="form-control" id="salMonth" value="<?= e($month) ?>" required>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold" for="salAmount">Amount (PKR) *</label>
            <input type="number" step="1" min="1" class="form-control" id="salAmount" required placeholder="25000">
          </div>
          <div class="col-7">
            <label class="form-label small fw-semibold" for="salAccount">Pay From Account *</label>
            <select class="form-select" id="salAccount" required>
              <?php foreach ($cashAccounts as $ca): ?>
                <option value="<?= (int)$ca['id'] ?>"><?= e($ca['name']) ?> (<?= e(format_pkr($ca['current_balance'])) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-5">
            <label class="form-label small fw-semibold" for="salMethod">Method</label>
            <select class="form-select" id="salMethod">
              <option value="cash">Cash</option>
              <option value="bank_transfer">Bank Transfer</option>
              <option value="jazzcash">JazzCash</option>
              <option value="easypaisa">Easypaisa</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold" for="salNotes">Notes (optional)</label>
            <input type="text" class="form-control" id="salNotes" placeholder="e.g. Monthly salary + fuel allowance">
          </div>
          <div class="col-12 mt-3">
            <button type="submit" class="btn btn-primary w-100 fw-semibold">Record Salary Payment</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
      <form method="get" class="d-flex gap-2 align-items-center">
        <input type="month" name="month" value="<?= e($month) ?>" class="form-control form-control-sm" style="width:160px;">
        <button type="submit" class="btn btn-sm btn-outline-primary">View Month</button>
      </form>
      <button type="button" onclick="window.irmsPrint ? window.irmsPrint() : window.print()" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-printer me-1"></i> Print Sheet
      </button>
    </div>

    <div class="irms-stat-card mb-3">
      <div>
        <div class="irms-stat-label">Total Salaries Paid (<?= e($month) ?>)</div>
        <div class="irms-stat-value text-primary"><?= e(format_pkr($totalMonthSalaries)) ?></div>
      </div>
      <span class="badge bg-light text-dark border"><?= count($salaries) ?> Paid</span>
    </div>

    <div class="irms-card">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Salary Register &mdash; <?= e($month) ?></h3>
      </div>
      <div class="irms-card-body p-0">
        <?php if (empty($salaries)): ?>
          <div class="p-4 text-center text-muted small">No salaries paid for <?= e($month) ?> yet.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th class="ps-3">Salary #</th>
                  <th>Staff</th>
                  <th>Account / Method</th>
                  <th class="text-end pe-3">Amount</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($salaries as $s): ?>
                  <tr>
                    <td class="ps-3 small">
                      <div class="fw-semibold"><?= e($s['salary_no']) ?></div>
                      <div class="text-muted" style="font-size:11px;"><?= e(format_dt($s['paid_at'], 'd M, h:i A')) ?></div>
                    </td>
                    <td class="small">
                      <div class="fw-medium"><?= e($s['staff_name']) ?></div>
                      <div class="text-muted text-capitalize" style="font-size:11px;"><?= e($s['staff_role']) ?></div>
                    </td>
                    <td class="small">
                      <div><?= e($s['account_name']) ?></div>
                      <div class="text-muted text-capitalize" style="font-size:11px;"><?= e(str_replace('_', ' ', $s['payment_method'])) ?></div>
                    </td>
                    <td class="text-end pe-3 fw-bold text-danger small"><?= e(format_pkr($s['amount'])) ?></td>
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

<script>
document.getElementById('salaryForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertBox = document.getElementById('salAlert');
  try {
    const res = await window.irmsFetch('api/salaries.php', {
      method: 'POST',
      body: {
        action: 'pay',
        user_id: Number(document.getElementById('salStaff').value),
        salary_month: document.getElementById('salMonth').value,
        amount: Number(document.getElementById('salAmount').value),
        cash_account_id: Number(document.getElementById('salAccount').value),
        payment_method: document.getElementById('salMethod').value,
        notes: document.getElementById('salNotes').value.trim(),
      },
    });
    alertBox.className = 'alert alert-success py-2 small';
    alertBox.textContent = res.message;
    alertBox.classList.remove('d-none');
    setTimeout(() => window.location.reload(), 450);
  } catch (err) {
    alertBox.className = 'alert alert-danger py-2 small';
    alertBox.textContent = err.message;
    alertBox.classList.remove('d-none');
  }
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
