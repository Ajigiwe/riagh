<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$s = $site['shipping'];
$pageTitle       = 'Policies — Shipping, Returns, Privacy & Terms | riahgh';
$pageDescription = 'riahgh shipping and delivery in Ghana, returns and refunds, privacy policy, terms of service and cookies.';
$pageKey         = 'policies';
$bodyClass       = 'page-policies';
render_partial('header');
?>

<section class="page-hero" style="padding-bottom:clamp(26px,3.6vw,46px)">
  <span class="page-hero__art" aria-hidden="true"></span>
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <span aria-current="page">Policies</span>
    </nav>
    <div class="page-hero__inner">
      <p class="eyebrow">The fine print</p>
      <h1>Policies, plainly <em>written.</em></h1>
      <p class="page-hero__lead">How we deliver your items, what happens if something isn’t right, and how we look after your information. No legal maze — just clear answers.</p>
    </div>
  </div>
</section>

<section class="section section--flush-top" style="padding-top:clamp(20px,3vw,32px)">
  <div class="container">
    <div class="policy-layout">
      <nav class="policy-nav" aria-label="Policy sections">
        <a href="#shipping">Shipping &amp; delivery</a>
        <a href="#returns">Returns &amp; refunds</a>
        <a href="#privacy">Privacy policy</a>
        <a href="#terms">Terms of service</a>
        <a href="#cookies">Cookies</a>
      </nav>

      <div class="policy-content">
        <!-- Shipping -->
        <section class="policy-section" id="shipping" aria-labelledby="shippingTitle">
          <h2 id="shippingTitle">Shipping &amp; delivery</h2>
          <p class="updated">Last updated: December 2026</p>
          <p>We blend and pack everything in our Osu studio and dispatch orders on <strong><?= e($s['dispatch_days']) ?></strong>. Orders confirmed before 10am on a dispatch day usually leave the studio the same day.</p>
          <table>
            <thead>
              <tr><th>Delivery option</th><th>Estimated time</th><th>Cost</th></tr>
            </thead>
            <tbody>
              <tr><td>Accra &amp; Tema rider</td><td><?= e($s['accra_eta']) ?></td><td><?= e(money((float) $s['accra_fee'])) ?></td></tr>
              <tr><td>Nationwide courier</td><td><?= e($s['nationwide_eta']) ?></td><td><?= e(money((float) $s['nationwide_fee'])) ?></td></tr>
              <tr><td>Studio pick-up, Osu</td><td>Ready in 24 hours</td><td>Free</td></tr>
            </tbody>
          </table>
          <h3>Free delivery</h3>
          <p>Delivery is free on orders over <strong><?= e(money((float) $s['free_threshold'])) ?></strong> after any discount has been applied, for both the Accra rider and nationwide courier options. Studio pick-up is always free.</p>
          <h3>Tracking your parcel</h3>
          <ul>
            <li>We send a tracking reference by WhatsApp or email as soon as your parcel leaves the studio.</li>
            <li>For Accra rider deliveries we share the rider’s contact details on the day of delivery so you can coordinate a handover.</li>
            <li>Courier delivery times are estimates and may be longer during public holidays or busy periods.</li>
          </ul>
          <h3>Missed deliveries</h3>
          <p>If a rider or courier cannot reach you after reasonable attempts, the parcel returns to the studio. We’ll contact you to arrange a new delivery; a second delivery fee may apply. Orders sent to an incorrect address supplied at checkout may also need re-delivery at your cost.</p>
        </section>

        <!-- Returns -->
        <section class="policy-section" id="returns" aria-labelledby="returnsTitle">
          <h2 id="returnsTitle">Returns &amp; refunds</h2>
          <p class="updated">Last updated: December 2026</p>
          <p>We want you to love your routine. If something isn’t right, here is how we can help.</p>
          <h3>7-day returns on unopened items</h3>
          <p>Unopened pouches, jars and packs in their original condition can be returned within <strong>7 days</strong> of delivery. We’ll refund the product price once we have received and inspected the parcel. Original delivery fees are not refunded unless the item was faulty or incorrect.</p>
          <h3>Opened products</h3>
          <p>For hygiene and safety reasons, opened food supplements, skincare and feminine care products cannot be returned unless they arrived damaged, faulty or incorrect. If you have a reaction or concern after using a product, stop using it and contact us — we’ll do our best to help.</p>
          <h3>Damaged or incorrect orders</h3>
          <ul>
            <li>Tell us within 48 hours of delivery and include a photo of the item, packaging and order reference.</li>
            <li>We’ll send a replacement or refund where possible. We may ask you to return the damaged item.</li>
            <li>Bundles and gift sets must be returned complete, with all included products and packaging.</li>
          </ul>
          <h3>How to start a return</h3>
          <p>Message us on WhatsApp or email <a href="mailto:<?= e($site['contact']['email']) ?>" style="text-decoration:underline;text-underline-offset:3px"><?= e($site['contact']['email']) ?></a> with your order reference and reason for return. If your return is approved, send the parcel to <?= e($site['contact']['address']) ?> — we’ll send instructions for drop-off or courier.</p>
          <h3>Refunds</h3>
          <p>Approved refunds are sent back by the original payment method within 5–7 working days of the returned item arriving at the studio.</p>
        </section>

        <!-- Privacy -->
        <section class="policy-section" id="privacy" aria-labelledby="privacyTitle">
          <h2 id="privacyTitle">Privacy policy</h2>
          <p class="updated">Last updated: December 2026</p>
          <p>This policy explains what information the riahgh website collects and how it is used. We keep it short and we only collect what we need to serve you.</p>
          <h3>What we collect</h3>
          <ul>
            <li><strong>Order details:</strong> your name, email address, phone number, delivery address, order contents, notes and gift messages.</li>
            <li><strong>Messages you send us:</strong> contact form and wholesale enquiries, plus any details you share on WhatsApp or email.</li>
            <li><strong>Session data:</strong> a cookie keeps your bag and form security token while you browse. It does not track you across other sites.</li>
          </ul>
          <h3>How we use it</h3>
          <ul>
            <li>To prepare, pack and deliver your order and to contact you about it.</li>
            <li>To send payment links and order updates by WhatsApp or email.</li>
            <li>To answer your questions and improve our products and website.</li>
            <li>To send our newsletter if you choose to join — you can unsubscribe at any time.</li>
          </ul>
          <h3>Who we share it with</h3>
          <p>We share only what is needed with riders, couriers and payment providers to complete your order. We do not sell your personal information.</p>
          <h3>How long we keep it</h3>
          <p>We keep order records for as long as needed for accounting and customer care, and delete or anonymise them when no longer required. Messages are kept for up to 24 months.</p>
          <h3>Your rights</h3>
          <p>You can ask to see, correct or delete the personal information we hold about you by emailing <a href="mailto:<?= e($site['contact']['email']) ?>" style="text-decoration:underline;text-underline-offset:3px"><?= e($site['contact']['email']) ?></a>. We may need to verify your identity before acting on a request.</p>
        </section>

        <!-- Terms -->
        <section class="policy-section" id="terms" aria-labelledby="termsTitle">
          <h2 id="termsTitle">Terms of service</h2>
          <p class="updated">Last updated: December 2026</p>
          <h3>About orders</h3>
          <p>When you place an order through this website, we reserve your items and confirm stock before sending a secure Mobile Money or card payment link via WhatsApp or email. Your order is dispatched once payment is confirmed.</p>
          <h3>Prices and availability</h3>
          <ul>
            <li>All prices are shown in Ghana cedis (GH₵) and include applicable taxes unless stated otherwise.</li>
            <li>Prices, bundle contents and availability may change without notice. We may correct obvious pricing errors before confirming an order.</li>
            <li>If a bundle item is unavailable, we may substitute it with a product of equal or greater value and will tell you first.</li>
          </ul>
          <h3>Product information</h3>
          <p>Our products are cosmetics and food supplements, not medicines. They are not intended to diagnose, treat, cure or prevent any disease. Always read the label, keep products out of reach of children and speak with a healthcare professional if you are pregnant, breastfeeding, taking medication or managing a health condition. Patch-test new skin products first.</p>
          <h3>Using the site</h3>
          <p>You agree to use this website lawfully and to provide accurate information when placing an order or sending an enquiry. You must be 18 or older to place an order. We may update these terms; the “last updated” date above shows when they last changed.</p>
          <h3>Governing law</h3>
          <p>These terms are intended to be governed by the laws of the Republic of Ghana. Any dispute would first be raised with us directly at <a href="mailto:<?= e($site['contact']['email']) ?>" style="text-decoration:underline;text-underline-offset:3px"><?= e($site['contact']['email']) ?></a> so we can try to resolve it.</p>
        </section>

        <!-- Cookies -->
        <section class="policy-section" id="cookies" aria-labelledby="cookiesTitle">
          <h2 id="cookiesTitle">Cookies</h2>
          <p class="updated">Last updated: December 2026</p>
          <p>Cookies are small text files stored by your browser. We keep ours to a minimum.</p>
          <h3>Cookies we use</h3>
          <ul>
            <li><strong>Session cookie (essential):</strong> remembers your bag, applied discount code, form security token and your most recent order while you browse. It expires when you close your browser or after a short period of inactivity.</li>
            <li><strong>No advertising or tracking cookies</strong> are set by this site, and no third-party analytics scripts are loaded.</li>
          </ul>
          <h3>Managing cookies</h3>
          <p>You can block or delete cookies in your browser settings at any time. If you block the essential session cookie, the bag and checkout will not work properly. If we add optional analytics or marketing tools in future, we will ask for your consent first and update this page.</p>
        </section>
      </div>
    </div>
  </div>
</section>

<?php render_partial('footer'); ?>
