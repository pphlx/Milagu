<?php

declare(strict_types=1);

namespace Milagu\Modules\Commerce;

use Milagu\Core\Db\Database;
use RuntimeException;

/**
 * Isolated commerce data repository (strictly owns commerce_* tables only;
 * zero joins against cms_* or other module tables).
 * All money uses integer cents to eliminate floating-point rounding bugs.
 */
final class CommerceRepository
{
    /** @var list<string> */
    public const ORDER_STATUSES = ['pending_payment', 'paid', 'fulfilled', 'cancelled', 'refunded'];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listProducts(?string $status = 'active', int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        if ($status !== null && $status !== '') {
            return $this->db->fetchAll(
                "SELECT id, slug, sku, title, summary, description_md, price_cents, currency, stock_qty, track_stock, product_type, status, created_at, updated_at
                 FROM commerce_products WHERE status = ? ORDER BY id DESC LIMIT {$limit}",
                [$status]
            );
        }
        return $this->db->fetchAll(
            "SELECT id, slug, sku, title, summary, description_md, price_cents, currency, stock_qty, track_stock, product_type, status, created_at, updated_at
             FROM commerce_products ORDER BY id DESC LIMIT {$limit}"
        );
    }

    /** @return array<string, mixed>|null */
    public function findProductBySlug(string $slug, bool $includeInactive = false): ?array
    {
        $sql = 'SELECT id, slug, sku, title, summary, description_md, price_cents, currency, stock_qty, track_stock, product_type, status, created_at, updated_at
                FROM commerce_products WHERE slug = ?';
        if (!$includeInactive) {
            $sql .= " AND status = 'active'";
        }
        $row = $this->db->fetchOne($sql, [$slug]);
        if ($row === null) {
            return null;
        }
        $row['variants'] = $this->db->fetchAll(
            'SELECT id, product_id, label, sku, price_delta_cents, stock_qty FROM commerce_variants WHERE product_id = ? ORDER BY id ASC',
            [(int) $row['id']]
        );
        return $row;
    }

    /** @param array<string, mixed> $data */
    public function saveProduct(array $data): int
    {
        $slug = strtolower(trim((string) ($data['slug'] ?? '')));
        $title = trim((string) ($data['title'] ?? ''));
        if (preg_match('/^[a-z0-9][a-z0-9-]{1,120}$/', $slug) !== 1 || $title === '') {
            throw new RuntimeException('Valid product slug and title are required.');
        }

        $sku = substr(trim((string) ($data['sku'] ?? '')), 0, 64);
        $summary = substr(trim((string) ($data['summary'] ?? '')), 0, 500);
        $descriptionMd = (string) ($data['description_md'] ?? '');
        $priceCents = max(0, (int) ($data['price_cents'] ?? 0));
        $currency = strtoupper(substr(trim((string) ($data['currency'] ?? 'USD')), 0, 3));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            $currency = 'USD';
        }
        $stockQty = max(0, (int) ($data['stock_qty'] ?? 0));
        $trackStock = !empty($data['track_stock']) ? 1 : 0;
        $productTypeRaw = (string) ($data['product_type'] ?? 'physical');
        $productType = in_array($productTypeRaw, ['physical', 'digital'], true) ? $productTypeRaw : 'physical';
        $statusRaw = (string) ($data['status'] ?? 'active');
        $status = in_array($statusRaw, ['active', 'draft', 'archived'], true) ? $statusRaw : 'active';

        $now = gmdate('c');
        $existing = $this->db->fetchOne('SELECT id FROM commerce_products WHERE slug = ?', [$slug]);
        if ($existing !== null) {
            $id = (int) $existing['id'];
            $this->db->execute(
                'UPDATE commerce_products
                 SET sku = ?, title = ?, summary = ?, description_md = ?, price_cents = ?, currency = ?, stock_qty = ?, track_stock = ?, product_type = ?, status = ?, updated_at = ?
                 WHERE id = ?',
                [$sku, $title, $summary, $descriptionMd, $priceCents, $currency, $stockQty, $trackStock, $productType, $status, $now, $id]
            );
            return $id;
        }

