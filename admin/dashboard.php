<?php
require_once "../config.php";
require_once "../admin_helpers.php";

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$admin_id = $_SESSION['admin_id'];
$admin_email = $_SESSION['admin_email'] ?? 'Unknown';
$admin_role = $_SESSION['admin_role'] ?? 'user';
$admin_name = $_SESSION['admin_name'] ?? 'Admin';

// Initialize default values for all variables
$total_users = 0;
$total_doctors = 0;
$total_patients = 0;
$total_admins = 0;
$total_appointments = 0;
$today_appointments = 0;
$pending_appointments = 0;
$suspended_admins = 0;
$recent_logs = [];
$recent_logins = [];
$system_status = [];

try {
    // Get admin dashboard statistics
    
    // Total users
    $users_result = $conn->query("SELECT COUNT(*) as total FROM users");
    $total_users = $users_result->fetch_assoc()['total'] ?? 0;
    
    // Total doctors
    $doctors_result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'doctor'");
    $total_doctors = $doctors_result->fetch_assoc()['total'] ?? 0;
    
    // Total patients
    $patients_result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role = 'patient'");
    $total_patients = $patients_result->fetch_assoc()['total'] ?? 0;
    
    // Total admins
    $admins_result = $conn->query("SELECT COUNT(*) as total FROM admins");
    $total_admins = $admins_result->fetch_assoc()['total'] ?? 0;
    
    // Total appointments (if table exists)
    $appointments_result = $conn->query("SELECT COUNT(*) as total FROM appointments");
    $total_appointments = $appointments_result->fetch_assoc()['total'] ?? 0;
    
    // Today's appointments
    $today_appointments = $conn->query(
        "SELECT COUNT(*) as total FROM appointments WHERE DATE(appointment_date) = CURDATE()"
    )->fetch_assoc()['total'] ?? 0;
    
    // Pending consultations (if status field exists)
    $pending_result = $conn->query(
        "SELECT COUNT(*) as total FROM appointments WHERE status = 'pending' OR status = 'scheduled'"
    );
    $pending_appointments = $pending_result->fetch_assoc()['total'] ?? 0;
    
    // Recent activity logs
    $recent_logs = [];
    $logs_result = $conn->query(
        "SELECT al.action, al.description, al.created_at, a.first_name, a.last_name
         FROM admin_logs al
         LEFT JOIN admins a ON al.admin_id = a.id
         ORDER BY al.created_at DESC
         LIMIT 10"
    );
    if ($logs_result) {
        $recent_logs = $logs_result->fetch_all(MYSQLI_ASSOC) ?? [];
    }
    
    // Recent admin logins
    $recent_logins = [];
    $logins_result = $conn->query(
        "SELECT a.first_name, a.last_name, a.email, a.last_login
         FROM admins a
         WHERE a.last_login IS NOT NULL
         ORDER BY a.last_login DESC
         LIMIT 5"
    );
    if ($logins_result) {
        $recent_logins = $logins_result->fetch_all(MYSQLI_ASSOC) ?? [];
    }
    
    // System health checks
    $system_status = [];
    
    // Database connection check
    if ($conn && $conn->ping()) {
        $system_status['database'] = ['status' => 'healthy', 'message' => 'Connected'];
    } else {
        $system_status['database'] = ['status' => 'error', 'message' => 'Connection failed'];
    }
    
    // Check if key tables exist
    $tables_to_check = ['users', 'admins', 'appointments', 'admin_logs'];
    $missing_tables = [];
    foreach ($tables_to_check as $table) {
        $check = $conn->query("SELECT 1 FROM $table LIMIT 1");
        if (!$check) {
            $missing_tables[] = $table;
        }
    }
    
    if (empty($missing_tables)) {
        $system_status['tables'] = ['status' => 'healthy', 'message' => 'All key tables present'];
    } else {
        $system_status['tables'] = ['status' => 'warning', 'message' => 'Missing: ' . implode(', ', $missing_tables)];
    }
    
    // Admins with suspended status
    $suspended_result = $conn->query("SELECT COUNT(*) as total FROM admins WHERE status = 'suspended'");
    $suspended_admins = $suspended_result->fetch_assoc()['total'] ?? 0;
    
    if ($suspended_admins > 0) {
        $system_status['security'] = ['status' => 'warning', 'message' => "$suspended_admins suspended account(s)"];
    } else {
        $system_status['security'] = ['status' => 'healthy', 'message' => 'No security issues'];
    }
    
} catch (Exception $e) {
    error_log("Dashboard error: " . $e->getMessage());
}

