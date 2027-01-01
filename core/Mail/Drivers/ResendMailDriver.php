<?php

declare(strict_types=1);

namespace Milagu\Core\Mail\Drivers;

use Milagu\Core\Mail\MailDriverInterface;
use Milagu\Core\Mail\MailMessage;

/**
 * Resend HTTPS API driver (works even when shared hosting blocks SMTP port 587).
 */
final class ResendMailDriver implements MailDriverInterface
{
    public function __construct(private readonly string $apiKey)
    {
    }

    public function id(): string
    {
        return 'resend';
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    public function send(MailMessage $message): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'provider' => 'resend', 'messageId' => '', 'error' => 'RESEND_API_KEY is not configured.'];
        }
        $from = $message->fromName !== '' ? "{$message->fromName} <{$message->fromEmail}>" : $message->fromEmail;
        $payload = [
            'from' => $from,
            'to' => [$message->to],
            'subject' => $message->subject,
            'html' => $message->html,
            'text' => $message->plainText(),
        ];
        if ($message->replyTo !== '') {
            $payload['reply_to'] = $message->replyTo;
        }
        $body = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Authorization: Bearer {$this->apiKey}\r\nContent-Type: application/json\r\n",
                'content' => $body,
                'timeout' => 10,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents('https://api.resend.com/emails', false, $ctx);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($data) && isset($data['id'])) {
            return ['ok' => true, 'provider' => 'resend', 'messageId' => (string) $data['id'], 'error' => ''];
        }
        return ['ok' => false, 'provider' => 'resend', 'messageId' => '', 'error' => is_array($data) ? (string) ($data['message'] ?? 'Resend API error') : 'Resend request failed.'];
    }
}
