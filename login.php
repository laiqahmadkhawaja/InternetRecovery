<?php
/**
 * Unified Login Page (Desktop & Mobile PWA)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    $u = current_user();
    redirect($u['role'] === 'agent' ? 'agent/index.php' : 'dashboard.php');
}

$error = null;
$usernameInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf(false);
    $usernameInput = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $res = attempt_login($usernameInput, $password);
    if ($res['ok']) {
        $loggedUser = $res['user'];
        set_flash('success', 'Welcome back, ' . $loggedUser['full_name'] . '.');
        redirect($loggedUser['role'] === 'agent' ? 'agent/index.php' : 'dashboard.php');
    }
    $error = $res['error'];
}

$ispName = get_setting('isp_name', 'IRMS FiberNet ISP');
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#0A192F">
  <meta name="irms-base-url" content="<?= e(BASE_URL) ?>">
  <title>Sign In | <?= e($ispName) ?></title>
  <link rel="manifest" href="<?= e(url('manifest.json')) ?>">
  <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/icons/icon-192.svg')) ?>">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body class="irms-auth-bg">
  <div class="irms-auth-card">
    <div class="d-flex align-items-center gap-3 mb-4">
      <span class="irms-brand-badge" style="width:44px;height:44px;font-size:18px;">IR</span>
      <div>
        <h1 class="h5 fw-bold mb-0 text-dark"><?= e($ispName) ?></h1>
        <div class="small text-muted">Internet Recovery Management System</div>
      </div>
    </div>

    <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?> py-2 small" role="alert">
        <?= e($flash['message']) ?>
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="alert alert-danger py-2 small d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-exclamation-circle-fill"></i>
        <span><?= e($error) ?></span>
      </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('login.php')) ?>" novalidate>
      <?= csrf_field() ?>
      <div class="mb-3">
        <label for="username" class="form-label fw-semibold small">Username</label>
        <div class="input-group">
          <span class="input-group-text bg-light"><i class="bi bi-person text-muted"></i></span>
          <input type="text" class="form-control" id="username" name="username"
                 value="<?= e($usernameInput) ?>" placeholder="Enter username" required autofocus autocomplete="username">
        </div>
      </div>

      <div class="mb-4">
        <label for="password" class="form-label fw-semibold small">Password</label>
        <div class="input-group">
          <span class="input-group-text bg-light"><i class="bi bi-lock text-muted"></i></span>
          <input type="password" class="form-control" id="password" name="password"
                 placeholder="Enter password" required autocomplete="current-password">
        </div>
      </div>

      <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
        <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
      </button>
    </form>

    <div class="mt-4 pt-3 border-top d-flex justify-content-between align-items-center small text-muted">
      <span>PKR &middot; Asia/Karachi</span>
      <span class="irms-status-pill" data-network-pill>
        <span class="irms-status-dot"></span>
        <span data-network-label>Online</span>
      </span>
    </div>
  </div>

  <script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
