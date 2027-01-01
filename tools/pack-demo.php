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
// Use bcrypt specifically inside the ephemeral browser demo archive so @php-wasm/web-8-4
// (which may lack Argon2id or hit WASM memory caps) can always verify manual demo logins.
// Production installs continue to use Auth::hashPassword() (Argon2id).
$db->execute(
    'UPDATE users SET password_hash = ? WHERE email = ?',
    [password_hash('milagu-demo', PASSWORD_BCRYPT), 'demo@milagu.local']
);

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
foreach ([
    ['milagu-starter-kit', 'Milagu Starter Kit', 'Complete digital template pack for agencies launching client sites.', 2900, 25, 'digital'],
    ['academy-pro-bundle', 'Academy Pro Theme Bundle', 'Modern LMS & course storefront theme presets built on Contract v1.1.', 4900, 50, 'digital'],
    ['stream-studio-pack', 'Stream Studio UI Pack', 'Theater player layouts, chapter cards, and sponsor slot components.', 3900, 40, 'digital'],
    ['agency-deploy-toolkit', 'Agency Deploy Toolkit', 'Automated CI/CD recipes, Docker Compose stacks, and Traefik v3 templates.', 5900, 30, 'digital'],
    ['seo-blog-blueprint', '3-Column SEO Blog Pack', 'High-converting sticky TOC, author cards, newsletter, and sponsor rail layouts.', 2400, 60, 'digital'],
    ['pqc-audit-checklist', 'Security & PQC Audit Pack', 'Hardening guides, CSP headers, and NIST ML-DSA-65 release verification scripts.', 1900, 100, 'digital'],
] as [$pSlug, $pTitle, $pSum, $pCents, $pQty, $pType]) {
    $commerce->saveProduct([
        'slug' => $pSlug,
        'title' => $pTitle,
        'summary' => $pSum,
        'description_md' => $pSum,
        'price_cents' => $pCents,
        'currency' => 'USD',
        'stock_qty' => $pQty,
        'track_stock' => true,
        'product_type' => $pType,
        'status' => 'active',
    ]);
}

$lms = new \Milagu\Modules\Lms\LmsRepository($db);
$demoCourses = [
    [
        'slug' => 'milagu-101',
        'title' => 'Milagu Platform Essentials',
        'summary' => 'Master Module Contract v1, Theme v1.1, and Agent APIs from zero to live deploy.',
        'access_mode' => 'free',
        'price_cents' => 0,
        'lessons' => [
            ['architecture-overview', 'Architecture Overview', "## Managed Core + Custom Modules\n\nCustom features live inside `modules/<slug>/` so signed Core security patches apply cleanly forever."],
            ['event-bus-isolation', 'EventBus & Zero Cross-Module SQL', "## Decoupled Modules\n\nModules communicate through `milagu_events` (`commerce.order.paid`, `billing.invoice.paid`) instead of joining each other's tables."],
            ['theme-contract-v11', 'Swappable Theme Contract v1.1', "## Zero SQL in Views\n\nThemes render strictly typed `ViewContext` payloads and survive upgrades with `site/overrides/themes/`."],
            ['zero-cpanel-deploy', 'Zero-cPanel Atomic Deploys', "## Signed HTTPS Deploys\n\nPush to GitHub and let `/_milagu/deploy` run migrations before atomically swapping live code."],
        ],
    ],
    [
        'slug' => 'modular-saas-php',
        'title' => 'Building Modular SaaS in PHP 8.4',
        'summary' => 'Architect multi-category apps combining Shop, Courses, Billing, and Video Streaming with isolated databases.',
        'access_mode' => 'paid',
        'price_cents' => 4900,
        'lessons' => [
            ['scaffolding-modules', 'Scaffolding With make-module.php', "## Start in One Command\n\nRun `php tools/make-module.php booking app` to generate migrations, repository, AdminShell, and Agent API."],
            ['db-splitting', '3-Layer Database Isolation', "## Shared Today, Split Tomorrow\n\nStart on one SQLite/MySQL DB and split heavy modules onto `DB_BILLING_DSN` or `DB_STREAMING_DSN` with zero code changes."],
            ['member-auth', 'Unified End-User Auth', "## Separate Staff & Member Sessions\n\n`MemberAuth` isolates `/account/*` customers and students completely from `/admin/*` staff RBAC."],
            ['cron-and-retries', 'Scheduler & Outbox Retries', "## One Crontab Line\n\n`tools/cron.php` runs file-locked recurring jobs and retries failed EventBus deliveries automatically."],
        ],
    ],
    [
        'slug' => 'security-hardening',
        'title' => 'Security, CSP & Post-Quantum Integrity',
        'summary' => 'Ship hardened PHP apps with strict CSP, Argon2id, CSRF protection, and NIST ML-DSA-65 manifest signing.',
        'access_mode' => 'free',
        'price_cents' => 0,
        'lessons' => [
            ['strict-csp', 'Strict Zero-Inline-JS CSP', "## Defense in Depth\n\nAll core, admin, and theme scripts ship as external files under `script-src 'self'`."],
            ['secrets-isolation', 'Isolating site/.env & Uploads', "## Keep Secrets Out of public_html/\n\nSensitive configs and backups stay outside the web root with explicit deny rules."],
            ['pqc-manifests', 'Post-Quantum Release Signing', "## NIST FIPS 204 ML-DSA-65\n\nVerify release integrity against downgrade attacks without trusting mutable hosts."],
        ],
    ],
];
foreach ($demoCourses as $dc) {
    $cid = $lms->saveCourse([
        'slug' => $dc['slug'],
        'title' => $dc['title'],
        'summary' => $dc['summary'],
        'description_md' => $dc['summary'],
        'access_mode' => $dc['access_mode'],
        'price_cents' => $dc['price_cents'],
        'status' => 'published',
    ]);
    foreach ($dc['lessons'] as $i => [$lSlug, $lTitle, $lBody]) {
        $lms->saveLesson($cid, [
            'slug' => $lSlug,
            'title' => $lTitle,
            'body_md' => $lBody,
            'sort_order' => $i + 1,
            'is_preview' => 1,
        ]);
    }
}

