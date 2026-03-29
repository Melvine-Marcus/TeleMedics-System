<?php
/**
 * TeleMedics - Create Initial Admin Account
 * Run this once to set up the first system administrator
 */

require_once 'config.php';

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conn->connect_error) {
        // Fallback: Try with root user
        echo "Attempting fallback connection with root user...<br>";
        $conn = new mysqli('localhost', 'root', '', DB_NAME);
        
        if ($conn->connect_error) {
            die("❌ Database connection failed: " . $conn->connect_error);
        }
    }
    
    echo "<h1>TeleMedics - Create Initial Admin Account</h1>";
    
    // Check if admin already exists
    $result = $conn->query("SELECT user_id FROM users WHERE username='admin'");
    if ($result && $result->num_rows > 0) {
        echo "<p style='color: orange;'>⚠️ Admin account already exists!</p>";
        echo "<p>Login with: <strong>Username: admin</strong></p>";
        echo "<p><a href='login.php'>Go to Login Page</a></p>";
        exit;
    }
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ?>
        <style>
            body { font-family: Arial, sans-serif; padding: 20px; }
            form { max-width: 400px; }
            input { width: 100%; padding: 8px; margin: 10px 0; box-sizing: border-box; }
            button { padding: 10px 20px; background: #007bff; color: white; border: none; cursor: pointer; }
            button:hover { background: #0056b3; }
            .form-group { margin-bottom: 15px; }
            label { display: block; margin-bottom: 5px; font-weight: bold; }
        </style>
        
        <form method="POST">
            <div class="form-group">
                <label>Username (default: admin):</label>
                <input type="text" name="username" value="admin" required>
            </div>
            
            <div class="form-group">
                <label>Email:</label>
                <input type="email" name="email" value="admin@telemedics.local" required>
            </div>
            
            <div class="form-group">
                <label>Password:</label>
                <input type="password" name="password" value="Admin123!@" required>
            </div>
            
            <div class="form-group">
                <label>Full Name:</label>
                <input type="text" name="full_name" value="System Administrator" required>
            </div>
            
            <button type="submit">Create Admin Account</button>
        </form>
        
        <p><strong>Default Credentials:</strong></p>
        <ul>
            <li>Username: <code>admin</code></li>
            <li>Email: <code>admin@telemedics.local</code></li>
            <li>Password: <code>Admin123!@</code></li>
            <li>Name: <code>System Administrator</code></li>
        </ul>
        
        <p style="color: red; font-weight: bold;">⚠️ Change password after first login!</p>
        
        <?php
        exit;
    }
    
    // Process form submission
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $full_name = trim($_POST['full_name']);
    
    // Validate input
    if (empty($username) || empty($email) || empty($password) || empty($full_name)) {
        die("❌ All fields are required");
    }
    
    if (strlen($username) < 3) {
        die("❌ Username must be at least 3 characters");
    }
    
    if (strlen($password) < 8) {
        die("❌ Password must be at least 8 characters");
    }
    
    // Hash password with bcrypt (cost 12)
    $password_hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    
    // Create user
    $stmt = $conn->prepare("
        INSERT INTO users (username, email, password_hash, full_name, status, created_at)
        VALUES (?, ?, ?, ?, 'active', NOW())
    ");
    
    if (!$stmt) {
        die("❌ Prepare failed: " . $conn->error);
    }
    
    $status = 'active';
    $stmt->bind_param('ssss', $username, $email, $password_hash, $full_name);
    
    if (!$stmt->execute()) {
        die("❌ Error creating user: " . $stmt->error);
    }
    
    $user_id = $conn->insert_id;
    
    // Set admin role (assuming role_id 1 is admin)
    $stmt = $conn->prepare("
        INSERT INTO user_roles (user_id, role_id, assigned_at)
        VALUES (?, 1, NOW())
    ");
    
    if ($stmt) {
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
    }
    
    $stmt->close();
    
    ?>
    <style>
        .success {
            background: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
            padding: 15px;
            border-radius: 4px;
            margin: 20px 0;
        }
        .info {
            background: #e7f3ff;
            border: 1px solid #b3d9ff;
            color: #004085;
            padding: 15px;
            border-radius: 4px;
            margin: 20px 0;
        }
    </style>
    
    <div class="success">
        <h2>✅ Admin Account Created Successfully!</h2>
    </div>
    
    <div class="info">
        <h3>Account Details:</h3>
        <table border="1" cellpadding="10">
            <tr><td><strong>User ID</strong></td><td><?php echo $user_id; ?></td></tr>
            <tr><td><strong>Username</strong></td><td><?php echo htmlspecialchars($username); ?></td></tr>
            <tr><td><strong>Email</strong></td><td><?php echo htmlspecialchars($email); ?></td></tr>
            <tr><td><strong>Full Name</strong></td><td><?php echo htmlspecialchars($full_name); ?></td></tr>
            <tr><td><strong>Role</strong></td><td>Administrator</td></tr>
            <tr><td><strong>Status</strong></td><td>Active</td></tr>
        </table>
    </div>
    
    <div style="margin: 20px 0;">
        <p><strong>Next Steps:</strong></p>
        <ol>
            <li><a href="login.php">Go to Login Page</a></li>
            <li>Login with your credentials</li>
            <li>Change password in settings</li>
            <li>Create additional users/staff accounts</li>
        </ol>
    </div>
    
    <p style="color: red; font-weight: bold;">⚠️ This setup script should be deleted after first admin creation for security!</p>
    
    <?php
    $conn->close();
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
