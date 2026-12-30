<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../utils/response.php';
header('Cache-Control: private, no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') sendError('Method not allowed', 405);
if (!GOOGLE_CLIENT_ID || !GOOGLE_CLIENT_SECRET) {
    sendError('Google sign-in is unavailable for this demo. Use email sign-in.', 503);
}
// Allow the session cookie on Google's top-level return navigation.
session_start(['cookie_samesite' => 'Lax', 'cookie_httponly' => true]);
session_regenerate_id(true);
$state = bin2hex(random_bytes(32));
$_SESSION['google_login'] = ['state' => $state, 'expires' => time() + 600];
$url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
    'client_id' => GOOGLE_CLIENT_ID,
    'redirect_uri' => GOOGLE_REDIRECT_URI,
    'response_type' => 'code',
    'scope' => 'openid email profile',
    'state' => $state,
    'prompt' => 'select_account'
]);
sendResponse(true, 'Continue with Google', ['auth_url' => $url]);
