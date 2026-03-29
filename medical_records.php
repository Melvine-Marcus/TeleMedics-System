<?php
require_once "security_init.php";
require_once __DIR__ . "/includes/navigation.php";

// Require authentication for viewing records
requireAuth();

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'patient'; // Default to patient if not set

// Determine which records to fetch based on user role
if ($user_role === 'patient') {
    // Patients see their own records
    $stmt = $conn->prepare("SELECT * FROM medical_records WHERE patient_id = (SELECT patient_id FROM patients WHERE user_id = ?) ORDER BY record_date DESC");
    $stmt->bind_param("i", $user_id);
} elseif ($user_role === 'doctor') {
    // Doctors see records of patients they have appointments with
    $stmt = $conn->prepare("SELECT DISTINCT mr.* FROM medical_records mr
                           WHERE mr.patient_id IN (
                               SELECT DISTINCT p.patient_id FROM patients p
                               WHERE p.user_id IN (
                                   SELECT DISTINCT a.patient_id FROM appointments a
                                   WHERE a.doctor_id = ?
                               )
                           )
                           ORDER BY mr.record_date DESC");
    $stmt->bind_param("i", $user_id);
} elseif ($user_role === 'admin' || $user_role === 'super_admin') {
    // Admins/Super admins see all records with patient information
    $stmt = $conn->prepare("SELECT mr.*, p.first_name, p.last_name FROM medical_records mr
                           JOIN patients p ON mr.patient_id = p.patient_id
                           ORDER BY mr.record_date DESC");
} else {
    header("Location: login.php");
    exit();
}

if (!$stmt) {
    error_log("Medical Records - Prepare failed: " . $conn->error);
    $_SESSION['error_message'] = 'An error occurred while fetching medical records. Please try again.';
    $redirect = ($user_role === 'doctor') ? "doctor_dashboard.php" : (($user_role === 'admin' || $user_role === 'super_admin') ? "admin_dashboard.php" : "patient_dashboard.php");
    header("Location: " . $redirect);
    exit();
}

if (!$stmt->execute()) {
    error_log("Medical Records - Execute failed: " . $stmt->error);
    $_SESSION['error_message'] = 'An error occurred while fetching medical records. Please try again.';
    header("Location: " . ($user_role === 'doctor' ? "doctor_dashboard.php" : (($user_role === 'admin' || $user_role === 'super_admin') ? "admin_dashboard.php" : "patient_dashboard.php")));
    exit();
}

$records = $stmt->get_result();
if (!$records) {
    error_log("Medical Records - Get result failed: " . $conn->error);
    $_SESSION['error_message'] = 'An error occurred while fetching medical records. Please try again.';
    header("Location: " . ($user_role === 'doctor' ? "doctor_dashboard.php" : (($user_role === 'admin' || $user_role === 'super_admin') ? "admin_dashboard.php" : "patient_dashboard.php")));
    exit();
}
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Medical Records - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f5f5f5;
            font-family: Arial, sans-serif;
        }
        .container {
            max-width: 1000px;
            margin: 40px auto;
            background: white;
            padding: 30px;
            border-radius: 5px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        h2 {
            color: #333;
            margin-bottom: 30px;
        }
        .record-item {
            border: 1px solid #ddd;
            padding: 15px;
            margin-bottom: 15px;
            border-radius: 5px;
            background-color: #fafafa;
        }
        .record-date {
            color: #0055cc;
            font-weight: bold;
            font-size: 1.1em;
        }
        .record-diagnosis {
            color: #666;
            margin-top: 5px;
        }
        .record-description {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid #eee;
        }
        .record-patient {
            color: #666;
            font-size: 0.95em;
            margin-top: 5px;
        }
        .record-type {
            display: inline-block;
            background-color: #e7f3ff;
            color: #0055cc;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 0.85em;
            margin-top: 5px;
        }
        .no-records {
            padding: 20px;
            background-color: #e7f3ff;
            border: 1px solid #b3d9ff;
            border-radius: 3px;
            color: #004085;
        }
        .add-record-btn {
            background-color: #28a745;
            color: white;
            padding: 10px 15px;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            margin-bottom: 20px;
        }
        .add-record-btn:hover {
            background-color: #218838;
        }
        .back-link {
            margin-top: 20px;
        }
        .back-link a {
            color: #007bff;
            text-decoration: none;
        }
        .back-link a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
<div class="container">
    <h2>Medical Records</h2>

    <?php if ($user_role === 'doctor' || $user_role === 'admin' || $user_role === 'super_admin'): ?>
    <a href="add_record.php" class="add-record-btn">+ Add New Record</a>
    <?php endif; ?>

    <?php if ($records->num_rows > 0): ?>
    <div>
        <?php while ($row = $records->fetch_assoc()): ?>
        <div class="record-item">
            <div class="record-date">
                <?php echo htmlspecialchars(date('M d, Y', strtotime($row['record_date']))); ?>
            </div>
            
            <?php if (($user_role === 'admin' || $user_role === 'super_admin') && isset($row['first_name'])): ?>
            <div class="record-patient">
                <strong>Patient:</strong> <?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($row['record_type'])): ?>
            <div>
                <span class="record-type"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $row['record_type']))); ?></span>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($row['record_title'])): ?>
            <div class="record-diagnosis">
                <strong>Title:</strong> <?php echo htmlspecialchars($row['record_title']); ?>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($row['record_description'])): ?>
            <div class="record-description">
                <strong>Details:</strong>
                <p><?php echo nl2br(htmlspecialchars($row['record_description'])); ?></p>
            </div>
            <?php endif; ?>
        </div>
        <?php endwhile; ?>
    </div>
    <?php else: ?>
    <div class="no-records">
        <strong>No medical records found.</strong>
        <?php if ($user_role === 'patient'): ?>
        <p style="margin-top: 10px;">Your medical records will appear here once a doctor adds them.</p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="back-link">
        <?php if ($user_role === 'patient'): ?>
        <a href="patient_dashboard.php">← Back to Dashboard</a>
        <?php elseif ($user_role === 'doctor'): ?>
        <a href="doctor_dashboard.php">← Back to Dashboard</a>
        <?php else: ?>
        <a href="admin_dashboard.php">← Back to Dashboard</a>
        <?php endif; ?>
    </div>
</div>
</body>
</html>