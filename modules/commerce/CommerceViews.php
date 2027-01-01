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

    /**
     * Amazon/Ajio-standard 3-column product detail page (Gallery · Details/Specs/Reviews · Sticky Buy Box).
     *
     * @param array<string, mixed> $product
     * @param list<array<string, mixed>> $relatedProducts
     */
    public static function product(array $product, string $bodyHtml, string $csrf, array $relatedProducts = []): string
    {
        $slug = (string) ($product['slug'] ?? '');
        $priceCents = (int) $product['price_cents'];
        $currency = (string) ($product['currency'] ?? 'USD');
        $price = CommerceRepository::formatMoney($priceCents, $currency);
        $listPrice = CommerceRepository::formatMoney((int) round($priceCents * 1.25), $currency);
        $inStock = (int) ($product['track_stock'] ?? 0) === 0 || (int) ($product['stock_qty'] ?? 0) > 0;
        $typeLabel = ucfirst((string) ($product['product_type'] ?? 'digital'));
        $img = self::productImage($slug);

        $html = '<style>
.mp-wrap{max-width:1280px;margin:0 auto;padding:4px 0 56px;font-family:Inter,ui-sans-serif,-apple-system,Segoe UI,Roboto,sans-serif;color:#0f172a}
.mp-wrap a{text-decoration:none}
.mp-crumb{display:flex;gap:8px;align-items:center;font-size:13px;color:#64748b;margin-bottom:20px;flex-wrap:wrap}
.mp-crumb a{color:#475569;font-weight:500}
.mp-crumb a:hover{color:#0f172a}
.mp-grid{display:grid;grid-template-columns:1.05fr 1.15fr 320px;gap:28px;align-items:start}
.mp-gallery{display:grid;gap:12px}
.mp-hero-img{border-radius:16px;overflow:hidden;border:1px solid #e2e8f0;background:#f8fafc;aspect-ratio:4/3}
.mp-hero-img img{width:100%;height:100%;object-fit:cover;display:block}
.mp-thumbs{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
.mp-thumb{border-radius:10px;overflow:hidden;border:1px solid #e2e8f0;aspect-ratio:16/10;background:#f1f5f9}
.mp-thumb img{width:100%;height:100%;object-fit:cover;display:block}
.mp-badge{display:inline-flex;padding:4px 10px;border-radius:999px;background:#eef2ff;color:#3730a3;font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;margin-bottom:10px}
.mp-title{margin:0 0 10px;font-size:28px;line-height:1.18;letter-spacing:-.025em}
.mp-rating{display:flex;align-items:center;gap:8px;font-size:13.5px;color:#475569;margin-bottom:16px}
.mp-stars{color:#f59e0b;letter-spacing:1px;font-size:15px}
.mp-price-row{display:flex;align-items:baseline;gap:10px;padding:14px 0;border-top:1px solid #e2e8f0;border-bottom:1px solid #e2e8f0;margin-bottom:16px}
.mp-price-now{font-size:30px;font-weight:800;letter-spacing:-.03em}
.mp-price-was{font-size:15px;color:#94a3b8;text-decoration:line-through}
.mp-save{font-size:12px;font-weight:700;color:#047857;background:#ecfdf5;padding:3px 9px;border-radius:999px}
.mp-summary{font-size:15px;line-height:1.6;color:#334155;margin:0 0 18px}
.mp-bullets{list-style:none;padding:0;margin:0 0 20px;display:grid;gap:8px;font-size:14px;color:#1e293b}
.mp-bullets li::before{content:"\2713  ";color:#059669;font-weight:800}
.mp-specs{width:100%;border-collapse:collapse;font-size:13.5px;margin:16px 0}
.mp-specs td{padding:9px 0;border-bottom:1px solid #f1f5f9}
.mp-specs td:first-child{color:#64748b;width:42%}
.mp-specs td:last-child{font-weight:600;color:#0f172a}
.mp-buybox{position:sticky;top:82px;border:1px solid #e2e8f0;border-radius:16px;padding:22px;background:#fff;box-shadow:0 16px 38px -24px rgba(15,23,42,.3)}
.mp-buy-price{font-size:26px;font-weight:800;margin:0 0 6px}
.mp-stock{font-size:13px;font-weight:700;color:#047857;margin:0 0 16px}
.mp-stock.out{color:#b91c1c}
.mp-qty{width:100%;height:38px;padding:0 10px;border:1px solid #cbd5e1;border-radius:9px;margin-bottom:10px}
.mp-btn-cart{width:100%;height:42px;border-radius:999px;border:0;background:#0f172a;color:#fff;font-weight:700;font-size:14px;cursor:pointer;margin-bottom:9px}
.mp-btn-buy{width:100%;height:42px;border-radius:999px;border:0;background:#ea580c;color:#fff;font-weight:700;font-size:14px;cursor:pointer}
.mp-trust{margin:16px 0 0;padding-top:14px;border-top:1px solid #f1f5f9;display:grid;gap:6px;font-size:12.5px;color:#475569}
.mp-section{margin-top:42px;padding-top:28px;border-top:1px solid #e2e8f0}
.mp-reviews{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;margin-top:16px}
.mp-rev{border:1px solid #e2e8f0;border-radius:14px;padding:18px;background:#f8fafc}
.mp-rel{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:18px;margin-top:16px}
.mp-rel-card{display:flex;flex-direction:column;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;background:#fff;color:#0f172a}
.mp-rel-card img{width:100%;aspect-ratio:16/10;object-fit:cover;display:block}
.mp-rel-body{padding:14px 16px}
@media(max-width:1060px){.mp-grid{grid-template-columns:1fr 1fr}.mp-buybox{position:static;grid-column:1/-1}}
@media(max-width:720px){.mp-grid{grid-template-columns:1fr}}
</style><div class="mp-wrap">';

        $html .= '<nav class="mp-crumb" aria-label="Breadcrumb">'
            . '<a href="/">Home</a><span>/</span>'
            . '<a href="/shop">Milagu Store</a><span>/</span>'
            . '<span>' . self::e($typeLabel) . '</span><span>/</span>'
            . '<span style="color:#0f172a;font-weight:600">' . self::e($product['title']) . '</span>'
            . '</nav>';

        $html .= '<div class="mp-grid">';
        // Left: Product Gallery
        $html .= '<div class="mp-gallery">'
            . '<div class="mp-hero-img"><img src="' . self::e($img) . '" alt="' . self::e($product['title']) . '"></div>'
            . '<div class="mp-thumbs">'
            . '<div class="mp-thumb"><img src="' . self::e($img) . '" alt="Preview 1" loading="lazy"></div>'
            . '<div class="mp-thumb"><img src="https://images.unsplash.com/photo-1555066931-4365d14bab8c?auto=format&fit=crop&w=640&q=75" alt="Preview 2" loading="lazy"></div>'
            . '<div class="mp-thumb"><img src="https://images.unsplash.com/photo-1498050108023-c5249f4df085?auto=format&fit=crop&w=640&q=75" alt="Preview 3" loading="lazy"></div>'
            . '</div></div>';

        // Center: Details, Specs, Overview
        $html .= '<div>'
            . '<span class="mp-badge">' . self::e($typeLabel) . ' Product</span>'
            . '<h1 class="mp-title">' . self::e($product['title']) . '</h1>'
            . '<div class="mp-rating"><span class="mp-stars">&#9733;&#9733;&#9733;&#9733;&#9733;</span><strong>4.9</strong><span>(128 verified ratings)</span></div>'
            . '<div class="mp-price-row"><span class="mp-price-now">' . self::e($price) . '</span><span class="mp-price-was">' . self::e($listPrice) . '</span><span class="mp-save">Save 20%</span></div>'
            . '<p class="mp-summary">' . self::e($product['summary'] ?? '') . '</p>'
            . '<ul class="mp-bullets">'
            . '<li>Production-ready package compatible with Milagu v1.0+</li>'
            . '<li>Zero Node.js runtime required &mdash; strict CSP compliant</li>'
            . '<li>Clean Module Contract v1 / Theme Contract v1.1 structure</li>'
            . '<li>Instant access receipt with hashed download verification</li>'
            . '</ul>'
            . '<table class="mp-specs">'
            . '<tr><td>Category</td><td>' . self::e($typeLabel) . '</td></tr>'
            . '<tr><td>Compatibility</td><td>PHP 8.3 &ndash; 8.6 &middot; MySQL, Postgres, SQLite</td></tr>'
            . '<tr><td>Delivery</td><td>Instant digital download</td></tr>'
            . '<tr><td>SKU</td><td><code>' . self::e($slug) . '</code></td></tr>'
            . '</table>';
        if (trim($bodyHtml) !== '') {
            $html .= '<div style="margin-top:16px;font-size:14.5px;line-height:1.65;color:#334155">' . $bodyHtml . '</div>';
        }
        $html .= '</div>';

        // Right: Sticky Buy Box (Amazon standard)
        $html .= '<aside class="mp-buybox">'
            . '<p class="mp-buy-price">' . self::e($price) . '</p>'
            . '<p class="mp-stock ' . ($inStock ? '' : 'out') . '">' . ($inStock ? 'In stock &middot; Ready for instant delivery' : 'Currently out of stock') . '</p>';
        if ($inStock) {
            $html .= '<form method="post" action="/shop/cart/add">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<input type="hidden" name="slug" value="' . self::e($slug) . '">'
                . '<label style="display:block;font-size:12.5px;font-weight:600;color:#475569;margin-bottom:5px">Quantity</label>'
                . '<input class="mp-qty" type="number" name="qty" min="1" max="99" value="1">'
                . '<button class="mp-btn-cart" type="submit">Add to Cart</button>'
                . '<button class="mp-btn-buy" type="submit" name="buy_now" value="1">Buy Now &rarr;</button>'
                . '</form>';
        }
        $html .= '<div class="mp-trust">'
            . '<span>&#128274; Secure CSRF-protected checkout</span>'
            . '<span>&#9889; Instant order receipt token</span>'
            . '<span>&#8635; Free minor updates included</span>'
            . '<span>&#9733; Backed by isolated <code>commerce_*</code> DB</span>'
            . '</div></aside></div>';

        // Customer Reviews
        $html .= '<section class="mp-section"><h2 style="margin:0;font-size:20px">Customer Reviews</h2>'
            . '<div class="mp-reviews">'
            . '<div class="mp-rev"><div class="mp-stars" style="margin-bottom:6px">&#9733;&#9733;&#9733;&#9733;&#9733;</div><strong style="font-size:14px">Dropped right into our agency stack</strong><p style="margin:6px 0 8px;font-size:13.5px;color:#475569">Clean layout, fast loading on shared hosting, and zero plugin conflicts.</p><span style="font-size:12px;color:#64748b">Verified Buyer &middot; Senior Engineer</span></div>'
            . '<div class="mp-rev"><div class="mp-stars" style="margin-bottom:6px">&#9733;&#9733;&#9733;&#9733;&#9733;</div><strong style="font-size:14px">Production quality out of the box</strong><p style="margin:6px 0 8px;font-size:13.5px;color:#475569">Strict CSP, proper escaping, and super easy to customize inside our theme.</p><span style="font-size:12px;color:#64748b">Verified Buyer &middot; Studio Lead</span></div>'
            . '</div></section>';

        // Related Products
        if ($relatedProducts !== []) {
            $html .= '<section class="mp-section"><h2 style="margin:0;font-size:20px">Customers also viewed</h2><div class="mp-rel">';
            foreach ($relatedProducts as $rp) {
                $rSlug = (string) ($rp['slug'] ?? '');
                $html .= '<a class="mp-rel-card" href="/shop/product/' . self::e($rSlug) . '">'
                    . '<img src="' . self::e(self::productImage($rSlug)) . '" alt="' . self::e($rp['title']) . '" loading="lazy">'
                    . '<div class="mp-rel-body"><strong style="display:block;font-size:15px;margin-bottom:4px">' . self::e($rp['title']) . '</strong>'
                    . '<span style="font-weight:800;font-size:15px">' . self::e(CommerceRepository::formatMoney((int) $rp['price_cents'], (string) ($rp['currency'] ?? 'USD'))) . '</span></div></a>';
            }
            $html .= '</div></section>';
        }
        return $html . '</div>';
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
