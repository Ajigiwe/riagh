<?php
declare(strict_types=1);

function admin_header(string $title, string $active = 'dashboard'): void
{
    $counts = admin_counts();
    $user   = (string) ($_SESSION['admin_display'] ?: ($_SESSION['admin_user'] ?? 'admin'));
    $roleLabel = admin_is_super() ? 'Super Admin' : 'Admin';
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
  <title><?= e($title) ?> — riahgh admin</title>
  <link rel="icon" type="image/png" href="<?= e(store_url('assets/img/favicon.png')) ?>">
  <link rel="apple-touch-icon" href="<?= e(store_url('assets/img/apple-touch-icon.png')) ?>">
  <link rel="stylesheet" href="<?= e(admin_url('assets/admin.css?v=' . $cssVer)) ?>">
</head>
<body>
<div class="adm-shell">
  <aside class="adm-sidebar" id="admSidebar" aria-label="Admin navigation">
    <a class="adm-brand" href="<?= e(admin_url('index.php')) ?>">
      <img class="adm-brand__logo" src="<?= e(store_url('assets/img/logo-light.png')) ?>" alt="Riah Essentials">
      <span class="adm-brand__sub">Studio Admin</span>
    </a>

    <nav class="adm-nav">
      <?php if (admin_can('dashboard')): ?>
        <div class="adm-nav__label">Overview</div>
        <a class="adm-nav__link<?= $active === 'dashboard' ? ' is-active' : '' ?>" href="<?= e(admin_url('index.php')) ?>">
          <?= icon('sun', 'icon-sm') ?><span>Dashboard</span>
        </a>
      <?php endif; ?>

      <?php if (admin_can('orders') || admin_can('customers') || admin_can('products') || admin_can('promos') || admin_can('messages')): ?>
        <div class="adm-nav__label">Store</div>
        <?php if (admin_can('orders')): ?>
          <a class="adm-nav__link<?= $active === 'orders' ? ' is-active' : '' ?>" href="<?= e(admin_url('orders.php')) ?>">
            <?= icon('bag', 'icon-sm') ?><span>Orders</span>
            <?php if ($counts['orders_pending'] > 0): ?>
              <span class="adm-nav__badge"><?= (int) $counts['orders_pending'] ?></span>
            <?php endif; ?>
          </a>
        <?php endif; ?>
        <?php if (admin_can('customers')): ?>
          <a class="adm-nav__link<?= $active === 'customers' ? ' is-active' : '' ?>" href="<?= e(admin_url('customers.php')) ?>">
            <?= icon('user', 'icon-sm') ?><span>Registered Users</span>
          </a>
        <?php endif; ?>
        <?php if (admin_can('products')): ?>
          <a class="adm-nav__link<?= $active === 'products' ? ' is-active' : '' ?>" href="<?= e(admin_url('products.php')) ?>">
            <?= icon('gift', 'icon-sm') ?><span>Products</span>
          </a>
          <a class="adm-nav__link<?= $active === 'pipeline' ? ' is-active' : '' ?>" href="<?= e(admin_url('pipeline.php')) ?>">
            <?= icon('upload', 'icon-sm') ?><span>Product Pipeline</span>
            <?php if (($counts['pipeline_pending'] ?? 0) > 0): ?>
              <span class="adm-nav__badge"><?= (int) $counts['pipeline_pending'] ?></span>
            <?php endif; ?>
          </a>
        <?php endif; ?>
        <?php if (admin_can('promos')): ?>
          <a class="adm-nav__link<?= $active === 'promos' ? ' is-active' : '' ?>" href="<?= e(admin_url('promos.php')) ?>">
            <?= icon('sparkle', 'icon-sm') ?><span>Promo Codes</span>
          </a>
        <?php endif; ?>
        <?php if (admin_can('messages')): ?>
          <a class="adm-nav__link<?= $active === 'messages' ? ' is-active' : '' ?>" href="<?= e(admin_url('messages.php')) ?>">
            <?= icon('mail', 'icon-sm') ?><span>Inbox</span>
            <?php if ($counts['inbox_unread'] > 0): ?>
              <span class="adm-nav__badge"><?= (int) $counts['inbox_unread'] ?></span>
            <?php endif; ?>
          </a>
        <?php endif; ?>
      <?php endif; ?>

      <?php if (admin_can('hero') || admin_can('popup') || admin_can('sms') || admin_can('payments') || admin_can('settings') || admin_can('deploy') || admin_can('data') || admin_is_super()): ?>
        <div class="adm-nav__label">Configuration</div>
        <?php if (admin_can('hero')): ?>
          <a class="adm-nav__link<?= $active === 'hero' ? ' is-active' : '' ?>" href="<?= e(admin_url('hero.php')) ?>">
            <?= icon('sun', 'icon-sm') ?><span>Hero Slider</span>
          </a>
        <?php endif; ?>
        <?php if (admin_can('popup')): ?>
          <a class="adm-nav__link<?= $active === 'popup' ? ' is-active' : '' ?>" href="<?= e(admin_url('popup.php')) ?>">
            <?= icon('sparkle', 'icon-sm') ?><span>Popup Message</span>
          </a>
        <?php endif; ?>
        <?php if (admin_can('sms')): ?>
          <a class="adm-nav__link<?= $active === 'sms' ? ' is-active' : '' ?>" href="<?= e(admin_url('sms.php')) ?>">
            <?= icon('phone', 'icon-sm') ?><span>SMS (Moolre)</span>
          </a>
        <?php endif; ?>
        <?php if (admin_can('payments')): ?>
          <a class="adm-nav__link<?= $active === 'payments' ? ' is-active' : '' ?>" href="<?= e(admin_url('payments.php')) ?>">
            <?= icon('bag', 'icon-sm') ?><span>Payments (Paystack)</span>
          </a>
        <?php endif; ?>
        <?php if (admin_can('settings')): ?>
          <a class="adm-nav__link<?= $active === 'settings' ? ' is-active' : '' ?>" href="<?= e(admin_url('settings.php')) ?>">
            <?= icon('filter', 'icon-sm') ?><span>Settings</span>
          </a>
        <?php endif; ?>
        <?php if (admin_can('deploy')): ?>
          <a class="adm-nav__link<?= $active === 'deploy' ? ' is-active' : '' ?>" href="<?= e(admin_url('deploy.php')) ?>">
            <?= icon('cloud', 'icon-sm') ?><span>Deploy</span>
          </a>
        <?php endif; ?>
        <?php if (admin_can('data')): ?>
          <a class="adm-nav__link<?= $active === 'data' ? ' is-active' : '' ?>" href="<?= e(admin_url('data.php')) ?>">
            <?= icon('database', 'icon-sm') ?><span>Data &amp; Backups</span>
          </a>
        <?php endif; ?>
        <?php if (admin_is_super()): ?>
          <a class="adm-nav__link<?= $active === 'admins' ? ' is-active' : '' ?>" href="<?= e(admin_url('admins.php')) ?>">
            <?= icon('user', 'icon-sm') ?><span>Admins</span>
          </a>
        <?php endif; ?>
      <?php endif; ?>
    </nav>

    <div class="adm-sidebar__foot">
      <div class="adm-user">
        <?= e($roleLabel) ?>
        <strong><?= e($user) ?></strong>
      </div>
      <a class="adm-nav__link" href="<?= e(store_url('index.php')) ?>" target="_blank" rel="noopener">
        <?= icon('arrow-up-right', 'icon-sm') ?><span>View Storefront</span>
      </a>
      <form method="post" action="<?= e(admin_url('logout.php')) ?>" style="margin:0">
        <?= csrf_field() ?>
        <button class="adm-nav__link" type="submit" style="width:100%;background:none;border:0;cursor:pointer;font:inherit">
          <?= icon('arrow-left', 'icon-sm') ?><span>Sign Out</span>
        </button>
      </form>
    </div>
  </aside>

  <div class="scrim" id="admScrim"></div>

  <div class="adm-main">
    <div class="adm-topbar">
      <button type="button" id="admMenuBtn" aria-label="Open menu" style="display:flex;align-items:center;gap:8px;font-weight:600;color:var(--olive-ink)">
        <?= icon('menu') ?><span>Menu</span>
      </button>
      <a href="<?= e(admin_url('index.php')) ?>" aria-label="Riah Essentials admin">
        <img src="<?= e(store_url('assets/img/logo.png')) ?>" alt="Riah Essentials" style="height:34px;width:auto">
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
