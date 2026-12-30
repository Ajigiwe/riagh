<?php
$flashes = get_flashes();
$year    = date('Y');
$footerCollections = $collections;
$footerTagline = trim((string) ($site['tagline'] ?? ''));
if ($footerTagline === '') {
    $footerTagline = 'Where wellness meets confidence';
}
$footerLocation = trim((string) ($site['contact']['location'] ?? ''));
if ($footerLocation === '') {
    $footerLocation = 'Accra, Ghana';
}
?>
</main>
<footer class="site-footer" id="siteFooter">
  <div class="container">
    <div class="footer__top">
      <div class="footer__brand">
        <a class="brand brand--footer" href="<?= e(base_url('index.php')) ?>" aria-label="Riah Essentials — home">
          <img class="brand__logo brand__logo--footer" src="<?= e(asset('assets/img/logo-light.png')) ?>" alt="Riah Essentials" width="1150" height="654">
        </a>
        <p class="footer__tagline"><?= e($footerTagline) ?></p>
        <p class="footer__blurb">Thoughtfully crafted women’s wellness essentials designed to support your gut health, energy, skin and feminine wellbeing. Made in Accra in small batches, with carefully selected ingredients and your wellbeing at heart.</p>
        <div class="footer__socials">
          <a href="<?= e($site['contact']['instagram']) ?>" target="_blank" rel="noopener" aria-label="riahgh on Instagram"><?= icon('instagram') ?></a>
          <a href="<?= e($site['contact']['tiktok']) ?>" target="_blank" rel="noopener" aria-label="riahgh on TikTok"><?= icon('tiktok') ?></a>
          <a href="<?= e($site['contact']['facebook']) ?>" target="_blank" rel="noopener" aria-label="riahgh on Facebook"><?= icon('facebook') ?></a>
          <a href="<?= e(whatsapp_link('Hi riahgh! I have a question.')) ?>" target="_blank" rel="noopener" aria-label="riahgh on WhatsApp"><?= icon('whatsapp') ?></a>
        </div>
      </div>

      <div class="footer__col">
        <h3 class="footer__heading">Shop</h3>
        <ul class="footer__links">
          <li><a href="<?= e(base_url('shop.php')) ?>">All supplements</a></li>
          <?php foreach ($footerCollections as $col): ?>
            <li><a href="<?= e(collection_url($col['slug'])) ?>"><?= e($col['name']) ?></a></li>
          <?php endforeach; ?>
          <li><a href="<?= e(base_url('reviews.php')) ?>">Customer reviews</a></li>
        </ul>
      </div>

      <div class="footer__col footer__col--studio">
        <h3 class="footer__heading">The Studio</h3>
        <ul class="footer__contact">
          <li><?= icon('pin', 'icon-xs') ?><span><?= e($footerLocation) ?></span></li>
          <li><?= icon('mail', 'icon-xs') ?><a href="mailto:<?= e($site['contact']['email']) ?>"><?= e($site['contact']['email']) ?></a></li>
          <li><?= icon('whatsapp', 'icon-xs') ?><a href="<?= e(whatsapp_link('Hi riahgh! I have a question.')) ?>" target="_blank" rel="noopener"><?= e($site['contact']['whatsapp_display']) ?></a></li>
          <li><?= icon('clock', 'icon-xs') ?><span><?= e($site['contact']['hours']) ?></span></li>
        </ul>
      </div>
    </div>

    <div class="footer__bottom">
      <p>© <?= e((string) $year) ?> riahgh. All rights reserved. Made with care in Accra.</p>
      <p class="footer__bottom-links">
        <a href="<?= e(base_url('policies.php#privacy')) ?>">Privacy</a>
        <span aria-hidden="true">·</span>
        <a href="<?= e(base_url('policies.php#terms')) ?>">Terms</a>
        <span aria-hidden="true">·</span>
        <span>Prices in GH₵</span>
      </p>
    </div>
  </div>
</footer>

<!-- Floating helpers -->
<button class="to-top" type="button" data-to-top aria-label="Back to top"><?= icon('arrow-up') ?><span>Top</span></button>
<a class="whatsapp-float" href="<?= e(whatsapp_link('Hi riahgh! I’d love some help choosing a supplement.')) ?>" target="_blank" rel="noopener" aria-label="Chat with riahgh on WhatsApp">
  <?= icon('whatsapp') ?>
  <span class="whatsapp-float__label">Need a hand?</span>
</a>

<!-- Shared overlay + drawers -->
<div class="scrim" id="scrim" data-scrim aria-hidden="true"></div>
<?php render_partial('search-overlay'); ?>
<?php render_partial('welcome-popup'); ?>
<?php if (promo_is_announced() && !empty($site['promo_popup']) && is_array($site['promo_popup'])): ?>
  <?php render_partial('welcome-popup', ['popupCfg' => $site['promo_popup']]); ?>
<?php endif; ?>

<!-- Toasts -->
<div class="toast-stack" id="toastStack" aria-live="polite" aria-atomic="false"></div>

<script type="application/json" id="searchIndex"><?= json_encode(search_index(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="application/json" id="flashData"><?= json_encode($flashes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script>
  window.RIAGH = {
    base: <?= json_encode(base_url('')) ?>,
    csrf: <?= json_encode(csrf_token()) ?>,
    dispatchFee: <?= json_encode(dispatch_fee()) ?>,
    delivery: <?= json_encode(delivery_options(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>,
    accraRegions: <?= json_encode(accra_regions(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>
  };
</script>
</body>
</html>
