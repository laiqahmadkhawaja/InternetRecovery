<?php
/**
 * Agent-Customer Assignments Management (Admin, Manager)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_role(['admin', 'manager']);

$agents = db_fetch_all("SELECT id, full_name, username FROM users WHERE role = 'agent' AND is_active = 1 ORDER BY full_name ASC");
$areas = db_fetch_all("SELECT id, name FROM areas WHERE is_active = 1 ORDER BY name ASC");

$areaFilter = (int)($_GET['area_id'] ?? 0);
$agentFilter = (int)($_GET['agent_id'] ?? 0);

$custSql = "SELECT c.id, c.account_no, c.full_name, c.phone, a.name AS area_name, u.full_name AS current_agent
            FROM customers c
            INNER JOIN areas a ON a.id = c.area_id
            LEFT JOIN agent_customer_assignments aca ON aca.customer_id = c.id AND aca.is_active = 1
            LEFT JOIN users u ON u.id = aca.agent_id
            WHERE c.is_active = 1";
$cTypes = '';
$cParams = [];
if ($areaFilter > 0) {
    $custSql .= " AND c.area_id = ?";
    $cTypes .= 'i';
    $cParams[] = $areaFilter;
}
$custSql .= " ORDER BY a.name ASC, c.full_name ASC LIMIT 250";
$customers = db_fetch_all($custSql, $cTypes, $cParams);

$assignSql = "SELECT aca.id, aca.assigned_at, u.full_name AS agent_name, c.id AS customer_id,
                     c.account_no, c.full_name AS customer_name, a.name AS area_name
              FROM agent_customer_assignments aca
              INNER JOIN users u ON u.id = aca.agent_id
              INNER JOIN customers c ON c.id = aca.customer_id
              INNER JOIN areas a ON a.id = c.area_id
              WHERE aca.is_active = 1";
$aTypes = '';
$aParams = [];
if ($agentFilter > 0) {
    $assignSql .= " AND aca.agent_id = ?";
    $aTypes .= 'i';
    $aParams[] = $agentFilter;
}
$assignSql .= " ORDER BY aca.id DESC LIMIT 250";
$assignments = db_fetch_all($assignSql, $aTypes, $aParams);

$pageTitle = 'Agent Assignments';
$activeNav = 'assignments';
require __DIR__ . '/includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="irms-card">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold">Assign Customers to Agent</h2>
        <form method="get" class="d-flex gap-2">
          <select name="area_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All Areas</option>
            <?php foreach ($areas as $ar): ?>
              <option value="<?= (int)$ar['id'] ?>" <?= $areaFilter === (int)$ar['id'] ? 'selected' : '' ?>><?= e($ar['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>
      <div class="irms-card-body">
        <div id="assignAlert" class="alert d-none py-2 small"></div>
        <div class="d-flex gap-2 mb-3">
          <select id="targetAgentId" class="form-select form-select-sm">
            <option value="">Select Recovery Agent...</option>
            <?php foreach ($agents as $ag): ?>
              <option value="<?= (int)$ag['id'] ?>"><?= e($ag['full_name']) ?> (@<?= e($ag['username']) ?>)</option>
            <?php endforeach; ?>
          </select>
          <button type="button" id="assignSelectedBtn" class="btn btn-sm btn-primary text-nowrap fw-semibold">
            Assign Selected
          </button>
        </div>

        <div class="table-responsive" style="max-height:420px; overflow-y:auto;">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light sticky-top">
              <tr>
                <th style="width:32px;"><input type="checkbox" id="selectAllCust" class="form-check-input"></th>
                <th>Customer</th>
                <th>Area</th>
                <th>Current Agent</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($customers)): ?>
                <tr><td colspan="4" class="text-center text-muted py-3">No active customers found.</td></tr>
              <?php else: ?>
                <?php foreach ($customers as $c): ?>
                  <tr>
                    <td><input type="checkbox" class="form-check-input cust-chk" value="<?= (int)$c['id'] ?>"></td>
                    <td>
                      <div class="fw-medium small"><?= e($c['full_name']) ?></div>
                      <div class="text-muted" style="font-size:11px;"><?= e($c['account_no']) ?></div>
                    </td>
                    <td class="small"><?= e($c['area_name']) ?></td>
                    <td class="small"><?= $c['current_agent'] ? e($c['current_agent']) : '<span class="text-muted">None</span>' ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="irms-card">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold">Active Assignments</h2>
        <form method="get" class="d-flex gap-2">
          <select name="agent_id" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All Agents</option>
            <?php foreach ($agents as $ag): ?>
              <option value="<?= (int)$ag['id'] ?>" <?= $agentFilter === (int)$ag['id'] ? 'selected' : '' ?>><?= e($ag['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>
      <div class="irms-card-body p-0">
        <div class="table-responsive" style="max-height:490px; overflow-y:auto;">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light sticky-top">
              <tr>
                <th class="ps-3">Customer</th>
                <th>Agent</th>
                <th class="text-end pe-3">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($assignments)): ?>
                <tr><td colspan="3" class="text-center text-muted py-4">No active assignments.</td></tr>
              <?php else: ?>
                <?php foreach ($assignments as $as): ?>
                  <tr>
                    <td class="ps-3">
                      <div class="fw-medium small"><?= e($as['customer_name']) ?></div>
                      <div class="text-muted" style="font-size:11px;"><?= e($as['account_no']) ?> &middot; <?= e($as['area_name']) ?></div>
                    </td>
                    <td class="small fw-medium"><?= e($as['agent_name']) ?></td>
                    <td class="text-end pe-3">
                      <button type="button" class="btn btn-sm btn-outline-danger unassign-btn" data-id="<?= (int)$as['id'] ?>">Unassign</button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const selectAll = document.getElementById('selectAllCust');
  const chks = () => Array.from(document.querySelectorAll('.cust-chk'));
  const alertBox = document.getElementById('assignAlert');

  if (selectAll) {
    selectAll.addEventListener('change', () => {
      chks().forEach((c) => { c.checked = selectAll.checked; });
    });
  }

  document.getElementById('assignSelectedBtn').addEventListener('click', async () => {
    const agentId = Number(document.getElementById('targetAgentId').value);
    const ids = chks().filter((c) => c.checked).map((c) => Number(c.value));
    try {
      const res = await window.irmsFetch('api/assignments.php', {
        method: 'POST',
        body: { action: 'assign_bulk', agent_id: agentId, customer_ids: ids },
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

  document.querySelectorAll('.unassign-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      try {
        await window.irmsFetch('api/assignments.php', {
          method: 'POST',
          body: { action: 'unassign', id: Number(btn.dataset.id) },
        });
        window.location.reload();
      } catch (err) { alert(err.message); }
    });
  });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
