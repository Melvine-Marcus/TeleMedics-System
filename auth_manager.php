<?php
/**
 * Authentication & Session Manager
 * Secure user authentication and session management
 */

class AuthenticationManager {
    private $db;
    private $max_login_attempts = 5;
    private $lockout_duration = 1800; // 30 minutes
    private $session_timeout = 3600; // 1 hour
    
    public function __construct($db) {
        $this->db = $db;
        $this->setupSessionHandling();
    }
    
    /**
     * Setup secure session handling
     */
    private function setupSessionHandling() {
        ini_set('session.use_strict_mode', 1);
        ini_set('session.use_only_cookies', 1);
        ini_set('session.cookie_httponly', 1);
        ini_set('session.cookie_secure', 1); // Only HTTPS
        ini_set('session.cookie_samesite', 'Strict');
        ini_set('session.gc_maxlifetime', $this->session_timeout);
        
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }
    
    /**
     * Register new user
     */
    public function registerUser($username, $email, $password) {
        try {
            // Validate input
            if (!$this->validateUsername($username)) {
                throw new Exception("Invalid username format");
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Invalid email format");
            }
            if (strlen($password) < 8) {
                throw new Exception("Password must be at least 8 characters");
            }
            
            // Check if user exists
            $stmt = $this->db->prepare("SELECT user_id FROM users WHERE username = ? OR email = ?");
            $stmt->bind_param('ss', $username, $email);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                throw new Exception("Username or email already exists");
            }
            
            // Hash password with bcrypt
            $password_hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
            
            // Insert user
            $stmt = $this->db->prepare("
                INSERT INTO users (username, email, password_hash, status, created_at)
                VALUES (?, ?, ?, 'active', NOW())
            ");
            $stmt->bind_param('sss', $username, $email, $password_hash);
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'user_id' => $this->db->insert_id,
                    'message' => 'User registered successfully'
                ];
            }
            
