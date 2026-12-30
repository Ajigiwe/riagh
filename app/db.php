<?php
declare(strict_types=1);

/**
 * riahgh — Dual-driver PDO database layer (MySQL/MariaDB primary, SQLite fallback).
 *
 * To activate MySQL:
 *   Copy storage/db.config.example.php -> storage/db.config.php with your DB credentials.
 *   Run `php scripts/migrate-to-mysql.php --import` (or import storage/seed-mysql.sql in phpMyAdmin).
 */

function db_last_error(?string $message = null): string
{
    static $last = '';
    if ($message !== null) {
        $last = $message;
    }
    return $last;
}

function db_log_error(string $message): void
{
    db_last_error($message);
    $dir = RIAGH_ROOT . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($dir . '/db.log', date('c') . ' ' . $message . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function db_config(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $file = RIAGH_ROOT . '/storage/db.config.php';
    if (is_file($file)) {
        $loaded = require $file;
        if (is_array($loaded)) {
            $cfg = $loaded;
            return $cfg;
        }
    }
    $cfg = ['driver' => 'sqlite'];
    return $cfg;
}

function db_driver(): string
{
    return strtolower((string) (db_config()['driver'] ?? 'sqlite')) === 'mysql' ? 'mysql' : 'sqlite';
}

function db_is_mysql(): bool
{
    return db_driver() === 'mysql';
}

function db_path(): string
{
    return RIAGH_ROOT . '/storage/riagh.sqlite';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = db_config();
    if (db_is_mysql()) {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            (string) ($cfg['host'] ?? '127.0.0.1'),
            (int) ($cfg['port'] ?? 3306),
            (string) ($cfg['database'] ?? 'riahgh'),
            (string) ($cfg['charset'] ?? 'utf8mb4')
        );
        $pdo = new PDO($dsn, (string) ($cfg['username'] ?? 'root'), (string) ($cfg['password'] ?? ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $readyFlag = RIAGH_ROOT . '/storage/.db_ready_v2';
        if (!is_file($readyFlag)) {
            db_init_schema($pdo);
            db_ensure_admin_rbac_columns($pdo);
            db_auto_seed($pdo);
            @file_put_contents($readyFlag, date('c'));
        }
        return $pdo;
    }

    $dir = RIAGH_ROOT . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    $pdo = new PDO('sqlite:' . db_path(), null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA busy_timeout = 5000;');

    $readyFlag = RIAGH_ROOT . '/storage/.db_ready_v2';
    if (!is_file($readyFlag)) {
        db_init_schema($pdo);
        db_ensure_admin_rbac_columns($pdo);
        db_auto_seed($pdo);
        @file_put_contents($readyFlag, date('c'));
    }

    return $pdo;
}

/**
 * Safely adds role, display_name, and permissions_json columns to existing admins tables.
 * Existing accounts become super_admin automatically.
 */
function db_ensure_admin_rbac_columns(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (db_is_mysql()) {
            $cols = $pdo->query('SHOW COLUMNS FROM `admins`')->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('display_name', $cols, true)) {
                $pdo->exec("ALTER TABLE `admins` ADD COLUMN `display_name` VARCHAR(150) NOT NULL DEFAULT '' AFTER `username`");
            }
            if (!in_array('role', $cols, true)) {
                $pdo->exec("ALTER TABLE `admins` ADD COLUMN `role` VARCHAR(32) NOT NULL DEFAULT 'super_admin' AFTER `password_hash`");
            }
            if (!in_array('permissions_json', $cols, true)) {
                $pdo->exec("ALTER TABLE `admins` ADD COLUMN `permissions_json` LONGTEXT NULL AFTER `role`");
                $pdo->exec("UPDATE `admins` SET `permissions_json` = '[\"*\"]' WHERE `permissions_json` IS NULL");
            }
        } else {
            $cols = [];
            foreach ($pdo->query('PRAGMA table_info(admins)')->fetchAll() as $c) {
                $cols[] = $c['name'] ?? '';
            }
            if (!in_array('display_name', $cols, true)) {
                $pdo->exec("ALTER TABLE admins ADD COLUMN display_name TEXT NOT NULL DEFAULT ''");
            }
            if (!in_array('role', $cols, true)) {
                $pdo->exec("ALTER TABLE admins ADD COLUMN role TEXT NOT NULL DEFAULT 'super_admin'");
            }
            if (!in_array('permissions_json', $cols, true)) {
                $pdo->exec("ALTER TABLE admins ADD COLUMN permissions_json TEXT NOT NULL DEFAULT '[\"*\"]'");
            }
        }
    } catch (Throwable $e) {
        // Non-fatal on fresh schema creation where columns already exist.
    }
}

function db_init_schema(PDO $pdo): void
{
    if (db_is_mysql()) {
        $schemaFile = RIAGH_ROOT . '/database/schema.sql';
        if (is_file($schemaFile)) {
            $pdo->exec((string) file_get_contents($schemaFile));
        }
        return;
    }
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS settings (
    key        TEXT PRIMARY KEY,
    value_json TEXT NOT NULL,
    updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS products (
    slug             TEXT PRIMARY KEY,
    name             TEXT NOT NULL,
    category         TEXT NOT NULL DEFAULT '',
    price            REAL NOT NULL DEFAULT 0,
    compare_at_price REAL,
    featured         INTEGER NOT NULL DEFAULT 0,
    featured_rank    INTEGER NOT NULL DEFAULT 99,
    sort_order       INTEGER NOT NULL DEFAULT 0,
    data_json        TEXT NOT NULL,
    updated_at       TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_products_sort ON products (sort_order, featured_rank);

CREATE TABLE IF NOT EXISTS orders (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    reference   TEXT UNIQUE NOT NULL,
    customer_id TEXT,
    phone_key   TEXT NOT NULL DEFAULT '',
    status      TEXT NOT NULL DEFAULT 'pending',
    total       REAL NOT NULL DEFAULT 0,
    data_json   TEXT NOT NULL,
    created_at  TEXT NOT NULL,
    updated_at  TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_orders_phone ON orders (phone_key);
CREATE INDEX IF NOT EXISTS idx_orders_status ON orders (status);

CREATE TABLE IF NOT EXISTS customers (
    id            TEXT PRIMARY KEY,
    name          TEXT NOT NULL,
    phone         TEXT NOT NULL,
    phone_key     TEXT UNIQUE NOT NULL,
    password_hash TEXT NOT NULL,
    created_at    TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS messages (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    status     TEXT NOT NULL DEFAULT 'new',
    data_json  TEXT NOT NULL,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS wholesale (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    status     TEXT NOT NULL DEFAULT 'new',
    data_json  TEXT NOT NULL,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS admins (
    username      TEXT PRIMARY KEY,
    password_hash TEXT NOT NULL,
    updated_at    TEXT NOT NULL
);
SQL);
}

/**
 * Seeds the SQLite database once from existing flat JSON / JSONL files.
 * Safe to run repeatedly — never overwrites existing tables that already have data.
 */
function db_auto_seed(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    // Once a database has been seeded, empty tables must stay empty after a
    // deliberate wipe instead of being re-imported from legacy JSONL files.
    try {
        $markerSql = db_is_mysql()
            ? 'SELECT 1 FROM settings WHERE `key` = :k LIMIT 1'
            : 'SELECT 1 FROM settings WHERE key = :k LIMIT 1';
        $markerStmt = $pdo->prepare($markerSql);
        $markerStmt->execute([':k' => '_seed_completed_v1']);
        if ($markerStmt->fetchColumn() !== false) {
            return;
        }
    } catch (Throwable $e) {
        // Marker check is best-effort; continue with the original seed checks.
    }

    $now = date('c');

    // Settings keys from data/*.json
    $settingKeys = ['site', 'collections', 'stockists', 'faqs', 'popup', 'hero'];
    $stCount = (int) $pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn();
    if ($stCount === 0) {
        $sql = db_is_mysql()
            ? 'INSERT IGNORE INTO settings (`key`, `value_json`, `updated_at`) VALUES (:k, :v, :u)'
            : 'INSERT OR IGNORE INTO settings (key, value_json, updated_at) VALUES (:k, :v, :u)';
        $stmt = $pdo->prepare($sql);
        foreach ($settingKeys as $key) {
            $path = RIAGH_ROOT . '/data/' . $key . '.json';
            if (!is_file($path)) {
                continue;
            }
            $raw = file_get_contents($path);
            if ($raw === false || !is_array(json_decode($raw, true))) {
                continue;
            }
            $stmt->execute([':k' => $key, ':v' => $raw, ':u' => $now]);
        }
    }

    // Products from data/products.json
    $prodCount = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    if ($prodCount === 0) {
        $path = RIAGH_ROOT . '/data/products.json';
        if (is_file($path)) {
            $list = json_decode((string) file_get_contents($path), true);
            if (is_array($list) && !empty($list)) {
                db_save_products_with_pdo($pdo, $list);
            }
        }
    }

    // Admin from storage/admin.json
    $admCount = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    if ($admCount === 0) {
        $path = RIAGH_ROOT . '/storage/admin.json';
        if (is_file($path)) {
            $cfg = json_decode((string) file_get_contents($path), true);
            if (is_array($cfg) && !empty($cfg['username']) && !empty($cfg['password_hash'])) {
                $sql = db_is_mysql()
                    ? 'INSERT IGNORE INTO admins (`username`, `password_hash`, `updated_at`) VALUES (:u, :p, :t)'
                    : 'INSERT OR IGNORE INTO admins (username, password_hash, updated_at) VALUES (:u, :p, :t)';
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':u' => (string) $cfg['username'],
                    ':p' => (string) $cfg['password_hash'],
                    ':t' => (string) ($cfg['updated_at'] ?? $now),
                ]);
            }
        }
    }

    // Orders from storage/orders.json (JSONL)
    $ordCount = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    if ($ordCount === 0) {
        foreach (db_read_jsonl_file(RIAGH_ROOT . '/storage/orders.json') as $o) {
            db_order_insert_with_pdo($pdo, $o);
        }
    }

    // Customers from storage/customers.json (JSONL)
    $custCount = (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
    if ($custCount === 0) {
        $sql = db_is_mysql()
            ? 'INSERT IGNORE INTO customers (`id`, `name`, `phone`, `phone_key`, `password_hash`, `created_at`) VALUES (:id, :n, :ph, :pk, :pw, :c)'
            : 'INSERT OR IGNORE INTO customers (id, name, phone, phone_key, password_hash, created_at) VALUES (:id, :n, :ph, :pk, :pw, :c)';
        $stmt = $pdo->prepare($sql);
        foreach (db_read_jsonl_file(RIAGH_ROOT . '/storage/customers.json') as $c) {
            if (empty($c['id']) || empty($c['phone_key']) || empty($c['password_hash'])) {
                continue;
            }
            $stmt->execute([
                ':id' => (string) $c['id'],
                ':n'  => (string) ($c['name'] ?? ''),
                ':ph' => (string) ($c['phone'] ?? ''),
                ':pk' => (string) $c['phone_key'],
                ':pw' => (string) $c['password_hash'],
                ':c'  => (string) ($c['created_at'] ?? ($c['at'] ?? $now)),
            ]);
        }
    }

    // Messages & wholesale from storage/*.json (JSONL)
    foreach (['messages', 'wholesale'] as $table) {
        $cnt = (int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
        if ($cnt === 0) {
            $stmt = $pdo->prepare("INSERT INTO {$table} (status, data_json, created_at) VALUES (:s, :d, :c)");
            foreach (db_read_jsonl_file(RIAGH_ROOT . '/storage/' . $table . '.json') as $row) {
                $stmt->execute([
                    ':s' => (string) ($row['status'] ?? 'new'),
                    ':d' => json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    ':c' => (string) ($row['at'] ?? ($row['created_at'] ?? $now)),
                ]);
            }
        }
    }

    db_mark_seeded_with_pdo($pdo);
}

/**
 * Marks the database as seeded so deliberately empty tables stay empty.
 */
function db_mark_seeded_with_pdo(PDO $pdo): void
{
    try {
        $now  = date('c');
        $json = json_encode(['done_at' => $now], JSON_UNESCAPED_SLASHES);
        $sql  = db_is_mysql()
            ? 'INSERT INTO settings (`key`, `value_json`, `updated_at`) VALUES (:k, :v, :u)
               ON DUPLICATE KEY UPDATE `value_json` = VALUES(`value_json`), `updated_at` = VALUES(`updated_at`)'
            : 'INSERT INTO settings (key, value_json, updated_at) VALUES (:k, :v, :u)
               ON CONFLICT(key) DO UPDATE SET value_json = excluded.value_json, updated_at = excluded.updated_at';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':k' => '_seed_completed_v1',
            ':v' => $json !== false ? $json : '{}',
            ':u' => $now,
        ]);
    } catch (Throwable $e) {
        // Non-fatal marker write only.
    }
}

function db_seed_mark_done(): void
{
    db_mark_seeded_with_pdo(db());
}

function db_read_jsonl_file(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return [];
    }
    $rows = [];
    foreach ($lines as $line) {
        $decoded = json_decode($line, true);
        if (is_array($decoded)) {
            $rows[] = $decoded;
        }
    }
    return $rows;
}

/* ------------------------------------------------------------------ */
/*  Settings                                                           */
/* ------------------------------------------------------------------ */
function db_get_setting(string $key, array $default = []): array
{
    $sql = db_is_mysql()
        ? 'SELECT `value_json` FROM settings WHERE `key` = :k'
        : 'SELECT value_json FROM settings WHERE key = :k';
    $stmt = db()->prepare($sql);
    $stmt->execute([':k' => $key]);
    $raw = $stmt->fetchColumn();
    if (!is_string($raw) || $raw === '') {
        return $default;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $default;
}

function db_set_setting(string $key, array $value): bool
{
    $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    $sql = db_is_mysql()
        ? 'INSERT INTO settings (`key`, `value_json`, `updated_at`) VALUES (:k, :v, :u)
           ON DUPLICATE KEY UPDATE `value_json` = VALUES(`value_json`), `updated_at` = VALUES(`updated_at`)'
        : 'INSERT INTO settings (key, value_json, updated_at) VALUES (:k, :v, :u)
           ON CONFLICT(key) DO UPDATE SET value_json = excluded.value_json, updated_at = excluded.updated_at';
    $stmt = db()->prepare($sql);
    return $stmt->execute([':k' => $key, ':v' => $json, ':u' => date('c')]);
}

/**
 * One-time idempotent upgrade to the transport-point dispatch flow.
 * Safe to call on every request: it only writes when legacy values are found.
 */
function db_migrate_dhop_gel_v9(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_dhop_gel_v9'))) {
            return;
        }
        $presetsFile = RIAGH_ROOT . '/app/product_presets.php';
        if (!is_file($presetsFile)) {
            return;
        }
        require_once $presetsFile;
        $target = null;
        foreach (riahgh_product_presets() as $pr) {
            if (($pr['slug'] ?? '') === 'dhop-vaginal-tightening-gel-5-pack') {
                $target = $pr;
                break;
            }
        }
        if (!$target) {
            return;
        }
        $products = db_all_products();
        foreach ($products as $existing) {
            if (($existing['slug'] ?? '') === 'dhop-vaginal-tightening-gel-5-pack') {
                db_set_setting('migration_dhop_gel_v9', ['done_at' => date('c')]);
                return;
            }
        }
        $products[] = [
            'slug'              => $target['slug'],
            'name'              => $target['name'],
            'short_name'        => $target['short_name'],
            'subtitle'          => $target['subtitle'],
            'price'             => (float) $target['price'],
            'compare_at_price'  => null,
            'badge'             => 'New',
            'category'          => $target['category'],
            'collections'       => $target['collections'],
            'featured'          => false,
            'featured_rank'     => count($products) + 1,
            'is_bundle'         => false,
            'rating'            => 4.9,
            'review_count'      => 0,
            'art'               => 'pouch',
            'art_tone'          => 'clay',
            'size'              => $target['size'],
            'images'            => [
                ['src' => $target['image'], 'alt' => $target['name']],
            ],
            'short_description' => $target['short_description'],
            'description'       => $target['description'],
            'benefits'          => $target['benefits'],
            'how_to_use'        => $target['how_to_use'],
            'ingredients'       => $target['ingredients'],
            'allergens'         => $target['allergens'],
            'faqs'              => [],
            'important'         => $target['important'],
            'reviews'           => [],
            'pairs_with'        => [],
        ];
        db_save_products($products);
        db_set_setting('migration_dhop_gel_v9', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

function db_migrate_rose_bloom_v11(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_rose_bloom_v11'))) {
            return;
        }
        $presetsFile = RIAGH_ROOT . '/app/product_presets.php';
        if (!is_file($presetsFile)) {
            return;
        }
        require_once $presetsFile;
        $target = null;
        foreach (riahgh_product_presets() as $pr) {
            if (($pr['slug'] ?? '') === 'rose-bloom-dual-vibrator') {
                $target = $pr;
                break;
            }
        }
        if (!$target) {
            return;
        }
        $products = db_all_products();
        foreach ($products as $existing) {
            if (($existing['slug'] ?? '') === 'rose-bloom-dual-vibrator') {
                db_set_setting('migration_rose_bloom_v11', ['done_at' => date('c')]);
                return;
            }
        }
        $products[] = [
            'slug'              => $target['slug'],
            'name'              => $target['name'],
            'short_name'        => $target['short_name'],
            'subtitle'          => $target['subtitle'],
            'price'             => (float) $target['price'],
            'compare_at_price'  => null,
            'badge'             => 'New',
            'category'          => $target['category'],
            'collections'       => $target['collections'],
            'featured'          => false,
            'featured_rank'     => count($products) + 1,
            'is_bundle'         => false,
            'rating'            => 4.9,
            'review_count'      => 0,
            'art'               => 'pouch',
            'art_tone'          => 'clay',
            'size'              => $target['size'],
            'images'            => [
                ['src' => $target['image'], 'alt' => $target['name']],
            ],
            'short_description' => $target['short_description'],
            'description'       => $target['description'],
            'benefits'          => $target['benefits'],
            'how_to_use'        => $target['how_to_use'],
            'ingredients'       => $target['ingredients'],
            'allergens'         => $target['allergens'],
            'faqs'              => [],
            'important'         => $target['important'],
            'reviews'           => [],
            'pairs_with'        => [],
        ];
        db_save_products($products);
        db_set_setting('migration_rose_bloom_v11', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

function db_migrate_rose_variants_v12(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_rose_variants_v12'))) {
            return;
        }
        $presetsFile = RIAGH_ROOT . '/app/product_presets.php';
        if (!is_file($presetsFile)) {
            return;
        }
        require_once $presetsFile;
        $wanted = ['rose-air-pulse-suction-vibrator', 'rose-tongue-licking-vibrator'];
        $bySlug = [];
        foreach (riahgh_product_presets() as $pr) {
            $prSlug = (string) ($pr['slug'] ?? '');
            if (in_array($prSlug, $wanted, true)) {
                $bySlug[$prSlug] = $pr;
            }
        }
        if (empty($bySlug)) {
            return;
        }
        $products = db_all_products();
        $existingSlugs = array_column($products, 'slug');
        $changed = false;
        foreach ($wanted as $slug) {
            if (!isset($bySlug[$slug]) || in_array($slug, $existingSlugs, true)) {
                continue;
            }
            $target = $bySlug[$slug];
            $products[] = [
                'slug'              => $target['slug'],
                'name'              => $target['name'],
                'short_name'        => $target['short_name'],
                'subtitle'          => $target['subtitle'],
                'price'             => (float) $target['price'],
                'compare_at_price'  => null,
                'badge'             => 'New',
                'category'          => $target['category'],
                'collections'       => $target['collections'],
                'featured'          => false,
                'featured_rank'     => count($products) + 1,
                'is_bundle'         => false,
                'rating'            => 4.9,
                'review_count'      => 0,
                'art'               => 'pouch',
                'art_tone'          => 'clay',
                'size'              => $target['size'],
                'images'            => [
                    ['src' => $target['image'], 'alt' => $target['name']],
                ],
                'short_description' => $target['short_description'],
                'description'       => $target['description'],
                'benefits'          => $target['benefits'],
                'how_to_use'        => $target['how_to_use'],
                'ingredients'       => $target['ingredients'],
                'allergens'         => $target['allergens'],
                'faqs'              => [],
                'important'         => $target['important'],
                'reviews'           => [],
                'pairs_with'        => [],
            ];
            $existingSlugs[] = $slug;
            $changed = true;
        }
        if ($changed) {
            db_save_products($products);
        }
        db_set_setting('migration_rose_variants_v12', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

function db_migrate_boric_suppositories_v13(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_boric_suppositories_v13'))) {
            return;
        }
        $presetsFile = RIAGH_ROOT . '/app/product_presets.php';
        if (!is_file($presetsFile)) {
            return;
        }
        require_once $presetsFile;
        $target = null;
        foreach (riahgh_product_presets() as $pr) {
            if (($pr['slug'] ?? '') === 'boric-acid-vaginal-suppositories-600mg-30') {
                $target = $pr;
                break;
            }
        }
        if (!$target) {
            return;
        }
        $products = db_all_products();
        foreach ($products as $existing) {
            if (($existing['slug'] ?? '') === 'boric-acid-vaginal-suppositories-600mg-30') {
                db_set_setting('migration_boric_suppositories_v13', ['done_at' => date('c')]);
                return;
            }
        }
        $products[] = [
            'slug'              => $target['slug'],
            'name'              => $target['name'],
            'short_name'        => $target['short_name'],
            'subtitle'          => $target['subtitle'],
            'price'             => (float) $target['price'],
            'compare_at_price'  => null,
            'wholesale_price'   => isset($target['wholesale_price']) ? (float) $target['wholesale_price'] : null,
            'wholesale_moq'     => isset($target['wholesale_moq']) ? (int) $target['wholesale_moq'] : null,
            'badge'             => 'New',
            'category'          => $target['category'],
            'collections'       => $target['collections'],
            'featured'          => false,
            'featured_rank'     => count($products) + 1,
            'is_bundle'         => false,
            'rating'            => 4.9,
            'review_count'      => 0,
            'art'               => 'pouch',
            'art_tone'          => 'clay',
            'size'              => $target['size'],
            'images'            => [
                ['src' => $target['image'], 'alt' => $target['name']],
            ],
            'short_description' => $target['short_description'],
            'description'       => $target['description'],
            'benefits'          => $target['benefits'],
            'how_to_use'        => $target['how_to_use'],
            'ingredients'       => $target['ingredients'],
            'allergens'         => $target['allergens'],
            'faqs'              => [],
            'important'         => $target['important'],
            'reviews'           => [],
            'pairs_with'        => [],
        ];
        db_save_products($products);
        db_set_setting('migration_boric_suppositories_v13', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

/**
 * Keep an existing Boric Acid suppositories listing in sync with the preset
 * (new image, copy, retail price and wholesale pricing) on live databases.
 */
function db_migrate_boric_suppositories_refresh_v14(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_boric_suppositories_refresh_v14'))) {
            return;
        }
        $presetsFile = RIAGH_ROOT . '/app/product_presets.php';
        if (!is_file($presetsFile)) {
            return;
        }
        require_once $presetsFile;
        $target = null;
        foreach (riahgh_product_presets() as $pr) {
            if (($pr['slug'] ?? '') === 'boric-acid-vaginal-suppositories-600mg-30') {
                $target = $pr;
                break;
            }
        }
        if (!$target) {
            return;
        }
        $products = db_all_products();
        $found = false;
        foreach ($products as &$existing) {
            if (($existing['slug'] ?? '') === 'boric-acid-vaginal-suppositories-600mg-30') {
                $existing['name']              = $target['name'];
                $existing['short_name']        = $target['short_name'];
                $existing['subtitle']          = $target['subtitle'];
                $existing['price']             = (float) $target['price'];
                $existing['compare_at_price']  = null;
                $existing['wholesale_price']   = isset($target['wholesale_price']) ? (float) $target['wholesale_price'] : null;
                $existing['wholesale_moq']     = isset($target['wholesale_moq']) ? (int) $target['wholesale_moq'] : null;
                $existing['category']          = $target['category'];
                $existing['collections']       = $target['collections'];
                $existing['size']              = $target['size'];
                $existing['images']            = [
                    ['src' => $target['image'], 'alt' => $target['name']],
                ];
                $existing['short_description'] = $target['short_description'];
                $existing['description']       = $target['description'];
                $existing['benefits']          = $target['benefits'];
                $existing['how_to_use']        = $target['how_to_use'];
                $existing['ingredients']       = $target['ingredients'];
                $existing['allergens']         = $target['allergens'];
                $existing['important']         = $target['important'];
                $found = true;
                break;
            }
        }
        unset($existing);
        if ($found) {
            db_save_products($products);
        }
        db_set_setting('migration_boric_suppositories_refresh_v14', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

function db_migrate_delivery_days_mwf_v15(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_delivery_days_mwf_v15'))) {
            return;
        }

        $targetDays = 'Monday, Wednesday & Friday';
        $legacyDays = [
            'Monday, Tuesday & Wednesday',
            'Monday, Tuesday and Wednesday',
        ];

        $site = db_get_setting('site');
        if (!empty($site)) {
            $changed  = false;
            $shipping = is_array($site['shipping'] ?? null) ? $site['shipping'] : [];
            $days     = trim((string) ($shipping['dispatch_days'] ?? ''));
            if ($days === '' || in_array($days, $legacyDays, true)) {
                $shipping['dispatch_days'] = $targetDays;
                $site['shipping'] = $shipping;
                $changed = true;
            }

            if (is_array($site['announcements'] ?? null)) {
                foreach ($site['announcements'] as $i => $announcement) {
                    if (!is_string($announcement)) {
                        continue;
                    }
                    foreach ($legacyDays as $legacy) {
                        if (str_contains($announcement, $legacy)) {
                            $site['announcements'][$i] = str_replace($legacy, $targetDays, $announcement);
                            $changed = true;
                        }
                    }
                }
            }

            if ($changed) {
                db_set_setting('site', $site);
            }
        }

        $faqs = db_get_setting('faqs');
        if (!empty($faqs)) {
            $faqChanged = false;
            $answer = 'We clear and dispatch orders every Monday, Wednesday and Friday. Orders placed before 10am on a dispatch day usually leave the studio the same day.';
            foreach ($faqs as $gi => $group) {
                if (!is_array($group['items'] ?? null)) {
                    continue;
                }
                foreach ($group['items'] as $ii => $item) {
                    $q = (string) ($item['q'] ?? '');
                    if (stripos($q, 'When will my order be dispatched') !== false && ($item['a'] ?? '') !== $answer) {
                        $faqs[$gi]['items'][$ii]['a'] = $answer;
                        $faqChanged = true;
                    }
                }
            }
            if ($faqChanged) {
                db_set_setting('faqs', $faqs);
            }
        }

        db_set_setting('migration_delivery_days_mwf_v15', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

/**
 * Remove pre-stated delivery fee copy from stored announcements and FAQ
 * answers so fees are shown at checkout for the selected destination.
 */
function db_migrate_delivery_fee_display_v16(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_delivery_fee_display_v16'))) {
            return;
        }

        $site = db_get_setting('site');
        if (!empty($site)) {
            $changed = false;
            if (is_array($site['announcements'] ?? null)) {
                foreach ($site['announcements'] as $i => $announcement) {
                    if (!is_string($announcement)) {
                        continue;
                    }
                    $hasOldFee = (bool) preg_match('/GH₵\s*15(?![0-9])/u', $announcement)
                        || (stripos($announcement, 'dispatch') !== false && (bool) preg_match('/\b15(?!\d)/', $announcement));
                    if ($hasOldFee) {
                        $site['announcements'][$i] = 'Local Accra delivery & nationwide transport station dispatch';
                        $changed = true;
                    }
                }
            }
            if ($changed) {
                db_set_setting('site', $site);
            }
        }

        $answer = 'Within Greater Accra, local delivery is GH₵ 40, or GH₵ 50 for Kasoa, Tema and Afienya. You can choose to pay the delivery fee at checkout or on arrival. Outside Greater Accra, the station dispatch fee is shown at checkout once you select your region and only covers sending your parcel to your chosen transport station; the delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.';

        $faqs = db_get_setting('faqs');
        if (!empty($faqs)) {
            $changed = false;
            foreach ($faqs as $gi => $group) {
                if (!is_array($group['items'] ?? null)) {
                    continue;
                }
                foreach ($group['items'] as $ii => $item) {
                    $q = (string) ($item['q'] ?? '');
                    if (stripos($q, 'How long does delivery take') !== false && ($item['a'] ?? '') !== $answer) {
                        $faqs[$gi]['items'][$ii]['a'] = $answer;
                        $changed = true;
                    }
                }
            }
            if ($changed) {
                db_set_setting('faqs', $faqs);
            }
        }

        db_set_setting('migration_delivery_fee_display_v16', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

/**
 * Update stored announcement and FAQ copy for Greater Accra local delivery
 * (GH₵ 40, or GH₵ 50 for Kasoa, Tema and Afienya) and external station
 * dispatch where the delivery fee to the customer's location is separate.
 */
function db_migrate_accra_local_delivery_v17(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_accra_local_delivery_v17'))) {
            return;
        }

        $site = db_get_setting('site');
        if (!empty($site)) {
            $changed = false;
            if (is_array($site['announcements'] ?? null)) {
                foreach ($site['announcements'] as $i => $announcement) {
                    if (!is_string($announcement)) {
                        continue;
                    }
                    $hasOldFee = (bool) preg_match('/GH₵\s*15(?![0-9])/u', $announcement)
                        || (stripos($announcement, 'dispatch') !== false && (bool) preg_match('/\b15(?!\d)/', $announcement));
                    if ($hasOldFee
                        || trim($announcement) === 'Nationwide delivery to your chosen transport station'
                        || str_contains($announcement, 'Free delivery on orders over')) {
                        $site['announcements'][$i] = 'Local Accra delivery & nationwide transport station dispatch';
                        $changed = true;
                    }
                }
            }
            if ($changed) {
                db_set_setting('site', $site);
            }
        }

        $answer = 'Within Greater Accra, local delivery is GH₵ 40, or GH₵ 50 for Kasoa, Tema and Afienya. You can choose to pay the delivery fee at checkout or on arrival. Outside Greater Accra, the station dispatch fee is shown at checkout once you select your region and only covers sending your parcel to your chosen transport station; the delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.';

        $faqs = db_get_setting('faqs');
        if (!empty($faqs)) {
            $changed = false;
            foreach ($faqs as $gi => $group) {
                if (!is_array($group['items'] ?? null)) {
                    continue;
                }
                foreach ($group['items'] as $ii => $item) {
                    $q = (string) ($item['q'] ?? '');
                    if (stripos($q, 'How long does delivery take') !== false && ($item['a'] ?? '') !== $answer) {
                        $faqs[$gi]['items'][$ii]['a'] = $answer;
                        $changed = true;
                    }
                }
            }
            if ($changed) {
                db_set_setting('faqs', $faqs);
            }
        }

        $products = db_all_products();
        $productChanged = false;
        foreach ($products as &$product) {
            if (!is_array($product['benefits'] ?? null)) {
                continue;
            }
            foreach ($product['benefits'] as $bi => $benefit) {
                if (is_string($benefit) && trim($benefit) === 'Dispatch to your chosen transport point at checkout') {
                    $product['benefits'][$bi] = 'Local Accra delivery & nationwide dispatch at checkout';
                    $productChanged = true;
                }
            }
        }
        unset($product);
        if ($productChanged) {
            db_save_products($products);
        }

        db_set_setting('migration_accra_local_delivery_v17', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

/**
 * Update the stored main site tagline (used visibly and in link previews).
 */
function db_migrate_tagline_v18(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_tagline_v18'))) {
            return;
        }

        $tagline = 'Where wellness meets confidence';
        $site = db_get_setting('site');
        if (!empty($site)) {
            if (($site['tagline'] ?? '') !== $tagline) {
                $site['tagline'] = $tagline;
                db_set_setting('site', $site);
            }
        } else {
            $defaultsFile = RIAGH_ROOT . '/data/site.json';
            if (is_file($defaultsFile)) {
                $defaults = json_decode((string) file_get_contents($defaultsFile), true);
                if (is_array($defaults) && !empty($defaults)) {
                    $defaults['tagline'] = $tagline;
                    db_set_setting('site', $defaults);
                }
            }
        }

        db_set_setting('migration_tagline_v18', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

/**
 * Add the curated customer review gallery (photos and short videos) to the
 * matching products and to the general Reviews feed.
 */
function db_migrate_review_gallery_v19(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_review_gallery_v19'))) {
            return;
        }
        $galleryFile = RIAGH_ROOT . '/app/review_gallery.php';
        if (!is_file($galleryFile)) {
            return;
        }
        $gallery = require $galleryFile;
        if (!is_array($gallery)) {
            return;
        }

        $products = db_all_products();
        $indexBySlug = [];
        foreach ($products as $i => $product) {
            $slug = (string) ($product['slug'] ?? '');
            if ($slug !== '') {
                $indexBySlug[$slug] = $i;
            }
        }

        $productsChanged = false;
        foreach ((array) ($gallery['product_reviews'] ?? []) as $slug => $newReviews) {
            $slug = (string) $slug;
            if (!isset($indexBySlug[$slug])) {
                continue;
            }
            $pi = $indexBySlug[$slug];
            $existing = array_values((array) ($products[$pi]['reviews'] ?? []));
            $seenMedia = [];
            foreach ($existing as $existingReview) {
                if (!is_array($existingReview)) {
                    continue;
                }
                foreach (['image', 'video'] as $mediaKeyName) {
                    $mediaKey = trim((string) ($existingReview[$mediaKeyName] ?? ''));
                    if ($mediaKey !== '') {
                        $seenMedia[$mediaKey] = true;
                    }
                }
            }

            $added = [];
            foreach ((array) $newReviews as $review) {
                if (!is_array($review)) {
                    continue;
                }
                $mediaKey = trim((string) ($review['video'] ?? $review['image'] ?? ''));
                if ($mediaKey === '' || isset($seenMedia[$mediaKey])) {
                    continue;
                }
                if (!is_file(RIAGH_ROOT . '/' . $mediaKey)) {
                    continue;
                }
                $added[] = $review;
                $seenMedia[$mediaKey] = true;
            }
            if (empty($added)) {
                continue;
            }

            $products[$pi]['reviews'] = array_merge($added, $existing);
            $prevCount = max(0, (int) ($products[$pi]['review_count'] ?? 0));
            $prevAvg   = (float) ($products[$pi]['rating'] ?? 5);
            foreach ($added as $review) {
                $rating = max(1, min(5, (int) ($review['rating'] ?? 5)));
                $newCount = $prevCount + 1;
                $prevAvg = $prevCount > 0
                    ? round((($prevAvg * $prevCount) + $rating) / $newCount, 1)
                    : (float) $rating;
                $prevCount = $newCount;
            }
            $products[$pi]['review_count'] = $prevCount;
            $products[$pi]['rating'] = $prevAvg;
            $productsChanged = true;
        }

        if ($productsChanged && !db_save_products($products)) {
            return;
        }

        $storeReviews = array_values(array_filter(
            (array) db_get_setting('store_reviews'),
            static fn($review): bool => is_array($review)
        ));
        $seenStoreMedia = [];
        foreach ($storeReviews as $existingReview) {
            foreach (['image', 'video'] as $mediaKeyName) {
                $mediaKey = trim((string) ($existingReview[$mediaKeyName] ?? ''));
                if ($mediaKey !== '') {
                    $seenStoreMedia[$mediaKey] = true;
                }
            }
        }
        $storeChanged = false;
        foreach ((array) ($gallery['store_reviews'] ?? []) as $review) {
            if (!is_array($review)) {
                continue;
            }
            $mediaKey = trim((string) ($review['video'] ?? $review['image'] ?? ''));
            if ($mediaKey === '' || isset($seenStoreMedia[$mediaKey])) {
                continue;
            }
            if (!is_file(RIAGH_ROOT . '/' . $mediaKey)) {
                continue;
            }
            $storeReviews[] = $review;
            $seenStoreMedia[$mediaKey] = true;
            $storeChanged = true;
        }
        if ($storeChanged) {
            db_set_setting('store_reviews', $storeReviews);
        }

        db_set_setting('migration_review_gallery_v19', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

/**
 * Set the short footer location label without changing the full studio
 * address used for contact, pickup, receipts and policies.
 */
function db_migrate_footer_location_v20(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_footer_location_v20'))) {
            return;
        }

        $site = db_get_setting('site');
        if (!empty($site)) {
            $contact = is_array($site['contact'] ?? null) ? $site['contact'] : [];
            if (($contact['location'] ?? '') !== 'Accra, Ghana') {
                $contact['location'] = 'Accra, Ghana';
                $site['contact'] = $contact;
                db_set_setting('site', $site);
            }
        }

        db_set_setting('migration_footer_location_v20', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

/**
 * Launch the 31 Dec 2026 – 5 Jan 2027 5% storewide promo, update the
 * Detox 7 Days price to GH₵ 35, switch off the old GH₵10 / RIAHGH10 offer,
 * and publish the promo banner copy plus two promo popups.
 */
function db_migrate_promo_dec2026_v21(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_promo_dec2026_v21'))) {
            return;
        }

        $site = db_get_setting('site');
        if (!empty($site)) {
            $site['promo'] = [
                'enabled'    => true,
                'percent'    => 5,
                'label'      => '5% off all products',
                'starts_at'  => '2026-12-31',
                'ends_at'    => '2027-01-05',
            ];
            $site['promo_popup'] = [
                'enabled'        => true,
                'promo_only'     => true,
                'id'             => 'promo-detox-7-35',
                'eyebrow'        => 'New price',
                'title'          => 'Detox 7 Days — now GH₵ 35',
                'body'           => "Start your routine with our 7-day herbal detox pouch, now just GH₵ 35.\n\nA simple daily cup for digestive wellness and a lighter feeling.",
                'coupon_code'    => '',
                'cta_label'      => 'Shop Detox 7 Days',
                'cta_url'        => 'product.php?slug=detox-7-days',
                'dismiss_label'  => 'No thanks',
                'delay_seconds'  => 14,
                'show_once_days' => 2,
                'theme'          => 'sage',
                'image'          => '',
            ];
            $site['announcements'] = [
                '5% off all products — 31 Dec to 5 Jan, automatic at checkout',
                'Detox 7 Days now GH₵ 35',
                'Local Accra delivery & nationwide transport station dispatch',
                'Orders cleared Monday, Wednesday & Friday',
            ];
            if (isset($site['coupons']['RIAHGH10']) && is_array($site['coupons']['RIAHGH10'])) {
                $site['coupons']['RIAHGH10']['enabled'] = false;
            }
            db_set_setting('site', $site);
        }

        db_set_setting('popup', [
            'enabled'        => true,
            'promo_only'     => true,
            'id'             => 'promo-5off-dec2026',
            'eyebrow'        => 'New Year Promo · 31 Dec – 5 Jan',
            'title'          => '5% off all products',
            'body'           => "Enjoy 5% off every product automatically at checkout from 31 December to 5 January. No code needed.\n\nPlus: Detox 7 Days is now just GH₵ 35.",
            'coupon_code'    => '',
            'cta_label'      => 'Shop the promo',
            'cta_url'        => 'shop.php',
            'dismiss_label'  => 'Maybe later',
            'delay_seconds'  => 4,
            'show_once_days' => 1,
            'theme'          => 'olive',
            'image'          => '',
        ]);

        $products = db_all_products();
        $changed = false;
        foreach ($products as &$product) {
            if (($product['slug'] ?? '') === 'detox-7-days' && (float) ($product['price'] ?? 0) !== 35.0) {
                $product['price'] = 35.0;
                $changed = true;
            }
        }
        unset($product);
        if ($changed && !db_save_products($products)) {
            return;
        }

        db_set_setting('migration_promo_dec2026_v21', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

function db_migrate_body_curve_granule_v8(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_body_curve_granule_v8'))) {
            return;
        }
        $presetsFile = RIAGH_ROOT . '/app/product_presets.php';
        if (!is_file($presetsFile)) {
            return;
        }
        require_once $presetsFile;
        $target = null;
        foreach (riahgh_product_presets() as $pr) {
            if (($pr['slug'] ?? '') === 'body-curve-weight-loss-granule-2-pack') {
                $target = $pr;
                break;
            }
        }
        if (!$target) {
            return;
        }
        $products = db_all_products();
        foreach ($products as $existing) {
            if (($existing['slug'] ?? '') === 'body-curve-weight-loss-granule-2-pack') {
                db_set_setting('migration_body_curve_granule_v8', ['done_at' => date('c')]);
                return;
            }
        }
        $products[] = [
            'slug'              => $target['slug'],
            'name'              => $target['name'],
            'short_name'        => $target['short_name'],
            'subtitle'          => $target['subtitle'],
            'price'             => (float) $target['price'],
            'compare_at_price'  => null,
            'badge'             => 'New',
            'category'          => $target['category'],
            'collections'       => $target['collections'],
            'featured'          => false,
            'featured_rank'     => count($products) + 1,
            'is_bundle'         => true,
            'rating'            => 4.9,
            'review_count'      => 0,
            'art'               => 'pouch',
            'art_tone'          => 'olive',
            'size'              => $target['size'],
            'images'            => [
                ['src' => $target['image'], 'alt' => $target['name']],
            ],
            'short_description' => $target['short_description'],
            'description'       => $target['description'],
            'benefits'          => $target['benefits'],
            'how_to_use'        => $target['how_to_use'],
            'ingredients'       => $target['ingredients'],
            'allergens'         => $target['allergens'],
            'faqs'              => [],
            'important'         => $target['important'],
            'reviews'           => [],
            'pairs_with'        => [],
        ];
        db_save_products($products);
        db_set_setting('migration_body_curve_granule_v8', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

function db_migrate_tightening_gel_v7(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_tightening_gel_v7'))) {
            return;
        }
        $presetsFile = RIAGH_ROOT . '/app/product_presets.php';
        if (!is_file($presetsFile)) {
            return;
        }
        require_once $presetsFile;
        $target = null;
        foreach (riahgh_product_presets() as $pr) {
            if (($pr['slug'] ?? '') === 'vagina-tightening-gel-3g-single') {
                $target = $pr;
                break;
            }
        }
        if (!$target) {
            return;
        }
        $products = db_all_products();
        foreach ($products as $existing) {
            if (($existing['slug'] ?? '') === 'vagina-tightening-gel-3g-single') {
                db_set_setting('migration_tightening_gel_v7', ['done_at' => date('c')]);
                return;
            }
        }
        $products[] = [
            'slug'              => $target['slug'],
            'name'              => $target['name'],
            'short_name'        => $target['short_name'],
            'subtitle'          => $target['subtitle'],
            'price'             => (float) $target['price'],
            'compare_at_price'  => null,
            'badge'             => 'New',
            'category'          => $target['category'],
            'collections'       => $target['collections'],
            'featured'          => false,
            'featured_rank'     => count($products) + 1,
            'is_bundle'         => false,
            'rating'            => 4.9,
            'review_count'      => 0,
            'art'               => 'pouch',
            'art_tone'          => 'clay',
            'size'              => $target['size'],
            'images'            => [
                ['src' => $target['image'], 'alt' => $target['name']],
            ],
            'short_description' => $target['short_description'],
            'description'       => $target['description'],
            'benefits'          => $target['benefits'],
            'how_to_use'        => $target['how_to_use'],
            'ingredients'       => $target['ingredients'],
            'allergens'         => $target['allergens'],
            'faqs'              => [],
            'important'         => $target['important'],
            'reviews'           => [],
            'pairs_with'        => [],
        ];
        db_save_products($products);
        db_set_setting('migration_tightening_gel_v7', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

function db_migrate_boric_acid_gel_single_v6(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_boric_acid_gel_single_v6'))) {
            return;
        }
        $presetsFile = RIAGH_ROOT . '/app/product_presets.php';
        if (!is_file($presetsFile)) {
            return;
        }
        require_once $presetsFile;
        $target = null;
        foreach (riahgh_product_presets() as $pr) {
            if (($pr['slug'] ?? '') === 'boric-acid-gel-single-sachet') {
                $target = $pr;
                break;
            }
        }
        if (!$target) {
            return;
        }
        $products = db_all_products();
        foreach ($products as $existing) {
            if (($existing['slug'] ?? '') === 'boric-acid-gel-single-sachet') {
                db_set_setting('migration_boric_acid_gel_single_v6', ['done_at' => date('c')]);
                return;
            }
        }
        $products[] = [
            'slug'              => $target['slug'],
            'name'              => $target['name'],
            'short_name'        => $target['short_name'],
            'subtitle'          => $target['subtitle'],
            'price'             => (float) $target['price'],
            'compare_at_price'  => null,
            'badge'             => 'New',
            'category'          => $target['category'],
            'collections'       => $target['collections'],
            'featured'          => false,
            'featured_rank'     => count($products) + 1,
            'is_bundle'         => false,
            'rating'            => 4.9,
            'review_count'      => 0,
            'art'               => 'pouch',
            'art_tone'          => 'clay',
            'size'              => $target['size'],
            'images'            => [
                ['src' => $target['image'], 'alt' => $target['name']],
            ],
            'short_description' => $target['short_description'],
            'description'       => $target['description'],
            'benefits'          => $target['benefits'],
            'how_to_use'        => $target['how_to_use'],
            'ingredients'       => $target['ingredients'],
            'allergens'         => $target['allergens'],
            'faqs'              => [],
            'important'         => $target['important'],
            'reviews'           => [],
            'pairs_with'        => [],
        ];
        db_save_products($products);
        db_set_setting('migration_boric_acid_gel_single_v6', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

function db_migrate_boric_acid_gel_v5(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_boric_acid_gel_v5'))) {
            return;
        }
        $presetsFile = RIAGH_ROOT . '/app/product_presets.php';
        if (!is_file($presetsFile)) {
            return;
        }
        require_once $presetsFile;
        $target = null;
        foreach (riahgh_product_presets() as $pr) {
            if (($pr['slug'] ?? '') === 'boric-acid-gel-6-sachets') {
                $target = $pr;
                break;
            }
        }
        if (!$target) {
            return;
        }
        $products = db_all_products();
        foreach ($products as $existing) {
            if (($existing['slug'] ?? '') === 'boric-acid-gel-6-sachets') {
                db_set_setting('migration_boric_acid_gel_v5', ['done_at' => date('c')]);
                return;
            }
        }
        $products[] = [
            'slug'              => $target['slug'],
            'name'              => $target['name'],
            'short_name'        => $target['short_name'],
            'subtitle'          => $target['subtitle'],
            'price'             => (float) $target['price'],
            'compare_at_price'  => null,
            'badge'             => 'New',
            'category'          => $target['category'],
            'collections'       => $target['collections'],
            'featured'          => false,
            'featured_rank'     => count($products) + 1,
            'is_bundle'         => false,
            'rating'            => 4.9,
            'review_count'      => 0,
            'art'               => 'pouch',
            'art_tone'          => 'clay',
            'size'              => $target['size'],
            'images'            => [
                ['src' => $target['image'], 'alt' => $target['name']],
            ],
            'short_description' => $target['short_description'],
            'description'       => $target['description'],
            'benefits'          => $target['benefits'],
            'how_to_use'        => $target['how_to_use'],
            'ingredients'       => $target['ingredients'],
            'allergens'         => $target['allergens'],
            'faqs'              => [],
            'important'         => $target['important'],
            'reviews'           => [],
            'pairs_with'        => [],
        ];
        db_save_products($products);
        db_set_setting('migration_boric_acid_gel_v5', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

function db_migrate_yoni_pearls_v4(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_yoni_pearls_v4'))) {
            return;
        }
        $presetsFile = RIAGH_ROOT . '/app/product_presets.php';
        if (!is_file($presetsFile)) {
            return;
        }
        require_once $presetsFile;
        $target = null;
        foreach (riahgh_product_presets() as $pr) {
            if (($pr['slug'] ?? '') === 'yoni-pearls-pack-of-3') {
                $target = $pr;
                break;
            }
        }
        if (!$target) {
            return;
        }
        $products = db_all_products();
        foreach ($products as $existing) {
            if (($existing['slug'] ?? '') === 'yoni-pearls-pack-of-3') {
                db_set_setting('migration_yoni_pearls_v4', ['done_at' => date('c')]);
                return;
            }
        }
        $products[] = [
            'slug'              => $target['slug'],
            'name'              => $target['name'],
            'short_name'        => $target['short_name'],
            'subtitle'          => $target['subtitle'],
            'price'             => (float) $target['price'],
            'compare_at_price'  => null,
            'badge'             => 'New',
            'category'          => $target['category'],
            'collections'       => $target['collections'],
            'featured'          => false,
            'featured_rank'     => count($products) + 1,
            'is_bundle'         => false,
            'rating'            => 4.9,
            'review_count'      => 0,
            'art'               => 'pouch',
            'art_tone'          => 'clay',
            'size'              => $target['size'],
            'images'            => [
                ['src' => $target['image'], 'alt' => $target['name']],
            ],
            'short_description' => $target['short_description'],
            'description'       => $target['description'],
            'benefits'          => $target['benefits'],
            'how_to_use'        => $target['how_to_use'],
            'ingredients'       => $target['ingredients'],
            'allergens'         => $target['allergens'],
            'faqs'              => [],
            'important'         => $target['important'],
            'reviews'           => [],
            'pairs_with'        => [],
        ];
        db_save_products($products);
        db_set_setting('migration_yoni_pearls_v4', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

function db_migrate_detox_writeup_v3(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_detox_writeup_v3'))) {
            return;
        }
        $presetsFile = RIAGH_ROOT . '/app/product_presets.php';
        if (!is_file($presetsFile)) {
            return;
        }
        require_once $presetsFile;
        $presets = [];
        foreach (riahgh_product_presets() as $pr) {
            if (($pr['slug'] ?? '') === 'detox-7-days' || ($pr['slug'] ?? '') === 'detox-30-days') {
                $presets[$pr['slug']] = $pr;
            }
        }
        if (empty($presets)) {
            return;
        }
        $products = db_all_products();
        $changed  = false;
        foreach ($products as &$p) {
            $slug = (string) ($p['slug'] ?? '');
            if (!isset($presets[$slug])) {
                continue;
            }
            $pr = $presets[$slug];
            foreach (['subtitle', 'short_description', 'description', 'benefits', 'how_to_use'] as $field) {
                $p[$field] = $pr[$field];
            }
            $changed = true;
        }
        unset($p);
        if ($changed) {
            db_save_products($products);
        }
        db_set_setting('migration_detox_writeup_v3', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

function db_migrate_collections_v2(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_collections_v2'))) {
            return;
        }

        $colsFile = RIAGH_ROOT . '/data/collections.json';
        if (is_file($colsFile)) {
            $decoded = json_decode((string) file_get_contents($colsFile), true);
            if (is_array($decoded) && !empty($decoded)) {
                db_set_setting('collections', $decoded);
            }
        }

        $catMap = [
            'Gut & Wellness'  => 'Wellness',
            'Skin & Body'     => 'Supplements',
            'Feminine Care'   => 'Feminine Products',
            'Bundles & Gifts' => 'Wellness',
        ];
        $colMap = [
            'skin'    => 'supplements',
            'bundles' => 'wellness',
        ];

        $products = db_all_products();
        $changed  = false;
        foreach ($products as &$p) {
            $slug = (string) ($p['slug'] ?? '');
            if ($slug === 'detox-7-days' || $slug === 'detox-30-days') {
                if (($p['category'] ?? '') !== 'Weight Management') {
                    $p['category'] = 'Weight Management';
                    $changed = true;
                }
                if (!in_array('weight-management', (array) ($p['collections'] ?? []), true)) {
                    $p['collections'] = ['weight-management'];
                    $changed = true;
                }
                continue;
            }
            $cat = (string) ($p['category'] ?? '');
            if (isset($catMap[$cat])) {
                $p['category'] = $catMap[$cat];
                $changed = true;
            }
            $cols    = (array) ($p['collections'] ?? []);
            $newCols = [];
            foreach ($cols as $c) {
                $mapped = $colMap[$c] ?? $c;
                if (!in_array($mapped, $newCols, true)) {
                    $newCols[] = $mapped;
                }
            }
            if ($newCols !== $cols) {
                $p['collections'] = $newCols;
                $changed = true;
            }
        }
        unset($p);

        if ($changed) {
            db_save_products($products);
        }

        db_set_setting('migration_collections_v2', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Non-fatal migration.
    }
}

function db_migrate_delivery_flow(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_delivery_flow_v1'))) {
            return;
        }

        $site = db_get_setting('site');
        if (!empty($site)) {
            $changed  = false;
            $shipping = is_array($site['shipping'] ?? null) ? $site['shipping'] : [];

            if (!array_key_exists('dispatch_fee', $shipping)) {
                $shipping['dispatch_fee'] = 15;
                $changed = true;
            }
            $legacyDays = ['Monday, Tuesday & Wednesday', 'Monday, Tuesday and Wednesday'];
            $days       = trim((string) ($shipping['dispatch_days'] ?? ''));
            if ($days === '' || in_array($days, $legacyDays, true)) {
                $shipping['dispatch_days'] = 'Monday, Wednesday & Friday';
                $changed = true;
            }
            foreach (['free_threshold', 'accra_fee', 'nationwide_fee', 'pickup_fee', 'accra_eta', 'nationwide_eta'] as $legacyKey) {
                if (array_key_exists($legacyKey, $shipping)) {
                    unset($shipping[$legacyKey]);
                    $changed = true;
                }
            }
            if ($changed) {
                $site['shipping'] = $shipping;
            }

            if (is_array($site['announcements'] ?? null)) {
                foreach ($site['announcements'] as $i => $announcement) {
                    if (!is_string($announcement)) {
                        continue;
                    }
                    if (str_contains($announcement, 'Free delivery on orders over')) {
                        $site['announcements'][$i] = 'Local Accra delivery & nationwide transport station dispatch';
                        $changed = true;
                    } elseif (str_contains($announcement, 'Dispatch days:')) {
                        $site['announcements'][$i] = 'Orders cleared Monday, Wednesday & Friday';
                        $changed = true;
                    }
                }
            }

            if ($changed) {
                db_set_setting('site', $site);
            }
        }

        $faqs = db_get_setting('faqs');
        if (!empty($faqs)) {
            $faqChanged = false;
            $answers = [
                'When will my order be dispatched' => 'We clear and dispatch orders every Monday, Wednesday and Friday. Orders placed before 10am on a dispatch day usually leave the studio the same day.',
                'How long does delivery take'       => 'Within Greater Accra, local delivery is GH₵ 40, or GH₵ 50 for Kasoa, Tema and Afienya. You can choose to pay the delivery fee at checkout or on arrival. Outside Greater Accra, the station dispatch fee is shown at checkout once you select your region and only covers sending your parcel to your chosen transport station; the delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.',
                'Can I track my order'              => 'Yes. Once your parcel leaves the studio for your chosen transport point, we send a tracking reference by WhatsApp or email. Keep your phone handy so the transport company can reach you when your parcel arrives.',
                'How do I pay'                      => 'You can pay securely online at checkout by Mobile Money, card or bank via Paystack. For orders confirmed on WhatsApp, our team sends a secure Mobile Money or card payment link before dispatch.',
            ];
            foreach ($faqs as $gi => $group) {
                if (!is_array($group['items'] ?? null)) {
                    continue;
                }
                foreach ($group['items'] as $ii => $item) {
                    $q = (string) ($item['q'] ?? '');
                    foreach ($answers as $needle => $answer) {
                        if (stripos($q, $needle) !== false && ($item['a'] ?? '') !== $answer) {
                            $faqs[$gi]['items'][$ii]['a'] = $answer;
                            $faqChanged = true;
                        }
                    }
                }
            }
            if ($faqChanged) {
                db_set_setting('faqs', $faqs);
            }
        }

        $products = db_all_products();
        $prodChanged = false;
        foreach ($products as &$product) {
            if (!is_array($product['benefits'] ?? null)) {
                continue;
            }
            foreach ($product['benefits'] as $bi => $benefit) {
                if (is_string($benefit) && str_contains($benefit, 'Free delivery on this bundle')) {
                    $product['benefits'][$bi] = 'Dispatch to your chosen transport point at checkout';
                    $prodChanged = true;
                }
            }
        }
        unset($product);
        if ($prodChanged) {
            db_save_products($products);
        }

        db_set_setting('migration_delivery_flow_v1', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Never block storefront on a migration failure.
    }
}

/**
 * Update the delivery FAQ answer for the Accra vs. outside-Accra dispatch fee flow.
 */
function db_migrate_accra_dispatch_v10(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        if (!empty(db_get_setting('migration_accra_dispatch_v10'))) {
            return;
        }

        $answer = 'Within Greater Accra, local delivery is GH₵ 40, or GH₵ 50 for Kasoa, Tema and Afienya. You can choose to pay the delivery fee at checkout or on arrival. Outside Greater Accra, the station dispatch fee is shown at checkout once you select your region and only covers sending your parcel to your chosen transport station; the delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.';

        $faqs = db_get_setting('faqs');
        if (!empty($faqs)) {
            $changed = false;
            foreach ($faqs as $gi => $group) {
                if (!is_array($group['items'] ?? null)) {
                    continue;
                }
                foreach ($group['items'] as $ii => $item) {
                    $q = (string) ($item['q'] ?? '');
                    if (stripos($q, 'How long does delivery take') !== false && ($item['a'] ?? '') !== $answer) {
                        $faqs[$gi]['items'][$ii]['a'] = $answer;
                        $changed = true;
                    }
                }
            }
            if ($changed) {
                db_set_setting('faqs', $faqs);
            }
        }

        db_set_setting('migration_accra_dispatch_v10', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        // Never block storefront on a migration failure.
    }
}

/* ------------------------------------------------------------------ */
/*  Products                                                           */
/* ------------------------------------------------------------------ */
function db_all_products(): array
{
    $rows = db()->query('SELECT data_json FROM products ORDER BY sort_order ASC, featured_rank ASC, name ASC')->fetchAll(PDO::FETCH_COLUMN);
    $out = [];
    foreach ($rows as $raw) {
        $p = json_decode((string) $raw, true);
        if (is_array($p)) {
            $out[] = $p;
        }
    }
    return $out;
}

function db_save_products_with_pdo(PDO $pdo, array $products): bool
{
    $now = date('c');
    $pdo->beginTransaction();
    try {
        $pdo->exec('DELETE FROM products');
        $stmt = $pdo->prepare(
            'INSERT INTO products (slug, name, category, price, compare_at_price, featured, featured_rank, sort_order, data_json, updated_at)
             VALUES (:slug, :name, :cat, :price, :cmp, :feat, :rank, :ord, :json, :upd)'
        );
        foreach (array_values($products) as $i => $p) {
            if (!is_array($p) || empty($p['slug'])) {
                continue;
            }
            $json = json_encode($p, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($json === false) {
                throw new RuntimeException('Could not encode product "' . (string) ($p['slug'] ?? '') . '": ' . json_last_error_msg());
            }
            $stmt->execute([
                ':slug'  => (string) $p['slug'],
                ':name'  => (string) ($p['name'] ?? $p['slug']),
                ':cat'   => (string) ($p['category'] ?? ''),
                ':price' => (float) ($p['price'] ?? 0),
                ':cmp'   => isset($p['compare_at_price']) && $p['compare_at_price'] !== null ? (float) $p['compare_at_price'] : null,
                ':feat'  => !empty($p['featured']) ? 1 : 0,
                ':rank'  => (int) ($p['featured_rank'] ?? 99),
                ':ord'   => $i,
                ':json'  => $json,
                ':upd'   => $now,
            ]);
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        db_log_error('db_save_products: ' . $e->getMessage());
        return false;
    }
}

function db_save_products(array $products): bool
{
    return db_save_products_with_pdo(db(), $products);
}

/**
 * Make sure existing MySQL tables use utf8mb4 so emoji / 4-byte characters
 * in product names, descriptions or settings never fail to save.
 */
function db_migrate_utf8mb4(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        if (!db_is_mysql()) {
            return;
        }
        if (!empty(db_get_setting('migration_utf8mb4_v11'))) {
            return;
        }
        $pdo    = db();
        $dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
        $tables = ['settings', 'products', 'orders', 'customers', 'messages', 'wholesale', 'admins'];
        $in     = implode(',', array_fill(0, count($tables), '?'));
        $stmt   = $pdo->prepare('SELECT TABLE_NAME, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN (' . $in . ')');
        $stmt->execute(array_merge([$dbName], $tables));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $table = (string) ($row['TABLE_NAME'] ?? '');
            $coll  = strtolower((string) ($row['TABLE_COLLATION'] ?? ''));
            if ($table === '' || !preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                continue;
            }
            if (!str_starts_with($coll, 'utf8mb4')) {
                $pdo->exec('ALTER TABLE `' . $table . '` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            }
        }
        db_set_setting('migration_utf8mb4_v11', ['done_at' => date('c')]);
    } catch (Throwable $e) {
        db_log_error('utf8mb4 migration: ' . $e->getMessage());
    }
}

/* ------------------------------------------------------------------ */
/*  Orders                                                             */
/* ------------------------------------------------------------------ */
function db_phone_key(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
        return '233' . substr($digits, 1);
    }
    return $digits;
}

function db_order_insert_with_pdo(PDO $pdo, array $order): bool
{
    $ref = (string) ($order['reference'] ?? '');
    if ($ref === '') {
        return false;
    }
    $now      = date('c');
    $created  = (string) ($order['created_at'] ?? ($order['at'] ?? $now));
    $status   = strtolower((string) ($order['status'] ?? 'pending'));
    if ($status === 'demo-unpaid') {
        $status = 'pending';
    }
    $order['status'] = $status;
    $phoneKey = db_phone_key((string) ($order['customer']['phone'] ?? ''));
    $json     = json_encode($order, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    $sql = db_is_mysql()
        ? 'REPLACE INTO orders (`reference`, `customer_id`, `phone_key`, `status`, `total`, `data_json`, `created_at`, `updated_at`)
           VALUES (:ref, :cid, :pk, :st, :tot, :json, :cr, :up)'
        : 'INSERT OR REPLACE INTO orders (reference, customer_id, phone_key, status, total, data_json, created_at, updated_at)
           VALUES (:ref, :cid, :pk, :st, :tot, :json, :cr, :up)';
    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        ':ref'  => $ref,
        ':cid'  => !empty($order['customer_id']) ? (string) $order['customer_id'] : null,
        ':pk'   => $phoneKey,
        ':st'   => $status,
        ':tot'  => (float) ($order['total'] ?? 0),
        ':json' => $json,
        ':cr'   => $created,
        ':up'   => (string) ($order['updated_at'] ?? $created),
    ]);
}

function db_order_insert(array $order): bool
{
    return db_order_insert_with_pdo(db(), $order);
}

function db_order_find(string $reference): ?array
{
    $reference = trim($reference);
    if ($reference === '') {
        return null;
    }
    $stmt = db()->prepare('SELECT data_json, status, updated_at FROM orders WHERE reference = :ref LIMIT 1');
    $stmt->execute([':ref' => $reference]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        return null;
    }
    $order = json_decode((string) $row['data_json'], true);
    if (!is_array($order)) {
        return null;
    }
    $order['status']     = (string) $row['status'];
    $order['updated_at'] = (string) $row['updated_at'];
    return $order;
}

function db_order_update(array $order): bool
{
    $ref = (string) ($order['reference'] ?? '');
    if ($ref === '') {
        return false;
    }
    $status = strtolower((string) ($order['status'] ?? 'pending'));
    if ($status === 'demo-unpaid') {
        $status = 'pending';
    }
    $order['status'] = $status;
    $json = json_encode($order, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    $stmt = db()->prepare(
        'UPDATE orders
         SET customer_id = :cid, phone_key = :pk, status = :st, total = :tot,
             data_json = :json, updated_at = :up
         WHERE reference = :ref'
    );
    return $stmt->execute([
        ':cid'  => !empty($order['customer_id']) ? (string) $order['customer_id'] : null,
        ':pk'   => db_phone_key((string) ($order['customer']['phone'] ?? '')),
        ':st'   => $status,
        ':tot'  => (float) ($order['total'] ?? 0),
        ':json' => $json,
        ':up'   => (string) ($order['updated_at'] ?? date('c')),
        ':ref'  => $ref,
    ]);
}

function db_order_delete(string $reference): bool
{
    $reference = trim($reference);
    if ($reference === '') {
        return false;
    }
    $stmt = db()->prepare('DELETE FROM orders WHERE reference = :ref');
    return $stmt->execute([':ref' => $reference]);
}

/**
 * Run a read-modify-write callback against a single order under a row lock.
 *
 * The callback receives the freshest stored order and returns either:
 *   ['order' => $updatedOrder, 'result' => $mixed]
 *   ['result' => $mixed]              (no write)
 *   ['error' => 'reason']             (rollback)
 *
 * @return array{ok:bool,found:bool,order:?array,result:mixed,error:string}
 */
function db_order_transaction(string $reference, callable $callback): array
{
    $reference = trim($reference);
    if ($reference === '') {
        return ['ok' => false, 'found' => false, 'order' => null, 'result' => null, 'error' => 'Missing order reference.'];
    }

    $pdo    = db();
    $sqlite = !db_is_mysql();
    $open   = false;

    try {
        if ($sqlite) {
            $pdo->exec('BEGIN IMMEDIATE');
        } else {
            $pdo->beginTransaction();
        }
        $open = true;

        $sql = $sqlite
            ? 'SELECT data_json, status, updated_at FROM orders WHERE reference = :ref LIMIT 1'
            : 'SELECT data_json, status, updated_at FROM orders WHERE reference = :ref LIMIT 1 FOR UPDATE';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':ref' => $reference]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            if ($sqlite) {
                $pdo->exec('ROLLBACK');
            } else {
                $pdo->rollBack();
            }
            return ['ok' => false, 'found' => false, 'order' => null, 'result' => null, 'error' => 'Order not found.'];
        }

        $order = json_decode((string) $row['data_json'], true);
        if (!is_array($order)) {
            if ($sqlite) {
                $pdo->exec('ROLLBACK');
            } else {
                $pdo->rollBack();
            }
            return ['ok' => false, 'found' => true, 'order' => null, 'result' => null, 'error' => 'Stored order data is invalid.'];
        }
        $order['status']     = (string) $row['status'];
        $order['updated_at'] = (string) $row['updated_at'];

        $mutation = $callback($order);
        if (!is_array($mutation)) {
            if ($sqlite) {
                $pdo->exec('ROLLBACK');
            } else {
                $pdo->rollBack();
            }
            return ['ok' => false, 'found' => true, 'order' => $order, 'result' => null, 'error' => 'Order update callback failed.'];
        }
        if (!empty($mutation['error'])) {
            if ($sqlite) {
                $pdo->exec('ROLLBACK');
            } else {
                $pdo->rollBack();
            }
            return [
                'ok'     => false,
                'found'  => true,
                'order'  => $order,
                'result' => $mutation['result'] ?? null,
                'error'  => (string) $mutation['error'],
            ];
        }

        $updated = is_array($mutation['order'] ?? null) ? $mutation['order'] : null;
        if ($updated !== null) {
            $updated['updated_at'] = (string) ($updated['updated_at'] ?? date('c'));
            if (!db_order_update($updated)) {
                if ($sqlite) {
                    $pdo->exec('ROLLBACK');
                } else {
                    $pdo->rollBack();
                }
                return ['ok' => false, 'found' => true, 'order' => $order, 'result' => null, 'error' => 'Could not update order.'];
            }
            $order = $updated;
        }

        if ($sqlite) {
            $pdo->exec('COMMIT');
        } else {
            $pdo->commit();
        }
        $open = false;

        return [
            'ok'     => true,
            'found'  => true,
            'order'  => $order,
            'result' => $mutation['result'] ?? null,
            'error'  => '',
        ];
    } catch (Throwable $e) {
        if ($open) {
            try {
                if ($sqlite) {
                    $pdo->exec('ROLLBACK');
                } elseif ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } catch (Throwable $ignored) {
                // Best-effort rollback only.
            }
        }
        return ['ok' => false, 'found' => false, 'order' => null, 'result' => null, 'error' => 'Could not update order right now.'];
    }
}

function db_orders_read(): array
{
    $rows = db()->query('SELECT id, data_json, status, updated_at FROM orders ORDER BY id ASC')->fetchAll();
    $out = [];
    foreach ($rows as $row) {
        $o = json_decode((string) $row['data_json'], true);
        if (!is_array($o)) {
            continue;
        }
        $o['status']     = (string) $row['status'];
        $o['updated_at'] = (string) $row['updated_at'];
        $o['_idx']       = (int) $row['id'];
        $out[] = $o;
    }
    return $out;
}

function db_orders_replace_all(array $orders): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->exec('DELETE FROM orders');
        foreach ($orders as $o) {
            if (is_array($o)) {
                unset($o['_idx']);
                db_order_insert_with_pdo($pdo, $o);
            }
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        return false;
    }
}

function db_orders_for_customer(string $custId, string $phoneKey): array
{
    $stmt = db()->prepare(
        'SELECT data_json, status, updated_at FROM orders
         WHERE (customer_id IS NOT NULL AND customer_id = :cid)
            OR (phone_key != "" AND phone_key = :pk)
         ORDER BY id DESC'
    );
    $stmt->execute([':cid' => $custId, ':pk' => $phoneKey]);
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $o = json_decode((string) $row['data_json'], true);
        if (!is_array($o)) {
            continue;
        }
        $o['status']     = (string) $row['status'];
        $o['updated_at'] = (string) $row['updated_at'];
        $out[] = $o;
    }
    return $out;
}

/* ------------------------------------------------------------------ */
/*  Customers                                                          */
/* ------------------------------------------------------------------ */
function db_customer_find_by_phone(string $phoneKey): ?array
{
    if ($phoneKey === '') {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM customers WHERE phone_key = :pk LIMIT 1');
    $stmt->execute([':pk' => $phoneKey]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}

function db_customer_insert(array $c): bool
{
    $stmt = db()->prepare(
        'INSERT INTO customers (id, name, phone, phone_key, password_hash, created_at)
         VALUES (:id, :n, :ph, :pk, :pw, :c)'
    );
    return $stmt->execute([
        ':id' => (string) $c['id'],
        ':n'  => (string) $c['name'],
        ':ph' => (string) $c['phone'],
        ':pk' => (string) $c['phone_key'],
        ':pw' => (string) $c['password_hash'],
        ':c'  => (string) ($c['created_at'] ?? date('c')),
    ]);
}

/* ------------------------------------------------------------------ */
/*  Inbox (messages / wholesale)                                       */
/* ------------------------------------------------------------------ */
function db_inbox_table(string $file): ?string
{
    return match ($file) {
        'messages.json'  => 'messages',
        'wholesale.json' => 'wholesale',
        default          => null,
    };
}

function db_inbox_read(string $table): array
{
    if (!in_array($table, ['messages', 'wholesale'], true)) {
        return [];
    }
    $rows = db()->query("SELECT id, status, data_json, created_at FROM {$table} ORDER BY id ASC")->fetchAll();
    $out = [];
    foreach ($rows as $row) {
        $d = json_decode((string) $row['data_json'], true);
        if (!is_array($d)) {
            continue;
        }
        $d['status'] = (string) $row['status'];
        $d['at']     = (string) ($d['at'] ?? $row['created_at']);
        $d['_idx']   = (int) $row['id'];
        $out[] = $d;
    }
    return $out;
}

function db_inbox_insert(string $table, array $entry): bool
{
    if (!in_array($table, ['messages', 'wholesale'], true)) {
        return false;
    }
    $now = date('c');
    $entry['at'] = (string) ($entry['at'] ?? $now);
    $json = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    $stmt = db()->prepare("INSERT INTO {$table} (status, data_json, created_at) VALUES (:s, :d, :c)");
    return $stmt->execute([
        ':s' => (string) ($entry['status'] ?? 'new'),
        ':d' => $json,
        ':c' => $entry['at'],
    ]);
}

function db_inbox_replace_all(string $table, array $rows): bool
{
    if (!in_array($table, ['messages', 'wholesale'], true)) {
        return false;
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->exec("DELETE FROM {$table}");
        $stmt = $pdo->prepare("INSERT INTO {$table} (status, data_json, created_at) VALUES (:s, :d, :c)");
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            unset($row['_idx']);
            $at = (string) ($row['at'] ?? date('c'));
            $stmt->execute([
                ':s' => (string) ($row['status'] ?? 'new'),
                ':d' => json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                ':c' => $at,
            ]);
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        return false;
    }
}

/* ------------------------------------------------------------------ */
/*  Admins                                                             */
/* ------------------------------------------------------------------ */
function db_admin_row_normalize(array $row): array
{
    $perms = json_decode((string) ($row['permissions_json'] ?? '["*"]'), true);
    if (!is_array($perms)) {
        $perms = (($row['role'] ?? 'super_admin') === 'super_admin') ? ['*'] : [];
    }
    return [
        'username'      => (string) ($row['username'] ?? ''),
        'display_name'  => (string) ($row['display_name'] ?? ''),
        'password_hash' => (string) ($row['password_hash'] ?? ''),
        'role'          => (string) ($row['role'] ?? 'super_admin'),
        'permissions'   => array_values(array_map('strval', $perms)),
        'updated_at'    => (string) ($row['updated_at'] ?? ''),
    ];
}

function db_admin_get(): ?array
{
    $row = db()->query("SELECT * FROM admins ORDER BY CASE WHEN role = 'super_admin' THEN 0 ELSE 1 END, username ASC LIMIT 1")->fetch();
    return is_array($row) ? db_admin_row_normalize($row) : null;
}

function db_admin_find(string $username): ?array
{
    $stmt = db()->prepare('SELECT * FROM admins WHERE username = :u LIMIT 1');
    $stmt->execute([':u' => trim($username)]);
    $row = $stmt->fetch();
    return is_array($row) ? db_admin_row_normalize($row) : null;
}

function db_admins_all(): array
{
    $rows = db()->query("SELECT * FROM admins ORDER BY CASE WHEN role = 'super_admin' THEN 0 ELSE 1 END, username ASC")->fetchAll();
    return array_map('db_admin_row_normalize', $rows);
}

function db_admin_save(string $username, string $password, string $role = 'super_admin', array $permissions = ['*'], string $displayName = ''): bool
{
    $username = trim($username);
    if ($username === '') {
        return false;
    }
    $permsJson = json_encode(array_values($permissions), JSON_UNESCAPED_SLASHES);
    $sql = db_is_mysql()
        ? 'INSERT INTO admins (`username`, `display_name`, `password_hash`, `role`, `permissions_json`, `updated_at`)
           VALUES (:u, :d, :p, :r, :j, :t)
           ON DUPLICATE KEY UPDATE `display_name` = VALUES(`display_name`), `password_hash` = VALUES(`password_hash`), `role` = VALUES(`role`), `permissions_json` = VALUES(`permissions_json`), `updated_at` = VALUES(`updated_at`)'
        : 'INSERT INTO admins (username, display_name, password_hash, role, permissions_json, updated_at)
           VALUES (:u, :d, :p, :r, :j, :t)
           ON CONFLICT(username) DO UPDATE SET display_name = excluded.display_name, password_hash = excluded.password_hash, role = excluded.role, permissions_json = excluded.permissions_json, updated_at = excluded.updated_at';
    $stmt = db()->prepare($sql);
    return $stmt->execute([
        ':u' => $username,
        ':d' => trim($displayName),
        ':p' => password_hash($password, PASSWORD_DEFAULT),
        ':r' => $role === 'super_admin' ? 'super_admin' : 'admin',
        ':j' => $permsJson !== false ? $permsJson : '[]',
        ':t' => date('c'),
    ]);
}

function db_admin_update_meta(string $username, string $displayName, array $permissions, ?string $newPassword = null): bool
{
    $permsJson = json_encode(array_values($permissions), JSON_UNESCAPED_SLASHES);
    if ($newPassword !== null && $newPassword !== '') {
        $stmt = db()->prepare('UPDATE admins SET display_name = :d, permissions_json = :j, password_hash = :p, updated_at = :t WHERE username = :u');
        return $stmt->execute([
            ':d' => trim($displayName),
            ':j' => $permsJson !== false ? $permsJson : '[]',
            ':p' => password_hash($newPassword, PASSWORD_DEFAULT),
            ':t' => date('c'),
            ':u' => trim($username),
        ]);
    }
    $stmt = db()->prepare('UPDATE admins SET display_name = :d, permissions_json = :j, updated_at = :t WHERE username = :u');
    return $stmt->execute([
        ':d' => trim($displayName),
        ':j' => $permsJson !== false ? $permsJson : '[]',
        ':t' => date('c'),
        ':u' => trim($username),
    ]);
}

function db_admin_delete(string $username): bool
{
    $stmt = db()->prepare("DELETE FROM admins WHERE username = :u AND role != 'super_admin'");
    return $stmt->execute([':u' => trim($username)]);
}
