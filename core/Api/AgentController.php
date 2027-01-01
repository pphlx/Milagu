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
use Milagu\Core\Support\AuditLog;
use Milagu\Core\Support\IntegrityChecker;
use Milagu\Modules\Cms\CmsRepository;

/**
 * Agent-First Control Plane (REST + MCP descriptor at /.well-known/milagu-mcp.json).
 * Every route enforces a scoped MILAGU_AGENT_KEY bearer token and logs to audit.log.
 */
final class AgentController
{
    public function __construct(
        private readonly string $milaguVersion,
        private readonly Auth $auth,
        private readonly CmsRepository $cms,
        private readonly ThemeLoader $themes,
        private readonly IntegrityChecker $integrity,
        private readonly DeployReceiver $deploy,
        private readonly AuditLog $audit,
        private readonly string $previewSecret,
    ) {
    }

    public function mcpDescriptor(Request $request): Response
    {
        return Response::json([
            'name' => 'milagu',
            'version' => $this->milaguVersion,
            'contractVersion' => ThemeLoader::SUPPORTED_CONTRACT_VERSION,
            'auth' => [
                'type' => 'bearer',
                'header' => 'Authorization',
                'tokenPrefix' => 'mlg_',
            ],
            'tools' => [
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
            ],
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
        $result = $this->cms->saveDraft($collection, $slug, $title, $bodyMd, $blocks, $actor, $summary);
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
