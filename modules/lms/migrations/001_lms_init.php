<?php

declare(strict_types=1);

use Milagu\Core\Db\Database;

return static function (Database $db): void {
    $id = $db->autoIdColumn();
    $text = $db->textColumn();

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS lms_courses (
        id {$id},
        slug VARCHAR(191) NOT NULL UNIQUE,
        title VARCHAR(255) NOT NULL,
        summary {$text} NOT NULL,
        description_md {$text} NOT NULL,
        access_mode VARCHAR(24) NOT NULL DEFAULT 'free',
        price_cents INTEGER NOT NULL DEFAULT 0,
        currency VARCHAR(8) NOT NULL DEFAULT 'USD',
        status VARCHAR(24) NOT NULL DEFAULT 'published',
        created_at VARCHAR(40) NOT NULL,
        updated_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS lms_lessons (
        id {$id},
        course_id INTEGER NOT NULL,
        slug VARCHAR(191) NOT NULL,
        title VARCHAR(255) NOT NULL,
        body_md {$text} NOT NULL,
        video_url VARCHAR(500) NOT NULL DEFAULT '',
        sort_order INTEGER NOT NULL DEFAULT 0,
        is_preview INTEGER NOT NULL DEFAULT 0,
        created_at VARCHAR(40) NOT NULL,
        updated_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS lms_enrollments (
        id {$id},
        course_id INTEGER NOT NULL,
        learner_email VARCHAR(191) NOT NULL,
        source VARCHAR(64) NOT NULL DEFAULT 'self',
        enrolled_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS lms_progress (
        id {$id},
        enrollment_id INTEGER NOT NULL,
        lesson_id INTEGER NOT NULL,
        completed_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS lms_certificates (
        id {$id},
        enrollment_id INTEGER NOT NULL UNIQUE,
        course_id INTEGER NOT NULL,
        learner_email VARCHAR(191) NOT NULL,
        code VARCHAR(48) NOT NULL UNIQUE,
        issued_at VARCHAR(40) NOT NULL
    )");
};
