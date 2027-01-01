<?php

declare(strict_types=1);

namespace Milagu\Core;

use Milagu\Core\Api\AgentController;
use Milagu\Core\Auth\Auth;
use Milagu\Core\Content\StaticCache;
use Milagu\Core\Contract\ThemeInstaller;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Db\Database;
use Milagu\Core\Db\Migrator;
use Milagu\Core\Export\BundleExporter;
use Milagu\Core\Export\BundleImporter;
use Milagu\Core\Http\DeployReceiver;
use Milagu\Core\Http\RateLimiter;
use Milagu\Core\Http\Request;
use Milagu\Core\Http\Response;
use Milagu\Core\Http\Router;
use Milagu\Core\Media\MediaManager;
use Milagu\Core\Support\AuditLog;
use Milagu\Core\Support\IntegrityChecker;
use Milagu\Core\Support\PhpSecurityGate;
use Milagu\Modules\Cms\CmsModule;
use Milagu\Modules\Cms\CmsRepository;

final class App
{
    public const VERSION = '1.0.0';

    public function __construct(
        public readonly string $rootDir,
        public readonly string $codeDir,
        public readonly Env $env,
        public readonly Router $router,
        public readonly Database $db,
        public readonly ThemeLoader $themes,
        public readonly IntegrityChecker $integrity,
        public readonly DeployReceiver $deploy,
        public readonly AuditLog $audit,
    ) {
    }

    public static function boot(string $rootDir, ?string $codeDir = null): self
    {
        $codeDir = $codeDir ?? $rootDir;
        $env = Env::load($rootDir . '/site/.env');

        if (!$env->isDev() && PHP_SAPI !== 'cli') {
            @ini_set('display_errors', '0');
            @ini_set('display_startup_errors', '0');
        }

        $appUrl = $env->get('APP_URL');
        $isAppHttps = str_starts_with(strtolower($appUrl), 'https://');
        Response::setForceHsts($isAppHttps);

        $trustedProxies = array_values(array_filter(
            array_map('trim', explode(',', $env->get('TRUSTED_PROXIES'))),
            static fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) !== false
        ));

