<?php
// modules.php - Modules Management API for UAT Management Portal
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$db = Database::getInstance()->getConnection();

switch ($method) {
    case 'GET':
        getAllModules();
        break;
        
    case 'POST':
        createModule();
        break;
        
    case 'PUT':
        if (isset($_GET['id'])) {
            updateModule($_GET['id']);
        } else {
            sendJsonResponse(['error' => 'Module ID required'], 400);
        }
        break;
        
    case 'DELETE':
        if (isset($_GET['id'])) {
            deleteModule($_GET['id']);
        } else {
            sendJsonResponse(['error' => 'Module ID required'], 400);
        }
        break;
        
    default:
        sendJsonResponse(['error' => 'Method not allowed'], 405);
}

function getAllModules() {
    global $db;
    $user = requireAuth();
    
    try {
        $sql = "
            SELECT 
                id,
                module_name,
                description,
                is_active,
                created_at,
                (SELECT COUNT(*) FROM feedback WHERE module_id = modules.id) as feedback_count
            FROM modules 
            WHERE is_active = 1 
            ORDER BY module_name ASC
        ";
        
        $stmt = $db->prepare($sql);
        $stmt->execute();
        $modules = $stmt->fetchAll();
        
        sendJsonResponse(['success' => true, 'data' => $modules]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to fetch modules'], 500);
    }
}

function createModule() {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Only admins can create modules'], 403);
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    $moduleName = sanitizeInput($input['module_name'] ?? '');
    $description = sanitizeInput($input['description'] ?? '');
    
    if (empty($moduleName)) {
        sendJsonResponse(['error' => 'Module name is required'], 400);
    }
    
    try {
        // Check if module name already exists
        $stmt = $db->prepare("SELECT id FROM modules WHERE module_name = ?");
        $stmt->execute([$moduleName]);
        if ($stmt->fetch()) {
            sendJsonResponse(['error' => 'Module name already exists'], 400);
        }
        
        $stmt = $db->prepare("
            INSERT INTO modules (module_name, description, created_by) 
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$moduleName, $description, $user['id']]);
        
        $moduleId = $db->lastInsertId();
        
        sendJsonResponse([
            'success' => true, 
            'message' => 'Module created successfully',
            'module_id' => $moduleId
        ]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to create module'], 500);
    }
}

function updateModule($id) {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Only admins can update modules'], 403);
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    $moduleName = sanitizeInput($input['module_name'] ?? '');
    $description = sanitizeInput($input['description'] ?? '');
    $isActive = isset($input['is_active']) ? (bool)$input['is_active'] : true;
    
    if (empty($moduleName)) {
        sendJsonResponse(['error' => 'Module name is required'], 400);
    }
    
    try {
        // Check if module exists
        $stmt = $db->prepare("SELECT id FROM modules WHERE id = ?");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            sendJsonResponse(['error' => 'Module not found'], 404);
        }
        
        // Check if module name already exists (excluding current module)
        $stmt = $db->prepare("SELECT id FROM modules WHERE module_name = ? AND id != ?");
        $stmt->execute([$moduleName, $id]);
        if ($stmt->fetch()) {
            sendJsonResponse(['error' => 'Module name already exists'], 400);
        }
        
        $stmt = $db->prepare("
            UPDATE modules 
            SET module_name = ?, description = ?, is_active = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$moduleName, $description, $isActive, $id]);
        
        sendJsonResponse(['success' => true, 'message' => 'Module updated successfully']);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to update module'], 500);
    }
}

function deleteModule($id) {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'admin') {
        sendJsonResponse(['error' => 'Only admins can delete modules'], 403);
    }
    
    try {
        // Check if module exists
        $stmt = $db->prepare("SELECT id FROM modules WHERE id = ?");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            sendJsonResponse(['error' => 'Module not found'], 404);
        }
        
        // Check if module has associated feedback
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM feedback WHERE module_id = ?");
        $stmt->execute([$id]);
        $result = $stmt->fetch();
        
        if ($result['count'] > 0) {
            sendJsonResponse(['error' => 'Cannot delete module with existing feedback. Deactivate instead.'], 400);
        }
        
        $stmt = $db->prepare("DELETE FROM modules WHERE id = ?");
        $stmt->execute([$id]);
        
        sendJsonResponse(['success' => true, 'message' => 'Module deleted successfully']);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to delete module'], 500);
    }
}
?>