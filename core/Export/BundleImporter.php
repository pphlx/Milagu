<?php

declare(strict_types=1);

namespace Milagu\Core\Export;

use Milagu\Core\Content\BlockValidator;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Media\MediaManager;
use Milagu\Modules\Cms\CmsRepository;
use RuntimeException;
use ZipArchive;

/**
 * Verifies SHA-256 checksums and imports a portable Milagu export archive.
 * Supports dry-run validation before modifying live data.
 * Enforces strict media extension/MIME/SVG validation, settings key allowlist, and zip-bomb caps.
 */
final class BundleImporter
{
    public const MAX_ENTRIES = 20_000;
    public const MAX_UNCOMPRESSED_BYTES = 536_870_912; // 512 MB

    /** @var list<string> */
    private const ALLOWED_SETTINGS = ['site_name', 'site_tagline', 'active_theme', 'theme_tokens'];

    public function __construct(
        private readonly CmsRepository $cms,
        private readonly string $uploadsDir,
        private readonly ?ThemeLoader $themes = null,
        private readonly ?MediaManager $media = null,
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
            if ($zip->numFiles > self::MAX_ENTRIES) {
                return ['ok' => false, 'itemsImported' => 0, 'mediaImported' => 0, 'settingsImported' => 0, 'errors' => ['Export archive exceeds maximum entry limit.']];
            }
            $errors = [];
            $totalSize = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (!is_string($name) || !$this->isSafeEntry($name)) {
                    $errors[] = 'Unsafe path in archive: ' . (string) $name;
                    continue;
                }
                $opsys = 0;
                $attr = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX) {
                    if ((($attr >> 16) & 0170000) === 0120000) {
                        $errors[] = 'Disallowed symlink in archive: ' . $name;
                        continue;
                    }
                }
                $stat = $zip->statIndex($i);
                $size = is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;
                $totalSize += max(0, $size);
                if ($totalSize > self::MAX_UNCOMPRESSED_BYTES) {
                    $errors[] = 'Export archive exceeds maximum uncompressed size limit (512 MB).';
                    break;
                }
                if (str_starts_with($name, 'media/') && !str_ends_with($name, '/')) {
                    $base = basename(str_replace('\\', '/', $name));
                    $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
                    if (str_starts_with($base, '.') || !array_key_exists($ext, MediaManager::ALLOWED_TYPES)) {
                        $errors[] = 'Disallowed media file in archive: ' . $name;
                    }
                    $lowerBase = strtolower($base);
                    foreach (['.php', '.phtml', '.phar', '.htaccess', '.sh', '.exe'] as $banned) {
                        if (str_contains($lowerBase, $banned)) {
                            $errors[] = 'Forbidden executable extension in archive: ' . $name;
                        }
                    }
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

            $hasJsonl = $zip->locateName('data/items.jsonl') !== false;
            if (!array_key_exists('data/cms.json', $manifest['checksums'])) {
                return ['ok' => false, 'itemsImported' => 0, 'mediaImported' => 0, 'settingsImported' => 0, 'errors' => ['data/cms.json is missing from manifest checksums.']];
            }
            if ($hasJsonl && !array_key_exists('data/items.jsonl', $manifest['checksums'])) {
                return ['ok' => false, 'itemsImported' => 0, 'mediaImported' => 0, 'settingsImported' => 0, 'errors' => ['data/items.jsonl is missing from manifest checksums.']];
            }

            $dataRaw = $zip->getFromName('data/cms.json');
            $data = is_string($dataRaw) ? json_decode($dataRaw, true) : null;
            if (!is_array($data)) {
                return ['ok' => false, 'itemsImported' => 0, 'mediaImported' => 0, 'settingsImported' => 0, 'errors' => ['Missing or invalid data/cms.json.']];
            }

            $settings = is_array($data['settings'] ?? null) ? $data['settings'] : [];
            $legacyItems = is_array($data['items'] ?? null) ? $data['items'] : [];
            $mediaEntries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_starts_with($name, 'media/') && !str_ends_with($name, '/')) {
                    if (!array_key_exists($name, $manifest['checksums'])) {
                        return ['ok' => false, 'itemsImported' => 0, 'mediaImported' => 0, 'settingsImported' => 0, 'errors' => ['Unverified media file missing from manifest checksums: ' . $name]];
                    }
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
                $k = (string) $key;
                if (!in_array($k, self::ALLOWED_SETTINGS, true)) {
                    continue;
                }
                $sval = (string) $val;
                if ($k === 'active_theme' && preg_match('/^[a-z0-9][a-z0-9-]{1,48}$/', $sval) !== 1) {
                    continue;
                }
                if ($k === 'theme_tokens') {
                    $decodedTokens = json_decode($sval, true);
                    if (!is_array($decodedTokens)) {
                        continue;
                    }
                    $safeTokens = [];
                    $tokenDefs = [];
                    if ($this->themes !== null) {
                        try {
                            $m = $this->themes->loadManifest($this->cms->activeTheme());
                            $tokenDefs = is_array($m['tokens'] ?? null) ? $m['tokens'] : [];
                        } catch (\Throwable) {
                            $tokenDefs = [];
                        }
                    }
                    foreach ($decodedTokens as $tk => $tv) {
                        $tks = (string) $tk;
                        $def = is_array($tokenDefs[$tks] ?? null) ? $tokenDefs[$tks] : [];
                        if (ThemeLoader::isSafeTokenValue($tv, $def)) {
                            $safeTokens[$tks] = trim((string) $tv);
                        }
                    }
                    $sval = (string) json_encode($safeTokens, JSON_UNESCAPED_SLASHES);
                }
                $this->cms->setSetting($k, $sval);
                $settingsImported++;
            }

