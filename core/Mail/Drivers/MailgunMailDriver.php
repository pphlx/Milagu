<?php

declare(strict_types=1);

namespace Milagu\Core\Mail\Drivers;

use Milagu\Core\Mail\MailDriverInterface;
use Milagu\Core\Mail\MailMessage;

/**
 * Mailgun HTTPS API driver (US or EU region).
 */
final class MailgunMailDriver implements MailDriverInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $domain,
        private readonly string $region = 'us',
    ) {
    }

    public function id(): string
    {
        return 'mailgun';
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '' && $this->domain !== '';
    }

    public function send(MailMessage $message): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'provider' => 'mailgun', 'messageId' => '', 'error' => 'Mailgun API key or domain not configured.'];
        }
        $host = strtolower($this->region) === 'eu' ? 'api.eu.mailgun.net' : 'api.mailgun.net';
        $url = 'https://' . $host . '/v3/' . rawurlencode($this->domain) . '/messages';
        $from = $message->fromName !== '' ? "{$message->fromName} <{$message->fromEmail}>" : $message->fromEmail;
        $form = http_build_query([
            'from' => $from,
            'to' => $message->to,
            'subject' => $message->subject,
            'html' => $message->html,
            'text' => $message->plainText(),
        ]);
        $auth = base64_encode('api:' . $this->apiKey);
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Authorization: Basic {$auth}\r\nContent-Type: application/x-www-form-urlencoded\r\n",
                'content' => $form,
                'timeout' => 10,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($data) && isset($data['id'])) {
            return ['ok' => true, 'provider' => 'mailgun', 'messageId' => (string) $data['id'], 'error' => ''];
        }
        return ['ok' => false, 'provider' => 'mailgun', 'messageId' => '', 'error' => is_array($data) ? (string) ($data['message'] ?? 'Mailgun API error') : 'Mailgun request failed.'];
    }
}
