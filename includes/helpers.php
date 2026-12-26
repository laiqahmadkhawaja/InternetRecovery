<?php
/**
 * Common Application Helpers: URLs, Redirects, Flash Messages, Formatting, Audit Logs
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/security.php';

/**
 * Build internal application URL.
 */
function url(string $path = ''): string
{
    $base = rtrim(BASE_URL, '/');
    $path = ltrim($path, '/');
    return $path === '' ? ($base === '' ? '/' : $base . '/') : $base . '/' . $path;
}

/**
 * Redirect before any output and terminate.
 */
function redirect(string $path): never
{
    $target = (preg_match('#^https?://#i', $path) || str_starts_with($path, '/'))
        ? $path
        : url($path);

    if (headers_sent($file, $line)) {
        error_log("Redirect failed: headers already sent in {$file}:{$line}");
        exit;
    }

    header('Location: ' . $target, true, 302);
    exit;
}

/**
 * Store one-time flash message in session.
 */
function set_flash(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['_flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

/**
 * Retrieve and clear one-time flash message.
 */
function get_flash(): ?array
{
    start_secure_session();
    if (empty($_SESSION['_flash'])) {
        return null;
    }
    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return $flash;
}

/**
 * Format currency in PKR.
 */
function format_pkr(float|int|string $amount, bool $withDecimals = false): string
{
    $num = (float)$amount;
    $formatted = number_format($num, $withDecimals ? 2 : 0, '.', ',');
    return 'PKR ' . $formatted;
}

/**
 * Format datetime in Asia/Karachi timezone.
 */
function format_dt(?string $datetime, string $format = 'd M Y, h:i A'): string
{
    if (empty($datetime)) {
        return '—';
    }
    try {
        $dt = new DateTime($datetime, new DateTimeZone(APP_TIMEZONE));
        return $dt->format($format);
    } catch (Throwable) {
        return (string)$datetime;
    }
}

/**
 * Fetch an application setting from DB with request-level cache.
 */
function get_setting(string $key, ?string $default = null): ?string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $rows = db_fetch_all("SELECT setting_key, setting_value FROM app_settings");
            foreach ($rows as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            error_log('get_setting error: ' . $e->getMessage());
        }
    }
    return array_key_exists($key, $cache) ? $cache[$key] : $default;
}

/**
 * Record an immutable audit log entry.
 */
function audit_log(
    string $action,
    string $entityType,
    ?int $entityId = null,
    mixed $oldValues = null,
    mixed $newValues = null,
    ?int $userId = null
): void {
    try {
        if ($userId === null && isset($_SESSION['user']['id'])) {
            $userId = (int)$_SESSION['user']['id'];
        }
        $oldJson = $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null;
        $newJson = $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null;
        $ip = get_client_ip();
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        db_insert(
            "INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            'ississss',
            [$userId, $action, $entityType, $entityId, $oldJson, $newJson, $ip, $ua]
        );
    } catch (Throwable $e) {
        error_log('Audit log write failed: ' . $e->getMessage());
    }
}
