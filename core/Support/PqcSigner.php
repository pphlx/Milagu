<?php

declare(strict_types=1);

namespace Milagu\Core\Support;

use RuntimeException;

/**
 * Post-Quantum Cryptography (PQC) digital signature signer & verifier.
 *
 * Defaults to NIST FIPS 204 ML-DSA-65 (Category 3 quantum security, 3,309-byte signatures)
 * using PHP's native ext-openssl bindings on OpenSSL 3.5+ / 4.0+ (zero external runtime
 * dependencies and zero shell exec() during request verification).
 *
 * Also supports ML-DSA-44, ML-DSA-87, and NIST FIPS 205 SLH-DSA variants via exact
 * SubjectPublicKeyInfo ASN.1 OID pinning to block classical key-confusion / downgrade attacks.
 */
final class PqcSigner
{
    public const DEFAULT_ALGORITHM = 'ml-dsa-65';

    /**
     * Exact DER AlgorithmIdentifier prefixes for NIST FIPS 204 & FIPS 205 OIDs
     * under 2.16.840.1.101.3.4.3.{17..31} (hex 06 09 60 86 48 01 65 03 04 03 xx).
     *
     * @var array<string, string>
     */
    private const PQC_SPKI_OIDS = [
        'ml-dsa-44' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x11",
        'ml-dsa-65' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x12",
        'ml-dsa-87' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x13",
        'slh-dsa-sha2-128s' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x14",
        'slh-dsa-sha2-128f' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x15",
        'slh-dsa-sha2-192s' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x16",
        'slh-dsa-sha2-192f' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x17",
        'slh-dsa-sha2-256s' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x18",
        'slh-dsa-sha2-256f' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x19",
        'slh-dsa-shake-128s' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x1a",
        'slh-dsa-shake-128f' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x1b",
        'slh-dsa-shake-192s' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x1c",
        'slh-dsa-shake-192f' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x1d",
        'slh-dsa-shake-256s' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x1e",
        'slh-dsa-shake-256f' => "\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x1f",
    ];

    /** Expected detached signature sizes (bytes) for ML-DSA (FIPS 204). */
    private const ML_DSA_SIG_BYTES = [
        'ml-dsa-44' => 2420,
        'ml-dsa-65' => 3309,
        'ml-dsa-87' => 4627,
    ];

    public static function isPqcAlgorithm(string $algorithm): bool
    {
        return array_key_exists(strtolower(trim($algorithm)), self::PQC_SPKI_OIDS);
    }

    /**
     * Detects the exact NIST PQC algorithm from a PEM SubjectPublicKeyInfo header.
     * Returns null for non-PQC or malformed keys.
     */
    public static function detectAlgorithmFromPem(string $publicKeyPem): ?string
    {
        if (!str_contains($publicKeyPem, 'BEGIN PUBLIC KEY')) {
            return null;
        }
        $body = preg_replace('/-----[^-]+-----|\s+/', '', $publicKeyPem);
        if (!is_string($body) || $body === '') {
            return null;
        }
        $der = base64_decode($body, true);
        if (!is_string($der) || strlen($der) < 24) {
            return null;
        }
        // Scan only the SPKI AlgorithmIdentifier header prefix (first 24 bytes).
        $header = substr($der, 0, 24);
        foreach (self::PQC_SPKI_OIDS as $alg => $oidBytes) {
            if (str_contains($header, $oidBytes)) {
                return $alg;
            }
        }
        return null;
    }

