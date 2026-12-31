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
