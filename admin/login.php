<?php
require_once "../config.php";
require_once "../admin_helpers.php";

// Check if already logged in
if (isset($_SESSION['admin_id'])) {
    header("Location: dashboard.php");
    exit();
}

$error = "";
$success = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = "Invalid request. Please try again.";
    } else {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = trim($_POST['password'] ?? '');
        $remember_me = isset($_POST['remember_me']);

        // Validate input
        if (empty($email) || empty($password)) {
            $error = "Email and password are required.";
        } else {
            try {
                // Query admins table
                $sql = "SELECT a.id, a.first_name, a.last_name, a.email, a.password, 
                               a.role, a.status, a.is_two_fa_enabled, a.user_id as user_id
                        FROM admins a
                        WHERE a.email = ? OR a.username = ?";
                
                $stmt = $conn->prepare($sql);
                if (!$stmt) {
                    throw new Exception("Database error: " . $conn->error);
                }

                $stmt->bind_param("ss", $email, $email);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows === 1) {
                    $admin = $result->fetch_assoc();

                    // Check status
                    if ($admin['status'] !== 'active') {
                        $error = "Admin account is " . $admin['status'] . ". Contact system administrator.";
                    } elseif (password_verify($password, $admin['password'])) {
                        // Password correct
                        // Check if 2FA is enabled
                        if ($admin['is_two_fa_enabled']) {
                            // Redirect to 2FA verification
                            $_SESSION['temp_admin_id'] = $admin['id'];
                            $_SESSION['temp_admin_email'] = $admin['email'];
                            $_SESSION['temp_2fa_time'] = time();
                            header("Location: verify_2fa.php");
                            exit();
                        } else {
                            // Set admin session
                            $_SESSION['admin_id'] = $admin['id'];
                            $_SESSION['admin_email'] = $admin['email'];
                            $_SESSION['admin_name'] = $admin['first_name'] . ' ' . $admin['last_name'];
                            $_SESSION['admin_role'] = $admin['role'];
                            $_SESSION['user_id'] = $admin['user_id'];
                            $_SESSION['login_time'] = time();

                            // Update last login
                            $update_sql = "UPDATE admins SET last_login = NOW(), login_attempts = 0 WHERE id = ?";
                            $update_stmt = $conn->prepare($update_sql);
                            $update_stmt->bind_param("i", $admin['id']);
                            $update_stmt->execute();
                            $update_stmt->close();

                            // Log the login
                            logAdminAction($conn, $admin['id'], 'admin_login', 'admins', $admin['id'], 
                                         null, null, 'Admin logged in successfully', 'success');

                            // Regenerate session ID
                            session_regenerate_id(true);

                            // Remember me functionality
                            if ($remember_me) {
                                setcookie('admin_email', $admin['email'], time() + (30 * 24 * 60 * 60), '/');
                            }

                            header("Location: dashboard.php");
                            exit();
                        }
                    } else {
                        // Password incorrect - increment failed attempts
                        $attempts = ($admin['login_attempts'] ?? 0) + 1;
                        
                        if ($attempts >= 5) {
                            // Lock account temporarily
                            $lock_sql = "UPDATE admins SET login_attempts = ?, status = 'suspended' WHERE id = ?";
                            $lock_stmt = $conn->prepare($lock_sql);
                            $lock_stmt->bind_param("ii", $attempts, $admin['id']);
                            $lock_stmt->execute();
                            $lock_stmt->close();

                            logAdminAction($conn, $admin['id'], 'account_locked', 'admins', $admin['id'],
                                         json_encode(['status' => 'active']), json_encode(['status' => 'suspended']),
                                         'Account locked due to too many failed login attempts', 'success');

                            $error = "Account locked due to too many failed login attempts. Contact administrator.";
                        } else {
                            $update_sql = "UPDATE admins SET login_attempts = ? WHERE id = ?";
                            $update_stmt = $conn->prepare($update_sql);
                            $update_stmt->bind_param("ii", $attempts, $admin['id']);
                            $update_stmt->execute();
                            $update_stmt->close();

                            $error = "Invalid password. (" . (5 - $attempts) . " attempts remaining)";
                        }
                    }
                } else {
                    $error = "Invalid email or password.";
                }

                $stmt->close();
            } catch (Exception $e) {
                $error = "Login error: " . $e->getMessage();
                error_log("Admin Login Error: " . $e->getMessage());
            }
        }
    }
}

