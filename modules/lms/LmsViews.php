<?php

declare(strict_types=1);

namespace Milagu\Modules\Lms;

use Milagu\Core\Module\AdminShell;

/**
 * Presentation helpers for Milagu Academy (structured ed-tech LMS UI) & native Admin console.
 * Strict CSP: zero inline JS or event handlers.
 */
final class LmsViews
{
    private static function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function courseImage(string $slug): string
    {
        $photos = [
            'https://images.unsplash.com/photo-1522202176988-66273c2fd55f?auto=format&fit=crop&w=960&q=80',
            'https://images.unsplash.com/photo-1516321318423-f06f85e504b3?auto=format&fit=crop&w=960&q=80',
            'https://images.unsplash.com/photo-1550751827-4bd374c3f58b?auto=format&fit=crop&w=960&q=80',
            'https://images.unsplash.com/photo-1526374965328-7f61d4dc18c5?auto=format&fit=crop&w=960&q=80',
        ];
        return $photos[abs(crc32($slug)) % count($photos)];
    }

    private static function coursePalette(string $slug): string
    {
        $palettes = [
            'linear-gradient(135deg,#312e81 0%,#4f46e5 55%,#38bdf8 100%)',
            'linear-gradient(135deg,#7c2d12 0%,#c2410c 55%,#fbbf24 100%)',
            'linear-gradient(135deg,#064e3b 0%,#059669 55%,#34d399 100%)',
            'linear-gradient(135deg,#4c1d95 0%,#7c3aed 55%,#e879f9 100%)',
        ];
        return $palettes[abs(crc32($slug)) % count($palettes)];
    }

