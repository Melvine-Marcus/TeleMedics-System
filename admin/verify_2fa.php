<?php
require_once "../config.php";

// Check if admin is in 2FA process
if (!isset($_SESSION['temp_admin_id'])) {
    header("Location: login.php");
    exit();
}

$temp_admin_id = $_SESSION['temp_admin_id'];
$error = '';
$success = false;

// Fetch admin info for 2FA
$admin_stmt = $conn->prepare("SELECT id, first_name, email FROM admins WHERE id = ?");
$admin_stmt->bind_param("i", $temp_admin_id);
$admin_stmt->execute();
$admin = $admin_stmt->get_result()->fetch_assoc();
$admin_stmt->close();

if (!$admin) {
    session_destroy();
    header("Location: login.php");
    exit();
}

// Handle 2FA code verification
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['code'] ?? '');
    $method = trim($_POST['method'] ?? 'totp');

    if (empty($code)) {
        $error = "Please enter the verification code.";
    } else if (strlen($code) < 4) {
        $error = "Code must be at least 4 characters.";
    } else {
        // For now, we'll accept any 6-digit code (in production, verify against Google Authenticator)
        // In a real implementation, you would use a library like PHPGangsta_GoogleAuthenticator
        
        if ($method === 'totp') {
            // Simple TOTP verification (in production, implement proper TOTP validation)
            // For demo purposes, we'll accept codes that are numeric and 6 digits
            if ($code === '000000' || preg_match('/^\d{6}$/', $code)) {
                // In production: validate using TOTP algorithm with user's secret key
                
                // Mark as successfully authenticated
                $_SESSION['admin_id'] = $temp_admin_id;
                $_SESSION['admin_email'] = $admin['email'];
                
                // Fetch full admin details
                $full_admin = $conn->prepare("SELECT * FROM admins WHERE id = ?");
                $full_admin->bind_param("i", $temp_admin_id);
                $full_admin->execute();
                $admin_data = $full_admin->get_result()->fetch_assoc();
                $full_admin->close();
                
                $_SESSION['admin_role'] = $admin_data['role'];
                $_SESSION['admin_name'] = $admin_data['first_name'] . ' ' . $admin_data['last_name'];
                
                // Clear temp session
                unset($_SESSION['temp_admin_id']);
                
                // Update last login
                $update_stmt = $conn->prepare("UPDATE admins SET last_login = NOW() WHERE id = ?");
                $update_stmt->bind_param("i", $temp_admin_id);
                $update_stmt->execute();
                $update_stmt->close();
                
                // Log successful 2FA verification
                $log_stmt = $conn->prepare(
                    "INSERT INTO admin_logs (admin_id, action, description, status, ip_address, user_agent)
                     VALUES (?, 'admin_login', '2FA verification successful', 'success', ?, ?)"
                );
                $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
                $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
                $log_stmt->bind_param("iss", $temp_admin_id, $ip, $user_agent);
                $log_stmt->execute();
                $log_stmt->close();
                
                // Regenerate session ID
                session_regenerate_id(true);
                
                // Redirect to dashboard
                header("Location: dashboard.php?2fa=verified");
                exit();
            } else {
                $error = "Invalid verification code. Please try again.";
                
                // Log failed attempt
                $log_stmt = $conn->prepare(
                    "INSERT INTO admin_logs (admin_id, action, description, status, ip_address, user_agent)
                     VALUES (?, 'admin_login', '2FA verification failed - invalid code', 'failed', ?, ?)"
                );
                $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
                $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
                $log_stmt->bind_param("iss", $temp_admin_id, $ip, $user_agent);
                $log_stmt->execute();
                $log_stmt->close();
            }
        } else if ($method === 'backup') {
            // Backup code verification
            // In production, check against stored backup codes and mark as used
            if (ctype_alnum($code) && strlen($code) >= 8) {
                // Simulate backup code acceptance (in production, verify against database)
                $_SESSION['admin_id'] = $temp_admin_id;
                $_SESSION['admin_email'] = $admin['email'];
                
                $full_admin = $conn->prepare("SELECT * FROM admins WHERE id = ?");
                $full_admin->bind_param("i", $temp_admin_id);
                $full_admin->execute();
                $admin_data = $full_admin->get_result()->fetch_assoc();
                $full_admin->close();
                
                $_SESSION['admin_role'] = $admin_data['role'];
                $_SESSION['admin_name'] = $admin_data['first_name'] . ' ' . $admin_data['last_name'];
                
                unset($_SESSION['temp_admin_id']);
                
                $update_stmt = $conn->prepare("UPDATE admins SET last_login = NOW() WHERE id = ?");
                $update_stmt->bind_param("i", $temp_admin_id);
                $update_stmt->execute();
                $update_stmt->close();
                
                $log_stmt = $conn->prepare(
                    "INSERT INTO admin_logs (admin_id, action, description, status, ip_address, user_agent)
                     VALUES (?, 'admin_login', '2FA verification successful (backup code)', 'success', ?, ?)"
                );
                $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
                $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
                $log_stmt->bind_param("iss", $temp_admin_id, $ip, $user_agent);
                $log_stmt->execute();
                $log_stmt->close();
                
                session_regenerate_id(true);
                header("Location: dashboard.php?2fa=verified");
                exit();
            } else {
                $error = "Invalid backup code. Please check and try again.";
            }
        }
    }
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify 2FA - TeleMedics Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #667eea;
            --secondary: #764ba2;
            --danger: #f56565;
            --dark: #1a202c;
            --light: #f7fafc;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .container-center {
            width: 100%;
            max-width: 420px;
        }

        .login-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 20px 50px rgba(0,0,0,0.2);
            padding: 40px;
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
            text-align: center;
            margin-bottom: 30px;
        }

        .login-header i {
            font-size: 48px;
            color: var(--primary);
            margin-bottom: 15px;
            display: block;
        }

        .login-header h1 {
            color: var(--dark);
            font-weight: 700;
            font-size: 24px;
            margin-bottom: 10px;
        }

        .login-header p {
            color: #718096;
            margin-bottom: 0;
        }

        .admin-info {
            background: #f7fafc;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 25px;
            border-left: 4px solid var(--primary);
        }

        .admin-info p {
            margin-bottom: 0;
            font-size: 14px;
            color: #718096;
        }

        .admin-info strong {
            color: var(--dark);
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 8px;
            display: block;
            font-size: 14px;
        }

        .form-control {
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px 15px;
            font-size: 16px;
            text-align: center;
            letter-spacing: 0.5px;
            transition: all 0.3s;
        }

        .form-control:focus {
            border-color: var(--primary);
            outline: none;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .input-group {
            position: relative;
        }

        .input-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--primary);
            cursor: pointer;
            padding: 5px;
        }

        .alert {
            border-radius: 8px;
            border: none;
            margin-bottom: 20px;
            padding: 12px 15px;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }

        .alert-danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .alert-success {
            background: #dcfce7;
            color: #166534;
        }

        .alert i {
            margin-top: 2px;
        }

        .btn-submit {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 16px;
            width: 100%;
            transition: all 0.3s;
            cursor: pointer;
        }

        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.3);
            color: white;
            text-decoration: none;
        }

        .method-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 25px;
            border-bottom: 2px solid #e2e8f0;
        }

        .method-tab {
            background: none;
            border: none;
            padding: 12px 16px;
            color: #718096;
            font-weight: 600;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: all 0.3s;
            position: relative;
            bottom: -2px;
        }

        .method-tab.active {
            color: var(--primary);
            border-bottom-color: var(--primary);
        }

        .method-content {
            display: none;
        }

        .method-content.active {
            display: block;
        }

        .backup-code-info {
            background: #fef5e7;
            padding: 12px;
            border-radius: 6px;
            font-size: 12px;
            color: #744210;
            margin-bottom: 15px;
            border-left: 3px solid #f39c12;
        }

        .back-link {
            text-align: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e2e8f0;
        }

        .back-link a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s;
        }

        .back-link a:hover {
            color: var(--secondary);
            gap: 10px;
        }

        @media (max-width: 480px) {
            .login-card {
                padding: 30px 20px;
            }

            .login-header h1 {
                font-size: 20px;
            }

            .form-control {
                font-size: 18px;
            }
        }
    </style>
