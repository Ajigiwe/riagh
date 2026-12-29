<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_perm('products');

$adminUser = (string) ($_SESSION['admin_user'] ?? 'admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        admin_redirect('pipeline.php');
    }
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_settings') {
        $new = [
            'enabled'        => !empty($_POST['enabled']),
            'admin_chat_ids' => implode(', ', telegram_parse_chat_ids((string) ($_POST['admin_chat_ids'] ?? ''))),
        ];
        $tokenInput = trim((string) ($_POST['bot_token'] ?? ''));
        if ($tokenInput !== '') {
            $new['bot_token'] = $tokenInput;
        }
        if (!empty($_POST['clear_token'])) {
            $new['bot_token'] = '';
        }
        $secretInput = trim((string) ($_POST['webhook_secret'] ?? ''));
        if ($secretInput !== '') {
            $clean = (string) preg_replace('/[^A-Za-z0-9_-]/', '', $secretInput);
            if (strlen($clean) >= 8) {
                $new['webhook_secret'] = $clean;
            } else {
                admin_flash('error', 'Webhook secret must be at least 8 characters (A–Z, a–z, 0–9, _ or -).');
                admin_redirect('pipeline.php#telegram');
            }
        }
        $current = telegram_config();
        if (trim((string) ($current['webhook_secret'] ?? '')) === '' && empty($new['webhook_secret'])) {
            $new['webhook_secret'] = bin2hex(random_bytes(24));
        }
        if (telegram_save_config($new)) {
            admin_flash('success', 'Telegram bot settings saved.');
        } else {
            admin_flash('error', 'Could not save Telegram bot settings.');
        }
        admin_redirect('pipeline.php#telegram');
    }

    if ($action === 'set_webhook') {
        if (telegram_bot_token() === '') {
            admin_flash('error', 'Save a Telegram bot token first.');
            admin_redirect('pipeline.php#telegram');
        }
        $webhookUrl = telegram_webhook_url(store_url('telegram-webhook.php'));
        $res = telegram_set_webhook($webhookUrl);
        if ($res['ok']) {
            admin_flash('success', 'Telegram webhook set to ' . $webhookUrl);
        } else {
            admin_flash('error', 'Telegram rejected the webhook: ' . ($res['error'] ?: 'unknown error'));
        }
        admin_redirect('pipeline.php#telegram');
    }

    if ($action === 'delete_webhook') {
        $res = telegram_delete_webhook();
        if ($res['ok']) {
            admin_flash('success', 'Telegram webhook removed. The bot will stop receiving messages until you set it again.');
        } else {
            admin_flash('error', 'Could not remove webhook: ' . ($res['error'] ?: 'unknown error'));
        }
        admin_redirect('pipeline.php#telegram');
    }

    if ($action === 'test_message') {
        $me = telegram_get_me();
        if (!$me['ok']) {
            admin_flash('error', 'Telegram bot token check failed: ' . ($me['error'] ?: 'unknown error'));
            admin_redirect('pipeline.php#telegram');
        }
        if (empty(telegram_admin_chat_ids())) {
            admin_flash('error', 'Add at least one admin chat ID before sending a test message.');
            admin_redirect('pipeline.php#telegram');
        }
        $botName = (string) ($me['result']['username'] ?? 'bot');
        $sent = telegram_notify_admins("✅ Test message from riahgh Studio Admin.\nBot: @{$botName}\nProduct Pipeline is connected.");
        if ($sent['sent'] > 0) {
            admin_flash('success', 'Test message sent to ' . $sent['sent'] . ' admin chat' . ($sent['sent'] === 1 ? '' : 's') . (($sent['failed'] > 0) ? ' (' . $sent['failed'] . ' failed — check the chat IDs).' : '.'));
        } else {
            admin_flash('error', 'Test message failed for all admin chats. Check the chat IDs and that each chat has started the bot.');
        }
        admin_redirect('pipeline.php#telegram');
    }

    if ($action === 'approve') {
        $id  = trim((string) ($_POST['id'] ?? ''));
        $sub = pipeline_find($id);
        if (!$sub || ($sub['status'] ?? '') !== 'pending') {
            admin_flash('error', 'That submission is no longer pending approval.');
            admin_redirect('pipeline.php');
        }
        $override = [
            'name'              => (string) ($_POST['name'] ?? ''),
            'slug'              => (string) ($_POST['slug'] ?? ''),
            'short_name'        => (string) ($_POST['short_name'] ?? ''),
            'subtitle'          => (string) ($_POST['subtitle'] ?? ''),
            'price'             => (string) ($_POST['price'] ?? ''),
            'compare_at_price'  => (string) ($_POST['compare_at_price'] ?? ''),
            'badge'             => (string) ($_POST['badge'] ?? ''),
            'category'          => (string) ($_POST['category'] ?? ''),
            'size'              => (string) ($_POST['size'] ?? ''),
            'collections'       => (array) ($_POST['collections'] ?? []),
            'featured'          => !empty($_POST['featured']),
            'is_bundle'         => !empty($_POST['is_bundle']),
            'short_description' => (string) ($_POST['short_description'] ?? ''),
            'description'       => (string) ($_POST['description'] ?? ''),
            'benefits'          => (string) ($_POST['benefits'] ?? ''),
            'how_to_use'        => (string) ($_POST['how_to_use'] ?? ''),
            'ingredients'       => (string) ($_POST['ingredients'] ?? ''),
            'allergens'         => (string) ($_POST['allergens'] ?? ''),
            'important'         => (string) ($_POST['important'] ?? ''),
        ];
        $removeList = array_map('strval', (array) ($_POST['remove_images'] ?? []));
        $altMap     = (array) ($_POST['image_alts'] ?? []);
        $keepImages = [];
        $removed    = [];
        foreach ((array) ($sub['images'] ?? []) as $idx => $img) {
            $src = (string) ($img['src'] ?? '');
            if ($src === '') {
                continue;
            }
            if (in_array($src, $removeList, true)) {
                $removed[] = $src;
                continue;
            }
            $alt = trim((string) ($altMap[$idx] ?? ($img['alt'] ?? '')));
            $keepImages[] = ['src' => $src, 'alt' => $alt !== '' ? $alt : trim((string) ($_POST['name'] ?? ''))];
        }
        $res = pipeline_approve($id, $adminUser, $override, $keepImages);
        if ($res['ok']) {
            foreach ($removed as $src) {
                telegram_delete_staged_file($src);
            }
            $prod = $res['product'] ?? [];
            admin_flash('success', "Approved and published '" . (string) ($prod['name'] ?? '') . "' at product.php?slug=" . (string) ($prod['slug'] ?? ''));
            admin_redirect('pipeline.php');
        }
        admin_flash('error', $res['error'] ?: 'Could not approve that submission.');
        admin_redirect('pipeline.php?view=' . urlencode($id));
    }

    if ($action === 'reject') {
        $id     = trim((string) ($_POST['id'] ?? ''));
        $reason = trim((string) ($_POST['reject_reason'] ?? ''));
        $res    = pipeline_reject($id, $reason, $adminUser);
        if ($res['ok']) {
            admin_flash('success', 'Submission rejected and its staged photos removed.');
        } else {
            admin_flash('error', $res['error'] ?: 'Could not reject submission.');
        }
        admin_redirect('pipeline.php');
    }

    if ($action === 'republish') {
        $id  = trim((string) ($_POST['id'] ?? ''));
        $res = pipeline_approve($id, $adminUser, null, null, true);
        if ($res['ok']) {
            $prod = $res['product'] ?? [];
            admin_flash('success', "Published again: '" . (string) ($prod['name'] ?? '') . "' at product.php?slug=" . (string) ($prod['slug'] ?? ''));
        } else {
            admin_flash('error', $res['error'] ?: 'Could not publish that submission again.');
        }
        admin_redirect('pipeline.php');
    }

    if ($action === 'delete_submission') {
        $id  = trim((string) ($_POST['id'] ?? ''));
        $res = pipeline_delete_submission($id);
        if ($res['ok']) {
            admin_flash('success', 'Submission record removed.');
        } else {
            admin_flash('error', $res['error'] ?: 'Submission not found.');
        }
        admin_redirect('pipeline.php');
    }
}

