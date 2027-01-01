<?php

declare(strict_types=1);

namespace Milagu\Modules\Billing;

use Milagu\Core\Module\AdminShell;

/**
 * Presentation helpers for public Billing portal & native Admin Billing console.
 * Strict CSP: zero inline JS or event handlers.
 */
final class BillingViews
{
    private static function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param list<array<string, mixed>> $plans */
    public static function portal(array $plans, string $csrf, string $notice = ''): string
    {
        $html = '<style>
.mb-wrap{max-width:1280px;margin:0 auto;padding:4px 0 48px;font-family:Inter,ui-sans-serif,-apple-system,Segoe UI,Roboto,sans-serif;color:#0f172a}
.mb-head{text-align:center;max-width:680px;margin:0 auto 32px}
.mb-eyebrow{display:inline-flex;padding:4px 12px;border-radius:999px;background:#fff7ed;border:1px solid #fed7aa;color:#c2410c;font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;margin-bottom:12px}
.mb-head h1{margin:0 0 10px;font-size:34px;letter-spacing:-.025em;line-height:1.15}
.mb-head p{margin:0;color:#475569;font-size:15.5px;line-height:1.55}
.mb-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(290px,1fr));gap:22px;align-items:stretch;margin-bottom:44px}
.mb-plan{position:relative;display:flex;flex-direction:column;border:1px solid #e2e8f0;border-radius:18px;padding:28px;background:#fff;box-shadow:0 8px 26px -20px rgba(15,23,42,.35)}
.mb-plan.featured{border:2px solid #0f172a;box-shadow:0 24px 48px -28px rgba(15,23,42,.45)}
.mb-pop{position:absolute;top:-12px;right:22px;background:#0f172a;color:#fff;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;padding:4px 11px;border-radius:999px}
.mb-plan h3{margin:0 0 8px;font-size:20px;font-weight:800}
.mb-price{margin:0 0 10px;font-size:34px;font-weight:800;letter-spacing:-.03em}
.mb-price span{font-size:14px;font-weight:500;color:#64748b}
.mb-desc{margin:0 0 18px;font-size:14px;color:#475569;line-height:1.55}
.mb-feats{list-style:none;padding:0;margin:0 0 22px;display:grid;gap:9px;font-size:13.5px;color:#334155;flex:1}
.mb-feats li::before{content:"\2713  ";color:#059669;font-weight:800}
.mb-form{display:grid;gap:9px;margin-top:auto}
.mb-inp{height:39px;padding:0 12px;border:1px solid #cbd5e1;border-radius:9px;font-size:13.5px;width:100%}
.mb-btn{height:42px;border:0;border-radius:9px;background:#0f172a;color:#fff;font-weight:700;font-size:14px;cursor:pointer}
.mb-plan.featured .mb-btn{background:#c2410c}
.mb-support{display:grid;grid-template-columns:1fr 1.25fr;gap:28px;border:1px solid #e2e8f0;border-radius:18px;padding:32px;background:#f8fafc;align-items:start}
@media(max-width:860px){.mb-support{grid-template-columns:1fr}}
</style><div class="mb-wrap">';

        if ($notice !== '') {
            $html .= '<p style="padding:12px 16px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:14px;margin:0 0 20px">' . self::e($notice) . '</p>';
        }
        $html .= '<div class="mb-head"><span class="mb-eyebrow">Billing &amp; Client Portal</span><h1>Simple, transparent plans</h1><p>Generate instant invoices with hashed token links, auto-provision courses &amp; streams via EventBus, and manage support tickets in one place.</p></div>';

        if ($plans === []) {
            $html .= '<p style="text-align:center">No billing plans are published yet. Add plans in <code>/admin/billing</code> or via the Agent API.</p>';
        } else {
            $html .= '<div class="mb-grid">';
            foreach ($plans as $idx => $p) {
                $isFeatured = count($plans) >= 2 && $idx === 1;
                $price = BillingRepository::formatMoney((int) $p['price_cents'], (string) ($p['currency'] ?? 'USD'));
                $html .= '<div class="mb-plan' . ($isFeatured ? ' featured' : '') . '">'
                    . ($isFeatured ? '<span class="mb-pop">Most Popular</span>' : '')
                    . '<h3>' . self::e($p['name']) . '</h3>'
                    . '<p class="mb-price">' . self::e($price) . ' <span>/ ' . self::e($p['billing_cycle']) . '</span></p>'
                    . '<p class="mb-desc">' . self::e($p['description'] ?? '') . '</p>'
                    . '<ul class="mb-feats"><li>Isolated billing invoice history</li><li>Instant signed receipt link</li><li>Auto-provisioning via EventBus</li>'
                    . (!empty($p['course_slug']) ? '<li>Includes LMS track access</li>' : '<li>Direct ticket portal access</li>')
                    . '</ul>'
                    . '<form class="mb-form" method="post" action="/billing/subscribe">'
                    . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                    . '<input type="hidden" name="plan_slug" value="' . self::e($p['slug']) . '">'
                    . '<input class="mb-inp" type="text" name="name" placeholder="Your name" required>'
                    . '<input class="mb-inp" type="email" name="email" placeholder="you@example.com" required>'
                    . '<button class="mb-btn" type="submit">Subscribe &amp; Get Invoice</button>'
                    . '</form></div>';
            }
            $html .= '</div>';
        }

        $html .= '<section class="mb-support"><div>'
            . '<h2 style="margin:0 0 10px;font-size:24px;letter-spacing:-.02em">Need help or a custom quote?</h2>'
            . '<p style="margin:0 0 18px;color:#475569;font-size:14.5px;line-height:1.6">Every plan includes a direct support portal backed by Milagu&rsquo;s isolated <code style="font-size:13px">billing_*</code> ticket engine with honeypot spam protection.</p>'
            . '<ul style="list-style:none;padding:0;margin:0;display:grid;gap:8px;font-size:13.5px;color:#334155"><li>&#10003; Instant ticket reference number</li><li>&#10003; Managed inside <code style="font-size:12.5px">/admin/billing</code></li><li>&#10003; Optional separate <code style="font-size:12.5px">DB_BILLING_DSN</code> database</li></ul>'
            . '</div>'
            . '<form method="post" action="/billing/tickets" style="display:grid;gap:11px;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:22px">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;width:1px;height:1px" aria-hidden="true">'
            . '<input class="mb-inp" type="text" name="name" placeholder="Your name" required>'
            . '<input class="mb-inp" type="email" name="email" placeholder="you@example.com" required>'
            . '<input class="mb-inp" type="text" name="subject" placeholder="Subject" required>'
            . '<textarea name="message" rows="4" placeholder="How can we help?" required style="padding:10px 12px;border:1px solid #cbd5e1;border-radius:9px;font-size:13.5px;font-family:inherit"></textarea>'
            . '<button type="submit" style="height:42px;border:0;border-radius:9px;background:#c2410c;color:#fff;font-weight:700;font-size:14px;cursor:pointer">Submit Ticket</button>'
            . '</form></section></div>';

        return $html;
    }

    /** @param array<string, mixed> $inv */
    public static function invoice(array $inv): string
    {
        $amount = BillingRepository::formatMoney((int) $inv['amount_cents'], (string) ($inv['currency'] ?? 'USD'));
        $statusColor = ($inv['status'] ?? '') === 'paid' ? '#047857' : '#b45309';
        return '<div style="border:1px solid #e2e8f0;border-radius:14px;padding:28px;background:#fff">'
            . '<p style="margin:0 0 8px"><strong>Invoice:</strong> <code>' . self::e($inv['invoice_number']) . '</code></p>'
            . '<p style="margin:0 0 8px"><strong>Status:</strong> <span style="font-weight:700;color:' . $statusColor . '">' . self::e(strtoupper((string) $inv['status'])) . '</span></p>'
            . '<p style="margin:0 0 8px"><strong>Client:</strong> ' . self::e($inv['client_name']) . ' (' . self::e($inv['client_email']) . ')</p>'
            . '<p style="margin:0 0 8px"><strong>Item:</strong> ' . self::e($inv['label']) . '</p>'
            . '<p style="margin:0 0 8px"><strong>Due Date:</strong> ' . self::e($inv['due_date']) . '</p>'
            . '<p style="font-size:22px;font-weight:800;margin:18px 0 0">Total: ' . self::e($amount) . '</p>'
            . '</div><p><a href="/billing">&larr; Back to Billing Portal</a></p>';
    }

    /**
     * Native Admin Billing screen wrapped in shared AdminShell (zero inline JS / event handlers).
     *
     * @param list<array<string, mixed>> $plans
     * @param list<array<string, mixed>> $invoices
     * @param list<array<string, mixed>> $tickets
     * @param array<string, mixed>|null $user
     */
    public static function admin(array $plans, array $invoices, array $tickets, string $csrf, string $flash = '', ?array $user = null, string $flashType = 'success'): string
    {
        $body = '<div class="mlg-page-head">'
            . '<div><h1 class="mlg-page-title">Billing &amp; Client Portal</h1><p class="mlg-page-desc">Isolated <code class="inline">billing_*</code> module &middot; optional <code class="inline">DB_BILLING_DSN</code> split &middot; emits <code class="inline">billing.invoice.paid</code></p></div>'
            . '<div class="mlg-head-actions"><a class="mlg-btn mlg-btn-secondary" href="/billing" target="_blank" rel="noopener">View Portal &nearr;</a></div></div>';

        $body .= '<div class="mlg-card">'
            . '<div class="mlg-card-head"><h2 class="mlg-card-title">Create / Update Plan</h2></div>'
            . '<form method="post" action="/admin/billing/plans/save" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input class="mlg-input" name="name" placeholder="Plan name" required>'
            . '<input class="mlg-input" name="slug" placeholder="plan-slug" required>'
            . '<input class="mlg-input" name="price" placeholder="Price (e.g. 29.00)" required>'
            . '<select class="mlg-select" name="billing_cycle"><option value="monthly">Monthly</option><option value="yearly">Yearly</option><option value="one_time">One-time</option></select>'
            . '<input class="mlg-input" name="course_slug" placeholder="LMS course slug (optional)">'
            . '<input class="mlg-input" name="description" placeholder="Short description" style="grid-column:1/-1">'
            . '<div><button class="mlg-btn mlg-btn-primary" type="submit">Save Plan</button></div>'
            . '</form></div>';

        $body .= '<div class="mlg-card">'
            . '<div class="mlg-card-head"><h2 class="mlg-card-title">Invoices (' . count($invoices) . ')</h2></div>'
            . '<div class="mlg-table-wrap"><table class="mlg-table"><thead><tr><th>Invoice</th><th>Client</th><th>Item</th><th>Amount</th><th>Status</th><th></th></tr></thead><tbody>';
        if ($invoices === []) {
            $body .= '<tr><td colspan="6" class="mlg-empty">No invoices yet.</td></tr>';
        }
        foreach ($invoices as $inv) {
            $badge = ($inv['status'] ?? '') === 'paid' ? 'emerald' : 'amber';
            $body .= '<tr><td><code class="inline">' . self::e($inv['invoice_number']) . '</code></td>'
                . '<td>' . self::e($inv['client_email']) . '</td>'
                . '<td>' . self::e($inv['label']) . '</td>'
                . '<td class="mlg-table-primary">' . self::e(BillingRepository::formatMoney((int) $inv['amount_cents'], (string) $inv['currency'])) . '</td>'
                . '<td><span class="mlg-badge ' . $badge . '">' . self::e($inv['status']) . '</span></td>'
                . '<td style="text-align:right">';
            if (($inv['status'] ?? '') !== 'paid') {
                $body .= '<form method="post" action="/admin/billing/invoices/mark-paid"><input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="invoice_number" value="' . self::e($inv['invoice_number']) . '"><button class="mlg-btn mlg-btn-primary mlg-btn-sm" type="submit">Mark Paid</button></form>';
            }
            $body .= '</td></tr>';
        }
        $body .= '</tbody></table></div></div>';

        $body .= '<div class="mlg-card">'
            . '<div class="mlg-card-head"><h2 class="mlg-card-title">Support Tickets (' . count($tickets) . ')</h2></div>'
            . '<div class="mlg-table-wrap"><table class="mlg-table"><thead><tr><th>Ticket</th><th>Client</th><th>Subject</th><th>Status</th></tr></thead><tbody>';
        if ($tickets === []) {
            $body .= '<tr><td colspan="4" class="mlg-empty">No support tickets yet.</td></tr>';
        }
        foreach ($tickets as $t) {
            $body .= '<tr><td><code class="inline">' . self::e($t['ticket_number']) . '</code></td>'
                . '<td>' . self::e($t['client_email']) . '</td>'
                . '<td class="mlg-table-primary">' . self::e($t['subject']) . '</td>'
                . '<td><span class="mlg-badge slate">' . self::e($t['status']) . '</span></td></tr>';
        }
        $body .= '</tbody></table></div></div>';

        return AdminShell::render('Billing', 'billing', $body, $csrf, $flash, $user, $flashType);
    }
}
