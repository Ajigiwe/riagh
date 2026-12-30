<?php
declare(strict_types=1);

/* ------------------------------------------------------------------ */
/*  Data helpers                                                       */
/* ------------------------------------------------------------------ */
function json_read(string $file): array
{
    if (function_exists('db')) {
        if ($file === 'products.json') {
            return db_all_products();
        }
        $key = pathinfo($file, PATHINFO_FILENAME);
        if (in_array($key, ['site', 'collections', 'stockists', 'faqs', 'popup', 'hero'], true)) {
            $data = db_get_setting($key);
            if (!empty($data) || in_array($key, ['popup', 'hero'], true)) {
                return $data;
            }
        }
    }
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

/**
 * Resizes and compresses an uploaded product image (max 1200px) when GD is available.
 */
function optimize_product_image_file(string $path, string $mime): void
{
    if (!extension_loaded('gd') || $mime === 'image/gif') {
        return;
    }
    $info = @getimagesize($path);
    if (!$info || empty($info[0]) || empty($info[1])) {
        return;
    }
    [$w, $h] = [(int) $info[0], (int) $info[1]];
    $maxDim = 1200;

    $srcImg = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($path),
        'image/png'  => @imagecreatefrompng($path),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
        default      => false,
    };
    if (!$srcImg) {
        return;
    }

    if ($w > $maxDim || $h > $maxDim) {
        $scale = min($maxDim / $w, $maxDim / $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dstImg = imagecreatetruecolor($nw, $nh);
        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($dstImg, false);
            imagesavealpha($dstImg, true);
        }
        imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($srcImg);
        $srcImg = $dstImg;
    } elseif ($mime === 'image/png' || $mime === 'image/webp') {
        imagealphablending($srcImg, false);
        imagesavealpha($srcImg, true);
    }

    match ($mime) {
        'image/jpeg' => @imagejpeg($srcImg, $path, 82),
        'image/png'  => @imagepng($srcImg, $path, 7),
        'image/webp' => function_exists('imagewebp') ? @imagewebp($srcImg, $path, 82) : false,
        default      => false,
    };
    imagedestroy($srcImg);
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
    return 'GH₵ ' . number_format($amount, $decimals);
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
        $imgSrc = (string) ($p['images'][0]['src'] ?? 'assets/img/collections/wellness.svg');
        $cols   = is_array($p['collections'] ?? null) ? $p['collections'] : [];
        $index[] = [
            'slug'    => $p['slug'],
            'name'    => $p['name'],
            'sub'     => $p['subtitle'] ?? '',
            'price'   => money((float) $p['price']),
            'image'   => base_url($imgSrc),
            'cat'     => $p['category'] ?? '',
            'tags'    => strtolower(implode(' ', [
                (string) ($p['name'] ?? ''),
                (string) ($p['subtitle'] ?? ''),
                (string) ($p['category'] ?? ''),
                (string) ($p['size'] ?? ''),
                (string) ($p['short_description'] ?? ''),
                implode(' ', $cols),
                (string) ($p['badge'] ?? ''),
            ])),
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

function coupon_is_enabled(array $coupon): bool
{
    return !array_key_exists('enabled', $coupon) || !empty($coupon['enabled']);
}

function coupon_show_in_app(array $coupon): bool
{
    return !array_key_exists('show_in_app', $coupon) || !empty($coupon['show_in_app']);
}

function coupon_eligible_subtotal(array $coupon, array $items): float
{
    $allowed = array_values(array_filter(array_map('strval', (array) ($coupon['product_slugs'] ?? []))));
    if (empty($allowed)) {
        $sum = 0.0;
        foreach ($items as $item) {
            $sum += (float) $item['line_total'];
        }
        return $sum;
    }
    $sum = 0.0;
    foreach ($items as $item) {
        if (in_array((string) $item['slug'], $allowed, true)) {
            $sum += (float) $item['line_total'];
        }
    }
    return $sum;
}

function promo_config(): array
{
    global $site;
    $promo = $site['promo'] ?? null;
    return is_array($promo) ? $promo : [];
}

function promo_today(): string
{
    try {
        $tz = new DateTimeZone('Africa/Accra');
    } catch (Throwable $e) {
        $tz = new DateTimeZone('UTC');
    }
    return (new DateTimeImmutable('now', $tz))->format('Y-m-d');
}

function promo_is_active(?string $today = null): bool
{
    $promo = promo_config();
    if (empty($promo['enabled'])) {
        return false;
    }
    $percent = (float) ($promo['percent'] ?? 0);
    if ($percent <= 0) {
        return false;
    }
    $today = $today !== null ? $today : promo_today();
    $start = trim((string) ($promo['starts_at'] ?? ''));
    $end   = trim((string) ($promo['ends_at'] ?? ''));
    if ($start !== '' && $today < $start) {
        return false;
    }
    if ($end !== '' && $today > $end) {
        return false;
    }
    return true;
}

/**
 * Banner/popup visibility: promo announcements appear from the day before the
 * promo starts through its final day, while the discount itself only applies
 * from starts_at to ends_at.
 */
function promo_is_announced(?string $today = null): bool
{
    $promo = promo_config();
    if (empty($promo['enabled']) || (float) ($promo['percent'] ?? 0) <= 0) {
        return false;
    }
    $today = $today !== null ? $today : promo_today();
    $end   = trim((string) ($promo['ends_at'] ?? ''));
    if ($end !== '' && $today > $end) {
        return false;
    }
    $start = trim((string) ($promo['starts_at'] ?? ''));
    if ($start !== '') {
        try {
            $tz = new DateTimeZone('Africa/Accra');
        } catch (Throwable $e) {
            $tz = new DateTimeZone('UTC');
        }
        $startDate = DateTimeImmutable::createFromFormat('!Y-m-d', $start, $tz);
        if ($startDate) {
            $announceFrom = $startDate->modify('-1 day')->format('Y-m-d');
            if ($today < $announceFrom) {
                return false;
            }
        }
    }
    return true;
}

function promo_configured_percent(): float
{
    return max(0.0, min(100.0, (float) (promo_config()['percent'] ?? 0)));
}

function promo_percent(): float
{
    if (!promo_is_active()) {
        return 0.0;
    }
    return promo_configured_percent();
}

function promo_percent_label(): string
{
    $percent = promo_configured_percent();
    if ($percent <= 0) {
        return '';
    }
    $decimals = abs($percent - round($percent)) > 0.001 ? 2 : 0;
    return rtrim(rtrim(number_format($percent, $decimals, '.', ''), '0'), '.') . '%';
}

function promo_label(): string
{
    $promo = promo_config();
    $label = trim((string) ($promo['label'] ?? ''));
    if ($label !== '') {
        return $label;
    }
    $percentLabel = promo_percent_label();
    return $percentLabel !== '' ? $percentLabel . ' off all products' : '';
}

function promo_date_range_label(): string
{
    $promo = promo_config();
    $startRaw = trim((string) ($promo['starts_at'] ?? ''));
    $endRaw   = trim((string) ($promo['ends_at'] ?? ''));
    if ($startRaw === '' && $endRaw === '') {
        return '';
    }
    try {
        $tz = new DateTimeZone('Africa/Accra');
    } catch (Throwable $e) {
        $tz = new DateTimeZone('UTC');
    }
    $start = $startRaw !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $startRaw, $tz) : null;
    $end   = $endRaw !== '' ? DateTimeImmutable::createFromFormat('!Y-m-d', $endRaw, $tz) : null;
    if ($start && $end) {
        return $start->format('j M') . ' – ' . $end->format('j M');
    }
    if ($start) {
        return 'From ' . $start->format('j M');
    }
    return $end ? 'Until ' . $end->format('j M') : '';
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

    // Active storewide promo (date-limited). The old GH₵10 online discount is off.
    $promoPercent = promo_percent();
    $autoDiscount = ($subtotal > 0 && $promoPercent > 0)
        ? min($subtotal, round($subtotal * ($promoPercent / 100), 2))
        : 0.0;
    $autoDiscountLabel = $autoDiscount > 0 ? promo_label() : '';

    $couponCode     = $_SESSION['coupon'] ?? null;
    $couponDiscount = 0.0;
    $coupon         = null;
    if ($couponCode && isset($site['coupons'][$couponCode])) {
        $candidate = $site['coupons'][$couponCode];
        if (coupon_is_enabled($candidate)) {
            $coupon = $candidate;
            if (($coupon['type'] ?? 'percent') === 'percent') {
                $eligible       = coupon_eligible_subtotal($coupon, $items);
                $couponDiscount = round($eligible * ((float) $coupon['value'] / 100), 2);
            }
        } else {
            unset($_SESSION['coupon']);
            $couponCode = null;
        }
    }

    $discount = min($subtotal, round($autoDiscount + $couponDiscount, 2));
    $total    = max(0.0, $subtotal - $discount);
    return [
        'count'           => $count,
        'subtotal'        => $subtotal,
        'auto_discount'   => $autoDiscount,
        'auto_discount_label' => $autoDiscountLabel,
        'coupon_discount' => min(max(0.0, $subtotal - $autoDiscount), $couponDiscount),
        'discount'        => $discount,
        'coupon'          => $couponCode,
        'coupon_label'    => $coupon['label'] ?? '',
        'total'           => $total,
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
        'count'           => $totals['count'],
        'subtotal'        => money($totals['subtotal']),
        'auto_discount'   => money($totals['auto_discount']),
        'auto_discount_label' => $totals['auto_discount_label'] ?? '',
        'coupon_discount' => money($totals['coupon_discount']),
        'discount'        => money($totals['discount']),
        'total'           => money($totals['total']),
        'coupon'       => $totals['coupon'],
        'coupon_label' => $totals['coupon_label'],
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
    $items = cart_items();
    if (empty($items)) {
        return [false, 'Add a supplement to your bag before applying a code.'];
    }
    if (!isset($site['coupons'][$code])) {
        return [false, 'That code isn\'t valid. Check the spelling and try again.'];
    }
    $coupon = $site['coupons'][$code];
    if (!coupon_is_enabled($coupon)) {
        return [false, 'That promo code is currently inactive.'];
    }
    $eligible = coupon_eligible_subtotal($coupon, $items);
    if ($eligible <= 0.0) {
        return [false, 'This promo code only applies to selected products not currently in your bag.'];
    }
    $_SESSION['coupon'] = $code;
    return [true, 'Code applied — ' . ($coupon['label'] ?? ($coupon['value'] . '% off')) . '.'];
}

function remove_coupon(): void
{
    unset($_SESSION['coupon']);
}

/* ------------------------------------------------------------------ */
/*  Delivery                                                           */
/* ------------------------------------------------------------------ */
function dispatch_fee(): float
{
    global $site;
    return max(0.0, (float) ($site['shipping']['dispatch_fee'] ?? 15));
}

/**
 * Regions treated as "within Accra": local delivery fees and delivery-area
 * choices apply. Outside Greater Accra the station dispatch fee applies.
 *
 * @return list<string>
 */
function accra_regions(): array
{
    return ['Greater Accra'];
}

function region_is_accra(string $region): bool
{
    $normalized = strtolower(trim(preg_replace('/\s+/', ' ', $region) ?? $region));
    if ($normalized === '') {
        return false;
    }
    foreach (accra_regions() as $accra) {
        if ($normalized === strtolower($accra)) {
            return true;
        }
    }
    return false;
}

/**
 * Local delivery areas inside Greater Accra. Kasoa, Tema and Afienya cost
 * more than the rest of Greater Accra.
 *
 * @return array<string, array{label: string, fee: float}>
 */
function accra_delivery_areas(): array
{
    return [
        'accra'   => ['label' => 'Other Greater Accra areas', 'fee' => 40.0],
        'kasoa'   => ['label' => 'Kasoa', 'fee' => 50.0],
        'tema'    => ['label' => 'Tema', 'fee' => 50.0],
        'afienya' => ['label' => 'Afienya', 'fee' => 50.0],
    ];
}

function accra_delivery_area_key(string $area): string
{
    $key = strtolower(trim($area));
    return array_key_exists($key, accra_delivery_areas()) ? $key : 'accra';
}

function accra_delivery_area_label(string $area): string
{
    $areas = accra_delivery_areas();
    $key   = accra_delivery_area_key($area);
    return (string) ($areas[$key]['label'] ?? 'Other Greater Accra areas');
}

function accra_delivery_fee(string $area = 'accra'): float
{
    $areas = accra_delivery_areas();
    $key   = accra_delivery_area_key($area);
    return max(0.0, (float) ($areas[$key]['fee'] ?? 40.0));
}

function delivery_options(): array
{
    global $site;
    $s    = $site['shipping'];
    $days = trim((string) ($s['dispatch_days'] ?? ''));
    if ($days === '') {
        $days = 'Monday, Wednesday & Friday';
    }
    return [
        'dispatch' => [
            'label'         => 'Delivery',
            'summary_label' => 'Delivery fee',
            'fee'           => dispatch_fee(),
            'eta'           => 'Cleared ' . $days,
            'note'          => 'Delivery across Ghana.',
            'note_accra'    => 'Local delivery to your location in Greater Accra. Choose to pay the delivery fee at checkout or on arrival.',
            'note_outside'  => 'The station dispatch fee only sends your parcel to your chosen transport station. The delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.',
            'accra_areas'   => accra_delivery_areas(),
        ],
    ];
}

/**
 * Full quoted delivery fee for the destination.
 *
 * Greater Accra: GH₵ 40, or GH₵ 50 for Kasoa, Tema and Afienya.
 * Outside Greater Accra: the station dispatch fee (GH₵ 15).
 */
function delivery_fee_for(string $method, string $region = '', string $area = ''): float
{
    if ($method === 'pickup') {
        return 0.0;
    }
    if ($method !== 'dispatch') {
        return 0.0;
    }
    if (region_is_accra($region)) {
        return accra_delivery_fee($area);
    }
    return dispatch_fee();
}

/**
 * Portion of the Greater Accra local delivery fee the customer chose to pay
 * when the order arrives instead of at checkout.
 */
function delivery_pay_on_delivery_fee(string $method, string $region, string $area = '', string $payment = 'checkout'): float
{
    if ($method !== 'dispatch' || $payment !== 'on_arrival' || !region_is_accra($region)) {
        return 0.0;
    }
    return delivery_fee_for($method, $region, $area);
}

/**
 * Delivery fee added to the order total and paid at checkout.
 */
function delivery_fee_at_checkout(string $method, string $region = '', string $area = '', string $payment = 'checkout'): float
{
    return max(0.0, delivery_fee_for($method, $region, $area) - delivery_pay_on_delivery_fee($method, $region, $area, $payment));
}

/**
 * Delivery fee stored on an order as payable on arrival.
 */
function order_pay_on_delivery_fee(array $order): float
{
    return max(0.0, (float) ($order['pay_on_delivery_fee'] ?? 0));
}

function order_delivery_region(array $order): string
{
    $region = $order['delivery']['destination_region'] ?? ($order['delivery']['address']['region'] ?? '');
    return is_string($region) ? trim($region) : '';
}

function order_delivery_is_accra(array $order): bool
{
    return region_is_accra(order_delivery_region($order));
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

/* ------------------------------------------------------------------ */
/*  Login throttling (file-backed so clearing cookies cannot bypass)   */
/* ------------------------------------------------------------------ */
const LOGIN_THROTTLE_MAX_FAILS = 5;
const LOGIN_THROTTLE_WINDOW    = 900; // 15 minutes

function login_throttle_client_ip(): string
{
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
}

/**
 * Keys checked together for a login attempt: per-IP and per-identifier.
 *
 * @return list<string>
 */
function login_throttle_keys(string $scope, string $identifier = ''): array
{
    $keys = [$scope . '-ip:' . hash('sha256', login_throttle_client_ip())];
    $id = strtolower(trim($identifier));
    if ($id !== '') {
        $keys[] = $scope . '-id:' . hash('sha256', $id);
    }
    return $keys;
}

/**
 * Open and lock the throttle store, returning [handle, data, now].
 *
 * @return array{0: resource|null, 1: array<string, array{fails:int,last:int}>, 2: int}
 */
function login_throttle_open(): array
{
    $now  = time();
    $path = RIAGH_ROOT . '/storage/login-throttle.json';
    $dir  = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return [null, [], $now];
    }
    $fh = @fopen($path, 'c+');
    if (!$fh) {
        return [null, [], $now];
    }
    if (!@flock($fh, LOCK_EX)) {
        @fclose($fh);
        return [null, [], $now];
    }
    $raw  = stream_get_contents($fh);
    $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
    if (!is_array($data)) {
        $data = [];
    }
    foreach ($data as $key => $entry) {
        if (!is_array($entry) || (int) ($entry['last'] ?? 0) < $now - (LOGIN_THROTTLE_WINDOW * 4)) {
            unset($data[$key]);
        }
    }
    return [$fh, $data, $now];
}

function login_throttle_close($fh, array $data): void
{
    if (!is_resource($fh)) {
        return;
    }
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, (string) json_encode($data, JSON_UNESCAPED_SLASHES));
    fflush($fh);
    @flock($fh, LOCK_UN);
    @fclose($fh);
}

/**
 * Seconds remaining before another attempt is allowed (0 when not blocked).
 *
 * @param list<string> $keys
 */
function login_throttle_blocked(array $keys): int
{
    [$fh, $data, $now] = login_throttle_open();
    if ($fh === null) {
        return 0;
    }
    @flock($fh, LOCK_UN);
    @fclose($fh);
    $retry = 0;
    foreach ($keys as $key) {
        $entry = $data[$key] ?? null;
        if (!is_array($entry)) {
            continue;
        }
        $fails = (int) ($entry['fails'] ?? 0);
        $last  = (int) ($entry['last'] ?? 0);
        if ($fails >= LOGIN_THROTTLE_MAX_FAILS && ($now - $last) < LOGIN_THROTTLE_WINDOW) {
            $retry = max($retry, LOGIN_THROTTLE_WINDOW - ($now - $last));
        }
    }
    return max(0, $retry);
}

/**
 * @param list<string> $keys
 */
function login_throttle_fail(array $keys): void
{
    [$fh, $data, $now] = login_throttle_open();
    if ($fh === null) {
        return;
    }
    foreach ($keys as $key) {
        $entry = is_array($data[$key] ?? null) ? $data[$key] : ['fails' => 0, 'last' => 0];
        if ((int) ($entry['last'] ?? 0) <= $now - LOGIN_THROTTLE_WINDOW) {
            $entry['fails'] = 0;
        }
        $entry['fails'] = (int) ($entry['fails'] ?? 0) + 1;
        $entry['last']  = $now;
        $data[$key]     = $entry;
    }
    login_throttle_close($fh, $data);
}

/**
 * @param list<string> $keys
 */
function login_throttle_clear(array $keys): void
{
    [$fh, $data, $now] = login_throttle_open();
    if ($fh === null) {
        return;
    }
    unset($now);
    foreach ($keys as $key) {
        unset($data[$key]);
    }
    login_throttle_close($fh, $data);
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
    $entry['at'] = $entry['at'] ?? date('c');
    if (function_exists('db')) {
        if ($file === 'orders.json') {
            return db_order_insert($entry);
        }
        if ($file === 'messages.json') {
            return db_inbox_insert('messages', $entry);
        }
        if ($file === 'wholesale.json') {
            return db_inbox_insert('wholesale', $entry);
        }
        if ($file === 'customers.json') {
            return db_customer_insert($entry);
        }
    }
    $dir = RIAGH_ROOT . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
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

/* ------------------------------------------------------------------ */
/*  Product reviews                                                    */
/* ------------------------------------------------------------------ */
function review_initials(string $name): string
{
    $words = preg_split('/\s+/', trim($name)) ?: [];
    $clean = static function (string $word): string {
        return preg_replace('/[^\p{L}\p{N}]/u', '', $word) ?? '';
    };
    $first  = $clean((string) ($words[0] ?? ''));
    $second = $clean((string) ($words[1] ?? ''));
    $initials = mb_substr($first, 0, 1) . mb_substr($second, 0, 1);
    return $initials !== '' ? mb_strtoupper($initials) : 'R';
}

/**
 * Resolve a review media path that is safe to render. Supports both runtime
 * uploads (assets/img/reviews/) and tracked curated gallery media
 * (assets/media/reviews/).
 *
 * @param list<string> $extensions
 */
function review_public_media_path(string $path, array $extensions): string
{
    $path = ltrim(str_replace('\\', '/', trim($path)), '/');
    if ($path === '' || str_contains($path, '..')) {
        return '';
    }
    $allowedDirs = ['assets/img/reviews/', 'assets/media/reviews/'];
    $allowed = false;
    foreach ($allowedDirs as $dir) {
        if (str_starts_with($path, $dir)) {
            $allowed = true;
            break;
        }
    }
    if (!$allowed) {
        return '';
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (!in_array($ext, $extensions, true)) {
        return '';
    }
    return is_file(RIAGH_ROOT . '/' . $path) ? $path : '';
}

function review_image_path(array $review): string
{
    return review_public_media_path((string) ($review['image'] ?? ''), ['jpg', 'jpeg', 'png', 'webp', 'gif']);
}

function review_video_path(array $review): string
{
    return review_public_media_path((string) ($review['video'] ?? ''), ['mp4', 'webm', 'mov']);
}

function review_video_poster_path(array $review): string
{
    return review_public_media_path((string) ($review['poster'] ?? ''), ['jpg', 'jpeg', 'png', 'webp']);
}

function all_product_reviews(): array
{
    global $products;
    $out = [];
    foreach ($products as $product) {
        foreach ((array) ($product['reviews'] ?? []) as $index => $review) {
            if (!is_array($review)) {
                continue;
            }
            $out[] = [
                'review'  => $review,
                'product' => $product,
                'index'   => (int) $index,
            ];
        }
    }
    usort($out, static function (array $a, array $b): int {
        $ad = !empty($a['review']['date']) ? (strtotime((string) $a['review']['date']) ?: 0) : 0;
        $bd = !empty($b['review']['date']) ? (strtotime((string) $b['review']['date']) ?: 0) : 0;
        return $bd <=> $ad;
    });
    return $out;
}

/**
 * General Reviews page feed: all product-linked reviews plus general
 * (non-product) store reviews.
 */
function all_reviews(): array
{
    $out = all_product_reviews();
    $store = db_get_setting('store_reviews');
    foreach ($store as $index => $review) {
        if (!is_array($review)) {
            continue;
        }
        $out[] = [
            'review'  => $review,
            'product' => null,
            'index'   => (int) $index + 100000,
        ];
    }
    usort($out, static function (array $a, array $b): int {
        $ad = !empty($a['review']['date']) ? (strtotime((string) $a['review']['date']) ?: 0) : 0;
        $bd = !empty($b['review']['date']) ? (strtotime((string) $b['review']['date']) ?: 0) : 0;
        if ($ad !== $bd) {
            return $bd <=> $ad;
        }
        return $a['index'] <=> $b['index'];
    });
    return $out;
}

/**
 * Validate and store an optional review photo.
 *
 * @param array<string, mixed> $file Entry from $_FILES.
 * @return array{path: string|null, error: string|null}
 */
function review_upload_image(array $file): array
{
    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return ['path' => null, 'error' => null];
    }
    if ($err !== UPLOAD_ERR_OK) {
        $message = in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'Your photo is too large. Please choose an image under 5 MB.'
            : 'Could not upload your photo. Please try again.';
        return ['path' => null, 'error' => $message];
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['path' => null, 'error' => 'Could not upload your photo. Please try again.'];
    }
    $size     = (int) ($file['size'] ?? 0);
    $maxBytes = 5 * 1024 * 1024;
    if ($size <= 0 || $size > $maxBytes) {
        return ['path' => null, 'error' => 'Your photo must be under 5 MB.'];
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    $finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
    $mime  = $finfo ? (string) $finfo->file($tmp) : (string) (mime_content_type($tmp) ?: '');
    if (!isset($allowed[$mime]) || @getimagesize($tmp) === false) {
        return ['path' => null, 'error' => 'Please upload a JPG, PNG, WEBP or GIF image.'];
    }

    $uploadDir = RIAGH_ROOT . '/assets/img/reviews';
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        return ['path' => null, 'error' => 'Could not save your photo right now. Please try again later.'];
    }

    $filename = 'review-' . date('Ymd-His') . '-' . bin2hex(random_bytes(5)) . '.' . $allowed[$mime];
    $dest     = $uploadDir . '/' . $filename;
    if (!move_uploaded_file($tmp, $dest)) {
        return ['path' => null, 'error' => 'Could not save your photo. Please try again.'];
    }
    optimize_product_image_file($dest, $mime);

    return ['path' => 'assets/img/reviews/' . $filename, 'error' => null];
}

/**
 * Add a guest review to one product and update its rating summary.
 *
 * @param array<string, mixed> $imageFile Optional entry from $_FILES.
 * @return array{ok: bool, error: string, review: array<string, mixed>}
 */
function add_product_review(string $slug, string $name, int $rating, string $body, array $imageFile = []): array
{
    $slug   = trim($slug);
    $name   = trim($name);
    $body   = trim($body);
    $rating = max(1, min(5, $rating));
    $fail   = static fn(string $message): array => ['ok' => false, 'error' => $message, 'review' => []];

    if ($slug === '') {
        return $fail('Please choose a product to review.');
    }
    if ($name === '' || mb_strlen($name) > 60) {
        return $fail('Please enter your name (up to 60 characters).');
    }
    if (mb_strlen($body) < 5) {
        return $fail('Please write a short review (at least 5 characters).');
    }

    $products = db_all_products();
    $found    = false;
    foreach ($products as $p) {
        if (($p['slug'] ?? '') === $slug) {
            $found = true;
            break;
        }
    }
    if (!$found) {
        return $fail('That product could not be found.');
    }

    $upload = review_upload_image($imageFile);
    if ($upload['error'] !== null) {
        return $fail($upload['error']);
    }

    $newReview = [
        'name'     => $name,
        'location' => '',
        'rating'   => $rating,
        'title'    => '',
        'body'     => mb_substr($body, 0, 1000),
        'date'     => date('Y-m-d'),
    ];
    if (!empty($upload['path'])) {
        $newReview['image'] = $upload['path'];
    }

    foreach ($products as &$p) {
        if (($p['slug'] ?? '') === $slug) {
            $reviews = (array) ($p['reviews'] ?? []);
            array_unshift($reviews, $newReview);
            $p['reviews'] = $reviews;

            $prevCount = max(0, (int) ($p['review_count'] ?? 0));
            $prevAvg   = (float) ($p['rating'] ?? $rating);
            $newCount  = $prevCount + 1;
            $p['review_count'] = $newCount;
            $p['rating'] = $prevCount > 0
                ? round((($prevAvg * $prevCount) + $rating) / $newCount, 1)
                : (float) $rating;
            break;
        }
    }
    unset($p);

    if (!db_save_products($products)) {
        if (!empty($upload['path'])) {
            @unlink(RIAGH_ROOT . '/' . $upload['path']);
        }
        return $fail('Could not save your review right now. Please try again.');
    }

    return ['ok' => true, 'error' => '', 'review' => $newReview];
}

/* ------------------------------------------------------------------ */
/*  Optional customer accounts (name + phone + password)               */
/* ------------------------------------------------------------------ */
function normalize_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
        return '233' . substr($digits, 1);
    }
    return $digits;
}

