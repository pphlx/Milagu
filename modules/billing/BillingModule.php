<?php

declare(strict_types=1);

namespace Milagu\Modules\Billing;

use Milagu\Core\Auth\Auth;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Contract\ViewContext;
use Milagu\Core\Events\EventBus;
use Milagu\Core\Http\Csrf;
use Milagu\Core\Http\Flash;
use Milagu\Core\Http\RateLimiter;
use Milagu\Core\Http\Request;
use Milagu\Core\Http\Response;
use Milagu\Core\Mail\MailMessage;
use Milagu\Core\Mail\MailRouter;
use Milagu\Core\Module\ModuleContext;
use Milagu\Core\Module\ModuleInterface;
use Milagu\Core\Support\AuditLog;

/**
 * Billing & Client Portal vertical module (Module Contract v1).
 * Owns strictly billing_* tables (optional DB_BILLING_DSN split),
 * listens to commerce.order.paid, emits billing.invoice.paid for LMS/provisioning,
 * and sends invoices via Core MailRouter 'billing' channel.
 */
final class BillingModule implements ModuleInterface
{
    /** @param list<string> $trustedProxies */
    public function __construct(
        private readonly BillingRepository $repo,
        private readonly Auth $auth,
        private readonly ThemeLoader $themes,
        private readonly EventBus $events,
        private readonly AuditLog $audit,
        private readonly RateLimiter $limiter,
        private readonly ?MailRouter $mail = null,
        private readonly array $trustedProxies = [],
    ) {
    }

    public static function fromContext(ModuleContext $context): self
    {
        return new self(
            repo: new BillingRepository($context->dbFor('billing')),
            auth: $context->auth,
            themes: $context->themes,
            events: $context->events,
            audit: $context->audit,
            limiter: $context->limiter,
            mail: $context->mail,
            trustedProxies: $context->trustedProxies,
        );
    }

    public function boot(ModuleContext $context): void
    {
        $r = $context->router;
        $r->get('/billing', fn (Request $req): Response => $this->renderPortal());
        $r->post('/billing/subscribe', fn (Request $req): Response => $this->handleSubscribe($req));
        $r->get('/billing/invoice/{number}', fn (Request $req): Response => $this->renderInvoice($req));
        $r->post('/billing/tickets', fn (Request $req): Response => $this->handleTicket($req));

        $r->get('/admin/billing', fn (Request $req): Response => $this->adminIndex($req));
        $r->post('/admin/billing/plans/save', fn (Request $req): Response => $this->handleAdminSavePlan($req));
        $r->post('/admin/billing/invoices/mark-paid', fn (Request $req): Response => $this->handleAdminMarkPaid($req));

        $r->get('/api/v1/agent/billing/plans', fn (Request $req): Response => $this->apiListPlans($req));
        $r->post('/api/v1/agent/billing/plans/save', fn (Request $req): Response => $this->apiSavePlan($req));
        $r->get('/api/v1/agent/billing/invoices', fn (Request $req): Response => $this->apiListInvoices($req));
        $r->post('/api/v1/agent/billing/invoices/mark-paid', fn (Request $req): Response => $this->apiMarkPaid($req));
        $r->get('/api/v1/agent/billing/tickets', fn (Request $req): Response => $this->apiListTickets($req));
    }

