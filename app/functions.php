<?php
declare(strict_types=1);

/* ------------------------------------------------------------------ */
/*  Data helpers                                                       */
/* ------------------------------------------------------------------ */
function json_read(string $file): array
{
    $path = RIAGH_ROOT . '/data/' . $file;
    if (!is_file($path)) {
        throw new RuntimeException("Missing data file: {$file}");
    }
    $data = json_decode((string) file_get_contents($path), true);
    if (!is_array($data)) {
        throw new RuntimeException("Invalid JSON in data file: {$file}");
    }
    return $data;
}

/* ------------------------------------------------------------------ */
/*  Output & URL helpers                                               */
/* ------------------------------------------------------------------ */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function base_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $dir    = rtrim(str_replace('\\', '/', dirname($script)), '/');
        $base   = ($dir === '' || $dir === '.') ? '' : $dir;
    }
    $path = ltrim($path, '/');
    return $base . '/' . $path;
}

function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = RIAGH_ROOT . '/' . $path;
    $v    = is_file($file) ? (string) filemtime($file) : '1';
    return base_url($path) . '?v=' . $v;
}

function redirect(string $path): never
{
    $isAbsolute = (bool) preg_match('#^https?://#', $path);
    $isLocalRoot = base_url('') !== '' && str_starts_with($path, base_url(''));
    header('Location: ' . (($isAbsolute || $isLocalRoot) ? $path : base_url($path)));
    exit;
}

/**
 * True when the current request expects a JSON response (AJAX cart calls).
 */
function wants_json(): bool
{
    if (($_POST['ajax'] ?? '') === '1') {
        return true;
    }
    $xrw    = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    return $xrw === 'xmlhttprequest' || (str_contains($accept, 'application/json') && !str_contains($accept, 'text/html'));
}

/**
 * Only allow redirects back to a local page (prevents open redirects).
 */
function safe_return(string $fallback = 'cart.php'): string
{
    $candidates = [
        $_POST['return'] ?? null,
        $_GET['return'] ?? null,
        $_SERVER['HTTP_REFERER'] ?? null,
    ];
    foreach ($candidates as $candidate) {
        if (!is_string($candidate) || $candidate === '') {
            continue;
        }
        $parts = parse_url($candidate);
        if ($parts === false) {
            continue;
        }
        if (isset($parts['host'])) {
            $host = $parts['host'];
            $self = parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST);
            if ($host !== $self) {
                continue;
            }
        }
        $path = $parts['path'] ?? '';
        if ($path === '' || str_contains($path, '..')) {
            continue;
        }
        // If it's already absolute to our app, use it; otherwise prefix with base.
        if (str_starts_with($path, base_url(''))) {
            $url = $path;
        } else {
            $url = base_url(ltrim($path, '/'));
        }
        if (!empty($parts['query'])) {
            $url .= '?' . $parts['query'];
        }
        if (!empty($parts['fragment'])) {
            $url .= '#' . $parts['fragment'];
        }
        return $url;
    }
    return base_url($fallback);
}

function money(float|int $amount): string
{
    $amount = (float) $amount;
    $decimals = abs($amount - round($amount)) > 0.001 ? 2 : 0;
    return 'GH₵' . number_format($amount, $decimals);
}

function current_page(): string
{
    return basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
}

function is_page(string $page): bool
{
    return current_page() === $page;
}

function whatsapp_link(string $text, ?string $number = null): string
{
    global $site;
    $number = $number ?? (string) $site['contact']['whatsapp'];
    return 'https://wa.me/' . preg_replace('/\D+/', '', $number) . '?text=' . rawurlencode($text);
}

/* ------------------------------------------------------------------ */
/*  Catalogue helpers                                                  */
/* ------------------------------------------------------------------ */
function product_by_slug(string $slug, ?array $products = null): ?array
{
    $list = $products ?? $GLOBALS['products'];
    foreach ($list as $product) {
        if ($product['slug'] === $slug) {
            return $product;
        }
    }
    return null;
}

function collection_by_slug(string $slug): ?array
{
    global $collections;
    foreach ($collections as $collection) {
        if ($collection['slug'] === $slug) {
            return $collection;
        }
    }
    return null;
}

function products_in_collection(string $slug, ?array $products = null): array
{
    $list = $products ?? $GLOBALS['products'];
    return array_values(array_filter($list, static fn(array $p): bool => in_array($slug, $p['collections'], true)));
}

function featured_products(int $limit = 4): array
{
    global $products;
    $list = array_values(array_filter($products, static fn(array $p): bool => !empty($p['featured'])));
    usort($list, static fn(array $a, array $b): int => ($a['featured_rank'] ?? 99) <=> ($b['featured_rank'] ?? 99));
    return array_slice($list, 0, $limit);
}

