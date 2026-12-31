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

    /** @return list<string> Names of migrations not yet applied. */
    public function pending(string $migrationsDir): array
    {
        $this->ensureMigrationsTable();
        $appliedRows = $this->db->fetchAll('SELECT name FROM milagu_migrations');
        $applied = [];
        foreach ($appliedRows as $row) {
            $applied[(string) $row['name']] = true;
        }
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
     * callable(Database): void.
     *
     * @return list<string> Names of newly applied migrations.
     */
    public function migrate(string $migrationsDir): array
    {
        $this->ensureMigrationsTable();

        $appliedRows = $this->db->fetchAll('SELECT name FROM milagu_migrations');
        $applied = [];
        foreach ($appliedRows as $row) {
            $applied[(string) $row['name']] = true;
        }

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
                'INSERT INTO milagu_migrations (name, applied_at) VALUES (?, ?)',
                [$name, gmdate('c')]
            );
            $ran[] = $name;
        }

        return $ran;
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

    private function ensureMigrationsTable(): void
    {
        $id = $this->db->autoIdColumn();
        $sql = sprintf(
            'CREATE TABLE IF NOT EXISTS milagu_migrations (
                id %s,
                name VARCHAR(191) NOT NULL UNIQUE,
                applied_at VARCHAR(40) NOT NULL
            )',
            $id
        );
        $this->db->pdo()->exec($sql);
    }
}