    private static function styles(): string
    {
        return '<style>
.la-wrap{max-width:1280px;margin:0 auto;padding:4px 0 48px;font-family:Inter,ui-sans-serif,-apple-system,Segoe UI,Roboto,sans-serif;color:#0f172a}
.la-wrap a{text-decoration:none}
.la-wrap a.la-card{color:#0f172a}
.la-wrap a.la-chip{color:#0f172a}
.la-wrap a.la-chip.active{color:#fff}
.la-hero{border-radius:20px;background:linear-gradient(135deg,#1e1b4b 0%,#312e81 52%,#7c2d12 100%);color:#fff;padding:40px 38px;margin-bottom:26px;box-shadow:0 24px 54px -28px rgba(30,27,75,.55);display:grid;grid-template-columns:1.35fr 1fr;gap:32px;align-items:center}
.la-eyebrow{display:inline-flex;padding:4px 11px;border-radius:999px;background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.22);font-size:11.5px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#fed7aa;margin-bottom:14px}
.la-hero h1{margin:0 0 12px;font-size:34px;line-height:1.15;letter-spacing:-.03em;color:#fff}
.la-hero p{margin:0;font-size:15px;color:#e2e8f0;line-height:1.6}
.la-stats{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.la-stat{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.18);border-radius:14px;padding:16px}
.la-stat strong{display:block;font-size:22px;color:#fff;line-height:1.2}
.la-stat span{font-size:12px;color:#cbd5e1}
.la-chips{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:22px;align-items:center}
.la-chip{display:inline-flex;align-items:center;height:35px;padding:0 15px;border-radius:999px;background:#f1f5f9;color:#0f172a;font-size:13px;font-weight:600;text-decoration:none}
.la-chip.active{background:#312e81;color:#fff}
.la-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:22px}
.la-card{display:flex;flex-direction:column;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;background:#fff;text-decoration:none;color:inherit;box-shadow:0 8px 24px -18px rgba(15,23,42,.35);transition:transform .16s ease,box-shadow .16s ease}
.la-card:hover{transform:translateY(-3px);box-shadow:0 18px 36px -20px rgba(15,23,42,.45)}
.la-cover{position:relative;height:185px;padding:16px;display:flex;flex-direction:column;justify-content:space-between;color:#fff;overflow:hidden}
.la-cover img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:transform .28s ease}
.la-card:hover .la-cover img{transform:scale(1.04)}
.la-cover-scrim{position:absolute;inset:0;background:linear-gradient(180deg,rgba(15,23,42,.38) 0%,rgba(15,23,42,.68) 100%)}
.la-cover-row{position:relative;z-index:2;display:flex;justify-content:space-between;align-items:center;gap:8px}
.la-pill-light{display:inline-flex;padding:3px 10px;border-radius:999px;background:rgba(255,255,255,.2);border:1px solid rgba(255,255,255,.35);font-size:11.5px;font-weight:700;color:#fff;backdrop-filter:blur(4px)}
.la-cover-icon{font-size:32px;opacity:.92}
.la-card-body{padding:20px;display:flex;flex-direction:column;flex:1}
.la-card-body h3{margin:0 0 8px;font-size:18px;letter-spacing:-.015em;line-height:1.3}
.la-card-body p{margin:0 0 16px;font-size:13.5px;color:#475569;line-height:1.55;flex:1}
.la-card-foot{display:flex;align-items:center;justify-content:space-between;padding-top:12px;border-top:1px solid #f1f5f9;font-size:13px;font-weight:700;color:#312e81}
.la-course-hero{border-radius:18px;padding:30px;color:#fff;display:grid;grid-template-columns:1.4fr 1fr;gap:24px;align-items:center;margin-bottom:26px}
.la-enroll-card{background:#fff;color:#0f172a;border-radius:14px;padding:22px;box-shadow:0 16px 36px -18px rgba(15,23,42,.5)}
.la-progress-track{height:10px;border-radius:999px;background:#e2e8f0;overflow:hidden;margin:10px 0 6px}
.la-progress-fill{height:100%;border-radius:999px;background:linear-gradient(90deg,#4f46e5,#059669)}
.la-outcomes{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin:18px 0 26px}
.la-outcome{border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;background:#f8fafc;font-size:13.5px;font-weight:600;color:#1e293b}
.la-lesson-row{display:flex;align-items:center;justify-content:space-between;gap:12px;border:1px solid #e2e8f0;border-radius:12px;padding:14px 18px;background:#fff;transition:border-color .14s ease}
.la-lesson-row:hover{border-color:#6366f1}
.la-num{width:30px;height:30px;border-radius:999px;background:#eef2ff;color:#3730a3;font-weight:800;font-size:12.5px;display:grid;place-items:center;flex-shrink:0}
.la-num.done{background:#ecfdf5;color:#047857}
.la-workspace{display:grid;grid-template-columns:300px minmax(0,1fr);gap:24px;align-items:start}
.la-syllabus{position:sticky;top:76px;border:1px solid #e2e8f0;border-radius:16px;padding:18px;background:#fff}
.la-syl-item{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:9px;text-decoration:none;color:#334155;font-size:13.5px;font-weight:500;margin-top:4px}
.la-syl-item:hover{background:#f1f5f9}
.la-syl-item.active{background:#eef2ff;color:#312e81;font-weight:700}
.la-pane{border:1px solid #e2e8f0;border-radius:16px;padding:28px 32px;background:#fff}
.la-takeaway{border-left:4px solid #4f46e5;background:#eef2ff;border-radius:10px;padding:14px 18px;margin:18px 0;font-size:14px;color:#1e1b4b}
.la-cert{max-width:740px;margin:16px auto;border:3px solid #1e1b4b;border-radius:20px;padding:48px 40px;text-align:center;background:radial-gradient(circle at top,#eef2ff 0%,#fff 55%);box-shadow:0 24px 60px -30px rgba(30,27,75,.35)}
.la-seal{width:64px;height:64px;border-radius:999px;background:linear-gradient(135deg,#c2410c,#fbbf24);color:#fff;font-size:26px;display:grid;place-items:center;margin:0 auto 16px}
@media(max-width:960px){.la-hero,.la-course-hero,.la-workspace{grid-template-columns:1fr}.la-syllabus{position:static}}
</style>';
    }

    /** @param list<array<string, mixed>> $courses */
    public static function catalog(array $courses, string $filter = 'all'): string
    {
        $f = strtolower(trim($filter));
        if (!in_array($f, ['all', 'free', 'paid'], true)) {
            $f = 'all';
        }
        $shown = array_values(array_filter($courses, static fn (array $c): bool => $f === 'all' || ($c['access_mode'] ?? 'free') === $f));

        $html = self::styles() . '<div class="la-wrap">';
        $html .= '<section class="la-hero"><div>'
            . '<span class="la-eyebrow">Milagu Academy &middot; Interactive LMS</span>'
            . '<h1>Learn faster with structured, hands-on tracks.</h1>'
            . '<p>Visual modules, guided lessons, live progress tracking, and verifiable completion certificates &mdash; powered by Milagu&rsquo;s isolated <code style="color:#fed7aa">lms_*</code> engine and EventBus enrollment.</p>'
            . '</div><div class="la-stats">'
            . '<div class="la-stat"><strong>' . count($courses) . ' Tracks</strong><span>Curated learning paths</span></div>'
            . '<div class="la-stat"><strong>100% Tracked</strong><span>Instant lesson progress</span></div>'
            . '<div class="la-stat"><strong>Certificates</strong><span>Shareable verification ID</span></div>'
            . '<div class="la-stat"><strong>Auto-Enroll</strong><span>Linked to Shop &amp; Billing</span></div>'
            . '</div></section>';

        $html .= '<div class="la-chips">';
        foreach (['all' => 'All Courses', 'free' => 'Free Tracks', 'paid' => 'Pro Tracks'] as $k => $label) {
            $html .= '<a class="' . ($f === $k ? 'la-chip active' : 'la-chip') . '" href="/courses?filter=' . self::e($k) . '">' . self::e($label) . '</a>';
        }
        $html .= '</div>';

        if ($shown === []) {
            return $html . '<p>No courses match this filter yet. Create courses in <code>/admin/lms</code>.</p></div>';
        }

        $html .= '<div class="la-grid">';
        foreach ($shown as $c) {
            $slug = (string) ($c['slug'] ?? '');
            $isPaid = ($c['access_mode'] ?? 'free') === 'paid';
            $badge = $isPaid
                ? '$' . number_format(((int) ($c['price_cents'] ?? 0)) / 100, 2) . ' ' . (string) ($c['currency'] ?? 'USD')
                : 'Free Access';
            $html .= '<a class="la-card" href="/courses/' . self::e($slug) . '">'
                . '<div class="la-cover" style="background:' . self::coursePalette($slug) . '">'
                . '<img src="' . self::e(self::courseImage($slug)) . '" alt="' . self::e($c['title']) . '" loading="lazy">'
                . '<div class="la-cover-scrim"></div>'
                . '<div class="la-cover-row"><span class="la-pill-light">' . self::e($badge) . '</span><span class="la-pill-light">Self-paced</span></div>'
                . '<div style="position:relative;z-index:2;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#e2e8f0">Milagu Academy Track</div>'
                . '</div>'
                . '<div class="la-card-body">'
                . '<h3>' . self::e($c['title']) . '</h3>'
                . '<p>' . self::e($c['summary'] ?? '') . '</p>'
                . '<div class="la-card-foot"><span>Milagu Instructors</span><span>Start Track &rarr;</span></div>'
                . '</div></a>';
        }
        return $html . '</div></div>';
    }

    /**
     * @param array<string, mixed> $course
     * @param list<int> $completedIds
     */
    public static function course(array $course, string $descHtml, bool $enrolled, array $completedIds, string $csrf, string $notice = ''): string
    {
        $lessons = is_array($course['lessons'] ?? null) ? $course['lessons'] : [];
        $slug = (string) ($course['slug'] ?? '');
        $pct = count($lessons) > 0 ? (int) round((count($completedIds) / count($lessons)) * 100) : 0;

        $html = self::styles() . '<div class="la-wrap">';
        $html .= '<p style="margin:0 0 14px"><a href="/courses" style="color:#475569;font-weight:600;font-size:13.5px;text-decoration:none">&larr; All Courses</a></p>';
        if ($notice !== '') {
            $html .= '<p style="padding:12px 16px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:14px">' . self::e($notice) . '</p>';
        }

        $html .= '<section class="la-course-hero" style="background:' . self::coursePalette($slug) . '"><div>'
            . '<span class="la-eyebrow">' . (($course['access_mode'] ?? 'free') === 'paid' ? 'Pro Track' : 'Free Guided Track') . ' &middot; ' . count($lessons) . ' Lessons</span>'
            . '<h1 style="margin:0 0 10px;font-size:30px;color:#fff">' . self::e($course['title']) . '</h1>'
            . '<p style="margin:0;color:#f1f5f9;font-size:15px;line-height:1.55">' . self::e($course['summary'] ?? '') . '</p>'
            . '</div><div class="la-enroll-card">';

        if (!$enrolled && ($course['access_mode'] ?? 'free') === 'free') {
            $html .= '<strong style="font-size:16px">Start learning free</strong>'
                . '<p style="font-size:13px;color:#64748b;margin:4px 0 12px">Track progress and earn a verified certificate.</p>'
                . '<form method="post" action="/courses/' . self::e($slug) . '/enroll" style="display:grid;gap:10px">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<input type="email" name="email" placeholder="you@example.com" required style="height:40px;padding:0 12px;border:1px solid #cbd5e1;border-radius:9px">'
                . '<button type="submit" style="height:42px;border:0;border-radius:9px;background:#312e81;color:#fff;font-weight:700;cursor:pointer">Enroll Free &rarr;</button>'
                . '</form>';
        } elseif (!$enrolled) {
            $price = '$' . number_format(((int) ($course['price_cents'] ?? 0)) / 100, 2);
            $html .= '<strong style="font-size:26px">' . self::e($price) . '</strong>'
                . '<p style="font-size:13px;color:#64748b;margin:4px 0 14px">Lifetime access &middot; All lessons &middot; Verified certificate</p>'
                . '<a href="/courses/' . self::e($slug) . '/checkout" style="display:block;text-align:center;padding:12px 18px;border-radius:9px;background:#c2410c;color:#fff;font-weight:700;text-decoration:none">Buy Course &mdash; ' . self::e($price) . ' &rarr;</a>'
                . '<p style="font-size:11.5px;color:#64748b;margin:10px 0 0;text-align:center">Instant checkout &middot; Demo payment supported</p>';
        } else {
            $html .= '<strong style="font-size:15px">Your Progress: ' . $pct . '%</strong>'
                . '<div class="la-progress-track"><div class="la-progress-fill" style="width:' . $pct . '%"></div></div>'
                . '<p style="font-size:12.5px;color:#64748b;margin:0 0 12px">' . count($completedIds) . ' of ' . count($lessons) . ' lessons completed</p>';
            if ($lessons !== []) {
                $html .= '<a href="/courses/' . self::e($slug) . '/lesson/' . self::e($lessons[0]['slug']) . '" style="display:block;text-align:center;padding:10px 16px;border-radius:9px;background:#047857;color:#fff;font-weight:700;text-decoration:none">Continue Learning &rarr;</a>';
            }
        }
        $html .= '</div></section>';

        $html .= '<div class="la-outcomes">'
            . '<div class="la-outcome">&#10003; Structured module syllabus</div>'
            . '<div class="la-outcome">&#10003; Step-by-step lesson workspace</div>'
            . '<div class="la-outcome">&#10003; Persistent completion tracking</div>'
            . '<div class="la-outcome">&#10003; Verifiable certificate code</div>'
            . '</div>';

        if ($descHtml !== '') {
            $html .= '<div style="margin:18px 0 26px;font-size:15px;line-height:1.65;color:#334155">' . $descHtml . '</div>';
        }

        $html .= '<h2 style="margin:24px 0 12px;font-size:20px">Course Curriculum</h2>';
        if ($lessons === []) {
            return $html . '<p>No lessons added yet.</p></div>';
        }
        $html .= '<div style="display:grid;gap:10px">';
        foreach ($lessons as $idx => $lesson) {
            $lid = (int) $lesson['id'];
            $done = in_array($lid, $completedIds, true);
            $canView = $enrolled || !empty($lesson['is_preview']) || ($course['access_mode'] ?? 'free') === 'free';
            $html .= '<div class="la-lesson-row">'
                . '<div style="display:flex;align-items:center;gap:12px">'
                . '<span class="la-num' . ($done ? ' done' : '') . '">' . ($done ? '&#10003;' : ($idx + 1)) . '</span>';
            if ($canView) {
                $html .= '<a href="/courses/' . self::e($slug) . '/lesson/' . self::e($lesson['slug']) . '" style="font-weight:700;color:#0f172a;text-decoration:none">' . self::e($lesson['title']) . '</a>';
            } else {
                $html .= '<span style="color:#64748b;font-weight:600">' . self::e($lesson['title']) . '</span>';
            }
            $html .= '</div>';
            if ($done) {
                $html .= '<span style="font-size:12px;font-weight:700;color:#047857;background:#ecfdf5;padding:3px 10px;border-radius:999px">Completed</span>';
            } elseif (!empty($lesson['is_preview']) && !$enrolled) {
                $html .= '<span style="font-size:12px;font-weight:700;color:#3730a3;background:#eef2ff;padding:3px 10px;border-radius:999px">Free Preview</span>';
            }
            $html .= '</div>';
        }
        return $html . '</div></div>';
    }

    /**
     * Lesson workspace with sticky progress sidebar + continuous Previous/Next navigation.
     *
     * @param array<string, mixed> $course
     * @param array<string, mixed> $lesson
     * @param array<string, mixed>|null $prev
     * @param array<string, mixed>|null $next
     * @param list<int> $completedIds
     */
    public static function lesson(array $course, array $lesson, string $bodyHtml, ?array $prev, ?array $next, bool $enrolled, array $completedIds, string $csrf, string $notice = ''): string
    {
        $lessons = is_array($course['lessons'] ?? null) ? $course['lessons'] : [];
        $slug = (string) ($course['slug'] ?? '');
        $isDone = in_array((int) $lesson['id'], $completedIds, true);
        $pct = count($lessons) > 0 ? (int) round((count($completedIds) / count($lessons)) * 100) : 0;

        $html = self::styles() . '<div class="la-wrap">';
        $html .= '<p style="margin:0 0 14px"><a href="/courses/' . self::e($slug) . '" style="color:#475569;font-weight:600;font-size:13.5px;text-decoration:none">&larr; Back to ' . self::e($course['title']) . '</a></p>';
        if ($notice !== '') {
            $html .= '<p style="padding:12px 16px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:14px">' . self::e($notice) . '</p>';
        }

        $html .= '<div class="la-workspace">';
        // Left sticky syllabus & progress rail
        $html .= '<aside class="la-syllabus">'
            . '<div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#64748b">Course Progress</div>'
            . '<div style="font-size:20px;font-weight:800;margin-top:2px">' . $pct . '%</div>'
            . '<div class="la-progress-track"><div class="la-progress-fill" style="width:' . $pct . '%"></div></div>'
            . '<div style="font-size:12px;color:#64748b;margin-bottom:14px">' . count($completedIds) . ' / ' . count($lessons) . ' completed</div>';
        foreach ($lessons as $idx => $item) {
            $done = in_array((int) $item['id'], $completedIds, true);
            $active = (int) $item['id'] === (int) $lesson['id'];
            $html .= '<a class="la-syl-item' . ($active ? ' active' : '') . '" href="/courses/' . self::e($slug) . '/lesson/' . self::e($item['slug']) . '">'
                . '<span class="la-num' . ($done ? ' done' : '') . '" style="width:24px;height:24px;font-size:11px">' . ($done ? '&#10003;' : ($idx + 1)) . '</span>'
                . '<span>' . self::e($item['title']) . '</span></a>';
        }
        $html .= '</aside>';

        // Right learning pane
        $html .= '<article class="la-pane">'
            . '<div class="la-takeaway"><strong>Key Focus:</strong> Complete this lesson and click <em>Mark Lesson Complete</em> below to advance your track progress and unlock your certificate.</div>'
            . '<div style="line-height:1.7;font-size:15px;color:#1e293b">' . $bodyHtml . '</div>';

        if ($enrolled) {
            $html .= '<form method="post" action="/courses/' . self::e($slug) . '/lesson/' . self::e($lesson['slug']) . '/complete" style="margin:26px 0 10px">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<button type="submit" style="height:44px;padding:0 24px;border:0;border-radius:10px;background:' . ($isDone ? '#047857' : '#312e81') . ';color:#fff;font-weight:700;font-size:14px;cursor:pointer">'
                . ($isDone ? '&#10003; Lesson Completed' : 'Mark Lesson Complete')
                . '</button></form>';
        }

        if ($prev !== null || $next !== null) {
            $html .= '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:26px;padding-top:20px;border-top:1px solid #e2e8f0">';
            if ($prev !== null) {
                $html .= '<a href="/courses/' . self::e($slug) . '/lesson/' . self::e($prev['slug']) . '" style="padding:14px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc;text-decoration:none;color:#0f172a"><span style="font-size:12px;color:#64748b">&larr; Previous Lesson</span><br><strong>' . self::e($prev['title']) . '</strong></a>';
            } else {
                $html .= '<span></span>';
            }
            if ($next !== null) {
                $html .= '<a href="/courses/' . self::e($slug) . '/lesson/' . self::e($next['slug']) . '" style="padding:14px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc;text-align:right;text-decoration:none;color:#0f172a"><span style="font-size:12px;color:#64748b">Next Lesson &rarr;</span><br><strong>' . self::e($next['title']) . '</strong></a>';
            }
            $html .= '</div>';
        }
        return $html . '</article></div></div>';
    }

    /**
     * Dedicated Course Checkout screen (supports instant mock payment so learners can try full enrollment flow).
     *
     * @param array<string, mixed> $course
     */
    public static function checkout(array $course, string $csrf, string $error = '', string $defaultEmail = ''): string
    {
        $slug = (string) ($course['slug'] ?? '');
        $price = '$' . number_format(((int) ($course['price_cents'] ?? 0)) / 100, 2) . ' ' . (string) ($course['currency'] ?? 'USD');
        $lessons = is_array($course['lessons'] ?? null) ? $course['lessons'] : [];

        $html = self::styles() . '<div class="la-wrap" style="max-width:980px">';
        $html .= '<p style="margin:0 0 16px"><a href="/courses/' . self::e($slug) . '" style="color:#475569;font-weight:600;font-size:13.5px">&larr; Back to Course</a></p>';
        if ($error !== '') {
            $html .= '<p style="padding:12px 16px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-size:14px">' . self::e($error) . '</p>';
        }
        $html .= '<div style="display:grid;grid-template-columns:1.2fr 0.9fr;gap:24px;align-items:start">';
        $html .= '<form method="post" action="/courses/' . self::e($slug) . '/checkout" style="border:1px solid #e2e8f0;border-radius:18px;padding:28px;background:#fff;display:grid;gap:14px">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<div><h1 style="margin:0 0 4px;font-size:24px">Course Checkout</h1><p style="margin:0;color:#64748b;font-size:13.5px">Demo sandbox checkout &mdash; no real card is charged.</p></div>'
            . '<label style="display:grid;gap:5px;font-size:13px;font-weight:600">Full Name<input name="name" placeholder="Alex Rivera" required style="height:40px;padding:0 12px;border:1px solid #cbd5e1;border-radius:9px"></label>'
            . '<label style="display:grid;gap:5px;font-size:13px;font-weight:600">Email (for enrollment &amp; certificate)<input type="email" name="email" value="' . self::e($defaultEmail) . '" placeholder="you@example.com" required style="height:40px;padding:0 12px;border:1px solid #cbd5e1;border-radius:9px"></label>'
            . '<fieldset style="border:1px solid #e2e8f0;border-radius:12px;padding:14px;display:grid;gap:10px;margin:4px 0">'
            . '<legend style="font-size:12.5px;font-weight:700;padding:0 6px;color:#475569">Payment Method (Demo)</legend>'
            . '<label style="display:flex;gap:8px;align-items:center;font-size:13.5px"><input type="radio" name="method" value="card" checked> Credit / Debit Card (Mock &bull;&bull;&bull;&bull; 4242)</label>'
            . '<label style="display:flex;gap:8px;align-items:center;font-size:13.5px"><input type="radio" name="method" value="upi"> UPI / Instant Transfer (Mock)</label>'
            . '</fieldset>'
            . '<button type="submit" style="height:46px;border:0;border-radius:10px;background:#c2410c;color:#fff;font-weight:800;font-size:15px;cursor:pointer">Complete Payment (' . self::e($price) . ') &rarr;</button>'
            . '<p style="margin:0;font-size:12px;color:#64748b;text-align:center">&#128274; Unlocks all ' . count($lessons) . ' lessons immediately via EventBus</p>'
            . '</form>';

        $html .= '<aside style="border:1px solid #e2e8f0;border-radius:18px;overflow:hidden;background:#fff">'
            . '<div style="position:relative;height:170px;background:' . self::coursePalette($slug) . '">'
            . '<img src="' . self::e(self::courseImage($slug)) . '" alt="' . self::e($course['title']) . '" style="width:100%;height:100%;object-fit:cover;display:block">'
            . '</div>'
            . '<div style="padding:20px">'
            . '<span style="font-size:11.5px;font-weight:700;text-transform:uppercase;color:#3730a3">Order Summary</span>'
            . '<h2 style="margin:6px 0 8px;font-size:19px">' . self::e($course['title']) . '</h2>'
            . '<p style="margin:0 0 16px;font-size:13.5px;color:#475569;line-height:1.5">' . self::e($course['summary'] ?? '') . '</p>'
            . '<div style="display:flex;justify-content:space-between;padding:10px 0;border-top:1px solid #f1f5f9;font-size:13.5px"><span>Lessons included</span><strong>' . count($lessons) . '</strong></div>'
            . '<div style="display:flex;justify-content:space-between;padding:10px 0;border-top:1px solid #f1f5f9;font-size:13.5px"><span>Certificate</span><strong>Included</strong></div>'
            . '<div style="display:flex;justify-content:space-between;padding:12px 0 0;border-top:1px solid #e2e8f0;font-size:18px;font-weight:800"><span>Total</span><span>' . self::e($price) . '</span></div>'
            . '</div></aside></div></div>';
        return $html;
    }

    /** @param array<string, mixed> $cert */
    public static function certificate(array $cert): string
    {
        return self::styles() . '<div class="la-cert">'
            . '<div class="la-seal">&#9733;</div>'
            . '<p style="font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:#c2410c;font-weight:800;margin:0 0 10px">Certificate of Completion</p>'
            . '<h2 style="margin:0 0 14px;font-size:28px;color:#1e1b4b">' . self::e($cert['course_title']) . '</h2>'
            . '<p style="margin:0 0 22px;font-size:16px;color:#475569">Proudly awarded to<br><strong style="font-size:20px;color:#0f172a">' . self::e($cert['learner_email']) . '</strong></p>'
            . '<p style="display:inline-block;padding:8px 16px;border-radius:999px;background:#f1f5f9;font-family:ui-monospace,Consolas,monospace;font-size:13px;color:#334155">Verification ID: ' . self::e($cert['code']) . ' &middot; Issued ' . self::e(substr((string) $cert['issued_at'], 0, 10)) . '</p>'
            . '</div>';
    }

    /**
     * Native Admin LMS screen wrapped in shared AdminShell (zero inline JS / event handlers).
     *
     * @param list<array<string, mixed>> $courses
     * @param list<array<string, mixed>> $enrollments
     * @param array<string, mixed>|null $user
     */
    public static function admin(array $courses, array $enrollments, string $csrf, string $flash = '', ?array $user = null, string $flashType = 'success'): string
    {
        $body = '<div class="mlg-page-head">'
            . '<div><h1 class="mlg-page-title">LMS &amp; Courses</h1><p class="mlg-page-desc">Isolated <code class="inline">lms_*</code> module &middot; auto-enrolls on <code class="inline">commerce.order.paid</code> &amp; <code class="inline">billing.invoice.paid</code></p></div>'
            . '<div class="mlg-head-actions"><a class="mlg-btn mlg-btn-secondary" href="/courses" target="_blank" rel="noopener">View Courses &nearr;</a></div></div>';

        $body .= '<div class="mlg-card">'
            . '<div class="mlg-card-head"><h2 class="mlg-card-title">Create / Update Course</h2></div>'
            . '<form method="post" action="/admin/lms/courses/save" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<input class="mlg-input" name="title" placeholder="Course title" required>'
            . '<input class="mlg-input" name="slug" placeholder="course-slug" required>'
            . '<select class="mlg-select" name="access_mode"><option value="free">Free</option><option value="paid">Paid</option></select>'
            . '<input class="mlg-input" name="price" placeholder="Price (e.g. 49.00)" value="0">'
            . '<input class="mlg-input" name="summary" placeholder="Short summary" style="grid-column:1/-1">'
            . '<div><button class="mlg-btn mlg-btn-primary" type="submit">Save Course</button></div>'
            . '</form></div>';

        $body .= '<div class="mlg-card">'
            . '<div class="mlg-card-head"><h2 class="mlg-card-title">Add / Update Lesson</h2></div>'
            . '<form method="post" action="/admin/lms/lessons/save" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px">'
            . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
            . '<select class="mlg-select" name="course_slug" required>';
        foreach ($courses as $c) {
            $body .= '<option value="' . self::e($c['slug']) . '">' . self::e($c['title']) . '</option>';
        }
        $body .= '</select>'
            . '<input class="mlg-input" name="title" placeholder="Lesson title" required>'
            . '<input class="mlg-input" name="slug" placeholder="lesson-slug" required>'
            . '<input class="mlg-input" name="sort_order" type="number" value="1">'
            . '<textarea class="mlg-textarea" name="body_md" rows="3" placeholder="Lesson content (Markdown)" style="grid-column:1/-1"></textarea>'
            . '<div><button class="mlg-btn mlg-btn-primary" type="submit">Save Lesson</button></div>'
            . '</form></div>';

        $body .= '<div class="mlg-card">'
            . '<div class="mlg-card-head"><h2 class="mlg-card-title">Enrollments (' . count($enrollments) . ')</h2></div>'
            . '<div class="mlg-table-wrap"><table class="mlg-table"><thead><tr><th>Course</th><th>Learner</th><th>Source</th><th>Certificate</th></tr></thead><tbody>';
        if ($enrollments === []) {
            $body .= '<tr><td colspan="4" class="mlg-empty">No enrollments yet.</td></tr>';
        }
        foreach ($enrollments as $en) {
            $cert = (string) ($en['certificate_code'] ?? '');
            $body .= '<tr><td class="mlg-table-primary">' . self::e($en['course_title']) . '</td>'
                . '<td>' . self::e($en['learner_email']) . '</td>'
                . '<td><code class="inline">' . self::e($en['source']) . '</code></td>'
                . '<td>' . ($cert !== '' ? '<a href="/courses/certificate/' . self::e($cert) . '"><code class="inline">' . self::e($cert) . '</code></a>' : '&mdash;') . '</td></tr>';
        }
        $body .= '</tbody></table></div></div>';

        return AdminShell::render('Courses (LMS)', 'lms', $body, $csrf, $flash, $user, $flashType);
    }
}
