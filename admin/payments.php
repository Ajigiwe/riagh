<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_perm('payments');

$cfg = paystack_config();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        admin_redirect('payments.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_settings') {
        $mode = ((string) ($_POST['mode'] ?? 'test')) === 'live' ? 'live' : 'test';
        $currency = strtoupper(trim((string) ($_POST['currency'] ?? 'GHS')));
        if (!in_array($currency, ['GHS', 'NGN', 'USD', 'KES', 'ZAR'], true)) {
            $currency = 'GHS';
        }

        $testSecret = trim((string) ($_POST['test_secret_key'] ?? ''));
        $testPublic = trim((string) ($_POST['test_public_key'] ?? ''));
        $liveSecret = trim((string) ($_POST['live_secret_key'] ?? ''));
        $livePublic = trim((string) ($_POST['live_public_key'] ?? ''));
        $callbackUrl = trim((string) ($_POST['callback_url'] ?? ''));

        $updated = [
            'enabled'         => !empty($_POST['enabled']),
            'mode'            => $mode,
            'currency'        => $currency,
            'test_secret_key' => $testSecret !== '' ? $testSecret : (string) ($cfg['test_secret_key'] ?? ''),
            'test_public_key' => $testPublic !== '' ? $testPublic : (string) ($cfg['test_public_key'] ?? ''),
            'live_secret_key' => $liveSecret !== '' ? $liveSecret : (string) ($cfg['live_secret_key'] ?? ''),
            'live_public_key' => $livePublic !== '' ? $livePublic : (string) ($cfg['live_public_key'] ?? ''),
            'callback_url'    => $callbackUrl,
        ];

        if (paystack_save_config($updated)) {
            if ($updated['enabled'] && trim((string) $updated[$mode . '_secret_key']) === '') {
                admin_flash('success', 'Paystack settings saved. Add your ' . strtoupper($mode) . ' secret key to accept live payments.');
            } else {
                admin_flash('success', 'Paystack settings saved (' . strtoupper($mode) . ' mode).');
            }
        } else {
            admin_flash('error', 'Could not save Paystack settings. Check storage/ directory permissions.');
        }
        admin_redirect('payments.php');
    }

    if ($action === 'test_connection') {
        $testMode = ((string) ($_POST['test_mode'] ?? paystack_mode())) === 'live' ? 'live' : 'test';
        $secret   = paystack_secret_key($testMode);
        if ($secret === '') {
            admin_flash('error', 'No ' . strtoupper($testMode) . ' secret key is saved yet.');
            admin_redirect('payments.php#verify');
        }
        $res = paystack_request('GET', '/transaction?perPage=1', null, $secret);
        if ($res['ok']) {
            admin_flash('success', 'Paystack ' . strtoupper($testMode) . ' API connection verified (HTTP ' . $res['http'] . ').');
        } else {
            admin_flash('error', 'Paystack ' . strtoupper($testMode) . ' API check failed: ' . $res['message']);
        }
        admin_redirect('payments.php#verify');
    }
}

$cfg            = paystack_config();
$activeMode     = paystack_mode();
$isEnabled      = !empty($cfg['enabled']);
$isConfigured   = paystack_is_configured($activeMode);
$hasTestSecret  = trim((string) ($cfg['test_secret_key'] ?? '')) !== '';
$hasTestPublic  = trim((string) ($cfg['test_public_key'] ?? '')) !== '';
$hasLiveSecret  = trim((string) ($cfg['live_secret_key'] ?? '')) !== '';
$hasLivePublic  = trim((string) ($cfg['live_public_key'] ?? '')) !== '';

$callbackDisplay = paystack_callback_url(store_url('paystack-callback.php'));
$webhookDisplay  = paystack_webhook_url(store_url('paystack-webhook.php'));

$logPath = RIAGH_ROOT . '/storage/paystack.log';
$logs = [];
if (is_file($logPath)) {
    $lines = file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach (array_reverse(array_slice($lines, -25)) as $line) {
        $d = json_decode($line, true);
        if (is_array($d)) {
            $logs[] = $d;
        }
    }
}

