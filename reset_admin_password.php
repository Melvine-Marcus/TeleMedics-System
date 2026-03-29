<?php
require_once "config.php";

$password = "M@eng2026";
$hashed = password_hash($password, PASSWORD_BCRYPT);

echo "Generating new password hash for: M@eng2026\n";
echo "New hash: " . $hashed . "\n\n";

$update_sql = "UPDATE admins SET password = ? WHERE email = 'makokhanmelvin04@gmail.com'";
$stmt = $conn->prepare($update_sql);
$stmt->bind_param("s", $hashed);

if ($stmt->execute()) {
    echo "✅ Password updated successfully!\n";
    
    // Verify
    $check = $conn->prepare("SELECT password FROM admins WHERE email = 'makokhanmelvin04@gmail.com'");
    $check->execute();
    $result = $check->get_result();
    $admin = $result->fetch_assoc();
    
    echo "Stored hash: " . $admin['password'] . "\n";
    
    // Test verification
    if (password_verify($password, $admin['password'])) {
        echo "✅ Password verification: SUCCESS\n";
    } else {
        echo "❌ Password verification: FAILED\n";
    }
    
    $check->close();
} else {
    echo "❌ Update failed: " . $stmt->error . "\n";
}

$stmt->close();
$conn->close();
?>
