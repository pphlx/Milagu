<?php

declare(strict_types=1);

namespace Milagu\Core\Api;

use Milagu\Core\Auth\Auth;
use Milagu\Core\Content\BlockValidator;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Contract\ViewContext;
use Milagu\Core\Http\DeployReceiver;
use Milagu\Core\Http\Request;
use Milagu\Core\Http\Response;
use Milagu\Core\Media\MediaManager;
use Milagu\Core\Support\AuditLog;
use Milagu\Core\Support\IntegrityChecker;
use Milagu\Modules\Cms\CmsRepository;

/**
 * Agent-First Control Plane (REST + MCP descriptor at /.well-known/milagu-mcp.json).
 * Every route enforces a scoped MILAGU_AGENT_KEY bearer token and logs to audit.log.
 */
final class AgentController
{
    /** @param list<array<string, mixed>> $extraTools */
    public function __construct(
        private readonly string $milaguVersion,
        private readonly Auth $auth,
        private readonly CmsRepository $cms,
        private readonly ThemeLoader $themes,
        private readonly IntegrityChecker $integrity,
        private readonly DeployReceiver $deploy,
        private readonly AuditLog $audit,
        private readonly string $previewSecret,
        private readonly ?MediaManager $media = null,
        private readonly array $extraTools = [],
    ) {
    }

    public function mcpDescriptor(Request $request): Response
    {
        $tools = [
            ['name' => 'inspect_site', 'scope' => 'schema:read', 'method' => 'GET', 'path' => '/api/v1/agent/site'],
            ['name' => 'list_content', 'scope' => 'content:read', 'method' => 'GET', 'path' => '/api/v1/agent/content'],
            ['name' => 'get_content', 'scope' => 'content:read', 'method' => 'GET', 'path' => '/api/v1/agent/content/{slug}'],
            ['name' => 'upsert_draft', 'scope' => 'draft:write', 'method' => 'POST', 'path' => '/api/v1/agent/content/draft'],
            ['name' => 'set_tokens', 'scope' => 'tokens:write', 'method' => 'POST', 'path' => '/api/v1/agent/tokens'],
            ['name' => 'preview_url', 'scope' => 'theme:preview', 'method' => 'POST', 'path' => '/api/v1/agent/preview'],
            ['name' => 'publish', 'scope' => 'publish:approve', 'method' => 'POST', 'path' => '/api/v1/agent/publish'],
            ['name' => 'rollback', 'scope' => 'rollback:run', 'method' => 'POST', 'path' => '/api/v1/agent/rollback'],
            ['name' => 'list_menus', 'scope' => 'schema:read', 'method' => 'GET', 'path' => '/api/v1/agent/menus'],
            ['name' => 'add_menu_item', 'scope' => 'menus:write', 'method' => 'POST', 'path' => '/api/v1/agent/menus/add'],
            ['name' => 'update_menu_item', 'scope' => 'menus:write', 'method' => 'POST', 'path' => '/api/v1/agent/menus/update'],
            ['name' => 'delete_menu_item', 'scope' => 'menus:write', 'method' => 'POST', 'path' => '/api/v1/agent/menus/delete'],
            ['name' => 'reorder_menus', 'scope' => 'menus:write', 'method' => 'POST', 'path' => '/api/v1/agent/menus/reorder'],
            ['name' => 'update_seo', 'scope' => 'publish:approve', 'method' => 'POST', 'path' => '/api/v1/agent/content/seo'],
            ['name' => 'unpublish', 'scope' => 'publish:approve', 'method' => 'POST', 'path' => '/api/v1/agent/content/unpublish'],
            ['name' => 'delete_content', 'scope' => 'content:delete', 'method' => 'POST', 'path' => '/api/v1/agent/content/delete'],
            ['name' => 'list_media', 'scope' => 'content:read', 'method' => 'GET', 'path' => '/api/v1/agent/media'],
            ['name' => 'upload_media', 'scope' => 'media:write', 'method' => 'POST', 'path' => '/api/v1/agent/media/upload'],
            ['name' => 'delete_media', 'scope' => 'media:write', 'method' => 'POST', 'path' => '/api/v1/agent/media/delete'],
            ['name' => 'get_settings', 'scope' => 'schema:read', 'method' => 'GET', 'path' => '/api/v1/agent/settings'],
            ['name' => 'update_settings', 'scope' => 'settings:write', 'method' => 'POST', 'path' => '/api/v1/agent/settings'],
        ];
        $seen = [];
        foreach ($tools as $t) {
            $seen[(string) $t['name']] = true;
        }
        foreach ($this->extraTools as $extra) {
            $name = (string) ($extra['name'] ?? '');
            if ($name !== '' && !isset($seen[$name])) {
                $seen[$name] = true;
                $tools[] = [
                    'name' => $name,
                    'scope' => (string) ($extra['scope'] ?? ''),
                    'method' => (string) ($extra['method'] ?? 'GET'),
                    'path' => (string) ($extra['path'] ?? ''),
                ];
            }
        }

        return Response::json([
            'name' => 'milagu',
            'version' => $this->milaguVersion,
            'contractVersion' => ThemeLoader::SUPPORTED_CONTRACT_VERSION,
            'auth' => [
                'type' => 'bearer',
                'header' => 'Authorization',
                'tokenPrefix' => 'mlg_',
            ],
            'tools' => $tools,
        ]);
    }

