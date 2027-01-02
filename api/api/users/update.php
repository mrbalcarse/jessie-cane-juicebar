<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: PUT, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../utils/response.php';
require_once __DIR__ . '/../../utils/auth-helpers.php';

// Read input first before requireAuth (in case token is in body)
$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

// Ensure we have a token for authentication
// Priority: 1) Check if Authorization header exists (trim it), 2) Check body _token, 3) Set it
$token = null;

// First, try to get token from Authorization header
if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
    $token = trim($_SERVER['HTTP_AUTHORIZATION']);
} elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
    $token = trim($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
} else {
    // Try getallheaders() as fallback
    $headers = getallheaders();
    if ($headers) {
        foreach ($headers as $key => $value) {
            if (strtolower($key) === 'authorization') {
                $token = trim($value);
                break;
            }
        }
    }
}

// If no token in headers, try to get from request body
if (!$token && isset($data['_token'])) {
    $token = trim($data['_token']);
}

// Set the token in $_SERVER for requireAuth() to find it
if ($token && !empty(trim($token))) {
    // Remove "Bearer " prefix if present
    if (stripos($token, 'Bearer ') === 0) {
        $token = trim(substr($token, 7));
    }
    // Final trim
    $token = trim($token);
    if (!empty($token)) {
        $_SERVER['HTTP_AUTHORIZATION'] = $token;
    }
    // Remove _token from data so it doesn't interfere with update
    if (isset($data['_token'])) {
        unset($data['_token']);
    }
}

$user = requireAuth('customer');
$db = (new Database())->getConnection();
$id = $user['user_id'];
$lookup = $db->prepare('SELECT password, google_id FROM users WHERE user_id=?');
$lookup->execute([$id]);
$identity = $lookup->fetch();
if (!$identity) sendError('Please sign in again.', 401);

if (isset($data['password'])) {
    if ($identity['google_id']) sendError('Use Google to manage this password.');
    if (!is_string($data['current_password'] ?? null) || !verifyPassword($data['current_password'], $identity['password'])) {
        sendError('Current password is incorrect.', 403);
    }
    if (!is_string($data['password']) || strlen($data['password']) < 8 || strlen($data['password']) > 72) {
        sendError('Use 8 to 72 bytes for your new password.');
    }
    $stmt = $db->prepare('UPDATE users SET password=? WHERE user_id=? AND password=?');
    $stmt->execute([hashPassword($data['password']), $id, $identity['password']]);
    if (!$stmt->rowCount()) sendError('Please sign in again.', 409);
    sendResponse(true, 'Password changed.');
}

$fields = [];
$values = [];
foreach (['firstname'=>50, 'lastname'=>50, 'username'=>50, 'email'=>100, 'address'=>255, 'phone'=>20] as $key=>$limit) {
    if (!isset($data[$key])) continue;
    if (!is_string($data[$key])) sendError('Invalid profile field.');
    $value = trim($data[$key]);
    if (mb_strlen($value)>$limit || ($value === '' && !in_array($key, ['phone','address'],true))) {
        sendError("Check your $key field.");
    }
    if ($key === 'email' && !validateEmail($value)) sendError('Invalid email.');
    if ($key === 'email' && $identity['google_id'] && $value !== $user['email']) sendError('Keep your Google email address.');
    if ($key === 'username' && str_contains($value,'@')) sendError('Choose a username without @.');
    $fields[] = "$key = ?";
    $values[] = $value;
}
if (!$fields) sendError('No fields to update.');
$values[] = $id;
try {
    $db->prepare('UPDATE users SET '.implode(', ', $fields).' WHERE user_id=?')->execute($values);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') sendError('That email or username is taken.', 409);
    sendError('Unable to save your changes.', 500);
}
sendResponse(true, 'Profile updated.', getAuthUser());
