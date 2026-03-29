<?php
require_once "../config.php";

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$admin_id = $_SESSION['admin_id'];
$admin_role = $_SESSION['admin_role'] ?? 'user';

$page = intval($_GET['page'] ?? 1);
$limit = 20;
$offset = ($page - 1) * $limit;
$filter_status = $_GET['status'] ?? '';
$filter_doctor = $_GET['doctor'] ?? '';
$filter_patient = $_GET['patient'] ?? '';
$filter_date = $_GET['date'] ?? '';

$message = '';
$error = '';
$success = false;

// Handle appointment updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = "Security token validation failed.";
    } else {
        $action = $_POST['action'] ?? '';
        $appointment_id = intval($_POST['appointment_id'] ?? 0);

        if ($action === 'update' && $appointment_id > 0) {
            $status = trim($_POST['status'] ?? '');
            $appointment_date = trim($_POST['appointment_date'] ?? '');
            $appointment_time = trim($_POST['appointment_time'] ?? '');
            $consultation_type = trim($_POST['consultation_type'] ?? '');
            $notes = trim($_POST['notes'] ?? '');

            if (empty($status) || empty($appointment_date) || empty($appointment_time)) {
                $error = "Status, date, and time are required.";
            } elseif (!in_array($status, ['scheduled', 'completed', 'cancelled', 'pending'])) {
                $error = "Invalid status.";
            } else {
                try {
                    // Get old values for logging
                    $old_stmt = $conn->prepare("
                        SELECT appointment_date, appointment_time, status, consultation_type, notes
                        FROM appointments WHERE appointment_id = ?
                    ");
                    $old_stmt->bind_param("i", $appointment_id);
                    $old_stmt->execute();
                    $old_result = $old_stmt->get_result();
                    $old_data = $old_result->fetch_assoc();
                    $old_stmt->close();

                    // Update appointment
                    $update_stmt = $conn->prepare("
                        UPDATE appointments 
                        SET appointment_date = ?, appointment_time = ?, status = ?, 
                            consultation_type = ?, notes = ?, updated_at = NOW()
                        WHERE appointment_id = ?
                    ");
                    $update_stmt->bind_param(
                        "sssssi",
                        $appointment_date, $appointment_time, $status,
                        $consultation_type, $notes, $appointment_id
                    );

                    if ($update_stmt->execute()) {
                        $old_values = json_encode([
                            'status' => $old_data['status'],
                            'appointment_date' => $old_data['appointment_date'],
                            'appointment_time' => $old_data['appointment_time'],
                            'consultation_type' => $old_data['consultation_type']
                        ]);
                        $new_values = json_encode([
                            'status' => $status,
                            'appointment_date' => $appointment_date,
                            'appointment_time' => $appointment_time,
                            'consultation_type' => $consultation_type
                        ]);

                        logAdminAction($conn, $admin_id, 'appointment_updated', 'appointments', 
                                     $appointment_id, $old_values, $new_values, 
                                     "Updated appointment #$appointment_id", 'success');

                        $success = true;
                        $message = "Appointment updated successfully!";
                    } else {
                        $error = "Failed to update appointment.";
                    }
                    $update_stmt->close();
                } catch (Exception $e) {
                    $error = "Database error: " . $e->getMessage();
                }
            }
        } elseif ($action === 'cancel' && $appointment_id > 0) {
            try {
                // Get appointment details for logging
                $get_stmt = $conn->prepare("SELECT * FROM appointments WHERE appointment_id = ?");
                $get_stmt->bind_param("i", $appointment_id);
                $get_stmt->execute();
                $apt = $get_stmt->get_result()->fetch_assoc();
                $get_stmt->close();

                // Cancel appointment
                $cancel_stmt = $conn->prepare("
                    UPDATE appointments SET status = 'cancelled', updated_at = NOW() WHERE appointment_id = ?
                ");
                $cancel_stmt->bind_param("i", $appointment_id);

                if ($cancel_stmt->execute()) {
                    logAdminAction($conn, $admin_id, 'appointment_cancelled', 'appointments',
                                 $appointment_id, json_encode(['status' => $apt['status']]),
                                 json_encode(['status' => 'cancelled']),
                                 "Cancelled appointment #$appointment_id", 'success');

                    $success = true;
                    $message = "Appointment cancelled successfully!";
                } else {
                    $error = "Failed to cancel appointment.";
                }
                $cancel_stmt->close();
            } catch (Exception $e) {
                $error = "Database error: " . $e->getMessage();
            }
        }
    }
}

// Build query with filters
$where_clauses = [];
$params = [];
$param_types = '';

if (!empty($filter_status)) {
    $where_clauses[] = "a.status = ?";
    $params[] = $filter_status;
    $param_types .= 's';
}

if (!empty($filter_doctor)) {
    $where_clauses[] = "a.doctor_id = ?";
    $params[] = intval($filter_doctor);
    $param_types .= 'i';
}

if (!empty($filter_patient)) {
    $where_clauses[] = "a.patient_id = ?";
    $params[] = intval($filter_patient);
    $param_types .= 'i';
}

if (!empty($filter_date)) {
    $where_clauses[] = "DATE(a.appointment_date) = ?";
    $params[] = $filter_date;
    $param_types .= 's';
}

$where_sql = !empty($where_clauses) ? "WHERE " . implode(" AND ", $where_clauses) : "";

// Get total appointments
$count_sql = "SELECT COUNT(*) as total FROM appointments a $where_sql";
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($param_types, ...$params);
}
$count_stmt->execute();
$count_result = $count_stmt->get_result()->fetch_assoc();
$total_appointments = $count_result['total'] ?? 0;
$total_pages = ceil($total_appointments / $limit);
$count_stmt->close();

// Fetch appointments
$sql = "SELECT a.appointment_id AS id, a.patient_id, a.doctor_id, a.appointment_date, a.appointment_time,
               a.appointment_type AS consultation_type, a.status, a.created_at,
               p.first_name as patient_first_name, p.last_name as patient_last_name, p.email as patient_email,
               d.first_name as doctor_first_name, d.last_name as doctor_last_name, d.email as doctor_email
        FROM appointments a
        LEFT JOIN users p ON a.patient_id = p.user_id
        LEFT JOIN users d ON a.doctor_id = d.user_id
        $where_sql
        ORDER BY a.appointment_date DESC, a.appointment_time DESC
        LIMIT ? OFFSET ?";

$params[] = $limit;
$param_types .= 'i';
$params[] = $offset;
$param_types .= 'i';

$stmt = $conn->prepare($sql);
if (!empty($param_types)) {
    $stmt->bind_param($param_types, ...$params);
}
$stmt->execute();
$appointments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?? [];
$stmt->close();

// Get doctors for filter
$doctors = [];
$doctors_result = $conn->query("SELECT user_id, first_name, last_name FROM users WHERE role = 'doctor' ORDER BY first_name");
if ($doctors_result) {
    $doctors = $doctors_result->fetch_all(MYSQLI_ASSOC) ?? [];
}

// Get patients for filter
$patients = [];
$patients_result = $conn->query("SELECT user_id, first_name, last_name FROM users WHERE role = 'patient' ORDER BY first_name");
if ($patients_result) {
    $patients = $patients_result->fetch_all(MYSQLI_ASSOC) ?? [];
}

// Generate CSRF token if not present
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get status color
function getStatusColor($status) {
    switch ($status) {
        case 'scheduled': return 'info';
        case 'completed': return 'success';
        case 'cancelled': return 'danger';
        case 'pending': return 'warning';
        default: return 'secondary';
    }
}

function getStatusIcon($status) {
    switch ($status) {
        case 'scheduled': return 'fa-calendar-check';
        case 'completed': return 'fa-check-circle';
        case 'cancelled': return 'fa-times-circle';
        case 'pending': return 'fa-clock';
        default: return 'fa-minus-circle';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Appointments - TeleMedics Admin</title>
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
            margin-bottom: 5px;
            font-weight: 700;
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

        .filters {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
            padding: 20px;
            background: var(--light);
            border-radius: 8px;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-group label {
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            color: #718096;
            margin-bottom: 8px;
        }

        .filter-group input,
        .filter-group select {
            border: 2px solid #e2e8f0;
            border-radius: 6px;
            padding: 8px 12px;
            font-size: 14px;
        }

        .filter-group input:focus,
        .filter-group select:focus {
            border-color: var(--primary);
            outline: none;
        }

        .filter-buttons {
            display: flex;
            gap: 10px;
            align-items: flex-end;
        }

        .filter-buttons button {
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-filter {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
        }

        .btn-filter:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.3);
        }

        .btn-clear {
            background: #e2e8f0;
            color: #4a5568;
        }

        .btn-clear:hover {
            background: #cbd5e0;
        }

        .table-container {
            overflow-x: auto;
        }

        .appointment-table {
            width: 100%;
            border-collapse: collapse;
        }

        .appointment-table thead {
            background: var(--light);
            border-bottom: 2px solid #e2e8f0;
        }

        .appointment-table thead th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: var(--dark);
            font-size: 14px;
        }

        .appointment-table tbody tr {
            border-bottom: 1px solid #e2e8f0;
            transition: all 0.2s;
        }

        .appointment-table tbody tr:hover {
            background: var(--light);
        }

        .appointment-table tbody td {
            padding: 15px;
            font-size: 14px;
            color: #4a5568;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-badge i {
            margin-right: 5px;
        }

        .doctor-info, .patient-info {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .doctor-info strong, .patient-info strong {
            color: var(--dark);
            font-weight: 600;
        }

        .doctor-info small, .patient-info small {
            color: #a0aec0;
            font-size: 12px;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            transition: all 0.2s;
            font-weight: 600;
        }

        .btn-edit {
            background: #3182ce;
            color: white;
        }

        .btn-edit:hover {
            background: #2c5aa0;
            transform: translateY(-2px);
        }

        .btn-cancel {
            background: #f56565;
            color: white;
        }

        .btn-cancel:hover {
            background: #e53e3e;
            transform: translateY(-2px);
        }

        .alert {
            border-radius: 8px;
            border: none;
            margin-bottom: 20px;
        }

        .alert-success {
            background: #dcfce7;
            color: #166534;
        }

        .alert-danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .appointment-count {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: inline-block;
        }

        .pagination {
            margin-top: 30px;
            justify-content: center;
        }

        .pagination .page-link {
            color: var(--primary);
            border-color: #e2e8f0;
        }

        .pagination .page-item.active .page-link {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border-color: var(--primary);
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
            .filters {
                grid-template-columns: 1fr;
            }

            .filter-buttons {
                flex-direction: column;
            }

            .filter-buttons button {
                width: 100%;
            }

            .action-buttons {
                flex-direction: column;
            }

            .btn-sm {
                width: 100%;
            }

            .appointment-table {
                font-size: 12px;
            }

            .appointment-table thead th,
            .appointment-table tbody td {
                padding: 10px;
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
                        <a class="nav-link active" href="manage_appointments.php"><i class="fas fa-calendar"></i> Appointments</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="activity_logs.php"><i class="fas fa-history"></i> Logs</a>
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
            <h1><i class="fas fa-calendar-check"></i> Manage Appointments</h1>
            <p class="text-muted mb-0">View, edit, and manage all patient appointments</p>
        </div>

        <!-- Messages -->
        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- Section -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-filter"></i> Filter Appointments
            </div>

            <!-- Filters -->
            <form method="GET" action="">
                <div class="filters">
                    <div class="filter-group">
                        <label for="status">Status</label>
                        <select name="status" id="status">
                            <option value="">All Statuses</option>
                            <option value="scheduled" <?php echo $filter_status === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                            <option value="pending" <?php echo $filter_status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="completed" <?php echo $filter_status === 'completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="cancelled" <?php echo $filter_status === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label for="doctor">Doctor</label>
                        <select name="doctor" id="doctor">
                            <option value="">All Doctors</option>
                            <?php foreach ($doctors as $d): ?>
                            <option value="<?php echo $d['id']; ?>" <?php echo $filter_doctor == $d['id'] ? 'selected' : ''; ?>>
                                Dr. <?php echo htmlspecialchars($d['first_name'] . ' ' . $d['last_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label for="patient">Patient</label>
                        <select name="patient" id="patient">
                            <option value="">All Patients</option>
                            <?php foreach ($patients as $p): ?>
                            <option value="<?php echo $p['id']; ?>" <?php echo $filter_patient == $p['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label for="date">Date</label>
                        <input type="date" name="date" id="date" value="<?php echo htmlspecialchars($filter_date); ?>">
                    </div>

                    <div class="filter-buttons">
                        <button type="submit" class="btn-filter">
                            <i class="fas fa-search"></i> Filter
                        </button>
                        <a href="manage_appointments.php" class="btn-clear">
                            <i class="fas fa-redo"></i> Clear
                        </a>
                    </div>
                </div>
            </form>

            <div class="appointment-count">
                <i class="fas fa-database"></i> Showing <?php echo count($appointments); ?> of <?php echo $total_appointments; ?> total appointments
            </div>

            <!-- Appointments Table -->
            <div class="table-container">
                <?php if (!empty($appointments)): ?>
                    <table class="appointment-table">
                        <thead>
                            <tr>
                                <th>Date & Time</th>
                                <th>Doctor</th>
                                <th>Patient</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $apt): ?>
                            <tr>
                                <td>
                                    <strong><?php echo date('M d, Y', strtotime($apt['appointment_date'])); ?></strong><br>
                                    <small><?php echo date('H:i', strtotime($apt['appointment_time'])); ?></small>
                                </td>
                                <td>
                                    <div class="doctor-info">
                                        <strong>Dr. <?php echo htmlspecialchars(($apt['doctor_first_name'] ?? 'Unknown') . ' ' . ($apt['doctor_last_name'] ?? '')); ?></strong>
                                        <small><?php echo htmlspecialchars($apt['doctor_email'] ?? 'N/A'); ?></small>
                                    </div>
                                </td>
                                <td>
                                    <div class="patient-info">
                                        <strong><?php echo htmlspecialchars(($apt['patient_first_name'] ?? 'Unknown') . ' ' . ($apt['patient_last_name'] ?? '')); ?></strong>
                                        <small><?php echo htmlspecialchars($apt['patient_email'] ?? 'N/A'); ?></small>
                                    </div>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $apt['consultation_type'] ?? 'N/A'))); ?>
                                </td>
                                <td>
                                    <span class="status-badge bg-<?php echo getStatusColor($apt['status']); ?>">
                                        <i class="fas <?php echo getStatusIcon($apt['status']); ?>"></i>
                                        <?php echo ucfirst($apt['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button type="button" class="btn-sm btn-edit" data-bs-toggle="modal" 
                                                data-bs-target="#editModal<?php echo $apt['id']; ?>">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                        <?php if ($apt['status'] !== 'cancelled'): ?>
                                        <form method="POST" action="" style="display: inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="appointment_id" value="<?php echo $apt['id']; ?>">
                                            <button type="submit" class="btn-sm btn-cancel" 
                                                    onclick="return confirm('Are you sure you want to cancel this appointment?')">
                                                <i class="fas fa-times"></i> Cancel
                                            </button>
                                        </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>

                            <!-- Edit Modal -->
                            <div class="modal fade" id="editModal<?php echo $apt['id']; ?>" tabindex="-1">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <form method="POST" action="">
                                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                            <input type="hidden" name="action" value="update">
                                            <input type="hidden" name="appointment_id" value="<?php echo $apt['id']; ?>">

                                            <div class="modal-header">
                                                <h5 class="modal-title">Edit Appointment</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>

                                            <div class="modal-body">
                                                <div class="mb-3">
                                                    <label for="doctor_name<?php echo $apt['id']; ?>" class="form-label">Doctor</label>
                                                    <input type="text" class="form-control" id="doctor_name<?php echo $apt['id']; ?>" 
                                                           value="Dr. <?php echo htmlspecialchars(($apt['doctor_first_name'] ?? '') . ' ' . ($apt['doctor_last_name'] ?? '')); ?>" disabled>
                                                </div>

                                                <div class="mb-3">
                                                    <label for="patient_name<?php echo $apt['id']; ?>" class="form-label">Patient</label>
                                                    <input type="text" class="form-control" id="patient_name<?php echo $apt['id']; ?>" 
                                                           value="<?php echo htmlspecialchars(($apt['patient_first_name'] ?? '') . ' ' . ($apt['patient_last_name'] ?? '')); ?>" disabled>
                                                </div>

                                                <div class="mb-3">
                                                    <label for="appointment_date<?php echo $apt['id']; ?>" class="form-label">Date</label>
                                                    <input type="date" class="form-control" name="appointment_date" 
                                                           id="appointment_date<?php echo $apt['id']; ?>"
                                                           value="<?php echo htmlspecialchars($apt['appointment_date']); ?>" required>
                                                </div>

                                                <div class="mb-3">
                                                    <label for="appointment_time<?php echo $apt['id']; ?>" class="form-label">Time</label>
                                                    <input type="time" class="form-control" name="appointment_time"
                                                           id="appointment_time<?php echo $apt['id']; ?>"
                                                           value="<?php echo htmlspecialchars($apt['appointment_time']); ?>" required>
                                                </div>

                                                <div class="mb-3">
                                                    <label for="consultation_type<?php echo $apt['id']; ?>" class="form-label">Consultation Type</label>
                                                    <select class="form-control" name="consultation_type" id="consultation_type<?php echo $apt['id']; ?>">
                                                        <option value="video_call" <?php echo $apt['consultation_type'] === 'video_call' ? 'selected' : ''; ?>>Video Call</option>
                                                        <option value="text_chat" <?php echo $apt['consultation_type'] === 'text_chat' ? 'selected' : ''; ?>>Text Chat</option>
                                                        <option value="phone_call" <?php echo $apt['consultation_type'] === 'phone_call' ? 'selected' : ''; ?>>Phone Call</option>
                                                    </select>
                                                </div>

                                                <div class="mb-3">
                                                    <label for="status<?php echo $apt['id']; ?>" class="form-label">Status</label>
                                                    <select class="form-control" name="status" id="status<?php echo $apt['id']; ?>" required>
                                                        <option value="scheduled" <?php echo $apt['status'] === 'scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                                                        <option value="pending" <?php echo $apt['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                        <option value="completed" <?php echo $apt['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                                    </select>
                                                </div>

                                                <div class="mb-3">
                                                    <label for="notes<?php echo $apt['id']; ?>" class="form-label">Notes</label>
                                                    <textarea class="form-control" name="notes" id="notes<?php echo $apt['id']; ?>" rows="3"><?php echo htmlspecialchars($apt['notes'] ?? ''); ?></textarea>
                                                </div>
                                            </div>

                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                <button type="submit" class="btn" style="background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%); color: white;">
                                                    Save Changes
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <nav>
                        <ul class="pagination">
                            <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=1<?php echo !empty($filter_status) ? '&status=' . urlencode($filter_status) : ''; ?>">
                                    <i class="fas fa-chevron-left"></i> First
                                </a>
                            </li>
                            <?php endif; ?>

                            <li class="page-item active">
                                <span class="page-link"><?php echo $page; ?> / <?php echo $total_pages; ?></span>
                            </li>

                            <?php if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo !empty($filter_status) ? '&status=' . urlencode($filter_status) : ''; ?>">
                                    Last <i class="fas fa-chevron-right"></i>
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                    <?php endif; ?>

                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <p>No appointments found</p>
                        <small class="text-muted">Try adjusting your filters</small>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
