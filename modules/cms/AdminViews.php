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
              <h2>Portable Export</h2>
              <form method="post" action="/admin/export">
                <input type="hidden" name="_csrf" value="{$csrf}">
                <button type="submit">Download Site Export (.zip)</button>
              </form>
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
     */
    public static function themes(array $user, string $csrf, array $themes, string $activeTheme): string
    {
        $cards = '';
        foreach ($themes as $t) {
            $slug = self::e($t['slug']);
            $isActive = ($t['slug'] === $activeTheme);
            $btn = $isActive
                ? '<span class="ok">Active</span>'
                : '<form method="post" action="/admin/themes/activate"><input type="hidden" name="_csrf" value="' . $csrf . '">'
                    . '<input type="hidden" name="slug" value="' . $slug . '"><button type="submit">Activate</button></form>';
            $cards .= '<div class="card"><h3>' . self::e($t['name']) . ' <small class="muted">v' . self::e($t['version']) . '</small></h3>'
                . '<p class="muted">' . self::e($t['description']) . '</p>' . $btn . '</div>';
        }
        return self::shell('Themes — Milagu', "<h1>Themes</h1><div class=\"grid\">{$cards}</div>", $user, $csrf);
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
            $rows .= '<tr><td>' . self::e($item['title']) . '</td><td><code>' . $slug . '</code></td><td>'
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

    /** @param array<string, mixed>|null $user */
    private static function shell(string $title, string $content, ?array $user, string $csrf): string
    {
        $nav = $user !== null
            ? '<nav><a href="/admin">Dashboard</a><a href="/admin/content">Content</a><a href="/admin/themes">Themes</a><a href="/" target="_blank">View Site</a>'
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
