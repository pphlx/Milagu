<?php

declare(strict_types=1);

namespace Milagu\Modules\Commerce;

/**
 * Presentation helpers for public Commerce pages (wrapped inside active theme layout)
 * and the Admin Commerce management view. Strict CSP: zero inline JS or event handlers.
 */
final class CommerceViews
{
    private static function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param list<array<string, mixed>> $products */
    public static function catalog(array $products, string $csrf, string $notice = ''): string
    {
        $html = '';
        if ($notice !== '') {
            $html .= '<p style="padding:12px 16px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:14px">' . self::e($notice) . '</p>';
        }
        $html .= '<p><a href="/shop/cart">View Cart &rarr;</a></p>';
        if ($products === []) {
            return $html . '<p>No products are published yet. Add products in <code>/admin/commerce</code> or via the Agent API.</p>';
        }
        $html .= '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:18px;margin-top:18px">';
        foreach ($products as $p) {
            $price = CommerceRepository::formatMoney((int) $p['price_cents'], (string) ($p['currency'] ?? 'USD'));
            $inStock = (int) ($p['track_stock'] ?? 0) === 0 || (int) ($p['stock_qty'] ?? 0) > 0;
            $html .= '<div style="border:1px solid #e2e8f0;border-radius:12px;padding:18px;background:#fff">';
            $html .= '<h3 style="margin:0 0 6px"><a href="/shop/product/' . self::e($p['slug']) . '">' . self::e($p['title']) . '</a></h3>';
            $html .= '<p style="margin:0 0 12px;font-size:14px;color:#475569">' . self::e($p['summary'] ?? '') . '</p>';
            $html .= '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:12px">';
            $html .= '<strong>' . self::e($price) . '</strong>';
            $html .= '<span style="font-size:12px;color:' . ($inStock ? '#047857' : '#b91c1c') . '">' . ($inStock ? 'In stock' : 'Out of stock') . '</span>';
            $html .= '</div>';
            if ($inStock) {
                $html .= '<form method="post" action="/shop/cart/add">'
                    . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                    . '<input type="hidden" name="slug" value="' . self::e($p['slug']) . '">'
                    . '<input type="hidden" name="qty" value="1">'
                    . '<button type="submit" style="width:100%;height:36px;border-radius:8px;border:0;background:#0f172a;color:#fff;font-weight:600;cursor:pointer">Add to Cart</button>'
                    . '</form>';
            }
            $html .= '</div>';
        }
        return $html . '</div>';
    }

    /** @param array<string, mixed> $product */
    public static function product(array $product, string $bodyHtml, string $csrf): string
    {
        $price = CommerceRepository::formatMoney((int) $product['price_cents'], (string) ($product['currency'] ?? 'USD'));
        $inStock = (int) ($product['track_stock'] ?? 0) === 0 || (int) ($product['stock_qty'] ?? 0) > 0;
        $html = '<p><a href="/shop">&larr; Back to Shop</a></p>';
        $html .= '<p style="font-size:22px;font-weight:800;margin:8px 0">' . self::e($price) . '</p>';
        $html .= '<p style="color:#475569">' . self::e($product['summary'] ?? '') . '</p>';
        if ($inStock) {
            $html .= '<form method="post" action="/shop/cart/add" style="display:flex;gap:10px;align-items:center;margin:18px 0">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<input type="hidden" name="slug" value="' . self::e($product['slug']) . '">'
                . '<input type="number" name="qty" min="1" max="99" value="1" style="width:74px;height:38px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
                . '<button type="submit" style="height:38px;padding:0 20px;border-radius:8px;border:0;background:#0f172a;color:#fff;font-weight:600;cursor:pointer">Add to Cart</button>'
                . '</form>';
        } else {
            $html .= '<p style="color:#b91c1c;font-weight:600">Currently out of stock.</p>';
        }
        return $html . '<hr style="border:0;border-top:1px solid #e2e8f0;margin:24px 0">' . $bodyHtml;
    }

