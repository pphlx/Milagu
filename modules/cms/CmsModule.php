<?php

declare(strict_types=1);

namespace Milagu\Modules\Cms;

use Milagu\Core\App;
use Milagu\Core\Auth\Auth;
use Milagu\Core\Content\Markdown;
use Milagu\Core\Content\StaticCache;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Contract\ViewContext;
use Milagu\Core\Export\BundleExporter;
use Milagu\Core\Http\Csrf;
use Milagu\Core\Http\DeployReceiver;
use Milagu\Core\Http\RateLimiter;
use Milagu\Core\Http\Request;
use Milagu\Core\Http\Response;
use Milagu\Core\Http\Router;
use Milagu\Core\Support\AuditLog;
use Milagu\Core\Support\IntegrityChecker;
use Milagu\Core\Support\PhpSecurityGate;

final class CmsModule
{
    private readonly StaticCache $cache;

    public function __construct(
        private readonly CmsRepository $repo,
        private readonly Auth $auth,
        private readonly ThemeLoader $themes,
        private readonly IntegrityChecker $integrity,
        private readonly DeployReceiver $deploy,
        private readonly BundleExporter $exporter,
        private readonly AuditLog $audit,
        private readonly RateLimiter $limiter,
        private readonly string $previewSecret,
        string $cacheDir,
    ) {
        $this->cache = new StaticCache($cacheDir);
    }

    public function register(Router $router): void
    {
        // Public routes
        $router->get('/', fn (Request $r): Response => $this->renderPublic('home', 'home'));
        $router->get('/blog', fn (Request $r): Response => $this->renderArchive());
        $router->get('/blog/{slug}', fn (Request $r): Response => $this->renderPublic((string) ($r->params['slug'] ?? ''), 'post'));
        $router->get('/_preview', fn (Request $r): Response => $this->renderPreview($r));

        // Lightweight Admin routes (no drag-and-drop builder)
        $router->get('/admin/login', fn (Request $r): Response => Response::html(AdminViews::login(Csrf::token())));
        $router->post('/admin/login', fn (Request $r): Response => $this->handleLogin($r));
        $router->post('/admin/logout', fn (Request $r): Response => $this->handleLogout($r));

        $router->get('/admin', fn (Request $r): Response => $this->adminDashboard());
        $router->get('/admin/themes', fn (Request $r): Response => $this->adminThemes());
        $router->post('/admin/themes/activate', fn (Request $r): Response => $this->handleActivateTheme($r));
        $router->get('/admin/content', fn (Request $r): Response => $this->adminContent());
        $router->post('/admin/content/save', fn (Request $r): Response => $this->handleSaveContent($r));
        $router->post('/admin/content/publish', fn (Request $r): Response => $this->handlePublishContent($r));
        $router->post('/admin/export', fn (Request $r): Response => $this->handleExport($r));

        // Catch-all CMS page slug
        $router->get('/{slug}', fn (Request $r): Response => $this->renderPublic((string) ($r->params['slug'] ?? ''), 'page'));
    }

    private function renderPublic(string $slug, string $layout): Response
    {
        $themeSlug = $this->repo->activeTheme();
        $cacheKey = "{$themeSlug}:{$layout}:{$slug}";
        $cached = $this->cache->get($cacheKey);
        if ($cached !== null) {
            return Response::html($cached, 200, ['X-Milagu-Cache' => 'HIT']);
        }

        $item = $this->repo->findBySlug($slug, false);
        if ($item === null) {
            $ctx = $this->buildContext($themeSlug, ['title' => 'Not Found', 'html' => '<p>Page not found.</p>'], []);
            return Response::html($this->themes->render($themeSlug, 'error', $ctx), 404);
        }

        $item['html'] = Markdown::render((string) ($item['body_md'] ?? ''));
        $ctx = $this->buildContext($themeSlug, $item, []);
        $blocksHtml = $this->themes->renderBlocks($themeSlug, $item['blocks'] ?? [], $ctx);
        $html = $this->themes->render($themeSlug, $layout, $ctx, $blocksHtml);

        $this->cache->put($cacheKey, $html);
        return Response::html($html, 200, ['X-Milagu-Cache' => 'MISS']);
    }

    private function renderArchive(): Response
    {
        $themeSlug = $this->repo->activeTheme();
        $posts = $this->repo->listItems('post', 'published');
        foreach ($posts as &$post) {
            $post['html'] = Markdown::render((string) ($post['body_md'] ?? ''));
        }
        $ctx = $this->buildContext($themeSlug, ['title' => 'Blog', 'slug' => 'blog'], $posts);
        return Response::html($this->themes->render($themeSlug, 'archive', $ctx));
    }

