<?php
require_once "security_init.php";

// Require authentication and admin role
requireAuth();
requireRole('admin');

$current_admin_id = $_SESSION['user_id'];
$message = "";
$message_type = "";
$form_action = ""; // create or edit

// Handle create new user (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_user'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Security token mismatch. Please try again.";
        $message_type = "error";
    } else {
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $password_confirm = $_POST['password_confirm'] ?? '';
        $phone = trim($_POST['phone'] ?? '');
        $role = $_POST['role'] ?? 'patient';

        // Validation
        $errors = [];
        if (empty($first_name)) $errors['first_name'] = 'First name is required';
        if (empty($last_name)) $errors['last_name'] = 'Last name is required';
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Valid email is required';
        }
        if (empty($password)) {
            $errors['password'] = 'Password is required';
        } elseif (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters';
        } elseif ($password !== $password_confirm) {
            $errors['password'] = 'Passwords do not match';
        }
        if (!in_array($role, ['patient', 'doctor', 'admin'])) {
            $errors['role'] = 'Invalid role selected';
        }

        // Check if email exists
        $check_stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
        $check_stmt->bind_param("s", $email);
        $check_stmt->execute();
        if ($check_stmt->get_result()->num_rows > 0) {
            $errors['email'] = 'Email already registered in system';
        }
        $check_stmt->close();

        if (empty($errors)) {
            // Create user
            $password_hash = password_hash($password, PASSWORD_BCRYPT);
            $username = substr($email, 0, strpos($email, '@'));
            
            $stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, password_hash, username, phone, role, created_at) 
                                   VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->bind_param("sssssss", $first_name, $last_name, $email, $password_hash, $username, $phone, $role);
            
            if ($stmt->execute()) {
                $new_user_id = $stmt->insert_id;
                $stmt->close();
                
                // Create notification preferences for new user
                $pref_stmt = $conn->prepare("INSERT INTO notification_preferences (user_id) VALUES (?)");
                $pref_stmt->bind_param("i", $new_user_id);
                $pref_stmt->execute();
                $pref_stmt->close();
                
                // Log activity
                AuthHelper::logActivity($conn, $current_admin_id, 'Create User', "Created new $role account: $email", $_SERVER['REMOTE_ADDR']);
                
                $message = "✓ User '$first_name $last_name' ($role) created successfully!";
                $message_type = "success";
                
                // Clear form
                $_POST = [];
            } else {
                $message = "Failed to create user. Please try again.";
                $message_type = "error";
            }
        } else {
            $message = "Please correct the errors below.";
            $message_type = "error";
        }
    }
}

