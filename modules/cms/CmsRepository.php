<?php

declare(strict_types=1);

namespace Milagu\Modules\Cms;

use Milagu\Core\Content\StaticCache;
use Milagu\Core\Db\Database;

final class CmsRepository
{
    public function __construct(
        private readonly Database $db,
        private readonly StaticCache $cache,
    ) {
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

    public function addMenuItem(string $slot, string $label, string $url, int $sortOrder = 10): void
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
        $this->cache->flush();
    }

    public function deleteMenuItem(int $id): void
    {
        $this->db->execute('DELETE FROM menu_items WHERE id = ?', [$id]);
        $this->cache->flush();
    }

    /** @return list<array<string, mixed>> */
    public function listItems(?string $collection = null, ?string $status = null): array
    {
        $sql = 'SELECT id, collection, slug, title, body_md, blocks_json, status, active_revision_id, updated_at, published_at FROM content_items WHERE 1=1';
        $params = [];
        if ($collection !== null) {
            $sql .= ' AND collection = ?';
            $params[] = $collection;
        }
        if ($status !== null) {
            $sql .= ' AND status = ?';
            $params[] = $status;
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
        $sql = 'SELECT id, collection, slug, title, body_md, blocks_json, status, active_revision_id, updated_at, published_at FROM content_items WHERE slug = ?';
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
        $blocksJson = (string) json_encode($blocks, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $this->db->transaction(function (Database $db) use ($collection, $slug, $title, $bodyMd, $blocksJson, $author, $summary, $now): array {
            $existing = $db->fetchOne('SELECT id FROM content_items WHERE slug = ?', [$slug]);
            if ($existing === null) {
                $db->execute(
                    "INSERT INTO content_items (collection, slug, title, body_md, blocks_json, status, updated_at) VALUES (?, ?, ?, ?, ?, 'draft', ?)",
                    [$collection, $slug, $title, $bodyMd, $blocksJson, $now]
                );
                $contentId = (int) $db->lastInsertId();
            } else {
                $contentId = (int) $existing['id'];
                $db->execute(
                    'UPDATE content_items SET collection = ?, title = ?, updated_at = ? WHERE id = ?',
                    [$collection, $title, $now, $contentId]
                );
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

        $this->cache->flush();
        return true;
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
            $this->db->execute('INSERT INTO menu_items (menu_id, label, url, sort_order) VALUES (?, ?, ?, ?)', [$menuId, 'Admin', '/admin', 3]);
        }
    }
}
