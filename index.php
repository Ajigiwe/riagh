<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$stats    = catalogue_stats();
$featured = featured_products(4);
$core     = product_by_slug('detox-30-days') ?? product_by_slug('moringa-glow-daily-greens');
$core7    = product_by_slug('detox-7-days');
$moringa  = product_by_slug('moringa-glow-daily-greens');
$bundles  = products_in_collection('bundles');
$values   = [
    'Gut-first formulas',
    'Ghana-grown botanicals',
    'Small batches, always fresh',
    'No harsh fillers',
    'Feminine care with intention',
    'Made for your whole self',
];

// Pick one glowing review from each product, then top up to eight.
$reviewPool = [];
foreach ($products as $p) {
    foreach ($p['reviews'] as $r) {
        if ((int) $r['rating'] === 5) {
            $reviewPool[] = ['review' => $r, 'product' => $p];
            break;
        }
    }
}
foreach ($products as $p) {
    foreach ($p['reviews'] as $r) {
        if ((int) $r['rating'] === 5 && count($reviewPool) < 8) {
            $exists = false;
            foreach ($reviewPool as $poolItem) {
                if ($poolItem['product']['slug'] === $p['slug'] && $poolItem['review']['title'] === $r['title']) {
                    $exists = true;
                }
            }
            if (!$exists) {
                $reviewPool[] = ['review' => $r, 'product' => $p];
            }
        }
    }
}
$reviewPool = array_slice($reviewPool, 0, 8);

$pageTitle       = 'riagh — Rooted in Ghana. Made for your whole self.';
$pageDescription = 'riagh is a small-batch Ghanaian women’s supplement shop blending daily gut, energy, skin and feminine wellness formulas in Accra. Free delivery on orders over GH₵500.';
$pageKey         = 'home';
$bodyClass       = 'page-home';
render_partial('header');
?>

<!-- ============================== HERO SLIDER ============================== -->
<?php
$heroSlides = array_values(array_filter(
    (array) ($hero['slides'] ?? []),
    static fn(array $s): bool => !empty($s['enabled']) && trim((string) ($s['image'] ?? '')) !== ''
));
if (empty($heroSlides)) {
    $heroSlides[] = [
        'eyebrow' => '',
        'headline' => 'Wellness, rooted in',
        'accent' => 'who you are.',
        'lead' => 'Daily supplements crafted for women’s health — blended in Accra.',
        'cta_label' => 'Shop bestsellers',
        'cta_url' => '#bestsellers',
        'secondary_label' => 'Meet Rita, our founder',
        'secondary_url' => 'story.php',
        'image' => 'assets/img/photos/hero.jpg',
        'alt' => 'Ria Essentialsgh wellness portrait',
    ];
}
$heroAutoplay  = !empty($hero['autoplay']) && count($heroSlides) > 1;
$heroInterval  = max(3, min(20, (int) ($hero['interval_seconds'] ?? 6)));
$resolveHeroUrl = static function (string $raw): string {
    $raw = trim($raw);
    if ($raw === '') return base_url('shop.php');
    if (str_starts_with($raw, '#') || preg_match('#^https?://#i', $raw)) return $raw;
    return base_url($raw);
};
?>
<section
  class="hero hero--slider"
  aria-roledescription="carousel"
  aria-label="Featured supplements"
  data-hero-slider
  data-autoplay="<?= $heroAutoplay ? '1' : '0' ?>"
  data-interval="<?= $heroInterval ?>"
