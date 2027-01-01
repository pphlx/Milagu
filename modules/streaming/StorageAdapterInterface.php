<?php

declare(strict_types=1);

namespace Milagu\Modules\Streaming;

/**
 * Pluggable external object-storage / HLS CDN signing adapter
 * (Cloudflare R2, S3, Bunny Stream, Cloudflare Stream, or direct HTTPS origin).
 */
interface StorageAdapterInterface
{
    public function id(): string;

    /** Signs a short-lived playback URL for an authorized viewer. */
    public function signPlaybackUrl(string $rawUrl, int $ttlSeconds = 3600): string;
}
