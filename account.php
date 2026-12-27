<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$tab    = (($_GET['tab'] ?? 'login') === 'register') ? 'register' : 'login';
$errors = [];
$old    = ['name' => '', 'phone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        $errors['form'] = 'Your session expired. Please refresh and try again.';
    } else {
        $postAction = (string) ($_POST['action'] ?? '');

        if ($postAction === 'logout') {
            unset($_SESSION['customer']);
            session_regenerate_id(true);
            flash('info', 'You have signed out. You can still shop anytime as a guest.');
            redirect('account.php');
        }

        if ($postAction === 'apply_coupon' && customer_logged_in()) {
            $code = (string) ($_POST['code'] ?? '');
            [$ok, $msg] = apply_coupon($code);
            flash($ok ? 'success' : 'info', $msg);
            redirect($ok ? 'cart.php' : 'account.php');
        }

        if ($postAction === 'register') {
            $tab = 'register';
            $old['name']  = trim((string) ($_POST['name'] ?? ''));
            $old['phone'] = trim((string) ($_POST['phone'] ?? ''));
            $password     = (string) ($_POST['password'] ?? '');

            if ($old['name'] === '' || mb_strlen($old['name']) < 2) {
                $errors['name'] = 'Please enter your name.';
            }
            $digits = normalize_phone($old['phone']);
            if (strlen($digits) < 9) {
                $errors['phone'] = 'Enter a valid phone or WhatsApp number (e.g. 024 000 0000).';
            }
            if (strlen($password) < 6) {
                $errors['password'] = 'Choose a password of at least 6 characters.';
            }
            if (empty($errors)) {
                [$ok, $result] = customer_create($old['name'], $old['phone'], $password);
                if ($ok && is_array($result)) {
                    session_regenerate_id(true);
                    $_SESSION['customer'] = [
                        'id'        => $result['id'],
                        'name'      => $result['name'],
                        'phone'     => $result['phone'],
                        'phone_key' => $result['phone_key'],
                    ];
                    flash('success', 'Welcome to Riah Essentials, ' . $result['name'] . '! Your promo codes are waiting below.');
                    redirect('account.php');
                }
                $errors['form'] = is_string($result) ? $result : 'Could not create your account.';
            }
        }

        if ($postAction === 'login') {
            $tab = 'login';
            $old['phone'] = trim((string) ($_POST['phone'] ?? ''));
            $password     = (string) ($_POST['password'] ?? '');

            $rawId = strtolower(trim($old['phone']));
            $keys  = array_values(array_unique(array_merge(
                login_throttle_keys('login', normalize_phone($old['phone'])),
                $rawId !== '' ? login_throttle_keys('login', $rawId) : []
            )));
            $wait = login_throttle_blocked($keys);
            if ($wait > 0) {
                $minutes = max(1, (int) ceil($wait / 60));
                $errors['form'] = 'Too many failed sign-in attempts. Please wait ' . $minutes . ' minute' . ($minutes === 1 ? '' : 's') . ' and try again.';
            } else {
                $found = customer_find_by_phone($old['phone']);
                if ($found && password_verify($password, (string) ($found['password_hash'] ?? ''))) {
                    login_throttle_clear($keys);
                    session_regenerate_id(true);
                    $_SESSION['customer'] = [
                        'id'        => $found['id'],
                        'name'      => $found['name'],
                        'phone'     => $found['phone'],
                        'phone_key' => $found['phone_key'],
                    ];
                    flash('success', 'Welcome back, ' . $found['name'] . '!');
                    redirect('account.php');
                }

                $adminCfg = $old['phone'] !== '' ? db_admin_find($old['phone']) : null;
                if ($adminCfg && password_verify($password, (string) ($adminCfg['password_hash'] ?? ''))) {
                    login_throttle_clear($keys);
                    session_regenerate_id(true);
                    $role  = (string) ($adminCfg['role'] ?? 'super_admin');
                    $perms = (array) ($adminCfg['permissions'] ?? ['*']);
                    $_SESSION['admin_auth']    = true;
                    $_SESSION['admin_user']    = $adminCfg['username'];
                    $_SESSION['admin_display'] = $adminCfg['display_name'] ?? '';
                    $_SESSION['admin_role']    = $role;
                    $_SESSION['admin_perms']   = $perms;

                    $target = 'admin/index.php';
                    if ($role !== 'super_admin' && !in_array('*', $perms, true) && !in_array('dashboard', $perms, true)) {
                        $permPages = [
                            'orders'   => 'admin/orders.php',
                            'products' => 'admin/products.php',
                            'promos'   => 'admin/promos.php',
                            'messages' => 'admin/messages.php',
                            'hero'     => 'admin/hero.php',
                            'popup'    => 'admin/popup.php',
                            'sms'      => 'admin/sms.php',
                            'payments' => 'admin/payments.php',
                            'settings' => 'admin/settings.php',
                            'deploy'   => 'admin/deploy.php',
                            'data'     => 'admin/data.php',
                        ];
                        foreach ($permPages as $perm => $page) {
                            if (in_array($perm, $perms, true)) {
                                $target = $page;
                                break;
                            }
                        }
                    }
                    redirect($target);
                }

                login_throttle_fail($keys);
                usleep(250000);
                $errors['form'] = 'Invalid phone number, username, or password.';
            }
        }
    }
}

