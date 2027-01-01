<?php

declare(strict_types=1);

namespace Milagu\Core\Module;

use Milagu\Core\Db\Migrator;
use RuntimeException;

/**
 * Discovers, validates, migrates, and boots Module Contract v1 modules.
 */
final class ModuleLoader
{
    public const SUPPORTED_CONTRACT_VERSION = 1;

    /** @var list<string> */
    private const ALLOWED_CATEGORIES = ['cms', 'commerce', 'lms', 'billing', 'streaming', 'media', 'docs', 'app'];

    /** @var list<array<string, mixed>> */
    private array $loaded = [];

    public function __construct(
        private readonly string $modulesDir,
        private readonly string $milaguVersion,
    ) {
    }

    /** @return list<string> Validation errors (empty = valid). */
    public static function validateManifestFile(string $manifestPath, ?string $milaguVersion = null): array
    {
        if (!is_file($manifestPath)) {
            return ['module.json not found.'];
        }
        $raw = file_get_contents($manifestPath);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return ['module.json is invalid JSON.'];
        }

        $errors = [];
        foreach (['slug', 'name', 'version', 'category', 'contractVersion', 'requiresMilagu', 'entrypoint', 'database'] as $req) {
            if (!array_key_exists($req, $data)) {
                $errors[] = 'Missing required field: ' . $req;
            }
        }
        if ($errors !== []) {
            return $errors;
        }

        if ((int) $data['contractVersion'] !== self::SUPPORTED_CONTRACT_VERSION) {
            $errors[] = sprintf(
                'Unsupported contractVersion %s (expected %d).',
                (string) $data['contractVersion'],
                self::SUPPORTED_CONTRACT_VERSION
            );
        }

        $slug = (string) $data['slug'];
        if (preg_match('/^[a-z][a-z0-9-]{1,31}$/', $slug) !== 1) {
            $errors[] = 'Invalid module slug format.';
        }

        if (!in_array((string) $data['category'], self::ALLOWED_CATEGORIES, true)) {
            $errors[] = 'Invalid module category: ' . (string) $data['category'];
        }

        if (isset($data['origin']) && !in_array((string) $data['origin'], ['official', 'custom'], true)) {
            $errors[] = 'Invalid module origin: ' . (string) $data['origin'];
        }

        if ($milaguVersion !== null && !self::satisfiesRange($milaguVersion, (string) $data['requiresMilagu'])) {
            $errors[] = sprintf(
                'Module requires Milagu %s (running %s).',
                (string) $data['requiresMilagu'],
                $milaguVersion
            );
        }

        $moduleDir = dirname($manifestPath);
        $entry = is_array($data['entrypoint']) ? $data['entrypoint'] : [];
        $entryFile = (string) ($entry['file'] ?? '');
        $entryClass = (string) ($entry['class'] ?? '');
        if ($entryClass === '' || !self::isSafeRelativePath($entryFile) || !is_file($moduleDir . '/' . $entryFile)) {
            $errors[] = "Invalid or missing entrypoint file: {$entryFile}";
        }

        $db = is_array($data['database']) ? $data['database'] : [];
        $prefix = (string) ($db['tablePrefix'] ?? '');
        if (preg_match('/^[a-z][a-z0-9_]{1,23}_$/', $prefix) !== 1) {
            $errors[] = 'Invalid database.tablePrefix (must match /^[a-z][a-z0-9_]{1,23}_$/).';
        }
        $migDir = (string) ($db['migrationsDir'] ?? '');
        if (!self::isSafeRelativePath($migDir)) {
            $errors[] = 'Invalid database.migrationsDir.';
        }
        if (isset($db['envDsnKey']) && preg_match('/^DB_[A-Z0-9_]+_DSN$/', (string) $db['envDsnKey']) !== 1) {
            $errors[] = 'Invalid database.envDsnKey.';
        }

        foreach (['agentTools', 'adminNav', 'permissions'] as $listKey) {
            if (isset($data[$listKey]) && !is_array($data[$listKey])) {
                $errors[] = "Field '{$listKey}' must be an array.";
            }
        }

