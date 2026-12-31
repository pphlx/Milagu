<?php

declare(strict_types=1);

namespace Milagu\Modules\Cms;

use Milagu\Core\App;
use Milagu\Core\Auth\Auth;
use Milagu\Core\Content\Markdown;
use Milagu\Core\Content\StaticCache;
use Milagu\Core\Contract\ThemeInstaller;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Contract\ViewContext;
use Milagu\Core\Export\BundleExporter;
use Milagu\Core\Export\BundleImporter;
use Milagu\Core\Http\Csrf;
use Milagu\Core\Http\DeployReceiver;
use Milagu\Core\Http\RateLimiter;
use Milagu\Core\Http\Request;
use Milagu\Core\Http\Response;
use Milagu\Core\Http\Router;
use Milagu\Core\Media\MediaManager;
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
        private readonly ThemeInstaller $themeInstaller,
        private readonly IntegrityChecker $integrity,
        private readonly DeployReceiver $deploy,
        private readonly BundleExporter $exporter,
        private readonly BundleImporter $importer,
        private readonly MediaManager $media,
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
        $router->post('/admin/themes/tokens', fn (Request $r): Response => $this->handleSaveTokens($r));
        $router->post('/admin/themes/upload', fn (Request $r): Response => $this->handleUploadTheme($r));
        $router->get('/admin/content', fn (Request $r): Response => $this->adminContent());
        $router->get('/admin/content/edit', fn (Request $r): Response => $this->adminEditContent($r));
        $router->post('/admin/content/save', fn (Request $r): Response => $this->handleSaveContent($r));
        $router->post('/admin/content/publish', fn (Request $r): Response => $this->handlePublishContent($r));
        $router->post('/admin/content/rollback', fn (Request $r): Response => $this->handleRollbackContent($r));
        $router->get('/admin/menus', fn (Request $r): Response => $this->adminMenus());
        $router->post('/admin/menus/add', fn (Request $r): Response => $this->handleAddMenuItem($r));
        $router->post('/admin/menus/delete', fn (Request $r): Response => $this->handleDeleteMenuItem($r));
        $router->get('/admin/media', fn (Request $r): Response => $this->adminMedia());
        $router->post('/admin/media/upload', fn (Request $r): Response => $this->handleUploadMedia($r));
        $router->get('/admin/releases', fn (Request $r): Response => $this->adminReleases());
        $router->post('/admin/releases/rollback', fn (Request $r): Response => $this->handleRollbackRelease($r));
        $router->get('/admin/agents', fn (Request $r): Response => $this->adminAgents());
        $router->post('/admin/agents/issue', fn (Request $r): Response => $this->handleIssueAgent($r));
        $router->post('/admin/agents/revoke', fn (Request $r): Response => $this->handleRevokeAgent($r));
        $router->post('/admin/export', fn (Request $r): Response => $this->handleExport($r));
        $router->post('/admin/import', fn (Request $r): Response => $this->handleImport($r));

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
        $activeTheme = $this->repo->activeTheme();
        $manifest = $this->themes->loadManifest($activeTheme);
        $tokenDefs = is_array($manifest['tokens'] ?? null) ? $manifest['tokens'] : [];
        $resolvedTokens = $this->themes->resolveTokens($activeTheme, $this->repo->tokenOverrides());
        $exp = time() + 900;
        $previews = [];
        foreach ($this->themes->listThemes() as $t) {
            $slug = (string) $t['slug'];
            $sig = hash_hmac('sha256', "home|{$slug}|{$exp}", $this->previewSecret);
            $previews[$slug] = '/_preview?' . http_build_query([
                'slug' => 'home',
                'theme' => $slug,
                'exp' => (string) $exp,
                'sig' => $sig,
            ]);
        }

        return Response::html(AdminViews::themes(
            user: $user,
            csrf: Csrf::token(),
            themes: $this->themes->listThemes(),
            activeTheme: $activeTheme,
            tokenDefs: $tokenDefs,
            resolvedTokens: $resolvedTokens,
            previewUrls: $previews,
        ));
    }

    private function handleSaveTokens(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $activeTheme = $this->repo->activeTheme();
        $manifest = $this->themes->loadManifest($activeTheme);
        $allowed = is_array($manifest['tokens'] ?? null) ? array_keys($manifest['tokens']) : [];
        $updates = [];
        foreach ($allowed as $key) {
            if (array_key_exists('token_' . $key, $request->body)) {
                $updates[$key] = trim((string) $request->body['token_' . $key]);
            }
        }
        if ($updates !== []) {
            $this->repo->saveTokenOverrides($updates);
            $this->audit->record((string) $user['email'], 'theme.tokens_updated', $activeTheme, ['keys' => array_keys($updates)]);
        }
        return Response::redirect('/admin/themes');
    }

    private function adminEditContent(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/admin/login');
        }
        $slug = (string) ($request->query['slug'] ?? '');
        $item = $this->repo->findBySlug($slug, true);
        if ($item === null) {
            return Response::redirect('/admin/content');
        }
        $exp = time() + 900;
        $theme = $this->repo->activeTheme();
        $sig = hash_hmac('sha256', "{$slug}|{$theme}|{$exp}", $this->previewSecret);
        $previewUrl = '/_preview?' . http_build_query([
            'slug' => $slug,
            'theme' => $theme,
            'exp' => (string) $exp,
            'sig' => $sig,
        ]);

        return Response::html(AdminViews::editContent(
            user: $user,
            csrf: Csrf::token(),
            item: $item,
            revisions: $this->repo->listRevisions((int) $item['id']),
            previewUrl: $previewUrl,
        ));
    }

    private function handleRollbackContent(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $slug = (string) ($request->body['slug'] ?? '');
        $revisionId = (int) ($request->body['revision_id'] ?? 0);
        if ($slug !== '' && $revisionId > 0 && $this->repo->publish($slug, $revisionId, (string) $user['email'])) {
            $this->audit->record((string) $user['email'], 'content.rollback', $slug, ['revisionId' => $revisionId]);
        }
        return Response::redirect('/admin/content/edit?slug=' . urlencode($slug));
    }

    private function adminAgents(?string $newToken = null): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/admin/login');
        }
        return Response::html(AdminViews::agents(
            user: $user,
            csrf: Csrf::token(),
            keys: $this->auth->listAgentKeys(),
            allScopes: Auth::AGENT_SCOPES,
            newToken: $newToken,
        ));
    }

    private function handleIssueAgent(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $label = trim((string) ($request->body['label'] ?? 'agent'));
        $rawScopes = $request->body['scopes'] ?? [];
        $scopes = is_array($rawScopes) ? array_values(array_map('strval', $rawScopes)) : [];
        if ($label === '' || $scopes === []) {
            return $this->adminAgents();
        }
        $issued = $this->auth->issueAgentKey($label, $scopes);
        return $this->adminAgents($issued['token']);
    }

    private function handleRevokeAgent(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $id = (int) ($request->body['id'] ?? 0);
        if ($id > 0) {
            $this->auth->revokeAgentKey($id, (string) $user['email']);
        }
        return Response::redirect('/admin/agents');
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

    private function handleUploadTheme(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $file = $_FILES['theme_zip'] ?? null;
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_string($file['tmp_name'] ?? null)) {
            $res = $this->themeInstaller->installFromZip($file['tmp_name']);
            if ($res['ok']) {
                $this->audit->record((string) $user['email'], 'theme.installed', (string) ($res['slug'] ?? ''));
            }
        }
        return Response::redirect('/admin/themes');
    }

    private function adminMenus(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/admin/login');
        }
        return Response::html(AdminViews::menus($user, Csrf::token(), $this->repo->menus()));
    }

    private function handleAddMenuItem(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $slot = trim((string) ($request->body['slot'] ?? 'header'));
        $label = trim((string) ($request->body['label'] ?? ''));
        $url = trim((string) ($request->body['url'] ?? ''));
        $order = (int) ($request->body['sort_order'] ?? 10);
        if ($label !== '' && $url !== '') {
            $this->repo->addMenuItem($slot, $label, $url, $order);
            $this->audit->record((string) $user['email'], 'menu.item_added', $slot, ['label' => $label, 'url' => $url]);
        }
        return Response::redirect('/admin/menus');
    }

    private function handleDeleteMenuItem(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $id = (int) ($request->body['id'] ?? 0);
        if ($id > 0) {
            $this->repo->deleteMenuItem($id);
            $this->audit->record((string) $user['email'], 'menu.item_deleted', (string) $id);
        }
        return Response::redirect('/admin/menus');
    }

    private function adminMedia(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/admin/login');
        }
        return Response::html(AdminViews::media($user, Csrf::token(), $this->media->listAll()));
    }

    private function handleUploadMedia(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $file = $_FILES['media_file'] ?? null;
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_string($file['tmp_name'] ?? null)) {
            $res = $this->media->store(
                (string) ($file['name'] ?? ''),
                $file['tmp_name'],
                (int) ($file['size'] ?? 0),
                (string) $user['email'],
                true
            );
            if ($res['ok']) {
                $this->audit->record((string) $user['email'], 'media.uploaded', (string) ($res['filename'] ?? ''));
            }
        }
        return Response::redirect('/admin/media');
    }

    private function adminReleases(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/admin/login');
        }
        return Response::html(AdminViews::releases($user, Csrf::token(), $this->deploy->listReleases(), $this->deploy->activeRelease()));
    }

    private function handleRollbackRelease(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $releaseId = (string) ($request->body['release_id'] ?? '');
        if ($releaseId !== '') {
            $this->deploy->rollback($releaseId, (string) $user['email']);
        }
        return Response::redirect('/admin/releases');
    }

    private function handleImport(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null || !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::redirect('/admin/login');
        }
        $file = $_FILES['export_zip'] ?? null;
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_string($file['tmp_name'] ?? null)) {
            $res = $this->importer->importFromFile($file['tmp_name'], (string) $user['email'], false);
            if ($res['ok']) {
                $this->audit->record((string) $user['email'], 'site.imported', '', [
                    'items' => $res['itemsImported'],
                    'media' => $res['mediaImported'],
                ]);
            }
        }
        return Response::redirect('/admin');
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