            $blockDefs = [];
            if ($this->themes !== null) {
                try {
                    $manifestData = $this->themes->loadManifest($this->cms->activeTheme());
                    $blockDefs = is_array($manifestData['blocks'] ?? null) ? $manifestData['blocks'] : [];
                } catch (\Throwable) {
                    $blockDefs = [];
                }
            }

            $itemsImported = 0;
            $importOne = function (array $item) use ($actor, $blockDefs, &$itemsImported): void {
                if (!isset($item['slug'], $item['title'])) {
                    return;
                }
                $slug = trim((string) $item['slug']);
                $title = trim((string) $item['title']);
                $collection = trim((string) ($item['collection'] ?? 'page'));
                if (preg_match('/^[a-z0-9][a-z0-9-\/]{0,120}$/', $slug) !== 1 || $title === '') {
                    return;
                }
                if (!in_array($collection, ['page', 'post'], true)) {
                    $collection = 'page';
                }
                $rawBlocks = is_array($item['blocks'] ?? null) ? $item['blocks'] : [];
                $blocks = [];
                if ($this->themes !== null && $blockDefs !== []) {
                    foreach ($rawBlocks as $block) {
                        if (!is_array($block) || !isset($block['type'])) {
                            continue;
                        }
                        $type = (string) $block['type'];
                        if (!isset($blockDefs[$type]) || !is_array($blockDefs[$type])) {
                            continue;
                        }
                        $schema = is_array($blockDefs[$type]['schema'] ?? null) ? $blockDefs[$type]['schema'] : [];
                        if (BlockValidator::validate($block['data'] ?? [], $schema) === []) {
                            $blocks[] = $block;
                        }
                    }
                } else {
                    $blocks = $rawBlocks;
                }
                $saved = $this->cms->saveDraft(
                    $collection,
                    $slug,
                    $title,
                    (string) ($item['body_md'] ?? ''),
                    $blocks,
                    $actor,
                    'Imported from bundle'
                );
                if (($item['status'] ?? '') === 'published') {
                    $this->cms->publish($slug, $saved['revisionId'], $actor);
                }
                $itemsImported++;
            };

            if ($hasJsonl) {
                $stream = $zip->getStream('data/items.jsonl');
                if (is_resource($stream)) {
                    while (($line = fgets($stream, 4_194_304)) !== false) {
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
                    $rel = basename(str_replace('\\', '/', substr($entry, strlen('media/'))));
                    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
                    if ($rel === '' || str_starts_with($rel, '.') || !array_key_exists($ext, MediaManager::ALLOWED_TYPES)) {
                        continue;
                    }
                    $bytes = $zip->getFromName($entry);
                    if (!is_string($bytes)) {
                        continue;
                    }
                    if ($ext === 'svg' && MediaManager::containsDangerousSvg($bytes)) {
                        continue;
                    }
                    $tmpFile = rtrim(sys_get_temp_dir(), '\\/') . '/mlg_imp_' . bin2hex(random_bytes(6)) . '.' . $ext;
                    file_put_contents($tmpFile, $bytes, LOCK_EX);
                    try {
                        if ($this->media !== null) {
                            $stored = $this->media->store($rel, $tmpFile, strlen($bytes), $actor, false);
                            if ($stored['ok']) {
                                $mediaImported++;
                            }
                        } else {
                            if (function_exists('finfo_open')) {
                                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                                $mime = $finfo !== false ? strtolower((string) finfo_file($finfo, $tmpFile)) : '';
                                if ($mime !== '' && !in_array($mime, MediaManager::ALLOWED_TYPES[$ext], true)) {
                                    continue;
                                }
                            }
                            $safeStoredName = bin2hex(random_bytes(12)) . '.' . $ext;
                            $dest = rtrim($this->uploadsDir, '\\/') . '/' . $safeStoredName;
                            file_put_contents($dest, $bytes, LOCK_EX);
                            $mediaImported++;
                        }
                    } finally {
                        @unlink($tmpFile);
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
            && preg_match('#(^|/)\.\.(/|$)#', $normalized) !== 1
            && !str_contains($normalized, "\0")
            && preg_match('/^[a-zA-Z0-9]:/', $normalized) !== 1;
    }
}
