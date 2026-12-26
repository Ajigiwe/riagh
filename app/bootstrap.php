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

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/paystack.php';
require_once __DIR__ . '/deploy.php';
require_once __DIR__ . '/backup.php';
require_once __DIR__ . '/analytics.php';
require_once __DIR__ . '/icons.php';

db_migrate_delivery_flow();
db_migrate_collections_v2();
db_migrate_detox_writeup_v3();
db_migrate_yoni_pearls_v4();
db_migrate_boric_acid_gel_v5();
db_migrate_boric_acid_gel_single_v6();
db_migrate_tightening_gel_v7();
db_migrate_body_curve_granule_v8();
db_migrate_dhop_gel_v9();

$site        = db_get_setting('site');
$products    = db_all_products();
$collections = db_get_setting('collections');
$stockists   = db_get_setting('stockists');
$faqs        = db_get_setting('faqs');
$popup       = db_get_setting('popup', ['enabled' => false]);
$hero        = db_get_setting('hero', ['autoplay' => true, 'interval_seconds' => 6, 'slides' => []]);

// Make sure a coupon left in the session still exists.
if (!empty($_SESSION['coupon']) && empty($site['coupons'][$_SESSION['coupon']])) {
    unset($_SESSION['coupon']);
}
