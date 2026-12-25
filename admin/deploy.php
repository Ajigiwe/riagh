<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_perm('deploy');

$branch = deploy_branch();
$actor  = (string) ($_SESSION['admin_user'] ?? 'admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        admin_redirect('deploy.php');
    }

    if ((string) ($_POST['action'] ?? '') === 'deploy') {
        $result = deploy_run(RIAGH_ROOT, 'admin', $actor);
        if (!empty($result['ok'])) {
            $stats   = is_array($result['stats'] ?? null) ? $result['stats'] : [];
            $seconds = number_format(((int) ($result['duration_ms'] ?? 0)) / 1000, 1);
            admin_flash('success', sprintf(
                'Deployed %s (%s → %s) in %ss — %d new, %d updated, %d removed.',
                (string) ($result['to'] ?? ''),
                (string) ($result['from'] ?? '?'),
                (string) ($result['to'] ?? ''),
                $seconds,
                (int) ($stats['new'] ?? 0),
                (int) ($stats['updated'] ?? 0),
                (int) ($stats['removed'] ?? 0)
            ));
        } else {
            admin_flash('error', 'Deploy failed: ' . (string) ($result['error'] ?? 'Unknown error'));
        }
    }
    admin_redirect('deploy.php');
}

if (isset($_GET['refresh'])) {
    deploy_remote_commit(RIAGH_ROOT, $branch, true);
    admin_redirect('deploy.php');
}

$state  = deploy_read_state(RIAGH_ROOT);
$remote = deploy_remote_commit(RIAGH_ROOT, $branch, false);
$log    = deploy_read_log(RIAGH_ROOT, 20);

$stateSha   = (string) ($state['sha'] ?? '');
$stateShort = (string) ($state['short'] ?? '');
$remoteOk   = !empty($remote['ok']);
$remoteSha  = $remoteOk ? (string) ($remote['sha'] ?? '') : '';
$remoteShort = $remoteOk ? (string) ($remote['short'] ?? '') : '';
$isCurrent  = $stateSha !== '' && $remoteSha !== '' && hash_equals($stateSha, $remoteSha);
$hasUpdate  = $remoteSha !== '' && !$isCurrent;

$canWriteRoot    = is_dir(RIAGH_ROOT) && is_writable(RIAGH_ROOT);
$canWriteStorage = is_dir(RIAGH_ROOT . '/storage') && is_writable(RIAGH_ROOT . '/storage');
$canDownload     = function_exists('curl_init') || filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN);
$canExtract      = class_exists('ZipArchive') || class_exists('PharData');
$ready           = $canWriteRoot && $canWriteStorage && $canDownload && $canExtract;

$statusLabel = 'Ready to deploy';
$statusTone  = 'olive';
if (!$remoteOk) {
    $statusLabel = 'GitHub unavailable';
    $statusTone  = 'amber';
} elseif ($isCurrent) {
    $statusLabel = 'Up to date';
    $statusTone  = 'green';
} elseif ($hasUpdate) {
    $statusLabel = 'Update available';
    $statusTone  = 'amber';
}

$lastSuccess = null;
foreach ($log as $entry) {
    if (!empty($entry['ok'])) {
        $lastSuccess = $entry;
        break;
    }
}

$fmtDate = static function (string $iso): string {
    if ($iso === '') {
        return '—';
    }
    $ts = strtotime($iso);
    return $ts ? date('j M Y, H:i', $ts) : $iso;
};

$preflight = [
    'Storefront folder writable' => $canWriteRoot,
    'Storage folder writable'    => $canWriteStorage,
    'GitHub download available'  => $canDownload,
    'ZIP extraction available'   => $canExtract,
];

admin_header('Deploy', 'deploy');
?>
<div class="adm-head">
  <div>
    <h1>Deploy engine</h1>
    <p class="adm-head__sub">Pull the latest <strong><?= e($branch) ?></strong> commit from <strong><?= e(RIAGH_DEPLOY_REPO) ?></strong> and update the live storefront. Runtime configs, database data, logs and uploads are preserved.</p>
  </div>
  <div class="adm-head__actions">
    <a class="btn btn--outline" href="<?= e(admin_url('deploy.php?refresh=1')) ?>"><?= icon('returns', 'icon-sm') ?> Check for updates</a>
    <form method="post" style="display:inline" onsubmit="return confirm('Deploy the latest <?= e($branch) ?> commit from GitHub to the live storefront? Runtime configs, database data, logs and uploads will be preserved.');">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="deploy">
      <button class="btn btn--primary" type="submit"<?= $ready ? '' : ' disabled' ?>><?= icon('cloud', 'icon-sm') ?> Deploy latest <?= e($branch) ?></button>
    </form>
  </div>
</div>

<?php if (!$ready): ?>
  <div class="adm-flash adm-flash--error" role="alert">
    <?= icon('info', 'icon-sm') ?>
    <span>One or more preflight checks failed. Fix the blocked items below before deploying.</span>
  </div>
<?php endif; ?>