    public function inspectSite(Request $request): Response
    {
        $agent = $this->requireScope($request, 'schema:read');
        if ($agent instanceof Response) {
            return $agent;
        }

        $activeTheme = $this->cms->activeTheme();
        $manifest = $this->themes->loadManifest($activeTheme);
        $integrity = $this->integrity->verify();

        return Response::json([
            'milaguVersion' => $this->milaguVersion,
            'contractVersion' => ThemeLoader::SUPPORTED_CONTRACT_VERSION,
            'mode' => $integrity['mode'],
            'activeTheme' => $activeTheme,
            'themes' => $this->themes->listThemes(),
            'tokens' => $manifest['tokens'] ?? [],
            'tokenOverrides' => $this->cms->tokenOverrides(),
            'blocks' => $manifest['blocks'] ?? [],
            'menus' => $manifest['menus'] ?? [],
            'releases' => $this->deploy->listReleases(),
            'activeRelease' => $this->deploy->activeRelease(),
        ]);
    }

    public function listContent(Request $request): Response
    {
        $agent = $this->requireScope($request, 'content:read');
        if ($agent instanceof Response) {
            return $agent;
        }

        $collection = $request->query['collection'] ?? null;
        $status = $request->query['status'] ?? null;
        $items = $this->cms->listItems($collection !== '' ? $collection : null, $status !== '' ? $status : null);

        return Response::json(['items' => $items]);
    }

    public function getContent(Request $request): Response
    {
        $agent = $this->requireScope($request, 'content:read');
        if ($agent instanceof Response) {
            return $agent;
        }

        $slug = (string) ($request->params['slug'] ?? '');
        $item = $this->cms->findBySlug($slug, true);
        if ($item === null) {
            return Response::json(['error' => 'Content not found.'], 404);
        }

        return Response::json([
            'item' => $item,
            'revisions' => $this->cms->listRevisions((int) $item['id']),
        ]);
    }