    private function renderPreview(Request $request): Response
    {
        $slug = (string) ($request->query['slug'] ?? 'home');
        $theme = (string) ($request->query['theme'] ?? $this->repo->activeTheme());
        $exp = (string) ($request->query['exp'] ?? '0');
        $sig = (string) ($request->query['sig'] ?? '');

        $expected = hash_hmac('sha256', "{$slug}|{$theme}|{$exp}", $this->previewSecret);
        if (!ctype_digit($exp) || (int) $exp < time() || !hash_equals($expected, $sig)) {
            return Response::text('Invalid or expired preview link.', 403);
        }

        $item = $this->repo->findBySlug($slug, true);
        if ($item === null) {
            return Response::text('Draft not found.', 404);
        }
        $item['html'] = Markdown::render((string) ($item['body_md'] ?? ''));
        $layout = $slug === 'home' ? 'home' : ((string) $item['collection'] === 'post' ? 'post' : 'page');
        $ctx = $this->buildContext($theme, $item, []);
        $blocksHtml = $this->themes->renderBlocks($theme, $item['blocks'] ?? [], $ctx);

        return Response::html($this->themes->render($theme, $layout, $ctx, $blocksHtml), 200, [
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /**
     * @param array<string, mixed>|null $page
     * @param list<array<string, mixed>> $items
     */
    private function buildContext(string $themeSlug, ?array $page, array $items): ViewContext
    {
        $manifest = $this->themes->loadManifest($themeSlug);
        $tokens = $this->themes->resolveTokens($themeSlug, $this->repo->tokenOverrides());
        $rawAssets = is_array($manifest['assets'] ?? null) ? $manifest['assets'] : [];
        $css = [];
        foreach ((array) ($rawAssets['css'] ?? []) as $file) {
            $css[] = '/theme-assets/' . $themeSlug . '/' . basename((string) $file);
        }
        $js = [];
        foreach ((array) ($rawAssets['js'] ?? []) as $file) {
            $js[] = '/theme-assets/' . $themeSlug . '/' . basename((string) $file);
        }

        return new ViewContext(
            site: [
                'name' => $this->repo->getSetting('site_name', 'Milagu Site'),
                'tagline' => $this->repo->getSetting('site_tagline', ''),
                'version' => App::VERSION,
            ],
            tokens: $tokens,
            menus: $this->repo->menus(),
            page: $page,
            items: $items,
            user: $this->auth->currentUser(),
            csrf: Csrf::token(),
            routes: [
                'home' => '/',
                'blog' => '/blog',
                'admin' => '/admin',
                'login' => '/admin/login',
                'logout' => '/admin/logout',
            ],
            assets: ['css' => $css, 'js' => $js],
            themeSlug: $themeSlug,
        );
    }

    private function handleLogin(Request $request): Response
    {
        if (!$this->limiter->allow('login:' . $request->ip, 10, 300)) {
            return Response::html(AdminViews::login(Csrf::token(), 'Too many attempts. Try again shortly.'), 429);
        }
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::html(AdminViews::login(Csrf::token(), 'Invalid CSRF token.'), 403);
        }
        $user = $this->auth->attemptLogin(
            (string) ($request->body['email'] ?? ''),
            (string) ($request->body['password'] ?? '')
        );
        if ($user === null) {
            return Response::html(AdminViews::login(Csrf::token(), 'Invalid email or password.'), 401);
        }
        return Response::redirect('/admin');
    }

    private function handleLogout(Request $request): Response
    {
        if (Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            $this->auth->logout();
        }
        return Response::redirect('/admin/login');
    }

    private function adminDashboard(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/admin/login');
        }
        return Response::html(AdminViews::dashboard(
            user: $user,
            csrf: Csrf::token(),
            phpCheck: PhpSecurityGate::evaluate(),
            integrity: $this->integrity->verify(),
            activeTheme: $this->repo->activeTheme(),
            releases: $this->deploy->listReleases(),
            activeRelease: $this->deploy->activeRelease(),
            recentAudit: $this->audit->recent(15),
        ));
    }

    private function adminThemes(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/admin/login');
        }
        return Response::html(AdminViews::themes(
            user: $user,
            csrf: Csrf::token(),
            themes: $this->themes->listThemes(),
            activeTheme: $this->repo->activeTheme(),
        ));
    }

    private function handleActivateTheme(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $slug = (string) ($request->body['slug'] ?? '');
        $this->themes->loadManifest($slug); // Validates Contract v1 before switching.
        $this->repo->setActiveTheme($slug);
        $this->audit->record((string) $user['email'], 'theme.activated', $slug);
        return Response::redirect('/admin/themes');
    }

    private function adminContent(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/admin/login');
        }
        return Response::html(AdminViews::content(
            user: $user,
            csrf: Csrf::token(),
            items: $this->repo->listItems(),
        ));
    }

    private function handleSaveContent(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $slug = trim((string) ($request->body['slug'] ?? ''));
        $title = trim((string) ($request->body['title'] ?? ''));
        $collection = trim((string) ($request->body['collection'] ?? 'page'));
        $bodyMd = (string) ($request->body['body_md'] ?? '');
        if ($slug !== '' && $title !== '') {
            $res = $this->repo->saveDraft($collection, $slug, $title, $bodyMd, [], (string) $user['email'], 'Admin edit');
            $this->audit->record((string) $user['email'], 'content.draft_saved', $slug, ['revisionId' => $res['revisionId']]);
        }
        return Response::redirect('/admin/content');
    }

    private function handlePublishContent(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $slug = (string) ($request->body['slug'] ?? '');
        if ($slug !== '' && $this->repo->publish($slug, null, (string) $user['email'])) {
            $this->audit->record((string) $user['email'], 'content.published', $slug);
        }
        return Response::redirect('/admin/content');
    }

    private function handleExport(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $tmp = sys_get_temp_dir() . '/milagu-export-' . gmdate('Ymd-His') . '.zip';
        $this->exporter->exportToFile($tmp);
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        $this->audit->record((string) $user['email'], 'site.exported');
        return new Response($bytes, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="milagu-export-' . gmdate('Ymd') . '.zip"',
        ]);
    }
}
