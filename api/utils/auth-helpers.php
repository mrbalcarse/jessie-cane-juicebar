<?php
require_once __DIR__ . '/../config/database.php';

function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

function generateOrderId() {
    return 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function startApiSession(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
}

function getAuthUser() {
    startApiSession();
    $token = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    $token = preg_replace('/^Bearer +/i', '', trim($token));
    $decoded = $_SESSION['api_tokens'][$token] ?? null;
    if (!$decoded && !empty($_SESSION['admin_logged_in']) && !$token) {
        $decoded = ['role' => 'admin', 'user_id' => $_SESSION['admin_id']];
    }
    if (!$decoded && !empty($_SESSION['cashier_logged_in']) && !$token) {
        $decoded = ['role' => 'cashier', 'user_id' => $_SESSION['cashier_id']];
    }
    if (!$decoded) return null;
    try {
        if (isset($decoded['user_id']) && isset($decoded['role'])) {
            $database = new Database();
            $db = $database->getConnection();
            
            $user = null;
            
            // Check cashiers table if role is 'cashier'
            if ($decoded['role'] === 'cashier') {
                $query = "SELECT cashier_id, email, firstname, lastname, branch_id, is_active FROM cashiers WHERE is_active = 1 AND cashier_id = :cashier_id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':cashier_id', $decoded['user_id']);
                $stmt->execute();
                $cashier = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($cashier) {
                    // Convert cashier to user format for compatibility
                    $user = [
                        'user_id' => $cashier['cashier_id'],
                        'id' => $cashier['cashier_id'],
                        'email' => $cashier['email'],
                        'firstname' => $cashier['firstname'] ?? '',
                        'lastname' => $cashier['lastname'] ?? '',
                        'username' => $cashier['email'],
                        'role' => 'cashier',
                        'name' => trim(($cashier['firstname'] ?? '') . ' ' . ($cashier['lastname'] ?? ''))
                    ];
                }
            } else {
                // Check users table for other roles
                $query = "SELECT user_id, firstname, lastname, username, email, role, phone, address, (google_id IS NOT NULL) AS google_account FROM users WHERE is_active = 1 AND user_id = :user_id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':user_id', $decoded['user_id']);
                $stmt->execute();
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // Ensure id field exists (use user_id if id doesn't exist)
                if ($user && !isset($user['id']) && isset($user['user_id'])) {
                    $user['id'] = $user['user_id'];
                }
                // Create name field from firstname and lastname
                if ($user && !isset($user['name'])) {
                    $user['name'] = trim(($user['firstname'] ?? '') . ' ' . ($user['lastname'] ?? ''));
                }
            }
            
            return $user && $user['role'] === $decoded['role'] ? $user : null;
        }
    } catch (Exception $e) {
        error_log('Error in getAuthUser: ' . $e->getMessage());
        return null;
    }
    
    return null;
}

function cashierBranchName(): string {
    return match ($_SESSION['cashier_branch'] ?? '') {
        'fairview' => 'SM Fairview',
        'sjdm' => 'SM San Jose del Monte',
        default => ''
    };
}

function requireAuth($requiredRole = null) {
    $user = getAuthUser();
    
    if (!$user) {
        sendError('Authentication required', 401);
    }
    
    if ($requiredRole && $user['role'] !== $requiredRole) {
        sendError('Insufficient permissions', 403);
    }
    
    return $user;
}

function generateToken($userId, $role) {
    startApiSession();
    $token = bin2hex(random_bytes(32));
    foreach ($_SESSION['api_tokens'] ?? [] as $old => $identity) {
        if ($identity['role'] === $role) unset($_SESSION['api_tokens'][$old]);
    }
    $_SESSION['api_tokens'][$token] = ['user_id' => (int)$userId, 'role' => $role];
    return $token;
}
