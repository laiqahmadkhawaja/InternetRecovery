<?php
/**
 * Users & Roles Management (Admin Only)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$admin = require_role('admin');

$users = db_fetch_all(
    "SELECT id, username, full_name, phone, email, role, customer_scope, is_active, last_login_at, created_at
     FROM users ORDER BY id ASC"
);

$pageTitle = 'Users & Roles';
$activeNav = 'users';
require __DIR__ . '/includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="irms-card">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold" id="userFormTitle">Add Staff User</h2>
        <button type="button" id="resetUserFormBtn" class="btn btn-sm btn-outline-secondary d-none">Cancel Edit</button>
      </div>
      <div class="irms-card-body">
        <div id="userFormAlert" class="alert d-none py-2 small" role="alert"></div>
        <form id="userForm">
          <input type="hidden" id="userId" value="">
          <div class="mb-3">
            <label for="uUsername" class="form-label small fw-semibold">Username</label>
            <input type="text" class="form-control" id="uUsername" required pattern="[a-zA-Z0-9_.-]{3,50}" placeholder="e.g. agent2">
          </div>
          <div class="mb-3">
            <label for="uFullName" class="form-label small fw-semibold">Full Name</label>
            <input type="text" class="form-control" id="uFullName" required placeholder="e.g. Bilal Ahmed">
          </div>
          <div class="mb-3">
            <label for="uRole" class="form-label small fw-semibold">Role</label>
            <select class="form-select" id="uRole" required>
              <option value="agent">Field Recovery Agent</option>
              <option value="manager">Recovery Manager</option>
              <option value="accountant">Accountant</option>
              <option value="admin">Administrator</option>
            </select>
          </div>
          <div class="mb-3" id="uScopeWrap">
            <label for="uScope" class="form-label small fw-semibold">Agent Customer Visibility</label>
            <select class="form-select" id="uScope">
              <option value="assigned">Assigned Customers Only (Search)</option>
              <option value="all">All Customers (Search)</option>
            </select>
          </div>
          <div class="mb-3">
            <label for="uPhone" class="form-label small fw-semibold">Phone</label>
            <input type="text" class="form-control" id="uPhone" placeholder="03XX-XXXXXXX">
          </div>
          <div class="mb-3">
            <label for="uEmail" class="form-label small fw-semibold">Email (optional)</label>
            <input type="email" class="form-control" id="uEmail" placeholder="name@isp.local">
          </div>
          <div class="mb-4">
            <label for="uPassword" class="form-label small fw-semibold">
              Password <span id="uPasswordHint" class="text-muted fw-normal">(min 8 chars)</span>
            </label>
            <input type="password" class="form-control" id="uPassword" minlength="8" required>
          </div>
          <button type="submit" class="btn btn-primary w-100 fw-semibold" id="userSubmitBtn">
            <i class="bi bi-person-plus-fill me-1"></i> Create User
          </button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="irms-card">
      <div class="irms-card-header">
        <h2 class="h6 mb-0 fw-bold">Staff Directory</h2>
        <span class="badge bg-light text-dark border"><?= count($users) ?> Accounts</span>
      </div>
      <div class="irms-card-body p-0">
        <div class="table-responsive p-3">
          <table class="table table-hover align-middle mb-0 irms-datatable" id="usersTable">
            <thead class="table-light">
              <tr>
                <th class="ps-3">User</th>
                <th>Role</th>
                <th>Status</th>
                <th>Last Login</th>
                <th class="text-end pe-3">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): ?>
                <tr>
                  <td class="ps-3">
                    <div class="fw-semibold"><?= e($u['full_name']) ?></div>
                    <div class="small text-muted">@<?= e($u['username']) ?><?= $u['phone'] ? ' &middot; ' . e($u['phone']) : '' ?></div>
                  </td>
                  <td>
                    <span class="badge-role badge-role-<?= e($u['role']) ?>"><?= e($u['role']) ?></span>
                    <?php if ($u['role'] === 'agent'): ?>
                      <div class="text-muted mt-1" style="font-size:11px;">
                        <?= ($u['customer_scope'] ?? 'assigned') === 'all' ? 'All Customers' : 'Assigned Only' ?>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ((int)$u['is_active'] === 1): ?>
                      <span class="badge bg-success bg-opacity-10 text-success">Active</span>
                    <?php else: ?>
                      <span class="badge bg-danger bg-opacity-10 text-danger">Inactive</span>
                    <?php endif; ?>
                  </td>
                  <td class="small text-muted"><?= e(format_dt($u['last_login_at'])) ?></td>
                  <td class="text-end pe-3">
                    <div class="btn-group btn-group-sm">
                      <button type="button" class="btn btn-outline-primary edit-user-btn"
                              data-user='<?= e(json_encode([
                                  'id' => (int)$u['id'],
                                  'username' => $u['username'],
                                  'full_name' => $u['full_name'],
                                  'phone' => $u['phone'] ?? '',
                                  'email' => $u['email'] ?? '',
                                  'role' => $u['role'],
                                  'customer_scope' => $u['customer_scope'] ?? 'assigned',
                              ])) ?>'>
                        Edit
                      </button>
                      <?php if ((int)$u['id'] !== (int)$admin['id']): ?>
                        <button type="button" class="btn btn-outline-<?= (int)$u['is_active'] === 1 ? 'danger' : 'success' ?> toggle-user-btn"
                                data-id="<?= (int)$u['id'] ?>">
                          <?= (int)$u['is_active'] === 1 ? 'Disable' : 'Enable' ?>
                        </button>
                      <?php endif; ?>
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
  const form = document.getElementById('userForm');
  const alertBox = document.getElementById('userFormAlert');
  const userIdEl = document.getElementById('userId');
  const usernameEl = document.getElementById('uUsername');
  const fullNameEl = document.getElementById('uFullName');
  const roleEl = document.getElementById('uRole');
  const scopeWrapEl = document.getElementById('uScopeWrap');
  const scopeEl = document.getElementById('uScope');
  const phoneEl = document.getElementById('uPhone');
  const emailEl = document.getElementById('uEmail');
  const passwordEl = document.getElementById('uPassword');
  const passwordHintEl = document.getElementById('uPasswordHint');
  const formTitleEl = document.getElementById('userFormTitle');
  const submitBtnEl = document.getElementById('userSubmitBtn');
  const resetBtnEl = document.getElementById('resetUserFormBtn');

  function showAlert(type, msg) {
    alertBox.className = `alert alert-${type} py-2 small`;
    alertBox.textContent = msg;
    alertBox.classList.remove('d-none');
  }

  function syncScopeVisibility() {
    scopeWrapEl.classList.toggle('d-none', roleEl.value !== 'agent');
  }
  roleEl.addEventListener('change', syncScopeVisibility);
  syncScopeVisibility();

  function resetForm() {
    userIdEl.value = '';
    form.reset();
    usernameEl.disabled = false;
    scopeEl.value = 'assigned';
    syncScopeVisibility();
    passwordEl.required = true;
    passwordHintEl.textContent = '(min 8 chars)';
    formTitleEl.textContent = 'Add Staff User';
    submitBtnEl.innerHTML = '<i class="bi bi-person-plus-fill me-1"></i> Create User';
    resetBtnEl.classList.add('d-none');
    alertBox.classList.add('d-none');
  }

  resetBtnEl.addEventListener('click', resetForm);

  document.querySelectorAll('.edit-user-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const u = JSON.parse(btn.getAttribute('data-user'));
      userIdEl.value = u.id;
      usernameEl.value = u.username;
      usernameEl.disabled = true;
      fullNameEl.value = u.full_name;
      roleEl.value = u.role;
      scopeEl.value = u.customer_scope || 'assigned';
      syncScopeVisibility();
      phoneEl.value = u.phone;
      emailEl.value = u.email;
      passwordEl.value = '';
      passwordEl.required = false;
      passwordHintEl.textContent = '(leave blank to keep current)';
      formTitleEl.textContent = 'Edit User: @' + u.username;
      submitBtnEl.innerHTML = '<i class="bi bi-check-lg me-1"></i> Save Changes';
      resetBtnEl.classList.remove('d-none');
      alertBox.classList.add('d-none');
    });
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const isEdit = userIdEl.value !== '';
    const payload = {
      action: isEdit ? 'update' : 'create',
      id: isEdit ? Number(userIdEl.value) : undefined,
      username: usernameEl.value.trim(),
      full_name: fullNameEl.value.trim(),
      role: roleEl.value,
      customer_scope: scopeEl.value,
      phone: phoneEl.value.trim(),
      email: emailEl.value.trim(),
      password: passwordEl.value,
    };

    try {
      const res = await window.irmsFetch('api/users.php', { method: 'POST', body: payload });
      showAlert('success', res.message || 'Saved.');
      setTimeout(() => window.location.reload(), 500);
    } catch (err) {
      showAlert('danger', err.message);
    }
  });

  document.querySelectorAll('.toggle-user-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      try {
        await window.irmsFetch('api/users.php', {
          method: 'POST',
          body: { action: 'toggle_status', id: Number(btn.getAttribute('data-id')) },
        });
        window.location.reload();
      } catch (err) {
        alert(err.message);
      }
    });
  });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
