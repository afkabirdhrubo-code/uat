<?php
// users.php - User Management API for UAT Management Portal
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$db = Database::getInstance()->getConnection();

switch ($method) {
    case 'GET':
        if (isset($_GET['id'])) {
            getUser($_GET['id']);
        } else {
            getAllUsers();
        }
        break;
        
    case 'POST':
        createUser();
        break;
        
    case 'PUT':
        if (isset($_GET['id'])) {
            if (isset($_GET['action']) && $_GET['action'] === 'toggle') {
                toggleUserStatus($_GET['id']);
            } else {
                updateUser($_GET['id']);
            }
        } else {
            sendJsonResponse(['error' => 'User ID required'], 400);
        }
        break;
        
    case 'DELETE':
        if (isset($_GET['id'])) {
            deleteUser($_GET['id']);
        } else {
            sendJsonResponse(['error' => 'User ID required'], 400);
        }
        break;
        
    default:
        sendJsonResponse(['error' => 'Method not allowed'], 405);
}

function getAllUsers() {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Admin access required'], 403);
    }
    
    try {
        $sql = "
            SELECT 
                id,
                username,
                email,
                role,
                full_name,
                is_active,
                created_at,
                updated_at
            FROM users 
            ORDER BY created_at DESC
        ";
        
        $stmt = $db->prepare($sql);
        $stmt->execute();
        $users = $stmt->fetchAll();
        
        sendJsonResponse(['success' => true, 'data' => $users]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to fetch users'], 500);
    }
}

function getUser($id) {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Admin access required'], 403);
    }
    
    try {
        $sql = "
            SELECT 
                id,
                username,
                email,
                role,
                full_name,
                is_active,
                created_at,
                updated_at
            FROM users 
            WHERE id = ?
        ";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([$id]);
        $userData = $stmt->fetch();
        
        if (!$userData) {
            sendJsonResponse(['error' => 'User not found'], 404);
        }
        
        sendJsonResponse(['success' => true, 'data' => $userData]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to fetch user'], 500);
    }
}

function createUser() {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Admin access required'], 403);
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    $username = sanitizeInput($input['username'] ?? '');
    $email = sanitizeInput($input['email'] ?? '');
    $password = $input['password'] ?? '';
    $role = sanitizeInput($input['role'] ?? 'executor');
    $fullName = sanitizeInput($input['full_name'] ?? '');
    
    if (empty($username) || empty($email) || empty($password) || empty($fullName)) {
        sendJsonResponse(['error' => 'All fields are required'], 400);
    }
    
    if (strlen($password) < 6) {
        sendJsonResponse(['error' => 'Password must be at least 6 characters long'], 400);
    }
    
    if (!in_array($role, ['executor', 'developer', 'admin'])) {
        sendJsonResponse(['error' => 'Invalid role'], 400);
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendJsonResponse(['error' => 'Invalid email format'], 400);
    }
    
    try {
        // Check if username already exists
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            sendJsonResponse(['error' => 'Username already exists'], 400);
        }
        
        // Check if email already exists
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            sendJsonResponse(['error' => 'Email already exists'], 400);
        }
        
        $hashedPassword = hashPassword($password);
        
        $stmt = $db->prepare("
            INSERT INTO users (username, email, password, role, full_name) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$username, $email, $hashedPassword, $role, $fullName]);
        
        $userId = $db->lastInsertId();
        
        sendJsonResponse([
            'success' => true, 
            'message' => 'User created successfully',
            'user_id' => $userId
        ]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to create user'], 500);
    }
}

function updateUser($id) {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Admin access required'], 403);
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    $username = sanitizeInput($input['username'] ?? '');
    $email = sanitizeInput($input['email'] ?? '');
    $role = sanitizeInput($input['role'] ?? 'executor');
    $fullName = sanitizeInput($input['full_name'] ?? '');
    
    if (empty($username) || empty($email) || empty($fullName)) {
        sendJsonResponse(['error' => 'Username, email, and full name are required'], 400);
    }
    
    if (!in_array($role, ['executor', 'developer', 'admin'])) {
        sendJsonResponse(['error' => 'Invalid role'], 400);
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendJsonResponse(['error' => 'Invalid email format'], 400);
    }
    
    try {
        // Check if user exists
        $stmt = $db->prepare("SELECT id FROM users WHERE id = ?");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            sendJsonResponse(['error' => 'User not found'], 404);
        }
        
        // Check if username already exists (excluding current user)
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $stmt->execute([$username, $id]);
        if ($stmt->fetch()) {
            sendJsonResponse(['error' => 'Username already exists'], 400);
        }
        
        // Check if email already exists (excluding current user)
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt->execute([$email, $id]);
        if ($stmt->fetch()) {
            sendJsonResponse(['error' => 'Email already exists'], 400);
        }
        
        $stmt = $db->prepare("
            UPDATE users 
            SET username = ?, email = ?, role = ?, full_name = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$username, $email, $role, $fullName, $id]);
        
        sendJsonResponse(['success' => true, 'message' => 'User updated successfully']);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to update user'], 500);
    }
}

