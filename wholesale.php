<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$errors = [];
$old = [
    'business_name' => '',
    'contact_name'  => '',
    'email'         => '',
    'phone'         => '',
    'business_type' => '',
    'city_region'   => '',
    'tier'          => '',
    'message'       => '',
];
$businessTypes = ['Beauty bar or salon', 'Wellness store or pharmacy', 'Concept store or boutique', 'Hotel, spa or gift shop', 'Online store or reseller', 'Corporate or gifting', 'Other'];
$tierNames     = ['Starter', 'Stockist', 'Regional partner', 'Not sure yet'];
$status        = 200;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $key => $default) {
        $old[$key] = trim((string) ($_POST[$key] ?? $default));
    }
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        $errors['form'] = 'Your session expired. Please refresh the page and send your enquiry again.';
    }
    if (trim((string) ($_POST['website'] ?? '')) !== '') {
        $errors['form'] = 'Something went wrong. Please try again.';
    }
    if ($old['business_name'] === '') {
        $errors['business_name'] = 'Please tell us your business name.';
    }
    if ($old['contact_name'] === '') {
        $errors['contact_name'] = 'Please add a contact name.';
    }
    if ($old['email'] === '' || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    $digits = preg_replace('/\D+/', '', $old['phone']) ?? '';
    if ($old['phone'] === '' || strlen($digits) < 9) {
        $errors['phone'] = 'Please add a phone or WhatsApp number.';
    }
    if ($old['business_type'] === '' || !in_array($old['business_type'], $businessTypes, true)) {
        $errors['business_type'] = 'Please choose the option that fits your business best.';
    }
    if ($old['city_region'] === '') {
        $errors['city_region'] = 'Where is your store or business based?';
    }
    if ($old['message'] === '' || mb_strlen($old['message']) < 10) {
        $errors['message'] = 'Tell us a little about your store and what you’re interested in (at least 10 characters).';
    }

    if (empty($errors)) {
        log_entry('wholesale.json', [
            'business_name' => $old['business_name'],
            'contact_name'  => $old['contact_name'],
            'email'         => $old['email'],
            'phone'         => $old['phone'],
            'business_type' => $old['business_type'],
            'city_region'   => $old['city_region'],
            'tier_interest' => $old['tier'],
            'message'       => $old['message'],
        ]);
        flash('success', 'Thank you, ' . $old['contact_name'] . '! Your wholesale enquiry has been received — our team will reply within 2 working days.');
        redirect('wholesale.php#enquiry');
    }
    $status = 422;
    http_response_code($status);
}

$fieldError = static fn(string $key): string => isset($errors[$key]) ? ' has-error' : '';
$errAttr = static function (string $key) use ($errors): string {
    return isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';
};

$pageTitle       = 'Wholesale & Stockists — riahgh';
$pageDescription = 'Stock riahgh gut, skin and feminine care supplements in your store, spa or pharmacy. Request trade pricing, testers and shelf support.';
$pageKey         = 'wholesale';
$bodyClass       = 'page-wholesale';
render_partial('header');
?>

<section class="page-hero" style="padding-bottom:clamp(30px,4.5vw,58px)">
  <span class="page-hero__art" aria-hidden="true"></span>
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <span aria-current="page">Wholesale</span>
    </nav>
    <div class="wholesale-hero">
      <div>
        <p class="eyebrow">Wholesale &amp; stockists</p>
        <h1>Stock riahgh <em>on your shelves.</em></h1>
        <p class="lead" style="margin-bottom:16px">We partner with thoughtful beauty bars, wellness stores, concept shops, spas and online retailers across Ghana who care about honest ingredients as much as we do.</p>
        <p style="color:var(--ink-soft);margin-bottom:20px">From a curated starter case to a regional partnership, our trade programme is built to be simple, profitable and genuinely supportive — with testers, shelf talkers and a real person on WhatsApp when you need us.</p>
        <div class="page-hero__actions">
          <a class="btn btn--primary btn--lg" href="#enquiry">Request trade pricing <?= icon('arrow-right', 'icon-xs') ?></a>
          <a class="btn btn--outline btn--lg" href="<?= e(whatsapp_link('Hi riahgh! I’m interested in stocking riahgh products in my store.')) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-sm') ?> Chat on WhatsApp</a>
        </div>
      </div>
      <div class="wholesale-hero__media reveal reveal--scale" data-reveal>
        <img src="<?= e(base_url('assets/img/collections/bundles.svg')) ?>" alt="riahgh bundles and gift sets arranged for retail shelves" width="900" height="700">
      </div>
    </div>
  </div>
