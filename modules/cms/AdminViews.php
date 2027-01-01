<?php

declare(strict_types=1);

namespace Milagu\Modules\Cms;

/**
 * Thin bridge rendering PPHLX-compiled Admin UI views from modules/cms/views/admin/*.php.
 * Source templates live in modules/cms/admin-src/src/*.pphx (built with `pphlx build`).
 */
final class AdminViews
{
    public static function login(string $csrf, string $error = ''): string
    {
        return self::render('login', [
            'csrf' => $csrf,
            'error' => $error,
        ]);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $phpCheck
     * @param array<string, mixed> $integrity
     * @param list<string> $releases
     * @param list<array<string, mixed>> $recentAudit
     * @param array<string, int> $stats
     * @param list<array<string, mixed>> $recentContent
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
        array $stats = [],
        array $recentContent = [],
    ): string {
        return self::render('dashboard', [
            'pageTitle' => 'Dashboard — Milagu',
            'activeNav' => 'dashboard',
            'crumb' => 'Dashboard',
            'user' => $user,
            'csrf' => $csrf,
            'phpCheck' => $phpCheck,
            'integrity' => $integrity,
            'activeTheme' => $activeTheme,
            'releases' => $releases,
            'activeRelease' => $activeRelease,
            'recentAudit' => $recentAudit,
            'stats' => $stats,
            'recentContent' => $recentContent,
        ]);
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
        return self::render('themes', [
            'pageTitle' => 'Themes — Milagu',
            'activeNav' => 'themes',
            'crumb' => 'Themes',
            'user' => $user,
            'csrf' => $csrf,
            'themes' => $themes,
            'activeTheme' => $activeTheme,
            'tokenDefs' => $tokenDefs,
            'resolvedTokens' => $resolvedTokens,
            'previewUrls' => $previewUrls,
        ]);
    }

    /**
     * @param array<string, mixed> $user
     * @param list<array<string, mixed>> $items
     * @param array<string, string> $filters
     */
    public static function content(array $user, string $csrf, array $items, array $filters = [], ?string $nextCursor = null): string
    {
        return self::render('content', [
            'pageTitle' => 'Content — Milagu',
            'activeNav' => 'content',
            'crumb' => 'Content',
            'user' => $user,
            'csrf' => $csrf,
            'items' => $items,
            'filters' => $filters,
            'nextCursor' => $nextCursor,
        ]);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $item
     * @param list<array<string, mixed>> $revisions
     */
    public static function editContent(array $user, string $csrf, array $item, array $revisions, string $previewUrl): string
    {
        $title = (string) ($item['title'] ?? 'Edit');
        return self::render('content-edit', [
            'pageTitle' => "Edit {$title} — Milagu",
            'activeNav' => 'content',
            'crumb' => 'Content / Edit',
            'user' => $user,
            'csrf' => $csrf,
            'item' => $item,
            'revisions' => $revisions,
            'previewUrl' => $previewUrl,
        ]);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, list<array<string, mixed>>> $menus
     */
    public static function menus(array $user, string $csrf, array $menus): string
    {
        return self::render('menus', [
            'pageTitle' => 'Menus — Milagu',
            'activeNav' => 'menus',
            'crumb' => 'Menus',
            'user' => $user,
            'csrf' => $csrf,
            'menus' => $menus,
        ]);
    }

    /**
     * @param array<string, mixed> $user
     * @param list<array<string, mixed>> $items
     */
    public static function media(array $user, string $csrf, array $items): string
    {
        return self::render('media', [
            'pageTitle' => 'Media — Milagu',
            'activeNav' => 'media',
            'crumb' => 'Media',
            'user' => $user,
            'csrf' => $csrf,
            'items' => $items,
        ]);
    }

    /**
     * @param array<string, mixed> $user
     * @param list<string> $releases
     * @param list<string> $pendingMigrations
     * @param list<array<string, mixed>> $releaseDetails
     */
    public static function releases(array $user, string $csrf, array $releases, ?string $activeRelease, array $pendingMigrations = [], array $releaseDetails = []): string
    {
        if ($releaseDetails === [] && $releases !== []) {
            foreach ($releases as $rel) {
                $releaseDetails[] = ['id' => $rel, 'commit' => '', 'sha256' => '', 'deployedAt' => '', 'migrations' => []];
            }
        }
        return self::render('releases', [
            'pageTitle' => 'Releases — Milagu',
            'activeNav' => 'releases',
            'crumb' => 'Releases',
            'user' => $user,
            'csrf' => $csrf,
            'releases' => $releases,
            'releaseDetails' => $releaseDetails,
            'activeRelease' => $activeRelease,
            'pendingMigrations' => $pendingMigrations,
        ]);
    }

    /**
     * @param array<string, mixed> $user
     * @param list<array<string, mixed>> $keys
     * @param list<string> $allScopes
     */
    public static function agents(array $user, string $csrf, array $keys, array $allScopes, ?string $newToken = null): string
    {
        return self::render('agents', [
            'pageTitle' => 'Agents — Milagu',
            'activeNav' => 'agents',
            'crumb' => 'Agents',
            'user' => $user,
            'csrf' => $csrf,
            'keys' => $keys,
            'allScopes' => $allScopes,
            'newToken' => $newToken,
        ]);
    }

    /**
     * @param array<string, mixed> $user
     * @param list<array<string, mixed>> $users
     */
    public static function users(array $user, string $csrf, array $users): string
    {
        return self::render('users', [
            'pageTitle' => 'Users — Milagu',
            'activeNav' => 'users',
            'crumb' => 'Users',
            'user' => $user,
            'csrf' => $csrf,
            'users' => $users,
        ]);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, string> $settings
     * @param array<string, mixed> $mailStatus
     * @param array<string, mixed> $audienceStatus
     */
    public static function settings(array $user, string $csrf, array $settings, array $mailStatus = [], array $audienceStatus = []): string
    {
        return self::render('settings', [
            'pageTitle' => 'Settings — Milagu',
            'activeNav' => 'settings',
            'crumb' => 'Settings',
            'user' => $user,
            'csrf' => $csrf,
            'settings' => $settings,
            'mailStatus' => $mailStatus,
            'audienceStatus' => $audienceStatus,
        ]);
    }

    /** @param array<string, mixed> $data */
    private static function render(string $view, array $data): string
    {
        $path = __DIR__ . '/views/admin/' . $view . '.php';
        $data['flash'] = \Milagu\Core\Http\Flash::consume();
        extract($data, EXTR_SKIP);
        ob_start();
        require $path;
        return (string) ob_get_clean();
    }
}