<section class="kpi-grid" aria-label="Deployment status">
  <div class="kpi-card">
    <div class="kpi-card__top"><span>Live version</span><?= icon('cloud', 'icon-xs') ?></div>
    <div class="kpi-card__val mono" style="font-size:1.8rem"><?= e($stateShort !== '' ? $stateShort : '—') ?></div>
    <div class="kpi-card__sub">
      <?= $stateShort !== '' ? 'Deployed ' . e($fmtDate((string) ($state['deployed_at'] ?? ''))) : 'Not deployed from this dashboard yet' ?>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-card__top"><span>Latest on GitHub</span><?= icon('arrow-up-right', 'icon-xs') ?></div>
    <div class="kpi-card__val mono" style="font-size:1.8rem"><?= e($remoteShort !== '' ? $remoteShort : '—') ?></div>
    <div class="kpi-card__sub">
      <?= $remoteOk ? 'Committed ' . e($fmtDate((string) ($remote['date'] ?? ''))) : e((string) ($remote['error'] ?? 'Could not check GitHub')) ?>
    </div>
  </div>
  <div class="kpi-card">
    <div class="kpi-card__top"><span>Status</span><?= icon('sparkle', 'icon-xs') ?></div>
    <div class="kpi-card__val" style="font-size:1.5rem;padding-top:4px">
      <span class="pill pill--<?= e($statusTone) ?>" style="font-size:.78rem;padding:7px 13px;letter-spacing:.02em"><?= e($statusLabel) ?></span>
    </div>
    <div class="kpi-card__sub"><?= e($branch) ?> · <?= e(RIAGH_DEPLOY_REPO) ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-card__top"><span>Last deploy</span><?= icon('clock', 'icon-xs') ?></div>
    <div class="kpi-card__val" style="font-size:1.8rem">
      <?= $lastSuccess !== null && isset($lastSuccess['duration_ms']) ? e(number_format(((int) $lastSuccess['duration_ms']) / 1000, 1) . 's') : '—' ?>
    </div>
    <div class="kpi-card__sub">
      <?= $lastSuccess !== null ? e($fmtDate((string) ($lastSuccess['at'] ?? ''))) : 'No successful deploys yet' ?>
    </div>
  </div>
</section>

<div class="grid-asymmetric">
  <div class="card">
    <div class="card__head">
      <h2>Latest release</h2>
      <?php if ($remoteOk && !empty($remote['url'])): ?>
        <a class="btn btn--outline btn--sm" href="<?= e((string) $remote['url']) ?>" target="_blank" rel="noopener">View on GitHub <?= icon('arrow-up-right', 'icon-xs') ?></a>
      <?php endif; ?>
    </div>
    <div class="card__body">
      <?php if ($remoteOk): ?>
        <p style="font-size:.95rem;color:var(--olive-ink);line-height:1.55"><strong><?= e($remoteShort) ?></strong> — <?= e((string) ($remote['message'] ?? '')) ?></p>
        <p class="muted" style="font-size:.82rem;margin-top:6px">
          <?= e((string) ($remote['author'] ?? 'GitHub')) ?> · <?= e($fmtDate((string) ($remote['date'] ?? ''))) ?>
          <?php if (!empty($remote['stale'])): ?>
            · <span class="pill pill--amber" style="font-size:.68rem">Cached — GitHub check failed</span>
          <?php endif; ?>
        </p>
      <?php else: ?>
        <div class="adm-flash adm-flash--error" role="alert" style="margin-bottom:0">
          <?= icon('info', 'icon-sm') ?>
          <span>Could not check GitHub: <?= e((string) ($remote['error'] ?? 'unknown error')) ?></span>
        </div>
      <?php endif; ?>

      <hr style="border:0;border-top:1px solid var(--line);margin:20px 0">

      <h3 style="font-size:1.05rem;color:var(--olive-deep);margin-bottom:6px">How the deploy works</h3>
      <p class="muted" style="font-size:.88rem;line-height:1.6">
        Clicking <strong>Deploy latest <?= e($branch) ?></strong> downloads that GitHub commit as a ZIP archive,
        validates it, then syncs the application files into the live storefront folder. Files removed from the
        repository are removed from the storefront too, so temporary scripts do not linger.
      </p>
      <p class="muted" style="font-size:.88rem;line-height:1.6;margin-top:8px">
        The current live version is recorded in <code>storage/deploy-state.json</code>; the last 20 deploys appear below.
        A lock in <code>storage/deploy.lock</code> prevents two deployments from overlapping.
      </p>
      <?php if ($stateShort !== ''): ?>
        <p class="muted" style="font-size:.8rem;margin-top:12px;padding-top:12px;border-top:1px dashed var(--line)">
          Last deployed by <strong><?= e((string) ($state['deployed_by'] ?? 'admin')) ?></strong>
          on <?= e($fmtDate((string) ($state['deployed_at'] ?? ''))) ?>
          <?php if (!empty($state['message'])): ?>· <?= e((string) $state['message']) ?><?php endif; ?>
        </p>
      <?php endif; ?>
    </div>
  </div>

  <div style="display:flex;flex-direction:column;gap:20px">
    <div class="card" style="margin-bottom:0">
      <div class="card__head"><h2>Preflight checks</h2></div>
      <div class="card__body" style="display:flex;flex-direction:column;gap:12px">
        <?php foreach ($preflight as $label => $ok): ?>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:12px">
            <span style="font-size:.88rem;color:var(--olive-ink)"><?= e($label) ?></span>
            <span class="pill pill--<?= $ok ? 'green' : 'red' ?>"><?= $ok ? 'Ready' : 'Blocked' ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card" style="margin-bottom:0">
      <div class="card__head"><h2>Preserved on deploy</h2></div>
      <div class="card__body">
        <ul style="margin:0;padding-left:18px;display:flex;flex-direction:column;gap:6px;font-size:.86rem;color:var(--muted);line-height:1.45">
          <li><code>deploy/config.php</code> (webhook secret &amp; settings)</li>
          <li><code>storage/db.config.php</code>, <code>sms.config.php</code> &amp; <code>paystack.config.php</code></li>
          <li>SQLite database, MySQL dumps, order JSON &amp; logs</li>
          <li>Uploaded product, popup &amp; hero media</li>
          <li>cPanel files such as <code>.well-known/</code> and <code>cgi-bin/</code></li>
        </ul>
      </div>
    </div>
  </div>
