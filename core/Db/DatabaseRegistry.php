<?php

declare(strict_types=1);

namespace Milagu\Core\Db;

use Milagu\Core\Env;

/**
 * 3-Layer Database Isolation Registry:
 * - Default: all modules share one PDO connection (1-DB shared hosting safe, full ACID).
 * - Optional override: setting DB_<MODULE>_DSN (or DB_<MODULE>_DRIVER) in site/.env
 *   routes that module cleanly onto its own database server without code changes.
 */
final class DatabaseRegistry
{
    /** @var array<string, Database> */
    private array $connections = [];

    /** @var array<string, string> */
    private array $prefixes = [];

    /** @var array<string, string> */
    private array $envDsnKeys = [];

    public function __construct(
        private readonly Database $default,
        private readonly Env $env,
        private readonly string $rootDir,
    ) {
    }

    public function default(): Database
    {
        return $this->default;
    }

    public function registerModule(string $module, string $tablePrefix = '', ?string $envDsnKey = null): void
    {
        $slug = self::normalizeSlug($module);
        if ($tablePrefix !== '') {
            $this->prefixes[$slug] = $tablePrefix;
        }
        if ($envDsnKey !== null && $envDsnKey !== '') {
            $this->envDsnKeys[$slug] = $envDsnKey;
        }
    }

    public function tablePrefix(string $module): string
    {
        $slug = self::normalizeSlug($module);
        if (isset($this->prefixes[$slug])) {
            return $this->prefixes[$slug];
        }
        return str_replace('-', '_', $slug) . '_';
    }

    public function hasOverride(string $module): bool
    {
        $slug = self::normalizeSlug($module);
        $envPrefix = self::envPrefix($slug);
        $dsnKey = $this->envDsnKeys[$slug] ?? ($envPrefix . '_DSN');
        return $this->env->get($dsnKey) !== ''
            || $this->env->get($envPrefix . '_DRIVER') !== '';
    }

    public function for(string $module): Database
    {
        $slug = self::normalizeSlug($module);
        if (isset($this->connections[$slug])) {
            return $this->connections[$slug];
        }

        if (!$this->hasOverride($slug)) {
            $this->connections[$slug] = $this->default;
            return $this->default;
        }

        $envPrefix = self::envPrefix($slug);
        $dsnKey = $this->envDsnKeys[$slug] ?? ($envPrefix . '_DSN');
        $dsn = $this->env->get($dsnKey);
        $driver = strtolower($this->env->get($envPrefix . '_DRIVER', ''));

        if ($driver === '' && $dsn !== '') {
            if (str_starts_with(strtolower($dsn), 'pgsql:')) {
                $driver = 'pgsql';
            } elseif (str_starts_with(strtolower($dsn), 'sqlite:')) {
                $driver = 'sqlite';
            } else {
                $driver = 'mysql';
            }
        }
        if ($driver === '') {
            $driver = $this->default->driver;
        }

        $sqlitePath = $this->env->get($envPrefix . '_SQLITE_PATH', 'site/storage/' . $slug . '.sqlite');
        if ($sqlitePath !== ':memory:' && !str_starts_with($sqlitePath, '/') && preg_match('/^[a-zA-Z]:/', $sqlitePath) !== 1) {
            $sqlitePath = rtrim($this->rootDir, '\\/') . '/' . ltrim($sqlitePath, '\\/');
        }

        $db = new Database([
            'driver' => $driver,
            'dsn' => $dsn,
            'host' => $this->env->get($envPrefix . '_HOST', $this->env->get('DB_HOST', '127.0.0.1')),
            'port' => $this->env->getInt($envPrefix . '_PORT', $driver === 'pgsql' ? 5432 : 3306),
            'name' => $this->env->get($envPrefix . '_NAME', 'milagu_' . str_replace('-', '_', $slug)),
            'username' => $this->env->get($envPrefix . '_USER', $this->env->get('DB_USER', '')),
            'password' => $this->env->get($envPrefix . '_PASS', $this->env->get('DB_PASS', '')),
            'charset' => $this->env->get($envPrefix . '_CHARSET', 'utf8mb4'),
            'sslCa' => $this->env->get($envPrefix . '_SSL_CA', $this->env->get('DB_SSL_CA', '')),
            'sslMode' => $this->env->get($envPrefix . '_SSL_MODE', $this->env->get('DB_SSL_MODE', 'prefer')),
            'path' => $sqlitePath,
        ]);

        $this->connections[$slug] = $db;
        return $db;
    }

    /** @return list<string> */
    public function overriddenModules(): array
    {
        $out = [];
        foreach (array_keys($this->prefixes + $this->envDsnKeys) as $slug) {
            if ($this->hasOverride($slug)) {
                $out[] = $slug;
            }
        }
        sort($out);
        return $out;
    }

    private static function normalizeSlug(string $module): string
    {
        $slug = strtolower(trim($module));
        if (preg_match('/^[a-z][a-z0-9-]{0,31}$/', $slug) !== 1) {
            throw new \InvalidArgumentException('Invalid module slug for DatabaseRegistry: ' . $module);
        }
        return $slug;
    }

    private static function envPrefix(string $slug): string
    {
        return 'DB_' . strtoupper(str_replace('-', '_', $slug));
    }
}