function toggleUserStatus($id) {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Admin access required'], 403);
    }
    
    // Prevent admin from deactivating themselves
    if ($id == $user['id']) {
        sendJsonResponse(['error' => 'Cannot change your own status'], 400);
    }
    
    try {
        // Get current status
        $stmt = $db->prepare("SELECT is_active FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $userData = $stmt->fetch();
        
        if (!$userData) {
            sendJsonResponse(['error' => 'User not found'], 404);
        }
        
        $newStatus = !$userData['is_active'];
        
        $stmt = $db->prepare("UPDATE users SET is_active = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$newStatus, $id]);
        
        // If deactivating user, remove their sessions
        if (!$newStatus) {
            $stmt = $db->prepare("DELETE FROM user_sessions WHERE user_id = ?");
            $stmt->execute([$id]);
        }
        
        sendJsonResponse([
            'success' => true, 
            'message' => 'User status updated successfully',
            'new_status' => $newStatus
        ]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to update user status'], 500);
    }
}

function deleteUser($id) {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Admin access required'], 403);
    }
    
    // Prevent admin from deleting themselves
    if ($id == $user['id']) {
        sendJsonResponse(['error' => 'Cannot delete your own account'], 400);
    }
    
    try {
        // Check if user exists
        $stmt = $db->prepare("SELECT id FROM users WHERE id = ?");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            sendJsonResponse(['error' => 'User not found'], 404);
        }
        
        // Check if user has submitted feedback
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM feedback WHERE submitted_by = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        
        if ($result['count'] > 0) {
            sendJsonResponse(['error' => 'Cannot delete user with existing feedback. Deactivate instead.'], 400);
        }
        
        $db->beginTransaction();
        
        // Delete user sessions first
        $stmt = $db->prepare("DELETE FROM user_sessions WHERE user_id = ?");
        $stmt->execute([$id]);
        
        // Delete user
        $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$id]);
        
        $db->commit();
        
        sendJsonResponse(['success' => true, 'message' => 'User deleted successfully']);
        
    } catch (Exception $e) {
        $db->rollBack();
        sendJsonResponse(['error' => 'Failed to delete user'], 500);
    }
}
?><?php
// users.php - User Management API for UAT Management Portal
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$db = Database::getInstance()->getConnection();

switch ($method) {
    case 'GET':
        if (isset($_GET['id'])) {
            getUser($_GET['id']);
        } else {
            getAllUsers();
        }
        break;
        
    case 'POST':
        createUser();
        break;
        
    case 'PUT':
        if (isset($_GET['id'])) {
            if (isset($_GET['action']) && $_GET['action'] === 'toggle') {
                toggleUserStatus($_GET['id']);
            } else {
                updateUser($_GET['id']);
            }
        } else {
            sendJsonResponse(['error' => 'User ID required'], 400);
        }
        break;
        
    case 'DELETE':
        if (isset($_GET['id'])) {
            deleteUser($_GET['id']);
        } else {
            sendJsonResponse(['error' => 'User ID required'], 400);
        }
        break;
        
    default:
        sendJsonResponse(['error' => 'Method not allowed'], 405);
}

function getAllUsers() {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Admin access required'], 403);
    }
    
    try {
        $sql = "
            SELECT 
                id,
                username,
                email,
                role,
                full_name,
                is_active,
                created_at,
                updated_at
            FROM users 
            ORDER BY created_at DESC
        ";
        
        $stmt = $db->prepare($sql);
        $stmt->execute();
        $users = $stmt->fetchAll();
        
        sendJsonResponse(['success' => true, 'data' => $users]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to fetch users'], 500);
    }
}

function getUser($id) {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Admin access required'], 403);
    }
    
    try {
        $sql = "
            SELECT 
                id,
                username,
                email,
                role,
                full_name,
                is_active,
                created_at,
                updated_at
            FROM users 
            WHERE id = ?
        ";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([$id]);
        $userData = $stmt->fetch();
        
        if (!$userData) {
            sendJsonResponse(['error' => 'User not found'], 404);
        }
        
        sendJsonResponse(['success' => true, 'data' => $userData]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to fetch user'], 500);
    }
}

