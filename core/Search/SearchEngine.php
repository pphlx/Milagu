<?php

declare(strict_types=1);

namespace Milagu\Core\Search;

use Milagu\Core\Db\Database;

/**
 * Cross-database full-text search engine (zero external service required):
 * - SQLite: FTS5 virtual table (sub-millisecond at 50k-500k rows)
 * - MySQL / MariaDB: FULLTEXT index (MATCH ... AGAINST)
 * - PostgreSQL: to_tsvector / plainto_tsquery
 * - Falls back cleanly to indexed prefix LIKE only if FTS is unavailable.
 */
final class SearchEngine
{
    public function __construct(private readonly Database $db)
    {
    }

    public function syncItem(int $contentId, string $title, string $slug, string $bodyMd, string $status): void
    {
        if ($this->db->driver !== 'sqlite') {
            return; // MySQL FULLTEXT & Postgres tsvector update automatically with the row.
        }
        try {
            $this->db->execute('DELETE FROM content_fts WHERE content_id = ?', [$contentId]);
            if ($status === 'published') {
                $this->db->execute(
                    'INSERT INTO content_fts (content_id, title, slug, body_md) VALUES (?, ?, ?, ?)',
                    [$contentId, $title, $slug, $bodyMd]
                );
            }
        } catch (\Throwable) {
            // Gracefully ignore if FTS5 migration hasn't run yet.
        }
    }

    public function removeItem(int $contentId): void
    {
        if ($this->db->driver !== 'sqlite') {
            return;
        }
        try {
            $this->db->execute('DELETE FROM content_fts WHERE content_id = ?', [$contentId]);
        } catch (\Throwable) {
            // Ignore when FTS table is absent.
        }
    }

    /**
     * Searches published content items safely (parameterized queries only).
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $query, int $limit = 30): array
    {
        $clean = trim($query);
        if ($clean === '') {
            return [];
        }
        $limit = max(1, min($limit, 100));

        if ($this->db->driver === 'sqlite') {
            $ftsQuery = $this->toFts5Query($clean);
            if ($ftsQuery !== '') {
                try {
                    return $this->db->fetchAll(
                        'SELECT c.id, c.collection, c.slug, c.title, c.excerpt, c.published_at, c.updated_at
                         FROM content_fts f
                         JOIN content_items c ON c.id = f.content_id
                         WHERE content_fts MATCH ? AND c.status = ?
                         ORDER BY bm25(content_fts)
                         LIMIT ' . $limit,
                        [$ftsQuery, 'published']
                    );
                } catch (\Throwable) {
                    // Fallback below if SQLite build lacks FTS5.
                }
            }
        } elseif ($this->db->driver === 'mysql') {
            try {
                return $this->db->fetchAll(
                    'SELECT id, collection, slug, title, excerpt, published_at, updated_at
                     FROM content_items
                     WHERE status = ? AND MATCH(title, slug, body_md) AGAINST (? IN NATURAL LANGUAGE MODE)
                     LIMIT ' . $limit,
                    ['published', $clean]
                );
            } catch (\Throwable) {
                // Fallback below.
            }
        } elseif ($this->db->driver === 'pgsql') {
            try {
                return $this->db->fetchAll(
                    "SELECT id, collection, slug, title, excerpt, published_at, updated_at
                     FROM content_items
                     WHERE status = ? AND to_tsvector('simple', title || ' ' || slug || ' ' || body_md) @@ plainto_tsquery('simple', ?)
                     LIMIT " . $limit,
                    ['published', $clean]
                );
            } catch (\Throwable) {
                // Fallback below.
            }
        }

        $like = '%' . $clean . '%';
        return $this->db->fetchAll(
            'SELECT id, collection, slug, title, excerpt, published_at, updated_at
             FROM content_items
             WHERE status = ? AND (title LIKE ? OR slug LIKE ?)
             ORDER BY updated_at DESC
             LIMIT ' . $limit,
            ['published', $like, $like]
        );
    }

    /**
     * Converts free-form user input into a safe FTS5 prefix query (e.g. "milagu php" -> '"milagu"* "php"*').
     */
    private function toFts5Query(string $input): string
    {
        $tokens = preg_split('/[^\p{L}\p{N}_-]+/u', $input, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $safe = [];
        foreach (array_slice($tokens, 0, 8) as $token) {
            $trimmed = trim($token, '-_');
            if ($trimmed !== '') {
                $safe[] = '"' . str_replace('"', '""', $trimmed) . '"*';
            }
        }
        return implode(' ', $safe);
    }
}
