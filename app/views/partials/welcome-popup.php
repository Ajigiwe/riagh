<?php
/**
 * Popup message (managed from /admin/popup.php or supplied as $popupCfg).
 */
$cfg = is_array($popupCfg ?? null) ? $popupCfg : (is_array($popup ?? null) ? $popup : []);
if (empty($cfg['enabled']) || trim((string) ($cfg['title'] ?? '')) === '') {
    return;
}
if (!empty($cfg['promo_only']) && !promo_is_announced()) {
    return;
}

$pId       = (string) ($cfg['id'] ?? 'welcome-1');
$pDomId    = 'popup-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $pId);
$pTheme    = in_array($cfg['theme'] ?? 'ivory', ['ivory', 'olive', 'sage'], true) ? $cfg['theme'] : 'ivory';
$pEyebrow  = trim((string) ($cfg['eyebrow'] ?? ''));
$pTitle    = trim((string) ($cfg['title'] ?? ''));
$pBody     = trim((string) ($cfg['body'] ?? ''));
$pCoupon   = trim((string) ($cfg['coupon_code'] ?? ''));
$pCtaLabel = trim((string) ($cfg['cta_label'] ?? ''));
$pCtaRaw   = trim((string) ($cfg['cta_url'] ?? ''));
$pDismiss  = trim((string) ($cfg['dismiss_label'] ?? 'No thanks'));
$pDelay    = max(0, min(60, (int) ($cfg['delay_seconds'] ?? 6)));
$pDays     = max(1, min(365, (int) ($cfg['show_once_days'] ?? 30)));
$pImage    = trim((string) ($cfg['image'] ?? ''));

$pCtaHref = '';
if ($pCtaRaw !== '') {
    $pCtaHref = preg_match('#^https?://#i', $pCtaRaw) ? $pCtaRaw : base_url($pCtaRaw);
}
$isExternal = (bool) preg_match('#^https?://#i', $pCtaRaw);
?>
<div
  class="welcome-popup"
  id="<?= e($pDomId) ?>"
  data-popup-id="<?= e($pId) ?>"
  data-popup-delay="<?= $pDelay ?>"
  data-popup-days="<?= $pDays ?>"
  role="dialog"
  aria-modal="true"
  aria-labelledby="<?= e($pDomId) ?>Title"
  aria-describedby="<?= e($pDomId) ?>Body<?= $pBody === '' ? '-hidden' : '' ?>"
  aria-hidden="true"
  hidden
>
  <div class="welcome-popup__backdrop" data-popup-close></div>
  <div class="welcome-popup__card welcome-popup__card--<?= e($pTheme) ?>" data-popup-card>
    <button class="welcome-popup__close" type="button" data-popup-close aria-label="Close message">
      <?= icon('close') ?>
    </button>

    <?php if ($pImage !== ''): ?>
      <div class="welcome-popup__media">
        <img src="<?= e(base_url($pImage)) ?>" alt="" width="900" height="1072" loading="lazy" decoding="async">
      </div>
    <?php endif; ?>

    <div class="welcome-popup__body">
      <?php if ($pEyebrow !== ''): ?>
        <p class="welcome-popup__eyebrow"><?= e($pEyebrow) ?></p>
      <?php endif; ?>
      <h2 class="welcome-popup__title" id="<?= e($pDomId) ?>Title"><?= e($pTitle) ?></h2>
      <?php if ($pBody !== ''): ?>
        <p class="welcome-popup__text" id="<?= e($pDomId) ?>Body"><?= nl2br(e($pBody)) ?></p>
      <?php else: ?>
        <span id="<?= e($pDomId) ?>Body-hidden" hidden></span>
      <?php endif; ?>

      <?php if ($pCoupon !== ''): ?>
        <button class="welcome-popup__coupon" type="button" data-copy-code="<?= e($pCoupon) ?>" title="Click to copy code">
          <span class="welcome-popup__coupon-label">Code</span>
          <strong class="welcome-popup__coupon-code"><?= e($pCoupon) ?></strong>
          <span class="welcome-popup__coupon-hint" data-copy-label>Tap to copy</span>
        </button>
      <?php endif; ?>

      <div class="welcome-popup__actions">
        <?php if ($pCtaLabel !== '' && $pCtaHref !== ''): ?>
          <a class="btn btn--primary welcome-popup__cta" href="<?= e($pCtaHref) ?>" data-popup-dismiss<?= $isExternal ? ' target="_blank" rel="noopener"' : '' ?>>
            <?= e($pCtaLabel) ?> <?= icon('arrow-right', 'icon-xs') ?>
          </a>
        <?php endif; ?>
        <?php if ($pDismiss !== ''): ?>
          <button class="welcome-popup__dismiss" type="button" data-popup-close><?= e($pDismiss) ?></button>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