$cfg             = telegram_config();
$viewId          = trim((string) ($_GET['view'] ?? ''));
$viewSub         = $viewId !== '' ? pipeline_find($viewId) : null;
$allSubs         = pipeline_all();
$catalogueSlugs  = [];
foreach (db_all_products() as $cp) {
    $cpSlug = (string) ($cp['slug'] ?? '');
    if ($cpSlug !== '') {
        $catalogueSlugs[$cpSlug] = true;
    }
}
$pendingSubs     = [];
$historySubs     = [];
$draftCount      = 0;
foreach ($allSubs as $sub) {
    $st = (string) ($sub['status'] ?? '');
    if ($st === 'pending') {
        $pendingSubs[] = $sub;
    } elseif ($st === 'approved' || $st === 'rejected') {
        $historySubs[] = $sub;
    } elseif ($st === 'draft') {
        $draftCount++;
    }
}
usort($pendingSubs, static fn(array $a, array $b): int => strcmp((string) ($b['submitted_at'] ?? $b['updated_at'] ?? ''), (string) ($a['submitted_at'] ?? $a['updated_at'] ?? '')));
usort($historySubs, static fn(array $a, array $b): int => strcmp((string) ($b['reviewed_at'] ?? $b['updated_at'] ?? ''), (string) ($a['reviewed_at'] ?? $a['updated_at'] ?? '')));

