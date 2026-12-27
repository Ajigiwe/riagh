<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_perm('data');

$root    = RIAGH_ROOT;
$actor   = (string) ($_SESSION['admin_user'] ?? 'admin');
$isSuper = admin_is_super();

/* ---- Authenticated backup download (Super Admin only: archives contain secrets) ---- */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['download'])) {
    if (!$isSuper) {
        admin_flash('error', 'Only the Super Admin can download backup archives because they contain password hashes and secret keys.');
        admin_redirect('data.php');
    }
    $file     = basename((string) $_GET['download']);
    $dir      = backup_dir($root);
    $realDir  = realpath($dir);
    $realPath = realpath($dir . '/' . $file);
    if ($file === '' || !preg_match('/^riagh-backup-[A-Za-z0-9._-]+\\.zip$/', $file) || $realDir === false || $realPath === false || dirname($realPath) !== $realDir || !is_file($realPath)) {
        admin_flash('error', 'Backup file not found.');
        admin_redirect('data.php');
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Content-Length: ' . (string) filesize($realPath));
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    readfile($realPath);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        admin_redirect('data.php');
    }
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_backup') {
        $res = backup_create($root, $actor, 'Manual backup', 'manual');
        if (!empty($res['ok'])) {
            admin_flash('success', 'Backup created: ' . $res['file'] . ' (' . backup_format_bytes((int) $res['bytes'])
                . ' — ' . backup_counts_summary((array) ($res['counts'] ?? []))
                . '; ' . (int) ($res['media_count'] ?? 0) . ' media file' . ((int) ($res['media_count'] ?? 0) === 1 ? '' : 's') . ').');
        } else {
            admin_flash('error', 'Backup failed: ' . (string) ($res['error'] ?? 'Unknown error'));
        }
        admin_redirect('data.php');
    }

    if ($action === 'upload_backup') {
        if (empty($_FILES['backup_file']) || !is_array($_FILES['backup_file'])) {
            admin_flash('error', 'Choose a backup .zip file to upload.');
            admin_redirect('data.php');
        }
        $res = backup_store_upload($root, $_FILES['backup_file'], $actor);
        if (!empty($res['ok'])) {
            admin_flash('success', 'Uploaded backup ' . $res['file'] . ' (' . backup_format_bytes((int) $res['bytes'])
                . ' — ' . backup_counts_summary((array) ($res['counts'] ?? [])) . ').');
            admin_redirect('data.php?restore=' . rawurlencode((string) $res['file']));
        }
        admin_flash('error', 'Upload failed: ' . (string) ($res['error'] ?? 'Unknown error'));
        admin_redirect('data.php');
    }

    if ($action === 'restore_backup') {
        $file         = basename((string) ($_POST['file'] ?? ''));
        $requested    = array_values(array_unique(array_map('strval', (array) ($_POST['tables'] ?? []))));
        $tables       = array_values(array_intersect($requested, array_keys(backup_table_defs())));
        $media        = !empty($_POST['media']);
        $replaceMedia = !empty($_POST['replace_media']);
        $configs      = !empty($_POST['configs']);
        $confirm      = trim((string) ($_POST['confirm'] ?? ''));

        if (!$isSuper && (in_array('admins', $tables, true) || $configs)) {
            admin_flash('error', 'Only the Super Admin can restore admin accounts or runtime config files.');
            admin_redirect('data.php?restore=' . rawurlencode($file));
        }
        if ($confirm !== 'RESTORE') {
            admin_flash('error', 'Type RESTORE to confirm the restore. Nothing was changed.');
            admin_redirect('data.php?restore=' . rawurlencode($file));
        }
        if (empty($tables) && !$media && !$configs) {
            admin_flash('error', 'Choose at least one table, media or runtime config to restore.');
            admin_redirect('data.php?restore=' . rawurlencode($file));
        }

        $res = backup_restore($root, $file, [
            'tables'          => $tables,
            'media'           => $media,
            'replace_media'   => $replaceMedia,
            'configs'         => $configs,
            'allow_sensitive' => $isSuper,
        ], $actor);

        if (!empty($res['ok'])) {
            $defs  = backup_table_defs();
            $parts = [];
            foreach ((array) ($res['tables'] ?? []) as $t => $n) {
                $parts[] = ($defs[$t]['label'] ?? $t) . ' (' . (int) $n . ')';
            }
            if ($media) {
                $text = (int) ($res['media'] ?? 0) . ' media file' . ((int) ($res['media'] ?? 0) === 1 ? '' : 's');
                if ((int) ($res['media_removed'] ?? 0) > 0) {
                    $text .= ', ' . (int) $res['media_removed'] . ' removed';
                }
                $parts[] = $text;
            }
            if ($configs && (int) ($res['configs'] ?? 0) > 0) {
                $parts[] = (int) $res['configs'] . ' runtime config file' . ((int) $res['configs'] === 1 ? '' : 's');
            }
            $msg = 'Restored from ' . $file . ' in ' . number_format(((int) ($res['duration_ms'] ?? 0)) / 1000, 1) . 's'
                . ($parts ? ': ' . implode('; ', $parts) : '') . '.';
            if (!empty($res['safety_backup'])) {
                $msg .= ' Safety backup: ' . $res['safety_backup'] . '.';
            }
            if (in_array('admins', $tables, true)) {
                $msg .= ' Admin accounts were restored — if your login is not in the backup you will need to sign in with a restored account.';
            }
            admin_flash('success', $msg);
            admin_redirect('data.php');
        }
        $err = 'Restore failed: ' . (string) ($res['error'] ?? 'Unknown error');
        if (!empty($res['safety_backup'])) {
            $err .= ' Safety backup: ' . $res['safety_backup'] . '.';
        }
        admin_flash('error', $err);
        admin_redirect('data.php?restore=' . rawurlencode($file));
    }

    if ($action === 'wipe_data') {
        $scope = (string) ($_POST['scope'] ?? '');
        $types = backup_wipe_types();
        if (!isset($types[$scope])) {
            admin_flash('error', 'Unknown wipe type.');
            admin_redirect('data.php#wipe');
        }
        $confirm = trim((string) ($_POST['confirm'] ?? ''));
        if ($confirm !== 'WIPE') {
            admin_flash('error', 'Type WIPE to confirm the wipe. Nothing was changed.');
            admin_redirect('data.php#wipe');
        }
        $res = backup_wipe($root, $scope, $actor);
        if (!empty($res['ok'])) {
            $defs  = backup_table_defs();
            $parts = [];
            foreach ((array) ($res['deleted'] ?? []) as $t => $n) {
                $parts[] = 'deleted ' . (int) $n . ' ' . ($defs[$t]['label'] ?? $t);
            }
            if (!empty($res['reset']) && is_array($res['reset'])) {
                $resetLabels = [
                    'site'              => 'site settings',
                    'collections'       => 'collections',
                    'stockists'         => 'stockists',
                    'faqs'              => 'FAQs',
                    'popup'             => 'popup',
                    'hero'              => 'hero slider',
                    'site.coupons'      => 'promo codes',
                    'products.defaults' => 'default products',
                ];
                $labels = [];
                foreach ($res['reset'] as $r) {
                    $labels[] = $resetLabels[(string) $r] ?? (string) $r;
                }
                $parts[] = 'reset ' . implode(', ', $labels);
            }
            if ((int) ($res['files_removed'] ?? 0) > 0) {
                $parts[] = 'removed ' . (int) $res['files_removed'] . ' file' . ((int) $res['files_removed'] === 1 ? '' : 's');
            }
            if ((int) ($res['logs_cleared'] ?? 0) > 0) {
                $parts[] = 'cleared ' . (int) $res['logs_cleared'] . ' log' . ((int) $res['logs_cleared'] === 1 ? '' : 's');
            }
            $msg = 'Wiped ' . $res['label'] . ': ' . ($parts ? implode('; ', $parts) : 'nothing to remove') . '.';
            if (!empty($res['safety_backup'])) {
                $msg .= ' Safety backup: ' . $res['safety_backup'] . '.';
            }
            admin_flash('success', $msg);
            admin_redirect('data.php');
        }
        $err = 'Wipe failed: ' . (string) ($res['error'] ?? 'Unknown error');
        if (!empty($res['safety_backup'])) {
            $err .= ' Safety backup: ' . $res['safety_backup'] . '.';
        }
        admin_flash('error', $err);
        admin_redirect('data.php#wipe');
    }

    if ($action === 'delete_backup') {
        $res = backup_delete($root, (string) ($_POST['file'] ?? ''), $actor);
        if (!empty($res['ok'])) {
            admin_flash('success', 'Deleted backup ' . $res['file'] . '.');
        } else {
            admin_flash('error', 'Could not delete backup: ' . (string) ($res['error'] ?? 'Unknown error'));
        }
        admin_redirect('data.php');
    }

    admin_redirect('data.php');
}

