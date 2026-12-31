<?php

declare(strict_types=1);

namespace Milagu\Core\Support;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class IntegrityChecker
{
    public function __construct(
        private readonly string $coreDir,
        private readonly ?string $trustedPublicKey = null,
        private readonly bool $requireVerifiedSignature = false,
    ) {
    }

    /**
     * Produces canonical bytes for PQC (ML-DSA-65 / SLH-DSA) signing & verification.
     * Includes `algorithm` so attackers cannot strip or downgrade the signature scheme.
     *
     * @param array<string, mixed> $manifest
     */
    public static function canonicalPayload(array $manifest): string
    {
        $files = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
        ksort($files);
        $payload = [
            'name' => (string) ($manifest['name'] ?? 'milagu-core'),
            'version' => (string) ($manifest['version'] ?? ''),
            'algorithm' => strtolower(trim((string) ($manifest['algorithm'] ?? PqcSigner::DEFAULT_ALGORITHM))),
            'generatedAt' => (string) ($manifest['generatedAt'] ?? ''),
            'files' => $files,
        ];
        return (string) json_encode($payload, JSON_UNESCAPED_SLASHES);
    }

    /**
     * Generates a sorted relative-path => sha256 map for all files inside core/
     * (excluding core-manifest.json itself).
     *
     * @return array<string, string>
     */
    public function computeHashes(): array
    {
        $root = realpath($this->coreDir);
        if ($root === false || !is_dir($root)) {
            return [];
        }

        $hashes = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $fullPath = $fileInfo->getPathname();
            $relative = str_replace('\\', '/', ltrim(substr($fullPath, strlen($root)), '\\/'));
            if ($relative === 'core-manifest.json') {
                continue;
            }
            $hash = hash_file('sha256', $fullPath);
            if ($hash !== false) {
                $hashes[$relative] = $hash;
            }
        }

