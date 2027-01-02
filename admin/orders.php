<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_perm('orders');

$orders   = jsonl_read('orders.json');
$statuses = order_statuses();

/* CSV export */
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="riahgh-orders-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    if ($out !== false) {
        // Neutralize spreadsheet formula injection in customer-supplied fields.
        $csvCell = static function ($value): string {
            $text = (string) $value;
            if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'" . $text;
            }
            return $text;
        };
        fputcsv($out, ['Reference', 'Date', 'Status', 'Customer', 'Email', 'Phone', 'Delivery', 'Transport Point', 'Items', 'Subtotal', 'Discount', 'Coupon', 'Delivery Fee', 'Pay on Arrival Fee', 'Total']);
        foreach (array_reverse($orders) as $o) {
            $itemSummary = implode('; ', array_map(
                static fn(array $i): string => ($i['qty'] ?? 1) . 'x ' . ($i['name'] ?? ''),
                $o['items'] ?? []
            ));
            $st = strtolower((string) ($o['status'] ?? 'pending'));
            if ($st === 'demo-unpaid') {
                $st = 'pending';
            }
            $row = [
                $o['reference'] ?? '',
                $o['created_at'] ?? ($o['at'] ?? ''),
                $st,
                trim(($o['customer']['first_name'] ?? '') . ' ' . ($o['customer']['last_name'] ?? '')),
                $o['customer']['email'] ?? '',
                $o['customer']['phone'] ?? '',
                $o['delivery']['label'] ?? '',
                $o['delivery']['transport_point'] ?? '',
                $itemSummary,
                $o['subtotal'] ?? 0,
                $o['discount'] ?? 0,
                $o['coupon'] ?? '',
                $o['delivery_fee'] ?? 0,
                order_pay_on_delivery_fee($o),
                $o['total'] ?? 0,
            ];
            fputcsv($out, array_map($csvCell, $row));
        }
        fclose($out);
    }
    exit;
}

/* Status update / delete */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        admin_redirect('orders.php');
    }
    $action = (string) ($_POST['action'] ?? '');
    $ref    = (string) ($_POST['reference'] ?? '');

    if ($action === 'status') {
        $newStatus = strtolower((string) ($_POST['status'] ?? 'pending'));
        if (!isset($statuses[$newStatus])) {
            admin_flash('error', 'Invalid status.');
            admin_redirect('orders.php?ref=' . urlencode($ref));
        }
        $found = false;
        foreach ($orders as &$o) {
            if (($o['reference'] ?? '') === $ref) {
                $o['status'] = $newStatus;
                $o['updated_at'] = date('c');
                $found = true;
                break;
            }
        }
        unset($o);
        if ($found && jsonl_write('orders.json', $orders)) {
            foreach ($orders as $updatedOrder) {
                if (($updatedOrder['reference'] ?? '') === $ref) {
                    sms_notify_order_status($updatedOrder, $newStatus);
                    break;
                }
            }
            admin_flash('success', "Order {$ref} updated to " . $statuses[$newStatus]['label'] . '.');
        } else {
            admin_flash('error', 'Could not update order.');
        }
        admin_redirect('orders.php?ref=' . urlencode($ref));
    }

    if ($action === 'delete') {
        $filtered = array_values(array_filter($orders, static fn(array $o): bool => ($o['reference'] ?? '') !== $ref));
        if (jsonl_write('orders.json', $filtered)) {
            admin_flash('success', "Order {$ref} deleted.");
        } else {
            admin_flash('error', 'Could not delete order.');
        }
        admin_redirect('orders.php');
    }
}

