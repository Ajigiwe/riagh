<?php
/**
 * Friendly Paystack callback status screen.
 * Expects: $callbackState, $callbackTitle, $callbackBody, $callbackTone, $callbackRef.
 */
$pageTitle       = $callbackTitle . ' — riahgh';
$pageDescription = 'Payment status for your riahgh order.';
$pageKey         = 'payment';
$bodyClass       = 'page-order-complete';
render_partial('header');
$hasBag = !empty(cart_items());
$waText = 'Hi riahgh! I need help with payment for order reference ' . $callbackRef . '.';
?>
<section class="page-hero" style="padding-bottom:10px">
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb" style="justify-content:center">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <span aria-current="page">Payment status</span>
    </nav>
  </div>
</section>

<section class="section section--flush-top" style="padding-top:8px">
  <div class="container">
    <div class="order-complete">
      <?php if ($callbackTone === 'success'): ?>
        <span class="success-mark" aria-hidden="true"><?= icon('check') ?></span>
        <p class="eyebrow eyebrow--plain" style="justify-content:center">Payment confirmed</p>
      <?php else: ?>
        <span class="success-mark" aria-hidden="true" style="background:var(--amber-bg);color:var(--amber);box-shadow:0 0 0 10px var(--ivory-deep)"><?= icon('info') ?></span>
        <p class="eyebrow eyebrow--plain" style="justify-content:center">Payment update</p>
      <?php endif; ?>
      <h1><?= e($callbackTitle) ?></h1>
      <p><?= e($callbackBody) ?></p>
      <?php if ($callbackRef !== ''): ?>
        <div class="order-ref"><?= icon('sparkle', 'icon-xs') ?> Reference <strong><?= e($callbackRef) ?></strong></div>
      <?php endif; ?>
      <div class="order-complete__actions">
        <?php if ($callbackTone === 'failed' && $hasBag): ?>
          <a class="btn btn--primary btn--lg" href="<?= e(base_url('cart.php')) ?>">Return to bag <?= icon('arrow-right', 'icon-xs') ?></a>
        <?php elseif ($callbackTone === 'success'): ?>
          <a class="btn btn--primary btn--lg" href="<?= e(base_url(customer_logged_in() ? 'account.php' : 'shop.php')) ?>"><?= customer_logged_in() ? 'View my orders' : 'Continue shopping' ?> <?= icon('arrow-right', 'icon-xs') ?></a>
        <?php else: ?>
          <a class="btn btn--primary btn--lg" href="<?= e(base_url('shop.php')) ?>">Back to shop <?= icon('arrow-right', 'icon-xs') ?></a>
        <?php endif; ?>
        <a class="btn btn--outline btn--lg" href="<?= e(whatsapp_link($waText)) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-sm') ?> Message us on WhatsApp</a>
      </div>
    </div>
  </div>
</section>

<?php render_partial('footer'); ?>
