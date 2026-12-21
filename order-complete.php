<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$order = $_SESSION['last_order'] ?? null;
$ref   = isset($_GET['ref']) ? (string) $_GET['ref'] : '';
if (!is_array($order) || ($ref !== '' && ($order['reference'] ?? '') !== $ref)) {
    $order = null;
}

$pageTitle       = $order ? 'Order ' . $order['reference'] . ' received — riagh' : 'Order not found — riagh';
$pageDescription = 'Your riagh order summary.';
$pageKey         = 'order';
$bodyClass       = 'page-order-complete';
render_partial('header');
?>

<section class="page-hero" style="padding-bottom:10px">
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb" style="justify-content:center">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <span aria-current="page">Order received</span>
    </nav>
  </div>
</section>

<section class="section section--flush-top" style="padding-top:8px">
  <div class="container">
    <div class="order-complete">
      <?php if (!$order): ?>
        <span class="success-mark" style="background:var(--olive-100);color:var(--olive-deep);box-shadow:none"><?= icon('bag') ?></span>
        <h1>We couldn’t find <em>that order.</em></h1>
        <p>Order summaries are stored in your current browser session. If you just placed an order, head back to your bag — otherwise, we’d love to help you start a new ritual.</p>
        <div class="order-complete__actions">
          <a class="btn btn--primary btn--lg" href="<?= e(base_url('shop.php')) ?>">Shop all rituals <?= icon('arrow-right', 'icon-xs') ?></a>
          <a class="btn btn--outline btn--lg" href="<?= e(base_url('contact.php')) ?>">Contact the studio</a>
        </div>
      <?php else:
          $isPickup = $order['delivery']['method'] === 'pickup';
          $address  = $order['delivery']['address'];
          $addressLine = is_array($address)
              ? implode(', ', array_filter([$address['street'] ?? '', $address['area'] ?? '', $address['city'] ?? '', $address['region'] ?? '']))
              : (string) $address;
          $waText = 'Hi riagh! I’ve just placed order ' . $order['reference'] . ' on the website (' . money((float) $order['total']) . '). I’d like to confirm it and arrange payment.'; ?>
        <span class="success-mark" aria-hidden="true"><?= icon('check') ?></span>
        <p class="eyebrow eyebrow--plain" style="justify-content:center">Order received</p>
        <h1>Thank you, <em><?= e($order['customer']['first_name']) ?>.</em></h1>
        <p>Your order is saved and your bag is now clear. Keep your reference below — our team will confirm stock and send a secure Mobile Money or card payment link on WhatsApp or email before dispatch. <strong>No payment has been taken.</strong></p>
        <div class="order-ref"><?= icon('sparkle', 'icon-xs') ?> Order reference <strong><?= e($order['reference']) ?></strong></div>

        <div class="order-card">
          <h2>Your order</h2>
          <div class="order-lines">
            <?php foreach ($order['items'] as $item): ?>
              <div class="order-line">
                <span><?= e($item['name']) ?> <span class="muted">× <?= (int) $item['qty'] ?></span></span>
                <strong><?= e(money((float) $item['line_total'])) ?></strong>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="summary-rows" style="margin-bottom:0">
            <p class="summary-row"><span>Subtotal</span><strong><?= e(money((float) $order['subtotal'])) ?></strong></p>
            <?php if ((float) $order['discount'] > 0): ?>
              <p class="summary-row summary-row--discount"><span>Discount (<?= e((string) $order['coupon']) ?>)</span><strong>−<?= e(money((float) $order['discount'])) ?></strong></p>
            <?php endif; ?>
            <p class="summary-row"><span>Delivery · <?= e($order['delivery']['label']) ?></span><strong><?= (float) $order['delivery_fee'] > 0 ? e(money((float) $order['delivery_fee'])) : 'Free' ?></strong></p>
            <p class="summary-row summary-row--total"><span>Total due</span><strong><?= e(money((float) $order['total'])) ?></strong></p>
          </div>

          <div class="order-meta">
            <div>
              <strong><?= $isPickup ? 'Pick-up from' : 'Delivering to' ?></strong>
              <span><?= e($addressLine) ?><?php if (is_array($address) && !empty($address['landmark'])): ?><br>Near <?= e($address['landmark']) ?><?php endif; ?></span>
            </div>
            <div>
              <strong>Delivery estimate</strong>
              <span><?= e($order['delivery']['eta']) ?><?php if ($isPickup): ?><br>Monday–Friday, 9am–5pm<?php endif; ?></span>
            </div>
            <div>
              <strong>Confirmation sent to</strong>
              <span><?= e($order['customer']['email']) ?><br><?= e($order['customer']['phone']) ?></span>
            </div>
          </div>
          <?php if (!empty($order['gift_note'])): ?>
            <p style="margin-top:16px;padding-top:14px;border-top:1px dashed var(--line);font-size:.86rem;color:var(--ink-soft)"><strong style="color:var(--olive-ink)">Gift note:</strong> “<?= e($order['gift_note']) ?>”</p>
          <?php endif; ?>
          <?php if (!empty($order['order_notes'])): ?>
            <p style="margin-top:10px;font-size:.86rem;color:var(--ink-soft)"><strong style="color:var(--olive-ink)">Delivery notes:</strong> <?= e($order['order_notes']) ?></p>
          <?php endif; ?>
        </div>

        <ol class="next-steps">
          <li><span>1</span><div><strong>We confirm your order.</strong> A member of Rita’s team checks stock and replies on WhatsApp or email — usually within one working day.</div></li>
          <li><span>2</span><div><strong>You pay securely.</strong> We send a Mobile Money or card payment link. Your order is packed once payment is confirmed.</div></li>
          <li><span>3</span><div><strong>It leaves the studio.</strong> Dispatches happen every <?= e($site['shipping']['dispatch_days']) ?>. We send a tracking reference (and your rider’s number for Accra) on dispatch day.</div></li>
        </ol>

        <div class="order-complete__actions">
          <a class="btn btn--primary btn--lg" href="<?= e(whatsapp_link($waText)) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-sm') ?> Confirm on WhatsApp</a>
          <a class="btn btn--outline btn--lg" href="<?= e(base_url('shop.php')) ?>">Continue shopping</a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php render_partial('footer'); ?>
