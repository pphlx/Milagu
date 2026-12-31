<?php

declare(strict_types=1);

namespace Milagu\Core\Content;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * 2-level sharded file-backed static HTML cache (cache/ab/cd/<sha256>.html).
 * Spreads 500,000+ pages across 65,536 buckets (~7-8 files/dir) so ext4/NTFS
 * directory lookups stay constant-time.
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
        $path = $this->pathFor($key);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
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

    public function sitemapVersion(): string
    {
        $verFile = rtrim($this->cacheDir, '\\/') . '/.sitemap_ver';
        if (!is_file($verFile)) {
            return '0';
        }
        $val = trim((string) @file_get_contents($verFile));
        return $val !== '' ? $val : '0';
    }

    public function bumpSitemapVersion(): void
    {
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0750, true);
        }
        $verFile = rtrim($this->cacheDir, '\\/') . '/.sitemap_ver';
        @file_put_contents($verFile, bin2hex(random_bytes(8)), LOCK_EX);
        $this->forget('seo:sitemap.xml');
    }

    /**
     * Targeted invalidation: removes only the affected page/post cache key
     * (and blog archive for posts) instead of flushing all cached pages.
     */
    public function forgetContent(string $themeSlug, string $slug, string $collection): void
    {
        $layout = $slug === 'home' ? 'home' : ($collection === 'post' ? 'post' : 'page');
        $this->forget("{$themeSlug}:{$layout}:{$slug}");
        $this->forget("{$themeSlug}:page:{$slug}");
        $this->forget("{$themeSlug}:post:{$slug}");
        if ($collection === 'post') {
            $this->forget("{$themeSlug}:archive:blog");
        }
    }

    public function count(): int
    {
        if (!is_dir($this->cacheDir)) {
            return 0;
        }
        $count = 0;
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->cacheDir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($it as $fileInfo) {
            if ($fileInfo->isFile() && str_ends_with($fileInfo->getFilename(), '.html')) {
                $count++;
            }
        }
        return $count;
    }

    public function flush(): int
    {
        if (!is_dir($this->cacheDir)) {
            return 0;
        }
        $count = 0;
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->cacheDir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($it as $fileInfo) {
            if ($fileInfo->isFile() && str_ends_with($fileInfo->getFilename(), '.html')) {
                if (@unlink($fileInfo->getPathname())) {
                    $count++;
                }
            }
        }
        return $count;
    }

    private function pathFor(string $key): string
    {
        $hash = hash('sha256', $key);
        return rtrim($this->cacheDir, '\\/')
            . '/' . substr($hash, 0, 2)
            . '/' . substr($hash, 2, 2)
            . '/' . $hash . '.html';
    }
}
