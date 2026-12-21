<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

unset($_SESSION['admin_auth'], $_SESSION['admin_user']);
session_regenerate_id(true);
admin_redirect('login.php');