/* ---- Page data ---- */
$backups     = backup_list($root);
$restoreFile = isset($_GET['restore']) ? basename((string) $_GET['restore']) : '';
$restore     = null;
$restoreError = '';
if ($restoreFile !== '') {
    $dir      = backup_dir($root);
    $realDir  = realpath($dir);
    $realPath = realpath($dir . '/' . $restoreFile);
    if ($realDir !== false && $realPath !== false && dirname($realPath) === $realDir && is_file($realPath)) {
        $loaded = backup_load_archive($realPath);
        if (!empty($loaded['ok'])) {
            $loaded['file']  = $restoreFile;
            $loaded['bytes'] = (int) filesize($realPath);
            $restore = $loaded;
        } else {
            $restoreError = (string) ($loaded['error'] ?? 'Invalid backup archive.');
        }
    } else {
        $restoreError = 'Backup file not found.';
    }
}

$counts      = backup_table_counts();
$wipeTypes   = backup_wipe_types();
$log         = backup_read_log($root, 15);
$zipOk       = class_exists('ZipArchive');
$storageWritable = is_dir($root . '/storage') && is_writable($root . '/storage');
$backupDirWritable = is_dir(backup_dir($root)) ? is_writable(backup_dir($root)) : $storageWritable;
$canBackup   = $zipOk && $storageWritable;
$backupBytes = 0;
foreach ($backups as $b) {
    $backupBytes += (int) ($b['bytes'] ?? 0);
}
$latestBackup = $backups[0] ?? null;

