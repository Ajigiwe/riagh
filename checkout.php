<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$items = cart_items();
if (empty($items)) {
    flash('info', 'Your bag is empty — add a supplement before checking out.');
    redirect('cart.php');
}

$totals  = cart_totals();
$options = delivery_options();
$regions = ['Greater Accra', 'Ashanti', 'Eastern', 'Western', 'Central', 'Volta', 'Northern', 'Upper East', 'Upper West', 'Bono', 'Ahafo', 'Oti', 'Savannah', 'North East', 'Western North', 'Other'];
$paystackActive = paystack_enabled();

$customer = current_customer();
$custFirst = '';
$custLast  = '';
$custPhone = '';
if ($customer) {
    $parts = preg_split('/\s+/', trim((string) $customer['name']), 2) ?: [];
    $custFirst = $parts[0] ?? '';
    $custLast  = $parts[1] ?? '';
    $custPhone = (string) ($customer['phone'] ?? '');
}

$errors = [];
$old = [
    'first_name'      => $custFirst,
    'last_name'       => $custLast,
    'email'           => '',
    'phone'           => $custPhone,
    'delivery_method' => 'dispatch',
    'transport_point' => '',
    'street'          => '',
    'area'            => '',
    'city'            => '',
    'region'          => 'Greater Accra',
    'landmark'        => '',
    'order_notes'     => '',
    'gift_note'       => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $key => $default) {
        $old[$key] = trim((string) ($_POST[$key] ?? $default));
    }
    $method = $old['delivery_method'];

    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        $errors['form'] = 'Your session expired. Please review your details and try again.';
    }
    if (trim((string) ($_POST['website'] ?? '')) !== '') {
        $errors['form'] = 'Something went wrong. Please try again.';
    }
    if (!isset($options[$method])) {
        $old['delivery_method'] = $method = 'dispatch';
    }
    if ($old['first_name'] === '') {
        $errors['first_name'] = 'Please tell us your first name.';
    }
    if ($old['last_name'] === '') {
        $errors['last_name'] = 'Please tell us your last name.';
    }
    if ($old['email'] === '' || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    $digits = preg_replace('/\D+/', '', $old['phone']) ?? '';
    if ($old['phone'] === '' || strlen($digits) < 9) {
        $errors['phone'] = 'Enter a phone or WhatsApp number we can reach you on (e.g. 024 000 0000).';
    }
    if ($method !== 'pickup') {
        if ($old['city'] === '') {
            $errors['city'] = 'Please add your city or town.';
        }
        if ($old['region'] === '') {
            $errors['region'] = 'Please choose your region.';
        }
    }

    if (empty($errors)) {
        $reference = order_reference();
        $fee       = delivery_fee_for($method, $old['region']);
        $payOnDeliveryFee = delivery_pay_on_delivery_fee($method, $old['region']);
        $createdAt = date('c');
        $isPickup  = $method === 'pickup';
        $totalDue  = $totals['total'] + $fee;
        $order = [
            'reference'   => $reference,
            'created_at'  => $createdAt,
            'status'      => 'pending',
            'customer_id' => $customer['id'] ?? null,
            'customer'    => [
                'first_name' => $old['first_name'],
                'last_name'  => $old['last_name'],
                'email'      => $old['email'],
                'phone'      => $old['phone'],
            ],
            'delivery'    => [
                'method'           => $method,
                'label'            => $options[$method]['label'],
                'eta'              => $options[$method]['eta'],
                'fee'              => $fee,
                'pay_on_delivery_fee' => $payOnDeliveryFee,
                'fee_collection'   => $payOnDeliveryFee > 0 ? 'on_delivery' : ($fee > 0 ? 'included' : 'none'),
                'transport_point'  => $isPickup ? '' : $old['transport_point'],
                'destination_city' => $isPickup ? '' : $old['city'],
                'destination_region' => $isPickup ? '' : $old['region'],
                'transport_fee_note' => $isPickup ? '' : ($payOnDeliveryFee > 0
                    ? 'The ' . money($payOnDeliveryFee) . ' dispatch fee is paid directly to the delivery man on arrival.'
                    : 'Pay the transport company\'s delivery fee when your parcel arrives at your chosen transport point.'),
                'address' => $isPickup ? $site['shipping']['pickup_location'] : [
                    'street'   => $old['street'],
                    'area'     => $old['area'],
                    'city'     => $old['city'],
                    'region'   => $old['region'],
                    'landmark' => $old['landmark'],
                ],
            ],
            'items'       => array_map(static fn(array $i): array => [
                'slug'       => $i['slug'],
                'name'       => $i['name'],
                'qty'        => $i['qty'],
                'price'      => $i['price'],
                'line_total' => $i['line_total'],
            ], cart_items()),
            'subtotal'    => $totals['subtotal'],
            'discount'    => $totals['discount'],
            'coupon'      => $totals['coupon'],
            'delivery_fee'=> $fee,
            'pay_on_delivery_fee' => $payOnDeliveryFee,
            'total'       => $totalDue,
            'order_notes' => $old['order_notes'],
            'gift_note'   => $old['gift_note'],
        ];

        $onlinePayment = $paystackActive && $totalDue > 0;
        $freeOnlineOrder = $paystackActive && $totalDue <= 0;

        if ($onlinePayment) {
            $txReference    = paystack_generate_reference($reference);
            $amountSubunits = paystack_amount_to_subunits($totalDue);
            $order['status']         = 'pending_payment';
            $order['payment_status'] = 'initialized';
            $order['payment'] = [
                'provider'        => 'paystack',
                'mode'            => paystack_mode(),
                'reference'       => $txReference,
                'amount'          => $totalDue,
                'amount_subunits' => $amountSubunits,
                'currency'        => paystack_currency(),
                'status'          => 'initialized',
                'initialized_at'  => $createdAt,
            ];

            if (!log_entry('orders.json', $order)) {
                $errors['form'] = 'We could not save your order right now. Please try again.';
            } else {
                $init = paystack_initialize_order($order);
                if (!$init['ok']) {
                    db_order_delete($reference);
                    unset($_SESSION['pending_order_ref']);
                    $errors['form'] = 'We could not start secure Paystack payment right now. Your bag is safe — please try again in a moment, or order via WhatsApp.';
                } else {
                    $_SESSION['pending_order_ref'] = $reference;
                    redirect((string) $init['authorization_url']);
                }
            }
        } elseif ($freeOnlineOrder) {
            $order['status']         = 'confirmed';
            $order['payment_status'] = 'not_required';
            $order['payment'] = [
                'provider'        => 'none',
                'reference'       => '',
                'amount'          => 0,
                'amount_subunits' => 0,
                'currency'        => paystack_currency(),
                'status'          => 'not_required',
                'completed_at'    => $createdAt,
                'paid_at'         => $createdAt,
            ];
            if (!log_entry('orders.json', $order)) {
                $errors['form'] = 'We could not save your order right now. Please try again.';
            } else {
                sms_notify_order_placed($order);
                $_SESSION['last_order'] = $order;
                unset($_SESSION['pending_order_ref']);
                cart_clear();
                flash('success', 'Order ' . $reference . ' confirmed — check the summary below.');
                redirect('order-complete.php?ref=' . urlencode($reference));
            }
        } else {
            if (!log_entry('orders.json', $order)) {
                $errors['form'] = 'We could not save your order right now. Please try again.';
            } else {
                sms_notify_order_placed($order);
                $_SESSION['last_order'] = $order;
                cart_clear();
                flash('success', 'Order ' . $reference . ' received — check the summary below.');
                redirect('order-complete.php?ref=' . urlencode($reference));
            }
        }
    }
    http_response_code(422);
}

