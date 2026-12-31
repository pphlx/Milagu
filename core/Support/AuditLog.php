<?php

declare(strict_types=1);

namespace Milagu\Core\Support;

final class AuditLog
{
    public function __construct(private readonly string $logPath)
    {
    }

    /** @param array<string, mixed> $meta */
    public function record(string $actor, string $action, string $target = '', array $meta = []): void
    {
        $dir = dirname($this->logPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $entry = [
            'ts' => gmdate('c'),
            'actor' => $actor,
            'action' => $action,
            'target' => $target,
            'meta' => $meta,
        ];

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES) . "\n";
        @file_put_contents($this->logPath, $line, FILE_APPEND | LOCK_EX);
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $limit = 50): array
    {
        if (!is_file($this->logPath)) {
            return [];
        }
        $lines = file($this->logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return [];
        }
        $slice = array_slice($lines, -$limit);
        $entries = [];
        foreach (array_reverse($slice) as $line) {
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                $entries[] = $decoded;
            }
        }
        return $entries;
    }
}
