<?php
// Run from a terminal only. No passwords are passed as command-line arguments.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../api/config/database.php';
$role = $argv[1] ?? '';
$email = filter_var($argv[2] ?? '', FILTER_VALIDATE_EMAIL);
if (!$email || !in_array($role, ['admin','fairview','sjdm'], true)) {
    exit("Usage: php tools/create-staff.php admin|fairview|sjdm email\n");
}
$db = (new Database())->getConnection();
$password = bin2hex(random_bytes(16));
$hash = password_hash($password, PASSWORD_DEFAULT);
if ($role === 'admin') {
    $stmt = $db->prepare("INSERT INTO users (firstname, lastname, username, email, password, role, is_active) VALUES ('Admin','User','admin',?,?,'admin',1)");
    $stmt->execute([$email, $hash]);
} else {
    $branch = $role === 'fairview' ? 1 : 2;
    $check = $db->prepare('SELECT cashier_id FROM cashiers WHERE branch_id = ?');
    $check->execute([$branch]);
    if ($check->fetch()) exit("Branch already has an account.\n");
    $stmt = $db->prepare("INSERT INTO cashiers (email,password,firstname,lastname,branch_id) VALUES (?,?,'Cashier',?,?)");
    $stmt->execute([$email, $hash, strtoupper($role), $branch]);
}
echo "$role $email $password\n";
