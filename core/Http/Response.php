<?php

declare(strict_types=1);

namespace Milagu\Core\Http;

final class Response
{
    private static bool $forceHsts = false;

    /** @param array<string, string> $headers */
    public function __construct(
        public readonly string $body,
        public readonly int $status = 200,
        public readonly array $headers = [],
        public readonly ?string $filePath = null,
        public readonly bool $deleteFileAfter = false,
    ) {
    }

    public static function setForceHsts(bool $enabled): void
    {
        self::$forceHsts = $enabled;
    }

    public static function downloadFile(string $filePath, string $downloadName, string $contentType, bool $deleteAfter = false): self
    {
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($downloadName)) ?: 'download';
        $headers = [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="' . $safeName . '"',
        ];
        $size = @filesize($filePath);
        if (is_int($size) && $size >= 0) {
            $headers['Content-Length'] = (string) $size;
        }
        return new self('', 200, $headers, $filePath, $deleteAfter);
    }

    /** @param array<string, string> $extraHeaders */
    public static function html(string $html, int $status = 200, array $extraHeaders = []): self
    {
        return new self($html, $status, array_merge(
            ['Content-Type' => 'text/html; charset=UTF-8'],
            $extraHeaders
        ));
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        $encoded = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return new self($encoded !== false ? $encoded : '{}', $status, [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }

    public static function text(string $text, int $status = 200): self
    {
        return new self($text, $status, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        $clean = str_replace(["\r", "\n", "\0"], '', $location);
        return new self('', $status, ['Location' => $clean]);
    }

    public function send(): void
    {
        http_response_code($this->status);
        $defaults = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'geolocation=(), microphone=(), camera=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Content-Security-Policy' => "default-src 'self'; base-uri 'self'; form-action 'self'; img-src 'self' data: https:; media-src 'self' https: blob:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; script-src 'self'; frame-ancestors 'self'",
        ];
        if (
            self::$forceHsts ||
            (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
            (($_SERVER['SERVER_PORT'] ?? '') === '443')
        ) {
            $defaults['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach (array_merge($defaults, $this->headers) as $name => $value) {
            $safeName = str_replace(["\r", "\n", "\0", ':'], '', (string) $name);
            $safeValue = str_replace(["\r", "\n", "\0"], '', (string) $value);
            if ($safeName !== '') {
                header($safeName . ': ' . $safeValue);
            }
        }

        if ($this->filePath !== null) {
            try {
                if (is_file($this->filePath)) {
                    readfile($this->filePath);
                }
            } finally {
                if ($this->deleteFileAfter) {
                    @unlink($this->filePath);
                }
            }
            return;
        }

        echo $this->body;
    }
}
