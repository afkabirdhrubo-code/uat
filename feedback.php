<?php
// feedback.php - Feedback Management API for UAT Management Portal
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$db = Database::getInstance()->getConnection();

switch ($method) {
    case 'GET':
        if (isset($_GET['id'])) {
            getFeedback($_GET['id']);
        } else {
            getAllFeedback();
        }
        break;
        
    case 'POST':
        createFeedback();
        break;
        
    case 'PUT':
        if (isset($_GET['id'])) {
            updateFeedback($_GET['id']);
        } else {
            sendJsonResponse(['error' => 'Feedback ID required'], 400);
        }
        break;
        
    case 'DELETE':
        if (isset($_GET['id'])) {
            deleteFeedback($_GET['id']);
        } else {
            sendJsonResponse(['error' => 'Feedback ID required'], 400);
        }
        break;
        
    default:
        sendJsonResponse(['error' => 'Method not allowed'], 405);
}

function getAllFeedback() {
    global $db;
    $user = requireAuth();
    
    try {
        $sql = "
            SELECT 
                f.id,
                f.title,
                f.description,
                f.severity,
                f.status,
                f.developer_remarks,
                f.created_at,
                f.updated_at,
                m.module_name,
                u.full_name as submitted_by_name,
                DATEDIFF(NOW(), f.created_at) as aging,
                (SELECT COUNT(*) FROM attachments WHERE feedback_id = f.id) as attachment_count
            FROM feedback f
            JOIN modules m ON f.module_id = m.id
            JOIN users u ON f.submitted_by = u.id
        ";
        
        $params = [];
        
        // Role-based filtering
        if ($user['role'] === 'executor') {
            $sql .= " WHERE f.submitted_by = ?";
            $params[] = $user['id'];
        }
        // Developers and admins can see all feedback
        
        $sql .= " ORDER BY f.created_at DESC";
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $feedback = $stmt->fetchAll();
        
        sendJsonResponse(['success' => true, 'data' => $feedback]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to fetch feedback'], 500);
    }
}

function getFeedback($id) {
    global $db;
    $user = requireAuth();
    
    try {
        $sql = "
            SELECT 
                f.*,
                m.module_name,
                u.full_name as submitted_by_name,
                DATEDIFF(NOW(), f.created_at) as aging
            FROM feedback f
            JOIN modules m ON f.module_id = m.id
            JOIN users u ON f.submitted_by = u.id
            WHERE f.id = ?
        ";
        
        $params = [$id];
        
        // Executors can only view their own feedback
        if ($user['role'] === 'executor') {
            $sql .= " AND f.submitted_by = ?";
            $params[] = $user['id'];
        }
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $feedback = $stmt->fetch();
        
        if (!$feedback) {
            sendJsonResponse(['error' => 'Feedback not found'], 404);
        }
        
        // Get attachments
        $stmt = $db->prepare("SELECT * FROM attachments WHERE feedback_id = ?");
        $stmt->execute([$id]);
        $attachments = $stmt->fetchAll();
        
        $feedback['attachments'] = $attachments;
        
        sendJsonResponse(['success' => true, 'data' => $feedback]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to fetch feedback'], 500);
    }
}

function createFeedback() {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'executor') {
        sendJsonResponse(['error' => 'Only executors can create feedback'], 403);
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    $moduleId = (int)($input['module_id'] ?? 0);
    $title = sanitizeInput($input['title'] ?? '');
    $description = sanitizeInput($input['description'] ?? '');
    $severity = sanitizeInput($input['severity'] ?? 'Medium');
    
    if (empty($title) || empty($description) || $moduleId <= 0) {
        sendJsonResponse(['error' => 'Module, title, and description are required'], 400);
    }
    
    try {
        $db->beginTransaction();
        
        // Insert feedback
        $stmt = $db->prepare("
            INSERT INTO feedback (module_id, title, description, severity, submitted_by) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$moduleId, $title, $description, $severity, $user['id']]);
        
        $feedbackId = $db->lastInsertId();
        
        $db->commit();
        
        sendJsonResponse([
            'success' => true, 
            'message' => 'Feedback created successfully',
            'feedback_id' => $feedbackId
        ]);
        
    } catch (Exception $e) {
        $db->rollBack();
        sendJsonResponse(['error' => 'Failed to create feedback'], 500);
    }
}

function updateFeedback($id) {
    global $db;
    $user = requireAuth();
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    try {
        // Check if feedback exists and user has permission
        $stmt = $db->prepare("SELECT submitted_by FROM feedback WHERE id = ?");
        $stmt->execute([$id]);
        $feedback = $stmt->fetch();
        
        if (!$feedback) {
            sendJsonResponse(['error' => 'Feedback not found'], 404);
        }
        
        if ($user['role'] === 'executor') {
            // Executors can only edit their own feedback content
            if ($feedback['submitted_by'] != $user['id']) {
                sendJsonResponse(['error' => 'You can only edit your own feedback'], 403);
            }
            
            $moduleId = (int)($input['module_id'] ?? 0);
            $title = sanitizeInput($input['title'] ?? '');
            $description = sanitizeInput($input['description'] ?? '');
            $severity = sanitizeInput($input['severity'] ?? 'Medium');
            
            if (empty($title) || empty($description) || $moduleId <= 0) {
                sendJsonResponse(['error' => 'Module, title, and description are required'], 400);
            }
            
            $stmt = $db->prepare("
                UPDATE feedback 
                SET module_id = ?, title = ?, description = ?, severity = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$moduleId, $title, $description, $severity, $id]);
            
        } elseif ($user['role'] === 'developer' || $user['role'] === 'admin') {
            // Developers can update status and remarks
            $status = sanitizeInput($input['status'] ?? '');
            $developerRemarks = sanitizeInput($input['developer_remarks'] ?? '');
            
            if (!in_array($status, ['Open', 'Ongoing', 'Completed', 'Not Valid'])) {
                sendJsonResponse(['error' => 'Invalid status'], 400);
            }
            
            $stmt = $db->prepare("
                UPDATE feedback 
                SET status = ?, developer_remarks = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$status, $developerRemarks, $id]);
        }
        
        sendJsonResponse(['success' => true, 'message' => 'Feedback updated successfully']);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to update feedback'], 500);
    }
}

