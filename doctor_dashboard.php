<?php
require_once "security_init.php";

// Require authentication and doctor role
requireAuth();
requireRole('doctor');

// Include navigation AFTER security checks
require_once __DIR__ . "/includes/navigation.php";

$doctor_id = $_SESSION['user_id'];
$error_message = '';

try {
    // Fetch doctor info from users table
    $sql = "SELECT user_id, first_name, last_name, email, phone, specialization FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();
    $doctor = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$doctor) {
        throw new Exception("Doctor profile not found");
    }

    // Fetch doctor's appointments with patient info
    $sql = "SELECT a.appointment_id AS id, a.appointment_date, a.status, a.appointment_type AS reason,
                   p.first_name as patient_first, p.last_name as patient_last, p.email as patient_email
            FROM appointments a
            JOIN users p ON a.patient_id = p.user_id
            WHERE a.doctor_id = ?
            ORDER BY a.appointment_date DESC";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    $stmt->bind_param("i", $doctor_id);
    $stmt->execute();
    $appointments = $stmt->get_result();
    $stmt->close();

} catch (Exception $e) {
    $error_message = "Error loading dashboard: " . $e->getMessage();
    error_log("Doctor Dashboard Error: " . $e->getMessage());
    $appointments = null;
    $doctor = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doctor Dashboard - TeleMedics</title>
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
            margin-bottom: 10px;
            font-weight: 700;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .info-card {
            background: var(--light);
            padding: 15px;
            border-radius: 8px;
            border-left: 4px solid var(--primary);
        }

        .info-label {
            font-size: 12px;
            color: #718096;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }

        .info-value {
            font-size: 16px;
            color: var(--dark);
            font-weight: 600;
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

        .badge-status {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge-pending {
            background-color: #fef3c7;
            color: #92400e;
        }

        .badge-confirmed {
            background-color: #dbeafe;
            color: #1e40af;
        }

        .badge-completed {
            background-color: #dcfce7;
            color: #166534;
        }

        .badge-cancelled {
            background-color: #fee2e2;
            color: #991b1b;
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

        .alert {
            border-radius: 8px;
            border-left: 4px;
            margin-bottom: 25px;
        }

        .alert-danger {
            background: #fef2f2;
            border-color: var(--danger);
            color: #991b1b;
        }

        @media (max-width: 768px) {
            .container {
                padding: 15px 10px;
            }

            .section {
                padding: 20px;
            }

            .info-grid {
                grid-template-columns: 1fr;
            }

            .table {
                font-size: 12px;
            }

            .table th, .table td {
                padding: 10px;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation bar is provided by navigation.php included at line 7 -->
    
    <div class="container">
        <!-- Error Alert -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <!-- Page Header -->
        <div class="page-header">
            <h1><i class="fas fa-user-md"></i> Doctor Dashboard</h1>
            <p>Welcome, Dr. <?php echo htmlspecialchars(($doctor['first_name'] ?? '') . ' ' . ($doctor['last_name'] ?? '')); ?></p>
            
            <div class="info-grid">
                <div class="info-card">
                    <div class="info-label">Email</div>
                    <div class="info-value"><?php echo htmlspecialchars($doctor['email'] ?? 'N/A'); ?></div>
                </div>
                <div class="info-card">
                    <div class="info-label">Phone</div>
                    <div class="info-value"><?php echo htmlspecialchars($doctor['phone'] ?? 'N/A'); ?></div>
                </div>
                <div class="info-card">
                    <div class="info-label">Specialization</div>
                    <div class="info-value"><?php echo htmlspecialchars($doctor['specialization'] ?? 'General Practitioner'); ?></div>
                </div>
            </div>
        </div>

        <!-- Appointments Section -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-calendar-check"></i> Your Appointments
            </div>

            <?php if ($appointments && $appointments->num_rows > 0): ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Patient</th>
                                <th>Date & Time</th>
                                <th>Reason</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($row = $appointments->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars(($row['patient_first'] ?? '') . ' ' . ($row['patient_last'] ?? '')); ?></strong>
                                    <br>
                                    <small class="text-muted"><?php echo htmlspecialchars($row['patient_email'] ?? ''); ?></small>
                                </td>
                                <td><?php echo date('M d, Y H:i', strtotime($row['appointment_date'])); ?></td>
                                <td><?php echo htmlspecialchars($row['reason'] ?? 'Not specified'); ?></td>
                                <td>
                                    <span class="badge-status badge-<?php echo strtolower($row['status'] ?? 'pending'); ?>">
                                        <?php echo ucfirst($row['status'] ?? 'pending'); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <p>No appointments scheduled</p>
                    <small class="text-muted">Your appointments will appear here</small>
                </div>
            <?php endif; ?>
        </div>

        <!-- Quick Actions -->
        <div style="text-align: center; margin-top: 30px;">
            <a href="medical_records.php" class="btn btn-primary">
                <i class="fas fa-file-medical"></i> View All Medical Records
            </a>
            <a href="profile.php" class="btn btn-secondary">
                <i class="fas fa-user-circle"></i> Update Profile
            </a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>