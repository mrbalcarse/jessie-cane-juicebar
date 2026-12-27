<?php
session_start();

// Set headers to prevent any output issues
header('Content-Type: text/html; charset=UTF-8');

function buildRuntimeBaseUrl(): string
{
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $requestPath = str_replace('\\', '/', strtok($_SERVER['REQUEST_URI'] ?? '', '?') ?: '');

    $basePath = '';
    $callbackSegment = '/api/api/auth/google-callback.php';
    $segmentPos = strpos($requestPath, $callbackSegment);
    if ($segmentPos !== false) {
        $basePath = substr($requestPath, 0, $segmentPos);
    }

    if ($basePath === '' && defined('BASE_URL')) {
        $parsed = parse_url(BASE_URL, PHP_URL_PATH);
        $basePath = is_string($parsed) ? rtrim($parsed, '/') : '';
    }

    return $protocol . '://' . $host . $basePath;
}

function getFrontendDomain(string $runtimeBaseUrl): string
{
    if (defined('FRONTEND_DOMAIN') && !empty(FRONTEND_DOMAIN)) {
        return FRONTEND_DOMAIN;
    }
    return $runtimeBaseUrl . '/public/customer';
}

function redirectAuthError(string $frontendDomain, string $message): void
{
    header('Location: ' . $frontendDomain . '/customer_dashboard.php?auth=error&message=' . urlencode($message));
    exit;
}

