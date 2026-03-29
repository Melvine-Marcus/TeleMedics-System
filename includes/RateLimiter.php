<?php
/**
 * Rate Limiting Class
 * Prevents brute force attacks and abuse
 */

class RateLimiter {
    private $conn;
    private $ip_address;
    private $identifier; // Can be email, user_id, or IP

    public function __construct($conn, $identifier = null) {
        $this->conn = $conn;
        $this->ip_address = $this->getClientIp();
        $this->identifier = $identifier ?? $this->ip_address;

        // Ensure required rate limiting tables exist before any checks
        $this->ensureTablesExist();
    }

    /**
     * Ensure required database tables exist
     */
    private function ensureTablesExist() {
        $this->createLoginAttemptsTable();
        $this->createBlockedIpsTable();
    }

    /**
     * Create login_attempts table if missing
     */
    private function createLoginAttemptsTable() {
        $sql = "CREATE TABLE IF NOT EXISTS login_attempts (\n" .
               "    id INT AUTO_INCREMENT PRIMARY KEY,\n" .
               "    action VARCHAR(64) NOT NULL,\n" .
               "    identifier VARCHAR(255) NOT NULL,\n" .
               "    ip_address VARCHAR(45) NOT NULL,\n" .
               "    attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,\n" .
               "    success TINYINT(1) NOT NULL DEFAULT 0,\n" .
               "    INDEX (action),\n" .
               "    INDEX (identifier),\n" .
               "    INDEX (ip_address),\n" .
               "    INDEX (attempted_at)\n" .
               ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $this->conn->query($sql);
    }

    /**
     * Create blocked_ips table if missing
     */
    private function createBlockedIpsTable() {
        $sql = "CREATE TABLE IF NOT EXISTS blocked_ips (\n" .
               "    id INT AUTO_INCREMENT PRIMARY KEY,\n" .
               "    ip_address VARCHAR(45) NOT NULL UNIQUE,\n" .
               "    reason VARCHAR(255),\n" .
               "    blocked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP\n" .
               ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $this->conn->query($sql);
    }

    /**
     * Get client IP address
     */
    private function getClientIp() {
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            return $_SERVER['HTTP_CF_CONNECTING_IP']; // Cloudflare
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
        }
        return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }

    /**
     * Check if request is rate limited
     * @param string $action - Action to rate limit (login, api, upload, etc.)
     * @param int $limit - Max attempts allowed
     * @param int $window - Time window in seconds
     * @return array ['limited' => bool, 'remaining' => int, 'reset_in' => int]
     */
    public function checkLimit($action, $limit = 5, $window = 300) {
        // Clean old entries
        $this->cleanOldEntries($window);

        // Get current attempt count
        $query = "SELECT COUNT(*) as attempt_count, MIN(attempted_at) as first_attempt 
                  FROM login_attempts 
                  WHERE action = ? AND identifier = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL ? SECOND)";
        
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            return ['limited' => false, 'remaining' => $limit, 'reset_in' => 0];
        }

        $stmt->bind_param("ssi", $action, $this->identifier, $window);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        $attempt_count = $row['attempt_count'] ?? 0;
        $remaining = max(0, $limit - $attempt_count);

        if ($attempt_count >= $limit) {
            // Calculate reset time
            $reset_time = strtotime($row['first_attempt']) + $window - time();
            return [
                'limited' => true,
                'remaining' => 0,
                'reset_in' => max(0, $reset_time)
            ];
        }

        return [
            'limited' => false,
            'remaining' => $remaining,
            'reset_in' => 0
        ];
    }

    /**
     * Record an attempt
     * @param string $action - The action being attempted
     * @param bool $success - Whether the attempt was successful
     */
    public function recordAttempt($action, $success = false) {
        $query = "INSERT INTO login_attempts (action, identifier, ip_address, attempted_at, success) 
                  VALUES (?, ?, ?, NOW(), ?)";
        
        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $success_int = $success ? 1 : 0;
            $stmt->bind_param("sssi", $action, $this->identifier, $this->ip_address, $success_int);
            $stmt->execute();
            $stmt->close();
        }
    }

    /**
     * Clean old entries from database
     */
    private function cleanOldEntries($window) {
        $query = "DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL ? SECOND)";
        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("i", $window);
            $stmt->execute();
            $stmt->close();
        }
    }

    /**
     * Reset rate limit for identifier
     */
    public function reset($action) {
        $query = "DELETE FROM login_attempts WHERE action = ? AND identifier = ?";
        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("ss", $action, $this->identifier);
            $stmt->execute();
            $stmt->close();
            return true;
        }
        return false;
    }

    /**
     * Get attempt history
     */
    public function getAttempts($action, $limit_rows = 10) {
        $query = "SELECT * FROM login_attempts 
                  WHERE action = ? AND identifier = ? 
                  ORDER BY attempted_at DESC 
                  LIMIT ?";
        
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param("ssi", $action, $this->identifier, $limit_rows);
        $stmt->execute();
        $result = $stmt->get_result();

        $attempts = [];
        while ($row = $result->fetch_assoc()) {
            $attempts[] = $row;
        }

        $stmt->close();
        return $attempts;
    }

    /**
     * Check if IP is suspicious (multiple failed logins)
     */
    public function isSuspiciousIp($failed_threshold = 10) {
        $query = "SELECT COUNT(*) as failed_count FROM login_attempts 
                  WHERE ip_address = ? AND success = 0 
                  AND attempted_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)";
        
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("s", $this->ip_address);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        return ($row['failed_count'] ?? 0) >= $failed_threshold;
    }

    /**
     * Block IP address
     */
    public function blockIp($reason = '') {
        $query = "INSERT INTO blocked_ips (ip_address, reason, blocked_at) VALUES (?, ?, NOW())
                  ON DUPLICATE KEY UPDATE blocked_at = NOW()";
        
        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("ss", $this->ip_address, $reason);
            $stmt->execute();
            $stmt->close();
            return true;
        }
        return false;
    }

    /**
     * Check if IP is blocked
     */
    public function isIpBlocked() {
        $query = "SELECT id FROM blocked_ips WHERE ip_address = ? LIMIT 1";
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("s", $this->ip_address);
        $stmt->execute();
        $result = $stmt->get_result();
        $blocked = $result->num_rows > 0;
        $stmt->close();

        return $blocked;
    }

    /**
     * Get rate limit headers for API responses
     */
    public function getRateLimitHeaders($action, $limit, $window) {
        $check = $this->checkLimit($action, $limit, $window);
        
        return [
            'X-RateLimit-Limit' => $limit,
            'X-RateLimit-Remaining' => $check['remaining'],
            'X-RateLimit-Reset' => time() + $check['reset_in']
        ];
    }
}
?>