</section>

<!-- Why stock riahgh -->
<section class="section section--soft" aria-labelledby="whyTitle">
  <div class="container">
    <div class="section-head section-head--center">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow eyebrow--plain">Why stock riahgh</p>
        <h2 id="whyTitle">A small range that <em>works hard for your shelf.</em></h2>
      </div>
    </div>
    <div class="promise-grid">
      <?php
      $benefits = [
          ['icon' => 'sparkle', 'title' => 'One brand, four reasons to buy', 'text' => 'Gut, skin, feminine care and gifting under one trusted roof — customers come back across categories instead of buying a single item and disappearing.'],
          ['icon' => 'leaf', 'title' => 'Margins that make sense', 'text' => 'Clear trade pricing with tiered volume discounts so you can price riahgh competitively and still keep a healthy margin on every unit.'],
          ['icon' => 'gift', 'title' => 'Testers &amp; shelf support', 'text' => 'Every stockist gets tester pouches, printed shelf talkers and a pack of social assets. We want your customers to try before they buy.'],
          ['icon' => 'whatsapp', 'title' => 'A team that answers', 'text' => 'A dedicated trade WhatsApp line, quick reorders and dispatch within 3–5 working days on confirmed trade orders. No ticket queues.'],
      ];
      foreach ($benefits as $i => $b): ?>
        <article class="promise-card reveal" data-reveal style="--reveal-delay:<?= $i * 90 ?>ms">
          <span class="promise-card__num" aria-hidden="true">0<?= $i + 1 ?></span>
          <span class="promise-card__icon"><?= icon($b['icon']) ?></span>
          <h3><?= $b['title'] ?></h3>
          <p><?= $b['text'] ?></p>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- Tiers -->
<section class="section" aria-labelledby="tiersTitle">
  <div class="container">
    <div class="section-head section-head--center">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow eyebrow--plain">Ways to partner</p>
        <h2 id="tiersTitle">Three ways to <em>stock riahgh.</em></h2>
        <p class="lead" style="margin-top:10px">Start where you feel comfortable and grow at your own pace. Trade prices are shared after we’ve had a quick chat about your store.</p>
      </div>
    </div>
    <div class="tier-grid">
      <article class="tier-card reveal" data-reveal>
        <p class="tier-card__name">Tier 01</p>
        <h3>Trade Starter</h3>
        <p>Perfect for boutiques and salons testing the water with a small, curated shelf.</p>
        <div class="tier-card__units">12 <small>units · mixed case</small></div>
        <ul class="tier-card__list">
          <li><?= icon('check') ?>Pick 3–4 bestsellers to start</li>
          <li><?= icon('check') ?>2 tester pouches included</li>
          <li><?= icon('check') ?>Digital social asset pack</li>
          <li><?= icon('check') ?>Dispatch in 3–5 working days</li>
        </ul>
        <a class="btn btn--outline btn--block" href="#enquiry" data-tier="Starter">Enquire about Starter</a>
      </article>
      <article class="tier-card tier-card--featured reveal" data-reveal style="--reveal-delay:90ms">
        <span class="tier-card__badge">Most popular</span>
        <p class="tier-card__name">Tier 02</p>
        <h3>Stockist</h3>
        <p>Our core wholesale offer for established wellness stores and beauty bars.</p>
        <div class="tier-card__units">24 <small>units · custom mix</small></div>
        <ul class="tier-card__list">
          <li><?= icon('check') ?>Full range access, including bundles</li>
          <li><?= icon('check') ?>4 tester pouches + printed shelf talkers</li>
          <li><?= icon('check') ?>Free delivery on your trade order</li>
          <li><?= icon('check') ?>Listing on our Where to Buy map</li>
        </ul>
        <a class="btn btn--light btn--block" href="#enquiry" data-tier="Stockist">Enquire about Stockist</a>
      </article>
      <article class="tier-card reveal" data-reveal style="--reveal-delay:180ms">
        <p class="tier-card__name">Tier 03</p>
        <h3>Regional Partner</h3>
        <p>For ambitious retailers ready to become the home of riahgh in their region.</p>
        <div class="tier-card__units">60 <small>units+ · best trade rate</small></div>
        <ul class="tier-card__list">
          <li><?= icon('check') ?>Best trade pricing on volume</li>
          <li><?= icon('check') ?>6-month area exclusivity</li>
          <li><?= icon('check') ?>Staff training session (virtual or Accra)</li>
          <li><?= icon('check') ?>Co-branded launch content support</li>
        </ul>
        <a class="btn btn--outline btn--block" href="#enquiry" data-tier="Regional partner">Enquire about Partner</a>
      </article>
    </div>
    <p class="muted text-center" style="font-size:.8rem;margin-top:18px">Unit counts are indicative and can be tailored to your store. Prices are shared in your trade price list.</p>
  </div>
