<?php
declare(strict_types=1);

/**
 * riahgh — Moolre SMS API integration
 * Docs: https://docs.moolre.com/api/sms/send
 * Endpoint: POST https://api.moolre.com/open/sms/send
 * Auth: X-API-VASKEY header
 */

const MOOLRE_SMS_ENDPOINT = 'https://api.moolre.com/open/sms/send';
const MOOLRE_SMS_STATUS_ENDPOINT = 'https://api.moolre.com/open/sms/status';

function sms_defaults(): array
{
    return [
        'enabled'           => false,
        'api_vaskey'        => '',
        'sender_id'         => 'Riahgh',
        'admin_phone'       => '',
        'notify_customer'   => true,
        'notify_admin'      => true,
        'notify_on_status'  => true,
    ];
}

function sms_config(): array
{
    $cfg = sms_defaults();
    if (function_exists('db_get_setting')) {
        $saved = db_get_setting('sms', []);
        if (is_array($saved)) {
            $cfg = array_merge($cfg, $saved);
        }
    }
    // Optional file override (gitignored) takes precedence if present.
    $overrideFile = RIAGH_ROOT . '/storage/sms.config.php';
    if (is_file($overrideFile)) {
        $ov = require $overrideFile;
        if (is_array($ov)) {
            $cfg = array_merge($cfg, $ov);
        }
    }
    return $cfg;
}

function sms_save_config(array $data): bool
{
    return function_exists('db_set_setting') ? db_set_setting('sms', $data) : false;
}

function sms_normalize_recipient(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
        return '233' . substr($digits, 1);
    }
    if (strlen($digits) === 9) {
        return '233' . $digits;
    }
    return $digits;
}

function sms_log(array $entry): void
{
    $dir = RIAGH_ROOT . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $entry['at'] = date('c');
    @file_put_contents(
        $dir . '/sms.log',
        json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );
}

/**
 * Fetch the available SMS credit balance from Moolre.
 * Docs: https://docs.moolre.com/api/sms/account-status
 *
 * @return array{ok: bool, http: int, balance: int|null, error: string, response: mixed}
 */
function sms_get_balance(?string $vasKeyOverride = null): array
{
    $cfg = sms_config();
    $vasKey = trim((string) ($vasKeyOverride ?? ($cfg['api_vaskey'] ?? '')));
    if ($vasKey === '') {
        return ['ok' => false, 'http' => 0, 'balance' => null, 'error' => 'Moolre X-API-VASKEY is not configured.', 'response' => null];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'http' => 0, 'balance' => null, 'error' => 'PHP cURL extension is not enabled.', 'response' => null];
    }

    $payload = json_encode(['type' => 2], JSON_UNESCAPED_SLASHES);
    $ch = curl_init(MOOLRE_SMS_STATUS_ENDPOINT);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-API-VASKEY: ' . $vasKey,
        ],
    ]);
    $raw  = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    $apiStatus = is_array($decoded) ? (int) ($decoded['status'] ?? ($http >= 200 && $http < 300 ? 1 : 0)) : 0;
    $ok = ($err === '' && $http >= 200 && $http < 300 && $apiStatus !== 0);
    $error = '';
    $balance = null;
    if (!$ok) {
        $error = $err !== '' ? $err : (string) (is_array($decoded) ? ($decoded['message'] ?? ('HTTP ' . $http)) : ('HTTP ' . $http));
    } elseif (is_array($decoded) && is_array($decoded['data'] ?? null) && array_key_exists('balance', $decoded['data'])) {
        $balance = (int) $decoded['data']['balance'];
    } else {
        $ok = false;
        $error = 'Moolre did not return a credit balance.';
    }

    return [
        'ok'       => $ok,
        'http'     => $http,
        'balance'  => $balance,
        'error'    => $error,
        'response' => $decoded ?? $raw,
    ];
}

/**
 * Send one or multiple SMS messages through Moolre API.
 * Each item in $messages: ['recipient' => '233...', 'message' => '...', 'ref' => '...']
 */
