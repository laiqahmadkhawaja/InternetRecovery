<?php
/**
 * Cash Accounts & Agent Handovers Reconciliation (Admin, Manager, Accountant)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/finance.php';

$user = require_role(['admin', 'manager', 'accountant']);
$canAddAccount = has_role(['admin', 'accountant']);

$accounts = db_fetch_all(
    "SELECT ca.*, u.full_name AS owner_name
     FROM cash_accounts ca
     LEFT JOIN users u ON u.id = ca.owner_user_id
     WHERE ca.is_active = 1
     ORDER BY CASE ca.account_type
                WHEN 'cash_in_hand' THEN 1
                WHEN 'bank' THEN 2
                WHEN 'mobile_wallet' THEN 3
                ELSE 4
              END, ca.name ASC"
);

$handovers = db_fetch_all(
    "SELECT ah.*, ag.full_name AS agent_name, fa.name AS from_name, ta.name AS to_name, rv.full_name AS receiver_name
     FROM agent_handovers ah
     INNER JOIN users ag ON ag.id = ah.agent_id
     INNER JOIN cash_accounts fa ON fa.id = ah.from_account_id
     INNER JOIN cash_accounts ta ON ta.id = ah.to_account_id
     LEFT JOIN users rv ON rv.id = ah.received_by
     ORDER BY CASE ah.status
                WHEN 'pending' THEN 1
                WHEN 'verified' THEN 2
                ELSE 3
              END, ah.id DESC
     LIMIT 100"
);

$pageTitle = 'Cash & Handovers';
$activeNav = 'handovers';
require __DIR__ . '/includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-5">
    <div class="irms-card mb-4">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold">Cash Accounts</h2>
        <span class="badge bg-light text-dark border"><?= count($accounts) ?> Active</span>
      </div>
      <div class="irms-card-body p-0">
        <div class="list-group list-group-flush">
          <?php foreach ($accounts as $acc): ?>
            <div class="list-group-item px-3 py-2 d-flex justify-content-between align-items-center">
              <div>
                <div class="fw-semibold small"><?= e($acc['name']) ?></div>
                <div class="text-muted text-capitalize" style="font-size:11px;"><?= e(str_replace('_', ' ', $acc['account_type'])) ?></div>
              </div>
              <span class="fw-bold text-primary small"><?= e(format_pkr($acc['current_balance'])) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <?php if ($canAddAccount): ?>
    <div class="irms-card">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Add Cash / Bank Account</h3>
      </div>
      <div class="irms-card-body">
        <div id="accAlert" class="alert d-none py-2 small"></div>
        <form id="accForm" class="row g-2">
          <div class="col-7">
            <input type="text" class="form-control form-control-sm" id="accName" required placeholder="Account Name">
          </div>
          <div class="col-5">
            <select class="form-select form-select-sm" id="accType">
              <option value="cash_in_hand">Cash in Hand</option>
              <option value="bank">Bank</option>
              <option value="mobile_wallet">Mobile Wallet</option>
            </select>
          </div>
          <div class="col-12 mt-2">
            <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">Add Account</button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div class="col-lg-7">
    <div class="irms-card">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold">Agent Cash Handovers</h2>
        <span class="badge bg-light text-dark border"><?= count($handovers) ?> Records</span>
      </div>
      <div class="irms-card-body p-0">
        <?php if (empty($handovers)): ?>
          <div class="p-4 text-center text-muted">No cash handovers submitted yet.</div>
        <?php else: ?>
          <div class="table-responsive p-3">
            <table class="table table-hover align-middle mb-0 irms-datatable">
              <thead class="table-light">
                <tr>
                  <th class="ps-3">Handover #</th>
                  <th>Agent &rarr; Account</th>
                  <th class="text-end">Amount</th>
                  <th>Status</th>
                  <th class="text-end pe-3">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($handovers as $h): ?>
                  <?php
                    $stBadge = match ($h['status']) {
                        'verified' => 'success',
                        'rejected' => 'danger',
                        default => 'warning',
                    };
                  ?>
                  <tr>
                    <td class="ps-3 small">
                      <div class="fw-semibold"><?= e($h['handover_no']) ?></div>
                      <div class="text-muted" style="font-size:11px;"><?= e(format_dt($h['submitted_at'], 'd M, h:i A')) ?></div>
                    </td>
                    <td class="small">
                      <div class="fw-medium"><?= e($h['agent_name']) ?></div>
                      <div class="text-muted" style="font-size:11px;">&rarr; <?= e($h['to_name']) ?></div>
                    </td>
                    <td class="text-end fw-bold small"><?= e(format_pkr($h['amount'])) ?></td>
                    <td>
                      <span class="badge bg-<?= $stBadge ?> bg-opacity-10 text-<?= $stBadge ?> text-capitalize"><?= e($h['status']) ?></span>
                    </td>
                    <td class="text-end pe-3">
                      <?php if ($h['status'] === 'pending'): ?>
                        <div class="btn-group btn-group-sm">
                          <button type="button" class="btn btn-outline-success verify-hnd-btn" data-id="<?= (int)$h['id'] ?>">Verify</button>
                          <button type="button" class="btn btn-outline-danger reject-hnd-btn" data-id="<?= (int)$h['id'] ?>">Reject</button>
                        </div>
                      <?php else: ?>
                        <span class="small text-muted"><?= e($h['receiver_name'] ?? '—') ?></span>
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
document.querySelectorAll('.verify-hnd-btn').forEach((btn) => {
  btn.addEventListener('click', async () => {
    try {
      const res = await window.irmsFetch('api/handovers.php', { method: 'POST', body: { action: 'verify_handover', id: Number(btn.dataset.id) } });
      alert(res.message);
      window.location.reload();
    } catch (err) { alert(err.message); }
  });
});

document.querySelectorAll('.reject-hnd-btn').forEach((btn) => {
  btn.addEventListener('click', async () => {
    const reason = prompt('Enter rejection reason:');
    if (!reason || !reason.trim()) return;
    try {
      const res = await window.irmsFetch('api/handovers.php', { method: 'POST', body: { action: 'reject_handover', id: Number(btn.dataset.id), reason: reason.trim() } });
      alert(res.message);
      window.location.reload();
    } catch (err) { alert(err.message); }
  });
});

<?php if ($canAddAccount): ?>
document.getElementById('accForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertBox = document.getElementById('accAlert');
  try {
    const res = await window.irmsFetch('api/handovers.php', {
      method: 'POST',
      body: { action: 'create_account', name: document.getElementById('accName').value.trim(), account_type: document.getElementById('accType').value },
    });
    alertBox.className = 'alert alert-success py-2 small';
    alertBox.textContent = res.message;
    alertBox.classList.remove('d-none');
    setTimeout(() => window.location.reload(), 400);
  } catch (err) {
    alertBox.className = 'alert alert-danger py-2 small';
    alertBox.textContent = err.message;
    alertBox.classList.remove('d-none');
  }
});
<?php endif; ?>
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
