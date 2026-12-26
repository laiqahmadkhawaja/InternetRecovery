<?php
/**
 * Field Recovery Agent — Customer Search & Directory (Online + IndexedDB Offline Fallback)
 * Respects `agent_hide_total_counts`: does not display total customer counts.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$user = require_role(['agent']);

$pageTitle = 'Customer Search';
$activeNav = 'agent_customers';
require __DIR__ . '/../includes/header.php';
?>

<div class="irms-card mb-3">
  <div class="irms-card-body p-3">
    <div class="input-group">
      <span class="input-group-text bg-white"><i class="bi bi-search text-primary"></i></span>
      <input type="search" id="agentSearchInput" class="form-control"
             placeholder="Search customer name, phone, or account #..." autofocus>
    </div>
    <div class="d-flex gap-2 mt-2">
      <button type="button" class="btn btn-sm btn-primary flex-fill mode-btn active" data-mode="search">All Search</button>
      <button type="button" class="btn btn-sm btn-outline-primary flex-fill mode-btn" data-mode="assigned">My Assigned</button>
    </div>
  </div>
</div>

<div id="offlineNotice" class="alert alert-warning py-2 small d-none">
  <i class="bi bi-wifi-off me-1"></i> Offline mode: showing cached customers from this device.
</div>

<div id="agentSearchResults" class="d-flex flex-column gap-2">
  <div class="irms-card p-4 text-center text-muted small">
    Type a customer name, phone, or account # to search.
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const input = document.getElementById('agentSearchInput');
  const resultsEl = document.getElementById('agentSearchResults');
  const offlineNotice = document.getElementById('offlineNotice');
  const modeBtns = document.querySelectorAll('.mode-btn');
  let currentMode = 'search';
  let timer = null;

  function statusBadge(st) {
    if (st === 'active') return '<span class="badge bg-success bg-opacity-10 text-success">Active</span>';
    if (st === 'suspended') return '<span class="badge bg-warning bg-opacity-10 text-warning">Suspended</span>';
    return '<span class="badge bg-danger bg-opacity-10 text-danger">Disconnected</span>';
  }

  function esc(str) {
    const d = document.createElement('div');
    d.textContent = str ?? '';
    return d.innerHTML;
  }

  function renderCustomers(list, q) {
    if (!list || list.length === 0) {
      resultsEl.innerHTML = `<div class="irms-card p-4 text-center text-muted small">
        ${q ? 'No matching customers found.' : 'No assigned customers yet. Type a name above to search.'}
      </div>`;
      return;
    }

    resultsEl.innerHTML = list.map((c) => {
      const pending = Number(c.pending_amount || 0);
      return `
        <a href="customer.php?id=${c.id}" class="irms-card text-decoration-none text-dark p-3 d-block">
          <div class="d-flex justify-content-between align-items-start gap-2">
            <div>
              <div class="fw-bold">${esc(c.full_name)}</div>
              <div class="small text-muted">${esc(c.account_no)} &middot; ${esc(c.area_name)}</div>
              <div class="small text-muted">${esc(c.phone)}</div>
            </div>
            <div class="text-end">
              ${statusBadge(c.connection_status)}
              <div class="fw-bold mt-1 ${pending > 0 ? 'text-danger' : 'text-success'}">
                PKR ${Number(pending > 0 ? pending : c.monthly_fee).toLocaleString()}
              </div>
              <div class="text-muted" style="font-size:11px;">
                ${pending > 0 ? 'Pending Due' : 'Monthly Fee'}
              </div>
            </div>
          </div>
        </a>
      `;
    }).join('');
  }

  async function loadCustomers() {
    const q = input.value.trim();
    resultsEl.innerHTML = '<div class="irms-card p-3"><div class="irms-skeleton" style="height:48px;"></div></div>';

    if (!navigator.onLine) {
      offlineNotice.classList.remove('d-none');
      const cached = await window.irmsOffline.searchCachedCustomers(q);
      renderCustomers(cached, q);
      return;
    }

    try {
      offlineNotice.classList.add('d-none');
      const res = await window.irmsFetch(`api/agent_customers.php?mode=${encodeURIComponent(currentMode)}&q=${encodeURIComponent(q)}`);
      if (res.customers && res.customers.length > 0) {
        window.irmsOffline.cacheCustomers(res.customers).catch(() => {});
      }
      renderCustomers(res.customers, q);
    } catch (err) {
      offlineNotice.classList.remove('d-none');
      const cached = await window.irmsOffline.searchCachedCustomers(q);
      renderCustomers(cached, q);
    }
  }

  modeBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      modeBtns.forEach((b) => { b.classList.remove('btn-primary', 'active'); b.classList.add('btn-outline-primary'); });
      btn.classList.remove('btn-outline-primary');
      btn.classList.add('btn-primary', 'active');
      currentMode = btn.dataset.mode;
      loadCustomers();
    });
  });

  input.addEventListener('input', () => {
    clearTimeout(timer);
    timer = setTimeout(loadCustomers, 250);
  });

  loadCustomers();
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
