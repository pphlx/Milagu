<?php

declare(strict_types=1);

namespace Milagu\Core\Mail;

interface MailDriverInterface
{
    public function id(): string;

    public function isConfigured(): bool;

    /** @return array{ok: bool, provider: string, messageId: string, error: string} */
    public function send(MailMessage $message): array;
}
