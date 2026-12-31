<?php

declare(strict_types=1);

use Milagu\Core\Db\Database;

return static function (Database $db): void {
    $id = $db->autoIdColumn();
    $text = $db->textColumn();

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS users (
        id {$id},
        email VARCHAR(191) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        name VARCHAR(120) NOT NULL,
        role VARCHAR(40) NOT NULL DEFAULT 'editor',
        created_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS agent_keys (
        id {$id},
        label VARCHAR(120) NOT NULL,
        token_hash VARCHAR(64) NOT NULL UNIQUE,
        scopes_json {$text} NOT NULL,
        expires_at VARCHAR(40) NULL,
        revoked INTEGER NOT NULL DEFAULT 0,
        created_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS settings (
        setting_key VARCHAR(120) NOT NULL PRIMARY KEY,
        setting_value {$text} NOT NULL,
        updated_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS menus (
        id {$id},
        slot VARCHAR(64) NOT NULL UNIQUE,
        label VARCHAR(120) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS menu_items (
        id {$id},
        menu_id INTEGER NOT NULL,
        label VARCHAR(120) NOT NULL,
        url VARCHAR(255) NOT NULL,
        sort_order INTEGER NOT NULL DEFAULT 0
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS content_items (
        id {$id},
        collection VARCHAR(40) NOT NULL DEFAULT 'page',
        slug VARCHAR(191) NOT NULL UNIQUE,
        title VARCHAR(255) NOT NULL,
        body_md {$text} NOT NULL,
        blocks_json {$text} NOT NULL,
        status VARCHAR(24) NOT NULL DEFAULT 'draft',
        active_revision_id INTEGER NULL,
        updated_at VARCHAR(40) NOT NULL,
        published_at VARCHAR(40) NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS content_revisions (
        id {$id},
        content_id INTEGER NOT NULL,
        title VARCHAR(255) NOT NULL,
        body_md {$text} NOT NULL,
        blocks_json {$text} NOT NULL,
        author VARCHAR(120) NOT NULL,
        summary VARCHAR(255) NOT NULL,
        created_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS media (
        id {$id},
        filename VARCHAR(255) NOT NULL,
        path VARCHAR(255) NOT NULL,
        mime VARCHAR(100) NOT NULL,
        size_bytes INTEGER NOT NULL,
        uploaded_by VARCHAR(120) NOT NULL,
        created_at VARCHAR(40) NOT NULL
    )");

    // Seed default settings safely (idempotent across SQLite/MySQL/Postgres).
    $defaults = [
        'site_name' => 'Milagu Site',
        'site_tagline' => 'Fast, modular PHP apps with zero Node runtime.',
        'active_theme' => 'editorial',
        'theme_tokens' => '{}',
    ];
    foreach ($defaults as $key => $val) {
        $existing = $db->fetchOne('SELECT setting_value FROM settings WHERE setting_key = ?', [$key]);
        if ($existing === null) {
            $db->execute(
                'INSERT INTO settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?)',
                [$key, $val, gmdate('c')]
            );
        }
    }
};
