<?php

/**
 * mysqli helper for scripts under project root (e.g. track_order.php).
 */
require_once __DIR__ . DIRECTORY_SEPARATOR . 'db-credentials.php';

$__jc = jessiecane_db_config();
define('DB_HOST', $__jc['host']);
define('DB_USER', $__jc['user']);
define('DB_PASS', $__jc['password']);
define('DB_NAME', $__jc['name']);
define('DB_PORT', $__jc['port']);

/**
 * @return mysqli|false
 */
function getDbConnection()
{
    $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);

    if ($conn->connect_error) {
        return false;
    }

    $conn->set_charset('utf8mb4');
    return $conn;
}
