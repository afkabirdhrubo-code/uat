<?php
// upload.php - File Upload API for UAT Management Portal
require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$db = Database::getInstance()->getConnection();

switch ($method) {
    case 'POST':
        if (isset($_GET['action']) && $_GET['action'] === 'upload') {
            uploadFile();
        } elseif (isset($_GET['action']) && $_GET['action'] === 'paste') {
            handlePastedImage();
        } else {
            sendJsonResponse(['error' => 'Invalid action'], 400);
        }
        break;
        
    case 'GET':
        if (isset($_GET['action']) && $_GET['action'] === 'download' && isset($_GET['id'])) {
            downloadFile($_GET['id']);
        } elseif (isset($_GET['feedback_id'])) {
            getAttachments($_GET['feedback_id']);
        } else {
            sendJsonResponse(['error' => 'Invalid request'], 400);
        }
        break;
        
    case 'DELETE':
        if (isset($_GET['id'])) {
            deleteAttachment($_GET['id']);
        } else {
            sendJsonResponse(['error' => 'Attachment ID required'], 400);
        }
        break;
        
    default:
        sendJsonResponse(['error' => 'Method not allowed'], 405);
}

function uploadFile() {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'executor') {
        sendJsonResponse(['error' => 'Only executors can upload files'], 403);
    }
    
    $feedbackId = (int)($_POST['feedback_id'] ?? 0);
    
    if ($feedbackId <= 0) {
        sendJsonResponse(['error' => 'Valid feedback ID is required'], 400);
    }
    
    // Verify feedback exists and belongs to user
    $stmt = $db->prepare("SELECT id FROM feedback WHERE id = ? AND submitted_by = ?");
    $stmt->execute([$feedbackId, $user['id']]);
    if (!$stmt->fetch()) {
        sendJsonResponse(['error' => 'Feedback not found or access denied'], 404);
    }
    
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        sendJsonResponse(['error' => 'No file uploaded or upload error'], 400);
    }
    
    $file = $_FILES['file'];
    $originalName = $file['name'];
    $fileSize = $file['size'];
    $tmpPath = $file['tmp_name'];
    $mimeType = $file['type'];
    
    // Validate file size
    if ($fileSize > MAX_FILE_SIZE) {
        sendJsonResponse(['error' => 'File too large. Maximum size is ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB'], 400);
    }
    
    // Validate file type
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($extension, ALLOWED_FILE_TYPES)) {
        sendJsonResponse(['error' => 'File type not allowed. Allowed types: ' . implode(', ', ALLOWED_FILE_TYPES)], 400);
    }
    
    try {
        // Create upload directory if it doesn't exist
        if (!is_dir(UPLOAD_DIR)) {
            mkdir(UPLOAD_DIR, 0755, true);
        }
        
        // Generate unique filename
        $storedName = uniqid() . '_' . time() . '.' . $extension;
        $filePath = UPLOAD_DIR . $storedName;
        
        // Move uploaded file
        if (!move_uploaded_file($tmpPath, $filePath)) {
            sendJsonResponse(['error' => 'Failed to save file'], 500);
        }
        
        // Save to database
        $stmt = $db->prepare("
            INSERT INTO attachments (feedback_id, original_filename, stored_filename, file_path, file_size, mime_type) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$feedbackId, $originalName, $storedName, $filePath, $fileSize, $mimeType]);
        
        $attachmentId = $db->lastInsertId();
        
        sendJsonResponse([
            'success' => true,
            'message' => 'File uploaded successfully',
            'attachment' => [
                'id' => $attachmentId,
                'original_filename' => $originalName,
                'file_size' => $fileSize,
                'mime_type' => $mimeType
            ]
        ]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to upload file'], 500);
    }
}

