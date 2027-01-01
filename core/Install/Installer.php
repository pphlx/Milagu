<?php

declare(strict_types=1);

namespace Milagu\Core\Install;

use Milagu\Core\App;
use Milagu\Core\Auth\Auth;
use Milagu\Core\Content\StaticCache;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Db\Database;
use Milagu\Core\Db\Migrator;
use Milagu\Core\Http\Csrf;
use Milagu\Core\Http\RateLimiter;
use Milagu\Core\Http\Request;
use Milagu\Core\Http\Response;
use Milagu\Core\Support\AuditLog;
use Milagu\Core\Support\PhpSecurityGate;
use Milagu\Modules\Cms\CmsRepository;
use Throwable;

/**
 * Zero-CLI web installer (/install) for shared hosting.
 * Automatically activates when site/.env is missing and permanently locks
 * once site/.env + site/storage/installed.lock exist.
 */
final class Installer
{
    public function __construct(private readonly string $rootDir)
    {
    }

    public function isInstalled(): bool
    {
        return is_file($this->envPath()) && is_file($this->lockPath());
    }

    public function handle(Request $request): Response
    {
        if ($this->isInstalled()) {
            return Response::html('<h1>Milagu is already installed</h1><p>Delete nothing on production — sign in at <a href="/admin">/admin</a>.</p>', 403);
        }

        if ($request->method === 'POST') {
            $lockFile = rtrim(sys_get_temp_dir(), '\\/') . '/milagu_install_' . hash('sha256', $this->rootDir) . '.lock';
            $lockFp = @fopen($lockFile, 'c+');
            if ($lockFp === false || !flock($lockFp, LOCK_EX)) {
                if (is_resource($lockFp)) {
                    fclose($lockFp);
                }
                return Response::html($this->renderForm(Csrf::token(), 'Another installation is in progress. Please retry.', $request->body), 429);
            }
            try {
                if ($this->isInstalled()) {
                    return Response::html('<h1>Milagu is already installed</h1><p>Delete nothing on production — sign in at <a href="/admin">/admin</a>.</p>', 403);
                }
                return $this->runInstall($request);
            } finally {
                flock($lockFp, LOCK_UN);
                fclose($lockFp);
            }
        }

        return Response::html($this->renderForm(Csrf::token()));
    }

    private function runInstall(Request $request): Response
    {
        $limiter = new RateLimiter(rtrim(sys_get_temp_dir(), '\\/') . '/milagu_install_rl');
        if (!$limiter->allow('install:' . $request->ip, 20, 300)) {
            return Response::html($this->renderForm(Csrf::token(), 'Too many installation attempts. Please wait a few minutes.', $request->body), 429);
        }

        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::html($this->renderForm(Csrf::token(), 'Invalid CSRF token. Please reload and try again.', $request->body), 403);
        }

        $allowBackport = ($request->body['allow_backport'] ?? '') === '1';
        $phpCheck = PhpSecurityGate::evaluate(null, $allowBackport);
        if (!$phpCheck['ok']) {
            return Response::html($this->renderForm(Csrf::token(), $phpCheck['message'], $request->body), 412);
        }

        $siteName = trim((string) ($request->body['site_name'] ?? 'Milagu Site'));
        $adminName = trim((string) ($request->body['admin_name'] ?? 'Admin'));
        $adminEmail = trim((string) ($request->body['admin_email'] ?? ''));
        $adminPass = (string) ($request->body['admin_password'] ?? '');
        $appEnv = strtolower(trim((string) ($request->body['app_env'] ?? 'production')));
        $driver = strtolower(trim((string) ($request->body['db_driver'] ?? 'mysql')));
        $themeSlug = trim((string) ($request->body['theme'] ?? 'editorial'));
        $seedSample = ($request->body['seed_sample'] ?? '') === '1';

        if (!in_array($appEnv, ['production', 'dev'], true)) {
            $appEnv = 'production';
        }
        if (!in_array($driver, ['mysql', 'pgsql', 'sqlite'], true)) {
            $driver = 'mysql';
        }
        if ($adminEmail === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            return Response::html($this->renderForm(Csrf::token(), 'Please enter a valid admin email address.', $request->body), 422);
        }
        if (strlen($adminPass) < 10) {
            return Response::html($this->renderForm(Csrf::token(), 'Admin password must be at least 10 characters.', $request->body), 422);
        }