function related_products(array $product, int $limit = 3): array
{
    global $products;
    $out = [];
    foreach ($product['pairs_with'] ?? [] as $slug) {
        $p = product_by_slug($slug);
        if ($p && $p['slug'] !== $product['slug']) {
            $out[] = $p;
        }
    }
    if (count($out) < $limit) {
        foreach ($products as $p) {
            if ($p['slug'] === $product['slug'] || in_array($p['slug'], array_column($out, 'slug'), true)) {
                continue;
            }
            if (array_intersect($p['collections'], $product['collections'])) {
                $out[] = $p;
            }
            if (count($out) >= $limit) {
                break;
            }
        }
    }
    return array_slice($out, 0, $limit);
}

function collection_name(string $slug): string
{
    $c = collection_by_slug($slug);
    return $c['name'] ?? ucfirst($slug);
}

function catalogue_stats(): array
{
    global $products;
    $reviews = 0;
    $weighted = 0.0;
    foreach ($products as $p) {
        $count = (int) ($p['review_count'] ?? 0);
        $reviews += $count;
        $weighted += ((float) ($p['rating'] ?? 0)) * $count;
    }
    return [
        'average' => $reviews > 0 ? round($weighted / $reviews, 1) : 0.0,
        'reviews' => $reviews,
        'products' => count($products),
    ];
}

/**
 * Products that can be part of a search result.
 */
function search_index(): array
{
    global $products;
    $index = [];
    foreach ($products as $p) {
        $index[] = [
            'slug'    => $p['slug'],
            'name'    => $p['name'],
            'sub'     => $p['subtitle'],
            'price'   => money((float) $p['price']),
            'image'   => base_url($p['images'][0]['src']),
            'cat'     => $p['category'],
            'tags'    => strtolower($p['name'] . ' ' . $p['subtitle'] . ' ' . $p['category'] . ' ' . implode(' ', $p['collections']) . ' ' . ($p['badge'] ?? '')),
        ];
    }
    return $index;
}

/* ------------------------------------------------------------------ */
/*  Cart (PHP session)                                                 */
/* ------------------------------------------------------------------ */
function &cart(): array
{
    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }
    return $_SESSION['cart'];
}

function cart_add(string $slug, int $qty = 1): bool
{
    if (!product_by_slug($slug)) {
        return false;
    }
    $qty = max(1, min(20, $qty));
    $c = &cart();
    $c[$slug] = min(20, (int) ($c[$slug] ?? 0) + $qty);
    return true;
}

function cart_set(string $slug, int $qty): void
{
    $qty = max(0, min(20, $qty));
    $c = &cart();
    if ($qty === 0) {
        unset($c[$slug]);
    } elseif (product_by_slug($slug)) {
        $c[$slug] = $qty;
    }
}

function cart_remove(string $slug): void
{
    $c = &cart();
    unset($c[$slug]);
}

function cart_clear(): void
{
    $_SESSION['cart'] = [];
    unset($_SESSION['coupon']);
}

function cart_items(): array
{
    $items = [];
    foreach (cart() as $slug => $qty) {
        $p = product_by_slug((string) $slug);
        if (!$p || $qty < 1) {
            continue;
        }
        $items[] = [
            'product'    => $p,
            'slug'       => $p['slug'],
            'name'       => $p['name'],
            'subtitle'   => $p['subtitle'],
            'image'      => $p['images'][0]['src'],
            'price'      => (float) $p['price'],
            'qty'        => (int) $qty,
            'line_total' => (float) $p['price'] * (int) $qty,
        ];
    }
    return $items;
}

function cart_totals(): array
{
    global $site;
    $items    = cart_items();
    $count    = 0;
    $subtotal = 0.0;
    foreach ($items as $item) {
        $count    += $item['qty'];
        $subtotal += $item['line_total'];
    }
    $couponCode = $_SESSION['coupon'] ?? null;
    $discount   = 0.0;
    $coupon     = null;
    if ($couponCode && isset($site['coupons'][$couponCode])) {
        $coupon = $site['coupons'][$couponCode];
        if (($coupon['type'] ?? '') === 'percent') {
            $discount = round($subtotal * ((float) $coupon['value'] / 100), 2);
        }
    }
    $total       = max(0.0, $subtotal - $discount);
    $threshold   = (float) $site['shipping']['free_threshold'];
    $freeGap     = max(0.0, $threshold - $total);
    return [
        'count'        => $count,
        'subtotal'     => $subtotal,
        'discount'     => $discount,
        'coupon'       => $couponCode,
        'coupon_label' => $coupon['label'] ?? '',
        'total'        => $total,
        'threshold'    => $threshold,
        'free_gap'     => $freeGap,
        'free_delivery'=> $total >= $threshold && $count > 0,
    ];
}

/**
 * Payload shared with the JavaScript cart drawer.
 */