        return $errors;
    }

    /** @return list<array<string, mixed>> */
    public function listModules(): array
    {
        if (!is_dir($this->modulesDir)) {
            return [];
        }
        $modules = [];
        $entries = scandir($this->modulesDir) ?: [];
        sort($entries);
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            $manifestPath = rtrim($this->modulesDir, '\\/') . '/' . $entry . '/module.json';
            if (!is_file($manifestPath)) {
                continue;
            }
            $manifest = json_decode((string) file_get_contents($manifestPath), true);
            if (!is_array($manifest)) {
                continue;
            }
            $errors = self::validateManifestFile($manifestPath, $this->milaguVersion);
            $modules[] = [
                'slug' => (string) ($manifest['slug'] ?? $entry),
                'name' => (string) ($manifest['name'] ?? $entry),
                'version' => (string) ($manifest['version'] ?? '0.0.0'),
                'category' => (string) ($manifest['category'] ?? 'app'),
                'origin' => (string) ($manifest['origin'] ?? 'custom'),
                'description' => (string) ($manifest['description'] ?? ''),
                'tablePrefix' => (string) ($manifest['database']['tablePrefix'] ?? ''),
                'envDsnKey' => (string) ($manifest['database']['envDsnKey'] ?? ''),
                'valid' => $errors === [],
                'errors' => $errors,
                'dir' => rtrim($this->modulesDir, '\\/') . '/' . $entry,
                'manifest' => $manifest,
            ];
        }
        return $modules;
    }

    /**
     * Validates, migrates (in dev/SQLite or when explicitly requested), wires events/metadata,
     * and boots every valid discovered module.
     *
     * @param list<string>|null $enabledSlugs Optional allowlist; null boots all valid discovered modules.
     * @return list<array<string, mixed>>
     */
    public function bootModules(ModuleContext $context, bool $autoMigrate = false, ?array $enabledSlugs = null): array
    {
        $this->loaded = [];
        foreach ($this->listModules() as $info) {
            $slug = (string) $info['slug'];
            if ($enabledSlugs !== null && !in_array($slug, $enabledSlugs, true)) {
                continue;
            }
            if (!$info['valid']) {
                continue;
            }

            /** @var array<string, mixed> $manifest */
            $manifest = $info['manifest'];
            $dir = (string) $info['dir'];
            $dbCfg = is_array($manifest['database'] ?? null) ? $manifest['database'] : [];
            $prefix = (string) ($dbCfg['tablePrefix'] ?? '');
            $envDsnKey = isset($dbCfg['envDsnKey']) ? (string) $dbCfg['envDsnKey'] : null;

            $context->dbRegistry->registerModule($slug, $prefix, $envDsnKey);

            if ($autoMigrate) {
                $moduleDb = $context->dbRegistry->for($slug);
                $migrator = $moduleDb === $context->dbRegistry->default()
                    ? $context->migrator
                    : new Migrator($moduleDb, $context->rootDir . '/site/storage/backups');
                $migDir = $dir . '/' . (string) ($dbCfg['migrationsDir'] ?? 'migrations');
                $migrator->migrateFor($slug, $migDir);
            }

            foreach ($manifest['permissions'] ?? [] as $perm) {
                if (is_string($perm)) {
                    $context->registerPermission($perm);
                }
            }
            foreach ($manifest['adminNav'] ?? [] as $nav) {
                if (is_array($nav)) {
                    $context->registerAdminNav($nav);
                }
            }
            foreach ($manifest['agentTools'] ?? [] as $tool) {
                if (is_array($tool)) {
                    $context->registerAgentTool($tool);
                }
            }

            $entryFile = $dir . '/' . (string) $manifest['entrypoint']['file'];
            $entryClass = (string) $manifest['entrypoint']['class'];
            if (!class_exists($entryClass)) {
                require_once $entryFile;
            }
            if (!class_exists($entryClass) || !is_subclass_of($entryClass, ModuleInterface::class)) {
                throw new RuntimeException("Module '{$slug}' entrypoint {$entryClass} must implement ModuleInterface.");
            }

            /** @var ModuleInterface $instance */
            $instance = $entryClass::fromContext($context);

            // Wire declarative event listeners defined in module.json.
            $listens = is_array($manifest['events']['listens'] ?? null) ? $manifest['events']['listens'] : [];
            foreach ($listens as $listener) {
                if (!is_array($listener) || !isset($listener['event'], $listener['handler'])) {
                    continue;
                }
                $handlerSpec = (string) $listener['handler'];
                $eventName = (string) $listener['event'];
                if (str_contains($handlerSpec, '::')) {
                    [$cls, $method] = explode('::', $handlerSpec, 2);
                    if (is_callable([$instance, $method]) && ltrim($cls, '\\') === ltrim($entryClass, '\\')) {
                        $context->events->subscribe($eventName, [$instance, $method], $slug . ':' . $method);
                    } elseif (is_callable($handlerSpec)) {
                        $context->events->subscribe($eventName, $handlerSpec, $slug . ':' . $method);
                    }
                }
            }

            $instance->boot($context);
            $this->loaded[] = $info;
        }

        return $this->loaded;
    }

    /** @return list<array<string, mixed>> */
    public function loadedModules(): array
    {
        return $this->loaded;
    }

    /**
     * Checks whether a module's table name complies with its declared tablePrefix.
     */
    public static function assertAllowedPrefix(string $moduleSlug, string $tablePrefix, string $tableName): void
    {
        if (!str_starts_with($tableName, $tablePrefix)) {
            throw new RuntimeException(
                "Module '{$moduleSlug}' cannot manage table '{$tableName}' outside its owned prefix '{$tablePrefix}'."
            );
        }
    }

    private static function isSafeRelativePath(string $rel): bool
    {
        return $rel !== ''
            && !str_starts_with($rel, '/')
            && !str_contains($rel, '..')
            && !str_contains($rel, '\\')
            && !str_contains($rel, "\0");
    }

    private static function satisfiesRange(string $version, string $range): bool
    {
        $clauses = preg_split('/\s+/', trim($range)) ?: [];
        foreach ($clauses as $clause) {
            if ($clause === '' || $clause === '*') {
                continue;
            }
            if (preg_match('/^(>=|<=|>|<|=)?\s*(\d+\.\d+(?:\.\d+)?)$/', $clause, $m) !== 1) {
                return false;
            }
            $op = $m[1] !== '' ? $m[1] : '=';
            $target = $m[2];
            if (!version_compare($version, $target, $op)) {
                return false;
            }
        }
        return true;
    }
}