function customers_read(): array
{
    $path = RIAGH_ROOT . '/storage/customers.json';
    if (!is_file($path)) {
        return [];
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return [];
    }
    $rows = [];
    foreach ($lines as $line) {
        $row = json_decode($line, true);
        if (is_array($row)) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function customer_find_by_phone(string $phone): ?array
{
    $key = normalize_phone($phone);
    return db_customer_find_by_phone($key);
}

function customer_create(string $name, string $phone, string $password): array
{
    $key = normalize_phone($phone);
    if (customer_find_by_phone($phone) !== null) {
        return [false, 'An account with this phone number already exists. Please sign in instead.'];
    }
    $record = [
        'id'            => 'CUS-' . strtoupper(bin2hex(random_bytes(4))),
        'name'          => trim($name),
        'phone'         => trim($phone),
        'phone_key'     => $key,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'created_at'    => date('c'),
    ];
    if (!log_entry('customers.json', $record)) {
        return [false, 'Could not create your account right now. Please try again.'];
    }
    return [true, $record];
}

function customer_logged_in(): bool
{
    return !empty($_SESSION['customer']['id']) && !empty($_SESSION['customer']['phone_key']);
}

function current_customer(): ?array
{
    return customer_logged_in() ? $_SESSION['customer'] : null;
}

function customer_orders(array $customer): array
{
    return db_orders_for_customer(
        (string) ($customer['id'] ?? ''),
        (string) ($customer['phone_key'] ?? '')
    );
}
