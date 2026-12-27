<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db.php';

/**
 * Helper function for consistent JSON responses.
 */
function jsonResponse($statusCode, $data)
{
    http_response_code($statusCode);
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(405, [
        'success' => false,
        'message' => 'Method not allowed. Use GET.'
    ]);
}

$orderId = isset($_GET['order_id']) ? trim($_GET['order_id']) : '';

if ($orderId === '' || !preg_match('/^[A-Za-z0-9_-]{1,50}$/', $orderId)) {
    jsonResponse(400, [
        'success' => false,
        'message' => 'Invalid order_id format.'
    ]);
}

$conn = getDbConnection();
if (!$conn) {
    jsonResponse(500, [
        'success' => false,
        'message' => 'Database connection failed.'
    ]);
}

// Backend protection: tracking data is only available when status is Out for Delivery.
$statusSql = "SELECT order_status FROM orders WHERE order_id = ? LIMIT 1";
$statusStmt = $conn->prepare($statusSql);
if (!$statusStmt) {
    $conn->close();
    jsonResponse(500, [
        'success' => false,
        'message' => 'Failed to prepare SQL statement.'
    ]);
}

$statusStmt->bind_param('s', $orderId);
$statusStmt->execute();
$statusResult = $statusStmt->get_result();
$statusRow = $statusResult ? $statusResult->fetch_assoc() : null;
$statusStmt->close();

$normalizedStatus = '';
if ($statusRow && isset($statusRow['order_status'])) {
    $normalizedStatus = strtolower(trim(preg_replace('/\s+/', ' ', (string) $statusRow['order_status'])));
}

if ($normalizedStatus !== 'out for delivery') {
    $conn->close();
    jsonResponse(403, [
        'success' => false,
        'message' => 'Tracking is only available when your order is out for delivery.'
    ]);
}

$sql = "SELECT order_id, latitude, longitude, location_time, updated_at
        FROM delivery_tracking
        WHERE order_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    $conn->close();
    jsonResponse(500, [
        'success' => false,
        'message' => 'Failed to prepare SQL statement.'
    ]);
}

$stmt->bind_param('s', $orderId);
$stmt->execute();
$result = $stmt->get_result();

if (!$result || $result->num_rows === 0) {
    $stmt->close();
    $conn->close();
    jsonResponse(200, [
        'success' => true,
        'found' => false,
        'message' => 'No location found for this order yet.'
    ]);
}

$row = $result->fetch_assoc();

$stmt->close();
$conn->close();

jsonResponse(200, [
    'success' => true,
    'found' => true,
    'data' => [
        'order_id' => $row['order_id'],
        'latitude' => (float) $row['latitude'],
        'longitude' => (float) $row['longitude'],
        'location_time' => $row['location_time'],
        'updated_at' => $row['updated_at']
    ]
]);
?>
