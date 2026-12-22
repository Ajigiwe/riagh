<?php
declare(strict_types=1);

function admin_header(string $title, string $active = 'dashboard'): void
{
    $counts = admin_counts();
    $user   = (string) ($_SESSION['admin_user'] ?? 'admin');
    $flashes = admin_get_flashes();
    $cssFile = RIAGH_ROOT . '/admin/assets/admin.css';
    $cssVer  = is_file($cssFile) ? (string) filemtime($cssFile) : '1';
    ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($title) ?> — riagh admin</title>
  <link rel="icon" type="image/png" href="<?= e(store_url('assets/img/favicon.png')) ?>">
  <link rel="apple-touch-icon" href="<?= e(store_url('assets/img/apple-touch-icon.png')) ?>">
  <link rel="stylesheet" href="<?= e(admin_url('assets/admin.css?v=' . $cssVer)) ?>">
</head>
<body>
<div class="adm-shell">
  <aside class="adm-sidebar" id="admSidebar" aria-label="Admin navigation">
    <a class="adm-brand" href="<?= e(admin_url('index.php')) ?>">
      <img class="adm-brand__logo" src="<?= e(store_url('assets/img/logo.png')) ?>" alt="Ria Essentialsgh">
      <span class="adm-brand__sub">Studio Admin</span>
    </a>

    <nav class="adm-nav">
      <div class="adm-nav__label">Overview</div>
      <a class="adm-nav__link<?= $active === 'dashboard' ? ' is-active' : '' ?>" href="<?= e(admin_url('index.php')) ?>">
        <?= icon('sun', 'icon-sm') ?><span>Dashboard</span>
      </a>

      <div class="adm-nav__label">Store</div>
      <a class="adm-nav__link<?= $active === 'orders' ? ' is-active' : '' ?>" href="<?= e(admin_url('orders.php')) ?>">
        <?= icon('bag', 'icon-sm') ?><span>Orders</span>
        <?php if ($counts['orders_pending'] > 0): ?>
          <span class="adm-nav__badge"><?= (int) $counts['orders_pending'] ?></span>
        <?php endif; ?>
      </a>
      <a class="adm-nav__link<?= $active === 'products' ? ' is-active' : '' ?>" href="<?= e(admin_url('products.php')) ?>">
        <?= icon('gift', 'icon-sm') ?><span>Products</span>
      </a>
      <a class="adm-nav__link<?= $active === 'messages' ? ' is-active' : '' ?>" href="<?= e(admin_url('messages.php')) ?>">
        <?= icon('mail', 'icon-sm') ?><span>Inbox</span>
        <?php if ($counts['inbox_unread'] > 0): ?>
          <span class="adm-nav__badge"><?= (int) $counts['inbox_unread'] ?></span>
        <?php endif; ?>
      </a>

      <div class="adm-nav__label">Configuration</div>
      <a class="adm-nav__link<?= $active === 'hero' ? ' is-active' : '' ?>" href="<?= e(admin_url('hero.php')) ?>">
        <?= icon('sun', 'icon-sm') ?><span>Hero Slider</span>
      </a>
      <a class="adm-nav__link<?= $active === 'popup' ? ' is-active' : '' ?>" href="<?= e(admin_url('popup.php')) ?>">
        <?= icon('sparkle', 'icon-sm') ?><span>Popup Message</span>
      </a>
      <a class="adm-nav__link<?= $active === 'settings' ? ' is-active' : '' ?>" href="<?= e(admin_url('settings.php')) ?>">
        <?= icon('filter', 'icon-sm') ?><span>Settings</span>
      </a>
    </nav>

    <div class="adm-sidebar__foot">
      <div class="adm-user">
        Signed in as
        <strong><?= e($user) ?></strong>
      </div>
      <a class="adm-nav__link" href="<?= e(store_url('index.php')) ?>" target="_blank" rel="noopener">
        <?= icon('arrow-up-right', 'icon-sm') ?><span>View Storefront</span>
      </a>
      <a class="adm-nav__link" href="<?= e(admin_url('logout.php')) ?>">
        <?= icon('arrow-left', 'icon-sm') ?><span>Sign Out</span>
      </a>
    </div>
  </aside>

  <div class="scrim" id="admScrim"></div>

  <div class="adm-main">
    <div class="adm-topbar">
      <button type="button" id="admMenuBtn" aria-label="Open menu" style="display:flex;align-items:center;gap:8px;font-weight:600;color:var(--olive-ink)">
        <?= icon('menu') ?><span>Menu</span>
      </button>
      <a href="<?= e(admin_url('index.php')) ?>" aria-label="Ria Essentialsgh admin">
        <img src="<?= e(store_url('assets/img/logo.png')) ?>" alt="Ria Essentialsgh" style="height:34px;width:auto">
      </a>
      <a href="<?= e(store_url('index.php')) ?>" target="_blank" rel="noopener" aria-label="View storefront"><?= icon('arrow-up-right') ?></a>
    </div>

    <main class="adm-content">
      <?php foreach ($flashes as $f): ?>
        <div class="adm-flash adm-flash--<?= e($f['type'] ?? 'info') ?>" role="status">
          <?= icon(($f['type'] ?? '') === 'success' ? 'check' : 'info', 'icon-sm') ?>
          <span><?= e($f['message'] ?? '') ?></span>
        </div>
      <?php endforeach; ?>
    <?php
}

function admin_footer(): void
{
    ?>
    </main>
  </div>
</div>
<script>
(() => {
  const sidebar = document.getElementById('admSidebar');
  const scrim   = document.getElementById('admScrim');
  const btn     = document.getElementById('admMenuBtn');
  const close   = () => { sidebar?.classList.remove('is-open'); scrim?.classList.remove('is-open'); };
  btn?.addEventListener('click', () => { sidebar?.classList.toggle('is-open'); scrim?.classList.toggle('is-open'); });
  scrim?.addEventListener('click', close);
})();
</script>
</body>
</html>
    <?php
}