</div>

<div class="card" style="margin-top:20px">
  <div class="card__head">
    <h2>Deploy history</h2>
    <span class="muted" style="font-size:.8rem">Last 20 entries · <code>storage/deploy.log</code></span>
  </div>
  <?php if (empty($log)): ?>
    <div class="empty-box" style="padding:32px 20px">
      <p>No deployments recorded yet.</p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="adm-table adm-table--cards">
        <thead>
          <tr>
            <th>When</th>
            <th>Result</th>
            <th>Version</th>
            <th>Release / details</th>
            <th>By</th>
            <th>Changes</th>
            <th>Duration</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($log as $entry):
              $ok       = !empty($entry['ok']);
              $at       = (string) ($entry['at'] ?? '');
              $from     = trim((string) ($entry['from'] ?? ''));
              $to       = trim((string) ($entry['to'] ?? ''));
              $provider = (string) ($entry['provider'] ?? ($entry['trigger'] ?? 'admin'));
              $by       = trim((string) ($entry['actor'] ?? ''));
              if ($by === '') {
                  $by = $provider !== '' ? $provider : 'admin';
              }
              $detail = $ok
                  ? (string) ($entry['message'] ?? '')
                  : (string) ($entry['error'] ?? 'Deployment failed');
              if (!$ok && !empty($entry['lint_errors']) && is_array($entry['lint_errors'])) {
                  $detail .= ' ' . implode('; ', array_map('strval', $entry['lint_errors']));
              }
              $shortDetail = function_exists('mb_strimwidth')
                  ? mb_strimwidth($detail, 0, 90, '…', 'UTF-8')
                  : (strlen($detail) > 90 ? substr($detail, 0, 87) . '...' : $detail);
              $stats   = is_array($entry['stats'] ?? null) ? $entry['stats'] : null;
              $changes = $stats !== null
                  ? ((int) ($stats['new'] ?? 0) + (int) ($stats['updated'] ?? 0) + (int) ($stats['removed'] ?? 0)) . ' file' . (((int) ($stats['new'] ?? 0) + (int) ($stats['updated'] ?? 0) + (int) ($stats['removed'] ?? 0)) === 1 ? '' : 's')
                  : '—';
              $duration = isset($entry['duration_ms']) ? number_format(((int) $entry['duration_ms']) / 1000, 1) . 's' : '—';
          ?>
            <tr>
              <td data-label="When" class="muted" style="white-space:nowrap"><?= e($fmtDate($at)) ?></td>
              <td data-label="Result">
                <span class="pill pill--<?= $ok ? 'green' : 'red' ?>"><?= $ok ? 'Success' : 'Failed' ?></span>
              </td>
              <td data-label="Version"><span class="mono"><?= e($from !== '' ? $from : '?') ?> → <?= e($to !== '' ? $to : '—') ?></span></td>
              <td data-label="Details" style="<?= $ok ? '' : 'color:var(--danger)' ?>">
                <?php if ($shortDetail !== ''): ?>
                  <span title="<?= e($detail) ?>"><?= e($shortDetail) ?></span>
                <?php else: ?>
                  <span class="muted">—</span>
                <?php endif; ?>
              </td>
              <td data-label="By"><?= e($by) ?><?php if ($provider !== '' && $provider !== $by): ?><div class="muted" style="font-size:.74rem"><?= e($provider) ?></div><?php endif; ?></td>
              <td data-label="Changes"><?= e($changes) ?></td>
              <td data-label="Duration" class="muted" style="white-space:nowrap"><?= e($duration) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php admin_footer(); ?>
