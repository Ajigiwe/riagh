<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

function admin_clear_auth_session(): void
{
    unset($_SESSION['admin_auth'], $_SESSION['admin_user'], $_SESSION['admin_role'], $_SESSION['admin_perms'], $_SESSION['admin_display']);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        $fallback = admin_logged_in() ? admin_first_allowed_page() : 'login.php';
        admin_redirect($fallback === 'logout.php' ? 'login.php' : $fallback);
    }
    admin_clear_auth_session();
    admin_redirect('login.php');
}

if (!admin_logged_in()) {
    admin_redirect('login.php');
}
$fallback = admin_first_allowed_page();
if ($fallback === 'logout.php') {
    admin_clear_auth_session();
    admin_redirect('login.php');
}
admin_redirect($fallback);
