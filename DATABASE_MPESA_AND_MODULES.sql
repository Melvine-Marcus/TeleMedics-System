-- TeleMedics Module Manager & M-Pesa Integration Database Tables
-- Created: 2026-03-22
-- Purpose: Track module managers and M-Pesa payment transactions

-- ============================================================================
-- 1. MODULE MANAGER ASSIGNMENTS
-- ============================================================================

CREATE TABLE IF NOT EXISTS `module_managers` (
    `manager_id` INT PRIMARY KEY AUTO_INCREMENT COMMENT 'Manager assignment ID',
    `module_name` VARCHAR(100) NOT NULL COMMENT 'Name of the module (e.g., OPD, IPD, Pharmacy)',
    `module_file` VARCHAR(100) NOT NULL COMMENT 'Module file name (e.g., opd_manager.php)',
    `admin_id` INT NOT NULL COMMENT 'Admin user ID managing this module',
    `assigned_by` INT COMMENT 'Admin who made this assignment',
    `permissions` JSON COMMENT 'Specific permissions for this module',
    `status` ENUM('active', 'inactive', 'suspended') DEFAULT 'active' COMMENT 'Assignment status',
    `assigned_date` DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT 'When the assignment was made',
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update',
    `notes` TEXT COMMENT 'Additional notes about the assignment',
    
    -- Indexes
    INDEX `idx_admin_id` (`admin_id`),
    INDEX `idx_module_name` (`module_name`),
    INDEX `idx_status` (`status`),
    
    -- Foreign keys
    FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`assigned_by`) REFERENCES `admins`(`id`) ON DELETE SET NULL,
    
    -- Ensure one admin per module
    UNIQUE KEY `unique_module_assignment` (`module_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Tracks which admin manages which module';

-- ============================================================================
-- 2. M-PESA PAYMENT GATEWAY CONFIGURATION
-- ============================================================================

CREATE TABLE IF NOT EXISTS `mpesa_config` (
    `config_id` INT PRIMARY KEY AUTO_INCREMENT COMMENT 'Configuration ID',
    `consumer_key` VARCHAR(255) NOT NULL COMMENT 'Safaricom consumer key',
    `consumer_secret` VARCHAR(255) NOT NULL COMMENT 'Safaricom consumer secret (encrypted)',
    `shortcode` VARCHAR(20) NOT NULL COMMENT 'M-Pesa business shortcode',
    `passkey` VARCHAR(255) NOT NULL COMMENT 'M-Pesa pass key (encrypted)',
    `environment` ENUM('sandbox', 'production') DEFAULT 'sandbox' COMMENT 'API environment mode',
    `business_name` VARCHAR(100) COMMENT 'Business name for receipts',
    `callback_url` VARCHAR(255) COMMENT 'Callback URL for M-Pesa responses',
    `is_active` BOOLEAN DEFAULT TRUE COMMENT 'If this configuration is active',
    `created_by` INT COMMENT 'Admin who created this configuration',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT 'Creation date',
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update',
    
    -- Foreign key
    FOREIGN KEY (`created_by`) REFERENCES `admins`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='M-Pesa API credentials and configuration';

-- ============================================================================
-- 3. M-PESA TRANSACTIONS TRACKING
-- ============================================================================

CREATE TABLE IF NOT EXISTS `mpesa_transactions` (
    `transaction_id` INT PRIMARY KEY AUTO_INCREMENT COMMENT 'Transaction ID',
    `invoice_id` INT COMMENT 'Related invoice ID',
    `phone_number` VARCHAR(20) COMMENT 'Customer phone number',
    `amount` DECIMAL(12,2) COMMENT 'Transaction amount in KES',
    `transaction_type` ENUM('stk_push', 'payment', 'refund', 'query') DEFAULT 'payment' COMMENT 'Type of transaction',
    `status` ENUM('pending', 'completed', 'failed', 'cancelled') DEFAULT 'pending' COMMENT 'Transaction status',
    `checkout_request_id` VARCHAR(100) UNIQUE COMMENT 'M-Pesa checkout request ID',
    `merchant_request_id` VARCHAR(100) COMMENT 'M-Pesa merchant request ID',
    `mpesa_receipt` VARCHAR(100) COMMENT 'M-Pesa transaction receipt number',
    `response_code` VARCHAR(20) COMMENT 'M-Pesa response code',
    `response_message` TEXT COMMENT 'M-Pesa response message',
    `response_data` JSON COMMENT 'Full M-Pesa API response',
    `error_message` TEXT COMMENT 'Error message if transaction failed',
    `retry_count` INT DEFAULT 0 COMMENT 'Number of retry attempts',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT 'Transaction initiated',
    `completed_at` DATETIME COMMENT 'Transaction completed/failed time',
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update',
    
    -- Indexes
    INDEX `idx_invoice_id` (`invoice_id`),
    INDEX `idx_phone_number` (`phone_number`),
    INDEX `idx_status` (`status`),
    INDEX `idx_created_at` (`created_at`),
    INDEX `idx_mpesa_receipt` (`mpesa_receipt`),
    
    -- Foreign key
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`invoice_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Logs all M-Pesa transactions for audit and reconciliation';

-- ============================================================================
-- 4. PAYMENT METHODS (Enhanced)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `payment_methods` (
    `method_id` INT PRIMARY KEY AUTO_INCREMENT COMMENT 'Payment method ID',
    `method_code` VARCHAR(50) UNIQUE NOT NULL COMMENT 'Unique code for method',
    `method_name` VARCHAR(100) NOT NULL COMMENT 'Display name',
    `method_type` ENUM('mobile_money', 'card', 'bank_transfer', 'cash', 'cheque', 'insurance') DEFAULT 'cash' COMMENT 'Type of payment',
    `provider` VARCHAR(100) COMMENT 'Payment provider (e.g., Safaricom for M-Pesa)',
    `description` TEXT COMMENT 'Description of the method',
    `is_active` BOOLEAN DEFAULT TRUE COMMENT 'If method is available',
    `processing_fee_percent` DECIMAL(5,2) DEFAULT 0 COMMENT 'Processing fee percentage',
    `settlement_period` INT COMMENT 'Days until settlement',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT 'Creation date',
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update',
    
    INDEX `idx_method_type` (`method_type`),
    INDEX `idx_is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Available payment methods in the system';

-- ============================================================================
-- 5. INVOICE PAYMENT RECEIPTS (Enhanced)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `payment_receipts` (
    `receipt_id` INT PRIMARY KEY AUTO_INCREMENT COMMENT 'Receipt ID',
    `invoice_id` INT NOT NULL COMMENT 'Related invoice',
    `receipt_number` VARCHAR(100) UNIQUE NOT NULL COMMENT 'Unique receipt number',
    `amount_paid` DECIMAL(15,2) NOT NULL COMMENT 'Amount paid',
    `payment_method_id` INT COMMENT 'Payment method used',
    `payment_reference` VARCHAR(100) COMMENT 'Payment reference (e.g., M-Pesa receipt)',
    `payment_status` ENUM('pending', 'successful', 'failed', 'cancelled') DEFAULT 'pending' COMMENT 'Payment status',
    `payer_name` VARCHAR(100) COMMENT 'Name of payer',
    `payer_phone` VARCHAR(20) COMMENT 'Payer contact',
    `payer_email` VARCHAR(100) COMMENT 'Payer email',
    `processed_by` INT COMMENT 'Staff member who processed',
    `notes` TEXT COMMENT 'Additional notes',
    `receipt_date` DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT 'Receipt date/time',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT 'Creation date',
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last update',
    
    -- Indexes
    INDEX `idx_invoice_id` (`invoice_id`),
    INDEX `idx_receipt_number` (`receipt_number`),
    INDEX `idx_payment_status` (`payment_status`),
    INDEX `idx_receipt_date` (`receipt_date`),
    
    -- Foreign keys
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`invoice_id`) ON DELETE CASCADE,
    FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods`(`method_id`) ON DELETE SET NULL,
    FOREIGN KEY (`processed_by`) REFERENCES `staff`(`staff_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Payment receipts for audit and reconciliation';

-- ============================================================================
-- 6. INSERT DEFAULT M-PESA PAYMENT METHOD
-- ============================================================================

INSERT INTO `payment_methods` (
    `method_code`,
    `method_name`,
    `method_type`,
    `provider`,
    `description`,
    `is_active`,
    `processing_fee_percent`,
    `settlement_period`
) VALUES 
    ('mpesa', 'M-Pesa', 'mobile_money', 'Safaricom', 'Mobile money payment via M-Pesa', TRUE, 2.5, 1),
    ('card', 'Debit/Credit Card', 'card', 'Stripe/Flutterwave', 'Card payment processing', TRUE, 3.5, 2),
    ('bank', 'Bank Transfer', 'bank_transfer', 'Local Banks', 'Direct bank transfer', TRUE, 1.0, 3),
    ('cash', 'Cash Payment', 'cash', 'Direct', 'Direct cash payment', TRUE, 0, 0),
    ('insurance', 'Insurance Claim', 'insurance', 'Insurance Providers', 'Insurance payment', TRUE, 0, 7)
ON DUPLICATE KEY UPDATE `is_active` = TRUE;

-- ============================================================================
-- 7. ASSIGN DEFAULT SUPER ADMIN TO ALL MODULES (INITIAL SETUP)
-- ============================================================================

-- This will be populated by initialization script
-- DELETE FROM module_managers;

-- Assign super admin (id=1) to all modules
-- This is done via PHP initialization script for security

/* 
Example assignment (uncomment to use):
INSERT INTO `module_managers` (
    `module_name`, 
    `module_file`, 
    `admin_id`, 
    `assigned_by`, 
    `status`, 
    `notes`
) VALUES 
    ('OPD Manager', 'opd_manager.php', 1, 1, 'active', 'Outpatient Department Manager - Primary Admin'),
    ('IPD Manager', 'ipd_manager.php', 1, 1, 'active', 'Inpatient Department Manager - Primary Admin'),
    ('Pharmacy Manager', 'pharmacy_manager.php', 1, 1, 'active', 'Pharmacy Manager - Primary Admin'),
    ('Billing Manager', 'billing_manager.php', 1, 1, 'active', 'Billing & Payment Manager - Primary Admin'),
    ('Lab Manager', 'lab_manager.php', 1, 1, 'active', 'Laboratory Manager - Primary Admin'),
    ('HR Manager', 'hr_manager.php', 1, 1, 'active', 'HR & Staff Manager - Primary Admin'),
    ('Audit & Compliance Manager', 'audit_compliance_manager.php', 1, 1, 'active', 'Audit & Compliance Manager - Primary Admin')
ON DUPLICATE KEY UPDATE 
    `admin_id` = 1,
    `status` = 'active',
    `updated_at` = NOW();
*/

