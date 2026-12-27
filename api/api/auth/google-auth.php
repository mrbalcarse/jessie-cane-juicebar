<?php
// Set headers first to ensure JSON response
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Suppress any output that might interfere with JSON response
ob_start();

/**
 * Build runtime base URL from the current request so OAuth keeps working
 * even if the project folder name changes.
 */
function buildRuntimeBaseUrl(): string
{
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $requestPath = str_replace('\\', '/', strtok($_SERVER['REQUEST_URI'] ?? '', '?') ?: '');

    $basePath = '';
    $authSegment = '/api/api/auth/google-auth.php';
    $segmentPos = strpos($requestPath, $authSegment);
    if ($segmentPos !== false) {
        $basePath = substr($requestPath, 0, $segmentPos);
    }

    if ($basePath === '' && defined('BASE_URL')) {
        $parsed = parse_url(BASE_URL, PHP_URL_PATH);
        $basePath = is_string($parsed) ? rtrim($parsed, '/') : '';
    }

    return $protocol . '://' . $host . $basePath;
}

try {
    require_once __DIR__ . '/../../config/database.php';
    require_once __DIR__ . '/../../utils/response.php';
    require_once __DIR__ . '/../../utils/auth-helpers.php';
    require_once __DIR__ . '/../../config.php';

    // Clear any output buffer
    ob_clean();

    // Check if Google OAuth credentials are configured
    if (empty(GOOGLE_CLIENT_ID)) {
        sendError('Google OAuth is not configured. Please set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in api/config.php', 500);
    }

    if (empty(GOOGLE_CLIENT_SECRET)) {
        sendError('Google OAuth is not configured. Please set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in api/config.php', 500);
    }

    $runtimeBaseUrl = buildRuntimeBaseUrl();
    $effectiveRedirectUri = $runtimeBaseUrl . '/api/api/auth/google-callback.php';

    // Generate Google OAuth URL
    $authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => GOOGLE_CLIENT_ID,
        'redirect_uri' => $effectiveRedirectUri,
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'access_type' => 'offline',
        'prompt' => 'consent'
    ]);

    sendResponse(true, 'Google auth URL generated', [
        'auth_url' => $authUrl,
        'redirect_uri' => $effectiveRedirectUri
    ]);

} catch (Exception $e) {
    ob_clean();
    sendError('Failed to initiate Google login: ' . $e->getMessage(), 500);
} catch (Error $e) {
    ob_clean();
    sendError('Failed to initiate Google login: ' . $e->getMessage(), 500);
}
?>
