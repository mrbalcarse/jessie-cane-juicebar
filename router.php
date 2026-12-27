<?php
$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'], 2)[0]);
if ($path === '/') {
    header('Location: /public/index.php');
    exit;
}
if (!str_contains($path, '..') && !str_contains($path, chr(92)) &&
    preg_match('~^/(?:public/|assets/|api/api/|api-config\.js$|(?:get_location|update_location|track_order|rider_delivery)\.php$)~', $path)
    && is_file(__DIR__ . $path)) {
    return false;
}
http_response_code(404);
