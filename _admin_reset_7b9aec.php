<?php
declare(strict_types=1);

/**
 * TEMPORARY one-time admin password reset endpoint.
 * Protected by a secret token whose bcrypt hash is stored below.
 * Deleted automatically after a successful reset and removed from the repo afterwards.
 */

define('RIAGH_ROOT', __DIR__);

require_once RIAGH_ROOT . '/app/db.php';

const ADMIN_RESET_TOKEN_HASH = '$2y$10$axza.GSuqygiZInS/l0s3.CJf0MKwFh1iHWvDW0uCIbx7T8iMKlFm';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Robots-Tag: noindex, nofollow');

function reset_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function reset_token_ok(string $token): bool
{
    return $token !== '' && password_verify($token, ADMIN_RESET_TOKEN_HASH);
}

function reset_page(string $title, string $body): never
{
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="robots" content="noindex, nofollow">';
    echo '<title>' . reset_h($title) . '</title>';
    echo '<style>body{font-family:system-ui,-apple-system,Segoe UI,sans-serif;background:#f6f1e6;color:#25251f;margin:0;padding:40px 16px}';
    echo '.box{max-width:460px;margin:0 auto;background:#fff;border:1px solid #e3dbcb;border-radius:14px;padding:26px;box-shadow:0 10px 30px rgba(0,0,0,.06)}';
    echo 'h1{font-size:1.35rem;margin:0 0 10px}p{line-height:1.5;margin:0 0 14px}.field{display:flex;flex-direction:column;gap:6px;margin:12px 0}';
    echo 'label{font-weight:600;font-size:.9rem}input{font:inherit;padding:10px 12px;border:1px solid #cfc5b0;border-radius:8px}';
    echo 'button{font:inherit;font-weight:600;padding:11px 16px;border:0;border-radius:8px;background:#2f5d3a;color:#fff;cursor:pointer;width:100%}';
    echo '.err{background:#fde8e8;border:1px solid #f5b5b5;padding:10px 12px;border-radius:8px;margin-bottom:12px}';
    echo '.ok{background:#e8f5ea;border:1px solid #a9d5b1;padding:10px 12px;border-radius:8px;margin-bottom:12px}';
    echo 'a{color:#2f5d3a}.hint{font-size:.88rem;color:#6b6557}</style></head><body><div class="box">';
    echo $body;
    echo '</div></body></html>';
    exit;
}

$token = is_string($_POST['token'] ?? null) ? (string) $_POST['token'] : (is_string($_GET['token'] ?? null) ? (string) $_GET['token'] : '');

if (!reset_token_ok($token)) {
    http_response_code(404);
    reset_page('Not found', '<h1>Not found</h1><p>The requested page could not be found.</p>');
}

try {
    $admin = db_admin_get();
} catch (Throwable $e) {
    http_response_code(500);
    reset_page('Reset unavailable', '<h1>Reset unavailable</h1><p>Could not open the admin database.</p>');
}

$error = '';
$success = '';
$username = $admin['username'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPass = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');

    if ($admin === null) {
        $username = trim((string) ($_POST['username'] ?? ''));
    }

    if ($admin === null && strlen($username) < 3) {
        $error = 'Choose a username of at least 3 characters.';
    } elseif (strlen($newPass) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($newPass !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        try {
            if ($admin === null) {
                $ok = db_admin_save($username, $newPass, 'super_admin', ['*'], 'Super Admin');
            } else {
                $stmt = db()->prepare('UPDATE admins SET password_hash = :p, updated_at = :t WHERE username = :u');
                $ok = $stmt->execute([
                    ':p' => password_hash($newPass, PASSWORD_DEFAULT),
                    ':t' => date('c'),
                    ':u' => (string) $admin['username'],
                ]);
            }
            if (!$ok) {
                $error = 'Could not update the admin account.';
            } else {
                @unlink(__FILE__);
                $success = 'Password reset complete. You can now sign in as ' . $username . '.';
            }
        } catch (Throwable $e) {
            $error = 'Could not update the admin account.';
        }
    }
}

if ($success !== '') {
    reset_page('Password reset complete', '<h1>Password reset complete</h1><div class="ok">' . reset_h($success) . '</div><p><a href="/admin/login.php">Go to admin sign-in</a></p><p class="hint">This reset page has been removed. Deploy the latest commit to remove it from the repository as well.</p>');
}

$body  = '<h1>Reset admin password</h1>';
if ($error !== '') {
    $body .= '<div class="err">' . reset_h($error) . '</div>';
}
if ($admin !== null) {
    $body .= '<p>Account: <strong>' . reset_h($username) . '</strong></p>';
    $body .= '<p class="hint">Enter a new password below. The username stays the same.</p>';
} else {
    $body .= '<p>No admin account exists yet. Create the Super Admin account below.</p>';
}
$body .= '<form method="post" autocomplete="off">';
$body .= '<input type="hidden" name="token" value="' . reset_h($token) . '">';
if ($admin === null) {
    $body .= '<div class="field"><label for="username">Username</label><input id="username" name="username" type="text" value="' . reset_h($username) . '" required minlength="3" autocomplete="username"></div>';
}
$body .= '<div class="field"><label for="password">New password</label><input id="password" name="password" type="password" required minlength="8" autocomplete="new-password"></div>';
$body .= '<div class="field"><label for="confirm">Confirm new password</label><input id="confirm" name="confirm" type="password" required minlength="8" autocomplete="new-password"></div>';
$body .= '<button type="submit">Reset password</button></form>';

reset_page('Reset admin password', $body);
