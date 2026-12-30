<?php
/**
 * Product card. Expects: $product (array). Optional: $cardIndex (int), $reveal (bool).
 */
$reveal    = $reveal ?? true;
$cardIndex = $cardIndex ?? 0;
$price     = (float) $product['price'];
$compare   = isset($product['compare_at_price']) && $product['compare_at_price'] !== null ? (float) $product['compare_at_price'] : null;
$badge     = $product['badge'] ?? '';
$image     = $product['images'][0];
$returnTo  = $_SERVER['REQUEST_URI'] ?? base_url('index.php');
$promoAnnounced = promo_is_announced();
$promoActive    = promo_is_active();
$promoPercent   = promo_configured_percent();
$promoPrice     = ($promoActive && $promoPercent > 0) ? round($price * (1 - ($promoPercent / 100)), 2) : null;
?>
<article class="product-card<?= $reveal ? ' reveal' : '' ?>"<?= $reveal ? ' data-reveal style="--reveal-delay:' . (int) ($cardIndex * 70) . 'ms"' : '' ?>>
  <a class="product-card__media" href="<?= e(product_url($product)) ?>" aria-label="<?= e($product['name']) ?>">
    <img src="<?= e(base_url($image['src'])) ?>" alt="<?= e($image['alt']) ?>" width="900" height="1100" loading="lazy" decoding="async">
    <?php if ($badge !== ''): ?>
      <span class="badge<?= $compare ? ' badge--sale' : '' ?>"><?= e($badge) ?></span>
    <?php endif; ?>
    <?php if ($promoAnnounced): ?>
      <span class="badge badge--online-off"><?= e(promo_percent_label()) ?> OFF</span>
    <?php endif; ?>
    <?php if (!empty($product['is_bundle'])): ?>
      <span class="badge badge--bundle"><?= icon('gift', 'icon-xs') ?> Bundle</span>
    <?php endif; ?>
  </a>
  <div class="product-card__body">
    <p class="product-card__cat"><?= e($product['category']) ?></p>
    <h3 class="product-card__title"><a href="<?= e(product_url($product)) ?>"><?= e($product['name']) ?></a></h3>
    <p class="product-card__sub"><?= e($product['subtitle']) ?></p>
    <?php if ($promoAnnounced): ?>
      <p class="product-card__promo">
        <?= $promoActive
            ? e(promo_percent_label()) . ' off applied automatically at checkout'
            : e(promo_percent_label()) . ' off from ' . e(promo_date_range_label()) . ' at checkout' ?>
      </p>
    <?php endif; ?>
    <div class="product-card__rating">
      <?= stars((float) $product['rating'], 'stars stars--sm') ?>
      <span><?= e(number_format((float) $product['rating'], 1)) ?> · <?= (int) $product['review_count'] ?> reviews</span>
    </div>
    <div class="product-card__foot">
      <div class="price<?= ($compare || $promoPrice !== null) ? ' price--sale' : '' ?>">
        <?php if ($promoPrice !== null): ?>
          <span class="price__now"><?= e(money($promoPrice)) ?></span>
          <span class="price__was"><?= e(money($price)) ?></span>
        <?php else: ?>
          <span class="price__now"><?= e(money($price)) ?></span>
          <?php if ($compare): ?><span class="price__was"><?= e(money($compare)) ?></span><?php endif; ?>
        <?php endif; ?>
      </div>
      <form method="post" action="<?= e(base_url('cart.php')) ?>" data-add-form>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="slug" value="<?= e($product['slug']) ?>">
        <input type="hidden" name="qty" value="1">
        <input type="hidden" name="return" value="<?= e($returnTo) ?>">
        <button class="quick-add" type="submit" aria-label="Add <?= e($product['name']) ?> to bag">
          <?= icon('plus', 'icon-xs') ?><span>Add</span>
        </button>
      </form>
    </div>
  </div>
</article>
