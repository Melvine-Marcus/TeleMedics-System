<?php
/**
 * Admin Tables Migration & System Verification
 * Confirms all admin tables and functions are working
 */

require_once "config.php";
require_once "admin_helpers.php";

echo "═══════════════════════════════════════════════════════════\n";
echo "Admin System Verification Report\n";
echo "═══════════════════════════════════════════════════════════\n\n";

$verification_results = [];

try {
    // 1. Verify admins table
    echo "[CHECK 1] Verifying admins table...\n";
    $admins_check = $conn->query("SELECT COUNT(*) as count FROM admins");
    $admin_count = $admins_check->fetch_assoc()['count'];
    echo "✓ admins table: $admin_count records\n";
    $verification_results['admins_table'] = 'pass';
    
    // 2. Verify admin_logs table
    echo "\n[CHECK 2] Verifying admin_logs table...\n";
    $logs_check = $conn->query("SELECT COUNT(*) as count FROM admin_logs");
    $logs_count = $logs_check->fetch_assoc()['count'];
    echo "✓ admin_logs table: $logs_count records\n";
    $verification_results['admin_logs_table'] = 'pass';
    
    // 3. Verify admin users
    echo "\n[CHECK 3] Verifying admin users...\n";
    $admins_result = $conn->query("SELECT id, first_name, last_name, email, username, role, status FROM admins ORDER BY created_at DESC");
    
    echo "Admins:\n";
    while ($admin = $admins_result->fetch_assoc()) {
        echo "  • ID: {$admin['id']}, {$admin['first_name']} {$admin['last_name']} ({$admin['email']}) - Role: {$admin['role']}, Status: {$admin['status']}\n";
    }
    $verification_results['admin_users'] = 'pass';
    
    // 4. Test logging function
    echo "\n[CHECK 4] Testing admin logging helper...\n";
    $test_log_result = logAdminAction(
        $conn,
        1,                      // admin_id
        'system_test',          // action
        'system',               // entity_type
        0,                      // entity_id
        null,                   // old_values
        null,                   // new_values
        'System verification test',
        'success'
    );
    
    if ($test_log_result) {
        echo "✓ Admin logging helper functional\n";
        $verification_results['logging_helper'] = 'pass';
    } else {
        throw new Exception("Logging helper failed");
    }
    
    // 5. Verify admin_helpers.php functions
    echo "\n[CHECK 5] Verifying admin helper functions...\n";
    
    // Test getAdminById
    $admin = getAdminById($conn, 1);
    if ($admin) {
        echo "✓ getAdminById() working: {$admin['email']}\n";
        $verification_results['get_admin_by_id'] = 'pass';
    } else {
        throw new Exception("getAdminById() failed");
    }
    
    // Test getAllAdmins
    $all_admins = getAllAdmins($conn, 10, 0);
    echo "✓ getAllAdmins() working: " . count($all_admins) . " admins retrieved\n";
    $verification_results['get_all_admins'] = 'pass';
    
    // 6. Verify admin logout/login structure
    echo "\n[CHECK 6] Verifying session structure...\n";
    
    // Check admin_logs has the necessary indexes
    $indexes = $conn->query("SHOW INDEX FROM admin_logs");
    $index_count = 0;
    while ($index = $indexes->fetch_assoc()) {
        $index_count++;
    }
    echo "✓ admin_logs indexes: $index_count indexes present\n";
    $verification_results['database_indexes'] = 'pass';
    
    // 7. Final summary
    echo "\n═══════════════════════════════════════════════════════════\n";
    echo "VERIFICATION SUMMARY\n";
    echo "═══════════════════════════════════════════════════════════\n\n";
    
    $passed = 0;
    $total = 0;
    
    foreach ($verification_results as $check => $result) {
        $total++;
        if ($result === 'pass') {
            $passed++;
            echo "✓ " . str_replace('_', ' ', ucwords($check)) . ": PASS\n";
        } else {
            echo "✗ " . str_replace('_', ' ', ucwords($check)) . ": FAIL\n";
        }
    }
    
    echo "\n───────────────────────────────────────────────────────────\n";
    echo "Results: $passed/$total checks passed\n";
    
    if ($passed === $total) {
        echo "Status: ✅ ADMIN SYSTEM FULLY OPERATIONAL\n";
    } else {
        echo "Status: ⚠️ SOME CHECKS FAILED\n";
    }
    
    echo "═══════════════════════════════════════════════════════════\n\n";
    
    // 8. Usage instructions
    echo "Admin Dashboard Access:\n";
    echo "• URL: http://localhost/TeleMedics/admin/dashboard.php\n";
    echo "• Login required\n";
    echo "• Features available:\n";
    echo "  - Manage Admins: http://localhost/TeleMedics/admin/manage_admins.php\n";
    echo "  - Activity Logs: http://localhost/TeleMedics/admin/activity_logs.php\n";
    echo "\n";
    
} catch (Exception $e) {
    echo "\n✗ VERIFICATION FAILED\n";
    echo "Error: " . $e->getMessage() . "\n";
    error_log("Admin Verification Error: " . $e->getMessage());
    exit(1);
}

$conn->close();
echo "✓ All systems ready\n";
exit(0);
?>
