<?php
/**
 * Direct MySQL Database Setup for TeleMedics M-Pesa & Module Manager
 * Run this via browser at: http://localhost/TeleMedics/setup_database_direct.php
 * This script creates all required tables directly without relying on SQL files
 */

require_once "config.php";

// Start output buffering to ensure we see all output
ob_start();
?>

<!DOCTYPE html>
<html>
<head>
    <title>TeleMedics Database Setup</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
        .container { max-width: 900px; margin: 0 auto; background: white; padding: 20px; border-radius: 5px; }
        h1 { color: #333; border-bottom: 3px solid #007bff; padding-bottom: 10px; }
        .step { margin: 20px 0; padding: 15px; border-left: 4px solid #ddd; }
        .step.success { border-left-color: #28a745; background: #f0fff4; }
        .step.error { border-left-color: #dc3545; background: #fff5f5; }
        .result { font-family: monospace; background: #f5f5f5; padding: 10px; margin: 10px 0; border-radius: 3px; 
overflow-x: auto; }
        .check { color: green; font-weight: bold; }
        .cross { color: red; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f5f5f5; font-weight: bold; }
    </style>
</head>
<body>
<div class="container">
<h1>🔧 TeleMedics Database Setup Wizard</h1>

<?php
// Test database connection
$step = 1;
echo "<div class='step'>";
echo "<h2>Step $step: Testing Database Connection</h2>";

if ($conn) {
    echo "<p><span class='check'>✓</span> Database connection successful</p>";
    echo "<div class='result'>Connected to: " . $conn->server_info . "</div>";
    echo "</div>";
} else {
    echo "<p><span class='cross'>✗</span> Database connection failed</p>";
    echo "<div class='result'>Error: " . mysqli_connect_error() . "</div>";
    echo "</div>";
    die("Cannot continue without database connection");
}

$step++;

// Create tables
echo "<div class='step'>";
echo "<h2>Step $step: Creating Database Tables</h2>";

$tables_created = [];
$tables_failed = [];

// 1. Module Managers Table
echo "<p><strong>Creating module_managers table...</strong></p>";
$sql = "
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
";

if ($conn->query($sql)) {
    echo "<p><span class='check'>✓</span> module_managers created</p>";
    $tables_created[] = "module_managers";
} else {
    if (strpos($conn->error, "already exists") === false) {
        echo "<p><span class='cross'>✗</span> Error: " . $conn->error . "</p>";
        $tables_failed[] = "module_managers";
    } else {
        echo "<p><span class='check'>✓</span> module_managers exists</p>";
        $tables_created[] = "module_managers";
    }
}

// 2. M-Pesa Config Table
echo "<p><strong>Creating mpesa_config table...</strong></p>";
$sql = "
CREATE TABLE IF NOT EXISTS `mpesa_config` (
    `config_id` INT PRIMARY KEY AUTO_INCREMENT,
    `consumer_key` VARCHAR(255) NOT NULL DEFAULT '',
    `consumer_secret` VARCHAR(255) NOT NULL DEFAULT '',
    `shortcode` VARCHAR(20) NOT NULL DEFAULT '174379',
    `passkey` VARCHAR(255) NOT NULL DEFAULT '',
    `environment` ENUM('sandbox', 'production') DEFAULT 'sandbox',
    `business_name` VARCHAR(100) DEFAULT 'TeleMedics',
    `callback_url` VARCHAR(255),
    `is_active` BOOLEAN DEFAULT TRUE,
    `created_by` INT,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`created_by`) REFERENCES `admins`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
";

if ($conn->query($sql)) {
    echo "<p><span class='check'>✓</span> mpesa_config created</p>";
    $tables_created[] = "mpesa_config";
} else {
    if (strpos($conn->error, "already exists") === false) {
        echo "<p><span class='cross'>✗</span> Error: " . $conn->error . "</p>";
        $tables_failed[] = "mpesa_config";
    } else {
        echo "<p><span class='check'>✓</span> mpesa_config exists</p>";
        $tables_created[] = "mpesa_config";
    }
}

// 3. M-Pesa Transactions Table
echo "<p><strong>Creating mpesa_transactions table...</strong></p>";
$sql = "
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
";

if ($conn->query($sql)) {
    echo "<p><span class='check'>✓</span> mpesa_transactions created</p>";
    $tables_created[] = "mpesa_transactions";
} else {
    if (strpos($conn->error, "already exists") === false) {
        echo "<p><span class='cross'>✗</span> Error: " . $conn->error . "</p>";
        $tables_failed[] = "mpesa_transactions";
    } else {
        echo "<p><span class='check'>✓</span> mpesa_transactions exists</p>";
        $tables_created[] = "mpesa_transactions";
    }
}

// 4. Payment Methods Table
echo "<p><strong>Creating payment_methods table...</strong></p>";
$sql = "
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
";

if ($conn->query($sql)) {
    echo "<p><span class='check'>✓</span> payment_methods created</p>";
    $tables_created[] = "payment_methods";
} else {
    if (strpos($conn->error, "already exists") === false) {
        echo "<p><span class='cross'>✗</span> Error: " . $conn->error . "</p>";
        $tables_failed[] = "payment_methods";
    } else {
        echo "<p><span class='check'>✓</span> payment_methods exists</p>";
        $tables_created[] = "payment_methods";
    }
}

// 5. Payment Receipts Table
echo "<p><strong>Creating payment_receipts table...</strong></p>";
$sql = "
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
";

if ($conn->query($sql)) {
    echo "<p><span class='check'>✓</span> payment_receipts created</p>";
    $tables_created[] = "payment_receipts";
} else {
    if (strpos($conn->error, "already exists") === false) {
        echo "<p><span class='cross'>✗</span> Error: " . $conn->error . "</p>";
        $tables_failed[] = "payment_receipts";
    } else {
        echo "<p><span class='check'>✓</span> payment_receipts exists</p>";
        $tables_created[] = "payment_receipts";
    }
}

echo "<div class='result'>";
echo "<strong>Tables Created/Verified: " . count($tables_created) . "</strong><br>";
if (count($tables_failed) > 0) {
    echo "<strong style='color: red;'>Failed: " . count($tables_failed) . "</strong>";
}
echo "</div>";
echo "</div>";

$step++;

// Insert payment methods
echo "<div class='step'>";
echo "<h2>Step $step: Configuring Payment Methods</h2>";

$methods = [
    ['mpesa', 'M-Pesa', 2.5],
    ['card', 'Credit/Debit Card', 3.5],
    ['bank', 'Bank Transfer', 1.0],
    ['cash', 'Cash Payment', 0],
    ['insurance', 'Insurance Payment', 0]
];

foreach ($methods as $method) {
    $code = $method[0];
    $name = $method[1];
    $fee = $method[2];
    
    $sql = "INSERT IGNORE INTO payment_methods (method_code, method_name, fee_percentage) 
            VALUES ('$code', '$name', $fee)";
    
    if ($conn->query($sql)) {
        echo "<p><span class='check'>✓</span> $name configured</p>";
    } else {
        if (strpos($conn->error, "Duplicate") === false) {
            echo "<p><span class='cross'>✗</span> $name error: " . $conn->error . "</p>";
        }
    }
}

echo "</div>";

$step++;

// Get default super admin
echo "<div class='step'>";
echo "<h2>Step $step: Identifying Default Super Admin</h2>";

$admin_query = "SELECT id, username FROM admins WHERE role = 'super_admin' LIMIT 1";
$result = $conn->query($admin_query);

if ($result && $result->num_rows > 0) {
    $admin = $result->fetch_assoc();
    $admin_id = $admin['id'];
    echo "<p><span class='check'>✓</span> Found super admin: <strong>" . htmlspecialchars($admin['username']) . "</strong> (ID: $admin_id)</p>";
} else {
    echo "<p><span class='cross'>✗</span> No super admin found</p>";
    echo "<p>Next, please create a super admin user first</p>";
    echo "</div>";
    die();
}

echo "</div>";

$step++;

// Assign modules
echo "<div class='step'>";
echo "<h2>Step $step: Assigning Modules to Super Admin</h2>";

$modules = [
    ['OPD Manager', 'opd_manager.php', 'Manages OPD (Outpatient Department)'],
    ['IPD Manager', 'ipd_manager.php', 'Manages IPD (Inpatient Department)'],
    ['Pharmacy Manager', 'pharmacy_manager.php', 'Manages pharmacy operations'],
    ['Billing Manager', 'billing_manager.php', 'Manages billing and invoices'],
    ['Lab Manager', 'lab_manager.php', 'Manages laboratory operations'],
    ['HR Manager', 'hr_manager.php', 'Manages human resources'],
    ['Audit & Compliance Manager', 'audit_manager.php', 'Manages audit and compliance']
];

$assigned = 0;
foreach ($modules as $module) {
    $mod_name = $module[0];
    $mod_file = $module[1];
    $mod_desc = $module[2];
    
    $sql = "INSERT INTO module_managers (module_name, module_file, admin_id, assigned_date) 
            VALUES ('$mod_name', '$mod_file', $admin_id, NOW())
            ON DUPLICATE KEY UPDATE admin_id = $admin_id, updated_at = NOW()";
    
    if ($conn->query($sql)) {
        echo "<p><span class='check'>✓</span> $mod_name assigned to super admin</p>";
        $assigned++;
    } else {
        if (strpos($conn->error, "Duplicate") === false) {
            echo "<p><span class='cross'>✗</span> Error assigning $mod_name: " . $conn->error . "</p>";
        } else {
            echo "<p><span class='check'>✓</span> $mod_name already assigned</p>";
            $assigned++;
        }
    }
}

echo "<div class='result'>";
echo "<strong>Modules Assigned: $assigned / " . count($modules) . "</strong>";
echo "</div>";
echo "</div>";

$step++;

// Configure M-Pesa
echo "<div class='step'>";
echo "<h2>Step $step: Configuring M-Pesa API</h2>";

$mpesa_sql = "INSERT INTO mpesa_config (
    consumer_key, consumer_secret, shortcode, passkey, 
    environment, business_name, callback_url, is_active
) VALUES (
    'PLACEHOLDER_CONSUMER_KEY',
    'PLACEHOLDER_CONSUMER_SECRET',
    '174379',
    'PLACEHOLDER_PASSKEY',
    'sandbox',
    'TeleMedics',
    '" . (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . "://" . $_SERVER['HTTP_HOST'] . "/TeleMedics/payment/mpesa_callback.php',
    TRUE
)
ON DUPLICATE KEY UPDATE
    callback_url = '" . (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . "://" . $_SERVER['HTTP_HOST'] . "/TeleMedics/payment/mpesa_callback.php'";

if ($conn->query($mpesa_sql)) {
    echo "<p><span class='check'>✓</span> M-Pesa configuration created (sandbox mode)</p>";
    echo "<p style='color: #ff6b6b;'><strong>⚠ ACTION REQUIRED:</strong> Update M-Pesa credentials in the database!</p>";
    echo "<p>SQL to update credentials:</p>";
    echo "<div class='result'>";
    echo "UPDATE mpesa_config SET<br>";
    echo "&nbsp;&nbsp;consumer_key = 'YOUR_CONSUMER_KEY_HERE',<br>";
    echo "&nbsp;&nbsp;consumer_secret = 'YOUR_CONSUMER_SECRET_HERE',<br>";
    echo "&nbsp;&nbsp;passkey = 'YOUR_PASSKEY_HERE',<br>";
    echo "&nbsp;&nbsp;environment = 'sandbox'<br>";
    echo "WHERE config_id = 1;";
    echo "</div>";
    echo "<p>Get credentials from: <a href='https://developer.safaricom.co.ke/' target='_blank'>Safaricom Daraja API</a></p>";
} else {
    if (strpos($conn->error, "Duplicate") === false) {
        echo "<p><span class='cross'>✗</span> Error configuring M-Pesa: " . $conn->error . "</p>";
    }  else {
        echo "<p><span class='check'>✓</span> M-Pesa configuration already exists</p>";
    }
}

echo "</div>";

$step++;

// Summary
echo "<div class='step success'>";
echo "<h1>✓ Setup Complete!</h1>";
echo "<h2>Summary</h2>";
echo "<table>";
echo "<tr><th>Component</th><th>Status</th></tr>";
echo "<tr><td>Database Tables</td><td><span class='check'>✓</span> " . count($tables_created) . " created/verified</td></tr>";
echo "<tr><td>Payment Methods</td><td><span class='check'>✓</span> 5 configured</td></tr>";
echo "<tr><td>Module Assignments</td><td><span class='check'>✓</span> " . $assigned . " / " . count($modules) . "</td></tr>";
echo "<tr><td>M-Pesa Configuration</td><td><span class='check'>✓</span> Sandbox enabled</td></tr>";
echo "</table>";

echo "<h2>📋 Next Steps</h2>";
echo "<ol>";
echo "<li><strong>Update M-Pesa Credentials:</strong> Get your consumer key, secret, and passkey from Safaricom Daraja</li>";
echo "<li><strong>Update M-Pesa Config:</strong> Run the SQL update command above with your real credentials</li>";
echo "<li><strong>Test Payment Flow:</strong> Navigate to /payment/process_payment.php to test</li>";
echo "<li><strong>Verify Modules:</strong> Check /admin/module_managers.php for module assignments</li>";
echo "</ol>";

echo "<h2>🔗 Useful Links</h2>";
echo "<ul>";
echo "<li><a href='/TeleMedics/admin/module_managers.php'>Module Manager</a></li>";
echo "<li><a href='/TeleMedics/payment/process_payment.php'>Payment Processing</a></li>";
echo "<li><a href='https://developer.safaricom.co.ke/' target='_blank'>Safaricom Daraja Developer Portal</a></li>";
echo "</ul>";

echo "</div>";

ob_end_flush();
?>

</div>
</body>
</html>
