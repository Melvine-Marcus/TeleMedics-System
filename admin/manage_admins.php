<?php
require_once "../config.php";
require_once "../admin_helpers.php";

// Check if admin is logged in and has super_admin role
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION['admin_role'] !== 'super_admin') {
    $_SESSION['error_message'] = "You do not have permission to access this page.";
    header("Location: dashboard.php");
    exit();
}

$admin_id = $_SESSION['admin_id'];
$message = '';
$message_type = '';
$errors = [];

// Handle Create Admin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_admin'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Invalid security token.";
        $message_type = 'error';
    } else {
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $phone = trim($_POST['phone'] ?? '');
        $role = $_POST['role'] ?? 'admin';
        $department = trim($_POST['department'] ?? '');

        // Validation
        if (empty($first_name)) $errors[] = "First name is required.";
        if (empty($last_name)) $errors[] = "Last name is required.";
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Valid email is required.";
        if (empty($username)) $errors[] = "Username is required.";
        if (strlen($password) < 8) $errors[] = "Password must be at least 8 characters.";
        if ($password !== $confirm_password) $errors[] = "Passwords do not match.";
        if (!in_array($role, ['admin', 'super_admin', 'moderator'])) $errors[] = "Invalid role selected.";

        // Check if email exists
        if (empty($errors)) {
            $check_sql = "SELECT id FROM admins WHERE email = ? OR username = ?";
            $check_stmt = $conn->prepare($check_sql);
            $check_stmt->bind_param("ss", $email, $username);
            $check_stmt->execute();
            if ($check_stmt->get_result()->num_rows > 0) {
                $errors[] = "Email or username already exists.";
            }
            $check_stmt->close();
        }

        if (empty($errors)) {
            try {
                $password_hash = password_hash($password, PASSWORD_BCRYPT);

                // Create user in users table first
                $user_sql = "INSERT INTO users (first_name, last_name, email, phone, password_hash, username, role, is_active) 
                            VALUES (?, ?, ?, ?, ?, ?, 'admin', 1)";
                $user_stmt = $conn->prepare($user_sql);
                $user_stmt->bind_param("ssssss", $first_name, $last_name, $email, $phone, $password_hash, $username);
                
                if ($user_stmt->execute()) {
                    $user_id = $user_stmt->insert_id;
                    $user_stmt->close();

                    // Create admin in admins table
                    $admin_sql = "INSERT INTO admins (user_id, first_name, last_name, email, phone, username, password, role, department, status) 
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')";
                    $admin_stmt = $conn->prepare($admin_sql);
                    $admin_stmt->bind_param("issssssss", $user_id, $first_name, $last_name, $email, $phone, $username, $password_hash, $role, $department);
                    
                    if ($admin_stmt->execute()) {
                        $admin_stmt->close();

                        // Log the action
                        logAdminAction($conn, $_SESSION['admin_id'], 'admin_created', 'admins', $admin_stmt->insert_id,
                                     null, json_encode(['first_name' => $first_name, 'email' => $email, 'role' => $role]),
                                     "New admin created: $email", 'success');

                        $message = "Admin account created successfully!";
                        $message_type = 'success';
                        $_POST = [];
                    } else {
                        $errors[] = "Failed to create admin account.";
                    }
                } else {
                    $errors[] = "Failed to create user account.";
                }
            } catch (Exception $e) {
                $errors[] = "Error: " . $e->getMessage();
                error_log("Create Admin Error: " . $e->getMessage());
            }
        }

        if (!empty($errors)) {
            $message = implode("<br>", $errors);
            $message_type = 'error';
        }
    }
}

