<?php

declare(strict_types=1);

namespace Milagu\Modules\Commerce;

use Milagu\Core\Module\AdminShell;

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

    private static function productImage(string $slug): string
    {
        $bySlug = [
            'milagu-starter-kit' => 'https://images.unsplash.com/photo-1517336714731-489689fd1ca8?auto=format&fit=crop&w=960&q=80',
            'academy-pro-bundle' => 'https://images.unsplash.com/photo-1544244015-0df4b3ffc6b0?auto=format&fit=crop&w=960&q=80',
            'stream-studio-pack' => 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=960&q=80',
            'agency-deploy-toolkit' => 'https://images.unsplash.com/photo-1587829741301-dc798b83add3?auto=format&fit=crop&w=960&q=80',
            'seo-blog-blueprint' => 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?auto=format&fit=crop&w=960&q=80',
            'pqc-audit-checklist' => 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?auto=format&fit=crop&w=960&q=80',
        ];
        if (isset($bySlug[$slug])) {
            return $bySlug[$slug];
        }
        $photos = array_values($bySlug);
        return $photos[abs(crc32($slug)) % count($photos)];
    }

    /** @param list<array<string, mixed>> $products */
    public static function catalog(array $products, string $csrf, string $notice = ''): string
    {
        $html = '<style>
.mc-wrap{max-width:1280px;margin:0 auto;padding:4px 0 48px;font-family:Inter,ui-sans-serif,-apple-system,Segoe UI,Roboto,sans-serif;color:#0f172a}
.mc-wrap a{text-decoration:none}
.mc-top{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:16px;margin-bottom:24px}
.mc-top h1{margin:0 0 6px;font-size:32px;letter-spacing:-.025em;line-height:1.15}
.mc-top p{margin:0;color:#475569;font-size:15px}
.mc-cart-btn{display:inline-flex;align-items:center;gap:8px;height:40px;padding:0 18px;border-radius:999px;background:#0f172a;color:#fff !important;font-weight:700;font-size:13.5px}
.mc-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:22px}
.mc-card{display:flex;flex-direction:column;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;background:#fff;box-shadow:0 8px 24px -18px rgba(15,23,42,.35);transition:transform .16s ease,box-shadow .16s ease}
.mc-card:hover{transform:translateY(-3px);box-shadow:0 18px 36px -20px rgba(15,23,42,.42)}
.mc-img{position:relative;aspect-ratio:16/10;overflow:hidden;background:#0f172a}
.mc-img img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .28s ease}
.mc-card:hover .mc-img img{transform:scale(1.04)}
.mc-tag{position:absolute;left:12px;top:12px;padding:4px 10px;border-radius:999px;background:rgba(15,23,42,.74);color:#fff;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;backdrop-filter:blur(4px)}
.mc-body{padding:20px;display:flex;flex-direction:column;flex:1}
.mc-title{margin:0 0 8px;font-size:18px;font-weight:800;line-height:1.3;letter-spacing:-.015em}
.mc-title a{color:#0f172a}
.mc-desc{margin:0 0 16px;font-size:13.5px;color:#475569;line-height:1.55;flex:1}
.mc-meta{display:flex;align-items:center;justify-content:space-between;gap:8px;padding-top:14px;border-top:1px solid #f1f5f9;margin-bottom:14px}
.mc-price{font-size:20px;font-weight:800;letter-spacing:-.02em;color:#0f172a}
.mc-stock{font-size:12px;font-weight:700;padding:3px 9px;border-radius:999px}
.mc-stock.in{background:#ecfdf5;color:#047857}
.mc-stock.out{background:#fef2f2;color:#b91c1c}
.mc-btn{width:100%;height:42px;border-radius:10px;border:0;background:#0f172a;color:#fff;font-weight:700;font-size:14px;cursor:pointer;transition:background .12s ease}
.mc-btn:hover{background:#1e293b}
</style><div class="mc-wrap">';

        $html .= '<div class="mc-top">'
            . '<div><h1>Milagu Store</h1><p>Themes, agency toolkits, and digital bundles &mdash; isolated <code style="font-size:13px">commerce_*</code> storefront.</p></div>'
            . '<a class="mc-cart-btn" href="/shop/cart">View Cart &rarr;</a>'
            . '</div>';

        if ($notice !== '') {
            $html .= '<p style="padding:12px 16px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:14px;margin:0 0 20px">' . self::e($notice) . '</p>';
        }
        if ($products === []) {
            return $html . '<p>No products are published yet. Add products in <code>/admin/commerce</code> or via the Agent API.</p></div>';
        }
        $html .= '<div class="mc-grid">';
        foreach ($products as $p) {
            $slug = (string) ($p['slug'] ?? '');
            $price = CommerceRepository::formatMoney((int) $p['price_cents'], (string) ($p['currency'] ?? 'USD'));
            $inStock = (int) ($p['track_stock'] ?? 0) === 0 || (int) ($p['stock_qty'] ?? 0) > 0;
            $typeLabel = ucfirst((string) ($p['product_type'] ?? 'digital'));
            $html .= '<article class="mc-card">'
                . '<a class="mc-img" href="/shop/product/' . self::e($slug) . '">'
                . '<img src="' . self::e(self::productImage($slug)) . '" alt="' . self::e($p['title']) . '" loading="lazy">'
                . '<span class="mc-tag">' . self::e($typeLabel) . '</span>'
                . '</a>'
                . '<div class="mc-body">'
                . '<h3 class="mc-title"><a href="/shop/product/' . self::e($slug) . '">' . self::e($p['title']) . '</a></h3>'
                . '<p class="mc-desc">' . self::e($p['summary'] ?? '') . '</p>'
                . '<div class="mc-meta">'
                . '<span class="mc-price">' . self::e($price) . '</span>'
                . '<span class="mc-stock ' . ($inStock ? 'in' : 'out') . '">' . ($inStock ? 'In stock' : 'Out of stock') . '</span>'
                . '</div>';
            if ($inStock) {
                $html .= '<form method="post" action="/shop/cart/add">'
                    . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                    . '<input type="hidden" name="slug" value="' . self::e($slug) . '">'
                    . '<input type="hidden" name="qty" value="1">'
                    . '<button class="mc-btn" type="submit">Add to Cart</button>'
                    . '</form>';
            }
            $html .= '</div></article>';
        }
        return $html . '</div></div>';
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
     * Native Admin Commerce screen wrapped in shared AdminShell (zero inline JS / event handlers).
     *
     * @param list<array<string, mixed>> $products
     * @param list<array<string, mixed>> $orders
     * @param array<string, mixed>|null $user
     */
    public static function admin(array $products, array $orders, string $csrf, string $flash = '', ?array $user = null, string $flashType = 'success'): string
    {
        $body = '<div class="mlg-page-head">'
            . '<div><h1 class="mlg-page-title">Commerce &amp; Shop</h1><p class="mlg-page-desc">Isolated <code class="inline">commerce_*</code> module &middot; zero cross-module SQL</p></div>'
            . '<div class="mlg-head-actions"><a class="mlg-btn mlg-btn-secondary" href="/shop" target="_blank" rel="noopener">View Shop &nearr;</a></div></div>';

        $body .= '<div class="mlg-card">'
            . '<div class="mlg-card-head"><h2 class="mlg-card-title">Add / Update Product</h2></div>'
            . '<form method="post" action="/admin/commerce/products/save" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input class="mlg-input" name="title" placeholder="Product title" required>'
            . '<input class="mlg-input" name="slug" placeholder="product-slug" required>'
            . '<input class="mlg-input" name="price" placeholder="Price (e.g. 29.00)" required>'
            . '<input class="mlg-input" name="currency" value="USD" maxlength="3">'
            . '<input class="mlg-input" name="stock_qty" type="number" min="0" value="10">'
            . '<select class="mlg-select" name="product_type"><option value="digital">Digital</option><option value="physical">Physical</option></select>'
            . '<input class="mlg-input" name="summary" placeholder="Short summary" style="grid-column:1/-1">'
            . '<div><button class="mlg-btn mlg-btn-primary" type="submit">Save Product</button></div>'
            . '</form></div>';

        $body .= '<div class="mlg-card">'
            . '<div class="mlg-card-head"><h2 class="mlg-card-title">Products (' . count($products) . ')</h2></div>'
            . '<div class="mlg-table-wrap"><table class="mlg-table"><thead><tr><th>Title</th><th>Slug</th><th>Price</th><th>Stock</th><th>Status</th><th></th></tr></thead><tbody>';
        if ($products === []) {
            $body .= '<tr><td colspan="6" class="mlg-empty">No products yet. Add your first product above.</td></tr>';
        }
        foreach ($products as $p) {
            $body .= '<tr><td class="mlg-table-primary">' . self::e($p['title']) . '</td>'
                . '<td><code class="inline">' . self::e($p['slug']) . '</code></td>'
                . '<td>' . self::e(CommerceRepository::formatMoney((int) $p['price_cents'], (string) $p['currency'])) . '</td>'
                . '<td>' . (int) $p['stock_qty'] . '</td>'
                . '<td><span class="mlg-badge slate">' . self::e($p['status']) . '</span></td>'
                . '<td style="text-align:right"><form method="post" action="/admin/commerce/products/delete"><input type="hidden" name="_csrf" value="' . self::e($csrf) . '"><input type="hidden" name="id" value="' . (int) $p['id'] . '"><button class="mlg-btn mlg-btn-danger mlg-btn-sm" type="submit">Delete</button></form></td></tr>';
        }
        $body .= '</tbody></table></div></div>';

        $body .= '<div class="mlg-card">'
            . '<div class="mlg-card-head"><h2 class="mlg-card-title">Recent Orders (' . count($orders) . ')</h2></div>'
            . '<div class="mlg-table-wrap"><table class="mlg-table"><thead><tr><th>Order</th><th>Customer</th><th>Total</th><th>Status</th><th>Action</th></tr></thead><tbody>';
        if ($orders === []) {
            $body .= '<tr><td colspan="5" class="mlg-empty">No orders yet.</td></tr>';
        }
        foreach ($orders as $o) {
            $body .= '<tr><td><code class="inline">' . self::e($o['order_number']) . '</code></td>'
                . '<td>' . self::e($o['customer_name']) . ' &middot; ' . self::e($o['customer_email']) . '</td>'
                . '<td class="mlg-table-primary">' . self::e(CommerceRepository::formatMoney((int) $o['total_cents'], (string) $o['currency'])) . '</td>'
                . '<td><span class="mlg-badge slate">' . self::e($o['status']) . '</span></td>'
                . '<td><form method="post" action="/admin/commerce/orders/status" class="mlg-row-actions">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<input type="hidden" name="order_number" value="' . self::e($o['order_number']) . '">'
                . '<select class="mlg-select" name="status" style="width:auto;padding:4px 8px;font-size:12px">';
            foreach (CommerceRepository::ORDER_STATUSES as $st) {
                $sel = ($o['status'] ?? '') === $st ? ' selected' : '';
                $body .= '<option value="' . self::e($st) . '"' . $sel . '>' . self::e($st) . '</option>';
            }
            $body .= '</select><button class="mlg-btn mlg-btn-primary mlg-btn-sm" type="submit">Update</button></form></td></tr>';
        }
        $body .= '</tbody></table></div></div>';

        return AdminShell::render('Commerce & Shop', 'commerce', $body, $csrf, $flash, $user, $flashType);
    }
}
