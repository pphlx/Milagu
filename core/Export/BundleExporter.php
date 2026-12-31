<?php

declare(strict_types=1);

namespace Milagu\Core\Export;

use Milagu\Modules\Cms\CmsRepository;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Generates a portable, zero-lock-in export archive:
 * manifest.json + content/*.md (YAML frontmatter) + data/*.json + media/
 */
final class BundleExporter
{
    public function __construct(
        private readonly string $milaguVersion,
        private readonly CmsRepository $cms,
        private readonly string $uploadsDir,
    ) {
    }

    public function exportToFile(string $outputZipPath): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP zip extension is required for site export.');
        }

        $dir = dirname($outputZipPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $zip = new ZipArchive();
        if ($zip->open($outputZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create export archive.');
        }

        $items = $this->cms->listItems();
        $checksums = [];

        foreach ($items as $item) {
            $slug = (string) $item['slug'];
            $safeName = str_replace('/', '__', $slug);
            $frontmatter = [
                'title' => $item['title'],
                'slug' => $slug,
                'collection' => $item['collection'],
                'status' => $item['status'],
                'updatedAt' => $item['updated_at'],
            ];
            $md = "---\n";
            foreach ($frontmatter as $k => $v) {
                $md .= $k . ': ' . json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
            }
            $md .= "---\n\n" . (string) ($item['body_md'] ?? '') . "\n";

            $entryPath = "content/{$safeName}.md";
            $zip->addFromString($entryPath, $md);
            $checksums[$entryPath] = hash('sha256', $md);
        }

        $dataJson = (string) json_encode([
            'exportedAt' => gmdate('c'),
            'settings' => $this->cms->allSettings(),
            'items' => $items,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $zip->addFromString('data/cms.json', $dataJson);
        $checksums['data/cms.json'] = hash('sha256', $dataJson);

        if (is_dir($this->uploadsDir)) {
            $root = realpath($this->uploadsDir);
            if ($root !== false) {
                $it = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)
                );
                foreach ($it as $fileInfo) {
                    if (!$fileInfo->isFile()) {
                        continue;
                    }
                    $full = $fileInfo->getPathname();
                    $rel = 'media/' . str_replace('\\', '/', ltrim(substr($full, strlen($root)), '\\/'));
                    $zip->addFile($full, $rel);
                    $hash = hash_file('sha256', $full);
                    if ($hash !== false) {
                        $checksums[$rel] = $hash;
                    }
                }
            }
        }

        $manifest = (string) json_encode([
            'milaguVersion' => $this->milaguVersion,
            'activeTheme' => $this->cms->activeTheme(),
            'exportedAt' => gmdate('c'),
            'checksums' => $checksums,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $zip->addFromString('manifest.json', $manifest);
        $zip->close();

        return $outputZipPath;
    }
}
