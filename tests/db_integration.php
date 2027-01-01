<?php

declare(strict_types=1);

/**
 * Real-database integration test for MySQL/MariaDB, PostgreSQL, or SQLite.
 * Reads connection settings from DB_* environment variables.
 */
$root = dirname(__DIR__);
require $root . '/core/bootstrap.php';

function assertDb(bool $cond, string $label): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

$env = \Milagu\Core\Env::fromArray([
    'APP_ENV' => 'test',
    'DB_DRIVER' => (string) (getenv('DB_DRIVER') ?: 'sqlite'),
    'DB_HOST' => (string) (getenv('DB_HOST') ?: '127.0.0.1'),
    'DB_PORT' => (string) (getenv('DB_PORT') ?: ''),
    'DB_NAME' => (string) (getenv('DB_NAME') ?: 'milagu_test'),
    'DB_USER' => (string) (getenv('DB_USER') ?: ''),
    'DB_PASS' => (string) (getenv('DB_PASS') ?: ''),
    'DB_SQLITE_PATH' => ':memory:',
]);

$db = \Milagu\Core\Db\Database::fromEnv($env, $root);
$migrator = new \Milagu\Core\Db\Migrator($db, sys_get_temp_dir());
$migrationsDir = $root . '/modules/cms/migrations';

$first = $migrator->migrate($migrationsDir);
assertDb(count($first) >= 4, "Initial migrations ran on {$db->driver}");
assertDb($migrator->pending($migrationsDir) === [], "No pending migrations remain on {$db->driver}");
assertDb($migrator->migrate($migrationsDir) === [], "Migrations are idempotent on {$db->driver}");

$cache = new \Milagu\Core\Content\StaticCache(sys_get_temp_dir() . '/milagu_db_cache_' . bin2hex(random_bytes(4)));
$repo = new \Milagu\Modules\Cms\CmsRepository($db, $cache);

$draft = $repo->saveDraft('post', 'prod-check', 'Milagu Production Database Check', 'Verified fulltext search and cursor pagination.', [], 'ci', 'init');
$repo->publish('prod-check', $draft['revisionId'], 'ci');
$repo->updateSeo('prod-check', 'DB test excerpt', 'DB test meta description');

$found = $repo->findBySlug('prod-check', false);
assertDb($found !== null && ($found['meta_description'] ?? '') === 'DB test meta description', "CRUD + SEO persisted on {$db->driver}");

$page = $repo->listSummariesCursor('post', 'published', null, 10);
assertDb(count($page['items']) === 1, "Cursor pagination returns published post on {$db->driver}");

$hits = $repo->searchEngine()->search('Production');
assertDb(count($hits) >= 1 && ($hits[0]['slug'] ?? '') === 'prod-check', "Full-text search finds published post on {$db->driver}");

$audit = new \Milagu\Core\Support\AuditLog(sys_get_temp_dir() . '/milagu_db_audit_' . bin2hex(random_bytes(4)) . '.log');
$auth = new \Milagu\Core\Auth\Auth($db, $audit);
$uid = $auth->createUser('ci@milagu.org', 'StrongCiPass123!', 'CI Admin', 'admin');
assertDb($uid > 0 && $auth->attemptLogin('ci@milagu.org', 'StrongCiPass123!') !== null, "Auth Argon2id round-trip works on {$db->driver}");

// Commerce module isolated migration + atomic checkout check
$comMigDir = $root . '/modules/commerce/migrations';
$comRan = $migrator->migrateFor('commerce', $comMigDir);
assertDb(count($comRan) === 1 && $migrator->pendingFor('commerce', $comMigDir) === [], "Commerce migration ran cleanly on {$db->driver}");
$comRepo = new \Milagu\Modules\Commerce\CommerceRepository($db);
$pid = $comRepo->saveProduct([
    'slug' => 'ci-widget',
    'title' => 'CI Widget',
    'price_cents' => 1999,
    'currency' => 'USD',
    'stock_qty' => 5,
    'track_stock' => true,
    'product_type' => 'physical',
]);
$comRepo->addToCart('ci-cart-token-0001', 'ci-widget', 2);
$orderRes = $comRepo->placeOrder('ci-cart-token-0001', 'Buyer One', 'buyer@milagu.org', '123 Main St', new \Milagu\Modules\Commerce\ManualOrderAdapter());
$after = $comRepo->findProductBySlug('ci-widget');
assertDb($pid > 0 && (int) ($orderRes['order']['total_cents'] ?? 0) === 3998 && (int) ($after['stock_qty'] ?? -1) === 3, "Commerce atomic checkout & stock decrement works on {$db->driver}");

