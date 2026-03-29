-- TeleMedics Database Migration
-- Add additional tables and columns for new features

-- Add 2FA columns to users table if they don't exist
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `two_fa_enabled` BOOLEAN DEFAULT FALSE;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `two_fa_secret` VARCHAR(255);
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `two_fa_backup_codes` JSON;

-- Add username column if it doesn't exist
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `username` VARCHAR(100) UNIQUE;

-- Create email_queue table if it doesn't exist
CREATE TABLE IF NOT EXISTS `email_queue` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `recipient_email` VARCHAR(100) NOT NULL,
    `recipient_id` INT,
    `subject` VARCHAR(255) NOT NULL,
    `body` LONGTEXT NOT NULL,
    `type` ENUM('appointment_reminder', 'appointment_confirmation', 'prescription_ready', 'appointment_notification', 'custom') DEFAULT 'custom',
    `status` ENUM('pending', 'sent', 'failed') DEFAULT 'pending',
    `attempts` INT DEFAULT 0,
    `last_attempt` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`recipient_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `status_idx` (`status`),
    INDEX `type_idx` (`type`),
    INDEX `date_idx` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Update login_attempts table with new columns
ALTER TABLE `login_attempts` MODIFY COLUMN `id` INT AUTO_INCREMENT PRIMARY KEY;
ALTER TABLE `login_attempts` ADD COLUMN IF NOT EXISTS `action` VARCHAR(50) DEFAULT 'login';
ALTER TABLE `login_attempts` ADD COLUMN IF NOT EXISTS `identifier` VARCHAR(100);
ALTER TABLE `login_attempts` ADD COLUMN IF NOT EXISTS `success` BOOLEAN DEFAULT FALSE;

-- Add indexes to login_attempts
CREATE INDEX IF NOT EXISTS `action_idx` ON `login_attempts` (`action`);
CREATE INDEX IF NOT EXISTS `identifier_idx` ON `login_attempts` (`identifier`);
CREATE INDEX IF NOT EXISTS `success_idx` ON `login_attempts` (`success`);

-- Create blocked_ips table for rate limiting
CREATE TABLE IF NOT EXISTS `blocked_ips` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `ip_address` VARCHAR(45) UNIQUE NOT NULL,
    `reason` VARCHAR(255),
    `blocked_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `unblocked_at` TIMESTAMP NULL,
    INDEX `ip_idx` (`ip_address`),
    INDEX `blocked_idx` (`blocked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create API tokens table for API authentication
CREATE TABLE IF NOT EXISTS `api_tokens` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `token` VARCHAR(255) UNIQUE NOT NULL,
    `token_hash` VARCHAR(255) UNIQUE NOT NULL,
    `name` VARCHAR(100),
    `description` TEXT,
    `scope` JSON,
    `last_used` TIMESTAMP NULL,
    `expires_at` TIMESTAMP NULL,
    `is_active` BOOLEAN DEFAULT TRUE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `user_idx` (`user_id`),
    INDEX `token_idx` (`token_hash`),
    INDEX `active_idx` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create password reset tokens table
CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `token_hash` VARCHAR(255) UNIQUE NOT NULL,
    `expires_at` TIMESTAMP NOT NULL,
    `used_at` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `user_idx` (`user_id`),
    INDEX `expires_idx` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create audit log table for comprehensive logging
CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT,
    `table_name` VARCHAR(100),
    `action` VARCHAR(50),
    `record_id` INT,
    `old_values` JSON,
    `new_values` JSON,
    `ip_address` VARCHAR(45),
    `user_agent` VARCHAR(500),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `user_idx` (`user_id`),
    INDEX `table_idx` (`table_name`),
    INDEX `action_idx` (`action`),
    INDEX `date_idx` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create session management table
CREATE TABLE IF NOT EXISTS `sessions` (
    `id` VARCHAR(128) PRIMARY KEY,
    `user_id` INT,
    `ip_address` VARCHAR(45),
    `user_agent` VARCHAR(500),
    `data` LONGTEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `last_activity` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `expires_at` TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `user_idx` (`user_id`),
    INDEX `expires_idx` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create notification preferences table
CREATE TABLE IF NOT EXISTS `notification_preferences` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL UNIQUE,
    `enable_email` BOOLEAN DEFAULT TRUE,
    `enable_sms` BOOLEAN DEFAULT FALSE,
    `enable_push` BOOLEAN DEFAULT TRUE,
    `appointment_confirmation` BOOLEAN DEFAULT TRUE,
    `appointment_reminder_24h` BOOLEAN DEFAULT TRUE,
    `appointment_reminder_1h` BOOLEAN DEFAULT TRUE,
    `prescription_notification` BOOLEAN DEFAULT TRUE,
    `record_update_notification` BOOLEAN DEFAULT TRUE,
    `system_announcement` BOOLEAN DEFAULT TRUE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create appointment reminders table
CREATE TABLE IF NOT EXISTS `appointment_reminders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `appointment_id` INT NOT NULL,
    `reminder_type` ENUM('24h', '1h', 'custom') DEFAULT '24h',
    `reminder_time` DATETIME NOT NULL,
    `is_sent` BOOLEAN DEFAULT FALSE,
    `sent_at` TIMESTAMP NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`appointment_id`) REFERENCES `appointments`(`id`) ON DELETE CASCADE,
    INDEX `sent_idx` (`is_sent`),
    INDEX `time_idx` (`reminder_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add indexes for performance
CREATE INDEX IF NOT EXISTS `last_login_idx` ON `users` (`last_login`);
CREATE INDEX IF NOT EXISTS `appointment_status_date_idx` ON `appointments` (`status`, `appointment_date`);
CREATE INDEX IF NOT EXISTS `record_patient_date_idx` ON `medical_records` (`patient_id`, `record_date`);

-- Sample appointment reminders for existing appointments
INSERT INTO `appointment_reminders` (`appointment_id`, `reminder_type`, `reminder_time`, `is_sent`)
SELECT a.id, '24h', DATE_SUB(a.appointment_date, INTERVAL 24 HOUR), 0
FROM appointments a
WHERE a.appointment_date > NOW() AND DATE_SUB(a.appointment_date, INTERVAL 24 HOUR) > NOW()
ON DUPLICATE KEY UPDATE reminder_time = reminder_time;

INSERT INTO `appointment_reminders` (`appointment_id`, `reminder_type`, `reminder_time`, `is_sent`)
SELECT a.id, '1h', DATE_SUB(a.appointment_date, INTERVAL 1 HOUR), 0
FROM appointments a
WHERE a.appointment_date > NOW() AND DATE_SUB(a.appointment_date, INTERVAL 1 HOUR) > NOW()
ON DUPLICATE KEY UPDATE reminder_time = reminder_time;

-- Verification queries
-- SELECT * FROM users WHERE two_fa_enabled = 1; -- See 2FA users
-- SELECT * FROM email_queue WHERE status = 'pending'; -- See pending emails
-- SELECT * FROM login_attempts WHERE attempted_at > DATE_SUB(NOW(), INTERVAL 1 HOUR); -- Recent attempts
-- SELECT * FROM blocked_ips; -- See blocked IPs
