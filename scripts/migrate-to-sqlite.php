<?php
declare(strict_types=1);

/**
 * riahgh — SQLite migration & status check script.
 * Usage: php scripts/migrate-to-sqlite.php
 */

define('RIAGH_ROOT', dirname(__DIR__));
require_once RIAGH_ROOT . '/app/db.php';

$pdo = db();

echo "SQLite DB: " . db_path() . PHP_EOL;
foreach (['settings', 'products', 'orders', 'customers', 'messages', 'wholesale', 'admins'] as $table) {
    $count = (int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    echo sprintf("  %-12s %d rows\n", $table . ':', $count);
}
echo "Done." . PHP_EOL;
