<?php
/**
 * Update order status using admin PHP session (for consolidated cashier iframe).
 * Same-origin POST with credentials; no JWT required.
 */
header('Content-Type: application/json; charset=utf-8');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Admin authentication required']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'db-credentials.php';

$raw = file_get_contents('php://input');
$data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON body']);
    exit;
}

$id = $data['id'] ?? null;
$order_id = $data['order_id'] ?? null;
$order_status = $data['order_status'] ?? null;
$payment_status = $data['payment_status'] ?? null;

if (!$id && !$order_id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Order ID is required']);
    exit;
}

$jc = jessiecane_db_config();
$port = (int) $jc['port'];

try {
    $db = new PDO(
        'mysql:host=' . $jc['host'] . ';port=' . $port . ';dbname=' . $jc['name'] . ';charset=utf8mb4',
        $jc['user'],
        $jc['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ] + jcPdoOptions()
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

if ($id) {
    $stmt = $db->prepare('SELECT * FROM orders WHERE id = :id');
    $stmt->execute([':id' => $id]);
} else {
    $stmt = $db->prepare('SELECT * FROM orders WHERE order_id = :order_id');
    $stmt->execute([':order_id' => $order_id]);
}
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Order not found']);
    exit;
}

if (in_array($order['payment_method'], ['paymongo','simulator'], true) && $payment_status && $payment_status !== $order['payment_status']) {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'Use the checkout to confirm this demo payment.']);
    exit;
}
$updateFields = [];
$dbId = (int) $order['id'];
$params = [':id' => $dbId];

if ($order_status) {
    $statusKey = strtolower(trim((string) $order_status));
    $statusMap = [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'processing' => 'Processing',
        'ready' => 'Ready',
        'out for delivery' => 'Out for Delivery',
        'out of delivery' => 'Out for Delivery',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'canceled' => 'Cancelled',
    ];
    if (isset($statusMap[$statusKey])) {
        $updateFields[] = 'order_status = :order_status';
        $params[':order_status'] = $statusMap[$statusKey];
    }
}

if ($payment_status) {
    $validPaymentStatuses = ['Pending', 'Paid', 'Failed', 'Refunded'];
    if (in_array($payment_status, $validPaymentStatuses, true)) {
        $updateFields[] = 'payment_status = :payment_status';
        $params[':payment_status'] = $payment_status;
    }
}

if ($updateFields === []) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No valid status provided']);
    exit;
}

$sql = 'UPDATE orders SET ' . implode(', ', $updateFields) . ' WHERE id = :id';
$stmt = $db->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to update order status']);
    exit;
}

$stmt = $db->prepare('SELECT * FROM orders WHERE id = :id');
$stmt->execute([':id' => $dbId]);
$updated = $stmt->fetch();

echo json_encode([
    'success' => true,
    'message' => 'Order status updated successfully',
    'data' => $updated,
]);