$method  = $old['delivery_method'];
$fee     = delivery_fee_for($method, $old['region']);
$payOnDeliveryFee = delivery_pay_on_delivery_fee($method, $old['region']);
$payable = $totals['total'] + $fee;
$isAccraDestination = region_is_accra($old['region']);
$isOnlineCheckout = $paystackActive && $payable > 0;
$fullName = trim($old['first_name'] . ' ' . $old['last_name']);
$whatsappText = 'Hi riahgh! I’ve just placed an order on the website and I’d like to confirm it.';
$fieldError = static fn(string $key): string => isset($errors[$key]) ? ' has-error' : '';
$errAttr = static function (string $key) use ($errors): string {
    return isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="err-' . e($key) . '"' : '';
};

$pageTitle       = 'Checkout — riahgh';
$pageDescription = $isOnlineCheckout
    ? 'Complete your riahgh order and pay securely via Paystack.'
    : 'Complete your riahgh order. No payment is taken online.';
$pageKey         = 'checkout';
$bodyClass       = 'page-checkout';
render_partial('header');
?>

<section class="page-hero" style="padding-bottom:clamp(18px,2.6vw,28px)">
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <a href="<?= e(base_url('cart.php')) ?>">Your bag</a>
      <span class="sep" aria-hidden="true">/</span>
      <span aria-current="page">Checkout</span>
    </nav>
    <div class="page-hero__inner">
      <p class="eyebrow">Checkout</p>
      <h1>Almost there, <em>let’s get it to you.</em></h1>
      <p class="page-hero__lead"><?= $isOnlineCheckout
          ? 'Share your delivery details, then pay securely on Paystack by Mobile Money, card or bank. Your bag is only cleared once payment is confirmed.'
          : 'Share your delivery details and we’ll save your order with a reference. Our team then confirms stock and sends a secure payment link on WhatsApp or email.' ?></p>
    </div>
  </div>
