<?php

declare(strict_types=1);

namespace Milagu\Modules\Streaming;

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
     * @param list<array<string, mixed>> $videos
     * @param list<array<string, mixed>> $entitlements
     */
    public static function admin(array $videos, array $entitlements, string $csrf, string $flash = ''): string
    {
        $out = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Streaming · Milagu Admin</title>'
            . '<link rel="stylesheet" href="/admin-assets/admin.css"></head><body style="margin:0;background:#f8fafc;color:#0f172a;font-family:ui-sans-serif,-apple-system,Segoe UI,Roboto,sans-serif">'
            . '<div style="max-width:1120px;margin:0 auto;padding:28px 24px">'
            . '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:24px">'
            . '<div><h1 style="margin:0;font-size:24px">Video &amp; Audio Streaming</h1><p style="margin:4px 0 0;color:#64748b;font-size:14px">Isolated <code>streaming_*</code> module · optional <code>DB_STREAMING_DSN</code> split · signed external HLS/CDN playback</p></div>'
            . '<div style="display:flex;gap:10px"><a href="/watch" target="_blank" rel="noopener" style="padding:8px 14px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;text-decoration:none;color:#0f172a;font-size:13.5px;font-weight:600">View Library &nearr;</a>'
            . '<a href="/admin" style="padding:8px 14px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;text-decoration:none;color:#0f172a;font-size:13.5px;font-weight:600">&larr; Dashboard</a></div></div>';

        if ($flash !== '') {
            $out .= '<div style="padding:12px 16px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;margin-bottom:20px;font-size:14px">' . self::e($flash) . '</div>';
        }

        $out .= '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:20px;margin-bottom:22px">'
            . '<h2 style="margin:0 0 14px;font-size:16px">Add / Update Stream</h2>'
            . '<form method="post" action="/admin/streaming/videos/save" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input name="title" placeholder="Stream title" required style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<input name="slug" placeholder="stream-slug" required style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<select name="media_kind" style="height:36px;padding:0 8px;border:1px solid #cbd5e1;border-radius:8px"><option value="video">Video</option><option value="audio">Audio</option></select>'
            . '<select name="access_mode" style="height:36px;padding:0 8px;border:1px solid #cbd5e1;border-radius:8px"><option value="free">Free</option><option value="subscriber">Subscriber</option><option value="paid">Paid</option></select>'
            . '<input name="duration_sec" type="number" min="0" value="0" placeholder="Duration (sec)" style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<input name="stream_url" type="url" placeholder="https://cdn.example.com/video.m3u8" required style="grid-column:1/-1;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<input name="summary" placeholder="Short summary" style="grid-column:1/-1;height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px">'
            . '<button type="submit" style="height:38px;border-radius:8px;border:0;background:#0f172a;color:#fff;font-weight:600;cursor:pointer">Save Stream</button>'
            . '</form></div>';

        $out .= '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:20px;margin-bottom:22px">'
            . '<h2 style="margin:0 0 14px;font-size:16px">Grant Viewer Access</h2>'
            . '<form method="post" action="/admin/streaming/entitlements/grant" style="display:flex;gap:10px;flex-wrap:wrap">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<select name="video_slug" required style="height:36px;padding:0 8px;border:1px solid #cbd5e1;border-radius:8px">';
        foreach ($videos as $v) {
            $out .= '<option value="' . self::e($v['slug']) . '">' . self::e($v['title']) . '</option>';
        }
        $out .= '</select>'
            . '<input name="viewer_email" type="email" placeholder="viewer@example.com" required style="height:36px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px;min-width:220px">'
            . '<button type="submit" style="height:36px;padding:0 16px;border:0;border-radius:8px;background:#047857;color:#fff;font-weight:600;cursor:pointer">Grant Access</button>'
            . '</form></div>';

        $out .= '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:20px">'
            . '<h2 style="margin:0 0 12px;font-size:16px">Entitlements (' . count($entitlements) . ')</h2>'
            . '<table style="width:100%;border-collapse:collapse;font-size:14px"><thead><tr style="border-bottom:1px solid #e2e8f0;text-align:left"><th>Stream</th><th>Viewer</th><th>Source</th></tr></thead><tbody>';
        foreach ($entitlements as $en) {
            $out .= '<tr style="border-bottom:1px solid #f1f5f9"><td style="padding:10px 0">' . self::e($en['video_title']) . '</td>'
                . '<td>' . self::e($en['viewer_email']) . '</td>'
                . '<td><code>' . self::e($en['source']) . '</code></td></tr>';
        }
        return $out . '</tbody></table></div></div></body></html>';
    }
}
