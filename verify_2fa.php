<?php
/**
 * Two-Factor Authentication Verification
 * Shown after username/password verification but before final login
 */

require_once 'config.php';
require_once 'includes/TwoFactorAuth.php';

// Verify legitimate session (temporary 2FA session)
if (!isset($_SESSION['temp_user_id']) || !isset($_SESSION['temp_2fa_verified'])) {
    header('Location: login.php');
    exit();
}

$temp_user_id = $_SESSION['temp_user_id'];
$twofa = new TwoFactorAuth($conn);

// Check if user has 2FA enabled
$has_2fa = $twofa->isTwoFactorEnabled($temp_user_id);

if (!$has_2fa) {
    // No 2FA enabled, complete login
    include_once 'includes/AuthHelper.php';
    if (AuthHelper::completeTwoFactorLogin($conn, $temp_user_id)) {
        header('Location: index.php');
        exit();
    }
}

// Handle 2FA verification
$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = 'Security token mismatch. Please try again.';
    } else {
        $code = trim($_POST['totp_code'] ?? '');
        $backup_code = trim($_POST['backup_code'] ?? '');

        if (empty($code) && empty($backup_code)) {
            $error = 'Please enter either your authentication code or a backup code.';
        } elseif (!empty($code)) {
            // Verify TOTP code
            if (strlen($code) !== 6 || !ctype_digit($code)) {
                $error = 'Authentication code must be 6 digits.';
            } else {
                $secret = $twofa->getUserSecret($temp_user_id);
                if ($twofa->verifyCode($secret, $code)) {
                    $success = true;
                } else {
                    $error = 'Invalid authentication code. Please check and try again.';
                }
            }
        } elseif (!empty($backup_code)) {
            // Verify backup code
            if ($twofa->verifyBackupCode($temp_user_id, $backup_code)) {
                $success = true;
            } else {
                $error = 'Invalid backup code. Please check and try again.';
            }
        }

        if ($success) {
            // Complete login
            include_once 'includes/AuthHelper.php';
            if (AuthHelper::completeTwoFactorLogin($conn, $temp_user_id)) {
                // Clear temporary 2FA session
                unset($_SESSION['temp_user_id']);
                unset($_SESSION['temp_2fa_verified']);
                
                $success_msg = 'Successfully authenticated! Redirecting...';
                header('Refresh: 2; URL=index.php');
            }
        }
    }
}

// Calculate remaining backup codes
$backup_count = $twofa->getBackupCodeCount($temp_user_id);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Two-Factor Authentication - TeleMedics</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .auth-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            max-width: 400px;
            width: 100%;
            padding: 40px;
        }
        .auth-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .auth-header h1 {
            font-size: 28px;
            color: #333;
            margin-bottom: 10px;
        }
        .auth-header p {
            color: #666;
            font-size: 14px;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-label {
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
        }
        .form-control {
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s;
        }
        .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        .form-control.text-center {
            font-size: 24px;
            letter-spacing: 10px;
            font-family: monospace;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 12px 20px;
            font-weight: 600;
            width: 100%;
            margin-top: 10px;
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, #764ba2 0%, #667eea 100%);
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.3);
        }
        .alert {
            margin-bottom: 20px;
        }
        .tabs {
            display: flex;
            border-bottom: 2px solid #e0e0e0;
            margin-bottom: 20px;
        }
        .tab-button {
            flex: 1;
            padding: 10px;
            border: none;
            background: none;
            cursor: pointer;
            color: #999;
            font-weight: 600;
            border-bottom: 3px solid transparent;
            transition: all 0.3s;
            margin-bottom: -2px;
        }
        .tab-button.active {
            color: #667eea;
            border-bottom-color: #667eea;
        }
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .backup-info {
            background: #f0f4ff;
            padding: 12px;
            border-radius: 8px;
            margin-top: 10px;
            font-size: 13px;
            color: #555;
        }
        .text-center-custom {
            text-align: center;
            color: #999;
            margin-top: 20px;
            font-size: 13px;
        }
    </style>
</head>
<body>
    <div class="auth-container">
        <div class="auth-header">
            <h1>🔐 2FA Verification</h1>
            <p>Verify your identity to complete login</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert">
                <strong>Error:</strong> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success" role="alert">
                <strong>Success!</strong> <?php echo htmlspecialchars($success_msg ?? 'Authentication verified. Redirecting...'); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

            <div class="tabs">
                <button type="button" class="tab-button active" onclick="switchTab(event, 'totp')">
                    📱 Authenticator App
                </button>
                <button type="button" class="tab-button" onclick="switchTab(event, 'backup')">
                    🔑 Backup Code
                </button>
            </div>

            <!-- TOTP Tab -->
            <div id="totp" class="tab-content active">
                <div class="form-group">
                    <label class="form-label">Authentication Code</label>
                    <input type="text" class="form-control text-center" name="totp_code" 
                           placeholder="000000" maxlength="6" pattern="\d{6}" inputmode="numeric"
                           autocomplete="off">
                    <div class="backup-info">
                        💡 Enter the 6-digit code from your authenticator app (Google Authenticator, Microsoft Authenticator, Authy, etc.)
                    </div>
                </div>
            </div>

            <!-- Backup Code Tab -->
            <div id="backup" class="tab-content">
                <div class="form-group">
                    <label class="form-label">Backup Code</label>
                    <input type="text" class="form-control" name="backup_code" 
                           placeholder="Enter backup code" autocomplete="off">
                    <div class="backup-info">
                        📝 You have <?php echo $backup_count; ?> backup code<?php echo $backup_count !== 1 ? 's' : ''; ?> remaining. Each code can only be used once.
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">
                ✓ Verify
            </button>
        </form>

        <div class="text-center-custom">
            <a href="login.php" style="color: #667eea; text-decoration: none;">← Back to Login</a>
        </div>
    </div>

    <script>
        function switchTab(event, tabName) {
            event.preventDefault();

            // Hide all tabs
            const tabs = document.querySelectorAll('.tab-content');
            tabs.forEach(tab => tab.classList.remove('active'));

            // Deactivate all buttons
            const buttons = document.querySelectorAll('.tab-button');
            buttons.forEach(btn => btn.classList.remove('active'));

            // Show selected tab and activate button
            document.getElementById(tabName).classList.add('active');
            event.target.classList.add('active');

            // Clear form inputs
            document.querySelectorAll('input[name="totp_code"], input[name="backup_code"]').forEach(input => {
                input.value = '';
            });
        }

        // Auto-focus on code input
        document.querySelector('input[name="totp_code"]').focus();
    </script>
</body>
</html>
