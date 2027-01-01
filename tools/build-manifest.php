<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

/**
 * Generates core/core-manifest.json containing SHA-256 hashes of every file in core/,
 * signed with Post-Quantum Cryptography (default: NIST FIPS 204 ML-DSA-65 via ext-openssl).
 *
 * Usage:
 *   php tools/build-manifest.php --keygen --out-dir=/safe/secret/dir [--alg=ml-dsa-65]
 *   php tools/build-manifest.php 1.0.0 --key=/safe/secret/dir/release-priv.pem [--alg=ml-dsa-65]
 *   php tools/build-manifest.php 1.0.0   (uses MILAGU_SIGNING_KEY env var if set; otherwise unsigned)
 */
$root = dirname(__DIR__);
require $root . '/core/Support/PqcSigner.php';
require $root . '/core/Support/IntegrityChecker.php';

use Milagu\Core\Support\IntegrityChecker;
use Milagu\Core\Support\PqcSigner;

$args = array_slice($argv ?? [], 1);
$alg = PqcSigner::DEFAULT_ALGORITHM;
$keyArg = '';
$outDir = '';
$version = '1.0.0';

foreach ($args as $arg) {
    if (str_starts_with($arg, '--alg=')) {
        $alg = strtolower(trim(substr($arg, 6)));
    } elseif (str_starts_with($arg, '--key=')) {
        $keyArg = substr($arg, 6);
    } elseif (str_starts_with($arg, '--out-dir=')) {
        $outDir = substr($arg, 10);
    } elseif ($arg !== '' && !str_starts_with($arg, '--')) {
        $version = $arg;
    }
}

if (!PqcSigner::isPqcAlgorithm($alg)) {
    fwrite(STDERR, "Unsupported PQC algorithm '{$alg}'. Use ml-dsa-65 (default), ml-dsa-44, ml-dsa-87, or slh-dsa-*.\n");
    exit(1);
}

if (in_array('--keygen', $args, true)) {
    $openssl = PqcSigner::findOpenSslBinary();
    if ($openssl === null) {
        fwrite(STDERR, "OpenSSL 3.5+ CLI is required to generate {$alg} keypairs.\n");
        exit(1);
    }
    if ($outDir === '') {
        fwrite(STDERR, "Specify --out-dir=/path/outside/repo for the generated private key.\n");
        exit(1);
    }
    if (!is_dir($outDir) && !mkdir($outDir, 0700, true)) {
        fwrite(STDERR, "Failed to create output directory: {$outDir}\n");
        exit(1);
    }
    $privOut = rtrim($outDir, '\\/') . '/release-priv.pem';
    $pubOut = rtrim($outDir, '\\/') . '/release-pubkey.pem';
    $opensslAlg = strtoupper($alg);

    $code = 0;
    system('"' . $openssl . '" genpkey -algorithm ' . escapeshellarg($opensslAlg) . ' -out ' . escapeshellarg($privOut), $code);
    if ($code !== 0 || !is_file($privOut)) {
        fwrite(STDERR, "Failed to generate {$opensslAlg} private key.\n");
        exit(1);
    }
    system('"' . $openssl . '" pkey -in ' . escapeshellarg($privOut) . ' -pubout -out ' . escapeshellarg($pubOut), $code);
    if ($code !== 0 || !is_file($pubOut)) {
        fwrite(STDERR, "Failed to extract {$opensslAlg} public key.\n");
        exit(1);
    }
    echo "Generated PQC {$opensslAlg} keypair:\n";
    echo "  Private key (KEEP SECRET): {$privOut}\n";
    echo "  Public key  (ship in core/release-pubkey.pem): {$pubOut}\n";
    exit(0);
}

$privPem = '';
if ($keyArg !== '') {
    $privPem = is_file($keyArg) ? trim((string) file_get_contents($keyArg)) : trim($keyArg);
} else {
    $envKey = getenv('MILAGU_SIGNING_KEY');
    if (is_string($envKey)) {
        $privPem = trim($envKey);
    }
}

$checker = new IntegrityChecker($root . '/core');
$files = $checker->computeHashes();

$manifest = [
    'name' => 'milagu-core',
    'version' => $version,
    'algorithm' => $alg,
    'generatedAt' => gmdate('c'),
    'files' => $files,
];

if ($privPem !== '') {
    $payload = IntegrityChecker::canonicalPayload($manifest);
    $manifest['signature'] = PqcSigner::sign($payload, $privPem, $alg);
}

$outPath = $root . '/core/core-manifest.json';
file_put_contents($outPath, (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
$status = isset($manifest['signature']) ? 'signed (PQC ' . strtoupper($alg) . ')' : 'unsigned';
echo "Generated {$outPath} (" . count($files) . " files, {$status})\n";
