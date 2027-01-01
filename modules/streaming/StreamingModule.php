<?php

declare(strict_types=1);

namespace Milagu\Modules\Streaming;

use Milagu\Core\Auth\Auth;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Contract\ViewContext;
use Milagu\Core\Events\EventBus;
use Milagu\Core\Http\Csrf;
use Milagu\Core\Http\Flash;
use Milagu\Core\Http\RateLimiter;
use Milagu\Core\Http\Request;
use Milagu\Core\Http\Response;
use Milagu\Core\Module\ModuleContext;
use Milagu\Core\Module\ModuleInterface;
use Milagu\Core\Support\AuditLog;

/**
 * Video & Audio Streaming vertical module (Module Contract v1).
 * Owns strictly streaming_* tables (optional DB_STREAMING_DSN split),
 * signs short-lived external HLS/CDN playback URLs, and grants entitlements
 * on commerce.order.paid / billing.invoice.paid via EventBus (zero cross-module SQL).
 */
final class StreamingModule implements ModuleInterface
{
    /** @param list<string> $trustedProxies */
    public function __construct(
        private readonly StreamingRepository $repo,
        private readonly StorageAdapterInterface $storage,
        private readonly Auth $auth,
        private readonly ThemeLoader $themes,
        private readonly EventBus $events,
        private readonly AuditLog $audit,
        private readonly RateLimiter $limiter,
        private readonly array $trustedProxies = [],
    ) {
    }

    public static function fromContext(ModuleContext $context): self
    {
        return new self(
            repo: new StreamingRepository($context->dbFor('streaming')),
            storage: new HlsCdnAdapter($context->previewSecret),
            auth: $context->auth,
            themes: $context->themes,
            events: $context->events,
            audit: $context->audit,
            limiter: $context->limiter,
            trustedProxies: $context->trustedProxies,
        );
    }

    public function boot(ModuleContext $context): void
    {
        $r = $context->router;
        $r->get('/watch', fn (Request $req): Response => $this->renderCatalog($req));
        $r->get('/watch/{slug}', fn (Request $req): Response => $this->renderPlayer((string) ($req->params['slug'] ?? '')));
        $r->post('/watch/{slug}/comments', fn (Request $req): Response => $this->handleAddComment($req));
        $r->post('/watch/{slug}/comments/like', fn (Request $req): Response => $this->handleLikeComment($req));

        $r->get('/admin/streaming', fn (Request $req): Response => $this->adminIndex($req));
        $r->post('/admin/streaming/videos/save', fn (Request $req): Response => $this->handleAdminSaveVideo($req));
        $r->post('/admin/streaming/entitlements/grant', fn (Request $req): Response => $this->handleAdminGrant($req));

        $r->get('/api/v1/agent/streaming/videos', fn (Request $req): Response => $this->apiListVideos($req));
        $r->post('/api/v1/agent/streaming/videos/save', fn (Request $req): Response => $this->apiSaveVideo($req));
        $r->get('/api/v1/agent/streaming/entitlements', fn (Request $req): Response => $this->apiListEntitlements($req));
        $r->post('/api/v1/agent/streaming/entitlements/grant', fn (Request $req): Response => $this->apiGrant($req));
    }

    /** @param array<string, mixed> $envelope */
    public function onCommerceOrderPaid(array $envelope): void
    {
        $payload = is_array($envelope['payload'] ?? null) ? $envelope['payload'] : [];
        $email = (string) ($payload['customer_email'] ?? '');
        $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        if ($email === '') {
            return;
        }
        foreach ($items as $it) {
            $sku = strtolower(trim((string) ($it['sku'] ?? '')));
            if ($sku === '') {
                continue;
            }
            $video = $this->repo->findBySlug($sku, true);
            if ($video !== null) {
                $this->grantAndEmit((int) $video['id'], (string) $video['slug'], $email, 'commerce:' . (string) ($payload['order_number'] ?? ''));
            }
        }
    }

    /** @param array<string, mixed> $envelope */
    public function onBillingInvoicePaid(array $envelope): void
    {
        $payload = is_array($envelope['payload'] ?? null) ? $envelope['payload'] : [];
        $email = (string) ($payload['customer_email'] ?? '');
        $videoSlug = strtolower(trim((string) ($payload['video_slug'] ?? $payload['course_slug'] ?? '')));
        if ($email === '' || $videoSlug === '') {
            return;
        }
        $video = $this->repo->findBySlug($videoSlug, true);
        if ($video !== null) {
            $this->grantAndEmit((int) $video['id'], (string) $video['slug'], $email, 'billing:' . (string) ($payload['invoice_number'] ?? ''));
        }
    }

    private function grantAndEmit(int $videoId, string $slug, string $email, string $source): void
    {
        $res = $this->repo->grantEntitlement($videoId, $email, $source);
        if ($res['created']) {
            $this->events->emit('streaming.entitlement.granted', [
                'video_slug' => $slug,
                'viewer_email' => strtolower(trim($email)),
                'source' => $source,
            ], 'streaming.granted:' . $videoId . ':' . strtolower(trim($email)));
        }
    }