    public function upsertDraft(Request $request): Response
    {
        $agent = $this->requireScope($request, 'draft:write');
        if ($agent instanceof Response) {
            return $agent;
        }

        $slug = trim((string) ($request->body['slug'] ?? ''));
        $title = trim((string) ($request->body['title'] ?? ''));
        $collection = trim((string) ($request->body['collection'] ?? 'page'));
        $bodyMd = (string) ($request->body['body_md'] ?? '');
        $blocks = is_array($request->body['blocks'] ?? null) ? $request->body['blocks'] : [];
        $summary = (string) ($request->body['summary'] ?? 'Agent draft update');

        if (preg_match('/^[a-z0-9][a-z0-9-\/]{0,120}$/', $slug) !== 1 || $title === '') {
            return Response::json(['error' => 'Valid slug and title are required.'], 422);
        }
        if (!in_array($collection, ['page', 'post'], true)) {
            return Response::json(['error' => "Collection must be 'page' or 'post'."], 422);
        }

        // Validate every submitted block against active theme's JSON Schema.
        $manifest = $this->themes->loadManifest($this->cms->activeTheme());
        $blockDefs = is_array($manifest['blocks'] ?? null) ? $manifest['blocks'] : [];
        foreach ($blocks as $idx => $block) {
            if (!is_array($block) || !isset($block['type'])) {
                return Response::json(['error' => "Block #{$idx} missing type."], 422);
            }
            $type = (string) $block['type'];
            if (!isset($blockDefs[$type]) || !is_array($blockDefs[$type])) {
                return Response::json(['error' => "Unknown block type: {$type}"], 422);
            }
            $schema = is_array($blockDefs[$type]['schema'] ?? null) ? $blockDefs[$type]['schema'] : [];
            $errors = BlockValidator::validate($block['data'] ?? [], $schema);
            if ($errors !== []) {
                return Response::json(['error' => "Block '{$type}' failed schema validation.", 'details' => $errors], 422);
            }
        }

        $actor = 'agent:' . $agent['label'];
        $existing = $this->cms->findBySlug($slug, true);
        $result = $this->cms->saveDraft($collection, $slug, $title, $bodyMd, $blocks, $actor, $summary);
        // Apply SEO fields on new/draft items only so draft:write never mutates live published SEO.
        if (
            ($existing === null || ($existing['status'] ?? '') !== 'published') &&
            (array_key_exists('excerpt', $request->body) || array_key_exists('meta_description', $request->body))
        ) {
            $this->cms->updateSeo(
                $slug,
                (string) ($request->body['excerpt'] ?? ''),
                (string) ($request->body['meta_description'] ?? '')
            );
        }
        $this->audit->record($actor, 'content.draft_upserted', $slug, ['revisionId' => $result['revisionId']]);

        return Response::json(['ok' => true] + $result, 201);
    }

    public function setTokens(Request $request): Response
    {
        $agent = $this->requireScope($request, 'tokens:write');
        if ($agent instanceof Response) {
            return $agent;
        }

        $tokens = is_array($request->body['tokens'] ?? null) ? $request->body['tokens'] : [];
        $manifest = $this->themes->loadManifest($this->cms->activeTheme());
        $tokenDefs = is_array($manifest['tokens'] ?? null) ? $manifest['tokens'] : [];

        $filtered = [];
        $invalid = [];
        foreach ($tokens as $key => $val) {
            $k = (string) $key;
            if (!array_key_exists($k, $tokenDefs)) {
                continue;
            }
            $def = is_array($tokenDefs[$k]) ? $tokenDefs[$k] : [];
            if (!ThemeLoader::isSafeTokenValue($val, $def)) {
                $invalid[] = $k;
                continue;
            }
            $filtered[$k] = trim((string) $val);
        }
        if ($invalid !== []) {
            return Response::json(['error' => 'Invalid CSS token value(s).', 'fields' => $invalid], 422);
        }

        $actor = 'agent:' . $agent['label'];
        $this->cms->saveTokenOverrides($filtered);
        $this->audit->record($actor, 'theme.tokens_updated', $this->cms->activeTheme(), ['keys' => array_keys($filtered)]);

        return Response::json(['ok' => true, 'updated' => array_keys($filtered)]);
    }

    public function previewUrl(Request $request): Response
    {
        $agent = $this->requireScope($request, 'theme:preview');
        if ($agent instanceof Response) {
            return $agent;
        }

        $slug = trim((string) ($request->body['slug'] ?? 'home'));
        $theme = trim((string) ($request->body['theme'] ?? $this->cms->activeTheme()));
        if (preg_match('/^[a-z0-9][a-z0-9-\/]{0,120}$/', $slug) !== 1) {
            return Response::json(['error' => 'Invalid content slug.'], 422);
        }
        if (preg_match('/^[a-z0-9][a-z0-9-]{1,48}$/', $theme) !== 1) {
            return Response::json(['error' => 'Invalid theme slug.'], 422);
        }
        $exp = time() + 900; // 15 minutes
        $sig = hash_hmac('sha256', "{$slug}|{$theme}|{$exp}", $this->previewSecret);

        $url = '/_preview?' . http_build_query([
            'slug' => $slug,
            'theme' => $theme,
            'exp' => (string) $exp,
            'sig' => $sig,
        ]);

        return Response::json(['url' => $url, 'expiresAt' => gmdate('c', $exp)]);
    }

