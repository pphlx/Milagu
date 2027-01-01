<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

/**
 * Packages clean, POSIX-safe Milagu release archives into dist/:
 *   - dist/milagu-v<version>.zip                (uses public/ for VPS, Docker, Traefik, Nginx)
 *   - dist/milagu-shared-hosting-v<version>.zip (uses public_html/ for DirectAdmin/cPanel one-extract)
 *
 * Sets explicit Unix permission bits (0755 dirs, 0644 files) inside each ZIP so
 * shared-hosting file managers never extract writable folders as 0777.
 *
 * Usage: php tools/pack.php
 */
$root = dirname(__DIR__);
require $root . '/core/bootstrap.php';

if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "PHP zip extension (ZipArchive) is required to pack release archives.\n");
    exit(1);
}

$version = \Milagu\Core\App::VERSION;
$distDir = $root . '/dist';
if (!is_dir($distDir) && !mkdir($distDir, 0755, true)) {
    fwrite(STDERR, "Failed to create dist directory: {$distDir}\n");
    exit(1);
}

$include = [
    'core',
    'modules/cms/AdminViews.php',
    'modules/cms/CmsModule.php',
    'modules/cms/CmsRepository.php',
    'modules/cms/module.json',
    'modules/cms/migrations',
    'modules/cms/views',
    'modules/commerce',
    'modules/lms',
    'modules/billing',
    'modules/streaming',
    'public',
    'themes',
    'tools',
    'milagu.manifest.example.json',
];
$emptyDirs = [
    'site',
    'site/storage',
    'site/uploads',
    'releases',
];

/**
 * Collects files and directories as POSIX relative paths.
 *
 * @return array{files: list<string>, dirs: list<string>}
 */
$collect = static function (string $base, array $targets): array {
    $files = [];
    $dirs = [];
    foreach ($targets as $rel) {
        $full = $base . '/' . $rel;
        if (is_file($full)) {
            $files[] = str_replace('\\', '/', $rel);
            continue;
        }
        if (!is_dir($full)) {
            continue;
        }
        $dirs[] = str_replace('\\', '/', $rel);
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($full, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $info) {
            $sub = str_replace('\\', '/', substr($info->getPathname(), strlen($base) + 1));
            if ($info->isDir()) {
                $dirs[] = $sub;
            } else {
                $files[] = $sub;
            }
        }
    }
    sort($dirs);
    sort($files);
    return ['files' => array_values(array_unique($files)), 'dirs' => array_values(array_unique($dirs))];
};

$collected = $collect($root, $include);
$allDirs = array_values(array_unique(array_merge($collected['dirs'], $emptyDirs)));
sort($allDirs);

/**
 * Builds a POSIX-safe ZIP archive with explicit 0755/0644 Unix modes.
 *
 * @param list<string> $dirs
 * @param list<string> $files
 */
$buildZip = static function (string $outZip, string $root, array $dirs, array $files, string $publicDirName): array {
    $zip = new ZipArchive();
    if ($zip->open($outZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Failed to create archive: ' . $outZip);
    }

    $mapPath = static function (string $rel) use ($publicDirName): string {
        if ($publicDirName === 'public') {
            return $rel;
        }
        if ($rel === 'public') {
            return $publicDirName;
        }
        if (str_starts_with($rel, 'public/')) {
            return $publicDirName . '/' . substr($rel, strlen('public/'));
        }
        return $rel;
    };

    $dirAttr = (0040755) << 16;
    $fileAttr = (0100644) << 16;

    foreach ($dirs as $dir) {
        $entry = rtrim($mapPath($dir), '/') . '/';
        $zip->addEmptyDir($entry);
        $idx = $zip->locateName($entry);
        if ($idx !== false) {
            $zip->setExternalAttributesIndex($idx, ZipArchive::OPSYS_UNIX, $dirAttr);
        }
    }

    foreach ($files as $file) {
        $entry = $mapPath($file);
        $zip->addFile($root . '/' . $file, $entry);
        $idx = $zip->locateName($entry);
        if ($idx !== false) {
            $zip->setExternalAttributesIndex($idx, ZipArchive::OPSYS_UNIX, $fileAttr);
        }
    }

    $zip->close();

    // Verify archive invariants
    $check = new ZipArchive();
    if ($check->open($outZip) !== true) {
        throw new RuntimeException('Failed to reopen archive for verification: ' . $outZip);
    }
    for ($i = 0; $i < $check->numFiles; $i++) {
        $name = (string) $check->getNameIndex($i);
        if (str_contains($name, '\\')) {
            $check->close();
            throw new RuntimeException('Backslash found in zip entry: ' . $name);
        }
        if ($name === 'site/.env') {
            $check->close();
            throw new RuntimeException('Refusing to pack site/.env into release archive!');
        }
    }
    $htaccessEntry = $publicDirName . '/.htaccess';
    $hasHtaccess = $check->locateName($htaccessEntry) !== false;
    $hasAdminCss = $check->locateName('modules/cms/views/admin/assets/admin.css') !== false;
    $hasMdPreview = $check->locateName('modules/cms/views/admin/assets/md-preview.js') !== false;
    $entryCount = $check->numFiles;
    $check->close();

    if (!$hasHtaccess || !$hasAdminCss || !$hasMdPreview) {
        throw new RuntimeException("Archive {$outZip} failed required asset check (htaccess={$hasHtaccess}, css={$hasAdminCss}, md={$hasMdPreview}).");
    }

    return ['entries' => $entryCount, 'bytes' => (int) filesize($outZip), 'htaccess' => $htaccessEntry];
};

$targets = [
    ['path' => $distDir . "/milagu-v{$version}.zip", 'publicDir' => 'public'],
    ['path' => $distDir . "/milagu-shared-hosting-v{$version}.zip", 'publicDir' => 'public_html'],
];

foreach ($targets as $t) {
    $info = $buildZip($t['path'], $root, $allDirs, $collected['files'], $t['publicDir']);
    echo sprintf(
        "PACKED: %s (%d entries, %s bytes, %s ok, Unix 0755/0644)\n",
        basename($t['path']),
        $info['entries'],
        number_format($info['bytes']),
        $info['htaccess']
    );
}