$billing = new \Milagu\Modules\Billing\BillingRepository($db);
foreach ([
    ['starter-free', 'Starter', 'Explore CMS, blog, and free learning tracks with zero lock-in.', 0, 'monthly', 'milagu-101'],
    ['pro-monthly', 'Pro Monthly', 'Full access to member streams, courses, invoices, and priority tickets.', 1900, 'monthly', 'modular-saas-php'],
    ['agency-yearly', 'Agency Yearly', 'Multi-site toolkit, custom themes, and dedicated support SLA.', 19000, 'yearly', 'modular-saas-php'],
] as [$bSlug, $bName, $bDesc, $bCents, $bCycle, $bCourse]) {
    $billing->savePlan([
        'slug' => $bSlug,
        'name' => $bName,
        'description' => $bDesc,
        'price_cents' => $bCents,
        'currency' => 'USD',
        'billing_cycle' => $bCycle,
        'course_slug' => $bCourse,
    ]);
}

$streaming = new \Milagu\Modules\Streaming\StreamingRepository($db);
$sampleStreams = [
    ['platform-walkthrough', 'Milagu v1.0 Full Architecture Walkthrough', 'Tour the Managed Core, 5 isolated Contract v1 modules, and zero-cPanel atomic deploy pipeline. Plays natively in HD.', 'video', 'free', 862, 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4', 'https://images.unsplash.com/photo-1555066931-4365d14bab8c?auto=format&fit=crop&w=960&q=80'],
    ['building-youtube-scale-ui', 'Designing Modern Video Portals on Pure PHP', 'How to build theater players, Up Next rails, and signed media delivery without Node.js runtime bloat.', 'video', 'free', 1245, 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/friday.mp4', 'https://images.unsplash.com/photo-1461749280684-dccba630e2f6?auto=format&fit=crop&w=960&q=80'],
    ['zero-sql-theme-contract', 'Theme Contract v1.1 Deep Dive', 'Swap entire frontends cleanly while keeping content, menus, and module routes 100% intact.', 'video', 'free', 694, 'https://raw.githubusercontent.com/mediaelement/mediaelement-files/master/big_buck_bunny.mp4', 'https://images.unsplash.com/photo-1498050108023-c5249f4df085?auto=format&fit=crop&w=960&q=80'],
    ['eventbus-microservices', 'Decoupled Modules With EventBus Outbox', 'Replacing fragile cross-module SQL joins with idempotent domain events and automatic retries.', 'video', 'subscriber', 1580, 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4', 'https://images.unsplash.com/photo-1558494949-ef010cbdcc31?auto=format&fit=crop&w=960&q=80'],
    ['agent-api-mcp-demo', 'Driving a Full Site With AI Agents & MCP', 'Scoped bearer keys, draft/publish workflows, and dynamic MCP tool discovery in action.', 'video', 'free', 940, 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/friday.mp4', 'https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=960&q=80'],
    ['database-isolation-workshop', 'Live Workshop: Splitting MySQL & PostgreSQL Per Module', 'Move billing and streaming to dedicated DB_BILLING_DSN / DB_STREAMING_DSN servers with zero rewrites.', 'video', 'subscriber', 2410, 'https://raw.githubusercontent.com/mediaelement/mediaelement-files/master/big_buck_bunny.mp4', 'https://images.unsplash.com/photo-1504384308090-c894fdcc538d?auto=format&fit=crop&w=960&q=80'],
    ['post-quantum-security-cast', 'Post-Quantum ML-DSA-65 Release Verification', 'Why Milagu pins NIST FIPS 204 signatures to protect Managed auto-updates from supply-chain risk.', 'video', 'free', 1120, 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4', 'https://images.unsplash.com/photo-1550751827-4bd374c3f58b?auto=format&fit=crop&w=960&q=80'],
    ['scaling-shared-to-vps', 'From Shared Hosting to Docker & Traefik v3', 'Exact deployment blueprint for launching small and scaling to multi-container production.', 'video', 'paid', 1835, 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/friday.mp4', 'https://images.unsplash.com/photo-1519389950473-47ba0277781c?auto=format&fit=crop&w=960&q=80'],
    ['headless-lms-walkthrough', 'Building Interactive Courses & Certificates', 'Progress tracking, syllabus sidebars, and EventBus auto-enrollment triggered by paid orders.', 'video', 'free', 1030, 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4', 'https://images.unsplash.com/photo-1522202176988-66273c2fd55f?auto=format&fit=crop&w=960&q=80'],
    ['fast-sqlite-to-postgres', 'Benchmarking SQLite, MySQL 8.4 & PostgreSQL 16', 'Real query plans, FTS search indexes, and zero-downtime migration strategies across engines.', 'video', 'free', 1420, 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/friday.mp4', 'https://images.unsplash.com/photo-1526374965328-7f61d4dc18c5?auto=format&fit=crop&w=960&q=80'],
    ['member-auth-walkthrough', 'Unified Member Auth & Password Resets', 'Separate customer/student sessions from staff RBAC with Argon2id and SHA-256 reset tokens.', 'video', 'free', 785, 'https://raw.githubusercontent.com/mediaelement/mediaelement-files/master/big_buck_bunny.mp4', 'https://images.unsplash.com/photo-1516321318423-f06f85e504b3?auto=format&fit=crop&w=960&q=80'],
    ['cron-scheduler-outbox', 'Single Crontab Runner & Outbox Retries', 'Reliable background jobs and EventBus retry automation on ordinary shared hosting.', 'video', 'free', 640, 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4', 'https://images.unsplash.com/photo-1531297484001-80022131f5a1?auto=format&fit=crop&w=960&q=80'],
];
foreach ($sampleStreams as $idx => [$sSlug, $sTitle, $sSum, $sKind, $sAccess, $sDur, $sUrl, $sPoster]) {
    $streaming->saveVideo([
        'slug' => $sSlug,
        'title' => $sTitle,
        'summary' => $sSum,
        'media_kind' => $sKind,
        'access_mode' => $sAccess,
        'duration_sec' => $sDur,
        'stream_url' => $sUrl,
        'poster_url' => $sPoster,
        'status' => 'published',
    ]);
    $vRow = $streaming->findBySlug($sSlug, true);
    if ($vRow !== null) {
        $vid = (int) $vRow['id'];
        $db->execute('UPDATE streaming_videos SET view_count = ? WHERE id = ?', [1240 + ($idx * 387), $vid]);
        $seedComments = [
            ['Priya Nair', '', 'Really clear breakdown. Splitting DB_STREAMING_DSN and DB_BILLING_DSN without rewriting queries is exactly what our team needed.', 24],
            ['Marcus Lindholm', '', 'Tested this in the browser sandbox — clean HTML, zero Node runtime bloat, and strict CSP passes out of the box.', 18],
            ['Arjun Mehta', '', 'How are you handling signed URL revocation if a viewer cancels mid-month? Short TTL (1 hour) keeps it super simple.', 11],
            ['Milagu Team', 'Creator', 'Spot on — short HMAC-signed TTLs plus EventBus entitlement revocation keep edge caching fast and secure without database hits per video segment.', 32],
        ];
        foreach ($seedComments as [$cAuthor, $cRole, $cBody, $cLikes]) {
            $streaming->addComment($vid, $cAuthor, $cBody, $cRole, $cLikes);
        }
    }
}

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
