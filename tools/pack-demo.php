<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

/**
 * Builds dist/milagu-demo.zip for the ephemeral in-browser php-wasm sandbox (try.milagu.org).
 * Pre-seeds a clean SQLite database with all 5 modules (CMS, Commerce, LMS, Billing, Streaming),
 * active Milagu v1.0.0 theme, sample content, and demo admin credentials (demo@milagu.local / milagu-demo).
 * Never includes real site/.env, production secrets, or user data.
 *
 * Usage: php tools/pack-demo.php
 */
$root = dirname(__DIR__);
require $root . '/core/bootstrap.php';

if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "PHP zip extension (ZipArchive) is required.\n");
    exit(1);
}

$distDir = $root . '/dist';
if (!is_dir($distDir) && !mkdir($distDir, 0755, true)) {
    fwrite(STDERR, "Failed to create dist directory.\n");
    exit(1);
}

// 1. Build a pre-seeded SQLite database in a temporary file so first browser boot is instant.
$tmpId = bin2hex(random_bytes(6));
$tmpDbFile = sys_get_temp_dir() . '/milagu_demo_' . $tmpId . '.sqlite';
$tmpCacheDir = sys_get_temp_dir() . '/milagu_demo_cache_' . $tmpId;
$tmpBackupDir = sys_get_temp_dir() . '/milagu_demo_bk_' . $tmpId;
@mkdir($tmpCacheDir, 0750, true);
@mkdir($tmpBackupDir, 0750, true);

$db = new \Milagu\Core\Db\Database(['driver' => 'sqlite', 'path' => $tmpDbFile]);
$migrator = new \Milagu\Core\Db\Migrator($db, $tmpBackupDir);
$migrator->migrateFor('cms', $root . '/modules/cms/migrations');
$migrator->migrateFor('commerce', $root . '/modules/commerce/migrations');
$migrator->migrateFor('lms', $root . '/modules/lms/migrations');
$migrator->migrateFor('billing', $root . '/modules/billing/migrations');
$migrator->migrateFor('streaming', $root . '/modules/streaming/migrations');

$audit = new \Milagu\Core\Support\AuditLog(sys_get_temp_dir() . '/milagu_demo_audit_' . $tmpId . '.jsonl');
$auth = new \Milagu\Core\Auth\Auth($db, $audit);
$auth->createUser('demo@milagu.local', 'milagu-demo', 'Demo Admin', 'admin');

$cache = new \Milagu\Core\Content\StaticCache($tmpCacheDir);
$cms = new \Milagu\Modules\Cms\CmsRepository($db, $cache);
$cms->setSetting('site_name', 'Milagu Sandbox');
$cms->setSetting('site_tagline', 'Try Milagu live in your browser — resets on reload.');
$cms->setActiveTheme('milagu-org');

foreach ([
    ['header', 'Home', '/', 1],
    ['header', 'Docs', '/docs', 2],
    ['header', 'Blog', '/blog', 3],
    ['header', 'Shop', '/shop', 4],
    ['header', 'Courses', '/courses', 5],
    ['header', 'Billing', '/billing', 6],
    ['header', 'Watch', '/watch', 7],
    ['sidebar_left', 'Getting Started', '/docs', 1],
    ['sidebar_left', 'Introducing Milagu', '/introducing-milagu-v1', 2],
    ['sidebar_left', '3-Column SEO Blog', '/three-column-seo-blog', 3],
] as [$slot, $label, $url, $order]) {
    $cms->addMenuItem($slot, $label, $url, $order);
}

$cms->saveDraft('page', 'home', 'Milagu Sandbox', "Try every Milagu module right inside your browser.", [], 'Milagu Team', 'Demo home');
$cms->publish('home', null, 'demo@milagu.local');

