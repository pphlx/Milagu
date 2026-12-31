<?php

declare(strict_types=1);

namespace Milagu\Core\Http;

final class Csrf
{
    private const SESSION_KEY = '_milagu_csrf';

    public static function token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }
        $existing = $_SESSION[self::SESSION_KEY] ?? null;
        if (is_string($existing) && strlen($existing) >= 32) {
            return $existing;
        }
        $token = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = $token;
        return $token;
    }

    public static function verify(?string $submitted): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE || !is_string($submitted) || $submitted === '') {
            return false;
        }
        $expected = $_SESSION[self::SESSION_KEY] ?? '';
        return is_string($expected) && $expected !== '' && hash_equals($expected, $submitted);
    }
}
