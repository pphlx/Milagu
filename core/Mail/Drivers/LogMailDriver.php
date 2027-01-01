<?php

declare(strict_types=1);

namespace Milagu\Core\Mail\Drivers;

use Milagu\Core\Mail\MailDriverInterface;
use Milagu\Core\Mail\MailMessage;

/**
 * Zero-config local log mail driver (safe default for dev/testing).
 */
final class LogMailDriver implements MailDriverInterface
{
    public function __construct(private readonly string $logPath)
    {
    }

    public function id(): string
    {
        return 'log';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function send(MailMessage $message): array
    {
        $dir = dirname($this->logPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $id = 'log_' . bin2hex(random_bytes(8));
        $line = json_encode([
            'id' => $id,
            'at' => gmdate('c'),
            'to' => $message->to,
            'from' => $message->fromEmail,
            'subject' => $message->subject,
            'bytes' => strlen($message->html) + strlen($message->text),
        ], JSON_UNESCAPED_SLASHES);
        if ($line !== false) {
            @file_put_contents($this->logPath, $line . "\n", FILE_APPEND | LOCK_EX);
            @chmod($this->logPath, 0600);
        }
        return ['ok' => true, 'provider' => 'log', 'messageId' => $id, 'error' => ''];
    }
}
