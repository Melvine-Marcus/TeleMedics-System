<?php
/**
 * Initialize All Modules - Super Admin Only
 * Marks all 7 modules as operational and ready for deployment
 */

require_once "../config.php";
require_once "../admin_helpers.php";

// Security check - only super_admin
if (!isset($_SESSION['admin_id']) || $_SESSION['admin_role'] !== 'super_admin') {
    http_response_code(403);
    die(json_encode(['status' => 'error', 'message' => 'Access Denied. Super Admin only.']));
}

$admin_id = $_SESSION['admin_id'];

// Define all modules to initialize
$modules = [
    ['id' => 1, 'name' => 'OPD Manager', 'file' => 'opd_manager.php', 'slug' => 'opd'],
    ['id' => 2, 'name' => 'IPD Manager', 'file' => 'ipd_manager.php', 'slug' => 'ipd'],
    ['id' => 3, 'name' => 'Pharmacy Manager', 'file' => 'pharmacy_manager.php', 'slug' => 'pharmacy'],
    ['id' => 4, 'name' => 'Billing Manager', 'file' => 'billing_manager.php', 'slug' => 'billing'],
    ['id' => 5, 'name' => 'Lab Manager', 'file' => 'lab_manager.php', 'slug' => 'lab'],
    ['id' => 6, 'name' => 'HR Manager', 'file' => 'hr_manager.php', 'slug' => 'hr'],
    ['id' => 7, 'name' => 'Audit & Compliance Manager', 'file' => 'audit_compliance_manager.php', 'slug' => 'audit']
];

$initialization_results = [
    'success' => [],
    'errors' => [],
    'timestamp' => date('Y-m-d H:i:s')
];

try {
    // Begin transaction
    $conn->begin_transaction();
    
    foreach ($modules as $module) {
        try {
            // Verify module file exists
            $file_path = dirname(dirname(__FILE__)) . '/modules/' . $module['file'];
            if (!file_exists($file_path)) {
                throw new Exception("Module file not found: {$module['file']}");
            }
            
            // Check if module already initialized
            $check_stmt = $conn->prepare("
                SELECT module_id FROM modules 
                WHERE module_name = ? AND is_active = 1
            ");
            $check_stmt->bind_param('s', $module['name']);
            $check_stmt->execute();
            $existing = $check_stmt->get_result()->fetch_assoc();
            $check_stmt->close();
            
            if ($existing) {
                $initialization_results['success'][] = [
                    'module' => $module['name'],
                    'message' => 'Already initialized',
                    'module_id' => $existing['module_id']
                ];
                continue;
            }
            
            // Insert module into modules table
            $init_stmt = $conn->prepare("
                INSERT INTO modules (
                    module_name, module_slug, module_file, description, 
                    is_active, is_initialized, initialized_at, initialized_by_id
                ) VALUES (?, ?, ?, ?, 1, 1, NOW(), ?)
                ON DUPLICATE KEY UPDATE 
                    is_active = 1, 
                    is_initialized = 1, 
                    initialized_at = NOW()
            ");
            
            $description = "Full " . $module['name'] . " with role-based access control and audit logging";
            $init_stmt->bind_param(
                'ssssi',
                $module['name'],
                $module['slug'],
                $module['file'],
                $description,
                $admin_id
            );
            $init_stmt->execute();
            
            $module_id = $init_stmt->insert_id ?: 0;
            $init_stmt->close();
            
            // Assign module to super_admin
            $assign_stmt = $conn->prepare("
                INSERT INTO module_managers (admin_id, module_id, assigned_at)
                VALUES (?, ?, NOW())
                ON DUPLICATE KEY UPDATE 
                    assigned_at = NOW()
            ");
            $assign_stmt->bind_param('ii', $admin_id, $module_id);
            $assign_stmt->execute();
            $assign_stmt->close();
            
            // Log initialization
            logAdminAction(
                $conn,
                $admin_id,
                'Initialize Module',
                'system',
                $module_id,
                null,
                null,
                "Initialized {$module['name']} module with full operational status",
                'success'
            );
            
            $initialization_results['success'][] = [
                'module' => $module['name'],
                'message' => 'Successfully initialized',
                'module_id' => $module_id ?? 0
            ];
            
        } catch (Exception $e) {
            $initialization_results['errors'][] = [
                'module' => $module['name'],
                'error' => $e->getMessage()
            ];
        }
    }
    
    // Commit transaction
    $conn->commit();
    
    $initialization_results['status'] = 'success';
    $initialization_results['total_initialized'] = count($initialization_results['success']);
    $initialization_results['total_errors'] = count($initialization_results['errors']);
    
} catch (Exception $e) {
    $conn->rollback();
    $initialization_results['status'] = 'error';
    $initialization_results['message'] = $e->getMessage();
}

// Return JSON response
header('Content-Type: application/json');
echo json_encode($initialization_results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
?>
