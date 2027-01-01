<?php

declare(strict_types=1);

namespace Milagu\Modules\Streaming;

use Milagu\Core\Module\AdminShell;

/**
 * Presentation helpers for public Streaming catalog/player & native Admin console.
 * Strict CSP: zero inline JS or event handlers.
 */
final class StreamingViews
{
    private static function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param list<array<string, mixed>> $videos */
    public static function catalog(array $videos): string
    {
        if ($videos === []) {
            return '<p>No streams are published yet. Add a video or audio stream in <code>/admin/streaming</code> or via the Agent API.</p>';
        }
        $html = '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:18px;margin-top:16px">';
        foreach ($videos as $v) {
            $mode = (string) ($v['access_mode'] ?? 'free');
            $badgeBg = $mode === 'free' ? '#ecfdf5' : '#fff7ed';
            $badgeInk = $mode === 'free' ? '#047857' : '#c2410c';
            $mins = (int) floor(((int) ($v['duration_sec'] ?? 0)) / 60);
            $html .= '<a href="/watch/' . self::e($v['slug']) . '" style="display:block;border:1px solid #e2e8f0;border-radius:12px;padding:20px;background:#fff;text-decoration:none;color:inherit">'
                . '<span style="display:inline-block;font-size:11.5px;font-weight:700;padding:2px 9px;border-radius:999px;background:' . $badgeBg . ';color:' . $badgeInk . ';margin-bottom:10px">' . self::e(ucfirst($mode)) . ' · ' . self::e(ucfirst((string) ($v['media_kind'] ?? 'video'))) . '</span>'
                . '<h3 style="margin:0 0 8px">' . self::e($v['title']) . '</h3>'
                . '<p style="margin:0 0 10px;font-size:14px;color:#475569">' . self::e($v['summary'] ?? '') . '</p>'
                . '<span style="font-size:12px;color:#64748b">' . ($mins > 0 ? $mins . ' min · ' : '') . (int) ($v['view_count'] ?? 0) . ' views</span>'
                . '</a>';
        }
        return $html . '</div>';
    }

    /** @param array<string, mixed> $video */
    public static function player(array $video, bool $hasAccess, string $signedUrl): string
    {
        $html = '<p><a href="/watch">&larr; All Streams</a></p>';
        if (!$hasAccess) {
            return $html
                . '<div style="border:1px solid #fed7aa;border-radius:14px;padding:32px;background:#fff7ed;margin:18px 0;text-align:center">'
                . '<h2 style="margin:0 0 8px">Subscriber Access Required</h2>'
                . '<p style="margin:0 0 18px;color:#9a3412">This ' . self::e($video['media_kind'] ?? 'video') . ' requires an active entitlement or purchase.</p>'
                . '<div style="display:flex;justify-content:center;gap:12px;flex-wrap:wrap">'
                . '<a href="/billing" style="padding:10px 18px;border-radius:8px;background:#c2410c;color:#fff;font-weight:700;text-decoration:none">Subscribe via Billing</a>'
                . '<a href="/shop" style="padding:10px 18px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;color:#0f172a;font-weight:600;text-decoration:none">Visit Shop</a>'
                . '</div></div>';
        }

        if (($video['media_kind'] ?? 'video') === 'audio') {
            $html .= '<audio controls preload="metadata" style="width:100%;margin:16px 0" src="' . self::e($signedUrl) . '"></audio>';
        } else {
            $poster = (string) ($video['poster_url'] ?? '');
            $posterAttr = $poster !== '' ? ' poster="' . self::e($poster) . '"' : '';
            $html .= '<video controls preload="metadata"' . $posterAttr . ' style="width:100%;border-radius:14px;background:#0b1120;margin:16px 0" src="' . self::e($signedUrl) . '"></video>';
        }

        $html .= '<p style="color:#475569">' . self::e($video['summary'] ?? '') . '</p>';
        $html .= '<p style="font-size:12.5px;color:#64748b">Signed CDN URL expires in 1 hour · Views: ' . (int) ($video['view_count'] ?? 0) . '</p>';
        return $html;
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
