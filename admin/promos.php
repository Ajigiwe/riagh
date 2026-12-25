<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_perm('promos');

$siteCfg   = db_get_setting('site');
$coupons   = (array) ($siteCfg['coupons'] ?? []);
$catalogue = db_all_products();
$productNames = [];
foreach ($catalogue as $p) {
    $productNames[(string) $p['slug']] = (string) ($p['short_name'] ?? $p['name']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        admin_redirect('promos.php');
    }
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save') {
        $origCode = strtoupper(trim((string) ($_POST['original_code'] ?? '')));
        $code     = strtoupper((string) preg_replace('/[^A-Z0-9_-]/i', '', trim((string) ($_POST['code'] ?? ''))));
        $value    = max(1, min(100, (float) ($_POST['value'] ?? 0)));
        $label    = trim((string) ($_POST['label'] ?? ''));
        $enabled  = !empty($_POST['enabled']);
        $inApp    = !empty($_POST['show_in_app']);
        $scope    = (string) ($_POST['scope'] ?? 'all');
        $slugs    = ($scope === 'selected')
            ? array_values(array_intersect(array_map('strval', (array) ($_POST['product_slugs'] ?? [])), array_keys($productNames)))
            : [];

        if ($code === '') {
            admin_flash('error', 'Enter a valid promo code (letters, numbers, hyphen or underscore).');
            admin_redirect('promos.php');
        }
        if ($scope === 'selected' && empty($slugs)) {
            admin_flash('error', 'Select at least one product or choose "All products".');
            admin_redirect($origCode !== '' ? 'promos.php?edit=' . urlencode($origCode) : 'promos.php?new=1');
        }

        if ($origCode !== '' && $origCode !== $code) {
            unset($coupons[$origCode]);
        }
        $coupons[$code] = [
            'type'          => 'percent',
            'value'         => $value,
            'label'         => $label !== '' ? $label : ($value . '% off' . (empty($slugs) ? '' : ' selected items')),
            'enabled'       => $enabled,
            'show_in_app'   => $inApp,
            'product_slugs' => $slugs,
        ];
        $siteCfg['coupons'] = $coupons;
        db_set_setting('site', $siteCfg);
        admin_flash('success', "Promo code {$code} saved.");
        admin_redirect('promos.php');
    }

    if ($action === 'toggle') {
        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        if (isset($coupons[$code])) {
            $coupons[$code]['enabled'] = !coupon_is_enabled($coupons[$code]);
            $siteCfg['coupons'] = $coupons;
            db_set_setting('site', $siteCfg);
            admin_flash('success', "Promo code {$code} " . ($coupons[$code]['enabled'] ? 'enabled.' : 'disabled.'));
        }
        admin_redirect('promos.php');
    }

    if ($action === 'delete') {
        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        unset($coupons[$code]);
        $siteCfg['coupons'] = $coupons;
        db_set_setting('site', $siteCfg);
        admin_flash('success', "Promo code {$code} deleted.");
        admin_redirect('promos.php');
    }

    if ($action === 'send_sms') {
        $code   = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $target = (string) ($_POST['target'] ?? 'customers');
        $custom = trim((string) ($_POST['custom_numbers'] ?? ''));
        $msg    = trim((string) ($_POST['sms_message'] ?? ''));

        if ($msg === '') {
            admin_flash('error', 'Please enter an SMS message.');
            admin_redirect('promos.php?sms=' . urlencode($code));
        }

        $recipients = [];
        if ($target === 'customers') {
            $phones = db()->query('SELECT phone FROM customers')->fetchAll(PDO::FETCH_COLUMN);
            foreach ($phones as $ph) {
                $recipients[] = ['recipient' => (string) $ph, 'message' => $msg];
            }
        } else {
            foreach (preg_split('/[\s,;]+/', $custom) ?: [] as $ph) {
                if (trim($ph) !== '') {
                    $recipients[] = ['recipient' => trim($ph), 'message' => $msg];
                }
            }
        }

        if (empty($recipients)) {
            admin_flash('error', 'No valid recipient phone numbers found.');
            admin_redirect('promos.php?sms=' . urlencode($code));
        }

        $res = sms_send($recipients, null, false);
        if ($res['ok']) {
            admin_flash('success', "Sent promo {$code} via Moolre SMS to " . ($res['count'] ?? count($recipients)) . ' recipient(s).');
        } else {
            admin_flash('error', 'SMS failed: ' . $res['error']);
        }
        admin_redirect('promos.php');
    }
}

