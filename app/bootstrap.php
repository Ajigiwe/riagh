<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure'   => $isHttps,
        'samesite' => 'Lax',
        'path'     => '/',
    ]);
    session_start();
}

define('RIAGH_ROOT', dirname(__DIR__));

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/telegram.php';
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
db_migrate_accra_dispatch_v10();
db_migrate_rose_bloom_v11();
db_migrate_rose_variants_v12();
db_migrate_boric_suppositories_v13();
db_migrate_boric_suppositories_refresh_v14();
db_migrate_delivery_days_mwf_v15();
db_migrate_delivery_fee_display_v16();
db_migrate_accra_local_delivery_v17();
db_migrate_tagline_v18();
db_migrate_review_gallery_v19();
db_migrate_footer_location_v20();
db_migrate_promo_dec2026_v21();
db_migrate_utf8mb4();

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