function handlePastedImage() {
    global $db;
    $user = requireAuth();
    
    if ($user['role'] !== 'executor') {
        sendJsonResponse(['error' => 'Only executors can upload files'], 403);
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    $feedbackId = (int)($input['feedback_id'] ?? 0);
    $imageData = $input['image_data'] ?? '';
    
    if ($feedbackId <= 0 || empty($imageData)) {
        sendJsonResponse(['error' => 'Feedback ID and image data are required'], 400);
    }
    
    // Verify feedback exists and belongs to user
    $stmt = $db->prepare("SELECT id FROM feedback WHERE id = ? AND submitted_by = ?");
    $stmt->execute([$feedbackId, $user['id']]);
    if (!$stmt->fetch()) {
        sendJsonResponse(['error' => 'Feedback not found or access denied'], 404);
    }
    
    try {
        // Decode base64 image
        if (preg_match('/^data:image\/(\w+);base64,/', $imageData, $matches)) {
            $extension = $matches[1];
            $imageData = substr($imageData, strpos($imageData, ',') + 1);
            $imageData = base64_decode($imageData);
            
            if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif'])) {
                sendJsonResponse(['error' => 'Invalid image format'], 400);
            }
            
            // Create upload directory if it doesn't exist
            if (!is_dir(UPLOAD_DIR)) {
                mkdir(UPLOAD_DIR, 0755, true);
            }
            
            // Generate unique filename
            $storedName = 'pasted_' . uniqid() . '_' . time() . '.' . $extension;
            $filePath = UPLOAD_DIR . $storedName;
            $originalName = 'pasted_image.' . $extension;
            
            // Save file
            if (!file_put_contents($filePath, $imageData)) {
                sendJsonResponse(['error' => 'Failed to save image'], 500);
            }
            
            $fileSize = filesize($filePath);
            $mimeType = 'image/' . $extension;
            
            // Save to database
            $stmt = $db->prepare("
                INSERT INTO attachments (feedback_id, original_filename, stored_filename, file_path, file_size, mime_type) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$feedbackId, $originalName, $storedName, $filePath, $fileSize, $mimeType]);
            
            $attachmentId = $db->lastInsertId();
            
            sendJsonResponse([
                'success' => true,
                'message' => 'Image uploaded successfully',
                'attachment' => [
                    'id' => $attachmentId,
                    'original_filename' => $originalName,
                    'file_size' => $fileSize,
                    'mime_type' => $mimeType
                ]
            ]);
            
        } else {
            sendJsonResponse(['error' => 'Invalid image data format'], 400);
        }
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to process pasted image'], 500);
    }
}

function getAttachments($feedbackId) {
    global $db;
    $user = requireAuth();
    
    try {
        // Check if user has access to this feedback
        if ($user['role'] === 'executor') {
            $stmt = $db->prepare("SELECT id FROM feedback WHERE id = ? AND submitted_by = ?");
            $stmt->execute([$feedbackId, $user['id']]);
            if (!$stmt->fetch()) {
                sendJsonResponse(['error' => 'Access denied'], 403);
            }
        }
        
        $stmt = $db->prepare("SELECT * FROM attachments WHERE feedback_id = ? ORDER BY uploaded_at DESC");
        $stmt->execute([$feedbackId]);
        $attachments = $stmt->fetchAll();
        
        sendJsonResponse(['success' => true, 'data' => $attachments]);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to fetch attachments'], 500);
    }
}

function downloadFile($attachmentId) {
    global $db;
    $user = requireAuth();
    
    try {
        $sql = "
            SELECT a.*, f.submitted_by 
            FROM attachments a 
            JOIN feedback f ON a.feedback_id = f.id 
            WHERE a.id = ?
        ";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([$attachmentId]);
        $attachment = $stmt->fetch();
        
        if (!$attachment) {
            sendJsonResponse(['error' => 'Attachment not found'], 404);
        }
        
        // Check access permissions
        if ($user['role'] === 'executor' && $attachment['submitted_by'] != $user['id']) {
            sendJsonResponse(['error' => 'Access denied'], 403);
        }
        
        $filePath = $attachment['file_path'];
        
        if (!file_exists($filePath)) {
            sendJsonResponse(['error' => 'File not found on server'], 404);
        }
        
        // Set appropriate headers for file download
        header('Content-Type: ' . $attachment['mime_type']);
        header('Content-Disposition: attachment; filename="' . $attachment['original_filename'] . '"');
        header('Content-Length: ' . filesize($filePath));
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        
        // Output file
        readfile($filePath);
        exit;
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to download file'], 500);
    }
}

function deleteAttachment($attachmentId) {
    global $db;
    $user = requireAuth();
    
    try {
        $sql = "
            SELECT a.*, f.submitted_by 
            FROM attachments a 
            JOIN feedback f ON a.feedback_id = f.id 
            WHERE a.id = ?
        ";
        
        $stmt = $db->prepare($sql);
        $stmt->execute([$attachmentId]);
        $attachment = $stmt->fetch();
        
        if (!$attachment) {
            sendJsonResponse(['error' => 'Attachment not found'], 404);
        }
        
        // Only executors can delete their own attachments, or admins can delete any
        if ($user['role'] === 'executor' && $attachment['submitted_by'] != $user['id']) {
            sendJsonResponse(['error' => 'You can only delete your own attachments'], 403);
        }
        
        if ($user['role'] === 'developer') {
            sendJsonResponse(['error' => 'Developers cannot delete attachments'], 403);
        }
        
        // Delete file from filesystem
        if (file_exists($attachment['file_path'])) {
            unlink($attachment['file_path']);
        }
        
        // Delete from database
        $stmt = $db->prepare("DELETE FROM attachments WHERE id = ?");
        $stmt->execute([$attachmentId]);
        
        sendJsonResponse(['success' => true, 'message' => 'Attachment deleted successfully']);
        
    } catch (Exception $e) {
        sendJsonResponse(['error' => 'Failed to delete attachment'], 500);
    }
}
?>