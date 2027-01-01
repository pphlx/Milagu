<?php

declare(strict_types=1);

namespace Milagu\Core\Http;

use Milagu\Core\Content\StaticCache;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Db\Database;
use Milagu\Core\Db\Migrator;
use Milagu\Core\Support\AuditLog;
use Milagu\Core\Support\IntegrityChecker;
use Milagu\Core\Support\PhpSecurityGate;
use ZipArchive;

/**
 * Signed HTTPS deploy receiver (POST /_milagu/deploy).
 * Works on any shared host with zero cPanel Git config, zero SSH keys, and zero exec().
 */
final class DeployReceiver
{
    public const MAX_CLOCK_SKEW_SECONDS = 300;
    public const MAX_ARCHIVE_ENTRIES = 10_000;
    public const MAX_UNCOMPRESSED_BYTES = 268_435_456; // 256 MB

    public function __construct(
        private readonly string $releasesDir,
        private readonly string $deploySecret,
        private readonly int $keepReleases,
        private readonly AuditLog $audit,
        private readonly bool $allowPhpBackport = false,
        private readonly ?Database $db = null,
        private readonly ?string $backupDir = null,
        private readonly ?string $trustedPublicKey = null,
        private readonly bool $requireSignedCore = false,
        private readonly ?StaticCache $cache = null,
    ) {
    }

    /**
     * Resolves the currently active atomic release pointer safely.
     *
     * @return array{id: string, dir: string}|null
     */
    public static function resolveActiveRelease(string $releasesDir): ?array
    {
        $pointerFile = rtrim($releasesDir, '\\/') . '/active.php';
        if (!is_file($pointerFile)) {
            return null;
        }
        $id = include $pointerFile;
        if (!is_string($id) || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{1,63}$/', $id) !== 1) {
            return null;
        }
        $dir = rtrim($releasesDir, '\\/') . '/' . $id;
        if (!is_dir($dir) || !is_file($dir . '/core/bootstrap.php')) {
            return null;
        }
        return ['id' => $id, 'dir' => $dir];
    }

    public function handle(Request $request): Response
    {
        if ($request->bodyTooLarge) {
            return Response::json(['error' => 'Deploy payload exceeds maximum allowed size (32 MB).'], 413);
        }
        if ($this->deploySecret === '') {
            return Response::json(['error' => 'Deploy secret is not configured.'], 503);
        }

        $signature = $request->header('X-Milagu-Signature-256');
        $timestamp = $request->header('X-Milagu-Timestamp');
        $nonce = $request->header('X-Milagu-Nonce');

        if ($signature === '' || $timestamp === '' || $nonce === '' || !ctype_digit($timestamp)) {
            return Response::json(['error' => 'Missing required deploy signature headers.'], 401);
        }

        if (abs(time() - (int) $timestamp) > self::MAX_CLOCK_SKEW_SECONDS) {
            return Response::json(['error' => 'Deploy timestamp outside allowed window.'], 401);
        }

        $expectedHex = hash_hmac('sha256', $timestamp . '.' . $nonce . '.' . $request->rawBody, $this->deploySecret);
        $providedHex = str_starts_with($signature, 'sha256=') ? substr($signature, 7) : $signature;
        if (!hash_equals($expectedHex, $providedHex)) {
            $this->audit->record('deploy', 'deploy.rejected', '', ['reason' => 'bad_signature', 'ip' => $request->ip]);
            return Response::json(['error' => 'Invalid deploy signature.'], 401);
        }

        if (!$this->consumeNonce($nonce)) {
            return Response::json(['error' => 'Replay detected (nonce already used).'], 409);
        }

        $phpCheck = PhpSecurityGate::evaluate(null, $this->allowPhpBackport);
        if (!$phpCheck['ok']) {
            return Response::json(['error' => $phpCheck['message']], 412);
        }

        $payload = json_decode($request->rawBody, true);
        if (!is_array($payload)) {
            return Response::json(['error' => 'Invalid JSON payload.'], 400);
        }

        $releaseId = (string) ($payload['releaseId'] ?? '');
        $archiveB64 = (string) ($payload['archiveBase64'] ?? '');
        $expectedSha = strtolower((string) ($payload['sha256'] ?? ''));
        $commit = (string) ($payload['commit'] ?? '');
        unset($payload); // Release decoded JSON array before base64_decode to cut peak RAM.

        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{1,63}$/', $releaseId) !== 1) {
            return Response::json(['error' => 'Invalid releaseId format.'], 400);
        }

