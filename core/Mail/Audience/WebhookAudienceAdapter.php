<?php

declare(strict_types=1);

namespace Milagu\Core\Mail\Audience;

/**
 * Generic HTTPS Webhook audience adapter (ConvertKit, Beehiiv, n8n, Zapier, custom).
 * Enforces HTTPS-only and blocks private/loopback/link-local IPs to prevent SSRF.
 */
final class WebhookAudienceAdapter implements AudienceAdapterInterface
{
    public function __construct(
        private readonly string $url,
        private readonly string $secret = '',
    ) {
    }

    public function id(): string
    {
        return 'webhook';
    }

    public function isConfigured(): bool
    {
        return self::isSafeWebhookUrl($this->url);
    }

    public static function isSafeWebhookUrl(string $url): bool
    {
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($scheme !== 'https' || $host === '' || $host === 'localhost' || str_ends_with($host, '.local')) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }
        return true;
    }

    public function subscribe(string $email, string $source = 'blog', array $meta = []): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'provider' => 'webhook', 'duplicate' => false, 'error' => 'Invalid or unconfigured HTTPS webhook URL.'];
        }
        $body = (string) json_encode([
            'event' => 'newsletter.subscribed',
            'email' => strtolower(trim($email)),
            'source' => substr($source, 0, 120),
            'at' => gmdate('c'),
        ], JSON_UNESCAPED_SLASHES);
        $headers = "Content-Type: application/json\r\n";
        if ($this->secret !== '') {
            $sig = hash_hmac('sha256', $body, $this->secret);
            $headers .= "X-Milagu-Signature-256: sha256={$sig}\r\n";
        }
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => $headers,
                'content' => $body,
                'timeout' => 10,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($this->url, false, $ctx);
        if ($raw === false) {
            return ['ok' => false, 'provider' => 'webhook', 'duplicate' => false, 'error' => 'Webhook request failed.'];
        }
        return ['ok' => true, 'provider' => 'webhook', 'duplicate' => false, 'error' => ''];
    }
}
