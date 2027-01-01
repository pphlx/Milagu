<?php

declare(strict_types=1);

namespace Milagu\Core\Mail\Audience;

/**
 * Mailchimp Audience API adapter (idempotent member upsert via PUT).
 */
final class MailchimpAudienceAdapter implements AudienceAdapterInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $listId,
    ) {
    }

    public function id(): string
    {
        return 'mailchimp';
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '' && $this->listId !== '' && str_contains($this->apiKey, '-');
    }

    public function subscribe(string $email, string $source = 'blog', array $meta = []): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'provider' => 'mailchimp', 'duplicate' => false, 'error' => 'Mailchimp credentials not configured.'];
        }
        $normalized = strtolower(trim($email));
        $parts = explode('-', $this->apiKey);
        $dc = preg_replace('/[^a-z0-9]/', '', strtolower((string) end($parts)));
        $hash = md5($normalized);
        $url = "https://{$dc}.api.mailchimp.com/3.0/lists/" . rawurlencode($this->listId) . "/members/{$hash}";
        $body = (string) json_encode([
            'email_address' => $normalized,
            'status_if_new' => !empty($meta['double_opt_in']) ? 'pending' : 'subscribed',
            'tags' => array_values(array_filter([$source !== '' ? substr($source, 0, 40) : 'milagu'])),
        ], JSON_UNESCAPED_SLASHES);
        $auth = base64_encode('anystring:' . $this->apiKey);
        $ctx = stream_context_create([
            'http' => [
                'method' => 'PUT',
                'header' => "Authorization: Basic {$auth}\r\nContent-Type: application/json\r\n",
                'content' => $body,
                'timeout' => 10,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($data) && isset($data['id'])) {
            return ['ok' => true, 'provider' => 'mailchimp', 'duplicate' => false, 'error' => ''];
        }
        return ['ok' => false, 'provider' => 'mailchimp', 'duplicate' => false, 'error' => is_array($data) ? (string) ($data['detail'] ?? 'Mailchimp error') : 'Mailchimp request failed.'];
    }
}
