<?php

declare(strict_types=1);

use Milagu\Core\Db\Database;

/**
 * Composite performance indexes for high-row-count production databases.
 * Safe and idempotent across SQLite, MySQL/MariaDB, and PostgreSQL.
 */
return static function (Database $db): void {
    $createIndex = static function (string $name, string $table, string $columns) use ($db): void {
        if ($db->driver === 'mysql') {
            $existing = $db->fetchAll("SHOW INDEX FROM {$table} WHERE Key_name = ?", [$name]);
            if ($existing === []) {
                $db->pdo()->exec("CREATE INDEX {$name} ON {$table} ({$columns})");
            }
            return;
        }
        // SQLite & PostgreSQL support CREATE INDEX IF NOT EXISTS
        $db->pdo()->exec("CREATE INDEX IF NOT EXISTS {$name} ON {$table} ({$columns})");
    };

    $createIndex('idx_content_items_list', 'content_items', 'collection, status, updated_at, id');
    $createIndex('idx_content_revisions_content', 'content_revisions', 'content_id, id');
    $createIndex('idx_menu_items_menu_order', 'menu_items', 'menu_id, sort_order');
};
