<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$totalStockists = 0;
foreach ($stockists as $region) {
    $totalStockists += count($region['stockists']);
}
$slugify = static fn(string $text): string => trim(strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $text)), '-');

$pageTitle       = 'Where to Buy — riahgh stockists across Ghana';
$pageDescription = 'Find riahgh gut, skin and feminine care supplements at stockists across Ghana, or order online for delivery nationwide.';
$pageKey         = 'where';
$bodyClass       = 'page-where';
render_partial('header');
?>

<section class="page-hero">
  <span class="page-hero__art" aria-hidden="true"></span>
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <span aria-current="page">Where to Buy</span>
    </nav>
    <div class="page-hero__inner">
      <p class="eyebrow">Where to buy</p>
      <h1>Find riahgh <em>near you.</em></h1>
      <p class="page-hero__lead">Prefer to shop in person? Our supplements are on the shelves of independent beauty bars, wellness stores and concept shops in <?= count($stockists) ?> regions across Ghana — with more stockists joining every season.</p>
      <div class="page-hero__actions">
        <span class="tag"><?= icon('pin', 'icon-xs') ?> <?= (int) $totalStockists ?> stockists</span>
        <span class="tag"><?= icon('leaf', 'icon-xs') ?> <?= count($stockists) ?> regions</span>
        <span class="tag"><?= icon('truck', 'icon-xs') ?> Online delivery nationwide</span>
      </div>
    </div>
  </div>
</section>

<section class="section section--flush-top" style="padding-top:clamp(22px,3vw,34px)" aria-label="Stockists">
  <div class="container">
    <div class="region-filter" data-region-filter role="group" aria-label="Filter stockists by region">
      <button class="chip is-active" type="button" data-region-btn="all" aria-pressed="true">All regions <small style="opacity:.65"><?= (int) $totalStockists ?></small></button>
      <?php foreach ($stockists as $region): ?>
        <button class="chip" type="button" data-region-btn="<?= e($slugify($region['region'])) ?>" aria-pressed="false"><?= e($region['region']) ?> <small style="opacity:.65"><?= count($region['stockists']) ?></small></button>
      <?php endforeach; ?>
    </div>

    <?php foreach ($stockists as $region): ?>
      <div class="region-block" data-region="<?= e($slugify($region['region'])) ?>">
        <div class="region-block__head">
          <h2><?= e($region['region']) ?></h2>
          <span><?= count($region['stockists']) ?> <?= count($region['stockists']) === 1 ? 'stockist' : 'stockists' ?></span>
        </div>
        <div class="stockist-grid">
          <?php foreach ($region['stockists'] as $stockist): ?>
            <article class="stockist-card">
              <div class="stockist-card__top">
                <h3><?= e($stockist['name']) ?></h3>
                <span class="tag"><?= e($stockist['tag']) ?></span>
              </div>
              <p class="stockist-card__area"><?= icon('pin') ?><span><?= e($stockist['area']) ?></span></p>
              <div class="stockist-card__foot">
                <small>Call to confirm stock</small>
                <a class="btn btn--outline btn--sm" href="<?= e(whatsapp_link('Hello ' . $stockist['name'] . '! I’m looking for riahgh products — could you let me know what you have in stock?', (string) $stockist['whatsapp'])) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-xs') ?> Message store</a>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>

    <div class="buy-cta reveal" data-reveal>
      <div>
        <h2>Rather shop from your sofa?</h2>
        <p>Our full range is available right here with delivery across Ghana — local delivery within Greater Accra from <?= e(money(accra_delivery_fee('accra'))) ?>, or transport station dispatch outside Greater Accra where the delivery fee to your location is agreed separately with the driver — or collect free from our Osu studio.</p>
      </div>
      <div class="buy-cta__actions">
        <a class="btn btn--light" href="<?= e(base_url('shop.php')) ?>">Shop online <?= icon('arrow-right', 'icon-xs') ?></a>
        <a class="btn btn--outline" style="border-color:rgba(246,241,230,.4);color:var(--ivory)" href="<?= e(base_url('wholesale.php')) ?>">Become a stockist</a>
      </div>
    </div>
  </div>
</section>

<?php render_partial('footer'); ?>
