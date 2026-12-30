<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../utils/response.php';
require_once __DIR__ . '/../../config.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed', 405);
if (!str_starts_with(PAYMONGO_SECRET_KEY, 'sk_test_') || !PAYMONGO_WEBHOOK_SECRET) {
    sendError('Test payments unavailable.', 503);
}
$raw = file_get_contents('php://input');
$parts = [];
foreach (explode(',', $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '') as $part) {
    [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
    $parts[$key] = $value;
}
$t = $parts['t'] ?? '';
if (!ctype_digit($t) || abs(time() - (int)$t) > 300 ||
    !hash_equals(hash_hmac('sha256', $t . '.' . $raw, PAYMONGO_WEBHOOK_SECRET), $parts['te'] ?? '')) {
    sendError('Unverified notification.', 401);
}
$payload = json_decode($raw, true);
$event = $payload['data']['attributes'] ?? $payload['data'] ?? [];
if (($event['livemode'] ?? null) !== false) sendError('Test events only.', 400);
if (($event['type'] ?? '') !== 'checkout_session.payment.paid') sendResponse(true, 'Ignored');
$session = $event['data'] ?? [];
$details = $session['attributes'] ?? [];
if (empty($session['id']) || empty($details['reference_number']) || ($details['livemode'] ?? false) !== false) {
    sendError('Invalid checkout session.', 400);
}
$db = (new Database())->getConnection();
try {
    $db->beginTransaction();
    $lookup = $db->prepare("SELECT o.id, o.total, o.order_status, p.amount, p.status FROM orders o
        JOIN payments p ON p.order_id=o.id WHERE o.order_id=? AND p.paymongo_link_id=?
        AND o.payment_method='paymongo' FOR UPDATE");
    $lookup->execute([$details['reference_number'], $session['id']]);
    $order = $lookup->fetch();
    if (!$order || $order['status'] === 'Paid' || $order['order_status'] !== 'Pending') {
        $db->rollBack();
        sendResponse(true, 'No pending match');
    }
    $expected = (int)round($order['total'] * 100);
    $matched = false;
    foreach ($details['payments'] ?? [] as $payment) {
        $paid = $payment['attributes'] ?? [];
        if (($paid['currency'] ?? '') === 'PHP' && ($paid['status'] ?? '') === 'paid'
            && ($paid['livemode'] ?? false) === false && ($paid['amount'] ?? null) === $expected
            && $expected === (int)round($order['amount'] * 100)) $matched = true;
    }
    if (!$matched) {
        $db->rollBack();
        sendError('Payment mismatch.', 400);
    }
    $db->prepare("UPDATE payments SET status='Paid', paymongo_intent_id=? WHERE order_id=?")
        ->execute([$details['payment_intent']['id'] ?? null, $order['id']]);
    $db->prepare("UPDATE orders SET payment_status='Paid', order_status='Approved' WHERE id=?")
        ->execute([$order['id']]);
    $db->commit();
    sendResponse(true, 'Test payment recorded');
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    sendError('Unable to record test payment.', 500);
}
