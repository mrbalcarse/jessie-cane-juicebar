<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../utils/response.php';

session_start();
header('Cache-Control: private, no-store');
if (empty($_SESSION['admin_logged_in']) || empty($_SESSION['admin_id'])) {
    sendError('Please sign in as an administrator.', 401);
}

$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'GET') {
    $data = $_GET;
} elseif ($method === 'POST' && str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $data = json_decode(file_get_contents('php://input'), true);
} else {
    sendError('Expected GET or a JSON POST.', 405);
}

$target = $data['target'] ?? '';
if ($target === 'admin') {
    $table = 'users';
    $where = "user_id = ? AND role = 'admin'";
    $id = $_SESSION['admin_id'];
} elseif (in_array($target, ['cashier_fairview', 'cashier_sjdm'], true)) {
    $table = 'cashiers';
    $where = 'branch_id = ?';
    $id = $target === 'cashier_fairview' ? 1 : 2;
} else {
    sendError('Invalid account.');
}

$db = (new Database())->getConnection();
try {
    $query = $db->prepare("SELECT email, password FROM $table WHERE $where AND is_active = 1");
    $query->execute([$id]);
    $accounts = $query->fetchAll();
    if (count($accounts) !== 1) sendError('Select a single active account.', 409);
    $account = $accounts[0];
    if ($method === 'GET') sendResponse(true, 'Account loaded.', ['email' => $account['email']]);

    if (isset($data['password'])) {
        $current = $data['currentPassword'] ?? '';
        if (!is_string($current) || !password_verify($current, $account['password'])) {
            sendError('Current password is incorrect.', 403);
        }
        if (!is_string($data['password']) || strlen($data['password']) < 12 || strlen($data['password']) > 72) {
            sendError('Use a password of 12 to 72 bytes.');
        }
        $field = 'password';
        $value = password_hash($data['password'], PASSWORD_DEFAULT);
    } else {
        $field = 'email';
        $value = filter_var($data['email'] ?? '', FILTER_VALIDATE_EMAIL);
        if (!$value) sendError('Enter a valid email.');
    }
    $update = $db->prepare("UPDATE $table SET $field = ? WHERE $where AND email = ? AND is_active = 1");
    $update->execute([$value, $id, $account['email']]);
    if ($field === 'email' && $target === 'admin') $_SESSION['admin_email'] = $value;
    sendResponse(true, 'Account updated.');
} catch (PDOException $e) {
    sendError('Could not save the account. Check for duplicate email addresses.', 409);
}
