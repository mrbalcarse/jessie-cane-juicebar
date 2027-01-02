<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../../utils/response.php';

session_start();
foreach ($_SESSION['api_tokens'] ?? [] as $token => $identity) {
    if ($identity['role'] === 'customer') unset($_SESSION['api_tokens'][$token]);
}
unset($_SESSION['user_id'], $_SESSION['username'], $_SESSION['role'], $_SESSION['google_result'], $_SESSION['google_login']);
sendResponse(true, 'Logout successful');
?>

