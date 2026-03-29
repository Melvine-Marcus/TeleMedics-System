<?php
/**
 * Update M-Pesa Credentials in Database
 * Run this once to configure M-Pesa with your Safaricom Daraja credentials
 */

require_once "config.php";

echo "<html><head><title>Update M-Pesa Credentials</title>";
echo "<style>body { font-family: Arial; margin: 20px; } .success { color: green; font-weight: bold; } .warning { color: orange; font-weight: bold; } .error { color: red; font-weight: bold; } .box { border: 1px solid #ddd; padding: 15px; margin: 10px 0; border-radius: 5px; } pre { background: #f5f5f5; padding: 10px; overflow-x: auto; }</style>";
echo "</head><body>";

echo "<h1>Update M-Pesa Configuration</h1>";

// Your credentials
$consumer_key = "5i3E8oXSH77P0ycrHG2TAqqPuUv6MatbzmpTfNdFvy9riS4r";
$consumer_secret = "5HaSZTcsPMcdIdRtfIbHjvl8jMt6CG2PwUT4Xtf0l0icLEKrVu9OhU7pW8Cf2f3S";
$passkey = ""; // Will need to get this
$shortcode = "174379"; // Sandbox default - will need actual shortcode

// Update database
$sql = "UPDATE mpesa_config SET 
        consumer_key = '" . $conn->real_escape_string($consumer_key) . "',
        consumer_secret = '" . $conn->real_escape_string($consumer_secret) . "',
        shortcode = '$shortcode',
        passkey = '" . $conn->real_escape_string($passkey) . "',
        environment = 'sandbox',
        is_active = TRUE
        WHERE config_id = 1";

if ($conn->query($sql)) {
    echo "<div class='box'>";
    echo "<p class='success'>✓ M-Pesa credentials updated successfully!</p>";
    echo "</div>";
} else {
    echo "<div class='box'>";
    echo "<p class='error'>✗ Error updating credentials: " . $conn->error . "</p>";
    echo "</div>";
}

// Show what was updated
echo "<div class='box'>";
echo "<h2>Current Configuration</h2>";
$result = $conn->query("SELECT * FROM mpesa_config WHERE config_id = 1");
if ($result) {
    $config = $result->fetch_assoc();
    echo "<table border='1' cellpadding='10'>";
    echo "<tr><th>Setting</th><th>Value</th></tr>";
    echo "<tr><td>Consumer Key</td><td><code>" . substr($config['consumer_key'], 0, 20) . "...</code></td></tr>";
    echo "<tr><td>Consumer Secret</td><td><code>" . substr($config['consumer_secret'], 0, 20) . "...</code></td></tr>";
    echo "<tr><td>Shortcode</td><td><code>" . $config['shortcode'] . "</code></td></tr>";
    echo "<tr><td>Passkey</td><td class='warning'>" . ($config['passkey'] ? "✓ Set" : "✗ NOT SET") . "</td></tr>";
    echo "<tr><td>Environment</td><td><code>" . $config['environment'] . "</code></td></tr>";
    echo "<tr><td>Active</td><td>" . ($config['is_active'] ? "✓ Yes" : "✗ No") . "</td></tr>";
    echo "</table>";
}
echo "</div>";

echo "<div class='box' style='background: #fff3cd; border-color: #ffc107;'>";
echo "<h2 class='warning'>⚠ Important: You Still Need to Get Missing Credentials</h2>";
echo "<p>Your credentials are partially configured, but you're missing:</p>";
echo "<ol>";
echo "<li><strong>M-Pesa Passkey (Online Password):</strong> This is the password you set when registering for M-Pesa Online</li>";
echo "<li><strong>Business Shortcode:</strong> Get this from Safaricom - currently using sandbox test shortcode (174379)</li>";
echo "</ol>";
echo "<p>Go to: <a href='https://www.safaricom.co.ke/business/m-pesa-online' target='_blank'>Safaricom M-Pesa Online Registration</a></p>";
echo "<p>Then come back and run this once you have those details.</p>";
echo "</div>";

echo "<div class='box'>";
echo "<h2>How to Complete Setup</h2>";
echo "<p><strong>Option 1: Test with Sandbox (No additional setup needed)</strong></p>";
echo "<ul>";
echo "<li>You can test payments now with sandbox mode</li>";
echo "<li>Use test phone: <code>254708374149</code></li>";
echo "<li>Enter any amount and receive STK Push prompt</li>";
echo "</ul>";
echo "<p><strong>Option 2: Add Passkey Later (For Production)</strong></p>";
echo "<p>When you get your Passkey, run this SQL:</p>";
echo "<pre>UPDATE mpesa_config SET \n";
echo "  passkey = 'YOUR_ACTUAL_PASSKEY_HERE'\n";
echo "WHERE config_id = 1;</pre>";
echo "</div>";

echo "<div class='box'>";
echo "<h2>Test Your Configuration</h2>";
echo "<p><a href='/TeleMedics/payment/process_payment.php' target='_blank' style='padding: 10px; background: #007bff; color: white; text-decoration: none; border-radius: 5px;'>→ Go to Payment Processing Test</a></p>";
echo "</div>";

echo "</body></html>";
?>
