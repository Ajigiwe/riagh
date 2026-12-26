<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_perm('dashboard');

if (isset($_GET['live_metrics'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $m = analytics_summary();
    echo json_encode([
        'live_now'       => $m['live_now'],
        'today_views'    => $m['today_views'],
        'today_visitors' => $m['today_visitors'],
        'week_views'     => $m['week_views'],
        'total_views'    => $m['total_views'],
    ]);
    exit;
}

$traffic = analytics_summary();

$orders    = array_reverse(jsonl_read('orders.json'));
$messages  = array_reverse(jsonl_read('messages.json'));
$wholesale = array_reverse(jsonl_read('wholesale.json'));

$revenue       = 0.0;
$pendingCount  = 0;
$deliveredCount = 0;
foreach ($orders as $o) {
    $st = strtolower((string) ($o['status'] ?? 'pending'));
    if ($st === 'demo-unpaid') {
        $st = 'pending';
    }
    if ($st !== 'cancelled') {
        $revenue += (float) ($o['total'] ?? 0);
    }
    if ($st === 'pending') {
        $pendingCount++;
    } elseif ($st === 'delivered') {
        $deliveredCount++;
    }
}

$counts = admin_counts();
$recentOrders = array_slice($orders, 0, 6);
$recentMessages = array_slice($messages, 0, 4);

admin_header('Dashboard', 'dashboard');
?>
<div class="adm-head">
  <div>
    <h1>Dashboard</h1>
    <p class="adm-head__sub">Snapshot of orders, catalogue and studio enquiries.</p>
  </div>
  <div class="adm-head__actions">
    <a class="btn btn--outline" href="<?= e(admin_url('products.php?new=1')) ?>"><?= icon('plus', 'icon-sm') ?> Add product</a>
    <a class="btn btn--primary" href="<?= e(admin_url('orders.php')) ?>"><?= icon('bag', 'icon-sm') ?> Manage orders</a>
  </div>
</div>

<section class="kpi-grid" aria-label="Key metrics">
  <div class="kpi-card">
    <div class="kpi-card__top"><span>Total Revenue</span><?= icon('sparkle', 'icon-xs') ?></div>
    <div class="kpi-card__val"><?= e(money($revenue)) ?></div>
    <div class="kpi-card__sub"><?= count($orders) ?> total order<?= count($orders) === 1 ? '' : 's' ?> (excl. cancelled)</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-card__top"><span>Pending Orders</span><?= icon('clock', 'icon-xs') ?></div>
    <div class="kpi-card__val"><?= $pendingCount ?></div>
    <div class="kpi-card__sub"><?= $deliveredCount ?> delivered so far</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-card__top"><span>Catalogue</span><?= icon('gift', 'icon-xs') ?></div>
    <div class="kpi-card__val"><?= count($products) ?></div>
    <div class="kpi-card__sub"><?= count($collections) ?> active collections</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-card__top"><span>Unread Inbox</span><?= icon('mail', 'icon-xs') ?></div>
    <div class="kpi-card__val"><?= $counts['inbox_unread'] ?></div>
    <div class="kpi-card__sub"><?= $counts['msg_unread'] ?> messages · <?= $counts['ws_unread'] ?> wholesale</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-card__top">
      <span>Live Visitors Now</span>
      <span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:#2E7D32;box-shadow:0 0 0 4px rgba(46,125,50,.18)"></span>
    </div>
    <div class="kpi-card__val" id="liveVisitorsVal"><?= (int) $traffic['live_now'] ?></div>
    <div class="kpi-card__sub">Active in last 5 mins (auto-updates)</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-card__top"><span>Visits Today</span><?= icon('user', 'icon-xs') ?></div>
    <div class="kpi-card__val" id="todayViewsVal"><?= (int) $traffic['today_views'] ?></div>
    <div class="kpi-card__sub"><span id="todayVisitorsVal"><?= (int) $traffic['today_visitors'] ?></span> unique today · <?= (int) $traffic['week_views'] ?> in 7d</div>
  </div>
</section>

<div class="grid-asymmetric">
  <div class="card">
    <div class="card__head">
      <h2>Recent orders</h2>
      <a class="btn btn--outline btn--sm" href="<?= e(admin_url('orders.php')) ?>">View all</a>
    </div>
    <?php if (empty($recentOrders)): ?>
      <div class="empty-box">
        <h3>No orders yet</h3>
        <p>Orders placed through checkout will appear here automatically.</p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="adm-table adm-table--cards">
          <thead>
            <tr>
              <th>Reference</th>
              <th>Customer</th>
              <th>Status</th>
              <th class="cell-num">Total</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentOrders as $o):
                $ref  = (string) ($o['reference'] ?? '');
                $cust = trim(($o['customer']['first_name'] ?? '') . ' ' . ($o['customer']['last_name'] ?? ''));
                $meta = admin_status_meta((string) ($o['status'] ?? 'pending')); ?>
              <tr>
                <td class="cell-primary">
                  <a href="<?= e(admin_url('orders.php?ref=' . urlencode($ref))) ?>" class="mono" style="font-weight:700;color:var(--olive-deep)"><?= e($ref) ?></a>
                  <div class="muted" style="font-size:.76rem"><?= e(admin_date($o['created_at'] ?? ($o['at'] ?? null))) ?></div>
                </td>
                <td data-label="Customer"><?= e($cust ?: '—') ?></td>
                <td data-label="Status"><span class="pill pill--<?= e($meta['tone']) ?>"><?= e($meta['label']) ?></span></td>
                <td class="cell-num" data-label="Total"><strong><?= e(money((float) ($o['total'] ?? 0))) ?></strong></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div style="display:flex;flex-direction:column;gap:20px">
    <div class="card" style="margin-bottom:0">
      <div class="card__head">
        <h2>Recent enquiries</h2>
        <a class="btn btn--outline btn--sm" href="<?= e(admin_url('messages.php')) ?>">Open inbox</a>
      </div>
      <?php if (empty($recentMessages)): ?>
        <div class="empty-box" style="padding:32px 20px">
          <p>No contact messages yet.</p>
        </div>
      <?php else: ?>
        <?php foreach ($recentMessages as $m): ?>
          <div class="msg-card<?= ($m['status'] ?? 'new') === 'new' ? ' is-unread' : '' ?>" style="padding:14px 20px">
            <div style="display:flex;justify-content:space-between;gap:8px;align-items:center">
              <strong style="color:var(--olive-ink);font-size:.92rem"><?= e($m['name'] ?? 'Customer') ?></strong>
              <span class="pill pill--<?= ($m['status'] ?? 'new') === 'new' ? 'amber' : 'muted' ?>"><?= e($m['topic'] ?? 'Message') ?></span>
            </div>
            <p class="muted" style="font-size:.82rem;margin-top:4px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($m['message'] ?? '') ?></p>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <div class="card" style="margin-bottom:0">
      <div class="card__head"><h2>Quick actions</h2></div>
      <div class="card__body" style="display:flex;flex-direction:column;gap:10px">
        <a class="btn btn--outline btn--block" href="<?= e(admin_url('orders.php?export=csv')) ?>"><?= icon('arrow-up-right', 'icon-sm') ?> Export orders CSV</a>
        <a class="btn btn--outline btn--block" href="<?= e(admin_url('settings.php')) ?>"><?= icon('filter', 'icon-sm') ?> Dispatch, coupons &amp; contact</a>
        <?php if (admin_can('deploy')): ?>
          <a class="btn btn--outline btn--block" href="<?= e(admin_url('deploy.php')) ?>"><?= icon('cloud', 'icon-sm') ?> Deploy latest update</a>
        <?php endif; ?>
        <?php if (admin_can('data')): ?>
          <a class="btn btn--outline btn--block" href="<?= e(admin_url('data.php')) ?>"><?= icon('database', 'icon-sm') ?> Backups &amp; data tools</a>
        <?php endif; ?>
        <a class="btn btn--outline btn--block" href="<?= e(store_url('index.php')) ?>" target="_blank" rel="noopener"><?= icon('bag', 'icon-sm') ?> Open live storefront</a>
      </div>
    </div>
  </div>
</div>

<div class="grid-asymmetric" style="margin-top:20px">
  <div class="card" style="margin-bottom:0">
    <div class="card__head">
      <h2>Storefront Traffic (Last 7 Days)</h2>
      <span class="pill pill--olive"><?= (int) $traffic['total_views'] ?> all-time views</span>
    </div>
    <div class="card__body">
      <?php
        $maxViews = 1;
        foreach ($traffic['daily_series'] as $d) {
            if ($d['views'] > $maxViews) $maxViews = $d['views'];
        }
      ?>
      <div style="display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:10px;align-items:end;height:140px;padding-top:14px">
        <?php foreach ($traffic['daily_series'] as $d):
            $pct = (int) round(($d['views'] / $maxViews) * 100);
            $barH = max(6, $pct); ?>
          <div style="display:flex;flex-direction:column;align-items:center;gap:6px;height:100%;justify-content:flex-end">
            <small class="muted" style="font-size:.72rem;font-weight:700"><?= (int) $d['views'] ?></small>
            <div style="width:100%;max-width:34px;height:<?= $barH ?>%;background:var(--olive);border-radius:8px 8px 4px 4px;transition:height .3s" title="<?= e($d['day'] . ': ' . $d['views'] . ' views, ' . $d['visitors'] . ' visitors') ?>"></div>
            <small class="muted" style="font-size:.74rem"><?= e($d['label']) ?></small>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="card" style="margin-bottom:0">
    <div class="card__head">
      <h2>Top Viewed Pages</h2>
      <a class="btn btn--outline btn--sm" href="<?= e(store_url('sitemap.xml')) ?>" target="_blank" rel="noopener">Sitemap.xml</a>
    </div>
    <?php if (empty($traffic['top_pages'])): ?>
      <div class="empty-box" style="padding:28px 20px"><p>Page views will appear here as visitors browse the storefront.</p></div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="adm-table">
          <thead><tr><th>Page / Product</th><th class="cell-num">Views</th></tr></thead>
          <tbody>
            <?php foreach ($traffic['top_pages'] as $tp): ?>
              <tr>
                <td>
                  <strong style="font-size:.86rem"><?= e((string) ($tp['label'] ?: $tp['path'])) ?></strong>
                  <div class="muted" style="font-size:.74rem"><code><?= e((string) $tp['path']) ?></code></div>
                </td>
                <td class="cell-num"><strong><?= (int) ($tp['views'] ?? 0) ?></strong></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
(() => {
  const liveEl = document.getElementById('liveVisitorsVal');
  const viewsEl = document.getElementById('todayViewsVal');
  const uniqEl = document.getElementById('todayVisitorsVal');
  if (!liveEl) return;
  const poll = async () => {
    try {
      const r = await fetch('<?= e(admin_url('index.php?live_metrics=1')) ?>', { credentials: 'same-origin' });
      if (!r.ok) return;
      const d = await r.json();
      if (typeof d.live_now === 'number') liveEl.textContent = d.live_now;
      if (viewsEl && typeof d.today_views === 'number') viewsEl.textContent = d.today_views;
      if (uniqEl && typeof d.today_visitors === 'number') uniqEl.textContent = d.today_visitors;
    } catch (e) {}
  };
  window.setInterval(poll, 15000);
})();
</script>

<?php admin_footer(); ?>