    private function renderCatalog(Request $request): Response
    {
        $q = (string) ($request->query['q'] ?? '');
        $filter = (string) ($request->query['filter'] ?? 'all');
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $partial = ($request->query['partial'] ?? '') === '1';
        $videos = $this->repo->listVideos('published', 200);
        if ($partial) {
            return Response::html(StreamingViews::catalogCards($videos, $q, $filter, $page, 6));
        }
        return $this->renderThemed('Milagu Stream', StreamingViews::catalog($videos, $q, $filter, $page, 6), 'page', 200, true, true);
    }

    private function renderPlayer(string $slug): Response
    {
        $video = $this->repo->findBySlug($slug, false);
        if ($video === null) {
            return $this->renderThemed('Stream Not Found', '<p>Stream not found.</p>', 'error', 404, true);
        }
        $user = $this->auth->currentUser();
        $email = $user !== null ? (string) ($user['email'] ?? '') : '';
        $hasAccess = $this->repo->hasAccess($video, $email);
        $signed = $hasAccess ? $this->storage->signPlaybackUrl((string) $video['stream_url'], 3600) : '';
        if ($hasAccess) {
            $this->repo->incrementView((int) $video['id']);
            $video['view_count'] = ((int) ($video['view_count'] ?? 0)) + 1;
        }
        $upNext = $this->repo->listVideos('published', 12);
        $comments = $this->repo->listComments((int) $video['id'], 50);
        $flash = Flash::consume();
        $notice = $flash !== null ? $flash['message'] : '';
        $noticeType = $flash !== null ? $flash['type'] : 'success';
        $defaultAuthor = $user !== null ? (string) ($user['name'] ?? '') : '';
        return $this->renderThemed(
            (string) $video['title'],
            StreamingViews::player($video, $hasAccess, $signed, $upNext, $comments, Csrf::token(), $defaultAuthor, $notice, $noticeType),
            'player',
            200,
            true
        );
    }

    private function handleAddComment(Request $request): Response
    {
        $slug = (string) ($request->params['slug'] ?? '');
        if (!$this->limiter->allow('comment:' . $request->clientIp($this->trustedProxies), 20, 60)) {
            return Response::text('Too many comments posted. Please wait a moment.', 429);
        }
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        $video = $this->repo->findBySlug($slug, false);
        if ($video === null) {
            return Response::text('Stream not found.', 404);
        }
        $user = $this->auth->currentUser();
        $author = trim((string) ($request->body['author_name'] ?? ''));
        if ($author === '' && $user !== null) {
            $author = (string) ($user['name'] ?? 'Member');
        }
        $role = $user !== null && in_array(strtolower((string) ($user['role'] ?? '')), ['admin', 'editor'], true) ? 'Creator' : '';
        try {
            $this->repo->addComment((int) $video['id'], $author, (string) ($request->body['body'] ?? ''), $role);
            Flash::set('success', 'Comment posted.');
        } catch (\Throwable $e) {
            Flash::set('error', $e->getMessage());
        }
        return Response::redirect('/watch/' . rawurlencode($slug) . '#comments');
    }

    private function handleLikeComment(Request $request): Response
    {
        $slug = (string) ($request->params['slug'] ?? '');
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        $video = $this->repo->findBySlug($slug, false);
        if ($video === null) {
            return Response::text('Stream not found.', 404);
        }
        $commentId = (int) ($request->body['comment_id'] ?? 0);
        if ($commentId > 0) {
            $this->repo->likeComment((int) $video['id'], $commentId);
        }
        return Response::redirect('/watch/' . rawurlencode($slug) . '#comments');
    }

    private function adminIndex(Request $request): Response
    {
        $user = $this->requireAdmin($request, false);
        if ($user instanceof Response) {
            return $user;
        }
        $flashData = Flash::consume();
        $flash = $flashData !== null ? $flashData['message'] : '';
        $flashType = $flashData !== null ? $flashData['type'] : 'success';
        return Response::html(StreamingViews::admin($this->repo->listVideos(null), $this->repo->listEntitlements(100), Csrf::token(), $flash, $user, $flashType));
    }

    private function handleAdminSaveVideo(Request $request): Response
    {
        $user = $this->requireAdmin($request, true);
        if ($user instanceof Response) {
            return $user;
        }
        try {
            $this->repo->saveVideo($request->body);
            $slug = (string) ($request->body['slug'] ?? '');
            $this->audit->record((string) $user['email'], 'streaming.video_saved', $slug);
            $this->events->emit('streaming.video.published', ['slug' => $slug], 'streaming.pub:' . $slug . ':' . time());
            Flash::set('success', 'Stream saved.');
        } catch (\Throwable $e) {
            Flash::set('error', $e->getMessage());
        }
        return Response::redirect('/admin/streaming');
    }