        // Configure secure sessions on web requests (proxy/APP_URL aware).
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
            $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? '') === '443')
                || $isAppHttps;
            session_set_cookie_params([
                'httponly' => true,
                'samesite' => 'Lax',
                'secure' => $isHttps,
            ]);
            session_start();
        }

        $audit = new AuditLog($rootDir . '/site/storage/audit.log');
        $limiter = new RateLimiter($rootDir . '/site/storage/ratelimit');
        $cache = new StaticCache($rootDir . '/site/storage/cache');
        $pubkey = $env->get('CORE_MANIFEST_PUBKEY');
        if ($pubkey === '' && is_file($codeDir . '/core/release-pubkey.pem')) {
            $pubkey = trim((string) file_get_contents($codeDir . '/core/release-pubkey.pem'));
        } elseif ($pubkey === '' && is_file($codeDir . '/core/release-pubkey.hex')) {
            $pubkey = trim((string) file_get_contents($codeDir . '/core/release-pubkey.hex'));
        }
        $requireSignedCore = $env->getBool('REQUIRE_SIGNED_CORE', false);
        $integrity = new IntegrityChecker(
            $codeDir . '/core',
            $pubkey !== '' ? $pubkey : null,
            $requireSignedCore,
        );
        $db = Database::fromEnv($env, $rootDir);

        $migrationsDir = $codeDir . '/modules/cms/migrations';
        $migrator = new Migrator($db, $rootDir . '/site/storage/backups');
        if ($env->isDev() && $db->driver === 'sqlite') {
            $migrator->migrate($migrationsDir);
        }

        $auth = new Auth($db, $audit);
        $themes = new ThemeLoader($codeDir . '/themes', self::VERSION);
        $deploy = new DeployReceiver(
            releasesDir: $rootDir . '/releases',
            deploySecret: $env->get('DEPLOY_SECRET'),
            keepReleases: $env->getInt('KEEP_RELEASES', 5),
            audit: $audit,
            allowPhpBackport: $env->getBool('ALLOW_PHP_BACKPORT', false),
            db: $db,
            backupDir: $rootDir . '/site/storage/backups',
            trustedPublicKey: $pubkey !== '' ? $pubkey : null,
            requireSignedCore: $requireSignedCore,
            cache: $cache,
        );

        $router = new Router();

        // Health endpoint: minimal public response; full diagnostics require admin session or schema:read bearer token.
        $router->get('/_milagu/health', function (Request $r) use ($env, $integrity, $db, $auth): Response {
            $user = $auth->currentUser();
            $authorized = ($user !== null && strtolower((string) ($user['role'] ?? '')) === 'admin')
                || $auth->verifyAgentKey($r->bearerToken(), 'schema:read') !== null;
            if (!$authorized) {
                return Response::json(['ok' => true]);
            }
            $intStatus = $integrity->verify();
            return Response::json([
                'ok' => true,
                'version' => self::VERSION,
                'php' => PhpSecurityGate::evaluate(null, $env->getBool('ALLOW_PHP_BACKPORT', false)),
                'integrity' => $intStatus['mode'],
                'signatureStatus' => $intStatus['signatureValid'] === true ? 'verified' : ($intStatus['signatureValid'] === false ? 'invalid' : 'unverified'),
                'dbDriver' => $db->driver,
            ]);
        });

        // Signed deploy receiver (rate-limited)
        $router->post('/_milagu/deploy', function (Request $r) use ($deploy, $limiter, $trustedProxies): Response {
            if (!$limiter->allow('deploy:' . $r->clientIp($trustedProxies), 20, 60)) {
                return Response::json(['error' => 'Rate limit exceeded.'], 429);
            }
            return $deploy->handle($r);
        });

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

        // Serve theme static assets safely from themes/<slug>/assets/<file>
        $router->get('/theme-assets/{slug}/{file}', function (Request $r) use ($themes): Response {
            $slug = (string) ($r->params['slug'] ?? '');
            $file = (string) ($r->params['file'] ?? '');
            if (
                preg_match('/^[a-z0-9][a-z0-9-]{1,48}$/', $slug) !== 1 ||
                preg_match('/^[a-zA-Z0-9._-]+$/', $file) !== 1
            ) {
                return Response::text('Not found', 404);
            }
            $path = $themes->themeDir($slug) . '/assets/' . $file;
            if (!is_file($path)) {
                return Response::text('Not found', 404);
            }
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'css' => 'text/css; charset=UTF-8',
                'js' => 'application/javascript; charset=UTF-8',
                'svg' => 'image/svg+xml',
                'png' => 'image/png',
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                'woff2' => 'font/woff2',
                default => 'application/octet-stream',
            };
            return new Response((string) file_get_contents($path), 200, [
                'Content-Type' => $mime,
                'Cache-Control' => 'public, max-age=86400',
            ]);
        });

        // CMS module + Agent Control Plane
        $cmsRepo = new CmsRepository($db, $cache);
        $previewSecret = $env->get('PREVIEW_SECRET', $env->get('APP_KEY'));
        if ($previewSecret === '') {
            // Never fall back to a hardcoded constant; generate an ephemeral CSPRNG key.
            $previewSecret = bin2hex(random_bytes(32));
        }
        $exporter = new BundleExporter(self::VERSION, $cmsRepo, $rootDir . '/site/uploads');
        $media = new MediaManager($db, $rootDir . '/site/uploads');
        $importer = new BundleImporter($cmsRepo, $rootDir . '/site/uploads', $themes, $media);
        $themeInstaller = new ThemeInstaller($codeDir . '/themes', self::VERSION);
        $agent = new AgentController(self::VERSION, $auth, $cmsRepo, $themes, $integrity, $deploy, $audit, $previewSecret, $media);

        // Serve validated media uploads safely (no script execution).
        $router->get('/media/{file}', function (Request $r) use ($media): Response {
            $file = (string) ($r->params['file'] ?? '');
            $path = $media->resolveSafePath($file);
            if ($path === null) {
                return Response::text('Not found', 404);
            }
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'jpg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                'svg' => 'image/svg+xml',
                'pdf' => 'application/pdf',
                default => 'application/octet-stream',
            };
            $headers = [
                'Content-Type' => $mime,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=86400',
            ];
            if ($ext === 'svg') {
                // Force sandboxed SVG rendering even if a browser opens /media/*.svg directly.
                $headers['Content-Security-Policy'] = "sandbox; default-src 'none'; style-src 'unsafe-inline'";
            }
            return new Response((string) file_get_contents($path), 200, $headers);
        });

        $agentGuard = static function (callable $handler) use ($limiter, $trustedProxies): callable {
            return static function (Request $r) use ($handler, $limiter, $trustedProxies): Response {
                if (!$limiter->allow('agent:' . $r->clientIp($trustedProxies), 120, 60)) {
                    return Response::json(['error' => 'Rate limit exceeded.'], 429);
                }
                return $handler($r);
            };
        };

        $router->get('/.well-known/milagu-mcp.json', fn (Request $r): Response => $agent->mcpDescriptor($r));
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

        $cms = new CmsModule($cmsRepo, $auth, $themes, $themeInstaller, $integrity, $deploy, $exporter, $importer, $media, $audit, $limiter, $previewSecret, $rootDir . '/site/storage/cache', $migrator, $migrationsDir, $appUrl, $trustedProxies);
        $cms->register($router);

        return new self($rootDir, $codeDir, $env, $router, $db, $themes, $integrity, $deploy, $audit);
    }

    public function handle(Request $request): Response
    {
        $response = $this->router->dispatch($request);
        if ($response !== null) {
            return $response;
        }
        return Response::html('<h1>404 — Not Found</h1>', 404);
    }
}