        $this->db->execute(
            'INSERT INTO commerce_products (slug, sku, title, summary, description_md, price_cents, currency, stock_qty, track_stock, product_type, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$slug, $sku, $title, $summary, $descriptionMd, $priceCents, $currency, $stockQty, $trackStock, $productType, $status, $now, $now]
        );
        return (int) $this->db->lastInsertId();
    }

    public function deleteProduct(int $id): bool
    {
        $this->db->execute('DELETE FROM commerce_variants WHERE product_id = ?', [$id]);
        return $this->db->execute('DELETE FROM commerce_products WHERE id = ?', [$id]) > 0;
    }

    public function addToCart(string $cartToken, string $productSlug, int $qty = 1, ?int $variantId = null): void
    {
        $qty = max(1, min(99, $qty));
        $product = $this->findProductBySlug($productSlug, false);
        if ($product === null) {
            throw new RuntimeException('Product not found.');
        }

        $cartId = $this->ensureCart($cartToken, (string) $product['currency']);
        $pid = (int) $product['id'];
        $vid = null;
        if ($variantId !== null && $variantId > 0) {
            $vRow = $this->db->fetchOne('SELECT id FROM commerce_variants WHERE id = ? AND product_id = ?', [$variantId, $pid]);
            if ($vRow !== null) {
                $vid = (int) $vRow['id'];
            }
        }

        if ($vid === null) {
            $existing = $this->db->fetchOne(
                'SELECT id, qty FROM commerce_cart_items WHERE cart_id = ? AND product_id = ? AND variant_id IS NULL',
                [$cartId, $pid]
            );
        } else {
            $existing = $this->db->fetchOne(
                'SELECT id, qty FROM commerce_cart_items WHERE cart_id = ? AND product_id = ? AND variant_id = ?',
                [$cartId, $pid, $vid]
            );
        }

        if ($existing !== null) {
            $newQty = min(99, (int) $existing['qty'] + $qty);
            $this->db->execute('UPDATE commerce_cart_items SET qty = ? WHERE id = ?', [$newQty, (int) $existing['id']]);
        } else {
            $this->db->execute(
                'INSERT INTO commerce_cart_items (cart_id, product_id, variant_id, qty, created_at) VALUES (?, ?, ?, ?, ?)',
                [$cartId, $pid, $vid, $qty, gmdate('c')]
            );
        }
        $this->db->execute('UPDATE commerce_carts SET updated_at = ? WHERE id = ?', [gmdate('c'), $cartId]);
    }

    public function updateCartItemQty(string $cartToken, int $cartItemId, int $qty): void
    {
        $cart = $this->db->fetchOne('SELECT id FROM commerce_carts WHERE cart_token = ?', [$cartToken]);
        if ($cart === null) {
            return;
        }
        $cartId = (int) $cart['id'];
        if ($qty <= 0) {
            $this->db->execute('DELETE FROM commerce_cart_items WHERE id = ? AND cart_id = ?', [$cartItemId, $cartId]);
        } else {
            $qty = min(99, $qty);
            $this->db->execute('UPDATE commerce_cart_items SET qty = ? WHERE id = ? AND cart_id = ?', [$qty, $cartItemId, $cartId]);
        }
        $this->db->execute('UPDATE commerce_carts SET updated_at = ? WHERE id = ?', [gmdate('c'), $cartId]);
    }

    public function removeCartItem(string $cartToken, int $cartItemId): void
    {
        $cart = $this->db->fetchOne('SELECT id FROM commerce_carts WHERE cart_token = ?', [$cartToken]);
        if ($cart === null) {
            return;
        }
        $this->db->execute(
            'DELETE FROM commerce_cart_items WHERE id = ? AND cart_id = ?',
            [$cartItemId, (int) $cart['id']]
        );
    }

    /** @return array{items: list<array<string, mixed>>, subtotal_cents: int, currency: string} */
    public function getCart(string $cartToken): array
    {
        $cart = $this->db->fetchOne('SELECT id, currency FROM commerce_carts WHERE cart_token = ?', [$cartToken]);
        if ($cart === null) {
            return ['items' => [], 'subtotal_cents' => 0, 'currency' => 'USD'];
        }
        $rows = $this->db->fetchAll(
            "SELECT ci.id, ci.product_id, ci.variant_id, ci.qty,
                    p.slug, p.sku, p.title, p.price_cents, p.currency, p.stock_qty, p.track_stock, p.product_type, p.status,
                    v.label AS variant_label, v.price_delta_cents
             FROM commerce_cart_items ci
             INNER JOIN commerce_products p ON p.id = ci.product_id
             LEFT JOIN commerce_variants v ON v.id = ci.variant_id
             WHERE ci.cart_id = ?
             ORDER BY ci.id ASC",
            [(int) $cart['id']]
        );

        $subtotal = 0;
        $currency = (string) ($cart['currency'] ?? 'USD');
        foreach ($rows as &$r) {
            $unit = max(0, (int) $r['price_cents'] + (int) ($r['price_delta_cents'] ?? 0));
            $line = $unit * (int) $r['qty'];
            $r['unit_price_cents'] = $unit;
            $r['line_total_cents'] = $line;
            $subtotal += $line;
            $currency = (string) ($r['currency'] ?? $currency);
        }

        return [
            'items' => $rows,
            'subtotal_cents' => $subtotal,
            'currency' => $currency,
        ];
    }

    /**
     * Atomically creates an order from the current cart, decrements tracked stock,
     * calculates all totals server-side, and clears the cart.
     *
     * @return array{order: array<string, mixed>, items: list<array<string, mixed>>, accessToken: string}
     */
    public function placeOrder(
        string $cartToken,
        string $customerName,
        string $customerEmail,
        string $shippingAddress,
        PaymentAdapterInterface $adapter,
        int $taxCents = 0,
        int $shippingCents = 0,
    ): array {
        $name = trim($customerName);
        $email = trim($customerEmail);
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Valid customer name and email are required.');
        }

        return $this->db->transaction(function (Database $db) use ($cartToken, $name, $email, $shippingAddress, $adapter, $taxCents, $shippingCents): array {
            $cart = $this->getCart($cartToken);
            if ($cart['items'] === []) {
                throw new RuntimeException('Your cart is empty.');
            }

            // Re-verify active status and atomically decrement stock for tracked physical/limited products.
            foreach ($cart['items'] as $ci) {
                if (($ci['status'] ?? '') !== 'active') {
                    throw new RuntimeException("Product '{$ci['title']}' is no longer available.");
                }
                if ((int) ($ci['track_stock'] ?? 0) === 1) {
                    $qty = (int) $ci['qty'];
                    $affected = $db->execute(
                        'UPDATE commerce_products SET stock_qty = stock_qty - ?, updated_at = ? WHERE id = ? AND stock_qty >= ?',
                        [$qty, gmdate('c'), (int) $ci['product_id'], $qty]
                    );
                    if ($affected === 0) {
                        throw new RuntimeException("Insufficient stock for '{$ci['title']}'.");
                    }
                }
            }

            $subtotal = (int) $cart['subtotal_cents'];
            $tax = max(0, $taxCents);
            $shipping = max(0, $shippingCents);
            $total = $subtotal + $tax + $shipping;

            $orderNumber = 'ORD-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $accessToken = bin2hex(random_bytes(16));
            $accessHash = hash('sha256', $accessToken);
            $now = gmdate('c');

            $db->execute(
                'INSERT INTO commerce_orders (order_number, access_token_hash, customer_name, customer_email, shipping_address, currency, subtotal_cents, tax_cents, shipping_cents, total_cents, status, payment_adapter, payment_ref, paid_at, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?)',
                [$orderNumber, $accessHash, substr($name, 0, 160), substr($email, 0, 191), substr(trim($shippingAddress), 0, 1000), (string) $cart['currency'], $subtotal, $tax, $shipping, $total, 'pending_payment', $adapter->id(), '', $now, $now]
            );
            $orderId = (int) $db->lastInsertId();

            $orderItems = [];
            foreach ($cart['items'] as $ci) {
                $title = (string) $ci['title'];
                if (!empty($ci['variant_label'])) {
                    $title .= ' (' . (string) $ci['variant_label'] . ')';
                }
                $db->execute(
                    'INSERT INTO commerce_order_items (order_id, product_id, variant_id, title, sku, unit_price_cents, qty, line_total_cents)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$orderId, (int) $ci['product_id'], $ci['variant_id'], $title, (string) ($ci['sku'] ?? ''), (int) $ci['unit_price_cents'], (int) $ci['qty'], (int) $ci['line_total_cents']]
                );
                $orderItems[] = [
                    'product_id' => (int) $ci['product_id'],
                    'title' => $title,
                    'sku' => (string) ($ci['sku'] ?? ''),
                    'unit_price_cents' => (int) $ci['unit_price_cents'],
                    'qty' => (int) $ci['qty'],
                    'line_total_cents' => (int) $ci['line_total_cents'],
                ];
            }

            $orderRow = $db->fetchOne('SELECT * FROM commerce_orders WHERE id = ?', [$orderId]);
            $pay = $adapter->initiate($orderRow ?? ['order_number' => $orderNumber, 'total_cents' => $total]);
            $newStatus = in_array($pay['status'], self::ORDER_STATUSES, true) ? $pay['status'] : 'pending_payment';
            $paidAt = !empty($pay['paid']) ? $now : null;
            $db->execute(
                'UPDATE commerce_orders SET status = ?, payment_ref = ?, paid_at = ?, updated_at = ? WHERE id = ?',
                [$newStatus, substr($pay['reference'], 0, 191), $paidAt, $now, $orderId]
            );

            $cartRow = $db->fetchOne('SELECT id FROM commerce_carts WHERE cart_token = ?', [$cartToken]);
            if ($cartRow !== null) {
                $db->execute('DELETE FROM commerce_cart_items WHERE cart_id = ?', [(int) $cartRow['id']]);
            }

            $finalOrder = $db->fetchOne('SELECT * FROM commerce_orders WHERE id = ?', [$orderId]) ?? [];
            return [
                'order' => $finalOrder,
                'items' => $orderItems,
                'accessToken' => $accessToken,
            ];
        });
    }

    /** @return array<string, mixed>|null */
    public function findOrderWithToken(string $orderNumber, string $accessToken): ?array
    {
        if ($orderNumber === '' || $accessToken === '') {
            return null;
        }
        $order = $this->db->fetchOne('SELECT * FROM commerce_orders WHERE order_number = ?', [$orderNumber]);
        if ($order === null) {
            return null;
        }
        if (!hash_equals((string) ($order['access_token_hash'] ?? ''), hash('sha256', $accessToken))) {
            return null;
        }
        $order['items'] = $this->db->fetchAll(
            'SELECT title, sku, unit_price_cents, qty, line_total_cents FROM commerce_order_items WHERE order_id = ? ORDER BY id ASC',
            [(int) $order['id']]
        );
        return $order;
    }

    /** @return list<array<string, mixed>> */
    public function listOrders(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        return $this->db->fetchAll(
            "SELECT id, order_number, customer_name, customer_email, currency, subtotal_cents, tax_cents, shipping_cents, total_cents, status, payment_adapter, payment_ref, paid_at, created_at, updated_at
             FROM commerce_orders ORDER BY id DESC LIMIT {$limit}"
        );
    }

    /** @return array<string, mixed>|null */
    public function updateOrderStatus(string $orderNumber, string $status): ?array
    {
        if (!in_array($status, self::ORDER_STATUSES, true)) {
            throw new RuntimeException('Invalid order status.');
        }
        $order = $this->db->fetchOne('SELECT * FROM commerce_orders WHERE order_number = ?', [$orderNumber]);
        if ($order === null) {
            return null;
        }
        $now = gmdate('c');
        $paidAt = $status === 'paid' && empty($order['paid_at']) ? $now : ($order['paid_at'] ?? null);
        $this->db->execute(
            'UPDATE commerce_orders SET status = ?, paid_at = ?, updated_at = ? WHERE id = ?',
            [$status, $paidAt, $now, (int) $order['id']]
        );
        return $this->db->fetchOne('SELECT * FROM commerce_orders WHERE id = ?', [(int) $order['id']]);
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

    private function ensureCart(string $cartToken, string $currency): int
    {
        $row = $this->db->fetchOne('SELECT id FROM commerce_carts WHERE cart_token = ?', [$cartToken]);
        if ($row !== null) {
            return (int) $row['id'];
        }
        $this->db->execute(
            'INSERT INTO commerce_carts (cart_token, currency, updated_at) VALUES (?, ?, ?)',
            [$cartToken, $currency, gmdate('c')]
        );
        return (int) $this->db->lastInsertId();
    }
}
