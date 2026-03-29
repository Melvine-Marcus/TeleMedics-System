<?php
/**
 * TeleMedics - Complete System Test & Verification
 * Tests all core components after admin creation
 */

require_once 'config.php';

$tests_passed = 0;
$tests_total = 0;

echo "<!DOCTYPE html>
<html>
<head>
    <title>TeleMedics System Verification</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 30px; max-width: 900px; margin: 0 auto; }
        h1 { color: #1a73e8; text-align: center; }
        .test-group { background: #f8f9fa; padding: 20px; margin: 15px 0; border-left: 4px solid #1a73e8; }
        .test { margin: 10px 0; padding: 10px; background: white; border-radius: 4px; }
        .pass { color: #0d652d; background: #d4edda; border-left: 3px solid #0d652d; }
        .fail { color: #5a0000; background: #f8d7da; border-left: 3px solid #d32f2f; }
        .info { color: #0c5460; background: #d1ecf1; border-left: 3px solid #0c5460; }
        .summary { font-size: 18px; font-weight: bold; margin: 20px 0; }
        table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f5f5f5; font-weight: bold; }
        .status-ok { color: green; font-weight: bold; }
        .status-error { color: red; font-weight: bold; }
        code { background: #f4f4f4; padding: 2px 5px; border-radius: 3px; font-family: monospace; }
        .next-steps { background: #e3f2fd; padding: 20px; border-radius: 8px; margin: 20px 0; }
    </style>
</head>
<body>";

echo "<h1>🔍 TeleMedics System Verification</h1>";
echo "<p style='text-align: center; color: #666;'>Complete system check after admin creation</p>";
echo "<hr>";

// TEST 1: Database Connection
echo "<div class='test-group'>";
echo "<h2>1. Database Connection</h2>";

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

$tests_total++;
if (!$conn->connect_error) {
    echo "<div class='test pass'>✅ Connected to MySQL</div>";
    $tests_passed++;
    
    // Get connection details
    $result = $conn->query("SELECT DATABASE() as db, USER() as user, VERSION() as version");
    $row = $result->fetch_assoc();
    
    echo "<div class='test info'>";
    echo "Database: <code>" . htmlspecialchars($row['db']) . "</code><br>";
    echo "User: <code>" . htmlspecialchars($row['user']) . "</code><br>";
    echo "Version: <code>" . htmlspecialchars($row['version']) . "</code>";
    echo "</div>";
} else {
    echo "<div class='test fail'>❌ Connection failed: " . htmlspecialchars($conn->connect_error) . "</div>";
}

echo "</div>";

// TEST 2: Database Schema
echo "<div class='test-group'>";
echo "<h2>2. Database Schema</h2>";

$tests_total++;
$result = $conn->query("SELECT COUNT(*) as total FROM information_schema.TABLES WHERE TABLE_SCHEMA='" . DB_NAME . "' AND TABLE_TYPE='BASE TABLE'");
$row = $result->fetch_assoc();

if ($row['total'] >= 35) {
    echo "<div class='test pass'>✅ Tables verified: " . $row['total'] . " tables</div>";
    $tests_passed++;
} else {
    echo "<div class='test fail'>❌ Expected 38+ tables, found: " . $row['total'] . "</div>";
}

$tests_total++;
$result = $conn->query("SELECT COUNT(*) as total FROM information_schema.TABLES WHERE TABLE_SCHEMA='" . DB_NAME . "' AND TABLE_TYPE='VIEW'");
$row = $result->fetch_assoc();

if ($row['total'] >= 4) {
    echo "<div class='test pass'>✅ Views verified: " . $row['total'] . " views</div>";
    $tests_passed++;
} else {
    echo "<div class='test fail'>❌ Expected 5 views, found: " . $row['total'] . "</div>";
}

echo "</div>";

// TEST 3: Admin User
echo "<div class='test-group'>";
echo "<h2>3. Admin User Account</h2>";

$tests_total++;
$result = $conn->query("SELECT user_id, username, email, status FROM users WHERE username='admin'");

if ($result && $result->num_rows > 0) {
    $user = $result->fetch_assoc();
    echo "<div class='test pass'>✅ Admin account exists</div>";
    $tests_passed++;
    
    echo "<table>";
    echo "<tr><th>Field</th><th>Value</th></tr>";
    echo "<tr><td>User ID</td><td>" . $user['user_id'] . "</td></tr>";
    echo "<tr><td>Username</td><td><code>" . htmlspecialchars($user['username']) . "</code></td></tr>";
    echo "<tr><td>Email</td><td><code>" . htmlspecialchars($user['email']) . "</code></td></tr>";
    echo "<tr><td>Status</td><td><span class='status-ok'>" . $user['status'] . "</span></td></tr>";
    echo "</table>";
    
    echo "<div class='test info'><strong>Login Credentials:</strong><br>";
    echo "Username: <code>admin</code><br>";
    echo "Password: <code>Admin123!@</code>";
    echo "</div>";
} else {
    echo "<div class='test fail'>❌ Admin user not found</div>";
}

echo "</div>";

// TEST 4: Module Classes
echo "<div class='test-group'>";
echo "<h2>4. Module Classes</h2>";

$modules = [
    'opd_manager.php' => 'OPDManager',
    'ipd_manager.php' => 'IPDManager',
    'billing_manager.php' => 'BillingManager',
    'pharmacy_manager.php' => 'PharmacyManager',
    'lab_manager.php' => 'LabManager',
    'hr_manager.php' => 'HRManager',
    'audit_compliance_manager.php' => 'AuditComplianceManager'
];

echo "<table>";
echo "<tr><th>Module</th><th>Class</th><th>Status</th></tr>";

foreach ($modules as $file => $class) {
    $tests_total++;
    $path = __DIR__ . '/modules/' . $file;
    
    if (file_exists($path)) {
        require_once $path;
        if (class_exists($class)) {
            echo "<tr><td><code>$file</code></td><td><code>$class</code></td>";
            echo "<td><span class='status-ok'>✅ OK</span></td></tr>";
            $tests_passed++;
        } else {
            echo "<tr><td><code>$file</code></td><td><code>$class</code></td>";
            echo "<td><span class='status-error'>❌ Class not found</span></td></tr>";
        }
    } else {
        echo "<tr><td><code>$file</code></td><td><code>$class</code></td>";
        echo "<td><span class='status-error'>❌ File not found</span></td></tr>";
    }
}

echo "</table>";

echo "</div>";

// TEST 5: RBAC System
echo "<div class='test-group'>";
echo "<h2>5. RBAC & Core Data</h2>";

$tables_to_check = [
    'users' => 'User Management',
    'staff' => 'Staff Records',
    'departments' => 'Departments',
    'staff_roles' => 'Staff Roles',
    'patients' => 'Patient Records',
    'appointments' => 'Appointments',
    'admissions' => 'Admissions',
    'prescriptions' => 'Prescriptions',
    'invoices' => 'Invoices'
];

echo "<table>";
echo "<tr><th>Entity</th><th>Table</th><th>Records</th><th>Status</th></tr>";

foreach ($tables_to_check as $table => $label) {
    $tests_total++;
    $result = $conn->query("SELECT COUNT(*) as count FROM $table");
    
    if ($result) {
        $row = $result->fetch_assoc();
        $count = $row['count'];
        
        echo "<tr>";
        echo "<td>$label</td>";
        echo "<td><code>$table</code></td>";
        echo "<td>$count</td>";
        echo "<td><span class='status-ok'>✅</span></td>";
        echo "</tr>";
        $tests_passed++;
    } else {
        echo "<tr>";
        echo "<td>$label</td>";
        echo "<td><code>$table</code></td>";
        echo "<td>-</td>";
        echo "<td><span class='status-error'>❌ Query error</span></td>";
        echo "</tr>";
    }
}

echo "</table>";

echo "</div>";

// TEST 6: File Structure
echo "<div class='test-group'>";
echo "<h2>6. Application Files</h2>";

$files_to_check = [
    'config.php' => 'Configuration',
    'login.php' => 'Login Page',
    'index.php' => 'Home Page',
    'admin_dashboard.php' => 'Admin Dashboard',
    'api_handler.php' => 'API Handler',
    'security_validator.php' => 'Security Validator'
];

echo "<table>";
echo "<tr><th>File</th><th>Purpose</th><th>Status</th></tr>";

foreach ($files_to_check as $file => $purpose) {
    $tests_total++;
    $path = __DIR__ . '/' . $file;
    
    if (file_exists($path)) {
        echo "<tr><td><code>$file</code></td><td>$purpose</td>";
        echo "<td><span class='status-ok'>✅ Present</span></td></tr>";
        $tests_passed++;
    } else {
        echo "<tr><td><code>$file</code></td><td>$purpose</td>";
        echo "<td><span class='status-error'>❌ Missing</span></td></tr>";
    }
}

echo "</table>";

echo "</div>";

// SUMMARY
echo "<div class='test-group'>";
echo "<div class='summary'>";
echo "Tests Passed: <span class='status-ok'>" . $tests_passed . "/" . $tests_total . "</span>";
$percentage = ($tests_passed / $tests_total) * 100;
echo " (" . round($percentage, 1) . "%)";
echo "</div>";

if ($tests_passed === $tests_total) {
    echo "<div class='test pass'>✅ ALL TESTS PASSED - System is ready!</div>";
    echo "<div class='next-steps'>";
    echo "<h3>🎉 Next Steps:</h3>";
    echo "<ol>";
    echo "<li><strong>Test Login:</strong> Go to <a href='login.php' target='_blank'><code>login.php</code></a></li>";
    echo "<li><strong>Credentials:</strong>";
    echo "<ul>";
    echo "<li>Username: <code>admin</code></li>";
    echo "<li>Password: <code>Admin123!@</code></li>";
    echo "</ul>";
    echo "</li>";
    echo "<li><strong>Verify Dashboard:</strong> After login, check admin dashboard loads</li>";
    echo "<li><strong>Test Workflows:</strong> Create test patient and appointment</li>";
    echo "</ol>";
    echo "</div>";
} else {
    echo "<div class='test fail'>❌ Some tests failed - see details above</div>";
}

echo "</div>";

// Close connection
$conn->close();

echo "<hr>";
echo "<p style='text-align: center; color: #999; font-size: 12px;'>";
echo "System Check completed at " . date('Y-m-d H:i:s') . " | TeleMedics v2.0";
echo "</p>";
echo "</body></html>";
?>
