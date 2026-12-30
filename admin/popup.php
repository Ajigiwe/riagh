<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_perm('popup');

$defaults = [
    'enabled'        => false,
    'promo_only'     => false,
    'id'             => 'welcome-1',
    'eyebrow'        => 'Welcome to riahgh',
    'title'          => 'Start your daily supplement',
    'body'           => 'Small-batch gut, skin and feminine care crafted in Accra. Shop the full range online.',
    'coupon_code'    => '',
    'cta_label'      => 'Shop bestsellers',
    'cta_url'        => 'shop.php',
    'dismiss_label'  => 'Maybe later',
    'delay_seconds'  => 6,
    'show_once_days' => 30,
    'theme'          => 'ivory',
    'image'          => '',
];

$cfg = is_file(RIAGH_ROOT . '/data/popup.json') ? array_merge($defaults, json_read('popup.json')) : $defaults;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        admin_redirect('popup.php');
    }

    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'reset_audience') {
        $cfg['id'] = 'popup-' . date('Ymd-His');
        if (data_write('popup.json', $cfg)) {
            admin_flash('success', 'Popup reset — all visitors will see it again on their next visit.');
        } else {
            admin_flash('error', 'Could not save data/popup.json.');
        }
        admin_redirect('popup.php');
    }

    $cfg['enabled']        = !empty($_POST['enabled']);
    $cfg['promo_only']     = !empty($_POST['promo_only']);
    $cfg['eyebrow']        = trim((string) ($_POST['eyebrow'] ?? ''));
    $cfg['title']          = trim((string) ($_POST['title'] ?? ''));
    $cfg['body']           = trim((string) ($_POST['body'] ?? ''));
    $cfg['coupon_code']    = strtoupper(trim((string) ($_POST['coupon_code'] ?? '')));
    $cfg['cta_label']      = trim((string) ($_POST['cta_label'] ?? ''));
    $cfg['cta_url']        = trim((string) ($_POST['cta_url'] ?? ''));
    $cfg['dismiss_label']  = trim((string) ($_POST['dismiss_label'] ?? 'Maybe later'));
    $cfg['delay_seconds']  = max(0, min(60, (int) ($_POST['delay_seconds'] ?? 6)));
    $cfg['show_once_days'] = max(1, min(365, (int) ($_POST['show_once_days'] ?? 30)));
    $theme                 = (string) ($_POST['theme'] ?? 'ivory');
    $cfg['theme']          = in_array($theme, ['ivory', 'olive', 'sage'], true) ? $theme : 'ivory';

    // Remove existing banner image if requested
    if (!empty($_POST['remove_image']) && !empty($cfg['image'])) {
        if (str_starts_with((string) $cfg['image'], 'assets/img/popup/')) {
            $oldFile = RIAGH_ROOT . '/' . $cfg['image'];
            if (is_file($oldFile)) {
                @unlink($oldFile);
            }
        }
        $cfg['image'] = '';
    }

    // Optional banner image upload
    if (!empty($_FILES['image']['name']) && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $err = (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_OK);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        $maxBytes = 5 * 1024 * 1024;
        if ($err !== UPLOAD_ERR_OK) {
            admin_flash('error', 'Image upload failed (error code ' . $err . ').');
        } elseif ((int) ($_FILES['image']['size'] ?? 0) > $maxBytes) {
            admin_flash('error', 'Image exceeds the 5 MB limit.');
        } else {
            $tmp   = (string) ($_FILES['image']['tmp_name'] ?? '');
            $finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
            $mime  = $finfo ? (string) $finfo->file($tmp) : (string) (mime_content_type($tmp) ?: '');
            if (!isset($allowed[$mime])) {
                admin_flash('error', 'Unsupported image type. Use JPG, PNG, WEBP or GIF.');
            } else {
                $dir = RIAGH_ROOT . '/assets/img/popup';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
                // Delete previous uploaded image
                if (!empty($cfg['image']) && str_starts_with((string) $cfg['image'], 'assets/img/popup/')) {
                    $prev = RIAGH_ROOT . '/' . $cfg['image'];
                    if (is_file($prev)) {
                        @unlink($prev);
                    }
                }
                $filename = 'popup-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
                if (move_uploaded_file($tmp, $dir . '/' . $filename)) {
                    $cfg['image'] = 'assets/img/popup/' . $filename;
                } else {
                    admin_flash('error', 'Could not save uploaded image.');
                }
            }
        }
    }

    if (!empty($_POST['show_again'])) {
        $cfg['id'] = 'popup-' . date('Ymd-His');
    }

    if ($cfg['title'] === '') {
        admin_flash('error', 'Please enter a popup headline.');
        admin_redirect('popup.php');
    }

    if (data_write('popup.json', $cfg)) {
        admin_flash('success', $cfg['enabled'] ? 'Welcome popup saved and live for first-time visitors.' : 'Welcome popup saved (currently disabled).');
    } else {
        admin_flash('error', 'Could not write data/popup.json.');
    }
    admin_redirect('popup.php');
}

