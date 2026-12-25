<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_perm('settings');

$cfg = json_read('site.json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        admin_redirect('settings.php');
    }
    $section = (string) ($_POST['section'] ?? '');

    if ($section === 'site') {
        $cfg['name']              = trim((string) ($_POST['name'] ?? $cfg['name']));
        $cfg['tagline']           = trim((string) ($_POST['tagline'] ?? $cfg['tagline']));
        $cfg['short_description'] = trim((string) ($_POST['short_description'] ?? $cfg['short_description']));

        $cfg['contact']['whatsapp']         = preg_replace('/\D+/', '', (string) ($_POST['whatsapp'] ?? ''));
        $cfg['contact']['whatsapp_display'] = trim((string) ($_POST['whatsapp_display'] ?? ''));
        $cfg['contact']['email']            = trim((string) ($_POST['email'] ?? ''));
        $cfg['contact']['address']          = trim((string) ($_POST['address'] ?? ''));
        $cfg['contact']['hours']            = trim((string) ($_POST['hours'] ?? ''));
        $cfg['contact']['instagram']        = trim((string) ($_POST['instagram'] ?? ''));
        $cfg['contact']['tiktok']           = trim((string) ($_POST['tiktok'] ?? ''));
        $cfg['contact']['facebook']         = trim((string) ($_POST['facebook'] ?? ''));

        $cfg['shipping']['free_threshold']  = max(0, (float) ($_POST['free_threshold'] ?? 500));
        $cfg['shipping']['accra_fee']       = max(0, (float) ($_POST['accra_fee'] ?? 30));
        $cfg['shipping']['nationwide_fee']  = max(0, (float) ($_POST['nationwide_fee'] ?? 45));
        $cfg['shipping']['accra_eta']       = trim((string) ($_POST['accra_eta'] ?? ''));
        $cfg['shipping']['nationwide_eta']  = trim((string) ($_POST['nationwide_eta'] ?? ''));
        $cfg['shipping']['dispatch_days']   = trim((string) ($_POST['dispatch_days'] ?? ''));
        $cfg['shipping']['pickup_location'] = trim((string) ($_POST['pickup_location'] ?? ''));

        if (data_write('site.json', $cfg)) {
            admin_flash('success', 'Store settings saved.');
        } else {
            admin_flash('error', 'Could not write data/site.json.');
        }
        admin_redirect('settings.php');
    }

    if ($section === 'add_coupon') {
        $code  = strtoupper(trim((string) ($_POST['coupon_code'] ?? '')));
        $value = (float) ($_POST['coupon_value'] ?? 0);
        $label = trim((string) ($_POST['coupon_label'] ?? ''));
        if ($code === '' || $value <= 0 || $value > 100) {
            admin_flash('error', 'Enter a valid coupon code and percentage between 1 and 100.');
        } else {
            $cfg['coupons'][$code] = [
                'type'  => 'percent',
                'value' => $value,
                'label' => $label !== '' ? $label : $value . '% off',
            ];
            data_write('site.json', $cfg);
            admin_flash('success', "Coupon {$code} saved.");
        }
        admin_redirect('settings.php#coupons');
    }

    if ($section === 'remove_coupon') {
        $code = strtoupper(trim((string) ($_POST['coupon_code'] ?? '')));
        unset($cfg['coupons'][$code]);
        data_write('site.json', $cfg);
        admin_flash('success', "Coupon {$code} removed.");
        admin_redirect('settings.php#coupons');
    }

    if ($section === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $newPass = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $adminCfg = db_admin_find((string) $_SESSION['admin_user']);
        if (!$adminCfg || !password_verify($current, (string) $adminCfg['password_hash'])) {
            admin_flash('error', 'Current password is incorrect.');
        } elseif (strlen($newPass) < 8) {
            admin_flash('error', 'New password must be at least 8 characters.');
        } elseif ($newPass !== $confirm) {
            admin_flash('error', 'New passwords do not match.');
        } elseif (db_admin_update_meta((string) $adminCfg['username'], (string) ($adminCfg['display_name'] ?? ''), (array) ($adminCfg['permissions'] ?? ['*']), $newPass)) {
            admin_flash('success', 'Password updated.');
        } else {
            admin_flash('error', 'Could not update password.');
        }
        admin_redirect('settings.php#security');
    }
}

admin_header('Settings', 'settings');
?>
<div class="adm-head">
  <div>
    <h1>Settings</h1>
    <p class="adm-head__sub">Manage storefront contact info, delivery rates, coupons and admin password.</p>
  </div>
</div>

