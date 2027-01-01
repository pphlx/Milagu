<?php

declare(strict_types=1);

namespace Milagu\Core\Events;

use Throwable;

/**
 * Lightweight shared-hosting-friendly job scheduler driven by a single cron entry:
 *   * * * * * php /path/to/tools/cron.php
 * Zero Redis, zero Supervisor — uses file locking to prevent overlapping runs.
 */
final class Scheduler
{
    /** @var array<string, array{cadence: string, intervalSec: int, handler: callable}> */
    private array $jobs = [];

    public function __construct(private readonly string $stateFile)
    {
    }

    public function register(string $name, callable $handler, string $cadence = 'hourly'): void
    {
        $interval = match (strtolower($cadence)) {
            'every_minute' => 60,
            'every_5_minutes' => 300,
            'daily' => 86400,
            default => 3600,
        };
        $this->jobs[$name] = [
            'cadence' => strtolower($cadence),
            'intervalSec' => $interval,
            'handler' => $handler,
        ];
    }

    /** @return array<string, array{ok: bool, ran: bool, error: string}> */
    public function runDue(?int $now = null, bool $force = false): array
    {
        $ts = $now ?? time();
        $dir = dirname($this->stateFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $lockFp = @fopen($this->stateFile . '.lock', 'c+');
        if ($lockFp === false || !flock($lockFp, LOCK_EX | LOCK_NB)) {
            if (is_resource($lockFp)) {
                fclose($lockFp);
            }
            return [];
        }

        try {
            $state = [];
            if (is_file($this->stateFile)) {
                $decoded = json_decode((string) file_get_contents($this->stateFile), true);
                if (is_array($decoded)) {
                    $state = $decoded;
                }
            }

            $results = [];
            foreach ($this->jobs as $name => $job) {
                $hasRun = array_key_exists($name, $state);
                $lastRun = (int) ($state[$name] ?? 0);
                if (!$force && $hasRun && ($ts - $lastRun) < $job['intervalSec']) {
                    $results[$name] = ['ok' => true, 'ran' => false, 'error' => ''];
                    continue;
                }
                try {
                    ($job['handler'])();
                    $state[$name] = $ts;
                    $results[$name] = ['ok' => true, 'ran' => true, 'error' => ''];
                } catch (Throwable $e) {
                    $results[$name] = ['ok' => false, 'ran' => true, 'error' => $e->getMessage()];
                }
            }

            @file_put_contents($this->stateFile, (string) json_encode($state, JSON_PRETTY_PRINT), LOCK_EX);
            @chmod($this->stateFile, 0600);
            return $results;
        } finally {
            flock($lockFp, LOCK_UN);
            fclose($lockFp);
        }
    }

    /** @return list<string> */
    public function registeredJobs(): array
    {
        $names = array_keys($this->jobs);
        sort($names);
        return $names;
    }
}