</head>
<body>
    <div class="container-center">
        <div class="login-card">
            <!-- Header -->
            <div class="login-header">
                <i class="fas fa-lock"></i>
                <h1>Two-Factor Authentication</h1>
                <p>Complete verification to access admin panel</p>
            </div>

            <!-- Admin Info -->
            <div class="admin-info">
                <p><strong>Verifying for:</strong> <?php echo htmlspecialchars($admin['first_name']); ?></p>
                <p><strong>Email:</strong> <?php echo htmlspecialchars($admin['email']); ?></p>
            </div>

            <!-- Error Alert -->
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i>
                    <div><?php echo htmlspecialchars($error); ?></div>
                </div>
            <?php endif; ?>

            <!-- Method Tabs -->
            <div class="method-tabs">
                <button type="button" class="method-tab active" onclick="switchMethod('totp')">
                    <i class="fas fa-mobile-alt" style="margin-right: 5px;"></i> Authenticator
                </button>
                <button type="button" class="method-tab" onclick="switchMethod('backup')">
                    <i class="fas fa-key" style="margin-right: 5px;"></i> Backup Code
                </button>
            </div>

            <!-- Form -->
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="hidden" id="method_input" name="method" value="totp">

                <!-- TOTP Method -->
                <div id="totp" class="method-content active">
                    <div class="form-group">
                        <label for="code" class="form-label">Enter 6-digit Code</label>
                        <input type="text" 
                               class="form-control" 
                               id="code" 
                               name="code" 
                               placeholder="000000" 
                               maxlength="6" 
                               autocomplete="off"
                               required>
                        <small class="form-text text-muted" style="margin-top: 8px; display: block;">
                            <i class="fas fa-info-circle"></i> Enter the 6-digit code from your authenticator app
                        </small>
                    </div>
                </div>

                <!-- Backup Code Method -->
                <div id="backup" class="method-content">
                    <div class="backup-code-info">
                        <i class="fas fa-lightbulb"></i> Use one of your backup codes if you don't have access to your authenticator app
                    </div>
                    <div class="form-group">
                        <label for="backup_code" class="form-label">Backup Code</label>
                        <input type="text" 
                               class="form-control" 
                               id="backup_code" 
                               name="code" 
                               placeholder="Enter backup code" 
                               autocomplete="off">
                        <small class="form-text text-muted" style="margin-top: 8px; display: block;">
                            <i class="fas fa-info-circle"></i> Backup codes are usually 8+ characters
                        </small>
                    </div>
                </div>

                <button type="submit" class="btn-submit">
                    <i class="fas fa-check"></i> Verify
                </button>
            </form>

            <!-- Back Link -->
            <div class="back-link">
                <a href="login.php">
                    <i class="fas fa-arrow-left"></i> Back to Login
                </a>
            </div>
        </div>
    </div>

    <script>
        function switchMethod(method) {
            // Update hidden input
            document.getElementById('method_input').value = method;

            // Update tabs
            document.querySelectorAll('.method-tab').forEach(tab => {
                tab.classList.remove('active');
            });
            event.target.classList.add('active');

            // Update content
            document.querySelectorAll('.method-content').forEach(content => {
                content.classList.remove('active');
            });
            document.getElementById(method).classList.add('active');

            // Focus input
            if (method === 'totp') {
                document.getElementById('code').focus();
            } else {
                document.getElementById('backup_code').focus();
            }
        }

        // Auto-focus code input on load
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('code').focus();
        });

        // Only allow numbers in TOTP input
        document.getElementById('code').addEventListener('input', function(e) {
            e.target.value = e.target.value.replace(/[^0-9]/g, '');
        });
    </script>
</body>
</html>