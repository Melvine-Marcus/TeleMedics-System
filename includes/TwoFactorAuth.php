<?php
/**
 * Two-Factor Authentication Service
 * Implements TOTP (Time-based One-Time Password) with QR code generation
 */

class TwoFactorAuth {
    private $code_interval = 30; // seconds
    private $code_length = 6;
    private $window = 1; // allow 1 interval before and after
    private $conn;

    public function __construct($db_connection) {
        $this->conn = $db_connection;
    }

    /**
     * Generate a new secret key for the user
     * @return string Base32-encoded secret key
     */
    public function generateSecret() {
        $secret_bytes = random_bytes(10);
        return $this->base32_encode($secret_bytes);
    }

    /**
     * Generate QR code URL for Google Authenticator/Authy
     * @param string $secret - Base32-encoded secret
     * @param string $email - User email
     * @param string $issuer - App name
     * @return string QR code URL
     */
    public function getQRCodeUrl($secret, $email, $issuer = 'TeleMedics') {
        $label = urlencode("$issuer ($email)");
        $secret_encoded = urlencode($secret);
        
        // Google Chart API for QR code
        $qr_url = "https://chart.googleapis.com/chart?" . http_build_query([
            'chs' => '300x300',
            'chld' => 'M|0',
            'cht' => 'qr',
            'chl' => rawurlencode("otpauth://totp/$label?secret=$secret_encoded&issuer=" . urlencode($issuer))
        ]);

        return $qr_url;
    }

    /**
     * Verify a TOTP code
     * @param string $secret - Base32-encoded secret
     * @param string $code - 6-digit code to verify
     * @return bool True if code is valid
     */
    public function verifyCode($secret, $code) {
        // Get current time counter
        $counter = floor(time() / $this->code_interval);

        // Check current and adjacent time windows
        for ($i = -$this->window; $i <= $this->window; $i++) {
            $test_counter = $counter + $i;
            $generated_code = $this->generateCode($secret, $test_counter);

            if ($generated_code === $code) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate TOTP code for a specific counter value
     * @param string $secret - Base32-encoded secret
     * @param int $counter - Time counter value
     * @return string 6-digit TOTP code
     */
    private function generateCode($secret, $counter) {
        // Decode secret from Base32
        $decoded_secret = $this->base32_decode($secret);

        // Create HMAC
        $hmac = hash_hmac('sha1', pack('N*', 0, $counter), $decoded_secret, true);

        // Extract 4 bytes from HMAC
        $offset = ord($hmac[strlen($hmac) - 1]) & 0x0F;
        $four_bytes = unpack('N', substr($hmac, $offset, 4))[1] & 0x7FFFFFFF;

        // Return 6-digit code
        return str_pad($four_bytes % 1000000, $this->code_length, '0', STR_PAD_LEFT);
    }

    /**
     * Enable 2FA for user
     * @param int $user_id
     * @param string $secret - Base32-encoded secret
     * @return bool
     */
    public function enableTwoFactor($user_id, $secret) {
        $query = "UPDATE users SET two_fa_secret = ?, two_fa_enabled = 1, two_fa_backup_codes = ? WHERE user_id = ?";
        
        $backup_codes = $this->generateBackupCodes();
        $backup_json = json_encode($backup_codes);

        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("ssi", $secret, $backup_json, $user_id);
        return $stmt->execute();
    }

    /**
     * Disable 2FA for user
     * @param int $user_id
     * @return bool
     */
    public function disableTwoFactor($user_id) {
        $query = "UPDATE users SET two_fa_enabled = 0, two_fa_secret = NULL, two_fa_backup_codes = NULL WHERE user_id = ?";
        
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("i", $user_id);
        return $stmt->execute();
    }

    /**
     * Check if user has 2FA enabled
     * @param int $user_id
     * @return bool
     */
    public function isTwoFactorEnabled($user_id) {
        $query = "SELECT two_fa_enabled FROM users WHERE user_id = ?";
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            return false;
        }

        $row = $result->fetch_assoc();
        return (bool)$row['two_fa_enabled'];
    }

    /**
     * Get user's 2FA secret
     * @param int $user_id
     * @return string|null
     */
    public function getUserSecret($user_id) {
        $query = "SELECT two_fa_secret FROM users WHERE user_id = ?";
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            return null;
        }

        $row = $result->fetch_assoc();
        return $row['two_fa_secret'];
    }

    /**
     * Generate backup codes for account recovery
     * @return array Array of 10 backup codes
     */
    private function generateBackupCodes() {
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $code = bin2hex(random_bytes(4));
            $codes[] = substr($code, 0, 8);
        }
        return $codes;
    }

    /**
     * Verify backup code and remove it if valid
     * @param int $user_id
     * @param string $code
     * @return bool
     */
    public function verifyBackupCode($user_id, $code) {
        $query = "SELECT two_fa_backup_codes FROM users WHERE user_id = ?";
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            return false;
        }

        $row = $result->fetch_assoc();
        $backup_codes = json_decode($row['two_fa_backup_codes'], true);

        // Check if code exists
        $key = array_search($code, $backup_codes);
        if ($key === false) {
            return false;
        }

        // Remove used code
        unset($backup_codes[$key]);
        $backup_json = json_encode(array_values($backup_codes));

        // Update database
        $update_query = "UPDATE users SET two_fa_backup_codes = ? WHERE user_id = ?";
        $update_stmt = $this->conn->prepare($update_query);
        if ($update_stmt) {
            $update_stmt->bind_param("si", $backup_json, $user_id);
            $update_stmt->execute();
        }

        return true;
    }

    /**
     * Get remaining backup codes (for display purposes)
     * @param int $user_id
     * @return int Number of remaining backup codes
     */
    public function getBackupCodeCount($user_id) {
        $query = "SELECT two_fa_backup_codes FROM users WHERE user_id = ?";
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            return 0;
        }

        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            return 0;
        }

        $row = $result->fetch_assoc();
        $backup_codes = json_decode($row['two_fa_backup_codes'], true);
        return is_array($backup_codes) ? count($backup_codes) : 0;
    }

    /**
     * Base32 encoding
     */
    private function base32_encode($data) {
        $base32chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bytes = array_values(unpack('C*', $data));
        $bitstring = '';

        foreach ($bytes as $byte) {
            $bitstring .= sprintf('%08b', $byte);
        }

        $base32 = '';
        for ($i = 0; $i < strlen($bitstring); $i += 5) {
            $base32 .= $base32chars[bindec(str_pad(substr($bitstring, $i, 5), 5, '0'))];
        }

        return $base32;
    }

    /**
     * Base32 decoding
     */
    private function base32_decode($data) {
        $base32chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bitstring = '';

        foreach (str_split($data) as $char) {
            $bitstring .= sprintf('%05b', strpos($base32chars, $char));
        }

        $bytes = '';
        for ($i = 0; $i < strlen($bitstring) - 7; $i += 8) {
            $bytes .= chr(bindec(substr($bitstring, $i, 8)));
        }

        return $bytes;
    }
}
?>
