<?php
// Private school demo. Only the published menu is available before sign-in.
if (PHP_SAPI === 'cli') return;
$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = getenv('PUBLIC_HOST');
header('Cache-Control: private, no-store');
ini_set('session.cookie_secure', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.use_strict_mode', '1');
if ($_SERVER['SCRIPT_NAME'] === '/api/api/products/get-all.php') return;
// PayMongo has no browser cookie. The endpoint authenticates signed test events.
if ($_SERVER['SCRIPT_NAME'] === '/api/api/payments/paymongo-webhook.php') return;
$code = getenv('DEMO_CODE');
if (!$code) { http_response_code(503); exit; }
$pass = hash_hmac('sha256', 'school-demo', $code);
if (hash_equals($pass, $_COOKIE['jc_demo'] ?? '')) return;
if ($_SERVER['SCRIPT_NAME'] === '/public/index.php') {
    if (is_string($_POST['demo_code'] ?? null) && hash_equals($code, $_POST['demo_code'])) {
        setcookie('jc_demo', $pass, ['path'=>'/', 'secure'=>true, 'httponly'=>true, 'samesite'=>'Lax']);
        header('Location: /public/index.php', true, 303);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo '<meta name="viewport" content="width=device-width,initial-scale=1"><title>Jessie Cane demo</title>
    <body style="background:#eff6da;color:#134c36;font:18px system-ui;text-align:center;padding:12vh 5%">
    <img width="140" src="/assets/images/logo_green.png" alt="Jessie Cane">
    <h1>Jessie Cane school demo</h1>
    <p style="max-width:520px;margin:auto auto 24px">Explore customer ordering, Google sign-in, simulated checkout or PayMongo test mode when enabled, and the cashier and admin dashboards. Use fictional order details. No real payments, deliveries or pickups.</p><form method="post"><label>Demo code<br><input style="font:inherit;padding:10px;margin:16px;width:min(80%,320px)" type="password" name="demo_code" required></label>
    <br><button style="background:#134c36;color:white;padding:14px 32px;border:0;border-radius:30px;font:inherit">Enter</button></form>';
    exit;
}
http_response_code(403);
exit;
