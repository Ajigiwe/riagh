<?php
declare(strict_types=1);

/**
 * riagh — SQLite database layer (PDO)
 * File: storage/riagh.sqlite (gitignored — survives Git deployments).
 * Automatically creates schema and seeds once from data/*.json & storage/*.json.
 */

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

    db_init_schema($pdo);
    db_auto_seed($pdo);

    return $pdo;
}

function db_init_schema(PDO $pdo): void
{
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

    $now = date('c');

    // Settings keys from data/*.json
    $settingKeys = ['site', 'collections', 'stockists', 'faqs', 'popup', 'hero'];
    $stCount = (int) $pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn();
    if ($stCount === 0) {
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO settings (key, value_json, updated_at) VALUES (:k, :v, :u)');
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
                $stmt = $pdo->prepare('INSERT OR IGNORE INTO admins (username, password_hash, updated_at) VALUES (:u, :p, :t)');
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
        $stmt = $pdo->prepare('INSERT OR IGNORE INTO customers (id, name, phone, phone_key, password_hash, created_at) VALUES (:id, :n, :ph, :pk, :pw, :c)');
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
    $stmt = db()->prepare('SELECT value_json FROM settings WHERE key = :k');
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
    $stmt = db()->prepare(
        'INSERT INTO settings (key, value_json, updated_at) VALUES (:k, :v, :u)
         ON CONFLICT(key) DO UPDATE SET value_json = excluded.value_json, updated_at = excluded.updated_at'
    );
    return $stmt->execute([':k' => $key, ':v' => $json, ':u' => date('c')]);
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
            $json = json_encode($p, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                continue;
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
        $pdo->rollBack();
        return false;
    }
}

function db_save_products(array $products): bool
{
    return db_save_products_with_pdo(db(), $products);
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
    $stmt = $pdo->prepare(
        'INSERT OR REPLACE INTO orders (reference, customer_id, phone_key, status, total, data_json, created_at, updated_at)
         VALUES (:ref, :cid, :pk, :st, :tot, :json, :cr, :up)'
    );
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
function db_admin_get(): ?array
{
    $row = db()->query('SELECT username, password_hash, updated_at FROM admins LIMIT 1')->fetch();
    return is_array($row) ? $row : null;
}

function db_admin_save(string $username, string $password): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->exec('DELETE FROM admins');
        $stmt = $pdo->prepare('INSERT INTO admins (username, password_hash, updated_at) VALUES (:u, :p, :t)');
        $stmt->execute([
            ':u' => trim($username),
            ':p' => password_hash($password, PASSWORD_DEFAULT),
            ':t' => date('c'),
        ]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        $pdo->rollBack();
        return false;
    }
}