$webhookInfo = null;
if (isset($_GET['check_webhook']) && telegram_bot_token() !== '') {
    $webhookInfo = telegram_get_webhook_info();
}
$hasToken     = telegram_bot_token() !== '';
$webhookUrl   = telegram_webhook_url(store_url('telegram-webhook.php'));
$colList      = telegram_collections();
$mainCats     = ['Wellness', 'Weight Management', 'Feminine Products', 'Supplements'];
$isHttps      = str_starts_with($webhookUrl, 'https://');
$logPath      = RIAGH_ROOT . '/storage/telegram.log';
$logLines     = [];
if (is_file($logPath)) {
    foreach (array_reverse(array_slice(file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -12)) as $line) {
        $decoded = json_decode($line, true);
        if (is_array($decoded)) {
            $logLines[] = $decoded;
        }
    }
}

admin_header('Product Pipeline', 'pipeline');
?>
<div class="adm-head">
  <div>
    <h1>Product Pipeline</h1>
    <p class="adm-head__sub">Approve products sent through the Telegram bot. Approved submissions go straight into the storefront catalogue.</p>
  </div>
  <div class="adm-head__actions">
    <span class="pill pill--<?= $pendingSubs ? 'amber' : 'muted' ?>" style="padding:6px 14px;font-size:.8rem"><?= count($pendingSubs) ?> pending approval</span>
  </div>
</div>

<?php if ($viewSub && ($viewSub['status'] ?? '') === 'pending'):
    $p        = array_merge(pipeline_blank_product(), is_array($viewSub['product'] ?? null) ? $viewSub['product'] : []);
    $curCat   = (string) $p['category'];
    $selCols  = (array) $p['collections'];
    $subId    = (string) $viewSub['id'];
    $imgCount = count((array) ($viewSub['images'] ?? []));