$uploadCounts = [];
foreach (['assets/img/products/uploads', 'assets/img/popup', 'assets/img/hero'] as $dir) {
    $list = [];
    backup_walk_files($root . '/' . $dir, $root, $list);
    $uploadCounts[$dir] = count($list);
}
$uploadCount = array_sum($uploadCounts);
$siteNow     = db_get_setting('site');
$promoCount  = is_array($siteNow['coupons'] ?? null) ? count($siteNow['coupons']) : 0;
$logBytes    = 0;
foreach (['storage/sms.log', 'storage/paystack.log'] as $rel) {
    if (is_file($root . '/' . $rel)) {
        $logBytes += (int) filesize($root . '/' . $rel);
    }
}

$fmtDate = static function (string $iso): string {
    if ($iso === '') {
        return '—';
    }
    $ts = strtotime($iso);
    return $ts ? date('j M Y, H:i', $ts) : $iso;
};

$impact = [
    'orders'    => $counts['orders'] . ' order' . ($counts['orders'] === 1 ? '' : 's'),
    'inbox'     => ($counts['messages'] + $counts['wholesale']) . ' enqu' . (($counts['messages'] + $counts['wholesale']) === 1 ? 'iry' : 'iries'),
    'customers' => $counts['customers'] . ' customer' . ($counts['customers'] === 1 ? '' : 's'),
    'products'  => $counts['products'] . ' product' . ($counts['products'] === 1 ? '' : 's') . ' · ' . $uploadCounts['assets/img/products/uploads'] . ' image' . ($uploadCounts['assets/img/products/uploads'] === 1 ? '' : 's'),
    'content'   => '6 content sections · ' . ($uploadCounts['assets/img/hero'] + $uploadCounts['assets/img/popup']) . ' custom image' . (($uploadCounts['assets/img/hero'] + $uploadCounts['assets/img/popup']) === 1 ? '' : 's'),
    'promos'    => $promoCount . ' promo code' . ($promoCount === 1 ? '' : 's'),
    'logs'      => backup_format_bytes($logBytes) . ' of logs',
    'all'       => $counts['orders'] . ' orders · ' . $counts['customers'] . ' customers · ' . $counts['products'] . ' products · ' . $uploadCount . ' images',
];

$actionMeta = [
    'backup'        => ['label' => 'Backup created',  'tone' => 'olive'],
    'upload_backup' => ['label' => 'Backup uploaded', 'tone' => 'blue'],
    'restore'       => ['label' => 'Restore',         'tone' => 'amber'],
    'wipe'          => ['label' => 'Data wipe',       'tone' => 'red'],
    'delete_backup' => ['label' => 'Backup deleted',  'tone' => 'muted'],
];

