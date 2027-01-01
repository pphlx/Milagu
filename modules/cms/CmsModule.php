<?php

declare(strict_types=1);

namespace Milagu\Modules\Cms;

use Milagu\Core\Api\AgentController;
use Milagu\Core\App;
use Milagu\Core\Auth\Auth;
use Milagu\Core\Content\Markdown;
use Milagu\Core\Content\StaticCache;
use Milagu\Core\Contract\ThemeInstaller;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Contract\ViewContext;
use Milagu\Core\Db\Migrator;
use Milagu\Core\Events\EventBus;
use Milagu\Core\Export\BundleExporter;
use Milagu\Core\Export\BundleImporter;
use Milagu\Core\Http\Csrf;
use Milagu\Core\Http\DeployReceiver;
use Milagu\Core\Http\Flash;
use Milagu\Core\Http\RateLimiter;
use Milagu\Core\Http\Request;
use Milagu\Core\Http\Response;
use Milagu\Core\Http\Router;
use Milagu\Core\Mail\Audience\AudienceManager;
use Milagu\Core\Mail\MailMessage;
use Milagu\Core\Mail\MailRouter;
use Milagu\Core\Media\MediaManager;
use Milagu\Core\Module\ModuleContext;
use Milagu\Core\Module\ModuleInterface;
use Milagu\Core\Support\AuditLog;
use Milagu\Core\Support\IntegrityChecker;
use Milagu\Core\Support\PhpSecurityGate;

