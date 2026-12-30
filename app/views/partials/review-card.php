<?php
/**
 * Shared review card. Expects: $review. Optional: $product, $showProductLink, $reviewReveal, $reviewDelay.
 */
$review          = is_array($review ?? null) ? $review : [];
$product         = is_array($product ?? null) ? $product : null;
$showProductLink = !empty($showProductLink) && $product;
$reviewReveal    = !empty($reviewReveal);
$reviewDelay     = (int) ($reviewDelay ?? 0);
$rTitle          = trim((string) ($review['title'] ?? ''));
$rName           = trim((string) ($review['name'] ?? 'Customer'));
$rLoc            = trim((string) ($review['location'] ?? ''));
$rDate           = trim((string) ($review['date'] ?? ''));
$rImage          = review_image_path($review);
$metaBits        = [];
if ($rLoc !== '') {
    $metaBits[] = $rLoc;
}
if ($rDate !== '') {
    $ts = strtotime($rDate);
    $metaBits[] = $ts !== false ? date('j M Y', $ts) : $rDate;
}
$meta = $metaBits ? implode(' · ', $metaBits) : 'Verified buyer';
?>
<article class="review-card<?= $reviewReveal ? ' reveal' : '' ?>"<?= $reviewReveal ? ' data-reveal' : '' ?><?= $reviewReveal && $reviewDelay > 0 ? ' style="--reveal-delay:' . $reviewDelay . 'ms"' : '' ?>>
  <div class="review-card__top">
    <?= stars((float) ($review['rating'] ?? 5)) ?>
    <span class="review-card__quote" aria-hidden="true"><?= icon('quote') ?></span>
  </div>
  <?php if ($rTitle !== ''): ?>
    <h3 class="review-card__title"><?= e($rTitle) ?></h3>
  <?php endif; ?>
  <p class="review-card__body">&ldquo;<?= e((string) ($review['body'] ?? '')) ?>&rdquo;</p>
  <?php if ($rImage !== ''): ?>
    <figure class="review-card__media">
      <img src="<?= e(base_url($rImage)) ?>" alt="Photo shared by <?= e($rName) ?>" loading="lazy">
    </figure>
  <?php endif; ?>
  <div class="review-card__author">
    <span class="review-card__avatar" aria-hidden="true"><?= e(review_initials($rName)) ?></span>
    <span>
      <strong><?= e($rName) ?></strong>
      <small><?= e($meta) ?></small>
    </span>
    <?php if ($showProductLink): ?>
      <a class="review-card__product" href="<?= e(product_url($product)) ?>#reviews"><?= e((string) ($product['short_name'] ?? $product['name'] ?? '')) ?></a>
    <?php endif; ?>
  </div>
</article>
