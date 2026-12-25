<?php
/**
 * Slide-out bag drawer. Server-rendered first (works without JS); app.js refreshes
 * #cartDrawerContent from the JSON returned by cart.php after every cart action.
 */
$items  = cart_items();
$totals = cart_totals();
?>
<aside class="cart-drawer" id="cartDrawer" aria-hidden="true" aria-labelledby="cartDrawerTitle">
  <div class="cart-drawer__head">
    <div>
      <p class="eyebrow">Almost yours</p>
      <h2 id="cartDrawerTitle">Your bag <span class="cart-drawer__count" data-cart-count-label><?= (int) $totals['count'] ?></span></h2>
    </div>
    <button class="icon-btn" type="button" data-cart-close aria-label="Close bag"><?= icon('close') ?></button>
  </div>
  <div class="cart-drawer__content" id="cartDrawerContent">
    <?php if (empty($items)): ?>
      <div class="cart-empty">
        <span class="cart-empty__icon"><?= icon('bag') ?></span>
        <h3>Your bag is resting</h3>
        <p>Start with a bestseller or explore the full range of small-batch supplements.</p>
        <a class="btn btn--primary" href="<?= e(base_url('shop.php')) ?>">Shop all supplements <?= icon('arrow-right', 'icon-xs') ?></a>
      </div>
    <?php else: ?>
      <div class="cart-drawer__ship">
        <?php if ($totals['free_delivery']): ?>
          <p><?= icon('truck', 'icon-xs') ?> You’ve unlocked <strong>free delivery</strong>.</p>
          <div class="ship-bar"><span style="width:100%"></span></div>
        <?php else: ?>
          <p>You’re <strong><?= e(money($totals['free_gap'])) ?></strong> away from free delivery.</p>
          <div class="ship-bar"><span style="width:<?= (int) min(100, round($totals['total'] / $totals['threshold'] * 100)) ?>%"></span></div>
        <?php endif; ?>
      </div>
      <ul class="cart-lines">
        <?php foreach ($items as $item): ?>
          <li class="cart-line">
            <a class="cart-line__img" href="<?= e(product_url($item['product'])) ?>">
              <img src="<?= e(base_url($item['image'])) ?>" alt="<?= e($item['product']['images'][0]['alt']) ?>" width="900" height="1100">
            </a>
            <div class="cart-line__info">
              <a class="cart-line__name" href="<?= e(product_url($item['product'])) ?>"><?= e($item['name']) ?></a>
              <p class="cart-line__sub"><?= e($item['subtitle']) ?></p>
              <p class="cart-line__price"><?= e(money($item['price'])) ?> <span>× <?= (int) $item['qty'] ?></span></p>
            </div>
            <strong class="cart-line__total"><?= e(money($item['line_total'])) ?></strong>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
  <?php if (!empty($items)): ?>
    <div class="cart-drawer__foot" id="cartDrawerFoot">
      <div class="cart-totals">
        <p><span>Subtotal</span><strong><?= e(money($totals['subtotal'])) ?></strong></p>
        <?php if ($totals['discount'] > 0): ?>
          <p class="cart-totals__discount"><span>Discount (<?= e((string) $totals['coupon']) ?>)</span><strong>−<?= e(money($totals['discount'])) ?></strong></p>
        <?php endif; ?>
        <p class="cart-totals__grand"><span>Total</span><strong><?= e(money($totals['total'])) ?></strong></p>
        <small>Delivery calculated at checkout · No payment taken online</small>
      </div>
      <div class="cart-drawer__actions">
        <a class="btn btn--primary btn--block" href="<?= e(base_url('checkout.php')) ?>">Continue to checkout <?= icon('arrow-right', 'icon-xs') ?></a>
        <div class="cart-drawer__links">
          <a href="<?= e(base_url('cart.php')) ?>">View full bag</a>
          <button type="button" data-cart-close>Keep shopping</button>
        </div>
      </div>
    </div>
  <?php endif; ?>
</aside>
