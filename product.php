<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$slug    = (string) ($_GET['slug'] ?? '');
$product = $slug !== '' ? product_by_slug($slug) : null;
if (!$product) {
    $notFoundSlug = $slug;
    require __DIR__ . '/404.php';
    exit;
}

/* Handle inline customer review submission (name + rating + review + optional photo) */
$reviewError = '';
$reviewOld   = ['name' => '', 'body' => '', 'rating' => 5];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_review') {
    $reviewOld['name']   = trim((string) ($_POST['reviewer_name'] ?? ''));
    $reviewOld['body']   = trim((string) ($_POST['review_body'] ?? ''));
    $reviewOld['rating'] = max(1, min(5, (int) ($_POST['review_rating'] ?? 5)));

    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        $reviewError = 'Your session expired. Please refresh and try again.';
    } elseif (trim((string) ($_POST['website'] ?? '')) !== '') {
        $reviewError = 'Something went wrong. Please try again.';
    } else {
        $imageFile = is_array($_FILES['review_image'] ?? null) ? $_FILES['review_image'] : [];
        $result    = add_product_review($slug, $reviewOld['name'], $reviewOld['rating'], $reviewOld['body'], $imageFile);
        if (!$result['ok']) {
            $reviewError = $result['error'];
        } else {
            flash('success', 'Thank you, ' . $reviewOld['name'] . '! Your review has been posted.');
            redirect('product.php?slug=' . urlencode($slug) . '#reviews');
        }
    }
}

$price   = (float) $product['price'];
$compare = isset($product['compare_at_price']) && $product['compare_at_price'] !== null ? (float) $product['compare_at_price'] : null;
$saving  = $compare !== null ? max(0.0, $compare - $price) : 0.0;
$promoAnnounced = promo_is_announced();
$promoPercent   = promo_configured_percent();
$promoPrice     = (promo_is_active() && $promoPercent > 0) ? round($price * (1 - ($promoPercent / 100)), 2) : null;
$wholesalePrice = isset($product['wholesale_price']) && $product['wholesale_price'] !== null && $product['wholesale_price'] !== '' && (float) $product['wholesale_price'] > 0 ? (float) $product['wholesale_price'] : null;
$wholesaleMoq   = $wholesalePrice !== null ? max(1, (int) ($product['wholesale_moq'] ?? 1)) : 0;
$primaryCol = collection_by_slug($product['collections'][0]);
$related = related_products($product, 3);
$scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
$absUrl  = $scheme . '://' . $host . product_url($product);

// Structured data.
$ld = [
    '@context' => 'https://schema.org',
    '@type'    => 'Product',
    'name'     => $product['name'],
    'description' => $product['short_description'],
    'image'    => array_map(static fn(array $img): string => $scheme . '://' . $host . base_url($img['src']), $product['images']),
    'sku'      => strtoupper(substr(preg_replace('/[^a-z0-9]+/i', '-', $product['slug']) ?? '', 0, 18)),
    'brand'    => ['@type' => 'Brand', 'name' => 'Riah Essentials'],
    'category' => $product['category'],
    'offers'   => [
        '@type'         => 'Offer',
        'url'           => $absUrl,
        'priceCurrency' => 'GHS',
        'price'         => (string) $price,
        'availability'  => 'https://schema.org/InStock',
        'itemCondition' => 'https://schema.org/NewCondition',
    ],
    'aggregateRating' => [
        '@type'       => 'AggregateRating',
        'ratingValue' => (string) $product['rating'],
        'reviewCount' => (string) $product['review_count'],
        'bestRating'  => '5',
    ],
    'review' => array_map(static fn(array $r): array => [
        '@type'        => 'Review',
        'name'         => $r['title'],
        'reviewBody'   => $r['body'],
        'reviewRating' => ['@type' => 'Rating', 'ratingValue' => (string) $r['rating'], 'bestRating' => '5'],
        'author'       => ['@type' => 'Person', 'name' => $r['name']],
    ], array_slice($product['reviews'], 0, 3)),
];