        $zipBytes = base64_decode($archiveB64, true);
        if (!is_string($zipBytes) || $zipBytes === '') {
            return Response::json(['error' => 'Invalid release archive payload.'], 400);
        }

        $actualSha = hash('sha256', $zipBytes);
        if ($expectedSha === '' || !hash_equals($expectedSha, $actualSha)) {
            return Response::json(['error' => 'Archive SHA-256 checksum mismatch.'], 422);
        }

        if (!class_exists(ZipArchive::class)) {
            return Response::json(['error' => 'PHP zip extension is required for atomic deploys.'], 500);
        }

        if (!is_dir($this->releasesDir)) {
            @mkdir($this->releasesDir, 0750, true);
        }

        $targetDir = rtrim($this->releasesDir, '\\/') . '/' . $releaseId;
        if (is_dir($targetDir)) {
            return Response::json(['error' => 'Release ID already exists.'], 409);
        }

        $tmpZip = rtrim($this->releasesDir, '\\/') . '/.tmp_' . bin2hex(random_bytes(8)) . '.zip';
        file_put_contents($tmpZip, $zipBytes);
        unset($zipBytes);

        $activated = false;
        try {
            $zip = new ZipArchive();
            if ($zip->open($tmpZip) !== true) {
                return Response::json(['error' => 'Failed to open release zip archive.'], 422);
            }

            if (!$this->extractSafely($zip, $targetDir)) {
                $zip->close();
                return Response::json(['error' => 'Archive failed path-traversal safety checks.'], 422);
            }
            $zip->close();

            // Optionally verify incoming release core integrity & PQC signature before activation.
            // In strict mode (REQUIRE_SIGNED_CORE=true), reject archives that omit core/ or core-manifest.json.
            if ($this->requireSignedCore || ($this->trustedPublicKey !== null && trim($this->trustedPublicKey) !== '')) {
                if ($this->requireSignedCore && !is_file($targetDir . '/core/core-manifest.json')) {
                    $this->audit->record('deploy', 'deploy.signature_rejected', $releaseId, ['reason' => 'Missing core/core-manifest.json under REQUIRE_SIGNED_CORE=true']);
                    return Response::json([
                        'error' => 'Incoming release must include a signed core/core-manifest.json (REQUIRE_SIGNED_CORE=true).',
                    ], 422);
                }
                if (is_dir($targetDir . '/core')) {
                    $incomingChecker = new IntegrityChecker(
                        $targetDir . '/core',
                        $this->trustedPublicKey,
                        $this->requireSignedCore,
                    );
                    $incomingStatus = $incomingChecker->verify();
                    if (!$incomingStatus['valid']) {
                        $this->audit->record('deploy', 'deploy.signature_rejected', $releaseId, ['reason' => $incomingStatus['message']]);
                        return Response::json([
                            'error' => 'Incoming release failed core signature verification.',
                            'details' => [$incomingStatus['message']],
                        ], 422);
                    }
                }
            }

            // Core Patch vs. Site-Owned Boundary:
            // Preserve custom themes & custom modules from the previous active release
            // when they are not shipped in the incoming release archive.
            $prevReleaseId = $this->activeRelease();
            if ($prevReleaseId !== null) {
                $prevDir = $this->releasePath($prevReleaseId);
                if (is_dir($prevDir)) {
                    $this->preserveSiteOwned($prevDir, $targetDir, 'themes', 'theme.json');
                    $this->preserveSiteOwned($prevDir, $targetDir, 'modules', 'module.json');
                }
            }

            // Pre-flight validate any bundled theme.json files before swapping live pointer.
            $themesDir = $targetDir . '/themes';
            if (is_dir($themesDir)) {
                foreach (scandir($themesDir) ?: [] as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $themePath = $themesDir . '/' . $entry;
                    if (is_dir($themePath) && is_file($themePath . '/theme.json')) {
                        $errors = ThemeLoader::validateManifestFile($themePath . '/theme.json');
                        if ($errors !== []) {
                            return Response::json([
                                'error' => 'Pre-flight theme validation failed for ' . $entry,
                                'details' => $errors,
                            ], 422);
                        }
                    }
                }
            }

            // Run pending forward-only DB migrations for every module bundled in the incoming release
            // BEFORE flipping active.php, so failures never break the live site.
            $appliedMigrations = [];
            if ($this->db !== null) {
                try {
                    $backupDir = $this->backupDir ?? rtrim($this->releasesDir, '\\/') . '/.backups';
                    $migrator = new Migrator($this->db, $backupDir);
                    $modulesRoot = $targetDir . '/modules';
                    $discoveredAny = false;
                    if (is_dir($modulesRoot)) {
                        $entries = scandir($modulesRoot) ?: [];
                        sort($entries);
                        foreach ($entries as $entry) {
                            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                                continue;
                            }
                            $manifestPath = $modulesRoot . '/' . $entry . '/module.json';
                            if (!is_file($manifestPath)) {
                                continue;
                            }
                            $manifest = json_decode((string) file_get_contents($manifestPath), true);
                            if (!is_array($manifest)) {
                                continue;
                            }
                            $slug = (string) ($manifest['slug'] ?? $entry);
                            $migRel = (string) ($manifest['database']['migrationsDir'] ?? 'migrations');
                            if (str_contains($migRel, '..') || str_contains($migRel, '\\') || str_starts_with($migRel, '/')) {
                                continue;
                            }
                            $migDir = $modulesRoot . '/' . $entry . '/' . $migRel;
                            if (is_dir($migDir)) {
                                $discoveredAny = true;
                                foreach ($migrator->migrateFor($slug, $migDir) as $mName) {
                                    $appliedMigrations[] = $slug . ':' . $mName;
                                }
                            }
                        }
                    }
                    if (!$discoveredAny && is_dir($modulesRoot . '/cms/migrations')) {
                        $appliedMigrations = $migrator->migrateFor('cms', $modulesRoot . '/cms/migrations');
                    }
                } catch (\Throwable $e) {
                    $this->audit->record('deploy', 'deploy.migration_failed', $releaseId, ['error' => $e->getMessage()]);
                    return Response::json([
                        'error' => 'Pre-flight database migration failed; active release unchanged.',
                    ], 500);
                }
            }

