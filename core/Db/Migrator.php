<?php

declare(strict_types=1);

namespace Milagu\Core\Db;

final class Migrator
{
    public function __construct(
        private readonly Database $db,
        private readonly string $backupDir,
    ) {
    }

    /** @return list<string> Names of migrations not yet applied (legacy/default track). */
    public function pending(string $migrationsDir): array
    {
        return $this->pendingFor('cms', $migrationsDir);
    }

    /** @return list<string> Names of migrations not yet applied for a specific module track. */
    public function pendingFor(string $module, string $migrationsDir): array
    {
        $module = self::normalizeModule($module);
        $this->ensureMigrationsTable();
        $applied = $this->appliedNamesFor($module);

        if (!is_dir($migrationsDir)) {
            return [];
        }
        $files = glob(rtrim($migrationsDir, '\\/') . '/*.php') ?: [];
        sort($files);
        $pending = [];
        foreach ($files as $file) {
            $name = basename($file, '.php');
            if (!isset($applied[$name])) {
                $pending[] = $name;
            }
        }
        return $pending;
    }

    /**
     * Runs forward-only migrations from a directory of PHP files returning
     * callable(Database): void (legacy/default track).
     *
     * @return list<string> Names of newly applied migrations.
     */
    public function migrate(string $migrationsDir): array
    {
        return $this->migrateFor('cms', $migrationsDir);
    }

    /**
     * Runs forward-only migrations scoped to a single module track.
     *
     * @return list<string> Names of newly applied migrations.
     */
    public function migrateFor(string $module, string $migrationsDir): array
    {
        $module = self::normalizeModule($module);
        $this->ensureMigrationsTable();
        $applied = $this->appliedNamesFor($module);

        if (!is_dir($migrationsDir)) {
            return [];
        }

        $files = glob(rtrim($migrationsDir, '\\/') . '/*.php') ?: [];
        sort($files);

        $pending = [];
        foreach ($files as $file) {
            $name = basename($file, '.php');
            if (!isset($applied[$name])) {
                $pending[$name] = $file;
            }
        }

        if ($pending === []) {
            return [];
        }

        $ran = [];
        foreach ($pending as $name => $file) {
            /** @var callable(Database): void $migration */
            $migration = require $file;
            if (!is_callable($migration)) {
                throw new \RuntimeException('Migration must return a callable: ' . $name);
            }

            $migration($this->db);
            $this->db->execute(
                'INSERT INTO milagu_migrations (module, name, applied_at) VALUES (?, ?, ?)',
                [$module, $name, gmdate('c')]
            );
            $ran[] = $name;
        }

        return $ran;
    }

    /** @return list<array<string, mixed>> */
    public function applied(?string $module = null): array
    {
        $this->ensureMigrationsTable();
        if ($module !== null && $module !== '') {
            return $this->db->fetchAll(
                'SELECT module, name, applied_at FROM milagu_migrations WHERE module = ? ORDER BY id ASC',
                [self::normalizeModule($module)]
            );
        }
        return $this->db->fetchAll(
            'SELECT module, name, applied_at FROM milagu_migrations ORDER BY id ASC'
        );
    }

    public function snapshotSqlite(string $sqlitePath): ?string
    {
        if ($this->db->driver !== 'sqlite' || $sqlitePath === ':memory:' || !is_file($sqlitePath)) {
            return null;
        }
        if (!is_dir($this->backupDir)) {
            @mkdir($this->backupDir, 0750, true);
        }
        $dest = rtrim($this->backupDir, '\\/') . '/pre_migrate_' . gmdate('Ymd_His') . '.sqlite';
        return copy($sqlitePath, $dest) ? $dest : null;
    }

    /** @return array<string, true> */
    private function appliedNamesFor(string $module): array
    {
        $rows = $this->db->fetchAll('SELECT module, name FROM milagu_migrations');
        $applied = [];
        foreach ($rows as $row) {
            $rowMod = strtolower((string) ($row['module'] ?? 'core'));
            $rowName = (string) ($row['name'] ?? '');
            // Match exact module track; also recognize pre-Phase-1 legacy CMS migrations labeled 'core'.
            if ($rowMod === $module || ($module === 'cms' && $rowMod === 'core')) {
                $applied[$rowName] = true;
            }
        }
        return $applied;
    }

    private function ensureMigrationsTable(): void
    {
        $id = $this->db->autoIdColumn();
        $sql = sprintf(
            'CREATE TABLE IF NOT EXISTS milagu_migrations (
                id %s,
                module VARCHAR(64) NOT NULL DEFAULT \'core\',
                name VARCHAR(191) NOT NULL UNIQUE,
                applied_at VARCHAR(40) NOT NULL
            )',
            $id
        );
        $this->db->pdo()->exec($sql);

        // Upgrade older pre-Phase-1 installations that lack the `module` column.
        if (!$this->hasModuleColumn()) {
            $alter = match ($this->db->driver) {
                'pgsql' => "ALTER TABLE milagu_migrations ADD COLUMN module VARCHAR(64) NOT NULL DEFAULT 'core'",
                default => "ALTER TABLE milagu_migrations ADD COLUMN module VARCHAR(64) NOT NULL DEFAULT 'core'",
            };
            $this->db->pdo()->exec($alter);
        }
    }

    private function hasModuleColumn(): bool
    {
        if ($this->db->driver === 'sqlite') {
            $cols = $this->db->fetchAll('PRAGMA table_info(milagu_migrations)');
            foreach ($cols as $col) {
                if (($col['name'] ?? '') === 'module') {
                    return true;
                }
            }
            return false;
        }

        if ($this->db->driver === 'pgsql') {
            $row = $this->db->fetchOne(
                "SELECT column_name FROM information_schema.columns WHERE table_name = 'milagu_migrations' AND column_name = 'module'"
            );
            return $row !== null;
        }

        $row = $this->db->fetchOne(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'milagu_migrations' AND COLUMN_NAME = 'module'"
        );
        return $row !== null;
    }

    private static function normalizeModule(string $module): string
    {
        $slug = strtolower(trim($module));
        if (preg_match('/^[a-z][a-z0-9-]{0,31}$/', $slug) !== 1) {
            throw new \InvalidArgumentException('Invalid module name for migration track: ' . $module);
        }
        return $slug;
    }
}
