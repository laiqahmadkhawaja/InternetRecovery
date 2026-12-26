<?php
/**
 * Customer Management (Admin, Manager can edit; Accountant can view)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_role(['admin', 'manager', 'accountant']);
$canEdit = has_role(['admin', 'manager']);

$areas = db_fetch_all("SELECT id, name, code FROM areas WHERE is_active = 1 ORDER BY name ASC");
$packages = db_fetch_all("SELECT id, name, speed_label, monthly_price FROM packages WHERE is_active = 1 ORDER BY monthly_price ASC");
$agents = db_fetch_all("SELECT id, full_name, username FROM users WHERE role = 'agent' AND is_active = 1 ORDER BY full_name ASC");

$q = trim((string)($_GET['q'] ?? ''));
$areaFilter = (int)($_GET['area_id'] ?? 0);
$statusFilter = trim((string)($_GET['status'] ?? ''));

$sql = "SELECT c.*, a.name AS area_name, p.name AS package_name, p.speed_label, p.monthly_price,
               COALESCE(c.custom_price, p.monthly_price) AS effective_price,
               aca.agent_id AS assigned_agent_id,
               u.full_name AS assigned_agent_name
        FROM customers c
        INNER JOIN areas a ON a.id = c.area_id
        INNER JOIN packages p ON p.id = c.package_id
        LEFT JOIN agent_customer_assignments aca ON aca.customer_id = c.id AND aca.is_active = 1
        LEFT JOIN users u ON u.id = aca.agent_id
        WHERE 1=1";
$types = '';
$params = [];

if ($q !== '') {
    $like = '%' . $q . '%';
    $sql .= " AND (c.full_name LIKE ? OR c.phone LIKE ? OR c.account_no LIKE ? OR c.address LIKE ?)";
    $types .= 'ssss';
    array_push($params, $like, $like, $like, $like);
}
if ($areaFilter > 0) {
    $sql .= " AND c.area_id = ?";
    $types .= 'i';
    $params[] = $areaFilter;
}
if (in_array($statusFilter, ['active', 'suspended', 'disconnected'], true)) {
    $sql .= " AND c.connection_status = ?";
    $types .= 's';
    $params[] = $statusFilter;
}
$sql .= " ORDER BY c.id DESC LIMIT 200";
$customers = db_fetch_all($sql, $types, $params);

$pageTitle = 'Customers';
$activeNav = 'customers';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <form method="get" class="d-flex flex-wrap gap-2 flex-grow-1" style="max-width:760px;">
    <input type="text" name="q" value="<?= e($q) ?>" class="form-control form-control-sm" style="max-width:240px;" placeholder="Search name, phone, account #...">
    <select name="area_id" class="form-select form-select-sm" style="max-width:170px;">
      <option value="">All Areas</option>
      <?php foreach ($areas as $a): ?>
        <option value="<?= (int)$a['id'] ?>" <?= $areaFilter === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="status" class="form-select form-select-sm" style="max-width:150px;">
      <option value="">All Statuses</option>
      <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
      <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Suspended</option>
      <option value="disconnected" <?= $statusFilter === 'disconnected' ? 'selected' : '' ?>>Disconnected</option>
    </select>
    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search me-1"></i> Filter</button>
    <?php if ($q !== '' || $areaFilter > 0 || $statusFilter !== ''): ?>
      <a href="<?= e(url('customers.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
    <?php endif; ?>
  </form>

  <?php if ($canEdit): ?>
    <button type="button" id="toggleCustomerFormBtn" class="btn btn-sm btn-primary fw-semibold">
      <i class="bi bi-person-plus-fill me-1"></i> New Customer
    </button>
  <?php endif; ?>
</div>

<?php if ($canEdit): ?>
<div id="customerFormPanel" class="irms-card mb-4 d-none">
  <div class="irms-card-header">
    <h2 class="h6 mb-0 fw-bold" id="custFormTitle">Add New Customer</h2>
    <button type="button" id="closeCustomerFormBtn" class="btn btn-sm btn-outline-secondary">Close</button>
  </div>
  <div class="irms-card-body">
    <div id="custFormAlert" class="alert d-none py-2 small"></div>
    <form id="customerForm" class="row g-3">
      <input type="hidden" id="custId">
      <div class="col-md-3">
        <label class="form-label small fw-semibold" for="custAccountNo">Account # (auto if blank)</label>
        <input type="text" class="form-control text-uppercase" id="custAccountNo" placeholder="CUST-0001">
      </div>
      <div class="col-md-5">
        <label class="form-label small fw-semibold" for="custFullName">Full Name *</label>
        <input type="text" class="form-control" id="custFullName" required placeholder="Customer full name">
      </div>
      <div class="col-md-4">
        <label class="form-label small fw-semibold" for="custFatherName">Father / Husband Name</label>
        <input type="text" class="form-control" id="custFatherName" placeholder="Optional">
      </div>

      <div class="col-md-3">
        <label class="form-label small fw-semibold" for="custPhone">Primary Phone *</label>
        <input type="text" class="form-control" id="custPhone" required placeholder="03XX-XXXXXXX">
      </div>
      <div class="col-md-3">
        <label class="form-label small fw-semibold" for="custAltPhone">Alt Phone</label>
        <input type="text" class="form-control" id="custAltPhone" placeholder="Optional">
      </div>
      <div class="col-md-3">
        <label class="form-label small fw-semibold" for="custCnic">CNIC</label>
        <input type="text" class="form-control" id="custCnic" placeholder="35202-XXXXXXX-X">
      </div>
      <div class="col-md-3">
        <label class="form-label small fw-semibold" for="custBillingDay">Billing Day (1-28)</label>
        <input type="number" class="form-control" id="custBillingDay" min="1" max="28" value="1">
      </div>

      <div class="col-md-4">
        <label class="form-label small fw-semibold" for="custArea">Service Area *</label>
        <select class="form-select" id="custArea" required>
          <option value="">Select Area...</option>
          <?php foreach ($areas as $a): ?>
            <option value="<?= (int)$a['id'] ?>"><?= e($a['name']) ?> (<?= e($a['code']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-5">
        <label class="form-label small fw-semibold" for="custPackage">Fixed Package *</label>
        <select class="form-select" id="custPackage" required>
          <option value="">Select Package...</option>
          <?php foreach ($packages as $p): ?>
            <option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?> &mdash; <?= e(format_pkr($p['monthly_price'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label small fw-semibold" for="custCustomPrice">Custom Price (PKR)</label>
        <input type="number" step="1" min="1" class="form-control" id="custCustomPrice" placeholder="Optional override">
      </div>

      <div class="col-md-5">
        <label class="form-label small fw-semibold" for="custAddress">Street / House Address *</label>
        <input type="text" class="form-control" id="custAddress" required placeholder="House #, Street #, Sector / Mohalla">
      </div>
      <div class="col-md-3">
        <label class="form-label small fw-semibold" for="custAgentId">Assign Recovery Agent</label>
        <select class="form-select" id="custAgentId">
          <option value="">Unassigned</option>
          <?php foreach ($agents as $ag): ?>
            <option value="<?= (int)$ag['id'] ?>"><?= e($ag['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label small fw-semibold" for="custNotes">Notes</label>
        <input type="text" class="form-control" id="custNotes" placeholder="Optional notes">
      </div>

      <div class="col-12">
        <button type="submit" class="btn btn-primary fw-semibold px-4" id="custSubmitBtn">Save Customer</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="irms-card">
  <div class="irms-card-header">
    <h2 class="h6 mb-0 fw-bold">Customer Directory</h2>
    <span class="badge bg-light text-dark border"><?= count($customers) ?> Records</span>
  </div>
  <div class="irms-card-body p-0">
    <?php if (empty($customers)): ?>
      <div class="p-4 text-center text-muted">No customers match your filter criteria.</div>
    <?php else: ?>
      <div class="table-responsive p-3">
        <table class="table table-hover align-middle mb-0 irms-datatable">
          <thead class="table-light">
            <tr>
              <th class="ps-3">Account / Name</th>
              <th>Area &amp; Address</th>
              <th>Package</th>
              <th>Assigned Agent</th>
              <th>Status</th>
              <th class="text-end pe-3">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($customers as $c): ?>
              <?php
                $stColor = match ($c['connection_status']) {
                    'active' => 'success',
                    'suspended' => 'warning',
                    default => 'danger',
                };
              ?>
              <tr>
                <td class="ps-3">
                  <div class="fw-semibold">
                    <a href="<?= e(url('customer_view.php?id=' . (int)$c['id'])) ?>" class="text-decoration-none">
                      <?= e($c['full_name']) ?>
                    </a>
                  </div>
                  <div class="small text-muted"><?= e($c['account_no']) ?> &middot; <?= e($c['phone']) ?></div>
                </td>
                <td>
                  <div class="small fw-medium"><?= e($c['area_name']) ?></div>
                  <div class="small text-muted text-truncate" style="max-width:220px;"><?= e($c['address']) ?></div>
                </td>
                <td>
                  <div class="small fw-semibold"><?= e(format_pkr($c['effective_price'])) ?></div>
                  <div class="small text-muted"><?= e($c['package_name']) ?></div>
                </td>
                <td class="small">
                  <?= $c['assigned_agent_name'] ? e($c['assigned_agent_name']) : '<span class="text-muted">Unassigned</span>' ?>
                </td>
                <td>
                  <span class="badge bg-<?= $stColor ?> bg-opacity-10 text-<?= $stColor ?> text-capitalize">
                    <?= e($c['connection_status']) ?>
                  </span>
                </td>
                <td class="text-end pe-3">
                  <div class="btn-group btn-group-sm">
                    <a href="<?= e(url('customer_view.php?id=' . (int)$c['id'])) ?>" class="btn btn-outline-secondary">View</a>
                    <?php if ($canEdit): ?>
                      <button type="button" class="btn btn-outline-primary edit-cust-btn"
                              data-cust='<?= e(json_encode([
                                  'id' => (int)$c['id'],
                                  'account_no' => $c['account_no'],
                                  'full_name' => $c['full_name'],
                                  'father_name' => $c['father_name'] ?? '',
                                  'phone' => $c['phone'],
                                  'alt_phone' => $c['alt_phone'] ?? '',
                                  'cnic' => $c['cnic'] ?? '',
                                  'address' => $c['address'],
                                  'area_id' => (int)$c['area_id'],
                                  'package_id' => (int)$c['package_id'],
                                  'custom_price' => $c['custom_price'] !== null ? (float)$c['custom_price'] : '',
                                  'billing_day' => (int)$c['billing_day'],
                                  'agent_id' => $c['assigned_agent_id'] ? (int)$c['assigned_agent_id'] : '',
                                  'notes' => $c['notes'] ?? '',
                              ])) ?>'>Edit</button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($canEdit): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const panel = document.getElementById('customerFormPanel');
  const toggleBtn = document.getElementById('toggleCustomerFormBtn');
  const closeBtn = document.getElementById('closeCustomerFormBtn');
  const form = document.getElementById('customerForm');
  const alertBox = document.getElementById('custFormAlert');
  const titleEl = document.getElementById('custFormTitle');

  const f = {
    id: document.getElementById('custId'),
    accountNo: document.getElementById('custAccountNo'),
    fullName: document.getElementById('custFullName'),
    fatherName: document.getElementById('custFatherName'),
    phone: document.getElementById('custPhone'),
    altPhone: document.getElementById('custAltPhone'),
    cnic: document.getElementById('custCnic'),
    billingDay: document.getElementById('custBillingDay'),
    areaId: document.getElementById('custArea'),
    packageId: document.getElementById('custPackage'),
    customPrice: document.getElementById('custCustomPrice'),
    address: document.getElementById('custAddress'),
    agentId: document.getElementById('custAgentId'),
    notes: document.getElementById('custNotes'),
  };

  function openNew() {
    f.id.value = '';
    form.reset();
    f.accountNo.disabled = false;
    f.billingDay.value = '1';
    titleEl.textContent = 'Add New Customer';
    alertBox.classList.add('d-none');
    panel.classList.remove('d-none');
    panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  toggleBtn.addEventListener('click', openNew);
  closeBtn.addEventListener('click', () => panel.classList.add('d-none'));

  document.querySelectorAll('.edit-cust-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const c = JSON.parse(btn.getAttribute('data-cust'));
      f.id.value = c.id;
      f.accountNo.value = c.account_no;
      f.accountNo.disabled = true;
      f.fullName.value = c.full_name;
      f.fatherName.value = c.father_name;
      f.phone.value = c.phone;
      f.altPhone.value = c.alt_phone;
      f.cnic.value = c.cnic;
      f.billingDay.value = c.billing_day;
      f.areaId.value = c.area_id;
      f.packageId.value = c.package_id;
      f.customPrice.value = c.custom_price;
      f.address.value = c.address;
      f.agentId.value = c.agent_id || '';
      f.notes.value = c.notes;
      titleEl.textContent = 'Edit Customer: ' + c.account_no;
      alertBox.classList.add('d-none');
      panel.classList.remove('d-none');
      panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const isEdit = f.id.value !== '';
    try {
      const res = await window.irmsFetch('api/customers.php', {
        method: 'POST',
        body: {
          action: isEdit ? 'update' : 'create',
          id: isEdit ? Number(f.id.value) : undefined,
          account_no: f.accountNo.value.trim(),
          full_name: f.fullName.value.trim(),
          father_name: f.fatherName.value.trim(),
          phone: f.phone.value.trim(),
          alt_phone: f.altPhone.value.trim(),
          cnic: f.cnic.value.trim(),
          billing_day: Number(f.billingDay.value || 1),
          area_id: Number(f.areaId.value),
          package_id: Number(f.packageId.value),
          custom_price: f.customPrice.value !== '' ? Number(f.customPrice.value) : '',
          address: f.address.value.trim(),
          agent_id: f.agentId.value !== '' ? Number(f.agentId.value) : 0,
          notes: f.notes.value.trim(),
        },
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
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
