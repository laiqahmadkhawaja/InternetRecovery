<?php
/**
 * Offline Batch Synchronization API (Agent, Manager, Admin)
 * Processes queued payments & recovery visits with UUID deduplication and offline_sync_log tracking.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/finance.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$actor = api_require_role(['agent', 'manager', 'admin']);
require_csrf(true);

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input) || !is_array($input['operations'] ?? null)) {
    json_response(['ok' => false, 'error' => 'Invalid sync payload.'], 422);
}

$results = [];

foreach ($input['operations'] as $op) {
    $uuid = trim((string)($op['client_uuid'] ?? ''));
    $type = (string)($op['operation_type'] ?? '');
    $payload = is_array($op['payload'] ?? null) ? $op['payload'] : [];
    $payload['client_uuid'] = $uuid;

    if (!preg_match('/^[0-9a-fA-F-]{36}$/', $uuid) || !in_array($type, ['payment', 'visit'], true)) {
        $results[] = ['client_uuid' => $uuid, 'status' => 'failed', 'error' => 'Invalid UUID or operation type.'];
        continue;
    }

    try {
        if ($type === 'payment') {
            $res = record_payment($payload, $actor);
            $syncStatus = $res['duplicate'] ? 'duplicate' : 'synced';
            log_sync_result($uuid, (int)$actor['id'], 'payment', $payload, $syncStatus, null);
            $results[] = [
                'client_uuid' => $uuid,
                'status' => $syncStatus,
                'payment_id' => $res['payment_id'],
                'receipt_no' => $res['receipt_no'],
            ];
        } else {
            $dup = db_fetch_one("SELECT id FROM recovery_visits WHERE client_uuid = ? LIMIT 1", 's', [$uuid]);
            if ($dup) {
                log_sync_result($uuid, (int)$actor['id'], 'visit', $payload, 'duplicate', null);
                $results[] = ['client_uuid' => $uuid, 'status' => 'duplicate', 'visit_id' => (int)$dup['id']];
                continue;
            }

            $customerId = (int)($payload['customer_id'] ?? 0);
            $visitStatus = (string)($payload['visit_status'] ?? '');
            $promisedDate = trim((string)($payload['promised_date'] ?? ''));
            $remarks = trim((string)($payload['remarks'] ?? ''));
            $allowed = ['promised', 'not_home', 'refused', 'paid', 'disconnected_confirmed'];

            if ($customerId <= 0 || !in_array($visitStatus, $allowed, true)) {
                throw new InvalidArgumentException('Invalid visit customer or status.');
            }

            $visitId = db_insert(
                "INSERT INTO recovery_visits (client_uuid, customer_id, agent_id, visit_status, promised_date, remarks, visited_at, synced_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())",
                'siisss',
                [$uuid, $customerId, (int)$actor['id'], $visitStatus, $promisedDate ?: null, $remarks ?: null]
            );
            log_sync_result($uuid, (int)$actor['id'], 'visit', $payload, 'synced', null);
            $results[] = ['client_uuid' => $uuid, 'status' => 'synced', 'visit_id' => $visitId];
        }
    } catch (Throwable $e) {
        log_sync_result($uuid, (int)$actor['id'], $type, $payload, 'failed', $e->getMessage());
        $results[] = ['client_uuid' => $uuid, 'status' => 'failed', 'error' => $e->getMessage()];
    }
}

json_response(['ok' => true, 'results' => $results]);

function log_sync_result(string $uuid, int $userId, string $type, array $payload, string $status, ?string $err): void
{
    try {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        db_query(
            "INSERT INTO offline_sync_log (client_uuid, user_id, operation_type, payload_json, status, error_message, processed_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE status = VALUES(status), error_message = VALUES(error_message), processed_at = NOW()",
            'sissss',
            [$uuid, $userId, $type, $json, $status, $err ? substr($err, 0, 250) : null]
        );
    } catch (Throwable $e) {
        error_log('log_sync_result error: ' . $e->getMessage());
    }
}
