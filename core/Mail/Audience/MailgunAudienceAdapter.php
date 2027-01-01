<?php

declare(strict_types=1);

namespace Milagu\Core\Mail\Audience;

/**
 * Mailgun Mailing List API adapter.
 */
final class MailgunAudienceAdapter implements AudienceAdapterInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $listAddress,
        private readonly string $region = 'us',
    ) {
    }

    public function id(): string
    {
        return 'mailgun';
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '' && filter_var($this->listAddress, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function subscribe(string $email, string $source = 'blog', array $meta = []): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'provider' => 'mailgun', 'duplicate' => false, 'error' => 'Mailgun list credentials not configured.'];
        }
        $host = strtolower($this->region) === 'eu' ? 'api.eu.mailgun.net' : 'api.mailgun.net';
        $url = 'https://' . $host . '/v3/lists/' . rawurlencode($this->listAddress) . '/members';
        $form = http_build_query([
            'address' => strtolower(trim($email)),
            'subscribed' => 'yes',
            'upsert' => 'yes',
            'vars' => (string) json_encode(['source' => substr($source, 0, 120)]),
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
        if (is_array($data) && isset($data['member'])) {
            return ['ok' => true, 'provider' => 'mailgun', 'duplicate' => false, 'error' => ''];
        }
        return ['ok' => false, 'provider' => 'mailgun', 'duplicate' => false, 'error' => is_array($data) ? (string) ($data['message'] ?? 'Mailgun list error') : 'Mailgun list request failed.'];
    }
}
