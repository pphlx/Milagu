<?php

declare(strict_types=1);

namespace Milagu\Core\Http;

final class Request
{
    public const MAX_RAW_BODY_BYTES = 33_554_432; // 32 MB hard cap

    /**
     * @param array<string, string> $query
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     * @param array<string, string> $params
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $body,
        public readonly string $rawBody,
        public readonly array $headers,
        public readonly string $ip,
        public readonly array $params = [],
        public readonly bool $bodyTooLarge = false,
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        $headers = [];
        foreach ($_SERVER as $key => $val) {
            if (!is_string($val)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $val;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $headers[strtolower(str_replace('_', '-', $key))] = $val;
            }
        }

        $rawBody = '';
        $bodyTooLarge = false;
        $fh = fopen('php://input', 'rb');
        if ($fh !== false) {
            $chunk = stream_get_contents($fh, self::MAX_RAW_BODY_BYTES + 1);
            fclose($fh);
            if (is_string($chunk)) {
                if (strlen($chunk) > self::MAX_RAW_BODY_BYTES) {
                    $bodyTooLarge = true;
                } else {
                    $rawBody = $chunk;
                }
            }
        }

        $contentType = strtolower($headers['content-type'] ?? '');
        $body = $_POST;
        if (!$bodyTooLarge && str_contains($contentType, 'application/json') && $rawBody !== '') {
            $decoded = json_decode($rawBody, true);
            if (is_array($decoded)) {
                $body = $decoded;
            }
        }

        $query = [];
        foreach ($_GET as $k => $v) {
            if (is_string($v)) {
                $query[(string) $k] = $v;
            }
        }

        return new self(
            method: $method,
            path: $path,
            query: $query,
            body: $body,
            rawBody: $rawBody,
            headers: $headers,
            ip: (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
            bodyTooLarge: $bodyTooLarge,
        );
    }

    /** @param array<string, string> $params */
    public function withParams(array $params): self
    {
        return new self(
            method: $this->method,
            path: $this->path,
            query: $this->query,
            body: $this->body,
            rawBody: $this->rawBody,
            headers: $this->headers,
            ip: $this->ip,
            params: $params,
            bodyTooLarge: $this->bodyTooLarge,
        );
    }

    /**
     * Resolves the client IP safely when TRUSTED_PROXIES is configured (exact IPs only).
     * Walks X-Forwarded-For right-to-left and returns the first IP not in $trustedProxies.
     *
     * @param list<string> $trustedProxies
     */
    public function clientIp(array $trustedProxies = []): string
    {
        if ($trustedProxies === [] || !in_array($this->ip, $trustedProxies, true)) {
            return $this->ip;
        }
        $xff = $this->header('x-forwarded-for');
        if ($xff === '') {
            return $this->ip;
        }
        $parts = array_reverse(array_map('trim', explode(',', $xff)));
        foreach ($parts as $candidate) {
            if (filter_var($candidate, FILTER_VALIDATE_IP) === false) {
                continue;
            }
            if (!in_array($candidate, $trustedProxies, true)) {
                return $candidate;
            }
        }
        return $this->ip;
    }

    public function header(string $name, string $default = ''): string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function bearerToken(): ?string
    {
        $auth = $this->header('authorization');
        if (preg_match('/^Bearer\s+(.+)$/i', $auth, $m) === 1) {
            return trim($m[1]);
        }
        return null;
    }
}
