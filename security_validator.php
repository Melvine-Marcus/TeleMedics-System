<?php
/**
 * Input Validation & Security Handler
 * Comprehensive validation, sanitization, and security features
 */

class SecurityValidator {
    private $db;
    private $errors = [];
    
    public function __construct($db = null) {
        $this->db = $db;
    }
    
    /**
     * Validate email format
     */
    public function validateEmail($email) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->errors[] = "$email is not a valid email address";
            return false;
        }
        return true;
    }
    
    /**
     * Validate phone number
     */
    public function validatePhone($phone) {
        // Kenyan phone number format
        $pattern = '/^(\+254|0)[1-9]\d{8}$/';
        if (!preg_match($pattern, $phone)) {
            $this->errors[] = "$phone is not a valid phone number";
            return false;
        }
        return true;
    }
    
    /**
     * Validate date format and value
     */
    public function validateDate($date, $format = 'Y-m-d') {
        $d = DateTime::createFromFormat($format, $date);
        if (!$d || $d->format($format) !== $date) {
            $this->errors[] = "$date is not a valid date in format $format";
            return false;
        }
        return true;
    }
    
    /**
     * Validate date of birth
     */
    public function validateDateOfBirth($dob) {
        if (!$this->validateDate($dob)) {
            return false;
        }
        
        $dob_time = strtotime($dob);
        $today = time();
        
        if ($dob_time > $today) {
            $this->errors[] = "Date of birth cannot be in the future";
            return false;
        }
        
        $age = floor(($today - $dob_time) / (365.25 * 24 * 60 * 60));
        if ($age > 150) {
            $this->errors[] = "Invalid age - cannot exceed 150 years";
            return false;
        }
        
        return true;
    }
    
    /**
     * Validate national ID format (Kenya)
     */
    public function validateNationalID($id) {
        // Kenya national ID: 8 digits
        if (!preg_match('/^\d{8}$/', $id)) {
            $this->errors[] = "National ID must be 8 digits";
            return false;
        }
        return true;
    }
    
    /**
     * Validate password strength
     */
    public function validatePasswordStrength($password) {
        $errors = [];
        
        if (strlen($password) < 8) {
            $errors[] = "Password must be at least 8 characters";
        }
        
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = "Password must contain at least one uppercase letter";
        }
        
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = "Password must contain at least one lowercase letter";
        }
        
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = "Password must contain at least one number";
        }
        
        if (!preg_match('/[!@#$%^&*]/', $password)) {
            $errors[] = "Password must contain at least one special character (!@#$%^&*)";
        }
        
        if (!empty($errors)) {
            $this->errors = array_merge($this->errors, $errors);
            return false;
        }
        
        return true;
    }
    
    /**
     * Validate username
     */
    public function validateUsername($username) {
        // 3-50 chars, alphanumeric and underscore/hyphen
        if (!preg_match('/^[a-zA-Z0-9_-]{3,50}$/', $username)) {
            $this->errors[] = "Username must be 3-50 characters (alphanumeric, underscore, hyphen only)";
            return false;
        }
        return true;
    }
    
    /**
     * Validate numeric range
     */
    public function validateNumericRange($value, $min, $max, $field_name = "Value") {
        if (!is_numeric($value)) {
            $this->errors[] = "$field_name must be a number";
            return false;
        }
        
        if ($value < $min || $value > $max) {
            $this->errors[] = "$field_name must be between $min and $max";
            return false;
        }
        
        return true;
    }
    
    /**
     * Validate enum value
     */
    public function validateEnum($value, $allowed_values, $field_name = "Field") {
        if (!in_array($value, $allowed_values)) {
            $this->errors[] = "$field_name must be one of: " . implode(', ', $allowed_values);
            return false;
        }
        return true;
    }
    
    /**
     * Sanitize input
     */
    public function sanitizeInput($input, $type = 'string') {
        if ($input === null) {
            return null;
        }
        
        switch ($type) {
            case 'email':
                return filter_var($input, FILTER_SANITIZE_EMAIL);
            case 'url':
                return filter_var($input, FILTER_SANITIZE_URL);
            case 'integer':
                return filter_var($input, FILTER_SANITIZE_NUMBER_INT);
            case 'float':
                return filter_var($input, FILTER_SANITIZE_NUMBER_FLOAT);
            case 'string':
                return htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
            default:
                return htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
        }
    }
    
    /**
     * Validate SQL injection attempts
     */
    public function detectSQLInjection($input) {
        $sql_patterns = [
            '/(\bOR\b|\bAND\b|\bUNION\b|\bSELECT\b|\bINSERT\b|\bUPDATE\b|\bDELETE\b|\bDROP\b|\bEXEC\b)/i',
            '/[\'"];.*?[\'"]/',
            '/(-{2}|\/\*|\*\/|xp_|sp_)/'
        ];
        
        foreach ($sql_patterns as $pattern) {
            if (preg_match($pattern, $input)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Validate XSS attempts
     */
    public function detectXSS($input) {
        $xss_patterns = [
            '/<script[^>]*?>.*?<\/script>/is',
            '/javascript:/i',
            '/on\w+\s*=/i',
            '/<iframe/i',
            '/<object/i',
            '/<embed/i'
        ];
        
        foreach ($xss_patterns as $pattern) {
            if (preg_match($pattern, $input)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Validate CSRF token
     */
    public function validateCSRFToken($token) {
        if (!isset($_SESSION['csrf_token'])) {
            return false;
        }
        
        return hash_equals($_SESSION['csrf_token'], $token);
    }
    
    /**
     * Generate CSRF token
     */
    public function generateCSRFToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    /**
     * Validate appointment datetime
     */
    public function validateAppointmentDateTime($date, $time) {
        // Date must be future
        $appointment_time = strtotime("$date $time");
        if ($appointment_time <= time()) {
            $this->errors[] = "Appointment must be scheduled for the future";
            return false;
        }
        
        // Must be within next 12 months
        if ($appointment_time > strtotime('+1 year')) {
            $this->errors[] = "Appointment must be within next 12 months";
            return false;
        }
        
        return true;
    }
    
    /**
     * Validate patient data
     */
    public function validatePatientRegistration($data) {
        $required = ['first_name', 'last_name', 'date_of_birth', 'gender'];
        
        foreach ($required as $field) {
            if (empty($data[$field])) {
                $this->errors[] = "$field is required";
            }
        }
        
        if (!empty($data['date_of_birth']) && !$this->validateDateOfBirth($data['date_of_birth'])) {
            return false;
        }
        
        if (!empty($data['email']) && !$this->validateEmail($data['email'])) {
            return false;
        }
        
        if (!empty($data['phone']) && !$this->validatePhone($data['phone'])) {
            return false;
        }
        
        return empty($this->errors);
    }
    
    /**
     * Get validation errors
     */
    public function getErrors() {
        return $this->errors;
    }
    
    /**
     * Get first error
     */
    public function getFirstError() {
        return $this->errors[0] ?? null;
    }
    
    /**
     * Clear errors
     */
    public function clearErrors() {
        $this->errors = [];
    }
    
    /**
     * Validate medical record data
     */
    public function validateMedicalData($data, $type = 'vital_signs') {
        switch ($type) {
            case 'vital_signs':
                if (isset($data['temperature_celsius'])) {
                    if (!$this->validateNumericRange($data['temperature_celsius'], 35, 42, 'Temperature')) {
                        return false;
                    }
                }
                
                if (isset($data['heart_rate'])) {
                    if (!$this->validateNumericRange($data['heart_rate'], 40, 200, 'Heart Rate')) {
                        return false;
                    }
                }
                
                if (isset($data['oxygen_saturation'])) {
                    if (!$this->validateNumericRange($data['oxygen_saturation'], 70, 100, 'O2 Saturation')) {
                        return false;
                    }
                }
                break;
        }
        
        return empty($this->errors);
    }
    
    /**
     * Rate limit check
     */
    public function checkRateLimit($identifier, $limit = 100, $window = 3600) {
        $key = "rate_limit_" . md5($identifier);
        
        if (!isset($_SESSION[$key])) {
            $_SESSION[$key] = [
                'count' => 0,
                'first_request' => time()
            ];
        }
        
        $elapsed = time() - $_SESSION[$key]['first_request'];
        
        if ($elapsed > $window) {
            $_SESSION[$key] = [
                'count' => 1,
                'first_request' => time()
            ];
            return true;
        }
        
        $_SESSION[$key]['count']++;
        
        return $_SESSION[$key]['count'] <= $limit;
    }
}
?>
