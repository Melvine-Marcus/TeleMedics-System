<?php
// patient_appointments.php - View patient's appointments
require_once "security_init.php";

// Require authentication and patient role
requireAuth();
requireRole('patient');

// Include navigation AFTER security checks
require_once __DIR__ . "/includes/navigation.php";

$patient_id = $_SESSION['user_id'];

// Handle success message from booking
$success_message = '';
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']); // Clear the message after displaying
}

// Fetch appointments for the patient
$stmt = $conn->prepare("SELECT a.appointment_id AS id, a.appointment_date, a.appointment_type AS reason, u.first_name as doctor_name, u.email as doctor_email, a.status
                        FROM appointments a 
                        JOIN users u ON a.doctor_id = u.user_id 
                        WHERE a.patient_id = ? 
                        ORDER BY a.appointment_date DESC");
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$result = $stmt->get_result();
$appointments = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Appointments - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f5f5f5;
            font-family: Arial, sans-serif;
        }
        .container {
            max-width: 900px;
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
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        th {
            background-color: #f9f9f9;
            font-weight: bold;
        }
        tr:hover {
            background-color: #f5f5f5;
        }
        .btn-book {
            background-color: #007bff;
            color: white;
            padding: 10px 15px;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        .btn-book:hover {
            background-color: #0056b3;
        }
        .no-appointments {
            padding: 20px;
            background-color: #e7f3ff;
            border: 1px solid #b3d9ff;
            border-radius: 3px;
            color: #004085;
        }
        .logout-link {
            float: right;
            margin-top: -50px;
            margin-bottom: 20px;
        }
        .logout-link a {
            color: #007bff;
            text-decoration: none;
        }
        .status-badge {
            padding: 0.35rem 0.65rem;
            border-radius: 0.25rem;
            font-size: 0.875rem;
        }
        .status-pending {
            background-color: #ffc107;
            color: #000;
        }
        .status-confirmed {
            background-color: #28a745;
            color: white;
        }
        .status-completed {
            background-color: #17a2b8;
            color: white;
        }
        .status-cancelled {
            background-color: #dc3545;
            color: white;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="logout-link">
        <a href="logout.php">Logout</a>
    </div>

    <h2>My Appointments</h2>

    <?php if ($success_message): ?>
    <div style="background-color: #d4edda; color: #155724; padding: 12px; margin-bottom: 20px; border: 1px solid #c3e6cb; border-radius: 4px;">
        <?php echo htmlspecialchars($success_message); ?>
    </div>
    <?php endif; ?>

    <?php if (count($appointments) > 0): ?>
    <table>
        <thead>
            <tr>
                <th>Date & Time</th>
                <th>Doctor</th>
                <th>Reason</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($appointments as $row): ?>
            <tr>
                <td><?php echo htmlspecialchars(date('M d, Y H:i', strtotime($row['appointment_date']))); ?></td>
                <td>
                    <?php echo htmlspecialchars($row['doctor_name']); ?>
                    <br><small><?php echo htmlspecialchars($row['doctor_email']); ?></small>
                </td>
                <td><?php echo htmlspecialchars($row['reason']); ?></td>
                <td>
                    <span class="status-badge status-<?php echo strtolower($row['status']); ?>">
                        <?php echo htmlspecialchars(ucfirst($row['status'])); ?>
                    </span>
                </td>
                <td>
                    <?php if ($row['status'] === 'confirmed' || $row['status'] === 'in_progress' || $row['status'] === 'completed'): ?>
                        <div style="display: flex; gap: 5px; flex-wrap: wrap;">
                            <a href="video_consultation.php?id=<?php echo $row['id']; ?>" class="btn-consultation" title="Start Video Call" style="background-color: #0055cc; color: white; padding: 6px 10px; text-decoration: none; border-radius: 3px; font-size: 12px; display: inline-block;">📹 Video</a>
                            <a href="call_consultation.php?id=<?php echo $row['id']; ?>" class="btn-consultation" title="Start Voice Call" style="background-color: #00b4b4; color: white; padding: 6px 10px; text-decoration: none; border-radius: 3px; font-size: 12px; display: inline-block;">☎️ Call</a>
                            <a href="text_consultation.php?id=<?php echo $row['id']; ?>" class="btn-consultation" title="Send Message" style="background-color: #28a745; color: white; padding: 6px 10px; text-decoration: none; border-radius: 3px; font-size: 12px; display: inline-block;">💬 Chat</a>
                        </div>
                    <?php else: ?>
                        <small style="color: #999;">Pending confirmation</small>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <div class="no-appointments">
        <strong>No appointments scheduled.</strong>
        <a href="book_appointment.php" class="btn-book" style="margin-left: 10px;">Book an Appointment</a>
    </div>
    <?php endif; ?>

    <div style="margin-top: 20px;">
        <a href="patient_dashboard.php">Back to Dashboard</a>
    </div>
</div>
</body>
</html>