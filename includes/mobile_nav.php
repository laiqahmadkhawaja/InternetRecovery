<?php
/**
 * Mobile Bottom Navigation Bar (Visible on < 992px)
 */
declare(strict_types=1);

$user = current_user();
$role = $user['role'] ?? 'agent';
$activeNav = $activeNav ?? '';
?>
<nav class="irms-mobile-nav" aria-label="Mobile Navigation">
  <?php if ($role === 'agent'): ?>
    <a href="<?= e(url('agent/index.php')) ?>" class="irms-mobile-nav-item <?= $activeNav === 'agent_home' ? 'active' : '' ?>">
      <i class="bi bi-house-door-fill"></i>
      <span>Home</span>
    </a>
    <a href="<?= e(url('agent/customers.php')) ?>" class="irms-mobile-nav-item <?= $activeNav === 'agent_customers' ? 'active' : '' ?>">
      <i class="bi bi-search"></i>
      <span>Search</span>
    </a>
    <a href="<?= e(url('agent/handover.php')) ?>" class="irms-mobile-nav-item <?= $activeNav === 'agent_handover' ? 'active' : '' ?>">
      <i class="bi bi-safe2-fill"></i>
      <span>Handover</span>
    </a>
    <a href="<?= e(url('agent/sync.php')) ?>" class="irms-mobile-nav-item <?= $activeNav === 'agent_sync' ? 'active' : '' ?>">
      <i class="bi bi-arrow-repeat"></i>
      <span>Sync <span class="badge bg-danger d-none" data-sync-badge>0</span></span>
    </a>
  <?php else: ?>
    <a href="<?= e(url('dashboard.php')) ?>" class="irms-mobile-nav-item <?= $activeNav === 'dashboard' ? 'active' : '' ?>">
      <i class="bi bi-grid-1x2-fill"></i>
      <span>Dashboard</span>
    </a>
    <a href="<?= e(url('billing.php')) ?>" class="irms-mobile-nav-item <?= $activeNav === 'billing' ? 'active' : '' ?>">
      <i class="bi bi-receipt-cutoff"></i>
      <span>Billing</span>
    </a>
    <a href="<?= e(url('handovers.php')) ?>" class="irms-mobile-nav-item <?= $activeNav === 'handovers' ? 'active' : '' ?>">
      <i class="bi bi-safe2-fill"></i>
      <span>Cash</span>
    </a>
    <a href="<?= e(url('customers.php')) ?>" class="irms-mobile-nav-item <?= $activeNav === 'customers' ? 'active' : '' ?>">
      <i class="bi bi-person-lines-fill"></i>
      <span>Customers</span>
    </a>
  <?php endif; ?>
</nav>
