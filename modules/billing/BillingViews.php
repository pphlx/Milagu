<?php

declare(strict_types=1);

namespace Milagu\Modules\Billing;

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
     * @param list<array<string, mixed>> $plans
     * @param list<array<string, mixed>> $invoices
     * @param list<array<string, mixed>> $tickets
     */
    public static function admin(array $plans, array $invoices, array $tickets, string $csrf, string $flash = ''): string
    {
        $out = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Billing · Milagu Admin</title>'
            . '<link rel="stylesheet" href="/admin-assets/admin.css"></head><body style="margin:0;background:#f8fafc;color:#0f172a;font-family:ui-sans-serif,-apple-system,Segoe UI,Roboto,sans-serif">'
            . '<div style="max-width:1120px;margin:0 auto;padding:28px 24px">'
            . '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:24px">'
            . '<div><h1 style="margin:0;font-size:24px">Billing &amp; Client Portal</h1><p style="margin:4px 0 0;color:#64748b;font-size:14px">Isolated <code>billing_*</code> module · optional <code>DB_BILLING_DSN</code> split · emits <code>billing.invoice.paid</code></p></div>'
            . '<div style="display:flex;gap:10px"><a href="/billing" target="_blank" rel="noopener" style="padding:8px 14px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;text-decoration:none;color:#0f172a;font-size:13.5px;font-weight:600">View Portal &nearr;</a>'
            . '<a href="/admin" style="padding:8px 14px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;text-decoration:none;color:#0f172a;font-size:13.5px;font-weight:600">&larr; Dashboard</a></div></div>';

        if ($flash !== '') {
            $out .= '<div style="padding:12px 16px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;margin-bottom:20px;font-size:14px">' . self::e($flash) . '</div>';
        }

        $out .= '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:20px;margin-bottom:22px">'
            . '<h2 style="margin:0 0 14px;font-size:16px">Create / Update Plan</h2>'
            . '<form method="post" action="/admin/billing/plans/save" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input name="name" placeholder="Plan name" required style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<input name="slug" placeholder="plan-slug" required style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<input name="price" placeholder="Price (e.g. 29.00)" required style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<select name="billing_cycle" style="height:36px;padding:0 8px;border:1px solid #cbd5e1;border-radius:8px"><option value="monthly">Monthly</option><option value="yearly">Yearly</option><option value="one_time">One-time</option></select>'
            . '<input name="course_slug" placeholder="LMS course slug (optional)" style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<input name="description" placeholder="Short description" style="grid-column:1/-1;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<button type="submit" style="height:38px;border-radius:8px;border:0;background:#0f172a;color:#fff;font-weight:600;cursor:pointer">Save Plan</button>'
            . '</form></div>';

        $out .= '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:20px;margin-bottom:22px">'
            . '<h2 style="margin:0 0 12px;font-size:16px">Invoices (' . count($invoices) . ')</h2>'
            . '<table style="width:100%;border-collapse:collapse;font-size:14px"><thead><tr style="border-bottom:1px solid #e2e8f0;text-align:left"><th>Invoice</th><th>Client</th><th>Item</th><th>Amount</th><th>Status</th><th></th></tr></thead><tbody>';
        foreach ($invoices as $inv) {
            $out .= '<tr style="border-bottom:1px solid #f1f5f9"><td style="padding:10px 0"><code>' . self::e($inv['invoice_number']) . '</code></td>'
                . '<td>' . self::e($inv['client_email']) . '</td>'
                . '<td>' . self::e($inv['label']) . '</td>'
                . '<td><strong>' . self::e(BillingRepository::formatMoney((int) $inv['amount_cents'], (string) $inv['currency'])) . '</strong></td>'
                . '<td>' . self::e($inv['status']) . '</td>'
                . '<td style="text-align:right">';
            if (($inv['status'] ?? '') !== 'paid') {
                $out .= '<form method="post" action="/admin/billing/invoices/mark-paid"><input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="invoice_number" value="' . self::e($inv['invoice_number']) . '"><button type="submit" style="height:30px;padding:0 10px;border:0;border-radius:6px;background:#047857;color:#fff;font-size:12px;font-weight:600;cursor:pointer">Mark Paid</button></form>';
            }
            $out .= '</td></tr>';
        }
        $out .= '</tbody></table></div>';

        $out .= '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:20px">'
            . '<h2 style="margin:0 0 12px;font-size:16px">Support Tickets (' . count($tickets) . ')</h2>'
            . '<table style="width:100%;border-collapse:collapse;font-size:14px"><thead><tr style="border-bottom:1px solid #e2e8f0;text-align:left"><th>Ticket</th><th>Client</th><th>Subject</th><th>Status</th></tr></thead><tbody>';
        foreach ($tickets as $t) {
            $out .= '<tr style="border-bottom:1px solid #f1f5f9"><td style="padding:10px 0"><code>' . self::e($t['ticket_number']) . '</code></td>'
                . '<td>' . self::e($t['client_email']) . '</td>'
                . '<td>' . self::e($t['subject']) . '</td>'
                . '<td>' . self::e($t['status']) . '</td></tr>';
        }
        return $out . '</tbody></table></div></div></body></html>';
    }
}