/* Send SMS view */
$smsCode = isset($_GET['sms']) ? strtoupper(trim((string) $_GET['sms'])) : '';
if ($smsCode !== '' && isset($coupons[$smsCode])) {
    $c = $coupons[$smsCode];
    $scopeTxt = empty($c['product_slugs'])
        ? 'your order'
        : implode(', ', array_map(static fn(string $s): string => $productNames[$s] ?? $s, (array) $c['product_slugs']));
    $defaultMsg = "Riah Essentials: Enjoy {$c['value']}% off {$scopeTxt}! Use code {$smsCode} at checkout.";
    $custCount = (int) db()->query('SELECT COUNT(*) FROM customers')->fetchColumn();

    admin_header('Send Promo SMS', 'promos');
    ?>
    <div class="adm-head">
      <div>
        <p style="margin-bottom:6px"><a href="<?= e(admin_url('promos.php')) ?>" class="muted" style="font-size:.86rem">← All promo codes</a></p>
        <h1>Send <span class="mono"><?= e($smsCode) ?></span> via SMS</h1>
        <p class="adm-head__sub">Delivered through your configured Moolre SMS integration.</p>
      </div>
    </div>
    <div class="card" style="max-width:640px">
      <div class="card__body">
        <form method="post" style="display:flex;flex-direction:column;gap:14px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="send_sms">
          <input type="hidden" name="code" value="<?= e($smsCode) ?>">
          <div class="field">
            <label for="pTarget">Send to</label>
            <select id="pTarget" name="target" onchange="document.getElementById('pCustWrap').hidden = this.value !== 'custom';">
              <option value="customers">All registered customers (<?= $custCount ?>)</option>
              <option value="custom">Specific phone number(s)</option>
            </select>
          </div>
          <div class="field" id="pCustWrap" hidden>
            <label for="pNums">Phone numbers (comma or newline separated)</label>
            <textarea id="pNums" name="custom_numbers" placeholder="0241234567, 0501234567" style="min-height:70px"></textarea>
          </div>
          <div class="field">
            <label for="pSmsMsg">Message</label>
            <textarea id="pSmsMsg" name="sms_message" maxlength="480" required style="min-height:96px"><?= e($defaultMsg) ?></textarea>
          </div>
          <div class="form-actions">
            <a class="btn btn--outline" href="<?= e(admin_url('promos.php')) ?>">Cancel</a>
            <button class="btn btn--primary" type="submit" onclick="return confirm('Send this promo code via SMS?');">Send SMS now</button>
          </div>
        </form>
      </div>
    </div>
    <?php
    admin_footer();
    exit;
}

/* Add / Edit form */
$editCode = isset($_GET['edit']) ? strtoupper(trim((string) $_GET['edit'])) : '';
$isNew    = isset($_GET['new']);
if ($isNew || $editCode !== '') {
    $c = ($editCode !== '' && isset($coupons[$editCode])) ? $coupons[$editCode] : null;
    if ($editCode !== '' && !$c) {
        admin_flash('error', 'Promo code not found.');
        admin_redirect('promos.php');
    }
    $selSlugs = $c ? (array) ($c['product_slugs'] ?? []) : [];
    $isSelectedScope = !empty($selSlugs);

    admin_header($c ? 'Edit ' . $editCode : 'New promo code', 'promos');
    ?>
    <div class="adm-head">
      <div>
        <p style="margin-bottom:6px"><a href="<?= e(admin_url('promos.php')) ?>" class="muted" style="font-size:.86rem">← All promo codes</a></p>
        <h1><?= $c ? 'Edit promo ' . e($editCode) : 'Create promo code' ?></h1>
      </div>
    </div>
    <div class="card">
      <div class="card__body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="original_code" value="<?= e($editCode) ?>">
          <div class="form-grid">
            <div class="field">
              <label for="prCode">Promo code *</label>
              <input id="prCode" type="text" name="code" value="<?= e($editCode) ?>" placeholder="e.g. DETOX15" style="text-transform:uppercase" required>
            </div>
            <div class="field">
              <label for="prVal">Discount percentage (%) *</label>
              <input id="prVal" type="number" min="1" max="100" step="1" name="value" value="<?= e((string) ($c['value'] ?? 10)) ?>" required>
            </div>
            <div class="field field--full">
              <label for="prLabel">Description shown to customers</label>
              <input id="prLabel" type="text" name="label" value="<?= e((string) ($c['label'] ?? '')) ?>" placeholder="e.g. 15% off Detox 30 Days this week">
            </div>
            <div class="field field--full">
              <div class="check-row">
                <label class="check-item">
                  <input type="checkbox" name="enabled" value="1"<?= (!$c || coupon_is_enabled($c)) ? ' checked' : '' ?>>
                  <span><strong>Enabled</strong> (customers can apply this code)</span>
                </label>
                <label class="check-item">
                  <input type="checkbox" name="show_in_app" value="1"<?= (!$c || coupon_show_in_app($c)) ? ' checked' : '' ?>>
                  <span><strong>Show in-app alert</strong> (visible on customer account page)</span>
                </label>
              </div>
            </div>
            <div class="field field--full">
              <label>Applies to</label>
              <div class="check-row" style="margin-bottom:10px">
                <label class="check-item">
                  <input type="radio" name="scope" value="all"<?= !$isSelectedScope ? ' checked' : '' ?> onchange="document.getElementById('prProdList').hidden = true;">
                  <span>All products</span>
                </label>
                <label class="check-item">
                  <input type="radio" name="scope" value="selected"<?= $isSelectedScope ? ' checked' : '' ?> onchange="document.getElementById('prProdList').hidden = false;">
                  <span>Only selected products</span>
                </label>
              </div>
              <div id="prProdList"<?= !$isSelectedScope ? ' hidden' : '' ?> style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:8px;padding:14px;border:1px solid var(--line);border-radius:12px;background:var(--ivory)">
                <?php foreach ($catalogue as $p): ?>
                  <label class="check-item">
                    <input type="checkbox" name="product_slugs[]" value="<?= e((string) $p['slug']) ?>"<?= in_array((string) $p['slug'], $selSlugs, true) ? ' checked' : '' ?>>
                    <span><?= e((string) $p['name']) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <div class="form-actions">
            <a class="btn btn--outline" href="<?= e(admin_url('promos.php')) ?>">Cancel</a>
            <button class="btn btn--primary" type="submit">Save promo code</button>
          </div>
        </form>
      </div>
    </div>
    <?php
    admin_footer();
    exit;
}