            $deployedAt = gmdate('c');
            $releaseMeta = [
                'releaseId' => $releaseId,
                'commit' => $commit,
                'sha256' => $actualSha,
                'deployedAt' => $deployedAt,
                'migrations' => $appliedMigrations,
            ];
            @file_put_contents(
                $targetDir . '/release.json',
                (string) json_encode($releaseMeta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
                LOCK_EX
            );

            $this->writeAtomicPointer($releaseId);
            $activated = true;
            $this->cache?->flush();
            $this->pruneOldReleases();

            $this->audit->record('deploy', 'deploy.activated', $releaseId, [
                'commit' => $commit,
                'sha256' => $actualSha,
                'migrations' => $appliedMigrations,
            ]);

            return Response::json([
                'ok' => true,
                'releaseId' => $releaseId,
                'sha256' => $actualSha,
                'deployedAt' => $deployedAt,
                'migrationsApplied' => $appliedMigrations,
            ]);
        } finally {
            @unlink($tmpZip);
            if (!$activated && is_dir($targetDir)) {
                $this->removeReleaseDirSafely($targetDir);
            }
        }
    }

    public function rollback(string $releaseId, string $actor): bool
    {
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{1,63}$/', $releaseId) !== 1) {
            return false;
        }
        $targetDir = rtrim($this->releasesDir, '\\/') . '/' . $releaseId;
        if (!is_dir($targetDir) || is_file($targetDir . '/.expired')) {
            return false;
        }
        $this->writeAtomicPointer($releaseId);
        $this->cache?->flush();
        $this->audit->record($actor, 'deploy.rollback', $releaseId);
        return true;
    }

    public function activeRelease(): ?string
    {
        $pointerFile = rtrim($this->releasesDir, '\\/') . '/active.php';
        if (!is_file($pointerFile)) {
            return null;
        }
        $val = include $pointerFile;
        return is_string($val) && $val !== '' ? $val : null;
    }

    /** @return list<string> Release IDs sorted newest-first chronologically. */
    public function listReleases(): array
    {
        return array_column($this->listReleaseDetails(), 'id');
    }

    /**
     * Returns full release metadata sorted newest-first chronologically.
     *
     * @return list<array{id: string, commit: string, sha256: string, deployedAt: string, migrations: list<string>, sortTs: int}>
     */
    public function listReleaseDetails(): array
    {
        if (!is_dir($this->releasesDir)) {
            return [];
        }
        $items = [];
        foreach (scandir($this->releasesDir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            $dir = $this->releasesDir . '/' . $entry;
            if (!is_dir($dir) || is_file($dir . '/.expired')) {
                continue;
            }
            $meta = [];
            $metaFile = $dir . '/release.json';
            if (is_file($metaFile)) {
                $decoded = json_decode((string) file_get_contents($metaFile), true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }
            $deployedAt = is_string($meta['deployedAt'] ?? null) && $meta['deployedAt'] !== ''
                ? $meta['deployedAt']
                : gmdate('c', (int) (@filemtime($dir) ?: 0));
            $sortTs = strtotime($deployedAt) ?: (int) (@filemtime($dir) ?: 0);
            $items[] = [
                'id' => $entry,
                'commit' => is_string($meta['commit'] ?? null) ? $meta['commit'] : '',
                'sha256' => is_string($meta['sha256'] ?? null) ? $meta['sha256'] : '',
                'deployedAt' => $deployedAt,
                'migrations' => is_array($meta['migrations'] ?? null) ? array_values(array_map('strval', $meta['migrations'])) : [],
                'sortTs' => $sortTs,
            ];
        }
        usort($items, static function (array $a, array $b): int {
            if ($a['sortTs'] !== $b['sortTs']) {
                return $b['sortTs'] <=> $a['sortTs'];
            }
            return strnatcasecmp($b['id'], $a['id']);
        });
        return $items;
    }

    private function writeAtomicPointer(string $releaseId): void
    {
        $pointer = rtrim($this->releasesDir, '\\/') . '/active.php';
        $tmp = rtrim($this->releasesDir, '\\/') . '/.active_' . bin2hex(random_bytes(6)) . '.tmp';
        $content = "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export($releaseId, true) . ";\n";
        file_put_contents($tmp, $content, LOCK_EX);
        rename($tmp, $pointer);
    }

    private function extractSafely(ZipArchive $zip, string $destDir): bool
    {
        if (!mkdir($destDir, 0750, true) && !is_dir($destDir)) {
            return false;
        }
        $destReal = realpath($destDir);
        if ($destReal === false) {
            return false;
        }

        if ($zip->numFiles > self::MAX_ARCHIVE_ENTRIES) {
            return false;
        }
        $totalSize = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!is_string($name)) {
                return false;
            }
            $normalized = str_replace('\\', '/', $name);
            if (
                str_starts_with($normalized, '/') ||
                preg_match('#(^|/)\.\.(/|$)#', $normalized) === 1 ||
                str_contains($normalized, "\0") ||
                preg_match('/^[a-zA-Z]:/', $normalized) === 1
            ) {
                return false;
            }
            $opsys = 0;
            $attr = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX) {
                if ((($attr >> 16) & 0170000) === 0120000) {
                    return false; // Reject POSIX symlinks inside release zip.
                }
            }
            $stat = $zip->statIndex($i);
            $totalSize += max(0, is_array($stat) ? (int) ($stat['size'] ?? 0) : 0);
            if ($totalSize > self::MAX_UNCOMPRESSED_BYTES) {
                return false;
            }
        }

        return $zip->extractTo($destReal);
    }

    private function consumeNonce(string $nonce): bool
    {
        $file = rtrim($this->releasesDir, '\\/') . '/.nonces.json';
        if (!is_dir($this->releasesDir)) {
            @mkdir($this->releasesDir, 0750, true);
        }

        $now = time();
        $cutoff = $now - (self::MAX_CLOCK_SKEW_SECONDS * 2);

        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            return false;
        }
        try {
            if (!flock($fp, LOCK_EX)) {
                return false;
            }
            $raw = stream_get_contents($fp);
            $seen = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
            if (!is_array($seen)) {
                $seen = [];
            }

            $seen = array_filter($seen, fn (mixed $ts): bool => is_int($ts) && $ts >= $cutoff);
            if (array_key_exists($nonce, $seen)) {
                return false;
            }

            $seen[$nonce] = $now;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($seen));
            fflush($fp);
            return true;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    private function pruneOldReleases(): void
    {
        $active = $this->activeRelease();
        $releases = $this->listReleases();
        if (count($releases) <= $this->keepReleases) {
            return;
        }
        $toRemove = array_slice($releases, $this->keepReleases);
        foreach ($toRemove as $rel) {
            if ($rel === $active) {
                continue;
            }
            $dir = rtrim($this->releasesDir, '\\/') . '/' . $rel;
            // Mark expired releases so they are hidden from listReleases()/rollback.
            @file_put_contents($dir . '/.expired', gmdate('c'));
        }
    }

    private function releasePath(string $releaseId): string
    {
        return rtrim($this->releasesDir, '\\/') . '/' . $releaseId;
    }

    /**
     * Copies site-owned custom themes/modules (origin === 'custom' or unset) from the previous
     * active release into an incoming release directory when absent from the incoming archive,
     * ensuring Core security patches never wipe bespoke site designs or custom apps.
     */
    private function preserveSiteOwned(string $prevRoot, string $targetRoot, string $subdir, string $manifestFile): void
    {
        $srcBase = rtrim($prevRoot, '\\/') . '/' . $subdir;
        $dstBase = rtrim($targetRoot, '\\/') . '/' . $subdir;
        if (!is_dir($srcBase)) {
            return;
        }
        foreach (scandir($srcBase) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            if (preg_match('/^[a-z0-9][a-z0-9-]{1,48}$/', $entry) !== 1) {
                continue;
            }
            $srcDir = $srcBase . '/' . $entry;
            $dstDir = $dstBase . '/' . $entry;
            if (!is_dir($srcDir) || is_link($srcDir) || is_dir($dstDir)) {
                continue;
            }
            $manifestPath = $srcDir . '/' . $manifestFile;
            if (!is_file($manifestPath)) {
                continue;
            }
            $manifest = json_decode((string) file_get_contents($manifestPath), true);
            if (!is_array($manifest)) {
                continue;
            }
            $origin = (string) ($manifest['origin'] ?? 'custom');
            if ($origin !== 'custom') {
                continue;
            }
            $this->copyDirSafe($srcDir, $dstDir);
        }
    }

    private function copyDirSafe(string $src, string $dst): void
    {
        if (!is_dir($dst)) {
            @mkdir($dst, 0755, true);
        }
        foreach (scandir($src) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $s = $src . '/' . $entry;
            $d = $dst . '/' . $entry;
            if (is_link($s)) {
                continue;
            }
            if (is_dir($s)) {
                $this->copyDirSafe($s, $d);
            } elseif (is_file($s)) {
                @copy($s, $d);
            }
        }
    }

    private function removeReleaseDirSafely(string $dir): void
    {
        $rootReal = realpath($this->releasesDir);
        $targetReal = realpath($dir);
        if ($rootReal === false || $targetReal === false || !str_starts_with($targetReal, $rootReal . DIRECTORY_SEPARATOR)) {
            return;
        }
        $items = @scandir($targetReal) ?: [];
        foreach ($items as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $targetReal . DIRECTORY_SEPARATOR . $entry;
            if (is_link($path) || is_file($path)) {
                @unlink($path);
            } elseif (is_dir($path)) {
                $this->removeReleaseDirSafely($path);
            }
        }
        @rmdir($targetReal);
    }
}
