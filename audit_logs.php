<?php
/**
 * Immutable Audit Logs Viewer (Admin, Accountant)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_role(['admin', 'accountant']);

$logs = db_fetch_all(
    "SELECT a.*, u.username, u.full_name
     FROM audit_logs a
     LEFT JOIN users u ON u.id = a.user_id
     ORDER BY a.id DESC LIMIT 150"
);

$pageTitle = 'Audit Logs';
$activeNav = 'audit_logs';
require __DIR__ . '/includes/header.php';
?>

<div class="irms-card">
  <div class="irms-card-header">
    <h2 class="h6 mb-0 fw-bold">Security &amp; Financial Audit Trail</h2>
    <span class="badge bg-light text-dark border">Latest 150</span>
  </div>
  <div class="irms-card-body p-0">
    <div class="table-responsive p-3">
      <table class="table table-sm table-hover align-middle mb-0 irms-datatable">
        <thead class="table-light">
          <tr>
            <th class="ps-3">Time</th>
            <th>User</th>
            <th>Action</th>
            <th>Entity</th>
            <th>Details</th>
            <th class="pe-3">IP</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($logs as $l): ?>
            <tr>
              <td class="ps-3 small text-muted text-nowrap"><?= e(format_dt($l['created_at'], 'd M, h:i A')) ?></td>
              <td class="small fw-medium"><?= e($l['username'] ?? 'system') ?></td>
              <td class="small"><span class="badge bg-light text-dark border"><?= e($l['action']) ?></span></td>
              <td class="small text-muted"><?= e($l['entity_type']) ?><?= $l['entity_id'] ? ' #' . (int)$l['entity_id'] : '' ?></td>
              <td class="small text-muted text-truncate" style="max-width:260px;"><?= e($l['new_values'] ?? '—') ?></td>
              <td class="pe-3 small text-muted"><?= e($l['ip_address'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
