<?php
/**
 * Operational Expense Management (Admin, Manager, Accountant)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/finance.php';

$user = require_role(['admin', 'manager', 'accountant']);
$canVoid = has_role(['admin', 'accountant']);

$month = trim((string)($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = date('Y-m');
}

$cashAccounts = db_fetch_all("SELECT id, name, current_balance FROM cash_accounts WHERE account_type != 'agent_float' AND is_active = 1 ORDER BY id ASC");

$expenses = db_fetch_all(
    "SELECT e.*, ca.name AS account_name, u.full_name AS created_by_name
     FROM expenses e
     INNER JOIN cash_accounts ca ON ca.id = e.cash_account_id
     INNER JOIN users u ON u.id = e.created_by
     WHERE DATE_FORMAT(e.expense_date, '%Y-%m') = ?
     ORDER BY e.id DESC",
    's',
    [$month]
);

$totalMonthExpenses = 0.0;
$postedCount = 0;
foreach ($expenses as $ex) {
    if ($ex['status'] === 'posted') {
        $totalMonthExpenses += (float)$ex['amount'];
        $postedCount++;
    }
}

$categories = ['Fuel & Transport', 'Bandwidth / Upstream', 'Fiber / Maintenance', 'Office Rent & Utilities', 'Equipment', 'Other'];

$pageTitle = 'Expenses';
$activeNav = 'expenses';
require __DIR__ . '/includes/header.php';
?>

<style>
@media print {
  .irms-sidebar, .irms-topbar, .irms-mobile-nav, .no-print,
  .dt-search, .dt-length, .dt-info, .dt-paging { display: none !important; }
  .irms-main { margin-left: 0 !important; padding: 0 !important; }
}
</style>

<div class="row g-4">
  <div class="col-lg-4 no-print">
    <div class="irms-card">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold">Record Expense</h2>
      </div>
      <div class="irms-card-body">
        <div id="expAlert" class="alert d-none py-2 small"></div>
        <form id="expenseForm" class="row g-2">
          <div class="col-6">
            <label class="form-label small fw-semibold" for="expDate">Date *</label>
            <input type="date" class="form-control" id="expDate" value="<?= e(date('Y-m-d')) ?>" required>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold" for="expCategory">Category *</label>
            <select class="form-select" id="expCategory" required>
              <?php foreach ($categories as $cat): ?>
                <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold" for="expTitle">Description / Title *</label>
            <input type="text" class="form-control" id="expTitle" required placeholder="e.g. Generator petrol, Fiber patch cords">
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold" for="expAmount">Amount (PKR) *</label>
            <input type="number" step="1" min="1" class="form-control" id="expAmount" required placeholder="1500">
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold" for="expMethod">Method</label>
            <select class="form-select" id="expMethod">
              <option value="cash">Cash</option>
              <option value="bank_transfer">Bank Transfer</option>
              <option value="jazzcash">JazzCash</option>
              <option value="easypaisa">Easypaisa</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold" for="expAccount">Pay From Account *</label>
            <select class="form-select" id="expAccount" required>
              <?php foreach ($cashAccounts as $ca): ?>
                <option value="<?= (int)$ca['id'] ?>"><?= e($ca['name']) ?> (<?= e(format_pkr($ca['current_balance'])) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <input type="text" class="form-control form-control-sm" id="expNotes" placeholder="Optional notes">
          </div>
          <div class="col-12 mt-2">
            <button type="submit" class="btn btn-primary w-100 fw-semibold">Save Expense</button>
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
      <div class="d-flex gap-2">
        <button type="button" onclick="window.irmsExportCsv('table.irms-datatable', 'expenses-<?= e($month) ?>.csv')" class="btn btn-sm btn-outline-success">
          <i class="bi bi-file-earmark-spreadsheet me-1"></i> Excel (CSV)
        </button>
        <button type="button" onclick="window.irmsPrint ? window.irmsPrint() : window.print()" class="btn btn-sm btn-outline-secondary">
          <i class="bi bi-printer me-1"></i> Print Sheet
        </button>
      </div>
    </div>

    <div class="irms-stat-card mb-3">
      <div>
        <div class="irms-stat-label">Total Expenses (<?= e($month) ?>)</div>
        <div class="irms-stat-value text-danger"><?= e(format_pkr($totalMonthExpenses)) ?></div>
      </div>
      <span class="badge bg-light text-dark border"><?= $postedCount ?> Entries</span>
    </div>

    <div class="irms-card">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Expense Register &mdash; <?= e($month) ?></h3>
      </div>
      <div class="irms-card-body p-0">
        <?php if (empty($expenses)): ?>
          <div class="p-4 text-center text-muted small">No expenses recorded for <?= e($month) ?> yet.</div>
        <?php else: ?>
          <div class="table-responsive p-3">
            <table class="table table-hover align-middle mb-0 irms-datatable">
              <thead class="table-light">
                <tr>
                  <th>Expense #</th>
                  <th>Title / Category</th>
                  <th>Account</th>
                  <th class="text-end">Amount</th>
                  <th>Status</th>
                  <th class="text-end no-print">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($expenses as $ex): ?>
                  <tr>
                    <td class="small">
                      <div class="fw-semibold"><?= e($ex['expense_no']) ?></div>
                      <div class="text-muted" style="font-size:11px;"><?= e($ex['expense_date']) ?></div>
                    </td>
                    <td class="small">
                      <div class="fw-medium"><?= e($ex['title']) ?></div>
                      <div class="text-muted" style="font-size:11px;"><?= e($ex['category']) ?></div>
                    </td>
                    <td class="small">
                      <div><?= e($ex['account_name']) ?></div>
                      <div class="text-muted text-capitalize" style="font-size:11px;"><?= e(str_replace('_', ' ', $ex['payment_method'])) ?></div>
                    </td>
                    <td class="text-end fw-bold text-danger small"><?= e(format_pkr($ex['amount'])) ?></td>
                    <td>
                      <span class="badge bg-<?= $ex['status'] === 'posted' ? 'success' : 'secondary' ?> bg-opacity-10 text-<?= $ex['status'] === 'posted' ? 'success' : 'secondary' ?> text-capitalize">
                        <?= e($ex['status']) ?>
                      </span>
                    </td>
                    <td class="text-end no-print">
                      <?php if ($canVoid && $ex['status'] === 'posted'): ?>
                        <button type="button" class="btn btn-sm btn-outline-danger void-exp-btn" data-id="<?= (int)$ex['id'] ?>" data-no="<?= e($ex['expense_no']) ?>">Void</button>
                      <?php else: ?>
                        <span class="small text-muted"><?= $ex['status'] === 'void' ? 'Voided' : '—' ?></span>
                      <?php endif; ?>
                    </td>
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
document.getElementById('expenseForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const amt = Number(document.getElementById('expAmount').value);
  if (!confirm(`Confirm recording expense of PKR ${amt.toLocaleString()}?`)) return;

  const alertBox = document.getElementById('expAlert');
  try {
    const res = await window.irmsFetch('api/expenses.php', {
      method: 'POST',
      body: {
        action: 'add',
        expense_date: document.getElementById('expDate').value,
        category: document.getElementById('expCategory').value,
        title: document.getElementById('expTitle').value.trim(),
        amount: amt,
        cash_account_id: Number(document.getElementById('expAccount').value),
        payment_method: document.getElementById('expMethod').value,
        notes: document.getElementById('expNotes').value.trim(),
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

document.querySelectorAll('.void-exp-btn').forEach((btn) => {
  btn.addEventListener('click', async () => {
    if (!confirm(`Void expense ${btn.dataset.no} and refund cash account?`)) return;
    try {
      const res = await window.irmsFetch('api/expenses.php', {
        method: 'POST',
        body: { action: 'void', id: Number(btn.dataset.id) },
      });
      alert(res.message);
      window.location.reload();
    } catch (err) {
      alert(err.message);
    }
  });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
