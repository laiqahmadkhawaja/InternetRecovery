<?php
/**
 * Application Settings (Admin Only)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$admin = require_role('admin');

$pageTitle = 'Application Settings';
$activeNav = 'settings';
require __DIR__ . '/includes/header.php';
?>

<div class="irms-card" style="max-width:640px;">
  <div class="irms-card-header">
    <h2 class="h6 mb-0 fw-bold">System Configuration</h2>
  </div>
  <div class="irms-card-body">
    <div id="setAlert" class="alert d-none py-2 small"></div>
    <form id="settingsForm" class="row g-3">
      <div class="col-12">
        <label class="form-label small fw-semibold" for="sIspName">ISP / Company Name</label>
        <input type="text" class="form-control" id="sIspName" value="<?= e(get_setting('isp_name', 'IRMS FiberNet ISP')) ?>" required>
      </div>
      <div class="col-md-4">
        <label class="form-label small fw-semibold" for="sInvPrefix">Invoice Prefix</label>
        <input type="text" class="form-control" id="sInvPrefix" value="<?= e(get_setting('invoice_prefix', 'INV-')) ?>" required>
      </div>
      <div class="col-md-4">
        <label class="form-label small fw-semibold" for="sRcpPrefix">Receipt Prefix</label>
        <input type="text" class="form-control" id="sRcpPrefix" value="<?= e(get_setting('receipt_prefix', 'RCP-')) ?>" required>
      </div>
      <div class="col-md-4">
        <label class="form-label small fw-semibold" for="sDueDay">Default Due Day (1-28)</label>
        <input type="number" min="1" max="28" class="form-control" id="sDueDay" value="<?= e(get_setting('default_due_day', '10')) ?>" required>
      </div>
      <div class="col-12">
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" id="sHideTotals" <?= get_setting('agent_hide_total_counts', '1') === '1' ? 'checked' : '' ?>>
          <label class="form-check-label small fw-semibold" for="sHideTotals">
            Hide total customer counts from Field Recovery Agents (search-only mode)
          </label>
        </div>
      </div>
      <div class="col-12">
        <button type="submit" class="btn btn-primary fw-semibold px-4">Save Settings</button>
      </div>
    </form>
  </div>
</div>

<script>
document.getElementById('settingsForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertBox = document.getElementById('setAlert');
  try {
    const res = await window.irmsFetch('api/settings.php', {
      method: 'POST',
      body: {
        isp_name: document.getElementById('sIspName').value.trim(),
        invoice_prefix: document.getElementById('sInvPrefix').value.trim(),
        receipt_prefix: document.getElementById('sRcpPrefix').value.trim(),
        default_due_day: Number(document.getElementById('sDueDay').value),
        agent_hide_total_counts: document.getElementById('sHideTotals').checked ? '1' : '0',
      },
    });
    alertBox.className = 'alert alert-success py-2 small';
    alertBox.textContent = res.message;
    alertBox.classList.remove('d-none');
  } catch (err) {
    alertBox.className = 'alert alert-danger py-2 small';
    alertBox.textContent = err.message;
    alertBox.classList.remove('d-none');
  }
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