    /**
     * Records a paid receipt invoice when a Commerce order completes (zero cross-module SQL joins).
     *
     * @param array<string, mixed> $envelope
     */
    public function onCommerceOrderPaid(array $envelope): void
    {
        $payload = is_array($envelope['payload'] ?? null) ? $envelope['payload'] : [];
        $orderNumber = trim((string) ($payload['order_number'] ?? ''));
        $email = trim((string) ($payload['customer_email'] ?? ''));
        if ($orderNumber === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $sourceRef = 'commerce:' . $orderNumber;
        if ($this->repo->findInvoiceBySourceRef($sourceRef) !== null) {
            return;
        }
        $clientId = $this->repo->ensureClient($email);
        $this->repo->createInvoice(
            clientId: $clientId,
            label: 'Shop Order ' . $orderNumber,
            amountCents: (int) ($payload['total_cents'] ?? 0),
            currency: (string) ($payload['currency'] ?? 'USD'),
            sourceRef: $sourceRef,
            status: 'paid',
        );
    }

    private function renderPortal(): Response
    {
        $flash = Flash::consume();
        $notice = $flash !== null ? $flash['message'] : '';
        return $this->renderThemed('Billing Portal', BillingViews::portal($this->repo->listPlans(true), Csrf::token(), $notice));
    }

    private function handleSubscribe(Request $request): Response
    {
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        try {
            $res = $this->repo->createSubscriptionInvoice(
                (string) ($request->body['plan_slug'] ?? ''),
                (string) ($request->body['email'] ?? ''),
                (string) ($request->body['name'] ?? ''),
            );
            $inv = $res['invoice'];
            $num = (string) ($inv['invoice_number'] ?? '');
            $this->events->emit('billing.invoice.created', [
                'invoice_number' => $num,
                'customer_email' => (string) ($request->body['email'] ?? ''),
                'amount_cents' => (int) ($inv['amount_cents'] ?? 0),
            ], 'billing.created:' . $num);
            $this->mail?->send('billing', new MailMessage(
                to: (string) ($request->body['email'] ?? ''),
                subject: 'Invoice ' . $num,
                html: '<p>Your invoice <strong>' . htmlspecialchars($num, ENT_QUOTES, 'UTF-8') . '</strong> has been generated.</p>',
            ));
            return Response::redirect('/billing/invoice/' . rawurlencode($num) . '?token=' . rawurlencode($res['accessToken']));
        } catch (\Throwable $e) {
            Flash::set('success', $e->getMessage());
            return Response::redirect('/billing');
        }
    }

    private function renderInvoice(Request $request): Response
    {
        $inv = $this->repo->findInvoiceWithToken((string) ($request->params['number'] ?? ''), (string) ($request->query['token'] ?? ''));
        if ($inv === null) {
            return $this->renderThemed('Invoice Not Found', '<p>Invalid invoice number or access token.</p>', 404);
        }
        return $this->renderThemed('Invoice ' . $inv['invoice_number'], BillingViews::invoice($inv));
    }

    private function handleTicket(Request $request): Response
    {
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        if (trim((string) ($request->body['website'] ?? '')) !== '') {
            Flash::set('success', 'Support ticket received.');
            return Response::redirect('/billing');
        }
        try {
            $t = $this->repo->createTicket(
                (string) ($request->body['email'] ?? ''),
                (string) ($request->body['subject'] ?? ''),
                (string) ($request->body['message'] ?? ''),
                (string) ($request->body['name'] ?? ''),
            );
            Flash::set('success', 'Ticket created: ' . (string) ($t['ticket_number'] ?? ''));
        } catch (\Throwable $e) {
            Flash::set('success', $e->getMessage());
        }
        return Response::redirect('/billing');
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
        return Response::html(BillingViews::admin(
            $this->repo->listPlans(false),
            $this->repo->listInvoices(100),
            $this->repo->listTickets(100),
            Csrf::token(),
            $flash,
            $user,
            $flashType,
        ));
    }

    private function handleAdminSavePlan(Request $request): Response
    {
        $user = $this->requireAdmin($request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $priceRaw = str_replace(',', '', trim((string) ($request->body['price'] ?? '0')));
        $priceCents = is_numeric($priceRaw) ? (int) round(((float) $priceRaw) * 100) : 0;
        try {
            $this->repo->savePlan([
                'slug' => (string) ($request->body['slug'] ?? ''),
                'name' => (string) ($request->body['name'] ?? ''),
                'description' => (string) ($request->body['description'] ?? ''),
                'price_cents' => $priceCents,
                'billing_cycle' => (string) ($request->body['billing_cycle'] ?? 'monthly'),
                'course_slug' => (string) ($request->body['course_slug'] ?? ''),
            ]);
            $this->audit->record((string) $user['email'], 'billing.plan_saved', (string) ($request->body['slug'] ?? ''));
            Flash::set('success', 'Plan saved.');
        } catch (\Throwable $e) {
            Flash::set('error', $e->getMessage());
        }
        return Response::redirect('/admin/billing');
    }

    private function handleAdminMarkPaid(Request $request): Response
    {
        $user = $this->requireAdmin($request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $num = trim((string) ($request->body['invoice_number'] ?? ''));
        $res = $this->markPaidAndEmit($num);
        if ($res['invoice'] === null) {
            Flash::set('error', 'Invoice not found.');
        } else {
            $this->audit->record((string) $user['email'], 'billing.invoice_paid', $num);
            Flash::set('success', "Invoice {$num} marked paid.");
        }
        return Response::redirect('/admin/billing');
    }

    /** @return array{invoice: array<string, mixed>|null, newlyPaid: bool, clientEmail: string} */
    public function markPaidAndEmit(string $invoiceNumber): array
    {
        $res = $this->repo->markInvoicePaid($invoiceNumber);
        if ($res['newlyPaid'] && $res['invoice'] !== null) {
            $inv = $res['invoice'];
            $this->events->emit('billing.invoice.paid', [
                'invoice_number' => $invoiceNumber,
                'customer_email' => $res['clientEmail'],
                'amount_cents' => (int) ($inv['amount_cents'] ?? 0),
                'currency' => (string) ($inv['currency'] ?? 'USD'),
                'course_slug' => (string) ($inv['course_slug'] ?? ''),
            ], 'billing.paid:' . $invoiceNumber);
        }
        return $res;
    }

    private function apiListPlans(Request $request): Response
    {
        $agent = $this->requireScope($request, 'billing:read');
        return $agent instanceof Response ? $agent : Response::json(['plans' => $this->repo->listPlans(false)]);
    }

    private function apiSavePlan(Request $request): Response
    {
        $agent = $this->requireScope($request, 'billing:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        try {
            return Response::json(['ok' => true, 'id' => $this->repo->savePlan($request->body)], 201);
        } catch (\Throwable $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
    }

    private function apiListInvoices(Request $request): Response
    {
        $agent = $this->requireScope($request, 'billing:read');
        return $agent instanceof Response ? $agent : Response::json(['invoices' => $this->repo->listInvoices(100)]);
    }

    private function apiMarkPaid(Request $request): Response
    {
        $agent = $this->requireScope($request, 'billing:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        $res = $this->markPaidAndEmit(trim((string) ($request->body['invoice_number'] ?? '')));
        return $res['invoice'] === null ? Response::json(['error' => 'Invoice not found.'], 404) : Response::json(['ok' => true, 'invoice' => $res['invoice']]);
    }

    private function apiListTickets(Request $request): Response
    {
        $agent = $this->requireScope($request, 'billing:read');
        return $agent instanceof Response ? $agent : Response::json(['tickets' => $this->repo->listTickets(100)]);
    }

    private function renderThemed(string $title, string $html, int $status = 200): Response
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
            site: ['name' => 'Milagu', 'tagline' => 'Billing', 'version' => '1.0.0', 'newsletter_enabled' => false],
            tokens: $this->themes->resolveTokens($themeSlug),
            menus: [
                'header' => [
                    ['label' => 'Home', 'url' => '/'],
                    ['label' => 'Billing', 'url' => '/billing'],
                    ['label' => 'Shop', 'url' => '/shop'],
                    ['label' => 'Courses', 'url' => '/courses'],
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
        return Response::html($this->themes->render($themeSlug, 'portal', $ctx), $status);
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
