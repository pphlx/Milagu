<?php

declare(strict_types=1);

namespace Milagu\Core\Support;

final class PhpSecurityGate
{
    public const MIN_BRANCH = '8.3';

    /** @var array<string, string> */
    public const MIN_PATCHED_VERSIONS = [
        '8.3' => '8.3.38',
        '8.4' => '8.4.29',
        '8.5' => '8.5.14',
        '8.6' => '8.6.1',
    ];

    /**
     * @return array{ok: bool, status: string, current: string, branch: string, minPatched: ?string, message: string}
     */
    public static function evaluate(?string $version = null, bool $allowBackport = false): array
    {
        $current = $version ?? PHP_VERSION;
        $parts = explode('.', explode('-', $current)[0]);
        $branch = ($parts[0] ?? '0') . '.' . ($parts[1] ?? '0');

        if (version_compare($branch, self::MIN_BRANCH, '<')) {
            return [
                'ok' => false,
                'status' => 'unsupported',
                'current' => $current,
                'branch' => $branch,
                'minPatched' => null,
                'message' => sprintf(
                    'PHP %s is unsupported. Milagu requires PHP %s+ (8.1 is EOL; 8.2 security support ended Dec 31, 2026).',
                    $current,
                    self::MIN_BRANCH
                ),
            ];
        }

        $minPatched = self::MIN_PATCHED_VERSIONS[$branch] ?? null;
        if ($minPatched !== null && version_compare($current, $minPatched, '<')) {
            $ok = $allowBackport;
            return [
                'ok' => $ok,
                'status' => $allowBackport ? 'backport_ack' : 'unpatched',
                'current' => $current,
                'branch' => $branch,
                'minPatched' => $minPatched,
                'message' => sprintf(
                    'PHP %s is below the patched security floor %s (protects against CVE-2026-109618 / CVE-2026-109619). Upgrade PHP or explicitly acknowledge OS vendor backports.',
                    $current,
                    $minPatched
                ),
            ];
        }

        return [
            'ok' => true,
            'status' => 'patched',
            'current' => $current,
            'branch' => $branch,
            'minPatched' => $minPatched,
            'message' => sprintf('PHP %s meets Milagu security requirements.', $current),
        ];
    }
}
