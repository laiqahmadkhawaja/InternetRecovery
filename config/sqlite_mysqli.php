<?php
/**
 * Lightweight mysqli-compatible wrapper over PDO SQLite3
 * Supports prepared statements ($conn->prepare(), bind_param(), execute(), get_result())
 * so IRMS runs identically on MySQL (XAMPP) and SQLite3 (Offline Android APK).
 */

declare(strict_types=1);

if (!defined('MYSQLI_ASSOC')) define('MYSQLI_ASSOC', 1);
if (!defined('MYSQLI_NUM')) define('MYSQLI_NUM', 2);
if (!defined('MYSQLI_BOTH')) define('MYSQLI_BOTH', 3);

class SqliteMysqliResult
{
    private array $rows;
    private int $pos = 0;
    public int $num_rows = 0;

    public function __construct(array $rows)
    {
        $this->rows = $rows;
        $this->num_rows = count($rows);
    }

    public function fetch_assoc(): ?array
    {
        if ($this->pos >= $this->num_rows) {
            return null;
        }
        return $this->rows[$this->pos++];
    }

    public function fetch_row(): ?array
    {
        $row = $this->fetch_assoc();
        return $row ? array_values($row) : null;
    }

    public function fetch_all(int $mode = MYSQLI_ASSOC): array
    {
        if ($mode === MYSQLI_NUM) {
            return array_map('array_values', $this->rows);
        }
        return $this->rows;
    }

    public function free(): void
    {
        $this->rows = [];
        $this->num_rows = 0;
    }
}

class SqliteMysqliStmt
{
    private PDO $pdo;
    private SqliteMysqliConn $conn;
    private PDOStatement $stmt;
    private string $sql;
    private array $boundParams = [];

    public function __construct(PDO $pdo, SqliteMysqliConn $conn, string $sql)
    {
        $this->pdo = $pdo;
        $this->conn = $conn;
        $this->sql = $sql;
        $this->stmt = $this->pdo->prepare($sql);
    }

    public function bind_param(string $types, mixed &...$params): bool
    {
        $this->boundParams = [];
        foreach ($params as $idx => $val) {
            $typeChar = $types[$idx] ?? 's';
            if ($val === null) {
                $this->boundParams[] = [null, PDO::PARAM_NULL];
            } elseif ($typeChar === 'i') {
                $this->boundParams[] = [(int)$val, PDO::PARAM_INT];
            } else {
                $this->boundParams[] = [$val, PDO::PARAM_STR];
            }
        }
        return true;
    }

    public function execute(): bool
    {
        foreach ($this->boundParams as $idx => $pair) {
            $this->stmt->bindValue($idx + 1, $pair[0], $pair[1]);
        }
        $ok = $this->stmt->execute();
        $upper = strtoupper(substr(ltrim($this->sql), 0, 12));
        $this->conn->affected_rows = $this->stmt->rowCount();
        if (str_starts_with($upper, 'INSERT')) {
            $this->conn->insert_id = (int)$this->pdo->lastInsertId();
        }
        return $ok;
    }

    public function get_result(): SqliteMysqliResult|false
    {
        $rows = $this->stmt->fetchAll(PDO::FETCH_ASSOC);
        return new SqliteMysqliResult($rows ?: []);
    }

    public function close(): bool
    {
        $this->stmt->closeCursor();
        return true;
    }
}

class SqliteMysqliConn
{
    private ?PDO $pdo = null;
    public ?string $connect_error = null;
    public int $connect_errno = 0;
    public string $error = '';
    public int $errno = 0;
    public int $insert_id = 0;
    public int $affected_rows = 0;

    public function __construct(string $sqlitePath)
    {
        try {
            $dir = dirname($sqlitePath);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $this->pdo = new PDO('sqlite:' . $sqlitePath);
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $this->pdo->exec("PRAGMA journal_mode = WAL;");
            $this->pdo->exec("PRAGMA synchronous = NORMAL;");
            $this->pdo->exec("PRAGMA foreign_keys = ON;");
        } catch (Throwable $e) {
            $this->connect_error = $e->getMessage();
            $this->connect_errno = 1;
        }
    }

