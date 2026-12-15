<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

class Database
{
    private static ?self $instance = null;
    private PDO $pdo;
    private int $transactionLevel = 0;

    private function __construct(array $config)
    {
        $this->pdo = self::createPdo($config);
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            $path = BASE_PATH . '/config/database.php';
            if (!is_file($path)) {
                throw new RuntimeException('File config/database.php belum tersedia.');
            }
            $config = require $path;
            self::$instance = new self($config);
        }

        return self::$instance;
    }

    public static function resetInstance(): void
    {
        self::$instance = null;
    }

    public static function createPdo(array $config): PDO
    {
        $driver = $config['driver'] ?? 'mysql';
        $host = $config['host'] ?? '127.0.0.1';
        $port = (int) ($config['port'] ?? 3306);
        $database = $config['database'] ?? '';
        $charset = $config['charset'] ?? 'utf8mb4';

        $dsn = sprintf('%s:host=%s;port=%d;dbname=%s;charset=%s', $driver, $host, $port, $database, $charset);
        $options = $config['options'] ?? [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ];

        return new PDO($dsn, (string) ($config['username'] ?? ''), (string) ($config['password'] ?? ''), $options);
    }

    /**
     * Menguji koneksi database (digunakan oleh /setup.php dan /developer.php).
     */
    public static function testConnection(?array $customConfig = null): array
    {
        $start = microtime(true);
        try {
            if ($customConfig !== null) {
                $pdo = self::createPdo($customConfig);
            } else {
                $pdo = self::getInstance()->pdo();
            }

            $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            $latencyMs = round((microtime(true) - $start) * 1000, 2);

            return [
                'ok'         => true,
                'message'    => 'Koneksi database berhasil.',
                'version'    => $version,
                'latency_ms' => $latencyMs,
            ];
        } catch (Throwable $e) {
            return [
                'ok'         => false,
                'message'    => $e->getMessage(),
                'version'    => null,
                'latency_ms' => round((microtime(true) - $start) * 1000, 2),
            ];
        }
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function fetch(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    public function fetchColumn(string $sql, array $params = [], int $column = 0): mixed
    {
        return $this->query($sql, $params)->fetchColumn($column);
    }

    public function execute(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    public function lastInsertId(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    public function beginTransaction(): void
    {
        if ($this->transactionLevel === 0) {
            $this->pdo->beginTransaction();
        } else {
            $this->pdo->exec('SAVEPOINT sp_level_' . $this->transactionLevel);
        }
        $this->transactionLevel++;
    }

    public function commit(): void
    {
        if ($this->transactionLevel <= 0) {
            return;
        }

        $this->transactionLevel--;
        if ($this->transactionLevel === 0) {
            $this->pdo->commit();
        } else {
            $this->pdo->exec('RELEASE SAVEPOINT sp_level_' . $this->transactionLevel);
        }
    }

    public function rollBack(): void
    {
        if ($this->transactionLevel <= 0) {
            return;
        }

        $this->transactionLevel--;
        if ($this->transactionLevel === 0) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        } else {
            $this->pdo->exec('ROLLBACK TO SAVEPOINT sp_level_' . $this->transactionLevel);
        }
    }

    /**
     * Menjalankan operasi di dalam Database Transaction dengan auto-rollback jika error.
     */
    public function transaction(callable $callback): mixed
    {
        $this->beginTransaction();
        try {
            $result = $callback($this);
            $this->commit();
            return $result;
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    /**
     * Mengunci satu baris data untuk update (Row Lock InnoDB: SELECT ... FOR UPDATE).
     * Wajib dipanggil di dalam transaction().
     */
    public function lockForUpdate(string $table, int $id, string $columns = '*', bool $excludeSoftDeleted = true): ?array
    {
        if (!$this->inTransaction()) {
            throw new RuntimeException('lockForUpdate() wajib dipanggil di dalam database transaction.');
        }

        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            throw new RuntimeException('Nama tabel tidak valid untuk row lock.');
        }

        $where = $excludeSoftDeleted ? 'id = :id AND deleted_at IS NULL' : 'id = :id';
        $sql = sprintf('SELECT %s FROM `%s` WHERE %s FOR UPDATE', $columns, $table, $where);

        return $this->fetch($sql, ['id' => $id]);
    }
}