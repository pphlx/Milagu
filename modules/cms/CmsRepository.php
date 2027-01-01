<?php

declare(strict_types=1);

namespace Milagu\Modules\Cms;

use Milagu\Core\Content\StaticCache;
use Milagu\Core\Db\Database;
use Milagu\Core\Search\SearchEngine;

final class CmsRepository
{
    public const DEFAULT_REVISION_KEEP = 50;

    private readonly SearchEngine $search;

    public function __construct(
        private readonly Database $db,
        private readonly StaticCache $cache,
    ) {
        $this->search = new SearchEngine($db);
    }

    public function searchEngine(): SearchEngine
    {
        return $this->search;
    }

    public function getSetting(string $key, string $default = ''): string
    {
        $row = $this->db->fetchOne('SELECT setting_value FROM settings WHERE setting_key = ?', [$key]);
        return $row !== null ? (string) $row['setting_value'] : $default;
    }

    public function setSetting(string $key, string $value): void
    {
        $now = gmdate('c');
        $existing = $this->db->fetchOne('SELECT setting_value FROM settings WHERE setting_key = ?', [$key]);
        if ($existing === null) {
            $this->db->execute('INSERT INTO settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)', [$key, $value, $now]);
        } else {
            $this->db->execute('UPDATE settings SET setting_value = ?, updated_at = ? WHERE setting_key = ?', [$value, $now, $key]);
        }
    }

    /** @return array<string, string> */
    public function allSettings(): array
    {
        $out = [];
        foreach ($this->db->fetchAll('SELECT setting_key, setting_value FROM settings') as $row) {
            $out[(string) $row['setting_key']] = (string) $row['setting_value'];
        }
        return $out;
    }

    public function activeTheme(): string
    {
        return $this->getSetting('active_theme', 'editorial');
    }

    public function setActiveTheme(string $slug): void
    {
        $this->setSetting('active_theme', $slug);
        $this->cache->flush();
    }

    public function flushCache(): int
    {
        return $this->cache->flush();
    }

