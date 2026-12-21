<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

define('RIAGH_ROOT', dirname(__DIR__));

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/icons.php';

$site        = json_read('site.json');
$products    = json_read('products.json');
$collections = json_read('collections.json');
$stockists   = json_read('stockists.json');
$faqs        = json_read('faqs.json');
$popup       = is_file(RIAGH_ROOT . '/data/popup.json') ? json_read('popup.json') : ['enabled' => false];

// Make sure a coupon left in the session still exists.
if (!empty($_SESSION['coupon']) && empty($site['coupons'][$_SESSION['coupon']])) {
    unset($_SESSION['coupon']);
}
