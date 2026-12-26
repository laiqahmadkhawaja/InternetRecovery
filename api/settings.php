<?php
/**
 * Application Settings API (Admin Only)
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

$admin = api_require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

require_csrf(true);

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = $_POST;
}

$allowedKeys = ['isp_name', 'invoice_prefix', 'receipt_prefix', 'handover_prefix', 'default_due_day', 'agent_hide_total_counts'];

db_begin();
try {
    $stmt = db()->prepare("UPDATE app_settings SET setting_value = ?, updated_by = ? WHERE setting_key = ?");
    foreach ($allowedKeys as $key) {
        if (!array_key_exists($key, $input)) {
            continue;
        }
        $val = trim((string)$input[$key]);
        if ($key === 'default_due_day') {
            $val = (string)max(1, min(28, (int)$val));
        }
        if ($key === 'agent_hide_total_counts') {
            $val = ($val === '1' || $val === 'true') ? '1' : '0';
        }
        $stmt->bind_param('sis', $val, $admin['id'], $key);
        $stmt->execute();
    }
    $stmt->close();

    audit_log('settings.update', 'app_settings', null, null, $input, (int)$admin['id']);
    db_commit();
    json_response(['ok' => true, 'message' => 'Application settings saved.']);
} catch (Throwable $e) {
    try { db_rollback(); } catch (Throwable) {}
    error_log('api/settings.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Failed to save settings.'], 500);
}
