<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_perm('hero');

$defaults = [
    'autoplay'         => true,
    'interval_seconds' => 6,
    'slides'           => [],
];
$cfg = is_file(RIAGH_ROOT . '/data/hero.json') ? array_merge($defaults, json_read('hero.json')) : $defaults;
$slides = array_values((array) ($cfg['slides'] ?? []));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        admin_redirect('hero.php');
    }
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'settings') {
        $cfg['autoplay']         = !empty($_POST['autoplay']);
        $cfg['interval_seconds'] = max(3, min(20, (int) ($_POST['interval_seconds'] ?? 6)));
        $cfg['slides']           = $slides;
        data_write('hero.json', $cfg);
        admin_flash('success', 'Slider settings saved.');
        admin_redirect('hero.php');
    }

    if ($action === 'move') {
        $id  = (string) ($_POST['id'] ?? '');
        $dir = (string) ($_POST['dir'] ?? '');
        foreach ($slides as $i => $s) {
            if (($s['id'] ?? '') === $id) {
                $swap = $dir === 'up' ? $i - 1 : $i + 1;
                if ($swap >= 0 && $swap < count($slides)) {
                    $tmp = $slides[$swap];
                    $slides[$swap] = $slides[$i];
                    $slides[$i] = $tmp;
                    $cfg['slides'] = $slides;
                    data_write('hero.json', $cfg);
                    admin_flash('success', 'Slide order updated.');
                }
                break;
            }
        }
        admin_redirect('hero.php');
    }

    if ($action === 'toggle') {
        $id = (string) ($_POST['id'] ?? '');
        foreach ($slides as &$s) {
            if (($s['id'] ?? '') === $id) {
                $s['enabled'] = empty($s['enabled']);
                break;
            }
        }
        unset($s);
        $cfg['slides'] = $slides;
        data_write('hero.json', $cfg);
        admin_flash('success', 'Slide visibility updated.');
        admin_redirect('hero.php');
    }

    if ($action === 'delete') {
        $id = (string) ($_POST['id'] ?? '');
        $next = [];
        foreach ($slides as $s) {
            if (($s['id'] ?? '') === $id) {
                $img = (string) ($s['image'] ?? '');
                if (str_starts_with($img, 'assets/img/hero/')) {
                    $full = RIAGH_ROOT . '/' . $img;
                    if (is_file($full)) @unlink($full);
                }
                continue;
            }
            $next[] = $s;
        }
        $cfg['slides'] = $next;
        data_write('hero.json', $cfg);
        admin_flash('success', 'Slide deleted.');
        admin_redirect('hero.php');
    }

    if ($action === 'save_slide') {
        $editId   = trim((string) ($_POST['id'] ?? ''));
        $eyebrow  = trim((string) ($_POST['eyebrow'] ?? ''));
        $headline = trim((string) ($_POST['headline'] ?? ''));
        $accent   = trim((string) ($_POST['accent'] ?? ''));
        $lead     = trim((string) ($_POST['lead'] ?? ''));
        $ctaLabel = trim((string) ($_POST['cta_label'] ?? ''));
        $ctaUrl   = trim((string) ($_POST['cta_url'] ?? ''));
        $secLabel = trim((string) ($_POST['secondary_label'] ?? ''));
        $secUrl   = trim((string) ($_POST['secondary_url'] ?? ''));
        $alt      = trim((string) ($_POST['alt'] ?? ''));
        $enabled  = !empty($_POST['enabled']);
        $imagePath = trim((string) ($_POST['existing_image'] ?? ''));

        if ($headline === '') {
            admin_flash('error', 'Please enter a headline for the slide.');
            admin_redirect($editId !== '' ? 'hero.php?edit=' . urlencode($editId) : 'hero.php?new=1');
        }

        // Optional image upload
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
                    $dir = RIAGH_ROOT . '/assets/img/hero';
                    if (!is_dir($dir)) @mkdir($dir, 0775, true);
                    if ($imagePath !== '' && str_starts_with($imagePath, 'assets/img/hero/')) {
                        $prev = RIAGH_ROOT . '/' . $imagePath;
                        if (is_file($prev)) @unlink($prev);
                    }
                    $filename = 'hero-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
                    if (move_uploaded_file($tmp, $dir . '/' . $filename)) {
                        $imagePath = 'assets/img/hero/' . $filename;
                    } else {
                        admin_flash('error', 'Could not save uploaded image.');
                    }
                }
            }
        }

        if ($imagePath === '') {
            $imagePath = 'assets/img/photos/hero.jpg';
        }

        $record = [
            'id'              => $editId !== '' ? $editId : 'slide-' . date('Ymd-His') . '-' . bin2hex(random_bytes(2)),
            'eyebrow'         => $eyebrow,
            'headline'        => $headline,
            'accent'          => $accent,
            'lead'            => $lead,
            'cta_label'       => $ctaLabel,
            'cta_url'         => $ctaUrl,
            'secondary_label' => $secLabel,
            'secondary_url'   => $secUrl,
            'image'           => $imagePath,
            'alt'             => $alt !== '' ? $alt : $headline,
            'enabled'         => $enabled,
        ];

        $updated = false;
        if ($editId !== '') {
            foreach ($slides as &$s) {
                if (($s['id'] ?? '') === $editId) {
                    $s = $record;
                    $updated = true;
                    break;
                }
            }
            unset($s);
        }
        if (!$updated) {
            $slides[] = $record;
        }
        $cfg['slides'] = $slides;
        if (data_write('hero.json', $cfg)) {
            admin_flash('success', $updated ? 'Slide updated.' : 'New slide added.');
            admin_redirect('hero.php');
        }
        admin_flash('error', 'Could not save data/hero.json.');
        admin_redirect('hero.php');
    }
}

