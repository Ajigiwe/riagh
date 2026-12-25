<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_perm('messages');

$tab = (($_GET['tab'] ?? 'contact') === 'wholesale') ? 'wholesale' : 'contact';
$file = $tab === 'wholesale' ? 'wholesale.json' : 'messages.json';
$rows = jsonl_read($file);

/* POST actions: mark_read / mark_resolved / delete */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        admin_redirect('messages.php?tab=' . $tab);
    }
    $action = (string) ($_POST['action'] ?? '');
    $idx    = isset($_POST['idx']) ? (int) $_POST['idx'] : -1;

    if ($action === 'status' && isset($_POST['status'])) {
        $newStatus = in_array($_POST['status'], ['new', 'read', 'resolved'], true) ? $_POST['status'] : 'read';
        foreach ($rows as &$r) {
            if (($r['_idx'] ?? -1) === $idx) {
                $r['status'] = $newStatus;
                break;
            }
        }
        unset($r);
        jsonl_write($file, $rows);
        admin_flash('success', 'Enquiry marked as ' . $newStatus . '.');
        admin_redirect('messages.php?tab=' . $tab);
    }

    if ($action === 'delete') {
        $filtered = array_values(array_filter($rows, static fn(array $r): bool => ($r['_idx'] ?? -1) !== $idx));
        jsonl_write($file, $filtered);
        admin_flash('success', 'Enquiry deleted.');
        admin_redirect('messages.php?tab=' . $tab);
    }
}

$counts = admin_counts();
$displayRows = array_reverse($rows);

admin_header('Inbox', 'messages');
?>
<div class="adm-head">
  <div>
    <h1>Inbox</h1>
    <p class="adm-head__sub">Customer contact messages and wholesale stockist enquiries.</p>
  </div>
</div>

<div class="toolbar">
  <div class="tabs" role="tablist">
    <a class="tab<?= $tab === 'contact' ? ' is-active' : '' ?>" href="<?= e(admin_url('messages.php?tab=contact')) ?>">
      Contact messages
      <?php if ($counts['msg_unread'] > 0): ?>
        <span class="pill pill--amber" style="padding:1px 7px"><?= $counts['msg_unread'] ?></span>
      <?php endif; ?>
    </a>
    <a class="tab<?= $tab === 'wholesale' ? ' is-active' : '' ?>" href="<?= e(admin_url('messages.php?tab=wholesale')) ?>">
      Wholesale enquiries
      <?php if ($counts['ws_unread'] > 0): ?>
        <span class="pill pill--amber" style="padding:1px 7px"><?= $counts['ws_unread'] ?></span>
      <?php endif; ?>
    </a>
  </div>
</div>

<div class="card">
  <?php if (empty($displayRows)): ?>
    <div class="empty-box">
      <h3>No <?= $tab === 'wholesale' ? 'wholesale enquiries' : 'messages' ?> yet</h3>
      <p>Submissions from the storefront <?= $tab === 'wholesale' ? 'wholesale' : 'contact' ?> form will show up here.</p>
    </div>
  <?php else: ?>
    <?php foreach ($displayRows as $row):
        $st = (string) ($row['status'] ?? 'new');
        $pillTone = $st === 'new' ? 'amber' : ($st === 'resolved' ? 'green' : 'muted');
        $name = (string) ($row['name'] ?? ($row['contact_name'] ?? 'Sender'));
        $email = (string) ($row['email'] ?? '');
        $phone = (string) ($row['phone'] ?? '');
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '0')) {
            $digits = '233' . substr($digits, 1);
        }
        $waUrl = $digits !== '' ? 'https://wa.me/' . $digits . '?text=' . rawurlencode('Hi ' . $name . ', thanks for reaching out to riahgh!') : '';
        ?>
      <article class="msg-card<?= $st === 'new' ? ' is-unread' : '' ?>">
        <div class="msg-card__top">
          <div class="msg-card__who">
            <strong><?= e($name) ?></strong>
            <?php if (!empty($row['business'])): ?>
              <span class="muted">· <?= e($row['business']) ?></span>
            <?php endif; ?>
            <div class="msg-card__meta">
              <?= e(admin_date($row['at'] ?? null)) ?>
              <?php if ($email !== ''): ?> · <a href="mailto:<?= e($email) ?>" style="text-decoration:underline"><?= e($email) ?></a><?php endif; ?>
              <?php if ($phone !== ''): ?> · <?= e($phone) ?><?php endif; ?>
              <?php if (!empty($row['order_ref'])): ?> · Ref: <span class="mono"><?= e($row['order_ref']) ?></span><?php endif; ?>
            </div>
          </div>
          <div style="display:flex;gap:6px;align-items:center">
            <?php if (!empty($row['topic'])): ?>
              <span class="pill pill--olive"><?= e($row['topic']) ?></span>
            <?php endif; ?>
            <?php if (!empty($row['business_type'])): ?>
              <span class="pill pill--olive"><?= e($row['business_type']) ?></span>
            <?php endif; ?>
            <span class="pill pill--<?= e($pillTone) ?>"><?= e(ucfirst($st)) ?></span>
          </div>
        </div>

        <?php if ($tab === 'wholesale' && (!empty($row['city']) || !empty($row['volume']))): ?>
          <div class="msg-card__meta" style="margin-bottom:6px">
            <?php if (!empty($row['city'])): ?>City: <strong><?= e($row['city']) ?></strong><?php endif; ?>
            <?php if (!empty($row['volume'])): ?> · Est. volume: <strong><?= e($row['volume']) ?></strong><?php endif; ?>
          </div>
        <?php endif; ?>

        <p class="msg-card__body"><?= e((string) ($row['message'] ?? ($row['notes'] ?? ''))) ?></p>

        <div class="msg-card__actions">
          <?php if ($email !== ''): ?>
            <a class="btn btn--primary btn--sm" href="mailto:<?= e($email) ?>?subject=<?= rawurlencode('Re: Your riahgh enquiry') ?>"><?= icon('mail', 'icon-xs') ?> Email</a>
          <?php endif; ?>
          <?php if ($waUrl !== ''): ?>
            <a class="btn btn--outline btn--sm" href="<?= e($waUrl) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-xs') ?> WhatsApp</a>
          <?php endif; ?>

          <?php if ($st !== 'read'): ?>
            <form method="post" style="display:inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="status">
              <input type="hidden" name="idx" value="<?= (int) $row['_idx'] ?>">
              <input type="hidden" name="status" value="read">
              <button class="btn btn--outline btn--sm" type="submit">Mark read</button>
            </form>
          <?php endif; ?>
          <?php if ($st !== 'resolved'): ?>
            <form method="post" style="display:inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="status">
              <input type="hidden" name="idx" value="<?= (int) $row['_idx'] ?>">
              <input type="hidden" name="status" value="resolved">
              <button class="btn btn--outline btn--sm" type="submit"><?= icon('check', 'icon-xs') ?> Mark resolved</button>
            </form>
          <?php endif; ?>

          <form method="post" style="display:inline;margin-left:auto" onsubmit="return confirm('Delete this enquiry?');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="idx" value="<?= (int) $row['_idx'] ?>">
            <button class="btn btn--danger btn--sm" type="submit" aria-label="Delete"><?= icon('trash', 'icon-xs') ?></button>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php admin_footer(); ?>
