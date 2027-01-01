<?php

declare(strict_types=1);

namespace Milagu\Modules\Commerce;

use Milagu\Core\Auth\Auth;
use Milagu\Core\Content\Markdown;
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
 * Commerce & Shop vertical module (Module Contract v1).
 * Owns strictly commerce_* tables, emits commerce.order.* events on EventBus,
 * and works on 1-DB shared hosting or a dedicated DB_COMMERCE_DSN server.
 */
final class CommerceModule implements ModuleInterface
{
    private const CART_COOKIE = 'mlg_cart';

    /** @param list<string> $trustedProxies */
    public function __construct(
        private readonly CommerceRepository $repo,
        private readonly PaymentAdapterInterface $payments,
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
        $db = $context->dbFor('commerce');
        return new self(
            repo: new CommerceRepository($db),
            payments: new ManualOrderAdapter(),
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
        $router = $context->router;

        // Public storefront routes (explicit routes automatically beat CMS fallback /{slug})
        $router->get('/shop', fn (Request $r): Response => $this->renderCatalog($r));
        $router->get('/shop/product/{slug}', fn (Request $r): Response => $this->renderProduct((string) ($r->params['slug'] ?? '')));
        $router->get('/shop/cart', fn (Request $r): Response => $this->renderCart($r));
        $router->post('/shop/cart/add', fn (Request $r): Response => $this->handleAddToCart($r));
        $router->post('/shop/cart/update', fn (Request $r): Response => $this->handleUpdateCartItem($r));
        $router->post('/shop/cart/remove', fn (Request $r): Response => $this->handleRemoveFromCart($r));
        $router->get('/shop/checkout', fn (Request $r): Response => $this->renderCheckout($r));
        $router->post('/shop/checkout', fn (Request $r): Response => $this->handleCheckout($r));
        $router->get('/shop/order/{number}', fn (Request $r): Response => $this->renderOrderReceipt($r));

        // Admin management routes (RBAC + CSRF protected)
        $router->get('/admin/commerce', fn (Request $r): Response => $this->adminIndex($r));
        $router->post('/admin/commerce/products/save', fn (Request $r): Response => $this->handleAdminSaveProduct($r));
        $router->post('/admin/commerce/products/delete', fn (Request $r): Response => $this->handleAdminDeleteProduct($r));
        $router->post('/admin/commerce/orders/status', fn (Request $r): Response => $this->handleAdminOrderStatus($r));

        // Scoped Lane A Agent API routes (auto-merged into /.well-known/milagu-mcp.json via module.json)
        $router->get('/api/v1/agent/commerce/products', fn (Request $r): Response => $this->apiListProducts($r));
        $router->post('/api/v1/agent/commerce/products/save', fn (Request $r): Response => $this->apiSaveProduct($r));
        $router->get('/api/v1/agent/commerce/orders', fn (Request $r): Response => $this->apiListOrders($r));
        $router->post('/api/v1/agent/commerce/orders/status', fn (Request $r): Response => $this->apiUpdateOrderStatus($r));
    }

    private function renderCatalog(Request $request): Response
    {
        $flash = Flash::consume();
        $notice = $flash !== null ? $flash['message'] : '';
        $html = CommerceViews::catalog($this->repo->listProducts('active'), Csrf::token(), $notice);
        return $this->renderThemed('Shop', $html, 'catalog');
    }

    private function renderProduct(string $slug): Response
    {
        $product = $this->repo->findProductBySlug($slug, false);
        if ($product === null) {
            return $this->renderThemed('Product Not Found', '<p>This product is unavailable.</p><p><a href="/shop">&larr; Back to Shop</a></p>', 'error', 404);
        }
        $bodyHtml = Markdown::render((string) ($product['description_md'] ?? ''));
        $related = array_values(array_filter(
            $this->repo->listProducts('active'),
            static fn (array $p): bool => ($p['slug'] ?? '') !== $slug
        ));
        return $this->renderThemed((string) $product['title'], CommerceViews::product($product, $bodyHtml, Csrf::token(), array_slice($related, 0, 3)), 'product');
    }

    private function renderCart(Request $request): Response
    {
        $cart = $this->repo->getCart($this->cartToken());
        $inCartSlugs = array_map(static fn (array $i): string => (string) ($i['slug'] ?? ''), $cart['items']);
        $suggested = array_values(array_filter(
            $this->repo->listProducts('active'),
            static fn (array $p): bool => !in_array((string) ($p['slug'] ?? ''), $inCartSlugs, true)
        ));
        $flash = Flash::consume();
        $notice = $flash !== null ? $flash['message'] : '';
        $noticeType = $flash !== null ? $flash['type'] : 'success';
        return $this->renderThemed('Shopping Cart', CommerceViews::cart($cart, Csrf::token(), $notice, array_slice($suggested, 0, 3), $noticeType), 'cart');
    }

    private function handleAddToCart(Request $request): Response
    {
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        $slug = trim((string) ($request->body['slug'] ?? ''));
        $qty = max(1, min(99, (int) ($request->body['qty'] ?? 1)));
        $variantId = isset($request->body['variant_id']) && $request->body['variant_id'] !== '' ? (int) $request->body['variant_id'] : null;
        try {
            $this->repo->addToCart($this->cartToken(), $slug, $qty, $variantId);
            if (($request->body['buy_now'] ?? '') === '1') {
                return Response::redirect('/shop/checkout');
            }
            Flash::set('success', 'Added to cart.');
        } catch (\Throwable $e) {
            Flash::set('error', $e->getMessage());
            return Response::redirect('/shop/cart');
        }
        return Response::redirect('/shop');
    }

    private function handleUpdateCartItem(Request $request): Response
    {
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        $id = (int) ($request->body['id'] ?? 0);
        $qty = (int) ($request->body['qty'] ?? 1);
        if ($id > 0) {
            $this->repo->updateCartItemQty($this->cartToken(), $id, $qty);
            Flash::set('success', $qty <= 0 ? 'Item removed from cart.' : 'Cart updated.');
        }
        return Response::redirect('/shop/cart');
    }

    private function handleRemoveFromCart(Request $request): Response
    {
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        $id = (int) ($request->body['id'] ?? 0);
        if ($id > 0) {
            $this->repo->removeCartItem($this->cartToken(), $id);
            Flash::set('success', 'Item removed from cart.');
        }
        return Response::redirect('/shop/cart');
    }

    private function renderCheckout(Request $request): Response
    {
        $cart = $this->repo->getCart($this->cartToken());
        $flash = Flash::consume();
        $error = $flash !== null ? $flash['message'] : '';
        $user = $this->auth->currentUser();
        $defaultEmail = $user !== null ? (string) ($user['email'] ?? '') : '';
        $defaultName = $user !== null ? (string) ($user['name'] ?? '') : '';
        return $this->renderThemed('Checkout', CommerceViews::checkout($cart, Csrf::token(), $error, $defaultName, $defaultEmail), 'checkout');
    }

    private function handleCheckout(Request $request): Response
    {
        if (!$this->limiter->allow('checkout:' . $request->clientIp($this->trustedProxies), 20, 60)) {
            return Response::text('Too many checkout attempts.', 429);
        }
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        $name = trim((string) ($request->body['customer_name'] ?? ''));
        $email = trim((string) ($request->body['customer_email'] ?? ''));
        $address = trim((string) ($request->body['shipping_address'] ?? ''));

        try {
            $res = $this->repo->placeOrder($this->cartToken(), $name, $email, $address, $this->payments);
            $order = $res['order'];
            $number = (string) ($order['order_number'] ?? '');
            $this->events->emit('commerce.order.created', [
                'order_number' => $number,
                'customer_email' => (string) ($order['customer_email'] ?? ''),
                'total_cents' => (int) ($order['total_cents'] ?? 0),
                'currency' => (string) ($order['currency'] ?? 'USD'),
                'items' => $res['items'],
            ], 'commerce.order.created:' . $number);
            if (($order['status'] ?? '') === 'paid') {
                $this->events->emit('commerce.order.paid', [
                    'order_number' => $number,
                    'customer_email' => (string) ($order['customer_email'] ?? ''),
                    'total_cents' => (int) ($order['total_cents'] ?? 0),
                    'currency' => (string) ($order['currency'] ?? 'USD'),
                    'items' => $res['items'],
                ], 'commerce.order.paid:' . $number);
            }
            $this->audit->record($email, 'commerce.order_placed', $number, ['total_cents' => (int) ($order['total_cents'] ?? 0)]);
            return Response::redirect('/shop/order/' . rawurlencode($number) . '?token=' . rawurlencode($res['accessToken']));
        } catch (\Throwable $e) {
            Flash::set('error', $e->getMessage());
            return Response::redirect('/shop/checkout');
        }
    }

    private function renderOrderReceipt(Request $request): Response
    {
        $number = (string) ($request->params['number'] ?? '');
        $token = (string) ($request->query['token'] ?? '');
        $order = $this->repo->findOrderWithToken($number, $token);
        if ($order === null) {
            return $this->renderThemed('Order Not Found', '<p>Invalid order number or receipt token.</p>', 'error', 404);
        }
        return $this->renderThemed('Order ' . $number, CommerceViews::orderReceipt($order), 'page');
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
        return Response::html(CommerceViews::admin(
            $this->repo->listProducts(null),
            $this->repo->listOrders(50),
            Csrf::token(),
            $flash,
            $user,
            $flashType,
        ));
    }

    private function handleAdminSaveProduct(Request $request): Response
    {
        $user = $this->requireAdmin($request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $priceRaw = str_replace(',', '', trim((string) ($request->body['price'] ?? '0')));
        $priceCents = is_numeric($priceRaw) ? (int) round(((float) $priceRaw) * 100) : 0;
        try {
            $this->repo->saveProduct([
                'slug' => (string) ($request->body['slug'] ?? ''),
                'title' => (string) ($request->body['title'] ?? ''),
                'summary' => (string) ($request->body['summary'] ?? ''),
                'description_md' => (string) ($request->body['description_md'] ?? ''),
                'price_cents' => $priceCents,
                'currency' => (string) ($request->body['currency'] ?? 'USD'),
                'stock_qty' => (int) ($request->body['stock_qty'] ?? 0),
                'track_stock' => ((string) ($request->body['product_type'] ?? 'digital')) === 'physical',
                'product_type' => (string) ($request->body['product_type'] ?? 'digital'),
                'status' => 'active',
            ]);
            $this->audit->record((string) $user['email'], 'commerce.product_saved', (string) ($request->body['slug'] ?? ''));
            Flash::set('success', 'Product saved.');
        } catch (\Throwable $e) {
            Flash::set('error', $e->getMessage());
        }
        return Response::redirect('/admin/commerce');
    }

    private function handleAdminDeleteProduct(Request $request): Response
    {
        $user = $this->requireAdmin($request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $id = (int) ($request->body['id'] ?? 0);
        if ($id > 0) {
            $this->repo->deleteProduct($id);
            $this->audit->record((string) $user['email'], 'commerce.product_deleted', (string) $id);
            Flash::set('success', 'Product deleted.');
        }
        return Response::redirect('/admin/commerce');
    }

    private function handleAdminOrderStatus(Request $request): Response
    {
        $user = $this->requireAdmin($request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $number = trim((string) ($request->body['order_number'] ?? ''));
        $status = trim((string) ($request->body['status'] ?? ''));
        try {
            $updated = $this->repo->updateOrderStatus($number, $status);
            if ($updated !== null) {
                $this->audit->record((string) $user['email'], 'commerce.order_status', $number, ['status' => $status]);
                if ($status === 'paid') {
                    $this->events->emit('commerce.order.paid', [
                        'order_number' => $number,
                        'customer_email' => (string) ($updated['customer_email'] ?? ''),
                        'total_cents' => (int) ($updated['total_cents'] ?? 0),
                        'currency' => (string) ($updated['currency'] ?? 'USD'),
                    ], 'commerce.order.paid:' . $number);
                }
                Flash::set('success', "Order {$number} updated to {$status}.");
            }
        } catch (\Throwable $e) {
            Flash::set('error', $e->getMessage());
        }
        return Response::redirect('/admin/commerce');
    }

    private function apiListProducts(Request $request): Response
    {
        $agent = $this->requireScope($request, 'commerce:read');
        if ($agent instanceof Response) {
            return $agent;
        }
        return Response::json(['products' => $this->repo->listProducts(null)]);
    }

    private function apiSaveProduct(Request $request): Response
    {
        $agent = $this->requireScope($request, 'commerce:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        try {
            $id = $this->repo->saveProduct($request->body);
            $this->audit->record('agent:' . $agent['label'], 'commerce.product_saved', (string) ($request->body['slug'] ?? ''));
            return Response::json(['ok' => true, 'id' => $id], 201);
        } catch (\Throwable $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
    }

    private function apiListOrders(Request $request): Response
    {
        $agent = $this->requireScope($request, 'commerce:read');
        if ($agent instanceof Response) {
            return $agent;
        }
        return Response::json(['orders' => $this->repo->listOrders(100)]);
    }

    private function apiUpdateOrderStatus(Request $request): Response
    {
        $agent = $this->requireScope($request, 'commerce:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        $number = trim((string) ($request->body['order_number'] ?? ''));
        $status = trim((string) ($request->body['status'] ?? ''));
        try {
            $updated = $this->repo->updateOrderStatus($number, $status);
            if ($updated === null) {
                return Response::json(['error' => 'Order not found.'], 404);
            }
            if ($status === 'paid') {
                $this->events->emit('commerce.order.paid', [
                    'order_number' => $number,
                    'customer_email' => (string) ($updated['customer_email'] ?? ''),
                    'total_cents' => (int) ($updated['total_cents'] ?? 0),
                    'currency' => (string) ($updated['currency'] ?? 'USD'),
                ], 'commerce.order.paid:' . $number);
            }
            $this->audit->record('agent:' . $agent['label'], 'commerce.order_status', $number, ['status' => $status]);
            return Response::json(['ok' => true, 'order' => $updated]);
        } catch (\Throwable $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
    }

    private function renderThemed(string $title, string $html, string $layoutKey, int $status = 200): Response
    {
        $available = $this->themes->listThemes();
        $themeSlug = 'milagu-org';
        $found = false;
        foreach ($available as $t) {
            if (($t['slug'] ?? '') === $themeSlug && !empty($t['valid'])) {
                $found = true;
                break;
            }
        }
        if (!$found && !empty($available[0]['slug'])) {
            $themeSlug = (string) $available[0]['slug'];
        }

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
            site: ['name' => 'Milagu', 'tagline' => 'Shop', 'version' => '1.0.0'],
            tokens: $this->themes->resolveTokens($themeSlug),
            menus: [
                'header' => [
                    ['label' => 'Home', 'url' => '/'],
                    ['label' => 'Shop', 'url' => '/shop'],
                    ['label' => 'Cart', 'url' => '/shop/cart'],
                    ['label' => 'Docs', 'url' => '/docs'],
                ],
                'footer' => [],
            ],
            page: ['title' => $title, 'html' => $html, 'blocks' => [], 'wide' => true],
            items: [],
            user: $this->auth->currentUser(),
            csrf: Csrf::token(),
            routes: ['home' => '/', 'blog' => '/blog'],
            assets: ['css' => $css, 'js' => $js],
            themeSlug: $themeSlug,
        );

        return Response::html($this->themes->render($themeSlug, $layoutKey, $ctx), $status);
    }

    private function cartToken(): string
    {
        if (isset($_SESSION[self::CART_COOKIE]) && is_string($_SESSION[self::CART_COOKIE]) && strlen($_SESSION[self::CART_COOKIE]) >= 16) {
            return $_SESSION[self::CART_COOKIE];
        }
        $token = bin2hex(random_bytes(16));
        $_SESSION[self::CART_COOKIE] = $token;
        return $token;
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