$cms->saveDraft(
    'page',
    'docs',
    'Getting Started with Milagu',
    "## Welcome to the Live Sandbox\n\nEverything you see runs **real PHP 8.4 + SQLite** inside your browser tab via WebAssembly. Nothing leaves your computer, and reloading resets the database.\n\n## Explore the 5 Built-in Modules\n\n- **CMS & Blog**: [Read sample articles](/blog)\n- **Commerce**: [Browse the storefront](/shop)\n- **Courses (LMS)**: [Open a free course](/courses)\n- **Billing**: [View plans & tickets](/billing)\n- **Streaming**: [Open the media library](/watch)\n\n## Try the Admin Console\n\nSign in at [`/admin`](/admin) with:\n\n- **Email:** `demo@milagu.local`\n- **Password:** `milagu-demo`\n\n## Build Your Own Module\n\n```bash\nphp tools/make-module.php booking app\n```",
    [],
    'Milagu Team',
    'Demo docs'
);
$cms->publish('docs', null, 'demo@milagu.local');

$cms->saveDraft(
    'post',
    'introducing-milagu-v1',
    'Introducing Milagu v1.0',
    "## One Clean Core, Five Isolated Modules\n\nMilagu is a modular PHP 8.3+ application platform designed to run cleanly on shared hosting, Docker, Traefik, or Nginx — with **zero Node.js runtime** in production.\n\n## Why Teams Switch\n\n- **3-Layer DB Isolation**: Run on 1 SQLite/MySQL DB today, split heavy modules (`DB_BILLING_DSN`, `DB_STREAMING_DSN`) later.\n- **Swappable Themes**: Zero SQL in themes; switch designs anytime without losing content.\n- **Agent-First API**: Scoped bearer keys, draft/publish workflows, and dynamic MCP tool discovery.",
    [],
    'Milagu Team',
    'Launch post'
);
$cms->publish('introducing-milagu-v1', null, 'demo@milagu.local');

$cms->saveDraft(
    'post',
    'three-column-seo-blog',
    'Inside the 3-Column SEO Blog Layout',
    "## Built for Readers and Conversions\n\nEvery article renders with a sticky table of contents on the left, clean typographic prose in the center, and CTA / sponsor rails on the right.\n\n## Zero Inline JavaScript\n\nAll scroll-spy highlights, theme switching, and admin interactions ship as external files under strict `script-src 'self'` CSP.\n\n## Try Editing This Post\n\nOpen [`/admin/content`](/admin/content) using `demo@milagu.local` / `milagu-demo` and edit or publish your own draft right in this browser tab.",
    [],
    'Milagu Team',
    'SEO blog walkthrough'
);
$cms->publish('three-column-seo-blog', null, 'demo@milagu.local');

$commerce = new \Milagu\Modules\Commerce\CommerceRepository($db);
$commerce->saveProduct([
    'slug' => 'milagu-starter-kit',
    'title' => 'Milagu Starter Kit',
    'summary' => 'Complete digital template pack for agencies launching client sites.',
    'description_md' => "Includes starter themes, deployment checklists, and sample agent prompts.",
    'price_cents' => 2900,
    'currency' => 'USD',
    'stock_qty' => 25,
    'track_stock' => true,
    'product_type' => 'digital',
    'status' => 'active',
]);

$lms = new \Milagu\Modules\Lms\LmsRepository($db);
$courseId = $lms->saveCourse([
    'slug' => 'milagu-101',
    'title' => 'Milagu Platform Essentials',
    'summary' => 'Learn Module Contract v1, Theme v1.1, and Agent APIs in 10 minutes.',
    'description_md' => 'A free interactive mini-course running inside the sandbox.',
    'access_mode' => 'free',
    'price_cents' => 0,
    'status' => 'published',
]);
$lms->saveLesson($courseId, [
    'slug' => 'architecture-overview',
    'title' => 'Architecture Overview',
    'body_md' => "## Managed Core + Custom Modules\n\nCustom features live inside `modules/<slug>/` so Core security patches apply cleanly forever.",
    'sort_order' => 1,
    'is_preview' => 1,
]);
$lms->saveLesson($courseId, [
    'slug' => 'event-bus-isolation',
    'title' => 'EventBus & Zero Cross-Module SQL',
    'body_md' => "## Decoupled Modules\n\nModules communicate through `milagu_events` (`commerce.order.paid`, `billing.invoice.paid`) instead of joining each other's tables.",
    'sort_order' => 2,
    'is_preview' => 1,
]);