        if (preg_match('/^[a-z0-9][a-z0-9-]{1,48}$/', $themeSlug) !== 1) {
            return Response::html($this->renderForm(Csrf::token(), 'Invalid theme slug.', $request->body), 422);
        }

        $themes = new ThemeLoader($this->rootDir . '/themes', App::VERSION);
        $themeErrors = ThemeLoader::validateManifestFile($this->rootDir . '/themes/' . $themeSlug . '/theme.json', App::VERSION);
        if ($themeErrors !== []) {
            return Response::html($this->renderForm(Csrf::token(), 'Selected theme failed Contract v1 checks: ' . implode('; ', $themeErrors), $request->body), 422);
        }

        $dbConfig = [
            'driver' => $driver,
            'dsn' => trim((string) ($request->body['db_dsn'] ?? '')),
            'host' => trim((string) ($request->body['db_host'] ?? '127.0.0.1')),
            'port' => (int) ($request->body['db_port'] ?? ($driver === 'pgsql' ? 5432 : 3306)),
            'name' => trim((string) ($request->body['db_name'] ?? 'milagu_prod')),
            'username' => trim((string) ($request->body['db_user'] ?? '')),
            'password' => (string) ($request->body['db_pass'] ?? ''),
            'charset' => 'utf8mb4',
            'sslCa' => trim((string) ($request->body['db_ssl_ca'] ?? '')),
            'sslMode' => trim((string) ($request->body['db_ssl_mode'] ?? 'prefer')),
            'path' => $this->rootDir . '/site/storage/dev.sqlite',
        ];

        $requiredExt = match ($driver) {
            'sqlite' => 'pdo_sqlite',
            'pgsql' => 'pdo_pgsql',
            default => 'pdo_mysql',
        };
        if ($dbConfig['dsn'] === '' && !extension_loaded($requiredExt)) {
            return Response::html($this->renderForm(Csrf::token(), "Missing required PHP extension: {$requiredExt}", $request->body), 412);
        }

        try {
            $db = new Database($dbConfig);
            $migrator = new Migrator($db, $this->rootDir . '/site/storage/backups');
            $migrator->migrate($this->rootDir . '/modules/cms/migrations');

            $audit = new AuditLog($this->rootDir . '/site/storage/audit.log');
            $auth = new Auth($db, $audit);
            $auth->createUser($adminEmail, $adminPass, $adminName, 'admin');

            $cache = new StaticCache($this->rootDir . '/site/storage/cache');
            $repo = new CmsRepository($db, $cache);
            $repo->setSetting('site_name', $siteName !== '' ? $siteName : 'Milagu Site');
            $repo->setActiveTheme($themeSlug);
            if ($seedSample) {
                $repo->seedSampleContent($adminEmail);
            }

            $appKey = bin2hex(random_bytes(32));
            $deploySecret = bin2hex(random_bytes(32));
            $previewSecret = bin2hex(random_bytes(32));

            $envLines = [
                'APP_ENV=' . $appEnv,
                'APP_KEY=' . $appKey,
                'DEPLOY_SECRET=' . $deploySecret,
                'PREVIEW_SECRET=' . $previewSecret,
                'KEEP_RELEASES=5',
                'ALLOW_PHP_BACKPORT=' . ($allowBackport ? 'true' : 'false'),
                'DB_DRIVER=' . $driver,
                'DB_DSN=' . self::quoteEnv($dbConfig['dsn']),
                'DB_HOST=' . self::quoteEnv($dbConfig['host']),
                'DB_PORT=' . $dbConfig['port'],
                'DB_NAME=' . self::quoteEnv($dbConfig['name']),
                'DB_USER=' . self::quoteEnv($dbConfig['username']),
                'DB_PASS=' . self::quoteEnv($dbConfig['password']),
                'DB_CHARSET=utf8mb4',
                'DB_SSL_CA=' . self::quoteEnv($dbConfig['sslCa']),
                'DB_SSL_MODE=' . self::quoteEnv($dbConfig['sslMode']),
                'DB_SQLITE_PATH=site/storage/dev.sqlite',
            ];

            $siteDir = $this->rootDir . '/site';
            if (!is_dir($siteDir)) {
                @mkdir($siteDir, 0750, true);
            }
            if (!is_dir($siteDir . '/storage')) {
                @mkdir($siteDir . '/storage', 0750, true);
            }
            if (!is_dir($siteDir . '/uploads')) {
                @mkdir($siteDir . '/uploads', 0750, true);
            }

            file_put_contents($this->envPath(), implode("\n", $envLines) . "\n", LOCK_EX);
            @chmod($this->envPath(), 0600);
            if ($driver === 'sqlite' && is_file($dbConfig['path'])) {
                @chmod($dbConfig['path'], 0600);
            }

            $manifest = [
                'milaguVersion' => App::VERSION,
                'contractVersion' => ThemeLoader::SUPPORTED_CONTRACT_VERSION,
                'mode' => 'managed',
                'updateChannel' => 'patch-auto',
                'activeTheme' => $themeSlug,
                'modules' => ['cms'],
                'installedAt' => gmdate('c'),
            ];
            file_put_contents(
                $siteDir . '/milagu.manifest.json',
                (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
                LOCK_EX
            );
            file_put_contents($this->lockPath(), gmdate('c') . "\n", LOCK_EX);
            $audit->record($adminEmail, 'site.installed', $themeSlug, ['driver' => $driver, 'env' => $appEnv]);

            return Response::html($this->renderSuccess($siteName, $deploySecret, $adminEmail));
        } catch (Throwable $e) {
            if (isset($audit)) {
                $audit->record($adminEmail !== '' ? $adminEmail : 'install', 'site.install_failed', '', ['error' => $e->getMessage()]);
            }
            return Response::html($this->renderForm(Csrf::token(), 'Installation failed. Check database credentials, permissions, and storage logs.', $request->body), 500);
        }
    }

