<?php
// auth.php - Authentication API for UAT Management Portal
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$db = Database::getInstance()->getConnection();

switch ($method) {
    case 'POST':
        $action = $_GET['action'] ?? '';
        
        if ($action === 'login') {
            login();
        } elseif ($action === 'change-password') {
            changePassword();
        } elseif ($action === 'logout') {
            logout();
        } else {
            sendJsonResponse(['error' => 'Invalid action'], 400);
        }
        break;
        
    case 'GET':
        if (isset($_GET['action']) && $_GET['action'] === 'verify') {
            verifyToken();
        } else {
            sendJsonResponse(['error' => 'Invalid request'], 400);
        }
        break;
        
    default:
        sendJsonResponse(['error' => 'Method not allowed'], 405);
}

function login() {
    global $db;
    
    $input = json_decode(file_get_contents('php://input'), true);
    $username = sanitizeInput($input['username'] ?? '');
    $password = $input['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        sendJsonResponse(['error' => 'Username and password are required'], 400);
    }
    
    try {
        $stmt = $db->prepare("SELECT id, username, password, role, full_name FROM users WHERE username = ? AND is_active = 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if (!$user || !verifyPassword($password, $user['password'])) {
            sendJsonResponse(['error' => 'Invalid credentials'], 401);
        }
        
        // Generate session token
        $token = generateToken();
        $expiresAt = date('Y-m-d H:i:s', time() + SESSION_TIMEOUT);
        
        // Clean old sessions
        $stmt = $db->prepare("DELETE FROM user_sessions WHERE user_id = ? OR expires_at < NOW()");
        $stmt->execute([$user['id']]);
        
        // Create new session
        $stmt = $db->prepare("INSERT INTO user_sessions (user_id, session_token, expires_at) VALUES (?, ?, ?)");
        $stmt->execute([$user['id'], $token, $expiresAt]);
        
        sendJsonResponse([
            'success' => true,
            'token' => $token,
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'role' => $user['role'],
                'full_name' => $user['full_name']
            ],
            'expires_at' => $expiresAt
        ]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Login failed'], 500);
    }
}

function changePassword() {
    global $db;
    
    $user = requireAuth();
    $input = json_decode(file_get_contents('php://input'), true);
    
    $currentPassword = $input['current_password'] ?? '';
    $newPassword = $input['new_password'] ?? '';
    $confirmPassword = $input['confirm_password'] ?? '';
    
    if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
        sendJsonResponse(['error' => 'All password fields are required'], 400);
    }
    
    if ($newPassword !== $confirmPassword) {
        sendJsonResponse(['error' => 'New passwords do not match'], 400);
    }
    
    if (strlen($newPassword) < 6) {
        sendJsonResponse(['error' => 'New password must be at least 6 characters long'], 400);
    }
    
    try {
        // Verify current password
        $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$user['id']]);
        $currentHash = $stmt->fetchColumn();
        
        if (!verifyPassword($currentPassword, $currentHash)) {
            sendJsonResponse(['error' => 'Current password is incorrect'], 401);
        }
        
        // Update password
        $newHash = hashPassword($newPassword);
        $stmt = $db->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$newHash, $user['id']]);
        
        sendJsonResponse(['success' => true, 'message' => 'Password updated successfully']);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to update password'], 500);
    }
}

function logout() {
    $user = requireAuth();
    global $db;
    
    $headers = getallheaders();
    $token = str_replace('Bearer ', '', $headers['Authorization']);
    
    try {
        $stmt = $db->prepare("DELETE FROM user_sessions WHERE session_token = ?");
        $stmt->execute([$token]);
        
        sendJsonResponse(['success' => true, 'message' => 'Logged out successfully']);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Logout failed'], 500);
    }
}

function verifyToken() {
    $user = requireAuth();
    sendJsonResponse([
        'valid' => true,
        'user' => [
            'id' => $user['id'],
            'username' => $user['username'],
            'role' => $user['role'],
            'full_name' => $user['full_name']
        ]
    ]);
}
?><?php
// auth.php - Authentication API for UAT Management Portal
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$db = Database::getInstance()->getConnection();