    public function set_charset(string $charset): bool
    {
        return true;
    }

    public function begin_transaction(): bool
    {
        if (!$this->pdo->inTransaction()) {
            return $this->pdo->beginTransaction();
        }
        return true;
    }

    public function commit(): bool
    {
        if ($this->pdo->inTransaction()) {
            return $this->pdo->commit();
        }
        return true;
    }

    public function rollback(): bool
    {
        if ($this->pdo->inTransaction()) {
            return $this->pdo->rollBack();
        }
        return true;
    }

    public function prepare(string $sql): SqliteMysqliStmt
    {
        $translated = $this->translateSql($sql);
        return new SqliteMysqliStmt($this->pdo, $this, $translated);
    }

    public function query(string $sql): SqliteMysqliResult|bool
    {
        $this->error = '';
        $this->errno = 0;
        $trimmed = ltrim($sql);

        // No-op MySQL session commands
        if (preg_match('/^SET\s+(time_zone|NAMES)\b/i', $trimmed)) {
            return true;
        }

        $translated = $this->translateSql($sql);
        $upper = strtoupper(substr(ltrim($translated), 0, 12));

        if (str_starts_with($upper, 'SELECT') || str_starts_with($upper, 'PRAGMA') || str_starts_with($upper, 'WITH')) {
            $stmt = $this->pdo->query($translated);
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            return new SqliteMysqliResult($rows);
        }

        $affected = $this->pdo->exec($translated);
        $this->affected_rows = ($affected === false) ? 0 : (int)$affected;
        if (str_starts_with($upper, 'INSERT')) {
            $this->insert_id = (int)$this->pdo->lastInsertId();
        }
        return true;
    }

    public function execRaw(string $sql): void
    {
        $this->pdo->exec($sql);
    }

    public function translateSql(string $sql): string
    {
        $s = $sql;
        // Strip FOR UPDATE locking clause (SQLite uses file/transaction-level locking)
        $s = preg_replace('/\s+FOR\s+UPDATE\b/i', '', $s);
        // INSERT IGNORE -> INSERT OR IGNORE
        $s = preg_replace('/\bINSERT\s+IGNORE\s+INTO\b/i', 'INSERT OR IGNORE INTO', $s);
        // NOW() -> datetime('now', 'localtime')
        $s = preg_replace('/\bNOW\(\s*\)/i', "datetime('now', 'localtime')", $s);
        // CURDATE() -> date('now', 'localtime')
        $s = preg_replace('/\bCURDATE\(\s*\)/i', "date('now', 'localtime')", $s);
        // DATE_FORMAT(col, '%Y-%m') -> strftime('%Y-%m', col)
        $s = preg_replace('/\bDATE_FORMAT\s*\(\s*([^,]+?)\s*,\s*\'([^\']+)\'\s*\)/i', "strftime('$2', $1)", $s);
        // DATE_SUB(CURDATE(), INTERVAL X DAY) -> date('now', 'localtime', '-X days')
        $s = preg_replace_callback(
            '/DATE_SUB\s*\(\s*(?:CURDATE\(\)|date\(\'now\',\s*\'localtime\'\))\s*,\s*INTERVAL\s+(\d+)\s+(DAY|MONTH|YEAR)S?\s*\)/i',
            fn($m) => "date('now', 'localtime', '-{$m[1]} " . strtolower($m[2]) . "s')",
            $s
        );
        // ON DUPLICATE KEY UPDATE on offline_sync_log -> ON CONFLICT(client_uuid) DO UPDATE SET
        if (stripos($s, 'ON DUPLICATE KEY UPDATE') !== false && stripos($s, 'offline_sync_log') !== false) {
            $s = preg_replace(
                '/\bON\s+DUPLICATE\s+KEY\s+UPDATE\b/i',
                'ON CONFLICT(client_uuid) DO UPDATE SET',
                $s
            );
            $s = preg_replace('/\bVALUES\(([^)]+)\)/i', 'excluded.$1', $s);
        }
        return $s;
    }
}
