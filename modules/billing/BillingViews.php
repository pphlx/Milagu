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
        $html = '';
        if ($notice !== '') {
            $html .= '<p style="padding:12px 16px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:14px">' . self::e($notice) . '</p>';
        }
        $html .= '<h2>Plans</h2>';
        if ($plans === []) {
            $html .= '<p>No billing plans are published yet. Add plans in <code>/admin/billing</code> or via the Agent API.</p>';
        } else {
            $html .= '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:18px;margin:16px 0 32px">';
            foreach ($plans as $p) {
                $price = BillingRepository::formatMoney((int) $p['price_cents'], (string) ($p['currency'] ?? 'USD'));
                $html .= '<div style="border:1px solid #e2e8f0;border-radius:12px;padding:20px;background:#fff">'
                    . '<h3 style="margin:0 0 6px">' . self::e($p['name']) . '</h3>'
                    . '<p style="margin:0 0 10px;font-size:22px;font-weight:800">' . self::e($price) . ' <span style="font-size:13px;font-weight:500;color:#64748b">/ ' . self::e($p['billing_cycle']) . '</span></p>'
                    . '<p style="margin:0 0 14px;font-size:14px;color:#475569">' . self::e($p['description'] ?? '') . '</p>'
                    . '<form method="post" action="/billing/subscribe" style="display:grid;gap:8px">'
                    . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                    . '<input type="hidden" name="plan_slug" value="' . self::e($p['slug']) . '">'
                    . '<input type="text" name="name" placeholder="Your name" required style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
                    . '<input type="email" name="email" placeholder="you@example.com" required style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
                    . '<button type="submit" style="height:38px;border:0;border-radius:8px;background:#0f172a;color:#fff;font-weight:600;cursor:pointer">Subscribe &amp; Get Invoice</button>'
                    . '</form></div>';
            }
            $html .= '</div>';
        }

        $html .= '<hr style="border:0;border-top:1px solid #e2e8f0;margin:28px 0">'
            . '<h2>Open a Support Ticket</h2>'
            . '<form method="post" action="/billing/tickets" style="display:grid;gap:12px;max-width:520px">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;width:1px;height:1px" aria-hidden="true">'
            . '<input type="text" name="name" placeholder="Your name" required style="height:38px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<input type="email" name="email" placeholder="you@example.com" required style="height:38px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<input type="text" name="subject" placeholder="Subject" required style="height:38px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<textarea name="message" rows="4" placeholder="How can we help?" required style="padding:10px;border:1px solid #cbd5e1;border-radius:8px"></textarea>'
            . '<button type="submit" style="height:40px;border:0;border-radius:8px;background:#c2410c;color:#fff;font-weight:700;cursor:pointer">Submit Ticket</button>'
            . '</form>';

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
