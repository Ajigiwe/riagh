<?php
declare(strict_types=1);

/**
 * TEMPORARY diagnostic endpoint. Removed after troubleshooting the live 500.
 */

ini_set('display_errors', '0');
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

$token = '7f4c9a2e8b1d6f30c5a9e2d7b4f1c8a3';
if (!hash_equals($token, (string) ($_GET['k'] ?? ''))) {
    http_response_code(404);
    exit("Not found\n");
}

$root = __DIR__;
$out  = [];
$say  = static function (string $line) use (&$out): void {
    $out[] = $line;
};

$say('PHP: ' . PHP_VERSION . ' (' . PHP_SAPI . ')');
foreach (['pdo', 'pdo_mysql', 'pdo_sqlite', 'mbstring', 'curl', 'openssl', 'json'] as $ext) {
    $say('ext ' . $ext . ': ' . (extension_loaded($ext) ? 'yes' : 'NO'));
}

if (isset($_GET['bootstrap'])) {
    register_shutdown_function(static function () use ($say): void {
        $err = error_get_last();
        if (is_array($err)) {
            $say('shutdown last error: ' . $err['type'] . ' ' . $err['message'] . ' @ ' . $err['file'] . ':' . $err['line']);
        }
    });
    try {
        require $root . '/app/bootstrap.php';
        $say('bootstrap: OK');
        $say('site name: ' . (string) ($site['name'] ?? '(empty)'));
        $say('products count: ' . count($products));
    } catch (Throwable $e) {
        $say('bootstrap EXCEPTION: ' . get_class($e) . ': ' . $e->getMessage());
        $say('at ' . $e->getFile() . ':' . $e->getLine());
        $say($e->getTraceAsString());
    }
    echo implode("\n", $out) . "\n";
    exit;
}

$say('storage writable: ' . (is_writable($root . '/storage') ? 'yes' : 'NO'));
$say('data/site.json: ' . (is_file($root . '/data/site.json') ? 'yes' : 'NO'));
$say('data/products.json: ' . (is_file($root . '/data/products.json') ? 'yes' : 'NO'));
$say('paystack config exists: ' . (is_file($root . '/storage/paystack.config.php') ? 'yes' : 'no'));

$dbCfg = $root . '/storage/db.config.php';
$say('db.config.php exists: ' . (is_file($dbCfg) ? 'yes' : 'no'));
if (is_file($dbCfg)) {
    $say('db.config.php readable: ' . (is_readable($dbCfg) ? 'yes' : 'NO'));
    try {
        $cfg = require $dbCfg;
        if (is_array($cfg)) {
            $safe = [];
            foreach (['driver', 'host', 'port', 'database', 'username', 'charset'] as $k) {
                if (array_key_exists($k, $cfg)) {
                    $safe[$k] = $cfg[$k];
                }
            }
            $safe['password_set'] = isset($cfg['password']) && (string) $cfg['password'] !== '';
            $say('db.config values: ' . json_encode($safe, JSON_UNESCAPED_SLASHES));
        } else {
            $say('db.config values: not an array');
        }
    } catch (Throwable $e) {
        $say('db.config EXCEPTION: ' . get_class($e) . ': ' . $e->getMessage());
    }
}

define('RIAGH_ROOT', $root);
foreach (['db.php', 'sms.php', 'functions.php', 'paystack.php', 'icons.php', 'bootstrap.php'] as $file) {
    try {
        if ($file !== 'bootstrap.php') {
            require_once $root . '/app/' . $file;
        }
        $say('require app/' . $file . ': OK');
    } catch (Throwable $e) {
        $say('require app/' . $file . ' EXCEPTION: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    }
}

if (function_exists('db')) {
    try {
        $pdo = db();
        $say('db(): OK');
        $say('driver: ' . db_driver());
        try {
            $say('settings count: ' . (int) $pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn());
            $say('products count: ' . (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn());
            $say('admins count: ' . (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn());
        } catch (Throwable $e) {
            $say('count query EXCEPTION: ' . get_class($e) . ': ' . $e->getMessage());
        }
        try {
            $site = db_get_setting('site');
            $say('site setting keys: ' . implode(',', array_keys($site)));
        } catch (Throwable $e) {
            $say('db_get_setting EXCEPTION: ' . get_class($e) . ': ' . $e->getMessage());
        }
    } catch (Throwable $e) {
        $say('db() EXCEPTION: ' . get_class($e) . ': ' . $e->getMessage());
        $say('at ' . $e->getFile() . ':' . $e->getLine());
    }
}

foreach ([
    $root . '/error_log',
    dirname($root) . '/logs/riahgh.com.error_log',
    dirname($root) . '/logs/error_log',
    dirname($root) . '/logs/php_error_log',
] as $log) {
    if (is_file($log) && is_readable($log)) {
        $lines = @file($log, FILE_IGNORE_NEW_LINES);
        if (is_array($lines) && $lines) {
            $say('--- tail ' . $log . ' ---');
            foreach (array_slice($lines, -25) as $line) {
                if (preg_match('/Fatal|Uncaught|PDOException|Parse error|Error:/i', $line)) {
                    $say($line);
                }
            }
        }
    }
}

echo implode("\n", $out) . "\n";
