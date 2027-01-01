<?php

declare(strict_types=1);

namespace Milagu\Core\Contract;

use Milagu\Core\Content\BlockValidator;
use RuntimeException;

/**
 * Loads, validates, previews, and renders Contract v1 themes in isolation.
 */
final class ThemeLoader
{
    public const SUPPORTED_CONTRACT_VERSION = 1;

    public function __construct(
        private readonly string $themesDir,
        private readonly string $milaguVersion,
        private readonly ?string $overridesDir = null,
    ) {
    }

    /** @return list<string> Validation error messages (empty = valid). */
    public static function validateManifestFile(string $manifestPath, ?string $milaguVersion = null): array
    {
        if (!is_file($manifestPath)) {
            return ['theme.json not found.'];
        }
        $raw = file_get_contents($manifestPath);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return ['theme.json is invalid JSON.'];
        }

        $errors = [];
        foreach (['slug', 'name', 'version', 'category', 'contractVersion', 'requiresMilagu', 'layouts'] as $req) {
            if (!array_key_exists($req, $data)) {
                $errors[] = 'Missing required field: ' . $req;
            }
        }
        if ($errors !== []) {
            return $errors;
        }

        if ((int) $data['contractVersion'] !== self::SUPPORTED_CONTRACT_VERSION) {
            $errors[] = sprintf(
                'Unsupported contractVersion %s (expected %d).',
                (string) $data['contractVersion'],
                self::SUPPORTED_CONTRACT_VERSION
            );
        }

        if (preg_match('/^[a-z0-9][a-z0-9-]{1,48}$/', (string) $data['slug']) !== 1) {
            $errors[] = 'Invalid theme slug format.';
        }

        $allowedCategories = ['cms', 'docs', 'billing', 'commerce', 'lms', 'streaming', 'media', 'app'];
        if (!in_array((string) $data['category'], $allowedCategories, true)) {
            $errors[] = 'Invalid theme category: ' . (string) $data['category'];
        }

        if (isset($data['origin']) && !in_array((string) $data['origin'], ['official', 'custom'], true)) {
            $errors[] = 'Invalid theme origin: ' . (string) $data['origin'];
        }

        if (isset($data['supportedModules'])) {
            if (!is_array($data['supportedModules'])) {
                $errors[] = 'supportedModules must be an array.';
            } else {
                foreach ($data['supportedModules'] as $modSlug) {
                    if (!is_string($modSlug) || preg_match('/^[a-z][a-z0-9-]{1,31}$/', $modSlug) !== 1) {
                        $errors[] = 'Invalid module slug in supportedModules.';
                        break;
                    }
                }
            }
        }

        if ($milaguVersion !== null && !self::satisfiesRange($milaguVersion, (string) $data['requiresMilagu'])) {
            $errors[] = sprintf(
                'Theme requires Milagu %s (running %s).',
                (string) $data['requiresMilagu'],
                $milaguVersion
            );
        }

        $themeDir = dirname($manifestPath);
        $layouts = is_array($data['layouts']) ? $data['layouts'] : [];
        foreach (['base', 'page', 'error'] as $reqLayout) {
            if (!isset($layouts[$reqLayout]) || !is_string($layouts[$reqLayout])) {
                $errors[] = 'Missing required layout: ' . $reqLayout;
            }
        }

        foreach ($layouts as $name => $rel) {
            if (!is_string($rel) || !self::isSafeRelativePath($rel)) {
                $errors[] = "Unsafe layout path for '{$name}'.";
                continue;
            }
            if (!is_file($themeDir . '/views/' . $rel)) {
                $errors[] = "Missing layout file: views/{$rel}";
            }
        }

        $blocks = $data['blocks'] ?? [];
        if (is_array($blocks)) {
            foreach ($blocks as $blockName => $def) {
                if (!is_array($def) || !isset($def['view'], $def['schema']) || !is_string($def['view'])) {
                    $errors[] = "Invalid block definition: {$blockName}";
                    continue;
                }
                if (!self::isSafeRelativePath($def['view']) || !is_file($themeDir . '/views/' . $def['view'])) {
                    $errors[] = "Missing block view file: views/{$def['view']}";
                }
            }
        }

        $pageLayouts = $data['pageLayouts'] ?? [];
        if (is_array($pageLayouts)) {
            foreach ($pageLayouts as $plKey => $plDef) {
                if (!is_array($plDef) || !isset($plDef['label'], $plDef['view']) || !is_string($plDef['view'])) {
                    $errors[] = "Invalid pageLayout definition: {$plKey}";
                    continue;
                }
                if (!self::isSafeRelativePath($plDef['view']) || !is_file($themeDir . '/views/' . $plDef['view'])) {
                    $errors[] = "Missing pageLayout view file: views/{$plDef['view']}";
                }
            }
        }

