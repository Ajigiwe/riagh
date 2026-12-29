<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$stats = catalogue_stats();
$founder = $site['founder'];
$pageTitle       = 'Our Story — Rita Asmah & riahgh | Small-batch wellness from Accra';
$pageDescription = 'riahgh was founded by Rita Asmah in Accra: a small-batch wellness house making gut, skin and feminine care supplements rooted in Ghana.';
$pageKey         = 'story';
$bodyClass       = 'page-story';
render_partial('header');
?>

<section class="page-hero" style="padding-bottom:clamp(30px,4.5vw,58px)">
  <span class="page-hero__art" aria-hidden="true"></span>
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <span aria-current="page">Our Story</span>
    </nav>
    <div class="story-hero">
      <div class="story-hero__copy">
        <p class="eyebrow">Our story</p>
        <h1>Rooted in Ghana. <em>Made for your whole self.</em></h1>
        <p class="lead" style="margin-bottom:16px">riahgh is a small-batch wellness house built on a simple belief: the best supplements are the ones that feel like you. Honest ingredients, gentle formulas and a little Accra warmth in every jar, pouch and bar.</p>
        <p style="color:var(--ink-soft)">We make everyday care for your gut, your skin and your feminine health — the three things too often left out of the same conversation.</p>
        <div class="page-hero__actions">
          <a class="btn btn--primary" href="<?= e(base_url('shop.php')) ?>">Shop the supplements <?= icon('arrow-right', 'icon-xs') ?></a>
          <a class="btn btn--outline" href="<?= e(base_url('where-to-buy.php')) ?>">Find a stockist</a>
        </div>
      </div>
      <div class="story-hero__media reveal reveal--scale" data-reveal>
        <div class="story-hero__frame">
          <img src="<?= e(base_url('assets/img/photos/founder-bag.jpg')) ?>" alt="Rita Asmah, founder of Riah Essentials, holding the branded gift bag" width="900" height="1350" style="width:100%;height:100%;object-fit:cover;object-position:center top">
        </div>
        <div class="story-hero__caption">
          <strong><?= e($founder['name']) ?></strong>
          <small><?= e($founder['role']) ?> · <?= e($founder['location']) ?></small>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Name story -->
<section class="section section--soft" aria-labelledby="nameTitle">
  <div class="container">
    <div class="section-head section-head--center">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow eyebrow--plain">Why “riahgh”?</p>
        <h2 id="nameTitle">A name that holds <em>two homes.</em></h2>
        <p class="lead" style="margin-top:10px">Short, warm and easy to say — like the supplements themselves.</p>
      </div>
    </div>
    <div class="name-card reveal" data-reveal>
      <div class="name-card__part">
        <span>Ria</span>
        <strong>Rita</strong>
        <small>The name her family has called her since childhood.</small>
      </div>
      <div class="name-card__eq" aria-hidden="true">+</div>
      <div class="name-card__part">
        <span>GH</span>
        <strong>Ghana</strong>
        <small>The soil, the farmers and the kitchens behind every formula.</small>
      </div>
    </div>
    <p class="name-word reveal" data-reveal style="--reveal-delay:120ms">riahgh<em>Ria + GH · Accra, Ghana</em></p>
  </div>
</section>

<!-- Letter -->
<section class="section" aria-labelledby="letterTitle">
  <div class="container">
    <div class="section-head section-head--center">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow eyebrow--plain">A letter from our founder</p>
        <h2 id="letterTitle">“I started riahgh at <em>my kitchen table.</em>”</h2>
      </div>
    </div>
    <div class="letter reveal" data-reveal>
      <div class="letter__body">
        <p>For years, my bathroom shelf told a confusing story. There were products that promised the world and left my skin tight, drinks that tasted like chalk, and a lot of quiet gaps where honest conversation about feminine care should have been. I wanted better — not only for me, but for my sisters, my friends and the women I sat with every Sunday.</p>
        <p>So in 2023 I cleared my kitchen table in Accra, bought a blender and a notebook, and started experimenting. The first thing I got right was Moringa Glow: moringa from the Eastern Region, ginger from the forest belt, baobab, and a soft peach finish that made it a pleasure to drink every morning. Friends asked for a pouch. Then their sisters did. Then strangers on Instagram did.</p>
        <p>Today riahgh is still small on purpose. We blend in small batches so nothing sits around losing its goodness, we name every ingredient on the label, and we keep our prices honest. We make three collections — Gut &amp; Wellness, Skin &amp; Body and Feminine Care — because looking after yourself shouldn’t mean choosing one part over another.</p>
        <p>Whether you came for a calmer morning, a softer evening cleanse or a bundle to send to someone you love — thank you for making room for riahgh on your shelf. We don’t take that trust lightly.</p>
        <div class="letter__sign">
          <strong>Rita Asmah</strong>
          <small>Founder &amp; formulator<br>riahgh · Osu, Accra</small>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Process -->