</section>

<section class="section section--flush-top" style="padding-top:clamp(16px,2.4vw,26px)" aria-label="Checkout">
  <div class="container">
    <?php if (!$customer): ?>
      <div class="flash" style="margin-bottom:18px;background:var(--olive-50);border-color:var(--line)">
        <?= icon('user') ?>
        <div class="checkout-account-note"><strong>Optional:</strong> <a href="<?= e(base_url('account.php?tab=register')) ?>" style="text-decoration:underline;text-underline-offset:3px">Create a free account</a> or <a href="<?= e(base_url('account.php?tab=login')) ?>" style="text-decoration:underline;text-underline-offset:3px">sign in</a> to track orders &amp; unlock promo codes — or continue below as a guest.</div>
      </div>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
      <div class="flash flash--error" role="alert" style="margin-bottom:18px">
        <?= icon('info') ?>
        <div>Please check the highlighted fields below and try again.</div>
      </div>
    <?php endif; ?>

    <form method="post" action="<?= e(base_url('checkout.php')) ?>" data-checkout-form novalidate>
      <?= csrf_field() ?>
      <div class="honeypot" aria-hidden="true">
        <label for="website">Leave this field empty</label>
        <input id="website" type="text" name="website" tabindex="-1" autocomplete="off">
      </div>

      <div class="checkout-layout">
        <div class="checkout-main">
          <!-- 1. Contact -->
          <div class="form-card">
            <div class="form-card__head">
              <span class="form-card__step" aria-hidden="true">1</span>
              <div>
                <h2>Contact details</h2>
                <p><?= $isOnlineCheckout ? 'So we can send your receipt and payment confirmation.' : 'So we can confirm stock and send your payment link.' ?></p>
              </div>
            </div>
            <div class="form-grid">
              <div class="field<?= $fieldError('first_name') ?>">
                <label for="firstName">First name</label>
                <input id="firstName" type="text" name="first_name" value="<?= e($old['first_name']) ?>" autocomplete="given-name" required<?= $errAttr('first_name') ?>>
                <span class="field__error" id="err-first_name"><?= e($errors['first_name'] ?? '') ?></span>
              </div>
              <div class="field<?= $fieldError('last_name') ?>">
                <label for="lastName">Last name</label>
                <input id="lastName" type="text" name="last_name" value="<?= e($old['last_name']) ?>" autocomplete="family-name" required<?= $errAttr('last_name') ?>>
                <span class="field__error" id="err-last_name"><?= e($errors['last_name'] ?? '') ?></span>
              </div>
              <div class="field<?= $fieldError('email') ?>">
                <label for="email">Email address</label>
                <input id="email" type="email" name="email" value="<?= e($old['email']) ?>" autocomplete="email" placeholder="you@email.com" required<?= $errAttr('email') ?>>
                <span class="field__error" id="err-email"><?= e($errors['email'] ?? '') ?></span>
              </div>
              <div class="field<?= $fieldError('phone') ?>">
                <label for="phone">Phone / WhatsApp</label>
                <input id="phone" type="tel" name="phone" value="<?= e($old['phone']) ?>" autocomplete="tel" placeholder="024 000 0000" required<?= $errAttr('phone') ?>>
                <span class="field__error" id="err-phone"><?= e($errors['phone'] ?? '') ?></span>
              </div>
            </div>
          </div>

          <!-- 2. Delivery -->
          <div class="form-card">
            <div class="form-card__head">
              <span class="form-card__step" aria-hidden="true">2</span>
              <div>
                <h2>Delivery method</h2>
                <p>Dispatch to your chosen transport point for <?= e(money(dispatch_fee())) ?>. Within Greater Accra the dispatch fee is paid directly to the delivery man on arrival and is not added to your total. Outside Greater Accra it is added to your order total at checkout.</p>
              </div>
            </div>
            <div class="radio-cards" role="radiogroup" aria-label="Delivery method">
              <?php foreach ($options as $key => $opt):
                  $isChecked = $method === $key;
                  $optFee = (float) $opt['fee'];
                  $isFree = $key === 'pickup';
                  $cardPrice = $isFree ? 'Free' : money($optFee);
                  if ($key === 'dispatch' && $optFee > 0) {
                      $cardPrice = money($optFee) . ($isAccraDestination ? ' · on delivery' : ' · at checkout');
                  } ?>
                <label class="radio-card<?= $isChecked ? ' is-checked' : '' ?>" title="<?= e($opt['note']) ?>">
                  <input type="radio" name="delivery_method" value="<?= e($key) ?>"<?= $isChecked ? ' checked' : '' ?>>
                  <span class="radio-card__top">
                    <strong><?= e($opt['label']) ?></strong>
                    <span class="radio-card__dot" aria-hidden="true"></span>
                  </span>
                  <span class="radio-card__price" data-delivery-price="<?= e($key) ?>"><?= e($cardPrice) ?></span>
                  <small><?= e($opt['eta']) ?> · <?= e($opt['note']) ?></small>
                </label>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- 3. Address -->
          <div class="form-card">
            <div class="form-card__head">
              <span class="form-card__step" aria-hidden="true">3</span>
              <div>
                <h2>Delivery address &amp; destination</h2>
                <p>Tell us where to deliver your parcel.</p>
              </div>
            </div>
            <fieldset class="form-grid" data-address-fieldset style="border:0;padding:0;margin:0;min-width:0">
              <legend class="sr-only">Delivery address and destination</legend>
              <div class="field field--full<?= $fieldError('street') ?>">
                <label for="street">Street / house number <span class="opt">(optional)</span></label>
                <input id="street" type="text" name="street" value="<?= e($old['street']) ?>" autocomplete="address-line1" placeholder="e.g. 14 Mahogany Close"<?= $errAttr('street') ?>>
                <span class="field__error" id="err-street"><?= e($errors['street'] ?? '') ?></span>
              </div>
              <div class="field<?= $fieldError('area') ?>">
                <label for="area">Neighbourhood / area <span class="opt">(optional)</span></label>
                <input id="area" type="text" name="area" value="<?= e($old['area']) ?>" autocomplete="address-line2" placeholder="e.g. East Legon"<?= $errAttr('area') ?>>
                <span class="field__error" id="err-area"><?= e($errors['area'] ?? '') ?></span>
              </div>
              <div class="field<?= $fieldError('city') ?>">
                <label for="city">City / town</label>
                <input id="city" type="text" name="city" value="<?= e($old['city']) ?>" autocomplete="address-level2" placeholder="e.g. Accra"<?= $errAttr('city') ?>>
                <span class="field__error" id="err-city"><?= e($errors['city'] ?? '') ?></span>
              </div>
              <div class="field<?= $fieldError('region') ?>">
                <label for="region">Region</label>
                <select id="region" name="region" autocomplete="address-level1" data-checkout-region<?= $errAttr('region') ?>>
                  <?php foreach ($regions as $region): ?>
                    <option value="<?= e($region) ?>"<?= $old['region'] === $region ? ' selected' : '' ?>><?= e($region) ?></option>
                  <?php endforeach; ?>
                </select>
                <span class="field__error" id="err-region"><?= e($errors['region'] ?? '') ?></span>
              </div>
              <div class="field field--full">
                <label for="landmark">Nearest landmark <span class="opt">(optional)</span></label>
                <input id="landmark" type="text" name="landmark" value="<?= e($old['landmark']) ?>" placeholder="e.g. Opposite the Total filling station">
              </div>
              <div class="field field--full">
                <label for="order_notes">Delivery notes <span class="opt">(optional)</span></label>
                <textarea id="order_notes" name="order_notes" rows="3" placeholder="Gate colour, best time to call, or anything else the transport company should know."><?= e($old['order_notes']) ?></textarea>
              </div>
            </fieldset>
            <div class="form-grid" style="margin-top:14px">
              <div class="field field--full">
                <label for="gift_note">Gift note <span class="opt">(optional — we’ll hand-write it on ivory card)</span></label>
                <textarea id="gift_note" name="gift_note" rows="2" placeholder="e.g. Happy birthday, Ama! Treat yourself."><?= e($old['gift_note']) ?></textarea>
              </div>
            </div>
          </div>

          <div class="form-actions">
            <a class="form-actions__back" href="<?= e(base_url('cart.php')) ?>"><?= icon('arrow-left') ?> Back to bag</a>
            <button class="btn btn--primary btn--lg" type="submit"><?= $isOnlineCheckout ? 'Continue to secure payment' : 'Place order' ?> <?= icon('arrow-right', 'icon-xs') ?></button>
          </div>
          <p class="field__hint" style="margin-top:12px;text-align:right"><?= $isOnlineCheckout
              ? 'You’ll be redirected to Paystack to pay securely. By continuing you agree to our'
              : 'No payment is taken now. By placing this order you agree to our' ?> <a href="<?= e(base_url('policies.php#terms')) ?>" style="text-decoration:underline;text-underline-offset:3px">terms</a> and <a href="<?= e(base_url('policies.php#privacy')) ?>" style="text-decoration:underline;text-underline-offset:3px">privacy policy</a>.</p>
        </div>

        <!-- Summary -->
        <aside class="checkout-aside" aria-label="Order summary">
          <div class="summary-card" data-checkout-summary data-subtotal="<?= e((string) $totals['subtotal']) ?>" data-discount="<?= e((string) $totals['discount']) ?>">
            <h2>Your order</h2>
            <ul class="summary-items">
              <?php foreach ($items as $item): ?>
                <li class="summary-item">
                  <span class="summary-item__img">
                    <img src="<?= e(base_url($item['image'])) ?>" alt="" width="48" height="60">
                    <span><?= (int) $item['qty'] ?></span>
                  </span>
                  <span class="summary-item__name"><?= e($item['name']) ?><small><?= e($item['subtitle']) ?></small></span>
                  <strong><?= e(money($item['line_total'])) ?></strong>
                </li>
              <?php endforeach; ?>
            </ul>
            <div class="summary-rows">
              <p class="summary-row"><span>Subtotal</span><strong><?= e(money($totals['subtotal'])) ?></strong></p>
              <?php if (($totals['auto_discount'] ?? 0) > 0): ?>
                <p class="summary-row summary-row--discount"><span>Online order discount</span><strong>−<?= e(money($totals['auto_discount'])) ?></strong></p>
              <?php endif; ?>
              <?php if (($totals['coupon_discount'] ?? 0) > 0 && $totals['coupon']): ?>
                <p class="summary-row summary-row--discount"><span>Discount (<?= e((string) $totals['coupon']) ?>)</span><strong>−<?= e(money($totals['coupon_discount'])) ?></strong></p>
              <?php endif; ?>
              <?php $deliverySummaryLabel = $options[$method]['summary_label'] ?? $options[$method]['label']; ?>
              <p class="summary-row" data-summary-delivery-row<?= $payOnDeliveryFee > 0 ? ' hidden' : '' ?>><span data-summary-delivery-label><?= e($deliverySummaryLabel) ?></span><strong data-summary-delivery><?= $fee > 0 ? e(money($fee)) : 'Free' ?></strong></p>
              <p class="summary-row summary-row--total"><span>Total due</span><strong data-summary-total><?= e(money($payable)) ?></strong></p>
              <p class="summary-row summary-row--muted" data-summary-paydelivery-row<?= $payOnDeliveryFee <= 0 ? ' hidden' : '' ?>><span>Dispatch fee · paid to delivery man on arrival</span><strong data-summary-paydelivery><?= e(money($payOnDeliveryFee > 0 ? $payOnDeliveryFee : dispatch_fee())) ?></strong></p>
            </div>
            <p class="summary-card__note"><?= icon('lock') ?><span><?= $isOnlineCheckout
                ? 'You’ll pay securely on Paystack by Mobile Money, card or bank. We never see or store your full card details, and your order is confirmed as soon as payment succeeds.'
                : 'After you place the order, we’ll send a secure Mobile Money or card payment link on WhatsApp before dispatch. Nothing is charged today.' ?></span></p>
          </div>

          <div class="summary-card" style="padding:20px 24px">
            <p style="font-size:.82rem;color:var(--muted);line-height:1.6;display:flex;gap:8px"><span style="flex:none;color:var(--olive)"><?= icon('truck', 'icon-xs') ?></span> <span><strong style="color:var(--olive-ink)">Dispatch days:</strong> <?= e($site['shipping']['dispatch_days']) ?>. We send your parcel to your chosen transport point. Within Greater Accra the dispatch fee is paid to the delivery man on arrival; outside Greater Accra the transport company’s delivery fee is payable by you when your parcel arrives in your city or region.</span></p>
          </div>
        </aside>
      </div>

      <div class="checkout-sticky" aria-label="Order total and place order">
        <div class="checkout-sticky__total">
          <span><?= $isOnlineCheckout ? 'Total to pay' : 'Total due' ?></span>
          <strong data-checkout-sticky-total><?= e(money($payable)) ?></strong>
        </div>
        <button class="btn btn--primary" type="submit"><?= $isOnlineCheckout ? 'Pay securely' : 'Place order' ?> <?= icon('arrow-right', 'icon-xs') ?></button>
      </div>
    </form>
  </div>
</section>

<?php render_partial('footer'); ?>
