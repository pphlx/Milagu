<?php

declare(strict_types=1);

namespace Milagu\Core\Db;

use Milagu\Core\Env;
use PDO;
use RuntimeException;

/**
 * Cross-database PDO wrapper:
 * - Production default: MySQL / MariaDB (utf8mb4, optional TLS)
 * - First-class: PostgreSQL (sslmode) & cloud/managed DBs (custom DSN)
 * - Local development default: SQLite (zero setup, WAL + foreign_keys)
 */
final class Database
{
    public readonly string $driver;
    private readonly PDO $pdo;

    /** @param array<string, mixed> $config */
    public function __construct(array $config)
    {
        $driver = strtolower((string) ($config['driver'] ?? 'mysql'));
        if ($driver === 'mariadb') {
            $driver = 'mysql';
        }
        $this->driver = $driver;

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $customDsn = (string) ($config['dsn'] ?? '');
        $username = (string) ($config['username'] ?? '');
        $password = (string) ($config['password'] ?? '');

        if ($customDsn !== '') {
            if (preg_match('/[\r\n\0]/', $customDsn) === 1 || preg_match('/^(mysql|pgsql|sqlite):/i', $customDsn) !== 1) {
                throw new RuntimeException('Custom PDO DSN must use mysql:, pgsql:, or sqlite: scheme.');
            }
            if (str_starts_with(strtolower($customDsn), 'mysql:') && defined('PDO::MYSQL_ATTR_LOCAL_INFILE')) {
                $options[PDO::MYSQL_ATTR_LOCAL_INFILE] = false;
            }
            $this->pdo = new PDO($customDsn, $username, $password, $options);
            return;
        }

        if ($driver === 'sqlite') {
            $path = (string) ($config['path'] ?? 'site/storage/dev.sqlite');
            if ($path !== ':memory:') {
                $dir = dirname($path);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0750, true);
                }
            }
            $this->pdo = new PDO('sqlite:' . $path, null, null, $options);
            $this->pdo->exec('PRAGMA foreign_keys = ON;');
            if ($path !== ':memory:') {
                $this->pdo->exec('PRAGMA journal_mode = WAL;');
            }
            return;
        }

        if ($driver === 'mysql') {
            $host = self::assertSafeDsnParam((string) ($config['host'] ?? '127.0.0.1'), 'host');
            $port = (int) ($config['port'] ?? 3306);
            $name = self::assertSafeDsnParam((string) ($config['name'] ?? 'milagu_prod'), 'dbname');
            $charset = self::assertSafeDsnParam((string) ($config['charset'] ?? 'utf8mb4'), 'charset');
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);

            $sslCa = (string) ($config['sslCa'] ?? '');
            if ($sslCa !== '' && defined('PDO::MYSQL_ATTR_SSL_CA')) {
                $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
            }
            if (defined('PDO::MYSQL_ATTR_LOCAL_INFILE')) {
                $options[PDO::MYSQL_ATTR_LOCAL_INFILE] = false;
            }
            $this->pdo = new PDO($dsn, $username, $password, $options);
            $this->pdo->exec("SET sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
            return;
        }

        if ($driver === 'pgsql') {
            $host = self::assertSafeDsnParam((string) ($config['host'] ?? '127.0.0.1'), 'host');
            $port = (int) ($config['port'] ?? 5432);
            $name = self::assertSafeDsnParam((string) ($config['name'] ?? 'milagu_prod'), 'dbname');
            $sslMode = self::assertSafeDsnParam((string) ($config['sslMode'] ?? 'prefer'), 'sslmode');
            $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=%s', $host, $port, $name, $sslMode);
            $this->pdo = new PDO($dsn, $username, $password, $options);
            return;
        }

        throw new RuntimeException('Unsupported database driver: ' . $driver);
    }

    private static function assertSafeDsnParam(string $value, string $field): string
    {
        if (preg_match('/[;\r\n\0]/', $value) === 1) {
            throw new RuntimeException("Invalid character in database {$field} parameter.");
        }
        return $value;
    }

    public static function fromEnv(Env $env, string $rootDir): self
    {
        $driver = $env->get('DB_DRIVER', $env->isDev() ? 'sqlite' : 'mysql');
        $sqlitePath = $env->get('DB_SQLITE_PATH', 'site/storage/dev.sqlite');
        if ($sqlitePath !== ':memory:' && !str_starts_with($sqlitePath, '/') && preg_match('/^[a-zA-Z]:/', $sqlitePath) !== 1) {
            $sqlitePath = rtrim($rootDir, '\\/') . '/' . ltrim($sqlitePath, '\\/');
        }

        return new self([
            'driver' => $driver,
            'dsn' => $env->get('DB_DSN'),
            'host' => $env->get('DB_HOST', '127.0.0.1'),
            'port' => $env->getInt('DB_PORT', $driver === 'pgsql' ? 5432 : 3306),
            'name' => $env->get('DB_NAME', 'milagu_prod'),
            'username' => $env->get('DB_USER', ''),
            'password' => $env->get('DB_PASS', ''),
            'charset' => $env->get('DB_CHARSET', 'utf8mb4'),
            'sslCa' => $env->get('DB_SSL_CA', ''),
            'sslMode' => $env->get('DB_SSL_MODE', 'prefer'),
            'path' => $sqlitePath,
        ]);
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /** @param list<mixed> $params */
    public function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * @param list<mixed> $params
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->query($sql, $params)->fetchAll();
        return $rows;
    }

    /** @param list<mixed> $params */
    public function execute(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    public function lastInsertId(): string
    {
        return $this->pdo->lastInsertId();
    }

    /** @return mixed */
    public function transaction(callable $fn): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $fn($this);
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function autoIdColumn(): string
    {
        return match ($this->driver) {
            'sqlite' => 'INTEGER PRIMARY KEY AUTOINCREMENT',
            'pgsql' => 'SERIAL PRIMARY KEY',
            default => 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
        };
    }

    public function textColumn(): string
    {
        return $this->driver === 'mysql' ? 'LONGTEXT' : 'TEXT';
    }
}