function sms_send(array $messages, ?string $senderIdOverride = null, bool $force = false): array
{
    $cfg = sms_config();
    if (!$force && empty($cfg['enabled'])) {
        return ['ok' => false, 'http' => 0, 'error' => 'SMS is disabled in settings.', 'response' => null];
    }

    $vasKey = trim((string) ($cfg['api_vaskey'] ?? ''));
    if ($vasKey === '') {
        return ['ok' => false, 'http' => 0, 'error' => 'Moolre X-API-VASKEY is not configured.', 'response' => null];
    }

    $senderId = trim((string) ($senderIdOverride ?? ($cfg['sender_id'] ?? 'Riahgh')));
    $senderId = substr($senderId, 0, 11); // Moolre max 11 chars
    if ($senderId === '') {
        return ['ok' => false, 'http' => 0, 'error' => 'Sender ID is required (max 11 chars).', 'response' => null];
    }

    $prepared = [];
    foreach ($messages as $i => $m) {
        $recipient = sms_normalize_recipient((string) ($m['recipient'] ?? ''));
        $text      = trim((string) ($m['message'] ?? ''));
        if (strlen($recipient) < 10 || $text === '') {
            continue;
        }
        $prepared[] = [
            'recipient' => $recipient,
            'message'   => $text,
            'ref'       => (string) ($m['ref'] ?? ('rh-' . date('YmdHis') . '-' . $i . '-' . bin2hex(random_bytes(2)))),
        ];
    }

    if (empty($prepared)) {
        return ['ok' => false, 'http' => 0, 'error' => 'No valid recipient or message text.', 'response' => null];
    }

    $payload = json_encode([
        'type'     => 1,
        'senderid' => $senderId,
        'messages' => $prepared,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if (!function_exists('curl_init')) {
        return ['ok' => false, 'http' => 0, 'error' => 'PHP cURL extension is not enabled.', 'response' => null];
    }

    $ch = curl_init(MOOLRE_SMS_ENDPOINT);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-API-VASKEY: ' . $vasKey,
        ],
    ]);

    $raw  = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    $apiStatus = is_array($decoded) ? (int) ($decoded['status'] ?? ($http >= 200 && $http < 300 ? 1 : 0)) : 0;
    $ok = ($err === '' && $http >= 200 && $http < 300 && $apiStatus !== 0);

    $result = [
        'ok'       => $ok,
        'http'     => $http,
        'error'    => $err !== '' ? $err : (!$ok ? (string) ($decoded['message'] ?? ('HTTP ' . $http)) : ''),
        'response' => $decoded ?? $raw,
        'count'    => count($prepared),
    ];

    sms_log([
        'ok'         => $ok,
        'http'       => $http,
        'sender_id'  => $senderId,
        'count'      => count($prepared),
        'recipients' => array_column($prepared, 'recipient'),
        'error'      => $result['error'],
        'message'    => mb_substr($prepared[0]['message'], 0, 120),
    ]);

    return $result;
}

function sms_send_one(string $recipient, string $message, string $ref = '', bool $force = false): array
{
    return sms_send([
        ['recipient' => $recipient, 'message' => $message, 'ref' => $ref !== '' ? $ref : ('rh-' . date('YmdHis') . '-' . bin2hex(random_bytes(2)))],
    ], null, $force);
}

/**
 * Fires cleanly on checkout completion (never throws or blocks customer order).
 */