$customer = current_customer();
$orders   = $customer ? customer_orders($customer) : [];
$coupons  = (array) ($site['coupons'] ?? []);

$pageTitle       = $customer ? 'My account — riahgh' : 'Sign in or create account — riahgh';
$pageDescription = 'Optional customer account to track your Riah Essentials orders and unlock promo codes and discounts.';
$pageKey         = 'account';
$bodyClass       = 'page-account';
render_partial('header');
?>

<section class="page-hero">
  <span class="page-hero__art" aria-hidden="true"></span>
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <span aria-current="page">Account</span>
    </nav>
    <div class="page-hero__inner">
      <?php if ($customer): ?>
        <p class="eyebrow">Your account</p>
        <h1>Welcome back, <em><?= e(explode(' ', $customer['name'])[0]) ?>.</em></h1>
        <p class="page-hero__lead">Track your orders and grab your active promo codes below.</p>
      <?php else: ?>
        <h1>Track orders &amp; <em>member perks.</em></h1>
        <p class="page-hero__lead">Create a free account with just your name, phone number and password to track orders and receive promo codes — or check out anytime as a guest.</p>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="section section--flush-top" style="padding-top:clamp(16px,2.8vw,30px)">
  <div class="container">
    <?php if (!$customer): ?>
      <div class="account-auth">
        <div class="account-tabs" role="tablist">
          <a class="account-tab<?= $tab === 'login' ? ' is-active' : '' ?>" href="<?= e(base_url('account.php?tab=login')) ?>">Sign in</a>
          <a class="account-tab<?= $tab === 'register' ? ' is-active' : '' ?>" href="<?= e(base_url('account.php?tab=register')) ?>">Create account</a>
        </div>

        <?php if (!empty($errors['form'])): ?>
          <div class="flash flash--error" role="alert" style="margin-bottom:16px">
            <?= icon('info') ?>
            <div><?= e($errors['form']) ?></div>
          </div>
        <?php endif; ?>

        <?php if ($tab === 'register'): ?>
          <form method="post" action="<?= e(base_url('account.php?tab=register')) ?>" class="account-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="register">
            <div class="field<?= isset($errors['name']) ? ' has-error' : '' ?>">
              <label for="regName">Full name *</label>
              <input id="regName" type="text" name="name" value="<?= e($old['name']) ?>" placeholder="e.g. Akosua Mensah" autocomplete="name" required>
              <?php if (isset($errors['name'])): ?><span class="field__error"><?= e($errors['name']) ?></span><?php endif; ?>
            </div>
            <div class="field<?= isset($errors['phone']) ? ' has-error' : '' ?>">
              <label for="regPhone">Phone / WhatsApp number *</label>
              <input id="regPhone" type="tel" name="phone" value="<?= e($old['phone']) ?>" placeholder="e.g. 024 000 0000" autocomplete="tel" required>
              <?php if (isset($errors['phone'])): ?><span class="field__error"><?= e($errors['phone']) ?></span><?php endif; ?>
            </div>
            <div class="field<?= isset($errors['password']) ? ' has-error' : '' ?>">
              <label for="regPass">Password *</label>
              <div class="password-field">
                <input id="regPass" type="password" name="password" minlength="6" autocomplete="new-password" placeholder="At least 6 characters" required>
                <button class="password-toggle" type="button" data-password-toggle="#regPass" aria-controls="regPass" aria-pressed="false" aria-label="Show password">Show</button>
              </div>
              <?php if (isset($errors['password'])): ?><span class="field__error"><?= e($errors['password']) ?></span><?php endif; ?>
            </div>
            <button class="btn btn--primary btn--block btn--lg" type="submit">Create free account <?= icon('arrow-right', 'icon-xs') ?></button>
          </form>
        <?php else: ?>
          <form method="post" action="<?= e(base_url('account.php?tab=login')) ?>" class="account-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login">
            <div class="field">
              <label for="loginPhone">Phone / WhatsApp number *</label>
              <input id="loginPhone" type="text" name="phone" value="<?= e($old['phone']) ?>" placeholder="e.g. 024 000 0000" autocomplete="username" required>
            </div>
            <div class="field">
              <label for="loginPass">Password *</label>
              <div class="password-field">
                <input id="loginPass" type="password" name="password" autocomplete="current-password" required>
                <button class="password-toggle" type="button" data-password-toggle="#loginPass" aria-controls="loginPass" aria-pressed="false" aria-label="Show password">Show</button>
              </div>
            </div>
            <button class="btn btn--primary btn--block btn--lg" type="submit">Sign in <?= icon('arrow-right', 'icon-xs') ?></button>
          </form>
        <?php endif; ?>

        <p class="account-guest-note">
          No account required to order — <a href="<?= e(base_url('shop.php')) ?>">continue shopping as a guest</a>.
        </p>
      </div>
    <?php else: ?>
      <div class="account-dashboard">
        <!-- Profile & quick actions -->
        <aside class="account-side">
          <div class="summary-card">
            <h2>Your details</h2>
            <p style="margin-bottom:4px"><strong><?= e($customer['name']) ?></strong></p>
            <p class="muted" style="font-size:.9rem;margin-bottom:18px"><?= e($customer['phone']) ?></p>
            <div style="display:flex;flex-direction:column;gap:8px">
              <a class="btn btn--primary btn--block" href="<?= e(base_url('shop.php')) ?>">Shop supplements</a>
              <form method="post" action="<?= e(base_url('account.php')) ?>" style="margin:0">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="logout">
                <button class="btn btn--outline btn--block" type="submit">Sign out</button>
              </form>
            </div>
          </div>

          <div class="summary-card" id="promos">
            <h2>Promo codes &amp; offers</h2>
            <?php
            $visibleCoupons = array_filter($coupons, static fn(array $c): bool => coupon_is_enabled($c) && coupon_show_in_app($c));
            $prodLookup = [];
            foreach ($products as $prodItem) {
                $prodLookup[(string) $prodItem['slug']] = (string) ($prodItem['short_name'] ?? $prodItem['name']);
            }
            if (empty($visibleCoupons)): ?>
              <p class="muted" style="font-size:.9rem">No active promo codes right now — check back soon!</p>
            <?php else: ?>
              <div class="promo-list">
                <?php foreach ($visibleCoupons as $code => $c):
                    $slugs = (array) ($c['product_slugs'] ?? []);
                    $scopeNote = empty($slugs)
                        ? ''
                        : 'Applies to: ' . implode(', ', array_map(static fn(string $s): string => $prodLookup[$s] ?? $s, $slugs)); ?>
                  <div class="promo-item">
                    <div>
                      <strong class="mono"><?= e((string) $code) ?></strong>
                      <small><?= e((string) ($c['label'] ?? ($c['value'] ?? 0) . '% off')) ?></small>
                      <?php if ($scopeNote !== ''): ?>
                        <small style="color:var(--olive);font-weight:600;margin-top:2px"><?= e($scopeNote) ?></small>
                      <?php endif; ?>
                    </div>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="apply_coupon">
                      <input type="hidden" name="code" value="<?= e((string) $code) ?>">
                      <button class="btn btn--outline btn--sm" type="submit">Apply</button>
                    </form>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </aside>

        <!-- Order tracking -->
        <div class="account-orders">
          <div class="summary-card">
            <h2>Track your orders (<?= count($orders) ?>)</h2>
            <?php if (empty($orders)): ?>
              <div class="empty-state" style="padding:36px 20px;border:0;background:transparent">
                <span class="empty-state__icon"><?= icon('bag') ?></span>
                <h3>No orders yet</h3>
                <p>When you place an order using <strong><?= e($customer['phone']) ?></strong>, it will appear here with live status updates.</p>
                <a class="btn btn--primary" href="<?= e(base_url('shop.php')) ?>">Start shopping</a>
              </div>
            <?php else: ?>
              <div class="track-list">
                <?php foreach ($orders as $o):
                    $stRaw = strtolower((string) ($o['status'] ?? 'pending'));
                    if ($stRaw === 'demo-unpaid') {
                        $stRaw = 'pending';
                    }
                    $statusLabels = [
                        'pending'         => ['Pending confirmation', 'amber'],
                        'pending_payment' => ['Awaiting payment', 'amber'],
                        'payment_failed'  => ['Payment not completed', 'red'],
                        'confirmed'       => ['Confirmed', 'olive'],
                        'dispatched'      => ['Dispatched', 'blue'],
                        'delivered'       => ['Delivered', 'green'],
                        'cancelled'       => ['Cancelled', 'red'],
                    ];
                    [$stLabel, $stTone] = $statusLabels[$stRaw] ?? [ucfirst($stRaw), 'muted'];
                    $paySummary = !empty($o['payment']) ? paystack_payment_summary($o) : null;
                    $dateStr = !empty($o['created_at']) ? date('j M Y', strtotime((string) $o['created_at'])) : ''; ?>
                  <article class="track-card">
                    <div class="track-card__head">
                      <div>
                        <strong class="mono"><?= e((string) ($o['reference'] ?? '')) ?></strong>
                        <?php if ($dateStr !== ''): ?><span class="muted"> · <?= e($dateStr) ?></span><?php endif; ?>
                      </div>
                      <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;justify-content:flex-end">
                        <?php if ($paySummary !== null): ?>
                          <span class="status-pill status-pill--<?= e($paySummary['tone']) ?>"><?= e($paySummary['label']) ?></span>
                        <?php endif; ?>
                        <span class="status-pill status-pill--<?= e($stTone) ?>"><?= e($stLabel) ?></span>
                      </div>
                    </div>
                    <ul class="track-card__items">
                      <?php foreach ((array) ($o['items'] ?? []) as $item): ?>
                        <li>
                          <span><?= e((string) ($item['name'] ?? '')) ?> × <?= (int) ($item['qty'] ?? 1) ?></span>
                          <strong><?= e(money((float) ($item['line_total'] ?? 0))) ?></strong>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                    <div class="track-card__foot">
                      <span class="muted"><?= e((string) ($o['delivery']['label'] ?? '')) ?><?php if (!empty($o['delivery']['eta'])): ?> · <?= e((string) $o['delivery']['eta']) ?><?php endif; ?></span>
                      <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
                        <strong>Total: <?= e(money((float) ($o['total'] ?? 0))) ?></strong>
                        <a class="btn btn--outline btn--sm" href="<?= e(base_url('receipt.php?ref=' . urlencode((string) ($o['reference'] ?? '')))) ?>" target="_blank" rel="noopener">Receipt</a>
                      </div>
                    </div>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php render_partial('footer'); ?>
