<?php
require_once "../config.php";
require_once "../admin_helpers.php";

// Check if admin is logged in and has super_admin role
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION['admin_role'] !== 'super_admin') {
    $_SESSION['error_message'] = "Access Denied. Only Super Admin can access module managers.";
    header("Location: dashboard.php");
    exit();
}

$admin_id = $_SESSION['admin_id'];
$message = '';
$message_type = '';

// Define all available modules
$modules = [
    [
        'name' => 'OPD Manager',
        'file' => 'opd_manager.php',
        'description' => 'Outpatient Department - Appointments, consultations, follow-ups',
        'key_functions' => ['bookAppointment', 'updateAppointmentStatus', 'getPatientAppointments']
    ],
    [
        'name' => 'IPD Manager',
        'file' => 'ipd_manager.php',
        'description' => 'Inpatient Department - Admissions, bed management, discharges',
        'key_functions' => ['admitPatient', 'transferPatient', 'dischargePatient']
    ],
    [
        'name' => 'Pharmacy Manager',
        'file' => 'pharmacy_manager.php',
        'description' => 'Medication inventory, dispensing, stock control',
        'key_functions' => ['addMedication', 'dispensePrescription', 'updateInventory']
    ],
    [
        'name' => 'Billing Manager',
        'file' => 'billing_manager.php',
        'description' => 'Invoicing, payment processing, financial reporting',
        'key_functions' => ['generateInvoice', 'processPayment', 'generateBillingReport']
    ],
    [
        'name' => 'Lab Manager',
        'file' => 'lab_manager.php',
        'description' => 'Lab test ordering, specimen tracking, results management',
        'key_functions' => ['orderLabTest', 'trackSpecimen', 'recordTestResult']
    ],
    [
        'name' => 'HR Manager',
        'file' => 'hr_manager.php',
        'description' => 'Staff management, scheduling, credentials verification',
        'key_functions' => ['addStaff', 'scheduleShift', 'updateStaffCredentials']
    ],
    [
        'name' => 'Audit & Compliance Manager',
        'file' => 'audit_compliance_manager.php',
        'description' => 'Audit logging, compliance tracking, suspicious activity detection',
        'key_functions' => ['logAudit', 'generateComplianceReport', 'detectAnomalies']
    ]
];

// Check which modules are initialized - both file and database status
$initialized_modules = [];
$db_initialized_count = 0;

// Check files first
foreach ($modules as $module) {
    $file_path = dirname(__DIR__) . '/modules/' . $module['file'];
    if (file_exists($file_path)) {
        $initialized_modules[] = $module['file'];
    }
}

