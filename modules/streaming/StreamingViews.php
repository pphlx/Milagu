<?php

declare(strict_types=1);

namespace Milagu\Modules\Streaming;

use Milagu\Core\Module\AdminShell;

/**
 * Presentation helpers for Milagu Stream (YouTube-class app UI) & native Admin console.
 * Strict CSP: zero inline JS or event handlers. Infinite scroll runs via theme.js.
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

    /**
     * @param list<array<string, mixed>> $videos
     * @return list<array<string, mixed>>
     */
    private static function filterVideos(array $videos, string $query, string $filter): array
    {
        $q = strtolower(trim($query));
        $f = strtolower(trim($filter));
        if (!in_array($f, ['all', 'free', 'subscriber', 'paid', 'video', 'audio'], true)) {
            $f = 'all';
        }
        $out = [];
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
                if (!str_contains($hay, $q)) {
                    continue;
                }
            }
            $out[] = $v;
        }
        return $out;
    }

    private static function styles(): string
    {
        return '<style>
.ms-app{display:grid;grid-template-columns:76px minmax(0,1fr);gap:22px;width:100%;max-width:none;margin:0;padding:4px 0 48px;font-family:Inter,ui-sans-serif,-apple-system,Segoe UI,Roboto,sans-serif;color:#0f172a}
.ms-app a,.ms-wrap a{text-decoration:none}
.ms-app a.ms-card,.ms-wrap a.ms-next-item,.ms-app a.ms-chip,.ms-app a.ms-rail-btn{color:#0f172a}
.ms-app a.ms-chip.active,.ms-wrap a.ms-sub-btn{color:#fff}
.ms-side{position:sticky;top:76px;align-self:start;display:flex;flex-direction:column;gap:4px}
.ms-rail-btn{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:5px;padding:12px 4px;border-radius:12px;font-size:10.5px;font-weight:600;color:#334155;transition:background .12s ease}
.ms-rail-btn:hover,.ms-rail-btn.active{background:#f1f5f9;color:#0f172a}
.ms-rail-btn svg{width:20px;height:20px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
.ms-feed-top{position:sticky;top:66px;z-index:10;background:rgba(255,255,255,.94);backdrop-filter:blur(8px);padding:8px 0 14px;margin-bottom:10px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px}
.ms-chips{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.ms-chip{display:inline-flex;align-items:center;height:34px;padding:0 14px;border-radius:9px;background:#f1f5f9;color:#0f172a;font-size:13px;font-weight:600;transition:background .12s ease}
.ms-chip:hover{background:#e2e8f0}
.ms-chip.active{background:#0f172a;color:#fff}
.ms-search{display:flex;align-items:center;width:100%;max-width:340px;border:1px solid #d1d5db;border-radius:999px;background:#fff;overflow:hidden}
.ms-search input{flex:1;border:0;outline:0;height:36px;padding:0 14px;font-size:13.5px;color:#0f172a;background:transparent}
.ms-search button{height:36px;padding:0 14px;border:0;border-left:1px solid #e5e7eb;background:#f9fafb;color:#0f172a;font-weight:600;font-size:12.5px;cursor:pointer}
.ms-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:26px 18px}
.ms-card{display:flex;flex-direction:column;transition:transform .14s ease}
.ms-thumb{position:relative;aspect-ratio:16/9;border-radius:12px;overflow:hidden;background:#0f172a}
.ms-thumb img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block;transition:transform .24s ease}
.ms-card:hover .ms-thumb img{transform:scale(1.03)}
.ms-dur{position:absolute;z-index:2;right:8px;bottom:8px;background:rgba(2,6,23,.84);color:#fff;font-size:11.5px;font-weight:700;padding:2px 6px;border-radius:5px;font-variant-numeric:tabular-nums}
.ms-tag{position:absolute;z-index:2;left:8px;bottom:8px;font-size:10px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;padding:2px 6px;border-radius:4px;background:rgba(194,65,12,.92);color:#fff}
.ms-meta-row{display:flex;gap:11px;padding-top:11px;align-items:flex-start}
.ms-avatar{width:36px;height:36px;border-radius:999px;background:#0f172a;color:#fff;font-weight:800;font-size:13px;display:grid;place-items:center;flex-shrink:0}
.ms-title{margin:0 0 4px;font-size:15px;font-weight:700;line-height:1.34;color:#0f172a;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.ms-sub{margin:0;font-size:12.5px;color:#64748b;line-height:1.42}
.ms-more-wrap{display:flex;justify-content:center;padding:34px 0 12px}
.ms-more-btn{display:inline-flex;align-items:center;justify-content:center;height:40px;padding:0 22px;border-radius:999px;border:1px solid #cbd5e1;background:#fff;color:#0f172a;font-size:13.5px;font-weight:600;cursor:pointer}
.ms-more-btn:hover{background:#f1f5f9}
.ms-wrap{max-width:1320px;margin:0 auto;padding:4px 0 48px;font-family:Inter,ui-sans-serif,-apple-system,Segoe UI,Roboto,sans-serif;color:#0f172a}
.ms-watch{display:grid;grid-template-columns:minmax(0,1fr) 368px;gap:24px;align-items:start}
.ms-stage{aspect-ratio:16/9;border-radius:14px;overflow:hidden;background:#020617;box-shadow:0 18px 42px -24px rgba(2,6,23,.55);display:flex;align-items:center;justify-content:center}
.ms-stage video{width:100%;height:100%;display:block;background:#020617}
.ms-audio-stage{border-radius:14px;padding:34px;background:linear-gradient(135deg,#0f172a,#1e293b);color:#fff}
.ms-audio-stage audio{width:100%;margin-top:18px}
.ms-paywall{position:relative;min-height:380px;border-radius:14px;overflow:hidden;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:40px 32px;color:#fff;background:linear-gradient(135deg,#0f172a 0%,#312e81 55%,#7c2d12 100%);box-shadow:0 20px 50px -24px rgba(2,6,23,.65)}
.ms-paywall h2{margin:12px 0 10px;font-size:26px;line-height:1.25;color:#fff;max-width:620px}
.ms-paywall p{margin:0 0 24px;color:#e2e8f0;max-width:500px;font-size:14.5px;line-height:1.6}
.ms-hero-tag{display:inline-flex;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;background:rgba(251,146,60,.2);color:#fdba74;border:1px solid rgba(251,146,60,.35)}
.ms-watch-title{margin:14px 0 10px;font-size:21px;font-weight:800;letter-spacing:-.02em;line-height:1.28}
.ms-channel-bar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;padding-bottom:14px;border-bottom:1px solid #e2e8f0}
.ms-channel{display:flex;align-items:center;gap:12px}
.ms-sub-btn{display:inline-flex;align-items:center;height:36px;padding:0 16px;border-radius:999px;background:#0f172a;color:#fff;font-size:13px;font-weight:700}
.ms-actions{display:flex;gap:8px;flex-wrap:wrap}
.ms-pill{display:inline-flex;align-items:center;height:34px;padding:0 13px;border-radius:999px;background:#f1f5f9;color:#0f172a;font-size:12.5px;font-weight:600}
.ms-desc{margin-top:14px;padding:15px 18px;border-radius:12px;background:#f1f5f9;font-size:14px;line-height:1.6;color:#1e293b}
.ms-desc-meta{font-weight:700;font-size:13px;margin-bottom:6px;color:#0f172a}
.ms-rail h3{margin:0 0 12px;font-size:15px;font-weight:800;letter-spacing:-.01em}
.ms-next-item{display:grid;grid-template-columns:160px minmax(0,1fr);gap:10px;margin-bottom:12px;padding:4px;border-radius:10px;transition:background .12s ease}
.ms-next-item:hover{background:#f1f5f9}
.ms-next-thumb{position:relative;aspect-ratio:16/9;border-radius:8px;overflow:hidden;background:#0f172a}
.ms-next-thumb img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block}
.ms-next-title{margin:0 0 4px;font-size:13.5px;font-weight:700;line-height:1.3;color:#0f172a;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
@media(max-width:1100px){.ms-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:960px){.ms-app{grid-template-columns:1fr}.ms-side{display:none}.ms-watch{grid-template-columns:1fr}}
@media(max-width:620px){.ms-grid{grid-template-columns:1fr}}
</style>';
    }

    /** @param list<array<string, mixed>> $slice */
    private static function renderCardMarkup(array $slice): string
    {
        $html = '';
        foreach ($slice as $v) {
            $mode = (string) ($v['access_mode'] ?? 'free');
            $kind = (string) ($v['media_kind'] ?? 'video');
            $slug = (string) ($v['slug'] ?? '');
            $dur = self::fmtDuration((int) ($v['duration_sec'] ?? 0));
            $poster = (string) ($v['poster_url'] ?? '');
            $html .= '<a class="ms-card" href="/watch/' . self::e($slug) . '">'
                . '<div class="ms-thumb" style="background:' . self::coverPalette($slug) . '">'
                . ($poster !== '' ? '<img src="' . self::e($poster) . '" alt="' . self::e($v['title']) . '" loading="lazy">' : '')
                . ($mode !== 'free' ? '<span class="ms-tag">' . self::e(ucfirst($mode)) . '</span>' : '')
                . '<span class="ms-dur">' . self::e($dur) . '</span>'
                . '</div>'
                . '<div class="ms-meta-row">'
                . '<div class="ms-avatar">M</div>'
                . '<div><h3 class="ms-title">' . self::e($v['title']) . '</h3>'
                . '<p class="ms-sub">Milagu Originals &middot; ' . self::e(self::fmtViews((int) ($v['view_count'] ?? 0))) . ' &middot; ' . self::e(ucfirst($kind)) . '</p></div>'
                . '</div></a>';
        }
        return $html;
    }

    /**
     * Partial HTML chunk used by infinite scroll lazy-loading (`GET /watch?partial=1&page=N`).
     *
     * @param list<array<string, mixed>> $videos
     */
    public static function catalogCards(array $videos, string $query = '', string $filter = 'all', int $page = 1, int $perPage = 6): string
    {
        $filtered = self::filterVideos($videos, $query, $filter);
        $offset = max(0, ($page - 1) * $perPage);
        $slice = array_slice($filtered, $offset, $perPage);
        $hasMore = ($offset + $perPage) < count($filtered);
        $nextUrl = $hasMore
            ? '/watch?partial=1&page=' . ($page + 1) . '&filter=' . rawurlencode($filter) . ($query !== '' ? '&q=' . rawurlencode($query) : '')
            : '';
        return self::renderCardMarkup($slice)
            . ($nextUrl !== '' ? '<span data-ms-next-url="' . self::e($nextUrl) . '" hidden></span>' : '');
    }

    /** @param list<array<string, mixed>> $videos */
    public static function catalog(array $videos, string $query = '', string $filter = 'all', int $page = 1, int $perPage = 6): string
    {
        $q = trim($query);
        $f = strtolower(trim($filter));
        if (!in_array($f, ['all', 'free', 'subscriber', 'paid', 'video', 'audio'], true)) {
            $f = 'all';
        }
        $filtered = self::filterVideos($videos, $q, $f);
        $initialCount = max($perPage, $page * $perPage);
        $slice = array_slice($filtered, 0, $initialCount);
        $hasMore = count($filtered) > count($slice);
        $nextUrl = '/watch?partial=1&page=' . ((int) ceil(count($slice) / $perPage) + 1) . '&filter=' . rawurlencode($f) . ($q !== '' ? '&q=' . rawurlencode($q) : '');

        $html = self::styles() . '<div class="ms-app">';
        // YouTube-style compact left icon rail
        $html .= '<aside class="ms-side" aria-label="Stream navigation">'
            . '<a class="ms-rail-btn active" href="/watch"><svg viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5.5v-6.5h-5V21H4a1 1 0 0 1-1-1z"/></svg><span>Home</span></a>'
            . '<a class="ms-rail-btn" href="/watch?filter=free"><svg viewBox="0 0 24 24"><polygon points="6 4 20 12 6 20 6 4"/></svg><span>Free</span></a>'
            . '<a class="ms-rail-btn" href="/courses"><svg viewBox="0 0 24 24"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c0 1.7 2.7 3 6 3s6-1.3 6-3v-5"/></svg><span>Courses</span></a>'
            . '<a class="ms-rail-btn" href="/shop"><svg viewBox="0 0 24 24"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/></svg><span>Store</span></a>'
            . '<a class="ms-rail-btn" href="/billing"><svg viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg><span>Plans</span></a>'
            . '</aside>';

        $html .= '<div>';
        $html .= '<div class="ms-feed-top"><div class="ms-chips">';
        foreach ([
            'all' => 'All',
            'free' => 'Free',
            'subscriber' => 'Members Only',
            'paid' => 'Premium',
            'video' => 'Videos',
            'audio' => 'Audio',
        ] as $key => $label) {
            $href = '/watch?filter=' . rawurlencode($key) . ($q !== '' ? '&q=' . rawurlencode($q) : '');
            $html .= '<a class="' . ($f === $key ? 'ms-chip active' : 'ms-chip') . '" href="' . self::e($href) . '">' . self::e($label) . '</a>';
        }
        $html .= '</div>'
            . '<form class="ms-search" method="get" action="/watch">'
            . '<input type="hidden" name="filter" value="' . self::e($f) . '">'
            . '<input type="search" name="q" value="' . self::e($q) . '" placeholder="Search streams...">'
            . '<button type="submit">Search</button>'
            . '</form></div>';

        if ($slice === []) {
            return $html . '<div style="border:1px solid #e2e8f0;border-radius:16px;padding:42px;text-align:center;background:#fff"><h3 style="margin:0 0 8px">No matching streams</h3><p style="margin:0;color:#64748b">Clear your filter or add a stream in <code>/admin/streaming</code>.</p></div></div></div>';
        }

        $html .= '<div class="ms-grid" data-ms-feed>' . self::renderCardMarkup($slice) . '</div>';
        if ($hasMore) {
            $html .= '<div class="ms-more-wrap"><button type="button" class="ms-more-btn" data-ms-loadmore data-ms-next="' . self::e($nextUrl) . '">Load more videos</button></div>';
        }
        return $html . '</div></div>';
    }

    /**
     * YouTube-class watch page (no back link, no footer, crisp Up Next rail).
     *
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

        $html = self::styles() . '<div class="ms-wrap"><div class="ms-watch"><div>';

        if (!$hasAccess) {
            $html .= '<div class="ms-paywall">'
                . '<span class="ms-hero-tag">' . self::e(ucfirst($mode)) . ' Access Required</span>'
                . '<h2>Unlock &ldquo;' . self::e($video['title']) . '&rdquo;</h2>'
                . '<p>This stream uses Milagu&rsquo;s isolated entitlement paywall and short-lived HMAC-signed playback URLs. Subscribe via Billing or purchase via Shop to unlock instantly.</p>'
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
                . '<span class="ms-dur" style="font-size:10.5px;padding:1px 5px">' . self::e(self::fmtDuration((int) ($item['duration_sec'] ?? 0))) . '</span>'
                . '</div>'
                . '<div><p class="ms-next-title">' . self::e($item['title']) . '</p>'
                . '<p class="ms-sub">Milagu Originals<br>' . self::e(self::fmtViews((int) ($item['view_count'] ?? 0))) . ($iMode !== 'free' ? ' &middot; ' . self::e(ucfirst($iMode)) : '') . '</p></div>'
                . '</a>';
            if ($shown >= 10) {
                break;
            }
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
            . '<input class="mlg-input" name="stream_url" type="url" placeholder="https://cdn.example.com/video.mp4" required style="grid-column:1/-1">'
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