?>
  <div class="card">
    <div class="card__head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
      <h2 style="margin:0">Review submission <span class="mono"><?= e($subId) ?></span></h2>
      <a class="btn btn--outline btn--sm" href="<?= e(admin_url('pipeline.php')) ?>">← Back to pipeline</a>
    </div>
    <div class="card__body">
      <p class="muted" style="margin-bottom:16px;font-size:.86rem">
        Submitted<?= !empty($viewSub['submitted_at']) ? ' ' . e(admin_date((string) $viewSub['submitted_at'])) : '' ?>
        by <?= e((string) ($viewSub['from_name'] ?? '') !== '' ? (string) $viewSub['from_name'] : 'Telegram user') ?>
        · <?= (int) $imgCount ?> photo<?= $imgCount === 1 ? '' : 's' ?>
        · Chat ID <span class="mono"><?= e((string) ($viewSub['chat_id'] ?? '')) ?></span>
      </p>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="approve">
        <input type="hidden" name="id" value="<?= e($subId) ?>">

        <?php if (!empty($viewSub['images'])): ?>
          <div class="field field--full" style="margin-bottom:16px">
            <label>Product photos</label>
            <div class="img-gallery">
              <?php foreach ((array) $viewSub['images'] as $idx => $img):
                  $src = (string) ($img['src'] ?? '');
                  $alt = (string) ($img['alt'] ?? ''); ?>
                <div class="img-tile<?= $idx === 0 ? ' is-primary' : '' ?>">
                  <div class="img-tile__media">
                    <img src="<?= e(store_url($src)) ?>" alt="<?= e($alt) ?>" loading="lazy">
                    <?php if ($idx === 0): ?><span class="img-tile__badge">Primary</span><?php endif; ?>
                  </div>
                  <div class="img-tile__body">
                    <input type="text" name="image_alts[<?= (int) $idx ?>]" value="<?= e($alt) ?>" placeholder="Alt text">
                    <div class="img-tile__controls">
                      <label class="check-item" style="font-size:.76rem;color:var(--danger);padding:3px 8px;border:1px solid rgba(180,67,44,.25);border-radius:99px;background:rgba(180,67,44,.06)">
                        <input type="checkbox" name="remove_images[]" value="<?= e($src) ?>">
                        <span>Remove</span>
                      </label>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
            <span class="field__hint">First photo is the primary image. At least one photo must stay. The first photo is shown on cards and search results.</span>
          </div>
        <?php endif; ?>

        <div class="form-grid">
          <div class="field">
            <label for="plName">Product name *</label>
            <input id="plName" type="text" name="name" value="<?= e((string) $p['name']) ?>" required>
          </div>
          <div class="field">
            <label for="plShort">Short name</label>
            <input id="plShort" type="text" name="short_name" value="<?= e((string) $p['short_name']) ?>">
          </div>
          <div class="field">
            <label for="plSlug">URL slug</label>
            <input id="plSlug" type="text" name="slug" value="<?= e((string) $p['slug']) ?>" placeholder="auto-generated-from-name">
            <span class="field__hint">If this slug already exists, a numeric suffix is added automatically.</span>
          </div>
          <div class="field">
            <label for="plSubtitle">Subtitle</label>
            <input id="plSubtitle" type="text" name="subtitle" value="<?= e((string) $p['subtitle']) ?>">
          </div>
          <div class="field">
            <label for="plPrice">Price (GH₵) *</label>
            <input id="plPrice" type="number" step="0.01" min="0.01" name="price" value="<?= e((string) $p['price']) ?>" required>
          </div>
          <div class="field">
            <label for="plCompare">Original price (optional, GH₵)</label>
            <input id="plCompare" type="number" step="0.01" min="0" name="compare_at_price" value="<?= e((string) ($p['compare_at_price'] ?? '')) ?>">
          </div>
          <div class="field">
            <label for="plCategory">Category</label>
            <select id="plCategory" name="category">
              <?php foreach ($mainCats as $catOpt): ?>
                <option value="<?= e($catOpt) ?>"<?= $curCat === $catOpt ? ' selected' : '' ?>><?= e($catOpt) ?></option>
              <?php endforeach; ?>
              <?php if ($curCat !== '' && !in_array($curCat, $mainCats, true)): ?>
                <option value="<?= e($curCat) ?>" selected><?= e($curCat) ?></option>
              <?php endif; ?>
            </select>
          </div>
          <div class="field">
            <label for="plSize">Size / pack details</label>
            <input id="plSize" type="text" name="size" value="<?= e((string) $p['size']) ?>">
          </div>
          <div class="field">
            <label for="plBadge">Badge (optional)</label>
            <input id="plBadge" type="text" name="badge" value="<?= e((string) $p['badge']) ?>">
          </div>
          <div class="field">
            <label>Collections</label>
            <div class="check-row">
              <?php foreach ($colList as $c): ?>
                <label class="check-item">
                  <input type="checkbox" name="collections[]" value="<?= e($c['slug']) ?>"<?= in_array($c['slug'], $selCols, true) ? ' checked' : '' ?>>
                  <span><?= e($c['name']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="field field--full">
            <div class="check-row">
              <label class="check-item">
                <input type="checkbox" name="featured" value="1"<?= !empty($p['featured']) ? ' checked' : '' ?>>
                <span><strong>Featured</strong> (show on homepage bestsellers)</span>
              </label>
              <label class="check-item">
                <input type="checkbox" name="is_bundle" value="1"<?= !empty($p['is_bundle']) ? ' checked' : '' ?>>
                <span><strong>Bundle</strong></span>
              </label>
            </div>
          </div>
          <div class="field field--full">
            <label for="plShortDesc">Short description</label>
            <textarea id="plShortDesc" name="short_description" style="min-height:70px"><?= e((string) $p['short_description']) ?></textarea>
          </div>
          <div class="field field--full">
            <label for="plDesc">Full description</label>
            <textarea id="plDesc" name="description" style="min-height:120px"><?= e((string) $p['description']) ?></textarea>
            <span class="field__hint">Separate paragraphs with a blank line.</span>
          </div>
          <div class="field field--full">
            <label for="plBenefits">Key benefits (one per line)</label>
            <textarea id="plBenefits" name="benefits" style="min-height:85px"><?= e((string) $p['benefits']) ?></textarea>
          </div>
          <div class="field field--full">
            <label for="plHow">How to use (one step per line)</label>
            <textarea id="plHow" name="how_to_use" style="min-height:75px"><?= e((string) $p['how_to_use']) ?></textarea>
          </div>
          <div class="field field--full">
            <label for="plIng">Contents &amp; key ingredients</label>
            <textarea id="plIng" name="ingredients" style="min-height:75px"><?= e((string) $p['ingredients']) ?></textarea>
          </div>
          <div class="field field--full">
            <label for="plAllergens">Dietary info / allergens</label>
            <textarea id="plAllergens" name="allergens" style="min-height:55px"><?= e((string) $p['allergens']) ?></textarea>
          </div>
          <div class="field field--full">
            <label for="plImportant">Storage &amp; caution</label>
            <textarea id="plImportant" name="important" style="min-height:70px"><?= e((string) $p['important']) ?></textarea>
          </div>
        </div>
        <div class="form-actions">
          <a class="btn btn--outline" href="<?= e(admin_url('pipeline.php')) ?>">Cancel</a>
          <button class="btn btn--primary" type="submit"><?= icon('check', 'icon-sm') ?> Approve &amp; publish</button>
        </div>
      </form>

      <form method="post" style="margin-top:20px;padding-top:16px;border-top:1px dashed var(--line);display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap" onsubmit="return confirm('Reject this submission and delete its staged photos?');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reject">
        <input type="hidden" name="id" value="<?= e($subId) ?>">
        <div class="field" style="flex:1;min-width:220px;margin:0">
          <label for="rejectReason">Rejection reason (optional — sent to the submitter on Telegram)</label>
          <input id="rejectReason" type="text" name="reject_reason" placeholder="e.g. Price missing / photo unclear">
        </div>
        <button class="btn btn--danger" type="submit"><?= icon('close', 'icon-sm') ?> Reject submission</button>
      </form>
    </div>
  </div>
<?php elseif ($viewSub): ?>
  <div class="card">
    <div class="card__head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
      <h2 style="margin:0">Submission <span class="mono"><?= e((string) $viewSub['id']) ?></span> · <?= e(pipeline_status_label((string) ($viewSub['status'] ?? ''))) ?></h2>
      <a class="btn btn--outline btn--sm" href="<?= e(admin_url('pipeline.php')) ?>">← Back to pipeline</a>
    </div>
    <div class="card__body">
      <?php $vp = array_merge(pipeline_blank_product(), is_array($viewSub['product'] ?? null) ? $viewSub['product'] : []); ?>
      <dl class="meta-list">
        <div class="meta-item"><dt>Product</dt><dd><?= e((string) $vp['name']) ?></dd></div>
        <div class="meta-item"><dt>Price</dt><dd><?= e(telegram_money((float) $vp['price'])) ?></dd></div>
        <div class="meta-item"><dt>Status</dt><dd><?= e(pipeline_status_label((string) ($viewSub['status'] ?? ''))) ?></dd></div>
        <div class="meta-item"><dt>Submitted by</dt><dd><?= e((string) ($viewSub['from_name'] ?? 'Telegram user')) ?> (chat <?= e((string) ($viewSub['chat_id'] ?? '')) ?>)</dd></div>
        <?php if (!empty($viewSub['reviewed_by'])): ?><div class="meta-item"><dt>Reviewed by</dt><dd><?= e((string) $viewSub['reviewed_by']) ?><?= !empty($viewSub['reviewed_at']) ? ' · ' . e(admin_date((string) $viewSub['reviewed_at'])) : '' ?></dd></div><?php endif; ?>
        <?php if (!empty($viewSub['product_slug'])):
            $slugInCatalogue = isset($catalogueSlugs[(string) $viewSub['product_slug']]); ?>
          <div class="meta-item"><dt>Product</dt><dd>
            <?php if ($slugInCatalogue): ?>
              <a href="<?= e(store_url('product.php?slug=' . urlencode((string) $viewSub['product_slug']))) ?>" target="_blank" rel="noopener" style="text-decoration:underline">View on storefront</a>
            <?php else: ?>
              <span class="pill pill--red">Not in catalogue</span>
            <?php endif; ?>
          </dd></div>
        <?php endif; ?>
        <?php if (trim((string) ($viewSub['reject_reason'] ?? '')) !== ''): ?><div class="meta-item" style="grid-column:1/-1"><dt>Rejection reason</dt><dd><?= e((string) $viewSub['reject_reason']) ?></dd></div><?php endif; ?>
      </dl>
      <?php if (($viewSub['status'] ?? '') === 'approved' && (!empty($viewSub['product_slug']) && !isset($catalogueSlugs[(string) $viewSub['product_slug']]))): ?>
        <div class="adm-flash adm-flash--error" role="alert" style="margin:14px 0 0">
          <?= icon('info', 'icon-sm') ?>
          <span>This submission is marked approved but its product is missing from the catalogue. Use “Publish again” to re-add it.</span>
        </div>
      <?php endif; ?>
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:16px;align-items:center">
        <?php if (($viewSub['status'] ?? '') === 'approved'): ?>
          <form method="post" style="margin:0" onsubmit="return confirm('Publish this approved submission to the catalogue again?');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="republish">
            <input type="hidden" name="id" value="<?= e((string) $viewSub['id']) ?>">
            <button class="btn btn--primary btn--sm" type="submit"><?= icon('upload', 'icon-sm') ?> Publish again</button>
          </form>
        <?php endif; ?>
        <form method="post" style="margin:0" onsubmit="return confirm('Remove this submission record from the pipeline?');">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete_submission">
          <input type="hidden" name="id" value="<?= e((string) $viewSub['id']) ?>">
          <button class="btn btn--danger btn--sm" type="submit"><?= icon('trash', 'icon-xs') ?> Remove record</button>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="card" id="telegram">
  <div class="card__head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <h2 style="margin:0">Telegram bot settings</h2>
    <span class="pill pill--<?= telegram_enabled() ? 'green' : ($hasToken ? 'amber' : 'muted') ?>">
      <?= telegram_enabled() ? 'Bot active' : ($hasToken ? 'Token saved · disabled' : 'Not configured') ?>
    </span>
  </div>
  <div class="card__body">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_settings">
      <div class="form-grid">
        <div class="field field--full">
          <label class="check-item" style="padding:12px 14px;border:1px solid var(--line);border-radius:12px;background:var(--olive-50)">
            <input type="checkbox" name="enabled" value="1"<?= !empty($cfg['enabled']) ? ' checked' : '' ?>>
            <span><strong>Enable Telegram product uploads</strong></span>
          </label>
          <span class="field__hint">When disabled, the bot ignores incoming messages and submissions.</span>
        </div>
        <div class="field">
          <label for="tgToken">Bot token (from @BotFather)</label>
          <input id="tgToken" type="password" name="bot_token" value="" placeholder="<?= $hasToken ? 'Saved (' . e(telegram_key_hint(telegram_bot_token())) . ') — leave blank to keep' : '123456789:AA...' ?>" autocomplete="off">
          <span class="field__hint">Stored on the server only. Leave blank to keep the saved token.</span>
        </div>
        <div class="field">
          <label for="tgChats">Admin chat IDs (comma separated)</label>
          <input id="tgChats" type="text" name="admin_chat_ids" value="<?= e((string) ($cfg['admin_chat_ids'] ?? '')) ?>" placeholder="e.g. 123456789, -1001234567890">
          <span class="field__hint">Send <strong>/id</strong> to your bot on Telegram to get your chat ID. These chats receive approval notifications and can use the Approve / Reject buttons.</span>
        </div>
        <div class="field">
          <label for="tgSecret">Webhook secret (optional)</label>
          <input id="tgSecret" type="text" name="webhook_secret" value="" placeholder="<?= telegram_webhook_secret() !== '' ? 'Saved — leave blank to keep' : 'Auto-generated when you save' ?>" autocomplete="off">
          <span class="field__hint">Telegram sends this secret with every update; requests without it are rejected. Leave blank to keep/generate automatically.</span>
        </div>
        <div class="field">
          <label class="check-item" style="padding:8px 0">
            <input type="checkbox" name="clear_token" value="1">
            <span>Remove the saved bot token</span>
          </label>
        </div>
        <div class="field field--full">
          <label for="tgWebhook">Webhook URL (set automatically by “Set webhook”)</label>
          <input id="tgWebhook" type="text" value="<?= e($webhookUrl) ?>" readonly onclick="this.select()">
          <span class="field__hint">
            <?= $isHttps ? 'HTTPS detected — ready for Telegram.' : '⚠ This URL is not HTTPS. Telegram requires a public HTTPS URL for webhooks, so set the bot up on your live domain.' ?>
          </span>
        </div>
      </div>
      <div class="form-actions">
        <button class="btn btn--primary" type="submit">Save bot settings</button>
      </div>
    </form>

    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px;padding-top:16px;border-top:1px dashed var(--line)">
      <form method="post" style="margin:0">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="set_webhook">
        <button class="btn btn--outline btn--sm" type="submit"><?= icon('cloud', 'icon-sm') ?> Set webhook</button>
      </form>
      <form method="post" style="margin:0">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="test_message">
        <button class="btn btn--outline btn--sm" type="submit"><?= icon('whatsapp', 'icon-sm') ?> Send test message</button>
      </form>
      <a class="btn btn--outline btn--sm" href="<?= e(admin_url('pipeline.php?check_webhook=1#telegram')) ?>">Check webhook status</a>
      <form method="post" style="margin:0" onsubmit="return confirm('Delete the Telegram webhook? The bot will stop receiving messages until you set it again.');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete_webhook">
        <button class="btn btn--danger btn--sm" type="submit">Delete webhook</button>
      </form>
    </div>

    <?php if ($webhookInfo !== null): ?>
      <div style="margin-top:14px;padding:12px 14px;border:1px solid var(--line);border-radius:12px;background:var(--ivory);font-size:.84rem">
        <?php if ($webhookInfo['ok']): $wi = is_array($webhookInfo['result']) ? $webhookInfo['result'] : []; ?>
          <strong>Webhook status:</strong>
          URL: <span class="mono"><?= e((string) ($wi['url'] ?? '(none set)')) ?></span>
          · Pending updates: <?= (int) ($wi['pending_update_count'] ?? 0) ?>
          <?php if (!empty($wi['last_error_message'])): ?>
            <br><span style="color:var(--danger)">Last error (<?= e(date('j M Y, H:i', (int) ($wi['last_error_date'] ?? time()))) ?>): <?= e((string) $wi['last_error_message']) ?></span>
          <?php endif; ?>
        <?php else: ?>
          <strong>Webhook status check failed:</strong> <?= e((string) $webhookInfo['error']) ?>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div style="margin-top:18px;padding-top:16px;border-top:1px dashed var(--line);font-size:.84rem;color:var(--ink-soft);line-height:1.65">
      <strong style="color:var(--olive-ink)">How it works</strong>
      <ol style="margin:8px 0 0 18px;padding:0;display:grid;gap:4px">
        <li>Create a bot in Telegram with <strong>@BotFather</strong> and paste its token above, then save.</li>
        <li>Click <strong>Set webhook</strong> (your live site must be reachable over HTTPS).</li>
        <li>Open your bot in Telegram and send <strong>/id</strong>, then add that chat ID to <strong>Admin chat IDs</strong> and save.</li>
        <li>Send <strong>/newproduct</strong> to the bot, send the product details in the template it shows, send up to <?= (int) TELEGRAM_MAX_IMAGES ?> photos, then <strong>/done</strong>.</li>
        <li>The submission appears below. Approve it here (edit anything first) or use the <strong>Approve / Reject</strong> buttons in the Telegram notification.</li>
      </ol>
    </div>
  </div>
</div>

<div class="card">
  <div class="card__head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <h2 style="margin:0">Pending approval<?= $pendingSubs ? ' (' . count($pendingSubs) . ')' : '' ?></h2>
    <?php if ($draftCount > 0): ?><span class="muted" style="font-size:.82rem"><?= (int) $draftCount ?> draft<?= $draftCount === 1 ? '' : 's' ?> still in progress in Telegram</span><?php endif; ?>
  </div>
  <?php if (empty($pendingSubs)): ?>
    <div class="card__body">
      <p class="muted" style="margin:0">No submissions waiting for approval. When someone sends a product with <strong>/newproduct</strong> and <strong>/done</strong> on Telegram, it will land here.</p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="adm-table adm-table--cards">
        <thead>
          <tr>
            <th>Product</th>
            <th>Price</th>
            <th>Category</th>
            <th class="cell-num">Photos</th>
            <th>Submitted</th>
            <th>From</th>
            <th class="cell-actions">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pendingSubs as $sub):
              $sp   = array_merge(pipeline_blank_product(), is_array($sub['product'] ?? null) ? $sub['product'] : []);
              $imgs = is_array($sub['images'] ?? null) ? $sub['images'] : [];
              $thumb = (string) ($imgs[0]['src'] ?? ''); ?>
            <tr>
              <td class="cell-primary">
                <div class="prod-cell">
                  <?php if ($thumb !== ''): ?>
                    <img class="prod-thumb" src="<?= e(store_url($thumb)) ?>" alt="" width="44" height="54">
                  <?php endif; ?>
                  <div>
                    <strong><?= e((string) $sp['name'] !== '' ? (string) $sp['name'] : '(no name)') ?></strong>
                    <small class="mono"><?= e((string) $sub['id']) ?></small>
                  </div>
                </div>
              </td>
              <td data-label="Price"><strong><?= e(telegram_money((float) $sp['price'])) ?></strong></td>
              <td data-label="Category"><?= e((string) $sp['category']) ?></td>
              <td class="cell-num" data-label="Photos"><?= count($imgs) ?></td>
              <td class="muted" data-label="Submitted"><?= e(admin_date((string) ($sub['submitted_at'] ?? $sub['updated_at'] ?? ''))) ?></td>
              <td class="muted" data-label="From"><?= e((string) ($sub['from_name'] ?? '') !== '' ? (string) $sub['from_name'] : 'Telegram') ?></td>
              <td class="cell-actions">
                <a class="btn btn--primary btn--sm" href="<?= e(admin_url('pipeline.php?view=' . urlencode((string) $sub['id']))) ?>">Review</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card__head"><h2>Reviewed submissions</h2></div>
  <?php if (empty($historySubs)): ?>
    <div class="card__body"><p class="muted" style="margin:0">Approved and rejected submissions will be listed here.</p></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="adm-table adm-table--cards">
        <thead>
          <tr>
            <th>Product</th>
            <th>Status</th>
            <th>Price</th>
            <th>Reviewed</th>
            <th>By</th>
            <th class="cell-actions">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($historySubs as $sub):
              $sp       = array_merge(pipeline_blank_product(), is_array($sub['product'] ?? null) ? $sub['product'] : []);
              $status   = (string) ($sub['status'] ?? '');
              $slug     = (string) ($sub['product_slug'] ?? '');
              $inCat    = $slug !== '' && isset($catalogueSlugs[$slug]); ?>
            <tr>
              <td class="cell-primary">
                <div>
                  <strong><?= e((string) $sp['name']) ?></strong>
                  <small class="mono"><?= e((string) $sub['id']) ?></small>
                </div>
              </td>
              <td data-label="Status">
                <span class="pill pill--<?= $status === 'approved' ? 'green' : 'red' ?>"><?= e(pipeline_status_label($status)) ?></span>
                <?php if ($status === 'approved' && !$inCat): ?>
                  <span class="pill pill--red" style="margin-left:4px">Not in catalogue</span>
                <?php endif; ?>
                <?php if ($status === 'rejected' && trim((string) ($sub['reject_reason'] ?? '')) !== ''): ?>
                  <div class="muted" style="font-size:.76rem;margin-top:3px"><?= e((string) $sub['reject_reason']) ?></div>
                <?php endif; ?>
              </td>
              <td data-label="Price"><?= e(telegram_money((float) $sp['price'])) ?></td>
              <td class="muted" data-label="Reviewed"><?= e(admin_date((string) ($sub['reviewed_at'] ?? $sub['updated_at'] ?? ''))) ?></td>
              <td class="muted" data-label="By"><?= e((string) ($sub['reviewed_by'] ?? '—')) ?></td>
              <td class="cell-actions">
                <div style="display:inline-flex;gap:6px;flex-wrap:wrap">
                  <?php if ($status === 'approved' && $inCat): ?>
                    <a class="btn btn--outline btn--sm" href="<?= e(store_url('product.php?slug=' . urlencode($slug))) ?>" target="_blank" rel="noopener">View product</a>
                  <?php else: ?>
                    <a class="btn btn--outline btn--sm" href="<?= e(admin_url('pipeline.php?view=' . urlencode((string) $sub['id']))) ?>">Details</a>
                  <?php endif; ?>
                  <?php if ($status === 'approved'): ?>
                    <form method="post" style="display:inline" onsubmit="return confirm('Publish this approved submission to the catalogue again?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="republish">
                      <input type="hidden" name="id" value="<?= e((string) $sub['id']) ?>">
                      <button class="btn btn--primary btn--sm" type="submit">Publish again</button>
                    </form>
                  <?php endif; ?>
                  <form method="post" style="display:inline" onsubmit="return confirm('Remove this submission record from the pipeline history?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_submission">
                    <input type="hidden" name="id" value="<?= e((string) $sub['id']) ?>">
                    <button class="btn btn--danger btn--sm" type="submit" aria-label="Remove record"><?= icon('trash', 'icon-xs') ?></button>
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

<?php if (!empty($logLines)): ?>
<div class="card">
  <div class="card__head"><h2>Recent Telegram activity</h2></div>
  <div class="card__body">
    <div style="display:grid;gap:6px;font-size:.8rem;color:var(--ink-soft)">
      <?php foreach ($logLines as $line): ?>
        <div><span class="mono muted"><?= e((string) ($line['at'] ?? '')) ?></span> · <?= e((string) ($line['action'] ?? '')) ?><?= !empty($line['method']) ? ' ' . e((string) $line['method']) : '' ?><?= isset($line['ok']) ? (($line['ok'] === true || $line['ok'] === 1) ? ' ✓' : ' ✗') : '' ?><?= !empty($line['error']) ? ' — ' . e((string) $line['error']) : '' ?><?= !empty($line['skipped']) ? ' — ' . e((string) $line['skipped']) : '' ?></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<?php admin_footer(); ?>
