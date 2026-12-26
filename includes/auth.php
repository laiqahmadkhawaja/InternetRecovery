<?php
/**
 * Authentication & Role-Based Access Control (RBAC)
 * Roles: admin, manager, accountant, agent
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/**
 * Central Role-Permission Matrix
 */
function role_permissions(): array
{
    return [
        'admin' => ['*'],
        'manager' => [
            'dashboard.view',
            'customers.view', 'customers.manage',
            'areas.view', 'areas.manage',
            'packages.view', 'packages.manage',
            'assignments.manage',
            'billing.view', 'billing.generate',
            'payments.view', 'payments.collect',
            'visits.view',
            'handovers.view', 'handovers.verify',
            'reports.view',
            'notifications.view',
        ],
        'accountant' => [
            'dashboard.view',
            'customers.view',
            'billing.view', 'billing.generate',
            'payments.view', 'payments.collect', 'payments.reverse', 'payments.adjust',
            'cash_accounts.view', 'cash_accounts.manage',
            'handovers.view', 'handovers.verify',
            'reports.view',
            'audit.view',
            'notifications.view',
        ],
        'agent' => [
            'agent.app',
            'customers.assigned.view',
            'payments.collect',
            'visits.create',
            'handovers.submit',
            'sync.use',
            'notifications.view',
        ],
    ];
}

function current_user(): ?array
{
    start_secure_session();
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function has_role(string|array $roles): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    $allowed = is_array($roles) ? $roles : [$roles];
    return in_array($user['role'], $allowed, true);
}

function has_permission(string $permission): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    $matrix = role_permissions();
    $perms = $matrix[$user['role']] ?? [];
    if (in_array('*', $perms, true)) {
        return true;
    }
    return in_array($permission, $perms, true);
}

/**
 * Attempt login with username & password.
 * Returns ['ok' => bool, 'error' => ?string, 'user' => ?array]
 */
function attempt_login(string $username, string $password): array
{
    $username = trim($username);
    if ($username === '' || $password === '') {
        return ['ok' => false, 'error' => 'Username and password are required.', 'user' => null];
    }

    $user = db_fetch_one(
        "SELECT id, username, full_name, phone, email, password_hash, role, is_active
         FROM users WHERE username = ? LIMIT 1",
        's',
        [$username]
    );

    if (!$user || !password_verify($password, $user['password_hash'])) {
        audit_log('auth.login_failed', 'users', $user['id'] ?? null, null, ['username' => $username]);
        return ['ok' => false, 'error' => 'Invalid username or password.', 'user' => null];
    }

    if ((int)$user['is_active'] !== 1) {
        audit_log('auth.login_blocked_inactive', 'users', (int)$user['id']);
        return ['ok' => false, 'error' => 'Your account is deactivated. Contact administrator.', 'user' => null];
    }

    start_secure_session();
    session_regenerate_id(true);
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

    $sessionUser = [
        'id' => (int)$user['id'],
        'username' => $user['username'],
        'full_name' => $user['full_name'],
        'phone' => $user['phone'],
        'email' => $user['email'],
        'role' => $user['role'],
    ];
    $_SESSION['user'] = $sessionUser;

    db_query("UPDATE users SET last_login_at = NOW() WHERE id = ?", 'i', [$sessionUser['id']]);
    audit_log('auth.login_success', 'users', $sessionUser['id'], null, ['role' => $sessionUser['role']], $sessionUser['id']);

    return ['ok' => true, 'error' => null, 'user' => $sessionUser];
}

function logout_user(): void
{
    start_secure_session();
    $user = $_SESSION['user'] ?? null;
    if ($user) {
        audit_log('auth.logout', 'users', (int)$user['id'], null, null, (int)$user['id']);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Require authenticated web user, else redirect to login.
 */
function require_login(): array
{
    $user = current_user();
    if (!$user) {
        set_flash('warning', 'Please sign in to continue.');
        redirect('login.php');
    }

    // Re-verify active status from DB so deactivated users are immediately locked out
    $fresh = db_fetch_one("SELECT id, is_active, role, full_name FROM users WHERE id = ? LIMIT 1", 'i', [(int)$user['id']]);
    if (!$fresh || (int)$fresh['is_active'] !== 1) {
        logout_user();
        set_flash('danger', 'Your account is no longer active.');
        redirect('login.php');
    }
    $_SESSION['user']['role'] = $fresh['role'];
    $_SESSION['user']['full_name'] = $fresh['full_name'];

    return $_SESSION['user'];
}

/**
 * Require one of the specified roles for a web page.
 */
function require_role(string|array $roles): array
{
    $user = require_login();
    if (!has_role($roles)) {
        http_response_code(403);
        set_flash('danger', 'You do not have permission to access that page.');
        redirect($user['role'] === 'agent' ? 'agent/index.php' : 'dashboard.php');
    }
    return $user;
}

/**
 * Require authenticated user for JSON API endpoints.
 */
function api_require_login(): array
{
    $user = current_user();
    if (!$user) {
        json_response(['ok' => false, 'error' => 'Authentication required.'], 401);
    }
    $fresh = db_fetch_one("SELECT id, is_active, role FROM users WHERE id = ? LIMIT 1", 'i', [(int)$user['id']]);
    if (!$fresh || (int)$fresh['is_active'] !== 1) {
        logout_user();
        json_response(['ok' => false, 'error' => 'Account inactive.'], 403);
    }
    $_SESSION['user']['role'] = $fresh['role'];
    return $_SESSION['user'];
}

/**
 * Require specific role(s) for JSON API endpoints.
 */
function api_require_role(string|array $roles): array
{
    $user = api_require_login();
    if (!has_role($roles)) {
        json_response(['ok' => false, 'error' => 'Forbidden: insufficient permissions.'], 403);
    }
    return $user;
}