    /** @return list<array{label: string, ok: bool, detail: string}> */
    public function environmentChecks(): array
    {
        $php = PhpSecurityGate::evaluate();
        $siteDir = $this->rootDir . '/site';
        $parentWritable = is_dir($siteDir) ? is_writable($siteDir) : is_writable($this->rootDir);

        return [
            ['label' => 'PHP Security Floor', 'ok' => $php['ok'], 'detail' => $php['current'] . ' — ' . $php['status']],
            ['label' => 'ext-pdo', 'ok' => extension_loaded('pdo'), 'detail' => extension_loaded('pdo') ? 'loaded' : 'missing'],
            ['label' => 'ext-mbstring', 'ok' => extension_loaded('mbstring'), 'detail' => extension_loaded('mbstring') ? 'loaded' : 'missing'],
            ['label' => 'ext-openssl', 'ok' => extension_loaded('openssl'), 'detail' => extension_loaded('openssl') ? 'loaded' : 'missing'],
            ['label' => 'ext-zip', 'ok' => extension_loaded('zip'), 'detail' => extension_loaded('zip') ? 'loaded' : 'missing'],
            ['label' => 'DB Drivers', 'ok' => extension_loaded('pdo_mysql') || extension_loaded('pdo_pgsql') || extension_loaded('pdo_sqlite'), 'detail' => implode(', ', array_filter([
                extension_loaded('pdo_mysql') ? 'mysql' : null,
                extension_loaded('pdo_pgsql') ? 'pgsql' : null,
                extension_loaded('pdo_sqlite') ? 'sqlite' : null,
            ])) ?: 'none'],
            ['label' => 'Writable site/', 'ok' => $parentWritable, 'detail' => $parentWritable ? 'writable' : 'check permissions'],
        ];
    }

    private function envPath(): string
    {
        return rtrim($this->rootDir, '\\/') . '/site/.env';
    }

    private function lockPath(): string
    {
        return rtrim($this->rootDir, '\\/') . '/site/storage/installed.lock';
    }

