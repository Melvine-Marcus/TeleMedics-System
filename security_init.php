<?php
/**
 * Security Initialization File
 * Implements comprehensive system internal controls
 * Include this file at the top of all protected pages
 */

require_once "config.php";
require_once __DIR__ . "/includes/AuthHelper.php";
require_once __DIR__ . "/includes/RateLimiter.php";
require_once __DIR__ . "/security_validator.php";
require_once __DIR__ . "/includes/TwoFactorAuth.php";
require_once __DIR__ . "/rbac_manager.php";

// Initialize security components
$auth_helper = new AuthHelper();
$security_validator = new SecurityValidator($conn);
$two_fa = new TwoFactorAuth($conn);

/**
 * Check if user is authenticated
 * Redirect to login if not authenticated
 */
function requireAuth() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }
}

/**
 * Check session timeout
 * Log out user if session expired
 */
function checkSessionTimeout() {
    global $conn;

    if (isset($_SESSION['login_time'])) {
        $elapsed = time() - $_SESSION['login_time'];
        if ($elapsed > SESSION_TIMEOUT) {
            // Log timeout
            if (isset($_SESSION['user_id'])) {
                AuthHelper::logActivity($conn, $_SESSION['user_id'], 'Session Timeout', 'User session expired', $_SERVER['REMOTE_ADDR']);
            }

            // Destroy session
            session_destroy();
            header("Location: login.php?msg=session_expired");
            exit();
        }
    }

    // Update last activity
    $_SESSION['last_activity'] = time();
}

/**
 * Enforce role-based access control
 * @param string $required_role Required role (patient, doctor, admin)
 */
function requireRole($required_role) {
    global $conn;
    requireAuth();

    if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== $required_role) {
        // Log unauthorized access attempt
        AuthHelper::logActivity($conn, $_SESSION['user_id'], 'Unauthorized Access', "Attempted to access $required_role area", $_SERVER['REMOTE_ADDR']);

        header("Location: index.php?error=access_denied");
        exit();
    }
}

/**
 * Check CSRF token for POST requests
 */
function verifyCsrfToken() {
    global $conn;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!isset($_POST['csrf_token']) || !AuthHelper::verifyCsrfToken($_POST['csrf_token'])) {
            // Log CSRF attempt
            $user_id = $_SESSION['user_id'] ?? null;
            AuthHelper::logActivity($conn, $user_id, 'CSRF Attempt', 'Invalid CSRF token in POST request', $_SERVER['REMOTE_ADDR']);

            http_response_code(403);
            die("Security error: Invalid request token");
        }
    }
}

/**
 * Generate and return CSRF token
 */
function getCsrfToken() {
    return AuthHelper::getCsrfToken();
}

/**
 * Sanitize user input
 * @param string $input Input to sanitize
 * @return string Sanitized input
 */
function sanitizeInput($input) {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

/**
 * Validate and sanitize form data
 * @param array $data Form data array
 * @param array $rules Validation rules
 * @return array ['valid' => bool, 'data' => array, 'errors' => array]
 */
function validateFormData($data, $rules) {
    global $security_validator;

    $sanitized = [];
    $errors = [];
    $valid = true;

    foreach ($rules as $field => $rule) {
        $value = $data[$field] ?? '';

        // Sanitize
        $sanitized[$field] = sanitizeInput($value);

        // Validate based on rule
        switch ($rule['type']) {
            case 'email':
                if (!$security_validator->validateEmail($value)) {
                    $errors[] = $rule['error'] ?? "Invalid email format";
                    $valid = false;
                }
                break;
            case 'phone':
                if (!$security_validator->validatePhone($value)) {
                    $errors[] = $rule['error'] ?? "Invalid phone number";
                    $valid = false;
                }
                break;
            case 'date':
                if (!$security_validator->validateDate($value)) {
                    $errors[] = $rule['error'] ?? "Invalid date format";
                    $valid = false;
                }
                break;
            case 'required':
                if (empty($value)) {
                    $errors[] = $rule['error'] ?? "$field is required";
                    $valid = false;
                }
                break;
            case 'password':
                if (!$security_validator->validatePasswordStrength($value)) {
                    $errors[] = $rule['error'] ?? "Password does not meet requirements";
                    $valid = false;
                }
                break;
        }
    }

    return [
        'valid' => $valid,
        'data' => $sanitized,
        'errors' => $errors
    ];
}

/**
 * Rate limit an action
 * @param string $action Action name
 * @param int $limit Max attempts
 * @param int $window Time window in seconds
 * @return bool True if allowed, false if rate limited
 */
function checkRateLimit($action, $limit = 5, $window = 300) {
    global $conn;

    $rate_limiter = new RateLimiter($conn, $_SESSION['user_id'] ?? $_SERVER['REMOTE_ADDR']);
    $result = $rate_limiter->checkLimit($action, $limit, $window);

    if ($result['limited']) {
        // Log rate limit hit
        $user_id = $_SESSION['user_id'] ?? null;
        AuthHelper::logActivity($conn, $user_id, 'Rate Limit Exceeded', "Action: $action, Limit: $limit/$window", $_SERVER['REMOTE_ADDR']);

        return false;
    }

    return true;
}

/**
 * Log user activity
 * @param string $action Action performed
 * @param string $details Additional details
 */
function logActivity($action, $details = '') {
    global $conn;
    if (isset($_SESSION['user_id'])) {
        AuthHelper::logActivity($conn, $_SESSION['user_id'], $action, $details, $_SERVER['REMOTE_ADDR']);
    }
}

/**
 * Check if user has 2FA enabled
 * @return bool
 */
function hasTwoFactorEnabled() {
    if (!isset($_SESSION['user_id'])) return false;

    $stmt = $GLOBALS['conn']->prepare("SELECT two_fa_enabled FROM users WHERE user_id = ?");
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    return $user && $user['two_fa_enabled'];
}

/**
 * Require 2FA verification for sensitive actions
 */
function requireTwoFactor() {
    if (!hasTwoFactorEnabled()) {
        return true; // Allow if 2FA not enabled
    }

    if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
        header("Location: verify_2fa.php?required=1");
        exit();
    }
}

// Initialize session timeout check for all requests
checkSessionTimeout();

// Verify CSRF token for POST requests
verifyCsrfToken();

?></content>
<parameter name="filePath">c:\xampp\htdocs\TeleMedics\security_init.php