<div class="card">
  <div class="card__head"><h2>Store, contact &amp; delivery</h2></div>
  <div class="card__body">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="section" value="site">
      <div class="form-grid">
        <div class="field">
          <label for="sName">Brand name</label>
          <input id="sName" type="text" name="name" value="<?= e($cfg['name'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="sTagline">Tagline</label>
          <input id="sTagline" type="text" name="tagline" value="<?= e($cfg['tagline'] ?? '') ?>">
        </div>
        <div class="field field--full">
          <label for="sDesc">Short description (meta)</label>
          <input id="sDesc" type="text" name="short_description" value="<?= e($cfg['short_description'] ?? '') ?>">
        </div>

        <div class="field">
          <label for="sWa">WhatsApp number (digits only)</label>
          <input id="sWa" type="text" name="whatsapp" value="<?= e($cfg['contact']['whatsapp'] ?? '') ?>" placeholder="233240000000">
        </div>
        <div class="field">
          <label for="sWaDisp">WhatsApp display number</label>
          <input id="sWaDisp" type="text" name="whatsapp_display" value="<?= e($cfg['contact']['whatsapp_display'] ?? '') ?>" placeholder="+233 24 000 0000">
        </div>
        <div class="field">
          <label for="sEmail">Studio email</label>
          <input id="sEmail" type="email" name="email" value="<?= e($cfg['contact']['email'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="sHours">Opening hours</label>
          <input id="sHours" type="text" name="hours" value="<?= e($cfg['contact']['hours'] ?? '') ?>">
        </div>
        <div class="field field--full">
          <label for="sAddr">Studio address</label>
          <input id="sAddr" type="text" name="address" value="<?= e($cfg['contact']['address'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="sIg">Instagram URL</label>
          <input id="sIg" type="url" name="instagram" value="<?= e($cfg['contact']['instagram'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="sTt">TikTok URL</label>
          <input id="sTt" type="url" name="tiktok" value="<?= e($cfg['contact']['tiktok'] ?? '') ?>">
        </div>
        <div class="field field--full">
          <label for="sFb">Facebook URL</label>
          <input id="sFb" type="url" name="facebook" value="<?= e($cfg['contact']['facebook'] ?? '') ?>">
        </div>

        <div class="field">
          <label for="shFree">Free delivery threshold (GH₵)</label>
          <input id="shFree" type="number" step="1" min="0" name="free_threshold" value="<?= e((string) ($cfg['shipping']['free_threshold'] ?? 500)) ?>">
        </div>
        <div class="field">
          <label for="shDays">Dispatch days</label>
          <input id="shDays" type="text" name="dispatch_days" value="<?= e($cfg['shipping']['dispatch_days'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="shAccra">Accra &amp; Tema fee (GH₵)</label>
          <input id="shAccra" type="number" step="1" min="0" name="accra_fee" value="<?= e((string) ($cfg['shipping']['accra_fee'] ?? 30)) ?>">
        </div>
        <div class="field">
          <label for="shAccraEta">Accra &amp; Tema ETA</label>
          <input id="shAccraEta" type="text" name="accra_eta" value="<?= e($cfg['shipping']['accra_eta'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="shNat">Nationwide fee (GH₵)</label>
          <input id="shNat" type="number" step="1" min="0" name="nationwide_fee" value="<?= e((string) ($cfg['shipping']['nationwide_fee'] ?? 45)) ?>">
        </div>
        <div class="field">
          <label for="shNatEta">Nationwide ETA</label>
          <input id="shNatEta" type="text" name="nationwide_eta" value="<?= e($cfg['shipping']['nationwide_eta'] ?? '') ?>">
        </div>
        <div class="field field--full">
          <label for="shPickup">Pick-up location</label>
          <input id="shPickup" type="text" name="pickup_location" value="<?= e($cfg['shipping']['pickup_location'] ?? '') ?>">
        </div>
      </div>

      <div class="form-actions">
        <button class="btn btn--primary" type="submit">Save store settings</button>
      </div>
    </form>
  </div>
</div>

<div class="grid-2">
  <div class="card" id="coupons">
    <div class="card__head"><h2>Discount codes</h2></div>
    <div class="card__body">
      <?php if (empty($cfg['coupons'])): ?>
        <p class="muted" style="margin-bottom:14px">No active discount codes.</p>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:8px;margin-bottom:18px">
          <?php foreach ($cfg['coupons'] as $code => $c): ?>
            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 14px;border:1px solid var(--line);border-radius:12px;background:var(--ivory)">
              <div>
                <strong class="mono"><?= e((string) $code) ?></strong>
                <div class="muted" style="font-size:.8rem"><?= e((string) ($c['value'] ?? 0)) ?>% off — <?= e((string) ($c['label'] ?? '')) ?></div>
              </div>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="remove_coupon">
                <input type="hidden" name="coupon_code" value="<?= e((string) $code) ?>">
                <button class="btn btn--danger btn--sm" type="submit" aria-label="Remove"><?= icon('trash', 'icon-xs') ?></button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" style="display:flex;flex-direction:column;gap:12px;border-top:1px solid var(--line);padding-top:16px">
        <?= csrf_field() ?>
        <input type="hidden" name="section" value="add_coupon">
        <div class="form-grid">
          <div class="field">
            <label for="cCode">Code</label>
            <input id="cCode" type="text" name="coupon_code" placeholder="WELCOME15" required>
          </div>
          <div class="field">
            <label for="cVal">Percent off (%)</label>
            <input id="cVal" type="number" min="1" max="100" step="1" name="coupon_value" placeholder="15" required>
          </div>
          <div class="field field--full">
            <label for="cLabel">Label</label>
            <input id="cLabel" type="text" name="coupon_label" placeholder="15% off your order">
          </div>
        </div>
        <button class="btn btn--outline btn--sm" type="submit" style="align-self:flex-start"><?= icon('plus', 'icon-xs') ?> Add code</button>
      </form>
    </div>
  </div>

  <div class="card" id="security">
    <div class="card__head"><h2>Admin password</h2></div>
    <div class="card__body">
      <form method="post" style="display:flex;flex-direction:column;gap:14px">
        <?= csrf_field() ?>
        <input type="hidden" name="section" value="password">
        <div class="field">
          <label for="curPass">Current password</label>
          <input id="curPass" type="password" name="current_password" required autocomplete="current-password">
        </div>
        <div class="field">
          <label for="newPass">New password</label>
          <input id="newPass" type="password" name="new_password" required minlength="8" autocomplete="new-password">
        </div>
        <div class="field">
          <label for="confPass">Confirm new password</label>
          <input id="confPass" type="password" name="confirm_password" required minlength="8" autocomplete="new-password">
        </div>
        <button class="btn btn--primary" type="submit" style="align-self:flex-start">Update password</button>
      </form>
    </div>
  </div>
</div>

<?php admin_footer(); ?>
