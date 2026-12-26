<?php
/**
 * Shared HTML Head & Topbar Shell
 * Expects $pageTitle (string) and $activeNav (string)
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$user = current_user();
$ispName = get_setting('isp_name', 'IRMS FiberNet ISP');
$pageTitle = $pageTitle ?? 'Dashboard';
$activeNav = $activeNav ?? '';
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#0A192F">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="irms-base-url" content="<?= e(BASE_URL) ?>">
  <title><?= e($pageTitle) ?> | <?= e($ispName) ?></title>
  <link rel="manifest" href="<?= e(url('manifest.json')) ?>">
  <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/icons/icon-192.svg')) ?>">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="irms-shell">
  <div id="irmsSidebarBackdrop" class="d-none position-fixed top-0 start-0 w-100 h-100 bg-dark bg-opacity-50" style="z-index:1025;"></div>
  <?php require __DIR__ . '/sidebar.php'; ?>
  <div class="irms-main">
    <header class="irms-topbar">
      <div class="d-flex align-items-center gap-3">
        <button type="button" id="irmsSidebarToggle" class="btn btn-light btn-sm d-lg-none border" aria-label="Toggle Menu">
          <i class="bi bi-list fs-5"></i>
        </button>
        <div>
          <h1 class="h6 mb-0 fw-bold text-dark"><?= e($pageTitle) ?></h1>
          <div class="small text-muted d-none d-sm-block"><?= e($ispName) ?> &middot; PKR</div>
        </div>
      </div>

      <div class="d-flex align-items-center gap-3">
        <span class="irms-status-pill" data-network-pill>
          <span class="irms-status-dot"></span>
          <span data-network-label>Online</span>
        </span>
        <?php if ($user): ?>
          <div class="dropdown">
            <button class="btn btn-light btn-sm border d-flex align-items-center gap-2 dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
              <i class="bi bi-person-circle text-primary"></i>
              <span class="d-none d-md-inline fw-medium"><?= e($user['full_name']) ?></span>
              <span class="badge-role badge-role-<?= e($user['role']) ?>"><?= e($user['role']) ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
              <li class="px-3 py-2 border-bottom">
                <div class="fw-semibold small"><?= e($user['full_name']) ?></div>
                <div class="text-muted" style="font-size:11px;">@<?= e($user['username']) ?> &middot; <?= e(ucfirst($user['role'])) ?></div>
              </li>
              <li>
                <form method="post" action="<?= e(url('logout.php')) ?>" class="m-0">
                  <?= csrf_field() ?>
                  <button type="submit" class="dropdown-item text-danger d-flex align-items-center gap-2 py-2">
                    <i class="bi bi-box-arrow-right"></i> Sign Out
                  </button>
                </form>
              </li>
            </ul>
          </div>
        <?php endif; ?>
      </div>
    </header>

    <main class="irms-content">
      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show shadow-sm border-0" role="alert">
          <?= e($flash['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>