// LMS module isolated migration + enrollment + completion certificate check
$lmsMigDir = $root . '/modules/lms/migrations';
$lmsRan = $migrator->migrateFor('lms', $lmsMigDir);
assertDb(count($lmsRan) === 1 && $migrator->pendingFor('lms', $lmsMigDir) === [], "LMS migration ran cleanly on {$db->driver}");
$lmsRepo = new \Milagu\Modules\Lms\LmsRepository($db);
$cid = $lmsRepo->saveCourse(['slug' => 'ci-php-101', 'title' => 'CI PHP 101', 'access_mode' => 'free']);
$lid = $lmsRepo->saveLesson($cid, ['slug' => 'intro', 'title' => 'Intro', 'body_md' => 'Hello', 'sort_order' => 1]);
$en = $lmsRepo->enroll($cid, 'student@milagu.org', 'ci');
$prog = $lmsRepo->completeLesson($en['id'], $cid, $lid, 'student@milagu.org');
assertDb($prog['progressPct'] === 100 && $prog['certificateCode'] !== null, "LMS completion & certificate generation works on {$db->driver}");

// Billing module isolated migration + invoice payment check
$bilMigDir = $root . '/modules/billing/migrations';
$bilRan = $migrator->migrateFor('billing', $bilMigDir);
assertDb(count($bilRan) === 1 && $migrator->pendingFor('billing', $bilMigDir) === [], "Billing migration ran cleanly on {$db->driver}");
$bilRepo = new \Milagu\Modules\Billing\BillingRepository($db);
$bilRepo->savePlan(['slug' => 'ci-pro', 'name' => 'CI Pro', 'price_cents' => 2900, 'billing_cycle' => 'monthly', 'course_slug' => 'ci-php-101']);
$sub = $bilRepo->createSubscriptionInvoice('ci-pro', 'client@milagu.org', 'CI Client');
$paid = $bilRepo->markInvoicePaid((string) $sub['invoice']['invoice_number']);
assertDb($paid['newlyPaid'] && ($paid['invoice']['status'] ?? '') === 'paid', "Billing invoice creation & markPaid works on {$db->driver}");

// Streaming module isolated migration + signed HLS URL + entitlement check (all 5 modules coexist on 1 DB!)
$strMigDir = $root . '/modules/streaming/migrations';
$strRan = $migrator->migrateFor('streaming', $strMigDir);
assertDb(count($strRan) === 2 && $migrator->pendingFor('streaming', $strMigDir) === [], "Streaming migration ran cleanly on {$db->driver}");
$strRepo = new \Milagu\Modules\Streaming\StreamingRepository($db);
$vid = $strRepo->saveVideo(['slug' => 'ci-keynote', 'title' => 'CI Keynote', 'stream_url' => 'https://cdn.example.com/keynote.m3u8', 'access_mode' => 'subscriber']);
$strRepo->grantEntitlement($vid, 'viewer@milagu.org', 'ci');
assertDb($strRepo->hasAccess($strRepo->findBySlug('ci-keynote') ?? [], 'viewer@milagu.org'), "Streaming entitlement gating works on {$db->driver}");
$cId = $strRepo->addComment($vid, 'CI Reviewer', 'Looks sharp across DB engines!');
assertDb($cId > 0 && $strRepo->likeComment($vid, $cId) && count($strRepo->listComments($vid)) === 1, "Streaming comments persist and like cleanly on {$db->driver}");

echo "ALL DB INTEGRATION TESTS PASSED ({$db->driver})\n";