    /** @param array{items: list<array<string, mixed>>, subtotal_cents: int, currency: string} $cart */
    public static function cart(array $cart, string $csrf, string $notice = ''): string
    {
        $html = '<p><a href="/shop">&larr; Continue Shopping</a></p>';
        if ($notice !== '') {
            $html .= '<p style="padding:12px 16px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-size:14px">' . self::e($notice) . '</p>';
        }
        if ($cart['items'] === []) {
            return $html . '<p>Your cart is empty.</p>';
        }
        $html .= '<table style="width:100%;border-collapse:collapse;margin:16px 0">';
        $html .= '<thead><tr style="border-bottom:1px solid #e2e8f0;text-align:left"><th>Item</th><th>Qty</th><th>Price</th><th>Total</th><th></th></tr></thead><tbody>';
        foreach ($cart['items'] as $ci) {
            $html .= '<tr style="border-bottom:1px solid #f1f5f9">'
                . '<td style="padding:10px 0">' . self::e($ci['title']) . '</td>'
                . '<td>' . (int) $ci['qty'] . '</td>'
                . '<td>' . self::e(CommerceRepository::formatMoney((int) $ci['unit_price_cents'], (string) $ci['currency'])) . '</td>'
                . '<td><strong>' . self::e(CommerceRepository::formatMoney((int) $ci['line_total_cents'], (string) $ci['currency'])) . '</strong></td>'
                . '<td style="text-align:right"><form method="post" action="/shop/cart/remove"><input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="id" value="' . (int) $ci['id'] . '"><button type="submit" style="border:1px solid #cbd5e1;background:#fff;border-radius:6px;padding:4px 10px;cursor:pointer">Remove</button></form></td>'
                . '</tr>';
        }
        $html .= '</tbody></table>';
        $html .= '<p style="font-size:18px"><strong>Subtotal: ' . self::e(CommerceRepository::formatMoney($cart['subtotal_cents'], $cart['currency'])) . '</strong></p>';
        $html .= '<p><a href="/shop/checkout" style="display:inline-block;padding:10px 22px;border-radius:8px;background:#c2410c;color:#fff;font-weight:700;text-decoration:none">Proceed to Checkout &rarr;</a></p>';
        return $html;
    }

    /** @param array{items: list<array<string, mixed>>, subtotal_cents: int, currency: string} $cart */
    public static function checkout(array $cart, string $csrf, string $error = ''): string
    {
        $html = '<p><a href="/shop/cart">&larr; Back to Cart</a></p>';
        if ($error !== '') {
            $html .= '<p style="padding:12px 16px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-size:14px">' . self::e($error) . '</p>';
        }
        if ($cart['items'] === []) {
            return $html . '<p>Your cart is empty.</p>';
        }
        $html .= '<p>Order total: <strong>' . self::e(CommerceRepository::formatMoney($cart['subtotal_cents'], $cart['currency'])) . '</strong> (manual invoice / bank transfer)</p>';
        $html .= '<form method="post" action="/shop/checkout" style="display:grid;gap:14px;max-width:460px;margin-top:16px">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<label>Full Name<br><input name="customer_name" required style="width:100%;height:38px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px"></label>'
            . '<label>Email Address<br><input type="email" name="customer_email" required style="width:100%;height:38px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px"></label>'
            . '<label>Shipping Address (optional for digital items)<br><textarea name="shipping_address" rows="3" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px"></textarea></label>'
            . '<button type="submit" style="height:42px;border-radius:8px;border:0;background:#0f172a;color:#fff;font-weight:700;cursor:pointer">Place Order</button>'
            . '</form>';
        return $html;
    }

    /** @param array<string, mixed> $order */
    public static function orderReceipt(array $order): string
    {
        $html = '<p><strong>Order:</strong> ' . self::e($order['order_number']) . '<br>'
            . '<strong>Status:</strong> ' . self::e($order['status']) . '<br>'
            . '<strong>Customer:</strong> ' . self::e($order['customer_name']) . ' (' . self::e($order['customer_email']) . ')<br>'
            . '<strong>Payment Ref:</strong> ' . self::e($order['payment_ref'] ?? '') . '</p>';
        $html .= '<table style="width:100%;border-collapse:collapse;margin:16px 0"><thead><tr style="border-bottom:1px solid #e2e8f0;text-align:left"><th>Item</th><th>Qty</th><th>Line Total</th></tr></thead><tbody>';
        foreach (($order['items'] ?? []) as $it) {
            $html .= '<tr style="border-bottom:1px solid #f1f5f9"><td style="padding:8px 0">' . self::e($it['title']) . '</td><td>' . (int) $it['qty'] . '</td><td>' . self::e(CommerceRepository::formatMoney((int) $it['line_total_cents'], (string) $order['currency'])) . '</td></tr>';
        }
        $html .= '</tbody></table>';
        $html .= '<p style="font-size:18px"><strong>Total: ' . self::e(CommerceRepository::formatMoney((int) $order['total_cents'], (string) $order['currency'])) . '</strong></p>';
        $html .= '<p><a href="/shop">&larr; Back to Shop</a></p>';
        return $html;
    }

