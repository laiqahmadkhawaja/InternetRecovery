<?php
/**
 * Core Application Configuration
 * Timezone: Asia/Karachi | Currency: PKR
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Karachi');

// Production-safe error handling: never expose PHP warnings/notices to browser
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

$logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0750, true);
}
ini_set('error_log', $logDir . DIRECTORY_SEPARATOR . 'app_error.log');
error_reporting(E_ALL);

define('APP_ROOT', dirname(__DIR__));
define('APP_NAME', 'IRMS');
define('APP_FULL_NAME', 'Internet Recovery Management System');
define('APP_CURRENCY', 'PKR');
define('APP_TIMEZONE', 'Asia/Karachi');
define('APP_VERSION', '1.0.0-phase1');

// Auto-detect BASE_URL relative to document root so app works under /InternetRecovery or vhost root
if (!defined('BASE_URL')) {
    if (PHP_SAPI === 'cli') {
        define('BASE_URL', '/InternetRecovery');
    } else {
        $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
        $appRoot = str_replace('\\', '/', realpath(APP_ROOT) ?: '');
        if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
            $rel = substr($appRoot, strlen($docRoot));
            define('BASE_URL', rtrim($rel, '/'));
        } else {
            define('BASE_URL', '/InternetRecovery');
        }
    }
}

// Database credentials
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'irms_db');
define('DB_PORT', 3306);
