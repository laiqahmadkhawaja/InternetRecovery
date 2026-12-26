<?php
/**
 * Customer Profile, Fee Collection, Append-Only Ledger & Connection Status History
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/finance.php';

$user = require_role(['admin', 'manager', 'accountant']);
$canEdit = has_role(['admin', 'manager']);
$customerId = (int)($_GET['id'] ?? 0);

if ($customerId <= 0) {
    set_flash('warning', 'Customer not found.');
    redirect('customers.php');
}

$customer = db_fetch_one(
    "SELECT c.*, a.name AS area_name, p.name AS package_name, p.speed_label, p.monthly_price,
            COALESCE(c.custom_price, p.monthly_price) AS effective_price,
            u.full_name AS assigned_agent_name,
            COALESCE((SELECT SUM(i.amount - i.paid_amount)
                      FROM invoices i
                      WHERE i.customer_id = c.id AND i.status IN ('unpaid','partial')), 0) AS pending_amount
     FROM customers c
     INNER JOIN areas a ON a.id = c.area_id
     INNER JOIN packages p ON p.id = c.package_id
     LEFT JOIN agent_customer_assignments aca ON aca.customer_id = c.id AND aca.is_active = 1
     LEFT JOIN users u ON u.id = aca.agent_id
     WHERE c.id = ? LIMIT 1",
    'i',
    [$customerId]
);

if (!$customer) {
    set_flash('warning', 'Customer not found.');
    redirect('customers.php');
}

$invoices = db_fetch_all(
    "SELECT * FROM invoices WHERE customer_id = ? AND status != 'void' ORDER BY billing_month DESC, id DESC LIMIT 12",
    'i',
    [$customerId]
);

$ledger = db_fetch_all(
    "SELECT l.*, u.full_name AS created_by_name
     FROM customer_ledger l
     LEFT JOIN users u ON u.id = l.created_by
     WHERE l.customer_id = ?
     ORDER BY l.id DESC LIMIT 30",
    'i',
    [$customerId]
);

$connLogs = db_fetch_all(
    "SELECT cl.*, u.full_name AS changed_by_name
     FROM connection_logs cl
     LEFT JOIN users u ON u.id = cl.changed_by
     WHERE cl.customer_id = ?
     ORDER BY cl.id DESC LIMIT 15",
    'i',
    [$customerId]
);

$defaultCollect = (float)$customer['pending_amount'] > 0
    ? (float)$customer['pending_amount']
    : (float)$customer['effective_price'];

$stColor = match ($customer['connection_status']) {
    'active' => 'success',
    'suspended' => 'warning',
    default => 'danger',
};

$pageTitle = $customer['full_name'] . ' (' . $customer['account_no'] . ')';
$activeNav = 'customers';
require __DIR__ . '/includes/header.php';
?>

<div class="mb-3 d-flex justify-content-between align-items-center">
  <a href="<?= e(url('customers.php')) ?>" class="btn btn-sm btn-outline-secondary">
    <i class="bi bi-arrow-left me-1"></i> Back to Customers
  </a>
  <div class="d-flex gap-2">
    <span class="badge bg-<?= (float)$customer['pending_amount'] > 0 ? 'danger' : 'success' ?> bg-opacity-10 text-<?= (float)$customer['pending_amount'] > 0 ? 'danger' : 'success' ?> px-3 py-2">
      Pending: <?= e(format_pkr($customer['pending_amount'])) ?>
    </span>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="irms-card mb-4">
      <div class="irms-card-header">
        <div>
          <h2 class="h6 mb-0 fw-bold"><?= e($customer['full_name']) ?></h2>
          <div class="small text-muted"><?= e($customer['account_no']) ?></div>
        </div>
        <span class="badge bg-<?= $stColor ?> bg-opacity-10 text-<?= $stColor ?> text-capitalize px-3 py-2">
          <?= e($customer['connection_status']) ?>
        </span>
      </div>
      <div class="irms-card-body">
        <dl class="row mb-0 small">
          <dt class="col-5 text-muted">Phone</dt>
          <dd class="col-7 fw-medium"><?= e($customer['phone']) ?></dd>
          <dt class="col-5 text-muted">Service Area</dt>
          <dd class="col-7"><?= e($customer['area_name']) ?></dd>
          <dt class="col-5 text-muted">Address</dt>
          <dd class="col-7"><?= e($customer['address']) ?></dd>
          <dt class="col-5 text-muted">Package</dt>
          <dd class="col-7"><?= e($customer['package_name']) ?> (<?= e($customer['speed_label']) ?>)</dd>
          <dt class="col-5 text-muted">Monthly Fee</dt>
          <dd class="col-7 fw-bold text-primary"><?= e(format_pkr($customer['effective_price'])) ?></dd>
          <dt class="col-5 text-muted">Assigned Agent</dt>
          <dd class="col-7"><?= $customer['assigned_agent_name'] ? e($customer['assigned_agent_name']) : 'Unassigned' ?></dd>
          <dt class="col-5 text-muted">Advance Balance</dt>
          <dd class="col-7 fw-semibold text-success"><?= e(format_pkr($customer['advance_balance'])) ?></dd>
        </dl>
      </div>
    </div>

    <!-- Collect Payment -->
    <div class="irms-card mb-4">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Collect Payment (PKR)</h3>
      </div>
      <div class="irms-card-body">
        <div id="officePayAlert" class="alert d-none py-2 small"></div>
        <form id="officePayForm" class="row g-2">
          <div class="col-6">
            <label class="form-label small fw-semibold" for="officePayAmt">Amount (PKR)</label>
            <input type="number" step="1" min="1" class="form-control" id="officePayAmt" value="<?= e((string)(int)$defaultCollect) ?>" required>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold" for="officePayMethod">Method</label>
            <select class="form-select" id="officePayMethod">
              <option value="cash">Cash</option>
              <option value="bank_transfer">Bank Transfer</option>
              <option value="jazzcash">JazzCash</option>
              <option value="easypaisa">Easypaisa</option>
            </select>
          </div>
          <div class="col-12">
            <input type="text" class="form-control form-control-sm" id="officePayNotes" placeholder="Notes (optional)">
          </div>
          <div class="col-12 mt-2">
            <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">Record Payment &amp; View Receipt</button>
          </div>
        </form>
      </div>
    </div>

    <?php if ($canEdit): ?>
    <div class="irms-card">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Manual Connection Status</h3>
      </div>
      <div class="irms-card-body">
        <div id="statusAlert" class="alert d-none py-2 small"></div>
        <form id="statusForm">
          <div class="mb-2">
            <select class="form-select form-select-sm" id="connStatus" required>
              <option value="active" <?= $customer['connection_status'] === 'active' ? 'selected' : '' ?>>Active</option>
              <option value="suspended" <?= $customer['connection_status'] === 'suspended' ? 'selected' : '' ?>>Suspended</option>
              <option value="disconnected" <?= $customer['connection_status'] === 'disconnected' ? 'selected' : '' ?>>Disconnected</option>
            </select>
          </div>
          <div class="mb-2">
            <input type="text" class="form-control form-control-sm" id="connReason" required placeholder="Reason for status change...">
          </div>
          <button type="submit" class="btn btn-outline-primary btn-sm fw-semibold">Update Status</button>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div class="col-lg-7">
    <!-- Invoices -->
    <div class="irms-card mb-4">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Monthly Invoices</h3>
        <span class="badge bg-light text-dark border"><?= count($invoices) ?></span>
      </div>
      <div class="irms-card-body p-0">
        <?php if (empty($invoices)): ?>
          <div class="p-3 text-center text-muted small">No invoices generated yet.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th class="ps-3">Month / Inv #</th>
                  <th class="text-end">Amount</th>
                  <th class="text-end">Paid</th>
                  <th class="text-end pe-3">Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($invoices as $inv): ?>
                  <tr>
                    <td class="ps-3 small">
                      <div class="fw-semibold"><?= e($inv['billing_month']) ?></div>
                      <div class="text-muted" style="font-size:11px;"><?= e($inv['invoice_no']) ?></div>
                    </td>
                    <td class="text-end small"><?= e(format_pkr($inv['amount'])) ?></td>
                    <td class="text-end small text-success"><?= e(format_pkr($inv['paid_amount'])) ?></td>
                    <td class="text-end pe-3">
                      <span class="badge bg-<?= $inv['status'] === 'paid' ? 'success' : ($inv['status'] === 'partial' ? 'warning' : 'danger') ?> bg-opacity-10 text-<?= $inv['status'] === 'paid' ? 'success' : ($inv['status'] === 'partial' ? 'warning' : 'danger') ?> text-capitalize">
                        <?= e($inv['status']) ?>
                      </span>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Append-Only Customer Ledger -->
    <div class="irms-card mb-4">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Customer Ledger (Append-Only)</h3>
        <span class="badge bg-light text-dark border"><?= count($ledger) ?> Entries</span>
      </div>
      <div class="irms-card-body p-0">
        <?php if (empty($ledger)): ?>
          <div class="p-3 text-center text-muted small">No ledger entries yet.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th class="ps-3">Description</th>
                  <th class="text-end">Debit</th>
                  <th class="text-end">Credit</th>
                  <th class="text-end pe-3">Balance</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($ledger as $l): ?>
                  <tr>
                    <td class="ps-3 small">
                      <div class="fw-medium"><?= e($l['description']) ?></div>
                      <div class="text-muted" style="font-size:11px;"><?= e(format_dt($l['entry_date'])) ?></div>
                    </td>
                    <td class="text-end small text-danger"><?= (float)$l['debit'] > 0 ? e(format_pkr($l['debit'])) : '—' ?></td>
                    <td class="text-end small text-success"><?= (float)$l['credit'] > 0 ? e(format_pkr($l['credit'])) : '—' ?></td>
                    <td class="text-end pe-3 small fw-bold"><?= e(format_pkr($l['balance_after'])) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Connection History -->
    <div class="irms-card">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Connection History</h3>
      </div>
      <div class="irms-card-body p-0">
        <?php if (empty($connLogs)): ?>
          <div class="p-3 text-center text-muted small">No manual status changes recorded yet.</div>
        <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($connLogs as $cl): ?>
              <div class="list-group-item px-3 py-2 small">
                <div class="d-flex justify-content-between">
                  <span class="fw-semibold text-capitalize"><?= e($cl['previous_status']) ?> &rarr; <?= e($cl['new_status']) ?></span>
                  <span class="text-muted"><?= e(format_dt($cl['changed_at'])) ?></span>
                </div>
                <div class="text-muted"><?= e($cl['reason'] ?? '—') ?> &middot; <?= e($cl['changed_by_name'] ?? 'System') ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script>
document.getElementById('officePayForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const amt = Number(document.getElementById('officePayAmt').value);
  const method = document.getElementById('officePayMethod').value;
  if (!confirm(`Confirm recording PKR ${amt.toLocaleString()} (${method}) for <?= e($customer['full_name']) ?>?`)) {
    return;
  }
  const alertBox = document.getElementById('officePayAlert');
  try {
    const res = await window.irmsFetch('api/payments.php', {
      method: 'POST',
      body: {
        action: 'collect',
        customer_id: <?= (int)$customer['id'] ?>,
        amount: amt,
        payment_method: method,
        notes: document.getElementById('officePayNotes').value.trim(),
      },
    });
    window.location.replace('<?= e(url('receipt.php?id=')) ?>' + res.payment_id);
  } catch (err) {
    alertBox.className = 'alert alert-danger py-2 small';
    alertBox.textContent = err.message;
    alertBox.classList.remove('d-none');
  }
});

<?php if ($canEdit): ?>
document.getElementById('statusForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertBox = document.getElementById('statusAlert');
  try {
    const res = await window.irmsFetch('api/customers.php', {
      method: 'POST',
      body: {
        action: 'change_status',
        id: <?= (int)$customer['id'] ?>,
        connection_status: document.getElementById('connStatus').value,
        reason: document.getElementById('connReason').value.trim(),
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
<?php endif; ?>
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
