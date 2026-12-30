<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$ref = trim((string) ($_GET['ref'] ?? ''));
$sessionOrder = is_array($_SESSION['last_order'] ?? null) ? $_SESSION['last_order'] : null;
if ($ref === '' && $sessionOrder) {
    $ref = (string) ($sessionOrder['reference'] ?? '');
}

$order = null;
if ($ref !== '') {
    $found = db_order_find($ref);
    if ($found && paystack_can_view_order($found)) {
        $order = $found;
    } elseif ($sessionOrder && ($sessionOrder['reference'] ?? '') === $ref) {
        $order = $sessionOrder;
    }
}
if ($order) {
    $_SESSION['last_order'] = $order;
}

$isPaid         = $order ? paystack_order_is_paid($order) : false;
$isNoPaymentDue = $order && (
    (($order['payment']['provider'] ?? '') === 'none')
    || (($order['payment']['status'] ?? '') === 'not_required')
);
$confirmed      = $isPaid || $isNoPaymentDue;
$isPaystack     = $order && (($order['payment']['provider'] ?? '') === 'paystack');
$paymentSummary = $order ? paystack_payment_summary($order) : ['label' => '', 'tone' => ''];
$paidAt         = $order ? (string) ($order['payment']['paid_at'] ?? ($order['paid_at'] ?? '')) : '';
$payRef         = $order ? (string) ($order['payment']['reference'] ?? '') : '';
$payChannel     = $order ? trim((string) ($order['payment']['channel'] ?? '')) : '';

$pageTitle = !$order
    ? 'Order not found — riahgh'
    : ($confirmed ? 'Order ' . $order['reference'] . ' confirmed — riahgh' : 'Order ' . $order['reference'] . ' received — riahgh');
$pageDescription = 'Your riahgh order summary.';
$pageKey         = 'order';
$bodyClass       = 'page-order-complete';
render_partial('header');
?>

<section class="page-hero" style="padding-bottom:10px">
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb" style="justify-content:center">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <span aria-current="page"><?= $confirmed ? 'Order confirmed' : 'Order received' ?></span>
    </nav>
  </div>
</section>

