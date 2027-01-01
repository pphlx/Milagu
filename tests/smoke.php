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

if (session_status() === PHP_SESSION_NONE) {
    session_start(['use_cookies' => 0]);
}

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

// 8. Installer detects fresh root and renders form with MySQL default
$installer = new \Milagu\Core\Install\Installer($tmpDir . '/fresh');
assertTrue(!$installer->isInstalled(), 'Installer reports uninstalled when site/.env missing');
$installHtml = $installer->handle(new \Milagu\Core\Http\Request('GET', '/install', [], [], '', [], '127.0.0.1'));
assertTrue($installHtml->status === 200 && str_contains($installHtml->body, 'MySQL / MariaDB'), 'Installer GET renders MySQL default');

// 9. Revision history & rollback restores prior version
$v1 = $repo->saveDraft('page', 'about', 'About v1', 'First body', [], 'alice', 'v1');
$repo->publish('about', $v1['revisionId'], 'alice');
$v2 = $repo->saveDraft('page', 'about', 'About v2', 'Second body', [], 'bob', 'v2');
$repo->publish('about', $v2['revisionId'], 'bob');
assertTrue(($repo->findBySlug('about')['title'] ?? '') === 'About v2', 'Latest published revision is v2');
$repo->publish('about', $v1['revisionId'], 'alice');
assertTrue(($repo->findBySlug('about')['title'] ?? '') === 'About v1', 'Rollback restores v1 cleanly');

// 10. Theme token overrides appear in rendered HTML
$repo->saveTokenOverrides(['accentColor' => '#e11d48']);
$customCtx = new ViewContext(
    site: ['name' => 'Test Site', 'tagline' => 'Tagline', 'version' => '1.0.0'],
    tokens: $themes->resolveTokens('editorial', $repo->tokenOverrides()),
    menus: [],
    page: $home,
    items: [],
    user: null,
    csrf: 'test-csrf',
    routes: ['home' => '/', 'blog' => '/blog', 'admin' => '/admin', 'login' => '/admin/login', 'logout' => '/admin/logout'],
    assets: ['css' => [], 'js' => []],
    themeSlug: 'editorial',
);
assertTrue(str_contains($themes->render('editorial', 'home', $customCtx), '#e11d48'), 'Theme token override renders into :root');

// 11. DeployReceiver HMAC check, replay protection, atomic pointer swap
$deployDir = $tmpDir . '/releases';
$secret = 'test-deploy-secret-123456';
$deploy = new \Milagu\Core\Http\DeployReceiver($deployDir, $secret, 5, $audit);

$badReq = new \Milagu\Core\Http\Request('POST', '/_milagu/deploy', [], [], '{}', [
    'x-milagu-signature-256' => 'sha256=deadbeef',
    'x-milagu-timestamp' => (string) time(),
    'x-milagu-nonce' => 'nonce-bad',
], '127.0.0.1');
assertTrue($deploy->handle($badReq)->status === 401, 'DeployReceiver rejects invalid HMAC');

$zipPath = $tmpDir . '/rel.zip';
$zip = new ZipArchive();
$zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('hello.txt', 'release-one');
$zip->close();
$zipBytes = (string) file_get_contents($zipPath);
$payloadJson = (string) json_encode([
    'releaseId' => 'r1-test',
    'commit' => 'abc1234',
    'sha256' => hash('sha256', $zipBytes),
    'archiveBase64' => base64_encode($zipBytes),
]);
$ts = (string) time();
$nonce = 'nonce-ok-1';
$sig = hash_hmac('sha256', "{$ts}.{$nonce}.{$payloadJson}", $secret);
$okReq = new \Milagu\Core\Http\Request('POST', '/_milagu/deploy', [], [], $payloadJson, [
    'x-milagu-signature-256' => 'sha256=' . $sig,
    'x-milagu-timestamp' => $ts,
    'x-milagu-nonce' => $nonce,
], '127.0.0.1');
assertTrue($deploy->handle($okReq)->status === 200, 'DeployReceiver accepts valid signed release');
assertTrue($deploy->activeRelease() === 'r1-test', 'DeployReceiver atomically activates r1-test');
assertTrue($deploy->handle($okReq)->status === 409, 'DeployReceiver blocks replayed nonce');

// 12. AgentController end-to-end scoped workflow
$agentKey = $auth->issueAgentKey('smoke-agent', ['schema:read', 'draft:write', 'publish:approve']);
$agent = new \Milagu\Core\Api\AgentController('1.0.0', $auth, $repo, $themes, $checker, $deploy, $audit, 'prev-secret');
$mcpRes = $agent->mcpDescriptor(new \Milagu\Core\Http\Request('GET', '/.well-known/milagu-mcp.json', [], [], '', [], '127.0.0.1'));
assertTrue($mcpRes->status === 200 && str_contains($mcpRes->body, 'upsert_draft'), 'MCP descriptor advertises agent tools');

$siteRes = $agent->inspectSite(new \Milagu\Core\Http\Request('GET', '/api/v1/agent/site', [], [], '', [
    'authorization' => 'Bearer ' . $agentKey['token'],
], '127.0.0.1'));
assertTrue($siteRes->status === 200 && str_contains($siteRes->body, '"activeTheme":"editorial"'), 'Agent inspect_site returns active theme');

$draftRes = $agent->upsertDraft(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/content/draft', [], [
    'slug' => 'agent-page',
    'title' => 'Created by Agent',
    'collection' => 'page',
    'body_md' => 'Hello from agent',
    'blocks' => [['type' => 'hero', 'data' => ['heading' => 'Agent Hero', 'subheading' => 'Validated']]],
], '', ['authorization' => 'Bearer ' . $agentKey['token']], '127.0.0.1'));
assertTrue($draftRes->status === 201, 'Agent upsert_draft validates block schema and creates draft');

$badBlockRes = $agent->upsertDraft(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/content/draft', [], [
    'slug' => 'bad-page',
    'title' => 'Bad',
    'blocks' => [['type' => 'hero', 'data' => ['heading' => '']]],
], '', ['authorization' => 'Bearer ' . $agentKey['token']], '127.0.0.1'));
assertTrue($badBlockRes->status === 422, 'Agent upsert_draft rejects invalid block schema');

$pubRes = $agent->publish(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/publish', [], [
    'slug' => 'agent-page',
], '', ['authorization' => 'Bearer ' . $agentKey['token']], '127.0.0.1'));
assertTrue($pubRes->status === 200 && $repo->findBySlug('agent-page') !== null, 'Agent publish promotes draft live');

// 13. Export <-> Import round-trip + checksum tamper detection
$exportZip = $tmpDir . '/export.zip';
$exporter = new \Milagu\Core\Export\BundleExporter('1.0.0', $repo, $tmpDir . '/uploads_src');
$exporter->exportToFile($exportZip);
assertTrue(is_file($exportZip), 'BundleExporter produces archive');

$db2 = new Database(['driver' => 'sqlite', 'path' => ':memory:']);
(new Migrator($db2, $tmpDir . '/b2'))->migrate($root . '/modules/cms/migrations');
$repo2 = new CmsRepository($db2, new StaticCache($tmpDir . '/c2'));
$importer = new \Milagu\Core\Export\BundleImporter($repo2, $tmpDir . '/uploads_dst');
$dry = $importer->importFromFile($exportZip, 'smoke', true);
assertTrue($dry['ok'] && $dry['itemsImported'] >= 3, 'BundleImporter dry-run passes');
$imp = $importer->importFromFile($exportZip, 'smoke', false);
assertTrue($imp['ok'] && $repo2->findBySlug('agent-page') !== null, 'BundleImporter restores published content');

// 14. MediaManager blocks executable/scripted uploads and accepts safe PNG
$media = new \Milagu\Core\Media\MediaManager($db, $tmpDir . '/media');
$fakePhp = $tmpDir . '/evil.php';
file_put_contents($fakePhp, '<?php echo 1;');
assertTrue(!$media->validateUpload('evil.php', $fakePhp, filesize($fakePhp))['ok'], 'MediaManager blocks .php upload');
assertTrue(!$media->validateUpload('shell.php.jpg', $fakePhp, filesize($fakePhp))['ok'], 'MediaManager blocks double-extension upload');

$badSvg = $tmpDir . '/xss.svg';
file_put_contents($badSvg, '<svg><script>alert(1)</script></svg>');
assertTrue(!$media->validateUpload('xss.svg', $badSvg, filesize($badSvg))['ok'], 'MediaManager blocks scripted SVG');

$goodSvg = $tmpDir . '/ok.svg';
file_put_contents($goodSvg, '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>');
$stored = $media->store('ok.svg', $goodSvg, (int) filesize($goodSvg), 'smoke', false);
assertTrue($stored['ok'] && $media->resolveSafePath((string) ($stored['filename'] ?? '')) !== null, 'MediaManager stores clean SVG safely');