>
  <div class="hero-slider__viewport">
    <?php foreach ($heroSlides as $i => $slide):
        $isActive = $i === 0;
        $ctaRaw   = (string) ($slide['cta_url'] ?? '');
        $secRaw   = (string) ($slide['secondary_url'] ?? '');
        $ctaExt   = (bool) preg_match('#^https?://#i', $ctaRaw);
        $secExt   = (bool) preg_match('#^https?://#i', $secRaw);
        $hTag     = $isActive ? 'h1' : 'h2';
        ?>
      <article
        class="hero-slide<?= $isActive ? ' is-active' : '' ?>"
        data-hero-slide="<?= $i ?>"
        aria-hidden="<?= $isActive ? 'false' : 'true' ?>"
      >
        <div class="container hero__grid">
          <div class="hero__copy">
            <?php if (trim((string) ($slide['eyebrow'] ?? '')) !== ''): ?>
              <p class="eyebrow"><?= e((string) $slide['eyebrow']) ?></p>
            <?php endif; ?>
            <<?= $hTag ?> class="hero-slide__title"<?= $isActive ? ' id="heroTitle"' : '' ?>>
              <?= e((string) ($slide['headline'] ?? '')) ?>
              <?php if (trim((string) ($slide['accent'] ?? '')) !== ''): ?>
                <em><?= e((string) $slide['accent']) ?></em>
              <?php endif; ?>
            </<?= $hTag ?>>
            <?php if (trim((string) ($slide['lead'] ?? '')) !== ''): ?>
              <p class="hero__lead"><?= e((string) $slide['lead']) ?></p>
            <?php endif; ?>
            <div class="hero__ctas">
              <?php if (trim((string) ($slide['cta_label'] ?? '')) !== ''): ?>
                <a class="btn btn--primary btn--lg" href="<?= e($resolveHeroUrl($ctaRaw)) ?>"<?= $ctaExt ? ' target="_blank" rel="noopener"' : '' ?>>
                  <?= e((string) $slide['cta_label']) ?> <?= icon('arrow-right', 'icon-xs') ?>
                </a>
              <?php endif; ?>
              <?php if (trim((string) ($slide['secondary_label'] ?? '')) !== ''): ?>
                <a class="btn btn--outline btn--lg" href="<?= e($resolveHeroUrl($secRaw)) ?>"<?= $secExt ? ' target="_blank" rel="noopener"' : '' ?>>
                  <?= e((string) $slide['secondary_label']) ?>
                </a>
              <?php endif; ?>
            </div>
            <?php if ($i === 0): ?>
              <div class="hero__proof">
                <div class="hero__rating">
                  <strong><?= e(number_format((float) $stats['average'], 1)) ?></strong>
                  <div>
                    <?= stars((float) $stats['average']) ?>
                    <small>from <?= (int) $stats['reviews'] ?> community reviews</small>
                  </div>
                </div>
              </div>
            <?php endif; ?>
          </div>

          <div class="hero__visual">
            <span class="hero__blob" aria-hidden="true"></span>
            <div class="hero__arch">
              <img
                src="<?= e(base_url((string) $slide['image'])) ?>"
                alt="<?= e((string) ($slide['alt'] ?? '')) ?>"
                width="900"
                height="1200"
                <?= $isActive ? 'fetchpriority="high"' : 'loading="lazy"' ?>
                style="width:100%;height:100%;object-fit:cover;object-position:center top"
              >
            </div>
            <span class="hero__leaf" aria-hidden="true"><?= icon('leaf') ?></span>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>

  <?php if (count($heroSlides) > 1): ?>
    <div class="container hero-slider__controls">
      <div class="hero-slider__dots" role="tablist" aria-label="Choose slide">
        <?php foreach ($heroSlides as $i => $slide): ?>
          <button
            class="hero-slider__dot<?= $i === 0 ? ' is-active' : '' ?>"
            type="button"
            role="tab"
            aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"
            aria-label="Go to slide <?= $i + 1 ?>"
            data-hero-dot="<?= $i ?>"
          ></button>
        <?php endforeach; ?>
      </div>
      <div class="hero-slider__arrows">
        <button class="hero-slider__arrow" type="button" data-hero-prev aria-label="Previous slide"><?= icon('arrow-left', 'icon-sm') ?></button>
        <button class="hero-slider__arrow" type="button" data-hero-next aria-label="Next slide"><?= icon('arrow-right', 'icon-sm') ?></button>
      </div>
    </div>
  <?php endif; ?>
</section>

<!-- ============================== FEATURED ============================== -->
<section class="section" id="bestsellers" aria-labelledby="featuredTitle">
  <div class="container">
    <div class="section-head">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow">The shelf favourites</p>
        <h2 id="featuredTitle">The ones everyone <em>comes back for.</em></h2>
      </div>
      <a class="text-link reveal" data-reveal href="<?= e(base_url('shop.php')) ?>" style="--reveal-delay:120ms">Shop all supplements <?= icon('arrow-right', 'icon-xs') ?></a>
    </div>
    <div class="product-grid">
      <?php foreach ($featured as $i => $product): ?>
        <?php render_partial('product-card', ['product' => $product, 'cardIndex' => $i]); ?>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ============================== FOUNDER NOTE ============================== -->
