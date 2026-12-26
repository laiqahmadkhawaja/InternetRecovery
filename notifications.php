<?php
/**
 * Notifications Center
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_login();

$notifications = db_fetch_all(
    "SELECT * FROM notifications
     WHERE user_id = ? OR role_target = ?
     ORDER BY id DESC LIMIT 50",
    'is',
    [(int)$user['id'], $user['role']]
);

$pageTitle = 'Notifications';
$activeNav = 'notifications';
require __DIR__ . '/includes/header.php';
?>

<div class="irms-card">
  <div class="irms-card-header">
    <h2 class="h6 mb-0 fw-bold">Notifications</h2>
    <button type="button" id="markAllReadBtn" class="btn btn-sm btn-outline-primary">Mark All Read</button>
  </div>
  <div class="irms-card-body p-0">
    <?php if (empty($notifications)): ?>
      <div class="p-4 text-center text-muted small">No notifications yet.</div>
    <?php else: ?>
      <div class="list-group list-group-flush">
        <?php foreach ($notifications as $n): ?>
          <div class="list-group-item px-3 py-3 <?= (int)$n['is_read'] === 0 ? 'bg-primary bg-opacity-10' : '' ?>">
            <div class="d-flex justify-content-between">
              <div class="fw-semibold small"><?= e($n['title']) ?></div>
              <span class="text-muted small"><?= e(format_dt($n['created_at'])) ?></span>
            </div>
            <div class="small text-muted mt-1"><?= e($n['message']) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
document.getElementById('markAllReadBtn').addEventListener('click', async () => {
  await window.irmsFetch('api/notifications.php', { method: 'POST', body: {} });
  window.location.reload();
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
