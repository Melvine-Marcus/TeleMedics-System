<?php
require_once "../config.php";
require_once __DIR__ . "/../admin_helpers.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION['admin_role'] !== 'super_admin') {
    $_SESSION['error_message'] = "Access Denied. Only Super Admin can run module handler tests.";
    header("Location: dashboard.php");
    exit();
}

$allowedModules = [
    'opd_manager.php',
    'ipd_manager.php',
    'pharmacy_manager.php',
    'billing_manager.php',
    'lab_manager.php',
    'hr_manager.php',
    'audit_compliance_manager.php'
];

$module = isset($_GET['module']) ? basename($_GET['module']) : '';
if (!$module || !in_array($module, $allowedModules, true)) {
    $_SESSION['error_message'] = "Invalid or missing module parameter.";
    header("Location: module_managers.php");
    exit();
}

$modulePath = __DIR__ . "/../modules/" . $module;
if (!file_exists($modulePath)) {
    $_SESSION['error_message'] = "Module file not found: " . htmlspecialchars($module);
    header("Location: module_managers.php");
    exit();
}

include_once $modulePath;

// Provide minimal diagnostic output when the module class file is loaded.

$moduleClassName = str_replace(' ', '', ucwords(str_replace(['_', '.php'], [' ', ''], $module)));

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Handler: <?php echo htmlspecialchars($module); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container my-5">
        <div class="alert alert-success">
            <h4 class="alert-heading">Module handler test loaded</h4>
            <p>Module file: <strong><?php echo htmlspecialchars($module); ?></strong></p>
            <p>Class name placeholder: <strong><?php echo htmlspecialchars($moduleClassName); ?></strong></p>
            <p>Status: <strong>OK</strong> (module file included without fatal errors)</p>
            <hr>
            <p>To perform method-level tests, instantiate <code><?php echo htmlspecialchars($moduleClassName); ?></code> via the admin API or further integration scripts.</p>
        </div>
        <a href="module_managers.php" class="btn btn-secondary">Back to Module Manager</a>
    </div>
</body>
</html>
