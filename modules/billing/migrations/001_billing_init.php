<?php

declare(strict_types=1);

use Milagu\Core\Db\Database;

return static function (Database $db): void {
    $id = $db->autoIdColumn();
    $text = $db->textColumn();

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS billing_plans (
        id {$id},
        slug VARCHAR(191) NOT NULL UNIQUE,
        name VARCHAR(160) NOT NULL,
        description {$text} NOT NULL,
        price_cents INTEGER NOT NULL DEFAULT 0,
        currency VARCHAR(8) NOT NULL DEFAULT 'USD',
        billing_cycle VARCHAR(24) NOT NULL DEFAULT 'monthly',
        course_slug VARCHAR(191) NOT NULL DEFAULT '',
        active INTEGER NOT NULL DEFAULT 1,
        created_at VARCHAR(40) NOT NULL,
        updated_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS billing_clients (
        id {$id},
        email VARCHAR(191) NOT NULL UNIQUE,
        name VARCHAR(160) NOT NULL,
        company VARCHAR(160) NOT NULL DEFAULT '',
        status VARCHAR(24) NOT NULL DEFAULT 'active',
        created_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS billing_subscriptions (
        id {$id},
        client_id INTEGER NOT NULL,
        plan_id INTEGER NOT NULL,
        status VARCHAR(24) NOT NULL DEFAULT 'pending',
        current_period_end VARCHAR(40) NULL,
        created_at VARCHAR(40) NOT NULL,
        updated_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS billing_invoices (
        id {$id},
        invoice_number VARCHAR(48) NOT NULL UNIQUE,
        access_token_hash VARCHAR(64) NOT NULL,
        client_id INTEGER NOT NULL,
        plan_id INTEGER NULL,
        subscription_id INTEGER NULL,
        label VARCHAR(255) NOT NULL,
        amount_cents INTEGER NOT NULL DEFAULT 0,
        currency VARCHAR(8) NOT NULL DEFAULT 'USD',
        course_slug VARCHAR(191) NOT NULL DEFAULT '',
        source_ref VARCHAR(120) NOT NULL DEFAULT '',
        status VARCHAR(24) NOT NULL DEFAULT 'unpaid',
        due_date VARCHAR(40) NOT NULL,
        paid_at VARCHAR(40) NULL,
        created_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS billing_tickets (
        id {$id},
        ticket_number VARCHAR(48) NOT NULL UNIQUE,
        client_id INTEGER NOT NULL,
        subject VARCHAR(200) NOT NULL,
        message {$text} NOT NULL,
        status VARCHAR(24) NOT NULL DEFAULT 'open',
        created_at VARCHAR(40) NOT NULL,
        updated_at VARCHAR(40) NOT NULL
    )");
};
