<?php

declare(strict_types=1);

namespace Milagu\Core\Support;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class IntegrityChecker
{
    public function __construct(private readonly string $coreDir)
    {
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
     * Verifies core/ against core/core-manifest.json.
     * Any mismatch marks the install as "ejected" so auto-updates pause safely.
     *
     * @return array{mode: string, valid: bool, version: ?string, modified: list<string>, missing: list<string>, added: list<string>, message: string}
     */
    public function verify(): array
    {
        $manifestPath = rtrim($this->coreDir, '\\/') . '/core-manifest.json';
        if (!is_file($manifestPath)) {
            return [
                'mode' => 'managed',
                'valid' => true,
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
                'version' => null,
                'modified' => [],
                'missing' => [],
                'added' => [],
                'message' => 'core-manifest.json is malformed. Auto-updates paused.',
            ];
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

        $clean = $modified === [] && $missing === [] && $added === [];
        return [
            'mode' => $clean ? 'managed' : 'ejected',
            'valid' => $clean,
            'version' => isset($data['version']) ? (string) $data['version'] : null,
            'modified' => $modified,
            'missing' => $missing,
            'added' => $added,
            'message' => $clean
                ? 'Core integrity verified (managed mode — safe for patch auto-updates).'
                : 'Core files differ from signed manifest (ejected mode — auto-updates paused).',
        ];
    }
}