    public function publish(Request $request): Response
    {
        $agent = $this->requireScope($request, 'publish:approve');
        if ($agent instanceof Response) {
            return $agent;
        }

        $slug = (string) ($request->body['slug'] ?? '');
        $revisionId = isset($request->body['revisionId']) ? (int) $request->body['revisionId'] : null;
        $actor = 'agent:' . $agent['label'];

        $ok = $this->cms->publish($slug, $revisionId, $actor);
        if (!$ok) {
            return Response::json(['error' => 'Content or revision not found.'], 404);
        }

        $this->audit->record($actor, 'content.published', $slug, ['revisionId' => $revisionId]);
        return Response::json(['ok' => true, 'slug' => $slug]);
    }

    public function rollback(Request $request): Response
    {
        $agent = $this->requireScope($request, 'rollback:run');
        if ($agent instanceof Response) {
            return $agent;
        }

        $actor = 'agent:' . $agent['label'];
        if (isset($request->body['releaseId']) && is_string($request->body['releaseId'])) {
            $ok = $this->deploy->rollback($request->body['releaseId'], $actor);
            return $ok
                ? Response::json(['ok' => true, 'releaseId' => $request->body['releaseId']])
                : Response::json(['error' => 'Release not found.'], 404);
        }

        $slug = (string) ($request->body['slug'] ?? '');
        $revisionId = (int) ($request->body['revisionId'] ?? 0);
        if ($slug === '' || $revisionId <= 0) {
            return Response::json(['error' => 'Provide releaseId OR (slug + revisionId).'], 422);
        }

        $ok = $this->cms->publish($slug, $revisionId, $actor);
        if (!$ok) {
            return Response::json(['error' => 'Content or revision not found.'], 404);
        }

        $this->audit->record($actor, 'content.rollback', $slug, ['revisionId' => $revisionId]);
        return Response::json(['ok' => true, 'slug' => $slug, 'revisionId' => $revisionId]);
    }

    public function listMenus(Request $request): Response
    {
        $agent = $this->requireScope($request, 'schema:read');
        if ($agent instanceof Response) {
            return $agent;
        }
        return Response::json(['menus' => $this->cms->menus()]);
    }

