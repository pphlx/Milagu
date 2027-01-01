<?php

declare(strict_types=1);

namespace Milagu\Modules\Lms;

use Milagu\Core\Module\AdminShell;

/**
 * Presentation helpers for LMS public pages & native Admin LMS console.
 * Strict CSP: zero inline JS or event handlers.
 */
final class LmsViews
{
    private static function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param list<array<string, mixed>> $courses */
    public static function catalog(array $courses): string
    {
        if ($courses === []) {
            return '<p>No courses are published yet. Create a course in <code>/admin/lms</code> or via the Agent API.</p>';
        }
        $html = '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:18px;margin-top:16px">';
        foreach ($courses as $c) {
            $badge = ($c['access_mode'] ?? 'free') === 'paid'
                ? '$' . number_format(((int) ($c['price_cents'] ?? 0)) / 100, 2) . ' ' . self::e($c['currency'] ?? 'USD')
                : 'Free';
            $html .= '<a href="/courses/' . self::e($c['slug']) . '" style="display:block;border:1px solid #e2e8f0;border-radius:12px;padding:20px;background:#fff;text-decoration:none;color:inherit">'
                . '<span style="display:inline-block;font-size:11.5px;font-weight:700;padding:2px 9px;border-radius:999px;background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;margin-bottom:10px">' . self::e($badge) . '</span>'
                . '<h3 style="margin:0 0 8px">' . self::e($c['title']) . '</h3>'
                . '<p style="margin:0;font-size:14px;color:#475569">' . self::e($c['summary'] ?? '') . '</p>'
                . '</a>';
        }
        return $html . '</div>';
    }

    /**
     * @param array<string, mixed> $course
     * @param list<int> $completedIds
     */
    public static function course(array $course, string $descHtml, bool $enrolled, array $completedIds, string $csrf, string $notice = ''): string
    {
        $lessons = is_array($course['lessons'] ?? null) ? $course['lessons'] : [];
        $html = '<p><a href="/courses">&larr; All Courses</a></p>';
        if ($notice !== '') {
            $html .= '<p style="padding:12px 16px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:14px">' . self::e($notice) . '</p>';
        }
        $html .= '<p style="color:#475569">' . self::e($course['summary'] ?? '') . '</p>';

        if (!$enrolled && ($course['access_mode'] ?? 'free') === 'free') {
            $html .= '<form method="post" action="/courses/' . self::e($course['slug']) . '/enroll" style="display:flex;gap:10px;flex-wrap:wrap;margin:18px 0">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<input type="email" name="email" placeholder="you@example.com" required style="height:38px;padding:0 12px;border:1px solid #cbd5e1;border-radius:8px;min-width:220px">'
                . '<button type="submit" style="height:38px;padding:0 20px;border:0;border-radius:8px;background:#0f172a;color:#fff;font-weight:600;cursor:pointer">Enroll Free &rarr;</button>'
                . '</form>';
        } elseif (!$enrolled) {
            $html .= '<p><a href="/shop" style="display:inline-block;padding:10px 18px;border-radius:8px;background:#c2410c;color:#fff;font-weight:600;text-decoration:none">Purchase Course in Shop &rarr;</a></p>';
        } else {
            $pct = count($lessons) > 0 ? (int) round((count($completedIds) / count($lessons)) * 100) : 0;
            $html .= '<p style="font-weight:600;color:#047857">Enrolled &middot; Progress: ' . $pct . '% (' . count($completedIds) . '/' . count($lessons) . ' lessons)</p>';
        }

        if ($descHtml !== '') {
            $html .= '<div style="margin:20px 0">' . $descHtml . '</div>';
        }

        $html .= '<h2 style="margin:28px 0 12px">Syllabus</h2>';
        if ($lessons === []) {
            return $html . '<p>No lessons added yet.</p>';
        }
        $html .= '<ol style="padding:0;list-style:none;display:grid;gap:8px">';
        foreach ($lessons as $idx => $lesson) {
            $lid = (int) $lesson['id'];
            $done = in_array($lid, $completedIds, true);
            $canView = $enrolled || !empty($lesson['is_preview']) || ($course['access_mode'] ?? 'free') === 'free';
            $label = ($done ? '✓ ' : (($idx + 1) . '. ')) . (string) $lesson['title'];
            $html .= '<li style="border:1px solid #e2e8f0;border-radius:10px;padding:12px 16px;background:#fff;display:flex;justify-content:space-between;align-items:center">';
            if ($canView) {
                $html .= '<a href="/courses/' . self::e($course['slug']) . '/lesson/' . self::e($lesson['slug']) . '" style="font-weight:600">' . self::e($label) . '</a>';
            } else {
                $html .= '<span style="color:#64748b">' . self::e($label) . '</span>';
            }
            if (!empty($lesson['is_preview']) && !$enrolled) {
                $html .= '<span style="font-size:11.5px;color:#047857;font-weight:600">Preview</span>';
            } elseif ($done) {
                $html .= '<span style="font-size:11.5px;color:#047857;font-weight:600">Done</span>';
            }
            $html .= '</li>';
        }
        return $html . '</ol>';
    }

