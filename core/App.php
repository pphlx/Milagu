<?php

declare(strict_types=1);

namespace Milagu\Core;

use Milagu\Core\Auth\Auth;
use Milagu\Core\Auth\MemberAuth;
use Milagu\Core\Content\StaticCache;
use Milagu\Core\Contract\ThemeInstaller;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Db\Database;
use Milagu\Core\Db\DatabaseRegistry;
use Milagu\Core\Db\Migrator;
use Milagu\Core\Events\EventBus;
use Milagu\Core\Events\Scheduler;
use Milagu\Core\Http\Csrf;
use Milagu\Core\Http\DeployReceiver;
use Milagu\Core\Http\RateLimiter;
use Milagu\Core\Http\Request;
use Milagu\Core\Http\Response;
use Milagu\Core\Http\Router;
use Milagu\Core\Mail\Audience\AudienceManager;
use Milagu\Core\Mail\MailRouter;
use Milagu\Core\Media\MediaManager;
use Milagu\Core\Module\ModuleContext;
use Milagu\Core\Module\ModuleLoader;
use Milagu\Core\Support\AuditLog;
use Milagu\Core\Support\IntegrityChecker;
use Milagu\Core\Support\PhpSecurityGate;

final class App
{
    public const VERSION = '1.0.0';