    public function addMenuItem(Request $request): Response
    {
        $agent = $this->requireScope($request, 'menus:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        $slot = trim((string) ($request->body['slot'] ?? 'header'));
        $label = trim((string) ($request->body['label'] ?? ''));
        $url = trim((string) ($request->body['url'] ?? ''));
        $order = (int) ($request->body['sort_order'] ?? 10);
        if (preg_match('/^[a-z0-9][a-z0-9_-]{0,30}$/', $slot) !== 1 || $label === '' || !ViewContext::isSafeUrl($url)) {
            return Response::json(['error' => 'Valid slot, label, and safe URL are required.'], 422);
        }
        $id = $this->cms->addMenuItem($slot, $label, $url, $order);
        $actor = 'agent:' . $agent['label'];
        $this->audit->record($actor, 'menu.item_added', $slot, ['id' => $id, 'label' => $label, 'url' => $url]);
        return Response::json(['ok' => true, 'id' => $id, 'slot' => $slot, 'label' => $label, 'url' => $url, 'sort_order' => $order], 201);
    }

    public function updateMenuItem(Request $request): Response
    {
        $agent = $this->requireScope($request, 'menus:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        $id = (int) ($request->body['id'] ?? 0);
        $slot = trim((string) ($request->body['slot'] ?? 'header'));
        $label = trim((string) ($request->body['label'] ?? ''));
        $url = trim((string) ($request->body['url'] ?? ''));
        $order = (int) ($request->body['sort_order'] ?? 10);
        if ($id <= 0 || preg_match('/^[a-z0-9][a-z0-9_-]{0,30}$/', $slot) !== 1 || $label === '' || !ViewContext::isSafeUrl($url)) {
            return Response::json(['error' => 'Valid id, slot, label, and safe URL are required.'], 422);
        }
        if (!$this->cms->updateMenuItem($id, $slot, $label, $url, $order)) {
            return Response::json(['error' => 'Menu item not found.'], 404);
        }
        $actor = 'agent:' . $agent['label'];
        $this->audit->record($actor, 'menu.item_updated', (string) $id, ['slot' => $slot, 'label' => $label, 'url' => $url, 'sort_order' => $order]);
        return Response::json(['ok' => true, 'id' => $id]);
    }

    public function deleteMenuItem(Request $request): Response
    {
        $agent = $this->requireScope($request, 'menus:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        $id = (int) ($request->body['id'] ?? 0);
        if ($id <= 0 || !$this->cms->deleteMenuItem($id)) {
            return Response::json(['error' => 'Menu item not found.'], 404);
        }
        $actor = 'agent:' . $agent['label'];
        $this->audit->record($actor, 'menu.item_deleted', (string) $id);
        return Response::json(['ok' => true, 'id' => $id]);
    }

    public function reorderMenus(Request $request): Response
    {
        $agent = $this->requireScope($request, 'menus:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        $rawIds = $request->body['ids'] ?? [];
        if (!is_array($rawIds) || $rawIds === []) {
            return Response::json(['error' => 'Non-empty ids array is required.'], 422);
        }
        $ids = array_values(array_filter(array_map('intval', $rawIds), static fn (int $i): bool => $i > 0));
        $this->cms->reorderMenuItems($ids);
        $actor = 'agent:' . $agent['label'];
        $this->audit->record($actor, 'menu.reordered', '', ['ids' => $ids]);
        return Response::json(['ok' => true, 'ids' => $ids]);
    }

    public function updateSeo(Request $request): Response
    {
        $agent = $this->requireScope($request, 'publish:approve');
        if ($agent instanceof Response) {
            return $agent;
        }
        $slug = trim((string) ($request->body['slug'] ?? ''));
        if ($slug === '' || $this->cms->findBySlug($slug, true) === null) {
            return Response::json(['error' => 'Content not found.'], 404);
        }
        $excerpt = (string) ($request->body['excerpt'] ?? '');
        $metaDesc = (string) ($request->body['meta_description'] ?? '');
        $this->cms->updateSeo($slug, $excerpt, $metaDesc);
        $actor = 'agent:' . $agent['label'];
        $this->audit->record($actor, 'content.seo_updated', $slug);
        return Response::json(['ok' => true, 'slug' => $slug]);
    }

    public function unpublish(Request $request): Response
    {
        $agent = $this->requireScope($request, 'publish:approve');
        if ($agent instanceof Response) {
            return $agent;
        }
        $slug = trim((string) ($request->body['slug'] ?? ''));
        if ($slug === '' || !$this->cms->unpublish($slug)) {
            return Response::json(['error' => 'Content not found or already draft.'], 404);
        }
        $actor = 'agent:' . $agent['label'];
        $this->audit->record($actor, 'content.unpublished', $slug);
        return Response::json(['ok' => true, 'slug' => $slug]);
    }

    public function deleteContent(Request $request): Response
    {
        $agent = $this->requireScope($request, 'content:delete');
        if ($agent instanceof Response) {
            return $agent;
        }
        $slug = trim((string) ($request->body['slug'] ?? ''));
        if ($slug === 'home') {
            return Response::json(['error' => "The 'home' page cannot be deleted."], 422);
        }
        if ($slug === '' || !$this->cms->deleteItem($slug)) {
            return Response::json(['error' => 'Content not found.'], 404);
        }
        $actor = 'agent:' . $agent['label'];
        $this->audit->record($actor, 'content.deleted', $slug);
        return Response::json(['ok' => true, 'slug' => $slug]);
    }

    public function listMedia(Request $request): Response
    {
        $agent = $this->requireScope($request, 'content:read');
        if ($agent instanceof Response) {
            return $agent;
        }
        if ($this->media === null) {
            return Response::json(['error' => 'Media service is unavailable.'], 503);
        }
        return Response::json(['items' => $this->media->listAll()]);
    }

    public function uploadMedia(Request $request): Response
    {
        $agent = $this->requireScope($request, 'media:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        if ($this->media === null) {
            return Response::json(['error' => 'Media service is unavailable.'], 503);
        }
        $filename = trim((string) ($request->body['filename'] ?? ''));
        $b64 = (string) ($request->body['contentBase64'] ?? '');
        if ($filename === '' || $b64 === '') {
            return Response::json(['error' => 'filename and contentBase64 are required.'], 422);
        }
        $bytes = base64_decode($b64, true);
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > MediaManager::MAX_BYTES) {
            return Response::json(['error' => 'Invalid or oversized media payload (max 10 MB).'], 422);
        }
        $tmpFile = rtrim(sys_get_temp_dir(), '\\/') . '/mlg_api_media_' . bin2hex(random_bytes(8));
        file_put_contents($tmpFile, $bytes, LOCK_EX);
        try {
            $actor = 'agent:' . $agent['label'];
            $res = $this->media->store($filename, $tmpFile, strlen($bytes), $actor, false);
            if (!$res['ok']) {
                return Response::json(['error' => (string) ($res['error'] ?? 'Upload rejected.')], 422);
            }
            $this->audit->record($actor, 'media.uploaded', (string) ($res['filename'] ?? ''));
            return Response::json($res, 201);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function deleteMedia(Request $request): Response
    {
        $agent = $this->requireScope($request, 'media:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        if ($this->media === null) {
            return Response::json(['error' => 'Media service is unavailable.'], 503);
        }
        $id = (int) ($request->body['id'] ?? 0);
        if ($id <= 0 || !$this->media->delete($id)) {
            return Response::json(['error' => 'Media item not found.'], 404);
        }
        $actor = 'agent:' . $agent['label'];
        $this->audit->record($actor, 'media.deleted', (string) $id);
        return Response::json(['ok' => true, 'id' => $id]);
    }

    public function getSettings(Request $request): Response
    {
        $agent = $this->requireScope($request, 'schema:read');
        if ($agent instanceof Response) {
            return $agent;
        }
        return Response::json([
            'site_name' => $this->cms->getSetting('site_name', 'Milagu Site'),
            'site_tagline' => $this->cms->getSetting('site_tagline', ''),
        ]);
    }

    public function updateSettings(Request $request): Response
    {
        $agent = $this->requireScope($request, 'settings:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        $updated = [];
        if (array_key_exists('site_name', $request->body)) {
            $name = trim((string) $request->body['site_name']);
            if ($name === '' || mb_strlen($name) > 120) {
                return Response::json(['error' => 'site_name must be 1–120 characters.'], 422);
            }
            $this->cms->setSetting('site_name', $name);
            $updated[] = 'site_name';
        }
        if (array_key_exists('site_tagline', $request->body)) {
            $tagline = trim((string) $request->body['site_tagline']);
            if (mb_strlen($tagline) > 240) {
                return Response::json(['error' => 'site_tagline must be at most 240 characters.'], 422);
            }
            $this->cms->setSetting('site_tagline', $tagline);
            $updated[] = 'site_tagline';
        }
        if ($updated === []) {
            return Response::json(['error' => 'Provide site_name and/or site_tagline.'], 422);
        }
        $this->cms->flushCache();
        $actor = 'agent:' . $agent['label'];
        $this->audit->record($actor, 'settings.updated', 'site', ['keys' => $updated]);
        return Response::json(['ok' => true, 'updated' => $updated]);
    }

    /** @return array{id: int, label: string, scopes: list<string>}|Response */
    private function requireScope(Request $request, string $scope): array|Response
    {
        $token = $request->bearerToken();
        $agent = $this->auth->verifyAgentKey($token, $scope);
        if ($agent === null) {
            return Response::json(['error' => 'Unauthorized or missing scope: ' . $scope], 401);
        }
        return $agent;
    }
}