$logDetail = static function (array $entry): string {
    if (empty($entry['ok'])) {
        return (string) ($entry['error'] ?? 'Failed');
    }
    $action = (string) ($entry['action'] ?? '');
    $defs   = backup_table_defs();
    $parts  = [];
    if (!empty($entry['file'])) {
        $parts[] = (string) $entry['file'];
    }
    if ($action === 'wipe' && !empty($entry['label'])) {
        $parts[] = (string) $entry['label'];
    }
    if (!empty($entry['counts']) && is_array($entry['counts'])) {
        $parts[] = backup_counts_summary($entry['counts']);
    }
    if (!empty($entry['deleted']) && is_array($entry['deleted'])) {
        $deleted = [];
        foreach ($entry['deleted'] as $t => $n) {
            $deleted[] = (int) $n . ' ' . ($defs[(string) $t]['label'] ?? (string) $t);
        }
        $parts[] = 'deleted ' . implode(', ', $deleted);
    }
    if (!empty($entry['reset']) && is_array($entry['reset'])) {
        $parts[] = 'reset ' . implode(', ', array_map('strval', $entry['reset']));
    }
    if (!empty($entry['tables']) && is_array($entry['tables'])) {
        $restored = [];
        foreach ($entry['tables'] as $t => $n) {
            $restored[] = ($defs[(string) $t]['label'] ?? (string) $t) . ' (' . (int) $n . ')';
        }
        $parts[] = 'restored ' . implode(', ', $restored);
    }
    if (!empty($entry['media'])) {
        $parts[] = (int) $entry['media'] . ' media';
    }
    if (!empty($entry['configs'])) {
        $parts[] = (int) $entry['configs'] . ' config';
    }
    if (!empty($entry['files_removed'])) {
        $parts[] = (int) $entry['files_removed'] . ' files removed';
    }
    if (!empty($entry['logs_cleared'])) {
        $parts[] = (int) $entry['logs_cleared'] . ' logs cleared';
    }
    if (!empty($entry['bytes'])) {
        $parts[] = backup_format_bytes((int) $entry['bytes']);
    }
    if (!empty($entry['safety_backup'])) {
        $parts[] = 'safety: ' . $entry['safety_backup'];
    }
    return implode(' · ', $parts);
};

admin_header('Data & Backups', 'data');
?>
<div class="adm-head">
  <div>
    <h1>Data &amp; Backups</h1>
    <p class="adm-head__sub">Create portable backups, restore store data and wipe selected records. Every restore and wipe automatically saves a safety backup first.</p>
  </div>
  <div class="adm-head__actions">
    <form method="post" style="display:inline" onsubmit="return confirm('Create a new full backup now?');">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_backup">
      <button class="btn btn--primary" type="submit"<?= $canBackup ? '' : ' disabled' ?>><?= icon('database', 'icon-sm') ?> Create backup now</button>
    </form>
  </div>
</div>

<?php if (!$zipOk): ?>
  <div class="adm-flash adm-flash--error" role="alert">
    <?= icon('info', 'icon-sm') ?>
    <span>PHP ZipArchive is not available on this server, so backups and restores are blocked. Ask your host to enable the PHP zip extension.</span>
  </div>
<?php endif; ?>
<?php if (!$backupDirWritable): ?>
  <div class="adm-flash adm-flash--error" role="alert">
    <?= icon('info', 'icon-sm') ?>
    <span><code>storage/backups/</code> is not writable. Fix permissions on <code>storage/</code> before creating backups, restoring or wiping.</span>
  </div>
<?php endif; ?>

<section class="kpi-grid" aria-label="Data summary">
  <div class="kpi-card">
    <div class="kpi-card__top"><span>Orders</span><?= icon('bag', 'icon-xs') ?></div>
    <div class="kpi-card__val"><?= (int) $counts['orders'] ?></div>
    <div class="kpi-card__sub"><?= (int) $counts['customers'] ?> customers · <?= (int) ($counts['messages'] + $counts['wholesale']) ?> enquiries</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-card__top"><span>Catalogue &amp; media</span><?= icon('gift', 'icon-xs') ?></div>
    <div class="kpi-card__val"><?= (int) $counts['products'] ?></div>
    <div class="kpi-card__sub"><?= (int) $uploadCount ?> uploaded image<?= $uploadCount === 1 ? '' : 's' ?> across 3 folders</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-card__top"><span>Saved backups</span><?= icon('database', 'icon-xs') ?></div>
    <div class="kpi-card__val"><?= count($backups) ?></div>
    <div class="kpi-card__sub">
      <?= count($backups) > 0 ? e(backup_format_bytes($backupBytes)) . ' total · newest ' . e($fmtDate((string) ($latestBackup['modified_at'] ?? ''))) : 'No backups yet' ?>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-card__top"><span>Storage status</span><?= icon('shield', 'icon-xs') ?></div>
    <div class="kpi-card__val" style="font-size:1.45rem;padding-top:6px">
      <span class="pill pill--<?= ($storageWritable && $zipOk) ? 'green' : 'red' ?>"><?= ($storageWritable && $zipOk) ? 'Ready' : 'Attention' ?></span>
    </div>
    <div class="kpi-card__sub"><?= e(strtoupper(db_driver())) ?> database · ZipArchive <?= $zipOk ? 'ready' : 'missing' ?></div>
  </div>