final class CmsModule implements ModuleInterface
{
    private readonly StaticCache $cache;
    private ?EventBus $events = null;
    private ?MailRouter $mail = null;
    private ?AudienceManager $audience = null;
    private string $rootDir = '';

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
        private readonly ?Migrator $migrator = null,
        private readonly string $migrationsDir = '',
        private readonly string $appUrl = '',
        private readonly array $trustedProxies = [],
        private readonly array $activeModules = [],
    ) {
        $this->cache = new StaticCache($cacheDir);
    }

    public static function fromContext(ModuleContext $context): self
    {
        $db = $context->dbFor('cms');
        $repo = new CmsRepository($db, $context->cache);
        $exporter = new BundleExporter($context->milaguVersion, $repo, $context->rootDir . '/site/uploads');
        $importer = new BundleImporter($repo, $context->rootDir . '/site/uploads', $context->themes, $context->media);
        $migrator = $db === $context->dbRegistry->default()
            ? $context->migrator
            : new Migrator($db, $context->rootDir . '/site/storage/backups');

        $instance = new self(
            repo: $repo,
            auth: $context->auth,
            themes: $context->themes,
            themeInstaller: $context->themeInstaller,
            integrity: $context->integrity,
            deploy: $context->deploy,
            exporter: $exporter,
            importer: $importer,
            media: $context->media,
            audit: $context->audit,
            limiter: $context->limiter,
            previewSecret: $context->previewSecret,
            cacheDir: $context->rootDir . '/site/storage/cache',
            migrator: $migrator,
            migrationsDir: $context->codeDir . '/modules/cms/migrations',
            appUrl: $context->appUrl,
            trustedProxies: $context->trustedProxies,
            activeModules: array_values(array_filter(array_map(
                static fn (string $entry): string => is_file($context->codeDir . '/modules/' . $entry . '/module.json') ? $entry : '',
                is_dir($context->codeDir . '/modules') ? (scandir($context->codeDir . '/modules') ?: []) : []
            ), static fn (string $s): bool => $s !== '')),
        );
        $instance->events = $context->events;
        $instance->mail = $context->mail;
        $instance->audience = $context->audience;
        $instance->rootDir = $context->rootDir;
        return $instance;
    }

    public function boot(ModuleContext $context): void
    {
        $router = $context->router;
        $codeDir = $context->codeDir;
        $limiter = $context->limiter;
        $trustedProxies = $context->trustedProxies;

        // Serve PPHLX-compiled admin console JS bundle safely (/assets/js/bundle.js).
        $router->get('/assets/js/{file}', function (Request $r) use ($codeDir): Response {
            $file = (string) ($r->params['file'] ?? '');
            if (preg_match('/^[a-zA-Z0-9._-]+$/', $file) !== 1) {
                return Response::text('Not found', 404);
            }
            $path = $codeDir . '/modules/cms/views/admin/assets/js/' . $file;
            if (!is_file($path)) {
                return Response::text('Not found', 404);
            }
            return new Response((string) file_get_contents($path), 200, [
                'Content-Type' => 'application/javascript; charset=UTF-8',
                'Cache-Control' => 'no-cache',
            ]);
        });

        // Serve PPHLX-compiled admin console static assets safely.
        $router->get('/admin-assets/{file}', function (Request $r) use ($codeDir): Response {
            $file = (string) ($r->params['file'] ?? '');
            if (preg_match('/^[a-zA-Z0-9._-]+$/', $file) !== 1) {
                return Response::text('Not found', 404);
            }
            $path = $codeDir . '/modules/cms/views/admin/assets/' . $file;
            if (!is_file($path)) {
                return Response::text('Not found', 404);
            }
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'css' => 'text/css; charset=UTF-8',
                'js' => 'application/javascript; charset=UTF-8',
                'svg' => 'image/svg+xml',
                default => 'application/octet-stream',
            };
            return new Response((string) file_get_contents($path), 200, [
                'Content-Type' => $mime,
                'Cache-Control' => 'no-cache',
            ]);
        });

        $agent = new AgentController(
            $context->milaguVersion,
            $context->auth,
            $this->repo,
            $context->themes,
            $context->integrity,
            $context->deploy,
            $context->audit,
            $context->previewSecret,
            $context->media,
        );

        $agentGuard = static function (callable $handler) use ($limiter, $trustedProxies): callable {
            return static function (Request $r) use ($handler, $limiter, $trustedProxies): Response {
                if (!$limiter->allow('agent:' . $r->clientIp($trustedProxies), 120, 60)) {
                    return Response::json(['error' => 'Rate limit exceeded.'], 429);
                }
                return $handler($r);
            };
        };

        // Evaluate $context->agentTools() dynamically so tools from modules booted after cms are included.
        $router->get('/.well-known/milagu-mcp.json', function (Request $r) use ($context): Response {
            $descriptorAgent = new AgentController(
                $context->milaguVersion,
                $context->auth,
                $this->repo,
                $context->themes,
                $context->integrity,
                $context->deploy,
                $context->audit,
                $context->previewSecret,
                $context->media,
                $context->agentTools(),
            );
            return $descriptorAgent->mcpDescriptor($r);
        });

        $router->get('/api/v1/agent/site', $agentGuard(fn (Request $r): Response => $agent->inspectSite($r)));
        $router->get('/api/v1/agent/content', $agentGuard(fn (Request $r): Response => $agent->listContent($r)));
        $router->get('/api/v1/agent/content/{slug}', $agentGuard(fn (Request $r): Response => $agent->getContent($r)));
        $router->post('/api/v1/agent/content/draft', $agentGuard(fn (Request $r): Response => $agent->upsertDraft($r)));
        $router->post('/api/v1/agent/tokens', $agentGuard(fn (Request $r): Response => $agent->setTokens($r)));
        $router->post('/api/v1/agent/preview', $agentGuard(fn (Request $r): Response => $agent->previewUrl($r)));
        $router->post('/api/v1/agent/publish', $agentGuard(fn (Request $r): Response => $agent->publish($r)));
        $router->post('/api/v1/agent/rollback', $agentGuard(fn (Request $r): Response => $agent->rollback($r)));
        $router->get('/api/v1/agent/menus', $agentGuard(fn (Request $r): Response => $agent->listMenus($r)));
        $router->post('/api/v1/agent/menus/add', $agentGuard(fn (Request $r): Response => $agent->addMenuItem($r)));
        $router->post('/api/v1/agent/menus/update', $agentGuard(fn (Request $r): Response => $agent->updateMenuItem($r)));
        $router->post('/api/v1/agent/menus/delete', $agentGuard(fn (Request $r): Response => $agent->deleteMenuItem($r)));
        $router->post('/api/v1/agent/menus/reorder', $agentGuard(fn (Request $r): Response => $agent->reorderMenus($r)));
        $router->post('/api/v1/agent/content/seo', $agentGuard(fn (Request $r): Response => $agent->updateSeo($r)));
        $router->post('/api/v1/agent/content/unpublish', $agentGuard(fn (Request $r): Response => $agent->unpublish($r)));
        $router->post('/api/v1/agent/content/delete', $agentGuard(fn (Request $r): Response => $agent->deleteContent($r)));
        $router->get('/api/v1/agent/media', $agentGuard(fn (Request $r): Response => $agent->listMedia($r)));
        $router->post('/api/v1/agent/media/upload', $agentGuard(fn (Request $r): Response => $agent->uploadMedia($r)));
        $router->post('/api/v1/agent/media/delete', $agentGuard(fn (Request $r): Response => $agent->deleteMedia($r)));
        $router->get('/api/v1/agent/settings', $agentGuard(fn (Request $r): Response => $agent->getSettings($r)));
        $router->post('/api/v1/agent/settings', $agentGuard(fn (Request $r): Response => $agent->updateSettings($r)));

        $this->register($router);
    }

    public function register(Router $router): void
    {
        // Public routes
        $router->get('/', fn (Request $r): Response => $this->renderPublic('home', 'home'));
        $router->get('/blog', fn (Request $r): Response => $this->renderArchive());
        $router->get('/blog/{slug}', fn (Request $r): Response => $this->renderPublic((string) ($r->params['slug'] ?? ''), 'post'));
        $router->get('/search', fn (Request $r): Response => $this->renderSearch($r));
        $router->get('/sitemap.xml', fn (Request $r): Response => $this->renderSitemap($r));
        $router->get('/robots.txt', fn (Request $r): Response => $this->renderRobots($r));
        $router->get('/_preview', fn (Request $r): Response => $this->renderPreview($r));
        $router->post('/newsletter/subscribe', fn (Request $r): Response => $this->handleNewsletterSubscribe($r));

        // Lightweight Admin routes (no drag-and-drop builder)
        $router->get('/admin/login', fn (Request $r): Response => Response::html(AdminViews::login(Csrf::token())));
        $router->post('/admin/login', fn (Request $r): Response => $this->handleLogin($r));
        $router->post('/admin/logout', fn (Request $r): Response => $this->handleLogout($r));

        $router->get('/admin', fn (Request $r): Response => $this->adminDashboard());
        $router->get('/admin/themes', fn (Request $r): Response => $this->adminThemes());
        $router->post('/admin/themes/activate', fn (Request $r): Response => $this->handleActivateTheme($r));
        $router->post('/admin/themes/tokens', fn (Request $r): Response => $this->handleSaveTokens($r));
        $router->post('/admin/themes/upload', fn (Request $r): Response => $this->handleUploadTheme($r));
        $router->get('/admin/content', fn (Request $r): Response => $this->adminContent($r));
        $router->get('/admin/content/edit', fn (Request $r): Response => $this->adminEditContent($r));
        $router->post('/admin/content/save', fn (Request $r): Response => $this->handleSaveContent($r));
        $router->post('/admin/content/publish', fn (Request $r): Response => $this->handlePublishContent($r));
        $router->post('/admin/content/unpublish', fn (Request $r): Response => $this->handleUnpublishContent($r));
        $router->post('/admin/content/delete', fn (Request $r): Response => $this->handleDeleteContent($r));
        $router->post('/admin/content/rollback', fn (Request $r): Response => $this->handleRollbackContent($r));
        $router->post('/admin/content/preview-md', fn (Request $r): Response => $this->handlePreviewMarkdown($r));
        $router->get('/admin/menus', fn (Request $r): Response => $this->adminMenus());
        $router->post('/admin/menus/add', fn (Request $r): Response => $this->handleAddMenuItem($r));
        $router->post('/admin/menus/update', fn (Request $r): Response => $this->handleUpdateMenuItem($r));
        $router->post('/admin/menus/reorder', fn (Request $r): Response => $this->handleReorderMenus($r));
        $router->post('/admin/menus/delete', fn (Request $r): Response => $this->handleDeleteMenuItem($r));
        $router->get('/admin/media', fn (Request $r): Response => $this->adminMedia());
        $router->post('/admin/media/upload', fn (Request $r): Response => $this->handleUploadMedia($r));
        $router->post('/admin/media/delete', fn (Request $r): Response => $this->handleDeleteMedia($r));
        $router->get('/admin/releases', fn (Request $r): Response => $this->adminReleases());
        $router->post('/admin/releases/rollback', fn (Request $r): Response => $this->handleRollbackRelease($r));
        $router->post('/admin/releases/migrate', fn (Request $r): Response => $this->handleRunMigrations($r));
        $router->get('/admin/agents', fn (Request $r): Response => $this->adminAgents());
        $router->post('/admin/agents/issue', fn (Request $r): Response => $this->handleIssueAgent($r));
        $router->post('/admin/agents/revoke', fn (Request $r): Response => $this->handleRevokeAgent($r));
        $router->get('/admin/users', fn (Request $r): Response => $this->adminUsers());
        $router->post('/admin/users/create', fn (Request $r): Response => $this->handleCreateUser($r));
        $router->post('/admin/users/delete', fn (Request $r): Response => $this->handleDeleteUser($r));
        $router->get('/admin/settings', fn (Request $r): Response => $this->adminSettings());
        $router->post('/admin/settings/save', fn (Request $r): Response => $this->handleSaveSettings($r));
        $router->post('/admin/settings/password', fn (Request $r): Response => $this->handleChangePassword($r));
        $router->post('/admin/settings/mail-test', fn (Request $r): Response => $this->handleMailTest($r));
        $router->get('/admin/settings/newsletter-export', fn (Request $r): Response => $this->handleNewsletterExport($r));
        $router->post('/admin/export', fn (Request $r): Response => $this->handleExport($r));
        $router->post('/admin/import', fn (Request $r): Response => $this->handleImport($r));

        // Low-priority catch-all CMS page slug so other modules' routes (/shop, /courses, /billing, /watch) always win.
        $router->addFallback('GET', '/{slug}', fn (Request $r): Response => $this->renderPublic((string) ($r->params['slug'] ?? ''), 'page'));
    }

    private function renderPublic(string $slug, string $layout): Response
    {
        $themeSlug = $this->repo->activeTheme();
        $cacheKey = "{$themeSlug}:{$layout}:{$slug}";
        $sessionCsrf = htmlspecialchars(Csrf::token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $cached = $this->cache->get($cacheKey);
        if ($cached !== null) {
            return Response::html(str_replace('__MILAGU_CSRF__', $sessionCsrf, $cached), 200, ['X-Milagu-Cache' => 'HIT']);
        }

        $item = $this->repo->findBySlug($slug, false);
        if ($item === null) {
            $ctx = $this->buildContext($themeSlug, ['title' => 'Not Found', 'html' => '<p>Page not found.</p>'], []);
            return Response::html($this->themes->render($themeSlug, 'error', $ctx), 404);
        }

        $item['html'] = Markdown::render((string) ($item['body_md'] ?? ''));
        if ($layout === 'post') {
            $item = $this->enrichPostData($item);
        }
        $ctx = $this->buildContext($themeSlug, $item, []);
        $blocksHtml = $this->themes->renderBlocks($themeSlug, $item['blocks'] ?? [], $ctx);
        $html = $this->themes->render($themeSlug, $layout, $ctx, $blocksHtml);

        $this->cache->put($cacheKey, str_replace($sessionCsrf, '__MILAGU_CSRF__', $html));
        return Response::html($html, 200, ['X-Milagu-Cache' => 'MISS']);
    }

    /**
     * Attaches O(log n) prev/next links, relevant posts, and read time for blog post layouts.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function enrichPostData(array $item): array
    {
        $slug = (string) ($item['slug'] ?? '');
        $title = (string) ($item['title'] ?? '');
        $publishedAt = (string) ($item['published_at'] ?? $item['updated_at'] ?? '');
        $id = (int) ($item['id'] ?? 0);

        $adj = $this->repo->findAdjacentPosts($slug, $publishedAt, $id);
        $item['prev'] = $adj['prev'];
        $item['next'] = $adj['next'];
        $item['related'] = $this->repo->findRelatedPosts($slug, $title, 3);
        $words = str_word_count(strip_tags((string) ($item['html'] ?? '')));
        $item['read_minutes'] = max(1, (int) ceil($words / 220));
        $item['author_name'] = $this->resolvePublicAuthorName((int) ($item['id'] ?? 0));
        return $item;
    }

    /**
     * Resolves a public display name for the post author without ever exposing email addresses.
     */
    private function resolvePublicAuthorName(int $contentId): string
    {
        $siteName = $this->repo->getSetting('site_name', 'Milagu');
        $fallback = $siteName . ' Team';
        if ($contentId <= 0) {
            return $fallback;
        }
        $revs = $this->repo->listRevisions($contentId);
        $rawAuthor = trim((string) ($revs[0]['author'] ?? ''));
        if ($rawAuthor === '' || str_starts_with($rawAuthor, 'agent:')) {
            return $fallback;
        }
        if (str_contains($rawAuthor, '@')) {
            foreach ($this->auth->listUsers() as $u) {
                if (strcasecmp((string) ($u['email'] ?? ''), $rawAuthor) === 0) {
                    $name = trim((string) ($u['name'] ?? ''));
                    if ($name !== '' && !str_contains($name, '@')) {
                        return $name;
                    }
                }
            }
            return $fallback;
        }
        return $rawAuthor;
    }

    /**
     * Handles newsletter signups safely (CSRF + honeypot + rate limit, stored outside public_html/).
     */
    private function handleNewsletterSubscribe(Request $request): Response
    {
        if (!$this->limiter->allow('newsletter:' . $request->clientIp($this->trustedProxies), 10, 300)) {
            return $this->renderSimpleNotice('Too many requests', 'Please wait a few minutes and try again.', 429);
        }
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return $this->renderSimpleNotice('Invalid session', 'Please go back, reload the page, and try again.', 403);
        }
        // Silent honeypot drop for spam bots.
        if (trim((string) ($request->body['website'] ?? '')) !== '') {
            return $this->renderSimpleNotice('Subscribed', 'Thanks for subscribing to updates.', 200);
        }
        $email = strtolower(trim((string) ($request->body['email'] ?? '')));
        if ($email === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->renderSimpleNotice('Invalid email', 'Please enter a valid email address and try again.', 422);
        }

        $source = substr(trim((string) ($request->body['source'] ?? 'blog')), 0, 120);
        if ($this->audience !== null) {
            if (!$this->audience->isEnabled()) {
                return $this->renderSimpleNotice('Newsletter disabled', 'Newsletter signups are currently paused.', 404);
            }
            $res = $this->audience->subscribe($email, $source);
            if (!$res['ok']) {
                return $this->renderSimpleNotice('Subscription unavailable', 'Unable to save your subscription right now. Please try again later.', 500);
            }
        } else {
            $root = $this->rootDir !== '' ? $this->rootDir : (defined('MILAGU_ROOT') ? (string) MILAGU_ROOT : dirname(__DIR__, 2));
            $storeFile = rtrim($root, '\\/') . '/site/storage/newsletter.jsonl';
            $dir = dirname($storeFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            $line = json_encode(['email' => $email, 'source' => $source, 'created_at' => gmdate('c')], JSON_UNESCAPED_SLASHES);
            if ($line !== false) {
                @file_put_contents($storeFile, $line . "\n", FILE_APPEND | LOCK_EX);
                @chmod($storeFile, 0600);
            }
        }
        $this->audit->record('public', 'newsletter.subscribed', hash('sha256', $email));
        return $this->renderSimpleNotice('You are subscribed', 'Thanks for joining! We will only send useful product updates and engineering posts.', 200);
    }

    private function renderSimpleNotice(string $title, string $message, int $status): Response
    {
        $themeSlug = $this->repo->activeTheme();
        $html = '<p>' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
            . '<p><a href="/blog">&larr; Back to Engineering Blog</a></p>';
        $ctx = $this->buildContext($themeSlug, ['title' => $title, 'html' => $html, 'blocks' => []], []);
        return Response::html($this->themes->render($themeSlug, 'page', $ctx), $status, [
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function renderSearch(Request $request): Response
    {
        if (!$this->limiter->allow('search:' . $request->clientIp($this->trustedProxies), 60, 60)) {
            return Response::text('Too many search requests.', 429);
        }
        $themeSlug = $this->repo->activeTheme();
        $q = trim((string) ($request->query['q'] ?? ''));
        $results = $q !== '' ? $this->repo->searchEngine()->search($q, 30) : [];
        $title = $q !== '' ? "Search: {$q}" : 'Search';
        $ctx = $this->buildContext($themeSlug, [
            'title' => $title,
            'slug' => 'search',
            'meta_description' => 'Search published pages and posts.',
        ], $results);
        return Response::html($this->themes->render($themeSlug, 'archive', $ctx), 200, [
            'X-Robots-Tag' => 'noindex, follow',
        ]);
    }

    private function canonicalBaseUrl(Request $request): string
    {
        $configured = rtrim(trim($this->appUrl), '/');
        if ($configured !== '' && filter_var($configured, FILTER_VALIDATE_URL) !== false) {
            $scheme = strtolower((string) parse_url($configured, PHP_URL_SCHEME));
            if ($scheme === 'https' || $scheme === 'http') {
                return $configured;
            }
        }
        $scheme = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443')) ? 'https' : 'http';
        $host = trim($request->header('host', 'localhost'));
        if (preg_match('/^[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$/', $host) !== 1) {
            $host = 'localhost';
        }
        return $scheme . '://' . $host;
    }

    private function renderSitemap(Request $request): Response
    {
        $base = $this->canonicalBaseUrl($request);
        $ver = $this->cache->sitemapVersion();
        $cacheKey = $this->appUrl !== '' ? 'seo:sitemap.xml' : 'seo:sitemap:' . $ver . ':' . hash('sha256', $base);
        $cached = $this->cache->get($cacheKey);
        if ($cached !== null) {
            return new Response($cached, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'X-Milagu-Cache' => 'HIT']);
        }

        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        $cursor = null;
        $emitted = 0;
        do {
            $chunk = $this->repo->listSummariesCursor(null, 'published', null, 500, $cursor, false);
            foreach ($chunk['items'] as $row) {
                $slug = (string) $row['slug'];
                $loc = $slug === 'home'
                    ? $base . '/'
                    : ((string) $row['collection'] === 'post' ? $base . '/blog/' . rawurlencode($slug) : $base . '/' . rawurlencode($slug));
                $lastmod = gmdate('Y-m-d', strtotime((string) ($row['updated_at'] ?? 'now')) ?: time());
                $xml .= '  <url><loc>' . htmlspecialchars($loc, ENT_XML1, 'UTF-8') . '</loc><lastmod>' . $lastmod . "</lastmod></url>\n";
                $emitted++;
            }
            $cursor = $chunk['nextCursor'];
        } while ($chunk['hasMore'] && $emitted < 50000);
        $xml .= "</urlset>\n";

        $this->cache->put($cacheKey, $xml);
        return new Response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'X-Milagu-Cache' => 'MISS',
        ]);
    }

    private function renderRobots(Request $request): Response
    {
        $base = $this->canonicalBaseUrl($request);

        $txt = "User-agent: *\n"
            . "Disallow: /admin\n"
            . "Disallow: /install\n"
            . "Disallow: /_milagu/\n"
            . "Disallow: /_preview\n"
            . "Disallow: /api/\n"
            . "Sitemap: {$base}/sitemap.xml\n";

        return new Response($txt, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function handlePreviewMarkdown(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::json(['error' => 'Unauthorized'], 401);
        }
        $csrf = (string) ($request->body['_csrf'] ?? $request->header('x-csrf-token'));
        if (!Csrf::verify($csrf)) {
            return Response::json(['error' => 'Invalid CSRF token'], 403);
        }
        $md = (string) ($request->body['body_md'] ?? '');
        return Response::json(['html' => Markdown::render($md)]);
    }

    private function renderArchive(): Response
    {
        $themeSlug = $this->repo->activeTheme();
        $cacheKey = "{$themeSlug}:archive:blog";
        $cached = $this->cache->get($cacheKey);
        if ($cached !== null) {
            return Response::html($cached, 200, ['X-Milagu-Cache' => 'HIT']);
        }
        $res = $this->repo->listSummaries('post', 'published', null, 50, 0);
        $ctx = $this->buildContext($themeSlug, ['title' => 'Blog', 'slug' => 'blog'], $res['items']);
        $html = $this->themes->render($themeSlug, 'archive', $ctx);
        $this->cache->put($cacheKey, $html);
        return Response::html($html, 200, ['X-Milagu-Cache' => 'MISS']);
    }

    private function renderPreview(Request $request): Response
    {
        if (!$this->limiter->allow('preview:' . $request->clientIp($this->trustedProxies), 60, 60)) {
            return Response::text('Too many preview requests.', 429);
        }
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
        if ($layout === 'post') {
            $item = $this->enrichPostData($item);
        }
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
            $name = basename((string) $file);
            $disk = $this->themes->themeDir($themeSlug) . '/assets/' . $name;
            $ver = is_file($disk) ? substr((string) hash_file('sha256', $disk), 0, 10) : App::VERSION;
            $css[] = '/theme-assets/' . $themeSlug . '/' . $name . '?v=' . $ver;
        }
        $js = [];
        foreach ((array) ($rawAssets['js'] ?? []) as $file) {
            $name = basename((string) $file);
            $disk = $this->themes->themeDir($themeSlug) . '/assets/' . $name;
            $ver = is_file($disk) ? substr((string) hash_file('sha256', $disk), 0, 10) : App::VERSION;
            $js[] = '/theme-assets/' . $themeSlug . '/' . $name . '?v=' . $ver;
        }

        $canonicalUrl = '';
        if (is_array($page) && !empty($page['slug'])) {
            $base = rtrim(trim($this->appUrl), '/');
            if ($base !== '' && filter_var($base, FILTER_VALIDATE_URL) !== false) {
                $pSlug = (string) $page['slug'];
                if ($pSlug === 'home') {
                    $canonicalUrl = $base . '/';
                } elseif (($page['collection'] ?? '') === 'post') {
                    $canonicalUrl = $base . '/blog/' . rawurlencode($pSlug);
                } elseif ($pSlug === 'search') {
                    $canonicalUrl = $base . '/search';
                } else {
                    $canonicalUrl = $base . '/' . rawurlencode($pSlug);
                }
            }
        }
        if (is_array($page) && $canonicalUrl !== '' && empty($page['canonical_url'])) {
            $page['canonical_url'] = $canonicalUrl;
        }

        return new ViewContext(
            site: [
                'name' => $this->repo->getSetting('site_name', 'Milagu Site'),
                'tagline' => $this->repo->getSetting('site_tagline', ''),
                'url' => rtrim(trim($this->appUrl), '/'),
                'version' => App::VERSION,
                'newsletter_enabled' => $this->audience === null || $this->audience->isEnabled(),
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
        $email = strtolower(trim((string) ($request->body['email'] ?? '')));
        if (!$this->limiter->allow('login:' . $request->clientIp($this->trustedProxies), 10, 300)) {
            return Response::html(AdminViews::login(Csrf::token(), 'Too many attempts. Try again shortly.'), 429);
        }
        if ($email !== '' && !$this->limiter->allow('login_acct:' . hash('sha256', $email), 8, 900)) {
            return Response::html(AdminViews::login(Csrf::token(), 'Too many attempts for this account. Try again in 15 minutes.'), 429);
        }
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::html(AdminViews::login(Csrf::token(), 'Invalid CSRF token.'), 403);
        }
        $user = $this->auth->attemptLogin(
            $email,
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
        $pubCount = $this->repo->listSummaries(null, 'published', null, 1, 0)['total'];
        $draftCount = $this->repo->listSummaries(null, 'draft', null, 1, 0)['total'];
        $recentContent = $this->repo->listSummariesCursor(null, null, null, 5, null, false)['items'];
        $mediaCount = count($this->media->listAll());
        $userCount = count($this->auth->listUsers());

        $activeSlug = $this->repo->activeTheme();
        $activeThemeName = ucfirst($activeSlug);
        try {
            $m = $this->themes->loadManifest($activeSlug);
            if (!empty($m['name']) && is_string($m['name'])) {
                $activeThemeName = $m['name'];
            }
        } catch (\Throwable) {
            // Fall back to slug label if manifest is missing.
        }

        return Response::html(AdminViews::dashboard(
            user: $user,
            csrf: Csrf::token(),
            phpCheck: PhpSecurityGate::evaluate(),
            integrity: $this->integrity->verify(),
            activeTheme: $activeThemeName,
            releases: $this->deploy->listReleases(),
            activeRelease: $this->deploy->activeRelease(),
            recentAudit: $this->audit->recent(10),
            stats: [
                'published' => $pubCount,
                'drafts' => $draftCount,
                'media' => $mediaCount,
                'users' => $userCount,
            ],
            recentContent: $recentContent,
        ));
    }

    private function adminThemes(): Response
    {
        $user = $this->requireRole(['admin']);
        if ($user instanceof Response) {
            return $user;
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
        $user = $this->requireRole(['admin'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $activeTheme = $this->repo->activeTheme();
        $manifest = $this->themes->loadManifest($activeTheme);
        $tokenDefs = is_array($manifest['tokens'] ?? null) ? $manifest['tokens'] : [];
        $updates = [];
        $invalid = [];
        foreach ($tokenDefs as $key => $def) {
            if (!array_key_exists('token_' . $key, $request->body)) {
                continue;
            }
            $val = trim((string) $request->body['token_' . $key]);
            if (!ThemeLoader::isSafeTokenValue($val, is_array($def) ? $def : [])) {
                $invalid[] = (string) $key;
                continue;
            }
            $updates[(string) $key] = $val;
        }
        if ($invalid !== []) {
            Flash::set('error', 'Rejected unsafe CSS value(s) for: ' . implode(', ', $invalid));
            return Response::redirect('/admin/themes');
        }
        if ($updates !== []) {
            $this->repo->saveTokenOverrides($updates);
            $this->audit->record((string) $user['email'], 'theme.tokens_updated', $activeTheme, ['keys' => array_keys($updates)]);
            Flash::set('success', 'Brand tokens updated for ' . $activeTheme . '.');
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
        $user = $this->requireRole(['admin', 'editor'], $request, true);
        if ($user instanceof Response) {
            return $user;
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
        $user = $this->requireRole(['admin']);
        if ($user instanceof Response) {
            return $user;
        }
        return Response::html(AdminViews::agents(
            user: $user,
            csrf: Csrf::token(),
            keys: $this->auth->listAgentKeys(),
            allScopes: $this->auth->allAgentScopes(),
            newToken: $newToken,
        ));
    }

    private function handleIssueAgent(Request $request): Response
    {
        $user = $this->requireRole(['admin'], $request, true);
        if ($user instanceof Response) {
            return $user;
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
        $user = $this->requireRole(['admin'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $id = (int) ($request->body['id'] ?? 0);
        if ($id > 0) {
            $this->auth->revokeAgentKey($id, (string) $user['email']);
        }
        return Response::redirect('/admin/agents');
    }

    private function handleActivateTheme(Request $request): Response
    {
        $user = $this->requireRole(['admin'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $slug = (string) ($request->body['slug'] ?? '');
        $check = $this->themes->checkCompatibility($slug, $this->activeModules);
        if (!$check['ok']) {
            Flash::set('error', 'Unable to activate theme: ' . implode(' ', $check['errors']));
            return Response::redirect('/admin/themes');
        }
        $previous = $this->repo->activeTheme();
        $this->repo->setActiveTheme($slug);
        $this->audit->record((string) $user['email'], 'theme.activated', $slug);
        $this->events?->emit('cms.theme.switched', ['from' => $previous, 'to' => $slug, 'actor' => (string) $user['email']]);
        $msg = "Switched active theme to '{$slug}'. Cache cleared (zero DB migrations).";
        if ($check['warnings'] !== []) {
            $msg .= ' Note: ' . implode(' ', $check['warnings']);
        }
        Flash::set('success', $msg);
        return Response::redirect('/admin/themes');
    }

    private function adminContent(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/admin/login');
        }
        $collection = trim((string) ($request->query['collection'] ?? ''));
        $status = trim((string) ($request->query['status'] ?? ''));
        $q = trim((string) ($request->query['q'] ?? ''));

        $cursor = trim((string) ($request->query['cursor'] ?? ''));
        $res = $this->repo->listSummariesCursor(
            $collection !== '' ? $collection : null,
            $status !== '' ? $status : null,
            $q !== '' ? $q : null,
            50,
            $cursor !== '' ? $cursor : null
        );

        return Response::html(AdminViews::content(
            user: $user,
            csrf: Csrf::token(),
            items: $res['items'],
            filters: ['collection' => $collection, 'status' => $status, 'q' => $q],
            nextCursor: $res['nextCursor'],
        ));
    }

    private function handleSaveContent(Request $request): Response
    {
        $user = $this->requireRole(['admin', 'editor', 'author'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $slug = trim((string) ($request->body['slug'] ?? ''));
        $title = trim((string) ($request->body['title'] ?? ''));
        $collection = trim((string) ($request->body['collection'] ?? 'page'));
        $bodyMd = (string) ($request->body['body_md'] ?? '');
        $excerpt = (string) ($request->body['excerpt'] ?? '');
        $metaDesc = (string) ($request->body['meta_description'] ?? '');
        $publishNow = ($request->body['publish_now'] ?? '') === '1';

        if ($publishNow && !in_array(strtolower((string) ($user['role'] ?? '')), ['admin', 'editor'], true)) {
            $this->audit->record((string) ($user['email'] ?? 'unknown'), 'auth.rbac_denied', $request->path, [
                'role' => strtolower((string) ($user['role'] ?? '')),
                'action' => 'publish_now',
                'slug' => $slug,
            ]);
            return Response::text('Forbidden: authors cannot publish content directly.', 403);
        }

        if (preg_match('/^[a-z0-9][a-z0-9-\/]{0,120}$/', $slug) !== 1 || $title === '') {
            Flash::set('error', 'Title and valid lowercase slug (letters, numbers, hyphens) are required.');
            return Response::redirect('/admin/content');
        }
        if (!in_array($collection, ['page', 'post'], true)) {
            Flash::set('error', "Collection must be 'page' or 'post'.");
            return Response::redirect('/admin/content');
        }

        $res = $this->repo->saveDraft($collection, $slug, $title, $bodyMd, [], (string) $user['email'], $publishNow ? 'Saved & published' : 'Admin edit');
        if (array_key_exists('excerpt', $request->body) || array_key_exists('meta_description', $request->body)) {
            $this->repo->updateSeo($slug, $excerpt, $metaDesc);
        }
        if ($publishNow) {
            $this->repo->publish($slug, $res['revisionId'], (string) $user['email']);
            $this->audit->record((string) $user['email'], 'content.published', $slug, ['revisionId' => $res['revisionId']]);
            Flash::set('success', "Saved and published '{$title}'.");
        } else {
            $this->audit->record((string) $user['email'], 'content.draft_saved', $slug, ['revisionId' => $res['revisionId']]);
            Flash::set('success', "Draft revision #{$res['revisionId']} saved for '{$title}'.");
        }
        return Response::redirect(($request->body['return_to'] ?? '') === 'edit' ? '/admin/content/edit?slug=' . urlencode($slug) : '/admin/content');
    }

    private function handlePublishContent(Request $request): Response
    {
        $user = $this->requireRole(['admin', 'editor'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $slug = (string) ($request->body['slug'] ?? '');
        if ($slug !== '' && $this->repo->publish($slug, null, (string) $user['email'])) {
            $this->audit->record((string) $user['email'], 'content.published', $slug);
            $this->events?->emit('cms.content.published', ['slug' => $slug, 'actor' => (string) $user['email']]);
            Flash::set('success', "Published '{$slug}'. Static cache refreshed.");
        } else {
            Flash::set('error', 'Unable to publish content item.');
        }
        return Response::redirect('/admin/content');
    }

    private function handleUnpublishContent(Request $request): Response
    {
        $user = $this->requireRole(['admin', 'editor'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $slug = (string) ($request->body['slug'] ?? '');
        if ($slug !== '' && $this->repo->unpublish($slug)) {
            $this->audit->record((string) $user['email'], 'content.unpublished', $slug);
            Flash::set('info', "Moved '{$slug}' back to draft.");
        }
        return Response::redirect('/admin/content');
    }

    private function handleDeleteContent(Request $request): Response
    {
        $user = $this->requireRole(['admin', 'editor'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $slug = (string) ($request->body['slug'] ?? '');
        if ($slug === 'home') {
            Flash::set('error', "The 'home' page cannot be deleted.");
            return Response::redirect('/admin/content');
        }
        if ($slug !== '' && $this->repo->deleteItem($slug)) {
            $this->audit->record((string) $user['email'], 'content.deleted', $slug);
            Flash::set('success', "Deleted '{$slug}' and its revisions.");
        }
        return Response::redirect('/admin/content');
    }

    private function handleUploadTheme(Request $request): Response
    {
        $user = $this->requireRole(['admin'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $file = $_FILES['theme_zip'] ?? null;
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_string($file['tmp_name'] ?? null)) {
            $allowUpdate = ($request->body['allow_update'] ?? '') === '1';
            $res = $this->themeInstaller->installFromZip($file['tmp_name'], $allowUpdate);
            if ($res['ok']) {
                $slug = (string) ($res['slug'] ?? '');
                $action = !empty($res['updated']) ? 'theme.updated' : 'theme.installed';
                $verb = !empty($res['updated']) ? 'updated in-place' : 'validated and installed';
                $this->audit->record((string) $user['email'], $action, $slug);
                Flash::set('success', "Theme '{$slug}' {$verb}.");
            } else {
                Flash::set('error', 'Theme install rejected: ' . implode(' ', $res['errors']));
            }
        } else {
            Flash::set('error', 'Please select a valid .zip theme pack.');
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
        $user = $this->requireRole(['admin', 'editor'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $slot = trim((string) ($request->body['slot'] ?? 'header'));
        $label = trim((string) ($request->body['label'] ?? ''));
        $url = trim((string) ($request->body['url'] ?? ''));
        $order = (int) ($request->body['sort_order'] ?? 10);
        if (preg_match('/^[a-z0-9][a-z0-9_-]{0,30}$/', $slot) !== 1) {
            Flash::set('error', 'Menu slot must be lowercase letters, numbers, hyphens, or underscores.');
            return Response::redirect('/admin/menus');
        }
        if ($label !== '' && $url !== '') {
            if (!ViewContext::isSafeUrl($url)) {
                Flash::set('error', 'Menu URL must start with /, #, https://, http://, or mailto:.');
                return Response::redirect('/admin/menus');
            }
            $this->repo->addMenuItem($slot, $label, $url, $order);
            $this->audit->record((string) $user['email'], 'menu.item_added', $slot, ['label' => $label, 'url' => $url]);
            Flash::set('success', "Added '{$label}' to {$slot} menu.");
        } else {
            Flash::set('error', 'Menu label and URL are required.');
        }
        return Response::redirect('/admin/menus');
    }

    private function handleUpdateMenuItem(Request $request): Response
    {
        $user = $this->requireRole(['admin', 'editor'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $id = (int) ($request->body['id'] ?? 0);
        $slot = trim((string) ($request->body['slot'] ?? 'header'));
        $label = trim((string) ($request->body['label'] ?? ''));
        $url = trim((string) ($request->body['url'] ?? ''));
        $order = (int) ($request->body['sort_order'] ?? 10);
        if ($id <= 0 || $label === '' || $url === '') {
            Flash::set('error', 'Valid menu ID, label, and URL are required.');
            return Response::redirect('/admin/menus');
        }
        if (preg_match('/^[a-z0-9][a-z0-9_-]{0,30}$/', $slot) !== 1) {
            Flash::set('error', 'Menu slot must be lowercase letters, numbers, hyphens, or underscores.');
            return Response::redirect('/admin/menus');
        }
        if (!ViewContext::isSafeUrl($url)) {
            Flash::set('error', 'Menu URL must start with /, #, https://, http://, or mailto:.');
            return Response::redirect('/admin/menus');
        }
        if ($this->repo->updateMenuItem($id, $slot, $label, $url, $order)) {
            $this->audit->record((string) $user['email'], 'menu.item_updated', (string) $id, ['slot' => $slot, 'label' => $label, 'url' => $url, 'order' => $order]);
            Flash::set('success', "Updated menu link '{$label}'.");
        } else {
            Flash::set('error', 'Menu item not found.');
        }
        return Response::redirect('/admin/menus');
    }

    private function handleReorderMenus(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::json(['error' => 'Unauthorized'], 401);
        }
        $csrf = (string) ($request->body['_csrf'] ?? $request->header('x-csrf-token'));
        if (!Csrf::verify($csrf)) {
            return Response::json(['error' => 'Invalid CSRF token'], 403);
        }
        $role = strtolower((string) ($user['role'] ?? ''));
        if (!in_array($role, ['admin', 'editor'], true)) {
            $this->audit->record((string) ($user['email'] ?? 'unknown'), 'auth.rbac_denied', $request->path, ['role' => $role]);
            return Response::json(['error' => 'Forbidden'], 403);
        }
        $rawIds = $request->body['ids'] ?? [];
        if (!is_array($rawIds) || $rawIds === []) {
            return Response::json(['error' => 'ids array is required.'], 422);
        }
        $ids = array_values(array_filter(array_map('intval', $rawIds), static fn (int $i): bool => $i > 0));
        $this->repo->reorderMenuItems($ids);
        $this->audit->record((string) $user['email'], 'menu.reordered', '', ['ids' => $ids]);
        return Response::json(['ok' => true, 'ids' => $ids]);
    }

    private function handleDeleteMenuItem(Request $request): Response
    {
        $user = $this->requireRole(['admin', 'editor'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $id = (int) ($request->body['id'] ?? 0);
        if ($id > 0) {
            $this->repo->deleteMenuItem($id);
            $this->audit->record((string) $user['email'], 'menu.item_deleted', (string) $id);
            Flash::set('success', 'Menu link removed.');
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
        $user = $this->requireRole(['admin', 'editor', 'author'], $request, true);
        if ($user instanceof Response) {
            return $user;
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
                Flash::set('success', 'Uploaded ' . (string) ($file['name'] ?? 'file') . ' safely.');
            } else {
                Flash::set('error', 'Upload blocked: ' . (string) ($res['error'] ?? 'Unknown error'));
            }
        } else {
            Flash::set('error', 'Please choose a file to upload.');
        }
        return Response::redirect('/admin/media');
    }

    private function handleDeleteMedia(Request $request): Response
    {
        $user = $this->requireRole(['admin', 'editor'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $id = (int) ($request->body['id'] ?? 0);
        if ($id > 0 && $this->media->delete($id)) {
            $this->audit->record((string) $user['email'], 'media.deleted', (string) $id);
            Flash::set('success', 'Media asset deleted.');
        } else {
            Flash::set('error', 'Media asset not found.');
        }
        return Response::redirect('/admin/media');
    }

    private function adminReleases(): Response
    {
        $user = $this->requireRole(['admin']);
        if ($user instanceof Response) {
            return $user;
        }
        $pending = [];
        if ($this->migrator !== null) {
            foreach ($this->discoverModuleMigrations() as $slug => $dir) {
                try {
                    foreach ($this->migrator->pendingFor($slug, $dir) as $mName) {
                        $pending[] = "{$slug}:{$mName}";
                    }
                } catch (\Throwable) {
                    // Skip unreadable module migration track safely.
                }
            }
        }
        $details = $this->deploy->listReleaseDetails();
        return Response::html(AdminViews::releases($user, Csrf::token(), array_column($details, 'id'), $this->deploy->activeRelease(), $pending, $details));
    }

    private function handleRunMigrations(Request $request): Response
    {
        $user = $this->requireRole(['admin'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        if ($this->migrator === null) {
            Flash::set('error', 'Migration runner is not configured.');
            return Response::redirect('/admin/releases');
        }
        try {
            $ran = [];
            foreach ($this->discoverModuleMigrations() as $slug => $dir) {
                foreach ($this->migrator->migrateFor($slug, $dir) as $mName) {
                    $ran[] = "{$slug}:{$mName}";
                }
            }
            $this->audit->record((string) $user['email'], 'db.migrated', '', ['applied' => $ran]);
            Flash::set('success', $ran === [] ? 'All module databases are already up to date.' : 'Applied ' . count($ran) . ' migration(s): ' . implode(', ', $ran));
        } catch (\Throwable $e) {
            Flash::set('error', 'Migration failed: ' . $e->getMessage());
        }
        return Response::redirect('/admin/releases');
    }

    /** @return array<string, string> Map of module slug => migrations directory. */
    private function discoverModuleMigrations(): array
    {
        $out = [];
        $modulesRoot = $this->migrationsDir !== '' ? dirname($this->migrationsDir, 2) : '';
        if ($modulesRoot !== '' && is_dir($modulesRoot)) {
            $entries = scandir($modulesRoot) ?: [];
            sort($entries);
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                    continue;
                }
                $manifestPath = $modulesRoot . '/' . $entry . '/module.json';
                if (!is_file($manifestPath)) {
                    continue;
                }
                $manifest = json_decode((string) file_get_contents($manifestPath), true);
                if (!is_array($manifest)) {
                    continue;
                }
                $slug = (string) ($manifest['slug'] ?? $entry);
                $migRel = (string) ($manifest['database']['migrationsDir'] ?? 'migrations');
                if (str_contains($migRel, '..') || str_contains($migRel, '\\') || str_starts_with($migRel, '/')) {
                    continue;
                }
                $dir = $modulesRoot . '/' . $entry . '/' . $migRel;
                if (is_dir($dir)) {
                    $out[$slug] = $dir;
                }
            }
        }
        if ($out === [] && $this->migrationsDir !== '' && is_dir($this->migrationsDir)) {
            $out['cms'] = $this->migrationsDir;
        }
        return $out;
    }

    private function handleRollbackRelease(Request $request): Response
    {
        $user = $this->requireRole(['admin'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $releaseId = (string) ($request->body['release_id'] ?? '');
        if ($releaseId !== '') {
            $this->deploy->rollback($releaseId, (string) $user['email']);
        }
        return Response::redirect('/admin/releases');
    }

    private function handleImport(Request $request): Response
    {
        $user = $this->requireRole(['admin'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $file = $_FILES['export_zip'] ?? null;
        if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_string($file['tmp_name'] ?? null)) {
            $res = $this->importer->importFromFile($file['tmp_name'], (string) $user['email'], false);
            if ($res['ok']) {
                $this->audit->record((string) $user['email'], 'site.imported', '', [
                    'items' => $res['itemsImported'],
                    'media' => $res['mediaImported'],
                ]);
                Flash::set('success', "Imported {$res['itemsImported']} content items and {$res['mediaImported']} media files.");
            } else {
                Flash::set('error', 'Import failed: ' . implode(' ', $res['errors']));
            }
        } else {
            Flash::set('error', 'Please choose a valid Milagu export .zip bundle.');
        }
        return Response::redirect('/admin');
    }

    private function adminUsers(): Response
    {
        $user = $this->requireRole(['admin']);
        if ($user instanceof Response) {
            return $user;
        }
        return Response::html(AdminViews::users($user, Csrf::token(), $this->auth->listUsers()));
    }

    private function handleCreateUser(Request $request): Response
    {
        $user = $this->requireRole(['admin'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $name = trim((string) ($request->body['name'] ?? ''));
        $email = trim((string) ($request->body['email'] ?? ''));
        $password = (string) ($request->body['password'] ?? '');
        $role = (string) ($request->body['role'] ?? 'editor');
        if (!in_array($role, ['admin', 'editor', 'author'], true)) {
            $role = 'editor';
        }
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10) {
            Flash::set('error', 'Provide a name, valid email, and password (min 10 chars).');
            return Response::redirect('/admin/users');
        }
        try {
            $this->auth->createUser($email, $password, $name, $role);
            $this->audit->record((string) $user['email'], 'user.created', $email, ['role' => $role]);
            Flash::set('success', "Created {$role} user '{$email}'.");
        } catch (\Throwable) {
            Flash::set('error', "A user with email '{$email}' already exists.");
        }
        return Response::redirect('/admin/users');
    }

    private function handleDeleteUser(Request $request): Response
    {
        $user = $this->requireRole(['admin'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $id = (int) ($request->body['id'] ?? 0);
        if ($this->auth->deleteUser($id, (int) $user['id'], (string) $user['email'])) {
            Flash::set('success', 'User removed.');
        } else {
            Flash::set('error', 'Cannot delete your own active account.');
        }
        return Response::redirect('/admin/users');
    }

    private function adminSettings(): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/admin/login');
        }
        return Response::html(AdminViews::settings(
            $user,
            Csrf::token(),
            [
                'site_name' => $this->repo->getSetting('site_name', 'Milagu Site'),
                'site_tagline' => $this->repo->getSetting('site_tagline', ''),
            ],
            $this->mail !== null ? $this->mail->describe() : [],
            $this->audience !== null ? $this->audience->describe() : [],
        ));
    }

    private function handleMailTest(Request $request): Response
    {
        $user = $this->requireRole(['admin'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $to = trim((string) ($request->body['to'] ?? ''));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Flash::set('error', 'Please enter a valid recipient email address.');
            return Response::redirect('/admin/settings');
        }
        if ($this->mail === null) {
            Flash::set('error', 'Mail router is not initialized.');
            return Response::redirect('/admin/settings');
        }
        $res = $this->mail->send('default', new MailMessage(
            to: $to,
            subject: 'Milagu Test Email',
            html: '<p>Your Milagu mail configuration is working cleanly.</p>',
            text: 'Your Milagu mail configuration is working cleanly.',
        ));
        if ($res['ok']) {
            Flash::set('success', "Test email sent via '{$res['provider']}' (id: {$res['messageId']}).");
        } else {
            Flash::set('error', "Test email failed ({$res['provider']}): {$res['error']}");
        }
        return Response::redirect('/admin/settings');
    }

    private function handleNewsletterExport(Request $request): Response
    {
        $user = $this->requireRole(['admin'], $request, false);
        if ($user instanceof Response) {
            return $user;
        }
        $csv = $this->audience !== null
            ? $this->audience->local()->exportCsv()
            : "email,source,status,created_at\n";
        $this->audit->record((string) $user['email'], 'newsletter.exported', 'csv');
        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="milagu-subscribers-' . gmdate('Ymd') . '.csv"',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function handleSaveSettings(Request $request): Response
    {
        $user = $this->requireRole(['admin'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $siteName = trim((string) ($request->body['site_name'] ?? ''));
        $tagline = trim((string) ($request->body['site_tagline'] ?? ''));
        if ($siteName === '') {
            Flash::set('error', 'Site name cannot be empty.');
            return Response::redirect('/admin/settings');
        }
        $this->repo->setSetting('site_name', $siteName);
        $this->repo->setSetting('site_tagline', $tagline);
        $this->cache->flush();
        $this->audit->record((string) $user['email'], 'settings.updated', 'site');
        Flash::set('success', 'Site settings saved. Cache refreshed.');
        return Response::redirect('/admin/settings');
    }

    private function handleChangePassword(Request $request): Response
    {
        $user = $this->requireRole(['admin', 'editor', 'author'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $current = (string) ($request->body['current_password'] ?? '');
        $next = (string) ($request->body['new_password'] ?? '');
        if ($this->auth->changePassword((int) $user['id'], $current, $next, (string) $user['email'])) {
            Flash::set('success', 'Password updated.');
        } else {
            Flash::set('error', 'Current password is wrong or new password is under 10 characters.');
        }
        return Response::redirect('/admin/settings');
    }

    private function handleExport(Request $request): Response
    {
        $user = $this->requireRole(['admin'], $request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $tmp = rtrim(sys_get_temp_dir(), '\\/') . '/milagu-export-' . bin2hex(random_bytes(8)) . '.zip';
        try {
            $this->exporter->exportToFile($tmp);
        } catch (\Throwable) {
            @unlink($tmp);
            Flash::set('error', 'Export failed. Check storage permissions and PHP zip extension.');
            return Response::redirect('/admin');
        }

        $this->audit->record((string) $user['email'], 'site.exported');
        return Response::downloadFile($tmp, 'milagu-export-' . gmdate('Ymd') . '.zip', 'application/zip', true);
    }

    /**
     * Enforces session authentication, optional CSRF verification, and strict RBAC role allowlist.
     *
     * @param list<string> $allowedRoles
     * @return array<string, mixed>|Response
     */
    private function requireRole(array $allowedRoles, ?Request $request = null, bool $checkCsrf = false): array|Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/admin/login');
        }
        if ($checkCsrf && ($request === null || !Csrf::verify((string) ($request->body['_csrf'] ?? '')))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        $role = strtolower((string) ($user['role'] ?? ''));
        if (!in_array($role, $allowedRoles, true)) {
            $this->audit->record((string) ($user['email'] ?? 'unknown'), 'auth.rbac_denied', $request?->path ?? '', ['role' => $role, 'required' => $allowedRoles]);
            return Response::text('Forbidden: insufficient role permissions.', 403);
        }
        return $user;
    }
}
