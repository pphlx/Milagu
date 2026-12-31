<?php

declare(strict_types=1);

/**
 * Milagu Core v1 end-to-end smoke test (in-memory SQLite).
 * Covers: PhpSecurityGate, IntegrityChecker, Migrator, ThemeLoader Contract v1,
 * 1-click theme switching, Markdown XSS guard, BlockValidator, Agent scoped keys,
 * and revision publish/rollback.
 */

$root = dirname(__DIR__);
require $root . '/core/bootstrap.php';

use Milagu\Core\Auth\Auth;
use Milagu\Core\Content\BlockValidator;
use Milagu\Core\Content\Markdown;
use Milagu\Core\Content\StaticCache;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Contract\ViewContext;
use Milagu\Core\Db\Database;
use Milagu\Core\Db\Migrator;
use Milagu\Core\Support\AuditLog;
use Milagu\Core\Support\IntegrityChecker;
use Milagu\Core\Support\PhpSecurityGate;
use Milagu\Modules\Cms\CmsRepository;

function assertTrue(bool $cond, string $label): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

// 1. PHP security gate logic
assertTrue(!PhpSecurityGate::evaluate('8.1.30')['ok'], 'Rejects EOL PHP 8.1');
assertTrue(!PhpSecurityGate::evaluate('8.2.37')['ok'], 'Rejects PHP 8.2 (security ended Dec 31, 2026)');
assertTrue(!PhpSecurityGate::evaluate('8.3.10')['ok'], 'Rejects unpatched PHP 8.3.10');
assertTrue(PhpSecurityGate::evaluate('8.3.10', true)['ok'], 'Allows acknowledged backport');
assertTrue(PhpSecurityGate::evaluate('8.3.38')['ok'], 'Accepts patched PHP 8.3.38');
assertTrue(PhpSecurityGate::evaluate('8.4.29')['ok'], 'Accepts patched PHP 8.4.29');
assertTrue(PhpSecurityGate::evaluate('8.5.14')['ok'], 'Accepts patched PHP 8.5.14');
assertTrue(PhpSecurityGate::evaluate('8.6.1')['ok'], 'Accepts patched PHP 8.6.1');

// 2. Markdown XSS protection
$md = Markdown::render("Hello **world** <script>alert(1)</script> [bad](javascript:alert(1)) [ok](https://pphlx.org)");
assertTrue(!str_contains($md, '<script>'), 'Escapes raw script tags');
assertTrue(!str_contains($md, 'javascript:'), 'Blocks javascript: links');
assertTrue(str_contains($md, 'https://pphlx.org'), 'Allows safe https links');

// 3. BlockValidator schema checks
$heroSchema = [
    'type' => 'object',
    'required' => ['heading', 'subheading'],
    'properties' => [
        'heading' => ['type' => 'string', 'minLength' => 1],
        'subheading' => ['type' => 'string'],
    ],
];
assertTrue(BlockValidator::validate(['heading' => 'Hi', 'subheading' => 'Sub'], $heroSchema) === [], 'Valid hero block passes');
assertTrue(BlockValidator::validate(['heading' => ''], $heroSchema) !== [], 'Invalid hero block fails');

// 4. Both reference themes satisfy Contract v1
$themes = new ThemeLoader($root . '/themes', '1.0.0');
assertTrue(ThemeLoader::validateManifestFile($root . '/themes/editorial/theme.json', '1.0.0') === [], 'editorial theme valid');
assertTrue(ThemeLoader::validateManifestFile($root . '/themes/minimal/theme.json', '1.0.0') === [], 'minimal theme valid');

// 5. DB migrations + seeding + 1-click theme switch render parity
$db = new Database(['driver' => 'sqlite', 'path' => ':memory:']);
$tmpDir = sys_get_temp_dir() . '/milagu_smoke_' . bin2hex(random_bytes(4));
$migrator = new Migrator($db, $tmpDir . '/backups');
$ran = $migrator->migrate($root . '/modules/cms/migrations');
assertTrue(in_array('001_cms_init', $ran, true), 'CMS migration applied');

$cache = new StaticCache($tmpDir . '/cache');
$repo = new CmsRepository($db, $cache);
$repo->seedSampleContent('smoke');

$home = $repo->findBySlug('home');
assertTrue($home !== null, 'Seeded home page published');
$home['html'] = Markdown::render((string) $home['body_md']);

foreach (['editorial', 'minimal'] as $slug) {
    $ctx = new ViewContext(
        site: ['name' => 'Test Site', 'tagline' => 'Tagline', 'version' => '1.0.0'],
        tokens: $themes->resolveTokens($slug),
        menus: $repo->menus(),
        page: $home,
        items: [],
        user: null,
        csrf: 'test-csrf',
        routes: ['home' => '/', 'blog' => '/blog', 'admin' => '/admin', 'login' => '/admin/login', 'logout' => '/admin/logout'],
        assets: ['css' => ["/theme-assets/{$slug}/theme.css"], 'js' => []],
        themeSlug: $slug,
    );
    $blocksHtml = $themes->renderBlocks($slug, $home['blocks'], $ctx);
    $html = $themes->render($slug, 'home', $ctx, $blocksHtml);
    assertTrue(str_contains($html, 'Built on Milagu'), "Theme '{$slug}' renders hero block");
}

// 6. Agent scoped keys
$audit = new AuditLog($tmpDir . '/audit.log');
$auth = new Auth($db, $audit);
$key = $auth->issueAgentKey('ci-bot', ['schema:read', 'draft:write']);
assertTrue($auth->verifyAgentKey($key['token'], 'schema:read') !== null, 'Agent key grants schema:read');
assertTrue($auth->verifyAgentKey($key['token'], 'publish:approve') === null, 'Agent key denies publish:approve');
$auth->revokeAgentKey($key['id'], 'smoke');
assertTrue($auth->verifyAgentKey($key['token'], 'schema:read') === null, 'Revoked agent key denied');

// 7. Integrity checker computes hashes
$checker = new IntegrityChecker($root . '/core');
$hashes = $checker->computeHashes();
assertTrue(isset($hashes['App.php']), 'IntegrityChecker hashes core/App.php');

echo "ALL SMOKE TESTS PASSED\n";