    /** @return array<string, mixed> */
    public function tokenOverrides(): array
    {
        $raw = $this->getSetting('theme_tokens', '{}');
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<string, mixed> $updates */
    public function saveTokenOverrides(array $updates): void
    {
        $merged = array_merge($this->tokenOverrides(), $updates);
        $this->setSetting('theme_tokens', (string) json_encode($merged, JSON_UNESCAPED_SLASHES));
        $this->cache->flush();
    }

    /** @return array<string, list<array<string, mixed>>> */
    public function menus(): array
    {
        $menus = [];
        foreach ($this->db->fetchAll('SELECT id, slot FROM menus') as $menu) {
            $items = $this->db->fetchAll(
                'SELECT id, label, url, sort_order FROM menu_items WHERE menu_id = ? ORDER BY sort_order ASC, id ASC',
                [(int) $menu['id']]
            );
            $menus[(string) $menu['slot']] = $items;
        }
        return $menus;
    }

    public function addMenuItem(string $slot, string $label, string $url, int $sortOrder = 10): int
    {
        $menu = $this->db->fetchOne('SELECT id FROM menus WHERE slot = ?', [$slot]);
        if ($menu === null) {
            $this->db->execute('INSERT INTO menus (slot, label) VALUES (?, ?)', [$slot, ucfirst($slot) . ' Navigation']);
            $menuId = (int) $this->db->lastInsertId();
        } else {
            $menuId = (int) $menu['id'];
        }
        $this->db->execute(
            'INSERT INTO menu_items (menu_id, label, url, sort_order) VALUES (?, ?, ?, ?)',
            [$menuId, trim($label), trim($url), $sortOrder]
        );
        $itemId = (int) $this->db->lastInsertId();
        $this->cache->flush();
        return $itemId;
    }

    public function updateMenuItem(int $id, string $slot, string $label, string $url, int $sortOrder): bool
    {
        $existing = $this->db->fetchOne('SELECT id FROM menu_items WHERE id = ?', [$id]);
        if ($existing === null) {
            return false;
        }
        $menu = $this->db->fetchOne('SELECT id FROM menus WHERE slot = ?', [$slot]);
        if ($menu === null) {
            $this->db->execute('INSERT INTO menus (slot, label) VALUES (?, ?)', [$slot, ucfirst($slot) . ' Navigation']);
            $menuId = (int) $this->db->lastInsertId();
        } else {
            $menuId = (int) $menu['id'];
        }
        $this->db->execute(
            'UPDATE menu_items SET menu_id = ?, label = ?, url = ?, sort_order = ? WHERE id = ?',
            [$menuId, trim($label), trim($url), $sortOrder, $id]
        );
        $this->cache->flush();
        return true;
    }

    /** @param list<int> $orderedIds */
    public function reorderMenuItems(array $orderedIds): void
    {
        $this->db->transaction(static function (Database $db) use ($orderedIds): void {
            $pos = 1;
            foreach ($orderedIds as $id) {
                if ($id > 0) {
                    $db->execute('UPDATE menu_items SET sort_order = ? WHERE id = ?', [$pos, $id]);
                    $pos++;
                }
            }
        });
        $this->cache->flush();
    }

    public function deleteMenuItem(int $id): bool
    {
        $affected = $this->db->execute('DELETE FROM menu_items WHERE id = ?', [$id]);
        if ($affected > 0) {
            $this->cache->flush();
            return true;
        }
        return false;
    }

    /** @return list<array<string, mixed>> */
    public function listItems(?string $collection = null, ?string $status = null, ?string $search = null): array
    {
        $sql = 'SELECT id, collection, slug, title, body_md, blocks_json, excerpt, meta_description, status, active_revision_id, updated_at, published_at FROM content_items WHERE 1=1';
        $params = [];
        if ($collection !== null && $collection !== '') {
            $sql .= ' AND collection = ?';
            $params[] = $collection;
        }
        if ($status !== null && $status !== '') {
            $sql .= ' AND status = ?';
            $params[] = $status;
        }
        if ($search !== null && trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $sql .= ' AND (title LIKE ? OR slug LIKE ?)';
            $params[] = $like;
            $params[] = $like;
        }
        $sql .= ' ORDER BY updated_at DESC, id DESC';

        $rows = $this->db->fetchAll($sql, $params);
        foreach ($rows as &$row) {
            $decoded = json_decode((string) ($row['blocks_json'] ?? '[]'), true);
            $row['blocks'] = is_array($decoded) ? $decoded : [];
        }
        return $rows;
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug, bool $includeDrafts = false): ?array
    {
        $sql = 'SELECT id, collection, slug, title, body_md, blocks_json, excerpt, meta_description, status, active_revision_id, updated_at, published_at FROM content_items WHERE slug = ?';
        $params = [$slug];
        if (!$includeDrafts) {
            $sql .= " AND status = 'published'";
        }
        $row = $this->db->fetchOne($sql, $params);
        if ($row === null) {
            return null;
        }
        $decoded = json_decode((string) ($row['blocks_json'] ?? '[]'), true);
        $row['blocks'] = is_array($decoded) ? $decoded : [];
        return $row;
    }

    /**
     * Returns chronologically adjacent published posts (O(log n) indexed seeks — scales past 500k+ posts).
     *
     * @return array{prev: array<string, mixed>|null, next: array<string, mixed>|null}
     */
    public function findAdjacentPosts(string $slug, string $publishedAt, int $id): array
    {
        $ts = $publishedAt !== '' ? $publishedAt : gmdate('c');

        $prev = $this->db->fetchOne(
            "SELECT id, slug, title, excerpt, published_at
             FROM content_items
             WHERE collection = 'post' AND status = 'published' AND slug <> ?
               AND (published_at < ? OR (published_at = ? AND id < ?))
             ORDER BY published_at DESC, id DESC
             LIMIT 1",
            [$slug, $ts, $ts, $id]
        );

        $next = $this->db->fetchOne(
            "SELECT id, slug, title, excerpt, published_at
             FROM content_items
             WHERE collection = 'post' AND status = 'published' AND slug <> ?
               AND (published_at > ? OR (published_at = ? AND id > ?))
             ORDER BY published_at ASC, id ASC
             LIMIT 1",
            [$slug, $ts, $ts, $id]
        );

        return [
            'prev' => is_array($prev) ? $prev : null,
            'next' => is_array($next) ? $next : null,
        ];
    }

    /**
     * Returns up to $limit relevant published posts excluding the current slug.
     * Uses FTS/SearchEngine keyword matches first, then fills with latest published posts.
     *
     * @return list<array<string, mixed>>
     */
    public function findRelatedPosts(string $slug, string $title, int $limit = 3): array
    {
        $limit = max(1, min(6, $limit));
        $picked = [];
        $seen = [$slug => true];

        $words = preg_split('/[^a-zA-Z0-9]+/', strtolower($title)) ?: [];
        $stop = ['the', 'and', 'for', 'with', 'that', 'this', 'from', 'your', 'into', 'over', 'how', 'why', 'are', 'you', 'our', 'what', 'when', 'where', 'milagu'];
        $keywords = [];
        foreach ($words as $w) {
            if (strlen($w) >= 4 && !in_array($w, $stop, true)) {
                $keywords[] = $w;
            }
            if (count($keywords) >= 3) {
                break;
            }
        }

        if ($keywords !== []) {
            try {
                $hits = $this->searchEngine()->search(implode(' ', $keywords), $limit + 4);
                foreach ($hits as $hit) {
                    $hSlug = (string) ($hit['slug'] ?? '');
                    if (($hit['collection'] ?? '') !== 'post' || $hSlug === '' || isset($seen[$hSlug])) {
                        continue;
                    }
                    $seen[$hSlug] = true;
                    $picked[] = [
                        'slug' => $hSlug,
                        'title' => (string) ($hit['title'] ?? ''),
                        'excerpt' => (string) ($hit['excerpt'] ?? ''),
                        'published_at' => (string) ($hit['published_at'] ?? ''),
                    ];
                    if (count($picked) >= $limit) {
                        return $picked;
                    }
                }
            } catch (\Throwable) {
                // Fall back gracefully to recent posts if FTS query fails.
            }
        }

        $recent = $this->db->fetchAll(
            "SELECT slug, title, excerpt, published_at
             FROM content_items
             WHERE collection = 'post' AND status = 'published' AND slug <> ?
             ORDER BY published_at DESC, id DESC
             LIMIT " . ($limit + 4),
            [$slug]
        );
        foreach ($recent as $row) {
            $rSlug = (string) ($row['slug'] ?? '');
            if ($rSlug === '' || isset($seen[$rSlug])) {
                continue;
            }
            $seen[$rSlug] = true;
            $picked[] = [
                'slug' => $rSlug,
                'title' => (string) ($row['title'] ?? ''),
                'excerpt' => (string) ($row['excerpt'] ?? ''),
                'published_at' => (string) ($row['published_at'] ?? ''),
            ];
            if (count($picked) >= $limit) {
                break;
            }
        }

        return $picked;
    }

    /**
     * Slim paginated listing omitting body_md & blocks_json for low-memory Admin / Archive views.
     *
     * @return array{items: list<array<string, mixed>>, total: int, limit: int, offset: int}
     */
    public function listSummaries(
        ?string $collection = null,
        ?string $status = null,
        ?string $search = null,
        int $limit = 50,
        int $offset = 0,
    ): array {
        $limit = max(1, min($limit, 200));
        $offset = max(0, $offset);

        $where = ' WHERE 1=1';
        $params = [];
        if ($collection !== null && $collection !== '') {
            $where .= ' AND collection = ?';
            $params[] = $collection;
        }
        if ($status !== null && $status !== '') {
            $where .= ' AND status = ?';
            $params[] = $status;
        }
        if ($search !== null && trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $where .= ' AND (title LIKE ? OR slug LIKE ?)';
            $params[] = $like;
            $params[] = $like;
        }

        $countRow = $this->db->fetchOne('SELECT COUNT(*) AS cnt FROM content_items' . $where, $params);
        $total = $countRow !== null ? (int) $countRow['cnt'] : 0;

        $sql = 'SELECT id, collection, slug, title, excerpt, status, active_revision_id, updated_at, published_at FROM content_items'
            . $where
            . ' ORDER BY updated_at DESC, id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;

        return [
            'items' => $this->db->fetchAll($sql, $params),
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    /**
     * Keyset (cursor) pagination — constant-time even on page 10,000 of a 500k-row table.
     * Cursor format: base64url("updated_at|id").
     *
     * @return array{items: list<array<string, mixed>>, nextCursor: ?string, hasMore: bool}
     */
    public function listSummariesCursor(
        ?string $collection = null,
        ?string $status = null,
        ?string $search = null,
        int $limit = 50,
        ?string $cursor = null,
        bool $includeBody = false,
    ): array {
        $limit = max(1, min($limit, 500));
        $fetchLimit = $limit + 1;

        $where = ' WHERE 1=1';
        $params = [];
        if ($collection !== null && $collection !== '') {
            $where .= ' AND collection = ?';
            $params[] = $collection;
        }
        if ($status !== null && $status !== '') {
            $where .= ' AND status = ?';
            $params[] = $status;
        }
        if ($search !== null && trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $where .= ' AND (title LIKE ? OR slug LIKE ?)';
            $params[] = $like;
            $params[] = $like;
        }

        if ($cursor !== null && $cursor !== '') {
            $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
            if (is_string($decoded) && str_contains($decoded, '|')) {
                [$curTs, $curId] = explode('|', $decoded, 2);
                if ($curTs !== '' && ctype_digit($curId)) {
                    $where .= ' AND (updated_at, id) < (?, ?)';
                    $params[] = $curTs;
                    $params[] = (int) $curId;
                }
            }
        }

        $cols = $includeBody
            ? 'id, collection, slug, title, body_md, blocks_json, excerpt, meta_description, status, active_revision_id, updated_at, published_at'
            : 'id, collection, slug, title, excerpt, status, active_revision_id, updated_at, published_at';

        $sql = "SELECT {$cols} FROM content_items" . $where . ' ORDER BY updated_at DESC, id DESC LIMIT ' . $fetchLimit;
        $rows = $this->db->fetchAll($sql, $params);
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            array_pop($rows);
        }

        $nextCursor = null;
        if ($hasMore && $rows !== []) {
            $last = $rows[count($rows) - 1];
            $nextCursor = rtrim(strtr(base64_encode(((string) $last['updated_at']) . '|' . ((string) $last['id'])), '+/', '-_'), '=');
        }

        if ($includeBody) {
            foreach ($rows as &$row) {
                $decoded = json_decode((string) ($row['blocks_json'] ?? '[]'), true);
                $row['blocks'] = is_array($decoded) ? $decoded : [];
            }
        }

        return [
            'items' => $rows,
            'nextCursor' => $nextCursor,
            'hasMore' => $hasMore,
        ];
    }

    public function unpublish(string $slug): bool
    {
        $item = $this->findBySlug($slug, true);
        if ($item === null) {
            return false;
        }
        $affected = $this->db->execute(
            "UPDATE content_items SET status = 'draft', updated_at = ? WHERE slug = ?",
            [gmdate('c'), $slug]
        );
        if ($affected > 0) {
            $this->search->removeItem((int) $item['id']);
            $this->cache->forgetContent($this->activeTheme(), $slug, (string) $item['collection']);
            $this->cache->bumpSitemapVersion();
            return true;
        }
        return false;
    }

    public function deleteItem(string $slug): bool
    {
        $item = $this->findBySlug($slug, true);
        if ($item === null) {
            return false;
        }
        $contentId = (int) $item['id'];
        $collection = (string) $item['collection'];
        $this->db->transaction(function (Database $db) use ($contentId): void {
            $db->execute('DELETE FROM content_revisions WHERE content_id = ?', [$contentId]);
            $db->execute('DELETE FROM content_items WHERE id = ?', [$contentId]);
        });
        $this->search->removeItem($contentId);
        $this->cache->forgetContent($this->activeTheme(), $slug, $collection);
        $this->cache->bumpSitemapVersion();
        return true;
    }

    public function updateSeo(string $slug, string $excerpt, string $metaDescription): void
    {
        $item = $this->findBySlug($slug, true);
        $this->db->execute(
            'UPDATE content_items SET excerpt = ?, meta_description = ?, updated_at = ? WHERE slug = ?',
            [trim($excerpt), mb_substr(trim($metaDescription), 0, 255), gmdate('c'), $slug]
        );
        if ($item !== null) {
            $this->cache->forgetContent($this->activeTheme(), $slug, (string) $item['collection']);
        }
    }

    /** @return list<array<string, mixed>> */
    public function listRevisions(int $contentId): array
    {
        return $this->db->fetchAll(
            'SELECT id, content_id, title, author, summary, created_at FROM content_revisions WHERE content_id = ? ORDER BY id DESC',
            [$contentId]
        );
    }

    /**
     * @param list<array<string, mixed>> $blocks
     * @return array{contentId: int, revisionId: int, slug: string}
     */
    public function saveDraft(
        string $collection,
        string $slug,
        string $title,
        string $bodyMd,
        array $blocks,
        string $author,
        string $summary = 'Draft saved',
    ): array {
        $now = gmdate('c');
        $collection = in_array($collection, ['page', 'post'], true) ? $collection : 'page';
        $blocksJson = (string) json_encode($blocks, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $this->db->transaction(function (Database $db) use ($collection, $slug, $title, $bodyMd, $blocksJson, $author, $summary, $now): array {
            $existing = $db->fetchOne('SELECT id, status FROM content_items WHERE slug = ?', [$slug]);
            if ($existing === null) {
                $db->execute(
                    "INSERT INTO content_items (collection, slug, title, body_md, blocks_json, excerpt, meta_description, status, updated_at) VALUES (?, ?, ?, ?, ?, '', '', 'draft', ?)",
                    [$collection, $slug, $title, $bodyMd, $blocksJson, $now]
                );
                $contentId = (int) $db->lastInsertId();
            } else {
                $contentId = (int) $existing['id'];
                // Never mutate live published title/collection until publish() approval.
                if (($existing['status'] ?? '') !== 'published') {
                    $db->execute(
                        'UPDATE content_items SET collection = ?, title = ?, updated_at = ? WHERE id = ?',
                        [$collection, $title, $now, $contentId]
                    );
                }
            }

            $db->execute(
                'INSERT INTO content_revisions (content_id, title, body_md, blocks_json, author, summary, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$contentId, $title, $bodyMd, $blocksJson, $author, $summary, $now]
            );
            $revisionId = (int) $db->lastInsertId();

            return [
                'contentId' => $contentId,
                'revisionId' => $revisionId,
                'slug' => $slug,
            ];
        });
    }

    public function publish(string $slug, ?int $revisionId, string $actor): bool
    {
        $item = $this->findBySlug($slug, true);
        if ($item === null) {
            return false;
        }
        $contentId = (int) $item['id'];

        if ($revisionId !== null && $revisionId > 0) {
            $rev = $this->db->fetchOne(
                'SELECT id, title, body_md, blocks_json FROM content_revisions WHERE id = ? AND content_id = ?',
                [$revisionId, $contentId]
            );
        } else {
            $rev = $this->db->fetchOne(
                'SELECT id, title, body_md, blocks_json FROM content_revisions WHERE content_id = ? ORDER BY id DESC LIMIT 1',
                [$contentId]
            );
        }

        if ($rev === null) {
            return false;
        }

        $now = gmdate('c');
        $this->db->execute(
            "UPDATE content_items SET title = ?, body_md = ?, blocks_json = ?, status = 'published', active_revision_id = ?, updated_at = ?, published_at = ? WHERE id = ?",
            [
                (string) $rev['title'],
                (string) $rev['body_md'],
                (string) $rev['blocks_json'],
                (int) $rev['id'],
                $now,
                $now,
                $contentId,
            ]
        );

        $this->search->syncItem($contentId, (string) $rev['title'], $slug, (string) $rev['body_md'], 'published');
        $this->pruneRevisions($contentId, self::DEFAULT_REVISION_KEEP);
        $this->cache->forgetContent($this->activeTheme(), $slug, (string) $item['collection']);
        $this->cache->bumpSitemapVersion();
        return true;
    }

    /**
     * Retains the latest N revisions per entry while always preserving the live revision.
     */
    public function pruneRevisions(int $contentId, int $keep = self::DEFAULT_REVISION_KEEP): int
    {
        $keep = max(5, $keep);
        $item = $this->db->fetchOne('SELECT active_revision_id FROM content_items WHERE id = ?', [$contentId]);
        $activeId = (int) ($item['active_revision_id'] ?? 0);

        $rows = $this->db->fetchAll(
            'SELECT id FROM content_revisions WHERE content_id = ? ORDER BY id DESC',
            [$contentId]
        );
        if (count($rows) <= $keep) {
            return 0;
        }

        $deleted = 0;
        foreach (array_slice($rows, $keep) as $row) {
            $revId = (int) $row['id'];
            if ($revId === $activeId) {
                continue;
            }
            $deleted += $this->db->execute('DELETE FROM content_revisions WHERE id = ?', [$revId]);
        }
        return $deleted;
    }

    public function seedSampleContent(string $author = 'system'): void
    {
        if ($this->listItems() !== []) {
            return;
        }

        $home = $this->saveDraft(
            'page',
            'home',
            'Welcome to Milagu',
            "Your **Milagu** site is live — powered by clean PHP, MySQL/MariaDB in production (SQLite in dev), and swappable AOT themes.\n\n- Switch themes anytime in `/admin/themes` with zero content breakage.\n- Connect any AI agent via `/.well-known/milagu-mcp.json`.",
            [
                [
                    'type' => 'hero',
                    'data' => [
                        'heading' => 'Built on Milagu',
                        'subheading' => 'Modular PHP web apps — fast, shared-hosting ready, and agent-first.',
                        'ctaLabel' => 'Read the Blog',
                        'ctaUrl' => '/blog',
                    ],
                ],
                [
                    'type' => 'features',
                    'data' => [
                        'title' => 'Core Capabilities',
                        'items' => [
                            ['title' => 'Swappable Themes', 'body' => 'Strict Contract v1 keeps content safe across redesigns.'],
                            ['title' => 'Agent-First API', 'body' => 'Scoped keys, JSON Schema blocks, preview URLs, and 1-click rollback.'],
                            ['title' => 'Zero-cPanel Deploys', 'body' => 'Signed HTTPS webhook deploys with atomic release swaps.'],
                        ],
                    ],
                ],
            ],
            $author,
            'Initial home page'
        );
        $this->publish('home', $home['revisionId'], $author);

        $post = $this->saveDraft(
            'post',
            'hello-milagu',
            'Hello from Milagu v1.0',
            "This sample post renders identically across **Editorial** and **Minimal** themes.\n\n```php\n// Zero SQL inside themes — Contract v1 keeps presentation clean.\necho \$ctx->e(\$ctx->page['title']);\n```\n\nTry switching themes inside `/admin/themes` to verify zero content loss.",
            [],
            $author,
            'Initial sample post'
        );
        $this->publish('hello-milagu', $post['revisionId'], $author);

        $header = $this->db->fetchOne("SELECT id FROM menus WHERE slot = 'header'");
        if ($header === null) {
            $this->db->execute("INSERT INTO menus (slot, label) VALUES ('header', 'Header Navigation')");
            $menuId = (int) $this->db->lastInsertId();
            $this->db->execute('INSERT INTO menu_items (menu_id, label, url, sort_order) VALUES (?, ?, ?, ?)', [$menuId, 'Home', '/', 1]);
            $this->db->execute('INSERT INTO menu_items (menu_id, label, url, sort_order) VALUES (?, ?, ?, ?)', [$menuId, 'Blog', '/blog', 2]);
        }
    }
}
