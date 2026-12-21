<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

/* ------------------------------------------------------------------ */
/*  POST actions: add / update / remove / coupon / remove_coupon       */
/* ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isAjax = wants_json();

    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        $message = 'Your session expired. Please refresh the page and try again.';
        if ($isAjax) {
            http_response_code(419);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => $message, 'cart' => cart_payload()]);
            exit;
        }
        flash('error', $message);
        redirect(safe_return('cart.php'));
    }

    $action  = (string) ($_POST['action'] ?? '');
    $slug    = (string) ($_POST['slug'] ?? '');
    $qty     = (int) ($_POST['qty'] ?? 1);
    $ok      = true;
    $message = 'Your bag has been updated.';

    switch ($action) {
        case 'add':
            if (cart_add($slug, $qty)) {
                $product = product_by_slug($slug);
                $message = ($product ? $product['short_name'] : 'Ritual') . ' was added to your bag.';
            } else {
                $ok = false;
                $message = 'Sorry, that ritual is no longer available.';
            }
            break;

        case 'update':
            if (!product_by_slug($slug)) {
                $ok = false;
                $message = 'Sorry, that ritual is no longer available.';
                break;
            }
            cart_set($slug, $qty);
            $message = $qty <= 0 ? 'Removed from your bag.' : 'Bag updated.';
            break;

        case 'remove':
            cart_remove($slug);
            $message = 'Removed from your bag.';
            break;

        case 'coupon':
            [$ok, $message] = apply_coupon((string) ($_POST['code'] ?? ''));
            break;

        case 'remove_coupon':
            remove_coupon();
            $message = 'Discount code removed.';
            break;

        default:
            $ok = false;
            $message = 'Unknown action.';
    }

    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        ob_start();
        render_partial('cart-drawer');
        $drawerHtml = (string) ob_get_clean();
        echo json_encode([
            'ok'      => $ok,
            'message' => $message,
            'cart'    => cart_payload(),
            'drawer'  => $drawerHtml,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    flash($ok ? 'success' : 'error', $message);
    redirect(safe_return('cart.php'));
}

/* ------------------------------------------------------------------ */
/*  Page                                                                */
/* ------------------------------------------------------------------ */
$items  = cart_items();
$totals = cart_totals();
$pageTitle       = 'Your bag — riagh';
$pageDescription = 'Review your riagh bag and continue to checkout.';
$pageKey         = 'cart';
$bodyClass       = 'page-cart';
render_partial('header');
?>

<section class="page-hero">
  <span class="page-hero__art" aria-hidden="true"></span>
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <span aria-current="page">Your bag</span>
    </nav>
    <div class="page-hero__inner">
      <p class="eyebrow">Almost yours</p>
      <h1>Your bag<?php if ($totals['count'] > 0): ?> <em>(<?= (int) $totals['count'] ?>)</em><?php endif; ?></h1>
      <p class="page-hero__lead">A little shelf of good intentions. Adjust quantities below, add a welcome code if you have one, then head to checkout.</p>
    </div>
  </div>
</section>

