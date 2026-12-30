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
$rVideo          = review_video_path($review);
$rPoster         = $rVideo !== '' ? review_video_poster_path($review) : '';
$rVideoMime      = str_ends_with(strtolower($rVideo), '.webm') ? 'video/webm' : (str_ends_with(strtolower($rVideo), '.mov') ? 'video/quicktime' : 'video/mp4');
$isGalleryImage  = str_starts_with($rImage, 'assets/media/reviews/');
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
  <?php if ($rVideo !== ''): ?>
    <figure class="review-card__media review-card__media--video">
      <video controls playsinline preload="metadata"<?= $rPoster !== '' ? ' poster="' . e(base_url($rPoster)) . '"' : '' ?> aria-label="Video review shared by <?= e($rName) ?>">
        <source src="<?= e(base_url($rVideo)) ?>" type="<?= e($rVideoMime) ?>">
        Your browser does not support embedded video. <a href="<?= e(base_url($rVideo)) ?>">Watch the video</a>.
      </video>
    </figure>
  <?php elseif ($rImage !== ''): ?>
    <figure class="review-card__media<?= $isGalleryImage ? ' review-card__media--gallery' : '' ?>">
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
