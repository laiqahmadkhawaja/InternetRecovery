<?php
/**
 * Areas & Fixed Packages Management (Admin, Manager)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_role(['admin', 'manager']);

$areas = db_fetch_all(
    "SELECT a.*, (SELECT COUNT(*) FROM customers c WHERE c.area_id = a.id AND c.is_active = 1) AS customer_count
     FROM areas a ORDER BY a.name ASC"
);

$packages = db_fetch_all(
    "SELECT p.*, (SELECT COUNT(*) FROM customers c WHERE c.package_id = p.id AND c.is_active = 1) AS customer_count
     FROM packages p ORDER BY p.monthly_price ASC"
);

$pageTitle = 'Areas & Packages';
$activeNav = 'areas_packages';
require __DIR__ . '/includes/header.php';
?>

<div class="row g-4">
  <!-- Service Areas -->
  <div class="col-lg-6">
    <div class="irms-card mb-3">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold" id="areaFormTitle">Add Service Area</h2>
        <button type="button" id="areaResetBtn" class="btn btn-sm btn-outline-secondary d-none">Cancel</button>
      </div>
      <div class="irms-card-body">
        <div id="areaAlert" class="alert d-none py-2 small"></div>
        <form id="areaForm" class="row g-2">
          <input type="hidden" id="areaId">
          <div class="col-sm-7">
            <label class="form-label small fw-semibold" for="areaName">Area Name</label>
            <input type="text" class="form-control" id="areaName" required placeholder="e.g. DHA Phase 5">
          </div>
          <div class="col-sm-5">
            <label class="form-label small fw-semibold" for="areaCode">Code</label>
            <input type="text" class="form-control text-uppercase" id="areaCode" required pattern="[A-Za-z0-9_-]{2,20}" placeholder="e.g. DHA5">
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold" for="areaDesc">Description (optional)</label>
            <input type="text" class="form-control" id="areaDesc" placeholder="Sector / street coverage">
          </div>
          <div class="col-12 mt-3">
            <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold" id="areaSubmitBtn">
              <i class="bi bi-plus-lg me-1"></i> Add Area
            </button>
          </div>
        </form>
      </div>
    </div>

    <div class="irms-card">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Service Areas</h3>
        <span class="badge bg-light text-dark border"><?= count($areas) ?> Areas</span>
      </div>
      <div class="irms-card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="ps-3">Area</th>
                <th>Customers</th>
                <th>Status</th>
                <th class="text-end pe-3">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($areas as $a): ?>
                <tr>
                  <td class="ps-3">
                    <div class="fw-semibold"><?= e($a['name']) ?> <span class="badge bg-light text-dark border ms-1"><?= e($a['code']) ?></span></div>
                    <?php if ($a['description']): ?>
                      <div class="small text-muted"><?= e($a['description']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="small"><?= (int)$a['customer_count'] ?></td>
                  <td>
                    <span class="badge bg-<?= (int)$a['is_active'] === 1 ? 'success' : 'secondary' ?> bg-opacity-10 text-<?= (int)$a['is_active'] === 1 ? 'success' : 'secondary' ?>">
                      <?= (int)$a['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                    </span>
                  </td>
                  <td class="text-end pe-3">
                    <div class="btn-group btn-group-sm">
                      <button type="button" class="btn btn-outline-primary edit-area-btn"
                              data-area='<?= e(json_encode(['id' => (int)$a['id'], 'name' => $a['name'], 'code' => $a['code'], 'description' => $a['description'] ?? ''])) ?>'>Edit</button>
                      <button type="button" class="btn btn-outline-<?= (int)$a['is_active'] === 1 ? 'danger' : 'success' ?> toggle-area-btn"
                              data-id="<?= (int)$a['id'] ?>"><?= (int)$a['is_active'] === 1 ? 'Disable' : 'Enable' ?></button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <!-- Fixed Internet Packages -->
  <div class="col-lg-6">
    <div class="irms-card mb-3">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold" id="pkgFormTitle">Add Fixed Package</h2>
        <button type="button" id="pkgResetBtn" class="btn btn-sm btn-outline-secondary d-none">Cancel</button>
      </div>
      <div class="irms-card-body">
        <div id="pkgAlert" class="alert d-none py-2 small"></div>
        <form id="pkgForm" class="row g-2">
          <input type="hidden" id="pkgId">
          <div class="col-sm-6">
            <label class="form-label small fw-semibold" for="pkgName">Package Name</label>
            <input type="text" class="form-control" id="pkgName" required placeholder="e.g. Home Fiber 15Mbps">
          </div>
          <div class="col-sm-3">
            <label class="form-label small fw-semibold" for="pkgSpeed">Speed</label>
            <input type="text" class="form-control" id="pkgSpeed" required placeholder="15 Mbps">
          </div>
          <div class="col-sm-3">
            <label class="form-label small fw-semibold" for="pkgPrice">Fee (PKR)</label>
            <input type="number" step="1" min="1" class="form-control" id="pkgPrice" required placeholder="3000">
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold" for="pkgDesc">Description (optional)</label>
            <input type="text" class="form-control" id="pkgDesc" placeholder="Fixed monthly subscription plan">
          </div>
          <div class="col-12 mt-3">
            <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold" id="pkgSubmitBtn">
              <i class="bi bi-plus-lg me-1"></i> Add Package
            </button>
          </div>
        </form>
      </div>
    </div>

    <div class="irms-card">
      <div class="irms-card-header">
        <h3 class="h6 mb-0 fw-bold">Fixed Internet Packages</h3>
        <span class="badge bg-light text-dark border"><?= count($packages) ?> Plans</span>
      </div>
      <div class="irms-card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="ps-3">Package</th>
                <th>Monthly Fee</th>
                <th>Status</th>
                <th class="text-end pe-3">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($packages as $p): ?>
                <tr>
                  <td class="ps-3">
                    <div class="fw-semibold"><?= e($p['name']) ?></div>
                    <div class="small text-muted">
                      <span class="badge bg-primary bg-opacity-10 text-primary"><?= e($p['speed_label']) ?></span>
                      &middot; <?= (int)$p['customer_count'] ?> customers
                    </div>
                  </td>
                  <td class="fw-semibold"><?= e(format_pkr($p['monthly_price'])) ?></td>
                  <td>
                    <span class="badge bg-<?= (int)$p['is_active'] === 1 ? 'success' : 'secondary' ?> bg-opacity-10 text-<?= (int)$p['is_active'] === 1 ? 'success' : 'secondary' ?>">
                      <?= (int)$p['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                    </span>
                  </td>
                  <td class="text-end pe-3">
                    <div class="btn-group btn-group-sm">
                      <button type="button" class="btn btn-outline-primary edit-pkg-btn"
                              data-pkg='<?= e(json_encode(['id' => (int)$p['id'], 'name' => $p['name'], 'speed_label' => $p['speed_label'], 'monthly_price' => (float)$p['monthly_price'], 'description' => $p['description'] ?? ''])) ?>'>Edit</button>
                      <button type="button" class="btn btn-outline-<?= (int)$p['is_active'] === 1 ? 'danger' : 'success' ?> toggle-pkg-btn"
                              data-id="<?= (int)$p['id'] ?>"><?= (int)$p['is_active'] === 1 ? 'Disable' : 'Enable' ?></button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  // Areas
  const areaForm = document.getElementById('areaForm');
  const areaId = document.getElementById('areaId');
  const areaName = document.getElementById('areaName');
  const areaCode = document.getElementById('areaCode');
  const areaDesc = document.getElementById('areaDesc');
  const areaAlert = document.getElementById('areaAlert');
  const areaTitle = document.getElementById('areaFormTitle');
  const areaSubmit = document.getElementById('areaSubmitBtn');
  const areaReset = document.getElementById('areaResetBtn');

  areaReset.addEventListener('click', () => {
    areaId.value = '';
    areaForm.reset();
    areaTitle.textContent = 'Add Service Area';
    areaSubmit.innerHTML = '<i class="bi bi-plus-lg me-1"></i> Add Area';
    areaReset.classList.add('d-none');
    areaAlert.classList.add('d-none');
  });

  document.querySelectorAll('.edit-area-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const a = JSON.parse(btn.getAttribute('data-area'));
      areaId.value = a.id;
      areaName.value = a.name;
      areaCode.value = a.code;
      areaDesc.value = a.description;
      areaTitle.textContent = 'Edit Area: ' + a.code;
      areaSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i> Save Area';
      areaReset.classList.remove('d-none');
    });
  });

  areaForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await window.irmsFetch('api/areas.php', {
        method: 'POST',
        body: {
          action: areaId.value ? 'update' : 'create',
          id: areaId.value ? Number(areaId.value) : undefined,
          name: areaName.value.trim(),
          code: areaCode.value.trim().toUpperCase(),
          description: areaDesc.value.trim(),
        },
      });
      areaAlert.className = 'alert alert-success py-2 small';
      areaAlert.textContent = res.message;
      areaAlert.classList.remove('d-none');
      setTimeout(() => window.location.reload(), 400);
    } catch (err) {
      areaAlert.className = 'alert alert-danger py-2 small';
      areaAlert.textContent = err.message;
      areaAlert.classList.remove('d-none');
    }
  });

  document.querySelectorAll('.toggle-area-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      try {
        await window.irmsFetch('api/areas.php', { method: 'POST', body: { action: 'toggle_status', id: Number(btn.dataset.id) } });
        window.location.reload();
      } catch (err) { alert(err.message); }
    });
  });

  // Packages
  const pkgForm = document.getElementById('pkgForm');
  const pkgId = document.getElementById('pkgId');
  const pkgName = document.getElementById('pkgName');
  const pkgSpeed = document.getElementById('pkgSpeed');
  const pkgPrice = document.getElementById('pkgPrice');
  const pkgDesc = document.getElementById('pkgDesc');
  const pkgAlert = document.getElementById('pkgAlert');
  const pkgTitle = document.getElementById('pkgFormTitle');
  const pkgSubmit = document.getElementById('pkgSubmitBtn');
  const pkgReset = document.getElementById('pkgResetBtn');

  pkgReset.addEventListener('click', () => {
    pkgId.value = '';
    pkgForm.reset();
    pkgTitle.textContent = 'Add Fixed Package';
    pkgSubmit.innerHTML = '<i class="bi bi-plus-lg me-1"></i> Add Package';
    pkgReset.classList.add('d-none');
    pkgAlert.classList.add('d-none');
  });

  document.querySelectorAll('.edit-pkg-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const p = JSON.parse(btn.getAttribute('data-pkg'));
      pkgId.value = p.id;
      pkgName.value = p.name;
      pkgSpeed.value = p.speed_label;
      pkgPrice.value = p.monthly_price;
      pkgDesc.value = p.description;
      pkgTitle.textContent = 'Edit Package: ' + p.name;
      pkgSubmit.innerHTML = '<i class="bi bi-check-lg me-1"></i> Save Package';
      pkgReset.classList.remove('d-none');
    });
  });

  pkgForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await window.irmsFetch('api/packages.php', {
        method: 'POST',
        body: {
          action: pkgId.value ? 'update' : 'create',
          id: pkgId.value ? Number(pkgId.value) : undefined,
          name: pkgName.value.trim(),
          speed_label: pkgSpeed.value.trim(),
          monthly_price: Number(pkgPrice.value),
          description: pkgDesc.value.trim(),
        },
      });
      pkgAlert.className = 'alert alert-success py-2 small';
      pkgAlert.textContent = res.message;
      pkgAlert.classList.remove('d-none');
      setTimeout(() => window.location.reload(), 400);
    } catch (err) {
      pkgAlert.className = 'alert alert-danger py-2 small';
      pkgAlert.textContent = err.message;
      pkgAlert.classList.remove('d-none');
    }
  });

  document.querySelectorAll('.toggle-pkg-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      try {
        await window.irmsFetch('api/packages.php', { method: 'POST', body: { action: 'toggle_status', id: Number(btn.dataset.id) } });
        window.location.reload();
      } catch (err) { alert(err.message); }
    });
  });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