/* Promo codes list */
admin_header('Promo Codes', 'promos');
?>
<div class="adm-head">
  <div>
    <h1>Promo Codes</h1>
    <p class="adm-head__sub">Create discounts, restrict to specific products, toggle in-app alerts, and send via Moolre SMS.</p>
  </div>
  <div class="adm-head__actions">
    <a class="btn btn--primary" href="<?= e(admin_url('promos.php?new=1')) ?>"><?= icon('plus', 'icon-sm') ?> New promo code</a>
  </div>
</div>

<div class="card">
  <?php if (empty($coupons)): ?>
    <div class="empty-box">
      <h3>No promo codes yet</h3>
      <p>Create your first promo code to offer percentage discounts to customers.</p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="adm-table adm-table--cards">
        <thead>
          <tr>
            <th>Code</th>
            <th>Discount</th>
            <th>Applies to</th>
            <th>In-app alert</th>
            <th>Status</th>
            <th class="cell-actions">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($coupons as $code => $c):
              $isOn = coupon_is_enabled($c);
              $inApp = coupon_show_in_app($c);
              $slugs = (array) ($c['product_slugs'] ?? []);
              $scopeText = empty($slugs)
                  ? 'All products'
                  : implode(', ', array_map(static fn(string $s): string => $productNames[$s] ?? $s, $slugs)); ?>
            <tr>
              <td class="cell-primary">
                <strong class="mono" style="color:var(--olive-deep);font-size:1rem"><?= e((string) $code) ?></strong>
                <div class="muted" style="font-size:.78rem"><?= e((string) ($c['label'] ?? '')) ?></div>
              </td>
              <td data-label="Discount"><strong><?= e((string) ($c['value'] ?? 0)) ?>% off</strong></td>
              <td data-label="Applies to" class="muted"><?= e($scopeText) ?></td>
              <td data-label="In-app alert"><span class="pill pill--<?= $inApp ? 'olive' : 'muted' ?>"><?= $inApp ? 'Shown' : 'Hidden' ?></span></td>
              <td data-label="Status">
                <form method="post" style="display:inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="code" value="<?= e((string) $code) ?>">
                  <button type="submit" class="pill pill--<?= $isOn ? 'green' : 'muted' ?>" title="Click to toggle">
                    <?= $isOn ? 'Enabled' : 'Disabled' ?>
                  </button>
                </form>
              </td>
              <td class="cell-actions">
                <div style="display:inline-flex;gap:6px;flex-wrap:wrap">
                  <a class="btn btn--outline btn--sm" href="<?= e(admin_url('promos.php?sms=' . urlencode((string) $code))) ?>"><?= icon('phone', 'icon-xs') ?> SMS</a>
                  <a class="btn btn--outline btn--sm" href="<?= e(admin_url('promos.php?edit=' . urlencode((string) $code))) ?>">Edit</a>
                  <form method="post" style="display:inline" onsubmit="return confirm('Delete promo code <?= e((string) $code) ?>?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="code" value="<?= e((string) $code) ?>">
                    <button class="btn btn--danger btn--sm" type="submit" aria-label="Delete"><?= icon('trash', 'icon-xs') ?></button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php admin_footer(); ?>
