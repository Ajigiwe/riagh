<?php
declare(strict_types=1);

/**
 * riahgh — Export SQLite (or JSON seed files) directly to a phpMyAdmin-ready MySQL dump
 * AND optionally import straight into MySQL if storage/db.config.php is configured.
 *
 * Usage:
 *   php scripts/migrate-to-mysql.php --dump    (writes storage/seed-mysql.sql)
 *   php scripts/migrate-to-mysql.php --import  (pushes directly into MySQL from db.config.php)
 */

define('RIAGH_ROOT', dirname(__DIR__));
$mode = in_array('--import', $argv ?? [], true) ? 'import' : 'dump';

$sqlitePath = RIAGH_ROOT . '/storage/riagh.sqlite';
if (!is_file($sqlitePath)) {
    fwrite(STDERR, "SQLite DB not found at {$sqlitePath}\n");
    exit(1);
}

$src = new PDO('sqlite:' . $sqlitePath, null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$schema = file_get_contents(RIAGH_ROOT . '/database/schema.sql');
if ($schema === false) {
    fwrite(STDERR, "Missing database/schema.sql\n");
    exit(1);
}

$sqlVal = static function (mixed $v): string {
    if ($v === null) return 'NULL';
    if (is_int($v) || is_float($v)) return (string) $v;
    $escaped = str_replace(
        ['\\', "\x00", "\n", "\r", "'", '"', "\x1a"],
        ['\\\\', '\\0', '\\n', '\\r', "\\'", '\\"', '\\Z'],
        (string) $v
    );
    return "'{$escaped}'";
};

$tables = [
    'settings'  => ['key', 'value_json', 'updated_at'],
    'products'  => ['slug', 'name', 'category', 'price', 'compare_at_price', 'featured', 'featured_rank', 'sort_order', 'data_json', 'updated_at'],
    'orders'    => ['reference', 'customer_id', 'phone_key', 'status', 'total', 'data_json', 'created_at', 'updated_at'],
    'customers' => ['id', 'name', 'phone', 'phone_key', 'password_hash', 'created_at'],
    'messages'  => ['status', 'data_json', 'created_at'],
    'wholesale' => ['status', 'data_json', 'created_at'],
    'admins'    => ['username', 'password_hash', 'updated_at'],
];

if ($mode === 'dump') {
    $out = "-- Riah Essentials MySQL dump generated " . date('c') . "\n";
    $out .= "SET NAMES utf8mb4;\n\n";
    $out .= $schema . "\n";

    $counts = [];
    foreach ($tables as $table => $cols) {
        $rows = $src->query("SELECT " . implode(', ', array_map(fn($c) => "`{$c}`", $cols)) . " FROM `{$table}`")->fetchAll();
        $counts[$table] = count($rows);
        if (empty($rows)) continue;
        $colList = implode(', ', array_map(fn($c) => "`{$c}`", $cols));
        $out .= "\n-- Data for `{$table}` (" . count($rows) . " rows)\n";
        foreach ($rows as $row) {
            $vals = implode(', ', array_map(fn($c) => $sqlVal($row[$c] ?? null), $cols));
            $out .= "REPLACE INTO `{$table}` ({$colList}) VALUES ({$vals});\n";
        }
    }

    $dest = RIAGH_ROOT . '/storage/seed-mysql.sql';
    file_put_contents($dest, $out);
    echo "Wrote {$dest}\n";
    foreach ($counts as $t => $n) {
        echo sprintf("  %-12s %d rows\n", $t . ':', $n);
    }
    exit(0);
}

// Direct import into MySQL using storage/db.config.php
$cfgPath = RIAGH_ROOT . '/storage/db.config.php';
if (!is_file($cfgPath)) {
    fwrite(STDERR, "Copy storage/db.config.example.php to storage/db.config.php first.\n");
    exit(1);
}
$cfg = require $cfgPath;
$dsnNoDb = sprintf('mysql:host=%s;port=%d;charset=%s', $cfg['host'], (int) ($cfg['port'] ?? 3306), $cfg['charset'] ?? 'utf8mb4');
$dst = new PDO($dsnNoDb, (string) $cfg['username'], (string) $cfg['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$dbName = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $cfg['database']);
$dst->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$dst->exec("USE `{$dbName}`");
$dst->exec($schema);

foreach ($tables as $table => $cols) {
    $rows = $src->query("SELECT " . implode(', ', array_map(fn($c) => "`{$c}`", $cols)) . " FROM `{$table}`")->fetchAll();
    if (empty($rows)) {
        echo sprintf("  %-12s 0 rows\n", $table . ':');
        continue;
    }
    $colList = implode(', ', array_map(fn($c) => "`{$c}`", $cols));
    $phList  = implode(', ', array_fill(0, count($cols), '?'));
    $stmt = $dst->prepare("REPLACE INTO `{$table}` ({$colList}) VALUES ({$phList})");
    foreach ($rows as $row) {
        $stmt->execute(array_map(fn($c) => $row[$c] ?? null, $cols));
    }
    echo sprintf("  %-12s %d rows imported\n", $table . ':', count($rows));
}
echo "MySQL migration complete!\n";
