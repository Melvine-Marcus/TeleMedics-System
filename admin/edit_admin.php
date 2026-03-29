<?php
require_once "../config.php";

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

// Only super_admin can edit other admins
if ($_SESSION['admin_role'] !== 'super_admin') {
    $_SESSION['error_message'] = "You do not have permission to access this page.";
    header("Location: dashboard.php");
    exit();
}

$admin_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$message = '';
$errors = [];
$success = false;

if ($admin_id <= 0) {
    $_SESSION['error_message'] = "Invalid admin ID.";
    header("Location: manage_admins.php");
    exit();
}

// Check if admin exists and fetch their data
$admin_stmt = $conn->prepare("SELECT * FROM admins WHERE id = ?");
$admin_stmt->bind_param("i", $admin_id);
$admin_stmt->execute();
$admin_result = $admin_stmt->get_result();
$admin = $admin_result->fetch_assoc();
$admin_stmt->close();

if (!$admin) {
    $_SESSION['error_message'] = "Admin not found.";
    header("Location: manage_admins.php");
    exit();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF token validation
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errors[] = "Security token validation failed. Please try again.";
    } else {
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $role = trim($_POST['role'] ?? '');
        $status = trim($_POST['status'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $password_confirm = trim($_POST['password_confirm'] ?? '');

        // Validation
        if (empty($first_name)) {
            $errors[] = "First name is required.";
        }
        if (empty($last_name)) {
            $errors[] = "Last name is required.";
        }
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Valid email address is required.";
        }
        if (!in_array($role, ['admin', 'super_admin', 'moderator'])) {
            $errors[] = "Invalid role selected.";
        }
        if (!in_array($status, ['active', 'inactive', 'suspended'])) {
            $errors[] = "Invalid status selected.";
        }

        // Check email uniqueness (excluding current admin)
        if ($email !== $admin['email']) {
            $email_check = $conn->prepare("SELECT id FROM admins WHERE email = ?");
            $email_check->bind_param("s", $email);
            $email_check->execute();
            if ($email_check->get_result()->num_rows > 0) {
                $errors[] = "Email address already in use.";
            }
            $email_check->close();
        }

        // Password validation if provided
        if (!empty($password)) {
            if (strlen($password) < 8) {
                $errors[] = "Password must be at least 8 characters long.";
            }
            if ($password !== $password_confirm) {
                $errors[] = "Passwords do not match.";
            }
        }

        // Process update if no errors
        if (empty($errors)) {
            try {
                // Prepare update query
                if (!empty($password)) {
                    // Hash the new password
                    $hashed_password = password_hash($password, PASSWORD_BCRYPT);
                    
                    $update_stmt = $conn->prepare(
                        "UPDATE admins SET first_name = ?, last_name = ?, email = ?, phone = ?, 
                                         department = ?, role = ?, status = ?, password = ?, updated_at = NOW()
                         WHERE id = ?"
                    );
                    $update_stmt->bind_param(
                        "ssssssssi",
                        $first_name, $last_name, $email, $phone,
                        $department, $role, $status, $hashed_password, $admin_id
                    );
                } else {
                    // Update without password change
                    $update_stmt = $conn->prepare(
                        "UPDATE admins SET first_name = ?, last_name = ?, email = ?, phone = ?, 
                                         department = ?, role = ?, status = ?, updated_at = NOW()
                         WHERE id = ?"
                    );
                    $update_stmt->bind_param(
                        "sssssssi",
                        $first_name, $last_name, $email, $phone,
                        $department, $role, $status, $admin_id
                    );
                }

                if ($update_stmt->execute()) {
                    // Also update in users table if email or name changed
                    $user_stmt = $conn->prepare(
                        "UPDATE users SET first_name = ?, last_name = ?, email = ? WHERE user_id = ?"
                    );
                    $user_stmt->bind_param(
                        "sssi",
                        $first_name, $last_name, $email, $admin['user_id']
                    );
                    $user_stmt->execute();
                    $user_stmt->close();

                    // Log the update action
                    $old_values = json_encode([
                        'first_name' => $admin['first_name'],
                        'last_name' => $admin['last_name'],
                        'email' => $admin['email'],
                        'role' => $admin['role'],
                        'status' => $admin['status']
                    ]);
                    $new_values = json_encode([
                        'first_name' => $first_name,
                        'last_name' => $last_name,
                        'email' => $email,
                        'role' => $role,
                        'status' => $status
                    ]);

                    $log_stmt = $conn->prepare(
                        "INSERT INTO admin_logs (admin_id, action, entity_type, entity_id, old_values, new_values, 
                                               description, status, ip_address, user_agent)
                         VALUES (?, 'admin_updated', 'admins', ?, ?, ?, ?, 'success', ?, ?)"
                    );

                    $current_admin = $_SESSION['admin_id'];
                    $description = "Updated admin: $first_name $last_name";
                    $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
                    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';

                    $log_stmt->bind_param(
                        "iissss",
                        $current_admin, $admin_id, $old_values, $new_values,
                        $description, $ip, $user_agent
                    );
                    $log_stmt->execute();
                    $log_stmt->close();

                    $success = true;
                    $message = "Admin account updated successfully!";
                    
                    // Refresh admin data
                    $admin_stmt = $conn->prepare("SELECT * FROM admins WHERE id = ?");
                    $admin_stmt->bind_param("i", $admin_id);
                    $admin_stmt->execute();
                    $admin = $admin_stmt->get_result()->fetch_assoc();
                    $admin_stmt->close();
                } else {
                    $errors[] = "Failed to update admin account. Please try again.";
                }

                $update_stmt->close();
            } catch (Exception $e) {
                $errors[] = "Database error: " . $e->getMessage();
            }
        }
    }
}

