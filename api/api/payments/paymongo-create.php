<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../utils/response.php';
require_once __DIR__ . '/../../config.php';
header('Cache-Control: private, no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed', 405);

session_start();
$data = json_decode(file_get_contents('php://input'), true);
$id = (int) ($data['order_id'] ?? 0);
if (empty($_SESSION['checkout_orders'][$id])) sendError('Order not available in this session.', 403);
$db = (new Database())->getConnection();
$query = $db->prepare("SELECT order_id, total FROM orders WHERE id = ? AND payment_method = 'paymongo'
    AND payment_status = 'Pending' AND order_status = 'Pending'");
$query->execute([$id]);
$order = $query->fetch();
if (!$order) sendError('This order is no longer awaiting checkout.', 409);
$ref = $order['order_id'];
$amount = (int) round($order['total'] * 100);
$mode = demoSetting('PAYMENT_MODE') ?: 'auto';
if (!in_array($mode, ['auto','simulator','paymongo'], true)) sendError('Invalid checkout configuration.', 503);
$configured = str_starts_with(PAYMONGO_SECRET_KEY, 'sk_test_') && PAYMONGO_WEBHOOK_SECRET;

function startSimulation(PDO $db, int $id, array $order): never {
    $token = bin2hex(random_bytes(24));
    try {
        $db->beginTransaction();
        // Only convert an unissued checkout. The unique payments.order_id also prevents races.
        $change = $db->prepare("UPDATE orders SET payment_method='simulator' WHERE id=?
            AND payment_method='paymongo' AND order_status='Pending' AND payment_status='Pending'
            AND NOT EXISTS (SELECT 1 FROM payments WHERE order_id=?)");
        $change->execute([$id,$id]);
        if (!$change->rowCount()) throw new RuntimeException();
        $db->prepare("INSERT INTO payments (order_id,amount,status,metadata) VALUES (?,?,'Pending',?)")
            ->execute([$id,$order['total'],json_encode(['mode'=>'simulator'])]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        sendError('Checkout already started or unavailable.',409);
    }
    unset($_SESSION['checkout_orders'][$id]);
    $_SESSION['simulation'][$id] = [$token,time()+900];
    sendResponse(true,'Demo checkout', ['mode'=>'simulator','token'=>$token,'id'=>$id,
        'order_id'=>$order['order_id'],'amount'=>$order['total']]);
}
if ($mode === 'simulator' || ($mode === 'auto' && (!$configured || ($data['simulate'] ?? false) === true))) {
    startSimulation($db,$id,$order);
}
if (!$configured) sendError('Test checkout is not configured.',503);
$methods = array_values(array_intersect(explode(',', demoSetting('PAYMONGO_METHODS') ?: 'card,gcash'),
    ['card', 'gcash', 'paymaya', 'grab_pay', 'qrph']));
if (!$methods || $amount <= 0) sendError('Check test payment settings.', 503);

$attributes = [
    'line_items' => [[
        'name' => 'Jessie Cane school demo ' . $ref,
        'amount' => $amount, 'currency' => 'PHP', 'quantity' => 1
    ]],
    'reference_number' => $ref,
    'payment_method_types' => $methods,
    'success_url' => FRONTEND_DOMAIN . '/thank-you.php?order=' . rawurlencode($ref),
    'cancel_url' => FRONTEND_DOMAIN . '/drinks.php?checkout=cancelled'
];
try {
    $curl = curl_init(PAYMONGO_API_URL . '/checkout_sessions');
    curl_setopt_array($curl, [
        CURLOPT_POSTFIELDS => json_encode(['data' => ['attributes' => $attributes]]),
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 18,
        CURLOPT_USERPWD => PAYMONGO_SECRET_KEY . ':',
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json',
            'Idempotency-Key: ' . hash('sha256', BASE_URL . '/' . $ref . '/' . $id)]
    ]);
    $response = curl_exec($curl);
    $session = json_decode($response ?: '', true)['data'] ?? [];
    $link = $session['attributes']['checkout_url'] ?? '';
    if ($mode === 'auto' && !$session && in_array(curl_getinfo($curl,CURLINFO_HTTP_CODE), [401,403], true)) {
        startSimulation($db,$id,$order);
    }
    if (!in_array(curl_getinfo($curl, CURLINFO_HTTP_CODE), [200,201], true)
        || ($session['attributes']['livemode'] ?? null) !== false || empty($session['id'])
        || parse_url($link, PHP_URL_SCHEME) !== 'https' || parse_url($link, PHP_URL_HOST) !== 'checkout.paymongo.com') {
        sendError('PayMongo test checkout is unavailable.', 502);
    }
    // Reuse the existing hosted-link column for the checkout session ID.
    $save = $db->prepare("INSERT INTO payments (order_id,paymongo_link_id,amount,status) VALUES (?,?,?,'Pending')");
    $save->execute([$id, $session['id'], $order['total']]);
    unset($_SESSION['checkout_orders'][$id]);
    sendResponse(true, 'Test checkout ready', ['checkout_url' => $link, 'order_id' => $ref, 'amount' => $order['total']]);
} catch (Throwable $e) {
    sendError('Unable to start test checkout.', 502);
}