<section class="section section--flush-top" style="padding-top:8px">
  <div class="container">
    <div class="order-complete">
      <?php if (!$order): ?>
        <span class="success-mark" style="background:var(--olive-100);color:var(--olive-deep);box-shadow:none"><?= icon('bag') ?></span>
        <h1>We couldn’t find <em>that order.</em></h1>
        <p>Order summaries are only shown in the browser that placed the order, or when you sign in to your account. If you just placed an order, head back to your bag — otherwise, we’d love to help you start a new supplement.</p>
        <div class="order-complete__actions">
          <a class="btn btn--primary btn--lg" href="<?= e(base_url('shop.php')) ?>">Shop all supplements <?= icon('arrow-right', 'icon-xs') ?></a>
          <a class="btn btn--outline btn--lg" href="<?= e(base_url('contact.php')) ?>">Contact the studio</a>
        </div>
      <?php else:
          $methodOrder = (string) ($order['delivery']['method'] ?? '');
          $isPickup = $methodOrder === 'pickup';
          $isDispatch = $methodOrder === 'dispatch';
          $payOnDeliveryFee = order_pay_on_delivery_fee($order);
          $orderIsAccra = order_delivery_is_accra($order);
          $deliveryAreaLabel = trim((string) ($order['delivery']['delivery_area'] ?? ''));
          if ($payOnDeliveryFee > 0) {
              $arrivalText = 'the delivery fee is paid directly to the delivery rider on arrival.';
          } elseif ($isDispatch && $orderIsAccra) {
              $arrivalText = 'your local delivery fee is already included in the total.';
          } elseif ($isDispatch) {
              $arrivalText = 'the station dispatch fee only covers sending your parcel to the transport station; the delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.';
          } else {
              $arrivalText = 'we will message you when your order is ready.';
          }
          if ($isPickup) {
              $stepDetails = 'We send your pick-up details; ' . $arrivalText;
          } elseif ($isDispatch && $orderIsAccra) {
              $stepDetails = 'We send your tracking reference and delivery updates; ' . $arrivalText;
          } else {
              $stepDetails = 'We send your tracking reference and chosen transport point details; ' . $arrivalText;
          }
          $transportPoint = trim((string) ($order['delivery']['transport_point'] ?? ''));
          $address  = $order['delivery']['address'];
          $addressLine = is_array($address)
              ? implode(', ', array_filter([$address['street'] ?? '', $address['area'] ?? '', $address['city'] ?? '', $address['region'] ?? '']))
              : (string) $address;
          $waItems = [];
          foreach ((array) ($order['items'] ?? []) as $it) {
              $waItems[] = '• ' . ($it['name'] ?? '') . ' × ' . (int) ($it['qty'] ?? 1) . ' — ' . money((float) ($it['line_total'] ?? 0));
          }
          $waLines = [
              'Hi Riah Essentials! I\'ve just placed order ' . $order['reference'] . ':',
              '',
              'Items:',
              implode("\n", $waItems),
              '',
          ];
          if ((float) ($order['discount'] ?? 0) > 0) {
              $discountMeta = !empty($order['coupon']) ? (string) $order['coupon'] : (string) ($order['promo_label'] ?? '');
              $waLines[] = 'Discount' . ($discountMeta !== '' ? ' (' . $discountMeta . ')' : '') . ': −' . money((float) $order['discount']);
          }
          $waFee = (float) ($order['delivery_fee'] ?? 0);
          if ($payOnDeliveryFee > 0) {
              $waLines[] = 'Delivery fee: ' . money($payOnDeliveryFee) . ' (payable to the delivery rider on arrival)';
          } else {
              $waLines[] = ($isDispatch ? ($orderIsAccra ? 'Local delivery fee' : 'Delivery rider fee') : 'Delivery') . ': ' . ($order['delivery']['label'] ?? '') . ' (' . ($waFee > 0 ? money($waFee) . ($isDispatch && !$orderIsAccra ? ' — to transport station only' : '') : ($isDispatch && !$orderIsAccra ? 'No rider fee' : 'Free')) . ')';
          }
          if ($transportPoint !== '') {
              $waLines[] = 'Transport point: ' . $transportPoint;
          }
          if ($addressLine !== '') {
              $waLines[] = ($isPickup ? 'Pick-up at: ' : 'Destination: ') . $addressLine;
          }
          if ($payOnDeliveryFee > 0) {
              $waLines[] = 'Note: The ' . money($payOnDeliveryFee) . ' delivery fee is payable to the delivery rider on arrival.';
          } elseif ($isDispatch && $orderIsAccra) {
              $waLines[] = 'Note: Your local delivery fee is included in the total.';
          } elseif ($isDispatch) {
              $waLines[] = 'Note: The station dispatch fee only sends your parcel to the transport station. The delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.';
          }
          $waLines[] = 'Total: ' . money((float) $order['total']);
          $waLines[] = '';
          if ($isPaid) {
              $waLines[] = 'I’ve just paid for this order — please confirm dispatch.';
          } elseif ($isNoPaymentDue) {
              $waLines[] = 'I’ve just placed this order — please confirm it.';
          } else {
              $waLines[] = 'I’d like to confirm it and arrange payment.';
          }
          $waText = implode("\n", $waLines); ?>
        <span class="success-mark" aria-hidden="true"><?= icon('check') ?></span>
        <p class="eyebrow eyebrow--plain" style="justify-content:center"><?= $confirmed ? 'Order confirmed' : 'Order received' ?></p>
        <h1>Thank you, <em><?= e($order['customer']['first_name']) ?>.</em></h1>
        <?php if ($isPaystack && $isPaid): ?>
          <p>Your payment was received securely via Paystack and your order is now confirmed. Keep your reference below — our team will prepare your order and send dispatch updates on WhatsApp or email.</p>
        <?php elseif ($isNoPaymentDue): ?>
          <p>Your order is confirmed and no payment is due. Keep your reference below — our team will prepare your order and let you know when it is ready.</p>
        <?php else: ?>
          <p>Your order is saved and your bag is now clear. Keep your reference below — our team will confirm stock and send a secure Mobile Money or card payment link on WhatsApp or email before dispatch. <strong>No payment has been taken.</strong></p>
        <?php endif; ?>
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
              <?php $discountMeta = !empty($order['coupon']) ? (string) $order['coupon'] : (string) ($order['promo_label'] ?? ''); ?>
              <p class="summary-row summary-row--discount"><span>Discount<?= $discountMeta !== '' ? ' (' . e($discountMeta) . ')' : '' ?></span><strong>−<?= e(money((float) $order['discount'])) ?></strong></p>
            <?php endif; ?>
            <?php if ($payOnDeliveryFee <= 0): ?>
              <p class="summary-row"><span><?= $isDispatch ? ($orderIsAccra ? 'Local delivery fee' : 'Delivery rider fee · to transport station') : 'Delivery · ' . e($order['delivery']['label']) ?></span><strong><?= (float) $order['delivery_fee'] > 0 ? e(money((float) $order['delivery_fee'])) : ($isDispatch && !$orderIsAccra ? 'No rider fee' : 'Free') ?></strong></p>
            <?php endif; ?>
            <p class="summary-row summary-row--total"><span><?= $confirmed ? 'Total paid' : ($payOnDeliveryFee > 0 ? 'Total due now' : 'Total due') ?></span><strong><?= e(money((float) $order['total'])) ?></strong></p>
            <?php if ($payOnDeliveryFee > 0): ?>
              <p class="summary-row summary-row--muted"><span>Delivery fee · pay on arrival</span><strong><?= e(money($payOnDeliveryFee)) ?></strong></p>
            <?php endif; ?>
            <?php if (!empty($order['payment'])): ?>
              <p class="summary-row"><span>Payment</span><strong><?= e($paymentSummary['label']) ?></strong></p>
            <?php endif; ?>
          </div>

          <div class="order-meta">
            <div>
              <strong><?= $isPickup ? 'Pick-up from' : ($transportPoint !== '' ? 'Transport point' : 'Delivering to') ?></strong>
              <span><?php if ($transportPoint !== ''): ?><?= e($transportPoint) ?><?php if ($addressLine !== ''): ?><br><span class="muted">Destination: <?= e($addressLine) ?></span><?php endif; ?><?php else: ?><?= e($addressLine) ?><?php endif; ?><?php if ($deliveryAreaLabel !== ''): ?><br><span class="muted">Area: <?= e($deliveryAreaLabel) ?></span><?php endif; ?><?php if (is_array($address) && !empty($address['landmark'])): ?><br>Near <?= e($address['landmark']) ?><?php endif; ?></span>
            </div>
            <div>
              <strong>Delivery estimate</strong>
              <span><?= e($order['delivery']['eta']) ?><?php if ($isPickup): ?><br>Monday–Friday, 9am–5pm<?php elseif ($payOnDeliveryFee > 0): ?><br>Delivery fee <?= e(money($payOnDeliveryFee)) ?> payable to the delivery rider on arrival<?php elseif ($isDispatch && $orderIsAccra): ?><br>Local delivery to your area<?php elseif ($isDispatch): ?><br>Station dispatch only · delivery to your location payable separately<?php endif; ?></span>
            </div>
            <div>
              <strong>Confirmation sent to</strong>
              <span><?= e($order['customer']['email']) ?><br><?= e($order['customer']['phone']) ?></span>
            </div>
            <?php if (!empty($order['payment'])): ?>
              <div>
                <strong>Payment</strong>
                <span><?= e($paymentSummary['label']) ?><?php if ($payChannel !== ''): ?><br><?= e(ucwords(str_replace('_', ' ', $payChannel))) ?><?php endif; ?><?php if ($isPaid && $paidAt !== ''): ?><br><?= e(date('j M Y, H:i', strtotime($paidAt))) ?><?php endif; ?></span>
              </div>
            <?php endif; ?>
          </div>
          <?php if ($isPaystack && $payRef !== ''): ?>
            <p style="margin-top:16px;padding-top:14px;border-top:1px dashed var(--line);font-size:.82rem;color:var(--muted)"><strong style="color:var(--olive-ink)">Payment reference:</strong> <span class="mono"><?= e($payRef) ?></span></p>
          <?php endif; ?>
          <?php if (!empty($order['gift_note'])): ?>
            <p style="margin-top:16px;padding-top:14px;border-top:1px dashed var(--line);font-size:.86rem;color:var(--ink-soft)"><strong style="color:var(--olive-ink)">Gift note:</strong> “<?= e($order['gift_note']) ?>”</p>
          <?php endif; ?>
          <?php if (!empty($order['order_notes'])): ?>
            <p style="margin-top:10px;font-size:.86rem;color:var(--ink-soft)"><strong style="color:var(--olive-ink)">Delivery notes:</strong> <?= e($order['order_notes']) ?></p>
          <?php endif; ?>
        </div>

        <ol class="next-steps">
          <?php if ($isPaystack && $isPaid): ?>
            <li><span>1</span><div><strong>Payment confirmed.</strong> We received your payment securely via Paystack and your order is now confirmed.</div></li>
            <li><span>2</span><div><strong>We pack your order.</strong> A member of Rita’s team prepares it and messages you on WhatsApp or email if we need anything.</div></li>
            <li><span>3</span><div><strong>It leaves the studio.</strong> Orders are cleared every <?= e($site['shipping']['dispatch_days']) ?>. <?= e($stepDetails) ?></div></li>
          <?php elseif ($isNoPaymentDue): ?>
            <li><span>1</span><div><strong>Order confirmed.</strong> No payment is due and your order is now confirmed.</div></li>
            <li><span>2</span><div><strong>We pack your order.</strong> A member of Rita’s team prepares it and messages you on WhatsApp or email if we need anything.</div></li>
            <li><span>3</span><div><strong>It leaves the studio.</strong> Orders are cleared every <?= e($site['shipping']['dispatch_days']) ?>. <?= e($stepDetails) ?></div></li>
          <?php else: ?>
            <li><span>1</span><div><strong>We confirm your order.</strong> A member of Rita’s team checks stock and replies on WhatsApp or email — usually within one working day.</div></li>
            <li><span>2</span><div><strong>You pay securely.</strong> We send a Mobile Money or card payment link. Your order is packed once payment is confirmed.</div></li>
            <li><span>3</span><div><strong>It leaves the studio.</strong> Orders are cleared every <?= e($site['shipping']['dispatch_days']) ?>. <?= e($stepDetails) ?></div></li>
          <?php endif; ?>
        </ol>

        <div class="order-complete__actions">
          <a class="btn btn--primary btn--lg" href="<?= e(whatsapp_link($waText)) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-sm') ?> <?= $confirmed ? 'Message us on WhatsApp' : 'Confirm on WhatsApp' ?></a>
          <a class="btn btn--outline btn--lg" href="<?= e(base_url('receipt.php?ref=' . urlencode($order['reference']))) ?>" target="_blank" rel="noopener">Download receipt</a>
          <a class="btn btn--outline btn--lg" href="<?= e(base_url('shop.php')) ?>">Continue shopping</a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php render_partial('footer'); ?>
