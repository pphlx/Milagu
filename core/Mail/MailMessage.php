<?php

declare(strict_types=1);

namespace Milagu\Core\Mail;

/**
 * Immutable outbound email message with strict CRLF header injection protection.
 */
final class MailMessage
{
    public readonly string $to;
    public readonly string $subject;
    public readonly string $fromEmail;
    public readonly string $fromName;
    public readonly string $replyTo;

    /** @param array<string, string> $headers */
    public function __construct(
        string $to,
        string $subject,
        public readonly string $html,
        public readonly string $text = '',
        string $fromEmail = '',
        string $fromName = '',
        string $replyTo = '',
        public readonly array $headers = [],
    ) {
        $this->to = self::sanitizeHeader($to);
        $this->subject = self::sanitizeHeader($subject);
        $this->fromEmail = self::sanitizeHeader($fromEmail);
        $this->fromName = self::sanitizeHeader($fromName);
        $this->replyTo = self::sanitizeHeader($replyTo);
    }

    public static function sanitizeHeader(string $value): string
    {
        return trim((string) preg_replace('/[\r\n\0]+/', ' ', $value));
    }

    public function plainText(): string
    {
        if ($this->text !== '') {
            return $this->text;
        }
        return trim(html_entity_decode(strip_tags($this->html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function withFrom(string $email, string $name): self
    {
        return new self(
            to: $this->to,
            subject: $this->subject,
            html: $this->html,
            text: $this->text,
            fromEmail: $this->fromEmail !== '' ? $this->fromEmail : $email,
            fromName: $this->fromName !== '' ? $this->fromName : $name,
            replyTo: $this->replyTo,
            headers: $this->headers,
        );
    }
}
