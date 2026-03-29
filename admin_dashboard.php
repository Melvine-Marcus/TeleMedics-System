<?php
require_once "security_init.php";

// Require authentication and admin role
requireAuth();
requireRole('admin');

// Include navigation AFTER security checks
require_once __DIR__ . "/includes/navigation.php";

// Fetch system statistics with error handling
$patients = 0;
$doctors = 0;
$appointments = 0;
$records = 0;
$recent_appointments = null;

try {
    $patients_stmt = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE role = 'patient'");
    if (!$patients_stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    $patients_stmt->execute();
    $patients_result = $patients_stmt->get_result()->fetch_assoc();
    $patients = $patients_result['count'] ?? 0;

    $doctors_stmt = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE role = 'doctor'");
    if (!$doctors_stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    $doctors_stmt->execute();
    $doctors_result = $doctors_stmt->get_result()->fetch_assoc();
    $doctors = $doctors_result['count'] ?? 0;

    $appointments_stmt = $conn->prepare("SELECT COUNT(*) as count FROM appointments");
    if (!$appointments_stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    $appointments_stmt->execute();
    $appointments_result = $appointments_stmt->get_result()->fetch_assoc();
    $appointments = $appointments_result['count'] ?? 0;

    $records_stmt = $conn->prepare("SELECT COUNT(*) as count FROM medical_records");
    if (!$records_stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    $records_stmt->execute();
    $records_result = $records_stmt->get_result()->fetch_assoc();
    $records = $records_result['count'] ?? 0;

    // Fetch recent appointments with formatted date
    $recent_stmt = $conn->prepare("SELECT a.id, a.appointment_date, a.status, a.patient_id, a.doctor_id,
                                   u1.first_name as patient_name, u1.last_name as patient_last_name,
                                   u2.first_name as doctor_name, u2.last_name as doctor_last_name
                                   FROM appointments a
                                   JOIN users u1 ON a.patient_id = u1.id
                                   JOIN users u2 ON a.doctor_id = u2.id
                                   ORDER BY a.appointment_date DESC LIMIT 5");
    if (!$recent_stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    $recent_stmt->execute();
    $recent_appointments = $recent_stmt->get_result();
} catch (Exception $e) {
    // Log error and continue with zeros
    error_log("Admin Dashboard Error: " . $e->getMessage());
    $recent_appointments = null;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
    <style>
        body {
            background-color: #f5f5f5;
            font-family: Arial, sans-serif;
        }
        .header {
            background: linear-gradient(135deg, #0055cc, #00b4b4);
            color: white;
            padding: 30px;
            margin-bottom: 30px;
            border-radius: 5px;
        }
        .header h1 {
            margin: 0;
        }
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            text-align: center;
        }
        .stat-number {
            font-size: 2em;
            color: #0055cc;
            font-weight: bold;
        }
        .stat-label {
            color: #666;
            margin-top: 5px;
        }
        .chart-container {
            background: white;
            padding: 20px;
            border-radius: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .recent-table {
            background: white;
            padding: 20px;
            border-radius: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        th {
            background-color: #f9f9f9;
            font-weight: bold;
        }
        .logout-btn {
            float: right;
            margin-top: -50px;
            margin-bottom: 20px;
        }
        a {
            color: #0055cc;
            text-decoration: none;
        }
        a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
<div class="container-fluid">
    <div class="logout-btn">
        <a href="logout.php" class="btn btn-danger">Logout</a>
    </div>

    <div class="header">
        <h1>Welcome, Admin <?php echo htmlspecialchars($_SESSION['user_name'] ?? 'User'); ?></h1>
        <p>System Administration Dashboard</p>
    </div>

    <div class="row">
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-number"><?php echo $patients; ?></div>
                <div class="stat-label">Active Patients</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-number"><?php echo $doctors; ?></div>
                <div class="stat-label">Registered Doctors</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-number"><?php echo $appointments; ?></div>
                <div class="stat-label">Total Appointments</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-number"><?php echo $records; ?></div>
                <div class="stat-label">Medical Records</div>
            </div>
        </div>
    </div>

    <div class="chart-container">
        <h3>System Overview</h3>
        <canvas id="systemChart" style="max-height: 300px;"></canvas>
    </div>

    <div class="recent-table">
        <h3>Recent Appointments</h3>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Patient</th>
                    <th>Doctor</th>
                    <th>Date</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($recent_appointments && $recent_appointments->num_rows > 0): ?>
                    <?php while($row = $recent_appointments->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['id']); ?></td>
                        <td><?php echo htmlspecialchars(($row['patient_name'] ?? '') . ' ' . ($row['patient_last_name'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars(($row['doctor_name'] ?? '') . ' ' . ($row['doctor_last_name'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars(date('M d, Y H:i', strtotime($row['appointment_date']))); ?></td>
                        <td><?php echo htmlspecialchars(ucfirst($row['status'])); ?></td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" style="text-align: center; color: #999;">No recent appointments</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div style="margin-top: 30px; text-align: center;">
        <a href="manage_users.php" class="btn btn-primary">Manage Users</a>
        <a href="manage_appointments.php" class="btn btn-primary">Manage Appointments</a>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
var ctx = document.getElementById('systemChart').getContext('2d');
new Chart(ctx, {
    type: 'bar',
    data: {
        labels: ['Patients', 'Doctors', 'Appointments', 'Medical Records'],
        datasets: [{
            label: 'System Statistics',
            data: [<?php echo $patients; ?>, <?php echo $doctors; ?>, <?php echo $appointments; ?>, <?php echo $records; ?>],
            backgroundColor: [
                'rgba(0, 85, 204, 0.6)',
                'rgba(0, 180, 180, 0.6)',
                'rgba(220, 98, 69, 0.6)',
                'rgba(155, 89, 182, 0.6)'
            ],
            borderColor: [
                'rgba(0, 85, 204, 1)',
                'rgba(0, 180, 180, 1)',
                'rgba(220, 98, 69, 1)',
                'rgba(155, 89, 182, 1)'
            ],
            borderWidth: 1
        }]
    },
    options: {
        responsive: true,
        scales: {
            y: {
                beginAtZero: true
            }
        }
    }
});
</script>
</body>
</html>