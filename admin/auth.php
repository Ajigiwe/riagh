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

function admin_save_config(string $username, string $password, string $role = 'super_admin', array $permissions = ['*'], string $displayName = ''): bool
{
    return db_admin_save($username, $password, $role, $permissions, $displayName);
}

function admin_permission_list(): array
{
    return [
        'dashboard' => ['label' => 'Dashboard',     'page' => 'index.php',    'desc' => 'Overview KPIs & recent activity'],
        'orders'    => ['label' => 'Orders',        'page' => 'orders.php',   'desc' => 'View orders, update status, export CSV & receipts'],
        'customers' => ['label' => 'Registered Users', 'page' => 'customers.php', 'desc' => 'View registered customer accounts and order history'],
        'products'  => ['label' => 'Products',      'page' => 'products.php', 'desc' => 'Add, edit, delete products & upload images'],
        'promos'    => ['label' => 'Promo Codes',   'page' => 'promos.php',   'desc' => 'Create discounts & send promo SMS'],
        'messages'  => ['label' => 'Inbox',         'page' => 'messages.php', 'desc' => 'Read & manage contact and wholesale enquiries'],
        'hero'      => ['label' => 'Hero Slider',   'page' => 'hero.php',     'desc' => 'Edit homepage hero slides & images'],
        'popup'     => ['label' => 'Popup Message', 'page' => 'popup.php',    'desc' => 'Manage first-time visitor welcome popup'],
        'sms'       => ['label' => 'SMS (Moolre)',  'page' => 'sms.php',      'desc' => 'Configure Moolre SMS & send bulk/test SMS'],
        'payments'  => ['label' => 'Payments',      'page' => 'payments.php', 'desc' => 'Configure Paystack keys, mode & webhook URLs'],
        'settings'  => ['label' => 'Settings',      'page' => 'settings.php', 'desc' => 'Store contact, delivery rates & own password'],
        'deploy'    => ['label' => 'Deploy',        'page' => 'deploy.php',   'desc' => 'Pull latest main from GitHub and deploy live updates'],
        'data'      => ['label' => 'Data & Backups', 'page' => 'data.php',     'desc' => 'Backups, restore & data wipe tools'],
    ];
}

function admin_logged_in(): bool
{
    return !empty($_SESSION['admin_auth']) && !empty($_SESSION['admin_user']);
}

function admin_is_super(): bool
{
    return admin_logged_in() && (($_SESSION['admin_role'] ?? 'super_admin') === 'super_admin');
}

function admin_can(string $perm): bool
{
    if (!admin_logged_in()) {
        return false;
    }
    if (admin_is_super()) {
        return true;
    }
    $perms = (array) ($_SESSION['admin_perms'] ?? []);
    return in_array('*', $perms, true) || in_array($perm, $perms, true);
}

function admin_first_allowed_page(): string
{
    foreach (admin_permission_list() as $perm => $meta) {
        if (admin_can($perm)) {
            return $meta['page'];
        }
    }
    return 'logout.php';
}

function admin_require_auth(): void
{
    if (!admin_logged_in()) {
        admin_redirect('login.php');
    }
    // Refresh role & permissions from DB on each request so revocations apply immediately.
    $fresh = db_admin_find((string) $_SESSION['admin_user']);
    if (!$fresh) {
        unset($_SESSION['admin_auth'], $_SESSION['admin_user'], $_SESSION['admin_role'], $_SESSION['admin_perms'], $_SESSION['admin_display']);
        admin_redirect('login.php');
    }
    $_SESSION['admin_role']    = $fresh['role'];
    $_SESSION['admin_perms']   = $fresh['permissions'];
    $_SESSION['admin_display'] = $fresh['display_name'];
}

function admin_require_perm(string $perm): void
{
    admin_require_auth();
    if (!admin_can($perm)) {
        $fallback = admin_first_allowed_page();
        if ($fallback === 'logout.php') {
            admin_flash('error', 'Your account currently has no section permissions. Contact the Super Admin.');
            admin_redirect('logout.php');
        }
        admin_flash('error', 'You do not have permission to access that section.');
        admin_redirect($fallback);
    }
}

function admin_require_super(): void
{
    admin_require_auth();
    if (!admin_is_super()) {
        admin_flash('error', 'Only the Super Admin can manage admin accounts.');
        admin_redirect(admin_first_allowed_page());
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
        'orders_pending'   => $pendingOrders,
        'inbox_unread'     => $unreadMessages + $unreadWholesale,
        'msg_unread'       => $unreadMessages,
        'ws_unread'        => $unreadWholesale,
        'pipeline_pending' => function_exists('pipeline_pending_count') ? pipeline_pending_count() : 0,
    ];
}