function deleteFeedback($id) {
    global $db;
    $user = requireAuth();
    
    try {
        // Check if feedback exists and user has permission
        $stmt = $db->prepare("SELECT submitted_by FROM feedback WHERE id = ?");
        $stmt->execute([$id]);
        $feedback = $stmt->fetch();
        
        if (!$feedback) {
            sendJsonResponse(['error' => 'Feedback not found'], 404);
        }
        
        // Only executors can delete their own feedback, or admins can delete any
        if ($user['role'] === 'executor' && $feedback['submitted_by'] != $user['id']) {
            sendJsonResponse(['error' => 'You can only delete your own feedback'], 403);
        }
        
        if ($user['role'] === 'developer') {
            sendJsonResponse(['error' => 'Developers cannot delete feedback'], 403);
        }
        
        $db->beginTransaction();
        
        // Delete attachments files and records (CASCADE will handle DB records)
        $stmt = $db->prepare("SELECT file_path FROM attachments WHERE feedback_id = ?");
        $stmt->execute([$id]);
        $attachments = $stmt->fetchAll();
        
        foreach ($attachments as $attachment) {
            if (file_exists($attachment['file_path'])) {
                unlink($attachment['file_path']);
            }
        }
        
        // Delete feedback (CASCADE will delete attachments)
        $stmt = $db->prepare("DELETE FROM feedback WHERE id = ?");
        $stmt->execute([$id]);
        
        $db->commit();
        
        sendJsonResponse(['success' => true, 'message' => 'Feedback deleted successfully']);
        
    } catch (Exception $e) {
        $db->rollBack();
        sendJsonResponse(['error' => 'Failed to delete feedback'], 500);
    }
}
?>