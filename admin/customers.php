<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_perm('customers');

$allCustomers = db()->query(
    'SELECT id, name, phone, phone_key, created_at FROM customers ORDER BY created_at DESC, name ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$orders = db_orders_read();
$ordersByCustomerId = [];
$ordersByPhone = [];
foreach ($orders as $order) {
    $ref = (string) ($order['reference'] ?? '');
    if ($ref === '') {
        continue;
    }
    $customerId = trim((string) ($order['customer_id'] ?? ''));
    if ($customerId !== '') {
        $ordersByCustomerId[$customerId][$ref] = $order;
    }
    $phoneKey = normalize_phone((string) ($order['customer']['phone'] ?? ($order['phone_key'] ?? '')));
    if ($phoneKey !== '') {
        $ordersByPhone[$phoneKey][$ref] = $order;
    }
}

$customers = [];
foreach ($allCustomers as $customer) {
    $id       = (string) ($customer['id'] ?? '');
    $phoneKey = (string) ($customer['phone_key'] ?? '');
    $matched  = $ordersByPhone[$phoneKey] ?? [];
    if ($id !== '' && !empty($ordersByCustomerId[$id])) {
        $matched = array_replace($matched, $ordersByCustomerId[$id]);
    }
    $orderCount = count($matched);
    $totalSpent = 0.0;
    $lastOrderAt = '';
    foreach ($matched as $order) {
        $totalSpent += (float) ($order['total'] ?? 0);
        $createdAt = (string) ($order['created_at'] ?? ($order['at'] ?? ''));
        if ($createdAt !== '' && ($lastOrderAt === '' || strtotime($createdAt) > strtotime($lastOrderAt))) {
            $lastOrderAt = $createdAt;
        }
    }
    $customer['order_count'] = $orderCount;
    $customer['total_spent'] = $totalSpent;
    $customer['last_order_at'] = $lastOrderAt;
    $customers[] = $customer;
}

$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') {
    $needle = mb_strtolower($q);
    $customers = array_values(array_filter($customers, static function (array $customer) use ($needle): bool {
        $haystack = mb_strtolower(implode(' ', [
            (string) ($customer['name'] ?? ''),
            (string) ($customer['phone'] ?? ''),
            (string) ($customer['phone_key'] ?? ''),
            (string) ($customer['id'] ?? ''),
        ]));
        return str_contains($haystack, $needle);
    }));
}

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="riahgh-registered-users-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    if ($out !== false) {
        $csvCell = static function ($value): string {
            $text = (string) $value;
            if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'" . $text;
            }
            return $text;
        };
        fputcsv($out, ['Name', 'Phone', 'WhatsApp number', 'Registered', 'Orders', 'Total spent', 'Last order', 'Customer ID']);
        foreach ($customers as $customer) {
            $row = [
                (string) ($customer['name'] ?? ''),
                (string) ($customer['phone'] ?? ''),
                normalize_phone((string) ($customer['phone'] ?? '')),
                (string) ($customer['created_at'] ?? ''),
                (int) ($customer['order_count'] ?? 0),
                number_format((float) ($customer['total_spent'] ?? 0), 2, '.', ''),
                (string) ($customer['last_order_at'] ?? ''),
                (string) ($customer['id'] ?? ''),
            ];
            fputcsv($out, array_map($csvCell, $row));
        }
        fclose($out);
    }
    exit;
}

$customerCount = count($customers);
admin_header('Registered Users', 'customers');
?>
<div class="adm-head">
  <div>
    <h1>Registered Users</h1>
    <p class="adm-head__sub">Customer accounts created on the storefront, with their orders and contact details.</p>
  </div>
  <div class="adm-head__actions">
    <a class="btn btn--outline" href="<?= e(admin_url('customers.php?export=csv' . ($q !== '' ? '&q=' . urlencode($q) : ''))) ?>"><?= icon('arrow-up-right', 'icon-sm') ?> Export CSV</a>
  </div>
</div>

<div class="toolbar">
  <div class="tabs" role="tablist" aria-label="Registered users summary">
    <span class="tab is-active">All users <small style="opacity:.75"><?= (int) $customerCount ?></small></span>
  </div>
  <form method="get" style="display:flex;gap:8px;align-items:center">
    <input class="search-input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, phone or ID…">
    <button class="btn btn--outline btn--sm" type="submit">Search</button>
  </form>
</div>

<div class="card">
  <?php if (empty($customers)): ?>
    <div class="empty-box">
      <h3>No registered users found</h3>
      <p><?= $q !== '' ? 'Try a different search term.' : 'Customer accounts created on the storefront will appear here.' ?></p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="adm-table adm-table--cards">
        <thead>
          <tr>
            <th>Customer</th>
            <th>Phone / WhatsApp</th>
            <th>Registered</th>
            <th class="cell-num">Orders</th>
            <th class="cell-num">Total spent</th>
            <th class="cell-actions"></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($customers as $customer):
              $name = (string) ($customer['name'] ?? 'Customer');
              $phone = (string) ($customer['phone'] ?? '');
              $digits = normalize_phone($phone);
              $waUrl = $digits !== '' ? 'https://wa.me/' . $digits . '?text=' . rawurlencode('Hi ' . $name . ', this is Riah Essentials.') : '';
              $lastOrder = (string) ($customer['last_order_at'] ?? '');
              ?>
            <tr>
              <td class="cell-primary" data-label="Customer">
                <strong><?= e($name) ?></strong>
                <div class="muted mono" style="font-size:.74rem;margin-top:2px"><?= e((string) ($customer['id'] ?? '')) ?></div>
              </td>
              <td data-label="Phone / WhatsApp">
                <?= e($phone) ?>
                <?php if ($waUrl !== ''): ?>
                  <div style="margin-top:4px"><a href="<?= e($waUrl) ?>" target="_blank" rel="noopener" style="font-size:.78rem;font-weight:700;color:var(--olive);text-decoration:underline"><?= icon('whatsapp', 'icon-xs') ?> Message on WhatsApp</a></div>
                <?php endif; ?>
              </td>
              <td class="muted" data-label="Registered"><?= e(admin_date($customer['created_at'] ?? null)) ?></td>
              <td class="cell-num" data-label="Orders">
                <strong><?= (int) ($customer['order_count'] ?? 0) ?></strong>
                <?php if ($lastOrder !== ''): ?><div class="muted" style="font-size:.74rem">Last <?= e(admin_date($lastOrder)) ?></div><?php endif; ?>
              </td>
              <td class="cell-num" data-label="Total spent"><?= e(money((float) ($customer['total_spent'] ?? 0))) ?></td>
              <td class="cell-actions" data-label="Actions">
                <?php if ($phone !== ''): ?>
                  <a class="btn btn--outline btn--sm" href="<?= e(admin_url('orders.php?q=' . urlencode($phone))) ?>">View orders</a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php admin_footer(); ?>
