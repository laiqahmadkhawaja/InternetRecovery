<?php
/**
 * Field Recovery Agent — Customer Profile, Fee Collection & Recovery Visit (Online + Offline Queue)
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/finance.php';

$user = require_role(['agent']);
$customerId = (int)($_GET['id'] ?? 0);

if ($customerId <= 0) {
    redirect('agent/customers.php');
}

$customer = db_fetch_one(
    "SELECT c.*, a.name AS area_name, p.name AS package_name, p.speed_label,
            COALESCE(c.custom_price, p.monthly_price) AS monthly_fee,
            COALESCE((SELECT SUM(i.amount - i.paid_amount)
                      FROM invoices i
                      WHERE i.customer_id = c.id AND i.status IN ('unpaid','partial')), 0) AS pending_amount
     FROM customers c
     INNER JOIN areas a ON a.id = c.area_id
     INNER JOIN packages p ON p.id = c.package_id
     WHERE c.id = ? AND c.is_active = 1 LIMIT 1",
    'i',
    [$customerId]
);

if (!$customer) {
    set_flash('warning', 'Customer not found.');
    redirect('agent/customers.php');
}

$defaultCollect = (float)$customer['pending_amount'] > 0
    ? (float)$customer['pending_amount']
    : (float)$customer['monthly_fee'];

$stColor = match ($customer['connection_status']) {
    'active' => 'success',
    'suspended' => 'warning',
    default => 'danger',
};

$pageTitle = $customer['full_name'];
$activeNav = 'agent_customers';
require __DIR__ . '/../includes/header.php';
?>

<div class="mb-3 d-flex justify-content-between align-items-center">
  <a href="<?= e(url('agent/customers.php')) ?>" class="btn btn-sm btn-outline-secondary">
    <i class="bi bi-arrow-left me-1"></i> Back to Search
  </a>
  <a href="<?= e(url('agent/sync.php')) ?>" class="btn btn-sm btn-outline-primary">
    Sync Center <span class="badge bg-danger ms-1 d-none" data-sync-badge>0</span>
  </a>
</div>

<div class="irms-card mb-3">
  <div class="irms-card-body">
    <div class="d-flex justify-content-between align-items-start mb-3">
      <div>
        <h2 class="h5 fw-bold mb-0"><?= e($customer['full_name']) ?></h2>
        <div class="small text-muted"><?= e($customer['account_no']) ?> &middot; <?= e($customer['area_name']) ?></div>
      </div>
      <span class="badge bg-<?= $stColor ?> bg-opacity-10 text-<?= $stColor ?> text-capitalize px-3 py-2">
        <?= e($customer['connection_status']) ?>
      </span>
    </div>

    <div class="p-3 rounded-3 mb-3" style="background:#F8FAFC; border:1px solid #E2E8F0;">
      <div class="row text-center">
        <div class="col-6 border-end">
          <div class="small text-muted">Pending Balance</div>
          <div class="h5 fw-bold mb-0 <?= (float)$customer['pending_amount'] > 0 ? 'text-danger' : 'text-success' ?>">
            <?= e(format_pkr($customer['pending_amount'])) ?>
          </div>
        </div>
        <div class="col-6">
          <div class="small text-muted">Monthly Package</div>
          <div class="h5 fw-bold mb-0 text-primary"><?= e(format_pkr($customer['monthly_fee'])) ?></div>
        </div>
      </div>
    </div>

    <dl class="row small mb-0">
      <dt class="col-4 text-muted">Phone</dt>
      <dd class="col-8">
        <a href="tel:<?= e($customer['phone']) ?>" class="fw-semibold text-decoration-none">
          <i class="bi bi-telephone-fill me-1"></i><?= e($customer['phone']) ?>
        </a>
      </dd>
      <dt class="col-4 text-muted">Address</dt>
      <dd class="col-8"><?= e($customer['address']) ?></dd>
      <dt class="col-4 text-muted">Package</dt>
      <dd class="col-8"><?= e($customer['package_name']) ?> (<?= e($customer['speed_label']) ?>)</dd>
      <dt class="col-4 text-muted">Advance</dt>
      <dd class="col-8 text-success fw-semibold"><?= e(format_pkr($customer['advance_balance'])) ?></dd>
    </dl>
  </div>
</div>

<!-- Collect Fee -->
<div class="irms-card mb-3">
  <div class="irms-card-header">
    <h3 class="h6 mb-0 fw-bold">Collect Fee (PKR)</h3>
  </div>
  <div class="irms-card-body">
    <div id="collectAlert" class="alert d-none py-2 small"></div>
    <form id="collectForm">
      <div class="mb-3">
        <label class="form-label small fw-semibold" for="payAmount">Amount Received (PKR)</label>
        <input type="number" step="1" min="1" class="form-control form-control-lg fw-bold" id="payAmount"
               value="<?= e((string)(int)$defaultCollect) ?>" required>
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold" for="payMethod">Payment Method</label>
        <select class="form-select" id="payMethod">
          <option value="cash">Cash</option>
          <option value="jazzcash">JazzCash</option>
          <option value="easypaisa">Easypaisa</option>
          <option value="bank_transfer">Bank Transfer</option>
        </select>
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold" for="payNotes">Notes (optional)</label>
        <input type="text" class="form-control" id="payNotes" placeholder="Optional remarks">
      </div>
      <button type="submit" id="collectBtn" class="btn btn-primary w-100 py-2 fw-semibold">
        <i class="bi bi-cash-coin me-1"></i> Pay &amp; Generate Receipt
      </button>
    </form>
  </div>
</div>

<!-- Log Recovery Visit -->
<div class="irms-card">
  <div class="irms-card-header">
    <h3 class="h6 mb-0 fw-bold">Log Recovery Visit</h3>
  </div>
  <div class="irms-card-body">
    <div id="visitAlert" class="alert d-none py-2 small"></div>
    <form id="visitForm" class="row g-2">
      <div class="col-6">
        <label class="form-label small fw-semibold" for="visitStatus">Outcome</label>
        <select class="form-select form-select-sm" id="visitStatus" required>
          <option value="promised">Promised to Pay</option>
          <option value="not_home">Not Home</option>
          <option value="refused">Refused</option>
          <option value="disconnected_confirmed">Disconnected Confirmed</option>
        </select>
      </div>
      <div class="col-6">
        <label class="form-label small fw-semibold" for="promisedDate">Promised Date</label>
        <input type="date" class="form-control form-control-sm" id="promisedDate">
      </div>
      <div class="col-12">
        <input type="text" class="form-control form-control-sm" id="visitRemarks" placeholder="Visit remarks (optional)">
      </div>
      <div class="col-12 mt-2">
        <button type="submit" id="visitBtn" class="btn btn-outline-primary btn-sm w-100 fw-semibold">Save Visit</button>
      </div>
    </form>
  </div>
</div>

<script>
document.getElementById('collectForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const btn = document.getElementById('collectBtn');
  const alertBox = document.getElementById('collectAlert');
  const uuid = window.irmsOffline.generateUUID();
  const payload = {
    action: 'collect',
    customer_id: <?= (int)$customer['id'] ?>,
    customer_name: <?= json_encode($customer['full_name']) ?>,
    amount: Number(document.getElementById('payAmount').value),
    payment_method: document.getElementById('payMethod').value,
    notes: document.getElementById('payNotes').value.trim(),
    client_uuid: uuid,
  };

  btn.disabled = true;

  if (!navigator.onLine) {
    await window.irmsOffline.enqueueOperation('payment', payload);
    window.irmsOffline.updatePendingBadges();
    alertBox.className = 'alert alert-warning py-2 small';
    alertBox.textContent = 'Offline: Payment saved to device queue and will sync automatically when online.';
    alertBox.classList.remove('d-none');
    btn.disabled = false;
    return;
  }

  try {
    const res = await window.irmsFetch('api/payments.php', { method: 'POST', body: payload });
    window.location.href = '<?= e(url('receipt.php?id=')) ?>' + res.payment_id;
  } catch (err) {
    if (!navigator.onLine || err.message.includes('Failed to fetch')) {
      await window.irmsOffline.enqueueOperation('payment', payload);
      window.irmsOffline.updatePendingBadges();
      alertBox.className = 'alert alert-warning py-2 small';
      alertBox.textContent = 'Connection lost: Payment queued offline and will sync safely.';
    } else {
      alertBox.className = 'alert alert-danger py-2 small';
      alertBox.textContent = err.message;
    }
    alertBox.classList.remove('d-none');
    btn.disabled = false;
  }
});

document.getElementById('visitForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const btn = document.getElementById('visitBtn');
  const alertBox = document.getElementById('visitAlert');
  const uuid = window.irmsOffline.generateUUID();
  const payload = {
    customer_id: <?= (int)$customer['id'] ?>,
    customer_name: <?= json_encode($customer['full_name']) ?>,
    visit_status: document.getElementById('visitStatus').value,
    promised_date: document.getElementById('promisedDate').value,
    remarks: document.getElementById('visitRemarks').value.trim(),
    client_uuid: uuid,
  };

  btn.disabled = true;

  if (!navigator.onLine) {
    await window.irmsOffline.enqueueOperation('visit', payload);
    window.irmsOffline.updatePendingBadges();
    alertBox.className = 'alert alert-warning py-2 small';
    alertBox.textContent = 'Offline: Visit saved to sync queue.';
    alertBox.classList.remove('d-none');
    btn.disabled = false;
    return;
  }

  try {
    const res = await window.irmsFetch('api/visits.php', { method: 'POST', body: payload });
    alertBox.className = 'alert alert-success py-2 small';
    alertBox.textContent = res.message;
    alertBox.classList.remove('d-none');
    document.getElementById('visitRemarks').value = '';
  } catch (err) {
    await window.irmsOffline.enqueueOperation('visit', payload);
    window.irmsOffline.updatePendingBadges();
    alertBox.className = 'alert alert-warning py-2 small';
    alertBox.textContent = 'Saved offline due to network error. Will sync automatically.';
    alertBox.classList.remove('d-none');
  } finally {
    btn.disabled = false;
  }
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
