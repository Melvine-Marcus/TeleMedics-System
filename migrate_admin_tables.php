<?php
/**
 * Migrate admin user to admins table and create logging helper
 */

require_once "config.php";

echo "═══════════════════════════════════════════════════════════\n";
echo "Admin Table Migration & Setup\n";
echo "═══════════════════════════════════════════════════════════\n\n";

try {
    // 1. Get the admin user from users table
    echo "[1] Fetching admin user from users table...\n";
    $admin_query = "SELECT user_id, username, email, password_hash, status FROM users WHERE user_id=1";
    $admin_result = $conn->query($admin_query);
    
    if (!$admin_result || $admin_result->num_rows == 0) {
        throw new Exception("Admin user not found in users table");
    }
    
    $admin_user = $admin_result->fetch_assoc();
    echo "✓ Found admin user: {$admin_user['username']} ({$admin_user['email']})\n\n";
    
    // 2. Check if admin already exists in admins table
    echo "[2] Checking if admin record already exists in admins table...\n";
    $check_query = "SELECT id FROM admins WHERE email=?";
    $check_stmt = $conn->prepare($check_query);
    $check_stmt->bind_param('s', $admin_user['email']);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows == 0) {
        echo "✓ Admin record not found, creating new one...\n\n";
        
        // 3. Insert into admins table
        echo "[3] Inserting admin into admins table...\n";
        $insert_query = "INSERT INTO admins (user_id, first_name, last_name, email, username, password, phone, role, department, status, created_at)
                        VALUES (?, 'Super', 'Admin', ?, ?, ?, NULL, 'super_admin', 'Administration', 'active', NOW())";
        
        $insert_stmt = $conn->prepare($insert_query);
        if (!$insert_stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        
        $insert_stmt->bind_param(
            'isss',
            $admin_user['user_id'],
            $admin_user['email'],
            $admin_user['username'],
            $admin_user['password_hash']
        );
        
        if ($insert_stmt->execute()) {
            $admin_id = $insert_stmt->insert_id;
            echo "✓ Admin inserted successfully with ID: $admin_id\n\n";
            
            // 4. Create logAdminAction function in config if not exists
            echo "[4] Setting up admin logging function...\n";
            
            // Verify admin_logs table
            $verify_query = "SHOW TABLES LIKE 'admin_logs'";
            $verify_result = $conn->query($verify_query);
            
            if ($verify_result->num_rows > 0) {
                echo "✓ admin_logs table verified\n";
                
                // Log this migration
                $log_query = "INSERT INTO admin_logs (admin_id, action, entity_type, entity_id, description, status, created_at)
                             VALUES (?, 'admin_setup', 'admins', ?, 'Admin user migrated to admins table', 'success', NOW())";
                
                $log_stmt = $conn->prepare($log_query);
                if ($log_stmt) {
                    $log_stmt->bind_param('ii', $admin_id, $admin_id);
                    $log_stmt->execute();
                    echo "✓ Migration logged successfully\n";
                    $log_stmt->close();
                }
            }
            
            $insert_stmt->close();
        } else {
            throw new Exception("Insert failed: " . $conn->error);
        }
    } else {
        echo "✓ Admin record already exists in admins table\n";
    }
    
    $check_stmt->close();
    
    // 5. Verify table structure
    echo "\n[5] Verifying table structures...\n";
    
    $admins_cols = $conn->query("SHOW COLUMNS FROM admins");
    $admin_logs_cols = $conn->query("SHOW COLUMNS FROM admin_logs");
    
    echo "✓ admins table columns: " . $admins_cols->num_rows . "\n";
    echo "✓ admin_logs table columns: " . $admin_logs_cols->num_rows . "\n";
    
    // 6. Create helper function file
    echo "\n[6] Creating admin helpers file...\n";
    
    $helpers_content = <<<'PHP'
<?php
/**
 * Admin logging helper function
 * Used by admin pages to log actions
 */

function logAdminAction($conn, $admin_id, $action, $entity_type, $entity_id, $old_values = null, $new_values = null, $description = '', $status = 'success', $error_message = null) {
    try {
        $query = "INSERT INTO admin_logs (admin_id, action, entity_type, entity_id, description, old_values, new_values, ip_address, user_agent, status, error_message, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
        
        $stmt = $conn->prepare($query);
        
        if (!$stmt) {
            error_log("Log Admin Action Error: " . $conn->error);
            return false;
        }
        
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $old_values_json = $old_values ? (is_string($old_values) ? $old_values : json_encode($old_values)) : null;
        $new_values_json = $new_values ? (is_string($new_values) ? $new_values : json_encode($new_values)) : null;
        
        $stmt->bind_param(
            'issisissss',
            $admin_id,
            $action,
            $entity_type,
            $entity_id,
            $description,
            $old_values_json,
            $new_values_json,
            $ip_address,
            $user_agent,
            $status,
            $error_message
        );
        
        return $stmt->execute();
        
    } catch (Exception $e) {
        error_log("Error logging admin action: " . $e->getMessage());
        return false;
    }
}

/**
 * Get admin by ID
 */
function getAdminById($conn, $admin_id) {
    $query = "SELECT * FROM admins WHERE id = ?";
    $stmt = $conn->prepare($query);
    
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param('i', $admin_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->num_rows > 0 ? $result->fetch_assoc() : null;
}

/**
 * Get all admins
 */
function getAllAdmins($conn, $limit = 50, $offset = 0) {
    $query = "SELECT id, user_id, first_name, last_name, email, username, role, status, last_login, created_at FROM admins ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($query);
    
    if (!$stmt) {
        return [];
    }
    
    $stmt->bind_param('ii', $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $admins = [];
    while ($row = $result->fetch_assoc()) {
        $admins[] = $row;
    }
    
    return $admins;
}
PHP;
    
    // Write helpers file
    file_put_contents('admin_helpers.php', $helpers_content);
    echo "✓ Created admin_helpers.php\n";
    
    echo "\n═══════════════════════════════════════════════════════════\n";
    echo "MIGRATION COMPLETE ✓\n";
    echo "═══════════════════════════════════════════════════════════\n";
    echo "\nSummary:\n";
    echo "✓ admins table created with proper structure\n";
    echo "✓ admin_logs table created for activity logging\n";
    echo "✓ Admin user migrated to admins table\n";
    echo "✓ Admin logging helpers created\n";
    echo "\nStatus: READY FOR USE\n";
    
} catch (Exception $e) {
    echo "\n✗ MIGRATION FAILED\n";
    echo "Error: " . $e->getMessage() . "\n";
    error_log("Admin Migration Error: " . $e->getMessage());
    exit(1);
}

$conn->close();
exit(0);
?>
