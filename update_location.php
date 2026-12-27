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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(405, [
        'success' => false,
        'message' => 'Method not allowed. Use POST.'
    ]);
}

// Basic sanitization of incoming values.
$orderIdRaw = isset($_POST['order_id']) ? trim($_POST['order_id']) : '';
$latitudeRaw = isset($_POST['latitude']) ? trim($_POST['latitude']) : '';
$longitudeRaw = isset($_POST['longitude']) ? trim($_POST['longitude']) : '';
$timestampRaw = isset($_POST['timestamp']) ? trim($_POST['timestamp']) : '';

// Validate order_id: alphanumeric, underscore, dash (1-50 chars).
if ($orderIdRaw === '' || !preg_match('/^[A-Za-z0-9_-]{1,50}$/', $orderIdRaw)) {
    jsonResponse(400, [
        'success' => false,
        'message' => 'Invalid order_id format.'
    ]);
}

// Validate numeric latitude/longitude.
if (!is_numeric($latitudeRaw) || !is_numeric($longitudeRaw)) {
    jsonResponse(400, [
        'success' => false,
        'message' => 'Latitude and longitude must be numeric.'
    ]);
}

$latitude = (float) $latitudeRaw;
$longitude = (float) $longitudeRaw;

if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
    jsonResponse(400, [
        'success' => false,
        'message' => 'Latitude/longitude values are out of range.'
    ]);
}

// Use rider timestamp if valid, otherwise use server time.
$locationTime = date('Y-m-d H:i:s');
if ($timestampRaw !== '') {
    $parsedTime = strtotime($timestampRaw);
    if ($parsedTime !== false) {
        $locationTime = date('Y-m-d H:i:s', $parsedTime);
    }
}

$conn = getDbConnection();
if (!$conn) {
    jsonResponse(500, [
        'success' => false,
        'message' => 'Database connection failed.'
    ]);
}

$sql = "INSERT INTO delivery_tracking (order_id, latitude, longitude, location_time)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            latitude = VALUES(latitude),
            longitude = VALUES(longitude),
            location_time = VALUES(location_time),
            updated_at = CURRENT_TIMESTAMP";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    $conn->close();
    jsonResponse(500, [
        'success' => false,
        'message' => 'Failed to prepare SQL statement.'
    ]);
}

$stmt->bind_param('sdds', $orderIdRaw, $latitude, $longitude, $locationTime);
$ok = $stmt->execute();

if (!$ok) {
    $stmt->close();
    $conn->close();
    jsonResponse(500, [
        'success' => false,
        'message' => 'Failed to save location data.'
    ]);
}

$stmt->close();
$conn->close();

jsonResponse(200, [
    'success' => true,
    'message' => 'Location updated successfully.',
    'data' => [
        'order_id' => $orderIdRaw,
        'latitude' => $latitude,
        'longitude' => $longitude,
        'location_time' => $locationTime
    ]
]);
?>