        ksort($hashes);
        return $hashes;
    }

    /**
     * Verifies core/ against core/core-manifest.json using NIST FIPS 204/205 PQC signatures
     * (default: ML-DSA-65 via native ext-openssl on OpenSSL 3.5+/4.0+).
     * Legacy Ed25519 is accepted only if explicitly pinned via a hex pubkey AND manifest
     * algorithm === "ed25519" — silent PQC-to-classical downgrade is rejected.
     *
     * @return array{mode: string, valid: bool, signed: bool, pqc: bool, algorithm: string, signatureValid: ?bool, version: ?string, modified: list<string>, missing: list<string>, added: list<string>, message: string}
     */
    public function verify(): array
    {
        $manifestPath = rtrim($this->coreDir, '\\/') . '/core-manifest.json';
        if (!is_file($manifestPath)) {
            if ($this->requireVerifiedSignature) {
                return [
                    'mode' => 'ejected',
                    'valid' => false,
                    'signed' => false,
                    'pqc' => false,
                    'algorithm' => PqcSigner::DEFAULT_ALGORITHM,
                    'signatureValid' => false,
                    'version' => null,
                    'modified' => [],
                    'missing' => ['core-manifest.json'],
                    'added' => [],
                    'message' => 'Strict signature verification required (REQUIRE_SIGNED_CORE=true), but core-manifest.json is missing.',
                ];
            }
            return [
                'mode' => 'managed',
                'valid' => true,
                'signed' => false,
                'pqc' => false,
                'algorithm' => PqcSigner::DEFAULT_ALGORITHM,
                'signatureValid' => null,
                'version' => null,
                'modified' => [],
                'missing' => [],
                'added' => [],
                'message' => 'No signed core-manifest.json found (development checkout).',
            ];
        }

        $raw = file_get_contents($manifestPath);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || !isset($data['files']) || !is_array($data['files'])) {
            return [
                'mode' => 'ejected',
                'valid' => false,
                'signed' => false,
                'pqc' => false,
                'algorithm' => '',
                'signatureValid' => null,
                'version' => null,
                'modified' => [],
                'missing' => [],
                'added' => [],
                'message' => 'core-manifest.json is malformed. Auto-updates paused.',
            ];
        }

        $alg = strtolower(trim((string) ($data['algorithm'] ?? PqcSigner::DEFAULT_ALGORITHM)));
        $isPqcAlg = PqcSigner::isPqcAlgorithm($alg);
        $sig = is_string($data['signature'] ?? null) ? trim($data['signature']) : '';
        $hasSig = $sig !== '';
        $sigValid = null;
        $pubkey = $this->trustedPublicKey !== null ? trim($this->trustedPublicKey) : '';

        if ($pubkey !== '') {
            $pubIsPem = str_contains($pubkey, 'BEGIN PUBLIC KEY');
            if (!$hasSig) {
                $sigValid = false;
            } elseif ($pubIsPem) {
                // Trusted key is PQC PEM: strictly forbid downgrade to non-PQC algorithms.
                $sigValid = $isPqcAlg
                    ? PqcSigner::verify(self::canonicalPayload($data), $sig, $pubkey, $alg)
                    : false;
            } elseif ($alg === 'ed25519') {
                if (!function_exists('sodium_crypto_sign_verify_detached')) {
                    $sigValid = null;
                } else {
                    $sigBin = @hex2bin($sig);
                    $pubBin = @hex2bin($pubkey);
                    if (
                        is_string($sigBin) && strlen($sigBin) === SODIUM_CRYPTO_SIGN_BYTES &&
                        is_string($pubBin) && strlen($pubBin) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                    ) {
                        $sigValid = sodium_crypto_sign_verify_detached(
                            $sigBin,
                            self::canonicalPayload($data),
                            $pubBin
                        );
                    } else {
                        $sigValid = false;
                    }
                }
            } else {
                $sigValid = false;
            }
        }

        $expected = $data['files'];
        $actual = $this->computeHashes();

        $modified = [];
        $missing = [];
        $added = [];

        foreach ($expected as $rel => $hash) {
            if (!array_key_exists($rel, $actual)) {
                $missing[] = (string) $rel;
            } elseif (!hash_equals((string) $hash, $actual[$rel])) {
                $modified[] = (string) $rel;
            }
        }

        foreach (array_keys($actual) as $rel) {
            if (!array_key_exists($rel, $expected)) {
                $added[] = (string) $rel;
            }
        }

        $filesClean = $modified === [] && $missing === [] && $added === [];
        $sigMissingStrict = $this->requireVerifiedSignature && $sigValid !== true;
        $sigOk = $sigValid !== false && !$sigMissingStrict;
        $clean = $filesClean && $sigOk;
        $algLabel = strtoupper($alg);

        $message = match (true) {
            $sigValid === false => "PQC/signature verification failed for {$algLabel} (ejected mode — auto-updates paused).",
            $sigMissingStrict => "Strict signature verification required (REQUIRE_SIGNED_CORE=true), but {$algLabel} signature could not be verified on this host.",
            !$filesClean => 'Core files differ from signed manifest (ejected mode — auto-updates paused).',
            $sigValid === true && $isPqcAlg => "Core integrity & PQC {$algLabel} signature verified (managed mode).",
            $sigValid === true => "Core integrity & {$algLabel} signature verified (managed mode).",
            $pubkey !== '' && $sigValid === null && $isPqcAlg => "Core hashes verified; host OpenSSL lacks {$algLabel} support (upgrade to OpenSSL 3.5+ / PHP 8.6+ for PQC verification).",
            default => 'Core integrity verified (managed mode — unsigned manifest).',
        };

        return [
            'mode' => $clean ? 'managed' : 'ejected',
            'valid' => $clean,
            'signed' => $hasSig,
            'pqc' => $isPqcAlg,
            'algorithm' => $alg,
            'signatureValid' => $sigValid,
            'version' => isset($data['version']) ? (string) $data['version'] : null,
            'modified' => $modified,
            'missing' => $missing,
            'added' => $added,
            'message' => $message,
        ];
    }
}