<section class="section section--soft" aria-labelledby="founderTitle">
  <div class="container founder">
    <div class="founder__media reveal reveal--left" data-reveal>
      <div class="founder__frame">
        <img src="<?= e(base_url('assets/img/art/founder.svg')) ?>" alt="Illustrated portrait of Rita Asmah, founder of riagh, in a sand-coloured arch" width="900" height="1080" loading="lazy">
      </div>
      <div class="founder__badge">
        <span class="founder__badge-icon"><?= icon('heart') ?></span>
        <span>
          <strong>Rita Asmah</strong>
          <small>Founder, Accra</small>
        </span>
      </div>
    </div>
    <div class="founder__content reveal reveal--right" data-reveal style="--reveal-delay:120ms">
      <p class="eyebrow">A note from our founder</p>
      <p class="founder__quote">“I wanted products that felt like they belonged on my own shelf — honest, gentle, and unapologetically Ghanaian.”</p>
      <div class="founder__copy">
        <p>riagh began at Rita Asmah’s kitchen table in Accra, with a blender, a notebook and a simple question: why should looking after your whole self mean choosing between what works and what feels like home?</p>
        <p>So she started with one daily supplement — Moringa Glow, built around moringa grown in Ghana’s Eastern Region — and grew the range slowly, one considered formula at a time. Every batch is still blended in small quantities, sealed by hand and checked before it leaves the studio.</p>
      </div>
      <div class="founder__sign">
        <span class="founder__sign-name">Rita Asmah</span>
        <small>Founder &amp; formulator<br>riagh · Accra</small>
      </div>
      <p style="margin-top:22px"><a class="text-link" href="<?= e(base_url('story.php')) ?>">Read the riagh story <?= icon('arrow-right', 'icon-xs') ?></a></p>
    </div>
  </div>
</section>

<!-- ============================== FIND YOUR RITUAL (TABS) ============================== -->
<section class="section" aria-labelledby="ritualTitle">
  <div class="container">
    <div class="section-head section-head--center">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow eyebrow--plain">Find your supplement</p>
        <h2 id="ritualTitle">Start where your body <em>is asking.</em></h2>
        <p class="lead" style="margin-top:10px">Four small collections, one idea: care that meets you where you are — inside and out.</p>
      </div>
    </div>

    <div data-tabs>
      <div class="tab-list" role="tablist" aria-label="Shop by collection">
        <?php foreach ($collections as $i => $col):
            $tabIcon = $col['slug'] === 'wellness' ? 'sun' : ($col['slug'] === 'skin' ? 'droplet' : ($col['slug'] === 'feminine' ? 'heart' : 'gift')); ?>
          <button class="tab-btn<?= $i === 0 ? ' is-active' : '' ?>" type="button" role="tab" id="tab-<?= e($col['slug']) ?>" aria-controls="panel-<?= e($col['slug']) ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" data-tab="<?= e($col['slug']) ?>">
            <?= icon($tabIcon) ?><?= e($col['name']) ?>
          </button>
        <?php endforeach; ?>
      </div>

      <div class="ritual-panels">
        <?php foreach ($collections as $i => $col):
            $colProducts = products_in_collection($col['slug']); ?>
          <div class="ritual-panel<?= $i === 0 ? ' is-active' : '' ?>" role="tabpanel" id="panel-<?= e($col['slug']) ?>" aria-labelledby="tab-<?= e($col['slug']) ?>" data-panel="<?= e($col['slug']) ?>">
            <div class="ritual-panel__media">
              <img src="<?= e(base_url($col['image'])) ?>" alt="<?= e($col['name']) ?> collection illustration" width="900" height="700" loading="lazy">
              <span class="ritual-panel__num">0<?= $i + 1 ?> · <?= e($col['eyebrow']) ?></span>
            </div>
            <div class="ritual-panel__body">
              <p class="eyebrow"><?= e($col['tagline']) ?></p>
              <h3><?= e($col['name']) ?></h3>
              <p><?= e($col['description']) ?></p>
              <div class="ritual-panel__products">
                <?php foreach ($colProducts as $cp): ?>
                  <a href="<?= e(product_url($cp)) ?>">
                    <span><?= icon('leaf', 'icon-xs') ?><?= e($cp['name']) ?></span>
                    <strong><?= e(money((float) $cp['price'])) ?></strong>
                  </a>
                <?php endforeach; ?>
              </div>
              <a class="btn btn--primary" href="<?= e(collection_url($col['slug'])) ?>">Explore <?= e($col['name']) ?> <?= icon('arrow-right', 'icon-xs') ?></a>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<!-- ============================== CORE PRODUCT SPOTLIGHT ============================== -->
