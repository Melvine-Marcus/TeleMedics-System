<?php
/**
 * Module Manager & M-Pesa Initialization Script
 * Assigns default super admin to all modules and configures M-Pesa
 * Run this script once during system setup: /initialize_modules_and_mpesa.php
 */

require_once "config.php";
require_once "admin_helpers.php";

// Check if running from CLI or from admin
if (php_sapi_name() !== 'cli') {
    if (!isset($_SESSION['admin_id'])) {
        header("Location: admin/login.php");
        exit;
    }
    
    if ($_SESSION['admin_role'] !== 'super_admin') {
        die("ERROR: Only Super Admin can run this initialization.");
    }
}

echo "\n" . str_repeat("=", 80) . "\n";
echo "TeleMedics Module Manager & M-Pesa Initialization\n";
echo str_repeat("=", 80) . "\n\n";

// ========================================================================
// STEP 1: Create tables - Execute SQL file directly
// ========================================================================

echo "[STEP 1] Creating database tables...\n";

$table_count = 0;
$tables = [
    'module_managers' => "
        CREATE TABLE IF NOT EXISTS `module_managers` (
            `manager_id` INT PRIMARY KEY AUTO_INCREMENT,
            `module_name` VARCHAR(100) NOT NULL UNIQUE,
            `module_file` VARCHAR(100),
            `admin_id` INT NOT NULL,
            `assigned_by` INT,
            `permissions` JSON,
            `status` ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
            `assigned_date` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            `notes` TEXT,
            INDEX `idx_admin_id` (`admin_id`),
            INDEX `idx_module_name` (`module_name`),
            INDEX `idx_status` (`status`),
            FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`) ON DELETE CASCADE,
            FOREIGN KEY (`assigned_by`) REFERENCES `admins`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ",
    'mpesa_config' => "
        CREATE TABLE IF NOT EXISTS `mpesa_config` (
            `config_id` INT PRIMARY KEY AUTO_INCREMENT,
            `consumer_key` VARCHAR(255) NOT NULL,
            `consumer_secret` VARCHAR(255) NOT NULL,
            `shortcode` VARCHAR(20) NOT NULL DEFAULT '174379',
            `passkey` VARCHAR(255) NOT NULL,
            `environment` ENUM('sandbox', 'production') DEFAULT 'sandbox',
            `business_name` VARCHAR(100) DEFAULT 'TeleMedics',
            `callback_url` VARCHAR(255),
            `is_active` BOOLEAN DEFAULT TRUE,
            `created_by` INT,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (`created_by`) REFERENCES `admins`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ",
    'mpesa_transactions' => "
        CREATE TABLE IF NOT EXISTS `mpesa_transactions` (
            `transaction_id` INT PRIMARY KEY AUTO_INCREMENT,
            `invoice_id` INT,
            `phone_number` VARCHAR(20),
            `amount` DECIMAL(12,2),
            `transaction_type` ENUM('stk_push', 'payment', 'refund', 'query') DEFAULT 'payment',
            `status` ENUM('pending', 'completed', 'failed', 'cancelled') DEFAULT 'pending',
            `checkout_request_id` VARCHAR(100) UNIQUE,
            `merchant_request_id` VARCHAR(100),
            `mpesa_receipt` VARCHAR(100),
            `response_code` VARCHAR(20),
            `response_message` TEXT,
            `response_data` JSON,
            `error_message` TEXT,
            `retry_count` INT DEFAULT 0,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `completed_at` DATETIME,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_invoice_id` (`invoice_id`),
            INDEX `idx_phone_number` (`phone_number`),
            INDEX `idx_status` (`status`),
            INDEX `idx_created_at` (`created_at`),
            INDEX `idx_mpesa_receipt` (`mpesa_receipt`),
            FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`invoice_id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ",
    'payment_methods' => "
        CREATE TABLE IF NOT EXISTS `payment_methods` (
            `method_id` INT PRIMARY KEY AUTO_INCREMENT,
            `method_code` VARCHAR(50) UNIQUE NOT NULL,
            `method_name` VARCHAR(100) NOT NULL,
            `description` TEXT,
            `is_active` BOOLEAN DEFAULT TRUE,
            `fee_percentage` DECIMAL(5,2) DEFAULT 0,
            `requires_verification` BOOLEAN DEFAULT FALSE,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ",
    'payment_receipts' => "
        CREATE TABLE IF NOT EXISTS `payment_receipts` (
            `receipt_id` INT PRIMARY KEY AUTO_INCREMENT,
            `invoice_id` INT,
            `transaction_id` INT,
            `payment_method_id` INT,
            `amount` DECIMAL(12,2),
            `received_by` INT,
            `payer_name` VARCHAR(100),
            `payer_phone` VARCHAR(20),
            `mpesa_ref` VARCHAR(100),
            `receipt_notes` TEXT,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_invoice_id` (`invoice_id`),
            INDEX `idx_transaction_id` (`transaction_id`),
            FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`invoice_id`) ON DELETE SET NULL,
            FOREIGN KEY (`transaction_id`) REFERENCES `mpesa_transactions`(`transaction_id`) ON DELETE SET NULL,
            FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods`(`method_id`) ON DELETE SET NULL,
            FOREIGN KEY (`received_by`) REFERENCES `admins`(`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    "
];

