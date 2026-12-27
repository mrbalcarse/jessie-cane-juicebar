<?php

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'db-credentials.php';

$cfg = jessiecane_db_config();
$servername = $cfg['host'];
$port = (int) $cfg['port'];
$username = $cfg['user'];
$password = $cfg['password'];
$dbname = $cfg['name'];

$conn = null;
try {
    $conn = new mysqli($servername, $username, $password, $dbname, $port);

    if ($conn->connect_error) {
        $conn = null;
    } else {
        $conn->set_charset('utf8mb4');
    }
} catch (Exception $e) {
    $conn = null;
}
