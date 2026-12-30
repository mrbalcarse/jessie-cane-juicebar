<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../utils/auth-helpers.php';
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
session_start();

function finishGoogleLogin(bool $success): never {
    header('Location: ' . FRONTEND_DOMAIN . '/customer_dashboard.php?auth=' . ($success ? 'success' : 'error'), true, 303);
    exit;
}

function googleRequest(string $url, array $options): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, $options + [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15]);
    $raw = curl_exec($ch);
    if (!$raw || curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) finishGoogleLogin(false);
    return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
}

$login = $_SESSION['google_login'] ?? null;
unset($_SESSION['google_login'], $_SESSION['google_result']);
if (!$login || $login['expires'] < time() || !is_string($_GET['state'] ?? null)
    || !hash_equals($login['state'], $_GET['state']) || !is_string($_GET['code'] ?? null)
    || !GOOGLE_CLIENT_SECRET || !GOOGLE_CLIENT_ID) finishGoogleLogin(false);

try {
    $tokens = googleRequest('https://oauth2.googleapis.com/token', [
        CURLOPT_POSTFIELDS => http_build_query([
            'code' => $_GET['code'], 'client_id' => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET, 'redirect_uri' => GOOGLE_REDIRECT_URI,
            'grant_type' => 'authorization_code'
        ])
    ]);
    if (empty($tokens['access_token'])) finishGoogleLogin(false);
    $info = googleRequest('https://openidconnect.googleapis.com/v1/userinfo', [
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tokens['access_token']]
    ]);
    if (empty($info['sub']) || ($info['email_verified'] ?? false) !== true
        || !validateEmail($info['email'] ?? '')) finishGoogleLogin(false);

    $db = (new Database())->getConnection();
    $find = $db->prepare('SELECT user_id, google_id, role, is_active FROM users WHERE google_id = ? OR email = ?');
    $find->execute([$info['sub'], $info['email']]);
    $matches = $find->fetchAll();
    if (count($matches) > 1) finishGoogleLogin(false);
    if ($matches) {
        $account = $matches[0];
        // Never link a password-only or staff account based on an email match.
        if (!$account['is_active'] || $account['role'] !== 'customer'
            || $account['google_id'] !== $info['sub']) finishGoogleLogin(false);
        $id = $account['user_id'];
    } else {
        $insert = $db->prepare("INSERT INTO users (firstname, lastname, username, email, google_id, role, password)
                                VALUES (?, ?, ?, ?, ?, 'customer', ?)");
        $insert->execute([mb_substr($info['given_name'] ?? 'Customer', 0, 50),
            mb_substr($info['family_name'] ?? '', 0, 50), 'google_' . bin2hex(random_bytes(8)),
            $info['email'], $info['sub'], hashPassword(bin2hex(random_bytes(32)))]);
        $id = $db->lastInsertId();
    }
    session_regenerate_id(true);
    $token = generateToken($id, 'customer');
    $profile = $db->prepare('SELECT user_id, user_id AS id, firstname, lastname, username, email, role, phone, address FROM users WHERE user_id = ?');
    $profile->execute([$id]);
    $user = $profile->fetch();
    $user['name'] = trim($user['firstname'] . ' ' . $user['lastname']);
    $_SESSION['google_result'] = ['token' => $token, 'user' => $user];
    finishGoogleLogin(true);
} catch (Throwable $e) {
    finishGoogleLogin(false);
}
