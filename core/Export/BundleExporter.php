<?php

declare(strict_types=1);

namespace Milagu\Core\Export;

use Milagu\Modules\Cms\CmsRepository;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Streaming, bounded-memory export archive builder.
 * Streams content items in 500-row cursor chunks to data/items.jsonl
 * so even 500,000-row sites export without loading the table into RAM.
 */
final class BundleExporter
{
    private const CHUNK_SIZE = 500;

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

        $tmpJsonl = rtrim($dir, '\\/') . '/.export_items_' . bin2hex(random_bytes(6)) . '.jsonl';
        $jsonlFp = fopen($tmpJsonl, 'wb');
        if ($jsonlFp === false) {
            $zip->close();
            throw new RuntimeException('Unable to create temporary export stream.');
        }

        $checksums = [];
        $itemCount = 0;

        try {
            $cursor = null;
            do {
                $chunk = $this->cms->listSummariesCursor(null, null, null, self::CHUNK_SIZE, $cursor, true);
                foreach ($chunk['items'] as $item) {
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

                    fwrite($jsonlFp, json_encode($item, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
                    $itemCount++;
                }
                $cursor = $chunk['nextCursor'];
            } while ($chunk['hasMore']);

            fclose($jsonlFp);
            $jsonlFp = null;

            $zip->addFile($tmpJsonl, 'data/items.jsonl');
            $jsonlHash = hash_file('sha256', $tmpJsonl);
            if ($jsonlHash !== false) {
                $checksums['data/items.jsonl'] = $jsonlHash;
            }

            $metaJson = (string) json_encode([
                'format' => 'jsonl-v2',
                'exportedAt' => gmdate('c'),
                'itemCount' => $itemCount,
                'settings' => $this->cms->allSettings(),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $zip->addFromString('data/cms.json', $metaJson);
            $checksums['data/cms.json'] = hash('sha256', $metaJson);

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
                'itemCount' => $itemCount,
                'checksums' => $checksums,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            $zip->addFromString('manifest.json', $manifest);
            $zip->close();

            return $outputZipPath;
        } finally {
            if (is_resource($jsonlFp)) {
                fclose($jsonlFp);
            }
            @unlink($tmpJsonl);
        }
    }
}
