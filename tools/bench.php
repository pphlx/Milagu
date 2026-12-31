<?php

declare(strict_types=1);

/**
 * Milagu 50,000-row production-scale benchmark.
 * Measures real latency & memory with composite DB indexes, keyset (cursor)
 * pagination, 2-level sharded StaticCache, targeted invalidation, and
 * rotated tail-read AuditLog.
 *
 * Run: php tools/bench.php [rowCount]
 */

$root = dirname(__DIR__);
require $root . '/core/bootstrap.php';

use Milagu\Core\Content\StaticCache;
use Milagu\Core\Db\Database;
use Milagu\Core\Db\Migrator;
use Milagu\Core\Support\AuditLog;
use Milagu\Modules\Cms\CmsRepository;

$rows = max(1000, (int) ($argv[1] ?? 50_000));
$tmpDir = sys_get_temp_dir() . '/milagu_bench_' . bin2hex(random_bytes(4));
$dbPath = $tmpDir . '/bench.sqlite';
$db = new Database(['driver' => 'sqlite', 'path' => $dbPath]);
(new Migrator($db, $tmpDir . '/backups'))->migrate($root . '/modules/cms/migrations');

$cache = new StaticCache($tmpDir . '/cache');
$repo = new CmsRepository($db, $cache);

// 1. Seed N realistic published posts
$bodySample = str_repeat("Milagu renders pages ahead-of-time with zero Node runtime and flat SQL tables.\n\n", 12);
$t0 = hrtime(true);
$db->pdo()->beginTransaction();
$stmt = $db->pdo()->prepare(
    "INSERT INTO content_items (collection, slug, title, body_md, blocks_json, excerpt, meta_description, status, updated_at, published_at)
     VALUES ('post', ?, ?, ?, '[]', 'Bench excerpt', 'Bench meta', 'published', ?, ?)"
);
for ($i = 1; $i <= $rows; $i++) {
    $ts = gmdate('c', 1700000000 + $i);
    $stmt->execute(["post-{$i}", "Benchmark Post #{$i}", $bodySample, $ts, $ts]);
}
$db->pdo()->commit();
printf("Seeded %d posts (1 KB body each) in %.1f ms (DB: %.1f MB)\n", $rows, (hrtime(true) - $t0) / 1e6, filesize($dbPath) / 1048576);

// 2. Indexed findBySlug()
$lats = [];
for ($i = 0; $i < 200; $i++) {
    $target = 'post-' . (($i * 197) % $rows + 1);
    $s = hrtime(true);
    $row = $repo->findBySlug($target);
    $lats[] = (hrtime(true) - $s) / 1e6;
    if ($row === null) {
        fwrite(STDERR, "FAIL: missing {$target}\n");
        exit(1);
    }
}
sort($lats);
printf("findBySlug() over %dk:         P50=%.3f ms  P95=%.3f ms  MAX=%.3f ms\n", intdiv($rows, 1000), $lats[100], $lats[190], $lats[199]);

// 3. Keyset (cursor) pagination deep walk (no OFFSET scan)
$deepCursor = rtrim(strtr(base64_encode(gmdate('c', 1700000000 + 250) . '|250'), '+/', '-_'), '=');
$lats = [];
for ($i = 0; $i < 100; $i++) {
    $s = hrtime(true);
    $res = $repo->listSummariesCursor('post', 'published', null, 50, $deepCursor);
    $lats[] = (hrtime(true) - $s) / 1e6;
    if (count($res['items']) !== 50) {
        fwrite(STDERR, "FAIL: cursor page count\n");
        exit(1);
    }
}
sort($lats);
printf("Deep cursor page (row ~250):   P50=%.3f ms  P95=%.3f ms  MAX=%.3f ms\n", $lats[50], $lats[95], $lats[99]);

// 4. OFFSET comparison near bottom of table
$s = hrtime(true);
$offRes = $repo->listSummaries('post', 'published', null, 50, max(0, $rows - 250));
printf("Deep OFFSET (%d) + COUNT:   %.3f ms\n", max(0, $rows - 250), (hrtime(true) - $s) / 1e6);

// 5. Sharded StaticCache warm read + targeted invalidation
for ($i = 1; $i <= 500; $i++) {
    $cache->put("editorial:post:post-{$i}", "<html><body>Cached {$i}</body></html>");
}
$lats = [];
for ($i = 1; $i <= 200; $i++) {
    $s = hrtime(true);
    $hit = $cache->get("editorial:post:post-{$i}");
    $lats[] = (hrtime(true) - $s) / 1e6;
    if ($hit === null) {
        fwrite(STDERR, "FAIL: cache miss\n");
        exit(1);
    }
}
sort($lats);
printf("Sharded StaticCache warm read: P50=%.3f ms  P95=%.3f ms  MAX=%.3f ms\n", $lats[100], $lats[190], $lats[199]);

$before = $cache->count();
$cache->forgetContent('editorial', 'post-42', 'post');
$after = $cache->count();
printf("Targeted invalidation:         %d -> %d cached files (499 untouched)\n", $before, $after);

// 6. AuditLog size-based rotation + tail read
$logPath = $tmpDir . '/audit.log';
$rotAudit = new AuditLog($logPath, 1024);
for ($i = 0; $i < 30; $i++) {
    $rotAudit->record('bench', 'event.test', "item-{$i}");
}
printf("AuditLog rotated archive:      %s\n", is_file($logPath . '.1') ? 'created (OK)' : 'MISSING');

$bigLog = $tmpDir . '/audit_big.log';
$audit = new AuditLog($bigLog);
$line = json_encode(['ts' => '2026-12-31T12:00:00+00:00', 'actor' => 'bench@example.com', 'action' => 'content.published', 'target' => 'post-1', 'meta' => []]) . "\n";
file_put_contents($bigLog, str_repeat($line, 18_000));
$memBefore = memory_get_usage();
$s = hrtime(true);
$recent = $audit->recent(15);
printf("AuditLog::recent(15) (%.1f MB): %.3f ms  delta=%.1f KB  rows=%d\n", filesize($bigLog) / 1048576, (hrtime(true) - $s) / 1e6, max(0, memory_get_usage() - $memBefore) / 1024, count($recent));
printf("Peak PHP memory usage:         %.2f MB\n", memory_get_peak_usage(true) / 1048576);