function sms_notify_order_placed(array $order): void
{
    try {
        $cfg = sms_config();
        if (empty($cfg['enabled'])) {
            return;
        }
        $ref       = (string) ($order['reference'] ?? '');
        $firstName = (string) ($order['customer']['first_name'] ?? 'there');
        $custPhone = (string) ($order['customer']['phone'] ?? '');
        $total     = function_exists('money') ? money((float) ($order['total'] ?? 0)) : ('GHS ' . ($order['total'] ?? 0));
        $payment   = is_array($order['payment'] ?? null) ? $order['payment'] : [];
        $payStatus = strtolower((string) ($payment['status'] ?? ''));
        $isPaid    = (function_exists('paystack_order_is_paid') && paystack_order_is_paid($order))
            || in_array($payStatus, ['paid', 'not_required'], true);
        $payOnDelivery = function_exists('order_pay_on_delivery_fee') ? order_pay_on_delivery_fee($order) : 0.0;
        $payLabel      = function_exists('money') ? money($payOnDelivery) : ('GHS ' . $payOnDelivery);
        $isAccraOrder  = function_exists('order_delivery_is_accra') ? order_delivery_is_accra($order) : false;
        $deliveryTail  = $payOnDelivery > 0
            ? 'Your ' . $payLabel . ' delivery fee is payable to the delivery rider on arrival.'
            : ($isAccraOrder
                ? 'Your local delivery fee is included in your order total.'
                : 'The station dispatch fee only sends your parcel to the transport station; the delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.');

        $batch = [];
        if ($isPaid) {
            if (!empty($cfg['notify_customer']) && $custPhone !== '') {
                $batch[] = [
                    'recipient' => $custPhone,
                    'message'   => "Hi {$firstName}, your payment for Riah Essentials order {$ref} ({$total}) is confirmed! We're preparing it for dispatch. {$deliveryTail} Thank you!",
                    'ref'       => 'ord-' . $ref . '-c',
                ];
            }
            if (!empty($cfg['notify_admin']) && !empty($cfg['admin_phone'])) {
                $custName = trim($firstName . ' ' . ($order['customer']['last_name'] ?? ''));
                $batch[] = [
                    'recipient' => (string) $cfg['admin_phone'],
                    'message'   => "PAID ORDER {$ref}: {$custName} ({$custPhone}) - {$total}. Check Studio Admin.",
                    'ref'       => 'ord-' . $ref . '-a',
                ];
            }
        } else {
            if (!empty($cfg['notify_customer']) && $custPhone !== '') {
                $batch[] = [
                    'recipient' => $custPhone,
                    'message'   => "Hi {$firstName}, your Riah Essentials order {$ref} ({$total}) has been received! We'll confirm shortly on WhatsApp before dispatch. Thank you!",
                    'ref'       => 'ord-' . $ref . '-c',
                ];
            }
            if (!empty($cfg['notify_admin']) && !empty($cfg['admin_phone'])) {
                $custName = trim($firstName . ' ' . ($order['customer']['last_name'] ?? ''));
                $batch[] = [
                    'recipient' => (string) $cfg['admin_phone'],
                    'message'   => "NEW ORDER {$ref}: {$custName} ({$custPhone}) - {$total}. Check Studio Admin.",
                    'ref'       => 'ord-' . $ref . '-a',
                ];
            }
        }
        if (!empty($batch)) {
            sms_send($batch);
        }
    } catch (Throwable $e) {
        sms_log(['ok' => false, 'error' => 'notify_order_placed exception: ' . $e->getMessage()]);
    }
}

/**
 * Fires when admin changes an order's status.
 */
function sms_notify_order_status(array $order, string $newStatus): void
{
    try {
        $cfg = sms_config();
        if (empty($cfg['enabled']) || empty($cfg['notify_on_status'])) {
            return;
        }
        $custPhone = (string) ($order['customer']['phone'] ?? '');
        if ($custPhone === '') {
            return;
        }
        $ref       = (string) ($order['reference'] ?? '');
        $firstName = (string) ($order['customer']['first_name'] ?? 'there');
        $payOnDelivery = function_exists('order_pay_on_delivery_fee') ? order_pay_on_delivery_fee($order) : 0.0;
        $isAccraOrder  = function_exists('order_delivery_is_accra') ? order_delivery_is_accra($order) : false;
        $payLabel      = function_exists('money') ? money($payOnDelivery) : ('GHS ' . $payOnDelivery);
        $dispatchedTail = $payOnDelivery > 0
            ? 'Our delivery rider will contact you on arrival; the ' . $payLabel . ' delivery fee is payable directly to them.'
            : ($isAccraOrder
                ? 'Your local delivery is on the way, and your delivery fee is already included.'
                : "We'll send collection details. The station dispatch fee only sends your parcel to the station; the delivery fee to your location is not included and is paid separately after you agree the delivery price with the driver.");

        $texts = [
            'confirmed'  => "Hi {$firstName}, your Riah Essentials order {$ref} is confirmed! We're getting it ready for dispatch.",
            'dispatched' => "Hi {$firstName}, your Riah Essentials order {$ref} is on its way! {$dispatchedTail}",
            'delivered'  => "Hi {$firstName}, your Riah Essentials order {$ref} has been delivered. Thank you for shopping with us!",
            'cancelled'  => "Hi {$firstName}, your Riah Essentials order {$ref} has been cancelled. Reply on WhatsApp if you have any questions.",
        ];
        if (!isset($texts[$newStatus])) {
            return;
        }
        sms_send_one($custPhone, $texts[$newStatus], 'st-' . $ref . '-' . $newStatus);
    } catch (Throwable $e) {
        sms_log(['ok' => false, 'error' => 'notify_order_status exception: ' . $e->getMessage()]);
    }
}
