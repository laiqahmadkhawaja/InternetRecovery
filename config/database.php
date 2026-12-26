<?php
/**
 * Dual-Mode Database Connection (MySQLi on XAMPP / SQLite3 on Offline Android APK)
 */

declare(strict_types=1);

require_once __DIR__ . '/app.php';

function db_driver(): string
{
    $env = getenv('APP_DB_DRIVER');
    if ($env === 'sqlite' || $env === 'mysql') {
        return $env;
    }
    if (getenv('APP_SQLITE_PATH')) {
        return 'sqlite';
    }
    return extension_loaded('mysqli') ? 'mysql' : 'sqlite';
}

/**
 * Returns singleton DB connection (mysqli or SqliteMysqliConn).
 */
function db(): mysqli|SqliteMysqliConn
{
    static $conn = null;
    if ($conn !== null) {
        return $conn;
    }

    if (db_driver() === 'sqlite') {
        require_once __DIR__ . '/sqlite_mysqli.php';
        require_once APP_ROOT . '/database/bootstrap_sqlite.php';

        $sqlitePath = getenv('APP_SQLITE_PATH') ?: (APP_ROOT . '/database/irms.db');
        $conn = new SqliteMysqliConn($sqlitePath);
        if ($conn->connect_error) {
            error_log('SQLite connection failed: ' . $conn->connect_error);
            http_response_code(500);
            exit('Service temporarily unavailable.');
        }
        bootstrap_sqlite_db($conn);
        return $conn;
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        try {
            $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        } catch (mysqli_sql_exception $ex) {
            // Code 1049 = Unknown database (auto-create on local XAMPP)
            if ((int)$ex->getCode() !== 1049) {
                throw $ex;
            }
            $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, '', DB_PORT);
            $conn->set_charset('utf8mb4');
            $conn->query("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $conn->select_db(DB_NAME);
        }
        $conn->set_charset('utf8mb4');
        try { $conn->query("SET time_zone = '+05:00'"); } catch (Throwable) {}

        require_once APP_ROOT . '/database/auto_migrate.php';
        run_mysql_auto_migrations($conn);
    } catch (mysqli_sql_exception $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        if (PHP_SAPI === 'cli') {
            throw $e;
        }
        http_response_code(500);
        exit('Service temporarily unavailable. Please contact the administrator.');
    }

    return $conn;
}

function db_query(string $sql, string $types = '', array $params = []): mysqli_stmt|SqliteMysqliStmt
{
    $conn = db();
    $stmt = $conn->prepare($sql);
    if ($types !== '' && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt;
}

function db_fetch_one(string $sql, string $types = '', array $params = []): ?array
{
    $stmt = db_query($sql, $types, $params);
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function db_fetch_all(string $sql, string $types = '', array $params = []): array
{
    $stmt = db_query($sql, $types, $params);
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}

function db_insert(string $sql, string $types = '', array $params = []): int
{
    $stmt = db_query($sql, $types, $params);
    $id = (int)db()->insert_id;
    $stmt->close();
    return $id;
}

function db_begin(): void
{
    db()->begin_transaction();
}

function db_commit(): void
{
    db()->commit();
}

function db_rollback(): void
{
    db()->rollback();
}
