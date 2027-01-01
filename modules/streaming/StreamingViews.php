<?php

declare(strict_types=1);

namespace Milagu\Modules\Streaming;

use Milagu\Core\Module\AdminShell;

/**
 * Presentation helpers for Milagu Stream (modern video platform UI) & native Admin console.
 * Strict CSP: zero inline JS or event handlers. Original Milagu Stream branding.
 */
final class StreamingViews
{
    private static function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function fmtDuration(int $sec): string
    {
        if ($sec <= 0) {
            return 'LIVE';
        }
        $h = intdiv($sec, 3600);
        $m = intdiv($sec % 3600, 60);
        $s = $sec % 60;
        return $h > 0
            ? sprintf('%d:%02d:%02d', $h, $m, $s)
            : sprintf('%d:%02d', $m, $s);
    }

    private static function fmtViews(int $n): string
    {
        if ($n >= 1_000_000) {
            return number_format($n / 1_000_000, 1) . 'M views';
        }
        if ($n >= 1_000) {
            return number_format($n / 1_000, 1) . 'K views';
        }
        return number_format($n) . ' views';
    }

    private static function coverPalette(string $slug): string
    {
        $palettes = [
            'linear-gradient(135deg,#0f172a 0%,#1d4ed8 55%,#38bdf8 100%)',
            'linear-gradient(135deg,#18181b 0%,#9a3412 58%,#fb923c 100%)',
            'linear-gradient(135deg,#022c22 0%,#047857 55%,#34d399 100%)',
            'linear-gradient(135deg,#1e1b4b 0%,#4338ca 55%,#a78bfa 100%)',
            'linear-gradient(135deg,#3b0764 0%,#7e22ce 55%,#e879f9 100%)',
            'linear-gradient(135deg,#0c4a6e 0%,#0284c7 55%,#7dd3fc 100%)',
        ];
        return $palettes[abs(crc32($slug)) % count($palettes)];
    }