</section>

<!-- Process -->
<section class="section section--olive" aria-labelledby="howTitle">
  <div class="container">
    <div class="section-head section-head--center">
      <div class="section-head__copy reveal" data-reveal>
        <p class="eyebrow eyebrow--plain">How it works</p>
        <h2 id="howTitle">From first hello to <em>first reorder.</em></h2>
      </div>
    </div>
    <div class="steps-grid">
      <?php
      $tradeSteps = [
          ['Say hello', 'Send the enquiry form below or message us on WhatsApp with your store name and location. We usually reply within two working days.'],
          ['Get your trade pack', 'We share our trade price list, product information and a sample box option so you can try the range yourself (or with your team).'],
          ['Place your first order', 'Choose your mix, confirm your order and pay by Mobile Money or bank transfer. We pack and dispatch within 3–5 working days.'],
          ['Receive &amp; sell', 'Your order arrives with testers and shelf talkers. Reordering is as easy as one WhatsApp message.'],
      ];
      foreach ($tradeSteps as $i => $step): ?>
        <article class="step-card reveal" data-reveal style="--reveal-delay:<?= $i * 80 ?>ms;background:rgba(246,241,230,.07);border-color:rgba(246,241,230,.14)">
          <span class="step-card__num" style="background:var(--ivory);color:var(--olive-deep)" aria-hidden="true"><?= $i + 1 ?></span>
          <h3><?= $step[0] ?></h3>
          <p style="color:rgba(246,241,230,.78)"><?= $step[1] ?></p>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- Enquiry -->