// Handle Delete Admin
if (isset($_GET['delete']) && isset($_GET['csrf_token'])) {
    if ($_GET['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Invalid security token.";
        $message_type = 'error';
    } else {
        $delete_id = intval($_GET['delete']);
        
        // Can't delete yourself
        if ($delete_id === $_SESSION['admin_id']) {
            $message = "You cannot delete your own admin account.";
            $message_type = 'error';
        } else {
            try {
                // Get admin info before deleting
                $get_sql = "SELECT email FROM admins WHERE id = ?";
                $get_stmt = $conn->prepare($get_sql);
                $get_stmt->bind_param("i", $delete_id);
                $get_stmt->execute();
                $admin_info = $get_stmt->get_result()->fetch_assoc();
                $get_stmt->close();

                // Delete sessions first
                $session_sql = "DELETE FROM admin_sessions WHERE admin_id = ?";
                $session_stmt = $conn->prepare($session_sql);
                $session_stmt->bind_param("i", $delete_id);
                $session_stmt->execute();
                $session_stmt->close();

                // Delete from admins table
                $delete_sql = "DELETE FROM admins WHERE id = ?";
                $delete_stmt = $conn->prepare($delete_sql);
                $delete_stmt->bind_param("i", $delete_id);
                
                if ($delete_stmt->execute()) {
                    $delete_stmt->close();

                    // Log the action
                    logAdminAction($conn, $_SESSION['admin_id'], 'admin_deleted', 'admins', $delete_id,
                                 json_encode(['email' => $admin_info['email'] ?? 'Unknown']), null,
                                 "Admin deleted: " . ($admin_info['email'] ?? 'Unknown'), 'success');

                    $message = "Admin account deleted successfully.";
                    $message_type = 'success';
                } else {
                    $message = "Failed to delete admin account.";
                    $message_type = 'error';
                }
            } catch (Exception $e) {
                $message = "Error deleting admin: " . $e->getMessage();
                $message_type = 'error';
            }
        }
    }
}

// Fetch all admins
try {
    $sql = "SELECT id, first_name, last_name, email, role, status, department, created_at, last_login 
            FROM admins ORDER BY created_at DESC";
    $result = $conn->query($sql);
    $admins = $result->fetch_all(MYSQLI_ASSOC) ?? [];
} catch (Exception $e) {
    $message = "Error loading admins: " . $e->getMessage();
    $message_type = 'error';
    $admins = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Admins - TeleMedics Admin</title>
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
            max-width: 1200px;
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

        .alert {
            border-radius: 8px;
            border-left: 4px;
            margin-bottom: 25px;
        }

        .alert-success {
            background: #f0fdf4;
            border-color: var(--success);
            color: #166534;
        }

        .alert-error {
            background: #fef2f2;
            border-color: var(--danger);
            color: #991b1b;
        }

        .section {
            background: white;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .section-title {
            color: var(--dark);
            margin-bottom: 25px;
            font-weight: 700;
            font-size: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            border-bottom: 2px solid var(--light);
            padding-bottom: 15px;
        }

        .section-title i {
            color: var(--primary);
        }

        .form-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 8px;
            font-size: 14px;
        }

        .form-control, .form-select {
            border: 2px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 14px;
            transition: all 0.3s;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
            outline: none;
        }

        .btn-primary-gradient {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border: none;
            color: white;
            padding: 10px 20px;
            border-radius: 6px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-primary-gradient:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.3);
            color: white;
        }

        .form-actions {
            display: flex;
            gap: 10px;
            margin-top: 25px;
        }

        .table-responsive {
            border-radius: 8px;
            overflow: hidden;
        }

        .table {
            margin-bottom: 0;
        }

        .table thead {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
        }

        .table th {
            border: none;
            padding: 15px;
            font-weight: 600;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .table td {
            padding: 15px;
            border-color: #e2e8f0;
            vertical-align: middle;
        }

        .table tbody tr {
            transition: all 0.3s;
        }

        .table tbody tr:hover {
            background-color: var(--light);
        }

        .badge-role {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge-super-admin {
            background-color: #fee2e2;
            color: #991b1b;
        }

        .badge-admin {
            background-color: #dbeafe;
            color: #1e40af;
        }

        .badge-moderator {
            background-color: #fef3c7;
            color: #92400e;
        }

        .badge-status {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-active {
            background: #dcfce7;
            color: #166534;
        }

        .badge-inactive {
            background: #f3f4f6;
            color: #4b5563;
        }

        .badge-suspended {
            background: #fee2e2;
            color: #991b1b;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .btn-delete {
            background-color: var(--danger);
            color: white;
            border: none;
            border-radius: 6px;
            padding: 6px 12px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-delete:hover {
            background-color: #e53e3e;
            transform: scale(1.05);
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #cbd5e0;
        }

        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }

        @media (max-width: 768px) {
            .container {
                padding: 15px 10px;
            }

            .section {
                padding: 20px;
            }

            .action-buttons {
                flex-direction: column;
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
                        <a class="nav-link active" href="manage_admins.php"><i class="fas fa-users-cog"></i> Manage Admins</a>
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
            <h1><i class="fas fa-users-cog"></i> Admin Management</h1>
            <p class="text-muted mb-0">Create, manage, and monitor administrator accounts</p>
        </div>

        <!-- Messages -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'error'; ?>">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <!-- Create Admin Section -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-user-plus"></i> Create New Admin
            </div>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="create_admin" value="1">

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="first_name">First Name *</label>
                            <input type="text" class="form-control" name="first_name" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="last_name">Last Name *</label>
                            <input type="text" class="form-control" name="last_name" required>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="email">Email Address *</label>
                            <input type="email" class="form-control" name="email" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="username">Username *</label>
                            <input type="text" class="form-control" name="username" required>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="password">Password *</label>
                            <input type="password" class="form-control" name="password" required>
                            <small class="text-muted">Minimum 8 characters</small>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="confirm_password">Confirm Password *</label>
                            <input type="password" class="form-control" name="confirm_password" required>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="phone">Phone Number</label>
                            <input type="tel" class="form-control" name="phone" placeholder="+1234567890">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="department">Department</label>
                            <input type="text" class="form-control" name="department" placeholder="e.g., System Administration">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="role">Role *</label>
                            <select class="form-select" name="role" required>
                                <option value="">Select a role...</option>
                                <option value="admin">Admin</option>
                                <option value="moderator">Moderator</option>
                                <option value="super_admin">Super Admin</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary-gradient">
                        <i class="fas fa-user-plus"></i> Create Admin
                    </button>
                    <button type="reset" class="btn btn-outline-secondary">
                        <i class="fas fa-redo"></i> Reset
                    </button>
                </div>
            </form>
        </div>

        <!-- Admins List Section -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-list"></i> All Administrators (<?php echo count($admins); ?>)
            </div>

            <?php if (!empty($admins)): ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Department</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Last Login</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($admins as $admin): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($admin['first_name'] . ' ' . $admin['last_name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($admin['email']); ?></td>
                                <td>
                                    <span class="badge-role badge-<?php echo str_replace('_', '-', strtolower($admin['role'])); ?>">
                                        <?php echo ucfirst(str_replace('_', ' ', $admin['role'])); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($admin['department'] ?? '—'); ?></td>
                                <td>
                                    <span class="badge-status badge-<?php echo strtolower($admin['status']); ?>">
                                        <?php echo ucfirst($admin['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($admin['created_at'])); ?></td>
                                <td><?php echo !empty($admin['last_login']) ? date('M d, H:i', strtotime($admin['last_login'])) : '<span class="text-muted">Never</span>'; ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="edit_admin.php?id=<?php echo $admin['id']; ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                        <?php if ($admin['id'] !== $_SESSION['admin_id']): ?>
                                        <a href="?delete=<?php echo $admin['id']; ?>&csrf_token=<?php echo $_SESSION['csrf_token']; ?>" 
                                           class="btn-delete"
                                           onclick="return confirm('Delete admin &quot;<?php echo htmlspecialchars($admin['first_name'] . ' ' . $admin['last_name']); ?>&quot;? This action cannot be undone.');">
                                            <i class="fas fa-trash"></i> Delete
                                        </a>
                                        <?php else: ?>
                                        <span class="badge bg-warning">You</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-users"></i>
                    <p>No administrators found</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>