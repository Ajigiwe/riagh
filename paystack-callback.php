<?php
declare(strict_types=1);

/**
 * Paystack redirect callback.
 * Verifies the transaction server-side, marks the order paid, then hands off
 * to the normal order confirmation page.
 */

require __DIR__ . '/app/bootstrap.php';

header('Cache-Control: no-store');

$txRef = trim((string) ($_GET['reference'] ?? $_GET['trxref'] ?? ''));
if ($txRef === '') {
    flash('error', 'We could not find a payment reference to verify. Please check your bag or contact us on WhatsApp.');
    redirect(cart_items() ? 'cart.php' : 'shop.php');
}

$order = paystack_find_order_by_tx_reference($txRef);
if (!$order) {
    paystack_log(['action' => 'callback', 'ok' => false, 'ref' => $txRef, 'error' => 'Order not found for reference.']);
    http_response_code(404);
    $callbackState = 'error';
    $callbackTitle = 'We couldn’t match that payment.';
    $callbackBody  = 'If you completed a payment, please send us your payment reference on WhatsApp so we can locate your order right away.';
    $callbackTone  = 'error';
    $callbackRef   = $txRef;
    require __DIR__ . '/app/views/payment-result.php';
    exit;
}

$access = paystack_can_view_order($order);
$mode   = (string) ($order['payment']['mode'] ?? paystack_mode());

if (paystack_order_is_paid($order)) {
    if ($access) {
        $_SESSION['last_order'] = $order;
        unset($_SESSION['pending_order_ref']);
        cart_clear();
        flash('success', 'Payment received for order ' . $order['reference'] . '.');
        redirect('order-complete.php?ref=' . urlencode((string) $order['reference']));
    }
    http_response_code(200);
    $callbackState = 'success';
    $callbackTitle = 'Payment received.';
    $callbackBody  = 'Your payment has been confirmed. Sign in to your account to view the order, or message us on WhatsApp with your reference for help.';
    $callbackTone  = 'success';
    $callbackRef   = (string) $order['reference'];
    require __DIR__ . '/app/views/payment-result.php';
    exit;
}

$verify = paystack_verify_transaction($txRef, $mode);
if (!$verify['ok']) {
    paystack_log([
        'action' => 'callback',
        'ok'     => false,
        'ref'    => $txRef,
        'order'  => (string) ($order['reference'] ?? ''),
        'error'  => 'Verification request failed: ' . (string) ($verify['message'] ?? 'unknown error'),
    ]);
    http_response_code(200);
    $callbackState = 'error';
    $callbackTitle = 'We couldn’t verify that payment yet.';
    $callbackBody  = 'If money left your account, please don’t pay again. Message us on WhatsApp with your order reference and we’ll confirm it for you.';
    $callbackTone  = 'error';
    $callbackRef   = (string) $order['reference'];
    require __DIR__ . '/app/views/payment-result.php';
    exit;
}

$tx = is_array($verify['data'] ?? null) ? $verify['data'] : [];
$txStatus = strtolower(trim((string) ($tx['status'] ?? '')));

if ($txStatus === 'success') {
    $result = paystack_mark_order_paid($order, $tx, 'callback');
    if ($result['ok'] && is_array($result['order'] ?? null)) {
        $paidOrder = $result['order'];
        if ($access) {
            $_SESSION['last_order'] = $paidOrder;
            unset($_SESSION['pending_order_ref']);
            cart_clear();
            flash('success', 'Payment received for order ' . $paidOrder['reference'] . '.');
            redirect('order-complete.php?ref=' . urlencode((string) $paidOrder['reference']));
        }
        http_response_code(200);
        $callbackState = 'success';
        $callbackTitle = 'Payment received.';
        $callbackBody  = 'Your payment has been confirmed. Message us on WhatsApp with your reference if you need help with this order.';
        $callbackTone  = 'success';
        $callbackRef   = (string) $paidOrder['reference'];
        require __DIR__ . '/app/views/payment-result.php';
        exit;
    }
    http_response_code(200);
    $callbackState = 'error';
    $callbackTitle = 'We couldn’t confirm that payment.';
    $callbackBody  = 'Please contact us on WhatsApp with your order reference. If money left your account, we will sort it out with you directly.';
    $callbackTone  = 'error';
    $callbackRef   = (string) $order['reference'];
    require __DIR__ . '/app/views/payment-result.php';
    exit;
}

if (in_array($txStatus, ['failed', 'abandoned', 'declined', 'reversed'], true)) {
    paystack_mark_order_failed($order, $tx, 'callback', $txStatus);
    http_response_code(200);
    $callbackState = 'failed';
    $callbackTitle = 'Payment not completed.';
    $callbackBody  = 'No payment was taken. Your bag is still saved, so you can return and try again whenever you’re ready.';
    $callbackTone  = 'failed';
    $callbackRef   = (string) $order['reference'];
    require __DIR__ . '/app/views/payment-result.php';
    exit;
}

paystack_log([
    'action' => 'callback',
    'ok'     => false,
    'ref'    => $txRef,
    'order'  => (string) ($order['reference'] ?? ''),
    'status' => $txStatus !== '' ? $txStatus : 'unknown',
]);
http_response_code(200);
$callbackState = 'failed';
$callbackTitle = 'Your payment is still pending.';
$callbackBody  = 'We haven’t received final confirmation from Paystack yet. If you completed the payment, wait a moment and check your account or message us on WhatsApp. Your bag is still saved.';
$callbackTone  = 'failed';
$callbackRef   = (string) $order['reference'];
require __DIR__ . '/app/views/payment-result.php';
exit;
