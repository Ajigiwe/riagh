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
    'city'            => '',
    'region'          => 'Greater Accra',
    'delivery_area'   => 'accra',
    'fee_payment'     => 'checkout',
    'landmark'        => '',
    'order_notes'     => '',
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
    if ($method !== 'pickup' && region_is_accra($old['region'])) {
        $old['delivery_area'] = accra_delivery_area_key($old['delivery_area']);
        if (!in_array($old['fee_payment'], ['checkout', 'on_arrival'], true)) {
            $old['fee_payment'] = 'checkout';
        }
    } else {
        $old['delivery_area'] = 'accra';
        $old['fee_payment']   = 'checkout';
    }

    if (empty($errors)) {
        $reference = order_reference();
        $isPickup  = $method === 'pickup';
        $isAccraDestination = region_is_accra($old['region']);
        $deliveryArea = $isAccraDestination ? accra_delivery_area_key($old['delivery_area']) : 'accra';
        $feePayment = $isAccraDestination ? $old['fee_payment'] : 'checkout';
        $quotedFee = delivery_fee_for($method, $old['region'], $deliveryArea);
        $payOnDeliveryFee = delivery_pay_on_delivery_fee($method, $old['region'], $deliveryArea, $feePayment);
        $fee = delivery_fee_at_checkout($method, $old['region'], $deliveryArea, $feePayment);
        $deliveryAreaLabel = ($isAccraDestination && $method === 'dispatch') ? accra_delivery_area_label($deliveryArea) : '';
        $feeNote = '';
        if (!$isPickup) {
            if ($isAccraDestination) {
                $feeNote = $payOnDeliveryFee > 0
                    ? 'The ' . money($payOnDeliveryFee) . ' local delivery fee for ' . $deliveryAreaLabel . ' is payable to the delivery rider when your order arrives.'
                    : 'Includes the ' . money($fee) . ' local delivery fee for ' . $deliveryAreaLabel . '.';
            } else {
                $feeNote = 'The ' . money($fee) . ' station dispatch fee only sends your parcel to your chosen transport station. The delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.';
            }
        }
        $createdAt = date('c');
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
                'quoted_fee'       => $quotedFee,
                'pay_on_delivery_fee' => $payOnDeliveryFee,
                'fee_collection'   => $payOnDeliveryFee > 0 ? 'on_arrival' : ($fee > 0 ? 'included' : 'none'),
                'fee_payment'      => $payOnDeliveryFee > 0 ? 'on_arrival' : 'checkout',
                'delivery_area'    => $deliveryAreaLabel,
                'delivery_area_key' => $deliveryAreaLabel !== '' ? $deliveryArea : '',
                'transport_point'  => $isPickup ? '' : $old['transport_point'],
                'destination_city' => $isPickup ? '' : $old['city'],
                'destination_region' => $isPickup ? '' : $old['region'],
                'transport_fee_note' => $feeNote,
                'address' => $isPickup ? $site['shipping']['pickup_location'] : [
                    'city'     => $old['city'],
                    'region'   => $old['region'],
                    'landmark' => $old['landmark'],
                ],
            ],
            'items'       => array_map(static fn(array $i): array => [
                'slug'       => $i['slug'],
                'name'       => $i['name'],
                'image'      => $i['image'],
                'qty'        => $i['qty'],
                'price'      => $i['price'],
                'line_total' => $i['line_total'],
            ], cart_items()),
            'subtotal'    => $totals['subtotal'],
            'discount'    => $totals['discount'],
            'promo_label' => $totals['auto_discount'] > 0 ? (string) ($totals['auto_discount_label'] ?? '') : '',
            'coupon'      => $totals['coupon'],
            'delivery_fee'=> $fee,
            'pay_on_delivery_fee' => $payOnDeliveryFee,
            'total'       => $totalDue,
            'order_notes' => $old['order_notes'],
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
$isAccraDestination = region_is_accra($old['region']);
$deliveryArea = $isAccraDestination ? accra_delivery_area_key($old['delivery_area']) : 'accra';
$feePayment = $isAccraDestination && in_array($old['fee_payment'], ['checkout', 'on_arrival'], true) ? $old['fee_payment'] : 'checkout';
$quotedDeliveryFee = delivery_fee_for($method, $old['region'], $deliveryArea);
$payOnDeliveryFee = delivery_pay_on_delivery_fee($method, $old['region'], $deliveryArea, $feePayment);
$feeAtCheckout = delivery_fee_at_checkout($method, $old['region'], $deliveryArea, $feePayment);
$payable = $totals['total'] + $feeAtCheckout;
$deliveryAreaLabel = ($isAccraDestination && $method === 'dispatch') ? accra_delivery_area_label($deliveryArea) : '';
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
          <!-- Contact & delivery -->
          <div class="form-card">
            <div class="form-card__head">
              <span class="form-card__step" aria-hidden="true"><?= icon('user', 'icon-sm') ?></span>
              <div>
                <h2>Contact &amp; delivery details</h2>
                <p><?= $isOnlineCheckout ? 'So we can send your receipt, confirm payment and get your order to you.' : 'So we can confirm stock, send your payment link and get your order to you.' ?></p>
              </div>
            </div>

            <div class="form-section">
              <div class="form-section__head">
                <h3>Contact details</h3>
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

            <div class="form-section">
              <div class="form-section__head">
                <h3>Delivery method</h3>
                <p>Local delivery within Greater Accra, or transport station dispatch outside Greater Accra. The fee is shown for your destination below.</p>
              </div>
              <div class="radio-cards" role="radiogroup" aria-label="Delivery method">
                <?php foreach ($options as $key => $opt):
                    $isChecked = $method === $key;
                    $cardPrice = 'Free';
                    $optNote = $opt['note'];
                    if ($key === 'dispatch') {
                        if ($isAccraDestination) {
                            $cardPrice = money($quotedDeliveryFee) . ($payOnDeliveryFee > 0 ? ' · on arrival' : ' · at checkout');
                            $optNote = $payOnDeliveryFee > 0
                                ? 'Local delivery to ' . $deliveryAreaLabel . '. Pay the fee to the rider on arrival.'
                                : 'Local delivery to ' . $deliveryAreaLabel . '. Fee included at checkout.';
                        } else {
                            $cardPrice = $quotedDeliveryFee > 0 ? money($quotedDeliveryFee) . ' · at checkout' : 'Free';
                            $optNote = $quotedDeliveryFee > 0
                                ? money($quotedDeliveryFee) . ' only sends your parcel to your chosen transport station. The delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.'
                                : $optNote;
                        }
                    } ?>
                  <label class="radio-card<?= $isChecked ? ' is-checked' : '' ?>" title="<?= e($optNote) ?>">
                    <input type="radio" name="delivery_method" value="<?= e($key) ?>"<?= $isChecked ? ' checked' : '' ?>>
                    <span class="radio-card__top">
                      <strong><?= e($opt['label']) ?></strong>
                      <span class="radio-card__dot" aria-hidden="true"></span>
                    </span>
                    <span class="radio-card__price" data-delivery-price="<?= e($key) ?>"><?= e($cardPrice) ?></span>
                    <small data-delivery-note="<?= e($key) ?>" data-delivery-eta="<?= e($opt['eta']) ?>"><?= e($opt['eta']) ?> · <?= e($optNote) ?></small>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="form-section">
              <div class="form-section__head">
                <h3>Delivery destination</h3>
                <p>Tell us where to deliver your parcel.</p>
              </div>
              <fieldset class="form-grid" data-address-fieldset style="border:0;padding:0;margin:0;min-width:0">
                <legend class="sr-only">Delivery destination</legend>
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
                <div class="field field--full" data-accra-only<?= $isAccraDestination ? '' : ' hidden' ?>>
                  <label for="deliveryArea">Delivery area in Greater Accra</label>
                  <select id="deliveryArea" name="delivery_area" data-checkout-area>
                    <?php foreach (accra_delivery_areas() as $areaKey => $area): ?>
                      <option value="<?= e($areaKey) ?>"<?= $deliveryArea === $areaKey ? ' selected' : '' ?>><?= e($area['label']) ?> — <?= e(money((float) $area['fee'])) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <span class="field__hint">Kasoa, Tema and Afienya are <?= e(money(accra_delivery_fee('tema'))) ?>. Other Greater Accra areas are <?= e(money(accra_delivery_fee('accra'))) ?>.</span>
                </div>
                <div class="field field--full" data-accra-only<?= $isAccraDestination ? '' : ' hidden' ?>>
                  <label id="feePaymentLabel">How do you want to pay the delivery fee?</label>
                  <div class="radio-cards radio-cards--2" role="radiogroup" aria-labelledby="feePaymentLabel">
                    <label class="radio-card<?= $feePayment === 'checkout' ? ' is-checked' : '' ?>">
                      <input type="radio" name="fee_payment" value="checkout"<?= $feePayment === 'checkout' ? ' checked' : '' ?>>
                      <span class="radio-card__top">
                        <strong>Pay at checkout</strong>
                        <span class="radio-card__dot" aria-hidden="true"></span>
                      </span>
                      <small>Included in your order total today.</small>
                    </label>
                    <label class="radio-card<?= $feePayment === 'on_arrival' ? ' is-checked' : '' ?>">
                      <input type="radio" name="fee_payment" value="on_arrival"<?= $feePayment === 'on_arrival' ? ' checked' : '' ?>>
                      <span class="radio-card__top">
                        <strong>Pay on arrival</strong>
                        <span class="radio-card__dot" aria-hidden="true"></span>
                      </span>
                      <small>Pay the rider when your order reaches you.</small>
                    </label>
                  </div>
                </div>
                <div class="field field--full">
                  <label for="landmark">Nearest landmark <span class="opt">(optional)</span></label>
                  <input id="landmark" type="text" name="landmark" value="<?= e($old['landmark']) ?>" placeholder="e.g. Opposite the Total filling station">
                </div>
                <div class="field field--full">
                  <label for="order_notes">Delivery notes <span class="opt">(optional)</span></label>
                  <textarea id="order_notes" name="order_notes" rows="3" placeholder="Gate colour, best time to call, or anything else the rider or transport company should know."><?= e($old['order_notes']) ?></textarea>
                </div>
              </fieldset>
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
                <p class="summary-row summary-row--discount"><span><?= e(($totals['auto_discount_label'] ?? '') ?: 'Online order discount') ?></span><strong>−<?= e(money($totals['auto_discount'])) ?></strong></p>
              <?php endif; ?>
              <?php if (($totals['coupon_discount'] ?? 0) > 0 && $totals['coupon']): ?>
                <p class="summary-row summary-row--discount"><span>Discount (<?= e((string) $totals['coupon']) ?>)</span><strong>−<?= e(money($totals['coupon_discount'])) ?></strong></p>
              <?php endif; ?>
              <?php
              $deliverySummaryLabel = $options[$method]['summary_label'] ?? $options[$method]['label'];
              if ($method === 'dispatch') {
                  $deliverySummaryLabel = $isAccraDestination
                      ? 'Local delivery fee'
                      : 'Delivery rider fee (to transport station)';
              }
              $showDeliverySummary = $payOnDeliveryFee <= 0;
              ?>
              <p class="summary-row" data-summary-delivery-row<?= $showDeliverySummary ? '' : ' hidden' ?>><span data-summary-delivery-label><?= e($deliverySummaryLabel) ?></span><strong data-summary-delivery><?= $feeAtCheckout > 0 ? e(money($feeAtCheckout)) : 'Free' ?></strong></p>
              <p class="summary-row summary-row--total"><span data-summary-total-label><?= $payOnDeliveryFee > 0 ? 'Total due now' : 'Total due' ?></span><strong data-summary-total><?= e(money($payable)) ?></strong></p>
              <p class="summary-row summary-row--muted" data-summary-payarrival-row<?= $payOnDeliveryFee > 0 ? '' : ' hidden' ?>><span data-summary-payarrival-label>Local delivery fee · pay on arrival</span><strong data-summary-payarrival><?= $payOnDeliveryFee > 0 ? e(money($payOnDeliveryFee)) : '' ?></strong></p>
            </div>
            <p class="summary-card__note"><?= icon('lock') ?><span><?= $isOnlineCheckout
                ? 'You’ll pay securely on Paystack by Mobile Money, card or bank. We never see or store your full card details, and your order is confirmed as soon as payment succeeds.'
                : 'After you place the order, we’ll send a secure Mobile Money or card payment link on WhatsApp before dispatch. Nothing is charged today.' ?></span></p>
          </div>

          <div class="summary-card" style="padding:20px 24px">
            <p style="font-size:.82rem;color:var(--muted);line-height:1.6;display:flex;gap:8px"><span style="flex:none;color:var(--olive)"><?= icon('truck', 'icon-xs') ?></span> <span><strong style="color:var(--olive-ink)">Dispatch days:</strong> <?= e($site['shipping']['dispatch_days']) ?>. <span data-delivery-help><?= e($isAccraDestination
                ? 'Greater Accra: local delivery is ' . money(accra_delivery_fee('accra')) . ', or ' . money(accra_delivery_fee('tema')) . ' for Kasoa, Tema and Afienya. Pay the fee at checkout or to the rider on arrival.'
                : 'Outside Greater Accra: ' . money(dispatch_fee()) . ' only sends your parcel to your chosen transport station. The delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.') ?></span></span></p>
          </div>
        </aside>
      </div>

      <div class="checkout-sticky" aria-label="Order total and place order">
        <div class="checkout-sticky__total">
          <span data-checkout-sticky-label data-default-label="<?= e($isOnlineCheckout ? 'Total to pay' : 'Total due') ?>"><?= $payOnDeliveryFee > 0 ? 'Total due now' : ($isOnlineCheckout ? 'Total to pay' : 'Total due') ?></span>
          <strong data-checkout-sticky-total><?= e(money($payable)) ?></strong>
        </div>
        <button class="btn btn--primary" type="submit"><?= $isOnlineCheckout ? 'Pay securely' : 'Place order' ?> <?= icon('arrow-right', 'icon-xs') ?></button>
      </div>
    </form>
  </div>
</section>

<?php render_partial('footer'); ?>