$statusLabel = 'Inactive';
$statusClass = 'muted';
if ($isEnabled && $isConfigured) {
    $statusLabel = 'Active (' . strtoupper($activeMode) . ')';
    $statusClass = $activeMode === 'live' ? 'green' : 'olive';
} elseif ($isEnabled && !$isConfigured) {
    $statusLabel = 'Enabled — Missing ' . strtoupper($activeMode) . ' Key';
    $statusClass = 'muted';
}

admin_header('Payments (Paystack)', 'payments');
?>
<div class="adm-head">
  <div>
    <h1>Payments (Paystack)</h1>
    <p class="adm-head__sub">Accept Mobile Money (MTN, Telecel, AT) and Visa/Mastercard at checkout via <strong>Paystack</strong>.</p>
  </div>
  <div class="adm-head__actions">
    <span class="pill pill--<?= $statusClass ?>" style="padding:6px 14px;font-size:.8rem">
      <?= e($statusLabel) ?>
    </span>
  </div>
</div>

<div class="grid-asymmetric">
  <div class="card">
    <div class="card__head"><h2>Paystack API configuration</h2></div>
    <div class="card__body">
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_settings">
        <div class="form-grid">
          <div class="field field--full">
            <label class="check-item" style="padding:12px 14px;border:1px solid var(--line);border-radius:12px;background:var(--olive-50)">
              <input type="checkbox" name="enabled" value="1"<?= $isEnabled ? ' checked' : '' ?>>
              <span><strong>Enable Paystack online checkout</strong></span>
            </label>
            <span class="field__hint">When enabled and configured, customers can pay online with Mobile Money or Card during checkout.</span>
          </div>

          <div class="field">
            <label for="psMode">Environment mode</label>
            <select id="psMode" name="mode">
              <option value="test"<?= $activeMode === 'test' ? ' selected' : '' ?>>Test Mode (Sandbox)</option>
              <option value="live"<?= $activeMode === 'live' ? ' selected' : '' ?>>Live Mode (Production)</option>
            </select>
            <span class="field__hint">Switch to Live Mode only after testing and setting Live keys.</span>
          </div>

          <div class="field">
            <label for="psCurrency">Settlement currency</label>
            <select id="psCurrency" name="currency">
              <?php foreach (['GHS' => 'GHS — Ghana Cedi', 'NGN' => 'NGN — Nigerian Naira', 'USD' => 'USD — US Dollar', 'KES' => 'KES — Kenyan Shilling', 'ZAR' => 'ZAR — South African Rand'] as $code => $label): ?>
                <option value="<?= e($code) ?>"<?= ($cfg['currency'] ?? 'GHS') === $code ? ' selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field field--full">
            <hr style="border:0;border-top:1px solid var(--line);margin:4px 0">
          </div>

          <div class="field">
            <label for="psTestSecret">
              Test Secret Key
              <?= $hasTestSecret ? '<span class="pill pill--olive" style="margin-left:6px">' . e(paystack_key_hint((string) $cfg['test_secret_key'])) . '</span>' : '' ?>
            </label>
            <input id="psTestSecret" type="password" name="test_secret_key" placeholder="<?= $hasTestSecret ? 'Leave blank to keep saved key' : 'sk_test_...' ?>" autocomplete="off">
          </div>

          <div class="field">
            <label for="psTestPublic">
              Test Public Key
              <?= $hasTestPublic ? '<span class="pill pill--olive" style="margin-left:6px">' . e(paystack_key_hint((string) $cfg['test_public_key'])) . '</span>' : '' ?>
            </label>
            <input id="psTestPublic" type="text" name="test_public_key" placeholder="<?= $hasTestPublic ? 'Leave blank to keep saved key' : 'pk_test_...' ?>" autocomplete="off">
          </div>

          <div class="field">
            <label for="psLiveSecret">
              Live Secret Key
              <?= $hasLiveSecret ? '<span class="pill pill--green" style="margin-left:6px">' . e(paystack_key_hint((string) $cfg['live_secret_key'])) . '</span>' : '' ?>
            </label>
            <input id="psLiveSecret" type="password" name="live_secret_key" placeholder="<?= $hasLiveSecret ? 'Leave blank to keep saved key' : 'sk_live_...' ?>" autocomplete="off">
          </div>

          <div class="field">
            <label for="psLivePublic">
              Live Public Key
              <?= $hasLivePublic ? '<span class="pill pill--green" style="margin-left:6px">' . e(paystack_key_hint((string) $cfg['live_public_key'])) . '</span>' : '' ?>
            </label>
            <input id="psLivePublic" type="text" name="live_public_key" placeholder="<?= $hasLivePublic ? 'Leave blank to keep saved key' : 'pk_live_...' ?>" autocomplete="off">
          </div>

          <div class="field field--full">
            <label for="psCallback">Custom Callback URL (optional)</label>
            <input id="psCallback" type="url" name="callback_url" value="<?= e((string) ($cfg['callback_url'] ?? '')) ?>" placeholder="<?= e($callbackDisplay) ?>">
            <span class="field__hint">Leave blank to auto-detect <code>paystack-callback.php</code> on the current host.</span>
          </div>
        </div>

        <div class="form-actions">
          <button class="btn btn--primary" type="submit">Save Paystack settings</button>
        </div>
      </form>
    </div>
  </div>

  <div style="display:flex;flex-direction:column;gap:20px">
    <div class="card" style="margin-bottom:0">
      <div class="card__head"><h2>Paystack Dashboard URLs</h2></div>
      <div class="card__body">
        <div class="form-grid">
          <div class="field field--full">
            <label for="psCbUrl">Callback URL</label>
            <input id="psCbUrl" type="text" readonly value="<?= e($callbackDisplay) ?>" onclick="this.select()">
            <span class="field__hint">Paste under Paystack Settings → API Keys &amp; Webhooks → Callback URL.</span>
          </div>
          <div class="field field--full">
            <label for="psWhUrl">Webhook URL</label>
            <input id="psWhUrl" type="text" readonly value="<?= e($webhookDisplay) ?>" onclick="this.select()">
            <span class="field__hint">Paste under Paystack Settings → API Keys &amp; Webhooks → Webhook URL for automatic server-side confirmation.</span>
          </div>
        </div>
      </div>
    </div>

    <div class="card" id="verify" style="margin-bottom:0">
      <div class="card__head"><h2>Verify API connection</h2></div>
      <div class="card__body">
        <p class="field__hint" style="margin-top:0;margin-bottom:14px">
          Test whether your saved secret key authenticates cleanly with <code>api.paystack.co</code>.
        </p>
        <form method="post" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="test_connection">
          <select name="test_mode" style="min-width:140px">
            <option value="test"<?= $activeMode === 'test' ? ' selected' : '' ?>>Test Key</option>
            <option value="live"<?= $activeMode === 'live' ? ' selected' : '' ?>>Live Key</option>
          </select>
          <button class="btn btn--ghost" type="submit">Test Paystack key</button>
        </form>
      </div>
    </div>
  </div>
