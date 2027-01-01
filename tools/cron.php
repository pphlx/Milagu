<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

/**
 * Single shared-hosting cron & EventBus outbox retry runner.
 * Add one crontab line on any host:
 *   * * * * * php /path/to/tools/cron.php >> /dev/null 2>&1
 */
$root = dirname(__DIR__);
$boot = require $root . '/core/bootstrap.php';
$app = $boot();

$retry = $app->events->retryFailed(5, 50);
$jobs = $app->scheduler !== null ? $app->scheduler->runDue() : [];

echo json_encode([
    'ok' => true,
    'at' => gmdate('c'),
    'eventRetries' => $retry,
    'jobs' => $jobs,
], JSON_UNESCAPED_SLASHES) . "\n";
