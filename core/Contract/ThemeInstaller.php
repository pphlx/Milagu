<?php

declare(strict_types=1);

namespace Milagu\Core\Contract;

use ZipArchive;

/**
 * Installs a zipped Contract v1 theme pack safely into themes/<slug>/.
 * Validates path traversal, theme.json schema, and requiresMilagu before touching themes/.
 */
final class ThemeInstaller
{
    public const MAX_ENTRIES = 2_000;
    public const MAX_UNCOMPRESSED_BYTES = 52_428_800; // 50 MB

    public function __construct(
        private readonly string $themesDir,
        private readonly string $milaguVersion,
    ) {
    }

    /**
     * @return array{ok: bool, slug?: string, updated?: bool, errors: list<string>}
     */
    public function installFromZip(string $zipPath, bool $allowUpdate = false): array
    {
        if (!class_exists(ZipArchive::class)) {
            return ['ok' => false, 'errors' => ['PHP zip extension is required to install theme packs.']];
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'errors' => ['Unable to open theme zip archive.']];
        }

        $stageDir = rtrim(sys_get_temp_dir(), '\\/') . '/milagu_theme_' . bin2hex(random_bytes(6));
        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                return ['ok' => false, 'errors' => ['Theme archive exceeds maximum entry limit.']];
            }
            $totalSize = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (!is_string($name)) {
                    return ['ok' => false, 'errors' => ['Corrupted zip entry.']];
                }
                $norm = str_replace('\\', '/', $name);
                if (
                    str_starts_with($norm, '/') ||
                    preg_match('#(^|/)\.\.(/|$)#', $norm) === 1 ||
                    str_contains($norm, "\0") ||
                    preg_match('/^[a-zA-Z]:/', $norm) === 1
                ) {
                    return ['ok' => false, 'errors' => ['Archive failed path-traversal check: ' . $name]];
                }
                $opsys = 0;
                $attr = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX) {
                    if ((($attr >> 16) & 0170000) === 0120000) {
                        return ['ok' => false, 'errors' => ['Archive contains disallowed symlink entry: ' . $name]];
                    }
                }
                $stat = $zip->statIndex($i);
                $totalSize += max(0, is_array($stat) ? (int) ($stat['size'] ?? 0) : 0);
                if ($totalSize > self::MAX_UNCOMPRESSED_BYTES) {
                    return ['ok' => false, 'errors' => ['Theme archive exceeds maximum uncompressed size limit (50 MB).']];
                }
            }

            if (!mkdir($stageDir, 0750, true) && !is_dir($stageDir)) {
                return ['ok' => false, 'errors' => ['Unable to create staging directory.']];
            }

            if (!$zip->extractTo($stageDir)) {
                return ['ok' => false, 'errors' => ['Failed to extract theme archive.']];
            }

            // Support either theme.json at root or inside a single top-level folder.
            $themeRoot = $stageDir;
            if (!is_file($themeRoot . '/theme.json')) {
                $entries = array_values(array_filter(
                    scandir($stageDir) ?: [],
                    fn (string $e): bool => $e !== '.' && $e !== '..' && is_dir($stageDir . '/' . $e)
                ));
                if (count($entries) === 1 && is_file($stageDir . '/' . $entries[0] . '/theme.json')) {
                    $themeRoot = $stageDir . '/' . $entries[0];
                }
            }

            $errors = ThemeLoader::validateManifestFile($themeRoot . '/theme.json', $this->milaguVersion);
            if ($errors !== []) {
                return ['ok' => false, 'errors' => $errors];
            }

            $manifest = json_decode((string) file_get_contents($themeRoot . '/theme.json'), true);
            $slug = (string) ($manifest['slug'] ?? '');
            if (preg_match('/^[a-z0-9][a-z0-9-]{1,48}$/', $slug) !== 1) {
                return ['ok' => false, 'errors' => ['Invalid theme slug in theme.json.']];
            }

            $dest = rtrim($this->themesDir, '\\/') . '/' . $slug;
            $updated = false;
            if (is_dir($dest)) {
                if (!$allowUpdate) {
                    return ['ok' => false, 'errors' => ["Theme '{$slug}' already exists. Enable update-in-place or bump slug."]];
                }
                // Safe atomic in-place update: stage backup, replace, restore on failure.
                $backup = rtrim($this->themesDir, '\\/') . '/.bak_' . $slug . '_' . bin2hex(random_bytes(4));
                if (!rename($dest, $backup)) {
                    return ['ok' => false, 'errors' => ["Unable to back up existing theme '{$slug}' for update."]];
                }
                try {
                    $this->copyDir($themeRoot, $dest);
                    $this->cleanupDir($backup);
                    $updated = true;
                } catch (\Throwable $e) {
                    if (is_dir($dest)) {
                        $this->cleanupDir($dest);
                    }
                    @rename($backup, $dest);
                    return ['ok' => false, 'errors' => ["Theme update failed and was rolled back: " . $e->getMessage()]];
                }
            } else {
                if (!is_dir($this->themesDir)) {
                    @mkdir($this->themesDir, 0750, true);
                }
                $this->copyDir($themeRoot, $dest);
            }

            return ['ok' => true, 'slug' => $slug, 'updated' => $updated, 'errors' => []];
        } finally {
            $zip->close();
            $this->cleanupStageDir($stageDir);
        }
    }

    private function cleanupDir(string $dir): void
    {
        $real = realpath($dir);
        $themesReal = realpath($this->themesDir);
        if ($real === false || $themesReal === false || !str_starts_with($real, $themesReal . DIRECTORY_SEPARATOR)) {
            return;
        }
        foreach (@scandir($real) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $real . DIRECTORY_SEPARATOR . $entry;
            if (is_link($path) || is_file($path)) {
                @unlink($path);
            } elseif (is_dir($path)) {
                $this->cleanupDir($path);
            }
        }
        @rmdir($real);
    }

    private function cleanupStageDir(string $dir): void
    {
        $tmpRoot = realpath(sys_get_temp_dir());
        $stageReal = realpath($dir);
        if ($tmpRoot === false || $stageReal === false || !str_starts_with($stageReal, $tmpRoot . DIRECTORY_SEPARATOR)) {
            return;
        }
        $items = @scandir($stageReal) ?: [];
        foreach ($items as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $stageReal . DIRECTORY_SEPARATOR . $entry;
            if (is_link($path) || is_file($path)) {
                @unlink($path);
            } elseif (is_dir($path)) {
                $this->cleanupStageDir($path);
            }
        }
        @rmdir($stageReal);
    }

    private function copyDir(string $src, string $dst): void
    {
        if (!is_dir($dst)) {
            @mkdir($dst, 0750, true);
        }
        foreach (scandir($src) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $s = $src . '/' . $entry;
            $d = $dst . '/' . $entry;
            if (is_dir($s)) {
                $this->copyDir($s, $d);
            } else {
                copy($s, $d);
            }
        }
    }
}