// Function to log admin actions - now in admin_helpers.php
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #667eea;
            --secondary: #764ba2;
            --dark: #1a202c;
            --light: #f7fafc;
            --danger: #f56565;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .login-container {
            width: 100%;
            max-width: 450px;
            padding: 20px;
        }

        .login-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            overflow: hidden;
            animation: slideUp 0.5s ease-out;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .login-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 40px 30px;
            text-align: center;
        }

        .login-header i {
            font-size: 48px;
            margin-bottom: 15px;
            display: block;
        }

        .login-header h1 {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .login-header p {
            font-size: 14px;
            opacity: 0.9;
            margin: 0;
        }

        .login-body {
            padding: 40px 30px;
        }

        .alert {
            border-radius: 8px;
            border: none;
            padding: 12px 15px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert-danger {
            background: #fef2f2;
            color: #991b1b;
            border-left: 4px solid var(--danger);
        }

        .alert-success {
            background: #f0fdf4;
            color: #166534;
            border-left: 4px solid #48bb78;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 8px;
            display: block;
            font-size: 14px;
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s;
            font-family: 'Segoe UI', sans-serif;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .password-wrapper {
            position: relative;
        }

        .toggle-password {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #718096;
            background: none;
            border: none;
            font-size: 16px;
        }

        .toggle-password:hover {
            color: var(--primary);
        }

        .remember-me {
            display: flex;
            align-items: center;
            margin-bottom: 25px;
            margin-top: 15px;
        }

        .remember-me input {
            margin-right: 8px;
            width: 16px;
            height: 16px;
            cursor: pointer;
            accent-color: var(--primary);
        }

        .remember-me label {
            margin: 0;
            cursor: pointer;
            font-size: 14px;
            color: #4a5568;
        }

        .login-btn {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin-bottom: 15px;
        }

        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.4);
        }

        .login-btn:active {
            transform: translateY(0);
        }

        .login-footer {
            text-align: center;
            padding: 20px 30px;
            border-top: 1px solid #e2e8f0;
            background: #f7fafc;
            font-size: 12px;
            color: #718096;
        }

        .security-info {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 15px;
            background: #eeeeee;
            border-radius: 8px;
            font-size: 12px;
            color: #4a5568;
            margin-top: 20px;
        }

        .security-info i {
            color: var(--primary);
            flex-shrink: 0;
            margin-top: 2px;
        }

        @media (max-width: 480px) {
            .login-container {
                padding: 10px;
            }

            .login-header {
                padding: 30px 20px;
            }

            .login-header h1 {
                font-size: 24px;
            }

            .login-body {
                padding: 30px 20px;
            }

            .login-footer {
                padding: 15px 20px;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <!-- Header -->
            <div class="login-header">
                <i class="fas fa-shield-alt"></i>
                <h1>Admin Portal</h1>
                <p>TeleMedics Administrative Access</p>
            </div>

            <!-- Body -->
            <div class="login-body">
                <!-- Alerts -->
                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($success)): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                    </div>
                <?php endif; ?>

                <!-- Login Form -->
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                    <!-- Email -->
                    <div class="form-group">
                        <label class="form-label" for="email">
                            <i class="fas fa-envelope"></i> Email Address
                        </label>
                        <input 
                            type="email" 
                            class="form-control" 
                            id="email" 
                            name="email" 
                            placeholder="your@email.com"
                            value="<?php echo htmlspecialchars($_COOKIE['admin_email'] ?? $_POST['email'] ?? ''); ?>"
                            required 
                            autocomplete="email"
                        >
                    </div>

                    <!-- Password -->
                    <div class="form-group">
                        <label class="form-label" for="password">
                            <i class="fas fa-lock"></i> Password
                        </label>
                        <div class="password-wrapper">
                            <input 
                                type="password" 
                                class="form-control" 
                                id="password" 
                                name="password" 
                                placeholder="Enter your password"
                                required 
                                autocomplete="current-password"
                            >
                            <button type="button" class="toggle-password" onclick="togglePassword()">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Remember Me -->
                    <div class="remember-me">
                        <input type="checkbox" id="remember_me" name="remember_me" value="1">
                        <label for="remember_me">Remember me for 30 days</label>
                    </div>

                    <!-- Login Button -->
                    <button type="submit" class="login-btn">
                        <i class="fas fa-sign-in-alt"></i> Sign In to Admin Panel
                    </button>
                </form>

                <!-- Security Info -->
                <div class="security-info">
                    <i class="fas fa-shield-check"></i>
                    <span>
                        This is a secure admin portal. Use strong credentials and keep your password confidential. 
                        Account will be locked after 5 failed login attempts.
                    </span>
                </div>
            </div>

            <!-- Footer -->
            <div class="login-footer">
                <p style="margin: 0;">
                    <i class="fas fa-copyright"></i> 2026 TeleMedics. All rights reserved. | 
                    <i class="fas fa-lock-open"></i> Secure HTTPS Connection Required
                </p>
            </div>
        </div>
    </div>

    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleBtn = document.querySelector('.toggle-password i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleBtn.classList.remove('fa-eye');
                toggleBtn.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleBtn.classList.remove('fa-eye-slash');
                toggleBtn.classList.add('fa-eye');
            }
        }

        // Focus on email field on page load
        document.addEventListener('DOMContentLoaded', function() {
            const emailField = document.getElementById('email');
            if (!emailField.value) {
                emailField.focus();
            }
        });
    </script>
</body>
</html>