<?php

declare(strict_types=1);

namespace Milagu\Core;

final class Env
{
    /** @param array<string, string> $values */
    private function __construct(private readonly array $values)
    {
    }

    public static function load(string $filePath): self
    {
        $values = [];
        if (is_file($filePath) && is_readable($filePath)) {
            $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (is_array($lines)) {
                foreach ($lines as $line) {
                    $trimmed = trim($line);
                    if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                        continue;
                    }
                    $eqPos = strpos($trimmed, '=');
                    if ($eqPos === false) {
                        continue;
                    }
                    $key = trim(substr($trimmed, 0, $eqPos));
                    $val = trim(substr($trimmed, $eqPos + 1));
                    if (str_starts_with($val, '"') && str_ends_with($val, '"') && strlen($val) >= 2) {
                        $val = substr($val, 1, -1);
                        $val = str_replace(['\\"', '\\\\'], ['"', '\\'], $val);
                    } elseif (str_starts_with($val, "'") && str_ends_with($val, "'") && strlen($val) >= 2) {
                        $val = substr($val, 1, -1);
                    }
                    if ($key !== '') {
                        $values[$key] = $val;
                    }
                }
            }
        }
        return new self($values);
    }

    /** @param array<string, string> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    public function get(string $key, string $default = ''): string
    {
        if (array_key_exists($key, $this->values)) {
            return $this->values[$key];
        }
        $envVal = $_ENV[$key] ?? $_SERVER[$key] ?? null;
        return is_string($envVal) ? $envVal : $default;
    }

    public function getInt(string $key, int $default = 0): int
    {
        $raw = $this->get($key, '');
        return $raw !== '' && is_numeric($raw) ? (int) $raw : $default;
    }

    public function getBool(string $key, bool $default = false): bool
    {
        $raw = strtolower($this->get($key, ''));
        return match ($raw) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => $default,
        };
    }

    public function isDev(): bool
    {
        $env = strtolower($this->get('APP_ENV', 'production'));
        return in_array($env, ['dev', 'local', 'development', 'test'], true);
    }
}
