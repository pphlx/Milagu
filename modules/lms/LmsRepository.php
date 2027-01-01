<?php

declare(strict_types=1);

namespace Milagu\Modules\Lms;

use Milagu\Core\Db\Database;
use RuntimeException;

/**
 * Isolated LMS repository (strictly owns lms_* tables; zero cross-module SQL joins).
 */
final class LmsRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listCourses(?string $status = 'published', int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        if ($status !== null && $status !== '') {
            return $this->db->fetchAll(
                "SELECT id, slug, title, summary, description_md, access_mode, price_cents, currency, status, created_at, updated_at
                 FROM lms_courses WHERE status = ? ORDER BY id DESC LIMIT {$limit}",
                [$status]
            );
        }
        return $this->db->fetchAll(
            "SELECT id, slug, title, summary, description_md, access_mode, price_cents, currency, status, created_at, updated_at
             FROM lms_courses ORDER BY id DESC LIMIT {$limit}"
        );
    }

    /** @return array<string, mixed>|null */
    public function findCourseBySlug(string $slug, bool $includeDraft = false): ?array
    {
        $sql = 'SELECT id, slug, title, summary, description_md, access_mode, price_cents, currency, status, created_at, updated_at
                FROM lms_courses WHERE slug = ?';
        if (!$includeDraft) {
            $sql .= " AND status = 'published'";
        }
        $row = $this->db->fetchOne($sql, [$slug]);
        if ($row === null) {
            return null;
        }
        $row['lessons'] = $this->listLessons((int) $row['id']);
        return $row;
    }

    /** @param array<string, mixed> $data */
    public function saveCourse(array $data): int
    {
        $slug = strtolower(trim((string) ($data['slug'] ?? '')));
        $title = trim((string) ($data['title'] ?? ''));
        if (preg_match('/^[a-z0-9][a-z0-9-]{1,120}$/', $slug) !== 1 || $title === '') {
            throw new RuntimeException('Valid course slug and title are required.');
        }
        $summary = substr(trim((string) ($data['summary'] ?? '')), 0, 500);
        $descMd = (string) ($data['description_md'] ?? '');
        $accessRaw = (string) ($data['access_mode'] ?? 'free');
        $accessMode = in_array($accessRaw, ['free', 'paid'], true) ? $accessRaw : 'free';
        $priceCents = max(0, (int) ($data['price_cents'] ?? 0));
        $currency = strtoupper(substr(trim((string) ($data['currency'] ?? 'USD')), 0, 3));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            $currency = 'USD';
        }
        $statusRaw = (string) ($data['status'] ?? 'published');
        $status = in_array($statusRaw, ['published', 'draft'], true) ? $statusRaw : 'published';
        $now = gmdate('c');

        $existing = $this->db->fetchOne('SELECT id FROM lms_courses WHERE slug = ?', [$slug]);
        if ($existing !== null) {
            $id = (int) $existing['id'];
            $this->db->execute(
                'UPDATE lms_courses SET title = ?, summary = ?, description_md = ?, access_mode = ?, price_cents = ?, currency = ?, status = ?, updated_at = ? WHERE id = ?',
                [$title, $summary, $descMd, $accessMode, $priceCents, $currency, $status, $now, $id]
            );
            return $id;
        }

        $this->db->execute(
            'INSERT INTO lms_courses (slug, title, summary, description_md, access_mode, price_cents, currency, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$slug, $title, $summary, $descMd, $accessMode, $priceCents, $currency, $status, $now, $now]
        );
        return (int) $this->db->lastInsertId();
    }

    /** @return list<array<string, mixed>> */
    public function listLessons(int $courseId): array
    {
        return $this->db->fetchAll(
            'SELECT id, course_id, slug, title, body_md, video_url, sort_order, is_preview, created_at, updated_at
             FROM lms_lessons WHERE course_id = ? ORDER BY sort_order ASC, id ASC',
            [$courseId]
        );
    }

    /** @param array<string, mixed> $data */
    public function saveLesson(int $courseId, array $data): int
    {
        $slug = strtolower(trim((string) ($data['slug'] ?? '')));
        $title = trim((string) ($data['title'] ?? ''));
        if ($courseId <= 0 || preg_match('/^[a-z0-9][a-z0-9-]{1,120}$/', $slug) !== 1 || $title === '') {
            throw new RuntimeException('Valid course, lesson slug, and title are required.');
        }
        $bodyMd = (string) ($data['body_md'] ?? '');
        $videoUrl = trim((string) ($data['video_url'] ?? ''));
        if ($videoUrl !== '' && preg_match('#^https?://#i', $videoUrl) !== 1) {
            $videoUrl = '';
        }
        $sortOrder = (int) ($data['sort_order'] ?? 0);
        $isPreview = !empty($data['is_preview']) ? 1 : 0;
        $now = gmdate('c');

        $existing = $this->db->fetchOne('SELECT id FROM lms_lessons WHERE course_id = ? AND slug = ?', [$courseId, $slug]);
        if ($existing !== null) {
            $id = (int) $existing['id'];
            $this->db->execute(
                'UPDATE lms_lessons SET title = ?, body_md = ?, video_url = ?, sort_order = ?, is_preview = ?, updated_at = ? WHERE id = ?',
                [$title, $bodyMd, substr($videoUrl, 0, 500), $sortOrder, $isPreview, $now, $id]
            );
            return $id;
        }

        $this->db->execute(
            'INSERT INTO lms_lessons (course_id, slug, title, body_md, video_url, sort_order, is_preview, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$courseId, $slug, $title, $bodyMd, substr($videoUrl, 0, 500), $sortOrder, $isPreview, $now, $now]
        );
        return (int) $this->db->lastInsertId();
    }

    /**
     * Idempotent enrollment (safe to call repeatedly from EventBus retries).
     *
     * @return array{id: int, created: bool}
     */
    public function enroll(int $courseId, string $email, string $source = 'self'): array
    {
        $normalized = strtolower(trim($email));
        if ($courseId <= 0 || !filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Valid course and learner email are required.');
        }
        $existing = $this->db->fetchOne(
            'SELECT id FROM lms_enrollments WHERE course_id = ? AND learner_email = ?',
            [$courseId, $normalized]
        );
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'created' => false];
        }
        $this->db->execute(
            'INSERT INTO lms_enrollments (course_id, learner_email, source, enrolled_at) VALUES (?, ?, ?, ?)',
            [$courseId, $normalized, substr(trim($source), 0, 64), gmdate('c')]
        );
        return ['id' => (int) $this->db->lastInsertId(), 'created' => true];
    }

    /** @return array<string, mixed>|null */
    public function findEnrollment(int $courseId, string $email): ?array
    {
        return $this->db->fetchOne(
            'SELECT id, course_id, learner_email, source, enrolled_at FROM lms_enrollments WHERE course_id = ? AND learner_email = ?',
            [$courseId, strtolower(trim($email))]
        );
    }

    /** @return list<int> */
    public function completedLessonIds(int $enrollmentId): array
    {
        $rows = $this->db->fetchAll('SELECT lesson_id FROM lms_progress WHERE enrollment_id = ?', [$enrollmentId]);
        return array_map(static fn (array $r): int => (int) $r['lesson_id'], $rows);
    }

    /**
     * Marks a lesson complete and automatically issues a certificate at 100% completion.
     *
     * @return array{progressPct: int, completedCount: int, totalCount: int, certificateCode: ?string, newlyCompletedCourse: bool}
     */
    public function completeLesson(int $enrollmentId, int $courseId, int $lessonId, string $learnerEmail): array
    {
        $already = $this->db->fetchOne(
            'SELECT id FROM lms_progress WHERE enrollment_id = ? AND lesson_id = ?',
            [$enrollmentId, $lessonId]
        );
        if ($already === null) {
            $this->db->execute(
                'INSERT INTO lms_progress (enrollment_id, lesson_id, completed_at) VALUES (?, ?, ?)',
                [$enrollmentId, $lessonId, gmdate('c')]
            );
        }

        $lessons = $this->listLessons($courseId);
        $total = count($lessons);
        $completedIds = $this->completedLessonIds($enrollmentId);
        $completed = count($completedIds);
        $pct = $total > 0 ? min(100, (int) round(($completed / $total) * 100)) : 0;

        $certCode = null;
        $newlyCompleted = false;
        if ($total > 0 && $completed >= $total) {
            $existingCert = $this->db->fetchOne('SELECT code FROM lms_certificates WHERE enrollment_id = ?', [$enrollmentId]);
            if ($existingCert !== null) {
                $certCode = (string) $existingCert['code'];
            } else {
                $certCode = 'CERT-' . strtoupper(bin2hex(random_bytes(6)));
                $this->db->execute(
                    'INSERT INTO lms_certificates (enrollment_id, course_id, learner_email, code, issued_at) VALUES (?, ?, ?, ?, ?)',
                    [$enrollmentId, $courseId, strtolower(trim($learnerEmail)), $certCode, gmdate('c')]
                );
                $newlyCompleted = true;
            }
        }

        return [
            'progressPct' => $pct,
            'completedCount' => $completed,
            'totalCount' => $total,
            'certificateCode' => $certCode,
            'newlyCompletedCourse' => $newlyCompleted,
        ];
    }

    /** @return array<string, mixed>|null */
    public function findCertificate(string $code): ?array
    {
        return $this->db->fetchOne(
            'SELECT c.code, c.learner_email, c.issued_at, co.title AS course_title, co.slug AS course_slug
             FROM lms_certificates c
             INNER JOIN lms_courses co ON co.id = c.course_id
             WHERE c.code = ?',
            [$code]
        );
    }

    /** @return list<array<string, mixed>> */
    public function listEnrollments(int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        return $this->db->fetchAll(
            "SELECT e.id, e.course_id, e.learner_email, e.source, e.enrolled_at, c.title AS course_title, c.slug AS course_slug,
                    cert.code AS certificate_code
             FROM lms_enrollments e
             INNER JOIN lms_courses c ON c.id = e.course_id
             LEFT JOIN lms_certificates cert ON cert.enrollment_id = e.id
             ORDER BY e.id DESC LIMIT {$limit}"
        );
    }
}
