<?php

declare(strict_types=1);

namespace Milagu\Core\Export;

use Milagu\Modules\Cms\CmsRepository;
use RuntimeException;
use ZipArchive;

/**
 * Verifies SHA-256 checksums and imports a portable Milagu export archive.
 * Supports dry-run validation before modifying live data.
 */
final class BundleImporter
{
    public function __construct(
        private readonly CmsRepository $cms,
        private readonly string $uploadsDir,
    ) {
    }

    /**
     * @return array{ok: bool, itemsImported: int, mediaImported: int, settingsImported: int, errors: list<string>}
     */
    public function importFromFile(string $zipPath, string $actor = 'admin', bool $dryRun = false): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP zip extension is required for site import.');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'itemsImported' => 0, 'mediaImported' => 0, 'settingsImported' => 0, 'errors' => ['Unable to open export zip archive.']];
        }

        try {
            $errors = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (!is_string($name) || !$this->isSafeEntry($name)) {
                    $errors[] = 'Unsafe path in archive: ' . (string) $name;
                }
            }
            if ($errors !== []) {
                return ['ok' => false, 'itemsImported' => 0, 'mediaImported' => 0, 'settingsImported' => 0, 'errors' => $errors];
            }

            $manifestRaw = $zip->getFromName('manifest.json');
            $manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
            if (!is_array($manifest) || !isset($manifest['checksums']) || !is_array($manifest['checksums'])) {
                return ['ok' => false, 'itemsImported' => 0, 'mediaImported' => 0, 'settingsImported' => 0, 'errors' => ['Missing or invalid manifest.json.']];
            }

            foreach ($manifest['checksums'] as $relPath => $expectedHash) {
                $bytes = $zip->getFromName((string) $relPath);
                if (!is_string($bytes)) {
                    $errors[] = 'Missing file referenced in manifest: ' . $relPath;
                    continue;
                }
                if (!hash_equals(strtolower((string) $expectedHash), hash('sha256', $bytes))) {
                    $errors[] = 'Checksum mismatch: ' . $relPath;
                }
            }
            if ($errors !== []) {
                return ['ok' => false, 'itemsImported' => 0, 'mediaImported' => 0, 'settingsImported' => 0, 'errors' => $errors];
            }

            $dataRaw = $zip->getFromName('data/cms.json');
            $data = is_string($dataRaw) ? json_decode($dataRaw, true) : null;
            if (!is_array($data)) {
                return ['ok' => false, 'itemsImported' => 0, 'mediaImported' => 0, 'settingsImported' => 0, 'errors' => ['Missing or invalid data/cms.json.']];
            }

            $settings = is_array($data['settings'] ?? null) ? $data['settings'] : [];
            $hasJsonl = $zip->locateName('data/items.jsonl') !== false;
            $legacyItems = is_array($data['items'] ?? null) ? $data['items'] : [];
            $mediaEntries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_starts_with($name, 'media/') && !str_ends_with($name, '/')) {
                    $mediaEntries[] = $name;
                }
            }

            if ($dryRun) {
                $count = $hasJsonl ? (int) ($data['itemCount'] ?? 0) : count($legacyItems);
                return [
                    'ok' => true,
                    'itemsImported' => $count,
                    'mediaImported' => count($mediaEntries),
                    'settingsImported' => count($settings),
                    'errors' => [],
                ];
            }

            $settingsImported = 0;
            foreach ($settings as $key => $val) {
                $this->cms->setSetting((string) $key, (string) $val);
                $settingsImported++;
            }

            $itemsImported = 0;
            $importOne = function (array $item) use ($actor, &$itemsImported): void {
                if (!isset($item['slug'], $item['title'])) {
                    return;
                }
                $blocks = is_array($item['blocks'] ?? null) ? $item['blocks'] : [];
                $saved = $this->cms->saveDraft(
                    (string) ($item['collection'] ?? 'page'),
                    (string) $item['slug'],
                    (string) $item['title'],
                    (string) ($item['body_md'] ?? ''),
                    $blocks,
                    $actor,
                    'Imported from bundle'
                );
                if (($item['status'] ?? '') === 'published') {
                    $this->cms->publish((string) $item['slug'], $saved['revisionId'], $actor);
                }
                $itemsImported++;
            };

            if ($hasJsonl) {
                $stream = $zip->getStream('data/items.jsonl');
                if (is_resource($stream)) {
                    while (($line = fgets($stream)) !== false) {
                        $line = trim($line);
                        if ($line === '') {
                            continue;
                        }
                        $decoded = json_decode($line, true);
                        if (is_array($decoded)) {
                            $importOne($decoded);
                        }
                    }
                    fclose($stream);
                }
            } else {
                foreach ($legacyItems as $item) {
                    if (is_array($item)) {
                        $importOne($item);
                    }
                }
            }

            $mediaImported = 0;
            if ($mediaEntries !== []) {
                if (!is_dir($this->uploadsDir)) {
                    @mkdir($this->uploadsDir, 0750, true);
                }
                foreach ($mediaEntries as $entry) {
                    $rel = substr($entry, strlen('media/'));
                    $dest = rtrim($this->uploadsDir, '\\/') . '/' . $rel;
                    $destDir = dirname($dest);
                    if (!is_dir($destDir)) {
                        @mkdir($destDir, 0750, true);
                    }
                    $bytes = $zip->getFromName($entry);
                    if (is_string($bytes)) {
                        file_put_contents($dest, $bytes, LOCK_EX);
                        $mediaImported++;
                    }
                }
            }

            return [
                'ok' => true,
                'itemsImported' => $itemsImported,
                'mediaImported' => $mediaImported,
                'settingsImported' => $settingsImported,
                'errors' => [],
            ];
        } finally {
            $zip->close();
        }
    }

    private function isSafeEntry(string $name): bool
    {
        $normalized = str_replace('\\', '/', $name);
        return $normalized !== ''
            && !str_starts_with($normalized, '/')
            && !str_contains($normalized, '../')
            && !str_contains($normalized, "\0")
            && preg_match('/^[a-zA-Z0-9]:/', $normalized) !== 1;
    }
}