    /**
     * Signs canonical bytes using a PQC private key PEM via native ext-openssl.
     * Returns base64-encoded raw signature bytes.
     */
    public static function sign(string $message, string $privateKeyPem, string $algorithm = self::DEFAULT_ALGORITHM): string
    {
        $alg = strtolower(trim($algorithm));
        if (!self::isPqcAlgorithm($alg)) {
            throw new RuntimeException('Unsupported PQC signature algorithm: ' . $algorithm);
        }
        if (!function_exists('openssl_pkey_get_private') || !function_exists('openssl_sign')) {
            throw new RuntimeException('ext-openssl is required for PQC signing.');
        }

        $privKey = @openssl_pkey_get_private($privateKeyPem);
        if ($privKey === false) {
            throw new RuntimeException('Failed to load PQC private key (requires OpenSSL 3.5+ / 4.0+).');
        }

        $details = @openssl_pkey_get_details($privKey);
        $detected = is_array($details) && is_string($details['key'] ?? null)
            ? self::detectAlgorithmFromPem($details['key'])
            : null;
        if ($detected !== $alg) {
            throw new RuntimeException("Private key algorithm mismatch: expected {$alg}, got " . ($detected ?? 'non-PQC'));
        }

        $signature = '';
        $ok = @openssl_sign($message, $signature, $privKey, 0);
        if ($ok !== true || $signature === '') {
            throw new RuntimeException('OpenSSL PQC signing failed (requires PHP 8.4+ linked to OpenSSL 3.5+ / 4.0+).');
        }
        if (isset(self::ML_DSA_SIG_BYTES[$alg]) && strlen($signature) !== self::ML_DSA_SIG_BYTES[$alg]) {
            throw new RuntimeException("Unexpected {$alg} signature length: " . strlen($signature));
        }

        return base64_encode($signature);
    }

    /**
     * Verifies a base64-encoded PQC signature against canonical bytes and a pinned public key PEM.
     *
     * Return values:
     *   true  = cryptographically valid PQC signature matching the pinned algorithm OID
     *   false = invalid signature, wrong length, or key-algorithm mismatch / downgrade attempt
     *   null  = host OpenSSL runtime lacks PQC support (cannot verify locally; never falsely passes)
     */
    public static function verify(
        string $message,
        string $signatureB64,
        string $publicKeyPem,
        string $expectedAlgorithm = self::DEFAULT_ALGORITHM,
    ): ?bool {
        $alg = strtolower(trim($expectedAlgorithm));
        if (!self::isPqcAlgorithm($alg)) {
            return false;
        }

        // Strict OID pinning: reject classical RSA/EC/Ed25519 keys masquerading as PQC.
        $detected = self::detectAlgorithmFromPem($publicKeyPem);
        if ($detected !== $alg) {
            return false;
        }

        $sigBytes = base64_decode(trim($signatureB64), true);
        if (!is_string($sigBytes) || $sigBytes === '') {
            return false;
        }
        if (isset(self::ML_DSA_SIG_BYTES[$alg]) && strlen($sigBytes) !== self::ML_DSA_SIG_BYTES[$alg]) {
            return false;
        }

        if (!function_exists('openssl_pkey_get_public') || !function_exists('openssl_verify')) {
            return null;
        }

        $pubKey = @openssl_pkey_get_public($publicKeyPem);
        if ($pubKey === false) {
            // Host OpenSSL < 3.5 typically cannot parse ML-DSA / SLH-DSA SPKI keys.
            return null;
        }

        $res = @openssl_verify($message, $sigBytes, $pubKey, 0);
        if ($res === 1) {
            return true;
        }
        if ($res === 0) {
            return false;
        }
        return null;
    }

    /**
     * Locates an OpenSSL 3.5+ CLI binary for key generation (build/release tooling only;
     * never used at web runtime).
     */
    public static function findOpenSslBinary(): ?string
    {
        $candidates = [
            'C:\\Program Files\\Git\\ucrt64\\bin\\openssl.exe',
            'openssl',
        ];
        foreach ($candidates as $bin) {
            if (str_contains($bin, '\\') && !is_file($bin)) {
                continue;
            }
            $out = [];
            $code = 1;
            @exec('"' . $bin . '" version 2>&1', $out, $code);
            if ($code === 0 && isset($out[0]) && preg_match('/OpenSSL\s+(\d+)\.(\d+)/', $out[0], $m) === 1) {
                $major = (int) $m[1];
                $minor = (int) $m[2];
                if ($major > 3 || ($major === 3 && $minor >= 5)) {
                    return $bin;
                }
            }
        }
        return null;
    }
}
