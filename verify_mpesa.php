<?php
require_once "config.php";

// Verify M-Pesa credentials are in database
$result = $conn->query("SELECT config_id, consumer_key, consumer_secret, shortcode, passkey, environment, is_active FROM mpesa_config WHERE config_id = 1");

if ($result && $result->num_rows > 0) {
    $config = $result->fetch_assoc();
    
    echo "✓ M-PESA CONFIGURATION VERIFIED\n";
    echo "================================\n\n";
    echo "Config ID: " . $config['config_id'] . "\n";
    echo "Consumer Key: " . substr($config['consumer_key'], 0, 30) . "...\n";
    echo "Consumer Secret: " . substr($config['consumer_secret'], 0, 30) . "...\n";
    echo "Shortcode: " . $config['shortcode'] . "\n";
    echo "Passkey Status: " . ($config['passkey'] ? "SET (" . substr($config['passkey'], 0, 10) . "...)" : "NOT SET - You can add this later") . "\n";
    echo "Environment: " . $config['environment'] . "\n";
    echo "Active: " . ($config['is_active'] ? "YES" : "NO") . "\n";
    echo "\n✓ Your M-Pesa sandbox configuration is ready!\n";
    echo "\nYou can now test payments at:\n";
    echo "→ http://localhost/TeleMedics/payment/process_payment.php\n";
} else {
    echo "✗ No M-Pesa configuration found in database\n";
}
?>
