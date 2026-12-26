<?php
/**
 * Security Helpers: Secure Sessions, CSRF Protection, Output Escaping, JSON Responses
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';

function start_secure_session(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => BASE_URL !== '' ? BASE_URL : '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_name('IRMS_SESSID');
    session_start();

    if (!isset($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
}

/**
 * HTML-escape output safely.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Get current CSRF token.
 */
function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['_csrf_token'];
}

/**
 * Render hidden CSRF input field.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify CSRF token from POST body or X-CSRF-Token header.
 */
function verify_csrf(?string $token = null): bool
{
    start_secure_session();
    $sessionToken = $_SESSION['_csrf_token'] ?? '';
    if ($sessionToken === '') {
        return false;
    }

    if ($token === null) {
        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    }

    if (!is_string($token) || $token === '') {
        return false;
    }

    return hash_equals($sessionToken, $token);
}

/**
 * Require valid CSRF token or abort with 403.
 */
function require_csrf(bool $isJson = false): void
{
    if (!verify_csrf()) {
        if ($isJson) {
            json_response(['ok' => false, 'error' => 'Invalid or expired security token (CSRF).'], 403);
        }
        http_response_code(403);
        exit('Invalid or expired security token. Please refresh and try again.');
    }
}

/**
 * Send JSON response and terminate cleanly.
 */
function json_response(array $data, int $statusCode = 200): never
{
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Get client IP address safely.
 */
function get_client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}
