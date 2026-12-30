<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$ref = trim((string) ($_GET['ref'] ?? ''));
if ($ref === '') {
    http_response_code(404);
    exit('Receipt reference missing.');
}

// Fetch order from DB (or session fallback)
$order = null;
$stmt = db()->prepare('SELECT data_json, status, updated_at FROM orders WHERE reference = :ref LIMIT 1');
$stmt->execute([':ref' => $ref]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if (is_array($row)) {
    $order = json_decode((string) $row['data_json'], true);
    if (is_array($order)) {
        $order['status']     = (string) $row['status'];
        $order['updated_at'] = (string) $row['updated_at'];
    }
}
if (!$order && isset($_SESSION['last_order']) && ($ref === ($_SESSION['last_order']['reference'] ?? ''))) {
    $order = $_SESSION['last_order'];
}

if (!$order) {
    http_response_code(404);
    exit('Order receipt not found.');
}

// Access check: admin (orders permission), placing browser session, or logged-in owner
$allowed = false;
if (!empty($_SESSION['admin_auth']) && !empty($_SESSION['admin_user'])) {
    $adminRow = db_admin_find((string) $_SESSION['admin_user']);
    if ($adminRow) {
        $adminRole  = (string) ($adminRow['role'] ?? '');
        $adminPerms = (array) ($adminRow['permissions'] ?? []);
        if ($adminRole === 'super_admin' || in_array('*', $adminPerms, true) || in_array('orders', $adminPerms, true)) {
            $allowed = true;
        }
    }
}
if (!$allowed && !empty($_SESSION['last_order']['reference']) && hash_equals((string) $_SESSION['last_order']['reference'], $ref)) {
    $allowed = true;
}
if (!$allowed && customer_logged_in()) {
    $cust = current_customer();
    $oPhone = normalize_phone((string) ($order['customer']['phone'] ?? ''));
    if (
        (!empty($order['customer_id']) && ($order['customer_id'] === ($cust['id'] ?? '')))
        || ($oPhone !== '' && $oPhone === ($cust['phone_key'] ?? ''))
    ) {
        $allowed = true;
    }
}

if (!$allowed) {
    http_response_code(403);
    exit('Please sign in to your account to view this receipt.');
}

// Embed logo as base64 data URI so downloaded HTML receipts work 100% offline!
$logoPath = RIAGH_ROOT . '/assets/img/logo.png';
$logoSrc  = is_file($logoPath)
    ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath))
    : '';

$stRaw = strtolower((string) ($order['status'] ?? 'pending'));
if ($stRaw === 'demo-unpaid') {
    $stRaw = 'pending';
}
$statusLabels = [
    'pending'         => ['Pending confirmation', '#8A5E14', '#FBF3DF'],
    'pending_payment' => ['Awaiting payment', '#8A5E14', '#FBF3DF'],
    'payment_failed'  => ['Payment failed', '#A33F2B', '#FBECE8'],
    'confirmed'       => ['Confirmed', '#3A4520', '#E5EAD7'],
    'dispatched'      => ['Dispatched', '#2C5270', '#EAF1F7'],
    'delivered'       => ['Delivered', '#2F6028', '#E7F2E5'],
    'cancelled'       => ['Cancelled', '#A33F2B', '#FBECE8'],
];
[$stLabel, $stColor, $stBg] = $statusLabels[$stRaw] ?? [ucfirst($stRaw), '#49503A', '#EFE7D5'];

$payment = is_array($order['payment'] ?? null) ? $order['payment'] : [];
$paymentSummary = paystack_payment_summary($order);
$payPaidAt = trim((string) ($payment['paid_at'] ?? ($order['paid_at'] ?? '')));
$payReference = trim((string) ($payment['reference'] ?? ''));
$payChannel = trim((string) ($payment['channel'] ?? ''));

$addr = $order['delivery']['address'] ?? '';
$addrLine = is_array($addr)
    ? implode(', ', array_filter([$addr['street'] ?? '', $addr['area'] ?? '', $addr['city'] ?? '', $addr['region'] ?? '']))
    : (string) $addr;
