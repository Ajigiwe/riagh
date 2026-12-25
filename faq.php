<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$totalFaqs = 0;
foreach ($faqs as $group) {
    $totalFaqs += count($group['items']);
}

$pageTitle       = 'FAQs — riahgh';
$pageDescription = 'Answers to common questions about riahgh orders, delivery in Ghana, payment, returns, and our gut, skin and feminine care supplements.';
$pageKey         = 'faq';
$bodyClass       = 'page-faq';
render_partial('header');
?>

<section class="page-hero page-hero--center">
  <span class="page-hero__art" aria-hidden="true"></span>
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <span aria-current="page">FAQs</span>
    </nav>
    <div class="page-hero__inner">
      <p class="eyebrow eyebrow--plain">Good questions</p>
      <h1>Frequently asked <em>questions.</em></h1>
      <p class="page-hero__lead">Everything you might want to know about ordering, delivery, payment and our supplements. Can’t find your answer? We’re one message away.</p>
    </div>
  </div>
</section>

<section class="section section--flush-top" style="padding-top:clamp(20px,3vw,32px)" aria-label="FAQ">
  <div class="container">
    <form class="faq-search" role="search" action="<?= e(base_url('faq.php')) ?>" method="get" data-faq-form>
      <label class="input-pill">
        <span class="sr-only">Search the FAQs</span>
        <?= icon('search') ?>
        <input type="search" name="q" placeholder="Search the FAQs — try “delivery”, “pregnant”, “returns”…" autocomplete="off" data-faq-search aria-controls="faqList">
      </label>
    </form>

    <div class="faq-layout">
      <nav class="faq-nav" aria-label="FAQ topics">
        <?php foreach ($faqs as $i => $group): ?>
          <a href="#faq-<?= $i ?>"><?= e($group['group']) ?> <span class="muted">(<?= count($group['items']) ?>)</span></a>
        <?php endforeach; ?>
      </nav>

      <div id="faqList">
        <?php foreach ($faqs as $i => $group): ?>
          <section class="faq-group" id="faq-<?= $i ?>" data-faq-group aria-labelledby="faqTitle-<?= $i ?>">
            <h2 class="faq-group__title" id="faqTitle-<?= $i ?>"><?= e($group['group']) ?> <span><?= count($group['items']) ?></span></h2>
            <div class="accordion">
              <?php foreach ($group['items'] as $j => $item): ?>
                <div class="accordion__item" data-faq-item>
                  <button class="accordion__btn" type="button" data-accordion-btn aria-expanded="false" aria-controls="faqPanel-<?= $i ?>-<?= $j ?>">
                    <span><?= e($item['q']) ?></span>
                    <span class="accordion__icon"><?= icon('plus') ?></span>
                  </button>
                  <div class="accordion__panel" id="faqPanel-<?= $i ?>-<?= $j ?>">
                    <div class="accordion__inner">
                      <div class="accordion__content"><p><?= e($item['a']) ?></p></div>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endforeach; ?>

        <div class="faq-empty" data-faq-empty>
          <strong>No answers matched that search</strong>
          Try a different word, or <a href="<?= e(base_url('contact.php')) ?>" style="text-decoration:underline;text-underline-offset:3px">send us your question</a> — we’ll reply within one working day.
        </div>
      </div>
    </div>

    <div class="buy-cta reveal" data-reveal style="margin-top:clamp(20px,3vw,36px)">
      <div>
        <h2>Still have a question?</h2>
        <p>Whether it’s choosing your first order or checking on an order, Rita’s team is happy to help — no bots, no scripts.</p>
      </div>
      <div class="buy-cta__actions">
        <a class="btn btn--light" href="<?= e(whatsapp_link('Hi riahgh! I have a question that isn’t answered in the FAQs.')) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-xs') ?> Ask on WhatsApp</a>
        <a class="btn btn--outline" style="border-color:rgba(246,241,230,.4);color:var(--ivory)" href="<?= e(base_url('contact.php')) ?>">Contact us</a>
      </div>
    </div>
  </div>
</section>

<?php render_partial('footer'); ?>