function createUser() {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Admin access required'], 403);
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    $username = sanitizeInput($input['username'] ?? '');
    $email = sanitizeInput($input['email'] ?? '');
    $password = $input['password'] ?? '';
    $role = sanitizeInput($input['role'] ?? 'executor');
    $fullName = sanitizeInput($input['full_name'] ?? '');
    
    if (empty($username) || empty($email) || empty($password) || empty($fullName)) {
        sendJsonResponse(['error' => 'All fields are required'], 400);
    }
    
    if (strlen($password) < 6) {
        sendJsonResponse(['error' => 'Password must be at least 6 characters long'], 400);
    }
    
    if (!in_array($role, ['executor', 'developer', 'admin'])) {
        sendJsonResponse(['error' => 'Invalid role'], 400);
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendJsonResponse(['error' => 'Invalid email format'], 400);
    }
    
    try {
        // Check if username already exists
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            sendJsonResponse(['error' => 'Username already exists'], 400);
        }
        
        // Check if email already exists
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            sendJsonResponse(['error' => 'Email already exists'], 400);
        }
        
        $hashedPassword = hashPassword($password);
        
        $stmt = $db->prepare("
            INSERT INTO users (username, email, password, role, full_name) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$username, $email, $hashedPassword, $role, $fullName]);
        
        $userId = $db->lastInsertId();
        
        sendJsonResponse([
            'success' => true, 
            'message' => 'User created successfully',
            'user_id' => $userId
        ]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to create user'], 500);
    }
}

function updateUser($id) {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Admin access required'], 403);
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    $username = sanitizeInput($input['username'] ?? '');
    $email = sanitizeInput($input['email'] ?? '');
    $role = sanitizeInput($input['role'] ?? 'executor');
    $fullName = sanitizeInput($input['full_name'] ?? '');
    
    if (empty($username) || empty($email) || empty($fullName)) {
        sendJsonResponse(['error' => 'Username, email, and full name are required'], 400);
    }
    
    if (!in_array($role, ['executor', 'developer', 'admin'])) {
        sendJsonResponse(['error' => 'Invalid role'], 400);
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendJsonResponse(['error' => 'Invalid email format'], 400);
    }
    
    try {
        // Check if user exists
        $stmt = $db->prepare("SELECT id FROM users WHERE id = ?");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            sendJsonResponse(['error' => 'User not found'], 404);
        }
        
        // Check if username already exists (excluding current user)
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $stmt->execute([$username, $id]);
        if ($stmt->fetch()) {
            sendJsonResponse(['error' => 'Username already exists'], 400);
        }
        
        // Check if email already exists (excluding current user)
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt->execute([$email, $id]);
        if ($stmt->fetch()) {
            sendJsonResponse(['error' => 'Email already exists'], 400);
        }
        
        $stmt = $db->prepare("
            UPDATE users 
            SET username = ?, email = ?, role = ?, full_name = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$username, $email, $role, $fullName, $id]);
        
        sendJsonResponse(['success' => true, 'message' => 'User updated successfully']);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to update user'], 500);
    }
}

function toggleUserStatus($id) {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Admin access required'], 403);
    }
    
    // Prevent admin from deactivating themselves
    if ($id == $user['id']) {
        sendJsonResponse(['error' => 'Cannot change your own status'], 400);
    }
    
    try {
        // Get current status
        $stmt = $db->prepare("SELECT is_active FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $userData = $stmt->fetch();
        
        if (!$userData) {
            sendJsonResponse(['error' => 'User not found'], 404);
        }
        
        $newStatus = !$userData['is_active'];
        
        $stmt = $db->prepare("UPDATE users SET is_active = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$newStatus, $id]);
        
        // If deactivating user, remove their sessions
        if (!$newStatus) {
            $stmt = $db->prepare("DELETE FROM user_sessions WHERE user_id = ?");
            $stmt->execute([$id]);
        }
        
        sendJsonResponse([
            'success' => true, 
            'message' => 'User status updated successfully',
            'new_status' => $newStatus
        ]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to update user status'], 500);
    }
}

function deleteUser($id) {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Admin access required'], 403);
    }
    
    // Prevent admin from deleting themselves
    if ($id == $user['id']) {
        sendJsonResponse(['error' => 'Cannot delete your own account'], 400);
    }
    
    try {
        // Check if user exists
        $stmt = $db->prepare("SELECT id FROM users WHERE id = ?");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            sendJsonResponse(['error' => 'User not found'], 404);
        }
        
        // Check if user has submitted feedback
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM feedback WHERE submitted_by = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        
        if ($result['count'] > 0) {
            sendJsonResponse(['error' => 'Cannot delete user with existing feedback. Deactivate instead.'], 400);
        }
        
        $db->beginTransaction();
        
        // Delete user sessions first
        $stmt = $db->prepare("DELETE FROM user_sessions WHERE user_id = ?");
        $stmt->execute([$id]);
        
        // Delete user
        $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$id]);
        
        $db->commit();
        
        sendJsonResponse(['success' => true, 'message' => 'User deleted successfully']);
        
    } catch (Exception $e) {
        $db->rollBack();
        sendJsonResponse(['error' => 'Failed to delete user'], 500);
    }
}
?>