<section class="section section--olive spotlight" id="detox" aria-labelledby="spotlightTitle">
  <div class="container spotlight__grid">
    <div class="spotlight__visual reveal reveal--left" data-reveal>
      <div class="spotlight__frame">
        <img src="<?= e(base_url($core['images'][0]['src'])) ?>" alt="<?= e($core['images'][0]['alt']) ?>" width="900" height="1100" loading="lazy" style="width:100%;height:100%;object-fit:cover">
      </div>
      <?php if (!empty($core['images'][1]['src'])): ?>
        <div class="spotlight__inset" aria-hidden="true">
          <img src="<?= e(base_url($core['images'][1]['src'])) ?>" alt="" width="360" height="440" loading="lazy">
        </div>
      <?php endif; ?>
      <div class="spotlight__stamp" aria-hidden="true">
        <span><strong>30</strong><small>days</small></span>
      </div>
    </div>
    <div class="spotlight__body reveal reveal--right" data-reveal style="--reveal-delay:100ms">
      <p class="eyebrow eyebrow--light">Our core product · 100% natural organic</p>
      <h2 id="spotlightTitle">Detox 30 Days, <em>restore, balance &amp; feel light.</em></h2>
      <p><?= e($core['short_description']) ?></p>
      <ul class="spotlight__list">
        <?php foreach ($core['benefits'] as $benefit): ?>
          <li><?= icon('check') ?><span><?= e($benefit) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <div class="spotlight__buy">
        <div class="spotlight__price">
          <strong><?= e(money((float) $core['price'])) ?></strong>
          <small><?= e($core['size']) ?></small>
        </div>
        <form class="spotlight__form" method="post" action="<?= e(base_url('cart.php')) ?>" data-add-form>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="slug" value="<?= e($core['slug']) ?>">
          <input type="hidden" name="return" value="index.php#detox">
          <div class="qty" data-qty data-min="1" data-max="20">
            <button class="qty__btn" type="button" data-qty-btn="-1" aria-label="Decrease quantity"><?= icon('minus', 'icon-xs') ?></button>
            <label class="sr-only" for="spotQty">Quantity</label>
            <input id="spotQty" type="number" name="qty" value="1" min="1" max="20" inputmode="numeric">
            <button class="qty__btn" type="button" data-qty-btn="1" aria-label="Increase quantity"><?= icon('plus', 'icon-xs') ?></button>
          </div>
          <button class="btn btn--light" type="submit"><?= icon('bag', 'icon-xs') ?> Add to bag</button>
        </form>
      </div>
      <div class="spotlight__stats">
        <div class="spotlight__stat"><strong><?= e(number_format((float) $core['rating'], 1)) ?> ★</strong><span>average rating</span></div>
        <div class="spotlight__stat"><strong><?= (int) $core['review_count'] ?></strong><span>happy customers</span></div>
        <div class="spotlight__stat"><strong>100%</strong><span>natural &amp; organic</span></div>
      </div>
      <p style="margin-top:22px;display:flex;flex-wrap:wrap;gap:14px 24px;align-items:center">
        <a class="text-link" style="color:var(--ivory)" href="<?= e(product_url($core)) ?>">View 30-day details <?= icon('arrow-right', 'icon-xs') ?></a>
        <?php if ($core7): ?>
          <a class="text-link" style="color:var(--olive-200)" href="<?= e(product_url($core7)) ?>">Also in 7-day starter (<?= e(money((float) $core7['price'])) ?>) <?= icon('arrow-right', 'icon-xs') ?></a>
        <?php endif; ?>
      </p>
    </div>
  </div>