/* Edit / New form */
$editId = isset($_GET['edit']) ? trim((string) $_GET['edit']) : '';
$isNew  = isset($_GET['new']);
if ($isNew || $editId !== '') {
    $slide = null;
    if ($editId !== '') {
        foreach ($slides as $s) {
            if (($s['id'] ?? '') === $editId) {
                $slide = $s;
                break;
            }
        }
    }
    if ($editId !== '' && !$slide) {
        admin_flash('error', 'Slide not found.');
        admin_redirect('hero.php');
    }
    $v = static fn(string $k, mixed $d = ''): mixed => $slide[$k] ?? $d;

    admin_header($slide ? 'Edit slide' : 'Add hero slide', 'hero');
    ?>
    <div class="adm-head">
      <div>
        <p style="margin-bottom:6px"><a href="<?= e(admin_url('hero.php')) ?>" class="muted" style="font-size:.86rem">← All slides</a></p>
        <h1><?= $slide ? 'Edit hero slide' : 'Add new hero slide' ?></h1>
      </div>
    </div>

    <div class="card">
      <div class="card__body">
        <form method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_slide">
          <input type="hidden" name="id" value="<?= e((string) $v('id')) ?>">
          <input type="hidden" name="existing_image" value="<?= e((string) $v('image')) ?>">

          <div class="form-grid">
            <div class="field field--full">
              <label class="check-item" style="padding:12px 14px;border:1px solid var(--line);border-radius:12px;background:var(--olive-50)">
                <input type="checkbox" name="enabled" value="1"<?= !empty($v('enabled', true)) ? ' checked' : '' ?>>
                <span><strong>Visible</strong> in the homepage hero slider</span>
              </label>
            </div>
            <div class="field">
              <label for="hsEyebrow">Eyebrow label (optional)</label>
              <input id="hsEyebrow" type="text" name="eyebrow" value="<?= e((string) $v('eyebrow')) ?>" placeholder="e.g. Women's Daily Supplements">
            </div>
            <div class="field">
              <label for="hsAlt">Image alt text</label>
              <input id="hsAlt" type="text" name="alt" value="<?= e((string) $v('alt')) ?>" placeholder="Describe the photo">
            </div>
            <div class="field">
              <label for="hsHeadline">Headline *</label>
              <input id="hsHeadline" type="text" name="headline" value="<?= e((string) $v('headline')) ?>" placeholder="e.g. Wellness, rooted in" required>
            </div>
            <div class="field">
              <label for="hsAccent">Italic accent line (optional)</label>
              <input id="hsAccent" type="text" name="accent" value="<?= e((string) $v('accent')) ?>" placeholder="e.g. who you are.">
            </div>
            <div class="field field--full">
              <label for="hsLead">Supporting text</label>
              <textarea id="hsLead" name="lead" style="min-height:86px"><?= e((string) $v('lead')) ?></textarea>
            </div>
            <div class="field">
              <label for="hsCtaLabel">Primary button text</label>
              <input id="hsCtaLabel" type="text" name="cta_label" value="<?= e((string) $v('cta_label')) ?>" placeholder="Shop bestsellers">
            </div>
            <div class="field">
              <label for="hsCtaUrl">Primary button link</label>
              <input id="hsCtaUrl" type="text" name="cta_url" value="<?= e((string) $v('cta_url')) ?>" placeholder="shop.php or #bestsellers">
            </div>
            <div class="field">
              <label for="hsSecLabel">Secondary button text (optional)</label>
              <input id="hsSecLabel" type="text" name="secondary_label" value="<?= e((string) $v('secondary_label')) ?>" placeholder="Meet our founder">
            </div>
            <div class="field">
              <label for="hsSecUrl">Secondary button link</label>
              <input id="hsSecUrl" type="text" name="secondary_url" value="<?= e((string) $v('secondary_url')) ?>" placeholder="story.php">
            </div>
            <div class="field field--full">
              <label for="hsImage">Slide image</label>
              <?php if ((string) $v('image') !== ''): ?>
                <div style="margin-bottom:10px">
                  <img src="<?= e(store_url((string) $v('image'))) ?>" alt="" style="width:120px;aspect-ratio:3/4;object-fit:cover;border-radius:12px;border:1px solid var(--line)">
                </div>
              <?php endif; ?>
              <div class="upload-zone">
                <input id="hsImage" type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif">
                <span class="field__hint">Portrait photo (3:4 / 4:5) fits the arch best. JPG, PNG, WEBP or GIF, max 5 MB.</span>
              </div>
            </div>
          </div>

          <div class="form-actions">
            <a class="btn btn--outline" href="<?= e(admin_url('hero.php')) ?>">Cancel</a>
            <button class="btn btn--primary" type="submit"><?= $slide ? 'Save slide' : 'Add slide' ?></button>
          </div>
        </form>
      </div>
    </div>
    <?php
    admin_footer();
    exit;
}

