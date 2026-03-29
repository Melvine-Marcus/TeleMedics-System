-- TeleMedics Admins Table Setup
-- Creates a dedicated admins table and adds default admin account
-- Date: March 20, 2026

-- ============================================================
-- CREATE ADMINS TABLE
-- ============================================================

CREATE TABLE IF NOT EXISTS `admins` (
    `id` INT AUTO_INCREMENT PRIMARY KEY COMMENT 'Admin ID',
    `user_id` INT UNIQUE NOT NULL COMMENT 'Foreign key to users table',
    `first_name` VARCHAR(100) NOT NULL COMMENT 'Admin first name',
    `last_name` VARCHAR(100) NOT NULL COMMENT 'Admin last name',
    `email` VARCHAR(100) UNIQUE NOT NULL COMMENT 'Admin email address',
    `phone` VARCHAR(20) COMMENT 'Admin phone number',
    `username` VARCHAR(100) UNIQUE COMMENT 'Admin username',
    `password` VARCHAR(255) NOT NULL COMMENT 'BCrypt hashed password',
    `role` ENUM('super_admin', 'admin', 'moderator') DEFAULT 'admin' COMMENT 'Admin privilege level',
    `permissions` JSON COMMENT 'JSON array of specific permissions',
    `department` VARCHAR(100) COMMENT 'Admin department/section',
    `status` ENUM('active', 'inactive', 'suspended') DEFAULT 'active' COMMENT 'Admin account status',
    `last_login` TIMESTAMP NULL COMMENT 'Last login timestamp',
    `login_attempts` INT DEFAULT 0 COMMENT 'Failed login attempts counter',
    `is_notifications_enabled` BOOLEAN DEFAULT TRUE COMMENT 'Email notifications enabled',
    `is_two_fa_enabled` BOOLEAN DEFAULT FALSE COMMENT 'Two-factor authentication enabled',
    `two_fa_secret` VARCHAR(255) COMMENT 'Two-factor authentication secret',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Account creation date',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update date',
    `notes` TEXT COMMENT 'Internal notes about the admin',
    
    -- Indexes for performance
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_email` (`email`),
    INDEX `idx_username` (`username`),
    INDEX `idx_status` (`status`),
    INDEX `idx_role` (`role`),
    INDEX `idx_created_at` (`created_at`),
    
    -- Foreign key constraint
    CONSTRAINT `fk_admins_users` 
        FOREIGN KEY (`user_id`) 
        REFERENCES `users`(`id`) 
        ON DELETE CASCADE 
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Admin accounts with extended privileges and settings';

-- ============================================================
-- INSERT DEFAULT ADMIN ACCOUNT
-- ============================================================

-- First, ensure the user exists in the users table
-- User already exists with id=4, email=makokhanmelvin04@gmail.com
-- Skipping user insertion as it already exists

-- Then, add to admins table
INSERT INTO `admins` (
    `user_id`,
    `first_name`,
    `last_name`,
    `email`,
    `phone`,
    `username`,
    `password`,
    `role`,
    `department`,
    `status`,
    `is_notifications_enabled`,
    `is_two_fa_enabled`,
    `notes`
) VALUES (
    4,
    'Marcus',
    'M',
    'makokhanmelvin04@gmail.com',
    '0795207374',
    'MarcusM',
    '$2y$10$h2GTCX3w7PBg7FZYL4K0Ue4jEA7l0aVNfN.kS9.oqK9g.F0eOBCCK',
    'super_admin',
    'System Administration',
    'active',
    TRUE,
    FALSE,
    'Default system administrator account created on 2026-03-20'
) ON DUPLICATE KEY UPDATE
    `status` = 'active',
    `role` = 'super_admin',
    `updated_at` = NOW();

-- ============================================================
-- CREATE ADMIN LOGS TABLE (OPTIONAL BUT RECOMMENDED)
-- ============================================================

CREATE TABLE IF NOT EXISTS `admin_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY COMMENT 'Log ID',
    `admin_id` INT NOT NULL COMMENT 'Admin who performed the action',
    `action` VARCHAR(255) NOT NULL COMMENT 'Action performed (e.g., user_created, settings_changed)',
    `entity_type` VARCHAR(100) COMMENT 'Type of entity affected (user, appointment, etc.)',
    `entity_id` INT COMMENT 'ID of the entity affected',
    `old_values` JSON COMMENT 'Old values before change',
    `new_values` JSON COMMENT 'New values after change',
    `ip_address` VARCHAR(45) COMMENT 'IP address of the admin',
    `user_agent` VARCHAR(500) COMMENT 'Browser user agent string',
    `description` TEXT COMMENT 'Detailed description of the action',
    `status` ENUM('success', 'failed') DEFAULT 'success' COMMENT 'Action status',
    `error_message` TEXT COMMENT 'Error message if status is failed',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    -- Indexes
    INDEX `idx_admin_id` (`admin_id`),
    INDEX `idx_action` (`action`),
    INDEX `idx_created_at` (`created_at`),
    INDEX `idx_entity` (`entity_type`, `entity_id`),
    
    -- Foreign key
    CONSTRAINT `fk_admin_logs_admins` 
        FOREIGN KEY (`admin_id`) 
        REFERENCES `admins`(`id`) 
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Log of all administrative actions for auditing';

-- ============================================================
-- CREATE ADMIN SESSIONS TABLE (OPTIONAL)
-- ============================================================

CREATE TABLE IF NOT EXISTS `admin_sessions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY COMMENT 'Session ID',
    `admin_id` INT NOT NULL COMMENT 'Admin user ID',
    `session_token` VARCHAR(255) UNIQUE NOT NULL COMMENT 'Session token',
    `ip_address` VARCHAR(45) NOT NULL COMMENT 'IP address',
    `user_agent` VARCHAR(500) COMMENT 'Browser user agent',
    `is_active` BOOLEAN DEFAULT TRUE COMMENT 'Session is active',
    `logged_in_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT 'Login timestamp',
    `last_activity` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last activity timestamp',
    `expires_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Session expiration time (24 hours)',
    
    -- Indexes
    INDEX `idx_admin_id` (`admin_id`),
    INDEX `idx_session_token` (`session_token`),
    INDEX `idx_is_active` (`is_active`),
    
    -- Foreign key
    CONSTRAINT `fk_admin_sessions_admins` 
        FOREIGN KEY (`admin_id`) 
        REFERENCES `admins`(`id`) 
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Admin session management for enhanced security';

-- ============================================================
-- VERIFICATION QUERIES (Run these to verify setup)
-- ============================================================

-- Check if admin user exists in users table
-- SELECT * FROM users WHERE email = 'makokhanmelvin04@gmail.com' AND role = 'admin';

-- Check if admin exists in admins table
-- SELECT * FROM admins WHERE email = 'makokhanmelvin04@gmail.com';

-- Count total admins
-- SELECT COUNT(*) as total_admins FROM admins WHERE status = 'active';

-- List all super_admins
-- SELECT id, first_name, last_name, email, role, status, created_at FROM admins WHERE role = 'super_admin';

-- ============================================================
-- COMPLETION NOTES
-- ============================================================
-- 
-- Admin Account Created:
-- - Email: makokhanmelvin04@gmail.com
-- - Username: MarcusM
-- - Phone: 0795207374
-- - Password: M@eng2026 (pre-hashed with bcrypt)
-- - Role: super_admin
-- - Status: active
--
-- Three tables created:
-- 1. admins - Main admin user accounts with extended fields
-- 2. admin_logs - Audit trail of all admin actions
-- 3. admin_sessions - Session management for admin security
--
-- The default admin account is ready to use immediately after running this script.
-- Login at: http://localhost/TeleMedics/admin/login.php
-- Username: MarcusM or makokhanmelvin04@gmail.com
-- Password: M@eng2026
--
-- Password hash: $2y$10$h2GTCX3w7PBg7FZYL4K0Ue4jEA7l0aVNfN.kS9.oqK9g.F0eOBCCK
-- This is bcrypt hash of: M@eng2026