// Generate CSRF token if not present
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Admin - TeleMedics Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #667eea;
            --secondary: #764ba2;
            --success: #48bb78;
            --danger: #f56565;
            --dark: #1a202c;
            --light: #f7fafc;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, var(--light) 0%, #e6e6ff 100%);
            min-height: 100vh;
            padding-bottom: 50px;
        }

        .navbar {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            box-shadow: 0 4px 20px rgba(102, 126, 234, 0.2);
            padding: 15px 0;
        }

        .navbar-brand {
            font-weight: 700;
            font-size: 22px;
        }

        .logout-btn {
            background-color: rgba(255,255,255,0.2);
            border: 1px solid rgba(255,255,255,0.3);
            color: white;
            padding: 8px 16px;
            border-radius: 6px;
            transition: all 0.3s;
        }

        .logout-btn:hover {
            background-color: var(--danger);
            border-color: var(--danger);
        }

        .container {
            max-width: 800px;
            padding: 30px 20px;
        }

        .page-header {
            background: white;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            border-left: 5px solid var(--primary);
        }

        .page-header h1 {
            color: var(--dark);
            margin-bottom: 5px;
            font-weight: 700;
        }

        .section {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 8px;
            display: block;
        }

        .form-control {
            border: 2px solid #e2e8f0;
            border-radius: 6px;
            padding: 12px 15px;
            font-size: 14px;
            transition: all 0.3s;
        }

        .form-control:focus {
            border-color: var(--primary);
            outline: none;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .alert {
            border-radius: 8px;
            border: none;
            margin-bottom: 20px;
        }

        .alert-success {
            background: #dcfce7;
            color: #166534;
            padding: 15px 20px;
        }

        .alert-danger {
            background: #fee2e2;
            color: #991b1b;
            padding: 15px 20px;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border: none;
            padding: 12px 30px;
            font-weight: 600;
            border-radius: 6px;
            transition: all 0.3s;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.3);
            color: white;
        }

        .btn-secondary {
            background: #e2e8f0;
            border: none;
            color: #4a5568;
            padding: 12px 30px;
            font-weight: 600;
            border-radius: 6px;
            transition: all 0.3s;
        }

        .btn-secondary:hover {
            background: #cbd5e0;
            color: #2d3748;
        }

        .form-actions {
            display: flex;
            gap: 10px;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 2px solid var(--light);
        }

        .password-section {
            background: #f9fafb;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
            border: 2px dashed #e2e8f0;
        }

        .password-note {
            font-size: 12px;
            color: #718096;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }

            .form-actions {
                flex-direction: column;
            }

            .btn-primary, .btn-secondary {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-shield-alt"></i> TeleMedics Admin
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php"><i class="fas fa-chart-line"></i> Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="manage_admins.php"><i class="fas fa-users-cog"></i> Manage Admins</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="activity_logs.php"><i class="fas fa-history"></i> Activity Logs</a>
                    </li>
                    <li class="nav-item ms-3">
                        <a href="logout.php" class="logout-btn">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container">
        <!-- Page Header -->
        <div class="page-header">
            <a href="manage_admins.php" style="text-decoration: none; color: var(--primary); margin-bottom: 10px; display: inline-flex; align-items: center; gap: 5px;">
                <i class="fas fa-arrow-left"></i> Back to Manage Admins
            </a>
            <h1><i class="fas fa-user-edit"></i> Edit Admin Account</h1>
            <p class="text-muted mb-0">Update admin information and permissions</p>
        </div>

        <!-- Section -->
        <div class="section">
            <!-- Message Display -->
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <strong><i class="fas fa-exclamation-circle"></i> Errors found:</strong>
                    <ul style="margin-bottom: 0; margin-top: 10px;">
                        <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <!-- Edit Form -->
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                <!-- Name Row -->
                <div class="form-row">
                    <div class="form-group">
                        <label for="first_name" class="form-label">First Name *</label>
                        <input type="text" class="form-control" id="first_name" name="first_name" 
                               value="<?php echo htmlspecialchars($admin['first_name'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="last_name" class="form-label">Last Name *</label>
                        <input type="text" class="form-control" id="last_name" name="last_name" 
                               value="<?php echo htmlspecialchars($admin['last_name'] ?? ''); ?>" required>
                    </div>
                </div>

                <!-- Contact Row -->
                <div class="form-row">
                    <div class="form-group">
                        <label for="email" class="form-label">Email Address *</label>
                        <input type="email" class="form-control" id="email" name="email" 
                               value="<?php echo htmlspecialchars($admin['email'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="phone" class="form-label">Phone Number</label>
                        <input type="tel" class="form-control" id="phone" name="phone" 
                               value="<?php echo htmlspecialchars($admin['phone'] ?? ''); ?>">
                    </div>
                </div>

                <!-- Admin Details Row -->
                <div class="form-row">
                    <div class="form-group">
                        <label for="department" class="form-label">Department</label>
                        <input type="text" class="form-control" id="department" name="department" 
                               value="<?php echo htmlspecialchars($admin['department'] ?? ''); ?>" 
                               placeholder="e.g., System Administration">
                    </div>
                    <div class="form-group">
                        <label for="role" class="form-label">Role *</label>
                        <select class="form-control" id="role" name="role" required>
                            <option value="">Select Role</option>
                            <option value="super_admin" <?php echo $admin['role'] === 'super_admin' ? 'selected' : ''; ?>>Super Admin</option>
                            <option value="admin" <?php echo $admin['role'] === 'admin' ? 'selected' : ''; ?>>Admin</option>
                            <option value="moderator" <?php echo $admin['role'] === 'moderator' ? 'selected' : ''; ?>>Moderator</option>
                        </select>
                    </div>
                </div>

                <!-- Status -->
                <div class="form-group">
                    <label for="status" class="form-label">Account Status *</label>
                    <select class="form-control" id="status" name="status" required>
                        <option value="active" <?php echo $admin['status'] === 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo $admin['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        <option value="suspended" <?php echo $admin['status'] === 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                    </select>
                </div>

                <!-- Password Change Section -->
                <div class="password-section">
                    <div class="password-note">
                        <i class="fas fa-lock"></i> Leave blank to keep current password
                    </div>

                    <div class="form-row">
                        <div class="form-group mb-0">
                            <label for="password" class="form-label">New Password</label>
                            <input type="password" class="form-control" id="password" name="password" 
                                   placeholder="Min 8 characters">
                        </div>
                        <div class="form-group mb-0">
                            <label for="password_confirm" class="form-label">Confirm Password</label>
                            <input type="password" class="form-control" id="password_confirm" name="password_confirm" 
                                   placeholder="Confirm new password">
                        </div>
                    </div>
                </div>

                <!-- Form Actions -->
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Save Changes
                    </button>
                    <a href="manage_admins.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>