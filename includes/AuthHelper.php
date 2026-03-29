<?php
/**
 * Authentication Helper Class
 * Handles common authentication functions
 */

class AuthHelper {
    /**
     * Complete two-factor login process
     */
    public static function completeTwoFactorLogin($conn, $user_id) {
        // Get user details
        $query = "SELECT user_id, first_name, last_name, email, username, role FROM users WHERE user_id = ?";
        $stmt = $conn->prepare($query);
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            return false;
        }

        $user = $result->fetch_assoc();
        $stmt->close();

        // Set session variables
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['first_name'] = $user['first_name'];
        $_SESSION['last_name'] = $user['last_name'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_name'] = $user['username'] ?? $user['first_name'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['login_time'] = date('Y-m-d H:i:s');

        // Log the login
        self::logActivity($conn, $user_id, 'Login', 'User logged in successfully', $_SERVER['REMOTE_ADDR']);

        return true;
    }

    /**
     * Initialize temporary 2FA session
     */
    public static function initiate2FASession($user_id) {
        // Regenerate session ID for security
        session_regenerate_id(true);
        
        $_SESSION['temp_user_id'] = $user_id;
        $_SESSION['temp_2fa_verified'] = true;
        $_SESSION['temp_2fa_time'] = time();
    }

    /**
     * Check if temporary 2FA session is still valid (5 minute window)
     */
    public static function is2FASessionValid() {
        if (!isset($_SESSION['temp_2fa_time'])) {
            return false;
        }

        $elapsed = time() - $_SESSION['temp_2fa_time'];
        return $elapsed < 300; // 5 minutes
    }

    /**
     * Log user activity
     */
    public static function logActivity($conn, $user_id, $action, $details, $ip_address) {
        // Ensure the system_logs table exists before writing logs
        self::ensureSystemLogsTable($conn);

        $query = "INSERT INTO system_logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($query);

        if (!$stmt) {
            // Handle SQL driver variations for missing table as safety net.
            $sqlstate = $conn->sqlstate;
            $errno = $conn->errno;

            if ($errno === 1146 || $sqlstate === '42S02') {
                self::ensureSystemLogsTable($conn);
                $stmt = $conn->prepare($query);
            }
        }

        if ($stmt) {
            $user_id_nullable = $user_id;
            $stmt->bind_param("isss", $user_id_nullable, $action, $details, $ip_address);
            $stmt->execute();
            $stmt->close();
        }
    }

    private static function ensureSystemLogsTable($conn) {
        $create = "CREATE TABLE IF NOT EXISTS system_logs (
            log_id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            action VARCHAR(255) NOT NULL,
            details TEXT NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $conn->query($create);
    }

    /**
     * Verify CSRF token
     */
    public static function verifyCsrfToken($token) {
        return isset($_SESSION['csrf_token']) && $token === $_SESSION['csrf_token'];
    }

    /**
     * Get CSRF token
     */
    public static function getCsrfToken() {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Check if user is authenticated
     */
    public static function isAuthenticated() {
        return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
    }

    /**
     * Check if user has specific role
     */
    public static function hasRole($required_role) {
        if (!self::isAuthenticated()) {
            return false;
        }

        if (is_array($required_role)) {
            return in_array($_SESSION['user_role'], $required_role);
        }

        return $_SESSION['user_role'] === $required_role;
    }

    /**
     * Require authentication
     */
    public static function requireAuth() {
        if (!self::isAuthenticated()) {
            header('Location: login.php');
            exit();
        }
    }

    /**
     * Require specific role
     */
    public static function requireRole($required_role) {
        self::requireAuth();

        if (!self::hasRole($required_role)) {
            header('Location: index.php');
            exit();
        }
    }

    /**
     * Sanitize user input
     */
    public static function sanitize($input) {
        return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
    }

    /**
     * Validate email
     */
    public static function validateEmail($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Hash password
     */
    public static function hashPassword($password) {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
    }

    /**
     * Verify password
     */
    public static function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }

    /**
     * Get user by email
     */
    public static function getUserByEmail($conn, $email) {
        $query = "SELECT * FROM users WHERE email = ? LIMIT 1";
        $stmt = $conn->prepare($query);
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        return $user;
    }

    /**
     * Get user by ID
     */
    public static function getUserById($conn, $user_id) {
        $query = "SELECT * FROM users WHERE user_id = ? LIMIT 1";
        $stmt = $conn->prepare($query);
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        return $user;
    }
}
?>
