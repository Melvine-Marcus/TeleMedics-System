<?php
// TeleMedics Configuration File

// Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');  // Using root for XAMPP local development
define('DB_PASS', '');      // XAMPP root has no password by default
define('DB_NAME', 'telemedics_db');

// Application Settings
define('APP_NAME', 'TeleMedics');
define('APP_URL', 'http://localhost/TeleMedics');
define('APP_ENV', 'development');
define('TIMEZONE', 'Africa/Nairobi');
define('SYSTEM_VERSION', '2.0');

// Security Settings
define('SECRET_KEY', 'telemedics_secure_key_2026');
define('SESSION_TIMEOUT', 3600);
define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB

// Email Configuration
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_USER', 'your_email@gmail.com');
define('MAIL_PASS', 'your_app_password');
define('MAIL_FROM_EMAIL', 'noreply@telemedics.com');
define('MAIL_FROM_NAME', 'TeleMedics');
define('SUPPORT_EMAIL', 'support@telemedics.com');
define('ADMIN_EMAIL', 'admin@telemedics.com');

// Email sending settings
define('SEND_EMAILS', APP_ENV === 'development' ? false : true);
define('EMAIL_QUEUE_ENABLED', true);

// Allowed file types for uploads
define('ALLOWED_FILE_TYPES', ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif']);

// Database Connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

// Set character set
$conn->set_charset("utf8mb4");

// Start Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Generate CSRF token if not exists
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Error Reporting
if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Set Timezone
date_default_timezone_set(TIMEZONE);

// Security Headers
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: DENY");
header("X-XSS-Protection: 1; mode=block");
header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
?>