</section>

<?php if ($restoreError !== ''): ?>
  <div class="adm-flash adm-flash--error" role="alert" style="margin-bottom:20px">
    <?= icon('info', 'icon-sm') ?>
    <span>Could not prepare restore: <?= e($restoreError) ?></span>
  </div>
<?php endif; ?>

<?php if ($restore !== null):
    $rm          = $restore['manifest'];
    $backupCounts = $restore['counts'];
    $available   = $restore['database']['tables'];
    $trigger     = (string) ($rm['trigger'] ?? 'manual');
?>
  <div class="card" id="restore" style="margin-bottom:22px;border-color:var(--olive)">
    <div class="card__head">
      <h2>Restore from backup</h2>
      <a class="btn btn--outline btn--sm" href="<?= e(admin_url('data.php')) ?>">Cancel</a>
    </div>
    <div class="card__body">
      <p style="font-size:.94rem;color:var(--olive-ink);line-height:1.55">
        <strong class="mono"><?= e((string) $restore['file']) ?></strong>
        · <?= e(backup_format_bytes((int) $restore['bytes'])) ?>
        · created <?= e($fmtDate((string) ($rm['created_at'] ?? ''))) ?>
        by <?= e((string) ($rm['created_by'] ?? 'admin')) ?>
        <?php if ($trigger !== 'manual'): ?>· <?= e((string) ($rm['label'] ?? $trigger)) ?><?php endif; ?>
      </p>
      <p class="muted" style="font-size:.85rem;line-height:1.55;margin-top:6px">
        The backup contains <?= e(backup_counts_summary($backupCounts)) ?>,
        <?= (int) ($rm['media_count'] ?? count($restore['media_entries'])) ?> media file(s),
        <?= (int) ($rm['config_count'] ?? 0) ?> runtime config file(s),
        <?= (int) ($rm['data_count'] ?? 0) ?> seed file(s) and <?= (int) ($rm['legacy_count'] ?? 0) ?> legacy file(s).
        Restoring replaces the selected live data with this snapshot; a safety backup is saved automatically first.
      </p>

      <form method="post" style="margin-top:18px" onsubmit="return confirm('Restore the selected data from this backup? A safety backup will be created first.');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="restore_backup">
        <input type="hidden" name="file" value="<?= e((string) $restore['file']) ?>">

        <div class="form-grid">
          <div class="field">
            <label>Database tables</label>
            <div style="display:flex;flex-direction:column;gap:8px">
              <?php foreach (backup_table_defs() as $table => $def):
                  $hasTable      = isset($available[$table]);
                  $sensitiveTbl  = $table === 'admins';
                  $canRestoreTbl = $hasTable && (!$sensitiveTbl || $isSuper);
                  $checked       = $canRestoreTbl && !$sensitiveTbl; ?>
                <label class="check-item" style="align-items:flex-start;padding:10px 12px;border:1px solid var(--line);border-radius:12px;background:var(--ivory)">
                  <input type="checkbox" name="tables[]" value="<?= e($table) ?>"<?= $checked ? ' checked' : '' ?><?= $canRestoreTbl ? '' : ' disabled' ?> style="margin-top:3px">
                  <span>
                    <strong style="display:block;color:var(--olive-ink)"><?= e($def['label']) ?></strong>
                    <small class="muted" style="font-size:.76rem"><?= $hasTable ? (int) ($backupCounts[$table] ?? 0) . ' row' . ((int) ($backupCounts[$table] ?? 0) === 1 ? '' : 's') . ' in backup' . ($sensitiveTbl && !$isSuper ? ' (Super Admin only)' : '') : 'Not included in this backup' ?></small>
                  </span>
                </label>
              <?php endforeach; ?>
            </div>
            <span class="field__hint">Admin accounts are unchecked by default so your current logins stay active. Only the Super Admin can restore admin accounts.</span>
          </div>

          <div class="field">
            <label>Media &amp; runtime configs</label>
            <div style="display:flex;flex-direction:column;gap:8px">
              <label class="check-item" style="align-items:flex-start;padding:10px 12px;border:1px solid var(--line);border-radius:12px;background:var(--ivory)">
                <input type="checkbox" name="media" value="1" checked style="margin-top:3px">
                <span>
                  <strong style="display:block;color:var(--olive-ink)">Media uploads</strong>
                  <small class="muted" style="font-size:.76rem"><?= (int) ($rm['media_count'] ?? count($restore['media_entries'])) ?> file(s) in backup — product, popup &amp; hero uploads</small>
                </span>
              </label>
              <label class="check-item" style="align-items:flex-start;padding:10px 12px;border:1px solid var(--line);border-radius:12px;background:var(--ivory)">
                <input type="checkbox" name="replace_media" value="1" style="margin-top:3px">
                <span>
                  <strong style="display:block;color:var(--olive-ink)">Exact media mirror</strong>
                  <small class="muted" style="font-size:.76rem">Also delete uploaded files that are not in this backup</small>
                </span>
              </label>
              <label class="check-item" style="align-items:flex-start;padding:10px 12px;border:1px solid var(--line);border-radius:12px;background:var(--ivory)">
                <input type="checkbox" name="configs" value="1"<?= $isSuper ? '' : ' disabled' ?> style="margin-top:3px">
                <span>
                  <strong style="display:block;color:var(--olive-ink)">Runtime config files</strong>
                  <small class="muted" style="font-size:.76rem"><?= (int) ($rm['config_count'] ?? 0) ?> file(s): DB, Paystack, SMS, deploy config &amp; admin.json<?= $isSuper ? '' : ' (Super Admin only)' ?></small>
                </span>
              </label>
            </div>
            <div class="adm-flash adm-flash--error" role="note" style="align-items:flex-start;margin-top:10px;font-size:.8rem;line-height:1.5">
              <?= icon('info', 'icon-sm') ?>
              <span>Restoring runtime configs can point the site at older database credentials or payment keys. Leave unchecked unless you are doing a full disaster recovery.</span>
            </div>
          </div>

          <div class="field field--full">
            <label for="restoreConfirm">Type <code>RESTORE</code> to confirm</label>
            <input id="restoreConfirm" type="text" name="confirm" placeholder="RESTORE" autocomplete="off" required>
          </div>
        </div>

        <div class="form-actions">
          <a class="btn btn--outline" href="<?= e(admin_url('data.php')) ?>">Cancel</a>
          <button class="btn btn--primary" type="submit"><?= icon('returns', 'icon-sm') ?> Restore selected data</button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card__head">
    <h2>Backup archive</h2>
    <span class="muted" style="font-size:.8rem"><?= count($backups) ?> saved · <?= e(backup_format_bytes($backupBytes)) ?> · newest <?= (int) RIAGH_BACKUP_KEEP ?> kept</span>
  </div>
  <div class="card__body" style="border-bottom:1px solid var(--line);display:flex;gap:18px;justify-content:space-between;align-items:flex-end;flex-wrap:wrap">
    <form method="post" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="upload_backup">
      <div class="field">
        <label for="backupFile">Upload a backup .zip</label>
        <input id="backupFile" type="file" name="backup_file" accept=".zip,application/zip" required>
      </div>
      <button class="btn btn--outline" type="submit"><?= icon('upload', 'icon-sm') ?> Upload backup</button>
    </form>
    <p class="muted" style="font-size:.8rem;max-width:430px;line-height:1.55;margin:0">
      Backups contain the database tables, uploaded media and runtime config files, including password hashes and secrets.
      Keep downloads private; archives live in the web-blocked <code>storage/backups/</code> folder.
    </p>
  </div>
  <?php if (empty($backups)): ?>
    <div class="empty-box" style="padding:34px 20px">
      <h3>No backups yet</h3>
      <p>Click <strong>Create backup now</strong> to save your first snapshot. Restores and wipes also add safety backups automatically.</p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="adm-table adm-table--cards">
        <thead>
          <tr>
            <th>Backup</th>
            <th>Created</th>
            <th>Contents</th>
            <th class="cell-num">Size</th>
            <th class="cell-actions">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($backups as $b):
              $bm       = is_array($b['manifest'] ?? null) ? $b['manifest'] : null;
              $valid    = !empty($b['valid']) && $bm !== null;
              $trigger  = $valid ? (string) ($bm['trigger'] ?? 'manual') : '';
              $label    = $valid ? trim((string) ($bm['label'] ?? '')) : '';
              $triggerLabels = [
                  'manual'      => 'Manual',
                  'pre-restore' => 'Safety · pre-restore',
                  'pre-wipe'    => 'Safety · pre-wipe',
              ];
              $tone = $trigger === 'pre-restore' ? 'amber' : ($trigger === 'pre-wipe' ? 'red' : 'olive');
          ?>
            <tr>
              <td class="cell-primary">
                <span class="mono" style="font-weight:700;color:var(--olive-deep)"><?= e((string) $b['file']) ?></span>
                <div style="margin-top:5px;display:flex;gap:5px;flex-wrap:wrap">
                  <?php if ($valid): ?>
                    <?php if ($trigger !== 'manual'): ?>
                      <span class="pill pill--<?= e($tone) ?>"><?= e($triggerLabels[$trigger] ?? $trigger) ?></span>
                    <?php endif; ?>
                    <?php if ($label !== '' && $trigger === 'manual'): ?>
                      <span class="pill pill--muted"><?= e($label) ?></span>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="pill pill--red">Unreadable</span>
                  <?php endif; ?>
                </div>
              </td>
              <td data-label="Created" class="muted">
                <?= e($fmtDate((string) $b['modified_at'])) ?>
                <?php if ($valid): ?><div style="font-size:.76rem">by <?= e((string) ($bm['created_by'] ?? 'admin')) ?></div><?php endif; ?>
              </td>
              <td data-label="Contents">
                <?php if ($valid): ?>
                  <span style="font-size:.82rem"><?= e(backup_counts_summary(is_array($bm['counts'] ?? null) ? $bm['counts'] : [])) ?></span>
                  <div class="muted" style="font-size:.76rem;margin-top:3px">
                    <?= (int) ($bm['media_count'] ?? 0) ?> media · <?= (int) ($bm['config_count'] ?? 0) ?> configs
                    <?php if (!empty($bm['app_commit'])): ?> · <span class="mono"><?= e((string) $bm['app_commit']) ?></span><?php endif; ?>
                  </div>
                <?php else: ?>
                  <span class="muted" style="font-size:.8rem"><?= e((string) ($b['error'] ?? 'Invalid backup archive')) ?></span>
                <?php endif; ?>
              </td>
              <td data-label="Size" class="cell-num muted"><?= e(backup_format_bytes((int) $b['bytes'])) ?></td>
              <td class="cell-actions">
                <div style="display:inline-flex;gap:6px;flex-wrap:wrap;justify-content:flex-end">
                  <?php if ($isSuper): ?>
                    <a class="btn btn--outline btn--sm" href="<?= e(admin_url('data.php?download=' . rawurlencode((string) $b['file']))) ?>"><?= icon('download', 'icon-xs') ?> Download</a>
                  <?php else: ?>
                    <span class="muted" style="font-size:.74rem;align-self:center" title="Backups contain password hashes and secret keys">Download: Super Admin only</span>
                  <?php endif; ?>
                  <?php if ($valid): ?>
                    <a class="btn btn--outline btn--sm" href="<?= e(admin_url('data.php?restore=' . rawurlencode((string) $b['file'])) . '#restore') ?>"><?= icon('returns', 'icon-xs') ?> Restore</a>
                  <?php endif; ?>
                  <form method="post" style="display:inline" onsubmit="return confirm('Delete backup <?= e((string) $b['file']) ?>? This cannot be undone.');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_backup">
                    <input type="hidden" name="file" value="<?= e((string) $b['file']) ?>">
                    <button class="btn btn--danger btn--sm" type="submit" aria-label="Delete backup"><?= icon('trash', 'icon-xs') ?></button>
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

