<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

/* ------------------------------------------------------------------ */
/*  URL helpers (work on Windows & Unix, root or subdirectory host)    */
/* ------------------------------------------------------------------ */
function admin_base(): string
{
    static $base = null;
    if ($base === null) {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/admin/index.php');
        $dir    = rtrim(str_replace('\\', '/', dirname($script)), '/');
        $base   = ($dir === '' || $dir === '.') ? '/admin' : $dir;
    }
    return $base;
}

function store_base(): string
{
    $adminBase = admin_base();
    $parent    = rtrim(str_replace('\\', '/', dirname($adminBase)), '/');
    return ($parent === '' || $parent === '.') ? '' : $parent;
}

function admin_url(string $path = ''): string
{
    return admin_base() . '/' . ltrim($path, '/');
}

function store_url(string $path = ''): string
{
    return store_base() . '/' . ltrim($path, '/');
}

function admin_redirect(string $path): never
{
    header('Location: ' . admin_url($path));
    exit;
}

/* ------------------------------------------------------------------ */
/*  Admin credentials (stored hashed in storage/admin.json)            */
/* ------------------------------------------------------------------ */
function admin_config_path(): string
{
    return RIAGH_ROOT . '/storage/admin.json';
}

function admin_is_configured(): bool
{
    return db_admin_get() !== null;
}

function admin_load_config(): ?array
{
    $row = db_admin_get();
    return $row && !empty($row['username']) && !empty($row['password_hash']) ? $row : null;
}

function admin_save_config(string $username, string $password): bool
{
    return db_admin_save($username, $password);
}

function admin_logged_in(): bool
{
    return !empty($_SESSION['admin_auth']) && !empty($_SESSION['admin_user']);
}

function admin_require_auth(): void
{
    if (!admin_logged_in()) {
        admin_redirect('login.php');
    }
}

function admin_flash(string $type, string $message): void
{
    $_SESSION['admin_flash'][] = ['type' => $type, 'message' => $message];
}

function admin_get_flashes(): array
{
    $all = $_SESSION['admin_flash'] ?? [];
    unset($_SESSION['admin_flash']);
    return is_array($all) ? $all : [];
}

/* ------------------------------------------------------------------ */
/*  Flat-file JSON / JSONL storage helpers                             */
/* ------------------------------------------------------------------ */
function jsonl_read(string $file): array
{
    if ($file === 'orders.json') {
        return db_orders_read();
    }
    $inbox = db_inbox_table($file);
    if ($inbox !== null) {
        return db_inbox_read($inbox);
    }
    return [];
}

function jsonl_write(string $file, array $rows): bool
{
    if ($file === 'orders.json') {
        return db_orders_replace_all($rows);
    }
    $inbox = db_inbox_table($file);
    if ($inbox !== null) {
        return db_inbox_replace_all($inbox, $rows);
    }
    return false;
}

function data_write(string $file, array $data): bool
{
    if ($file === 'products.json') {
        return db_save_products($data);
    }
    $key = pathinfo($file, PATHINFO_FILENAME);
    return db_set_setting($key, $data);
}

/* ------------------------------------------------------------------ */
/*  Formatting & status helpers                                        */
/* ------------------------------------------------------------------ */
function order_statuses(): array
{
    return [
        'pending'    => ['label' => 'Pending',    'tone' => 'amber'],
        'confirmed'  => ['label' => 'Confirmed',  'tone' => 'olive'],
        'dispatched' => ['label' => 'Dispatched', 'tone' => 'blue'],
        'delivered'  => ['label' => 'Delivered',  'tone' => 'green'],
        'cancelled'  => ['label' => 'Cancelled',  'tone' => 'red'],
    ];
}

function admin_status_meta(string $status): array
{
    $map = order_statuses();
    $key = strtolower($status);
    if ($key === 'demo-unpaid') {
        $key = 'pending';
    }
    return $map[$key] ?? ['label' => ucfirst($status), 'tone' => 'muted'];
}

function admin_date(?string $iso): string
{
    if (!$iso) {
        return '—';
    }
    $ts = strtotime($iso);
    return $ts ? date('j M Y, H:i', $ts) : $iso;
}

function admin_slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-');
}

function admin_counts(): array
{
    $orders    = jsonl_read('orders.json');
    $messages  = jsonl_read('messages.json');
    $wholesale = jsonl_read('wholesale.json');

    $pendingOrders = 0;
    foreach ($orders as $o) {
        $st = strtolower((string) ($o['status'] ?? 'pending'));
        if ($st === 'pending' || $st === 'demo-unpaid') {
            $pendingOrders++;
        }
    }
    $unreadMessages = 0;
    foreach ($messages as $m) {
        if (($m['status'] ?? 'new') === 'new') {
            $unreadMessages++;
        }
    }
    $unreadWholesale = 0;
    foreach ($wholesale as $w) {
        if (($w['status'] ?? 'new') === 'new') {
            $unreadWholesale++;
        }
    }

    return [
        'orders_pending' => $pendingOrders,
        'inbox_unread'   => $unreadMessages + $unreadWholesale,
        'msg_unread'     => $unreadMessages,
        'ws_unread'      => $unreadWholesale,
    ];
}