<section class="section" aria-labelledby="processTitle">
  <div class="container">
    <div class="section-head section-head--center">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow eyebrow--plain">From leaf to shelf</p>
        <h2 id="processTitle">How a riahgh supplement <em>comes to life.</em></h2>
      </div>
    </div>
    <div class="steps-grid">
      <?php
      $steps = [
          ['Sourced with care', 'Moringa leaf from the Eastern Region, ginger from the forest belt, shea from northern Ghana and baobab fruit — bought from growers and suppliers we know by name, and checked on arrival.'],
          ['Blended in small batches', 'Every formula is weighed, mixed and poured by hand in our Osu studio. Small batches mean fresher products and less waste — never a warehouse full of old stock.'],
          ['Sealed &amp; checked', 'Pouches, jars and bars are sealed by hand, batch-coded and given a final once-over before they reach the shelf. If it doesn’t pass, it doesn’t leave.'],
          ['Sent with love', 'Orders are cleared and packed on ' . e($site['shipping']['dispatch_days']) . ' — the first three days of the week — and sent to your chosen transport point. Within Greater Accra the ' . money(dispatch_fee()) . ' dispatch fee is paid directly to the delivery man on arrival; outside Greater Accra it is added at checkout and you pay the transport company’s delivery fee when your parcel arrives in your region or city. Studio pick-up is always welcome.'],
      ];
      foreach ($steps as $i => $step): ?>
        <article class="step-card reveal" data-reveal style="--reveal-delay:<?= $i * 90 ?>ms">
          <span class="step-card__num" aria-hidden="true"><?= $i + 1 ?></span>
          <h3><?= $step[0] ?></h3>
          <p><?= $step[1] ?></p>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- Values -->
<section class="section section--soft" aria-labelledby="valuesTitle">
  <div class="container">
    <div class="section-head section-head--center">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow eyebrow--plain">What we stand for</p>
        <h2 id="valuesTitle">Three promises we <em>don’t bend on.</em></h2>
      </div>
    </div>
    <div class="value-cards">
      <article class="value-card reveal" data-reveal>
        <span class="value-card__icon"><?= icon('leaf') ?></span>
        <h3>Honest labels</h3>
        <p>Every ingredient is listed in plain language, in order of how much is in the jar. No proprietary “blends”, no miracle claims, no fine print we’d be embarrassed to read aloud.</p>
      </article>
      <article class="value-card reveal" data-reveal style="--reveal-delay:90ms">
        <span class="value-card__icon"><?= icon('heart') ?></span>
        <h3>People before profit</h3>
        <p>We pay our growers and suppliers fairly, answer every WhatsApp message ourselves, and price our supplements so that good everyday care stays within reach.</p>
      </article>
      <article class="value-card reveal" data-reveal style="--reveal-delay:180ms">
        <span class="value-card__icon"><?= icon('sun') ?></span>
        <h3>Gentle on you, kinder to Ghana</h3>
        <p>Fragrance-light formulas, reusable cotton cloths, recyclable glass where we can, and small production runs that mean less waste ends up in landfill.</p>
      </article>
    </div>
  </div>
</section>

<!-- Closing quote + CTA -->
<section class="section" aria-label="Our invitation">
  <div class="container">
    <blockquote class="pull-quote reveal" data-reveal>
      “Start with one supplement. Let it become a rhythm. Before long, caring for your whole self stops feeling like a chore and starts feeling like coming home.”
      <footer>Rita Asmah · Founder, riahgh</footer>
    </blockquote>
    <div class="order-complete__actions reveal" data-reveal style="margin-top:30px">
      <a class="btn btn--primary btn--lg" href="<?= e(base_url('shop.php')) ?>">Find your supplement <?= icon('arrow-right', 'icon-xs') ?></a>
      <a class="btn btn--outline btn--lg" href="<?= e(base_url('contact.php')) ?>">Say hello</a>
    </div>
  </div>
</section>

<?php render_partial('footer'); ?>