</div>

<div class="card" style="margin-top:20px">
  <div class="card__head">
    <h2>Recent Paystack Activity</h2>
    <span class="pill pill--muted"><?= count($logs) ?> event<?= count($logs) === 1 ? '' : 's' ?></span>
  </div>
  <div class="card__body">
    <?php if (empty($logs)): ?>
      <p class="field__hint" style="margin:0">No Paystack events logged yet. Transactions and webhook callbacks will appear here once customers check out.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="adm-table">
          <thead>
            <tr>
              <th>Time</th>
              <th>Event</th>
              <th>Order</th>
              <th>Reference</th>
              <th>Details</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($logs as $row): ?>
              <tr>
                <td data-label="Time"><?= e((string) ($row['at'] ?? '—')) ?></td>
                <td data-label="Event"><span class="pill pill--olive"><?= e((string) ($row['event'] ?? 'event')) ?></span></td>
                <td data-label="Order"><?= e((string) ($row['order'] ?? '—')) ?></td>
                <td data-label="Reference"><code><?= e((string) ($row['reference'] ?? '—')) ?></code></td>
                <td data-label="Details">
                  <?php
                    $details = $row;
                    unset($details['at'], $details['event'], $details['order'], $details['reference']);
                    echo e($details ? json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '—');
                  ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php admin_footer(); ?>
