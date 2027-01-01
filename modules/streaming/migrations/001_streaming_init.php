<?php

declare(strict_types=1);

use Milagu\Core\Db\Database;

return static function (Database $db): void {
    $id = $db->autoIdColumn();
    $text = $db->textColumn();

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS streaming_videos (
        id {$id},
        slug VARCHAR(191) NOT NULL UNIQUE,
        title VARCHAR(255) NOT NULL,
        summary {$text} NOT NULL,
        stream_url VARCHAR(500) NOT NULL,
        poster_url VARCHAR(500) NOT NULL DEFAULT '',
        media_kind VARCHAR(16) NOT NULL DEFAULT 'video',
        access_mode VARCHAR(24) NOT NULL DEFAULT 'free',
        duration_sec INTEGER NOT NULL DEFAULT 0,
        view_count INTEGER NOT NULL DEFAULT 0,
        status VARCHAR(24) NOT NULL DEFAULT 'published',
        created_at VARCHAR(40) NOT NULL,
        updated_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS streaming_entitlements (
        id {$id},
        video_id INTEGER NOT NULL,
        viewer_email VARCHAR(191) NOT NULL,
        source VARCHAR(64) NOT NULL DEFAULT 'manual',
        expires_at VARCHAR(40) NULL,
        granted_at VARCHAR(40) NOT NULL
    )");
};