    /**
     * Native Admin Commerce screen (zero inline JS / event handlers).
     *
     * @param list<array<string, mixed>> $products
     * @param list<array<string, mixed>> $orders
     */
    public static function admin(array $products, array $orders, string $csrf, string $flash = ''): string
    {
        $out = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Commerce · Milagu Admin</title>'
            . '<link rel="stylesheet" href="/admin-assets/admin.css"></head><body style="margin:0;background:#f8fafc;color:#0f172a;font-family:ui-sans-serif,-apple-system,Segoe UI,Roboto,sans-serif">'
            . '<div style="max-width:1120px;margin:0 auto;padding:28px 24px">'
            . '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:24px">'
            . '<div><h1 style="margin:0;font-size:24px">Commerce &amp; Shop</h1><p style="margin:4px 0 0;color:#64748b;font-size:14px">Isolated <code>commerce_*</code> module · zero cross-module SQL</p></div>'
            . '<div style="display:flex;gap:10px"><a href="/shop" target="_blank" rel="noopener" style="padding:8px 14px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;text-decoration:none;color:#0f172a;font-size:13.5px;font-weight:600">View Shop &nearr;</a>'
            . '<a href="/admin" style="padding:8px 14px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;text-decoration:none;color:#0f172a;font-size:13.5px;font-weight:600">&larr; Dashboard</a></div></div>';

        if ($flash !== '') {
            $out .= '<div style="padding:12px 16px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;margin-bottom:20px;font-size:14px">' . self::e($flash) . '</div>';
        }

        $out .= '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:20px;margin-bottom:22px">'
            . '<h2 style="margin:0 0 14px;font-size:16px">Add / Update Product</h2>'
            . '<form method="post" action="/admin/commerce/products/save" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input name="title" placeholder="Product title" required style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<input name="slug" placeholder="product-slug" required style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<input name="price" placeholder="Price (e.g. 29.00)" required style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<input name="currency" value="USD" maxlength="3" style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<input name="stock_qty" type="number" min="0" value="10" style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<select name="product_type" style="height:36px;padding:0 8px;border:1px solid #cbd5e1;border-radius:8px"><option value="digital">Digital</option><option value="physical">Physical</option></select>'
            . '<input name="summary" placeholder="Short summary" style="grid-column:1/-1;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<button type="submit" style="height:38px;border-radius:8px;border:0;background:#0f172a;color:#fff;font-weight:600;cursor:pointer">Save Product</button>'
            . '</form></div>';

        $out .= '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:20px;margin-bottom:22px">'
            . '<h2 style="margin:0 0 12px;font-size:16px">Products (' . count($products) . ')</h2>'
            . '<table style="width:100%;border-collapse:collapse;font-size:14px"><thead><tr style="border-bottom:1px solid #e2e8f0;text-align:left"><th>Title</th><th>Slug</th><th>Price</th><th>Stock</th><th>Status</th><th></th></tr></thead><tbody>';
        foreach ($products as $p) {
            $out .= '<tr style="border-bottom:1px solid #f1f5f9"><td style="padding:10px 0">' . self::e($p['title']) . '</td>'
                . '<td><code>' . self::e($p['slug']) . '</code></td>'
                . '<td>' . self::e(CommerceRepository::formatMoney((int) $p['price_cents'], (string) $p['currency'])) . '</td>'
                . '<td>' . (int) $p['stock_qty'] . '</td>'
                . '<td>' . self::e($p['status']) . '</td>'
                . '<td style="text-align:right"><form method="post" action="/admin/commerce/products/delete"><input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="id" value="' . (int) $p['id'] . '"><button type="submit" style="border:1px solid #fecaca;background:#fff;color:#b91c1c;border-radius:6px;padding:4px 10px;cursor:pointer">Delete</button></form></td></tr>';
        }
        $out .= '</tbody></table></div>';

        $out .= '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:20px">'
            . '<h2 style="margin:0 0 12px;font-size:16px">Recent Orders (' . count($orders) . ')</h2>'
            . '<table style="width:100%;border-collapse:collapse;font-size:14px"><thead><tr style="border-bottom:1px solid #e2e8f0;text-align:left"><th>Order</th><th>Customer</th><th>Total</th><th>Status</th><th>Action</th></tr></thead><tbody>';
        foreach ($orders as $o) {
            $out .= '<tr style="border-bottom:1px solid #f1f5f9"><td style="padding:10px 0"><code>' . self::e($o['order_number']) . '</code></td>'
                . '<td>' . self::e($o['customer_name']) . ' · ' . self::e($o['customer_email']) . '</td>'
                . '<td><strong>' . self::e(CommerceRepository::formatMoney((int) $o['total_cents'], (string) $o['currency'])) . '</strong></td>'
                . '<td>' . self::e($o['status']) . '</td>'
                . '<td><form method="post" action="/admin/commerce/orders/status" style="display:flex;gap:6px">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<input type="hidden" name="order_number" value="' . self::e($o['order_number']) . '">'
                . '<select name="status" style="height:30px;border:1px solid #cbd5e1;border-radius:6px">';
            foreach (CommerceRepository::ORDER_STATUSES as $st) {
                $sel = ($o['status'] ?? '') === $st ? ' selected' : '';
                $out .= '<option value="' . self::e($st) . '"' . $sel . '>' . self::e($st) . '</option>';
            }
            $out .= '</select><button type="submit" style="height:30px;padding:0 10px;border:0;border-radius:6px;background:#0f172a;color:#fff;font-size:12px;cursor:pointer">Update</button></form></td></tr>';
        }
        $out .= '</tbody></table></div></div></body></html>';
        return $out;
    }
}
