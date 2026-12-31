<?php

declare(strict_types=1);

namespace Milagu\Modules\Cms;

/**
 * Lightweight, zero-dependency Admin UI views (no drag-and-drop bloat).
 */
final class AdminViews
{
    public static function login(string $csrf, string $error = ''): string
    {
        $errHtml = $error !== '' ? '<p class="err">' . self::e($error) . '</p>' : '';
        return self::shell('Sign In — Milagu', <<<HTML
            <div class="card narrow">
              <h1>Milagu Admin</h1>
              <p class="muted">Lightweight content, theme, and release console.</p>
              {$errHtml}
              <form method="post" action="/admin/login">
                <input type="hidden" name="_csrf" value="{$csrf}">
                <label>Email <input type="email" name="email" required></label>
                <label>Password <input type="password" name="password" required></label>
                <button type="submit">Sign In</button>
              </form>
            </div>
        HTML, null, $csrf);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $phpCheck
     * @param array<string, mixed> $integrity
     * @param list<string> $releases
     * @param list<array<string, mixed>> $recentAudit
     */
    public static function dashboard(
        array $user,
        string $csrf,
        array $phpCheck,
        array $integrity,
        string $activeTheme,
        array $releases,
        ?string $activeRelease,
        array $recentAudit,
    ): string {
        $phpBadge = !empty($phpCheck['ok']) ? '<span class="ok">OK</span>' : '<span class="warn">CHECK</span>';
        $modeBadge = ($integrity['mode'] ?? '') === 'managed'
            ? '<span class="ok">Managed</span>'
            : '<span class="warn">Ejected (Auto-Update Paused)</span>';
        $relText = $activeRelease !== null ? self::e($activeRelease) : 'Direct checkout';
        $relCount = count($releases);
        $auditRows = '';
        foreach ($recentAudit as $entry) {
            $auditRows .= '<tr><td>' . self::e($entry['ts'] ?? '') . '</td><td>' . self::e($entry['actor'] ?? '')
                . '</td><td>' . self::e($entry['action'] ?? '') . '</td><td>' . self::e($entry['target'] ?? '') . '</td></tr>';
        }
        $auditRows = $auditRows !== '' ? $auditRows : '<tr><td colspan="4" class="muted">No events recorded yet.</td></tr>';

        return self::shell('Dashboard — Milagu', <<<HTML
            <h1>Dashboard</h1>
            <div class="grid">
              <div class="card"><h3>PHP Security</h3><p>{$phpBadge} {$phpCheck['current']}</p><p class="muted">{$phpCheck['message']}</p></div>
              <div class="card"><h3>Core Mode</h3><p>{$modeBadge}</p><p class="muted">{$integrity['message']}</p></div>
              <div class="card"><h3>Active Theme</h3><p><strong>{$activeTheme}</strong></p><p><a href="/admin/themes">Switch theme &rarr;</a></p></div>
              <div class="card"><h3>Active Release</h3><p><strong>{$relText}</strong></p><p class="muted">Stored releases: {$relCount}</p></div>
            </div>
            <div class="card">
              <h2>Portable Export &amp; Migrate</h2>
              <div class="grid">
                <form method="post" action="/admin/export">
                  <input type="hidden" name="_csrf" value="{$csrf}">
                  <button type="submit">Download Site Export (.zip)</button>
                </form>
                <form method="post" action="/admin/import" enctype="multipart/form-data">
                  <input type="hidden" name="_csrf" value="{$csrf}">
                  <input type="file" name="export_zip" accept=".zip" required>
                  <button type="submit" style="margin-top:8px">Import &amp; Verify Bundle</button>
                </form>
              </div>
            </div>
            <div class="card">
              <h2>Recent Audit Log</h2>
              <table><thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Target</th></tr></thead><tbody>{$auditRows}</tbody></table>
            </div>
        HTML, $user, $csrf);
    }

    /**
     * @param array<string, mixed> $user
     * @param list<array<string, mixed>> $themes
     * @param array<string, mixed> $tokenDefs
     * @param array<string, mixed> $resolvedTokens
     * @param array<string, string> $previewUrls
     */
    public static function themes(
        array $user,
        string $csrf,
        array $themes,
        string $activeTheme,
        array $tokenDefs = [],
        array $resolvedTokens = [],
        array $previewUrls = [],
    ): string {
        $cards = '';
        foreach ($themes as $t) {
            $slug = self::e($t['slug']);
            $isActive = ($t['slug'] === $activeTheme);
            $previewLink = isset($previewUrls[$t['slug']])
                ? ' <a class="muted" href="' . self::e($previewUrls[$t['slug']]) . '" target="_blank">Preview &rarr;</a>'
                : '';
            $btn = $isActive
                ? '<span class="ok">Active</span>' . $previewLink
                : '<form method="post" action="/admin/themes/activate" style="display:inline"><input type="hidden" name="_csrf" value="' . $csrf . '">'
                    . '<input type="hidden" name="slug" value="' . $slug . '"><button type="submit">Activate</button></form>' . $previewLink;
            $cards .= '<div class="card"><h3>' . self::e($t['name']) . ' <small class="muted">v' . self::e($t['version']) . '</small></h3>'
                . '<p class="muted">' . self::e($t['description']) . '</p>' . $btn . '</div>';
        }

        $tokenHtml = '';
        if ($tokenDefs !== []) {
            $inputs = '';
            foreach ($tokenDefs as $key => $def) {
                $val = self::e($resolvedTokens[$key] ?? ($def['default'] ?? ''));
                $label = self::e($def['label'] ?? $key);
                $type = ($def['type'] ?? '') === 'color' ? 'color' : 'text';
                $inputs .= '<label>' . $label . ' <input type="' . $type . '" name="token_' . self::e($key) . '" value="' . $val . '"></label>';
            }
            $tokenHtml = '<div class="card"><h2>Brand Tokens (' . self::e($activeTheme) . ')</h2>'
                . '<form method="post" action="/admin/themes/tokens"><input type="hidden" name="_csrf" value="' . $csrf . '">'
                . $inputs . '<button type="submit">Save Tokens</button></form></div>';
        }

        $uploadHtml = '<div class="card"><h2>Install Theme Pack (.zip)</h2>'
            . '<form method="post" action="/admin/themes/upload" enctype="multipart/form-data">'
            . '<input type="hidden" name="_csrf" value="' . $csrf . '">'
            . '<input type="file" name="theme_zip" accept=".zip" required>'
            . '<button type="submit" style="margin-top:8px">Validate &amp; Install Theme</button></form></div>';

        return self::shell('Themes — Milagu', "<h1>Themes</h1><div class=\"grid\">{$cards}</div>{$uploadHtml}{$tokenHtml}", $user, $csrf);
    }

    /**
     * @param array<string, mixed> $user
     * @param list<array<string, mixed>> $items
     */
    public static function content(array $user, string $csrf, array $items): string
    {
        $rows = '';
        foreach ($items as $item) {
            $slug = self::e($item['slug']);
            $pubBtn = ($item['status'] === 'published')
                ? '<span class="ok">Published</span>'
                : '<form method="post" action="/admin/content/publish" style="display:inline"><input type="hidden" name="_csrf" value="' . $csrf . '">'
                    . '<input type="hidden" name="slug" value="' . $slug . '"><button type="submit">Publish</button></form>';
            $rows .= '<tr><td><a href="/admin/content/edit?slug=' . urlencode((string) $item['slug']) . '">' . self::e($item['title']) . '</a></td><td><code>' . $slug . '</code></td><td>'
                . self::e($item['collection']) . '</td><td>' . $pubBtn . '</td></tr>';
        }
        $body = <<<HTML
            <h1>Content</h1>
            <div class="card">
              <h2>Quick Draft</h2>
              <form method="post" action="/admin/content/save">
                <input type="hidden" name="_csrf" value="{$csrf}">
                <label>Title <input type="text" name="title" required></label>
                <label>Slug <input type="text" name="slug" placeholder="my-page" required></label>
                <label>Collection <select name="collection"><option value="page">page</option><option value="post">post</option></select></label>
                <label>Markdown Body <textarea name="body_md" rows="5"></textarea></label>
                <button type="submit">Save Draft</button>
              </form>
            </div>
            <div class="card">
              <table><thead><tr><th>Title</th><th>Slug</th><th>Type</th><th>Status</th></tr></thead><tbody>{$rows}</tbody></table>
            </div>
        HTML;
        return self::shell('Content — Milagu', $body, $user, $csrf);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $item
     * @param list<array<string, mixed>> $revisions
     */
    public static function editContent(array $user, string $csrf, array $item, array $revisions, string $previewUrl): string
    {
        $slug = self::e($item['slug']);
        $title = self::e($item['title']);
        $bodyMd = self::e($item['body_md'] ?? '');
        $collection = self::e($item['collection']);
        $activeRevId = (int) ($item['active_revision_id'] ?? 0);
        $safePreview = self::e($previewUrl);

        $revRows = '';
        foreach ($revisions as $rev) {
            $revId = (int) $rev['id'];
            $isLive = ($revId === $activeRevId);
            $action = $isLive
                ? '<span class="ok">Live</span>'
                : '<form method="post" action="/admin/content/rollback" style="display:inline">'
                    . '<input type="hidden" name="_csrf" value="' . $csrf . '">'
                    . '<input type="hidden" name="slug" value="' . $slug . '">'
                    . '<input type="hidden" name="revision_id" value="' . $revId . '">'
                    . '<button type="submit">Restore</button></form>';
            $revRows .= '<tr><td>#' . $revId . '</td><td>' . self::e($rev['author']) . '</td><td>' . self::e($rev['summary'])
                . '</td><td class="muted">' . self::e($rev['created_at']) . '</td><td>' . $action . '</td></tr>';
        }

        $body = <<<HTML
            <h1>Edit: {$title}</h1>
            <p><a href="/admin/content">&larr; Back to Content</a> · <a href="{$safePreview}" target="_blank">Live Preview &rarr;</a></p>
            <div class="card">
              <form method="post" action="/admin/content/save">
                <input type="hidden" name="_csrf" value="{$csrf}">
                <input type="hidden" name="slug" value="{$slug}">
                <input type="hidden" name="collection" value="{$collection}">
                <label>Title <input type="text" name="title" value="{$title}" required></label>
                <label>Markdown Body <textarea name="body_md" rows="10">{$bodyMd}</textarea></label>
                <button type="submit">Save New Draft Revision</button>
              </form>
            </div>
            <div class="card">
              <h2>Revision History &amp; Rollback</h2>
              <table><thead><tr><th>Rev</th><th>Author</th><th>Summary</th><th>Time</th><th>Action</th></tr></thead><tbody>{$revRows}</tbody></table>
            </div>
        HTML;
        return self::shell("Edit {$title} — Milagu", $body, $user, $csrf);
    }

    /**
     * @param array<string, mixed> $user
     * @param list<array<string, mixed>> $keys
     * @param list<string> $allScopes
     */
    public static function agents(array $user, string $csrf, array $keys, array $allScopes, ?string $newToken = null): string
    {
        $tokenBanner = $newToken !== null
            ? '<div class="card" style="border-color:#0ea5e9"><h3>Copy Your New Agent Key (Shown Once)</h3><code style="display:block;padding:8px;background:#020617;color:#38bdf8;border-radius:6px;word-break:break-all">' . self::e($newToken) . '</code></div>'
            : '';
        $scopeBoxes = '';
        foreach ($allScopes as $scope) {
            $s = self::e($scope);
            $scopeBoxes .= '<label style="display:inline-flex;align-items:center;gap:6px;margin-right:14px"><input style="width:auto;margin:0" type="checkbox" name="scopes[]" value="' . $s . '" checked> ' . $s . '</label>';
        }
        $rows = '';
        foreach ($keys as $k) {
            $id = (int) $k['id'];
            $revoked = (int) $k['revoked'] === 1;
            $status = $revoked
                ? '<span class="warn">Revoked</span>'
                : '<form method="post" action="/admin/agents/revoke" style="display:inline"><input type="hidden" name="_csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $id . '"><button type="submit">Revoke</button></form>';
            $rows .= '<tr><td>' . self::e($k['label']) . '</td><td><code>' . self::e($k['scopes_json']) . '</code></td><td class="muted">'
                . self::e($k['created_at']) . '</td><td>' . $status . '</td></tr>';
        }
        $rows = $rows !== '' ? $rows : '<tr><td colspan="4" class="muted">No agent keys issued yet.</td></tr>';

        $body = <<<HTML
            <h1>Agent Control Plane</h1>
            <p class="muted">MCP Descriptor: <a href="/.well-known/milagu-mcp.json" target="_blank">/.well-known/milagu-mcp.json</a></p>
            {$tokenBanner}
            <div class="card">
              <h2>Issue Scoped Agent Key</h2>
              <form method="post" action="/admin/agents/issue">
                <input type="hidden" name="_csrf" value="{$csrf}">
                <label>Label <input type="text" name="label" placeholder="claude-editor" required></label>
                <div style="margin-bottom:14px">{$scopeBoxes}</div>
                <button type="submit">Issue Key</button>
              </form>
            </div>
            <div class="card">
              <h2>Active &amp; Revoked Keys</h2>
              <table><thead><tr><th>Label</th><th>Scopes</th><th>Created</th><th>Status</th></tr></thead><tbody>{$rows}</tbody></table>
            </div>
        HTML;
        return self::shell('Agents — Milagu', $body, $user, $csrf);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, list<array<string, mixed>>> $menus
     */
    public static function menus(array $user, string $csrf, array $menus): string
    {
        $rows = '';
        foreach ($menus as $slot => $items) {
            foreach ($items as $item) {
                $id = (int) ($item['id'] ?? 0);
                $rows .= '<tr><td><code>' . self::e($slot) . '</code></td><td>' . self::e($item['label'] ?? '')
                    . '</td><td><code>' . self::e($item['url'] ?? '') . '</code></td><td>' . self::e($item['sort_order'] ?? 0)
                    . '</td><td><form method="post" action="/admin/menus/delete" style="display:inline"><input type="hidden" name="_csrf" value="' . $csrf . '">'
                    . '<input type="hidden" name="id" value="' . $id . '"><button type="submit">Remove</button></form></td></tr>';
            }
        }
        $rows = $rows !== '' ? $rows : '<tr><td colspan="5" class="muted">No menu items configured.</td></tr>';
        $body = <<<HTML
            <h1>Navigation Menus</h1>
            <div class="card">
              <h2>Add Menu Link</h2>
              <form method="post" action="/admin/menus/add">
                <input type="hidden" name="_csrf" value="{$csrf}">
                <label>Slot <input type="text" name="slot" value="header" required></label>
                <label>Label <input type="text" name="label" placeholder="Docs" required></label>
                <label>URL <input type="text" name="url" placeholder="/docs" required></label>
                <label>Order <input type="number" name="sort_order" value="10"></label>
                <button type="submit">Add Link</button>
              </form>
            </div>
            <div class="card">
              <table><thead><tr><th>Slot</th><th>Label</th><th>URL</th><th>Order</th><th>Action</th></tr></thead><tbody>{$rows}</tbody></table>
            </div>
        HTML;
        return self::shell('Menus — Milagu', $body, $user, $csrf);
    }

    /**
     * @param array<string, mixed> $user
     * @param list<array<string, mixed>> $items
     */
    public static function media(array $user, string $csrf, array $items): string
    {
        $rows = '';
        foreach ($items as $item) {
            $path = self::e($item['path'] ?? '');
            $rows .= '<tr><td>' . self::e($item['filename'] ?? '') . '</td><td><a href="' . $path . '" target="_blank"><code>' . $path . '</code></a></td><td>'
                . self::e($item['mime'] ?? '') . '</td><td class="muted">' . self::e($item['size_bytes'] ?? 0) . ' B</td></tr>';
        }
        $rows = $rows !== '' ? $rows : '<tr><td colspan="4" class="muted">No media uploaded yet.</td></tr>';
        $body = <<<HTML
            <h1>Media Library</h1>
            <div class="card">
              <h2>Upload File</h2>
              <p class="muted">Allowed: JPG, PNG, WebP, GIF, sanitized SVG, PDF (max 10 MB). Executable files are blocked.</p>
              <form method="post" action="/admin/media/upload" enctype="multipart/form-data">
                <input type="hidden" name="_csrf" value="{$csrf}">
                <input type="file" name="media_file" required>
                <button type="submit" style="margin-top:8px">Upload</button>
              </form>
            </div>
            <div class="card">
              <table><thead><tr><th>Original Name</th><th>Public Path</th><th>MIME</th><th>Size</th></tr></thead><tbody>{$rows}</tbody></table>
            </div>
        HTML;
        return self::shell('Media — Milagu', $body, $user, $csrf);
    }

    /**
     * @param array<string, mixed> $user
     * @param list<string> $releases
     */
    public static function releases(array $user, string $csrf, array $releases, ?string $activeRelease): string
    {
        $rows = '';
        foreach ($releases as $rel) {
            $safeRel = self::e($rel);
            $action = ($rel === $activeRelease)
                ? '<span class="ok">Active</span>'
                : '<form method="post" action="/admin/releases/rollback" style="display:inline"><input type="hidden" name="_csrf" value="' . $csrf . '">'
                    . '<input type="hidden" name="release_id" value="' . $safeRel . '"><button type="submit">Rollback Here</button></form>';
            $rows .= '<tr><td><code>' . $safeRel . '</code></td><td>' . $action . '</td></tr>';
        }
        $rows = $rows !== '' ? $rows : '<tr><td colspan="2" class="muted">No atomic releases deployed yet (running direct checkout).</td></tr>';
        $body = <<<HTML
            <h1>Releases &amp; Rollback</h1>
            <p class="muted">Deployed via signed HTTPS webhook at <code>/_milagu/deploy</code>. Zero cPanel Git required.</p>
            <div class="card">
              <table><thead><tr><th>Release ID</th><th>Status</th></tr></thead><tbody>{$rows}</tbody></table>
            </div>
        HTML;
        return self::shell('Releases — Milagu', $body, $user, $csrf);
    }

    /** @param array<string, mixed>|null $user */
    private static function shell(string $title, string $content, ?array $user, string $csrf): string
    {
        $nav = $user !== null
            ? '<nav><a href="/admin">Dashboard</a><a href="/admin/content">Content</a><a href="/admin/menus">Menus</a><a href="/admin/media">Media</a><a href="/admin/themes">Themes</a><a href="/admin/releases">Releases</a><a href="/admin/agents">Agents</a><a href="/" target="_blank">View Site</a>'
                . '<form method="post" action="/admin/logout" style="display:inline"><input type="hidden" name="_csrf" value="' . $csrf . '"><button class="link" type="submit">Sign Out</button></form></nav>'
            : '';
        $safeTitle = self::e($title);
        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$safeTitle}</title>
<style>
  body{font-family:system-ui,-apple-system,sans-serif;background:#0f172a;color:#e2e8f0;margin:0;line-height:1.5}
  header{background:#111827;border-bottom:1px solid #1f2937;padding:12px 24px;display:flex;justify-content:space-between;align-items:center}
  header a,header button.link{color:#cbd5e1;text-decoration:none;margin-left:16px;background:none;border:0;cursor:pointer;font:inherit}
  header a:hover,header button.link:hover{color:#38bdf8}
  main{max-width:1040px;margin:28px auto;padding:0 20px}
  .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:16px;margin-bottom:20px}
  .card{background:#1e293b;border:1px solid #334155;border-radius:10px;padding:18px;margin-bottom:16px}
  .narrow{max-width:420px;margin:80px auto}
  label{display:block;margin-bottom:12px;font-size:14px}
  input,select,textarea{width:100%;box-sizing:border-box;margin-top:4px;padding:8px 10px;border-radius:6px;border:1px solid #475569;background:#0f172a;color:#f8fafc}
  button{background:#0ea5e9;color:#082f49;border:0;border-radius:6px;padding:8px 14px;font-weight:600;cursor:pointer}
  table{width:100%;border-collapse:collapse;font-size:14px}
  th,td{text-align:left;padding:8px;border-bottom:1px solid #334155}
  .muted{color:#94a3b8;font-size:13px}
  .ok{color:#4ade80;font-weight:600}
  .warn{color:#fbbf24;font-weight:600}
  .err{color:#f87171}
</style>
</head>
<body>
<header><strong>Milagu</strong>{$nav}</header>
<main>{$content}</main>
</body>
</html>
HTML;
    }

    private static function e(mixed $val): string
    {
        return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
