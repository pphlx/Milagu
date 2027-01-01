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

    /**
     * Production-grade 2-column Shopping Cart with thumbnails, qty steppers, sticky summary & recommendations.
     *
     * @param array{items: list<array<string, mixed>>, subtotal_cents: int, currency: string} $cart
     * @param list<array<string, mixed>> $suggestedProducts
     */
    public static function cart(array $cart, string $csrf, string $notice = '', array $suggestedProducts = [], string $noticeType = 'success'): string
    {
        $currency = (string) ($cart['currency'] ?? 'USD');
        $subtotal = (int) ($cart['subtotal_cents'] ?? 0);
        $itemCount = 0;
        $hasPhysical = false;
        foreach ($cart['items'] as $ci) {
            $itemCount += (int) ($ci['qty'] ?? 1);
            if (($ci['product_type'] ?? 'digital') === 'physical') {
                $hasPhysical = true;
            }
        }

        $html = '<style>
.mck-wrap{max-width:1280px;margin:0 auto;padding:4px 0 56px;font-family:Inter,ui-sans-serif,-apple-system,Segoe UI,Roboto,sans-serif;color:#0f172a}
.mck-wrap a{text-decoration:none}
.mck-crumb{display:flex;gap:8px;align-items:center;font-size:13px;color:#64748b;margin-bottom:18px;flex-wrap:wrap}
.mck-crumb a{color:#475569;font-weight:500}
.mck-crumb a:hover{color:#0f172a}
.mck-head{display:flex;flex-wrap:wrap;align-items:baseline;justify-content:space-between;gap:12px;margin-bottom:22px}
.mck-head h1{margin:0;font-size:30px;letter-spacing:-.025em;line-height:1.15}
.mck-head-sub{font-size:14px;color:#64748b;font-weight:500}
.mck-alert{padding:12px 16px;border-radius:10px;font-size:14px;margin:0 0 20px}
.mck-alert.ok{background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46}
.mck-alert.err{background:#fef2f2;border:1px solid #fecaca;color:#991b1b}
.mck-grid{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:26px;align-items:start}
.mck-items{display:grid;gap:14px}
.mck-item{display:grid;grid-template-columns:132px minmax(0,1fr) auto;gap:18px;align-items:center;padding:18px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;box-shadow:0 8px 24px -20px rgba(15,23,42,.35)}
.mck-thumb{display:block;aspect-ratio:16/10;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;background:#f8fafc}
.mck-thumb img{width:100%;height:100%;object-fit:cover;display:block}
.mck-item-meta{min-width:0}
.mck-badge{display:inline-flex;padding:3px 9px;border-radius:999px;background:#eef2ff;color:#3730a3;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;margin-bottom:6px}
.mck-item-title{margin:0 0 5px;font-size:17px;font-weight:800;line-height:1.25}
.mck-item-title a{color:#0f172a}
.mck-item-title a:hover{color:#c2410c}
.mck-item-sub{margin:0 0 12px;font-size:13px;color:#047857;font-weight:600}
.mck-controls{display:flex;flex-wrap:wrap;align-items:center;gap:10px}
.mck-stepper{display:inline-flex;align-items:center;border:1px solid #cbd5e1;border-radius:9px;overflow:hidden;background:#f8fafc}
.mck-step-btn{width:32px;height:32px;border:0;background:transparent;color:#0f172a;font-size:16px;font-weight:700;cursor:pointer;display:grid;place-items:center}
.mck-step-btn:hover{background:#e2e8f0}
.mck-qty-val{min-width:34px;text-align:center;font-size:13.5px;font-weight:700;padding:0 4px}
.mck-remove{height:32px;padding:0 12px;border:1px solid #e2e8f0;border-radius:9px;background:#fff;color:#64748b;font-size:12.5px;font-weight:600;cursor:pointer}
.mck-remove:hover{border-color:#fecaca;background:#fef2f2;color:#b91c1c}
.mck-price-col{text-align:right;display:grid;gap:3px;min-width:92px}
.mck-line-total{font-size:19px;font-weight:800;letter-spacing:-.02em;color:#0f172a}
.mck-unit{font-size:12.5px;color:#64748b}
.mck-summary{position:sticky;top:82px;border:1px solid #e2e8f0;border-radius:18px;padding:24px;background:#fff;box-shadow:0 18px 42px -26px rgba(15,23,42,.35)}
.mck-summary h2{margin:0 0 16px;font-size:19px;letter-spacing:-.015em}
.mck-row{display:flex;justify-content:space-between;align-items:center;padding:9px 0;font-size:14px;color:#334155}
.mck-row.total{margin-top:6px;padding-top:14px;border-top:1px solid #e2e8f0;font-size:19px;font-weight:800;color:#0f172a}
.mck-free{color:#047857;font-weight:700}
.mck-cta{display:flex;align-items:center;justify-content:center;width:100%;height:46px;margin-top:16px;border-radius:999px;border:0;background:#ea580c;color:#fff !important;font-weight:800;font-size:14.5px;cursor:pointer;transition:background .12s ease}
.mck-cta:hover{background:#c2410c}
.mck-sec-btn{display:flex;align-items:center;justify-content:center;width:100%;height:40px;margin-top:10px;border-radius:999px;border:1px solid #cbd5e1;background:#fff;color:#0f172a !important;font-weight:600;font-size:13.5px}
.mck-sec-btn:hover{background:#f8fafc}
.mck-trust{margin-top:16px;padding-top:14px;border-top:1px solid #f1f5f9;display:grid;gap:7px;font-size:12.5px;color:#475569}
.mck-empty{max-width:560px;margin:28px auto 12px;border:1px solid #e2e8f0;border-radius:20px;padding:48px 32px;text-align:center;background:#fff}
.mck-empty-icon{width:56px;height:56px;border-radius:999px;background:#f1f5f9;color:#475569;display:grid;place-items:center;margin:0 auto 16px}
.mck-section{margin-top:44px;padding-top:28px;border-top:1px solid #e2e8f0}
.mck-rel{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:18px;margin-top:16px}
.mck-rel-card{display:flex;flex-direction:column;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;background:#fff;color:#0f172a;transition:transform .14s ease,box-shadow .14s ease}
.mck-rel-card:hover{transform:translateY(-2px);box-shadow:0 14px 28px -20px rgba(15,23,42,.38)}
.mck-rel-card img{width:100%;aspect-ratio:16/10;object-fit:cover;display:block}
.mck-rel-body{padding:14px 16px;display:flex;justify-content:space-between;align-items:center;gap:10px}
@media(max-width:960px){.mck-grid{grid-template-columns:1fr}.mck-summary{position:static}}
@media(max-width:640px){.mck-item{grid-template-columns:96px minmax(0,1fr)}.mck-price-col{grid-column:1/-1;display:flex;justify-content:space-between;align-items:center;border-top:1px solid #f1f5f9;padding-top:10px}}
</style><div class="mck-wrap">';

        $html .= '<nav class="mck-crumb" aria-label="Breadcrumb">'
            . '<a href="/">Home</a><span>/</span>'
            . '<a href="/shop">Milagu Store</a><span>/</span>'
            . '<span style="color:#0f172a;font-weight:600">Shopping Cart</span>'
            . '</nav>';

        $html .= '<div class="mck-head">'
            . '<h1>Shopping Cart</h1>'
            . ($itemCount > 0 ? '<span class="mck-head-sub">' . $itemCount . ' item' . ($itemCount === 1 ? '' : 's') . ' &middot; ' . self::e(CommerceRepository::formatMoney($subtotal, $currency)) . '</span>' : '')
            . '</div>';

        if ($notice !== '') {
            $cls = $noticeType === 'error' ? 'err' : 'ok';
            $html .= '<p class="mck-alert ' . $cls . '">' . self::e($notice) . '</p>';
        }

        if ($cart['items'] === []) {
            $html .= '<div class="mck-empty">'
                . '<div class="mck-empty-icon"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg></div>'
                . '<h2 style="margin:0 0 8px;font-size:22px">Your cart is empty</h2>'
                . '<p style="margin:0 0 22px;color:#64748b;font-size:14.5px;line-height:1.55">Explore themes, agency deployment kits, and digital bundles in the Milagu Store.</p>'
                . '<a class="mck-cta" href="/shop" style="max-width:240px;margin:0 auto">Browse Milagu Store &rarr;</a>'
                . '</div>';
        } else {
            $html .= '<div class="mck-grid"><div class="mck-items">';
            foreach ($cart['items'] as $ci) {
                $id = (int) $ci['id'];
                $slug = (string) ($ci['slug'] ?? '');
                $qty = max(1, (int) $ci['qty']);
                $typeLabel = ucfirst((string) ($ci['product_type'] ?? 'digital'));
                $itemCurr = (string) ($ci['currency'] ?? $currency);
                $unitStr = CommerceRepository::formatMoney((int) $ci['unit_price_cents'], $itemCurr);
                $lineStr = CommerceRepository::formatMoney((int) $ci['line_total_cents'], $itemCurr);
                $deliveryText = ($ci['product_type'] ?? 'digital') === 'physical' ? 'In stock &middot; Ready to ship' : 'In stock &middot; Instant digital delivery';

                $html .= '<article class="mck-item">'
                    . '<a class="mck-thumb" href="/shop/product/' . self::e($slug) . '">'
                    . '<img src="' . self::e(self::productImage($slug)) . '" alt="' . self::e($ci['title']) . '" loading="lazy">'
                    . '</a>'
                    . '<div class="mck-item-meta">'
                    . '<span class="mck-badge">' . self::e($typeLabel) . '</span>'
                    . '<h3 class="mck-item-title"><a href="/shop/product/' . self::e($slug) . '">' . self::e($ci['title']) . '</a></h3>'
                    . (!empty($ci['variant_label']) ? '<p style="margin:0 0 4px;font-size:12.5px;color:#475569">Variant: ' . self::e($ci['variant_label']) . '</p>' : '')
                    . '<p class="mck-item-sub">' . $deliveryText . '</p>'
                    . '<div class="mck-controls">'
                    . '<div class="mck-stepper">'
                    . '<form method="post" action="/shop/cart/update" style="margin:0">'
                    . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                    . '<input type="hidden" name="id" value="' . $id . '">'
                    . '<input type="hidden" name="qty" value="' . ($qty - 1) . '">'
                    . '<button class="mck-step-btn" type="submit" aria-label="Decrease quantity">&minus;</button>'
                    . '</form>'
                    . '<span class="mck-qty-val">' . $qty . '</span>'
                    . '<form method="post" action="/shop/cart/update" style="margin:0">'
                    . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                    . '<input type="hidden" name="id" value="' . $id . '">'
                    . '<input type="hidden" name="qty" value="' . ($qty + 1) . '">'
                    . '<button class="mck-step-btn" type="submit" aria-label="Increase quantity">+</button>'
                    . '</form>'
                    . '</div>'
                    . '<form method="post" action="/shop/cart/remove" style="margin:0">'
                    . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                    . '<input type="hidden" name="id" value="' . $id . '">'
                    . '<button class="mck-remove" type="submit">Remove</button>'
                    . '</form>'
                    . '</div></div>'
                    . '<div class="mck-price-col">'
                    . '<span class="mck-line-total">' . self::e($lineStr) . '</span>'
                    . '<span class="mck-unit">' . self::e($unitStr) . ' each</span>'
                    . '</div></article>';
            }
            $html .= '</div>';

            $html .= '<aside class="mck-summary">'
                . '<h2>Order Summary</h2>'
                . '<div class="mck-row"><span>Subtotal (' . $itemCount . ' item' . ($itemCount === 1 ? '' : 's') . ')</span><strong>' . self::e(CommerceRepository::formatMoney($subtotal, $currency)) . '</strong></div>'
                . '<div class="mck-row"><span>Delivery</span><span class="mck-free">' . ($hasPhysical ? 'Calculated at checkout' : 'FREE &middot; Instant') . '</span></div>'
                . '<div class="mck-row"><span>Estimated tax</span><span>' . self::e(CommerceRepository::formatMoney(0, $currency)) . '</span></div>'
                . '<div class="mck-row total"><span>Total</span><span>' . self::e(CommerceRepository::formatMoney($subtotal, $currency)) . '</span></div>'
                . '<a class="mck-cta" href="/shop/checkout">Proceed to Checkout &rarr;</a>'
                . '<a class="mck-sec-btn" href="/shop">&larr; Continue Shopping</a>'
                . '<div class="mck-trust">'
                . '<span>&#128274; CSRF-protected checkout &middot; server-side totals</span>'
                . '<span>&#9889; Instant signed order receipt token</span>'
                . '<span>&#9733; Isolated <code>commerce_*</code> database</span>'
                . '</div></aside></div>';
        }

        if ($suggestedProducts !== []) {
            $html .= '<section class="mck-section"><h2 style="margin:0;font-size:20px">Customers also added</h2><div class="mck-rel">';
            foreach ($suggestedProducts as $sp) {
                $sSlug = (string) ($sp['slug'] ?? '');
                $html .= '<a class="mck-rel-card" href="/shop/product/' . self::e($sSlug) . '">'
                    . '<img src="' . self::e(self::productImage($sSlug)) . '" alt="' . self::e($sp['title']) . '" loading="lazy">'
                    . '<div class="mck-rel-body"><strong style="font-size:14.5px">' . self::e($sp['title']) . '</strong>'
                    . '<span style="font-weight:800;font-size:14.5px;white-space:nowrap">' . self::e(CommerceRepository::formatMoney((int) $sp['price_cents'], (string) ($sp['currency'] ?? $currency))) . '</span></div></a>';
            }
            $html .= '</div></section>';
        }
        return $html . '</div>';
    }

    /**
     * Production-grade 2-column Checkout with step tracker, styled payment cards & sticky itemized summary.
     *
     * @param array{items: list<array<string, mixed>>, subtotal_cents: int, currency: string} $cart
     */
    public static function checkout(array $cart, string $csrf, string $error = '', string $defaultName = '', string $defaultEmail = ''): string
    {
        $currency = (string) ($cart['currency'] ?? 'USD');
        $subtotal = (int) ($cart['subtotal_cents'] ?? 0);
        $totalFormatted = CommerceRepository::formatMoney($subtotal, $currency);
        $hasPhysical = false;
        $itemCount = 0;
        foreach ($cart['items'] as $ci) {
            $itemCount += (int) ($ci['qty'] ?? 1);
            if (($ci['product_type'] ?? 'digital') === 'physical') {
                $hasPhysical = true;
            }
        }

        $html = '<style>
.mco-wrap{max-width:1180px;margin:0 auto;padding:4px 0 56px;font-family:Inter,ui-sans-serif,-apple-system,Segoe UI,Roboto,sans-serif;color:#0f172a}
.mco-wrap a{text-decoration:none}
.mco-steps{display:flex;align-items:center;gap:12px;margin:0 0 24px;padding:12px 18px;border:1px solid #e2e8f0;border-radius:14px;background:#f8fafc;font-size:13px;font-weight:600;color:#64748b;flex-wrap:wrap}
.mco-step{display:inline-flex;align-items:center;gap:7px}
.mco-step-num{width:22px;height:22px;border-radius:999px;background:#e2e8f0;color:#475569;font-size:11.5px;font-weight:800;display:grid;place-items:center}
.mco-step.done{color:#047857}
.mco-step.done .mco-step-num{background:#059669;color:#fff}
.mco-step.active{color:#0f172a}
.mco-step.active .mco-step-num{background:#0f172a;color:#fff}
.mco-sep{color:#cbd5e1}
.mco-grid{display:grid;grid-template-columns:minmax(0,1.25fr) 390px;gap:26px;align-items:start}
.mco-card{border:1px solid #e2e8f0;border-radius:18px;padding:28px;background:#fff;box-shadow:0 12px 34px -26px rgba(15,23,42,.35)}
.mco-card h1{margin:0 0 4px;font-size:26px;letter-spacing:-.025em}
.mco-sub{margin:0 0 22px;font-size:13.5px;color:#64748b}
.mco-sec-title{margin:20px 0 12px;font-size:14px;font-weight:800;text-transform:uppercase;letter-spacing:.04em;color:#475569;padding-top:18px;border-top:1px solid #f1f5f9}
.mco-sec-title.first{margin-top:0;padding-top:0;border-top:0}
.mco-fields{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.mco-field{display:grid;gap:6px;font-size:13px;font-weight:600;color:#1e293b}
.mco-field.full{grid-column:1/-1}
.mco-input,.mco-textarea{width:100%;box-sizing:border-box;padding:0 13px;border:1px solid #cbd5e1;border-radius:10px;font-size:14px;font-family:inherit;color:#0f172a;background:#fff;transition:border-color .12s ease,box-shadow .12s ease}
.mco-input{height:42px}
.mco-textarea{padding:10px 13px;resize:vertical}
.mco-input:focus,.mco-textarea:focus{outline:0;border-color:#0f172a;box-shadow:0 0 0 3px rgba(15,23,42,.08)}
.mco-methods{display:grid;gap:10px}
.mco-method{display:flex;align-items:flex-start;gap:12px;padding:14px 16px;border:1px solid #e2e8f0;border-radius:12px;background:#fff;cursor:pointer;transition:border-color .12s ease,background .12s ease}
.mco-method:hover{border-color:#94a3b8}
.mco-method:has(input:checked){border-color:#0f172a;background:#f8fafc;box-shadow:0 0 0 1px #0f172a}
.mco-method input{margin-top:3px}
.mco-method strong{display:block;font-size:14px;color:#0f172a}
.mco-method span{display:block;font-size:12.5px;color:#64748b;margin-top:2px}
.mco-submit{width:100%;height:48px;margin-top:22px;border:0;border-radius:999px;background:#ea580c;color:#fff;font-weight:800;font-size:15px;cursor:pointer;transition:background .12s ease}
.mco-submit:hover{background:#c2410c}
.mco-reassure{margin:12px 0 0;text-align:center;font-size:12.5px;color:#64748b}
.mco-summary{position:sticky;top:82px;border:1px solid #e2e8f0;border-radius:18px;padding:24px;background:#fff;box-shadow:0 18px 42px -26px rgba(15,23,42,.35)}
.mco-sum-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px}
.mco-sum-head h2{margin:0;font-size:18px}
.mco-sum-head a{font-size:12.5px;font-weight:600;color:#c2410c}
.mco-sum-items{display:grid;gap:12px;margin-bottom:16px}
.mco-sum-item{display:grid;grid-template-columns:64px minmax(0,1fr) auto;gap:12px;align-items:center}
.mco-sum-thumb{position:relative;aspect-ratio:16/10;border-radius:8px;overflow:hidden;border:1px solid #e2e8f0;background:#f1f5f9}
.mco-sum-thumb img{width:100%;height:100%;object-fit:cover;display:block}
.mco-sum-qty{position:absolute;top:-4px;right:-4px;min-width:19px;height:19px;padding:0 5px;border-radius:999px;background:#0f172a;color:#fff;font-size:11px;font-weight:800;display:grid;place-items:center}
.mco-sum-title{font-size:13.5px;font-weight:700;color:#0f172a;line-height:1.3}
.mco-sum-meta{font-size:12px;color:#64748b}
.mco-sum-price{font-size:14px;font-weight:700;color:#0f172a;white-space:nowrap}
.mco-row{display:flex;justify-content:space-between;padding:8px 0;font-size:14px;color:#334155;border-top:1px solid #f1f5f9}
.mco-row.total{padding-top:14px;margin-top:4px;border-top:1px solid #e2e8f0;font-size:20px;font-weight:800;color:#0f172a}
.mco-note{margin-top:14px;padding:11px 13px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;font-size:12px;color:#475569;line-height:1.5}
@media(max-width:960px){.mco-grid{grid-template-columns:1fr}.mco-summary{position:static}}
@media(max-width:600px){.mco-fields{grid-template-columns:1fr}}
</style><div class="mco-wrap">';

        $html .= '<div class="mco-steps">'
            . '<a class="mco-step done" href="/shop/cart"><span class="mco-step-num">&#10003;</span><span>Cart</span></a>'
            . '<span class="mco-sep">&rarr;</span>'
            . '<span class="mco-step active"><span class="mco-step-num">2</span><span>Details &amp; Payment</span></span>'
            . '<span class="mco-sep">&rarr;</span>'
            . '<span class="mco-step"><span class="mco-step-num">3</span><span>Order Receipt</span></span>'
            . '</div>';

        if ($error !== '') {
            $html .= '<p style="padding:12px 16px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-size:14px;margin:0 0 20px">' . self::e($error) . '</p>';
        }
        if ($cart['items'] === []) {
            return $html . '<div class="mco-card" style="text-align:center;padding:44px 28px"><h2 style="margin:0 0 8px">Your cart is empty</h2><p style="margin:0 0 20px;color:#64748b">Add a product from the Milagu Store before checking out.</p><a href="/shop" style="display:inline-flex;align-items:center;height:42px;padding:0 22px;border-radius:999px;background:#0f172a;color:#fff;font-weight:700">Browse Store &rarr;</a></div></div>';
        }

        $html .= '<div class="mco-grid">';
        $html .= '<form class="mco-card" method="post" action="/shop/checkout">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<h1>Checkout</h1>'
            . '<p class="mco-sub">Complete your details below. Totals are always calculated and verified server-side.</p>'
            . '<div class="mco-sec-title first">1. Contact &amp; Delivery</div>'
            . '<div class="mco-fields">'
            . '<label class="mco-field">Full Name<input class="mco-input" name="customer_name" value="' . self::e($defaultName) . '" placeholder="Alex Rivera" required></label>'
            . '<label class="mco-field">Email Address<input class="mco-input" type="email" name="customer_email" value="' . self::e($defaultEmail) . '" placeholder="you@example.com" required></label>'
            . '<label class="mco-field full">Shipping Address ' . ($hasPhysical ? '(required for physical items)' : '(optional &mdash; digital items delivered via receipt)') . '<textarea class="mco-textarea" name="shipping_address" rows="3" placeholder="Street address, city, postal code, country"></textarea></label>'
            . '</div>'
            . '<div class="mco-sec-title">2. Payment Method</div>'
            . '<div class="mco-methods">'
            . '<label class="mco-method"><input type="radio" name="payment_method" value="invoice" checked><div><strong>Manual Invoice / Bank Transfer</strong><span>Generates an order number and hashed receipt immediately (active adapter: <code>manual</code>).</span></div></label>'
            . '<label class="mco-method"><input type="radio" name="payment_method" value="card"><div><strong>Credit / Debit Card (Adapter Ready)</strong><span>Plug in Stripe or Razorpay via <code>PaymentAdapterInterface</code> for live card capture.</span></div></label>'
            . '<label class="mco-method"><input type="radio" name="payment_method" value="upi"><div><strong>UPI / Instant Transfer (Adapter Ready)</strong><span>Supports instant webhook confirmation on production storefronts.</span></div></label>'
            . '</div>'
            . '<button class="mco-submit" type="submit">Place Order &mdash; ' . self::e($totalFormatted) . ' &rarr;</button>'
            . '<p class="mco-reassure">&#128274; CSRF-protected &middot; Atomic stock verification &middot; Signed order receipt</p>'
            . '</form>';

        // Sticky Order Summary
        $html .= '<aside class="mco-summary">'
            . '<div class="mco-sum-head"><h2>Order Summary (' . $itemCount . ')</h2><a href="/shop/cart">Edit cart</a></div>'
            . '<div class="mco-sum-items">';
        foreach ($cart['items'] as $ci) {
            $slug = (string) ($ci['slug'] ?? '');
            $qty = max(1, (int) $ci['qty']);
            $itemCurr = (string) ($ci['currency'] ?? $currency);
            $html .= '<div class="mco-sum-item">'
                . '<div class="mco-sum-thumb"><img src="' . self::e(self::productImage($slug)) . '" alt="' . self::e($ci['title']) . '" loading="lazy"><span class="mco-sum-qty">' . $qty . '</span></div>'
                . '<div style="min-width:0"><div class="mco-sum-title">' . self::e($ci['title']) . '</div><div class="mco-sum-meta">' . self::e(ucfirst((string) ($ci['product_type'] ?? 'digital'))) . '</div></div>'
                . '<div class="mco-sum-price">' . self::e(CommerceRepository::formatMoney((int) $ci['line_total_cents'], $itemCurr)) . '</div>'
                . '</div>';
        }
        $html .= '</div>'
            . '<div class="mco-row"><span>Subtotal</span><strong>' . self::e($totalFormatted) . '</strong></div>'
            . '<div class="mco-row"><span>Delivery</span><span style="color:#047857;font-weight:700">' . ($hasPhysical ? 'Standard' : 'FREE') . '</span></div>'
            . '<div class="mco-row"><span>Tax</span><span>' . self::e(CommerceRepository::formatMoney(0, $currency)) . '</span></div>'
            . '<div class="mco-row total"><span>Total</span><span>' . self::e($totalFormatted) . '</span></div>'
            . '<div class="mco-note"><strong>Demo Sandbox Note:</strong> No real payment is charged. Placing an order creates a real row in <code>commerce_orders</code>, emits <code>commerce.order.created</code> on the EventBus, and opens your tokenized receipt page.</div>'
            . '</aside></div></div>';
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