<section class="section section--flush-top" style="padding-top:clamp(20px,3vw,34px)" aria-label="Shopping bag">
  <div class="container">
    <?php if (empty($items)): ?>
      <div class="empty-state">
        <span class="empty-state__icon"><?= icon('bag') ?></span>
        <h2>Your bag is resting</h2>
        <p>Start with the Moringa Glow bestseller, explore a bundle, or browse the full range of small-batch rituals.</p>
        <div style="display:flex;flex-wrap:wrap;gap:10px;justify-content:center">
          <a class="btn btn--primary" href="<?= e(base_url('shop.php')) ?>">Shop all rituals <?= icon('arrow-right', 'icon-xs') ?></a>
          <a class="btn btn--outline" href="<?= e(collection_url('bundles')) ?>">Explore bundles</a>
        </div>
      </div>
    <?php else: ?>
      <div class="cart-layout">
        <!-- Line items -->
        <div class="cart-panel">
          <div class="cart-panel__head">
            <h2>Your rituals</h2>
            <a class="text-link" href="<?= e(base_url('shop.php')) ?>">Continue shopping <?= icon('arrow-right', 'icon-xs') ?></a>
          </div>

          <?php foreach ($items as $item):
              $p = $item['product']; ?>
            <article class="cart-item">
              <a class="cart-item__img" href="<?= e(product_url($p)) ?>" aria-label="<?= e($item['name']) ?>">
                <img src="<?= e(base_url($item['image'])) ?>" alt="<?= e($p['images'][0]['alt']) ?>" width="900" height="1100">
              </a>
              <div class="cart-item__info">
                <a class="cart-item__name" href="<?= e(product_url($p)) ?>"><?= e($item['name']) ?></a>
                <p class="cart-item__sub"><?= e($item['subtitle']) ?> · <?= e($p['size']) ?></p>
                <form class="cart-item__controls" method="post" action="<?= e(base_url('cart.php')) ?>" data-cart-update>
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update">
                  <input type="hidden" name="slug" value="<?= e($item['slug']) ?>">
                  <input type="hidden" name="return" value="cart.php">
                  <div class="qty" data-qty data-min="1" data-max="20">
                    <button class="qty__btn" type="button" data-qty-btn="-1" aria-label="Decrease quantity of <?= e($item['name']) ?>"><?= icon('minus', 'icon-xs') ?></button>
                    <label class="sr-only" for="qty-<?= e($item['slug']) ?>">Quantity</label>
                    <input id="qty-<?= e($item['slug']) ?>" type="number" name="qty" value="<?= (int) $item['qty'] ?>" min="1" max="20" inputmode="numeric">
                    <button class="qty__btn" type="button" data-qty-btn="1" aria-label="Increase quantity of <?= e($item['name']) ?>"><?= icon('plus', 'icon-xs') ?></button>
                  </div>
                  <button class="btn btn--outline btn--sm cart-item__update" type="submit">Update</button>
                  <button class="cart-item__remove" type="submit" name="action" value="remove"><?= icon('trash') ?> Remove</button>
                </form>
              </div>
              <div class="cart-item__price">
                <strong><?= e(money($item['line_total'])) ?></strong>
                <small><?= e(money($item['price'])) ?> each</small>
              </div>
            </article>
          <?php endforeach; ?>

          <div class="free-ship-note" style="margin-top:18px;margin-bottom:0">
            <?= icon('truck') ?>
            <?php if ($totals['free_delivery']): ?>
              <span><strong>You’ve unlocked free delivery.</strong> Your order qualifies for free delivery on Accra rider and nationwide courier options.</span>
            <?php else: ?>
              <span>You’re <strong><?= e(money($totals['free_gap'])) ?></strong> away from free delivery. Add a little more to your bag — or choose free studio pick-up in Osu at checkout.</span>
            <?php endif; ?>
          </div>
        </div>

        <!-- Summary -->
        <aside class="cart-aside" aria-label="Order summary">
          <div class="summary-card">
            <h2>Order summary</h2>
            <div class="summary-rows">
              <p class="summary-row"><span>Subtotal</span><strong><?= e(money($totals['subtotal'])) ?></strong></p>
              <?php if ($totals['discount'] > 0): ?>
                <p class="summary-row summary-row--discount"><span>Discount (<?= e((string) $totals['coupon']) ?>)</span><strong>−<?= e(money($totals['discount'])) ?></strong></p>
              <?php endif; ?>
              <p class="summary-row summary-row--muted"><span>Delivery</span><span>Calculated at checkout</span></p>
              <p class="summary-row summary-row--total"><span>Total</span><strong><?= e(money($totals['total'])) ?></strong></p>
            </div>

            <a class="btn btn--primary btn--block btn--lg" href="<?= e(base_url('checkout.php')) ?>">Continue to checkout <?= icon('arrow-right', 'icon-xs') ?></a>
            <a class="btn btn--outline btn--block" href="<?= e(base_url('shop.php')) ?>">Keep shopping</a>

            <p class="summary-card__note"><?= icon('lock') ?><span>No card details are collected here. Our team confirms every order on WhatsApp before dispatch.</span></p>
          </div>

          <div class="summary-card" id="coupon">
            <h2 style="font-size:1.35rem">Have a code?</h2>
            <?php if ($totals['coupon']): ?>
              <div class="coupon-applied">
                <span style="display:inline-flex;align-items:center;gap:6px"><?= icon('check') ?> <strong><?= e((string) $totals['coupon']) ?></strong> — <?= e($totals['coupon_label']) ?></span>
                <form method="post" action="<?= e(base_url('cart.php')) ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="remove_coupon">
                  <input type="hidden" name="return" value="cart.php#coupon">
                  <button type="submit">Remove</button>
                </form>
              </div>
            <?php else: ?>
              <form class="coupon-form" method="post" action="<?= e(base_url('cart.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="coupon">
                <input type="hidden" name="return" value="cart.php#coupon">
                <label class="sr-only" for="couponCode">Discount code</label>
                <input id="couponCode" type="text" name="code" placeholder="Enter discount code" autocomplete="off" spellcheck="false" required>
                <button class="btn btn--primary btn--sm" type="submit">Apply</button>
              </form>
              <p class="coupon-hint">First time here? Try <code>RIAGH10</code> for 10% off your first ritual.</p>
            <?php endif; ?>
          </div>
        </aside>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php render_partial('footer'); ?>
