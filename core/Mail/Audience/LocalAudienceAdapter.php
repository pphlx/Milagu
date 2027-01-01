<?php

declare(strict_types=1);

namespace Milagu\Core\Mail\Audience;

/**
 * Built-in portable local audience list (zero external account required, CSV exportable).
 */
final class LocalAudienceAdapter implements AudienceAdapterInterface
{
    public function __construct(private readonly string $filePath)
    {
    }

    public function id(): string
    {
        return 'local';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function subscribe(string $email, string $source = 'blog', array $meta = []): array
    {
        $normalized = strtolower(trim($email));
        if (!filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'provider' => 'local', 'duplicate' => false, 'error' => 'Invalid email address.'];
        }

        foreach ($this->listSubscribers() as $row) {
            if (strtolower((string) ($row['email'] ?? '')) === $normalized) {
                return ['ok' => true, 'provider' => 'local', 'duplicate' => true, 'error' => ''];
            }
        }

        $dir = dirname($this->filePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $line = json_encode([
            'email' => $normalized,
            'source' => substr(trim($source), 0, 120),
            'status' => 'subscribed',
            'created_at' => gmdate('c'),
        ], JSON_UNESCAPED_SLASHES);
        if ($line === false) {
            return ['ok' => false, 'provider' => 'local', 'duplicate' => false, 'error' => 'Encode failed.'];
        }
        @file_put_contents($this->filePath, $line . "\n", FILE_APPEND | LOCK_EX);
        @chmod($this->filePath, 0600);
        return ['ok' => true, 'provider' => 'local', 'duplicate' => false, 'error' => ''];
    }

    /** @return list<array<string, mixed>> */
    public function listSubscribers(): array
    {
        if (!is_file($this->filePath) || !is_readable($this->filePath)) {
            return [];
        }
        $out = [];
        $lines = file($this->filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $row = json_decode($line, true);
            if (is_array($row) && isset($row['email'])) {
                $out[] = $row;
            }
        }
        return $out;
    }

    public function exportCsv(): string
    {
        $rows = ["email,source,status,created_at"];
        foreach ($this->listSubscribers() as $sub) {
            $escape = static function (string $v): string {
                // Guard against CSV formula injection in spreadsheet tools.
                if ($v !== '' && str_contains("=+-@\t\r", $v[0])) {
                    $v = "'" . $v;
                }
                return '"' . str_replace('"', '""', $v) . '"';
            };
            $rows[] = implode(',', [
                $escape((string) ($sub['email'] ?? '')),
                $escape((string) ($sub['source'] ?? '')),
                $escape((string) ($sub['status'] ?? 'subscribed')),
                $escape((string) ($sub['created_at'] ?? '')),
            ]);
        }
        return implode("\n", $rows) . "\n";
    }
}
