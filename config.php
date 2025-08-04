<?php
// config.php - Database and System Configuration for UAT Management Portal

// Database Configuration
define('DB_HOST', 'sql105.infinityfree.com');
define('DB_USERNAME', 'if0_39601582');
define('DB_PASSWORD', '3782Drub');
define('DB_NAME', 'if0_39601582_sql');
define('DB_PORT', 3306);

// FTP Configuration for file uploads
define('FTP_HOST', 'ftpupload.net');
define('FTP_USERNAME', 'FTP Username');
define('FTP_PASSWORD', '3782Drub');
define('FTP_PORT', 21);

// System Configuration
define('UPLOAD_DIR', 'uploads/');
define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB
define('ALLOWED_FILE_TYPES', ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'txt', 'zip']);
define('SESSION_TIMEOUT', 3600); // 1 hour

// Security Configuration
define('JWT_SECRET', 'uat_portal_secret_key_2024');
define('HASH_ALGO', 'sha256');

// Database Connection Class
class Database {
    private static $instance = null;
    private $connection;
    
    private function __construct() {
        try {
            $this->connection = new PDO(
                "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USERNAME,
                DB_PASSWORD,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
        } catch (PDOException $e) {
            die("Database connection failed: " . $e->getMessage());
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->connection;
    }
}

// Utility Functions
function sanitizeInput($data) {
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

function generateToken($length = 32) {
    return bin2hex(random_bytes($length));
}

function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

function sendJsonResponse($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function requireAuth() {
    $headers = getallheaders();
    $token = isset($headers['Authorization']) ? str_replace('Bearer ', '', $headers['Authorization']) : null;
    
    if (!$token) {
        sendJsonResponse(['error' => 'No authorization token provided'], 401);
    }
    
    $db = Database::getInstance()->getConnection();
    $stmt = $db->prepare("
        SELECT u.id, u.username, u.role, u.full_name 
        FROM user_sessions s 
        JOIN users u ON s.user_id = u.id 
        WHERE s.session_token = ? AND s.expires_at > NOW() AND u.is_active = 1
    ");
    $stmt->execute([$token]);
    $user = $stmt->fetch();
    
    if (!$user) {
        sendJsonResponse(['error' => 'Invalid or expired token'], 401);
    }
    
    return $user;
}

function checkRole($requiredRole, $userRole) {
    $roles = ['executor' => 1, 'developer' => 2, 'admin' => 3];
    return $roles[$userRole] >= $roles[$requiredRole];
}

// CORS Headers
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}
?>