admin_header('Popup Message', 'popup');
?>
<div class="adm-head">
  <div>
    <h1>Popup Message</h1>
    <p class="adm-head__sub">Greet first-time visitors with a customisable welcome offer, announcement or note.</p>
  </div>
  <div class="adm-head__actions">
    <span class="pill pill--<?= !empty($cfg['enabled']) ? 'green' : 'muted' ?>" style="align-self:center;padding:6px 14px;font-size:.8rem">
      <?= !empty($cfg['enabled']) ? 'Live on storefront' : 'Disabled' ?>
    </span>
    <form method="post" style="display:inline">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="reset_audience">
      <button class="btn btn--outline btn--sm" type="submit" onclick="return confirm('Show this popup again to visitors who already dismissed it?');">Reset for all visitors</button>
    </form>
  </div>
</div>

<div class="grid-asymmetric">
  <div class="card">
    <div class="card__head"><h2>Customise popup</h2></div>
    <div class="card__body">
      <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">

        <div class="form-grid">
          <div class="field field--full">
            <label class="check-item" style="padding:12px 14px;border:1px solid var(--line);border-radius:12px;background:var(--olive-50)">
              <input type="checkbox" name="enabled" value="1"<?= !empty($cfg['enabled']) ? ' checked' : '' ?>>
              <span><strong>Enable welcome popup</strong> on the storefront</span>
            </label>
          </div>
          <div class="field field--full">
            <label class="check-item">
              <input type="checkbox" name="promo_only" value="1"<?= !empty($cfg['promo_only']) ? ' checked' : '' ?>>
              <span>Only show this popup while the storewide promo is active</span>
            </label>
          </div>

          <div class="field">
            <label for="ppEyebrow">Eyebrow label</label>
            <input id="ppEyebrow" type="text" name="eyebrow" value="<?= e((string) $cfg['eyebrow']) ?>" placeholder="e.g. Welcome to riahgh">
          </div>
          <div class="field">
            <label for="ppTheme">Colour theme</label>
            <select id="ppTheme" name="theme">
              <option value="ivory"<?= $cfg['theme'] === 'ivory' ? ' selected' : '' ?>>Ivory (Light)</option>
              <option value="sage"<?= $cfg['theme'] === 'sage' ? ' selected' : '' ?>>Sage (Soft Green)</option>
              <option value="olive"<?= $cfg['theme'] === 'olive' ? ' selected' : '' ?>>Deep Olive (Dark)</option>
            </select>
          </div>

          <div class="field field--full">
            <label for="ppTitle">Headline *</label>
            <input id="ppTitle" type="text" name="title" value="<?= e((string) $cfg['title']) ?>" required>
          </div>
          <div class="field field--full">
            <label for="ppBody">Message</label>
            <textarea id="ppBody" name="body" style="min-height:92px"><?= e((string) $cfg['body']) ?></textarea>
          </div>

          <div class="field">
            <label for="ppCoupon">Discount code pill (optional)</label>
            <input id="ppCoupon" type="text" name="coupon_code" value="<?= e((string) $cfg['coupon_code']) ?>" placeholder="e.g. RIAHGH10">
            <span class="field__hint">Visitors can tap/click it to copy.</span>
          </div>
          <div class="field">
            <label for="ppDismiss">Dismiss link text</label>
            <input id="ppDismiss" type="text" name="dismiss_label" value="<?= e((string) $cfg['dismiss_label']) ?>" placeholder="Maybe later">
          </div>

          <div class="field">
            <label for="ppCtaLabel">Button text (optional)</label>
            <input id="ppCtaLabel" type="text" name="cta_label" value="<?= e((string) $cfg['cta_label']) ?>" placeholder="Shop bestsellers">
          </div>
          <div class="field">
            <label for="ppCtaUrl">Button link</label>
            <input id="ppCtaUrl" type="text" name="cta_url" value="<?= e((string) $cfg['cta_url']) ?>" placeholder="shop.php or https://…">
          </div>

          <div class="field">
            <label for="ppDelay">Show after (seconds)</label>
            <input id="ppDelay" type="number" min="0" max="60" name="delay_seconds" value="<?= (int) $cfg['delay_seconds'] ?>">
          </div>
          <div class="field">
            <label for="ppDays">Don't show again for (days)</label>
            <input id="ppDays" type="number" min="1" max="365" name="show_once_days" value="<?= (int) $cfg['show_once_days'] ?>">
          </div>

          <div class="field field--full">
            <label for="ppImage">Header image (optional)</label>
            <?php if (!empty($cfg['image'])): ?>
              <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:8px">
                <img src="<?= e(store_url((string) $cfg['image'])) ?>" alt="" style="width:140px;aspect-ratio:16/9;object-fit:cover;border-radius:10px;border:1px solid var(--line)">
                <label class="check-item" style="color:var(--danger)">
                  <input type="checkbox" name="remove_image" value="1">
                  <span>Remove current image</span>
                </label>
              </div>
            <?php endif; ?>
            <div class="upload-zone">
              <input id="ppImage" type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif">
              <span class="field__hint">Landscape image works best (16:9). Max 5 MB.</span>
            </div>
          </div>

          <div class="field field--full">
            <label class="check-item">
              <input type="checkbox" name="show_again" value="1">
              <span>Show this updated message again to returning visitors who dismissed the previous one</span>
            </label>
          </div>
        </div>

        <div class="form-actions">
          <button class="btn btn--primary" type="submit">Save popup settings</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Live preview -->
  <div class="card" style="position:sticky;top:24px">
    <div class="card__head"><h2>Live preview</h2></div>
    <div class="card__body" style="background:rgba(37,43,25,.12);padding:24px 16px">
      <div id="ppPreview" style="border-radius:20px;overflow:hidden;border:1px solid var(--line);box-shadow:var(--shadow);text-align:center;transition:background .2s,color .2s;background:var(--ivory-soft);color:var(--ink)">
        <?php if (!empty($cfg['image'])): ?>
          <img id="pvImg" src="<?= e(store_url((string) $cfg['image'])) ?>" alt="" style="width:100%;aspect-ratio:16/9;object-fit:cover;display:block">
        <?php else: ?>
          <img id="pvImg" src="" alt="" style="width:100%;aspect-ratio:16/9;object-fit:cover;display:none">
        <?php endif; ?>
        <div style="padding:24px 20px">
          <p id="pvEyebrow" style="font-size:.68rem;font-weight:700;letter-spacing:.18em;text-transform:uppercase;margin-bottom:8px;opacity:.85"><?= e((string) $cfg['eyebrow']) ?></p>
          <h3 id="pvTitle" style="font-family:var(--font-display);font-size:1.75rem;line-height:1.08;margin-bottom:10px;color:inherit"><?= e((string) $cfg['title']) ?></h3>
          <p id="pvBody" style="font-size:.88rem;line-height:1.6;margin-bottom:16px;opacity:.9"><?= nl2br(e((string) $cfg['body'])) ?></p>
          <div id="pvCouponWrap" style="margin-bottom:16px;<?= trim((string) $cfg['coupon_code']) === '' ? 'display:none' : '' ?>">
            <span style="display:inline-flex;align-items:center;gap:8px;padding:7px 14px;border-radius:999px;border:1.5px dashed currentColor;font-size:.84rem;font-weight:700;font-family:ui-monospace,monospace" id="pvCoupon"><?= e((string) $cfg['coupon_code']) ?></span>
          </div>
          <div style="display:flex;flex-direction:column;align-items:center;gap:8px">
            <span id="pvCta" class="btn btn--primary" style="width:100%;max-width:220px;<?= trim((string) $cfg['cta_label']) === '' ? 'display:none' : '' ?>"><?= e((string) $cfg['cta_label']) ?></span>
            <span id="pvDismiss" style="font-size:.78rem;text-decoration:underline;opacity:.75"><?= e((string) $cfg['dismiss_label']) ?></span>
          </div>
        </div>
      </div>
      <p class="field__hint" style="margin-top:12px;text-align:center">Campaign ID: <span class="mono"><?= e((string) $cfg['id']) ?></span></p>
    </div>
  </div>
