<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$reviewError = '';
$reviewOld   = [
    'product_slug' => '',
    'name'         => '',
    'body'         => '',
    'rating'       => 5,
];

$prefillSlug = trim((string) ($_GET['product'] ?? ''));
if ($prefillSlug !== '' && product_by_slug($prefillSlug)) {
    $reviewOld['product_slug'] = $prefillSlug;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_review') {
    $reviewOld['product_slug'] = trim((string) ($_POST['product_slug'] ?? ''));
    $reviewOld['name']         = trim((string) ($_POST['reviewer_name'] ?? ''));
    $reviewOld['body']         = trim((string) ($_POST['review_body'] ?? ''));
    $reviewOld['rating']       = max(1, min(5, (int) ($_POST['review_rating'] ?? 5)));

    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        $reviewError = 'Your session expired. Please refresh and try again.';
    } elseif (trim((string) ($_POST['website'] ?? '')) !== '') {
        $reviewError = 'Something went wrong. Please try again.';
    } else {
        $imageFile = is_array($_FILES['review_image'] ?? null) ? $_FILES['review_image'] : [];
        $result    = add_product_review(
            $reviewOld['product_slug'],
            $reviewOld['name'],
            $reviewOld['rating'],
            $reviewOld['body'],
            $imageFile
        );
        if (!$result['ok']) {
            $reviewError = $result['error'];
        } else {
            flash('success', 'Thank you, ' . $reviewOld['name'] . '! Your review has been posted.');
            redirect('reviews.php#write-review');
        }
    }
    http_response_code(422);
}

$allReviews = all_reviews();
$stats      = catalogue_stats();

$pageTitle       = 'Customer Reviews — riahgh';
$pageDescription = 'Read real riahgh customer reviews across our supplements and skincare, see customer photos and videos, and share your own review.';
$pageKey         = 'reviews';
$bodyClass       = 'page-reviews';
render_partial('header');
?>

<section class="page-hero">
  <span class="page-hero__art" aria-hidden="true"></span>
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <span aria-current="page">Reviews</span>
    </nav>
    <div class="page-hero__inner">
      <p class="eyebrow">Community notes</p>
      <h1>Real routines. <em>Real reviews.</em></h1>
      <p class="page-hero__lead">See what customers are saying across the riahgh range, including their photos and videos — and add your own review and photo to help the next person find their ritual.</p>
      <div class="page-hero__actions">
        <a class="btn btn--primary" href="#write-review">Write a review <?= icon('arrow-right', 'icon-xs') ?></a>
        <a class="btn btn--outline" href="<?= e(base_url('shop.php')) ?>">Shop all supplements</a>
      </div>
    </div>
  </div>
</section>

<section class="section section--flush-top" aria-labelledby="allReviewsTitle">
  <div class="container">
    <div class="reviews-overview reveal" data-reveal>
      <div class="reviews-overview__score">
        <strong><?= e(number_format((float) $stats['average'], 1)) ?></strong>
        <div>
          <?= stars((float) $stats['average'], 'stars stars--lg') ?>
          <small>from <?= e(number_format((int) $stats['reviews'])) ?> customer ratings across <?= (int) $stats['products'] ?> products</small>
        </div>
      </div>
      <p class="reviews-overview__note"><?= count($allReviews) ?> written review<?= count($allReviews) === 1 ? '' : 's' ?> shared by our community. Every review is posted by a customer.</p>
    </div>

    <div class="section-head">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow">All reviews</p>
        <h2 id="allReviewsTitle">What people are <em>saying.</em></h2>
      </div>
      <a class="btn btn--outline btn--sm" href="#write-review">Share your experience <?= icon('arrow-right', 'icon-xs') ?></a>
    </div>

    <?php if (empty($allReviews)): ?>
      <div class="summary-card">
        <h2>No reviews yet</h2>
        <p class="muted">Be the first to share your experience with riahgh.</p>
      </div>
    <?php else: ?>
      <div class="review-grid review-grid--3">
        <?php foreach ($allReviews as $i => $entry): ?>
          <?php render_partial('review-card', [
              'review'         => $entry['review'],
              'product'        => $entry['product'],
              'showProductLink' => true,
              'reviewReveal'   => true,
              'reviewDelay'    => min($i, 8) * 55,
          ]); ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="review-form-card" id="write-review">
      <div class="review-form-card__head">
        <h3>Write a review</h3>
        <p>Anyone can leave a review. Pick the product you tried, add your name and share your experience — you can include a photo too.</p>
      </div>
      <?php if ($reviewError !== ''): ?>
        <div class="flash flash--error" role="alert" style="margin-bottom:14px">
          <?= icon('info') ?>
          <div><?= e($reviewError) ?></div>
        </div>
      <?php endif; ?>
      <form method="post" action="<?= e(base_url('reviews.php')) ?>#write-review" class="review-form" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_review">
        <div class="hp" aria-hidden="true" style="position:absolute;left:-9999px">
          <label for="revWebsite">Website</label>
          <input id="revWebsite" type="text" name="website" tabindex="-1" autocomplete="off">
        </div>
        <div class="field">
          <label for="reviewProduct">Product *</label>
          <select id="reviewProduct" name="product_slug" required>
            <option value="">Choose the product you tried</option>
            <?php foreach ($products as $p): ?>
              <option value="<?= e($p['slug']) ?>"<?= $reviewOld['product_slug'] === $p['slug'] ? ' selected' : '' ?>><?= e($p['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="review-form__row">
          <div class="field">
            <label for="reviewerName">Your name *</label>
            <input id="reviewerName" type="text" name="reviewer_name" value="<?= e($reviewOld['name']) ?>" placeholder="e.g. Abena M." maxlength="60" required>
          </div>
          <div class="field">
            <label>Rating</label>
            <div class="star-picker" role="radiogroup" aria-label="Choose a star rating">
              <?php for ($s = 5; $s >= 1; $s--): ?>
                <input type="radio" id="revStar<?= $s ?>" name="review_rating" value="<?= $s ?>"<?= (int) $reviewOld['rating'] === $s ? ' checked' : '' ?>>
                <label for="revStar<?= $s ?>" title="<?= $s ?> star<?= $s > 1 ? 's' : '' ?>">★</label>
              <?php endfor; ?>
            </div>
          </div>
        </div>
        <div class="field">
          <label for="reviewBody">Your review *</label>
          <textarea id="reviewBody" name="review_body" rows="4" maxlength="1000" placeholder="What did you try? How did it feel? Would you recommend it?" required><?= e($reviewOld['body']) ?></textarea>
        </div>
        <div class="field">
          <label for="reviewImage">Add a photo <span class="muted" style="font-weight:400">(optional)</span></label>
          <input id="reviewImage" type="file" name="review_image" accept="image/jpeg,image/png,image/webp,image/gif" data-review-image-input>
          <span class="field__hint">JPG, PNG, WEBP or GIF, up to 5 MB.</span>
          <div class="review-image-preview" data-review-image-preview hidden><img src="" alt="Selected review photo preview"></div>
        </div>
        <button class="btn btn--primary" type="submit">Post review <?= icon('arrow-right', 'icon-xs') ?></button>
      </form>
    </div>
  </div>
</section>

<?php render_partial('footer'); ?>