try {
    require_once __DIR__ . '/../../config/database.php';
    require_once __DIR__ . '/../../utils/response.php';
    require_once __DIR__ . '/../../utils/auth-helpers.php';
    require_once __DIR__ . '/../../config.php';

    // Check if Google OAuth credentials are configured
    if (empty(GOOGLE_CLIENT_ID)) {
        $runtimeBaseUrl = buildRuntimeBaseUrl();
        redirectAuthError(getFrontendDomain($runtimeBaseUrl), 'Google OAuth is not configured. Please set GOOGLE_CLIENT_ID in api/config.php');
    }

    if (empty(GOOGLE_CLIENT_SECRET)) {
        $runtimeBaseUrl = buildRuntimeBaseUrl();
        redirectAuthError(getFrontendDomain($runtimeBaseUrl), 'Google OAuth is not configured. Please set GOOGLE_CLIENT_SECRET in api/config.php');
    }

    $runtimeBaseUrl = buildRuntimeBaseUrl();
    $frontendDomain = getFrontendDomain($runtimeBaseUrl);
    $effectiveRedirectUri = $runtimeBaseUrl . '/api/api/auth/google-callback.php';

    if (!isset($_GET['code'])) {
        $errorMsg = $_GET['error'] ?? 'Authorization failed';
        redirectAuthError($frontendDomain, $errorMsg);
    }

    $code = $_GET['code'];

    // Exchange code for token
    $tokenUrl = 'https://oauth2.googleapis.com/token';
    $tokenData = [
        'code' => $code,
        'client_id' => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri' => $effectiveRedirectUri,
        'grant_type' => 'authorization_code'
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $tokenUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($tokenData));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);

    $tokenResponse = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($httpCode !== 200 || !empty($curlError)) {
        $errorMsg = 'Failed to exchange authorization code for token';
        if (!empty($curlError)) {
            $errorMsg .= ': ' . $curlError;
        } else {
            $errorData = json_decode($tokenResponse, true);
            $errorMsg .= ': ' . ($errorData['error_description'] ?? $errorData['error'] ?? 'Unknown error');
        }
        redirectAuthError($frontendDomain, $errorMsg);
    }

    $tokenData = json_decode($tokenResponse, true);
    $accessToken = $tokenData['access_token'] ?? null;

    if (!$accessToken) {
        redirectAuthError($frontendDomain, 'Failed to get access token from Google');
    }

    // Get user info from Google
    $userInfoUrl = 'https://www.googleapis.com/oauth2/v2/userinfo';
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $userInfoUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $accessToken]);

    $userInfoResponse = curl_exec($ch);
    $userInfoHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $userInfoCurlError = curl_error($ch);
    curl_close($ch);

    if ($userInfoHttpCode !== 200 || !empty($userInfoCurlError)) {
        redirectAuthError($frontendDomain, 'Failed to get user information from Google');
    }

    $userInfo = json_decode($userInfoResponse, true);

    if (!$userInfo || !isset($userInfo['email'])) {
        redirectAuthError($frontendDomain, 'Failed to get email from Google account');
    }

    // Check if user exists
    $database = new Database();
    $db = $database->getConnection();

    $hasGoogleIdColumn = true;
    $user = null;

    try {
        $query = "SELECT * FROM users WHERE google_id = :google_id OR email = :email";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':google_id', $userInfo['id']);
        $stmt->bindParam(':email', $userInfo['email']);
        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $columnError) {
        if (stripos($columnError->getMessage(), "Unknown column 'google_id'") !== false) {
            $hasGoogleIdColumn = false;
            $query = "SELECT * FROM users WHERE email = :email";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':email', $userInfo['email']);
            $stmt->execute();
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            throw $columnError;
        }
    }

    if (!$user) {
        // Create new user
        $fullName = $userInfo['name'] ?? $userInfo['email'];
        $nameParts = explode(' ', $fullName, 2);
        $firstname = $nameParts[0] ?? '';
        $lastname = $nameParts[1] ?? '';

        $baseUsername = strtolower(str_replace(' ', '_', preg_replace('/[^a-zA-Z0-9\s]/', '', $fullName)));
        if ($baseUsername === '') {
            $baseUsername = 'google_user';
        }
        $baseUsername .= '_' . substr($userInfo['id'], 0, 8);

        // Ensure username is unique
        $username = $baseUsername;
        $counter = 1;
        $checkUsername = $db->prepare("SELECT user_id FROM users WHERE username = :username");
        while (true) {
            $checkUsername->execute([':username' => $username]);
            if (!$checkUsername->fetch(PDO::FETCH_ASSOC)) {
                break;
            }
            $username = $baseUsername . '_' . $counter;
            $counter++;
        }

        $password = hashPassword(uniqid('', true)); // Random password for Google users

        if ($hasGoogleIdColumn) {
            $query = "INSERT INTO users (firstname, lastname, username, email, google_id, role, password) 
                      VALUES (:firstname, :lastname, :username, :email, :google_id, 'customer', :password)";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':google_id', $userInfo['id']);
        } else {
            $query = "INSERT INTO users (firstname, lastname, username, email, role, password) 
                      VALUES (:firstname, :lastname, :username, :email, 'customer', :password)";
            $stmt = $db->prepare($query);
        }

        $stmt->bindParam(':firstname', $firstname);
        $stmt->bindParam(':lastname', $lastname);
        $stmt->bindParam(':username', $username);
        $stmt->bindParam(':email', $userInfo['email']);
        $stmt->bindParam(':password', $password);

        if (!$stmt->execute()) {
            redirectAuthError($frontendDomain, 'Failed to create user account');
        }

        $userId = $db->lastInsertId();
        $user = [
            'id' => $userId,
            'user_id' => $userId,
            'firstname' => $firstname,
            'lastname' => $lastname,
            'name' => trim($firstname . ' ' . $lastname),
            'username' => $username,
            'email' => $userInfo['email'],
            'role' => 'customer',
            'google_id' => $hasGoogleIdColumn ? $userInfo['id'] : null
        ];
    } else {
        // Ensure id field exists for compatibility
        if (!isset($user['id']) && isset($user['user_id'])) {
            $user['id'] = $user['user_id'];
        }
        // Ensure name field exists
        if (!isset($user['name'])) {
            $user['name'] = trim(($user['firstname'] ?? '') . ' ' . ($user['lastname'] ?? ''));
        }

        // Update google_id if not set and column exists
        if ($hasGoogleIdColumn && empty($user['google_id'])) {
            try {
                $updateQuery = "UPDATE users SET google_id = :google_id WHERE user_id = :user_id";
                $updateStmt = $db->prepare($updateQuery);
                $updateStmt->bindParam(':google_id', $userInfo['id']);
                $updateStmt->bindParam(':user_id', $user['user_id']);
                $updateStmt->execute();
                $user['google_id'] = $userInfo['id'];
            } catch (PDOException $updateError) {
                if (stripos($updateError->getMessage(), "Unknown column 'google_id'") === false) {
                    throw $updateError;
                }
            }
        }
    }

    // Generate token and redirect - use user_id for token generation
    $userIdForToken = $user['user_id'] ?? $user['id'] ?? null;
    if (!$userIdForToken) {
        redirectAuthError($frontendDomain, 'Failed to get user ID');
    }

    $token = generateToken($userIdForToken, $user['role'] ?? 'customer');

    header('Location: ' . $frontendDomain . '/customer_dashboard.php?auth=success&token=' . urlencode($token) . '&user=' . urlencode(json_encode($user)));
    exit;

} catch (Exception $e) {
    $runtimeBaseUrl = buildRuntimeBaseUrl();
    redirectAuthError(getFrontendDomain($runtimeBaseUrl), 'An error occurred during Google authentication: ' . $e->getMessage());
} catch (Error $e) {
    $runtimeBaseUrl = buildRuntimeBaseUrl();
    redirectAuthError(getFrontendDomain($runtimeBaseUrl), 'An error occurred during Google authentication: ' . $e->getMessage());
}
?>