/* Slides list view */
admin_header('Hero Slider', 'hero');
?>
<div class="adm-head">
  <div>
    <h1>Hero Slider</h1>
    <p class="adm-head__sub"><?= count($slides) ?> slide<?= count($slides) === 1 ? '' : 's' ?> configured for the homepage hero.</p>
  </div>
  <div class="adm-head__actions">
    <a class="btn btn--outline" href="<?= e(store_url('index.php')) ?>" target="_blank" rel="noopener"><?= icon('arrow-up-right', 'icon-sm') ?> Preview home</a>
    <a class="btn btn--primary" href="<?= e(admin_url('hero.php?new=1')) ?>"><?= icon('plus', 'icon-sm') ?> Add slide</a>
  </div>
</div>

<div class="card">
  <div class="card__head"><h2>Slides</h2></div>
  <?php if (empty($slides)): ?>
    <div class="empty-box">
      <h3>No slides yet</h3>
      <p>Add your first slide to customise the homepage hero slider.</p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="adm-table adm-table--cards">
        <thead>
          <tr>
            <th>Slide</th>
            <th>CTA</th>
            <th>Status</th>
            <th>Order</th>
            <th class="cell-actions">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($slides as $i => $s): ?>
            <tr>
              <td class="cell-primary">
                <div class="prod-cell">
                  <img class="prod-thumb" src="<?= e(store_url((string) ($s['image'] ?? ''))) ?>" alt="" width="44" height="54">
                  <div>
                    <strong><?= e(trim(($s['headline'] ?? '') . ' ' . ($s['accent'] ?? ''))) ?></strong>
                    <small><?= e((string) ($s['eyebrow'] ?? '')) ?></small>
                  </div>
                </div>
              </td>
              <td data-label="CTA" class="muted"><?= e((string) ($s['cta_label'] ?: '—')) ?></td>
              <td data-label="Status">
                <form method="post" style="display:inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="id" value="<?= e((string) $s['id']) ?>">
                  <button type="submit" class="pill pill--<?= !empty($s['enabled']) ? 'green' : 'muted' ?>">
                    <?= !empty($s['enabled']) ? 'Visible' : 'Hidden' ?>
                  </button>
                </form>
              </td>
              <td data-label="Order">
                <div style="display:inline-flex;gap:4px">
                  <?php if ($i > 0): ?>
                    <form method="post" style="display:inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="move">
                      <input type="hidden" name="id" value="<?= e((string) $s['id']) ?>">
                      <input type="hidden" name="dir" value="up">
                      <button class="btn btn--outline btn--sm" type="submit" aria-label="Move up"><?= icon('arrow-up', 'icon-xs') ?></button>
                    </form>
                  <?php endif; ?>
                  <?php if ($i < count($slides) - 1): ?>
                    <form method="post" style="display:inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="move">
                      <input type="hidden" name="id" value="<?= e((string) $s['id']) ?>">
                      <input type="hidden" name="dir" value="down">
                      <button class="btn btn--outline btn--sm" type="submit" aria-label="Move down" style="transform:rotate(180deg)"><?= icon('arrow-up', 'icon-xs') ?></button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
              <td class="cell-actions">
                <div style="display:inline-flex;gap:6px">
                  <a class="btn btn--outline btn--sm" href="<?= e(admin_url('hero.php?edit=' . urlencode((string) $s['id']))) ?>">Edit</a>
                  <form method="post" style="display:inline" onsubmit="return confirm('Delete this slide?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= e((string) $s['id']) ?>">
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

<div class="card">
  <div class="card__head"><h2>Slider settings</h2></div>
  <div class="card__body">
    <form method="post" class="form-grid" style="align-items:end">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="settings">
      <div class="field">
        <label class="check-item" style="padding:10px 14px;border:1px solid var(--line);border-radius:10px;background:var(--olive-50)">
          <input type="checkbox" name="autoplay" value="1"<?= !empty($cfg['autoplay']) ? ' checked' : '' ?>>
          <span>Auto-advance slides</span>
        </label>
      </div>
      <div class="field">
        <label for="hsInterval">Seconds per slide (3–20)</label>
        <input id="hsInterval" type="number" min="3" max="20" name="interval_seconds" value="<?= (int) ($cfg['interval_seconds'] ?? 6) ?>">
      </div>
      <div class="field field--full" style="align-items:flex-end">
        <button class="btn btn--primary" type="submit">Save slider settings</button>
      </div>
    </form>
  </div>
</div>

<?php admin_footer(); ?>
