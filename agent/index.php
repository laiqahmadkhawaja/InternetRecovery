<?php
/**
 * Field Recovery Agent PWA Home (Mobile-First)
 * Shows agent's own today collection summary (without exposing company-wide customer counts).
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/finance.php';

$user = require_role(['agent']);

$todayCollected = (float)(db_fetch_one(
    "SELECT COALESCE(SUM(amount), 0) AS s FROM payments
     WHERE collected_by = ? AND status = 'posted' AND DATE(payment_date) = CURDATE()",
    'i',
    [(int)$user['id']]
)['s'] ?? 0);

$todayCount = (int)(db_fetch_one(
    "SELECT COUNT(*) AS c FROM payments
     WHERE collected_by = ? AND status = 'posted' AND DATE(payment_date) = CURDATE()",
    'i',
    [(int)$user['id']]
)['c'] ?? 0);

$pageTitle = 'Recovery Home';
$activeNav = 'agent_home';
require __DIR__ . '/../includes/header.php';
?>

<div class="irms-card mb-3" style="background: linear-gradient(135deg, #0A192F 0%, #1D4ED8 100%); color:#fff; border:none;">
  <div class="irms-card-body">
    <div class="d-flex justify-content-between align-items-start mb-3">
      <div>
        <div class="small text-white-50">Field Recovery Agent</div>
        <h2 class="h5 fw-bold mb-0"><?= e($user['full_name']) ?></h2>
      </div>
      <span class="badge bg-white text-primary fw-semibold">PWA</span>
    </div>
    <div class="p-3 rounded-3" style="background:rgba(255,255,255,0.12);">
      <div class="small text-white-50">My Collection Today</div>
      <div class="h4 fw-bold mb-0"><?= e(format_pkr($todayCollected)) ?></div>
      <div class="small text-white-50 mt-1"><?= $todayCount ?> receipt(s) today</div>
    </div>
  </div>
</div>

<div class="row g-2 mb-3">
  <div class="col-6">
    <a href="<?= e(url('agent/customers.php')) ?>" class="btn btn-primary w-100 py-3 fw-semibold">
      <i class="bi bi-search d-block fs-4 mb-1"></i>
      Search Customer
    </a>
  </div>
  <div class="col-6">
    <a href="<?= e(url('agent/sync.php')) ?>" class="btn btn-outline-primary w-100 py-3 fw-semibold bg-white">
      <i class="bi bi-arrow-repeat d-block fs-4 mb-1"></i>
      Sync Center <span class="badge bg-danger ms-1 d-none" data-sync-badge>0</span>
    </a>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
