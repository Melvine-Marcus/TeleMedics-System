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
            'ississsssss',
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