</section>

<!-- ============================== BUNDLES ============================== -->
<section class="section section--soft" aria-labelledby="bundlesTitle">
  <div class="container">
    <div class="section-head section-head--center">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow eyebrow--plain">Bundles &amp; gifts</p>
        <h2 id="bundlesTitle">Better together, <em>wrapped with care.</em></h2>
        <p class="lead" style="margin-top:10px">Our best-loved women’s supplements paired up and priced a little kinder — made to build lasting daily habits.</p>
      </div>
    </div>
    <div class="bundle-grid">
      <?php foreach ($bundles as $i => $bundle):
          $saving = (float) ($bundle['compare_at_price'] ?? 0) - (float) $bundle['price']; ?>
        <article class="bundle-card reveal" data-reveal style="--reveal-delay:<?= $i * 110 ?>ms">
          <a class="bundle-card__media" href="<?= e(product_url($bundle)) ?>">
            <img src="<?= e(base_url($bundle['images'][0]['src'])) ?>" alt="<?= e($bundle['images'][0]['alt']) ?>" width="900" height="1100" loading="lazy">
            <?php if ($saving > 0): ?><span class="badge">Save <?= e(money($saving)) ?></span><?php endif; ?>
          </a>
          <div class="bundle-card__body">
            <p class="bundle-card__eyebrow"><?= e($bundle['subtitle']) ?></p>
            <h3 class="bundle-card__title"><?= e($bundle['name']) ?></h3>
            <p class="bundle-card__sub"><?= e($bundle['short_description']) ?></p>
            <ul class="bundle-includes">
              <?php foreach ($bundle['includes'] as $item): ?>
                <li><?= icon('check') ?><span><strong><?= e($item['name']) ?></strong> <small>· <?= e($item['size']) ?></small></span></li>
              <?php endforeach; ?>
            </ul>
            <div class="bundle-card__foot">
              <div class="bundle-card__price">
                <strong><?= e(money((float) $bundle['price'])) ?></strong>
                <?php if (!empty($bundle['compare_at_price'])): ?><s><?= e(money((float) $bundle['compare_at_price'])) ?></s><?php endif; ?>
                <?php if ($saving > 0): ?><em>Save <?= e(money($saving)) ?></em><?php endif; ?>
              </div>
              <div class="bundle-card__actions">
                <form method="post" action="<?= e(base_url('cart.php')) ?>" data-add-form>
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="add">
                  <input type="hidden" name="slug" value="<?= e($bundle['slug']) ?>">
                  <input type="hidden" name="qty" value="1">
                  <input type="hidden" name="return" value="index.php#bundlesTitle">
                  <button class="btn btn--primary btn--sm" type="submit"><?= icon('plus', 'icon-xs') ?> Add bundle</button>
                </form>
                <a class="btn btn--outline btn--sm" href="<?= e(product_url($bundle)) ?>">View bundle</a>
              </div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ============================== PROMISE ============================== -->
<section class="section" aria-labelledby="promiseTitle">
  <div class="container">
    <div class="section-head section-head--center">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow eyebrow--plain">The riagh promise</p>
        <h2 id="promiseTitle">Small house, <em>high standards.</em></h2>
      </div>
    </div>
    <div class="promise-grid">
      <?php
      $promises = [
          ['icon' => 'leaf', 'title' => 'Blended in Accra', 'text' => 'Every batch is weighed, mixed and sealed by hand in our Osu studio — never mass-produced, never sitting in a warehouse for months.'],
          ['icon' => 'droplet', 'title' => 'Food-first formulas', 'text' => 'Moringa, ginger, baobab, shea and hibiscus lead the label. We keep fillers, harsh sulphates and synthetic dyes out of your ritual.'],
          ['icon' => 'truck', 'title' => 'Delivered with care', 'text' => 'Free delivery on orders over ' . money((float) $site['shipping']['free_threshold']) . '. Accra & Tema riders in 24–48 hours, nationwide couriers in 2–4 working days.'],
          ['icon' => 'shield', 'title' => 'Gentle by design', 'text' => 'Fragrance-light, pH-minded and tested on willing friends and family — never on animals. Patch-test first if your skin is easily upset.'],
      ];
      foreach ($promises as $i => $promise): ?>
        <article class="promise-card reveal" data-reveal style="--reveal-delay:<?= $i * 90 ?>ms">
          <span class="promise-card__num" aria-hidden="true">0<?= $i + 1 ?></span>
          <span class="promise-card__icon"><?= icon($promise['icon']) ?></span>
          <h3><?= e($promise['title']) ?></h3>
          <p><?= e($promise['text']) ?></p>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ============================== REVIEWS SLIDER ============================== -->
