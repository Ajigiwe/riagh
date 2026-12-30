<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$errors = [];
$old = [
    'name'      => '',
    'email'     => '',
    'phone'     => '',
    'topic'     => '',
    'order_ref' => '',
    'message'   => '',
];
$topics = ['Order question', 'Product advice', 'Stockist or wholesale', 'Press & partnerships', 'Something else'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $key => $default) {
        $old[$key] = trim((string) ($_POST[$key] ?? $default));
    }
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        $errors['form'] = 'Your session expired. Please refresh the page and send your message again.';
    }
    if (trim((string) ($_POST['website'] ?? '')) !== '') {
        $errors['form'] = 'Something went wrong. Please try again.';
    }
    if ($old['name'] === '') {
        $errors['name'] = 'Please tell us your name.';
    }
    if ($old['email'] === '' || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if ($old['topic'] === '' || !in_array($old['topic'], $topics, true)) {
        $errors['topic'] = 'Please choose a topic so we can route your message.';
    }
    if ($old['message'] === '' || mb_strlen($old['message']) < 10) {
        $errors['message'] = 'Please add a little more detail (at least 10 characters).';
    }

    if (empty($errors)) {
        log_entry('messages.json', [
            'name'      => $old['name'],
            'email'     => $old['email'],
            'phone'     => $old['phone'],
            'topic'     => $old['topic'],
            'order_ref' => $old['order_ref'],
            'message'   => $old['message'],
        ]);
        flash('success', 'Thank you, ' . $old['name'] . '! Your message is with the studio — we usually reply within one working day.');
        redirect('contact.php#form');
    }
    http_response_code(422);
}

$fieldError = static fn(string $key): string => isset($errors[$key]) ? ' has-error' : '';
$errAttr = static function (string $key) use ($errors): string {
    return isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';
};

$pageTitle       = 'Contact — riahgh';
$pageDescription = 'Questions about a supplement, an order or wholesale? Message the riahgh studio in Accra by WhatsApp, email or our contact form.';
$pageKey         = 'contact';
$bodyClass       = 'page-contact';
render_partial('header');
?>

<section class="page-hero">
  <span class="page-hero__art" aria-hidden="true"></span>
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <span aria-current="page">Contact</span>
    </nav>
    <div class="page-hero__inner">
      <p class="eyebrow">Say hello</p>
      <h1>We’re a message <em>away.</em></h1>
      <p class="page-hero__lead">Questions about a supplement, an order, or which cleanser suits your skin? Message the studio and a real person — usually Rita or someone on her small team — will get back to you.</p>
    </div>
  </div>
</section>

