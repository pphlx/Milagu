<?php

declare(strict_types=1);

namespace Milagu\Core\Mail\Drivers;

use Milagu\Core\Mail\MailDriverInterface;
use Milagu\Core\Mail\MailMessage;

/**
 * Native PHP TLS SMTP driver (zero Composer SDKs).
 * Supports implicit TLS (port 465 / ssl://) and STARTTLS (port 587 / 25).
 */
final class SmtpMailDriver implements MailDriverInterface
{
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $username,
        private readonly string $password,
        private readonly string $encryption = 'tls',
        private readonly string $ehloHost = 'localhost',
    ) {
    }

    public function id(): string
    {
        return 'smtp';
    }

    public function isConfigured(): bool
    {
        return $this->host !== '' && $this->port > 0;
    }

    public function send(MailMessage $message): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'provider' => 'smtp', 'messageId' => '', 'error' => 'SMTP host is not configured.'];
        }
        if (!filter_var($message->to, FILTER_VALIDATE_EMAIL) || !filter_var($message->fromEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'provider' => 'smtp', 'messageId' => '', 'error' => 'Invalid sender or recipient email.'];
        }

        $enc = strtolower($this->encryption);
        $remote = ($enc === 'ssl' || $this->port === 465 ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
        if (!is_resource($fp)) {
            return ['ok' => false, 'provider' => 'smtp', 'messageId' => '', 'error' => "SMTP connect failed: {$errstr}"];
        }
        stream_set_timeout($fp, 15);

        try {
            $this->expect($fp, 220);
            $ehlo = MailMessage::sanitizeHeader($this->ehloHost) ?: 'localhost';
            $this->cmd($fp, "EHLO {$ehlo}", 250);

            if ($enc === 'tls' && $this->port !== 465) {
                $this->cmd($fp, 'STARTTLS', 220);
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new \RuntimeException('STARTTLS negotiation failed.');
                }
                $this->cmd($fp, "EHLO {$ehlo}", 250);
            }

            if ($this->username !== '') {
                $this->cmd($fp, 'AUTH LOGIN', 334);
                $this->cmd($fp, base64_encode($this->username), 334);
                $this->cmd($fp, base64_encode($this->password), 235);
            }

            $this->cmd($fp, 'MAIL FROM:<' . $message->fromEmail . '>', 250);
            $this->cmd($fp, 'RCPT TO:<' . $message->to . '>', [250, 251]);
            $this->cmd($fp, 'DATA', 354);

            $msgId = '<' . bin2hex(random_bytes(12)) . '@' . $ehlo . '>';
            $mime = $this->buildMime($message, $msgId);
            // RFC 5321 dot-stuffing
            $mime = (string) preg_replace('/^\./m', '..', $mime);
            fwrite($fp, $mime . "\r\n.\r\n");
            $this->expect($fp, 250);
            @fwrite($fp, "QUIT\r\n");

            return ['ok' => true, 'provider' => 'smtp', 'messageId' => $msgId, 'error' => ''];
        } catch (\Throwable $e) {
            return ['ok' => false, 'provider' => 'smtp', 'messageId' => '', 'error' => $e->getMessage()];
        } finally {
            fclose($fp);
        }
    }

    private function buildMime(MailMessage $m, string $msgId): string
    {
        $boundary = 'mlg_' . bin2hex(random_bytes(8));
        $from = $m->fromName !== ''
            ? '=?UTF-8?B?' . base64_encode($m->fromName) . '?= <' . $m->fromEmail . '>'
            : $m->fromEmail;
        $headers = [
            'Date: ' . gmdate('r'),
            'Message-ID: ' . $msgId,
            'From: ' . $from,
            'To: ' . $m->to,
            'Subject: =?UTF-8?B?' . base64_encode($m->subject) . '?=',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        if ($m->replyTo !== '') {
            $headers[] = 'Reply-To: ' . $m->replyTo;
        }
        $body = "--{$boundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $m->plainText() . "\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $m->html . "\r\n"
            . "--{$boundary}--";
        return implode("\r\n", $headers) . "\r\n\r\n" . $body;
    }

    /** @param resource $fp @param int|list<int> $expected */
    private function cmd($fp, string $line, int|array $expected): string
    {
        fwrite($fp, $line . "\r\n");
        return $this->expect($fp, $expected);
    }

    /** @param resource $fp @param int|list<int> $expected */
    private function expect($fp, int|array $expected): string
    {
        $codes = is_array($expected) ? $expected : [$expected];
        $last = '';
        while (($line = fgets($fp, 512)) !== false) {
            $last = $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        $code = (int) substr($last, 0, 3);
        if (!in_array($code, $codes, true)) {
            throw new \RuntimeException('SMTP error: ' . trim($last));
        }
        return $last;
    }
}