/* Order detail view */
$detailRef = isset($_GET['ref']) ? trim((string) $_GET['ref']) : '';
if ($detailRef !== '') {
    $order = null;
    foreach ($orders as $o) {
        if (($o['reference'] ?? '') === $detailRef) {
            $order = $o;
            break;
        }
    }
    admin_header('Order ' . $detailRef, 'orders');
    if (!$order): ?>
      <div class="adm-head">
        <div>
          <h1>Order not found</h1>
          <p class="adm-head__sub">No order matches reference <span class="mono"><?= e($detailRef) ?></span>.</p>
        </div>
        <a class="btn btn--outline" href="<?= e(admin_url('orders.php')) ?>">← Back to orders</a>
      </div>
    <?php else:
        $stKey = strtolower((string) ($order['status'] ?? 'pending'));
        if ($stKey === 'demo-unpaid') {
            $stKey = 'pending';
        }
        $meta = admin_status_meta($stKey);
        $addr = $order['delivery']['address'] ?? '';
        $addrArray = is_array($addr) ? $addr : [];
        $addrStr = is_array($addr)
            ? implode(', ', array_filter([$addr['street'] ?? '', $addr['area'] ?? '', $addr['city'] ?? '', $addr['region'] ?? '']))
            : (string) $addr;
        $destinationCity = trim((string) ($order['delivery']['destination_city'] ?? ($addrArray['city'] ?? '')));
        $destinationRegion = trim((string) ($order['delivery']['destination_region'] ?? ($addrArray['region'] ?? '')));
        $destinationLandmark = trim((string) ($addrArray['landmark'] ?? ''));
        $isDispatch = ($order['delivery']['method'] ?? '') === 'dispatch';
        $isPickup = ($order['delivery']['method'] ?? '') === 'pickup';
        $payOnDeliveryFee = order_pay_on_delivery_fee($order);
        $orderIsAccra = order_delivery_is_accra($order);
        $deliveryAreaLabel = trim((string) ($order['delivery']['delivery_area'] ?? ''));
        $transportPoint = trim((string) ($order['delivery']['transport_point'] ?? ''));
        $phoneDigits = preg_replace('/\D+/', '', (string) ($order['customer']['phone'] ?? ''));
        if (str_starts_with($phoneDigits, '0')) {
            $phoneDigits = '233' . substr($phoneDigits, 1);
        }
        $waItems = [];
        foreach ((array) ($order['items'] ?? []) as $it) {
            $waItems[] = '• ' . ($it['name'] ?? '') . ' × ' . (int) ($it['qty'] ?? 1) . ' — ' . money((float) ($it['line_total'] ?? 0));
        }
        $waLines = [
            'Hi ' . ($order['customer']['first_name'] ?? 'there') . ', this is Riah Essentials confirming your order ' . $order['reference'] . ':',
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
        if ($addrStr !== '') {
            $waLines[] = ($isPickup ? 'Pick-up at: ' : 'Destination: ') . $addrStr;
        }
        if ($payOnDeliveryFee > 0) {
            $waLines[] = 'Note: The ' . money($payOnDeliveryFee) . ' delivery fee is payable to the delivery rider on arrival.';
        } elseif ($isDispatch && $orderIsAccra) {
            $waLines[] = 'Note: The local delivery fee is included in the total.';
        } elseif ($isDispatch) {
            $waLines[] = 'Note: The station dispatch fee only sends the parcel to the transport station. The delivery fee to the customer\'s location is not included and is paid separately after the customer agrees the delivery price with the driver.';
        }
        $waLines[] = 'Total: ' . money((float) ($order['total'] ?? 0));
        $waMsg = implode("\n", $waLines);
        $waUrl = $phoneDigits !== '' ? 'https://wa.me/' . $phoneDigits . '?text=' . rawurlencode($waMsg) : '';
        $custFirst = trim((string) ($order['customer']['first_name'] ?? ''));
        $waGreeting = $custFirst !== '' ? 'Hi ' . $custFirst . ',' : 'Hi,';
        $waTemplates = [
            'Order details'  => $waMsg,
            'Order confirmed' => $waGreeting . ' this is Riah Essentials. Your order ' . $order['reference'] . ' has been confirmed and is being prepared. We’ll let you know as soon as it’s on the way. Thank you!',
            ($isPickup ? 'Ready for pickup' : 'Dispatched') => $isPickup
                ? $waGreeting . ' your Riah Essentials order ' . $order['reference'] . ' is ready for pickup at our Osu studio.'
                : $waGreeting . ' your Riah Essentials order ' . $order['reference'] . ' has been dispatched. We’ll send any delivery updates here. Thank you!',
            'Thank you' => $waGreeting . ' thank you for shopping with Riah Essentials. If you need anything else, just reply here.',
        ];
        ?>
      <div class="adm-head">
        <div>
          <p style="margin-bottom:6px"><a href="<?= e(admin_url('orders.php')) ?>" class="muted" style="font-size:.86rem">← All orders</a></p>
          <h1>Order <span class="mono"><?= e($order['reference']) ?></span> <span class="pill pill--<?= e($meta['tone']) ?>" style="vertical-align:middle;margin-left:8px"><?= e($meta['label']) ?></span></h1>
          <p class="adm-head__sub">Placed <?= e(admin_date($order['created_at'] ?? ($order['at'] ?? null))) ?></p>
        </div>
        <div class="adm-head__actions">
          <a class="btn btn--outline" href="<?= e(store_url('receipt.php?ref=' . urlencode($order['reference']))) ?>" target="_blank" rel="noopener"><?= icon('arrow-up-right', 'icon-sm') ?> View / Download receipt</a>
          <?php if ($waUrl !== ''): ?>
            <a class="btn btn--primary" href="<?= e($waUrl) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-sm') ?> Message customer</a>
          <?php endif; ?>
        </div>
      </div>

      <div class="grid-asymmetric">
        <div style="display:flex;flex-direction:column;gap:20px">
          <div class="card" style="margin-bottom:0">
            <div class="card__head"><h2>Items</h2></div>
            <div class="table-wrap">
              <table class="adm-table adm-table--items">
                <thead>
                  <tr><th>Product</th><th class="cell-num">Qty</th><th class="cell-num">Price</th><th class="cell-num">Line total</th></tr>
                </thead>
                <tbody>
                  <?php foreach ($order['items'] ?? [] as $item):
                      $itemSlug = trim((string) ($item['slug'] ?? ''));
                      $itemProduct = $itemSlug !== '' ? product_by_slug($itemSlug) : null;
                      $itemImage = trim((string) ($item['image'] ?? ''));
                      if ($itemImage !== '' && !is_file(RIAGH_ROOT . '/' . ltrim($itemImage, '/'))) {
                          $itemImage = '';
                      }
                      if ($itemImage === '' && $itemProduct) {
                          $candidateImage = trim((string) ($itemProduct['images'][0]['src'] ?? ''));
                          if ($candidateImage !== '' && is_file(RIAGH_ROOT . '/' . ltrim($candidateImage, '/'))) {
                              $itemImage = $candidateImage;
                          }
                      }
                      ?>
                    <tr>
                      <td class="item-name">
                        <div class="order-item">
                          <?php if ($itemImage !== ''): ?>
                            <img class="order-item__thumb" src="<?= e(store_url($itemImage)) ?>" alt="" width="48" height="58" loading="lazy">
                          <?php else: ?>
                            <span class="order-item__thumb order-item__thumb--empty" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) ($item['name'] ?? '?'), 0, 1))) ?></span>
                          <?php endif; ?>
                          <div>
                            <strong><?= e($item['name'] ?? '') ?></strong>
                            <?php if ($itemSlug !== ''): ?><div class="muted mono" style="font-size:.72rem;margin-top:2px"><?= e($itemSlug) ?></div><?php endif; ?>
                          </div>
                        </div>
                      </td>
                      <td class="cell-num item-qty"><?= (int) ($item['qty'] ?? 1) ?></td>
                      <td class="cell-num item-price"><?= e(money((float) ($item['price'] ?? 0))) ?></td>
                      <td class="cell-num"><strong><?= e(money((float) ($item['line_total'] ?? 0))) ?></strong></td>
                    </tr>
                  <?php endforeach; ?>
                  <tr class="summary-line">
                    <td colspan="3" class="cell-num muted">Subtotal</td>
                    <td class="cell-num"><?= e(money((float) ($order['subtotal'] ?? 0))) ?></td>
                  </tr>
                  <?php if ((float) ($order['discount'] ?? 0) > 0): ?>
                    <tr class="summary-line">
                      <td colspan="3" class="cell-num" style="color:var(--green)">Discount<?php $discountMeta = !empty($order['coupon']) ? (string) $order['coupon'] : (string) ($order['promo_label'] ?? ''); if ($discountMeta !== ''): ?> (<?= e($discountMeta) ?>)<?php endif; ?></td>
                      <td class="cell-num" style="color:var(--green)">−<?= e(money((float) $order['discount'])) ?></td>
                    </tr>
                  <?php endif; ?>
                  <?php if ($payOnDeliveryFee <= 0): ?>
                    <tr class="summary-line">
                      <td colspan="3" class="cell-num muted"><?= $isDispatch ? ($orderIsAccra ? 'Local delivery fee' : 'Delivery rider fee (to transport station)') : 'Delivery' ?> (<?= e($order['delivery']['label'] ?? '') ?>)</td>
                      <td class="cell-num"><?= (float) ($order['delivery_fee'] ?? 0) > 0 ? e(money((float) $order['delivery_fee'])) : ($isDispatch && !$orderIsAccra ? 'No rider fee' : 'Free') ?></td>
                    </tr>
                  <?php endif; ?>
                  <tr class="summary-line">
                    <td colspan="3" class="cell-num"><strong>Total</strong></td>
                    <td class="cell-num"><strong style="font-size:1.1rem;color:var(--olive-deep)"><?= e(money((float) ($order['total'] ?? 0))) ?></strong></td>
                  </tr>
                  <?php if ($payOnDeliveryFee > 0): ?>
                    <tr class="summary-line">
                      <td colspan="3" class="cell-num muted">Delivery fee · paid to delivery rider on arrival (not in total)</td>
                      <td class="cell-num"><?= e(money($payOnDeliveryFee)) ?></td>
                    </tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>

          <div class="card" style="margin-bottom:0">
            <div class="card__head"><h2>Customer &amp; delivery</h2></div>
            <div class="card__body">
              <dl class="meta-list">
                <div class="meta-item"><dt>Customer</dt><dd><?= e(trim(($order['customer']['first_name'] ?? '') . ' ' . ($order['customer']['last_name'] ?? ''))) ?></dd></div>
                <div class="meta-item"><dt>Phone / WhatsApp</dt><dd><?= e($order['customer']['phone'] ?? '—') ?></dd></div>
                <div class="meta-item"><dt>Email</dt><dd><a href="mailto:<?= e($order['customer']['email'] ?? '') ?>" style="text-decoration:underline"><?= e($order['customer']['email'] ?? '—') ?></a></dd></div>
                <div class="meta-item"><dt>Method</dt><dd><?= e($order['delivery']['label'] ?? '—') ?> <span class="muted">(<?= e($order['delivery']['eta'] ?? '') ?>)</span></dd></div>
                <?php if ($isDispatch): ?>
                  <div class="meta-item"><dt>Delivery fee</dt><dd><?php if ($payOnDeliveryFee > 0): ?><?= e(money($payOnDeliveryFee)) ?> · payable to delivery rider on arrival <span class="muted">(not in total)</span><?php elseif ((float) ($order['delivery_fee'] ?? 0) > 0): ?><?= e(money((float) $order['delivery_fee'])) ?> · included in total<?= $orderIsAccra ? '' : ', to transport station only' ?><?php else: ?><?= $orderIsAccra ? 'Free' : 'No rider fee' ?><?php endif; ?></dd></div>
                <?php endif; ?>
                <?php if ($deliveryAreaLabel !== ''): ?>
                  <div class="meta-item"><dt>Delivery area</dt><dd><?= e($deliveryAreaLabel) ?></dd></div>
                <?php endif; ?>
                <?php if ($isPickup): ?>
                  <?php if ($addrStr !== ''): ?>
                    <div class="meta-item" style="grid-column:1/-1"><dt>Pick-up location</dt><dd><?= e($addrStr) ?></dd></div>
                  <?php endif; ?>
                <?php else: ?>
                  <?php if ($destinationCity !== ''): ?>
                    <div class="meta-item"><dt>City / town</dt><dd><?= e($destinationCity) ?></dd></div>
                  <?php endif; ?>
                  <?php if ($destinationRegion !== ''): ?>
                    <div class="meta-item"><dt>Region</dt><dd><?= e($destinationRegion) ?></dd></div>
                  <?php endif; ?>
                  <?php if ($destinationLandmark !== ''): ?>
                    <div class="meta-item" style="grid-column:1/-1"><dt>Nearest landmark</dt><dd><?= e($destinationLandmark) ?></dd></div>
                  <?php endif; ?>
                  <?php if ($destinationCity === '' && $destinationRegion === '' && $addrStr !== ''): ?>
                    <div class="meta-item" style="grid-column:1/-1"><dt>Delivery address</dt><dd><?= e($addrStr) ?></dd></div>
                  <?php endif; ?>
                <?php endif; ?>
                <?php if ($transportPoint !== ''): ?>
                  <div class="meta-item" style="grid-column:1/-1"><dt>Transport point</dt><dd><?= e($transportPoint) ?><?php if ($isDispatch): ?><br><span class="muted"><?= $payOnDeliveryFee > 0 ? e('The ' . money($payOnDeliveryFee) . ' delivery fee is payable by the customer to the delivery rider on arrival (not added to the order total).') : ($orderIsAccra ? ((float) ($order['delivery_fee'] ?? 0) > 0 ? 'The local delivery fee is included in the total.' : '') : ((float) ($order['delivery_fee'] ?? 0) > 0 ? 'The station dispatch fee included in the total only sends this parcel to the transport station. The delivery fee to the customer\'s location is paid separately after the customer agrees the delivery price with the driver.' : 'The station dispatch fee only sends this parcel to the transport station. The delivery fee to the customer\'s location is paid separately after the customer agrees the delivery price with the driver.')) ?></span><?php endif; ?></dd></div>
                <?php endif; ?>
                <?php if (!empty($order['gift_note'])): ?>
                  <div class="meta-item" style="grid-column:1/-1"><dt>Gift note</dt><dd>“<?= e($order['gift_note']) ?>”</dd></div>
                <?php endif; ?>
                <?php if (!empty($order['order_notes'])): ?>
                  <div class="meta-item" style="grid-column:1/-1"><dt>Delivery notes</dt><dd><?= e($order['order_notes']) ?></dd></div>
                <?php endif; ?>
              </dl>
            </div>
          </div>
        </div>

        <div style="display:flex;flex-direction:column;gap:20px">
          <div class="card" style="margin-bottom:0">
            <div class="card__head"><h2>Update status</h2></div>
            <div class="card__body">
              <form method="post" style="display:flex;flex-direction:column;gap:14px">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="status">
                <input type="hidden" name="reference" value="<?= e($order['reference']) ?>">
                <div class="field">
                  <label for="orderStatus">Order status</label>
                  <select id="orderStatus" name="status">
                    <?php foreach ($statuses as $key => $info): ?>
                      <option value="<?= e($key) ?>"<?= $stKey === $key ? ' selected' : '' ?>><?= e($info['label']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <button class="btn btn--primary btn--block" type="submit">Save status</button>
              </form>
            </div>
          </div>

          <div class="card" style="margin-bottom:0" id="messageCustomer">
            <div class="card__head"><h2>Message customer on WhatsApp</h2></div>
            <div class="card__body">
              <?php if ($phoneDigits === ''): ?>
                <p class="muted" style="font-size:.86rem">No phone / WhatsApp number is saved on this order.</p>
              <?php else: ?>
                <p class="muted" style="font-size:.84rem;line-height:1.55;margin-bottom:12px">
                  Chat with <strong><?= e((string) ($order['customer']['phone'] ?? '')) ?></strong> on WhatsApp. Pick a quick reply or edit the message — WhatsApp opens with the message ready to send.
                </p>
                <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px">
                  <?php foreach ($waTemplates as $templateLabel => $templateText): ?>
                    <button type="button" class="btn btn--outline btn--sm" data-wa-template="<?= e((string) $templateLabel) ?>"><?= e((string) $templateLabel) ?></button>
                  <?php endforeach; ?>
                </div>
                <div class="field">
                  <label for="orderWaMessage">Message</label>
                  <textarea id="orderWaMessage" rows="8" data-wa-message><?= e($waMsg) ?></textarea>
                  <span class="field__hint">Opens WhatsApp chat with <?= e((string) ($order['customer']['phone'] ?? '')) ?> pre-filled — press send there to deliver it.</span>
                </div>
                <div class="form-actions" style="margin-top:14px;padding-top:12px">
                  <a class="btn btn--primary btn--block" id="orderWaSend" href="<?= e($waUrl) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-sm') ?> Open WhatsApp with message</a>
                </div>
              <?php endif; ?>
            </div>
          </div>

          <div class="card" style="margin-bottom:0">
            <div class="card__head"><h2>Danger zone</h2></div>
            <div class="card__body">
              <p class="muted" style="font-size:.84rem;margin-bottom:12px">Permanently remove this order record from <code>storage/orders.json</code>.</p>
              <form method="post" onsubmit="return confirm('Delete order <?= e($order['reference']) ?>? This cannot be undone.');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="reference" value="<?= e($order['reference']) ?>">
                <button class="btn btn--danger btn--block btn--sm" type="submit"><?= icon('trash', 'icon-xs') ?> Delete order</button>
              </form>
            </div>
          </div>
        </div>
      </div>
      <?php if ($phoneDigits !== ''): ?>
      <script>
      (() => {
        const phone = <?= json_encode($phoneDigits) ?>;
        const templates = <?= json_encode($waTemplates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const message = document.getElementById('orderWaMessage');
        const sendLink = document.getElementById('orderWaSend');
        if (!phone || !message || !sendLink) return;
        const updateLink = () => {
          const text = message.value.trim();
          sendLink.href = 'https://wa.me/' + encodeURIComponent(phone) + (text ? '?text=' + encodeURIComponent(text) : '');
        };
        message.addEventListener('input', updateLink);
        document.querySelectorAll('[data-wa-template]').forEach((button) => {
          button.addEventListener('click', () => {
            const key = button.getAttribute('data-wa-template') || '';
            if (Object.prototype.hasOwnProperty.call(templates, key)) {
              message.value = templates[key];
              updateLink();
              message.focus();
            }
          });
        });
        updateLink();
      })();
      </script>
      <?php endif; ?>
    <?php endif;
    admin_footer();
    exit;
}

/* List view */
$filterStatus = strtolower(trim((string) ($_GET['status'] ?? 'all')));
$query        = strtolower(trim((string) ($_GET['q'] ?? '')));

$list = array_reverse($orders);
$list = array_values(array_filter($list, static function (array $o) use ($filterStatus, $query): bool {
    $st = strtolower((string) ($o['status'] ?? 'pending'));
    if ($st === 'demo-unpaid') {
        $st = 'pending';
    }
    if ($filterStatus !== 'all' && $st !== $filterStatus) {
        return false;
    }
    if ($query !== '') {
        $hay = strtolower(
            ($o['reference'] ?? '') . ' ' .
            ($o['customer']['first_name'] ?? '') . ' ' .
            ($o['customer']['last_name'] ?? '') . ' ' .
            ($o['customer']['email'] ?? '') . ' ' .
            ($o['customer']['phone'] ?? '')
        );
        return str_contains($hay, $query);
    }
    return true;
}));

admin_header('Orders', 'orders');
?>
<div class="adm-head">
  <div>
    <h1>Orders</h1>
    <p class="adm-head__sub"><?= count($orders) ?> total order<?= count($orders) === 1 ? '' : 's' ?> recorded.</p>
  </div>
  <div class="adm-head__actions">
    <a class="btn btn--outline" href="<?= e(admin_url('orders.php?export=csv')) ?>"><?= icon('arrow-up-right', 'icon-sm') ?> Export CSV</a>
  </div>
</div>

<div class="toolbar">
  <div class="tabs" role="tablist" aria-label="Filter by status">
    <a class="tab<?= $filterStatus === 'all' ? ' is-active' : '' ?>" href="<?= e(admin_url('orders.php')) ?>">All</a>
    <?php foreach ($statuses as $key => $info): ?>
      <a class="tab<?= $filterStatus === $key ? ' is-active' : '' ?>" href="<?= e(admin_url('orders.php?status=' . urlencode($key))) ?>"><?= e($info['label']) ?></a>
    <?php endforeach; ?>
  </div>
  <form method="get" style="display:flex;gap:8px;align-items:center">
    <?php if ($filterStatus !== 'all'): ?>
      <input type="hidden" name="status" value="<?= e($filterStatus) ?>">
    <?php endif; ?>
    <input class="search-input" type="search" name="q" value="<?= e($query) ?>" placeholder="Search ref, name, phone…">
    <button class="btn btn--outline btn--sm" type="submit">Search</button>
  </form>
</div>

<div class="card">
  <?php if (empty($list)): ?>
    <div class="empty-box">
      <h3>No orders found</h3>
      <p><?= $query !== '' || $filterStatus !== 'all' ? 'Try clearing your filter or search.' : 'New orders placed on the storefront will appear here.' ?></p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="adm-table adm-table--cards">
        <thead>
          <tr>
            <th>Reference</th>
            <th>Date</th>
            <th>Customer</th>
            <th>Delivery</th>
            <th>Status</th>
            <th class="cell-num">Total</th>
            <th class="cell-actions"></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($list as $o):
              $ref  = (string) ($o['reference'] ?? '');
              $meta = admin_status_meta((string) ($o['status'] ?? 'pending'));
              $cust = trim(($o['customer']['first_name'] ?? '') . ' ' . ($o['customer']['last_name'] ?? '')); ?>
            <tr>
              <td class="cell-primary"><a href="<?= e(admin_url('orders.php?ref=' . urlencode($ref))) ?>" class="mono" style="font-weight:700;color:var(--olive-deep)"><?= e($ref) ?></a></td>
              <td class="muted" data-label="Date"><?= e(admin_date($o['created_at'] ?? ($o['at'] ?? null))) ?></td>
              <td data-label="Customer">
                <div>
                  <strong><?= e($cust ?: '—') ?></strong>
                  <div class="muted" style="font-size:.78rem"><?= e($o['customer']['phone'] ?? '') ?></div>
                </div>
              </td>
              <td class="muted" data-label="Delivery"><?= e($o['delivery']['label'] ?? '—') ?></td>
              <td data-label="Status"><span class="pill pill--<?= e($meta['tone']) ?>"><?= e($meta['label']) ?></span></td>
              <td class="cell-num" data-label="Total"><strong><?= e(money((float) ($o['total'] ?? 0))) ?></strong></td>
              <td class="cell-actions">
                <a class="btn btn--outline btn--sm" href="<?= e(admin_url('orders.php?ref=' . urlencode($ref))) ?>">View order</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php admin_footer(); ?>
