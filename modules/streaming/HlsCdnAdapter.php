<?php

declare(strict_types=1);

namespace Milagu\Modules\Streaming;

/**
 * Default HMAC-signed expiring URL adapter for external HTTPS/HLS CDN origins.
 * Keeps heavy transcoding and multi-GB egress completely off shared PHP hosting.
 */
final class HlsCdnAdapter implements StorageAdapterInterface
{
    public function __construct(private readonly string $signingSecret)
    {
    }

    public function id(): string
    {
        return 'hls_cdn';
    }

    public function signPlaybackUrl(string $rawUrl, int $ttlSeconds = 3600): string
    {
        $url = trim($rawUrl);
        if ($url === '' || preg_match('#^https://#i', $url) !== 1) {
            return '';
        }
        $exp = time() + max(60, min(86400, $ttlSeconds));
        $token = hash_hmac('sha256', "{$url}|{$exp}", $this->signingSecret);
        $sep = str_contains($url, '?') ? '&' : '?';
        return $url . $sep . 'exp=' . $exp . '&sig=' . $token;
    }
}