// Get status badge color
function getStatusColor($status) {
    switch ($status) {
        case 'healthy': return 'success';
        case 'warning': return 'warning';
        case 'error': return 'danger';
        default: return 'secondary';
    }
}

// Get status icon
function getStatusIcon($status) {
    switch ($status) {
        case 'healthy': return 'fa-check-circle';
        case 'warning': return 'fa-exclamation-circle';
        case 'error': return 'fa-times-circle';
        default: return 'fa-question-circle';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #667eea;
            --secondary: #764ba2;
            --success: #48bb78;
            --danger: #f56565;
            --warning: #ed8936;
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
            max-width: 1400px;
            padding: 30px 20px;
        }

        .welcome-section {
            background: white;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            border-left: 5px solid var(--primary);
        }

        .welcome-text h1 {
            color: var(--dark);
            font-weight: 700;
            margin-bottom: 10px;
        }

        .welcome-text p {
            color: #718096;
            margin-bottom: 0;
        }

        .welcome-badge {
            display: inline-block;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-top: 15px;
            text-transform: uppercase;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            margin-bottom: 20px;
            border-top: 4px solid var(--primary);
            transition: all 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.2);
        }

        .stat-icon {
            font-size: 32px;
            color: var(--primary);
            margin-bottom: 15px;
        }

        .stat-value {
            font-size: 32px;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 14px;
            color: #718096;
            font-weight: 600;
        }

        .stat-card.doctors { border-top-color: #3182ce; }
        .stat-card.doctors .stat-icon { color: #3182ce; }

        .stat-card.patients { border-top-color: #38a169; }
        .stat-card.patients .stat-icon { color: #38a169; }

        .stat-card.admins { border-top-color: #d69e2e; }
        .stat-card.admins .stat-icon { color: #d69e2e; }

        .stat-card.appointments { border-top-color: #af02c9; }
        .stat-card.appointments .stat-icon { color: #af02c9; }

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

        .activity-item {
            padding: 15px 0;
            border-bottom: 1px solid var(--light);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-info {
            flex: 1;
        }

        .activity-action {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .activity-user {
            font-size: 12px;
            color: #718096;
        }

        .activity-time {
            font-size: 12px;
            color: #cbd5e0;
            white-space: nowrap;
        }

        .health-check {
            display: flex;
            align-items: center;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            background: var(--light);
        }

        .health-check-icon {
            font-size: 24px;
            margin-right: 15px;
            width: 40px;
            text-align: center;
        }

        .health-check-info {
            flex: 1;
        }

        .health-check-name {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 3px;
        }

        .health-check-status {
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
        }

        .quick-action-btn {
            background: white;
            border: 2px solid var(--light);
            padding: 20px;
            border-radius: 8px;
            text-align: center;
            text-decoration: none;
            color: var(--dark);
            font-weight: 600;
            transition: all 0.3s;
        }

        .quick-action-btn:hover {
            border-color: var(--primary);
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.05) 0%, rgba(118, 75, 162, 0.05) 100%);
            transform: translateY(-3px);
        }

        .quick-action-btn i {
            display: block;
            font-size: 28px;
            color: var(--primary);
            margin-bottom: 10px;
        }

        @media (max-width: 768px) {
            .container {
                padding: 15px 10px;
            }

            .stat-card {
                margin-bottom: 15px;
            }

            .section {
                padding: 20px;
            }

            .activity-item {
                flex-direction: column;
                align-items: flex-start;
            }

            .activity-time {
                margin-top: 10px;
                white-space: normal;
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
                        <a class="nav-link active" href="dashboard.php"><i class="fas fa-chart-line"></i> Dashboard</a>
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
        <!-- Welcome Section -->
        <div class="welcome-section">
            <div class="welcome-text">
                <h1>Welcome back, <?php echo htmlspecialchars($admin_name); ?>! 👋</h1>
                <p>You have administrative access to TeleMedics system. Monitor users, appointments, and system health from here.</p>
                <span class="welcome-badge">
                    <i class="fas fa-shield-alt"></i> <?php echo ucfirst($admin_role); ?>
                </span>
            </div>
        </div>

        <!-- Statistics Grid -->
        <div class="row">
            <div class="col-md-6 col-lg-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                    <div class="stat-value"><?php echo $total_users; ?></div>
                    <div class="stat-label">Total Users</div>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="stat-card doctors">
                    <div class="stat-icon"><i class="fas fa-user-md"></i></div>
                    <div class="stat-value"><?php echo $total_doctors; ?></div>
                    <div class="stat-label">Doctors</div>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="stat-card patients">
                    <div class="stat-icon"><i class="fas fa-patient"></i></div>
                    <div class="stat-value"><?php echo $total_patients; ?></div>
                    <div class="stat-label">Patients</div>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="stat-card appointments">
                    <div class="stat-icon"><i class="fas fa-calendar"></i></div>
                    <div class="stat-value"><?php echo $total_appointments; ?></div>
                    <div class="stat-label">Appointments</div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-bolt"></i> Quick Actions
            </div>
            <div class="quick-actions">
                <?php if ($admin_role === 'super_admin'): ?>
                <a href="manage_admins.php" class="quick-action-btn">
                    <i class="fas fa-user-plus"></i>
                    Create Admin
                </a>
                <?php endif; ?>
                <a href="../manage_users.php" class="quick-action-btn">
                    <i class="fas fa-user-tie"></i>
                    Create User
                </a>
                <a href="activity_logs.php" class="quick-action-btn">
                    <i class="fas fa-history"></i>
                    View Logs
                </a>
                <a href="../manage_appointments.php" class="quick-action-btn">
                    <i class="fas fa-calendar-check"></i>
                    Manage Appointments
                </a>
            </div>
        </div>

        <div class="row">
            <!-- Recent Activity -->
            <div class="col-lg-6">
                <div class="section">
                    <div class="section-title">
                        <i class="fas fa-history"></i> Recent Activity
                    </div>
                    <?php if (!empty($recent_logs)): ?>
                        <?php foreach ($recent_logs as $log): ?>
                        <div class="activity-item">
                            <div class="activity-info">
                                <div class="activity-action">
                                    <?php echo ucfirst(str_replace('_', ' ', $log['action'])); ?>
                                </div>
                                <div class="activity-user">
                                    by <?php echo htmlspecialchars(($log['first_name'] ?? 'System') . ' ' . ($log['last_name'] ?? '')); ?>
                                </div>
                            </div>
                            <div class="activity-time">
                                <?php echo date('M d, H:i', strtotime($log['created_at'])); ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-muted">No recent activity</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- System Health -->
            <div class="col-lg-6">
                <div class="section">
                    <div class="section-title">
                        <i class="fas fa-heartbeat"></i> System Health
                    </div>
                    <?php foreach ($system_status as $check => $info): ?>
                    <div class="health-check">
                        <div class="health-check-icon" style="color: var(--<?php echo getStatusColor($info['status']); ?>);">
                            <i class="fas <?php echo getStatusIcon($info['status']); ?>"></i>
                        </div>
                        <div class="health-check-info">
                            <div class="health-check-name">
                                <?php echo ucfirst($check); ?>
                            </div>
                            <div class="health-check-status" style="color: var(--<?php echo getStatusColor($info['status']); ?>);">
                                <?php echo $info['message']; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Additional Info -->
        <div class="row">
            <div class="col-lg-6">
                <div class="section">
                    <div class="section-title">
                        <i class="fas fa-calendar-alt"></i> Today's Statistics
                    </div>
                    <div class="activity-item">
                        <div class="activity-info">
                            <div class="activity-action">Appointments Today</div>
                        </div>
                        <div class="activity-time" style="white-space: nowrap;">
                            <strong><?php echo $today_appointments; ?></strong>
                        </div>
                    </div>
                    <div class="activity-item">
                        <div class="activity-info">
                            <div class="activity-action">Pending/Scheduled</div>
                        </div>
                        <div class="activity-time" style="white-space: nowrap;">
                            <strong><?php echo $pending_appointments; ?></strong>
                        </div>
                    </div>
                    <div class="activity-item">
                        <div class="activity-info">
                            <div class="activity-action">Active Admin Accounts</div>
                        </div>
                        <div class="activity-time" style="white-space: nowrap;">
                            <strong><?php echo max($total_admins - $suspended_admins, 0); ?></strong>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Admin Logins -->
            <div class="col-lg-6">
                <div class="section">
                    <div class="section-title">
                        <i class="fas fa-sign-in-alt"></i> Recent Admin Logins
                    </div>
                    <?php if (!empty($recent_logins)): ?>
                        <?php foreach ($recent_logins as $login): ?>
                        <div class="activity-item">
                            <div class="activity-info">
                                <div class="activity-action">
                                    <?php echo htmlspecialchars($login['first_name'] . ' ' . $login['last_name']); ?>
                                </div>
                                <div class="activity-user">
                                    <?php echo htmlspecialchars($login['email']); ?>
                                </div>
                            </div>
                            <div class="activity-time">
                                <?php echo !empty($login['last_login']) ? date('M d, H:i', strtotime($login['last_login'])) : 'Never'; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-muted">No login history</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>