<section class="section section--soft" id="enquiry" aria-labelledby="enquiryTitle">
  <div class="container">
    <div class="wholesale-layout">
      <div class="wholesale-info reveal reveal--left" data-reveal>
        <p class="eyebrow">Let’s talk</p>
        <h2 id="enquiryTitle">Tell us about <em>your store.</em></h2>
        <p>Share a few details and we’ll send our trade price list, lead times and next steps. No pressure and no long forms after this one.</p>
        <ul class="check-list">
          <li><?= icon('check') ?><span><strong>Real people, quick replies.</strong> Trade enquiries are answered by Rita’s team within two working days.</span></li>
          <li><?= icon('check') ?><span><strong>Sample boxes available.</strong> Serious stockists can request a sample box to try the range before committing.</span></li>
          <li><?= icon('check') ?><span><strong>Flexible first orders.</strong> Start with 12 units, or ask us to tailor a mix to your customers.</span></li>
        </ul>
        <p style="margin-bottom:14px;color:var(--ink-soft)">Prefer to chat first? We’re on WhatsApp, Monday to Friday, 9am–5pm.</p>
        <a class="btn btn--primary" href="<?= e(whatsapp_link('Hi riahgh! I’d like to talk about stocking riahgh in my store. My business is called ')) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-sm') ?> Message the trade team</a>
      </div>

      <div class="form-card reveal reveal--right" data-reveal style="--reveal-delay:100ms">
        <div class="form-card__head">
          <span class="form-card__step" aria-hidden="true"><?= icon('mail', 'icon-sm') ?></span>
          <div>
            <h2 style="font-size:1.7rem">Wholesale enquiry</h2>
            <p>Fields marked * are required.</p>
          </div>
        </div>

        <?php if (!empty($errors)): ?>
          <div class="flash flash--error" role="alert" style="margin-bottom:16px"><?= icon('info') ?><div><?= e($errors['form'] ?? 'Please check the highlighted fields and try again.') ?></div></div>
        <?php endif; ?>

        <form method="post" action="<?= e(base_url('wholesale.php')) ?>#enquiry" novalidate>
          <?= csrf_field() ?>
          <div class="honeypot" aria-hidden="true">
            <label for="wsite">Leave this field empty</label>
            <input id="wsite" type="text" name="website" tabindex="-1" autocomplete="off">
          </div>
          <div class="form-grid">
            <div class="field<?= $fieldError('business_name') ?>">
              <label for="businessName">Business name *</label>
              <input id="businessName" type="text" name="business_name" value="<?= e($old['business_name']) ?>" autocomplete="organization" required<?= $errAttr('business_name') ?>>
              <span class="field__error" id="err-business_name"><?= e($errors['business_name'] ?? '') ?></span>
            </div>
            <div class="field<?= $fieldError('contact_name') ?>">
              <label for="contactName">Your name *</label>
              <input id="contactName" type="text" name="contact_name" value="<?= e($old['contact_name']) ?>" autocomplete="name" required<?= $errAttr('contact_name') ?>>
              <span class="field__error" id="err-contact_name"><?= e($errors['contact_name'] ?? '') ?></span>
            </div>
            <div class="field<?= $fieldError('email') ?>">
              <label for="wEmail">Email address *</label>
              <input id="wEmail" type="email" name="email" value="<?= e($old['email']) ?>" autocomplete="email" required<?= $errAttr('email') ?>>
              <span class="field__error" id="err-email"><?= e($errors['email'] ?? '') ?></span>
            </div>
            <div class="field<?= $fieldError('phone') ?>">
              <label for="wPhone">Phone / WhatsApp *</label>
              <input id="wPhone" type="tel" name="phone" value="<?= e($old['phone']) ?>" autocomplete="tel" placeholder="024 000 0000" required<?= $errAttr('phone') ?>>
              <span class="field__error" id="err-phone"><?= e($errors['phone'] ?? '') ?></span>
            </div>
            <div class="field<?= $fieldError('business_type') ?>">
              <label for="businessType">Type of business *</label>
              <select id="businessType" name="business_type" required<?= $errAttr('business_type') ?>>
                <option value="">Choose one…</option>
                <?php foreach ($businessTypes as $type): ?>
                  <option value="<?= e($type) ?>"<?= $old['business_type'] === $type ? ' selected' : '' ?>><?= e($type) ?></option>
                <?php endforeach; ?>
              </select>
              <span class="field__error" id="err-business_type"><?= e($errors['business_type'] ?? '') ?></span>
            </div>
            <div class="field<?= $fieldError('city_region') ?>">
              <label for="cityRegion">City / region *</label>
              <input id="cityRegion" type="text" name="city_region" value="<?= e($old['city_region']) ?>" placeholder="e.g. Kumasi, Ashanti" required<?= $errAttr('city_region') ?>>
              <span class="field__error" id="err-city_region"><?= e($errors['city_region'] ?? '') ?></span>
            </div>
            <div class="field field--full">
              <label for="tier">Which partnership interests you? <span class="opt">(optional)</span></label>
              <select id="tier" name="tier" data-tier-select>
                <option value="">Not sure yet — help me choose</option>
                <?php foreach ($tierNames as $tier): ?>
                  <option value="<?= e($tier) ?>"<?= $old['tier'] === $tier ? ' selected' : '' ?>><?= e($tier) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field field--full<?= $fieldError('message') ?>">
              <label for="wMessage">Tell us about your store *</label>
              <textarea id="wMessage" name="message" placeholder="Your store’s style, the customers you serve, which riahgh collections you’d like to carry, and anything else we should know." required<?= $errAttr('message') ?>><?= e($old['message']) ?></textarea>
              <span class="field__error" id="err-message"><?= e($errors['message'] ?? '') ?></span>
            </div>
          </div>
          <div class="form-actions">
            <span class="field__hint">We reply within 2 working days.</span>
            <button class="btn btn--primary btn--lg" type="submit">Send wholesale enquiry <?= icon('arrow-right', 'icon-xs') ?></button>
          </div>
          <p class="field__hint" style="margin-top:12px">By sending this form you agree to our <a href="<?= e(base_url('policies.php#privacy')) ?>" style="text-decoration:underline;text-underline-offset:3px">privacy policy</a>.</p>
        </form>
      </div>
    </div>
  </div>
</section>

<?php render_partial('footer'); ?>