        $sectionPresets = $data['sectionPresets'] ?? [];
        if (is_array($sectionPresets)) {
            foreach ($sectionPresets as $spKey => $spDef) {
                if (!is_array($spDef) || !isset($spDef['label'], $spDef['blocks']) || !is_array($spDef['blocks'])) {
                    $errors[] = "Invalid sectionPreset definition: {$spKey}";
                }
            }
        }

        return $errors;
    }

    /**
     * Dry-run compatibility check before switching activeTheme (zero DB migrations).
     *
     * @param list<string> $activeModules
     * @return array{ok: bool, errors: list<string>, warnings: list<string>}
     */
    public function checkCompatibility(string $slug, array $activeModules = []): array
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{1,48}$/', $slug) !== 1) {
            return ['ok' => false, 'errors' => ['Invalid theme slug.'], 'warnings' => []];
        }
        $manifestPath = $this->themeDir($slug) . '/theme.json';
        $errors = self::validateManifestFile($manifestPath, $this->milaguVersion);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors, 'warnings' => []];
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $warnings = [];
        if (is_array($manifest) && $activeModules !== []) {
            $supported = $manifest['supportedModules'] ?? null;
            if (is_array($supported) && $supported !== []) {
                foreach ($activeModules as $mod) {
                    if (!in_array($mod, $supported, true)) {
                        $warnings[] = "Theme '{$slug}' does not declare explicit support for active module '{$mod}'.";
                    }
                }
            }
        }

        return ['ok' => true, 'errors' => [], 'warnings' => $warnings];
    }

    /** @return list<array<string, mixed>> */
    public function listThemes(): array
    {
        if (!is_dir($this->themesDir)) {
            return [];
        }
        $themes = [];
        foreach (scandir($this->themesDir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            $manifestPath = rtrim($this->themesDir, '\\/') . '/' . $entry . '/theme.json';
            if (!is_file($manifestPath)) {
                continue;
            }
            $manifest = json_decode((string) file_get_contents($manifestPath), true);
            if (!is_array($manifest)) {
                continue;
            }
            $errors = self::validateManifestFile($manifestPath, $this->milaguVersion);
            $themes[] = [
                'slug' => (string) ($manifest['slug'] ?? $entry),
                'name' => (string) ($manifest['name'] ?? $entry),
                'version' => (string) ($manifest['version'] ?? '0.0.0'),
                'category' => (string) ($manifest['category'] ?? 'cms'),
                'origin' => (string) ($manifest['origin'] ?? 'custom'),
                'supportedModules' => is_array($manifest['supportedModules'] ?? null) ? array_values($manifest['supportedModules']) : [],
                'pageLayouts' => is_array($manifest['pageLayouts'] ?? null) ? $manifest['pageLayouts'] : [],
                'sectionPresets' => is_array($manifest['sectionPresets'] ?? null) ? $manifest['sectionPresets'] : [],
                'description' => (string) ($manifest['description'] ?? ''),
                'valid' => $errors === [],
                'errors' => $errors,
            ];
        }
        return $themes;
    }

    /** @return array<string, mixed> */
    public function loadManifest(string $slug): array
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{1,48}$/', $slug) !== 1) {
            throw new RuntimeException('Invalid theme slug.');
        }
        $manifestPath = $this->themeDir($slug) . '/theme.json';
        $errors = self::validateManifestFile($manifestPath, $this->milaguVersion);
        if ($errors !== []) {
            throw new RuntimeException('Theme validation failed: ' . implode('; ', $errors));
        }
        /** @var array<string, mixed> $manifest */
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        return $manifest;
    }

    /**
     * Validates a theme token override value to prevent CSS injection via :root{} styles.
     *
     * @param array<string, mixed> $tokenDef
     */
    public static function isSafeTokenValue(mixed $value, array $tokenDef = []): bool
    {
        if (!is_string($value)) {
            return false;
        }
        $trimmed = trim($value);
        if ($trimmed === '' || strlen($trimmed) > 120) {
            return false;
        }
        if (preg_match('/[\x00-\x1F\x7F;{}<>\\\\]|\/\*|\*\/|@import|url\s*\(|expression\s*\(/i', $trimmed) === 1) {
            return false;
        }
        if (($tokenDef['type'] ?? '') === 'color') {
            return preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $trimmed) === 1;
        }
        return preg_match('/^[a-zA-Z0-9#(),.%\'"\s-]+$/', $trimmed) === 1;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public function resolveTokens(string $slug, array $overrides = []): array
    {
        $manifest = $this->loadManifest($slug);
        $resolved = [];
        $tokenDefs = is_array($manifest['tokens'] ?? null) ? $manifest['tokens'] : [];
        foreach ($tokenDefs as $key => $def) {
            if (is_array($def) && array_key_exists('default', $def)) {
                $resolved[$key] = $def['default'];
            }
        }
        foreach ($overrides as $key => $val) {
            if (array_key_exists($key, $resolved)) {
                $def = is_array($tokenDefs[$key] ?? null) ? $tokenDefs[$key] : [];
                if (self::isSafeTokenValue($val, $def)) {
                    $resolved[$key] = trim((string) $val);
                }
            }
        }
        return $resolved;
    }

    /** @param list<array<string, mixed>> $blocks */
    public function renderBlocks(string $slug, array $blocks, ViewContext $ctx): string
    {
        $manifest = $this->loadManifest($slug);
        $defs = is_array($manifest['blocks'] ?? null) ? $manifest['blocks'] : [];
        $out = '';

        foreach ($blocks as $block) {
            $type = (string) ($block['type'] ?? '');
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];
            if (!isset($defs[$type]) || !is_array($defs[$type])) {
                continue;
            }
            $schema = is_array($defs[$type]['schema'] ?? null) ? $defs[$type]['schema'] : [];
            if (BlockValidator::validate($data, $schema) !== []) {
                continue;
            }
            $viewPath = $this->resolveViewPath($slug, (string) $defs[$type]['view']);
            $out .= self::renderIsolated($viewPath, $ctx, $data);
        }

        return $out;
    }

    public function render(string $slug, string $layoutKey, ViewContext $ctx, string $extraBlocksHtml = '', ?string $pageLayout = null): string
    {
        $manifest = $this->loadManifest($slug);
        $layouts = is_array($manifest['layouts'] ?? null) ? $manifest['layouts'] : [];
        $pageLayouts = is_array($manifest['pageLayouts'] ?? null) ? $manifest['pageLayouts'] : [];

        $innerFile = null;
        if ($pageLayout !== null && $pageLayout !== '') {
            if (isset($pageLayouts[$pageLayout]['view']) && is_string($pageLayouts[$pageLayout]['view'])) {
                $innerFile = $pageLayouts[$pageLayout]['view'];
            } elseif (isset($layouts[$pageLayout]) && is_string($layouts[$pageLayout])) {
                $innerFile = $layouts[$pageLayout];
            }
        }
        if ($innerFile === null) {
            $innerFile = (string) ($layouts[$layoutKey] ?? $layouts['page']);
        }
        $baseFile = (string) $layouts['base'];

        $contentHtml = self::renderIsolated($this->resolveViewPath($slug, $innerFile), $ctx, ['blocksHtml' => $extraBlocksHtml]);
        return self::renderIsolated($this->resolveViewPath($slug, $baseFile), $ctx, ['contentHtml' => $contentHtml]);
    }

    /**
     * Resolves a view file, preferring optional child-theme overrides under
     * site/overrides/themes/<slug>/views/<rel> so official theme updates stay safe.
     */
    public function resolveViewPath(string $slug, string $rel): string
    {
        if (self::isSafeRelativePath($rel) && $this->overridesDir !== null && $this->overridesDir !== '') {
            $override = rtrim($this->overridesDir, '\\/') . '/' . $slug . '/views/' . $rel;
            if (is_file($override)) {
                return $override;
            }
        }
        return $this->themeDir($slug) . '/views/' . $rel;
    }

    public function themeDir(string $slug): string
    {
        return rtrim($this->themesDir, '\\/') . '/' . $slug;
    }

    /**
     * Evaluates a theme view in a clean static scope so it cannot read $this.
     *
     * @param array<string, mixed> $blockData
     */
    private static function renderIsolated(string $__viewPath, ViewContext $ctx, array $blockData = []): string
    {
        $blocksHtml = isset($blockData['blocksHtml']) && is_string($blockData['blocksHtml']) ? $blockData['blocksHtml'] : '';
        $contentHtml = isset($blockData['contentHtml']) && is_string($blockData['contentHtml']) ? $blockData['contentHtml'] : '';
        ob_start();
        require $__viewPath;
        return (string) ob_get_clean();
    }

    private static function isSafeRelativePath(string $rel): bool
    {
        return $rel !== ''
            && !str_starts_with($rel, '/')
            && !str_contains($rel, '..')
            && !str_contains($rel, '\\')
            && !str_contains($rel, "\0");
    }

    private static function satisfiesRange(string $version, string $range): bool
    {
        $clauses = preg_split('/\s+/', trim($range)) ?: [];
        foreach ($clauses as $clause) {
            if ($clause === '' || $clause === '*') {
                continue;
            }
            if (preg_match('/^(>=|<=|>|<|=)?\s*(\d+\.\d+(?:\.\d+)?)$/', $clause, $m) !== 1) {
                return false;
            }
            $op = $m[1] !== '' ? $m[1] : '=';
            $target = $m[2];
            if (!version_compare($version, $target, $op)) {
                return false;
            }
        }
        return true;
    }
}
