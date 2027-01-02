<?php
// Existing cart and receipt clients poll this URL. Only a verified webhook settles checkout.
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../utils/response.php';
header('Cache-Control: private, no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') sendError('Method not allowed', 405);
$ref = $_GET['order_id'] ?? '';
if (!is_string($ref) || !$ref) sendError('Order ID required.');
$db = (new Database())->getConnection();
$stmt = $db->prepare("SELECT o.order_id, o.payment_method, o.payment_status, p.status, p.amount FROM payments p
    JOIN orders o ON o.id=p.order_id WHERE o.order_id=? AND o.payment_method IN ('paymongo','simulator')");
$stmt->execute([$ref]);
$result = $stmt->fetch();
if (!$result) sendError('Payment not found.', 404);
if ($result['payment_status'] !== 'Paid') $result['status'] = 'Pending';
sendResponse(true, 'Test payment status', $result);
