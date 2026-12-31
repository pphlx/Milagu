<?php

declare(strict_types=1);

namespace Milagu\Core\Http;

final class RateLimiter
{
    public function __construct(private readonly string $storageDir)
    {
    }

    /**
     * File-backed sliding-window rate limiter (zero Redis dependency).
     */
    public function allow(string $bucket, int $maxRequests, int $windowSeconds): bool
    {
        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0750, true);
        }

        // Probabilistic stale-bucket pruning (~2% of requests) to prevent unbounded inode growth.
        if (random_int(1, 50) === 1) {
            $this->pruneStale(max($windowSeconds * 2, 3600));
        }

        $file = rtrim($this->storageDir, '\\/') . '/rl_' . hash('sha256', $bucket) . '.json';
        $now = time();
        $cutoff = $now - $windowSeconds;

        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            return false; // Fail closed on storage errors.
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                return false;
            }
            $raw = stream_get_contents($fp);
            $hits = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
            if (!is_array($hits)) {
                $hits = [];
            }

            $hits = array_values(array_filter($hits, fn (mixed $ts): bool => is_int($ts) && $ts >= $cutoff));
            if (count($hits) >= $maxRequests) {
                return false;
            }

            $hits[] = $now;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($hits));
            fflush($fp);
            return true;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    private function pruneStale(int $maxAgeSeconds): void
    {
        $cutoff = time() - $maxAgeSeconds;
        foreach (glob(rtrim($this->storageDir, '\\/') . '/rl_*.json') ?: [] as $file) {
            $mtime = @filemtime($file);
            if (is_int($mtime) && $mtime < $cutoff) {
                @unlink($file);
            }
        }
    }
}