$pageTitle       = $product['name'] . ' — ' . money($price) . ' | riahgh';
$pageDescription = $product['short_description'];
$pageKey         = ($primaryCol && $primaryCol['slug'] === 'bundles') ? 'bundles' : 'shop';
$bodyClass       = 'page-product';
render_partial('header');
?>

<section class="page-hero" style="padding-bottom:clamp(20px,3vw,32px)">
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb" style="margin-bottom:8px">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <a href="<?= e(base_url('shop.php')) ?>">Shop</a>
      <span class="sep" aria-hidden="true">/</span>
      <?php if ($primaryCol): ?>
        <a href="<?= e(collection_url($primaryCol['slug'])) ?>"><?= e($primaryCol['name']) ?></a>
        <span class="sep" aria-hidden="true">/</span>
      <?php endif; ?>
      <span aria-current="page"><?= e($product['name']) ?></span>
    </nav>
  </div>
</section>

<section class="section section--flush-top" style="padding-top:0" aria-label="Product details">
  <div class="container">
    <div class="product-layout">
      <!-- Gallery -->
      <?php $imgCount = count($product['images']); ?>
      <div class="gallery" data-gallery>
        <div class="gallery__main" data-gallery-main>
          <div class="gallery__badges">
            <?php if (!empty($product['badge'])): ?><span class="badge"><?= e($product['badge']) ?></span><?php endif; ?>
            <?php if (!empty($product['is_bundle'])): ?><span class="badge badge--bundle"><?= icon('gift', 'icon-xs') ?> Bundle</span><?php endif; ?>
            <?php if ($saving > 0): ?><span class="badge badge--sale">Save <?= e(money($saving)) ?></span><?php endif; ?>
          </div>
          <img src="<?= e(base_url($product['images'][0]['src'])) ?>" alt="<?= e($product['images'][0]['alt']) ?>" width="900" height="1100" fetchpriority="high" data-gallery-img style="cursor:zoom-in">
          <?php if ($imgCount > 1): ?>
            <button class="gallery__nav gallery__nav--prev" type="button" data-gallery-prev aria-label="Previous image"><?= icon('arrow-left', 'icon-sm') ?></button>
            <button class="gallery__nav gallery__nav--next" type="button" data-gallery-next aria-label="Next image"><?= icon('arrow-right', 'icon-sm') ?></button>
          <?php endif; ?>
          <button class="gallery__zoom-btn" type="button" data-gallery-zoom aria-label="Zoom image">
            <?= icon('search', 'icon-xs') ?><span>Zoom</span>
          </button>
        </div>
        <?php if ($imgCount > 1): ?>
          <div class="gallery__thumbs" role="group" aria-label="Product images">
            <?php foreach ($product['images'] as $i => $img): ?>
              <button class="gallery__thumb<?= $i === 0 ? ' is-active' : '' ?>" type="button" data-gallery-thumb data-src="<?= e(base_url($img['src'])) ?>" data-alt="<?= e($img['alt']) ?>" aria-label="View image <?= $i + 1 ?> of <?= $imgCount ?>: <?= e($img['alt']) ?>"<?= $i === 0 ? ' aria-current="true"' : '' ?>>
                <img src="<?= e(base_url($img['src'])) ?>" alt="" width="180" height="220" loading="lazy">
              </button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Lightbox Zoom Modal -->
      <div class="lightbox" data-lightbox hidden aria-modal="true" role="dialog" aria-label="Product image zoom">
        <button class="lightbox__close" type="button" data-lightbox-close aria-label="Close zoom"><?= icon('close', 'icon-sm') ?></button>
        <?php if ($imgCount > 1): ?>
          <button class="lightbox__nav lightbox__nav--prev" type="button" data-lightbox-prev aria-label="Previous image"><?= icon('arrow-left', 'icon-sm') ?></button>
          <button class="lightbox__nav lightbox__nav--next" type="button" data-lightbox-next aria-label="Next image"><?= icon('arrow-right', 'icon-sm') ?></button>
        <?php endif; ?>
        <div class="lightbox__stage" data-lightbox-stage>
          <img src="<?= e(base_url($product['images'][0]['src'])) ?>" alt="<?= e($product['images'][0]['alt']) ?>" data-lightbox-img>
        </div>
        <div class="lightbox__bar">
          <span class="lightbox__counter" data-lightbox-counter>1 / <?= $imgCount ?></span>
          <button class="lightbox__zoom-toggle" type="button" data-lightbox-zoom>Zoom in</button>
        </div>
      </div>

      <!-- Info -->
      <div class="product-info">
        <div class="product-info__top">
          <a class="tag" href="<?= e($primaryCol ? collection_url($primaryCol['slug']) : base_url('shop.php')) ?>"><?= e($product['category']) ?></a>
        </div>
        <h1><?= e($product['name']) ?></h1>
        <p class="product-info__sub"><?= e($product['subtitle']) ?> · <?= e($product['size']) ?></p>
        <div class="product-info__rating">
          <?= stars((float) $product['rating']) ?>
          <strong><?= e(number_format((float) $product['rating'], 1)) ?></strong>
          <a href="#reviews"><?= (int) $product['review_count'] ?> reviews</a>
          <span class="muted">·</span>
          <span class="muted"><?= !empty($product['is_bundle']) ? 'Ready-to-gift bundle' : 'One-time purchase' ?></span>
        </div>

        <div class="product-info__price">
          <span class="price<?= ($compare || $promoPrice !== null) ? ' price--sale' : '' ?>">
            <?php if ($promoPrice !== null): ?>
              <span class="price__now"><?= e(money($promoPrice)) ?></span>
              <span class="price__was"><?= e(money($price)) ?></span>
            <?php else: ?>
              <span class="price__now"><?= e(money($price)) ?></span>
              <?php if ($compare): ?><span class="price__was"><?= e(money($compare)) ?></span><?php endif; ?>
            <?php endif; ?>
          </span>
          <?php if ($promoPrice !== null): ?>
            <span class="product-info__save"><?= e(promo_percent_label()) ?> off at checkout</span>
          <?php elseif ($saving > 0): ?>
            <span class="product-info__save">Save <?= e(money($saving)) ?></span>
          <?php endif; ?>
        </div>

        <?php if ($wholesalePrice !== null): ?>
          <div class="product-info__wholesale">
            <span class="product-info__wholesale-label">Wholesale</span>
            <span class="product-info__wholesale-price"><?= e(money($wholesalePrice)) ?> <small>per unit</small></span>
            <span class="product-info__wholesale-moq">MOQ <?= (int) $wholesaleMoq ?> units</span>
            <a href="<?= e(base_url('wholesale.php#enquiry')) ?>">Enquire <?= icon('arrow-right', 'icon-xs') ?></a>
          </div>
        <?php endif; ?>

        <p class="product-info__short"><?= e($product['short_description']) ?></p>

        <?php if (!empty($product['includes'])): ?>
          <div class="includes-box">
            <p class="includes-box__title">What’s inside</p>
            <ul>
              <?php foreach ($product['includes'] as $item): ?>
                <li><?= icon('check') ?><span><strong><?= e($item['name']) ?> <small style="display:inline;font-weight:500">· <?= e($item['size']) ?></small></strong><small><?= e($item['note']) ?></small></span></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <ul class="benefits-list">
          <?php foreach ($product['benefits'] as $benefit): ?>
            <li><?= icon('check') ?><span><?= e($benefit) ?></span></li>
          <?php endforeach; ?>
        </ul>

        <div class="buy-box">
          <form class="buy-box__row" method="post" action="<?= e(base_url('cart.php')) ?>" data-add-form>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="slug" value="<?= e($product['slug']) ?>">
            <input type="hidden" name="return" value="<?= e('product.php?slug=' . urlencode($product['slug'])) ?>">
            <div class="qty" data-qty data-min="1" data-max="20">
              <button class="qty__btn" type="button" data-qty-btn="-1" aria-label="Decrease quantity"><?= icon('minus', 'icon-xs') ?></button>
              <label class="sr-only" for="productQty">Quantity</label>
              <input id="productQty" type="number" name="qty" value="1" min="1" max="20" inputmode="numeric">
              <button class="qty__btn" type="button" data-qty-btn="1" aria-label="Increase quantity"><?= icon('plus', 'icon-xs') ?></button>
            </div>
            <?php $displayPrice = $promoPrice !== null ? $promoPrice : $price; ?>
            <button class="btn btn--primary btn--lg" type="submit"><?= icon('bag', 'icon-sm') ?> Add to bag · <?= e(money($displayPrice)) ?></button>
          </form>
          <a class="btn btn--outline" href="<?= e(whatsapp_link('Hi riahgh! I’d like to order ' . $product['name'] . ' (' . money($displayPrice) . '). Is it in stock?')) ?>" target="_blank" rel="noopener">
            <?= icon('whatsapp', 'icon-sm') ?> Order via WhatsApp instead
          </a>
          <?php if ($promoAnnounced): ?>
            <p class="buy-box__note" style="color:var(--olive-deep)"><?= icon('sparkle', 'icon-xs') ?> <span><strong><?= e(promo_percent_label()) ?> off all products</strong> <?= $promoPrice !== null ? 'applied automatically at checkout' : 'from ' . e(promo_date_range_label()) . ' — automatic at checkout' ?>.</span></p>
          <?php endif; ?>
          <p class="buy-box__note"><?= icon('info') ?> <span><?= paystack_enabled() ? 'Pay securely online at checkout via Paystack.' : 'Our team confirms stock and sends a secure Mobile Money or card link on WhatsApp.' ?> Delivery details for your region are confirmed at checkout.</span></p>
        </div>

        <div class="trust-row">
          <div class="trust-item"><?= icon('truck') ?><strong>Ghana-wide delivery</strong><small>Local Accra or transport station</small></div>
          <div class="trust-item"><?= icon('clock') ?><strong>Dispatches <?= e(strtolower($site['shipping']['dispatch_days'])) ?></strong><small>Packed by hand in Osu</small></div>
        </div>

        <!-- Accordions -->
        <div class="accordion" data-accordion>
          <div class="accordion__item is-open">
            <button class="accordion__btn" type="button" data-accordion-btn aria-expanded="true">
              <span>The full story</span>
              <span class="accordion__icon"><?= icon('plus') ?></span>
            </button>
            <div class="accordion__panel">
              <div class="accordion__inner">
                <div class="accordion__content">
                  <?php foreach ($product['description'] as $para): ?><p><?= e($para) ?></p><?php endforeach; ?>
                </div>
              </div>
            </div>
          </div>

          <div class="accordion__item">
            <button class="accordion__btn" type="button" data-accordion-btn aria-expanded="false">
              <span>How to use it</span>
              <span class="accordion__icon"><?= icon('plus') ?></span>
            </button>
            <div class="accordion__panel">
              <div class="accordion__inner">
                <div class="accordion__content">
                  <ul>
                    <?php foreach ($product['how_to_use'] as $step): ?><li><?= e($step) ?></li><?php endforeach; ?>
                  </ul>
                  <?php if (!empty($product['is_bundle'])): ?><p class="small">Use each supplement in the order it appears above — or mix and match to suit your own rhythm.</p><?php endif; ?>
                </div>
              </div>
            </div>
          </div>

          <div class="accordion__item">
            <button class="accordion__btn" type="button" data-accordion-btn aria-expanded="false">
              <span>Ingredients &amp; allergens</span>
              <span class="accordion__icon"><?= icon('plus') ?></span>
            </button>
            <div class="accordion__panel">
              <div class="accordion__inner">
                <div class="accordion__content">
                  <p><strong>Ingredients:</strong> <?= e($product['ingredients']) ?></p>
                  <p class="small"><strong>Allergen note:</strong> <?= e($product['allergens']) ?></p>
                </div>
              </div>
            </div>
          </div>

          <div class="accordion__item">
            <button class="accordion__btn" type="button" data-accordion-btn aria-expanded="false">
              <span>Important information</span>
              <span class="accordion__icon"><?= icon('plus') ?></span>
            </button>
            <div class="accordion__panel">
              <div class="accordion__inner">
                <div class="accordion__content">
                  <p><?= e($product['important']) ?></p>
                  <p class="small">This product is a cosmetic or food supplement, not a medicine. If you are unsure whether it suits you, speak with your doctor or pharmacist first.</p>
                </div>
              </div>
            </div>
          </div>

          <?php if (!empty($product['faqs'])): ?>
            <div class="accordion__item">
              <button class="accordion__btn" type="button" data-accordion-btn aria-expanded="false">
                <span>Questions about this supplement</span>
                <span class="accordion__icon"><?= icon('plus') ?></span>
              </button>
              <div class="accordion__panel">
                <div class="accordion__inner">
                  <div class="accordion__content">
                    <?php foreach ($product['faqs'] as $faq): ?>
                      <div class="faq-qa">
                        <strong><?= e($faq['q']) ?></strong>
                        <span><?= e($faq['a']) ?></span>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Reviews -->
