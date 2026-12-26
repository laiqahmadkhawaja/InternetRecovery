<?php
/**
 * Field Recovery Agent — Offline Synchronization Center
 * Displays Pending, Synchronized, and Failed operations from IndexedDB.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['agent']);

$pageTitle = 'Offline Sync Center';
$activeNav = 'agent_sync';
require __DIR__ . '/../includes/header.php';
?>

<div class="irms-card mb-3">
  <div class="irms-card-header">
    <div>
      <h2 class="h6 mb-0 fw-bold">Offline Synchronization Center</h2>
      <div class="small text-muted">UUID-protected queue &mdash; zero duplicate submissions</div>
    </div>
    <button type="button" id="syncNowBtn" class="btn btn-sm btn-primary fw-semibold">
      <i class="bi bi-arrow-repeat me-1"></i> Sync Now
    </button>
  </div>
  <div class="irms-card-body py-2">
    <div id="syncAlert" class="alert d-none py-2 small mb-2"></div>
    <div class="row text-center g-2">
      <div class="col-4">
        <div class="p-2 rounded bg-warning bg-opacity-10">
          <div class="small text-muted">Pending</div>
          <div class="h5 fw-bold text-warning mb-0" id="cntPending">0</div>
        </div>
      </div>
      <div class="col-4">
        <div class="p-2 rounded bg-success bg-opacity-10">
          <div class="small text-muted">Synced</div>
          <div class="h5 fw-bold text-success mb-0" id="cntSynced">0</div>
        </div>
      </div>
      <div class="col-4">
        <div class="p-2 rounded bg-danger bg-opacity-10">
          <div class="small text-muted">Failed</div>
          <div class="h5 fw-bold text-danger mb-0" id="cntFailed">0</div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="irms-card">
  <div class="irms-card-header">
    <h3 class="h6 mb-0 fw-bold">Device Queue</h3>
  </div>
  <div class="irms-card-body p-0" id="syncList">
    <div class="p-4 text-center text-muted small">Loading offline queue...</div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const listEl = document.getElementById('syncList');
  const syncBtn = document.getElementById('syncNowBtn');
  const alertBox = document.getElementById('syncAlert');

  function esc(str) {
    const d = document.createElement('div');
    d.textContent = str ?? '';
    return d.innerHTML;
  }

  async function renderQueue() {
    const items = await window.irmsOffline.getQueueItems();
    const pending = items.filter((i) => i.status === 'pending').length;
    const synced = items.filter((i) => i.status === 'synced').length;
    const failed = items.filter((i) => i.status === 'failed').length;

    document.getElementById('cntPending').textContent = pending;
    document.getElementById('cntSynced').textContent = synced;
    document.getElementById('cntFailed').textContent = failed;

    if (items.length === 0) {
      listEl.innerHTML = '<div class="p-4 text-center text-muted small">No offline operations queued on this device.</div>';
      return;
    }

    listEl.innerHTML = '<div class="list-group list-group-flush">' + items.map((item) => {
      const badge = item.status === 'synced'
        ? '<span class="badge bg-success bg-opacity-10 text-success">Synced</span>'
        : (item.status === 'failed'
            ? '<span class="badge bg-danger bg-opacity-10 text-danger">Failed</span>'
            : '<span class="badge bg-warning bg-opacity-10 text-warning">Pending</span>');

      const title = item.operation_type === 'payment'
        ? `Payment: PKR ${Number(item.payload.amount || 0).toLocaleString()}`
        : `Visit: ${esc(item.payload.visit_status)}`;

      const sub = esc(item.payload.customer_name || ('Customer #' + item.payload.customer_id))
        + (item.receipt_no ? ` &middot; ${esc(item.receipt_no)}` : '')
        + (item.error_message ? `<div class="text-danger mt-1">${esc(item.error_message)}</div>` : '');

      return `
        <div class="list-group-item px-3 py-2 d-flex justify-content-between align-items-start gap-2">
          <div>
            <div class="fw-semibold small">${title}</div>
            <div class="small text-muted">${sub}</div>
            <div class="text-muted" style="font-size:10px;">UUID: ${esc(item.client_uuid)}</div>
          </div>
          ${badge}
        </div>
      `;
    }).join('') + '</div>';
  }

  syncBtn.addEventListener('click', async () => {
    syncBtn.disabled = true;
    try {
      const res = await window.irmsOffline.syncPending();
      if (res.offline) {
        alertBox.className = 'alert alert-warning py-2 small';
        alertBox.textContent = 'You are currently offline. Connect to the internet to sync.';
      } else {
        alertBox.className = 'alert alert-success py-2 small';
        alertBox.textContent = `Sync complete: ${res.synced} synced, ${res.failed} failed.`;
      }
      alertBox.classList.remove('d-none');
      await renderQueue();
    } catch (err) {
      alertBox.className = 'alert alert-danger py-2 small';
      alertBox.textContent = err.message;
      alertBox.classList.remove('d-none');
    } finally {
      syncBtn.disabled = false;
    }
  });

  renderQueue();
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