    public function __construct(
        public readonly string $rootDir,
        public readonly string $codeDir,
        public readonly Env $env,
        public readonly Router $router,
        public readonly Database $db,
        public readonly DatabaseRegistry $dbRegistry,
        public readonly EventBus $events,
        public readonly ModuleLoader $modules,
        public readonly ThemeLoader $themes,
        public readonly IntegrityChecker $integrity,
        public readonly DeployReceiver $deploy,
        public readonly AuditLog $audit,
        public readonly ?MailRouter $mail = null,
        public readonly ?AudienceManager $audience = null,
        public readonly ?MemberAuth $members = null,
        public readonly ?Scheduler $scheduler = null,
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
        $dbRegistry = new DatabaseRegistry($db, $env, $rootDir);
        $migrator = new Migrator($db, $rootDir . '/site/storage/backups');
        $events = new EventBus($db);
        $scheduler = new Scheduler($rootDir . '/site/storage/cron_state.json');
        $mail = MailRouter::fromEnv($env, $rootDir, $audit);
        $audience = AudienceManager::fromEnv($env, $rootDir);
        $members = new MemberAuth($db, $audit, $mail);
        $auth = new Auth($db, $audit);
        $themes = new ThemeLoader($codeDir . '/themes', self::VERSION, $rootDir . '/site/overrides/themes');
        $themeInstaller = new ThemeInstaller($codeDir . '/themes', self::VERSION);
        $media = new MediaManager($db, $rootDir . '/site/uploads');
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
        $router->get('/_milagu/health', function (Request $r) use ($env, $integrity, $db, $dbRegistry, $auth): Response {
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
                'dbOverrides' => $dbRegistry->overriddenModules(),
            ]);
        });

        // Signed deploy receiver (rate-limited)
        $router->post('/_milagu/deploy', function (Request $r) use ($deploy, $limiter, $trustedProxies): Response {
            if (!$limiter->allow('deploy:' . $r->clientIp($trustedProxies), 20, 60)) {
                return Response::json(['error' => 'Rate limit exceeded.'], 429);
            }
            return $deploy->handle($r);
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

        $previewSecret = $env->get('PREVIEW_SECRET', $env->get('APP_KEY'));
        if ($previewSecret === '') {
            // Never fall back to a hardcoded constant; generate an ephemeral CSPRNG key.
            $previewSecret = bin2hex(random_bytes(32));
        }

        // Unified end-user member auth routes (/account/* — strictly separate from /admin/* staff auth).
        self::registerMemberRoutes($router, $members, $limiter, $appUrl, $trustedProxies);

        // Boot all valid Module Contract v1 modules dynamically (zero module-specific hardcoding in Core).
        $moduleContext = new ModuleContext(
            milaguVersion: self::VERSION,
            rootDir: $rootDir,
            codeDir: $codeDir,
            env: $env,
            router: $router,
            dbRegistry: $dbRegistry,
            migrator: $migrator,
            events: $events,
            auth: $auth,
            themes: $themes,
            themeInstaller: $themeInstaller,
            integrity: $integrity,
            deploy: $deploy,
            media: $media,
            audit: $audit,
            limiter: $limiter,
            cache: $cache,
            previewSecret: $previewSecret,
            appUrl: $appUrl,
            trustedProxies: $trustedProxies,
            mail: $mail,
            audience: $audience,
            members: $members,
            scheduler: $scheduler,
        );
        $modules = new ModuleLoader($codeDir . '/modules', self::VERSION);
        $autoMigrate = $env->isDev() && $db->driver === 'sqlite';
        $modules->bootModules($moduleContext, $autoMigrate);

        return new self($rootDir, $codeDir, $env, $router, $db, $dbRegistry, $events, $modules, $themes, $integrity, $deploy, $audit, $mail, $audience, $members, $scheduler);
    }

    /** @param list<string> $trustedProxies */
    private static function registerMemberRoutes(Router $router, MemberAuth $members, RateLimiter $limiter, string $appUrl, array $trustedProxies): void
    {
        $page = static function (string $title, string $body, int $status = 200): Response {
            $t = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                . "<title>{$t} — Milagu</title><meta name=\"robots\" content=\"noindex, nofollow\"></head>"
                . '<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f8fafc;color:#0f172a;font-family:ui-sans-serif,-apple-system,Segoe UI,Roboto,sans-serif;padding:24px">'
                . '<div style="width:100%;max-width:420px;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:30px">'
                . "<h1 style=\"margin:0 0 14px;font-size:22px\">{$t}</h1>{$body}</div></body></html>";
            return Response::html($html, $status);
        };
        $csrfInput = static fn (): string => '<input type="hidden" name="_csrf" value="' . htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') . '">';
        $inp = 'style="width:100%;height:38px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px;box-sizing:border-box"';
        $btn = 'style="width:100%;height:40px;border:0;border-radius:8px;background:#0f172a;color:#fff;font-weight:700;cursor:pointer"';

        $router->get('/account', static function () use ($members, $page, $csrfInput, $btn): Response {
            $m = $members->currentMember();
            if ($m === null) {
                return Response::redirect('/account/login');
            }
            $name = htmlspecialchars((string) ($m['name'] ?? ''), ENT_QUOTES, 'UTF-8');
            $email = htmlspecialchars((string) ($m['email'] ?? ''), ENT_QUOTES, 'UTF-8');
            return $page('Your Account', "<p>Signed in as <strong>{$name}</strong> ({$email}).</p>"
                . '<p style="display:flex;gap:12px;font-size:14px"><a href="/shop">Shop</a><a href="/courses">Courses</a><a href="/billing">Billing</a><a href="/watch">Watch</a></p>'
                . '<form method="post" action="/account/logout" style="margin-top:16px">' . $csrfInput() . "<button type=\"submit\" {$btn}>Sign Out</button></form>");
        });

        $router->get('/account/login', static fn (): Response => $page('Sign In', '<form method="post" action="/account/login" style="display:grid;gap:12px">' . $csrfInput()
            . "<input type=\"email\" name=\"email\" placeholder=\"Email\" required {$inp}>"
            . "<input type=\"password\" name=\"password\" placeholder=\"Password\" required {$inp}>"
            . "<button type=\"submit\" {$btn}>Sign In</button></form>"
            . '<p style="font-size:13.5px;margin:14px 0 0"><a href="/account/register">Create account</a> &middot; <a href="/account/forgot">Forgot password?</a></p>'));

        $router->post('/account/login', static function (Request $r) use ($members, $limiter, $trustedProxies, $page): Response {
            if (!$limiter->allow('mlogin:' . $r->clientIp($trustedProxies), 20, 300)) {
                return $page('Too many attempts', '<p>Please wait a few minutes and try again.</p>', 429);
            }
            if (!Csrf::verify((string) ($r->body['_csrf'] ?? ''))) {
                return $page('Invalid session', '<p>Reload and try again.</p>', 403);
            }
            $ok = $members->attemptLogin((string) ($r->body['email'] ?? ''), (string) ($r->body['password'] ?? ''));
            return $ok !== null ? Response::redirect('/account') : $page('Sign In Failed', '<p>Invalid email or password.</p><p><a href="/account/login">Try again</a></p>', 401);
        });

        $router->get('/account/register', static fn (): Response => $page('Create Account', '<form method="post" action="/account/register" style="display:grid;gap:12px">' . $csrfInput()
            . "<input type=\"text\" name=\"name\" placeholder=\"Full name\" required {$inp}>"
            . "<input type=\"email\" name=\"email\" placeholder=\"Email\" required {$inp}>"
            . "<input type=\"password\" name=\"password\" placeholder=\"Password (8+ chars)\" minlength=\"8\" required {$inp}>"
            . "<button type=\"submit\" {$btn}>Create Account</button></form>"
            . '<p style="font-size:13.5px;margin:14px 0 0"><a href="/account/login">Already have an account?</a></p>'));

        $router->post('/account/register', static function (Request $r) use ($members, $limiter, $trustedProxies, $page): Response {
            if (!$limiter->allow('mreg:' . $r->clientIp($trustedProxies), 10, 300)) {
                return $page('Too many attempts', '<p>Please wait a few minutes.</p>', 429);
            }
            if (!Csrf::verify((string) ($r->body['_csrf'] ?? ''))) {
                return $page('Invalid session', '<p>Reload and try again.</p>', 403);
            }
            $res = $members->register((string) ($r->body['email'] ?? ''), (string) ($r->body['password'] ?? ''), (string) ($r->body['name'] ?? ''));
            if (!$res['ok']) {
                return $page('Registration Error', '<p>' . htmlspecialchars((string) ($res['error'] ?? 'Unable to register.'), ENT_QUOTES, 'UTF-8') . '</p><p><a href="/account/register">Back</a></p>', 422);
            }
            $members->attemptLogin((string) ($r->body['email'] ?? ''), (string) ($r->body['password'] ?? ''));
            return Response::redirect('/account');
        });

        $router->post('/account/logout', static function (Request $r) use ($members): Response {
            if (Csrf::verify((string) ($r->body['_csrf'] ?? ''))) {
                $members->logout();
            }
            return Response::redirect('/');
        });

        $router->get('/account/forgot', static fn (): Response => $page('Reset Password', '<form method="post" action="/account/forgot" style="display:grid;gap:12px">' . $csrfInput()
            . "<input type=\"email\" name=\"email\" placeholder=\"Email\" required {$inp}>"
            . "<button type=\"submit\" {$btn}>Send Reset Link</button></form>"));

        $router->post('/account/forgot', static function (Request $r) use ($members, $limiter, $appUrl, $trustedProxies, $page): Response {
            if (!$limiter->allow('mreset:' . $r->clientIp($trustedProxies), 10, 300)) {
                return $page('Too many attempts', '<p>Please wait a few minutes.</p>', 429);
            }
            if (!Csrf::verify((string) ($r->body['_csrf'] ?? ''))) {
                return $page('Invalid session', '<p>Reload and try again.</p>', 403);
            }
            $members->requestPasswordReset((string) ($r->body['email'] ?? ''), $appUrl);
            return $page('Check Your Email', '<p>If an account matches that email, a password reset link has been sent.</p>');
        });

        $router->get('/account/reset', static function (Request $r) use ($page, $csrfInput, $inp, $btn): Response {
            $tok = htmlspecialchars((string) ($r->query['token'] ?? ''), ENT_QUOTES, 'UTF-8');
            return $page('Choose New Password', '<form method="post" action="/account/reset" style="display:grid;gap:12px">' . $csrfInput()
                . "<input type=\"hidden\" name=\"token\" value=\"{$tok}\">"
                . "<input type=\"password\" name=\"password\" placeholder=\"New password (8+ chars)\" minlength=\"8\" required {$inp}>"
                . "<button type=\"submit\" {$btn}>Update Password</button></form>");
        });

        $router->post('/account/reset', static function (Request $r) use ($members, $page): Response {
            if (!Csrf::verify((string) ($r->body['_csrf'] ?? ''))) {
                return $page('Invalid session', '<p>Reload and try again.</p>', 403);
            }
            $ok = $members->confirmPasswordReset((string) ($r->body['token'] ?? ''), (string) ($r->body['password'] ?? ''));
            return $ok
                ? $page('Password Updated', '<p>Your password has been updated. <a href="/account/login">Sign in &rarr;</a></p>')
                : $page('Invalid or Expired Link', '<p>Request a new link at <a href="/account/forgot">/account/forgot</a>.</p>', 422);
        });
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
