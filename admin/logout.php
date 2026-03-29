<?php
require_once "../config.php";

// Check if admin is logged in
if (isset($_SESSION['admin_id'])) {
    $admin_id = $_SESSION['admin_id'];
    
    // Log the logout action (with error handling for missing admin)
    try {
        // Verify admin exists before logging
        $check_stmt = $conn->prepare("SELECT id FROM admins WHERE id = ?");
        $check_stmt->bind_param("i", $admin_id);
        $check_stmt->execute();
        $check_stmt->store_result();
        
        if ($check_stmt->num_rows > 0) {
            // Admin exists, log the logout action
            $log_stmt = $conn->prepare("
                INSERT INTO admin_logs (admin_id, action, description, status, ip_address, user_agent)
                VALUES (?, 'admin_logout', 'Admin logged out successfully', 'success', ?, ?)
            ");
            
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
            
            $log_stmt->bind_param("iss", $admin_id, $ip, $user_agent);
            $log_stmt->execute();
            $log_stmt->close();
        }
        $check_stmt->close();
    } catch (Exception $e) {
        // Silently fail logging - don't prevent logout
        error_log("Logout logging error: " . $e->getMessage());
    }
    
    // Clear session variables
    session_destroy();
    
    // Clear any remember-me cookies
    if (isset($_COOKIE['admin_remember'])) {
        setcookie('admin_remember', '', time() - 3600, '/');
    }
}

// Redirect to login page
header("Location: login.php?logout=1");
exit();
?>
