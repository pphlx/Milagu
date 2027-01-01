<?php

declare(strict_types=1);

namespace Milagu\Core\Mail\Audience;

interface AudienceAdapterInterface
{
    public function id(): string;

    public function isConfigured(): bool;

    /**
     * @param array<string, mixed> $meta
     * @return array{ok: bool, provider: string, duplicate: bool, error: string}
     */
    public function subscribe(string $email, string $source = 'blog', array $meta = []): array;
}
