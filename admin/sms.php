<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_perm('sms');

$cfg = sms_config();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        admin_redirect('sms.php');
    }
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_settings') {
        $newKey = trim((string) ($_POST['api_vaskey'] ?? ''));
        $updated = [
            'enabled'          => !empty($_POST['enabled']),
            'api_vaskey'       => $newKey !== '' ? $newKey : (string) ($cfg['api_vaskey'] ?? ''),
            'sender_id'        => substr(trim((string) ($_POST['sender_id'] ?? 'Riahgh')), 0, 11),
            'admin_phone'      => trim((string) ($_POST['admin_phone'] ?? '')),
            'notify_customer'  => !empty($_POST['notify_customer']),
            'notify_admin'     => !empty($_POST['notify_admin']),
            'notify_on_status' => !empty($_POST['notify_on_status']),
        ];
        if (sms_save_config($updated)) {
            admin_flash('success', 'Moolre SMS settings saved.');
        } else {
            admin_flash('error', 'Could not save SMS settings.');
        }
        admin_redirect('sms.php');
    }

    if ($action === 'test_sms') {
        $to   = trim((string) ($_POST['test_phone'] ?? ''));
        $text = trim((string) ($_POST['test_message'] ?? 'Test SMS from Riah Essentials via Moolre.'));
        $res  = sms_send_one($to, $text, 'test-' . date('YmdHis'), true);
        unset($_SESSION['sms_credits']);
        if ($res['ok']) {
            admin_flash('success', 'Test SMS sent successfully via Moolre (HTTP ' . $res['http'] . ').');
        } else {
            admin_flash('error', 'SMS failed: ' . $res['error']);
        }
        admin_redirect('sms.php#test');
    }

    if ($action === 'bulk_sms') {
        $target  = (string) ($_POST['bulk_target'] ?? 'customers');
        $message = trim((string) ($_POST['bulk_message'] ?? ''));
        $custom  = trim((string) ($_POST['bulk_numbers'] ?? ''));

        if ($message === '') {
            admin_flash('error', 'Please enter a message to send.');
            admin_redirect('sms.php#bulk');
        }

        $recipients = [];
        if ($target === 'customers') {
            $rows = db()->query('SELECT phone FROM customers')->fetchAll(PDO::FETCH_COLUMN);
            foreach ($rows as $ph) {
                $recipients[] = ['recipient' => (string) $ph, 'message' => $message];
            }
        } else {
            foreach (preg_split('/[\s,;]+/', $custom) ?: [] as $ph) {
                if (trim($ph) !== '') {
                    $recipients[] = ['recipient' => trim($ph), 'message' => $message];
                }
            }
        }

        if (empty($recipients)) {
            admin_flash('error', 'No recipients found to message.');
            admin_redirect('sms.php#bulk');
        }

        $res = sms_send($recipients, null, true);
        unset($_SESSION['sms_credits']);
        if ($res['ok']) {
            admin_flash('success', 'Sent bulk SMS to ' . ($res['count'] ?? count($recipients)) . ' recipient(s) via Moolre.');
        } else {
            admin_flash('error', 'Bulk SMS failed: ' . $res['error']);
        }
        admin_redirect('sms.php#bulk');
    }
}

$logPath = RIAGH_ROOT . '/storage/sms.log';
$logs = [];
if (is_file($logPath)) {
    $lines = file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach (array_reverse(array_slice($lines, -20)) as $line) {
        $d = json_decode($line, true);
        if (is_array($d)) $logs[] = $d;
    }
}
$hasKey = trim((string) ($cfg['api_vaskey'] ?? '')) !== '';
$customerCount = (int) db()->query('SELECT COUNT(*) FROM customers')->fetchColumn();
$creditResult = null;
if ($hasKey) {
    $forceCredits = !empty($_GET['refresh']);
    $creditCache = $_SESSION['sms_credits'] ?? null;
    $creditKeyHash = md5((string) ($cfg['api_vaskey'] ?? ''));
    $cacheFresh = is_array($creditCache)
        && ($creditCache['key'] ?? '') === $creditKeyHash
        && (time() - (int) ($creditCache['at'] ?? 0)) < 120;
    if ($forceCredits || !$cacheFresh) {
        $creditResult = sms_get_balance();
        $_SESSION['sms_credits'] = [
            'key'    => $creditKeyHash,
            'at'     => time(),
            'result' => $creditResult,
        ];
    } elseif (is_array($creditCache) && is_array($creditCache['result'] ?? null)) {
        $creditResult = $creditCache['result'];
    }
}

