<?php
echo "=== Test Initialization Script ===\n";
echo "Current directory: " . getcwd() . "\n";
echo "PHP version: " . phpversion() . "\n";

// Test 1: Try to load config
echo "\n[Test 1] Loading config.php...\n";
if (file_exists("config.php")) {
    echo "✓ config.php exists\n";
    try {
        require_once "config.php";
        echo "✓ config.php loaded successfully\n";
        echo "✓ Database connection: " . ($GLOBALS['conn'] ? "OK" : "FAILED") . "\n";
    } catch (Exception $e) {
        echo "✗ Error loading config: " . $e->getMessage() . "\n";
    }
} else {
    echo "✗ config.php not found\n";
}

// Test 2: Load admin_helpers
echo "\n[Test 2] Loading admin_helpers.php...\n";
if (file_exists("admin_helpers.php")) {
    echo "✓ admin_helpers.php exists\n";
    try {
        require_once "admin_helpers.php";
        echo "✓ admin_helpers.php loaded successfully\n";
    } catch (Exception $e) {
        echo "✗ Error loading admin_helpers: " . $e->getMessage() . "\n";
    }
} else {
    echo "✗ admin_helpers.php not found\n";
}

// Test 3: Test database connection
echo "\n[Test 3] Testing database...\n";
if (isset($conn)) {
    $result = $conn->query("SELECT VERSION()");
    if ($result) {
        $row = $result->fetch_row();
        echo "✓ MySQL version: " . $row[0] . "\n";
    } else {
        echo "✗ MySQL error: " . $conn->error . "\n";
    }
} else {
    echo "✗ No database connection available\n";
}

echo "\n=== Test Complete ===\n";
?>
