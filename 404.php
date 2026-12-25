<?php
declare(strict_types=1);
if (!defined('RIAGH_ROOT')) {
    require __DIR__ . '/app/bootstrap.php';
}
http_response_code(404);

$pageTitle       = 'Page not found — riahgh';
$pageDescription = 'We couldn’t find that page. Explore the riahgh range of gut, skin and feminine care rituals instead.';
$pageKey         = '404';
$bodyClass       = 'page-404';
render_partial('header');
?>

<section class="error-page">
  <span class="page-hero__art" aria-hidden="true" style="left:-60px;right:auto;top:20px;bottom:auto"></span>
  <div class="container">
    <div class="error-page__code" aria-hidden="true">404</div>
    <p class="eyebrow eyebrow--plain" style="justify-content:center">A little off the path</p>
    <h1>This page wandered off <em>the shelf.</em></h1>
    <p><?php if (!empty($notFoundSlug)): ?>We couldn’t find the ritual “<?= e($notFoundSlug) ?>”. It may have been renamed or retired from the range.<?php else: ?>The page you were looking for has moved, been renamed, or never existed. Let’s get you back to something good.<?php endif; ?></p>
    <div class="error-page__actions">
      <a class="btn btn--primary btn--lg" href="<?= e(base_url('shop.php')) ?>">Shop all rituals <?= icon('arrow-right', 'icon-xs') ?></a>
      <a class="btn btn--outline btn--lg" href="<?= e(base_url('index.php')) ?>">Back to home</a>
    </div>
    <div class="error-page__links">
      <?php foreach ($collections as $col): ?>
        <a class="chip" href="<?= e(collection_url($col['slug'])) ?>"><?= e($col['name']) ?></a>
      <?php endforeach; ?>
      <a class="chip" href="<?= e(base_url('faq.php')) ?>">FAQs</a>
      <a class="chip" href="<?= e(whatsapp_link('Hi riahgh! I followed a link that seems to be broken. Can you help?')) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-xs') ?> Ask on WhatsApp</a>
    </div>
  </div>
</section>

<?php render_partial('footer'); ?>