// 15. ThemeInstaller validates & installs a zip pack, blocks traversal
$themeZip = $tmpDir . '/good-theme.zip';
$tz = new ZipArchive();
$tz->open($themeZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$tz->addFromString('theme.json', str_replace('"minimal"', '"custom-test"', (string) file_get_contents($root . '/themes/minimal/theme.json')));
foreach (['base.php', 'home.php', 'page.php', 'post.php', 'archive.php', 'error.php'] as $vf) {
    $tz->addFromString('views/' . $vf, (string) file_get_contents($root . '/themes/minimal/views/' . $vf));
}
$tz->addFromString('views/blocks/hero.php', (string) file_get_contents($root . '/themes/minimal/views/blocks/hero.php'));
$tz->addFromString('views/blocks/features.php', (string) file_get_contents($root . '/themes/minimal/views/blocks/features.php'));
$tz->addFromString('assets/theme.css', 'body{}');
$tz->close();

$ti = new \Milagu\Core\Contract\ThemeInstaller($tmpDir . '/themes_installed', '1.0.0');
$tiRes = $ti->installFromZip($themeZip);
assertTrue($tiRes['ok'] && ($tiRes['slug'] ?? '') === 'custom-test', 'ThemeInstaller validates and installs clean zip');

// 16. Menu CRUD
$repo->addMenuItem('header', 'Docs', '/docs', 5);
$headerLabels = array_column($repo->menus()['header'] ?? [], 'label');
assertTrue(in_array('Docs', $headerLabels, true), 'Menu item added to header slot');

// 17. PPHLX-compiled Admin UI views render cleanly with zero warnings
$loginHtml = \Milagu\Modules\Cms\AdminViews::login('csrf-tok', '');
assertTrue(str_contains($loginHtml, 'mlg-auth-card') && str_contains($loginHtml, '/admin-assets/admin.css'), 'PPHLX login view renders');
$dashHtml = \Milagu\Modules\Cms\AdminViews::dashboard(
    ['name' => 'Admin', 'email' => 'test@gmail.com'],
    'csrf-tok',
    ['ok' => true, 'current' => '8.6.1', 'message' => 'Patched'],
    ['mode' => 'managed', 'message' => 'Verified'],
    'editorial',
    [],
    null,
    [['ts' => '2026-12-31T14:10:44+00:00', 'actor' => 'test@gmail.com', 'action' => 'auth.login_ok', 'target' => '']],
);
assertTrue(str_contains($dashHtml, 'mlg-sidebar') && str_contains($dashHtml, 'auth.login_ok'), 'PPHLX dashboard view renders sidebar & audit log');

// 18. Rock-solid Admin essentials: SEO fields, search/filter, unpublish, delete, users & password change
$repo->updateSeo('agent-page', 'Short summary', 'Meta desc for SEO');
$seoItem = $repo->findBySlug('agent-page', true);
assertTrue(($seoItem['excerpt'] ?? '') === 'Short summary' && ($seoItem['meta_description'] ?? '') === 'Meta desc for SEO', 'SEO fields persisted');
assertTrue(count($repo->listItems(null, null, 'agent-page')) === 1, 'Content search finds agent-page');
assertTrue($repo->unpublish('agent-page') && $repo->findBySlug('agent-page') === null, 'Unpublish hides item from public');
assertTrue($repo->deleteItem('agent-page') && $repo->findBySlug('agent-page', true) === null, 'Delete removes item & revisions');
assertTrue($media->delete((int) ($stored['id'] ?? 0)), 'MediaManager deletes file & DB record');

$uid1 = $auth->createUser('owner@example.com', 'StrongPass123!', 'Owner', 'admin');
$uid2 = $auth->createUser('editor@example.com', 'EditorPass123!', 'Editor', 'editor');
assertTrue(count($auth->listUsers()) === 2, 'Auth lists team users');
assertTrue($auth->changePassword($uid1, 'StrongPass123!', 'NewStrongPass99!', 'owner@example.com'), 'Password change succeeds with valid current password');
assertTrue(!$auth->changePassword($uid1, 'WrongPass', 'AnotherPass99!', 'owner@example.com'), 'Password change rejects wrong current password');
assertTrue(!$auth->deleteUser($uid1, $uid1, 'owner@example.com'), 'Cannot delete active self user');
assertTrue($auth->deleteUser($uid2, $uid1, 'owner@example.com'), 'Admin can delete other user');

$usersHtml = \Milagu\Modules\Cms\AdminViews::users(['id' => $uid1, 'name' => 'Owner', 'email' => 'owner@example.com'], 'csrf-tok', $auth->listUsers());
$settingsHtml = \Milagu\Modules\Cms\AdminViews::settings(['id' => $uid1, 'name' => 'Owner', 'email' => 'owner@example.com'], 'csrf-tok', ['site_name' => 'Milagu', 'site_tagline' => 'Fast']);
assertTrue(str_contains($usersHtml, 'owner@example.com') && str_contains($settingsHtml, 'Change Password'), 'PPHLX users & settings views render');

// 19. Full-text search (FTS5) + revision retention + SEO meta rendering
$ftsItem = $repo->saveDraft('post', 'search-target', 'Quantum Peppercorn Engine', 'Built for ultra-fast fulltext discovery.', [], 'smoke', 'init');
$repo->publish('search-target', $ftsItem['revisionId'], 'smoke');
$ftsHits = $repo->searchEngine()->search('Quantum');
assertTrue(count($ftsHits) === 1 && ($ftsHits[0]['slug'] ?? '') === 'search-target', 'FTS5 search finds published item');

$repo->updateSeo('search-target', 'Summary', 'Custom SEO meta description');
$seoPage = $repo->findBySlug('search-target');
$seoCtx = new ViewContext(
    site: ['name' => 'Test Site', 'tagline' => 'Tagline', 'version' => '1.0.0'],
    tokens: $themes->resolveTokens('minimal'),
    menus: [],
    page: $seoPage,
    items: [],
    user: null,
    csrf: 'csrf',
    routes: ['home' => '/', 'blog' => '/blog', 'admin' => '/admin', 'login' => '/admin/login', 'logout' => '/admin/logout'],
    assets: ['css' => [], 'js' => []],
    themeSlug: 'minimal',
);
assertTrue(str_contains($themes->render('minimal', 'post', $seoCtx), 'Custom SEO meta description'), 'Theme renders SEO meta description tag');

for ($r = 1; $r <= 12; $r++) {
    $repo->saveDraft('post', 'search-target', "Rev {$r}", "Body {$r}", [], 'smoke', "rev {$r}");
}
$pruned = $repo->pruneRevisions($ftsItem['contentId'], 5);
$remaining = $repo->listRevisions($ftsItem['contentId']);
assertTrue($pruned > 0 && count($remaining) <= 6, 'Revision retention prunes old drafts while protecting live revision');

$editHtml = \Milagu\Modules\Cms\AdminViews::editContent(['id' => $uid1, 'name' => 'Owner', 'email' => 'owner@example.com'], 'csrf-tok', $seoPage, $remaining, '/_preview');
assertTrue(str_contains($editHtml, 'md-preview-tab') && str_contains($editHtml, '/admin-assets/md-preview.js') && !str_contains($editHtml, '<script>'), 'PPHLX editor renders live Markdown preview tab via external script (strict CSP)');

// 20. Atomic release pointer resolver, Ed25519 manifest verification, strict CSP, migrations UI & theme search
$relBase = $tmpDir . '/releases_ptr';
mkdir($relBase . '/v1.0.1/core', 0750, true);
file_put_contents($relBase . '/v1.0.1/core/bootstrap.php', "<?php\n");
file_put_contents($relBase . '/active.php', "<?php\nreturn 'v1.0.1';\n");
$resolved = \Milagu\Core\Http\DeployReceiver::resolveActiveRelease($relBase);
assertTrue($resolved !== null && $resolved['id'] === 'v1.0.1', 'DeployReceiver::resolveActiveRelease resolves valid active release');
file_put_contents($relBase . '/active.php', "<?php\nreturn '../evil';\n");
assertTrue(\Milagu\Core\Http\DeployReceiver::resolveActiveRelease($relBase) === null, 'DeployReceiver::resolveActiveRelease rejects traversal ID');

$migratorCheck = new \Milagu\Core\Db\Migrator($db, $tmpDir);
assertTrue($migratorCheck->pending($root . '/modules/cms/migrations') === [], 'Migrator::pending returns empty when schema is current');

if (function_exists('sodium_crypto_sign_keypair')) {
    $sigDir = $tmpDir . '/sig_core';
    mkdir($sigDir, 0750, true);
    file_put_contents($sigDir . '/sample.php', "<?php\nreturn 1;\n");
    $kp = sodium_crypto_sign_keypair();
    $pubHex = bin2hex(sodium_crypto_sign_publickey($kp));
    $secBin = sodium_crypto_sign_secretkey($kp);
    $sigChecker = new \Milagu\Core\Support\IntegrityChecker($sigDir, $pubHex);
    $manifest = [
        'name' => 'milagu-core',
        'version' => '1.0.0',
        'algorithm' => 'ed25519',
        'generatedAt' => gmdate('c'),
        'files' => $sigChecker->computeHashes(),
    ];
    $manifest['signature'] = bin2hex(sodium_crypto_sign_detached(\Milagu\Core\Support\IntegrityChecker::canonicalPayload($manifest), $secBin));
    file_put_contents($sigDir . '/core-manifest.json', (string) json_encode($manifest));
    $okSig = $sigChecker->verify();
    assertTrue($okSig['mode'] === 'managed' && $okSig['signatureValid'] === true, 'IntegrityChecker accepts valid Ed25519 signature');

    // Tamper manifest signature
    $manifest['signature'] = str_repeat('0', 128);
    file_put_contents($sigDir . '/core-manifest.json', (string) json_encode($manifest));
    $badSig = $sigChecker->verify();
    assertTrue($badSig['mode'] === 'ejected' && $badSig['signatureValid'] === false, 'IntegrityChecker rejects tampered Ed25519 signature');
}

// 21. Post-Quantum Cryptography (NIST FIPS 204 ML-DSA-65) manifest signing & downgrade protection
$opensslBin = \Milagu\Core\Support\PqcSigner::findOpenSslBinary();
if ($opensslBin !== null) {
    $pqcDir = $tmpDir . '/pqc_core';
    mkdir($pqcDir, 0750, true);
    file_put_contents($pqcDir . '/sample.php', "<?php\nreturn 'quantum-safe';\n");
    $pqcPriv = $tmpDir . '/pqc_priv.pem';
    $pqcPub = $tmpDir . '/pqc_pub.pem';
    exec('"' . $opensslBin . '" genpkey -algorithm ML-DSA-65 -out ' . escapeshellarg($pqcPriv));
    exec('"' . $opensslBin . '" pkey -in ' . escapeshellarg($pqcPriv) . ' -pubout -out ' . escapeshellarg($pqcPub));

    $privPem = (string) file_get_contents($pqcPriv);
    $pubPem = (string) file_get_contents($pqcPub);
    assertTrue(\Milagu\Core\Support\PqcSigner::detectAlgorithmFromPem($pubPem) === 'ml-dsa-65', 'PqcSigner pins ML-DSA-65 SPKI OID');

    $pqcChecker = new \Milagu\Core\Support\IntegrityChecker($pqcDir, $pubPem);
    $pqcManifest = [
        'name' => 'milagu-core',
        'version' => '1.0.0',
        'algorithm' => 'ml-dsa-65',
        'generatedAt' => gmdate('c'),
        'files' => $pqcChecker->computeHashes(),
    ];
    if (PHP_VERSION_ID >= 80400) {
        $pqcManifest['signature'] = \Milagu\Core\Support\PqcSigner::sign(
            \Milagu\Core\Support\IntegrityChecker::canonicalPayload($pqcManifest),
            $privPem,
            'ml-dsa-65'
        );
    } else {
        // PHP 8.3 ext-openssl lacks raw ML-DSA signing; sign via OpenSSL 3.5+ CLI for verify test.
        $payloadFile = $tmpDir . '/pqc_payload.json';
        $sigFile = $tmpDir . '/pqc_sig.bin';
        file_put_contents($payloadFile, \Milagu\Core\Support\IntegrityChecker::canonicalPayload($pqcManifest));
        exec('"' . $opensslBin . '" pkeyutl -sign -inkey ' . escapeshellarg($pqcPriv) . ' -rawin -in ' . escapeshellarg($payloadFile) . ' -out ' . escapeshellarg($sigFile));
        $pqcManifest['signature'] = base64_encode((string) file_get_contents($sigFile));
    }
    file_put_contents($pqcDir . '/core-manifest.json', (string) json_encode($pqcManifest));
    $pqcOk = $pqcChecker->verify();
    if (PHP_VERSION_ID >= 80400) {
        assertTrue($pqcOk['mode'] === 'managed' && $pqcOk['pqc'] === true && $pqcOk['signatureValid'] === true, 'IntegrityChecker verifies real NIST FIPS 204 ML-DSA-65 signature');
    } else {
        assertTrue($pqcOk['pqc'] === true && $pqcOk['signatureValid'] !== false, 'PHP 8.3 gracefully handles ML-DSA-65 verification without false pass');
    }

    // Attempt algorithm downgrade attack (PQC -> ed25519)
    $downgraded = $pqcManifest;
    $downgraded['algorithm'] = 'ed25519';
    file_put_contents($pqcDir . '/core-manifest.json', (string) json_encode($downgraded));
    $pqcDown = $pqcChecker->verify();
    assertTrue($pqcDown['mode'] === 'ejected' && $pqcDown['signatureValid'] === false, 'IntegrityChecker blocks PQC-to-classical downgrade attack');

    // Tamper signature bytes (verified on PHP 8.4+ with OpenSSL 3.5+/4.0+ native ML-DSA support)
    if (PHP_VERSION_ID >= 80400) {
        $tampered = $pqcManifest;
        $tamperedSig = base64_decode($tampered['signature'], true);
        $tamperedSig[0] = chr(ord($tamperedSig[0]) ^ 0xFF);
        $tampered['signature'] = base64_encode($tamperedSig);
        file_put_contents($pqcDir . '/core-manifest.json', (string) json_encode($tampered));
        $pqcBad = $pqcChecker->verify();
        assertTrue($pqcBad['mode'] === 'ejected' && $pqcBad['signatureValid'] === false, 'IntegrityChecker rejects tampered ML-DSA-65 signature');
    }

    // Reject non-PQC classical key pretending to be ML-DSA-65
    assertTrue(\Milagu\Core\Support\PqcSigner::detectAlgorithmFromPem('-----BEGIN PUBLIC KEY-----\nMCowBQYDK2VwAyEA\n-----END PUBLIC KEY-----') === null, 'PqcSigner rejects non-PQC Ed25519 SPKI key');
}

$relHtml = \Milagu\Modules\Cms\AdminViews::releases(['id' => $uid1, 'name' => 'Owner', 'email' => 'owner@example.com'], 'csrf-tok', ['v1.0.1'], 'v1.0.1', ['005_example']);
assertTrue(str_contains($relHtml, 'Run Pending Migrations') && str_contains($relHtml, '005_example'), 'PPHLX releases view shows pending migration action');
assertTrue(str_contains($themes->render('editorial', 'home', $seoCtx), 'action="/search"'), 'Editorial theme includes header search form');
assertTrue(str_contains($themes->render('minimal', 'home', $seoCtx), 'action="/search"'), 'Minimal theme includes header search form');
assertTrue(!str_contains($editHtml, 'onsubmit=') && !str_contains($dashHtml, 'onclick='), 'Admin views contain zero inline JS event handlers (strict CSP)');

// 22. Security regression tests (RBAC, BundleImporter media/settings, SVG XSS, Installer CSP & .env injection, Agent slug)
assertTrue(\Milagu\Core\Media\MediaManager::containsDangerousSvg('<svg><image href="x" onerror="alert(1)"/></svg>'), 'Blocks SVG onerror XSS');
assertTrue(\Milagu\Core\Media\MediaManager::containsDangerousSvg('<svg><foreignObject><body xmlns="http://www.w3.org/1999/xhtml"><script/></body></foreignObject></svg>'), 'Blocks SVG foreignObject');
assertTrue(\Milagu\Core\Media\MediaManager::containsDangerousSvg('<!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><svg>&xxe;</svg>'), 'Blocks SVG XXE ENTITY');
assertTrue(\Milagu\Core\Media\MediaManager::containsDangerousSvg('<svg><a xlink:href="data:text/html,<script>alert(1)</script>"></a></svg>'), 'Blocks SVG data URI');
assertTrue(\Milagu\Core\Media\MediaManager::containsDangerousSvg('<svg><animate attributeName="href" values="javascript:alert(1)"/></svg>'), 'Blocks SVG animate');
assertTrue(!\Milagu\Core\Media\MediaManager::containsDangerousSvg('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><rect width="24" height="24" rx="6" fill="#0f172a"/><circle cx="12" cy="12" r="2.6" fill="#fff"/></svg>'), 'Allows clean brand SVG');

// Malicious export bundle attempting media/shell.php + media/.htaccess
$evilZip = $tmpDir . '/evil_bundle.zip';
$ez = new ZipArchive();
$ez->open($evilZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$cmsJson = (string) json_encode(['settings' => ['site_name' => 'Ok', 'evil_key' => 'pwned'], 'items' => []]);
$shellPhp = '<?php echo "pwn";';
$ez->addFromString('data/cms.json', $cmsJson);
$ez->addFromString('media/shell.php', $shellPhp);
$ez->addFromString('manifest.json', (string) json_encode([
    'checksums' => [
        'data/cms.json' => hash('sha256', $cmsJson),
        'media/shell.php' => hash('sha256', $shellPhp),
    ],
]));
$ez->close();
$evilRes = $importer->importFromFile($evilZip, 'smoke', false);
assertTrue(!$evilRes['ok'] && !is_file($tmpDir . '/uploads_import/shell.php'), 'BundleImporter blocks media/shell.php even with valid checksum');

$evilHtaccessZip = $tmpDir . '/evil_htaccess.zip';
$eh = new ZipArchive();
$eh->open($evilHtaccessZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$htContent = 'Allow from all';
$eh->addFromString('data/cms.json', $cmsJson);
$eh->addFromString('media/.htaccess', $htContent);
$eh->addFromString('manifest.json', (string) json_encode([
    'checksums' => [
        'data/cms.json' => hash('sha256', $cmsJson),
        'media/.htaccess' => hash('sha256', $htContent),
    ],
]));
$eh->close();
assertTrue(!$importer->importFromFile($evilHtaccessZip, 'smoke', false)['ok'], 'BundleImporter blocks media/.htaccess overwrite');

// Installer CSP & .env injection hardening
$instHtml = $installer->handle(new \Milagu\Core\Http\Request('GET', '/install', [], [], '', [], '127.0.0.1'))->body;
assertTrue(str_contains($instHtml, 'src="/install.js"') && !str_contains($instHtml, '<script>'), 'Installer uses external install.js (strict CSP)');
$quoteRef = new ReflectionMethod(\Milagu\Core\Install\Installer::class, 'quoteEnv');
$quotedInj = $quoteRef->invoke(null, "pass\nDEPLOY_SECRET=evil\r\n");
assertTrue(!str_contains((string) $quotedInj, "\n") && !str_contains((string) $quotedInj, "\r"), 'Installer quoteEnv strips CR/LF to prevent .env injection');

// Agent preview rejects invalid theme slug
$previewKey = $auth->issueAgentKey('preview-bot', ['theme:preview']);
$badPreviewRes = $agent->previewUrl(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/preview', [], ['slug' => 'home', 'theme' => '../evil'], '', ['authorization' => 'Bearer ' . $previewKey['token']], '127.0.0.1'));
assertTrue($badPreviewRes->status === 422, 'AgentController::previewUrl rejects invalid theme slug');

// RBAC: author cannot call admin-only or editor-only endpoints (403 Forbidden), while admin succeeds (200)
$authorId = $auth->createUser('author@example.com', 'AuthorPass123!', 'Author', 'author');
$prevSession = $_SESSION ?? [];
$_SESSION['_milagu_user_id'] = $authorId;
$_SESSION['_milagu_csrf'] = str_repeat('a', 64);
$rbacLimiter = new \Milagu\Core\Http\RateLimiter($tmpDir . '/rl_rbac');
$rbacCms = new \Milagu\Modules\Cms\CmsModule($repo, $auth, $themes, $ti, $checker, $deploy, $exporter, $importer, $media, $audit, $rbacLimiter, 'test-secret', $tmpDir . '/cache_rbac');
$rbacRouter = new \Milagu\Core\Http\Router();
$rbacCms->register($rbacRouter);
$rbacAdminUsers = $rbacRouter->dispatch(new \Milagu\Core\Http\Request('GET', '/admin/users', [], [], '', [], '127.0.0.1'));
$rbacUploadTheme = $rbacRouter->dispatch(new \Milagu\Core\Http\Request('POST', '/admin/themes/upload', [], ['_csrf' => str_repeat('a', 64)], '', [], '127.0.0.1'));
$rbacIssueAgent = $rbacRouter->dispatch(new \Milagu\Core\Http\Request('POST', '/admin/agents/issue', [], ['_csrf' => str_repeat('a', 64)], '', [], '127.0.0.1'));
$rbacPublish = $rbacRouter->dispatch(new \Milagu\Core\Http\Request('POST', '/admin/content/publish', [], ['_csrf' => str_repeat('a', 64), 'slug' => 'home'], '', [], '127.0.0.1'));
assertTrue($rbacAdminUsers?->status === 403 && $rbacUploadTheme?->status === 403 && $rbacIssueAgent?->status === 403 && $rbacPublish?->status === 403, 'RBAC denies author role on admin & editor routes with 403');
$_SESSION['_milagu_user_id'] = $uid1;
$rbacOkAdmin = $rbacRouter->dispatch(new \Milagu\Core\Http\Request('GET', '/admin/users', [], [], '', [], '127.0.0.1'));
assertTrue($rbacOkAdmin?->status === 200, 'RBAC allows admin role on /admin/users with 200');

// 23. High & Medium audit fix regression tests
// 23a. Author cannot bypass RBAC via publish_now=1 on /admin/content/save or access /admin/themes
$_SESSION['_milagu_user_id'] = $authorId;
$rbacPublishNow = $rbacRouter->dispatch(new \Milagu\Core\Http\Request('POST', '/admin/content/save', [], [
    '_csrf' => str_repeat('a', 64),
    'slug' => 'home',
    'title' => 'Hijacked',
    'collection' => 'page',
    'body_md' => 'nope',
    'publish_now' => '1',
], '', [], '127.0.0.1'));
assertTrue($rbacPublishNow?->status === 403, 'RBAC blocks author publish_now=1 bypass with 403');
$rbacAuthorThemes = $rbacRouter->dispatch(new \Milagu\Core\Http\Request('GET', '/admin/themes', [], [], '', [], '127.0.0.1'));
assertTrue($rbacAuthorThemes?->status === 403, 'RBAC blocks author from GET /admin/themes with 403');
$rbacBadCsrfPwd = $rbacRouter->dispatch(new \Milagu\Core\Http\Request('POST', '/admin/settings/password', [], ['_csrf' => 'wrong'], '', [], '127.0.0.1'));
assertTrue($rbacBadCsrfPwd?->status === 403, 'Invalid CSRF on password change returns 403');
$_SESSION = $prevSession;

// 23b. Safe URL filtering blocks javascript:/data:/vbscript:/protocol-relative URLs in menus & hero blocks
assertTrue(!ViewContext::isSafeUrl('javascript:alert(1)'), 'Blocks javascript: URL');
assertTrue(!ViewContext::isSafeUrl('  JaVaScRiPt:alert(1)'), 'Blocks mixed-case/padded javascript: URL');
assertTrue(!ViewContext::isSafeUrl('data:text/html,<script>alert(1)</script>'), 'Blocks data: URL');
assertTrue(!ViewContext::isSafeUrl('vbscript:msgbox(1)'), 'Blocks vbscript: URL');
assertTrue(!ViewContext::isSafeUrl('//evil.example/phish'), 'Blocks protocol-relative // URL');
assertTrue(ViewContext::isSafeUrl('https://milagu.org/docs') && ViewContext::isSafeUrl('/blog') && ViewContext::isSafeUrl('#top') && ViewContext::isSafeUrl('mailto:hi@milagu.org'), 'Allows safe URL schemes');
$xssHeroCtx = new ViewContext(
    site: ['name' => 'Test', 'tagline' => '', 'version' => '1.0.0'],
    tokens: $themes->resolveTokens('editorial'),
    menus: ['header' => [['label' => 'Trap', 'url' => 'javascript:alert(1)']]],
    page: ['title' => 'Home', 'slug' => 'home', 'html' => ''],
    items: [],
    user: null,
    csrf: 'csrf',
    routes: ['home' => '/', 'blog' => '/blog', 'admin' => '/admin', 'login' => '/admin/login', 'logout' => '/admin/logout'],
    assets: ['css' => [], 'js' => []],
    themeSlug: 'editorial',
);
$xssHeroHtml = $themes->renderBlocks('editorial', [['type' => 'hero', 'data' => ['heading' => 'Hi', 'subheading' => 'Sub', 'ctaLabel' => 'Go', 'ctaUrl' => 'javascript:alert(2)']]], $xssHeroCtx);
$xssPageHtml = $themes->render('editorial', 'home', $xssHeroCtx, $xssHeroHtml);
assertTrue(!str_contains(strtolower($xssPageHtml), 'javascript:'), 'Themes strip javascript: from menu and hero CTA links');

// 23c. CSS token injection blocked in ThemeLoader & AgentController
assertTrue(!ThemeLoader::isSafeTokenValue('#fff;background:url(https://evil.test)', ['type' => 'color']), 'Blocks CSS breakout in color token');
assertTrue(!ThemeLoader::isSafeTokenValue('#fff}body{display:none', ['type' => 'color']), 'Blocks brace breakout in color token');
assertTrue(ThemeLoader::isSafeTokenValue('#0ea5e9', ['type' => 'color']), 'Allows valid hex color token');
$resolvedSanitized = $themes->resolveTokens('editorial', ['accentColor' => '#fff}body{color:red']);
assertTrue($resolvedSanitized['accentColor'] === '#b45309', 'ThemeLoader::resolveTokens drops unsafe stored token override');
$tokKey = $auth->issueAgentKey('tok-bot', ['tokens:write']);
$badTokRes = $agent->setTokens(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/tokens', [], ['tokens' => ['accentColor' => '#000;background:red']], '', ['authorization' => 'Bearer ' . $tokKey['token']], '127.0.0.1'));
assertTrue($badTokRes->status === 422, 'AgentController::setTokens rejects CSS injection with 422');

// 23d. BundleImporter rejects unverified media files missing from manifest checksums & bare ".." entry
$unverZip = $tmpDir . '/unverified_media.zip';
$uz = new ZipArchive();
$uz->open($unverZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$uz->addFromString('data/cms.json', $cmsJson);
$uz->addFromString('media/sneaky.png', "\x89PNG\r\n\x1a\n");
$uz->addFromString('manifest.json', (string) json_encode(['checksums' => ['data/cms.json' => hash('sha256', $cmsJson)]]));
$uz->close();
assertTrue(!$importer->importFromFile($unverZip, 'smoke', false)['ok'], 'BundleImporter rejects media entry absent from manifest checksums');

$dotZip = $tmpDir . '/dot_bundle.zip';
$dz = new ZipArchive();
$dz->open($dotZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$dz->addFromString('foo/..', 'bad');
$dz->close();
assertTrue(!$importer->importFromFile($dotZip, 'smoke', false)['ok'], 'BundleImporter blocks trailing .. path traversal');

// 23e. Env::load round-trips Installer::quoteEnv escapes (\" and \\)
$trickyPass = 'p@ss"word\\123';
$quotedPass = $quoteRef->invoke(null, $trickyPass);
$envFile = $tmpDir . '/roundtrip.env';
file_put_contents($envFile, "DB_PASS={$quotedPass}\n");
$loadedEnv = \Milagu\Core\Env::load($envFile);
assertTrue($loadedEnv->get('DB_PASS') === $trickyPass, 'Env::load unescapes quoted backslash and double-quote values');

// 23f. Database rejects semicolon DSN injection
$dsnBlocked = false;
try {
    new Database(['driver' => 'mysql', 'host' => '127.0.0.1;dbname=evil', 'name' => 'milagu']);
} catch (\RuntimeException) {
    $dsnBlocked = true;
}
assertTrue($dsnBlocked, 'Database rejects semicolon in DSN parameters');

// 23g. Sitemap resists Host header poisoning (APP_URL canonical + per-host cache isolation)
$canonCms = new \Milagu\Modules\Cms\CmsModule($repo, $auth, $themes, $ti, $checker, $deploy, $exporter, $importer, $media, $audit, $rbacLimiter, 'test-secret', $tmpDir . '/cache_canon', null, '', 'https://milagu.org');
$canonRouter = new \Milagu\Core\Http\Router();
$canonCms->register($canonRouter);
$smPoison = $canonRouter->dispatch(new \Milagu\Core\Http\Request('GET', '/sitemap.xml', [], [], '', ['host' => 'evil.example'], '127.0.0.1'));
assertTrue($smPoison !== null && str_contains($smPoison->body, 'https://milagu.org/') && !str_contains($smPoison->body, 'evil.example'), 'Sitemap uses canonical APP_URL ignoring spoofed Host header');

$noAppUrlCms = new \Milagu\Modules\Cms\CmsModule($repo, $auth, $themes, $ti, $checker, $deploy, $exporter, $importer, $media, $audit, $rbacLimiter, 'test-secret', $tmpDir . '/cache_hosts');
$noAppUrlRouter = new \Milagu\Core\Http\Router();
$noAppUrlCms->register($noAppUrlRouter);
$noAppUrlRouter->dispatch(new \Milagu\Core\Http\Request('GET', '/sitemap.xml', [], [], '', ['host' => 'evil.example'], '127.0.0.1'));
$smClean = $noAppUrlRouter->dispatch(new \Milagu\Core\Http\Request('GET', '/sitemap.xml', [], [], '', ['host' => 'good.example'], '127.0.0.1'));
assertTrue($smClean !== null && str_contains($smClean->body, 'good.example') && !str_contains($smClean->body, 'evil.example'), 'Sitemap isolates cache per Host when APP_URL is unset');

// 23h. IntegrityChecker strict mode fails closed on unsigned/unverified manifest
$strictDir = $tmpDir . '/strict_core';
mkdir($strictDir, 0750, true);
file_put_contents($strictDir . '/a.php', "<?php\n");
$strictChecker = new IntegrityChecker($strictDir, null, true);
file_put_contents($strictDir . '/core-manifest.json', (string) json_encode([
    'name' => 'milagu-core',
    'version' => '1.0.0',
    'files' => $strictChecker->computeHashes(),
]));
$strictRes = $strictChecker->verify();
assertTrue(!$strictRes['valid'] && $strictRes['mode'] === 'ejected', 'IntegrityChecker strict mode fails closed on unsigned manifest');

// 23i. DeployReceiver returns 413 for oversized request bodies
$hugeReq = new \Milagu\Core\Http\Request('POST', '/_milagu/deploy', [], [], '', [], '127.0.0.1', [], true);
assertTrue($deploy->handle($hugeReq)->status === 413, 'DeployReceiver rejects oversized body with 413');

// 24. Final audit hardening regression tests
// 24a. IntegrityChecker strict mode fails closed when core-manifest.json is missing
$missingManDir = $tmpDir . '/missing_manifest_core';
mkdir($missingManDir, 0750, true);
file_put_contents($missingManDir . '/a.php', "<?php\n");
$missingManRes = (new IntegrityChecker($missingManDir, null, true))->verify();
assertTrue(!$missingManRes['valid'] && $missingManRes['mode'] === 'ejected' && $missingManRes['signatureValid'] === false, 'IntegrityChecker strict mode fails closed when core-manifest.json is missing');

// 24b. BundleImporter requires data/cms.json in checksums & strips unsafe theme_tokens
$noCmsChkZip = $tmpDir . '/no_cms_chk.zip';
$ncz = new ZipArchive();
$ncz->open($noCmsChkZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$ncz->addFromString('data/cms.json', $cmsJson);
$ncz->addFromString('manifest.json', (string) json_encode(['checksums' => []]));
$ncz->close();
assertTrue(!$importer->importFromFile($noCmsChkZip, 'smoke', false)['ok'], 'BundleImporter rejects archive missing data/cms.json from manifest checksums');

$badTokZip = $tmpDir . '/bad_tok_bundle.zip';
$btz = new ZipArchive();
$btz->open($badTokZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$badTokCms = (string) json_encode([
    'settings' => [
        'active_theme' => '../evil',
        'theme_tokens' => json_encode(['accentColor' => '#fff;background:red']),
    ],
    'items' => [],
]);
$btz->addFromString('data/cms.json', $badTokCms);
$btz->addFromString('manifest.json', (string) json_encode(['checksums' => ['data/cms.json' => hash('sha256', $badTokCms)]]));
$btz->close();
$dbTok = new Database(['driver' => 'sqlite', 'path' => ':memory:']);
(new Migrator($dbTok, $tmpDir . '/btok'))->migrate($root . '/modules/cms/migrations');
$repoTok = new CmsRepository($dbTok, new StaticCache($tmpDir . '/ctok'));
$mediaTok = new \Milagu\Core\Media\MediaManager($dbTok, $tmpDir . '/utok');
$impTok = new \Milagu\Core\Export\BundleImporter($repoTok, $tmpDir . '/utok', $themes, $mediaTok);
$impTokRes = $impTok->importFromFile($badTokZip, 'smoke', false);
assertTrue($impTokRes['ok'] && $repoTok->getSetting('active_theme', 'editorial') === 'editorial' && $repoTok->tokenOverrides() === [], 'BundleImporter rejects unsafe active_theme and CSS token values');

// 24c. saveDraft does not mutate live title/collection of an already published page
$liveDraft = $repo->saveDraft('post', 'home', 'Overwritten Title', 'Draft body', [], 'author@example.com', 'draft edit');
$stillLive = $repo->findBySlug('home', false);
assertTrue(($stillLive['title'] ?? '') === 'Welcome to Milagu' && ($stillLive['collection'] ?? '') === 'page', 'saveDraft preserves live published title and collection until publish()');
assertTrue($liveDraft['revisionId'] > 0, 'saveDraft still records draft revision for approval');

// 24d. AgentController rejects invalid collection & invalid preview slug
$agentBadCol = $agent->upsertDraft(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/content/draft', [], [
    'slug' => 'col-test',
    'title' => 'Test',
    'collection' => 'arbitrary',
], '', ['authorization' => 'Bearer ' . $agentKey['token']], '127.0.0.1'));
assertTrue($agentBadCol->status === 422, 'Agent upsert_draft rejects invalid collection');
$agentBadSlug = $agent->previewUrl(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/preview', [], [
    'slug' => '../secret',
    'theme' => 'editorial',
], '', ['authorization' => 'Bearer ' . $previewKey['token']], '127.0.0.1'));
assertTrue($agentBadSlug->status === 422, 'Agent previewUrl rejects invalid content slug');

// 24e. Markdown blocks protocol-relative // links and adds rel=noopener noreferrer to external links
$mdSafe = Markdown::render('[phish](//evil.example/x) [ext](https://milagu.org)');
assertTrue(!str_contains($mdSafe, '//evil.example') && str_contains($mdSafe, 'rel="noopener noreferrer"'), 'Markdown blocks protocol-relative // links and sets rel=noopener noreferrer');

// 24f. DeployReceiver removes failed release dir & hides expired releases
$badThemeZip = $tmpDir . '/bad_rel.zip';
$brz = new ZipArchive();
$brz->open($badThemeZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$brz->addFromString('themes/broken/theme.json', '{"slug":"broken"}');
$brz->close();
$brBytes = (string) file_get_contents($badThemeZip);
$brPayload = (string) json_encode([
    'releaseId' => 'r-failed-cleanup',
    'commit' => 'deadbee',
    'sha256' => hash('sha256', $brBytes),
    'archiveBase64' => base64_encode($brBytes),
]);
$brTs = (string) time();
$brNonce = 'nonce-bad-theme-1';
$brSig = hash_hmac('sha256', "{$brTs}.{$brNonce}.{$brPayload}", $secret);
$brRes = $deploy->handle(new \Milagu\Core\Http\Request('POST', '/_milagu/deploy', [], [], $brPayload, [
    'x-milagu-signature-256' => 'sha256=' . $brSig,
    'x-milagu-timestamp' => $brTs,
    'x-milagu-nonce' => $brNonce,
], '127.0.0.1'));
assertTrue($brRes->status === 422 && !is_dir($deployDir . '/r-failed-cleanup'), 'DeployReceiver cleans up failed release directory');

mkdir($deployDir . '/r-expired-old', 0750, true);
file_put_contents($deployDir . '/r-expired-old/.expired', gmdate('c'));
assertTrue(!in_array('r-expired-old', $deploy->listReleases(), true) && !$deploy->rollback('r-expired-old', 'admin'), 'DeployReceiver excludes expired releases from listReleases and rollback');

// 24g. Database rejects disallowed DSN schemes
$badDsnScheme = false;
try {
    new Database(['dsn' => 'odbc:evil_driver']);
} catch (\RuntimeException) {
    $badDsnScheme = true;
}
assertTrue($badDsnScheme, 'Database rejects non-allowlisted custom PDO DSN scheme');

// 24h. MediaManager blocks external url() and double-encoded SVG XSS while allowing internal #grad
assertTrue(\Milagu\Core\Media\MediaManager::containsDangerousSvg('<svg><rect fill="url(https://evil.test/x.svg#a)"/></svg>'), 'Blocks external url() in SVG');
assertTrue(\Milagu\Core\Media\MediaManager::containsDangerousSvg('<svg>&amp;lt;script&amp;gt;alert(1)&amp;lt;/script&amp;gt;</svg>'), 'Blocks double-encoded script tag in SVG');
assertTrue(!\Milagu\Core\Media\MediaManager::containsDangerousSvg('<svg xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="g"/></defs><rect fill="url(#g)"/></svg>'), 'Allows local #id gradient url() in SVG');

// 24i. Request::clientIp honors X-Forwarded-For only from configured trusted proxy IPs
$spoofedReq = new \Milagu\Core\Http\Request('GET', '/', [], [], '', ['x-forwarded-for' => '1.2.3.4'], '203.0.113.5');
assertTrue($spoofedReq->clientIp([]) === '203.0.113.5', 'Ignores X-Forwarded-For when TRUSTED_PROXIES is empty');
assertTrue($spoofedReq->clientIp(['10.0.0.1']) === '203.0.113.5', 'Ignores X-Forwarded-For from untrusted peer');
$proxiedReq = new \Milagu\Core\Http\Request('GET', '/', [], [], '', ['x-forwarded-for' => '9.9.9.9, 198.51.100.7, 10.0.0.2'], '10.0.0.1');
assertTrue($proxiedReq->clientIp(['10.0.0.1', '10.0.0.2']) === '198.51.100.7', 'Walks X-Forwarded-For right-to-left skipping trusted proxies');

// 24j. Sitemap cache version invalidates per-host cache on publish/unpublish/delete
$hostCache = new StaticCache($tmpDir . '/cache_hosts_ver');
$verRepo = new CmsRepository($db, $hostCache);
$verCms = new \Milagu\Modules\Cms\CmsModule($verRepo, $auth, $themes, $ti, $checker, $deploy, $exporter, $importer, $media, $audit, $rbacLimiter, 'test-secret', $tmpDir . '/cache_hosts_ver');
$verRouter = new \Milagu\Core\Http\Router();
$verCms->register($verRouter);
$smBefore = $verRouter->dispatch(new \Milagu\Core\Http\Request('GET', '/sitemap.xml', [], [], '', ['host' => 'site.example'], '127.0.0.1'));
$newPost = $verRepo->saveDraft('post', 'fresh-sitemap-post', 'Fresh Post', 'Body', [], 'smoke', 'init');
$verRepo->publish('fresh-sitemap-post', $newPost['revisionId'], 'smoke');
$smAfter = $verRouter->dispatch(new \Milagu\Core\Http\Request('GET', '/sitemap.xml', [], [], '', ['host' => 'site.example'], '127.0.0.1'));
assertTrue($smBefore !== null && !str_contains($smBefore->body, 'fresh-sitemap-post') && $smAfter !== null && str_contains($smAfter->body, 'fresh-sitemap-post'), 'Per-host sitemap cache invalidates immediately on publish');

// 24k. Upload media enforces CSRF returning 403 instead of login redirect
$_SESSION = $prevSession;
$_SESSION['_milagu_user_id'] = $authorId;
$_SESSION['_milagu_csrf'] = str_repeat('b', 64);
$badUploadCsrf = $rbacRouter->dispatch(new \Milagu\Core\Http\Request('POST', '/admin/media/upload', [], ['_csrf' => 'invalid'], '', [], '127.0.0.1'));
assertTrue($badUploadCsrf?->status === 403, 'Media upload returns 403 on invalid CSRF');
$_SESSION = $prevSession;

// 24l. Env::load single-pass unescape preserves literal \" sequences
$complexPass = 'ab\\"cd\\ef"gh';
$qComplex = $quoteRef->invoke(null, $complexPass);
$envComplexFile = $tmpDir . '/complex.env';
file_put_contents($envComplexFile, "DB_PASS={$qComplex}\n");
assertTrue(\Milagu\Core\Env::load($envComplexFile)->get('DB_PASS') === $complexPass, 'Env::load single-pass unescape preserves literal backslash-quote');

// 24m. DeployReceiver strict signing rejects archive omitting core/core-manifest.json
$strictDeploy = new \Milagu\Core\Http\DeployReceiver($tmpDir . '/releases_strict', $secret, 5, $audit, false, null, null, null, true);
$noCoreZip = $tmpDir . '/nocore_rel.zip';
$ncr = new ZipArchive();
$ncr->open($noCoreZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$ncr->addFromString('themes/sneaky/theme.json', '{}');
$ncr->close();
$ncrBytes = (string) file_get_contents($noCoreZip);
$ncrPayload = (string) json_encode([
    'releaseId' => 'r-nocore-strict',
    'commit' => 'cafebabe',
    'sha256' => hash('sha256', $ncrBytes),
    'archiveBase64' => base64_encode($ncrBytes),
]);
$ncrTs = (string) time();
$ncrNonce = 'nonce-nocore-1';
$ncrSig = hash_hmac('sha256', "{$ncrTs}.{$ncrNonce}.{$ncrPayload}", $secret);
$ncrRes = $strictDeploy->handle(new \Milagu\Core\Http\Request('POST', '/_milagu/deploy', [], [], $ncrPayload, [
    'x-milagu-signature-256' => 'sha256=' . $ncrSig,
    'x-milagu-timestamp' => $ncrTs,
    'x-milagu-nonce' => $ncrNonce,
], '127.0.0.1'));
assertTrue($ncrRes->status === 422 && !is_dir($tmpDir . '/releases_strict/r-nocore-strict'), 'DeployReceiver strict mode rejects archive omitting core-manifest.json and cleans up');

// 24n. DeployReceiver writes release.json metadata, sorts newest-first, and flushes cache on deploy/rollback
$metaCache = new StaticCache($tmpDir . '/cache_deploy_meta');
$metaRelDir = $tmpDir . '/releases_meta';
$metaDeploy = new \Milagu\Core\Http\DeployReceiver($metaRelDir, $secret, 5, $audit, false, null, null, null, false, $metaCache);
$metaCache->put('editorial:home:home', '<html>stale-v0</html>');
$sendRel = static function (string $relId, string $commit) use ($metaDeploy, $tmpDir, $secret): \Milagu\Core\Http\Response {
    $zp = $tmpDir . "/{$relId}.zip";
    $z = new ZipArchive();
    $z->open($zp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('hello.txt', $relId);
    $z->close();
    $bytes = (string) file_get_contents($zp);
    $payload = (string) json_encode([
        'releaseId' => $relId,
        'commit' => $commit,
        'sha256' => hash('sha256', $bytes),
        'archiveBase64' => base64_encode($bytes),
    ]);
    $ts = (string) time();
    $nonce = 'nonce-' . $relId . '-' . bin2hex(random_bytes(4));
    $sig = hash_hmac('sha256', "{$ts}.{$nonce}.{$payload}", $secret);
    return $metaDeploy->handle(new \Milagu\Core\Http\Request('POST', '/_milagu/deploy', [], [], $payload, [
        'x-milagu-signature-256' => 'sha256=' . $sig,
        'x-milagu-timestamp' => $ts,
        'x-milagu-nonce' => $nonce,
    ], '127.0.0.1'));
};
assertTrue($sendRel('r-9-aaaaaaa', 'aaaaaaa1234')->status === 200, 'DeployReceiver deploys r-9');
assertTrue($metaCache->get('editorial:home:home') === null, 'DeployReceiver flushes static cache on deploy');
$metaCache->put('editorial:home:home', '<html>stale-v9</html>');
assertTrue($sendRel('r-10-bbbbbbb', 'bbbbbbb5678')->status === 200, 'DeployReceiver deploys r-10');
$details = $metaDeploy->listReleaseDetails();
assertTrue(count($details) === 2 && $details[0]['id'] === 'r-10-bbbbbbb' && $details[0]['commit'] === 'bbbbbbb5678', 'DeployReceiver sorts r-10 above r-9 with commit metadata');
$metaCache->put('editorial:home:home', '<html>stale-v10</html>');
assertTrue($metaDeploy->rollback('r-9-aaaaaaa', 'admin') && $metaCache->get('editorial:home:home') === null, 'DeployReceiver rollback flushes static cache');

// 24o. Agent menu CRUD + reorder require menus:write scope and reject unsafe URLs
$noMenuKey = $auth->issueAgentKey('no-menu', ['schema:read']);
$menuKey = $auth->issueAgentKey('menu-bot', ['schema:read', 'menus:write']);
assertTrue($agent->addMenuItem(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/menus/add', [], ['slot' => 'header', 'label' => 'Docs', 'url' => '/docs'], '', ['authorization' => 'Bearer ' . $noMenuKey['token']], '127.0.0.1'))->status === 401, 'Agent menu add denies key without menus:write');
assertTrue($agent->addMenuItem(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/menus/add', [], ['slot' => 'header', 'label' => 'Evil', 'url' => 'javascript:alert(1)'], '', ['authorization' => 'Bearer ' . $menuKey['token']], '127.0.0.1'))->status === 422, 'Agent menu add rejects javascript: URL');
$addMenuRes = $agent->addMenuItem(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/menus/add', [], ['slot' => 'header', 'label' => 'Security', 'url' => '/security', 'sort_order' => 5], '', ['authorization' => 'Bearer ' . $menuKey['token']], '127.0.0.1'));
$addMenuData = json_decode($addMenuRes->body, true);
assertTrue($addMenuRes->status === 201 && isset($addMenuData['id']), 'Agent menu add creates item with menus:write');
$mid = (int) $addMenuData['id'];
$updMenuRes = $agent->updateMenuItem(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/menus/update', [], ['id' => $mid, 'slot' => 'header', 'label' => 'Security Guide', 'url' => '/security', 'sort_order' => 2], '', ['authorization' => 'Bearer ' . $menuKey['token']], '127.0.0.1'));
assertTrue($updMenuRes->status === 200, 'Agent menu update modifies existing item');
$reorderRes = $agent->reorderMenus(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/menus/reorder', [], ['ids' => [$mid]], '', ['authorization' => 'Bearer ' . $menuKey['token']], '127.0.0.1'));
assertTrue($reorderRes->status === 200, 'Agent menu reorder updates sort_order');
$delMenuRes = $agent->deleteMenuItem(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/menus/delete', [], ['id' => $mid], '', ['authorization' => 'Bearer ' . $menuKey['token']], '127.0.0.1'));
assertTrue($delMenuRes->status === 200, 'Agent menu delete removes item');

// 24p. Agent key permissions unchecked by default & strict CSP external JS on menus/content
$agentsHtml = \Milagu\Modules\Cms\AdminViews::agents(['id' => $uid1, 'name' => 'Owner', 'email' => 'owner@example.com'], 'csrf-tok', [], Auth::AGENT_SCOPES);
assertTrue(!str_contains($agentsHtml, ' checked>') && !str_contains($agentsHtml, ' checked '), 'Agent key scope checkboxes are unchecked by default');
$menusHtml = \Milagu\Modules\Cms\AdminViews::menus(['id' => $uid1, 'name' => 'Owner', 'email' => 'owner@example.com'], 'csrf-tok', $repo->menus());
assertTrue(str_contains($menusHtml, '/admin-assets/menus.js') && str_contains($menusHtml, 'draggable="true"') && str_contains($menusHtml, 'data-menu-edit') && !str_contains($menusHtml, '<script>'), 'Menus view uses external menus.js with drag-and-drop and Edit button');
$contentHtml = \Milagu\Modules\Cms\AdminViews::content(['id' => $uid1, 'name' => 'Owner', 'email' => 'owner@example.com'], 'csrf-tok', []);
assertTrue(str_contains($contentHtml, '/admin-assets/slug-autofill.js') && !str_contains($contentHtml, '<script>'), 'Content view loads external slug-autofill.js (strict CSP)');

// 24q. Agent API parity: SEO (draft-isolated), unpublish, delete (home protected)
$parityAgent = new \Milagu\Core\Api\AgentController('1.0.0', $auth, $repo, $themes, $checker, $deploy, $audit, 'prev-secret', $media);
$pubBot = $auth->issueAgentKey('pub-bot', ['content:read', 'draft:write', 'publish:approve']);
$delBot = $auth->issueAgentKey('del-bot', ['content:delete']);
$mediaBot = $auth->issueAgentKey('media-bot', ['content:read', 'media:write']);
$setBot = $auth->issueAgentKey('set-bot', ['schema:read', 'settings:write']);

// Draft with SEO persists on new draft
$seoDraftRes = $parityAgent->upsertDraft(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/content/draft', [], [
    'slug' => 'agent-seo-page',
    'title' => 'SEO Page',
    'collection' => 'page',
    'body_md' => 'Hello',
    'excerpt' => 'Draft excerpt',
    'meta_description' => 'Draft meta',
], '', ['authorization' => 'Bearer ' . $pubBot['token']], '127.0.0.1'));
$seoCreated = $repo->findBySlug('agent-seo-page', true);
assertTrue($seoDraftRes->status === 201 && ($seoCreated['meta_description'] ?? '') === 'Draft meta', 'Agent upsert_draft saves SEO on new draft');
$parityAgent->publish(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/publish', [], ['slug' => 'agent-seo-page'], '', ['authorization' => 'Bearer ' . $pubBot['token']], '127.0.0.1'));

// draft:write alone cannot mutate SEO of already-published page
$parityAgent->upsertDraft(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/content/draft', [], [
    'slug' => 'agent-seo-page',
    'title' => 'SEO Page v2',
    'meta_description' => 'Hijacked meta',
], '', ['authorization' => 'Bearer ' . $pubBot['token']], '127.0.0.1'));
assertTrue(($repo->findBySlug('agent-seo-page')['meta_description'] ?? '') === 'Draft meta', 'Agent upsert_draft does not mutate live published SEO');

// publish:approve updates live SEO and unpublishes
assertTrue($parityAgent->updateSeo(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/content/seo', [], ['slug' => 'agent-seo-page', 'excerpt' => 'Live excerpt', 'meta_description' => 'Live meta'], '', ['authorization' => 'Bearer ' . $pubBot['token']], '127.0.0.1'))->status === 200, 'Agent updateSeo updates live SEO with publish:approve');
assertTrue(($repo->findBySlug('agent-seo-page')['meta_description'] ?? '') === 'Live meta', 'Live meta description updated via Agent API');
assertTrue($parityAgent->unpublish(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/content/unpublish', [], ['slug' => 'agent-seo-page'], '', ['authorization' => 'Bearer ' . $pubBot['token']], '127.0.0.1'))->status === 200 && $repo->findBySlug('agent-seo-page') === null, 'Agent unpublish hides page from public');

// Delete requires content:delete and protects home
assertTrue($parityAgent->deleteContent(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/content/delete', [], ['slug' => 'agent-seo-page'], '', ['authorization' => 'Bearer ' . $pubBot['token']], '127.0.0.1'))->status === 401, 'Agent deleteContent denies key without content:delete');
assertTrue($parityAgent->deleteContent(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/content/delete', [], ['slug' => 'home'], '', ['authorization' => 'Bearer ' . $delBot['token']], '127.0.0.1'))->status === 422, 'Agent deleteContent protects home page');
assertTrue($parityAgent->deleteContent(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/content/delete', [], ['slug' => 'agent-seo-page'], '', ['authorization' => 'Bearer ' . $delBot['token']], '127.0.0.1'))->status === 200, 'Agent deleteContent deletes item with content:delete');

// 24r. Agent media upload/list/delete enforces media:write and blocks scripted SVG
$svgBad = base64_encode('<svg><script>alert(1)</script></svg>');
$svgGood = base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12"><rect width="12" height="12"/></svg>');
assertTrue($parityAgent->uploadMedia(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/media/upload', [], ['filename' => 'ok.svg', 'contentBase64' => $svgGood], '', ['authorization' => 'Bearer ' . $pubBot['token']], '127.0.0.1'))->status === 401, 'Agent uploadMedia denies key without media:write');
assertTrue($parityAgent->uploadMedia(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/media/upload', [], ['filename' => 'bad.svg', 'contentBase64' => $svgBad], '', ['authorization' => 'Bearer ' . $mediaBot['token']], '127.0.0.1'))->status === 422, 'Agent uploadMedia blocks scripted SVG');
$upRes = $parityAgent->uploadMedia(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/media/upload', [], ['filename' => 'ok.svg', 'contentBase64' => $svgGood], '', ['authorization' => 'Bearer ' . $mediaBot['token']], '127.0.0.1'));
$upData = json_decode($upRes->body, true);
assertTrue($upRes->status === 201 && isset($upData['id']), 'Agent uploadMedia stores clean SVG safely');
assertTrue($parityAgent->listMedia(new \Milagu\Core\Http\Request('GET', '/api/v1/agent/media', [], [], '', ['authorization' => 'Bearer ' . $mediaBot['token']], '127.0.0.1'))->status === 200, 'Agent listMedia returns media records');
assertTrue($parityAgent->deleteMedia(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/media/delete', [], ['id' => (int) $upData['id']], '', ['authorization' => 'Bearer ' . $mediaBot['token']], '127.0.0.1'))->status === 200, 'Agent deleteMedia deletes uploaded asset');

// 24s. Agent settings require settings:write scope
assertTrue($parityAgent->updateSettings(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/settings', [], ['site_name' => 'Nope'], '', ['authorization' => 'Bearer ' . $pubBot['token']], '127.0.0.1'))->status === 401, 'Agent updateSettings denies key without settings:write');
assertTrue($parityAgent->updateSettings(new \Milagu\Core\Http\Request('POST', '/api/v1/agent/settings', [], ['site_name' => 'Milagu Official', 'site_tagline' => 'Fast PHP'], '', ['authorization' => 'Bearer ' . $setBot['token']], '127.0.0.1'))->status === 200, 'Agent updateSettings updates site_name and site_tagline');
$getSet = json_decode($parityAgent->getSettings(new \Milagu\Core\Http\Request('GET', '/api/v1/agent/settings', [], [], '', ['authorization' => 'Bearer ' . $setBot['token']], '127.0.0.1'))->body, true);
assertTrue(($getSet['site_name'] ?? '') === 'Milagu Official' && ($getSet['site_tagline'] ?? '') === 'Fast PHP', 'Agent getSettings returns updated settings');

// 25a. DatabaseRegistry: shared default by default + optional per-module DSN override
$defaultDb = new Database(['driver' => 'sqlite', 'path' => ':memory:']);
$envReg = \Milagu\Core\Env::fromArray([
    'DB_BILLING_DSN' => 'sqlite::memory:',
]);
$registry = new \Milagu\Core\Db\DatabaseRegistry($defaultDb, $envReg, $tmpDir);
$registry->registerModule('cms', 'cms_', 'DB_CMS_DSN');
$registry->registerModule('billing', 'billing_', 'DB_BILLING_DSN');
assertTrue($registry->for('cms') === $defaultDb, 'DatabaseRegistry shares default PDO when no override exists');
assertTrue($registry->for('billing') !== $defaultDb, 'DatabaseRegistry isolates module onto dedicated PDO when DB_BILLING_DSN is set');
assertTrue($registry->tablePrefix('billing') === 'billing_' && $registry->overriddenModules() === ['billing'], 'DatabaseRegistry tracks module prefixes and overrides');

// 25b. Migrator: independent per-module tracks + upgrades legacy pre-Phase-1 milagu_migrations table
$legacyDb = new Database(['driver' => 'sqlite', 'path' => ':memory:']);
$legacyDb->pdo()->exec('CREATE TABLE milagu_migrations (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(191) NOT NULL UNIQUE, applied_at VARCHAR(40) NOT NULL)');
$legacyDb->execute('INSERT INTO milagu_migrations (name, applied_at) VALUES (?, ?)', ['001_cms_init', gmdate('c')]);
$legacyMig = new Migrator($legacyDb, $tmpDir . '/leg_bk');
$modMigDir = $tmpDir . '/mock_lms_mig';
@mkdir($modMigDir, 0750, true);
file_put_contents($modMigDir . '/001_lms_init.php', "<?php return static function (\$db): void { \$db->pdo()->exec('CREATE TABLE IF NOT EXISTS lms_courses (id INTEGER PRIMARY KEY AUTOINCREMENT, title VARCHAR(120) NOT NULL)'); };");
$lmsRan = $legacyMig->migrateFor('lms', $modMigDir);
assertTrue($lmsRan === ['001_lms_init'], 'Migrator runs module-scoped migration cleanly on upgraded legacy DB');
assertTrue(!in_array('001_cms_init', $legacyMig->pendingFor('cms', $root . '/modules/cms/migrations'), true), 'Migrator recognizes legacy cms migration without re-running it');
assertTrue($legacyMig->pendingFor('lms', $modMigDir) === [], 'Migrator reports zero pending migrations after module migrate');

// 25c. EventBus: persists, dispatches, and guarantees idempotency on duplicate event_key
$busDb = new Database(['driver' => 'sqlite', 'path' => ':memory:']);
$bus = new \Milagu\Core\Events\EventBus($busDb);
$handledCount = 0;
$lastCourse = '';
$bus->subscribe('billing.invoice.paid', static function (array $env) use (&$handledCount, &$lastCourse): void {
    $handledCount++;
    $lastCourse = (string) ($env['payload']['course'] ?? '');
}, 'lms:enroll');
$ev1 = $bus->emit('billing.invoice.paid', ['course' => 'php-101'], 'inv-42');
$ev2 = $bus->emit('billing.invoice.paid', ['course' => 'php-101'], 'inv-42');
assertTrue($ev1['ok'] && !$ev1['duplicate'] && $ev1['dispatched'] === 1 && $lastCourse === 'php-101', 'EventBus persists and dispatches domain event');
assertTrue($ev2['ok'] && $ev2['duplicate'] && $handledCount === 1, 'EventBus skips duplicate idempotency key without double-dispatch');

// 25d. ModuleLoader validates cms/module.json, rejects unsafe manifests, enforces prefixes
$cmsManifestErrs = \Milagu\Core\Module\ModuleLoader::validateManifestFile($root . '/modules/cms/module.json', '1.0.0');
assertTrue($cmsManifestErrs === [], 'modules/cms/module.json passes Contract v1 validation');
$badModDir = $tmpDir . '/bad_mod';
@mkdir($badModDir, 0750, true);
file_put_contents($badModDir . '/module.json', json_encode([
    'slug' => 'bad',
    'name' => 'Bad',
    'version' => '1.0.0',
    'category' => 'lms',
    'contractVersion' => 1,
    'requiresMilagu' => '>=1.0.0',
    'entrypoint' => ['class' => 'Evil', 'file' => '../evil.php'],
    'database' => ['tablePrefix' => 'noprefix', 'migrationsDir' => '../mig'],
]));
$badErrs = \Milagu\Core\Module\ModuleLoader::validateManifestFile($badModDir . '/module.json', '1.0.0');
assertTrue(count($badErrs) >= 2, 'ModuleLoader rejects path traversal and invalid tablePrefix');
$prefixBlocked = false;
try {
    \Milagu\Core\Module\ModuleLoader::assertAllowedPrefix('lms', 'lms_', 'billing_invoices');
} catch (\RuntimeException) {
    $prefixBlocked = true;
}
assertTrue($prefixBlocked, 'ModuleLoader blocks table access outside module owned prefix');

// 25e. Fallback routing: explicit module route (/courses) beats CMS catch-all (/{slug})
$fallbackRouter = new \Milagu\Core\Http\Router();
$fallbackRouter->addFallback('GET', '/{slug}', static fn (\Milagu\Core\Http\Request $r) => \Milagu\Core\Http\Response::text('cms:' . ($r->params['slug'] ?? '')));
$fallbackRouter->get('/courses', static fn (\Milagu\Core\Http\Request $r) => \Milagu\Core\Http\Response::text('lms:courses'));
assertTrue($fallbackRouter->dispatch(new \Milagu\Core\Http\Request('GET', '/courses', [], [], '', [], '127.0.0.1'))?->body === 'lms:courses', 'Explicit module route wins over CMS fallback /{slug}');
assertTrue($fallbackRouter->dispatch(new \Milagu\Core\Http\Request('GET', '/about', [], [], '', [], '127.0.0.1'))?->body === 'cms:about', 'CMS fallback still serves unmatched page slugs');

// 25f. App.php has zero CMS-specific coupling and dynamically merges module MCP tools
$appSrc = (string) file_get_contents($root . '/core/App.php');
assertTrue(!str_contains($appSrc, 'Modules\\Cms') && !str_contains($appSrc, 'CmsModule'), 'core/App.php has zero hardcoded CMS coupling');
$extraAgent = new \Milagu\Core\Api\AgentController('1.0.0', $auth, $repo, $themes, $checker, $deploy, $audit, 'prev-secret', $media, [
    ['name' => 'list_courses', 'scope' => 'lms:read', 'method' => 'GET', 'path' => '/api/v1/agent/lms/courses'],
]);
$extraMcp = json_decode($extraAgent->mcpDescriptor(new \Milagu\Core\Http\Request('GET', '/.well-known/milagu-mcp.json', [], [], '', [], '127.0.0.1'))->body, true);
$toolNames = array_column($extraMcp['tools'] ?? [], 'name');
assertTrue(in_array('list_courses', $toolNames, true), 'MCP descriptor dynamically merges tools contributed by modules');

// 26a. Theme Contract v1.1: lms/streaming categories, origin, supportedModules, pageLayouts & sectionPresets
$v11Dir = $tmpDir . '/themes_v11';
@mkdir($v11Dir . '/academy/views/blocks', 0750, true);
file_put_contents($v11Dir . '/academy/views/base.php', '<html><?= $contentHtml ?></html>');
file_put_contents($v11Dir . '/academy/views/page.php', '<main><?= $blocksHtml ?></main>');
file_put_contents($v11Dir . '/academy/views/landing.php', '<section class="landing"><?= $blocksHtml ?></section>');
file_put_contents($v11Dir . '/academy/views/error.php', '<p>err</p>');
file_put_contents($v11Dir . '/academy/views/blocks/hero.php', '<h1>hero</h1>');
file_put_contents($v11Dir . '/academy/theme.json', json_encode([
    'slug' => 'academy',
    'name' => 'Academy',
    'version' => '1.0.0',
    'category' => 'lms',
    'origin' => 'custom',
    'supportedModules' => ['cms', 'lms'],
    'contractVersion' => 1,
    'requiresMilagu' => '>=1.0.0 <2.0.0',
    'layouts' => ['base' => 'base.php', 'page' => 'page.php', 'error' => 'error.php'],
    'pageLayouts' => ['landing' => ['label' => 'Landing', 'view' => 'landing.php']],
    'sectionPresets' => ['launch' => ['label' => 'Launch', 'blocks' => ['hero']]],
    'blocks' => ['hero' => ['view' => 'blocks/hero.php', 'schema' => ['type' => 'object']]],
]));
$v11Loader = new \Milagu\Core\Contract\ThemeLoader($v11Dir, '1.0.0');
$compatOk = $v11Loader->checkCompatibility('academy', ['cms', 'lms']);
$compatWarn = $v11Loader->checkCompatibility('academy', ['cms', 'billing']);
assertTrue($compatOk['ok'] && $compatOk['warnings'] === [], 'ThemeLoader v1.1 validates lms category, pageLayouts and supportedModules');
assertTrue($compatWarn['ok'] && count($compatWarn['warnings']) === 1, 'ThemeLoader checkCompatibility warns on undeclared active module');
$renderedLanding = $v11Loader->render('academy', 'page', new \Milagu\Core\Contract\ViewContext([], [], [], null, [], null, '', [], [], 'academy'), '<p>x</p>', 'landing');
assertTrue(str_contains($renderedLanding, 'class="landing"'), 'ThemeLoader render() honors per-page pageLayout override');

// 26b. ThemeInstaller supports safe atomic in-place update only when allowUpdate=true
$zipPathV1 = $tmpDir . '/academy_v1.zip';
$zipPathV2 = $tmpDir . '/academy_v2.zip';
$makeThemeZip = static function (string $dest, string $version, string $marker): void {
    $z = new ZipArchive();
    $z->open($dest, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('theme.json', (string) json_encode([
        'slug' => 'updatable-theme',
        'name' => 'Updatable',
        'version' => $version,
        'category' => 'streaming',
        'origin' => 'custom',
        'contractVersion' => 1,
        'requiresMilagu' => '>=1.0.0',
        'layouts' => ['base' => 'base.php', 'page' => 'page.php', 'error' => 'error.php'],
    ]));
    $z->addFromString('views/base.php', $marker . '<?= $contentHtml ?>');
    $z->addFromString('views/page.php', 'page');
    $z->addFromString('views/error.php', 'err');
    $z->close();
};
$makeThemeZip($zipPathV1, '1.0.0', 'V1:');
$makeThemeZip($zipPathV2, '1.1.0', 'V2:');
$ti = new \Milagu\Core\Contract\ThemeInstaller($v11Dir, '1.0.0');
$inst1 = $ti->installFromZip($zipPathV1, false);
assertTrue($inst1['ok'] && ($inst1['updated'] ?? false) === false, 'ThemeInstaller installs new streaming theme');
$instBlocked = $ti->installFromZip($zipPathV2, false);
assertTrue(!$instBlocked['ok'], 'ThemeInstaller refuses overwriting existing slug without allowUpdate');
$instUpd = $ti->installFromZip($zipPathV2, true);
assertTrue($instUpd['ok'] && ($instUpd['updated'] ?? false) === true && str_starts_with((string) file_get_contents($v11Dir . '/updatable-theme/views/base.php'), 'V2:'), 'ThemeInstaller atomically updates theme in-place when allowUpdate=true');

// 26c. DeployReceiver preserves site-owned custom themes & modules across Core patch deploys
$boundRel = $tmpDir . '/bound_releases';
$boundCache = new \Milagu\Core\Content\StaticCache($tmpDir . '/bound_cache');
$boundDeploy = new \Milagu\Core\Http\DeployReceiver($boundRel, 'bound-secret', 5, $audit, true, null, null, null, false, $boundCache);
$sendBound = static function (string $relId, array $files) use ($boundDeploy): \Milagu\Core\Http\Response {
    $zp = sys_get_temp_dir() . '/bound_' . $relId . '.zip';
    $z = new ZipArchive();
    $z->open($zp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $path => $content) {
        $z->addFromString($path, $content);
    }
    $z->close();
    $bytes = (string) file_get_contents($zp);
    @unlink($zp);
    $payload = (string) json_encode(['releaseId' => $relId, 'commit' => 'c-' . $relId, 'sha256' => hash('sha256', $bytes), 'archiveBase64' => base64_encode($bytes)]);
    $ts = (string) time();
    $nonce = 'bn-' . $relId . '-' . bin2hex(random_bytes(3));
    $sig = hash_hmac('sha256', "{$ts}.{$nonce}.{$payload}", 'bound-secret');
    return $boundDeploy->handle(new \Milagu\Core\Http\Request('POST', '/_milagu/deploy', [], [], $payload, [
        'x-milagu-signature-256' => 'sha256=' . $sig,
        'x-milagu-timestamp' => $ts,
        'x-milagu-nonce' => $nonce,
    ], '127.0.0.1'));
};
$customThemeManifest = (string) json_encode([
    'slug' => 'my-brand',
    'name' => 'My Brand',
    'version' => '1.0.0',
    'category' => 'app',
    'origin' => 'custom',
    'contractVersion' => 1,
    'requiresMilagu' => '>=1.0.0',
    'layouts' => ['base' => 'base.php', 'page' => 'page.php', 'error' => 'error.php'],
]);
$r1Res = $sendBound('r-1-base', [
    'core/App.php' => '<?php // v1',
    'themes/my-brand/theme.json' => $customThemeManifest,
    'themes/my-brand/views/base.php' => 'CUSTOM-BASE',
    'themes/my-brand/views/page.php' => 'p',
    'themes/my-brand/views/error.php' => 'e',
    'modules/my-crm/module.json' => (string) json_encode(['slug' => 'my-crm', 'origin' => 'custom']),
    'modules/my-crm/MyCrm.php' => '<?php // custom module',
]);
$r2Res = $sendBound('r-2-patch', [
    'core/App.php' => '<?php // v1.0.1 security patch',
]);
assertTrue($r1Res->status === 200 && $r2Res->status === 200, 'DeployReceiver deploys base and core-only patch release');
assertTrue(is_file($boundRel . '/r-2-patch/themes/my-brand/views/base.php'), 'DeployReceiver preserves custom theme across Core patch deploy');
assertTrue(is_file($boundRel . '/r-2-patch/modules/my-crm/MyCrm.php'), 'DeployReceiver preserves custom module across Core patch deploy');
assertTrue((string) file_get_contents($boundRel . '/r-2-patch/core/App.php') === '<?php // v1.0.1 security patch', 'Core patch still updates core/App.php');

// 26d. Flagship milagu-org theme passes Contract v1.1 checks, multi-module compatibility & strict CSP
$flagshipCompat = $themes->checkCompatibility('milagu-org', ['cms', 'commerce', 'lms', 'billing', 'streaming']);
assertTrue($flagshipCompat['ok'] && $flagshipCompat['warnings'] === [], 'milagu-org theme passes Contract v1.1 compatibility for all 5 categories');
$flagshipCtx = new \Milagu\Core\Contract\ViewContext(
    ['name' => 'Milagu', 'tagline' => 'Modular PHP platform', 'version' => '1.0.0'],
    $themes->resolveTokens('milagu-org'),
    ['header' => [['label' => 'Docs', 'url' => '/docs']], 'footer' => []],
    ['title' => 'Milagu', 'html' => '', 'blocks' => []],
    [],
    null,
    '',
    ['home' => '/', 'blog' => '/blog'],
    ['css' => ['/theme-assets/milagu-org/theme.css'], 'js' => ['/theme-assets/milagu-org/theme.js']],
    'milagu-org',
);
$flagshipHtml = $themes->render('milagu-org', 'home', $flagshipCtx, '');
assertTrue(str_contains($flagshipHtml, 'One clean core for every web app you ship.'), 'milagu-org renders flagship platform hero');
assertTrue(str_contains($flagshipHtml, '/theme-assets/milagu-org/theme.js') && !preg_match('/<script(?![^>]*\bsrc=)/i', $flagshipHtml) && !preg_match('/\bon[a-z]+\s*=/i', $flagshipHtml), 'milagu-org satisfies strict CSP (zero inline JS or event handlers)');

// 26e. 3-column SEO blog post layout: adjacent prev/next, related posts, left/right rails & strict CSP
$repo->saveDraft('post', 'seo-post-1', 'First Scaling Guide', "## Step One\nHello.\n## Step Two\nMore.", [], 'owner@example.com', 's1');
$repo->publish('seo-post-1', null, 'owner@example.com');
$repo->saveDraft('post', 'seo-post-2', 'Second Scaling Guide', "## Intro\nBody.\n## Next\nDetails.", [], 'owner@example.com', 's2');
$repo->publish('seo-post-2', null, 'owner@example.com');
$repo->saveDraft('post', 'seo-post-3', 'Third Scaling Guide', "## Part A\nText.\n## Part B\nEnd.", [], 'owner@example.com', 's3');
$repo->publish('seo-post-3', null, 'owner@example.com');
$mid = $repo->findBySlug('seo-post-2');
assertTrue($mid !== null, 'Middle blog post published');
$adj = $repo->findAdjacentPosts('seo-post-2', (string) ($mid['published_at'] ?? ''), (int) $mid['id']);
assertTrue(($adj['prev']['slug'] ?? '') === 'seo-post-1' && ($adj['next']['slug'] ?? '') === 'seo-post-3', 'findAdjacentPosts returns chronological prev and next');
$rel = $repo->findRelatedPosts('seo-post-2', 'Second Scaling Guide', 3);
assertTrue(count($rel) >= 2 && !in_array('seo-post-2', array_column($rel, 'slug'), true), 'findRelatedPosts excludes current post and returns relevant posts');
$postPage = $mid;
$postPage['html'] = \Milagu\Core\Content\Markdown::render((string) $mid['body_md']);
$postPage['prev'] = $adj['prev'];
$postPage['next'] = $adj['next'];
$postPage['related'] = $rel;
$postPage['read_minutes'] = 2;
$postPage['author_name'] = 'Milagu Team';
$postCtx = new \Milagu\Core\Contract\ViewContext(
    ['name' => 'Milagu', 'tagline' => 'Modular PHP', 'version' => '1.0.0'],
    $themes->resolveTokens('milagu-org'),
    [
        'header' => [['label' => 'Blog', 'url' => '/blog']],
        'sidebar_left' => [['label' => 'Docs', 'url' => '/docs']],
        'sidebar_right' => [['label' => 'GitHub', 'url' => 'https://github.com/pphlx/Milagu']],
        'footer' => [],
    ],
    $postPage,
    [],
    null,
    'csrf-tok',
    ['home' => '/', 'blog' => '/blog'],
    ['css' => ['/theme-assets/milagu-org/theme.css'], 'js' => ['/theme-assets/milagu-org/theme.js']],
    'milagu-org',
);
$postHtml = $themes->render('milagu-org', 'post', $postCtx, '');
assertTrue(
    str_contains($postHtml, 'data-mg-toc')
    && str_contains($postHtml, 'mg-rail-left')
    && str_contains($postHtml, 'mg-rail-right')
    && str_contains($postHtml, 'data-slot="sidebar_right_ad"')
    && !str_contains($postHtml, 'mg-post-pager')
    && str_contains($postHtml, 'mg-author-card')
    && str_contains($postHtml, 'Milagu Team')
    && !str_contains($postHtml, 'owner@example.com')
    && str_contains($postHtml, '/newsletter/subscribe')
    && str_contains($postHtml, 'Keep reading')
    && !preg_match('/<script(?![^>]*\bsrc=)/i', $postHtml)
    && !preg_match('/\bon[a-z]+\s*=/i', $postHtml),
    '3-column post layout renders TOC, rails, ad slot, author card (no email leak), related posts, newsletter form and passes strict CSP'
);

// 27. Phase 4a Commerce module: Contract v1, isolated DB migration, dynamic scopes, atomic checkout & EventBus
assertTrue(\Milagu\Core\Module\ModuleLoader::validateManifestFile($root . '/modules/commerce/module.json', '1.0.0') === [], 'modules/commerce/module.json passes Contract v1 validation');
$comDb = new Database(['driver' => 'sqlite', 'path' => ':memory:']);
$comMig = new Migrator($comDb, $tmpDir . '/com_bk');
assertTrue($comMig->migrateFor('commerce', $root . '/modules/commerce/migrations') === ['001_commerce_init'], 'Commerce migration applies cleanly on isolated track');
$comRepo = new \Milagu\Modules\Commerce\CommerceRepository($comDb);
$comRepo->saveProduct(['slug' => 'starter-kit', 'title' => 'Starter Kit', 'price_cents' => 2500, 'currency' => 'USD', 'stock_qty' => 2, 'track_stock' => true, 'product_type' => 'physical']);
$comRepo->addToCart('tok-smoke-00001', 'starter-kit', 2);
$orderOut = $comRepo->placeOrder('tok-smoke-00001', 'Ada Lovelace', 'ada@example.com', '10 Downing', new \Milagu\Modules\Commerce\ManualOrderAdapter());
$ordNum = (string) ($orderOut['order']['order_number'] ?? '');
assertTrue((int) ($orderOut['order']['total_cents'] ?? 0) === 5000, 'Commerce calculates order total server-side in integer cents');
assertTrue((int) ($comRepo->findProductBySlug('starter-kit')['stock_qty'] ?? -1) === 0, 'Commerce atomically decrements stock');
assertTrue($comRepo->findOrderWithToken($ordNum, 'wrong-token') === null && $comRepo->findOrderWithToken($ordNum, $orderOut['accessToken']) !== null, 'Commerce protects order receipts with hashed access token');
$stockBlocked = false;
try {
    $comRepo->addToCart('tok-smoke-00002', 'starter-kit', 1);
    $comRepo->placeOrder('tok-smoke-00002', 'Grace Hopper', 'grace@example.com', 'NY', new \Milagu\Modules\Commerce\ManualOrderAdapter());
} catch (\RuntimeException) {
    $stockBlocked = true;
}
assertTrue($stockBlocked, 'Commerce prevents overselling when stock is exhausted');

// Dynamic module scope registration + EventBus commerce.order.paid check
$auth->registerScope('commerce:read');
$auth->registerScope('commerce:write');
$comKey = $auth->issueAgentKey('shop-bot', ['commerce:read', 'commerce:write']);
assertTrue($auth->verifyAgentKey($comKey['token'], 'commerce:write') !== null, 'Auth supports dynamically registered module Agent scopes');
$comAdminHtml = \Milagu\Modules\Commerce\CommerceViews::admin($comRepo->listProducts(null), $comRepo->listOrders(10), 'csrf-tok');
assertTrue(!preg_match('/<script(?![^>]*\bsrc=)/i', $comAdminHtml) && !preg_match('/\bon[a-z]+\s*=/i', $comAdminHtml), 'Commerce admin view passes strict CSP');
$comRepo->saveProduct(['slug' => 'cart-qty-item', 'title' => 'Cart Qty Item', 'price_cents' => 1500, 'currency' => 'USD', 'stock_qty' => 5, 'track_stock' => true, 'product_type' => 'digital']);
$comRepo->addToCart('tok-qty-00001', 'cart-qty-item', 1);
$qtyCart = $comRepo->getCart('tok-qty-00001');
$comRepo->updateCartItemQty('tok-qty-00001', (int) $qtyCart['items'][0]['id'], 3);
$qtyCart2 = $comRepo->getCart('tok-qty-00001');
assertTrue((int) $qtyCart2['subtotal_cents'] === 4500, 'Commerce updateCartItemQty recalculates subtotal accurately');
$comCartHtml = \Milagu\Modules\Commerce\CommerceViews::cart($qtyCart2, 'csrf-tok', '', $comRepo->listProducts('active'));
$comCoHtml = \Milagu\Modules\Commerce\CommerceViews::checkout($qtyCart2, 'csrf-tok');
assertTrue(!preg_match('/<script(?![^>]*\bsrc=)/i', $comCartHtml) && !preg_match('/\bon[a-z]+\s*=/i', $comCartHtml), 'Commerce cart view passes strict CSP');
assertTrue(!preg_match('/<script(?![^>]*\bsrc=)/i', $comCoHtml) && !preg_match('/\bon[a-z]+\s*=/i', $comCoHtml), 'Commerce checkout view passes strict CSP');

// 28. Unified MailRouter (multi-provider routing + CRLF guard) & AudienceManager (local + CSV + SSRF guard)
$dirtyMsg = new \Milagu\Core\Mail\MailMessage("a@b.com\r\nBcc: evil@x.com", "Hello\nWorld", '<p>Hi</p>');
assertTrue(!str_contains($dirtyMsg->to, "\r") && !str_contains($dirtyMsg->to, "\n") && !str_contains($dirtyMsg->subject, "\n"), 'MailMessage strips CRLF header injection characters');

$mailLog = $tmpDir . '/mail_test.log';
$mr = new \Milagu\Core\Mail\MailRouter('log', 'noreply@milagu.org', 'Milagu', $audit);
$mr->registerDriver(new \Milagu\Core\Mail\Drivers\LogMailDriver($mailLog));
$mr->route('auth', 'resend'); // unconfigured -> falls back safely to default 'log'
$mockMailDriver = new class implements \Milagu\Core\Mail\MailDriverInterface {
    public int $sent = 0;
    public function id(): string { return 'mock_billing'; }
    public function isConfigured(): bool { return true; }
    public function send(\Milagu\Core\Mail\MailMessage $message): array {
        $this->sent++;
        return ['ok' => true, 'provider' => 'mock_billing', 'messageId' => 'mb_1', 'error' => ''];
    }
};
$mr->registerDriver($mockMailDriver);
$mr->route('billing', 'mock_billing');
$authRes = $mr->send('auth', new \Milagu\Core\Mail\MailMessage('user@example.com', 'Reset', '<p>Reset</p>'));
$bilRes = $mr->send('billing', new \Milagu\Core\Mail\MailMessage('cust@example.com', 'Invoice', '<p>INV</p>'));
assertTrue($authRes['ok'] && $authRes['provider'] === 'log', 'MailRouter falls back safely to default log driver when routed driver is unconfigured');
assertTrue($bilRes['ok'] && $bilRes['provider'] === 'mock_billing' && $mockMailDriver->sent === 1, 'MailRouter routes billing channel to dedicated provider');

$audPath = $tmpDir . '/newsletter_smoke.jsonl';
$audLocal = new \Milagu\Core\Mail\Audience\LocalAudienceAdapter($audPath);
$audMgr = new \Milagu\Core\Mail\Audience\AudienceManager('local', $audLocal, true);
$sub1 = $audMgr->subscribe('Reader@Example.com', 'intro-post');
$sub2 = $audMgr->subscribe('reader@example.com', 'intro-post');
assertTrue($sub1['ok'] && !$sub1['duplicate'] && $sub2['ok'] && $sub2['duplicate'], 'LocalAudienceAdapter deduplicates subscribers');
$audMgr->subscribe('=cmd@example.com', 'evil');
$csv = $audLocal->exportCsv();
assertTrue(str_contains($csv, 'reader@example.com') && !str_contains($csv, '"=cmd@'), 'LocalAudienceAdapter CSV export neutralizes formula injection');

assertTrue(!\Milagu\Core\Mail\Audience\WebhookAudienceAdapter::isSafeWebhookUrl('http://example.com/hook'), 'WebhookAudienceAdapter blocks plain http URL');
assertTrue(!\Milagu\Core\Mail\Audience\WebhookAudienceAdapter::isSafeWebhookUrl('https://127.0.0.1/hook'), 'WebhookAudienceAdapter blocks loopback IP');
assertTrue(!\Milagu\Core\Mail\Audience\WebhookAudienceAdapter::isSafeWebhookUrl('https://169.254.169.254/latest/meta-data/'), 'WebhookAudienceAdapter blocks cloud metadata IP');
assertTrue(\Milagu\Core\Mail\Audience\WebhookAudienceAdapter::isSafeWebhookUrl('https://hooks.example.com/newsletter'), 'WebhookAudienceAdapter allows public https webhook');

// Disabled newsletter cleanly hides form in milagu-org post.php (never looks broken)
$noNewsCtx = new \Milagu\Core\Contract\ViewContext(
    ['name' => 'Milagu', 'tagline' => 'Modular PHP', 'version' => '1.0.0', 'newsletter_enabled' => false],
    $themes->resolveTokens('milagu-org'),
    ['header' => [], 'sidebar_left' => [], 'sidebar_right' => [], 'footer' => []],
    $postPage,
    [],
    null,
    'csrf-tok',
    ['home' => '/', 'blog' => '/blog'],
    ['css' => ['/theme-assets/milagu-org/theme.css'], 'js' => ['/theme-assets/milagu-org/theme.js']],
    'milagu-org',
);
assertTrue(!str_contains($themes->render('milagu-org', 'post', $noNewsCtx, ''), 'id="newsletter"'), 'Theme hides newsletter signup cleanly when disabled');

$setHtml = \Milagu\Modules\Cms\AdminViews::settings(['id' => $uid1, 'name' => 'Owner', 'email' => 'owner@example.com'], 'csrf-tok', ['site_name' => 'Milagu', 'site_tagline' => ''], $mr->describe(), $audMgr->describe());
assertTrue(str_contains($setHtml, 'Mail &amp; Delivery') && str_contains($setHtml, 'Newsletter &amp; Audience') && str_contains($setHtml, '/admin/settings/newsletter-export') && !preg_match('/<script(?![^>]*\bsrc=)/i', $setHtml), 'Settings view renders Mail & Audience cards with strict CSP');

// 29. Phase 4b LMS module: Contract v1, isolated DB migration, EventBus auto-enroll & certificates
assertTrue(\Milagu\Core\Module\ModuleLoader::validateManifestFile($root . '/modules/lms/module.json', '1.0.0') === [], 'modules/lms/module.json passes Contract v1 validation');
$lmsDb = new Database(['driver' => 'sqlite', 'path' => ':memory:']);
$lmsMig = new Migrator($lmsDb, $tmpDir . '/lms_bk');
assertTrue($lmsMig->migrateFor('lms', $root . '/modules/lms/migrations') === ['001_lms_init'], 'LMS migration applies cleanly on isolated track');
$lmsRepo = new \Milagu\Modules\Lms\LmsRepository($lmsDb);
$courseId = $lmsRepo->saveCourse(['slug' => 'php-mastery', 'title' => 'PHP Mastery', 'access_mode' => 'paid', 'price_cents' => 4900]);
$l1 = $lmsRepo->saveLesson($courseId, ['slug' => 'basics', 'title' => 'Basics', 'body_md' => 'Step 1', 'sort_order' => 1]);
$l2 = $lmsRepo->saveLesson($courseId, ['slug' => 'security', 'title' => 'Security', 'body_md' => 'Step 2', 'sort_order' => 2]);
$lmsBus = new \Milagu\Core\Events\EventBus($lmsDb);
$lmsMod = new \Milagu\Modules\Lms\LmsModule($lmsRepo, $auth, $themes, $lmsBus, $audit, new \Milagu\Core\Http\RateLimiter($tmpDir . '/lms_rl'), $mr);
$lmsBus->subscribe('commerce.order.paid', [$lmsMod, 'onCommerceOrderPaid'], 'lms:commerce');
$lmsBus->emit('commerce.order.paid', [
    'order_number' => 'ORD-TEST-1',
    'customer_email' => 'learner@example.com',
    'items' => [['sku' => 'php-mastery']],
], 'pay-lms-1');
$enRow = $lmsRepo->findEnrollment($courseId, 'learner@example.com');
assertTrue($enRow !== null, 'LMS auto-enrolls learner via commerce.order.paid EventBus (zero SQL join)');
$p1 = $lmsRepo->completeLesson((int) $enRow['id'], $courseId, $l1, 'learner@example.com');
assertTrue($p1['progressPct'] === 50 && $p1['certificateCode'] === null, 'LMS tracks partial lesson progress');
$p2 = $lmsRepo->completeLesson((int) $enRow['id'], $courseId, $l2, 'learner@example.com');
assertTrue($p2['progressPct'] === 100 && $p2['newlyCompletedCourse'] && $p2['certificateCode'] !== null && $lmsRepo->findCertificate($p2['certificateCode']) !== null, 'LMS issues verifiable certificate at 100% completion');
$lmsAdminHtml = \Milagu\Modules\Lms\LmsViews::admin($lmsRepo->listCourses(null), $lmsRepo->listEnrollments(10), 'csrf-tok');
assertTrue(!preg_match('/<script(?![^>]*\bsrc=)/i', $lmsAdminHtml) && !preg_match('/\bon[a-z]+\s*=/i', $lmsAdminHtml), 'LMS admin view passes strict CSP');

// 30. Phase 4c Billing module: Contract v1, isolated DB migration, invoice token & EventBus -> LMS unlock
assertTrue(\Milagu\Core\Module\ModuleLoader::validateManifestFile($root . '/modules/billing/module.json', '1.0.0') === [], 'modules/billing/module.json passes Contract v1 validation');
$bilDb = new Database(['driver' => 'sqlite', 'path' => ':memory:']);
$bilMig = new Migrator($bilDb, $tmpDir . '/bil_bk');
assertTrue($bilMig->migrateFor('billing', $root . '/modules/billing/migrations') === ['001_billing_init'], 'Billing migration applies cleanly on isolated track');
assertTrue($bilMig->migrateFor('lms', $root . '/modules/lms/migrations') === ['001_lms_init'], 'LMS migration coexists cleanly alongside Billing on 1 DB');
$bRepo = new \Milagu\Modules\Billing\BillingRepository($bilDb);
$lRepo2 = new \Milagu\Modules\Lms\LmsRepository($bilDb);
$c2 = $lRepo2->saveCourse(['slug' => 'pro-bundle', 'title' => 'Pro Bundle', 'access_mode' => 'paid', 'price_cents' => 9900]);
$bRepo->savePlan(['slug' => 'pro-monthly', 'name' => 'Pro Monthly', 'price_cents' => 9900, 'billing_cycle' => 'monthly', 'course_slug' => 'pro-bundle']);
$subOut = $bRepo->createSubscriptionInvoice('pro-monthly', 'vip@example.com', 'VIP User');
$invNum = (string) ($subOut['invoice']['invoice_number'] ?? '');
assertTrue($bRepo->findInvoiceWithToken($invNum, 'bad') === null && $bRepo->findInvoiceWithToken($invNum, $subOut['accessToken']) !== null, 'Billing protects invoice links with hashed access token');
$bilBus = new \Milagu\Core\Events\EventBus($bilDb);
$bilMod = new \Milagu\Modules\Billing\BillingModule($bRepo, $auth, $themes, $bilBus, $audit, new \Milagu\Core\Http\RateLimiter($tmpDir . '/bil_rl'), $mr);
$lMod2 = new \Milagu\Modules\Lms\LmsModule($lRepo2, $auth, $themes, $bilBus, $audit, new \Milagu\Core\Http\RateLimiter($tmpDir . '/bil_l_rl'), $mr);
$bilBus->subscribe('billing.invoice.paid', [$lMod2, 'onBillingInvoicePaid'], 'lms:billing');
$bilMod->markPaidAndEmit($invNum);
assertTrue($lRepo2->findEnrollment($c2, 'vip@example.com') !== null, 'Billing invoice.paid auto-enrolls learner in LMS via EventBus (zero SQL join)');
$bilAdminHtml = \Milagu\Modules\Billing\BillingViews::admin($bRepo->listPlans(false), $bRepo->listInvoices(10), $bRepo->listTickets(10), 'csrf-tok');
assertTrue(!preg_match('/<script(?![^>]*\bsrc=)/i', $bilAdminHtml) && !preg_match('/\bon[a-z]+\s*=/i', $bilAdminHtml), 'Billing admin view passes strict CSP');

// 31. Phase 4d Streaming module: Contract v1, paywall, signed CDN URL, EventBus & all-5-modules coexistence
assertTrue(\Milagu\Core\Module\ModuleLoader::validateManifestFile($root . '/modules/streaming/module.json', '1.0.0') === [], 'modules/streaming/module.json passes Contract v1 validation');
$allDb = new Database(['driver' => 'sqlite', 'path' => ':memory:']);
$allMig = new Migrator($allDb, $tmpDir . '/all5_bk');
assertTrue(count($allMig->migrateFor('cms', $root . '/modules/cms/migrations')) >= 4, 'All-5 DB test: cms migrates');
assertTrue($allMig->migrateFor('commerce', $root . '/modules/commerce/migrations') === ['001_commerce_init'], 'All-5 DB test: commerce migrates');
assertTrue($allMig->migrateFor('lms', $root . '/modules/lms/migrations') === ['001_lms_init'], 'All-5 DB test: lms migrates');
assertTrue($allMig->migrateFor('billing', $root . '/modules/billing/migrations') === ['001_billing_init'], 'All-5 DB test: billing migrates');
assertTrue($allMig->migrateFor('streaming', $root . '/modules/streaming/migrations') === ['001_streaming_init', '002_streaming_comments'], 'All-5 DB test: streaming migrates');

$sRepo = new \Milagu\Modules\Streaming\StreamingRepository($allDb);
$cdn = new \Milagu\Modules\Streaming\HlsCdnAdapter('stream-secret');
$vid = $sRepo->saveVideo(['slug' => 'vip-stream', 'title' => 'VIP Stream', 'stream_url' => 'https://cdn.example.com/vip.m3u8', 'access_mode' => 'subscriber']);
$vRow = $sRepo->findBySlug('vip-stream') ?? [];
assertTrue(!$sRepo->hasAccess($vRow, 'stranger@example.com'), 'Streaming blocks unauthorized viewer on subscriber stream');
$signedUrl = $cdn->signPlaybackUrl('https://cdn.example.com/vip.m3u8', 600);
assertTrue(str_contains($signedUrl, 'exp=') && str_contains($signedUrl, 'sig=') && $cdn->signPlaybackUrl('http://insecure.example.com/a.m3u8') === '', 'HlsCdnAdapter signs https URLs and rejects plain http');
$allBus = new \Milagu\Core\Events\EventBus($allDb);
$sMod = new \Milagu\Modules\Streaming\StreamingModule($sRepo, $cdn, $auth, $themes, $allBus, $audit, new \Milagu\Core\Http\RateLimiter($tmpDir . '/str_rl'));
$allBus->subscribe('billing.invoice.paid', [$sMod, 'onBillingInvoicePaid'], 'str:billing');
$allBus->emit('billing.invoice.paid', ['invoice_number' => 'INV-S1', 'customer_email' => 'vip@example.com', 'video_slug' => 'vip-stream'], 'str-inv-1');
assertTrue($sRepo->hasAccess($vRow, 'vip@example.com'), 'Streaming auto-grants access via billing.invoice.paid EventBus (zero SQL join)');
$strAdminHtml = \Milagu\Modules\Streaming\StreamingViews::admin($sRepo->listVideos(null), $sRepo->listEntitlements(10), 'csrf-tok');
assertTrue(!preg_match('/<script(?![^>]*\bsrc=)/i', $strAdminHtml) && !preg_match('/\bon[a-z]+\s*=/i', $strAdminHtml), 'Streaming admin view passes strict CSP');
$cId = $sRepo->addComment((int) $vRow['id'], 'Ada', 'Great walkthrough!');
assertTrue($cId > 0 && $sRepo->likeComment((int) $vRow['id'], $cId), 'Streaming comments support creating and liking');
$strPlayerHtml = \Milagu\Modules\Streaming\StreamingViews::player($vRow, true, $signedUrl, $sRepo->listVideos('published', 5), $sRepo->listComments((int) $vRow['id'], 10), 'csrf-tok');
assertTrue(str_contains($strPlayerHtml, 'Great walkthrough!') && !preg_match('/<script(?![^>]*\bsrc=)/i', $strPlayerHtml) && !preg_match('/\bon[a-z]+\s*=/i', $strPlayerHtml), 'Streaming player comments render cleanly under strict CSP');
$sRepo->saveVideo(['slug' => 'free-hover-demo', 'title' => 'Free Hover Demo', 'stream_url' => 'https://cdn.example.com/free.mp4', 'access_mode' => 'free']);
$strFeedHtml = \Milagu\Modules\Streaming\StreamingViews::catalog($sRepo->listVideos('published', 10));
assertTrue(str_contains($strFeedHtml, 'data-ms-preview-url="https://cdn.example.com/free.mp4"') && !str_contains($strFeedHtml, 'https://cdn.example.com/vip.m3u8') && !preg_match('/\bon[a-z]+\s*=/i', $strFeedHtml), 'Streaming hover preview exposes only free https streams under strict CSP');

// 32. Phase 5: Child-theme overrides, Apps sidebar nav, local-time releases & Live v1.0 category badges
$ovThemes = $tmpDir . '/ov_themes';
$ovOverrides = $tmpDir . '/ov_overrides';
@mkdir($ovThemes . '/official-t/views', 0750, true);
@mkdir($ovOverrides . '/official-t/views', 0750, true);
file_put_contents($ovThemes . '/official-t/theme.json', (string) json_encode([
    'slug' => 'official-t',
    'name' => 'Official',
    'version' => '1.0.0',
    'category' => 'cms',
    'origin' => 'official',
    'contractVersion' => 1,
    'requiresMilagu' => '>=1.0.0',
    'layouts' => ['base' => 'base.php', 'page' => 'page.php', 'error' => 'error.php'],
]));
file_put_contents($ovThemes . '/official-t/views/base.php', 'BASE[<?= $contentHtml ?>]');
file_put_contents($ovThemes . '/official-t/views/page.php', 'OFFICIAL-PAGE');
file_put_contents($ovThemes . '/official-t/views/error.php', 'ERR');
file_put_contents($ovOverrides . '/official-t/views/page.php', 'CHILD-OVERRIDE-PAGE');
$ovLoader = new \Milagu\Core\Contract\ThemeLoader($ovThemes, '1.0.0', $ovOverrides);
$ovHtml = $ovLoader->render('official-t', 'page', new \Milagu\Core\Contract\ViewContext([], [], [], null, [], null, '', [], [], 'official-t'));
assertTrue($ovHtml === 'BASE[CHILD-OVERRIDE-PAGE]', 'ThemeLoader resolves site/overrides/themes child-theme view while keeping official base view');

$relHtml = \Milagu\Modules\Cms\AdminViews::releases(
    ['id' => $uid1, 'name' => 'Owner', 'email' => 'owner@example.com'],
    'csrf-tok',
    ['r-33-f98ce8f'],
    'r-33-f98ce8f',
    [],
    [['id' => 'r-33-f98ce8f', 'commit' => 'f98ce8f', 'deployedAt' => '2027-01-01T10:30:00Z']],
);
assertTrue(
    str_contains($relHtml, 'data-utc="2027-01-01T10:30:00Z"')
    && str_contains($relHtml, '/admin-assets/local-time.js')
    && str_contains($relHtml, '/admin/commerce')
    && str_contains($relHtml, '/admin/lms')
    && str_contains($relHtml, '/admin/billing')
    && str_contains($relHtml, '/admin/streaming'),
    'Releases view uses local-time.js and Admin sidebar links all 4 app modules'
);
$homeV5 = $themes->render('milagu-org', 'home', $flagshipCtx, '');
assertTrue(!str_contains($homeV5, 'Module Roadmap · Phase 4'), 'milagu-org homepage marks all 5 categories Live in v1.0');
assertTrue(str_contains($homeV5, 'https://try.milagu.org/') && str_contains($homeV5, 'Try Live'), 'milagu-org shows Try Live CTAs on production site');

$sandboxHomeCtx = new \Milagu\Core\Contract\ViewContext(
    ['name' => 'Milagu Sandbox', 'tagline' => '', 'url' => 'https://try.milagu.org', 'version' => '1.0.0'],
    $themes->resolveTokens('milagu-org'),
    ['header' => [], 'footer' => []],
    ['title' => 'Milagu Sandbox', 'slug' => 'home', 'html' => '', 'blocks' => []],
    [],
    null,
    '',
    ['home' => '/', 'blog' => '/blog'],
    ['css' => ['/theme-assets/milagu-org/theme.css'], 'js' => ['/theme-assets/milagu-org/theme.js']],
    'milagu-org',
);
$sandboxHomeHtml = $themes->render('milagu-org', 'home', $sandboxHomeCtx, '');
assertTrue(!str_contains($sandboxHomeHtml, 'https://try.milagu.org/'), 'milagu-org hides self-referential Try Live links inside try.milagu.org');

// 33. Regression tests: all 4 module admin routes render HTTP 200 (zero Flash::get crashes) + SEO meta/canonical tags
$seoCtx = new \Milagu\Core\Contract\ViewContext(
    ['name' => 'Milagu', 'tagline' => '', 'version' => '1.0.0'],
    $themes->resolveTokens('milagu-org'),
    ['header' => [], 'footer' => []],
    ['title' => 'Milagu', 'slug' => 'home', 'canonical_url' => 'https://milagu.org/', 'html' => '', 'blocks' => []],
    [],
    null,
    '',
    ['home' => '/', 'blog' => '/blog'],
    ['css' => ['/theme-assets/milagu-org/theme.css'], 'js' => ['/theme-assets/milagu-org/theme.js']],
    'milagu-org',
);
$seoHtml = $themes->render('milagu-org', 'home', $seoCtx, '');
assertTrue(
    str_contains($seoHtml, '<meta name="description" content="')
    && str_contains($seoHtml, '<meta name="robots" content="index, follow">')
    && str_contains($seoHtml, '<link rel="canonical" href="https://milagu.org/">')
    && str_contains($seoHtml, 'property="og:title"')
    && str_contains($seoHtml, 'name="twitter:card"'),
    'milagu-org emits guaranteed description, robots, canonical, Open Graph and Twitter meta tags'
);

// Dispatch real module admin & public routes with an authenticated admin session
$savedSession = $_SESSION ?? [];
$modEnv = \Milagu\Core\Env::fromArray(['APP_ENV' => 'test', 'DB_DRIVER' => 'sqlite', 'DB_SQLITE_PATH' => ':memory:']);
$modUser = $allDb->fetchOne('SELECT id FROM users WHERE role = ? LIMIT 1', ['admin']);
if ($modUser === null) {
    $allDb->execute('INSERT INTO users (email, password_hash, name, role, created_at) VALUES (?, ?, ?, ?, ?)', ['adm@milagu.org', 'x', 'Admin', 'admin', gmdate('c')]);
    $modUserId = (int) $allDb->lastInsertId();
} else {
    $modUserId = (int) $modUser['id'];
}
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
$_SESSION['_milagu_user_id'] = $modUserId;
$modRouter = new \Milagu\Core\Http\Router();
$modAuth = new \Milagu\Core\Auth\Auth($allDb, $audit);
$modCtx2 = new \Milagu\Core\Module\ModuleContext(
    '1.0.0', $tmpDir, $root, $modEnv, $modRouter,
    new \Milagu\Core\Db\DatabaseRegistry($allDb, $modEnv, $tmpDir),
    $allMig, $allBus, $modAuth, $themes, $ti, $checker, $deploy, $media, $audit,
    new \Milagu\Core\Http\RateLimiter($tmpDir . '/mod_rl2'), $metaCache, 'prev-secret', 'https://milagu.org', [], $mr, $audMgr
);
$modLoader = new \Milagu\Core\Module\ModuleLoader($root . '/modules', '1.0.0');
$modLoader->bootModules($modCtx2, false, ['commerce', 'lms', 'billing', 'streaming']);
foreach (['/admin/commerce', '/admin/lms', '/admin/billing', '/admin/streaming', '/shop', '/courses', '/billing', '/watch'] as $path) {
    $res = $modRouter->dispatch(new \Milagu\Core\Http\Request('GET', $path, [], [], '', [], '127.0.0.1'));
    assertTrue($res !== null && $res->status === 200, "Route {$path} dispatches cleanly with HTTP 200");
    if (str_starts_with($path, '/admin/')) {
        assertTrue(str_contains($res->body, 'mlg-sidebar') && str_contains($res->body, '/admin-assets/theme-init.js'), "Route {$path} renders inside shared AdminShell");
    }
}
$_SESSION = $savedSession;

// 34. Builder Primitives: MemberAuth, Scheduler, EventBus::retryFailed(), AdminShell & make-module.php
$memSaved = $_SESSION ?? [];
$_SESSION = [];
$memDb = new Database(['driver' => 'sqlite', 'path' => ':memory:']);
$memMailLog = $tmpDir . '/member_mail.log';
$memMail = new \Milagu\Core\Mail\MailRouter('log', 'noreply@milagu.org', 'Milagu', $audit);
$memMail->registerDriver(new \Milagu\Core\Mail\Drivers\LogMailDriver($memMailLog));
$members = new \Milagu\Core\Auth\MemberAuth($memDb, $audit, $memMail);
$memAuth = new \Milagu\Core\Auth\Auth($memDb, $audit);

$reg1 = $members->register('student@example.com', 'Sup3rSecret!', 'Ada Student');
assertTrue($reg1['ok'] && isset($reg1['id']), 'MemberAuth registers new end-user account');
assertTrue(!$members->register('student@example.com', 'AnotherPass1!', 'Dup')['ok'], 'MemberAuth rejects duplicate email');
assertTrue(!$members->register('bad-email', 'Sup3rSecret!', 'Bad')['ok'], 'MemberAuth rejects invalid email');
assertTrue(!$members->register('short@example.com', '1234', 'Short')['ok'], 'MemberAuth rejects short password');
assertTrue($members->attemptLogin('student@example.com', 'wrongpass') === null, 'MemberAuth rejects wrong password');
$loggedMem = $members->attemptLogin('student@example.com', 'Sup3rSecret!');
assertTrue($loggedMem !== null && $members->currentMember() !== null, 'MemberAuth logs in and exposes currentMember()');
assertTrue(!isset($loggedMem['password_hash']), 'MemberAuth strips password_hash from returned member');
assertTrue($memAuth->currentUser() === null, 'MemberAuth session never grants staff Auth::currentUser() access');

$resetTok = $members->requestPasswordReset('student@example.com', 'https://milagu.org');
$logContent = is_file($memMailLog) ? (string) file_get_contents($memMailLog) : '';
assertTrue(
    $resetTok !== null
    && str_contains($logContent, 'student@example.com')
    && str_contains($logContent, 'Reset your password')
    && !str_contains($logContent, (string) $resetTok),
    'MemberAuth sends password reset email via MailRouter without leaking raw token to log'
);
$capturedResetHtml = '';
$capMail = new \Milagu\Core\Mail\MailRouter('cap', 'noreply@milagu.org', 'Milagu', $audit);
$capMail->registerDriver(new class($capturedResetHtml) implements \Milagu\Core\Mail\MailDriverInterface {
    public function __construct(private string &$out) {}
    public function id(): string { return 'cap'; }
    public function isConfigured(): bool { return true; }
    public function send(\Milagu\Core\Mail\MailMessage $message): array {
        $this->out = $message->html;
        return ['ok' => true, 'provider' => 'cap', 'messageId' => 'c1', 'error' => ''];
    }
});
$capMembers = new \Milagu\Core\Auth\MemberAuth($memDb, $audit, $capMail);
$resetTok2 = $capMembers->requestPasswordReset('student@example.com', 'https://milagu.org');
assertTrue($resetTok2 !== null && str_contains($capturedResetHtml, 'https://milagu.org/account/reset?token=' . $resetTok2), 'MemberAuth email payload contains valid signed reset URL');
$storedHash = $memDb->fetchOne('SELECT token_hash FROM core_password_resets WHERE token_hash = ?', [hash('sha256', (string) $resetTok)]);
$rawMatch = $memDb->fetchOne('SELECT id FROM core_password_resets WHERE token_hash = ?', [(string) $resetTok]);
assertTrue($storedHash !== null && $rawMatch === null, 'MemberAuth stores only SHA-256 hash of reset token');
assertTrue($members->confirmPasswordReset((string) $resetTok, 'NewSecret99!'), 'MemberAuth accepts valid single-use reset token');
assertTrue(!$members->confirmPasswordReset((string) $resetTok, 'AnotherNew99!'), 'MemberAuth rejects reused reset token');
assertTrue($members->attemptLogin('student@example.com', 'NewSecret99!') !== null, 'MemberAuth login succeeds with updated password');
$members->logout();
assertTrue($members->currentMember() === null, 'MemberAuth logout clears member session');
$_SESSION = $memSaved;

// 34b. Scheduler cadence + single-run lock behavior
$schedState = $tmpDir . '/cron_state.json';
$sched = new \Milagu\Core\Events\Scheduler($schedState);
$jobHits = 0;
$sched->register('digest', static function () use (&$jobHits): void {
    $jobHits++;
}, 'hourly');
$rRun1 = $sched->runDue(1000);
$rRun2 = $sched->runDue(1500); // within 3600s -> skip
$rRun3 = $sched->runDue(4700); // past 3600s -> run again
$rRun4 = $sched->runDue(4705, true); // force -> run
assertTrue($jobHits === 3 && $rRun1['digest']['ran'] && !$rRun2['digest']['ran'] && $rRun3['digest']['ran'] && $rRun4['digest']['ran'], 'Scheduler respects cadence windows and force flag');
assertTrue($sched->registeredJobs() === ['digest'], 'Scheduler lists registered jobs');

// 34c. EventBus::retryFailed() retries failed outbox events until processed
$retryDb = new Database(['driver' => 'sqlite', 'path' => ':memory:']);
$retryBus = new \Milagu\Core\Events\EventBus($retryDb);
$failFirst = true;
$retryBus->subscribe('test.retry.event', static function () use (&$failFirst): void {
    if ($failFirst) {
        $failFirst = false;
        throw new \RuntimeException('transient outage');
    }
}, 'listener:flaky');
$emFail = $retryBus->emit('test.retry.event', ['x' => 1], 'retry-key-1');
assertTrue(!$emFail['ok'] && count($emFail['errors']) === 1, 'EventBus records initial listener failure as failed');
$retryRes = $retryBus->retryFailed(5, 10);
$afterRow = $retryDb->fetchOne('SELECT status, attempts, last_error FROM milagu_events WHERE event_key = ?', ['retry-key-1']);
assertTrue($retryRes['retried'] === 1 && $retryRes['succeeded'] === 1 && $retryRes['failed'] === 0, 'EventBus::retryFailed reports retried/succeeded counts');
assertTrue(($afterRow['status'] ?? '') === 'processed' && (int) ($afterRow['attempts'] ?? 0) === 2 && ($afterRow['last_error'] ?? '') === '', 'EventBus::retryFailed marks event processed after successful retry');

// 34d. AdminShell strict CSP, escaping, dark mode asset & CSS variable parity
$shellHtml = \Milagu\Core\Module\AdminShell::render(
    'Custom App',
    'commerce',
    '<div class="mlg-card"><p>Body</p></div>',
    'csrf-tok',
    '<script>xss</script>',
    ['name' => 'Ada', 'email' => 'ada@milagu.org'],
    'success',
);
assertTrue(
    str_contains($shellHtml, '/admin-assets/theme-init.js')
    && str_contains($shellHtml, '/admin-assets/admin.css')
    && str_contains($shellHtml, '/admin/commerce')
    && str_contains($shellHtml, '/admin/lms')
    && str_contains($shellHtml, '/admin/billing')
    && str_contains($shellHtml, '/admin/streaming')
    && str_contains($shellHtml, 'var(--primary)')
    && !str_contains($shellHtml, 'var(--mlg-ink)')
    && !str_contains($shellHtml, '<script>xss</script>')
    && str_contains($shellHtml, '&lt;script&gt;xss&lt;/script&gt;')
    && !preg_match('/<script(?![^>]*\bsrc=)/i', $shellHtml)
    && !preg_match('/\bon[a-z]+\s*=/i', $shellHtml),
    'AdminShell renders shared sidebar, valid CSS vars, escaped flash and passes strict CSP'
);

echo "ALL SMOKE TESTS PASSED\n";