$transportPoint = trim((string) ($order['delivery']['transport_point'] ?? ''));
$isDispatch = ($order['delivery']['method'] ?? '') === 'dispatch';
$payOnDeliveryFee = order_pay_on_delivery_fee($order);
$orderIsAccra = order_delivery_is_accra($order);
$deliveryAreaLabel = trim((string) ($order['delivery']['delivery_area'] ?? ''));
$orderDate = !empty($order['created_at']) ? date('j M Y, H:i', strtotime((string) $order['created_at'])) : date('j M Y');
$custName  = trim(($order['customer']['first_name'] ?? '') . ' ' . ($order['customer']['last_name'] ?? ''));
$isDownload = (($_GET['download'] ?? '') === '1');

ob_start();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Receipt <?= e($ref) ?> — Riah Essentials</title>
  <style>
    * { box-sizing: border-box; margin: 0; }
    body {
      font-family: 'Segoe UI', system-ui, -apple-system, Arial, sans-serif;
      background: #F6F1E6;
      color: #252B19;
      padding: 28px 16px;
      line-height: 1.55;
      -webkit-font-smoothing: antialiased;
    }
    .actions {
      max-width: 720px;
      margin: 0 auto 16px;
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
    }
    .actions__right { display: flex; gap: 10px; flex-wrap: wrap; }
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 10px 18px;
      border-radius: 999px;
      font-size: 13px;
      font-weight: 700;
      text-decoration: none;
      cursor: pointer;
      border: 1.5px solid #3A4520;
    }
    .btn--primary { background: #3A4520; color: #F6F1E6; }
    .btn--outline { background: transparent; color: #3A4520; }
    .sheet {
      max-width: 720px;
      margin: 0 auto;
      background: #FFFFFF;
      border: 1px solid rgba(58, 69, 32, .16);
      border-radius: 18px;
      padding: clamp(24px, 5vw, 44px);
      box-shadow: 0 18px 44px -26px rgba(42, 50, 23, .3);
    }
    .head {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 18px;
      flex-wrap: wrap;
      padding-bottom: 22px;
      border-bottom: 2px solid #E5EAD7;
      margin-bottom: 24px;
    }
    .brand img { height: 58px; width: auto; display: block; margin-bottom: 6px; }
    .brand small { color: #6C725E; font-size: 12px; display: block; line-height: 1.5; }
    .meta { text-align: right; }
    .meta h1 { font-size: 22px; color: #2A3217; letter-spacing: .04em; text-transform: uppercase; margin-bottom: 6px; }
    .ref { font-family: ui-monospace, Consolas, monospace; font-size: 14px; font-weight: 700; color: #3A4520; }
    .date { font-size: 12.5px; color: #6C725E; margin-top: 2px; }
    .badge {
      display: inline-block;
      margin-top: 8px;
      padding: 4px 12px;
      border-radius: 999px;
      font-size: 11px;
      font-weight: 700;
      letter-spacing: .04em;
      text-transform: uppercase;
      color: <?= e($stColor) ?>;
      background: <?= e($stBg) ?>;
    }
    .grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 18px;
      margin-bottom: 24px;
    }
    .box { background: #FCF9F2; border: 1px solid rgba(58, 69, 32, .12); border-radius: 12px; padding: 14px 16px; }
    .box h2 { font-size: 11px; text-transform: uppercase; letter-spacing: .12em; color: #556B2F; margin-bottom: 6px; }
    .box p { font-size: 13.5px; color: #252B19; }
    .box .muted { color: #6C725E; font-size: 12.5px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
    th {
      text-align: left;
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: .1em;
      color: #6C725E;
      background: #F1F3E9;
      padding: 10px 12px;
      border-bottom: 1px solid rgba(58, 69, 32, .14);
    }
    td { padding: 12px; border-bottom: 1px solid rgba(58, 69, 32, .1); font-size: 13.5px; vertical-align: top; }
    .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .totals { width: 100%; max-width: 300px; margin-left: auto; margin-top: 8px; }
    .totals div { display: flex; justify-content: space-between; padding: 6px 0; font-size: 13.5px; }
    .totals .discount { color: #2F6028; }
    .totals .grand {
      border-top: 2px solid #3A4520;
      margin-top: 6px;
      padding-top: 10px;
      font-size: 16px;
      font-weight: 800;
      color: #2A3217;
    }
    .note {
      margin-top: 18px;
      padding: 12px 14px;
      border-left: 3px solid #556B2F;
      background: #F1F3E9;
      border-radius: 6px;
      font-size: 13px;
    }
    .foot {
      margin-top: 30px;
      padding-top: 16px;
      border-top: 1px dashed rgba(58, 69, 32, .2);
      text-align: center;
      font-size: 12px;
      color: #6C725E;
    }
    @media (max-width: 560px) {
      .grid { grid-template-columns: 1fr; }
      .meta { text-align: left; }
    }
    @media print {
      body { background: #fff; padding: 0; }
      .actions { display: none !important; }
      .sheet { border: 0; box-shadow: none; padding: 12px; max-width: none; }
    }
  </style>
</head>
<body>
  <?php if (!$isDownload): ?>
    <div class="actions">
      <button class="btn btn--outline" type="button" onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = '<?= e(base_url('index.php')) ?>'; }">← Back</button>
      <div class="actions__right">
        <button class="btn btn--primary" type="button" onclick="window.print()">Print / Save PDF</button>
        <a class="btn btn--outline" href="<?= e(base_url('receipt.php?ref=' . urlencode($ref) . '&download=1')) ?>">Download receipt</a>
      </div>
    </div>
  <?php endif; ?>

  <div class="sheet">
    <div class="head">
      <div class="brand">
        <?php if ($logoSrc !== ''): ?>
          <img src="<?= e($logoSrc) ?>" alt="Riah Essentials">
        <?php else: ?>
          <strong style="font-size:24px;color:#2A3217">Riah Essentials</strong>
        <?php endif; ?>
        <small>
          <?= e($site['contact']['address'] ?? '') ?><br>
          <?= e($site['contact']['email'] ?? '') ?> · <?= e($site['contact']['whatsapp_display'] ?? '') ?>
        </small>
      </div>
      <div class="meta">
        <h1>Receipt</h1>
        <div class="ref"><?= e($ref) ?></div>
        <div class="date"><?= e($orderDate) ?></div>
        <span class="badge"><?= e($stLabel) ?></span>
      </div>
    </div>

    <div class="grid">
      <div class="box">
        <h2>Billed to</h2>
        <p><strong><?= e($custName ?: 'Customer') ?></strong></p>
        <p class="muted"><?= e((string) ($order['customer']['phone'] ?? '')) ?></p>
        <p class="muted"><?= e((string) ($order['customer']['email'] ?? '')) ?></p>
      </div>
      <div class="box">
        <h2>Delivery</h2>
        <p><strong><?= e((string) ($order['delivery']['label'] ?? '')) ?></strong></p>
        <?php if ($transportPoint !== ''): ?>
          <p><strong>Transport point:</strong> <?= e($transportPoint) ?></p>
        <?php endif; ?>
        <?php if ($addrLine !== ''): ?>
          <p class="muted"><?= $transportPoint !== '' ? 'Destination: ' : '' ?><?= e($addrLine) ?></p>
        <?php endif; ?>
        <?php if (!empty($order['delivery']['eta'])): ?>
          <p class="muted">Est. <?= e((string) $order['delivery']['eta']) ?></p>
        <?php endif; ?>
        <?php if ($deliveryAreaLabel !== ''): ?>
          <p class="muted">Delivery area: <?= e($deliveryAreaLabel) ?></p>
        <?php endif; ?>
        <?php if ($payOnDeliveryFee > 0): ?>
          <p class="muted">The <?= e(money($payOnDeliveryFee)) ?> delivery fee is payable by the customer to the delivery rider on arrival.</p>
        <?php elseif ($isDispatch && $orderIsAccra): ?>
          <p class="muted">Local delivery fee is included in the total.</p>
        <?php elseif ($isDispatch): ?>
          <p class="muted">The station dispatch fee only covers sending the parcel to the transport station. The delivery fee to the customer's location is not included and is paid separately after the customer agrees the delivery price with the driver.</p>
        <?php endif; ?>
      </div>
    </div>

    <table>
      <thead>
        <tr>
          <th>Item</th>
          <th class="num">Qty</th>
          <th class="num">Price</th>
          <th class="num">Total</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ((array) ($order['items'] ?? []) as $item): ?>
          <tr>
            <td><strong><?= e((string) ($item['name'] ?? '')) ?></strong></td>
            <td class="num"><?= (int) ($item['qty'] ?? 1) ?></td>
            <td class="num"><?= e(money((float) ($item['price'] ?? 0))) ?></td>
            <td class="num"><strong><?= e(money((float) ($item['line_total'] ?? 0))) ?></strong></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="totals">
      <div><span>Subtotal</span><span><?= e(money((float) ($order['subtotal'] ?? 0))) ?></span></div>
      <?php if ((float) ($order['discount'] ?? 0) > 0): ?>
        <?php $discountMeta = !empty($order['coupon']) ? (string) $order['coupon'] : (string) ($order['promo_label'] ?? ''); ?>
        <div class="discount"><span>Discount<?= $discountMeta !== '' ? ' (' . e($discountMeta) . ')' : '' ?></span><span>−<?= e(money((float) $order['discount'])) ?></span></div>
      <?php endif; ?>
      <?php if ($payOnDeliveryFee <= 0): ?>
        <div><span><?= $isDispatch ? ($orderIsAccra ? 'Local delivery fee' : 'Delivery rider fee (to transport station)') : 'Delivery' ?></span><span><?= (float) ($order['delivery_fee'] ?? 0) > 0 ? e(money((float) $order['delivery_fee'])) : ($isDispatch && !$orderIsAccra ? 'No rider fee' : 'Free') ?></span></div>
      <?php endif; ?>
      <div class="grand"><span>Total</span><span><?= e(money((float) ($order['total'] ?? 0))) ?></span></div>
      <?php if ($payOnDeliveryFee > 0): ?>
        <div><span>Delivery fee (payable to rider on arrival)</span><span><?= e(money($payOnDeliveryFee)) ?></span></div>
      <?php endif; ?>
    </div>

    <?php if (!empty($payment)): ?>
      <div class="note">
        <strong>Payment:</strong> <?= e($paymentSummary['label']) ?>
        <?php if ($payChannel !== ''): ?> · <?= e(ucwords(str_replace('_', ' ', $payChannel))) ?><?php endif; ?>
        <?php if ($payReference !== ''): ?> · Ref <span style="font-family:ui-monospace,Consolas,monospace"><?= e($payReference) ?></span><?php endif; ?>
        <?php if ($payPaidAt !== '' && ($paidTs = strtotime($payPaidAt)) !== false): ?> · <?= e(date('j M Y, H:i', $paidTs)) ?><?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if (!empty($order['gift_note'])): ?>
      <div class="note"><strong>Gift note:</strong> “<?= e((string) $order['gift_note']) ?>”</div>
    <?php endif; ?>
    <?php if (!empty($order['order_notes'])): ?>
      <div class="note"><strong>Delivery notes:</strong> <?= e((string) $order['order_notes']) ?></div>
    <?php endif; ?>

    <?php
    $receiptTagline = trim((string) ($site['tagline'] ?? ''));
    if ($receiptTagline === '') {
        $receiptTagline = 'Where wellness meets confidence';
    }
    ?>
    <div class="foot">
      Thank you for choosing <strong>Riah Essentials</strong>.<br>
      <?= e($receiptTagline) ?>
    </div>
  </div>
</body>
</html>
<?php
$html = (string) ob_get_clean();
if ($isDownload) {
    $safeRef = preg_replace('/[^a-zA-Z0-9_-]/', '', $ref);
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="riah-receipt-' . $safeRef . '.html"');
    header('X-Content-Type-Options: nosniff');
}
echo $html;
