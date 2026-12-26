<?php
/**
 * Role-Aware Sidebar Navigation
 */
declare(strict_types=1);

$user = current_user();
$role = $user['role'] ?? 'agent';
$activeNav = $activeNav ?? '';
$ispName = get_setting('isp_name', 'IRMS');
?>
<aside id="irmsSidebar" class="irms-sidebar">
  <a href="<?= e(url($role === 'agent' ? 'agent/index.php' : 'dashboard.php')) ?>" class="irms-brand">
    <span class="irms-brand-badge">IR</span>
    <span class="irms-brand-text">
      <span class="irms-brand-title"><?= e($ispName) ?></span>
      <span class="irms-brand-sub">Recovery &amp; Billing</span>
    </span>
  </a>

  <nav class="irms-nav-scroll">
    <?php if ($role === 'agent'): ?>
      <div class="irms-nav-label">Field Recovery</div>
      <a href="<?= e(url('agent/index.php')) ?>" class="irms-nav-link <?= $activeNav === 'agent_home' ? 'active' : '' ?>">
        <i class="bi bi-speedometer2"></i> Recovery Home
      </a>
      <a href="<?= e(url('agent/customers.php')) ?>" class="irms-nav-link <?= $activeNav === 'agent_customers' ? 'active' : '' ?>">
        <i class="bi bi-search"></i> Search Customers
      </a>
      <a href="<?= e(url('agent/handover.php')) ?>" class="irms-nav-link <?= $activeNav === 'agent_handover' ? 'active' : '' ?>">
        <i class="bi bi-safe2-fill"></i> Cash Handover
      </a>
      <a href="<?= e(url('agent/sync.php')) ?>" class="irms-nav-link <?= $activeNav === 'agent_sync' ? 'active' : '' ?>">
        <i class="bi bi-arrow-repeat"></i> Sync Center
        <span class="badge bg-danger ms-auto d-none" data-sync-badge>0</span>
      </a>
      <a href="<?= e(url('notifications.php')) ?>" class="irms-nav-link <?= $activeNav === 'notifications' ? 'active' : '' ?>">
        <i class="bi bi-bell-fill"></i> Notifications
      </a>
    <?php else: ?>
      <div class="irms-nav-label">Overview</div>
      <a href="<?= e(url('dashboard.php')) ?>" class="irms-nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>">
        <i class="bi bi-grid-1x2-fill"></i> Dashboard
      </a>
      <a href="<?= e(url('reports.php')) ?>" class="irms-nav-link <?= $activeNav === 'reports' ? 'active' : '' ?>">
        <i class="bi bi-bar-chart-fill"></i> Reports
      </a>
      <a href="<?= e(url('daily_report.php')) ?>" class="irms-nav-link <?= $activeNav === 'daily_report' ? 'active' : '' ?>">
        <i class="bi bi-journal-check"></i> Daily Closing
      </a>

      <div class="irms-nav-label mt-3">Billing &amp; Recovery</div>
      <a href="<?= e(url('billing.php')) ?>" class="irms-nav-link <?= $activeNav === 'billing' ? 'active' : '' ?>">
        <i class="bi bi-receipt-cutoff"></i> Billing &amp; Sheet
      </a>
      <a href="<?= e(url('payments.php')) ?>" class="irms-nav-link <?= $activeNav === 'payments' ? 'active' : '' ?>">
        <i class="bi bi-cash-stack"></i> Payments
      </a>
      <a href="<?= e(url('handovers.php')) ?>" class="irms-nav-link <?= $activeNav === 'handovers' ? 'active' : '' ?>">
        <i class="bi bi-safe2-fill"></i> Cash &amp; Handovers
      </a>
      <a href="<?= e(url('expenses.php')) ?>" class="irms-nav-link <?= $activeNav === 'expenses' ? 'active' : '' ?>">
        <i class="bi bi-credit-card-2-back-fill"></i> Expenses
      </a>
      <?php if (has_role(['admin', 'accountant'])): ?>
        <a href="<?= e(url('salaries.php')) ?>" class="irms-nav-link <?= $activeNav === 'salaries' ? 'active' : '' ?>">
          <i class="bi bi-wallet-fill"></i> Staff Salaries
        </a>
      <?php endif; ?>

      <div class="irms-nav-label mt-3">Operations</div>
      <a href="<?= e(url('customers.php')) ?>" class="irms-nav-link <?= $activeNav === 'customers' ? 'active' : '' ?>">
        <i class="bi bi-person-lines-fill"></i> Customers
      </a>
      <?php if (has_role(['admin', 'manager'])): ?>
        <a href="<?= e(url('areas_packages.php')) ?>" class="irms-nav-link <?= $activeNav === 'areas_packages' ? 'active' : '' ?>">
          <i class="bi bi-diagram-3-fill"></i> Areas &amp; Packages
        </a>
        <a href="<?= e(url('assignments.php')) ?>" class="irms-nav-link <?= $activeNav === 'assignments' ? 'active' : '' ?>">
          <i class="bi bi-person-check-fill"></i> Agent Assignments
        </a>
      <?php endif; ?>

      <div class="irms-nav-label mt-3">System</div>
      <a href="<?= e(url('notifications.php')) ?>" class="irms-nav-link <?= $activeNav === 'notifications' ? 'active' : '' ?>">
        <i class="bi bi-bell-fill"></i> Notifications
      </a>
      <?php if (has_role(['admin', 'accountant'])): ?>
        <a href="<?= e(url('audit_logs.php')) ?>" class="irms-nav-link <?= $activeNav === 'audit_logs' ? 'active' : '' ?>">
          <i class="bi bi-shield-check"></i> Audit Logs
        </a>
      <?php endif; ?>
      <?php if (has_role('admin')): ?>
        <a href="<?= e(url('users.php')) ?>" class="irms-nav-link <?= $activeNav === 'users' ? 'active' : '' ?>">
          <i class="bi bi-people-fill"></i> Users &amp; Roles
        </a>
        <a href="<?= e(url('settings.php')) ?>" class="irms-nav-link <?= $activeNav === 'settings' ? 'active' : '' ?>">
          <i class="bi bi-gear-fill"></i> Settings
        </a>
      <?php endif; ?>
    <?php endif; ?>
  </nav>

  <div class="p-3 border-top border-white border-opacity-10 small text-secondary">
    <div>Timezone: Asia/Karachi</div>
    <div>Version: <?= e(APP_VERSION) ?></div>
  </div>
</aside>