try {
    foreach ($tables as $table_name => $sql) {
        if ($conn->query($sql)) {
            $table_count++;
            echo "  ✓ $table_name created/exists\n";
        } else {
            if (strpos($conn->error, 'already exists') === false) {
                echo "  ⚠ $table_name: " . $conn->error . "\n";
            } else {
                $table_count++;
            }
        }
    }
    
    // Insert payment methods
    $conn->query("INSERT IGNORE INTO payment_methods (method_code, method_name, fee_percentage) 
                  VALUES 
                  ('mpesa', 'M-Pesa', 2.5),
                  ('card', 'Credit/Debit Card', 3.5),
                  ('bank', 'Bank Transfer', 1.0),
                  ('cash', 'Cash Payment', 0),
                  ('insurance', 'Insurance', 0)");
    
    echo "✓ Step 1 complete - $table_count tables created/verified\n\n";
    
} catch (Exception $e) {
    echo "✗ Error creating tables: " . $e->getMessage() . "\n\n";
}

// ========================================================================
// STEP 2: Get default super admin
// ========================================================================

echo "[STEP 2] Identifying default super admin...\n";

try {
    $admin_query = "SELECT id, first_name, last_name, email FROM admins WHERE role = 'super_admin' LIMIT 1";
    $result = $conn->query($admin_query);
    
    if ($result->num_rows === 0) {
        // Try to get from users table
        $user_query = "SELECT id FROM users WHERE username = 'admin' LIMIT 1";
        $user_result = $conn->query($user_query);
        
        if ($user_result->num_rows === 0) {
            die("✗ No super admin found in system. Please create admin account first.\n");
        }
        
        $user = $user_result->fetch_assoc();
        $admin_id = $user['id'];
        echo "  ⚠ Using default user ID: $admin_id\n";
    } else {
        $admin = $result->fetch_assoc();
        $admin_id = $admin['id'];
        echo "  ✓ Found super admin: {$admin['first_name']} {$admin['last_name']} ({$admin['email']})\n";
        echo "  ✓ Admin ID: $admin_id\n";
    }
    
    echo "✓ Step 2 complete\n\n";
    
} catch (Exception $e) {
    die("✗ Error finding admin: " . $e->getMessage());
}

// ========================================================================
// STEP 3: Assign modules to super admin
// ========================================================================

echo "[STEP 3] Assigning modules to super admin...\n";

$modules = [
    ['name' => 'OPD Manager', 'file' => 'opd_manager.php'],
    ['name' => 'IPD Manager', 'file' => 'ipd_manager.php'],
    ['name' => 'Pharmacy Manager', 'file' => 'pharmacy_manager.php'],
    ['name' => 'Billing Manager', 'file' => 'billing_manager.php'],
    ['name' => 'Lab Manager', 'file' => 'lab_manager.php'],
    ['name' => 'HR Manager', 'file' => 'hr_manager.php'],
    ['name' => 'Audit & Compliance Manager', 'file' => 'audit_compliance_manager.php']
];

$assigned_count = 0;

foreach ($modules as $module) {
    try {
        // Check if already assigned
        $check_query = "SELECT manager_id FROM module_managers WHERE module_name = ?";
        $check_stmt = $conn->prepare($check_query);
        $check_stmt->bind_param('s', $module['name']);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            // Update existing assignment
            $update_query = "UPDATE module_managers SET admin_id = ?, status = 'active', updated_at = NOW() WHERE module_name = ?";
            $update_stmt = $conn->prepare($update_query);
            $update_stmt->bind_param('is', $admin_id, $module['name']);
            
            if ($update_stmt->execute()) {
                echo "  ✓ {$module['name']} - updated\n";
                $assigned_count++;
            }
        } else {
            // Insert new assignment
            $insert_query = "INSERT INTO module_managers (module_name, module_file, admin_id, assigned_by, status, notes) 
                           VALUES (?, ?, ?, ?, 'active', 'Default assignment to primary admin')";
            $insert_stmt = $conn->prepare($insert_query);
            $insert_stmt->bind_param('ssii', $module['name'], $module['file'], $admin_id, $admin_id);
            
            if ($insert_stmt->execute()) {
                echo "  ✓ {$module['name']} - assigned\n";
                $assigned_count++;
            }
        }
    } catch (Exception $e) {
        echo "  ✗ {$module['name']} - error: " . $e->getMessage() . "\n";
    }
}

