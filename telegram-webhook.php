<?php
declare(strict_types=1);

/**
 * Telegram bot webhook endpoint.
 *
 * Configured automatically from Studio Admin -> Product Pipeline -> Set webhook.
 * Telegram sends every bot update here; requests are authenticated with the
 * X-Telegram-Bot-Api-Secret-Token header generated in the admin settings.
 */

require __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$respond = static function (int $status, string $message): never {
    http_response_code($status);
    echo json_encode(['ok' => $status >= 200 && $status < 300, 'message' => $message], JSON_UNESCAPED_SLASHES);
    exit;
};

$secret = telegram_webhook_secret();
$given  = (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
if ($secret === '' || $given === '' || !hash_equals($secret, $given)) {
    telegram_log(['action' => 'webhook', 'ok' => false, 'error' => 'Invalid secret token.']);
    $respond(403, 'Invalid secret token.');
}

$raw = (string) file_get_contents('php://input');
if ($raw === '') {
    $respond(400, 'Empty update payload.');
}
$update = json_decode($raw, true);
if (!is_array($update)) {
    $respond(400, 'Invalid JSON payload.');
}

telegram_handle_update($update);
$respond(200, 'OK');