    private static function styles(): string
    {
        return '<style>
.ms-wrap{max-width:1280px;margin:0 auto;padding:4px 0 40px;font-family:Inter,ui-sans-serif,-apple-system,Segoe UI,Roboto,sans-serif;color:#0f172a}
.ms-wrap a{text-decoration:none}
.ms-wrap a.ms-card,.ms-wrap a.ms-next-item,.ms-wrap a.ms-chip{color:#0f172a}
.ms-wrap a.ms-chip.active,.ms-wrap a.ms-sub-btn,.ms-wrap a.ms-hero{color:#fff}
.ms-topbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px;margin-bottom:20px}
.ms-brand-row{display:flex;align-items:center;gap:10px}
.ms-logo{width:34px;height:34px;border-radius:10px;background:linear-gradient(135deg,#c2410c,#ea580c);color:#fff;display:grid;place-items:center;font-weight:900;font-size:15px;box-shadow:0 6px 16px -6px rgba(194,65,12,.55)}
.ms-brand-row strong{font-size:19px;letter-spacing:-.02em}
.ms-brand-row span{font-size:12px;color:#64748b;font-weight:500}
.ms-search{display:flex;align-items:center;flex:1;max-width:520px;border:1px solid #cbd5e1;border-radius:999px;background:#fff;overflow:hidden;box-shadow:0 1px 2px rgba(15,23,42,.04)}
.ms-search input{flex:1;border:0;outline:0;height:40px;padding:0 16px;font-size:14px;color:#0f172a;background:transparent}
.ms-search button{height:40px;padding:0 18px;border:0;border-left:1px solid #e2e8f0;background:#f8fafc;color:#0f172a;font-weight:600;font-size:13px;cursor:pointer}
.ms-search button:hover{background:#e2e8f0}
.ms-chips{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:22px}
.ms-chip{display:inline-flex;align-items:center;height:34px;padding:0 14px;border-radius:999px;background:#f1f5f9;color:#0f172a;font-size:13px;font-weight:600;text-decoration:none;border:1px solid transparent;transition:all .14s ease}
.ms-chip:hover{background:#e2e8f0}
.ms-chip.active{background:#0f172a;color:#fff}
.ms-hero{display:grid;grid-template-columns:1.35fr 1fr;gap:0;border-radius:18px;overflow:hidden;background:#0b1120;color:#fff;margin-bottom:28px;box-shadow:0 24px 50px -28px rgba(15,23,42,.55);text-decoration:none}
.ms-hero-media{position:relative;min-height:270px;display:flex;align-items:center;justify-content:center;overflow:hidden}
.ms-hero-media img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.ms-hero-scrim{position:absolute;inset:0;background:linear-gradient(90deg,rgba(2,6,23,.25) 0%,rgba(2,6,23,.55) 100%)}
.ms-play-ring{position:relative;z-index:2;width:68px;height:68px;border-radius:999px;background:rgba(15,23,42,.68);border:2px solid rgba(255,255,255,.88);display:grid;place-items:center;color:#fff;font-size:24px;padding-left:4px;backdrop-filter:blur(6px);transition:transform .16s ease}
.ms-hero:hover .ms-play-ring{transform:scale(1.07)}
.ms-thumb img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:transform .28s ease}
.ms-card:hover .ms-thumb img{transform:scale(1.04)}
.ms-thumb-scrim{position:absolute;inset:0;background:linear-gradient(180deg,rgba(2,6,23,.18) 0%,rgba(2,6,23,.05) 45%,rgba(2,6,23,.42) 100%)}
.ms-thumb-play{position:relative;z-index:2;width:46px;height:46px;border-radius:999px;background:rgba(15,23,42,.58);border:1.5px solid rgba(255,255,255,.85);display:grid;place-items:center;font-size:16px;padding-left:3px;backdrop-filter:blur(4px)}
.ms-thumb-label{position:absolute;z-index:3;left:10px;top:10px;font-size:10.5px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;padding:3px 8px;border-radius:6px;background:rgba(15,23,42,.74);color:#fff;backdrop-filter:blur(4px)}
.ms-thumb-label.lock{background:rgba(194,65,12,.94)}
.ms-thumb-label.free{background:rgba(4,120,87,.92)}
.ms-dur{position:absolute;z-index:3;right:8px;bottom:8px;background:rgba(2,6,23,.88);color:#fff;font-size:11.5px;font-weight:700;padding:2px 7px;border-radius:5px;font-variant-numeric:tabular-nums}
.ms-next-thumb img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.ms-hero-body{padding:28px 30px;display:flex;flex-direction:column;justify-content:center;gap:12px}
.ms-hero-tag{display:inline-flex;align-self:flex-start;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;background:rgba(251,146,60,.2);color:#fdba74;border:1px solid rgba(251,146,60,.35)}
.ms-hero-body h2{margin:0;font-size:26px;line-height:1.2;letter-spacing:-.02em;color:#fff}
.ms-hero-body p{margin:0;font-size:14px;color:#cbd5e1;line-height:1.55}
.ms-hero-meta{font-size:12.5px;color:#94a3b8}
.ms-hero-cta{display:inline-flex;align-self:flex-start;align-items:center;gap:8px;height:40px;padding:0 20px;border-radius:10px;background:#ea580c;color:#fff;font-weight:700;font-size:14px;margin-top:4px}
.ms-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:22px 18px}
.ms-card{display:flex;flex-direction:column;text-decoration:none;color:inherit;transition:transform .16s ease}
.ms-card:hover{transform:translateY(-3px)}
.ms-thumb{position:relative;aspect-ratio:16/9;border-radius:14px;overflow:hidden;display:flex;align-items:center;justify-content:center;color:#fff;background:#0f172a;box-shadow:0 8px 24px -14px rgba(15,23,42,.35)}
.ms-thumb img{width:100%;height:100%;object-fit:cover}
.ms-thumb-label{position:absolute;left:12px;top:10px;font-size:10.5px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;padding:3px 8px;border-radius:6px;background:rgba(15,23,42,.68);color:#fff;backdrop-filter:blur(4px)}
.ms-thumb-label.lock{background:rgba(194,65,12,.92)}
.ms-thumb-label.free{background:rgba(4,120,87,.9)}
.ms-thumb-play{width:46px;height:46px;border-radius:999px;background:rgba(255,255,255,.22);border:1.5px solid rgba(255,255,255,.72);display:grid;place-items:center;font-size:16px;padding-left:3px;backdrop-filter:blur(4px)}
.ms-dur{position:absolute;right:8px;bottom:8px;background:rgba(2,6,23,.86);color:#fff;font-size:11.5px;font-weight:700;padding:2px 7px;border-radius:5px;font-variant-numeric:tabular-nums}
.ms-meta-row{display:flex;gap:11px;padding-top:11px;align-items:flex-start}
.ms-avatar{width:34px;height:34px;border-radius:999px;background:#0f172a;color:#fff;font-weight:800;font-size:13px;display:grid;place-items:center;flex-shrink:0}
.ms-title{margin:0 0 4px;font-size:15px;font-weight:700;line-height:1.32;color:#0f172a;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.ms-sub{margin:0;font-size:12.5px;color:#64748b;line-height:1.4}
.ms-watch{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:24px;align-items:start}
.ms-stage{aspect-ratio:16/9;border-radius:16px;overflow:hidden;background:#020617;box-shadow:0 20px 50px -24px rgba(2,6,23,.65);display:flex;align-items:center;justify-content:center}
.ms-stage video{width:100%;height:100%;display:block;background:#020617}
.ms-audio-stage{border-radius:16px;padding:34px;background:linear-gradient(135deg,#0f172a,#1e293b);color:#fff}
.ms-audio-stage audio{width:100%;margin-top:18px}
.ms-paywall{position:relative;min-height:380px;border-radius:16px;overflow:hidden;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:40px 32px;color:#fff;background:linear-gradient(135deg,#0f172a 0%,#312e81 55%,#7c2d12 100%);box-shadow:0 20px 50px -24px rgba(2,6,23,.65)}
.ms-paywall h2{margin:12px 0 10px;font-size:26px;line-height:1.25;color:#fff;max-width:620px}
.ms-paywall p{margin:0 0 24px;color:#e2e8f0;max-width:500px;font-size:14.5px;line-height:1.6}
.ms-watch-title{margin:16px 0 10px;font-size:22px;font-weight:800;letter-spacing:-.02em;line-height:1.28}
.ms-channel-bar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding-bottom:14px;border-bottom:1px solid #e2e8f0}
.ms-channel{display:flex;align-items:center;gap:12px}
.ms-sub-btn{display:inline-flex;align-items:center;height:36px;padding:0 16px;border-radius:999px;background:#0f172a;color:#fff;font-size:13px;font-weight:700;text-decoration:none}
.ms-actions{display:flex;gap:8px;flex-wrap:wrap}
.ms-pill{display:inline-flex;align-items:center;height:34px;padding:0 13px;border-radius:999px;background:#f1f5f9;color:#0f172a;font-size:12.5px;font-weight:600;text-decoration:none}
.ms-desc{margin-top:14px;padding:16px 18px;border-radius:14px;background:#f1f5f9;font-size:14px;line-height:1.6;color:#1e293b}
.ms-desc-meta{font-weight:700;font-size:13px;margin-bottom:6px;color:#0f172a}
.ms-rail h3{margin:0 0 12px;font-size:15px;font-weight:800;letter-spacing:-.01em}
.ms-next-item{display:grid;grid-template-columns:152px minmax(0,1fr);gap:10px;text-decoration:none;color:inherit;margin-bottom:12px;padding:6px;border-radius:10px;transition:background .12s ease}
.ms-next-item:hover{background:#f1f5f9}
.ms-next-thumb{position:relative;aspect-ratio:16/9;border-radius:9px;overflow:hidden;display:grid;place-items:center;color:#fff;font-size:13px}
.ms-next-title{margin:0 0 4px;font-size:13.5px;font-weight:700;line-height:1.3;color:#0f172a;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
@media(max-width:980px){.ms-hero,.ms-watch{grid-template-columns:1fr}.ms-hero-media{min-height:200px}}
</style>';
    }

    /** @param list<array<string, mixed>> $videos */
    public static function catalog(array $videos, string $query = '', string $filter = 'all'): string
    {
        $q = trim($query);
        $f = strtolower(trim($filter));
        if (!in_array($f, ['all', 'free', 'subscriber', 'paid', 'video', 'audio'], true)) {
            $f = 'all';
        }

        $filtered = [];
        foreach ($videos as $v) {
            if ($f === 'free' || $f === 'subscriber' || $f === 'paid') {
                if (($v['access_mode'] ?? 'free') !== $f) {
                    continue;
                }
            } elseif ($f === 'video' || $f === 'audio') {
                if (($v['media_kind'] ?? 'video') !== $f) {
                    continue;
                }
            }
            if ($q !== '') {
                $hay = strtolower(((string) ($v['title'] ?? '')) . ' ' . ((string) ($v['summary'] ?? '')));
                if (!str_contains($hay, strtolower($q))) {
                    continue;
                }
            }
            $filtered[] = $v;
        }

        $html = self::styles() . '<div class="ms-wrap">';
        $html .= '<div class="ms-topbar">'
            . '<div class="ms-brand-row"><div class="ms-logo">&#9654;</div><div><strong>Milagu Stream</strong><br><span>Video &amp; Audio Platform &middot; Signed HLS CDN</span></div></div>'
            . '<form class="ms-search" method="get" action="/watch">'
            . '<input type="hidden" name="filter" value="' . self::e($f) . '">'
            . '<input type="search" name="q" value="' . self::e($q) . '" placeholder="Search streams, tutorials, workshops...">'
            . '<button type="submit">Search</button>'
            . '</form></div>';

        $chips = [
            'all' => 'All',
            'video' => 'Videos',
            'audio' => 'Audio & Podcasts',
            'free' => 'Free',
            'subscriber' => 'Members Only',
            'paid' => 'Premium',
        ];
        $html .= '<div class="ms-chips">';
        foreach ($chips as $key => $label) {
            $href = '/watch?filter=' . rawurlencode($key) . ($q !== '' ? '&q=' . rawurlencode($q) : '');
            $cls = $f === $key ? 'ms-chip active' : 'ms-chip';
            $html .= '<a class="' . $cls . '" href="' . self::e($href) . '">' . self::e($label) . '</a>';
        }
        $html .= '</div>';

        if ($filtered === []) {
            return $html . '<div style="border:1px solid #e2e8f0;border-radius:16px;padding:42px;text-align:center;background:#fff"><h3 style="margin:0 0 8px">No matching streams</h3><p style="margin:0;color:#64748b">Try clearing your filter or publish a new stream in <code>/admin/streaming</code>.</p></div></div>';
        }

        // Featured spotlight hero on unfiltered catalog view (prefer a FREE playable video first).
        $gridVideos = $filtered;
        if ($q === '' && $f === 'all' && count($filtered) >= 2) {
            $heroIdx = 0;
            foreach ($filtered as $i => $cand) {
                if (($cand['access_mode'] ?? 'free') === 'free' && ($cand['media_kind'] ?? 'video') === 'video') {
                    $heroIdx = $i;
                    break;
                }
            }
            $hero = $gridVideos[$heroIdx];
            array_splice($gridVideos, $heroIdx, 1);
            $heroMode = (string) ($hero['access_mode'] ?? 'free');
            $heroDur = self::fmtDuration((int) ($hero['duration_sec'] ?? 0));
            $heroPoster = (string) ($hero['poster_url'] ?? '');
            $html .= '<a class="ms-hero" href="/watch/' . self::e($hero['slug']) . '">'
                . '<div class="ms-hero-media" style="background:' . self::coverPalette((string) $hero['slug']) . '">'
                . ($heroPoster !== '' ? '<img src="' . self::e($heroPoster) . '" alt="' . self::e($hero['title']) . '" loading="eager">' : '')
                . '<div class="ms-hero-scrim"></div>'
                . '<div class="ms-play-ring">&#9654;</div>'
                . '<span class="ms-dur">' . self::e($heroDur) . '</span>'
                . '</div>'
                . '<div class="ms-hero-body">'
                . '<span class="ms-hero-tag">Featured &middot; ' . self::e(ucfirst($heroMode)) . '</span>'
                . '<h2>' . self::e($hero['title']) . '</h2>'
                . '<p>' . self::e($hero['summary'] ?? '') . '</p>'
                . '<div class="ms-hero-meta">Milagu Originals &middot; ' . self::e(self::fmtViews((int) ($hero['view_count'] ?? 0))) . ' &middot; ' . self::e($heroDur) . '</div>'
                . '<span class="ms-hero-cta">&#9654; Watch Now</span>'
                . '</div></a>';
        }

        $html .= '<div class="ms-grid">';
        foreach ($gridVideos as $v) {
            $mode = (string) ($v['access_mode'] ?? 'free');
            $kind = (string) ($v['media_kind'] ?? 'video');
            $slug = (string) ($v['slug'] ?? '');
            $dur = self::fmtDuration((int) ($v['duration_sec'] ?? 0));
            $badgeCls = $mode === 'free' ? 'ms-thumb-label free' : 'ms-thumb-label lock';
            $badgeTxt = $mode === 'free' ? 'Free' : ucfirst($mode);
            $poster = (string) ($v['poster_url'] ?? '');
            $html .= '<a class="ms-card" href="/watch/' . self::e($slug) . '">'
                . '<div class="ms-thumb" style="background:' . self::coverPalette($slug) . '">';
            if ($poster !== '') {
                $html .= '<img src="' . self::e($poster) . '" alt="' . self::e($v['title']) . '" loading="lazy">';
            }
            $html .= '<div class="ms-thumb-scrim"></div>'
                . '<div class="ms-thumb-play">' . ($kind === 'audio' ? '&#9835;' : '&#9654;') . '</div>'
                . '<span class="' . $badgeCls . '">' . self::e($badgeTxt) . '</span>'
                . '<span class="ms-dur">' . self::e($dur) . '</span>'
                . '</div>'
                . '<div class="ms-meta-row">'
                . '<div class="ms-avatar">M</div>'
                . '<div><h3 class="ms-title">' . self::e($v['title']) . '</h3>'
                . '<p class="ms-sub">Milagu Originals &middot; ' . self::e(ucfirst($kind)) . '<br>' . self::e(self::fmtViews((int) ($v['view_count'] ?? 0))) . '</p></div>'
                . '</div></a>';
        }
        return $html . '</div></div>';
    }

    /**
     * @param array<string, mixed> $video
     * @param list<array<string, mixed>> $upNext
     */
    public static function player(array $video, bool $hasAccess, string $signedUrl, array $upNext = []): string
    {
        $slug = (string) ($video['slug'] ?? '');
        $mode = (string) ($video['access_mode'] ?? 'free');
        $kind = (string) ($video['media_kind'] ?? 'video');
        $views = self::fmtViews((int) ($video['view_count'] ?? 0));
        $dur = self::fmtDuration((int) ($video['duration_sec'] ?? 0));

        $html = self::styles() . '<div class="ms-wrap">';
        $html .= '<p style="margin:0 0 14px"><a href="/watch" style="color:#475569;font-weight:600;font-size:13.5px;text-decoration:none">&larr; Back to Milagu Stream</a></p>';
        $html .= '<div class="ms-watch"><div>';

        if (!$hasAccess) {
            $html .= '<div class="ms-paywall">'
                . '<span class="ms-hero-tag">' . self::e(ucfirst($mode)) . ' Access Required</span>'
                . '<h2>Unlock &ldquo;' . self::e($video['title']) . '&rdquo;</h2>'
                . '<p>This stream uses Milagu&rsquo;s isolated entitlement paywall and short-lived HMAC-signed HLS CDN URLs. Subscribe via Billing or purchase via Shop to unlock instantly.</p>'
                . '<div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center">'
                . '<a href="/billing" style="padding:11px 22px;border-radius:999px;background:#ea580c;color:#fff;font-weight:700;text-decoration:none;font-size:14px">Unlock with Membership</a>'
                . '<a href="/shop" style="padding:11px 22px;border-radius:999px;background:rgba(255,255,255,.16);border:1px solid rgba(255,255,255,.35);color:#fff;font-weight:600;text-decoration:none;font-size:14px">Buy in Shop</a>'
                . '</div></div>';
        } elseif ($kind === 'audio') {
            $html .= '<div class="ms-audio-stage">'
                . '<span class="ms-hero-tag">Audio Stream &middot; ' . self::e($dur) . '</span>'
                . '<h2 style="margin:12px 0 6px;color:#fff">' . self::e($video['title']) . '</h2>'
                . '<p style="margin:0;color:#cbd5e1;font-size:14px">' . self::e($video['summary'] ?? '') . '</p>'
                . '<audio controls preload="metadata" src="' . self::e($signedUrl) . '"></audio>'
                . '</div>';
        } else {
            $poster = (string) ($video['poster_url'] ?? '');
            $posterAttr = $poster !== '' ? ' poster="' . self::e($poster) . '"' : '';
            $html .= '<div class="ms-stage"><video controls playsinline preload="metadata"' . $posterAttr . ' src="' . self::e($signedUrl) . '"></video></div>';
        }

        $html .= '<h1 class="ms-watch-title">' . self::e($video['title']) . '</h1>'
            . '<div class="ms-channel-bar">'
            . '<div class="ms-channel"><div class="ms-avatar" style="width:40px;height:40px;font-size:15px">M</div>'
            . '<div><strong style="font-size:14.5px">Milagu Originals</strong><div style="font-size:12px;color:#64748b">Official Engineering Channel &middot; Verified</div></div>'
            . '<a class="ms-sub-btn" href="/billing">Subscribe</a></div>'
            . '<div class="ms-actions">'
            . '<span class="ms-pill">' . self::e($views) . '</span>'
            . '<span class="ms-pill">' . self::e($dur) . '</span>'
            . '<a class="ms-pill" href="/courses">Related Courses &rarr;</a>'
            . '</div></div>';

        $html .= '<div class="ms-desc">'
            . '<div class="ms-desc-meta">' . self::e($views) . ' &middot; Signed CDN TTL: 1 hour &middot; Access: ' . self::e(ucfirst($mode)) . '</div>'
            . '<p style="margin:0">' . self::e($video['summary'] ?? 'No description provided.') . '</p>'
            . '</div></div>';

        // Right rail: Up Next playlist
        $html .= '<aside class="ms-rail"><h3>Up Next</h3>';
        $shown = 0;
        foreach ($upNext as $item) {
            if (($item['slug'] ?? '') === $slug) {
                continue;
            }
            $shown++;
            $iSlug = (string) ($item['slug'] ?? '');
            $iMode = (string) ($item['access_mode'] ?? 'free');
            $iPoster = (string) ($item['poster_url'] ?? '');
            $html .= '<a class="ms-next-item" href="/watch/' . self::e($iSlug) . '">'
                . '<div class="ms-next-thumb" style="background:' . self::coverPalette($iSlug) . '">'
                . ($iPoster !== '' ? '<img src="' . self::e($iPoster) . '" alt="' . self::e($item['title']) . '" loading="lazy">' : '')
                . '<span style="position:relative;z-index:2;text-shadow:0 1px 6px rgba(0,0,0,.75)">' . (($item['media_kind'] ?? 'video') === 'audio' ? '&#9835;' : '&#9654;') . '</span>'
                . '<span class="ms-dur" style="font-size:10.5px;padding:1px 5px">' . self::e(self::fmtDuration((int) ($item['duration_sec'] ?? 0))) . '</span>'
                . '</div>'
                . '<div><p class="ms-next-title">' . self::e($item['title']) . '</p>'
                . '<p class="ms-sub">Milagu Originals<br>' . self::e(self::fmtViews((int) ($item['view_count'] ?? 0))) . ($iMode !== 'free' ? ' &middot; ' . self::e(ucfirst($iMode)) : '') . '</p></div>'
                . '</a>';
            if ($shown >= 8) {
                break;
            }
        }
        if ($shown === 0) {
            $html .= '<p class="ms-sub">No additional streams published yet.</p>';
        }
        return $html . '</aside></div></div>';
    }

    /**
     * Native Admin Streaming screen wrapped in shared AdminShell (zero inline JS / event handlers).
     *
     * @param list<array<string, mixed>> $videos
     * @param list<array<string, mixed>> $entitlements
     * @param array<string, mixed>|null $user
     */
    public static function admin(array $videos, array $entitlements, string $csrf, string $flash = '', ?array $user = null, string $flashType = 'success'): string
    {
        $body = '<div class="mlg-page-head">'
            . '<div><h1 class="mlg-page-title">Video &amp; Audio Streaming</h1><p class="mlg-page-desc">Isolated <code class="inline">streaming_*</code> module &middot; optional <code class="inline">DB_STREAMING_DSN</code> split &middot; signed external HLS/CDN playback</p></div>'
            . '<div class="mlg-head-actions"><a class="mlg-btn mlg-btn-secondary" href="/watch" target="_blank" rel="noopener">View Library &nearr;</a></div></div>';

        $body .= '<div class="mlg-card">'
            . '<div class="mlg-card-head"><h2 class="mlg-card-title">Add / Update Stream</h2></div>'
            . '<form method="post" action="/admin/streaming/videos/save" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input class="mlg-input" name="title" placeholder="Stream title" required>'
            . '<input class="mlg-input" name="slug" placeholder="stream-slug" required>'
            . '<select class="mlg-select" name="media_kind"><option value="video">Video</option><option value="audio">Audio</option></select>'
            . '<select class="mlg-select" name="access_mode"><option value="free">Free</option><option value="subscriber">Subscriber</option><option value="paid">Paid</option></select>'
            . '<input class="mlg-input" name="duration_sec" type="number" min="0" value="0" placeholder="Duration (sec)">'
            . '<input class="mlg-input" name="stream_url" type="url" placeholder="https://cdn.example.com/video.m3u8" required style="grid-column:1/-1">'
            . '<input class="mlg-input" name="summary" placeholder="Short summary" style="grid-column:1/-1">'
            . '<div><button class="mlg-btn mlg-btn-primary" type="submit">Save Stream</button></div>'
            . '</form></div>';

        $body .= '<div class="mlg-card">'
            . '<div class="mlg-card-head"><h2 class="mlg-card-title">Grant Viewer Access</h2></div>'
            . '<form method="post" action="/admin/streaming/entitlements/grant" style="display:flex;gap:10px;flex-wrap:wrap">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<select class="mlg-select" name="video_slug" required style="width:auto;min-width:180px">';
        foreach ($videos as $v) {
            $body .= '<option value="' . self::e($v['slug']) . '">' . self::e($v['title']) . '</option>';
        }
        $body .= '</select>'
            . '<input class="mlg-input" name="viewer_email" type="email" placeholder="viewer@example.com" required style="flex:1;min-width:220px">'
            . '<button class="mlg-btn mlg-btn-primary" type="submit">Grant Access</button>'
            . '</form></div>';

        $body .= '<div class="mlg-card">'
            . '<div class="mlg-card-head"><h2 class="mlg-card-title">Entitlements (' . count($entitlements) . ')</h2></div>'
            . '<div class="mlg-table-wrap"><table class="mlg-table"><thead><tr><th>Stream</th><th>Viewer</th><th>Source</th></tr></thead><tbody>';
        if ($entitlements === []) {
            $body .= '<tr><td colspan="3" class="mlg-empty">No viewer entitlements yet.</td></tr>';
        }
        foreach ($entitlements as $en) {
            $body .= '<tr><td class="mlg-table-primary">' . self::e($en['video_title']) . '</td>'
                . '<td>' . self::e($en['viewer_email']) . '</td>'
                . '<td><code class="inline">' . self::e($en['source']) . '</code></td></tr>';
        }
        $body .= '</tbody></table></div></div>';

        return AdminShell::render('Streaming', 'streaming', $body, $csrf, $flash, $user, $flashType);
    }
}
