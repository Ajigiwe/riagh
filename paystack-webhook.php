<?php
declare(strict_types=1);

/**
 * Paystack webhook endpoint.
 * Point Paystack Dashboard -> Settings -> API Keys & Webhooks -> Webhook URL here.
 * Verifies x-paystack-signature (HMAC SHA-512) before trusting the payload.
 */

require __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$respond = static function (int $status, string $message): never {
    http_response_code($status);
    echo json_encode(['ok' => $status >= 200 && $status < 300, 'message' => $message], JSON_UNESCAPED_SLASHES);
    exit;
};

$raw = (string) file_get_contents('php://input');
if ($raw === '') {
    $respond(400, 'Empty webhook payload.');
}

$payload = json_decode($raw, true);
if (!is_array($payload)) {
    $respond(400, 'Invalid JSON payload.');
}

$event   = (string) ($payload['event'] ?? '');
$data    = is_array($payload['data'] ?? null) ? $payload['data'] : [];
$txRef   = trim((string) ($data['reference'] ?? ''));
$metaRef = '';
if (is_array($data['metadata'] ?? null)) {
    $metaRef = trim((string) ($data['metadata']['order_reference'] ?? ''));
}

$order = paystack_find_order_by_tx_reference($txRef);
if (!$order && $metaRef !== '') {
    $candidate = db_order_find($metaRef);
    $storedRef = is_array($candidate['payment'] ?? null) ? (string) ($candidate['payment']['reference'] ?? '') : '';
    if ($candidate && $txRef !== '' && $storedRef !== '' && hash_equals($storedRef, $txRef)) {
        $order = $candidate;
    }
}

$mode = is_array($order['payment'] ?? null) ? (string) ($order['payment']['mode'] ?? '') : '';
$signature = (string) ($_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '');
if (!paystack_verify_webhook_signature($raw, $signature, $mode !== '' ? $mode : null)) {
    paystack_log([
        'action' => 'webhook',
        'ok'     => false,
        'ref'    => $txRef,
        'event'  => $event,
        'error'  => 'Invalid webhook signature.',
    ]);
    $respond(401, 'Invalid signature.');
}

if (!str_starts_with($event, 'charge.')) {
    paystack_log(['action' => 'webhook', 'ok' => true, 'ignored' => true, 'event' => $event, 'ref' => $txRef]);
    $respond(200, 'Event ignored.');
}

if (!$order) {
    paystack_log(['action' => 'webhook', 'ok' => false, 'error' => 'Order not found for reference.', 'ref' => $txRef, 'event' => $event]);
    $respond(200, 'No matching order.');
}

$txStatus = strtolower(trim((string) ($data['status'] ?? '')));

if ($event === 'charge.success' && $txStatus === 'success') {
    $result = paystack_mark_order_paid($order, $data, 'webhook');
    if (!$result['ok']) {
        $respond(500, 'Could not confirm payment.');
    }
    $respond(200, 'Payment confirmed.');
}

if (in_array($event, ['charge.failed', 'charge.abandoned', 'charge.reversed'], true)
    || in_array($txStatus, ['failed', 'abandoned', 'declined', 'reversed'], true)) {
    $failureStatus = in_array($txStatus, ['failed', 'abandoned', 'declined', 'reversed'], true)
        ? $txStatus
        : (string) substr($event, strlen('charge.'));
    $result = paystack_mark_order_failed($order, $data, 'webhook', $failureStatus);
    if (!$result['ok']) {
        $respond(500, 'Could not record payment failure.');
    }
    $respond(200, 'Payment failure recorded.');
}

paystack_log([
    'action' => 'webhook',
    'ok'     => false,
    'ref'    => $txRef,
    'order'  => (string) ($order['reference'] ?? ''),
    'event'  => $event,
    'status' => $txStatus !== '' ? $txStatus : 'unknown',
    'error'  => 'Unsupported charge event state.',
]);
$respond(200, 'Event ignored.');