<div class="card" id="wipe" style="margin-top:20px;border-color:rgba(163, 63, 43, .28)">
  <div class="card__head">
    <h2>Data wipe</h2>
    <span class="pill pill--red"><?= icon('info', 'icon-xs') ?> Destructive</span>
  </div>
  <div class="card__body">
    <div class="adm-flash adm-flash--error" role="note" style="align-items:flex-start;margin-bottom:18px;line-height:1.55">
      <?= icon('shield', 'icon-sm') ?>
      <span>
        Choose the exact type of data to wipe. A fresh safety backup is always created first, but wiping cannot be undone without restoring a backup.
        Expand a card, type <code>WIPE</code> and confirm to continue.
      </span>
    </div>

    <div class="grid-2">
      <?php foreach ($wipeTypes as $scope => $spec): ?>
        <div class="card" style="margin-bottom:0;background:var(--ivory);box-shadow:none">
          <div class="card__body">
            <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:8px">
              <h3 style="font-size:1.06rem;color:var(--olive-deep)"><?= e((string) $spec['label']) ?></h3>
              <span class="pill pill--red"><?= e((string) ($impact[$scope] ?? '')) ?></span>
            </div>
            <p class="muted" style="font-size:.86rem;line-height:1.55"><?= e((string) $spec['description']) ?></p>
            <p class="muted" style="font-size:.8rem;line-height:1.5;margin-top:7px"><?= icon('info', 'icon-xs') ?> <?= e((string) $spec['warning']) ?></p>
            <details style="margin-top:12px">
              <summary style="cursor:pointer;color:var(--danger);font-weight:700;font-size:.85rem">Wipe <?= e(strtolower((string) $spec['label'])) ?></summary>
              <form method="post" style="margin-top:12px" onsubmit="return confirm('Wipe <?= e((string) $spec['label']) ?>? A safety backup will be created first.');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="wipe_data">
                <input type="hidden" name="scope" value="<?= e((string) $scope) ?>">
                <div class="field">
                  <label for="wipeConfirm_<?= e((string) $scope) ?>">Type <code>WIPE</code> to confirm</label>
                  <input id="wipeConfirm_<?= e((string) $scope) ?>" type="text" name="confirm" placeholder="WIPE" autocomplete="off" required>
                </div>
                <button class="btn btn--danger btn--sm" type="submit" style="margin-top:10px"><?= icon('trash', 'icon-xs') ?> Wipe <?= e(strtolower((string) $spec['label'])) ?></button>
              </form>
            </details>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="card" style="margin-top:20px">
  <div class="card__head">
    <h2>Backup &amp; restore activity</h2>
    <span class="muted" style="font-size:.8rem">Last 15 entries · <code>storage/backup.log</code></span>
  </div>
  <?php if (empty($log)): ?>
    <div class="empty-box" style="padding:32px 20px">
      <p>No backup, restore or wipe activity recorded yet.</p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="adm-table adm-table--cards">
        <thead>
          <tr>
            <th>When</th>
            <th>Action</th>
            <th>Result</th>
            <th>Details</th>
            <th>By</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($log as $entry):
              $ok       = !empty($entry['ok']);
              $action   = (string) ($entry['action'] ?? '');
              $meta     = $actionMeta[$action] ?? ['label' => ucfirst(str_replace('_', ' ', $action ?: 'activity')), 'tone' => 'muted'];
              $detail   = $logDetail($entry);
              $short    = function_exists('mb_strimwidth') ? mb_strimwidth($detail, 0, 110, '…', 'UTF-8') : (strlen($detail) > 110 ? substr($detail, 0, 107) . '...' : $detail);
              $trigger  = (string) ($entry['trigger'] ?? '');
          ?>
            <tr>
              <td data-label="When" class="muted" style="white-space:nowrap"><?= e($fmtDate((string) ($entry['at'] ?? ''))) ?></td>
              <td data-label="Action"><span class="pill pill--<?= e($meta['tone']) ?>"><?= e($meta['label']) ?></span></td>
              <td data-label="Result"><span class="pill pill--<?= $ok ? 'green' : 'red' ?>"><?= $ok ? 'Success' : 'Failed' ?></span></td>
              <td data-label="Details" style="<?= $ok ? '' : 'color:var(--danger)' ?>">
                <?php if ($detail !== ''): ?>
                  <span title="<?= e($detail) ?>"><?= e($short) ?></span>
                <?php else: ?>
                  <span class="muted">—</span>
                <?php endif; ?>
              </td>
              <td data-label="By">
                <?= e((string) ($entry['actor'] ?? 'admin')) ?>
                <?php if ($trigger === 'pre-restore' || $trigger === 'pre-wipe'): ?>
                  <div class="muted" style="font-size:.74rem">auto safety backup</div>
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