<section class="section section--soft reviews" aria-labelledby="reviewsTitle">
  <div class="container" data-slider>
    <div class="reviews__head">
      <div class="reviews__head-copy reveal" data-reveal>
        <p class="eyebrow">Kind words</p>
        <h2 id="reviewsTitle">Loved in Accra. <em>And well beyond.</em></h2>
      </div>
      <div class="reviews__score reveal" data-reveal>
        <strong><?= e(number_format((float) $stats['average'], 1)) ?></strong>
        <div>
          <?= stars((float) $stats['average'], 'stars stars--lg') ?>
          <small>from <?= (int) $stats['reviews'] ?> reviews across <?= (int) $stats['products'] ?> rituals</small>
        </div>
        <div class="slider__nav" style="margin-left:12px">
          <button class="slider__btn" type="button" data-slider-prev aria-label="Previous reviews"><?= icon('arrow-left', 'icon-sm') ?></button>
          <button class="slider__btn" type="button" data-slider-next aria-label="Next reviews"><?= icon('arrow-right', 'icon-sm') ?></button>
        </div>
      </div>
    </div>

    <div class="slider__track" data-slider-track tabindex="0" aria-label="Customer reviews">
      <?php foreach ($reviewPool as $entry):
          $r = $entry['review'];
          $rp = $entry['product'];
          $words = preg_split('/\s+/', trim((string) $r['name'])) ?: [];
          $initials = strtoupper(substr($words[0] ?? 'R', 0, 1) . substr($words[1] ?? '', 0, 1)); ?>
        <article class="review-card">
          <div class="review-card__top">
            <?= stars((float) $r['rating']) ?>
            <span class="review-card__quote" aria-hidden="true"><?= icon('quote') ?></span>
          </div>
          <h3 class="review-card__title"><?= e($r['title']) ?></h3>
          <p class="review-card__body">“<?= e($r['body']) ?>”</p>
          <div class="review-card__author">
            <span class="review-card__avatar" aria-hidden="true"><?= e($initials) ?></span>
            <span>
              <strong><?= e($r['name']) ?></strong>
              <small><?= e($r['location']) ?> · Verified buyer</small>
            </span>
            <a class="review-card__product" href="<?= e(product_url($rp)) ?>"><?= e($rp['short_name']) ?></a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ============================== NEWSLETTER ============================== -->
<section class="section section--tight">
  <div class="container">
    <div class="newsletter reveal reveal--scale" data-reveal>
      <div class="newsletter__copy">
        <p class="eyebrow">The Sunday note</p>
        <h2>A little calm, <em>once a month.</em></h2>
        <p>Women’s wellness tips, ingredient guides and first access to small-batch supplement drops — written by Rita, never more than once a month.</p>
      </div>
      <form class="newsletter__form" data-newsletter novalidate>
        <div class="newsletter__row">
          <label class="sr-only" for="newsletterEmail">Email address</label>
          <input id="newsletterEmail" name="email" type="email" placeholder="you@email.com" autocomplete="email" required>
          <button class="btn btn--primary" type="submit">Join the list <?= icon('arrow-right', 'icon-xs') ?></button>
        </div>
        <p class="newsletter__note">By joining you agree to our privacy policy. Unsubscribe anytime.</p>
        <div class="newsletter__done" role="status"><?= icon('check') ?><span><strong>You’re on the list!</strong> Welcome to the riagh circle.</span></div>
      </form>
    </div>
  </div>
</section>

<?php render_partial('footer'); ?>
