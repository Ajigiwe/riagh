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
    return is_file(admin_config_path());
}

function admin_load_config(): ?array
{
    $path = admin_config_path();
    if (!is_file($path)) {
        return null;
    }
    $data = json_decode((string) file_get_contents($path), true);
    return is_array($data) && !empty($data['username']) && !empty($data['password_hash']) ? $data : null;
}

function admin_save_config(string $username, string $password): bool
{
    $dir = RIAGH_ROOT . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $payload = [
        'username'      => trim($username),
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'updated_at'    => date('c'),
    ];
    return file_put_contents(
        admin_config_path(),
        json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL,
        LOCK_EX
    ) !== false;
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
    $path = RIAGH_ROOT . '/storage/' . $file;
    if (!is_file($path)) {
        return [];
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return [];
    }
    $rows = [];
    foreach ($lines as $idx => $line) {
        $decoded = json_decode($line, true);
        if (is_array($decoded)) {
            $decoded['_idx'] = $idx;
            $rows[] = $decoded;
        }
    }
    return $rows;
}

function jsonl_write(string $file, array $rows): bool
{
    $dir = RIAGH_ROOT . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $lines = [];
    foreach ($rows as $row) {
        unset($row['_idx']);
        $encoded = json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded !== false) {
            $lines[] = $encoded;
        }
    }
    $content = empty($lines) ? '' : implode(PHP_EOL, $lines) . PHP_EOL;
    return file_put_contents($dir . '/' . $file, $content, LOCK_EX) !== false;
}

function data_write(string $file, array $data): bool
{
    $path = RIAGH_ROOT . '/data/' . $file;
    $tmp  = $path . '.tmp';
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    if (file_put_contents($tmp, $json . PHP_EOL, LOCK_EX) === false) {
        return false;
    }
    return rename($tmp, $path);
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
