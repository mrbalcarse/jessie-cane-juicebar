<?php
// Suppress any output that might interfere with JSON response
ob_start();

// Set headers first to ensure JSON response
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    ob_clean();
    http_response_code(200);
    exit;
}

try {
    require_once __DIR__ . '/../../config/database.php';
    require_once __DIR__ . '/../../utils/response.php';
    require_once __DIR__ . '/../../utils/auth-helpers.php';
    
    // Clear any output buffer
    ob_clean();
    
    $user = requireAuth();
    sendResponse(true, 'Profile retrieved successfully', $user);
} catch (Throwable $e) {
    sendError('Unable to load profile.', 500);
}
