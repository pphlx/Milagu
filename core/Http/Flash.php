<?php

declare(strict_types=1);

namespace Milagu\Core\Http;

/**
 * Session-backed one-time flash alerts (success | error | info).
 * Ensures every Admin mutation reports real outcome instead of silent redirects.
 */
final class Flash
{
    private const SESSION_KEY = '_milagu_flash';

    public static function set(string $type, string $message): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $normalized = in_array($type, ['success', 'error', 'info'], true) ? $type : 'info';
        $_SESSION[self::SESSION_KEY] = [
            'type' => $normalized,
            'message' => $message,
        ];
    }

    /** @return array{type: string, message: string}|null */
    public static function consume(): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        $val = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);
        if (!is_array($val) || !isset($val['type'], $val['message'])) {
            return null;
        }
        return [
            'type' => (string) $val['type'],
            'message' => (string) $val['message'],
        ];
    }
}