    /**
     * Lesson viewer with syllabus sidebar + continuous Previous/Next lesson navigation.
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
        $isDone = in_array((int) $lesson['id'], $completedIds, true);
        $html = '<p><a href="/courses/' . self::e($course['slug']) . '">&larr; ' . self::e($course['title']) . '</a></p>';
        if ($notice !== '') {
            $html .= '<p style="padding:12px 16px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:14px">' . self::e($notice) . '</p>';
        }
        $html .= '<div style="display:grid;grid-template-columns:minmax(0,1fr);gap:24px">';
        $html .= '<div>' . $bodyHtml . '</div>';

        if ($enrolled) {
            $html .= '<form method="post" action="/courses/' . self::e($course['slug']) . '/lesson/' . self::e($lesson['slug']) . '/complete" style="margin:20px 0">'
                . '<input type="hidden" name="_csrf" value="' . self::e($csrf) . '">'
                . '<button type="submit" style="height:40px;padding:0 20px;border:0;border-radius:8px;background:' . ($isDone ? '#047857' : '#0f172a') . ';color:#fff;font-weight:600;cursor:pointer">'
                . ($isDone ? '✓ Completed' : 'Mark Lesson Complete')
                . '</button></form>';
        }

        // Continuous lesson navigation (prev / next belongs here in courses & docs!)
        if ($prev !== null || $next !== null) {
            $html .= '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:24px;padding-top:20px;border-top:1px solid #e2e8f0">';
            if ($prev !== null) {
                $html .= '<a href="/courses/' . self::e($course['slug']) . '/lesson/' . self::e($prev['slug']) . '" style="padding:14px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;text-decoration:none">&larr; Previous<br><strong>' . self::e($prev['title']) . '</strong></a>';
            } else {
                $html .= '<span></span>';
            }
            if ($next !== null) {
                $html .= '<a href="/courses/' . self::e($course['slug']) . '/lesson/' . self::e($next['slug']) . '" style="padding:14px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;text-align:right;text-decoration:none">Next &rarr;<br><strong>' . self::e($next['title']) . '</strong></a>';
            }
            $html .= '</div>';
        }

        $html .= '<div style="margin-top:20px;padding-top:16px;border-top:1px solid #e2e8f0;font-size:13.5px"><strong>Course Lessons:</strong> '
            . count($lessons) . ' total</div></div>';
        return $html;
    }

    /** @param array<string, mixed> $cert */
    public static function certificate(array $cert): string
    {
        return '<div style="border:2px solid #0f172a;border-radius:16px;padding:36px;text-align:center;background:#fff">'
            . '<p style="font-size:12px;letter-spacing:0.1em;text-transform:uppercase;color:#c2410c;font-weight:700;margin:0 0 8px">Certificate of Completion</p>'
            . '<h2 style="margin:0 0 12px">' . self::e($cert['course_title']) . '</h2>'
            . '<p style="margin:0 0 16px;color:#475569">Awarded to <strong>' . self::e($cert['learner_email']) . '</strong></p>'
            . '<p style="font-family:ui-monospace,Consolas,monospace;font-size:13px;color:#64748b">Code: ' . self::e($cert['code']) . ' &middot; Issued ' . self::e(substr((string) $cert['issued_at'], 0, 10)) . '</p>'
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