admin_header('SMS (Moolre)', 'sms');
?>
<div class="adm-head">
  <div>
    <h1>SMS Notifications</h1>
    <p class="adm-head__sub">Powered by <strong>Moolre SMS API</strong> (<code>api.moolre.com/open/sms/send</code>).</p>
  </div>
  <div class="adm-head__actions">
    <span class="pill pill--<?= !empty($cfg['enabled']) && $hasKey ? 'green' : 'muted' ?>" style="padding:6px 14px;font-size:.8rem">
      <?= !empty($cfg['enabled']) && $hasKey ? 'Active' : 'Inactive' ?>
    </span>
  </div>
</div>

<div class="grid-asymmetric">
  <div class="card">
    <div class="card__head"><h2>Moolre API configuration</h2></div>
    <div class="card__body">
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_settings">
        <div class="form-grid">
          <div class="field field--full">
            <label class="check-item" style="padding:12px 14px;border:1px solid var(--line);border-radius:12px;background:var(--olive-50)">
              <input type="checkbox" name="enabled" value="1"<?= !empty($cfg['enabled']) ? ' checked' : '' ?>>
              <span><strong>Enable automated SMS notifications</strong></span>
            </label>
          </div>
          <div class="field field--full">
            <label for="smsKey">X-API-VASKEY <?= $hasKey ? '<span class="pill pill--green" style="margin-left:6px">Key saved</span>' : '' ?></label>
            <input id="smsKey" type="password" name="api_vaskey" placeholder="<?= $hasKey ? 'Leave blank to keep existing key' : 'Paste your Moolre SMS VAS key from app.moolre.com' ?>" autocomplete="off">
            <span class="field__hint">Found in your Moolre dashboard under SMS Service → API Keys.</span>
          </div>
          <div class="field">
            <label for="smsSender">Approved Sender ID *</label>
            <input id="smsSender" type="text" name="sender_id" maxlength="11" value="<?= e((string) ($cfg['sender_id'] ?? 'Riahgh')) ?>" placeholder="Riahgh" required>
            <span class="field__hint">Max 11 characters. Must be approved in Moolre.</span>
          </div>
          <div class="field">
            <label for="smsAdmin">Admin alert phone</label>
            <input id="smsAdmin" type="text" name="admin_phone" value="<?= e((string) ($cfg['admin_phone'] ?? '')) ?>" placeholder="e.g. 024 000 0000">
            <span class="field__hint">Receives instant SMS on new orders.</span>
          </div>
          <div class="field field--full">
            <label>Automated triggers</label>
            <div style="display:flex;flex-direction:column;gap:8px;margin-top:4px">
              <label class="check-item"><input type="checkbox" name="notify_customer" value="1"<?= !empty($cfg['notify_customer']) ? ' checked' : '' ?>><span>Send order confirmation SMS to customer on checkout</span></label>
              <label class="check-item"><input type="checkbox" name="notify_admin" value="1"<?= !empty($cfg['notify_admin']) ? ' checked' : '' ?>><span>Send new-order alert SMS to admin phone</span></label>
              <label class="check-item"><input type="checkbox" name="notify_on_status" value="1"<?= !empty($cfg['notify_on_status']) ? ' checked' : '' ?>><span>Send SMS to customer when order status changes (confirmed, dispatched, delivered, cancelled)</span></label>
            </div>
          </div>
        </div>
        <div class="form-actions">
          <button class="btn btn--primary" type="submit">Save SMS settings</button>
        </div>
      </form>
    </div>
  </div>

  <div style="display:flex;flex-direction:column;gap:20px">
    <div class="kpi-card" id="credits" style="margin-bottom:0">
      <div class="kpi-card__top">
        <span>Available SMS credits</span>
        <?php if ($hasKey): ?>
          <a href="<?= e(admin_url('sms.php?refresh=1#credits')) ?>" style="font-size:.74rem;font-weight:700;color:var(--olive);text-decoration:underline;letter-spacing:0;text-transform:none">Refresh</a>
        <?php endif; ?>
      </div>
      <?php if (!$hasKey): ?>
        <div class="kpi-card__val">—</div>
        <div class="kpi-card__sub">Add your Moolre SMS VAS key to see your available credits.</div>
      <?php elseif (!empty($creditResult['ok'])): ?>
        <div class="kpi-card__val"><?= e(number_format((int) $creditResult['balance'])) ?></div>
        <div class="kpi-card__sub">credits available on your Moolre SMS account</div>
      <?php else: ?>
        <div class="kpi-card__val">—</div>
        <div class="kpi-card__sub" style="color:var(--danger)">Could not load balance: <?= e((string) ($creditResult['error'] ?? 'Unknown error')) ?></div>
      <?php endif; ?>
    </div>

    <div class="card" id="test" style="margin-bottom:0">
      <div class="card__head"><h2>Send test SMS</h2></div>
      <div class="card__body">
        <form method="post" style="display:flex;flex-direction:column;gap:12px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="test_sms">
          <div class="field">
            <label for="tPhone">Recipient phone</label>
            <input id="tPhone" type="text" name="test_phone" placeholder="024 000 0000" required>
          </div>
          <div class="field">
            <label for="tMsg">Message</label>
            <textarea id="tMsg" name="test_message" style="min-height:70px" required>Hello from Riah Essentials! Your Moolre SMS integration is working.</textarea>
          </div>
          <button class="btn btn--outline" type="submit">Send test SMS</button>
        </form>
      </div>
    </div>

    <div class="card" id="bulk" style="margin-bottom:0">
      <div class="card__head"><h2>Send promo / bulk SMS</h2></div>
      <div class="card__body">
        <form method="post" style="display:flex;flex-direction:column;gap:12px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="bulk_sms">
          <div class="field">
            <label for="bTarget">Recipients</label>
            <select id="bTarget" name="bulk_target" onchange="document.getElementById('bCustomWrap').hidden = this.value !== 'custom';">
              <option value="customers">All registered customers (<?= $customerCount ?>)</option>
              <option value="custom">Custom phone numbers</option>
            </select>
          </div>
          <div class="field" id="bCustomWrap" hidden>
            <label for="bNumbers">Phone numbers (comma or newline separated)</label>
            <textarea id="bNumbers" name="bulk_numbers" placeholder="0241234567, 0501234567" style="min-height:68px"></textarea>
          </div>
          <div class="field">
            <label for="bMsg">Message</label>
            <textarea id="bMsg" name="bulk_message" maxlength="480" placeholder="Hi! Enjoy 5% off all products until 5 Jan — automatic at checkout at riahgh.com. Detox 7 Days is now GH₵ 35." style="min-height:86px" required></textarea>
          </div>
          <button class="btn btn--primary" type="submit" onclick="return confirm('Send this SMS batch via Moolre?');">Send bulk SMS</button>
        </form>
      </div>
    </div>
  </div>
</div>

<div class="card">
  <div class="card__head"><h2>Recent SMS log</h2></div>
  <?php if (empty($logs)): ?>
    <div class="empty-box" style="padding:28px 20px"><p>No SMS activity logged yet.</p></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="adm-table adm-table--cards">
        <thead>
          <tr><th>Time</th><th>Status</th><th>Recipients</th><th>Message</th></tr>
        </thead>
        <tbody>
          <?php foreach ($logs as $l): ?>
            <tr>
              <td class="cell-primary muted"><?= e(admin_date($l['at'] ?? null)) ?></td>
              <td data-label="Status">
                <span class="pill pill--<?= !empty($l['ok']) ? 'green' : 'red' ?>">
                  <?= !empty($l['ok']) ? 'Sent' : 'Failed' ?>
                </span>
              </td>
              <td data-label="Recipients" class="mono"><?= (int) ($l['count'] ?? 0) ?></td>
              <td data-label="Message" style="max-width:360px">
                <?= e((string) ($l['message'] ?? '')) ?>
                <?php if (!empty($l['error'])): ?>
                  <div style="color:var(--danger);font-size:.76rem"><?= e((string) $l['error']) ?></div>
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