    private function handleAdminGrant(Request $request): Response
    {
        $user = $this->requireAdmin($request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $video = $this->repo->findBySlug((string) ($request->body['video_slug'] ?? ''), true);
        if ($video === null) {
            Flash::set('error', 'Stream not found.');
            return Response::redirect('/admin/streaming');
        }
        try {
            $this->grantAndEmit((int) $video['id'], (string) $video['slug'], (string) ($request->body['viewer_email'] ?? ''), 'admin:' . (string) $user['email']);
            Flash::set('success', 'Viewer access granted.');
        } catch (\Throwable $e) {
            Flash::set('error', $e->getMessage());
        }
        return Response::redirect('/admin/streaming');
    }

    private function apiListVideos(Request $request): Response
    {
        $agent = $this->requireScope($request, 'streaming:read');
        return $agent instanceof Response ? $agent : Response::json(['videos' => $this->repo->listVideos(null)]);
    }

    private function apiSaveVideo(Request $request): Response
    {
        $agent = $this->requireScope($request, 'streaming:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        try {
            $id = $this->repo->saveVideo($request->body);
            return Response::json(['ok' => true, 'id' => $id], 201);
        } catch (\Throwable $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
    }

    private function apiListEntitlements(Request $request): Response
    {
        $agent = $this->requireScope($request, 'streaming:read');
        return $agent instanceof Response ? $agent : Response::json(['entitlements' => $this->repo->listEntitlements(100)]);
    }

    private function apiGrant(Request $request): Response
    {
        $agent = $this->requireScope($request, 'streaming:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        $video = $this->repo->findBySlug((string) ($request->body['video_slug'] ?? ''), true);
        if ($video === null) {
            return Response::json(['error' => 'Stream not found.'], 404);
        }
        try {
            $this->grantAndEmit((int) $video['id'], (string) $video['slug'], (string) ($request->body['viewer_email'] ?? ''), 'agent:' . $agent['label']);
            return Response::json(['ok' => true]);
        } catch (\Throwable $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
    }

    private function renderThemed(string $title, string $html, string $layoutKey, int $status = 200, bool $hideFooter = false, bool $fullBleed = false): Response
    {
        $themeSlug = 'milagu-org';
        $manifest = $this->themes->loadManifest($themeSlug);
        $rawAssets = is_array($manifest['assets'] ?? null) ? $manifest['assets'] : [];
        $css = [];
        foreach ((array) ($rawAssets['css'] ?? []) as $file) {
            $name = basename((string) $file);
            $disk = $this->themes->themeDir($themeSlug) . '/assets/' . $name;
            $ver = is_file($disk) ? substr((string) hash_file('sha256', $disk), 0, 10) : '1.0.0';
            $css[] = '/theme-assets/' . $themeSlug . '/' . $name . '?v=' . $ver;
        }
        $js = [];
        foreach ((array) ($rawAssets['js'] ?? []) as $file) {
            $name = basename((string) $file);
            $disk = $this->themes->themeDir($themeSlug) . '/assets/' . $name;
            $ver = is_file($disk) ? substr((string) hash_file('sha256', $disk), 0, 10) : '1.0.0';
            $js[] = '/theme-assets/' . $themeSlug . '/' . $name . '?v=' . $ver;
        }
        $ctx = new ViewContext(
            site: ['name' => 'Milagu', 'tagline' => 'Streaming', 'version' => '1.0.0', 'newsletter_enabled' => false],
            tokens: $this->themes->resolveTokens($themeSlug),
            menus: [
                'header' => [
                    ['label' => 'Home', 'url' => '/'],
                    ['label' => 'Watch', 'url' => '/watch'],
                    ['label' => 'Courses', 'url' => '/courses'],
                    ['label' => 'Shop', 'url' => '/shop'],
                ],
                'footer' => [],
            ],
            page: ['title' => $title, 'html' => $html, 'blocks' => [], 'wide' => true, 'hideFooter' => $hideFooter, 'fullBleed' => $fullBleed],
            items: [],
            user: $this->auth->currentUser(),
            csrf: Csrf::token(),
            routes: ['home' => '/', 'blog' => '/blog'],
            assets: ['css' => $css, 'js' => $js],
            themeSlug: $themeSlug,
        );
        return Response::html($this->themes->render($themeSlug, $layoutKey, $ctx), $status);
    }

    /** @return array<string, mixed>|Response */
    private function requireAdmin(Request $request, bool $checkCsrf): array|Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/admin/login');
        }
        if (!in_array(strtolower((string) ($user['role'] ?? '')), ['admin', 'editor'], true)) {
            return Response::html('<h1>403 — Forbidden</h1>', 403);
        }
        if ($checkCsrf && !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        return $user;
    }

    /** @return array<string, mixed>|Response */
    private function requireScope(Request $request, string $scope): array|Response
    {
        if (!$this->limiter->allow('agent:' . $request->clientIp($this->trustedProxies), 120, 60)) {
            return Response::json(['error' => 'Rate limit exceeded.'], 429);
        }
        $agent = $this->auth->verifyAgentKey($request->bearerToken(), $scope);
        if ($agent === null) {
            return Response::json(['error' => "Invalid or missing agent key with scope '{$scope}'."], 401);
        }
        return $agent;
    }
}
