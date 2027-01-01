<?php

declare(strict_types=1);

use Milagu\Core\Db\Database;

return static function (Database $db): void {
    $id = $db->autoIdColumn();
    $text = $db->textColumn();

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS streaming_comments (
        id {$id},
        video_id INTEGER NOT NULL,
        author_name VARCHAR(120) NOT NULL,
        author_role VARCHAR(40) NOT NULL DEFAULT '',
        body {$text} NOT NULL,
        likes_count INTEGER NOT NULL DEFAULT 0,
        created_at VARCHAR(40) NOT NULL
    )");
};
