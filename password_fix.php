<?php
// password_fix.php - Script to fix password hashes in the database
require_once 'config.php';

$db = Database::getInstance()->getConnection();

// Generate correct password hashes for the default users
$passwords = [
    'admin123' => password_hash('admin123', PASSWORD_DEFAULT),
    'admin123' => password_hash('admin123', PASSWORD_DEFAULT), // Same password for all test users
];

echo "Generated password hashes:\n";
echo "admin123 hash: " . password_hash('admin123', PASSWORD_DEFAULT) . "\n\n";

// Update the users with correct password hashes
try {
    $db->beginTransaction();
    
    // Update admin user
    $stmt = $db->prepare("UPDATE users SET password = ? WHERE username = 'admin'");
    $stmt->execute([password_hash('admin123', PASSWORD_DEFAULT)]);
    echo "Updated admin password\n";
    
    // Update executor1 user
    $stmt = $db->prepare("UPDATE users SET password = ? WHERE username = 'executor1'");
    $stmt->execute([password_hash('admin123', PASSWORD_DEFAULT)]);
    echo "Updated executor1 password\n";
    
    // Update developer1 user
    $stmt = $db->prepare("UPDATE users SET password = ? WHERE username = 'developer1'");
    $stmt->execute([password_hash('admin123', PASSWORD_DEFAULT)]);
    echo "Updated developer1 password\n";
    
    $db->commit();
    echo "\nAll passwords updated successfully!\n";
    echo "You can now login with:\n";
    echo "- admin / admin123\n";
    echo "- executor1 / admin123\n"; 
    echo "- developer1 / admin123\n";
    
} catch (Exception $e) {
    $db->rollBack();
    echo "Error updating passwords: " . $e->getMessage() . "\n";
}

// Test the password verification
echo "\nTesting password verification:\n";
$testHash = password_hash('admin123', PASSWORD_DEFAULT);
echo "Test hash: " . $testHash . "\n";
echo "Verification result: " . (password_verify('admin123', $testHash) ? 'SUCCESS' : 'FAILED') . "\n";
?>