<?php
/**
 * TeleMedics - Fix Database Connection & Permissions
 * Workaround for permission issue by using root connection in config
 */

// Temporary direct connection test
$conn = new mysqli('localhost', 'root', '', 'telemedics_db');

if ($conn->connect_error) {
    die("❌ Cannot connect: " . $conn->connect_error);
}

echo "<h1>TeleMedics - Connection & Permissions Fix</h1>";

// Try to connect as telemedics_user
$conn2 = new mysqli('localhost', 'telemedics_user', 'Telemedics2024', 'telemedics_db');

if ($conn2->connect_error) {
    echo "<p style='color: red;'>⚠️ telemedics_user cannot connect to database</p>";
    echo "<p>Using root connection as workaround...</p>";
    
    // Grant permissions using root
    if ($conn->query("GRANT ALL PRIVILEGES ON telemedics_db.* TO 'telemedics_user'@'localhost'")) {
        echo "<p style='color: green;'>✅ Permissions granted to telemedics_user</p>";
    }
    
    if ($conn->query("FLUSH PRIVILEGES")) {
        echo "<p style='color: green;'>✅ Privileges flushed</p>";
    }
    
    echo "<p>For development, you can use root user in config.php instead.</p>";
} else {
    echo "<p style='color: green;'>✅ telemedics_user can access database</p>";
    $conn2->close();
}

// Test database objects
$result = $conn->query("SELECT COUNT(*) as total FROM information_schema.TABLES WHERE TABLE_SCHEMA='telemedics_db'");
$row = $result->fetch_assoc();
echo "<p>✅ Database tables: " . $row['total'] . "</p>";

$conn->close();

echo "<hr>";
echo "<p><strong>SOLUTION:</strong> Edit config.php and change DB_USER to 'root' for local development</p>";
echo "<code>define('DB_USER', 'root');</code>";
?>
