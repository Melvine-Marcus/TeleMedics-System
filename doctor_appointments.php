<?php
require_once "security_init.php";

// Require authentication and doctor role
requireAuth();
requireRole('doctor');

$doctor_id = $_SESSION['user_id'];

// Fetch appointments for this doctor
$stmt = $conn->prepare("SELECT a.*, u.first_name as patient_fname, u.last_name as patient_lname, u.email as patient_email
                        FROM appointments a
                        JOIN users u ON a.patient_id = u.user_id
                        WHERE a.doctor_id = ?
                        ORDER BY a.appointment_date DESC");
$stmt->bind_param("i", $doctor_id);
$stmt->execute();
$appointments = $stmt->get_result();
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Appointments - Doctor Dashboard</title>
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
    </style>
</head>
<body>
<div class="container">
    <div class="logout-link">
        <a href="logout.php">Logout</a>
    </div>

    <h2>My Appointments</h2>

    <?php if ($appointments->num_rows > 0): ?>
    <table>
        <thead>
            <tr>
                <th>Patient</th>
                <th>Date & Time</th>
                <th>Reason</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php while ($row = $appointments->fetch_assoc()): ?>
            <tr>
                <td>
                    <?php echo htmlspecialchars($row['patient_fname'] . ' ' . $row['patient_lname']); ?>
                    <br><small><?php echo htmlspecialchars($row['patient_email']); ?></small>
                </td>
                <td><?php echo htmlspecialchars(date('M d, Y H:i', strtotime($row['appointment_date']))); ?></td>
                <td><?php echo htmlspecialchars($row['purpose'] ?? ''); ?></td>
                <td>
                    <span class="status-badge status-<?php echo strtolower($row['status']); ?>">
                        <?php echo htmlspecialchars(ucfirst($row['status'])); ?>
                    </span>
                </td>
                <td>
                    <?php if ($row['status'] === 'confirmed' || $row['status'] === 'in_progress' || $row['status'] === 'completed'): ?>
                        <div style="display: flex; gap: 5px; flex-wrap: wrap; margin-bottom: 10px;">
                            <a href="video_consultation.php?id=<?php echo $row['appointment_id'] ?? $row['id']; ?>" class="btn btn-primary btn-sm" title="Start Video Call">📹 Video</a>
                            <a href="call_consultation.php?id=<?php echo $row['appointment_id'] ?? $row['id']; ?>" class="btn btn-info btn-sm" title="Start Voice Call">☎️ Call</a>
                            <a href="text_consultation.php?id=<?php echo $row['appointment_id'] ?? $row['id']; ?>" class="btn btn-success btn-sm" title="Send Message">💬 Chat</a>
                        </div>
                    <?php endif; ?>
                    <form method="POST" action="update_appointment.php" style="display:inline;">
                        <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                        <input type="hidden" name="id" value="<?php echo $row['appointment_id'] ?? $row['id']; ?>">
                        <input type="hidden" name="status" value="confirmed">
                        <button type="submit" class="btn btn-success btn-sm">Approve</button>
                    </form>
                    <form method="POST" action="update_appointment.php" style="display:inline;">
                        <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                        <input type="hidden" name="id" value="<?php echo $row['appointment_id'] ?? $row['id']; ?>">
                        <input type="hidden" name="status" value="cancelled">
                        <button type="submit" class="btn btn-danger btn-sm" 
                                onclick="return confirm('Are you sure you want to cancel this appointment?');">
                            Reject
                        </button>
                    </form>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    <?php else: ?>
    <div class="no-appointments">
        <strong>No appointments scheduled.</strong>
    </div>
    <?php endif; ?>

    <div style="margin-top: 20px;">
        <a href="doctor_dashboard.php">Back to Dashboard</a>
    </div>
</div>
</body>
</html>