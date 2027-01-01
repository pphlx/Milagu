<?php

declare(strict_types=1);

namespace Milagu\Modules\Billing;

use Milagu\Core\Db\Database;
use RuntimeException;

/**
 * Isolated Billing repository (strictly owns billing_* tables; zero cross-module SQL joins).
 * All money uses integer cents; invoices use SHA-256 hashed access tokens.
 */
final class BillingRepository
{
    /** @var list<string> */
    public const CYCLES = ['monthly', 'yearly', 'one_time'];

    /** @var list<string> */
    public const TICKET_STATUSES = ['open', 'answered', 'closed'];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listPlans(bool $onlyActive = true): array
    {
        $sql = 'SELECT id, slug, name, description, price_cents, currency, billing_cycle, course_slug, active, created_at, updated_at FROM billing_plans';
        if ($onlyActive) {
            $sql .= ' WHERE active = 1';
        }
        $sql .= ' ORDER BY price_cents ASC, id ASC';
        return $this->db->fetchAll($sql);
    }

    /** @return array<string, mixed>|null */
    public function findPlanBySlug(string $slug): ?array
    {
        return $this->db->fetchOne(
            'SELECT id, slug, name, description, price_cents, currency, billing_cycle, course_slug, active FROM billing_plans WHERE slug = ?',
            [$slug]
        );
    }

    /** @param array<string, mixed> $data */
    public function savePlan(array $data): int
    {
        $slug = strtolower(trim((string) ($data['slug'] ?? '')));
        $name = trim((string) ($data['name'] ?? ''));
        if (preg_match('/^[a-z0-9][a-z0-9-]{1,120}$/', $slug) !== 1 || $name === '') {
            throw new RuntimeException('Valid plan slug and name are required.');
        }
        $desc = substr(trim((string) ($data['description'] ?? '')), 0, 500);
        $priceCents = max(0, (int) ($data['price_cents'] ?? 0));
        $currency = strtoupper(substr(trim((string) ($data['currency'] ?? 'USD')), 0, 3));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            $currency = 'USD';
        }
        $cycleRaw = (string) ($data['billing_cycle'] ?? 'monthly');
        $cycle = in_array($cycleRaw, self::CYCLES, true) ? $cycleRaw : 'monthly';
        $courseSlug = strtolower(trim((string) ($data['course_slug'] ?? '')));
        $active = !array_key_exists('active', $data) || !empty($data['active']) ? 1 : 0;
        $now = gmdate('c');

