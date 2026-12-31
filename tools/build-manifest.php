<?php

declare(strict_types=1);

/**
 * Generates core/core-manifest.json containing SHA-256 hashes of every file in core/.
 * Used by IntegrityChecker to enforce Managed vs. Ejected update mode.
 */
$root = dirname(__DIR__);
require $root . '/core/Support/IntegrityChecker.php';

$version = $argv[1] ?? '1.0.0';
$checker = new \Milagu\Core\Support\IntegrityChecker($root . '/core');
$files = $checker->computeHashes();

$manifest = [
    'name' => 'milagu-core',
    'version' => $version,
    'generatedAt' => gmdate('c'),
    'files' => $files,
];

$outPath = $root . '/core/core-manifest.json';
file_put_contents($outPath, (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "Generated {$outPath} (" . count($files) . " files)\n";
