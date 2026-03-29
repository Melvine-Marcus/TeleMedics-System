<?php
require_once "security_init.php";

// Require authentication and patient role
requireAuth();
requireRole('patient');

// Include navigation AFTER security checks
require_once __DIR__ . "/includes/navigation.php";

$user_id = $_SESSION['user_id'];
$success_msg = '';
$error_msg = '';

// Fetch patient information from users table
$stmt = $conn->prepare("SELECT user_id, first_name, last_name, email, phone, date_of_birth, created_at FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$patient = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Handle update for phone and date_of_birth
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_info'])) {
    // Validate form data
    $validation_rules = [
        'phone' => ['type' => 'phone', 'error' => 'Invalid phone number format'],
        'date_of_birth' => ['type' => 'date', 'error' => 'Invalid date of birth format']
    ];

    $validation = validateFormData($_POST, $validation_rules);

    if (!$validation['valid']) {
        $error_msg = implode('<br>', $validation['errors']);
    } else {
        $phone = $validation['data']['phone'];
        $dob = $validation['data']['date_of_birth'];

        // Additional validation for date of birth
        if (!empty($dob)) {
            $validator = new SecurityValidator();
            if (!$validator->validateDateOfBirth($dob)) {
                $error_msg = 'Invalid date of birth';
            }
        }

        if (empty($error_msg)) {
            $update_stmt = $conn->prepare("UPDATE users SET phone = ?, date_of_birth = ? WHERE user_id = ?");
            $update_stmt->bind_param("ssi", $phone, $dob, $user_id);

            if ($update_stmt->execute()) {
                $success_msg = '✓ Profile updated successfully!';
                logActivity('Profile Update', 'Updated phone and date of birth');

                // Refresh patient info
                $stmt = $conn->prepare("SELECT user_id, first_name, last_name, email, phone, date_of_birth, created_at FROM users WHERE user_id = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $patient = $stmt->get_result()->fetch_assoc();
                $stmt->close();
            } else {
                $error_msg = 'Failed to update profile.';
            }
            $update_stmt->close();
        }
    }
}

// Fetch upcoming appointments with proper date handling
$stmt = $conn->prepare("SELECT a.appointment_id, a.appointment_date, a.status, a.purpose,
                              u.first_name, u.last_name, u.email
                       FROM appointments a
                       JOIN users u ON a.doctor_id = u.user_id
                       WHERE a.patient_id = ? AND a.appointment_date >= CURDATE() 
                       ORDER BY a.appointment_date ASC LIMIT 5");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$appointments_result = $stmt->get_result();
$appointments = $appointments_result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Fetch medical records with error handling
$records = [];
try {
    // Try the most common schema first
    $stmt = $conn->prepare("SELECT * FROM medical_records WHERE patient_id = ? ORDER BY DATE(record_date) DESC LIMIT 10");
    
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $records_result = $stmt->get_result();
        
        // Map columns from whatever schema exists
        while ($row = $records_result->fetch_assoc()) {
            $record = [
                'id' => $row['record_id'] ?? $row['id'] ?? null,
                'record_date' => $row['record_date'] ?? date('Y-m-d'),
                'diagnosis' => $row['record_title'] ?? $row['diagnosis'] ?? 'Not specified',
                'description' => $row['record_description'] ?? $row['description'] ?? ''
            ];
            if ($record['id']) {
                $records[] = $record;
            }
        }
        $stmt->close();
    }
} catch (Exception $e) {
    // Silently fail if table doesn't exist
    $records = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Dashboard - TeleMedics</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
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
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, var(--light) 0%, #e6e6ff 100%);
            min-height: 100vh;
            padding-bottom: 40px;
        }
        
        .navbar {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            box-shadow: 0 4px 20px rgba(102, 126, 234, 0.2);
            padding: 15px 0;
        }
        
        .navbar-brand {
            font-weight: 700;
            font-size: 24px;
            letter-spacing: 0.5px;
        }
        
        .navbar .btn-logout {
            background-color: rgba(255,255,255,0.2);
            border: 1px solid rgba(255,255,255,0.3);
            color: white;
            padding: 8px 16px;
            border-radius: 6px;
            transition: all 0.3s;
        }
        
        .navbar .btn-logout:hover {
            background-color: #f56565;
            border-color: #f56565;
        }
        
        .container {
            max-width: 1200px;
            padding: 30px 20px;
        }
        
        .header-section {
            background: white;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            border-left: 5px solid var(--primary);
        }
        
        .header-section h1 {
            color: var(--dark);
            margin-bottom: 10px;
            font-weight: 700;
        }
        
        .header-section .welcome-text {
            color: #718096;
            font-size: 14px;
        }
        
        .section {
            background: white;
            padding: 30px;
            margin-bottom: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            transition: all 0.3s;
        }
        
        .section:hover {
            box-shadow: 0 8px 25px rgba(0,0,0,0.12);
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
        
        .alert {
            border-radius: 8px;
            border-left: 4px solid;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background-color: #f0fdf4;
            border-color: var(--success);
            color: #166534;
        }
        
        .alert-danger {
            background-color: #fef2f2;
            border-color: var(--danger);
            color: #991b1b;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .info-card {
            padding: 20px;
            background: var(--light);
            border-radius: 8px;
            border-left: 4px solid var(--primary);
        }
        
        .info-label {
            font-size: 12px;
            text-transform: uppercase;
            color: #718096;
            font-weight: 600;
            margin-bottom: 8px;
            letter-spacing: 0.5px;
        }
        
        .info-value {
            font-size: 16px;
            color: var(--dark);
            font-weight: 600;
        }
        
        .info-value.empty {
            color: #cbd5e0;
            font-style: italic;
        }
        
        .table-responsive {
            border-radius: 8px;
            overflow: hidden;
        }
        
        .table {
            margin: 0;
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
            background-color: #d1fae5;
            color: #065f46;
        }
        
        .badge-completed {
            background-color: #d1d5db;
            color: #1f2937;
        }
        
        .btn {
            padding: 10px 16px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: all 0.3s;
            border: none;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.3);
            color: white;
        }
        
        .btn-outline-primary {
            color: var(--primary);
            border: 2px solid var(--primary);
        }
        
        .btn-outline-primary:hover {
            background-color: var(--primary);
            color: white;
        }
        
        .btn-danger {
            background-color: var(--danger);
            color: white;
        }
        
        .btn-danger:hover {
            background-color: #e53e3e;
            transform: translateY(-2px);
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        .form-control {
            border: 2px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 14px;
            font-size: 14px;
            transition: all 0.3s;
        }
        
        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
            outline: none;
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
        
        .empty-state p {
            font-size: 16px;
            margin: 0;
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
        <!-- Welcome Header -->
        <div class="header-section">
            <h1>
                <i class="fas fa-wave-hand"></i>
                Welcome, <?php echo htmlspecialchars($patient['first_name'] ?? 'Patient'); ?>!
            </h1>
            <p class="welcome-text">
                <i class="fas fa-info-circle"></i>
                Patient ID: <strong>#<?php echo str_pad($patient['user_id'] ?? '0', 6, '0', STR_PAD_LEFT); ?></strong>
                | Member Since: <strong><?php echo date('M d, Y', strtotime($patient['created_at'] ?? date('Y-m-d'))); ?></strong>
            </p>
        </div>

        <!-- Alerts -->
        <?php if (!empty($success_msg)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $success_msg; ?>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($error_msg)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_msg); ?>
            </div>
        <?php endif; ?>

        <!-- Patient Information Section -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-user-circle"></i> Personal Information
            </div>
            
            <div class="info-grid">
                <div class="info-card">
                    <div class="info-label">Full Name</div>
                    <div class="info-value"><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></div>
                </div>
                <div class="info-card">
                    <div class="info-label">Email Address</div>
                    <div class="info-value"><?php echo htmlspecialchars($patient['email']); ?></div>
                </div>
                <div class="info-card">
                    <div class="info-label">Phone Number</div>
                    <div class="info-value <?php echo empty($patient['phone']) ? 'empty' : ''; ?>">
                        <?php echo !empty($patient['phone']) ? htmlspecialchars($patient['phone']) : 'Not provided'; ?>
                    </div>
                </div>
                <div class="info-card">
                    <div class="info-label">Date of Birth</div>
                    <div class="info-value <?php echo empty($patient['date_of_birth']) ? 'empty' : ''; ?>">
                        <?php echo !empty($patient['date_of_birth']) ? date('M d, Y', strtotime($patient['date_of_birth'])) : 'Not provided'; ?>
                    </div>
                </div>
            </div>

            <!-- Edit Profile Form -->
            <form method="POST" action="" class="mt-30">
                <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                <input type="hidden" name="update_info" value="1">
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label" for="phone">
                                <i class="fas fa-phone"></i> Phone Number
                            </label>
                            <input type="tel" class="form-control" id="phone" name="phone" 
                                   value="<?php echo !empty($patient['phone']) ? htmlspecialchars($patient['phone']) : ''; ?>"
                                   placeholder="e.g., +1234567890">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label" for="dob">
                                <i class="fas fa-birthday-cake"></i> Date of Birth
                            </label>
                            <input type="date" class="form-control" id="dob" name="date_of_birth"
                                   value="<?php echo !empty($patient['date_of_birth']) ? $patient['date_of_birth'] : ''; ?>">
                        </div>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Update Profile
                    </button>
                    <a href="profile.php" class="btn btn-outline-primary">
                        <i class="fas fa-arrow-right"></i> Full Profile
                    </a>
                </div>
            </form>
        </div>

        <!-- Upcoming Appointments -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-calendar-alt"></i> Upcoming Appointments
            </div>
            
            <?php if (!empty($appointments)): ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Date & Time</th>
                                <th>Doctor</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $apt): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo date('M d, Y', strtotime($apt['appointment_date'])); ?></strong><br>
                                        <small class="text-muted"><?php echo date('h:i A', strtotime($apt['appointment_date'])); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($apt['first_name'] . ' ' . $apt['last_name']); ?></td>
                                    <td><?php echo ucfirst(str_replace('-', ' ', htmlspecialchars($apt['purpose'] ?? 'N/A'))); ?></td>
                                    <td>
                                        <span class="badge-status badge-<?php echo strtolower($apt['status']); ?>">
                                            <?php echo ucfirst($apt['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="patient_appointments.php" class="btn btn-primary btn-sm">
                                            <i class="fas fa-eye"></i> View
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-calendar-times"></i>
                    <p>No upcoming appointments</p>
                    <a href="search_doctors.php" class="btn btn-primary btn-sm mt-3">Book an Appointment</a>
                </div>
            <?php endif; ?>
        </div>

        <!-- Medical Records -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-file-medical"></i> Recent Medical Records
            </div>
            
            <?php if (!empty($records)): ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Diagnosis</th>
                                <th>Treatment</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($records as $record): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo date('M d, Y', strtotime($record['record_date'])); ?></strong>
                                    </td>
                                    <td><?php echo !empty($record['diagnosis']) ? htmlspecialchars($record['diagnosis']) : '<em class="text-muted">Not specified</em>'; ?></td>
                                    <td><?php echo !empty($record['description']) ? htmlspecialchars(substr($record['description'], 0, 50)) . (strlen($record['description']) > 50 ? '...' : '') : '<em class="text-muted">Not specified</em>'; ?></td>
                                    <td>
                                        <a href="view_records.php?id=<?php echo $record['id']; ?>" class="btn btn-primary btn-sm">
                                            <i class="fas fa-expand"></i> View Full
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-folder-open"></i>
                    <p>No medical records available yet</p>
                    <small class="text-muted">Your medical records will appear here once created by your doctor</small>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>