</div>

<script>
(() => {
  const pv = document.getElementById('ppPreview');
  const pvEyebrow = document.getElementById('pvEyebrow');
  const pvTitle = document.getElementById('pvTitle');
  const pvBody = document.getElementById('pvBody');
  const pvCouponWrap = document.getElementById('pvCouponWrap');
  const pvCoupon = document.getElementById('pvCoupon');
  const pvCta = document.getElementById('pvCta');
  const pvDismiss = document.getElementById('pvDismiss');
  const pvImg = document.getElementById('pvImg');

  const themes = {
    ivory: { bg: '#FCF9F2', fg: '#252B19', btnBg: '#3A4520', btnFg: '#F6F1E6' },
    sage:  { bg: '#E5EAD7', fg: '#252B19', btnBg: '#3A4520', btnFg: '#F6F1E6' },
    olive: { bg: '#3A4520', fg: '#F6F1E6', btnBg: '#F6F1E6', btnFg: '#3A4520' }
  };

  const applyTheme = () => {
    const t = themes[document.getElementById('ppTheme').value] || themes.ivory;
    pv.style.background = t.bg;
    pv.style.color = t.fg;
    pvCta.style.background = t.btnBg;
    pvCta.style.color = t.btnFg;
  };

  const sync = () => {
    pvEyebrow.textContent = document.getElementById('ppEyebrow').value;
    pvTitle.textContent = document.getElementById('ppTitle').value || 'Your headline';
    pvBody.textContent = document.getElementById('ppBody').value;
    const code = document.getElementById('ppCoupon').value.trim().toUpperCase();
    pvCouponWrap.style.display = code ? '' : 'none';
    pvCoupon.textContent = code;
    const cta = document.getElementById('ppCtaLabel').value.trim();
    pvCta.style.display = cta ? '' : 'none';
    pvCta.textContent = cta;
    pvDismiss.textContent = document.getElementById('ppDismiss').value;
    applyTheme();
  };

  ['ppEyebrow','ppTitle','ppBody','ppCoupon','ppCtaLabel','ppDismiss','ppTheme'].forEach((id) => {
    document.getElementById(id)?.addEventListener('input', sync);
    document.getElementById(id)?.addEventListener('change', sync);
  });

  document.getElementById('ppImage')?.addEventListener('change', (e) => {
    const f = e.target.files?.[0];
    if (f && f.type.startsWith('image/')) {
      pvImg.src = URL.createObjectURL(f);
      pvImg.style.display = 'block';
    }
  });

  applyTheme();
})();
</script>
<?php admin_footer(); ?>
