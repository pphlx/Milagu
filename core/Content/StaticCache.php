<?php

declare(strict_types=1);

namespace Milagu\Core\Content;

/**
 * File-backed static HTML cache for public routes.
 * Invalidated immediately on publish, rollback, or theme switch.
 */
final class StaticCache
{
    public function __construct(private readonly string $cacheDir)
    {
    }

    public function get(string $key): ?string
    {
        $path = $this->pathFor($key);
        if (!is_file($path)) {
            return null;
        }
        $content = file_get_contents($path);
        return is_string($content) ? $content : null;
    }

    public function put(string $key, string $html): void
    {
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0750, true);
        }
        $path = $this->pathFor($key);
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, $html, LOCK_EX);
        rename($tmp, $path);
    }

    public function forget(string $key): void
    {
        $path = $this->pathFor($key);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function flush(): int
    {
        if (!is_dir($this->cacheDir)) {
            return 0;
        }
        $count = 0;
        foreach (glob(rtrim($this->cacheDir, '\\/') . '/*.html') ?: [] as $file) {
            if (is_file($file) && @unlink($file)) {
                $count++;
            }
        }
        return $count;
    }

    private function pathFor(string $key): string
    {
        return rtrim($this->cacheDir, '\\/') . '/' . hash('sha256', $key) . '.html';
    }
}
