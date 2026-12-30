<?php
/**
 * Shared header. Expects (optional): $pageTitle, $pageDescription, $pageKey, $bodyClass.
 */
$siteName    = $site['name'];
$siteTagline = trim((string) ($site['tagline'] ?? ''));
if ($siteTagline === '') {
    $siteTagline = 'Where wellness meets confidence';
}
$title     = isset($pageTitle) && $pageTitle !== '' ? $pageTitle : $siteName . ' — ' . $siteTagline;
$desc      = $pageDescription ?? $site['short_description'];
$pageKey   = $pageKey ?? '';
$shareTitle = $pageKey === 'home' ? $siteTagline : $title;
$bodyClass = $bodyClass ?? '';
$totals    = cart_totals();
$stats     = catalogue_stats();
$navCollections = $collections;
$megaFeatured   = product_by_slug('moringa-glow-daily-greens') ?? $products[0];
$host      = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$pathOnly  = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
$canonical = $scheme . '://' . $host . (($pageKey === 'product') ? ($_SERVER['REQUEST_URI'] ?? $pathOnly) : $pathOnly);
$noIndexPages = ['cart', 'checkout', 'account', 'order-complete', 'receipt', '404'];
$robotsMeta   = in_array($pageKey, $noIndexPages, true) ? 'noindex, nofollow' : 'index, follow, max-image-preview:large';
if (!in_array($pageKey, ['404', 'receipt'], true)) {
    $trackPath = $pathOnly ?: '/';
    if ($pageKey === 'product' && !empty($_GET['slug'])) {
        $trackPath = '/product.php?slug=' . (string) $_GET['slug'];
    } elseif ($pageKey === 'shop' && !empty($_GET['collection'])) {
        $trackPath = '/shop.php?collection=' . (string) $_GET['collection'];
    }
    analytics_track_visit($trackPath, $title);
}
?>
<!doctype html>
<html lang="en">
<head>
  <script>document.documentElement.classList.add('js');</script>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?></title>
  <meta name="description" content="<?= e($desc) ?>">
  <meta name="robots" content="<?= e($robotsMeta) ?>">
  <meta name="theme-color" content="#F6F1E6">
  <link rel="canonical" href="<?= e($canonical) ?>">
  <link rel="sitemap" type="application/xml" title="Sitemap" href="<?= e(base_url('sitemap.xml')) ?>">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="riahgh">
  <meta property="og:url" content="<?= e($canonical) ?>">
  <meta property="og:title" content="<?= e($shareTitle) ?>">
  <meta property="og:description" content="<?= e($desc) ?>">
  <meta property="og:image" content="<?= e($scheme . '://' . $host . base_url('assets/img/photos/founder-detox.jpg')) ?>">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= e($shareTitle) ?>">
  <meta name="twitter:description" content="<?= e($desc) ?>">
  <meta name="twitter:image" content="<?= e($scheme . '://' . $host . base_url('assets/img/photos/founder-detox.jpg')) ?>">
  <link rel="icon" type="image/png" href="<?= e(asset('assets/img/favicon.png')) ?>">
  <link rel="apple-touch-icon" href="<?= e(asset('assets/img/apple-touch-icon.png')) ?>">
  <link rel="preload" href="<?= e(base_url('assets/fonts/cormorant-600-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="<?= e(base_url('assets/fonts/karla-400-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
  <script defer src="<?= e(asset('assets/js/app.js')) ?>"></script>
</head>
<body class="<?= e($bodyClass) ?>" data-base="<?= e(base_url('')) ?>" data-dispatch-fee="<?= e((string) dispatch_fee()) ?>">
<div class="page-loader" id="pageLoader" aria-hidden="true">
  <div class="page-loader__inner">
    <span class="page-loader__ring"></span>
    <img class="page-loader__logo" src="<?= e(asset('assets/img/logo.png')) ?>" alt="" width="140" height="80">
  </div>
</div>
<a class="skip-link" href="#main">Skip to content</a>
<div class="scroll-progress" aria-hidden="true"><span id="scrollProgress"></span></div>

<?php
$promoBannerActive = promo_is_announced();
$promoBannerRange  = promo_date_range_label();
$promoBannerItems  = [];
if ($promoBannerActive) {
    $promoBannerItems[] = [
        'icon'  => 'sparkle',
        'text'  => promo_percent_label() . ' off all products' . ($promoBannerRange !== '' ? ' — ' . $promoBannerRange : '') . ' — automatic at checkout',
        'href'  => base_url('shop.php'),
    ];
    $promoBannerItems[] = [
        'icon'  => 'leaf',
        'text'  => 'Detox 7 Days now GH₵ 35 — shop the new price',
        'href'  => base_url('product.php?slug=detox-7-days'),
    ];
} else {
    $promoBannerItems[] = [
        'icon'  => 'leaf',
        'text'  => 'Detox 7 Days now GH₵ 35 — shop the new price',
        'href'  => base_url('product.php?slug=detox-7-days'),
    ];
    $promoBannerItems[] = [
        'icon'  => 'sparkle',
        'text'  => 'Shop online at riahgh.com',
        'href'  => base_url('shop.php'),
    ];
}
?>
<!-- Top moving promo banner -->
<div class="announcement" role="region" aria-label="Store promotions">
  <div class="announcement__viewport">
    <div class="announcement__track">
      <?php for ($rep = 0; $rep < 4; $rep++): ?>
        <?php foreach ($promoBannerItems as $bannerItem): ?>
          <a class="announcement__item" href="<?= e((string) $bannerItem['href']) ?>"><?= icon((string) $bannerItem['icon'], 'icon-xs') ?> <?= e((string) $bannerItem['text']) ?></a>
        <?php endforeach; ?>
      <?php endfor; ?>
    </div>
  </div>
</div>

<!-- Header -->
<header class="site-header" id="siteHeader">
  <div class="container header__inner">
    <button class="icon-btn header__menu-btn" type="button" data-nav-open aria-label="Open menu" aria-controls="navDrawer">
      <?= icon('menu') ?>
    </button>

    <a class="brand" href="<?= e(base_url('index.php')) ?>" aria-label="Riah Essentials — home">
      <img class="brand__logo" src="<?= e(asset('assets/img/logo.png')) ?>" alt="Riah Essentials" width="1150" height="654">
    </a>

    <nav class="desktop-nav" aria-label="Primary navigation">
      <div class="nav-item" data-mega>
        <button class="nav-link nav-link--btn" type="button" aria-expanded="false" aria-controls="megaShop" data-mega-toggle>
          Shop <?= icon('chevron-down', 'icon-xs') ?>
        </button>
        <div class="mega" id="megaShop" aria-hidden="true">
          <div class="mega__inner">
            <div class="mega__col mega__col--links">
              <p class="eyebrow">Shop by goal</p>
              <ul class="mega__list">
                <?php foreach ($navCollections as $col): ?>
                  <li>
                    <a href="<?= e(collection_url($col['slug'])) ?>" class="mega__link">
                      <span class="mega__link-icon"><?= icon($col['slug'] === 'wellness' ? 'sun' : ($col['slug'] === 'weight-management' ? 'leaf' : ($col['slug'] === 'feminine' ? 'heart' : 'sparkle'))) ?></span>
                      <span>
                        <strong><?= e($col['name']) ?></strong>
                        <small><?= e($col['tagline']) ?></small>
                      </span>
                    </a>
                  </li>
                <?php endforeach; ?>
                <li>
                  <a href="<?= e(base_url('shop.php')) ?>" class="mega__link mega__link--all">
                    <span class="mega__link-icon"><?= icon('bag') ?></span>
                    <span>
                      <strong>Shop all supplements</strong>
                      <small>Explore the full riahgh range</small>
                    </span>
                  </a>
                </li>
              </ul>
            </div>
            <div class="mega__col mega__col--feature">
              <a href="<?= e(product_url($megaFeatured)) ?>" class="mega-feature">
                <div class="mega-feature__media">
                  <img src="<?= e(base_url($megaFeatured['images'][0]['src'])) ?>" alt="<?= e($megaFeatured['images'][0]['alt']) ?>" width="900" height="1100" loading="lazy">
                </div>
                <div class="mega-feature__body">
                  <p class="eyebrow">Bestseller</p>
                  <p class="mega-feature__title"><?= e($megaFeatured['name']) ?></p>
                  <p><?= e($megaFeatured['subtitle']) ?></p>
                  <span class="text-link">Discover <?= icon('arrow-right', 'icon-xs') ?></span>
                </div>
              </a>
            </div>
            <div class="mega__col mega__col--note">
              <p class="eyebrow">A little note</p>
              <p class="mega__quote">“Start with one daily supplement. Let it become a habit.”</p>
              <p class="mega__quote-by">Rita Asmah, Founder</p>
              <a class="btn btn--outline btn--sm" href="<?= e(whatsapp_link('Hi riahgh! I have a question about which supplement to start with.')) ?>" target="_blank" rel="noopener">
                <?= icon('whatsapp') ?> Ask Rita’s team
              </a>
              <ul class="mega__help">
                <li><a href="<?= e(base_url('faq.php')) ?>">FAQs</a></li>
                <li><a href="<?= e(base_url('contact.php')) ?>">Contact us</a></li>
                <li><a href="<?= e(base_url('policies.php#shipping')) ?>">Delivery &amp; returns</a></li>
              </ul>
            </div>
          </div>
        </div>
      </div>
      <a class="nav-link<?= $pageKey === 'bundles' ? ' is-active' : '' ?>" href="<?= e(base_url('index.php#bundles')) ?>">Bundles</a>
      <a class="nav-link<?= $pageKey === 'reviews' ? ' is-active' : '' ?>" href="<?= e(base_url('reviews.php')) ?>">Reviews</a>
      <a class="nav-link<?= $pageKey === 'story' ? ' is-active' : '' ?>" href="<?= e(base_url('story.php')) ?>">Our Story</a>
      <a class="nav-link<?= $pageKey === 'wholesale' ? ' is-active' : '' ?>" href="<?= e(base_url('wholesale.php')) ?>">Wholesale</a>
    </nav>

    <div class="header__actions">
      <button class="icon-btn" type="button" data-search-open aria-label="Search supplements">
        <?= icon('search') ?>
      </button>
      <a class="icon-btn" href="<?= e(base_url('account.php')) ?>" aria-label="<?= customer_logged_in() ? 'My account' : 'Sign in or create account' ?>" title="<?= customer_logged_in() ? 'My account (' . e(explode(' ', current_customer()['name'])[0]) . ')' : 'Account (optional)' ?>">
        <?= icon('user') ?>
      </a>
      <a class="cart-btn" href="<?= e(base_url('cart.php')) ?>" aria-label="View your bag">
        <span class="cart-btn__icon"><?= icon('bag') ?><span class="cart-count<?= $totals['count'] > 0 ? ' is-filled' : '' ?>" data-cart-count><?= (int) $totals['count'] ?></span></span>
        <span class="cart-btn__label">Bag</span>
      </a>
    </div>
  </div>
</header>

<!-- Mobile / compact navigation drawer -->
<aside class="nav-drawer" id="navDrawer" aria-hidden="true" aria-label="Menu">
  <div class="nav-drawer__head">
    <a class="brand brand--sm" href="<?= e(base_url('index.php')) ?>" aria-label="Riah Essentials — home">
      <img class="brand__logo brand__logo--sm" src="<?= e(asset('assets/img/logo.png')) ?>" alt="Riah Essentials" width="1150" height="654">
    </a>
    <button class="icon-btn" type="button" data-nav-close aria-label="Close menu"><?= icon('close') ?></button>
  </div>
  <div class="nav-drawer__body">
    <p class="eyebrow">Shop by goal</p>
    <ul class="nav-drawer__list nav-drawer__list--grid">
      <?php foreach ($navCollections as $col): ?>
        <li>
          <a href="<?= e(collection_url($col['slug'])) ?>">
            <span><?= e($col['name']) ?></span>
            <?= icon('arrow-up-right', 'icon-xs') ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="eyebrow">Explore</p>
    <ul class="nav-drawer__list">
      <li><a href="<?= e(base_url('shop.php')) ?>">Shop all supplements</a></li>
      <li><a href="<?= e(base_url('reviews.php')) ?>">Customer reviews</a></li>
      <li><a href="<?= e(base_url('account.php')) ?>"><?= customer_logged_in() ? 'My Account &amp; Orders' : 'Sign in / Create Account' ?></a></li>
      <li><a href="<?= e(base_url('story.php')) ?>">Our Story</a></li>
      <li><a href="<?= e(base_url('wholesale.php')) ?>">Wholesale &amp; Stockists</a></li>
      <li><a href="<?= e(base_url('contact.php')) ?>">Contact</a></li>
      <li><a href="<?= e(base_url('faq.php')) ?>">FAQs</a></li>
    </ul>
  </div>
  <div class="nav-drawer__foot">
    <p class="nav-drawer__note">Delivery across Ghana · details confirmed at checkout by region<br><?= e($site['shipping']['dispatch_days']) ?> clearing</p>
    <a class="btn btn--primary btn--block" href="<?= e(whatsapp_link('Hi riahgh! I’d love help choosing a supplement.')) ?>" target="_blank" rel="noopener">
      <?= icon('whatsapp') ?> Chat with us on WhatsApp
    </a>
  </div>
</aside>

<main id="main" tabindex="-1">
