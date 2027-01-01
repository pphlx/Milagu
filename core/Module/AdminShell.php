<?php

declare(strict_types=1);

namespace Milagu\Core\Module;

/**
 * Shared Admin UI shell for vertical & custom modules.
 * Gives every module (commerce, lms, billing, streaming, or custom) the exact same
 * Milagu sidebar, breadcrumb topbar, dark mode toggle, flash alerts, and strict CSP.
 */
final class AdminShell
{
    private static function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param array<string, mixed>|null $user */
    public static function render(
        string $title,
        string $activeNav,
        string $bodyHtml,
        string $csrf,
        string $flash = '',
        ?array $user = null,
        string $flashType = 'success',
    ): string {
        $nav = [
            'Workspace' => [
                ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/admin'],
            ],
            'Publishing' => [
                ['key' => 'content', 'label' => 'Content', 'href' => '/admin/content'],
                ['key' => 'media', 'label' => 'Media', 'href' => '/admin/media'],
                ['key' => 'menus', 'label' => 'Navigation', 'href' => '/admin/menus'],
                ['key' => 'themes', 'label' => 'Themes', 'href' => '/admin/themes'],
            ],
            'Apps' => [
                ['key' => 'commerce', 'label' => 'Commerce', 'href' => '/admin/commerce'],
                ['key' => 'lms', 'label' => 'Courses (LMS)', 'href' => '/admin/lms'],
                ['key' => 'billing', 'label' => 'Billing', 'href' => '/admin/billing'],
                ['key' => 'streaming', 'label' => 'Streaming', 'href' => '/admin/streaming'],
            ],
            'Management' => [
                ['key' => 'users', 'label' => 'Users', 'href' => '/admin/users'],
                ['key' => 'agents', 'label' => 'AI Agents', 'href' => '/admin/agents'],
                ['key' => 'releases', 'label' => 'Deployments', 'href' => '/admin/releases'],
                ['key' => 'settings', 'label' => 'Settings', 'href' => '/admin/settings'],
            ],
        ];

        $sidebar = '';
        foreach ($nav as $group => $items) {
            $sidebar .= '<div class="mlg-nav-group"><div class="mlg-nav-label">' . self::e($group) . '</div>';
            foreach ($items as $it) {
                $cls = $activeNav === $it['key'] ? 'mlg-nav-item active' : 'mlg-nav-item';
                $sidebar .= '<a class="' . $cls . '" href="' . self::e($it['href']) . '"><span>' . self::e($it['label']) . '</span></a>';
            }
            $sidebar .= '</div>';
        }

        $userName = (string) ($user['name'] ?? 'Admin');
        $userEmail = (string) ($user['email'] ?? '');
        $initial = strtoupper(substr($userName !== '' ? $userName : ($userEmail !== '' ? $userEmail : 'A'), 0, 1));
        $flashHtml = '';
        if ($flash !== '') {
            $ft = in_array($flashType, ['success', 'error', 'info'], true) ? $flashType : 'success';
            $flashHtml = '<div class="mlg-flash ' . $ft . '" role="status"><span>' . self::e($flash) . '</span></div>';
        }

        return '<!doctype html><html lang="en"><head>'
            . '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . self::e($title) . ' — Milagu</title>'
            . '<link rel="icon" type="image/svg+xml" href="/admin-assets/favicon.svg">'
            . '<script src="/admin-assets/theme-init.js"></script>'
            . '<link rel="stylesheet" href="/admin-assets/admin.css">'
            . '</head><body>'
            . '<div class="mlg-shell">'
            . '<aside class="mlg-sidebar">'
            . '<a class="mlg-brand" href="/admin"><span class="mlg-brand-mark" style="width:28px;height:28px;border-radius:7px;background:var(--primary);display:inline-flex;align-items:center;justify-content:center;color:var(--primary-ink);font-weight:800">&bull;</span><span>Milagu</span><span class="mlg-brand-sub">1.0</span></a>'
            . '<div class="mlg-nav-groups">' . $sidebar . '</div>'
            . '<div class="mlg-sidebar-footer">'
            . '<div class="mlg-user-card"><div class="mlg-avatar">' . self::e($initial) . '</div>'
            . '<div class="mlg-user-meta"><div class="mlg-user-name">' . self::e($userName) . '</div><div class="mlg-user-email">' . self::e($userEmail) . '</div></div></div>'
            . '<div class="mlg-footer-actions"><a href="/" target="_blank" rel="noopener">View Site &nearr;</a>'
            . '<form method="post" action="/admin/logout" style="flex:1;display:flex"><input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><button type="submit">Sign out</button></form></div>'
            . '</div></aside>'
            . '<div class="mlg-main-col">'
            . '<header class="mlg-topbar">'
            . '<div class="mlg-breadcrumb"><span class="mlg-breadcrumb-root">Apps</span><span class="mlg-breadcrumb-sep">/</span><span class="mlg-breadcrumb-cur">' . self::e($title) . '</span></div>'
            . '<div class="mlg-topbar-right"><a class="mlg-btn mlg-btn-secondary mlg-btn-sm" href="/" target="_blank" rel="noopener">View Site &nearr;</a></div>'
            . '</header>'
            . '<main class="mlg-content">' . $flashHtml . $bodyHtml . '</main>'
            . '</div></div></body></html>';
    }
}
