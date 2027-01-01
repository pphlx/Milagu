<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

/**
 * Builds dist/milagu-demo.zip for the ephemeral in-browser php-wasm sandbox (/try).
 * Contains only runtime code + SQLite dev config + LogMailDriver + LocalAudienceAdapter.
 * Never includes real site/.env, secrets, or user data.
 *
 * Usage: php tools/pack-demo.php
 */
$root = dirname(__DIR__);
require $root . '/core/bootstrap.php';

if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "PHP zip extension (ZipArchive) is required.\n");
    exit(1);
}

$distDir = $root . '/dist';
if (!is_dir($distDir) && !mkdir($distDir, 0755, true)) {
    fwrite(STDERR, "Failed to create dist directory.\n");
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
];

$outZip = $distDir . '/milagu-demo.zip';
$zip = new ZipArchive();
if ($zip->open($outZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Failed to open {$outZip}\n");
    exit(1);
}

$count = 0;
foreach ($include as $rel) {
    $full = $root . '/' . $rel;
    if (is_file($full)) {
        $zip->addFile($full, str_replace('\\', '/', $rel));
        $count++;
        continue;
    }
    if (!is_dir($full)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($full, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $info) {
        if (!$info->isFile()) {
            continue;
        }
        $sub = str_replace('\\', '/', substr($info->getPathname(), strlen($root) + 1));
        $zip->addFile($info->getPathname(), $sub);
        $count++;
    }
}

// Ephemeral in-browser demo configuration (SQLite + Log mail + Local newsletter).
$demoEnv = implode("\n", [
    'APP_ENV=dev',
    'APP_URL=http://localhost:8080',
    'APP_KEY=' . bin2hex(random_bytes(32)),
    'DEPLOY_SECRET=' . bin2hex(random_bytes(16)),
    'PREVIEW_SECRET=' . bin2hex(random_bytes(16)),
    'DB_DRIVER=sqlite',
    'DB_SQLITE_PATH=site/storage/dev.sqlite',
    'MAIL_DRIVER=log',
    'MAIL_FROM_EMAIL=demo@milagu.local',
    'MAIL_FROM_NAME=Milagu Demo',
    'NEWSLETTER_PROVIDER=local',
    'NEWSLETTER_MIRROR_LOCAL=true',
    'ALLOW_PHP_BACKPORT=true',
    '',
]);
$zip->addFromString('site/.env', $demoEnv);
$zip->addFromString('site/storage/installed.lock', gmdate('c') . "\n");
$zip->addEmptyDir('site/uploads/');
$zip->addEmptyDir('releases/');
$zip->close();

echo sprintf("PACKED DEMO: %s (%d files, %s bytes)\n", basename($outZip), $count + 2, number_format((int) filesize($outZip)));