            throw new Exception("Registration failed");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Authenticate user with username and password
     */
    public function login($username, $password, $ip_address = null) {
        try {
            // Use IP address if not provided
            if (!$ip_address) {
                $ip_address = $this->getClientIP();
            }
            
            // Get user credentials
            $stmt = $this->db->prepare("
                SELECT user_id, password_hash, status, email
                FROM users
                WHERE username = ? OR email = ?
            ");
            $stmt->bind_param('ss', $username, $username);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                $this->logLoginAttempt($username, false, "User not found", $ip_address);
                throw new Exception("Invalid credentials");
            }
            
            $user = $result->fetch_assoc();
            
            // Check if account is locked
            if ($user['status'] === 'locked') {
                throw new Exception("Account is locked. Please contact administrator");
            }
            
            if ($user['status'] === 'suspended') {
                throw new Exception("Account has been suspended");
            }
            
            // Check if account is inactive
            if ($user['status'] === 'inactive') {
                throw new Exception("Account is inactive");
            }
            
            // Verify password
            if (!password_verify($password, $user['password_hash'])) {
                $this->logLoginAttempt($username, false, "Invalid password", $ip_address);
                $this->recordFailedAttempt($user['user_id']);
                throw new Exception("Invalid credentials");
            }
            
            // Clear failed login attempts
            $this->clearFailedAttempts($user['user_id']);
            
            // Update last login time
            $update_stmt = $this->db->prepare("
                UPDATE users SET last_login = NOW()
                WHERE user_id = ?
            ");
            $update_stmt->bind_param('i', $user['user_id']);
            $update_stmt->execute();
            
            // Create session
            $this->createSession($user['user_id'], $ip_address);
            
            // Log successful login
            $this->logLoginAttempt($username, true, "Login successful", $ip_address);
            
            return [
                'success' => true,
                'user_id' => $user['user_id'],
                'message' => 'Login successful'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Create secure session
     */
    private function createSession($user_id, $ip_address) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user_id;
        $_SESSION['login_time'] = time();
        $_SESSION['ip_address'] = $ip_address;
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $_SESSION['last_activity'] = time();
    }
    
    /**
     * Validate session
     */
    public function validateSession() {
        // Check if session exists
        if (!isset($_SESSION['user_id'])) {
            return false;
        }
        
        // Check IP address consistency
        if (isset($_SESSION['ip_address']) && $_SESSION['ip_address'] !== $this->getClientIP()) {
            $this->logout();
            return false;
        }
        
        // Check user agent consistency
        if (isset($_SESSION['user_agent']) && $_SESSION['user_agent'] !== ($_SERVER['HTTP_USER_AGENT'] ?? '')) {
            $this->logout();
            return false;
        }
        
        // Check session timeout
        if (time() - $_SESSION['last_activity'] > $this->session_timeout) {
            $this->logout();
            return false;
        }
        
        // Verify user still exists and is active
        $stmt = $this->db->prepare("SELECT status FROM users WHERE user_id = ?");
        $stmt->bind_param('i', $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0 || $result->fetch_assoc()['status'] !== 'active') {
            $this->logout();
            return false;
        }
        
        // Update last activity
        $_SESSION['last_activity'] = time();
        
        return true;
    }
    
    /**
     * Logout user
     */
    public function logout() {
        if (isset($_SESSION['user_id'])) {
            $user_id = $_SESSION['user_id'];
            $this->logLoginAttempt("User ID: $user_id", true, "Logout", $this->getClientIP());
        }
        
        $_SESSION = [];
        session_destroy();
    }
    
    /**
     * Get current user ID
     */
    public function getCurrentUserId() {
        return $_SESSION['user_id'] ?? null;
    }
    
    /**
     * Record failed login attempt
     */
    private function recordFailedAttempt($user_id) {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as failed_count
            FROM audit_logs
            WHERE user_id = ? 
            AND action_type = 'failed_login'
            AND log_timestamp > DATE_SUB(NOW(), INTERVAL 30 MINUTE)
        ");
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        
        if ($result['failed_count'] >= $this->max_login_attempts - 1) {
            // Lock account
            $lock_stmt = $this->db->prepare("
                UPDATE users SET status = 'locked' WHERE user_id = ?
            ");
            $lock_stmt->bind_param('i', $user_id);
            $lock_stmt->execute();
        }
    }
    
    /**
     * Clear failed login attempts
     */
    private function clearFailedAttempts($user_id) {
        $stmt = $this->db->prepare("
            DELETE FROM audit_logs
            WHERE user_id = ? 
            AND action_type = 'failed_login'
        ");
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
    }
    
    /**
     * Log login attempt
     */
    private function logLoginAttempt($username, $success, $description, $ip_address) {
        $action_type = $success ? 'login_success' : 'login_failure';
        $status = $success ? 'success' : 'failure';
        
        $stmt = $this->db->prepare("
            INSERT INTO audit_logs (action_type, description, ip_address, status, log_timestamp)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->bind_param('ssss', $action_type, $description, $ip_address, $status);
        $stmt->execute();
    }
    
    /**
     * Change password
     */
    public function changePassword($user_id, $old_password, $new_password) {
        try {
            // Validate old password
            $stmt = $this->db->prepare("SELECT password_hash FROM users WHERE user_id = ?");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                throw new Exception("User not found");
            }
            
            $user = $result->fetch_assoc();
            
            if (!password_verify($old_password, $user['password_hash'])) {
                throw new Exception("Current password is incorrect");
            }
            
            // Validate new password
            if (strlen($new_password) < 8) {
                throw new Exception("New password must be at least 8 characters");
            }
            
            // Hash and update new password
            $password_hash = password_hash($new_password, PASSWORD_BCRYPT, ['cost' => 12]);
            $stmt = $this->db->prepare("
                UPDATE users 
                SET password_hash = ?, password_changed_at = NOW()
                WHERE user_id = ?
            ");
            $stmt->bind_param('si', $password_hash, $user_id);
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'message' => 'Password changed successfully'
                ];
            }
            
            throw new Exception("Failed to change password");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Reset password (admin or forgot password functionality)
     */
    public function resetPassword($user_id, $new_password) {
        try {
            if (strlen($new_password) < 8) {
                throw new Exception("Password must be at least 8 characters");
            }
            
            $password_hash = password_hash($new_password, PASSWORD_BCRYPT, ['cost' => 12]);
            $stmt = $this->db->prepare("
                UPDATE users 
                SET password_hash = ?, password_changed_at = NOW()
                WHERE user_id = ?
            ");
            $stmt->bind_param('si', $password_hash, $user_id);
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'message' => 'Password reset successfully'
                ];
            }
            
            throw new Exception("Failed to reset password");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Validate username format
     */
    private function validateUsername($username) {
        // Username: 3-50 chars, alphanumeric and underscore/hyphen only
        return preg_match('/^[a-zA-Z0-9_-]{3,50}$/', $username);
    }
    
    /**
     * Get client IP address
     */
    private function getClientIP() {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            return $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
        }
        return $_SERVER['REMOTE_ADDR'] ?? '';
    }
}
?>
