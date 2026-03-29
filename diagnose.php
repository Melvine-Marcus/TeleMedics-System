<?php
/**
 * TeleMedics Emergency Diagnostic & Connection Test
 * This script helps diagnose connection issues
 */

echo "<!DOCTYPE html>
<html>
<head>
    <title>TeleMedics Diagnostic</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; max-width: 800px; margin: 0 auto; }
        h1 { color: #333; }
        .success { color: green; font-weight: bold; }
        .error { color: #c00; font-weight: bold; }
        .warning { color: orange; font-weight: bold; }
        .info { color: #006; }
        table { border-collapse: collapse; width: 100%; margin: 20px 0; }
        table, th, td { border: 1px solid #ddd; }
        th, td { padding: 12px; text-align: left; }
        th { background: #f5f5f5; }
        .status-ok { background: #d4edda; }
        .status-error { background: #f8d7da; }
        .status-warning { background: #fff3cd; }
        code { background: #f5f5f5; padding: 5px; border-radius: 3px; }
    </style>
</head>
<body>";

echo "<h1>🔍 TeleMedics System Diagnostic</h1>";
echo "<p>Testing system configuration and database connectivity...</p>";
echo "<hr>";

$results = [];

// 1. Check PHP Configuration
echo "<h2>1. PHP Configuration</h2>";
echo "<table>";
echo "<tr><th>Setting</th><th>Value</th></tr>";
echo "<tr><td>PHP Version</td><td>" . phpversion() . "</td></tr>";
echo "<tr><td>MySQL Extension</td><td>";
if (extension_loaded('mysqli')) {
    echo "<span class='success'>✅ mysqli loaded</span>";
    $results['PHP mysqli'] = 'OK';
} else {
    echo "<span class='error'>❌ mysqli NOT loaded</span>";
    $results['PHP mysqli'] = 'FAIL';
}
echo "</td></tr>";
echo "<tr><td>PDO Extension</td><td>";
if (extension_loaded('pdo')) {
    echo "<span class='success'>✅ pdo loaded</span>";
} else {
    echo "<span class='warning'>⚠️ pdo not loaded</span>";
}
echo "</td></tr>";
echo "</table>";

// 2. Check Config File
echo "<h2>2. Configuration File</h2>";
$configFile = __DIR__ . '/config.php';
echo "<table>";
echo "<tr><th>File</th><th>Status</th></tr>";

if (file_exists($configFile)) {
    echo "<tr><td><code>config.php</code></td>";
    echo "<td><span class='success'>✅ Exists</span></td></tr>";
    
    // Read config to show settings
    $config = file_get_contents($configFile);
    
    if (strpos($config, "DB_HOST") !== false) {
        echo "<tr><td>DB_HOST defined</td><td><span class='success'>✅</span></td></tr>";
    }
    if (strpos($config, "DB_USER") !== false) {
        echo "<tr><td>DB_USER defined</td><td><span class='success'>✅</span></td></tr>";
    }
    if (strpos($config, "DB_NAME") !== false) {
        echo "<tr><td>DB_NAME defined</td><td><span class='success'>✅</span></td></tr>";
    }
} else {
    echo "<tr><td><code>config.php</code></td>";
    echo "<td><span class='error'>❌ Not found</span></td></tr>";
    $results['Config File'] = 'FAIL';
}
echo "</table>";

// 3. Test MySQL Connection - Try Multiple Credentials
echo "<h2>3. Database Connection Tests</h2>";
echo "<table>";
echo "<tr><th>Connection Type</th><th>Host</th><th>User</th><th>Status</th></tr>";

$connections = [
    [
        'name' => 'Root (Dev Default)',
        'host' => 'localhost',
        'user' => 'root',
        'pass' => '',
    ],
    [
        'name' => 'TeleMedics User',
        'host' => 'localhost', 
        'user' => 'telemedics_user',
        'pass' => 'Telemedics2024',
    ]
];

$workingConnection = null;

foreach ($connections as $connConfig) {
    echo "<tr>";
    echo "<td>" . $connConfig['name'] . "</td>";
    echo "<td>" . $connConfig['host'] . "</td>";
    echo "<td>" . $connConfig['user'] . "</td>";
    echo "<td>";
    
    $testConn = @new mysqli(
        $connConfig['host'],
        $connConfig['user'],
        $connConfig['pass'],
        'telemedics_db'
    );
    
    if (!$testConn->connect_error) {
        echo "<span class='success'>✅ Connected</span>";
        if (!$workingConnection) {
            $workingConnection = $testConn;
        }
        $results[$connConfig['name']] = 'WORKING';
    } else {
        $error = $testConn->connect_error;
        echo "<span class='error'>❌ " . htmlspecialchars($error) . "</span>";
        $results[$connConfig['name']] = 'FAILED';
    }
    echo "</td></tr>";
}

echo "</table>";

// 4. If connection exists, test database objects
if ($workingConnection) {
    echo "<h2>4. Database Objects</h2>";
    echo "<table>";
    echo "<tr><th>Object Type</th><th>Count</th><th>Status</th></tr>";
    
    $result = $workingConnection->query("
        SELECT COUNT(*) as total FROM information_schema.TABLES 
        WHERE TABLE_SCHEMA='telemedics_db' AND TABLE_TYPE='BASE TABLE'
    ");
    if ($result) {
        $row = $result->fetch_assoc();
        echo "<tr><td>Tables</td><td>" . $row['total'] . "</td>";
        echo "<td>";
        if ($row['total'] >= 35) {
            echo "<span class='success'>✅ OK (" . $row['total'] . ")</span>";
            $results['Database Tables'] = 'OK';
        } else {
            echo "<span class='warning'>⚠️ Only " . $row['total'] . " (expected 38+)</span>";
        }
        echo "</td></tr>";
    }
    
    $result = $workingConnection->query("
        SELECT COUNT(*) as total FROM information_schema.TABLES 
        WHERE TABLE_SCHEMA='telemedics_db' AND TABLE_TYPE='VIEW'
    ");
    if ($result) {
        $row = $result->fetch_assoc();
        echo "<tr><td>Views</td><td>" . $row['total'] . "</td>";
        echo "<td>";
        if ($row['total'] >= 4) {
            echo "<span class='success'>✅ OK (" . $row['total'] . ")</span>";
            $results['Database Views'] = 'OK';
        } else {
            echo "<span class='warning'>⚠️ Only " . $row['total'] . " (expected 5)</span>";
        }
        echo "</td></tr>";
    }
    
    echo "</table>";
    
    // Close connection
    $workingConnection->close();
} else {
    echo "<h2 style='color: #c00;'>⚠️ Cannot Connect to Database</h2>";
    echo "<p>All connection attempts failed. MySQL may not be running.</p>";
}

// 5. Summary & Recommendations
echo "<h2>5. Summary & Next Steps</h2>";

$passCount = 0;
$totalTests = count($results);

foreach ($results as $test => $status) {
    if ($status === 'OK' || strpos($status, 'WORKING') !== false) {
        $passCount++;
    }
}

echo "<p><strong>Tests Passed: " . $passCount . "/" . $totalTests . "</strong></p>";

if ($workingConnection === null || !is_object($workingConnection)) {
    echo "<div class='status-error' style='padding: 15px; border-radius: 5px;'>";
    echo "<h3>⚠️ Action Required: Restart MySQL</h3>";
    echo "<ol>";
    echo "<li>Open <strong>XAMPP Control Panel</strong></li>";
    echo "<li>Click <strong>\"Stop\"</strong> next to MySQL (if running)</li>";
    echo "<li>Wait 3 seconds</li>";
    echo "<li>Click <strong>\"Start\"</strong> next to MySQL</li>";
    echo "<li>Wait 5 seconds until \"Running\" shows in green</li>";
    echo "<li>Refresh this page</li>";
    echo "</ol>";
    echo "</div>";
} else {
    echo "<div class='status-ok' style='padding: 15px; border-radius: 5px;'>";
    echo "<h3>✅ Database Connection Successful!</h3>";
    echo "<p>You can now proceed to:</p>";
    echo "<p><a href='setup_admin.php' style='color: blue; text-decoration: underline; font-weight: bold;'>";
    echo "→ Click here to create admin account (setup_admin.php)</a></p>";
    echo "</div>";
}

echo "</body></html>";
?>
