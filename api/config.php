<?php
// API Configuration
// Build BASE_URL dynamically from the current request path so OAuth works
// regardless of project folder name (e.g. /project-main, /project-mainn, etc.).
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$httpHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

$projectBasePath = '';
if ($scriptName !== '') {
    $apiPos = strpos($scriptName, '/api/');
    if ($apiPos !== false) {
        $projectBasePath = substr($scriptName, 0, $apiPos);
    }
}

// Fallback to filesystem project folder when script path cannot be resolved.
if (!isset($apiPos) || $apiPos === false) {
    $projectBasePath = '/' . basename(dirname(__DIR__));
}

$projectBasePath = rtrim($projectBasePath, '/');
if ($projectBasePath === '/' || $projectBasePath === '\\') {
    $projectBasePath = '';
}

// On shared hosting the public Vercel domain differs from the PHP origin.
function demoSetting(string $key): string {
    return trim((string) (getenv($key) ?: ($GLOBALS['jc_settings'][$key] ?? '')));
}
$origin = rtrim(demoSetting('PUBLIC_URL'), '/');
if ($origin !== '' && !preg_match('~^https://[a-zA-Z0-9.-]+$~D', $origin)) {
    throw new RuntimeException('Invalid public origin');
}
define('BASE_URL', $origin ?: $protocol . '://' . $httpHost . $projectBasePath);
define('API_BASE_URL', BASE_URL . '/api/api');

// Database Configuration (can be moved to separate file if needed)
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'jessiecane');
define('DB_USER', getenv('DB_USER') ?: 'root');  // XAMPP default
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : ''); // XAMPP default

// Xendit Configuration
define('XENDIT_API_URL', 'https://api.xendit.co/v2/invoices');
define('XENDIT_SECRET_KEY', getenv('XENDIT_SECRET_KEY') ?: '');
define('XENDIT_WEBHOOK_TOKEN', getenv('XENDIT_WEBHOOK_TOKEN') ?: '');

// PayMongo Configuration
define('PAYMONGO_SECRET_KEY', demoSetting('PAYMONGO_SECRET_KEY'));
define('PAYMONGO_PUBLIC_KEY', demoSetting('PAYMONGO_PUBLIC_KEY'));
define('PAYMONGO_API_URL', 'https://api.paymongo.com/v2');
define('PAYMONGO_WEBHOOK_SECRET', demoSetting('PAYMONGO_WEBHOOK_SECRET'));

// Google OAuth Configuration

define('GOOGLE_CLIENT_ID', demoSetting('GOOGLE_CLIENT_ID'));
define('GOOGLE_CLIENT_SECRET', demoSetting('GOOGLE_CLIENT_SECRET'));
define('GOOGLE_REDIRECT_URI', BASE_URL . '/api/api/auth/google-callback.php');
define('FRONTEND_DOMAIN', BASE_URL . '/public/customer');
