<?php

declare(strict_types=1);

use Milagu\Core\Db\Database;

/**
 * Full-text search index migration:
 * - SQLite: FTS5 virtual table (content_fts) + backfill of published items
 * - MySQL/MariaDB: FULLTEXT index on (title, slug, body_md)
 * - PostgreSQL: GIN index on to_tsvector('simple', title || ' ' || slug || ' ' || body_md)
 */
return static function (Database $db): void {
    if ($db->driver === 'sqlite') {
        try {
            $db->pdo()->exec(
                'CREATE VIRTUAL TABLE IF NOT EXISTS content_fts USING fts5(
                    content_id UNINDEXED,
                    title,
                    slug,
                    body_md
                )'
            );
            $db->pdo()->exec('DELETE FROM content_fts');
            $db->pdo()->exec(
                "INSERT INTO content_fts (content_id, title, slug, body_md)
                 SELECT id, title, slug, body_md FROM content_items WHERE status = 'published'"
            );
        } catch (\Throwable) {
            // Skip silently if PHP SQLite lacks FTS5 compile option.
        }
        return;
    }

    if ($db->driver === 'mysql') {
        $existing = $db->fetchAll("SHOW INDEX FROM content_items WHERE Key_name = 'ft_content_search'");
        if ($existing === []) {
            $db->pdo()->exec('CREATE FULLTEXT INDEX ft_content_search ON content_items (title, slug, body_md)');
        }
        return;
    }

    if ($db->driver === 'pgsql') {
        $db->pdo()->exec(
            "CREATE INDEX IF NOT EXISTS ft_content_search ON content_items
             USING GIN (to_tsvector('simple', title || ' ' || slug || ' ' || body_md))"
        );
    }
};