echo "✓ Step 3 complete - $assigned_count modules assigned\n\n";

// ========================================================================
// STEP 4: Configure M-Pesa (Sandbox defaults)
// ========================================================================

echo "[STEP 4] Configuring M-Pesa API...\n";

try {
    // Check if config already exists
    $check_query = "SELECT config_id FROM mpesa_config WHERE is_active = TRUE";
    $result = $conn->query($check_query);
    
    if ($result->num_rows > 0) {
        echo "  ℹ M-Pesa configuration already exists\n";
        echo "  → To reconfigure, run: UPDATE mpesa_config SET is_active = FALSE;\n";
    } else {
        // Use sandbox credentials (dummy for testing)
        $consumer_key = 'jTQW9jOvxZKy1JIGZD8sR6pC5J1h4bJ4K9L5mN2oP3q';
        $consumer_secret = 'password123456789'; 
        $shortcode = '174379'; // Sandbox shortcode
        $passkey = 'bfb279f9aa9bdbcf158e97dd1a503b00a0037d6a1f1' . time();
        
        $insert_query = "INSERT INTO mpesa_config (
            consumer_key, consumer_secret, shortcode, passkey, 
            environment, business_name, is_active, created_by
        ) VALUES (?, ?, ?, ?, 'sandbox', 'TeleMedics Healthcare', TRUE, ?)";
        
        $insert_stmt = $conn->prepare($insert_query);
        $insert_stmt->bind_param('ssssi', $consumer_key, $consumer_secret, $shortcode, $passkey, $admin_id);
        
        if ($insert_stmt->execute()) {
            echo "  ✓ M-Pesa configured (Sandbox mode)\n";
            echo "  ℹ Remember to update credentials in production\n";
            
            // Log the action
            logAdminAction($conn, $admin_id, 'Configured M-Pesa API', 'mpesa_config', 0, 
                         null, ['environment' => 'sandbox'], 'M-Pesa configuration initialized', 'success');
        } else {
            throw new Exception($conn->error);
        }
    }
    
    echo "✓ Step 4 complete\n\n";
    
} catch (Exception $e) {
    echo "✗ Error configuring M-Pesa: " . $e->getMessage() . "\n";
}

// ========================================================================
// STEP 5: Create admin log entries
// ========================================================================

echo "[STEP 5] Recording initialization actions...\n";

try {
    $description = "System initialization: Modules assigned to super admin, M-Pesa configured";
    logAdminAction($conn, $admin_id, 'System Initialization', 'system_setup', 0,
                 null, ['modules' => count($modules), 'mpesa' => true],
                 $description, 'success');
    
    echo "  ✓ Admin actions logged\n";
    echo "✓ Step 5 complete\n\n";
    
} catch (Exception $e) {
    echo "⚠ Warning logging to admin log: " . $e->getMessage() . "\n";
}

// ========================================================================
// FINAL SUMMARY
// ========================================================================

echo str_repeat("=", 80) . "\n";
echo "✓ INITIALIZATION COMPLETE\n";
echo str_repeat("=", 80) . "\n\n";

echo "Summary:\n";
echo "  • Default Super Admin ID: $admin_id\n";
echo "  • Modules Assigned: $assigned_count\n";
echo "  • M-Pesa Environment: Sandbox\n";
echo "  • Payment Methods Configured: 5\n\n";

echo "Next Steps:\n";
echo "  1. Verify module assignment: /admin/module_managers.php\n";
echo "  2. Configure M-Pesa credentials: /admin/payment_settings.php\n";
echo "  3. Test M-Pesa integration: /payment/test_mpesa.php\n"; 
echo "  4. Setup payment processing: /payment/configure_payments.php\n\n";

echo "Documentation:\n";
echo "  • M-Pesa Integration: /payment/MPESA_INTEGRATION.md\n";
echo "  • Module Manager Guide: /admin/MODULE_MANAGER_GUIDE.md\n";
echo "  • Payment System: /payment/PAYMENT_SYSTEM.md\n\n";

if (php_sapi_name() !== 'cli') {
    echo "<div class='alert alert-success'>\n";
    echo "  <strong>✓ Initialization Complete!</strong>\n";
    echo "  <p>Modules have been assigned to the default super admin.</p>\n";
    echo "  <p>M-Pesa payment system is configured and ready for setup.</p>\n";
    echo "</div>\n";
}

echo str_repeat("=", 80) . "\n\n";

?>