<section class="section section--soft" id="reviews" aria-labelledby="reviewsTitle">
  <div class="container">
    <div class="section-head">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow">Community notes</p>
        <h2 id="reviewsTitle">What people are <em>saying.</em></h2>
      </div>
      <a class="btn btn--outline btn--sm" href="<?= e(whatsapp_link('Hi riahgh! I have a question about ' . $product['name'] . '.')) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-xs') ?> Ask a question</a>
    </div>
    <div class="product-reviews">
      <aside class="reviews-summary reveal" data-reveal>
        <div class="reviews-summary__score"><?= e(number_format((float) $product['rating'], 1)) ?></div>
        <?= stars((float) $product['rating'], 'stars stars--lg') ?>
        <p>Based on <?= (int) $product['review_count'] ?> reviews</p>
        <div class="reviews-summary__bar" aria-hidden="true"><span style="width:<?= (int) round(((float) $product['rating'] / 5) * 100) ?>%"></span></div>
        <small>Based on verified customer reviews.</small>
        <p style="margin-top:12px"><a class="text-link" href="<?= e(base_url('reviews.php')) ?>">Read all customer reviews <?= icon('arrow-right', 'icon-xs') ?></a></p>
      </aside>
      <div class="review-grid">
        <?php foreach ($product['reviews'] as $i => $review): ?>
          <?php render_partial('review-card', ['review' => $review, 'reviewReveal' => true, 'reviewDelay' => $i * 70]); ?>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Leave a review (name + rating + optional photo) -->
    <div class="review-form-card" id="write-review">
      <div class="review-form-card__head">
        <h3>Leave a review</h3>
        <p>Tried <?= e($product['short_name'] ?? $product['name']) ?>? Add your name, rating, review and an optional photo.</p>
      </div>
      <?php if ($reviewError !== ''): ?>
        <div class="flash flash--error" role="alert" style="margin-bottom:14px">
          <?= icon('info') ?>
          <div><?= e($reviewError) ?></div>
        </div>
      <?php endif; ?>
      <form method="post" action="<?= e(product_url($product)) ?>#write-review" class="review-form" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_review">
        <div class="hp" aria-hidden="true" style="position:absolute;left:-9999px">
          <label for="revWebsite">Website</label>
          <input id="revWebsite" type="text" name="website" tabindex="-1" autocomplete="off">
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
          <textarea id="reviewBody" name="review_body" rows="3" maxlength="1000" placeholder="Share your experience…" required><?= e($reviewOld['body']) ?></textarea>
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

<?php if (!empty($related)): ?>
<section class="section" aria-labelledby="relatedTitle">
  <div class="container">
    <div class="section-head">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow">Pairs well with</p>
        <h2 id="relatedTitle">Complete <em>your routine.</em></h2>
      </div>
      <a class="text-link reveal" data-reveal href="<?= e(base_url('shop.php')) ?>">Shop all supplements <?= icon('arrow-right', 'icon-xs') ?></a>
    </div>
    <div class="product-grid product-grid--3">
      <?php foreach ($related as $i => $rel): ?>
        <?php render_partial('product-card', ['product' => $rel, 'cardIndex' => $i]); ?>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<?php render_partial('footer'); ?>