switch ($method) {
    case 'POST':
        $action = $_GET['action'] ?? '';
        
        if ($action === 'login') {
            login();
        } elseif ($action === 'change-password') {
            changePassword();
        } elseif ($action === 'logout') {
            logout();
        } else {
            sendJsonResponse(['error' => 'Invalid action'], 400);
        }
        break;
        
    case 'GET':
        if (isset($_GET['action']) && $_GET['action'] === 'verify') {
            verifyToken();
        } else {
            sendJsonResponse(['error' => 'Invalid request'], 400);
        }
        break;
        
    default:
        sendJsonResponse(['error' => 'Method not allowed'], 405);
}

function login() {
    global $db;
    
    $input = json_decode(file_get_contents('php://input'), true);
    $username = sanitizeInput($input['username'] ?? '');
    $password = $input['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        sendJsonResponse(['error' => 'Username and password are required'], 400);
    }
    
    try {
        $stmt = $db->prepare("SELECT id, username, password, role, full_name FROM users WHERE username = ? AND is_active = 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if (!$user || !verifyPassword($password, $user['password'])) {
            sendJsonResponse(['error' => 'Invalid credentials'], 401);
        }
        
        // Generate session token
        $token = generateToken();
        $expiresAt = date('Y-m-d H:i:s', time() + SESSION_TIMEOUT);
        
        // Clean old sessions
        $stmt = $db->prepare("DELETE FROM user_sessions WHERE user_id = ? OR expires_at < NOW()");
        $stmt->execute([$user['id']]);
        
        // Create new session
        $stmt = $db->prepare("INSERT INTO user_sessions (user_id, session_token, expires_at) VALUES (?, ?, ?)");
        $stmt->execute([$user['id'], $token, $expiresAt]);
        
        sendJsonResponse([
            'success' => true,
            'token' => $token,
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'role' => $user['role'],
                'full_name' => $user['full_name']
            ],
            'expires_at' => $expiresAt
        ]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Login failed'], 500);
    }
}

function changePassword() {
    global $db;
    
    $user = requireAuth();
    $input = json_decode(file_get_contents('php://input'), true);
    
    $currentPassword = $input['current_password'] ?? '';
    $newPassword = $input['new_password'] ?? '';
    $confirmPassword = $input['confirm_password'] ?? '';
    
    if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
        sendJsonResponse(['error' => 'All password fields are required'], 400);
    }
    
    if ($newPassword !== $confirmPassword) {
        sendJsonResponse(['error' => 'New passwords do not match'], 400);
    }
    
    if (strlen($newPassword) < 6) {
        sendJsonResponse(['error' => 'New password must be at least 6 characters long'], 400);
    }
    
    try {
        // Verify current password
        $stmt = $db->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$user['id']]);
        $currentHash = $stmt->fetchColumn();
        
        if (!verifyPassword($currentPassword, $currentHash)) {
            sendJsonResponse(['error' => 'Current password is incorrect'], 401);
        }
        
        // Update password
        $newHash = hashPassword($newPassword);
        $stmt = $db->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$newHash, $user['id']]);
        
        sendJsonResponse(['success' => true, 'message' => 'Password updated successfully']);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to update password'], 500);
    }
}

function logout() {
    $user = requireAuth();
    global $db;
    
    $headers = getallheaders();
    $token = str_replace('Bearer ', '', $headers['Authorization']);
    
    try {
        $stmt = $db->prepare("DELETE FROM user_sessions WHERE session_token = ?");
        $stmt->execute([$token]);
        
        sendJsonResponse(['success' => true, 'message' => 'Logged out successfully']);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Logout failed'], 500);
    }
}

function verifyToken() {
    $user = requireAuth();
    sendJsonResponse([
        'valid' => true,
        'user' => [
            'id' => $user['id'],
            'username' => $user['username'],
            'role' => $user['role'],
            'full_name' => $user['full_name']
        ]
    ]);
}
?>