function cart_payload(): array
{
    $items  = cart_items();
    $totals = cart_totals();
    return [
        'count'        => $totals['count'],
        'subtotal'     => money($totals['subtotal']),
        'discount'     => money($totals['discount']),
        'total'        => money($totals['total']),
        'coupon'       => $totals['coupon'],
        'coupon_label' => $totals['coupon_label'],
        'threshold'    => $totals['threshold'],
        'free_gap'     => $totals['free_gap'],
        'free_progress'=> $totals['threshold'] > 0 ? min(100, (int) round(($totals['total'] / $totals['threshold']) * 100)) : 100,
        'free_delivery'=> $totals['free_delivery'],
        'items'        => array_map(static fn(array $i): array => [
            'slug'       => $i['slug'],
            'name'       => $i['name'],
            'subtitle'   => $i['subtitle'],
            'image'      => base_url($i['image']),
            'url'        => base_url('product.php?slug=' . urlencode($i['slug'])),
            'price'      => money($i['price']),
            'qty'        => $i['qty'],
            'line_total' => money($i['line_total']),
        ], $items),
    ];
}

function apply_coupon(string $code): array
{
    global $site;
    $code = strtoupper(trim($code));
    if ($code === '') {
        return [false, 'Enter a code to apply.'];
    }
    if (empty(cart_items())) {
        return [false, 'Add a ritual to your bag before applying a code.'];
    }
    if (!isset($site['coupons'][$code])) {
        return [false, 'That code isn\'t valid. Check the spelling and try again.'];
    }
    $_SESSION['coupon'] = $code;
    return [true, 'Code applied — ' . $site['coupons'][$code]['label'] . '.'];
}

function remove_coupon(): void
{
    unset($_SESSION['coupon']);
}

/* ------------------------------------------------------------------ */
/*  Delivery                                                           */
/* ------------------------------------------------------------------ */
function delivery_options(): array
{
    global $site;
    $s = $site['shipping'];
    return [
        'accra' => [
            'label' => 'Accra & Tema rider',
            'fee'   => (float) $s['accra_fee'],
            'eta'   => $s['accra_eta'],
            'note'  => 'Door-to-door by our trusted rider. We share the rider\'s number on dispatch day.',
        ],
        'nationwide' => [
            'label' => 'Nationwide courier',
            'fee'   => (float) $s['nationwide_fee'],
            'eta'   => $s['nationwide_eta'],
            'note'  => 'Delivered to your nearest courier terminal or door, depending on your city.',
        ],
        'pickup' => [
            'label' => 'Studio pick-up (Osu)',
            'fee'   => 0.0,
            'eta'   => 'Ready in 24 hours',
            'note'  => 'Collect from ' . $s['pickup_location'] . ', Monday to Friday, 9am–5pm.',
        ],
    ];
}

function delivery_fee_for(string $method): float
{
    $options = delivery_options();
    if (!isset($options[$method])) {
        $method = 'accra';
    }
    $totals = cart_totals();
    if ($method !== 'pickup' && $totals['free_delivery']) {
        return 0.0;
    }
    return (float) $options[$method]['fee'];
}

/* ------------------------------------------------------------------ */
/*  CSRF, flash messages & forms                                       */
/* ------------------------------------------------------------------ */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token): bool
{
    return is_string($token) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $all = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($all) ? $all : [];
}

function log_entry(string $file, array $entry): bool
{
    $dir = RIAGH_ROOT . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $entry['at'] = date('c');
    $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return $line !== false && file_put_contents($dir . '/' . $file, $line . PHP_EOL, FILE_APPEND | LOCK_EX) !== false;
}

function order_reference(): string
{
    return 'RG-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
}

function array_get(array $arr, string $key, mixed $default = ''): mixed
{
    return $arr[$key] ?? $default;
}

function stars(float $rating, string $class = 'stars'): string
{
    $full = (int) floor($rating + 0.25);
    $out  = '<span class="' . e($class) . '" aria-label="' . e(number_format($rating, 1)) . ' out of 5 stars">';
    for ($i = 1; $i <= 5; $i++) {
        $out .= '<span class="star' . ($i <= $full ? ' is-on' : '') . '" aria-hidden="true">' . icon('star') . '</span>';
    }
    $out .= '</span>';
    return $out;
}

function render_partial(string $name, array $vars = []): void
{
    $path = RIAGH_ROOT . '/app/views/partials/' . $name . '.php';
    if (!is_file($path)) {
        return;
    }
    // Make shared page data (loaded in global scope) visible inside the partial.
    $shared = [];
    foreach (['site', 'products', 'collections', 'stockists', 'faqs', 'popup', 'pageTitle', 'pageDescription', 'pageKey', 'bodyClass', 'notFoundSlug'] as $key) {
        if (array_key_exists($key, $GLOBALS) && !array_key_exists($key, $vars)) {
            $shared[$key] = $GLOBALS[$key];
        }
    }
    extract($shared, EXTR_SKIP);
    extract($vars, EXTR_SKIP);
    include $path;
}

function product_url(array $product): string
{
    return base_url('product.php?slug=' . urlencode($product['slug']));
}

function collection_url(string $slug): string
{
    return base_url('shop.php?collection=' . urlencode($slug));
}
