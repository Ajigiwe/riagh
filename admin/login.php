<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

if (admin_logged_in()) {
    admin_redirect('index.php');
}

$isSetup = !admin_is_configured();
$error   = '';
$userVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        $error = 'Your session expired. Please refresh and try again.';
    } elseif ($isSetup) {
        $userVal = trim((string) ($_POST['username'] ?? ''));
        $pass    = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm'] ?? '');
        if ($userVal === '' || strlen($userVal) < 3) {
            $error = 'Choose a username of at least 3 characters.';
        } elseif (strlen($pass) < 8) {
            $error = 'Choose a password of at least 8 characters.';
        } elseif ($pass !== $confirm) {
            $error = 'Passwords do not match.';
        } elseif (!admin_save_config($userVal, $pass)) {
            $error = 'Could not save admin credentials. Check write permissions on storage/.';
        } else {
            session_regenerate_id(true);
            $_SESSION['admin_auth']    = true;
            $_SESSION['admin_user']    = $userVal;
            $_SESSION['admin_display'] = '';
            $_SESSION['admin_role']    = 'super_admin';
            $_SESSION['admin_perms']   = ['*'];
            admin_flash('success', 'Welcome to riahgh Studio Admin. Your Super Admin account has been created.');
            admin_redirect('index.php');
        }
    } else {
        $userVal = trim((string) ($_POST['username'] ?? ''));
        $pass    = (string) ($_POST['password'] ?? '');
        $keys    = login_throttle_keys('login', $userVal);
        $wait    = login_throttle_blocked($keys);
        if ($wait > 0) {
            $minutes = max(1, (int) ceil($wait / 60));
            $error   = 'Too many failed sign-in attempts. Please wait ' . $minutes . ' minute' . ($minutes === 1 ? '' : 's') . ' and try again.';
        } else {
            $cfg = db_admin_find($userVal);
            if ($cfg && password_verify($pass, (string) $cfg['password_hash'])) {
                login_throttle_clear($keys);
                session_regenerate_id(true);
                $_SESSION['admin_auth']    = true;
                $_SESSION['admin_user']    = $cfg['username'];
                $_SESSION['admin_display'] = $cfg['display_name'] ?? '';
                $_SESSION['admin_role']    = $cfg['role'] ?? 'super_admin';
                $_SESSION['admin_perms']   = (array) ($cfg['permissions'] ?? ['*']);
                admin_redirect(admin_first_allowed_page());
            }
            login_throttle_fail($keys);
            usleep(250000);
            $error = 'Invalid username or password.';
        }
    }
}

$cssFile = RIAGH_ROOT . '/admin/assets/admin.css';
$cssVer  = is_file($cssFile) ? (string) filemtime($cssFile) : '1';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= $isSetup ? 'Set up admin' : 'Sign in' ?> — riahgh admin</title>
  <link rel="icon" type="image/png" href="<?= e(store_url('assets/img/favicon.png')) ?>">
  <link rel="apple-touch-icon" href="<?= e(store_url('assets/img/apple-touch-icon.png')) ?>">
  <link rel="stylesheet" href="<?= e(admin_url('assets/admin.css?v=' . $cssVer)) ?>">
</head>
<body class="auth-page">
  <div class="auth-card">
    <div class="auth-card__brand">
      <img src="<?= e(store_url('assets/img/logo.png')) ?>" alt="Riah Essentials" style="height:58px;width:auto">
    </div>
    <h1><?= $isSetup ? 'Create admin account' : 'Studio Admin' ?></h1>
    <p class="auth-card__sub">
      <?= $isSetup
          ? 'First-time setup: choose a username and password to protect your riahgh dashboard.'
          : 'Sign in to manage orders, products, messages and store settings.' ?>
    </p>

    <?php if ($error !== ''): ?>
      <div class="adm-flash adm-flash--error" role="alert">
        <?= icon('info', 'icon-sm') ?>
        <span><?= e($error) ?></span>
      </div>
    <?php endif; ?>

    <form method="post" autocomplete="on" style="display:flex;flex-direction:column;gap:14px">
      <?= csrf_field() ?>
      <div class="field">
        <label for="username">Username</label>
        <input id="username" type="text" name="username" value="<?= e($userVal) ?>" required autofocus autocomplete="username">
      </div>
      <div class="field">
        <label for="password">Password</label>
        <div class="password-field">
          <input id="password" type="password" name="password" required autocomplete="<?= $isSetup ? 'new-password' : 'current-password' ?>"<?= $isSetup ? ' minlength="8"' : '' ?>>
          <button class="password-toggle" type="button" data-password-toggle="#password" aria-controls="password" aria-pressed="false" aria-label="Show password">Show</button>
        </div>
        <?php if ($isSetup): ?>
          <span class="field__hint">Minimum 8 characters. Stored hashed in <code>storage/admin.json</code>.</span>
        <?php endif; ?>
      </div>
      <?php if ($isSetup): ?>
        <div class="field">
          <label for="confirm">Confirm password</label>
          <div class="password-field">
            <input id="confirm" type="password" name="confirm" required autocomplete="new-password" minlength="8">
            <button class="password-toggle" type="button" data-password-toggle="#confirm" aria-controls="confirm" aria-pressed="false" aria-label="Show password">Show</button>
          </div>
        </div>
      <?php endif; ?>
      <button class="btn btn--primary btn--block" type="submit" style="margin-top:6px;padding:12px 18px">
        <?= $isSetup ? 'Create account & enter dashboard' : 'Sign in' ?>
      </button>
    </form>

    <div class="auth-card__foot">
      <a href="<?= e(store_url('index.php')) ?>">← Back to storefront</a>
    </div>
  </div>
  <script>
    document.querySelectorAll('[data-password-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var input = document.querySelector(btn.getAttribute('data-password-toggle'));
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.textContent = show ? 'Hide' : 'Show';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        btn.setAttribute('aria-label', (show ? 'Hide' : 'Show') + ' password');
      });
    });
  </script>
</body>
</html>
