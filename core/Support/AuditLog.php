<?php

declare(strict_types=1);

namespace Milagu\Core\Support;

/**
 * Append-only JSON-lines audit logger with:
 * - Constant-memory 64 KB tail reads (never loads full file into RAM)
 * - Automatic size-based rotation (10 MB active file, keeps 3 rotated archives)
 */
final class AuditLog
{
    private const TAIL_MAX_BYTES = 65536;
    private const MAX_ACTIVE_BYTES = 10_485_760; // 10 MB
    private const KEEP_ARCHIVES = 3;

    public function __construct(
        private readonly string $logPath,
        private readonly int $maxActiveBytes = self::MAX_ACTIVE_BYTES,
    ) {
    }

    /** @param array<string, mixed> $meta */
    public function record(string $actor, string $action, string $target = '', array $meta = []): void
    {
        $dir = dirname($this->logPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $this->rotateIfNeeded();

        $entry = [
            'ts' => gmdate('c'),
            'actor' => $actor,
            'action' => $action,
            'target' => $target,
            'meta' => $meta,
        ];

        $isNew = !is_file($this->logPath);
        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . "\n";
        @file_put_contents($this->logPath, $line, FILE_APPEND | LOCK_EX);
        if ($isNew && is_file($this->logPath)) {
            @chmod($this->logPath, 0600);
        }
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit = 50): array
    {
        if (!is_file($this->logPath)) {
            return [];
        }

        $fp = @fopen($this->logPath, 'rb');
        if ($fp === false) {
            return [];
        }

        try {
            $size = filesize($this->logPath);
            if (!is_int($size) || $size <= 0) {
                return [];
            }

            $readLen = min($size, self::TAIL_MAX_BYTES);
            $offset = $size - $readLen;
            fseek($fp, $offset);
            $chunk = fread($fp, $readLen);
            if (!is_string($chunk) || $chunk === '') {
                return [];
            }

            $lines = explode("\n", trim($chunk));
            if ($offset > 0 && count($lines) > 1) {
                array_shift($lines);
            }

            $slice = array_slice($lines, -$limit);
            $entries = [];
            foreach (array_reverse($slice) as $line) {
                if ($line === '') {
                    continue;
                }
                $decoded = json_decode($line, true);
                if (is_array($decoded)) {
                    $entries[] = $decoded;
                }
            }
            return $entries;
        } finally {
            fclose($fp);
        }
    }

    private function rotateIfNeeded(): void
    {
        if (!is_file($this->logPath)) {
            return;
        }
        clearstatcache(true, $this->logPath);
        $size = @filesize($this->logPath);
        if (!is_int($size) || $size < $this->maxActiveBytes) {
            return;
        }

        for ($i = self::KEEP_ARCHIVES; $i >= 1; $i--) {
            $src = $i === 1 ? $this->logPath : $this->logPath . '.' . ($i - 1);
            $dst = $this->logPath . '.' . $i;
            if (is_file($src)) {
                @rename($src, $dst);
            }
        }
    }
}