$billing = new \Milagu\Modules\Billing\BillingRepository($db);
$billing->savePlan([
    'slug' => 'pro-monthly',
    'name' => 'Pro Monthly Plan',
    'description' => 'Sample recurring billing plan with invoice generation and ticket portal.',
    'price_cents' => 1900,
    'currency' => 'USD',
    'billing_cycle' => 'monthly',
    'course_slug' => 'milagu-101',
]);

$streaming = new \Milagu\Modules\Streaming\StreamingRepository($db);
$streaming->saveVideo([
    'slug' => 'platform-walkthrough',
    'title' => 'Platform Walkthrough (Sample Stream)',
    'summary' => 'Demonstrates public catalog, paywalls, and signed external HLS playback URLs.',
    'media_kind' => 'video',
    'access_mode' => 'free',
    'duration_sec' => 180,
    'stream_url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8',
    'status' => 'published',
]);

// Flush WAL back into the single SQLite file so no -wal/-shm sidecars are needed.
$db->pdo()->exec('PRAGMA journal_mode = DELETE;');
unset($db);

$include = [
    'core',
    'modules/cms/AdminViews.php',
    'modules/cms/CmsModule.php',
    'modules/cms/CmsRepository.php',
    'modules/cms/module.json',
    'modules/cms/migrations',
    'modules/cms/views',
    'modules/commerce',
    'modules/lms',
    'modules/billing',
    'modules/streaming',
    'public',
    'themes',
];

$outZip = $distDir . '/milagu-demo.zip';
$zip = new ZipArchive();
if ($zip->open($outZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Failed to open {$outZip}\n");
    exit(1);
}

$count = 0;
foreach ($include as $rel) {
    $full = $root . '/' . $rel;
    if (is_file($full)) {
        $zip->addFile($full, str_replace('\\', '/', $rel));
        $count++;
        continue;
    }
    if (!is_dir($full)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($full, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $info) {
        if (!$info->isFile()) {
            continue;
        }
        $sub = str_replace('\\', '/', substr($info->getPathname(), strlen($root) + 1));
        $zip->addFile($info->getPathname(), $sub);
        $count++;
    }
}

// Ephemeral in-browser demo configuration (SQLite + Log mail + Local newsletter).
$demoEnv = implode("\n", [
    'APP_ENV=dev',
    'APP_URL=https://try.milagu.org',
    'APP_KEY=' . bin2hex(random_bytes(32)),
    'DEPLOY_SECRET=' . bin2hex(random_bytes(16)),
    'PREVIEW_SECRET=' . bin2hex(random_bytes(16)),
    'DB_DRIVER=sqlite',
    'DB_SQLITE_PATH=site/storage/dev.sqlite',
    'MAIL_DRIVER=log',
    'MAIL_FROM_EMAIL=demo@milagu.local',
    'MAIL_FROM_NAME=Milagu Demo',
    'NEWSLETTER_PROVIDER=local',
    'NEWSLETTER_MIRROR_LOCAL=true',
    'ALLOW_PHP_BACKPORT=true',
    '',
]);
$zip->addFromString('site/.env', $demoEnv);
$zip->addFromString('site/storage/installed.lock', gmdate('c') . "\n");
$zip->addFile($tmpDbFile, 'site/storage/dev.sqlite');
$zip->addEmptyDir('site/uploads/');
$zip->addEmptyDir('releases/');
$zip->close();

// Clean up our own temporary single files created above.
@unlink($tmpDbFile);
@unlink($tmpDbFile . '-wal');
@unlink($tmpDbFile . '-shm');
@unlink(sys_get_temp_dir() . '/milagu_demo_audit_' . $tmpId . '.jsonl');

echo sprintf("PACKED DEMO: %s (%d files, %s bytes)\n", basename($outZip), $count + 3, number_format((int) filesize($outZip)));