// Check database for initialized modules
$db_stmt = $conn->prepare("
    SELECT COUNT(*) as count FROM modules 
    WHERE is_initialized = 1 AND is_active = 1
");
$db_stmt->execute();
$db_result = $db_stmt->get_result()->fetch_assoc();
$db_initialized_count = $db_result['count'] ?? 0;
$db_stmt->close();

// Count is the maximum of file check and DB records
$total_initialized = max(count($initialized_modules), $db_initialized_count);

// Log access to this page
logAdminAction($conn, $admin_id, 'Access Module Managers', 'system', 0, null, null, 
    'Accessed module manager control panel', 'success');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Module Manager Control Panel - Super Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .module-card {
            border-left: 4px solid #007bff;
            transition: all 0.3s ease;
        }
        .module-card:hover {
            box-shadow: 0 4px 15px rgba(0, 123, 255, 0.15);
        }
        .module-status-badge {
            position: absolute;
            top: 10px;
            right: 10px;
        }
        .permissions-list {
            background: #f8f9fa;
            border-radius: 5px;
            padding: 15px;
        }
        .super-admin-badge {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            display: inline-block;
            font-weight: bold;
        }
        .key-function {
            display: inline-block;
            background: #e7f3ff;
            color: #0056b3;
            padding: 4px 12px;
            border-radius: 3px;
            margin: 2px;
            font-size: 0.85rem;
        }
    </style>
</head>
<body>
    <div class="container-fluid py-4">
        <!-- Header Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 class="mb-0">
                            <i class="fas fa-cogs text-primary"></i> Module Manager Control Panel
                        </h1>
                        <p class="text-muted mt-2">
                            <span class="super-admin-badge">
                                <i class="fas fa-crown"></i> Super Admin Access
                            </span>
                        </p>
                    </div>
                    <a href="dashboard.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Dashboard
                    </a>
                </div>

                <!-- Permission Info -->
                <div class="alert alert-info" role="alert">
                    <h5 class="alert-heading">
                        <i class="fas fa-shield-alt"></i> Super Admin Exclusive Rights
                    </h5>
                    <p class="mb-0">
                        ✅ Full express rights to entire system<br>
                        ✅ Can initialize and configure all module handlers<br>
                        ✅ Can override module restrictions<br>
                        ✅ All actions are logged and auditable<br>
                        ✅ Only Super Admin can create/manage other admins
                    </p>
                </div>
            </div>
        </div>

        <!-- Statistics Row -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card text-center">
                    <div class="card-body">
                        <h5 class="card-title text-muted">Total Modules</h5>
                        <h2 class="text-primary"><?php echo count($modules); ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-center">
                    <div class="card-body">
                        <h5 class="card-title text-muted">Initialized</h5>
                        <h2 class="text-success"><?php echo $total_initialized; ?>/<?php echo count($modules); ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-center">
                    <div class="card-body">
                        <h5 class="card-title text-muted">Status</h5>
                        <h2 class="text-success">
                            <i class="fas fa-check-circle"></i> Operational
                        </h2>
                    </div>
                </div>
            </div>
        </div>

        <!-- Initialize All Modules Button -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card border-primary">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="mb-2">Ready for Deployment?</h5>
                            <p class="text-muted mb-0">
                                Initialize all modules at once to mark them ready for production. This will register all 7 modules in the system database.
                            </p>
                        </div>
                        <button class="btn btn-primary btn-lg" onclick="initializeAllModules()">
                            <i class="fas fa-rocket"></i> Initialize All Modules
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Module Cards Section -->
        <div class="row">
            <div class="col-12">
                <h3 class="mb-4">
                    <i class="fas fa-list"></i> Available Module Handlers
                </h3>
            </div>
        </div>

        <?php foreach ($modules as $module): 
            $is_initialized = in_array($module['file'], $initialized_modules);
        ?>
        <div class="row mb-3">
            <div class="col-md-12">
                <div class="card module-card position-relative">
                    <?php if ($is_initialized): ?>
                    <div class="module-status-badge">
                        <span class="badge bg-success">
                            <i class="fas fa-check"></i> Initialized
                        </span>
                    </div>
                    <?php else: ?>
                    <div class="module-status-badge">
                        <span class="badge bg-warning">
                            <i class="fas fa-clock"></i> Pending
                        </span>
                    </div>
                    <?php endif; ?>

                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-8">
                                <h5 class="card-title"><?php echo htmlspecialchars($module['name']); ?></h5>
                                <p class="card-text text-muted"><?php echo htmlspecialchars($module['description']); ?></p>
                                
                                <div class="mt-3">
                                    <small class="d-block mb-2 text-muted"><strong>Key Functions:</strong></small>
                                    <div>
                                        <?php foreach ($module['key_functions'] as $func): ?>
                                        <span class="key-function"><?php echo htmlspecialchars($func); ?>()</span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="permissions-list">
                                    <h6 class="mb-3">
                                        <i class="fas fa-lock text-primary"></i> Super Admin Control
                                    </h6>
                                    <div class="list-unstyled">
                                        <div class="text-success mb-2">
                                            <i class="fas fa-check"></i> Initialize Handler
                                        </div>
                                        <div class="text-success mb-2">
                                            <i class="fas fa-check"></i> Configure Settings
                                        </div>
                                        <div class="text-success mb-2">
                                            <i class="fas fa-check"></i> Modify Permissions
                                        </div>
                                        <div class="text-success mb-2">
                                            <i class="fas fa-check"></i> Override Restrictions
                                        </div>
                                        <div class="text-success">
                                            <i class="fas fa-check"></i> View Logs
                                        </div>
                                    </div>
                                    
                                    <hr>
                                    
                                    <a href="test_handler.php?module=<?php echo urlencode($module['file']); ?>" 
                                       class="btn btn-sm btn-primary w-100 mt-2"
                                       target="_blank">
                                        <i class="fas fa-external-link-alt"></i> Test Handler
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- Security Notice -->
        <div class="row mt-5 mb-4">
            <div class="col-12">
                <div class="alert alert-warning" role="alert">
                    <h6 class="alert-heading">
                        <i class="fas fa-exclamation-triangle"></i> Security Notice
                    </h6>
                    <ul class="mb-0">
                        <li>All module manager initialization and modifications are logged</li>
                        <li>Only Super Admin accounts can perform these critical operations</li>
                        <li>Each action records: timestamp, IP address, user agent, and details</li>
                        <li>Unauthorized access attempts are flagged in audit logs</li>
                        <li>Module handlers use RBAC for granular permission control</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Testing Information -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">
                            <i class="fas fa-flask"></i> Testing Module Managers
                        </h5>
                    </div>
                    <div class="card-body">
                        <h6>Quick Test Links:</h6>
                        <div class="row">
                            <?php foreach ($modules as $module): ?>
                            <div class="col-md-4 mb-3">
                                <code>
                                    <a href="test_handler.php?module=<?php echo urlencode($module['file']); ?>" target="_blank" class="d-block mb-1">
                                        <?php echo $module['file']; ?>
                                    </a>
                                </code>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <hr>
                        
                        <h6 class="mt-3">Testing Steps:</h6>
                        <ol>
                            <li>Click on <strong>"Test Handler"</strong> button for each module</li>
                            <li>Verify you have full access to all module functions</li>
                            <li>Check that configuration options are available</li>
                            <li>Review module-specific permissions in audit logs</li>
                            <li>Test permission requirements (other admins should have limited access)</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <!-- Audit Trail Footer -->
        <div class="row mt-4">
            <div class="col-12 text-center text-muted">
                <small>
                    <i class="fas fa-info-circle"></i> 
                    All activity on this page is logged to the admin_logs table for security and compliance.
                </small>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
    function initializeAllModules() {
        // Confirmation dialog
        if (!confirm('Initialize all 7 modules for production deployment?\n\nThis action will:\n✓ Register all modules in the database\n✓ Mark them as operational\n✓ Assign to Super Admin\n✓ Log all changes for audit trail\n\nContinue?')) {
            return;
        }
        
        // Show loading state
        const btn = event.target;
        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Initializing...';
        
        // Call initialization endpoint
        fetch('initialize_all_modules.php', {
            method: 'GET',
            headers: {
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(data => {
            btn.disabled = false;
            btn.innerHTML = originalText;
            
            if (data.status === 'success') {
                // Show success message
                let successMessage = '✅ Module Initialization Complete!\n\n';
                successMessage += 'Initialized: ' + data.total_initialized + '/7 modules\n';
                
                if (data.success && data.success.length > 0) {
                    successMessage += '\nModules:\n';
                    data.success.forEach(item => {
                        successMessage += '✓ ' + item.module + '\n';
                    });
                }
                
                alert(successMessage);
                
                // Refresh the page to show updates
                setTimeout(() => {
                    location.reload();
                }, 1000);
            } else {
                alert('❌ Error: ' + (data.message || 'Failed to initialize modules'));
                console.error('Full response:', data);
            }
        })
        .catch(error => {
            btn.disabled = false;
            btn.innerHTML = originalText;
            alert('Error: ' + error.message);
            console.error('Error:', error);
        });
    }
    </script>
</body>
</html>
