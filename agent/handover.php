<?php
/**
 * Field Recovery Agent — Cash Handover (Mobile-First PWA)
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/finance.php';

$user = require_role(['agent']);
$floatId = get_default_cash_account_id((int)$user['id'], 'agent');
$floatAcc = db_fetch_one("SELECT * FROM cash_accounts WHERE id = ? LIMIT 1", 'i', [$floatId]);
$floatBalance = (float)($floatAcc['current_balance'] ?? 0);

$officeAccounts = db_fetch_all(
    "SELECT id, name, account_type FROM cash_accounts WHERE account_type != 'agent_float' AND is_active = 1 ORDER BY id ASC"
);

$myHandovers = db_fetch_all(
    "SELECT ah.*, ta.name AS to_name
     FROM agent_handovers ah
     INNER JOIN cash_accounts ta ON ta.id = ah.to_account_id
     WHERE ah.agent_id = ?
     ORDER BY ah.id DESC LIMIT 20",
    'i',
    [(int)$user['id']]
);

$pageTitle = 'Cash Handover';
$activeNav = 'agent_handover';
require __DIR__ . '/../includes/header.php';
?>

<div class="irms-card mb-3">
  <div class="irms-card-body text-center">
    <div class="small text-muted">Cash in Hand (Float Balance)</div>
    <div class="h3 fw-bold text-primary mb-0"><?= e(format_pkr($floatBalance)) ?></div>
  </div>
</div>

<div class="irms-card mb-3">
  <div class="irms-card-header">
    <h2 class="h6 mb-0 fw-bold">Submit Cash Handover</h2>
  </div>
  <div class="irms-card-body">
    <div id="hndAlert" class="alert d-none py-2 small"></div>
    <form id="hndForm">
      <div class="mb-3">
        <label class="form-label small fw-semibold" for="hndTo">Handover To</label>
        <select class="form-select" id="hndTo" required>
          <?php foreach ($officeAccounts as $oa): ?>
            <option value="<?= (int)$oa['id'] ?>"><?= e($oa['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold" for="hndAmount">Amount (PKR)</label>
        <input type="number" step="1" min="1" max="<?= e((string)max(1, (int)$floatBalance)) ?>"
               class="form-control form-control-lg fw-bold" id="hndAmount"
               value="<?= e((string)(int)$floatBalance) ?>" required>
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold" for="hndNotes">Notes (optional)</label>
        <input type="text" class="form-control" id="hndNotes" placeholder="e.g. Evening cash deposit">
      </div>
      <button type="submit" class="btn btn-primary w-100 fw-semibold" <?= $floatBalance <= 0 ? 'disabled' : '' ?>>
        Submit Handover
      </button>
    </form>
  </div>
</div>

<div class="irms-card">
  <div class="irms-card-header">
    <h3 class="h6 mb-0 fw-bold">Recent Handovers</h3>
  </div>
  <div class="irms-card-body p-0">
    <?php if (empty($myHandovers)): ?>
      <div class="p-3 text-center text-muted small">No handovers submitted yet.</div>
    <?php else: ?>
      <div class="list-group list-group-flush">
        <?php foreach ($myHandovers as $mh): ?>
          <div class="list-group-item px-3 py-2 d-flex justify-content-between align-items-center">
            <div class="small">
              <div class="fw-semibold"><?= e($mh['handover_no']) ?> &rarr; <?= e($mh['to_name']) ?></div>
              <div class="text-muted"><?= e(format_dt($mh['submitted_at'], 'd M, h:i A')) ?></div>
            </div>
            <div class="text-end">
              <div class="fw-bold small"><?= e(format_pkr($mh['amount'])) ?></div>
              <span class="badge bg-<?= $mh['status'] === 'verified' ? 'success' : ($mh['status'] === 'rejected' ? 'danger' : 'warning') ?> bg-opacity-10 text-<?= $mh['status'] === 'verified' ? 'success' : ($mh['status'] === 'rejected' ? 'danger' : 'warning') ?> text-capitalize">
                <?= e($mh['status']) ?>
              </span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
document.getElementById('hndForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertBox = document.getElementById('hndAlert');
  try {
    const res = await window.irmsFetch('api/handovers.php', {
      method: 'POST',
      body: {
        action: 'submit_handover',
        to_account_id: Number(document.getElementById('hndTo').value),
        amount: Number(document.getElementById('hndAmount').value),
        notes: document.getElementById('hndNotes').value.trim(),
      },
    });
    alertBox.className = 'alert alert-success py-2 small';
    alertBox.textContent = res.message;
    alertBox.classList.remove('d-none');
    setTimeout(() => window.location.reload(), 500);
  } catch (err) {
    alertBox.className = 'alert alert-danger py-2 small';
    alertBox.textContent = err.message;
    alertBox.classList.remove('d-none');
  }
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