        $existing = $this->db->fetchOne('SELECT id FROM billing_plans WHERE slug = ?', [$slug]);
        if ($existing !== null) {
            $id = (int) $existing['id'];
            $this->db->execute(
                'UPDATE billing_plans SET name = ?, description = ?, price_cents = ?, currency = ?, billing_cycle = ?, course_slug = ?, active = ?, updated_at = ? WHERE id = ?',
                [$name, $desc, $priceCents, $currency, $cycle, $courseSlug, $active, $now, $id]
            );
            return $id;
        }
        $this->db->execute(
            'INSERT INTO billing_plans (slug, name, description, price_cents, currency, billing_cycle, course_slug, active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$slug, $name, $desc, $priceCents, $currency, $cycle, $courseSlug, $active, $now, $now]
        );
        return (int) $this->db->lastInsertId();
    }

    public function ensureClient(string $email, string $name = '', string $company = ''): int
    {
        $normalized = strtolower(trim($email));
        if (!filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Valid client email is required.');
        }
        $row = $this->db->fetchOne('SELECT id FROM billing_clients WHERE email = ?', [$normalized]);
        if ($row !== null) {
            return (int) $row['id'];
        }
        $safeName = $name !== '' ? substr(trim($name), 0, 160) : explode('@', $normalized)[0];
        $this->db->execute(
            'INSERT INTO billing_clients (email, name, company, status, created_at) VALUES (?, ?, ?, ?, ?)',
            [$normalized, $safeName, substr(trim($company), 0, 160), 'active', gmdate('c')]
        );
        return (int) $this->db->lastInsertId();
    }

    /** @return array{invoice: array<string, mixed>, accessToken: string, subscriptionId: int} */
    public function createSubscriptionInvoice(string $planSlug, string $email, string $name = '', string $company = ''): array
    {
        $plan = $this->findPlanBySlug($planSlug);
        if ($plan === null || (int) ($plan['active'] ?? 0) !== 1) {
            throw new RuntimeException('Plan not found or inactive.');
        }
        $clientId = $this->ensureClient($email, $name, $company);
        $now = gmdate('c');
        $periodEnd = match ((string) $plan['billing_cycle']) {
            'yearly' => gmdate('c', strtotime('+1 year')),
            'one_time' => null,
            default => gmdate('c', strtotime('+1 month')),
        };

        $this->db->execute(
            'INSERT INTO billing_subscriptions (client_id, plan_id, status, current_period_end, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$clientId, (int) $plan['id'], 'pending', $periodEnd, $now, $now]
        );
        $subId = (int) $this->db->lastInsertId();

        $inv = $this->createInvoice(
            clientId: $clientId,
            label: (string) $plan['name'] . ' (' . (string) $plan['billing_cycle'] . ')',
            amountCents: (int) $plan['price_cents'],
            currency: (string) $plan['currency'],
            planId: (int) $plan['id'],
            subscriptionId: $subId,
            courseSlug: (string) ($plan['course_slug'] ?? ''),
            sourceRef: 'sub:' . $subId,
        );

        return ['invoice' => $inv['invoice'], 'accessToken' => $inv['accessToken'], 'subscriptionId' => $subId];
    }

    /** @return array{invoice: array<string, mixed>, accessToken: string} */
    public function createInvoice(
        int $clientId,
        string $label,
        int $amountCents,
        string $currency = 'USD',
        ?int $planId = null,
        ?int $subscriptionId = null,
        string $courseSlug = '',
        string $sourceRef = '',
        string $status = 'unpaid',
    ): array {
        $invoiceNumber = 'INV-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $accessToken = bin2hex(random_bytes(16));
        $now = gmdate('c');
        $due = gmdate('Y-m-d', strtotime('+14 days'));
        $paidAt = $status === 'paid' ? $now : null;

        $this->db->execute(
            'INSERT INTO billing_invoices (invoice_number, access_token_hash, client_id, plan_id, subscription_id, label, amount_cents, currency, course_slug, source_ref, status, due_date, paid_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$invoiceNumber, hash('sha256', $accessToken), $clientId, $planId, $subscriptionId, substr(trim($label), 0, 255), max(0, $amountCents), strtoupper($currency), $courseSlug, substr($sourceRef, 0, 120), $status, $due, $paidAt, $now]
        );
        $inv = $this->db->fetchOne('SELECT * FROM billing_invoices WHERE invoice_number = ?', [$invoiceNumber]) ?? [];
        return ['invoice' => $inv, 'accessToken' => $accessToken];
    }

    /** @return array<string, mixed>|null */
    public function findInvoiceWithToken(string $invoiceNumber, string $accessToken): ?array
    {
        if ($invoiceNumber === '' || $accessToken === '') {
            return null;
        }
        $inv = $this->db->fetchOne(
            'SELECT i.*, c.email AS client_email, c.name AS client_name
             FROM billing_invoices i
             INNER JOIN billing_clients c ON c.id = i.client_id
             WHERE i.invoice_number = ?',
            [$invoiceNumber]
        );
        if ($inv === null || !hash_equals((string) ($inv['access_token_hash'] ?? ''), hash('sha256', $accessToken))) {
            return null;
        }
        return $inv;
    }

    /** @return array<string, mixed>|null */
    public function findInvoiceBySourceRef(string $sourceRef): ?array
    {
        if ($sourceRef === '') {
            return null;
        }
        return $this->db->fetchOne('SELECT * FROM billing_invoices WHERE source_ref = ?', [$sourceRef]);
    }

    /** @return array{invoice: array<string, mixed>|null, newlyPaid: bool, clientEmail: string} */
    public function markInvoicePaid(string $invoiceNumber): array
    {
        $inv = $this->db->fetchOne(
            'SELECT i.*, c.email AS client_email FROM billing_invoices i INNER JOIN billing_clients c ON c.id = i.client_id WHERE i.invoice_number = ?',
            [$invoiceNumber]
        );
        if ($inv === null) {
            return ['invoice' => null, 'newlyPaid' => false, 'clientEmail' => ''];
        }
        $email = (string) ($inv['client_email'] ?? '');
        if (($inv['status'] ?? '') === 'paid') {
            return ['invoice' => $inv, 'newlyPaid' => false, 'clientEmail' => $email];
        }
        $now = gmdate('c');
        $this->db->execute('UPDATE billing_invoices SET status = ?, paid_at = ? WHERE id = ?', ['paid', $now, (int) $inv['id']]);
        if (!empty($inv['subscription_id'])) {
            $this->db->execute('UPDATE billing_subscriptions SET status = ?, updated_at = ? WHERE id = ?', ['active', $now, (int) $inv['subscription_id']]);
        }
        $updated = $this->db->fetchOne('SELECT * FROM billing_invoices WHERE id = ?', [(int) $inv['id']]);
        return ['invoice' => $updated, 'newlyPaid' => true, 'clientEmail' => $email];
    }

    /** @return list<array<string, mixed>> */
    public function listInvoices(int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        return $this->db->fetchAll(
            "SELECT i.id, i.invoice_number, i.label, i.amount_cents, i.currency, i.course_slug, i.source_ref, i.status, i.due_date, i.paid_at, i.created_at,
                    c.email AS client_email, c.name AS client_name
             FROM billing_invoices i
             INNER JOIN billing_clients c ON c.id = i.client_id
             ORDER BY i.id DESC LIMIT {$limit}"
        );
    }

    /** @return array<string, mixed> */
    public function createTicket(string $email, string $subject, string $message, string $name = ''): array
    {
        $clientId = $this->ensureClient($email, $name);
        $subj = trim($subject);
        $msg = trim($message);
        if ($subj === '' || $msg === '') {
            throw new RuntimeException('Subject and message are required.');
        }
        $num = 'TKT-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $now = gmdate('c');
        $this->db->execute(
            'INSERT INTO billing_tickets (ticket_number, client_id, subject, message, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$num, $clientId, substr($subj, 0, 200), substr($msg, 0, 4000), 'open', $now, $now]
        );
        return $this->db->fetchOne('SELECT * FROM billing_tickets WHERE ticket_number = ?', [$num]) ?? [];
    }

    /** @return list<array<string, mixed>> */
    public function listTickets(int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        return $this->db->fetchAll(
            "SELECT t.id, t.ticket_number, t.subject, t.message, t.status, t.created_at, t.updated_at, c.email AS client_email, c.name AS client_name
             FROM billing_tickets t
             INNER JOIN billing_clients c ON c.id = t.client_id
             ORDER BY t.id DESC LIMIT {$limit}"
        );
    }

    public static function formatMoney(int $cents, string $currency = 'USD'): string
    {
        $amount = number_format($cents / 100, 2);
        return match (strtoupper($currency)) {
            'USD' => '$' . $amount,
            'EUR' => '€' . $amount,
            'GBP' => '£' . $amount,
            'INR' => '₹' . $amount,
            default => strtoupper($currency) . ' ' . $amount,
        };
    }
}
