<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

/**
 * CLI migration runner for production MySQL/MariaDB, PostgreSQL, or SQLite.
 * Usage: php tools/migrate.php [--dry-run]
 */
$root = dirname(__DIR__);
require $root . '/core/bootstrap.php';

$env = \Milagu\Core\Env::load($root . '/site/.env');
$db = \Milagu\Core\Db\Database::fromEnv($env, $root);
$migrator = new \Milagu\Core\Db\Migrator($db, $root . '/site/storage/backups');
$migrationsDir = $root . '/modules/cms/migrations';

$dryRun = in_array('--dry-run', $argv ?? [], true);
if ($dryRun) {
    $pending = $migrator->pending($migrationsDir);
    echo 'Driver: ' . $db->driver . "\n";
    if ($pending === []) {
        echo "No pending migrations.\n";
        exit(0);
    }
    echo "Pending migrations (" . count($pending) . "):\n";
    foreach ($pending as $name) {
        echo "  - {$name}\n";
    }
    exit(0);
}

$ran = $migrator->migrate($migrationsDir);
echo 'Driver: ' . $db->driver . "\n";
if ($ran === []) {
    echo "Already up to date (0 migrations run).\n";
    exit(0);
}
echo "Applied " . count($ran) . " migration(s):\n";
foreach ($ran as $name) {
    echo "  + {$name}\n";
}