// Handle delete user (admin only)
if (isset($_GET['delete']) && isset($_GET['csrf_token'])) {
    if ($_GET['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Invalid security token.";
        $message_type = "error";
    } else {
        $delete_id = intval($_GET['delete']);
        
        // Prevent deleting yourself
        if ($delete_id == $current_admin_id) {
            $message = "✗ You cannot delete your own admin account.";
            $message_type = "error";
        } else {
            $stmt = $conn->prepare("DELETE FROM users WHERE user_id = ?");
            $stmt->bind_param("i", $delete_id);
            
            if ($stmt->execute()) {
                AuthHelper::logActivity($conn, $current_admin_id, 'Delete User', "Deleted user ID: $delete_id", $_SERVER['REMOTE_ADDR']);
                $message = "✓ User deleted successfully.";
                $message_type = "success";
            } else {
                $message = "Failed to delete user. Check if user has related records.";
                $message_type = "error";
            }
            $stmt->close();
        }
    }
}

// Fetch all users
$users_query = "SELECT user_id, first_name, last_name, email, phone, username, role, created_at FROM users ORDER BY role DESC, created_at DESC";
$result = $conn->query($users_query);

$users = [];
$fetch_error = "";
if (!$result) {
    $fetch_error = "Unable to load users at this time. Please try again later.";
} else {
    $users = $result->fetch_all(MYSQLI_ASSOC);
}

$total_users = count($users);
$admins = count(array_filter($users, fn($u) => $u['role'] === 'admin'));
$doctors = count(array_filter($users, fn($u) => $u['role'] === 'doctor'));
$patients = count(array_filter($users, fn($u) => $u['role'] === 'patient'));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - TeleMedics Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #667eea;
            --secondary: #764ba2;
            --danger: #f56565;
            --success: #48bb78;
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
            letter-spacing: 0.5px;
        }

        .navbar .logout-btn {
            background-color: rgba(255,255,255,0.2);
            border: 1px solid rgba(255,255,255,0.3);
            color: white;
            padding: 8px 16px;
            border-radius: 6px;
            transition: all 0.3s;
        }

        .navbar .logout-btn:hover {
            background-color: var(--danger);
            border-color: var(--danger);
        }

        .container {
            max-width: 1400px;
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
            margin-bottom: 10px;
            font-weight: 700;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 25px;
        }

        .stat-card {
            background: var(--light);
            padding: 20px;
            border-radius: 8px;
            border-left: 4px solid;
            text-align: center;
        }

        .stat-card.admins { border-color: var(--danger); }
        .stat-card.doctors { border-color: var(--primary); }
        .stat-card.patients { border-color: var(--success); }

        .stat-number {
            font-size: 28px;
            font-weight: 700;
            color: var(--dark);
        }

        .stat-label {
            font-size: 13px;
            color: #718096;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-top: 5px;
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

        .form-error {
            color: var(--danger);
            font-size: 13px;
            margin-top: 5px;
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

        .badge-admin {
            background-color: #fee2e2;
            color: #991b1b;
        }

        .badge-doctor {
            background-color: #dbeafe;
            color: #1e40af;
        }

        .badge-patient {
            background-color: #dcfce7;
            color: #166534;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
        }

        .btn-delete {
            background-color: var(--danger);
            color: white;
            border: none;
            border-radius: 6px;
            padding: 6px 12px;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 12px;
            font-weight: 600;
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

        .form-actions {
            display: flex;
            gap: 10px;
            margin-top: 25px;
        }

        @media (max-width: 768px) {
            .container {
                padding: 15px 10px;
            }

            .section {
                padding: 20px;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .table {
                font-size: 12px;
            }

            .table th, .table td {
                padding: 10px;
            }

            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="admin_dashboard.php">
                <i class="fas fa-shield-alt"></i> TeleMedics Admin
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="admin_dashboard.php"><i class="fas fa-chart-line"></i> Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="manage_users.php"><i class="fas fa-users-cog"></i> Users</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="system_logs.php"><i class="fas fa-server"></i> System Logs</a>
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
            <h1><i class="fas fa-users-cog"></i> User Management Dashboard</h1>
            <p class="text-muted mb-0">Create, manage, and monitor system users</p>
            
            <div class="stats-grid">
                <div class="stat-card admins">
                    <div class="stat-number"><?php echo $admins; ?></div>
                    <div class="stat-label">Administrators</div>
                </div>
                <div class="stat-card doctors">
                    <div class="stat-number"><?php echo $doctors; ?></div>
                    <div class="stat-label">Doctors</div>
                </div>
                <div class="stat-card patients">
                    <div class="stat-number"><?php echo $patients; ?></div>
                    <div class="stat-label">Patients</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $total_users; ?></div>
                    <div class="stat-label">Total Users</div>
                </div>
            </div>
        </div>

        <!-- Messages -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'error'; ?>">
                <i class="fas fa-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Create New User Section -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-user-plus"></i> Create New User
            </div>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="create_user" value="1">

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="first_name">First Name *</label>
                            <input type="text" class="form-control" id="first_name" name="first_name" 
                                   value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>" 
                                   required>
                            <?php if (isset($errors['first_name'])): ?>
                                <div class="form-error"><?php echo $errors['first_name']; ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="last_name">Last Name *</label>
                            <input type="text" class="form-control" id="last_name" name="last_name"
                                   value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>"
                                   required>
                            <?php if (isset($errors['last_name'])): ?>
                                <div class="form-error"><?php echo $errors['last_name']; ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="email">Email Address *</label>
                            <input type="email" class="form-control" id="email" name="email"
                                   value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                                   required>
                            <?php if (isset($errors['email'])): ?>
                                <div class="form-error"><?php echo $errors['email']; ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="phone">Phone Number</label>
                            <input type="tel" class="form-control" id="phone" name="phone"
                                   value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
                                   placeholder="+1234567890">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="password">Password *</label>
                            <input type="password" class="form-control" id="password" name="password"
                                   required>
                            <small class="text-muted">Minimum 8 characters</small>
                            <?php if (isset($errors['password'])): ?>
                                <div class="form-error"><?php echo $errors['password']; ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="password_confirm">Confirm Password *</label>
                            <input type="password" class="form-control" id="password_confirm" name="password_confirm"
                                   required>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group mb-3">
                            <label class="form-label" for="role">Role *</label>
                            <select class="form-select" id="role" name="role" required>
                                <option value="">Select a role...</option>
                                <option value="patient" <?php echo ($_POST['role'] ?? '') === 'patient' ? 'selected' : ''; ?>>Patient</option>
                                <option value="doctor" <?php echo ($_POST['role'] ?? '') === 'doctor' ? 'selected' : ''; ?>>Doctor</option>
                                <option value="admin" <?php echo ($_POST['role'] ?? '') === 'admin' ? 'selected' : ''; ?>>Administrator</option>
                            </select>
                            <?php if (isset($errors['role'])): ?>
                                <div class="form-error"><?php echo $errors['role']; ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn-primary-gradient">
                        <i class="fas fa-user-plus"></i> Create User
                    </button>
                    <button type="reset" class="btn btn-outline-secondary">
                        <i class="fas fa-redo"></i> Reset Form
                    </button>
                </div>
            </form>
        </div>

        <!-- Users List Section -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-list"></i> System Users (<?php echo $total_users; ?>)
            </div>

            <?php if (!empty($fetch_error)): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <?php echo htmlspecialchars($fetch_error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php elseif (!empty($users)): ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Member Since</th>
                                <th>Last Login</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                            <tr>
                                <td><strong>#<?php echo str_pad($user['id'], 4, '0', STR_PAD_LEFT); ?></strong></td>
                                <td><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></td>
                                <td><?php echo htmlspecialchars($user['email']); ?></td>
                                <td><?php echo !empty($user['phone']) ? htmlspecialchars($user['phone']) : '<span class="text-muted">—</span>'; ?></td>
                                <td>
                                    <span class="badge-role badge-<?php echo strtolower($user['role']); ?>">
                                        <?php echo ucfirst($user['role']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($user['is_active']): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                <td><?php echo !empty($user['last_login']) ? date('M d, h:i A', strtotime($user['last_login'])) : '<span class="text-muted">Never</span>'; ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="profile.php?user_id=<?php echo $user['id']; ?>" class="btn btn-sm btn-outline-primary" title="View Profile">
                                            <i class="fas fa-eye"></i> View
                                        </a>
                                        <?php if ($user['id'] !== $current_admin_id): ?>
                                        <a href="?delete=<?php echo $user['id']; ?>&csrf_token=<?php echo $_SESSION['csrf_token']; ?>" 
                                           class="btn-delete" 
                                           onclick="return confirm('Delete user &quot;<?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>&quot;? This action cannot be undone.');"
                                           title="Delete User">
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
                    <i class="fas fa-users-slash"></i>
                    <p>No users found in the system</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>