<section class="section section--flush-top" style="padding-top:clamp(22px,3vw,34px)" aria-label="Contact options">
  <div class="container">
    <div class="contact-layout">
      <div class="contact-cards reveal reveal--left" data-reveal>
        <a class="contact-card" href="<?= e(whatsapp_link('Hi riahgh! I have a question.')) ?>" target="_blank" rel="noopener">
          <span class="contact-card__icon"><?= icon('whatsapp') ?></span>
          <span>
            <strong>WhatsApp</strong>
            <span><?= e($site['contact']['whatsapp_display']) ?></span>
            <small>Fastest way to reach us · replies during studio hours</small>
          </span>
        </a>
        <a class="contact-card" href="mailto:<?= e($site['contact']['email']) ?>">
          <span class="contact-card__icon"><?= icon('mail') ?></span>
          <span>
            <strong>Email</strong>
            <span><?= e($site['contact']['email']) ?></span>
            <small>Best for order updates, press and longer questions</small>
          </span>
        </a>
        <div class="contact-card">
          <span class="contact-card__icon"><?= icon('pin') ?></span>
          <span>
            <strong>The studio</strong>
            <span><?= e($site['contact']['address']) ?></span>
            <small>Pick-up orders: Monday–Friday, 9am–5pm · please wait for our “ready” message before visiting</small>
          </span>
        </div>
        <div class="contact-card">
          <span class="contact-card__icon"><?= icon('clock') ?></span>
          <span>
            <strong>Studio hours</strong>
            <span><?= e($site['contact']['hours']) ?></span>
            <small>Closed on public holidays. Dispatch days: <?= e($site['shipping']['dispatch_days']) ?>.</small>
          </span>
        </div>
        <div class="contact-aside-note">
          <h3>Ordering on WhatsApp?</h3>
          <p>Send us the supplement name, your delivery area or chosen transport point, and your city or region, and we’ll confirm stock, total and the next clearing day. Payment links are sent securely once your order is confirmed.</p>
          <a class="btn btn--light btn--sm" href="<?= e(whatsapp_link('Hi riahgh! I’d like to place an order. I’m interested in: ')) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-xs') ?> Start a WhatsApp order</a>
        </div>
      </div>

      <div class="form-card reveal reveal--right" data-reveal id="form" style="--reveal-delay:100ms">
        <div class="form-card__head">
          <span class="form-card__step" aria-hidden="true"><?= icon('mail', 'icon-sm') ?></span>
          <div>
            <h2>Send us a note</h2>
            <p>Fill in the form and we’ll reply by email or WhatsApp.</p>
          </div>
        </div>

        <?php if (!empty($errors)): ?>
          <div class="flash flash--error" role="alert" style="margin-bottom:16px"><?= icon('info') ?><div><?= e($errors['form'] ?? 'Please check the highlighted fields and try again.') ?></div></div>
        <?php endif; ?>

        <form method="post" action="<?= e(base_url('contact.php')) ?>#form" novalidate>
          <?= csrf_field() ?>
          <div class="honeypot" aria-hidden="true">
            <label for="csite">Leave this field empty</label>
            <input id="csite" type="text" name="website" tabindex="-1" autocomplete="off">
          </div>
          <div class="form-grid">
            <div class="field<?= $fieldError('name') ?>">
              <label for="cName">Your name *</label>
              <input id="cName" type="text" name="name" value="<?= e($old['name']) ?>" autocomplete="name" required<?= $errAttr('name') ?>>
              <span class="field__error" id="err-name"><?= e($errors['name'] ?? '') ?></span>
            </div>
            <div class="field<?= $fieldError('email') ?>">
              <label for="cEmail">Email address *</label>
              <input id="cEmail" type="email" name="email" value="<?= e($old['email']) ?>" autocomplete="email" required<?= $errAttr('email') ?>>
              <span class="field__error" id="err-email"><?= e($errors['email'] ?? '') ?></span>
            </div>
            <div class="field">
              <label for="cPhone">Phone / WhatsApp <span class="opt">(optional)</span></label>
              <input id="cPhone" type="tel" name="phone" value="<?= e($old['phone']) ?>" autocomplete="tel" placeholder="024 000 0000">
            </div>
            <div class="field<?= $fieldError('topic') ?>">
              <label for="cTopic">What’s it about? *</label>
              <select id="cTopic" name="topic" required<?= $errAttr('topic') ?>>
                <option value="">Choose a topic…</option>
                <?php foreach ($topics as $topic): ?>
                  <option value="<?= e($topic) ?>"<?= $old['topic'] === $topic ? ' selected' : '' ?>><?= $topic ?></option>
                <?php endforeach; ?>
              </select>
              <span class="field__error" id="err-topic"><?= e($errors['topic'] ?? '') ?></span>
            </div>
            <div class="field field--full">
              <label for="cOrder">Order reference <span class="opt">(optional)</span></label>
              <input id="cOrder" type="text" name="order_ref" value="<?= e($old['order_ref']) ?>" placeholder="e.g. RG-261221-AB12C">
            </div>
            <div class="field field--full<?= $fieldError('message') ?>">
              <label for="cMessage">Your message *</label>
              <textarea id="cMessage" name="message" placeholder="Tell us how we can help. For product advice, mention your skin type or what you’re looking for." required<?= $errAttr('message') ?>><?= e($old['message']) ?></textarea>
              <span class="field__error" id="err-message"><?= e($errors['message'] ?? '') ?></span>
            </div>
          </div>
          <div class="form-actions">
            <span class="field__hint">We usually reply within one working day.</span>
            <button class="btn btn--primary btn--lg" type="submit">Send message <?= icon('arrow-right', 'icon-xs') ?></button>
          </div>
          <p class="field__hint" style="margin-top:12px">By sending this form you agree to our <a href="<?= e(base_url('policies.php#privacy')) ?>" style="text-decoration:underline;text-underline-offset:3px">privacy policy</a>.</p>
        </form>
      </div>
    </div>
  </div>
</section>

<?php render_partial('footer'); ?>
