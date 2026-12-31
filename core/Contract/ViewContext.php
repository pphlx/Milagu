<?php

declare(strict_types=1);

namespace Milagu\Core\Contract;

/**
 * Contract v1 read-only context passed into every theme view.
 * Themes never receive PDO, Env, or internal Core service instances.
 */
final class ViewContext
{
    /**
     * @param array<string, mixed> $site
     * @param array<string, mixed> $tokens
     * @param array<string, list<array<string, mixed>>> $menus
     * @param array<string, mixed>|null $page
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed>|null $user
     * @param array<string, string> $routes
     * @param array<string, list<string>> $assets
     */
    public function __construct(
        public readonly array $site,
        public readonly array $tokens,
        public readonly array $menus,
        public readonly ?array $page,
        public readonly array $items,
        public readonly ?array $user,
        public readonly string $csrf,
        public readonly array $routes,
        public readonly array $assets,
        public readonly string $themeSlug,
    ) {
    }

    public function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Validates that a link target uses a safe scheme (blocks javascript:, vbscript:, data:,
     * protocol-relative //, and control characters).
     */
    public static function isSafeUrl(string $url): bool
    {
        $trimmed = trim($url);
        if ($trimmed === '' || preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1) {
            return false;
        }
        $lower = strtolower($trimmed);
        if (str_starts_with($lower, 'https://') || str_starts_with($lower, 'http://') || str_starts_with($lower, 'mailto:')) {
            return true;
        }
        if (str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//')) {
            return true;
        }
        if (str_starts_with($trimmed, '#')) {
            return true;
        }
        return false;
    }

    public function safeUrl(mixed $url, string $fallback = '#'): string
    {
        $str = (string) $url;
        return $this->e(self::isSafeUrl($str) ? trim($str) : $fallback);
    }

    public function token(string $key, mixed $fallback = ''): mixed
    {
        return $this->tokens[$key] ?? $fallback;
    }

    /** @return list<array<string, mixed>> */
    public function menu(string $slot): array
    {
        return $this->menus[$slot] ?? [];
    }
}
