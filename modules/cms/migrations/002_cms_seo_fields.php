<?php

declare(strict_types=1);

use Milagu\Core\Db\Database;

/**
 * Additive migration: adds SEO metadata columns (excerpt, meta_description)
 * to content_items cleanly across SQLite, MySQL/MariaDB, and PostgreSQL.
 */
return static function (Database $db): void {
    $text = $db->textColumn();

    if ($db->driver === 'sqlite') {
        $cols = $db->fetchAll('PRAGMA table_info(content_items)');
        $names = array_column($cols, 'name');
        if (!in_array('excerpt', $names, true)) {
            $db->pdo()->exec("ALTER TABLE content_items ADD COLUMN excerpt TEXT NOT NULL DEFAULT ''");
        }
        if (!in_array('meta_description', $names, true)) {
            $db->pdo()->exec("ALTER TABLE content_items ADD COLUMN meta_description VARCHAR(255) NOT NULL DEFAULT ''");
        }
        return;
    }

    if ($db->driver === 'pgsql') {
        $db->pdo()->exec("ALTER TABLE content_items ADD COLUMN IF NOT EXISTS excerpt {$text} NOT NULL DEFAULT ''");
        $db->pdo()->exec("ALTER TABLE content_items ADD COLUMN IF NOT EXISTS meta_description VARCHAR(255) NOT NULL DEFAULT ''");
        return;
    }

    // MySQL / MariaDB
    $existing = $db->fetchAll('SHOW COLUMNS FROM content_items');
    $names = array_column($existing, 'Field');
    if (!in_array('excerpt', $names, true)) {
        $db->pdo()->exec("ALTER TABLE content_items ADD COLUMN excerpt {$text} NOT NULL");
    }
    if (!in_array('meta_description', $names, true)) {
        $db->pdo()->exec("ALTER TABLE content_items ADD COLUMN meta_description VARCHAR(255) NOT NULL DEFAULT ''");
    }
};