    private static function quoteEnv(string $val): string
    {
        // Strip CR/LF/NUL to block .env newline injection attacks.
        $val = str_replace(["\r", "\n", "\0"], '', $val);
        if ($val === '' || preg_match('/^[a-zA-Z0-9._:\/@-]+$/', $val) === 1) {
            return $val;
        }
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $val) . '"';
    }

    /** @param array<string, mixed> $old */
    private function renderForm(string $csrf, string $error = '', array $old = []): string
    {
        $siteName = self::e($old['site_name'] ?? 'Milagu Site');
        $adminName = self::e($old['admin_name'] ?? 'Admin');
        $adminEmail = self::e($old['admin_email'] ?? '');
        $appEnv = (string) ($old['app_env'] ?? 'production');
        $dbDriver = (string) ($old['db_driver'] ?? 'mysql');
        $dbHost = self::e($old['db_host'] ?? '127.0.0.1');
        $dbPort = self::e($old['db_port'] ?? ($dbDriver === 'pgsql' ? '5432' : '3306'));
        $dbName = self::e($old['db_name'] ?? 'milagu_prod');
        $dbUser = self::e($old['db_user'] ?? '');
        $dbDsn = self::e($old['db_dsn'] ?? '');
        $selectedTheme = (string) ($old['theme'] ?? 'editorial');
        $phpGate = PhpSecurityGate::evaluate();

        $checksHtml = '';
        foreach ($this->environmentChecks() as $chk) {
            $cls = $chk['ok'] ? 'ok' : 'warn';
            $badge = $chk['ok'] ? 'OK' : 'WARN';
            $checksHtml .= '<tr><td>' . self::e($chk['label']) . '</td><td class="' . $cls . '">' . $badge . '</td><td class="muted">' . self::e($chk['detail']) . '</td></tr>';
        }

        $themeOpts = '';
        $themes = (new ThemeLoader($this->rootDir . '/themes', App::VERSION))->listThemes();
        foreach ($themes as $t) {
            if (!empty($t['valid'])) {
                $slug = self::e($t['slug']);
                $sel = ($t['slug'] === $selectedTheme) ? ' selected' : '';
                $themeOpts .= '<option value="' . $slug . '"' . $sel . '>' . self::e($t['name']) . ' (v' . self::e($t['version']) . ')</option>';
            }
        }
        if ($themeOpts === '') {
            $themeOpts = '<option value="editorial">Editorial</option>';
        }

        $envProdSel = $appEnv === 'production' ? ' selected' : '';
        $envDevSel = $appEnv === 'dev' ? ' selected' : '';
        $drvMysqlSel = $dbDriver === 'mysql' ? ' selected' : '';
        $drvPgsqlSel = $dbDriver === 'pgsql' ? ' selected' : '';
        $drvSqliteSel = $dbDriver === 'sqlite' ? ' selected' : '';
        $backportHtml = $phpGate['status'] === 'unpatched'
            ? '<label class="check"><input type="checkbox" name="allow_backport" value="1"> Acknowledge OS vendor PHP security backport (only if below patched floor)</label>'
            : '';

        $errHtml = $error !== '' ? '<div class="err-box">' . self::e($error) . '</div>' : '';
        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Install Milagu</title>
<style>
  body{font-family:system-ui,-apple-system,sans-serif;background:#0f172a;color:#e2e8f0;margin:0;padding:32px 16px;line-height:1.5}
  .wrap{max-width:680px;margin:0 auto}
  .card{background:#1e293b;border:1px solid #334155;border-radius:10px;padding:22px;margin-bottom:18px}
  h1{margin:0 0 6px} h2{margin:0 0 12px;font-size:1.05rem}
  label{display:block;margin-bottom:12px;font-size:14px}
  input,select{width:100%;box-sizing:border-box;margin-top:4px;padding:8px 10px;border-radius:6px;border:1px solid #475569;background:#0f172a;color:#f8fafc}
  .row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
  .check{display:flex;align-items:center;gap:8px;font-size:13px} .check input{width:auto;margin:0}
  button{background:#0ea5e9;color:#082f49;border:0;border-radius:6px;padding:10px 18px;font-weight:700;cursor:pointer;font-size:15px}
  table{width:100%;border-collapse:collapse;font-size:13px} td{padding:6px 4px;border-bottom:1px solid #334155}
  .muted{color:#94a3b8} .ok{color:#4ade80;font-weight:600} .warn{color:#fbbf24;font-weight:600}
  .err-box{background:#450a0a;border:1px solid #ef4444;color:#fecaca;padding:12px;border-radius:8px;margin-bottom:16px}
</style>
</head>
<body>
<div class="wrap">
  <h1>Install Milagu</h1>
  <p class="muted">Zero-CLI setup for shared hosting, VPS, or local development.</p>
  {$errHtml}
  <div class="card">
    <h2>1. Pre-flight Environment Checks</h2>
    <table><tbody>{$checksHtml}</tbody></table>
  </div>
  <form method="post" action="/install">
    <input type="hidden" name="_csrf" value="{$csrf}">
    <div class="card">
      <h2>2. Site &amp; Admin Account</h2>
      <div class="row">
        <label>Site Name <input type="text" name="site_name" value="{$siteName}" required></label>
        <label>Environment <select name="app_env"><option value="production"{$envProdSel}>production</option><option value="dev"{$envDevSel}>dev</option></select></label>
      </div>
      <div class="row">
        <label>Admin Name <input type="text" name="admin_name" value="{$adminName}" required></label>
        <label>Admin Email <input type="email" name="admin_email" value="{$adminEmail}" placeholder="you@example.com" required></label>
      </div>
      <label>Admin Password (min 10 chars) <input type="password" name="admin_password" minlength="10" required></label>
      <div class="row">
        <label>Initial Theme <select name="theme">{$themeOpts}</select></label>
        <label class="check" style="margin-top:24px"><input type="checkbox" name="seed_sample" value="1" checked> Seed sample home page &amp; blog post</label>
      </div>
    </div>
    <div class="card">
      <h2>3. Database</h2>
      <label>Driver <select id="db_driver" name="db_driver"><option value="mysql"{$drvMysqlSel}>MySQL / MariaDB (Production Default)</option><option value="pgsql"{$drvPgsqlSel}>PostgreSQL</option><option value="sqlite"{$drvSqliteSel}>SQLite (Local Development)</option></select></label>
      <div id="remote-db-fields">
        <div class="row">
          <label>Host <input type="text" name="db_host" value="{$dbHost}"></label>
          <label>Port <input id="db_port" type="number" name="db_port" value="{$dbPort}"></label>
        </div>
        <div class="row">
          <label>Database Name <input type="text" name="db_name" value="{$dbName}"></label>
          <label>Username <input type="text" name="db_user" value="{$dbUser}"></label>
        </div>
        <div class="row">
          <label>Password <input type="password" name="db_pass"></label>
          <label id="pg-tls-wrap">TLS Mode (Postgres) <select name="db_ssl_mode"><option value="prefer">prefer</option><option value="require">require</option><option value="verify-full">verify-full</option></select></label>
        </div>
        <label>Custom PDO DSN (optional, cloud/managed DBs) <input type="text" name="db_dsn" value="{$dbDsn}" placeholder="Leave blank unless using custom DSN"></label>
      </div>
      <p id="sqlite-note" class="muted" style="display:none;margin:4px 0 0">Stores data locally in <code>site/storage/dev.sqlite</code> — zero external database required.</p>
      {$backportHtml}
    </div>
    <button type="submit">Install Milagu</button>
  </form>
</div>
<script src="/install.js" defer></script>
</body>
</html>
HTML;
    }

    private function renderSuccess(string $siteName, string $deploySecret, string $adminEmail): string
    {
        $name = self::e($siteName);
        $secret = self::e($deploySecret);
        $email = self::e($adminEmail);
        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Milagu Installed</title>
<style>
  body{font-family:system-ui,-apple-system,sans-serif;background:#0f172a;color:#e2e8f0;margin:0;padding:48px 16px}
  .card{max-width:620px;margin:0 auto;background:#1e293b;border:1px solid #334155;border-radius:10px;padding:24px}
  code{background:#020617;padding:8px 10px;display:block;border-radius:6px;word-break:break-all;color:#38bdf8;margin:8px 0 16px}
  .inline-code{display:inline;padding:2px 6px;margin:0}
  a.btn{display:inline-block;background:#0ea5e9;color:#082f49;text-decoration:none;padding:9px 16px;border-radius:6px;font-weight:700;margin-right:10px}
</style>
</head>
<body>
<div class="card">
  <h1>{$name} is live</h1>
  <p>Installer is now locked. Sign in with <strong>{$email}</strong>.</p>
  <p><strong>Save your Deploy Secret once</strong> (add it as <code class="inline-code">MILAGU_DEPLOY_SECRET</code> in GitHub Actions alongside <code class="inline-code">MILAGU_DEPLOY_URL</code> for zero-cPanel deploys to <code class="inline-code">/_milagu/deploy</code>):</p>
  <code>{$secret}</code>
  <a class="btn" href="/admin">Open Admin</a>
  <a class="btn" href="/" style="background:#334155;color:#f8fafc">View Site</a>
</div>
</body>
</html>
HTML;
    }

    private static function e(mixed $val): string
    {
        return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
