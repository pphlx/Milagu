<?php

declare(strict_types=1);

use Milagu\Core\Db\Database;

return static function (Database $db): void {
    $id = $db->autoIdColumn();
    $text = $db->textColumn();

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS commerce_products (
        id {$id},
        slug VARCHAR(191) NOT NULL UNIQUE,
        sku VARCHAR(64) NOT NULL DEFAULT '',
        title VARCHAR(255) NOT NULL,
        summary {$text} NOT NULL,
        description_md {$text} NOT NULL,
        price_cents INTEGER NOT NULL DEFAULT 0,
        currency VARCHAR(8) NOT NULL DEFAULT 'USD',
        stock_qty INTEGER NOT NULL DEFAULT 0,
        track_stock INTEGER NOT NULL DEFAULT 1,
        product_type VARCHAR(24) NOT NULL DEFAULT 'physical',
        status VARCHAR(24) NOT NULL DEFAULT 'active',
        created_at VARCHAR(40) NOT NULL,
        updated_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS commerce_variants (
        id {$id},
        product_id INTEGER NOT NULL,
        label VARCHAR(120) NOT NULL,
        sku VARCHAR(64) NOT NULL DEFAULT '',
        price_delta_cents INTEGER NOT NULL DEFAULT 0,
        stock_qty INTEGER NOT NULL DEFAULT 0,
        created_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS commerce_carts (
        id {$id},
        cart_token VARCHAR(64) NOT NULL UNIQUE,
        currency VARCHAR(8) NOT NULL DEFAULT 'USD',
        updated_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS commerce_cart_items (
        id {$id},
        cart_id INTEGER NOT NULL,
        product_id INTEGER NOT NULL,
        variant_id INTEGER NULL,
        qty INTEGER NOT NULL DEFAULT 1,
        created_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS commerce_orders (
        id {$id},
        order_number VARCHAR(48) NOT NULL UNIQUE,
        access_token_hash VARCHAR(64) NOT NULL,
        customer_name VARCHAR(160) NOT NULL,
        customer_email VARCHAR(191) NOT NULL,
        shipping_address {$text} NOT NULL,
        currency VARCHAR(8) NOT NULL DEFAULT 'USD',
        subtotal_cents INTEGER NOT NULL DEFAULT 0,
        tax_cents INTEGER NOT NULL DEFAULT 0,
        shipping_cents INTEGER NOT NULL DEFAULT 0,
        total_cents INTEGER NOT NULL DEFAULT 0,
        status VARCHAR(24) NOT NULL DEFAULT 'pending_payment',
        payment_adapter VARCHAR(40) NOT NULL DEFAULT 'manual',
        payment_ref VARCHAR(191) NOT NULL DEFAULT '',
        paid_at VARCHAR(40) NULL,
        created_at VARCHAR(40) NOT NULL,
        updated_at VARCHAR(40) NOT NULL
    )");

    $db->pdo()->exec("CREATE TABLE IF NOT EXISTS commerce_order_items (
        id {$id},
        order_id INTEGER NOT NULL,
        product_id INTEGER NOT NULL,
        variant_id INTEGER NULL,
        title VARCHAR(255) NOT NULL,
        sku VARCHAR(64) NOT NULL DEFAULT '',
        unit_price_cents INTEGER NOT NULL,
        qty INTEGER NOT NULL,
        line_total_cents INTEGER NOT NULL
    )");
};
