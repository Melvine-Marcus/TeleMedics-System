<?php
require_once "security_init.php";

// Require authentication and admin role
requireAuth();
requireRole('admin');

$message = "";
$message_type = "";

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Invalid request.";
        $message_type = "error";
    } else {
        $appointment_id = intval($_POST['appointment_id'] ?? 0);
        $status = trim($_POST['status'] ?? '');
        
        $allowed_statuses = ['pending', 'confirmed', 'completed', 'cancelled'];
        
        if ($appointment_id > 0 && in_array($status, $allowed_statuses)) {
            $stmt = $conn->prepare("UPDATE appointments SET status = ? WHERE appointment_id = ?");
            $stmt->bind_param("si", $status, $appointment_id);
            
            if ($stmt->execute()) {
                $message = "Appointment status updated successfully!";
                $message_type = "success";
            } else {
                $message = "Failed to update appointment.";
                $message_type = "error";
            }
            $stmt->close();
        }
    }
}

// Fetch all appointments
$result = $conn->query("
SELECT appointments.*, 
       p.first_name AS patient_fname,
       p.last_name AS patient_lname,
       p.email AS patient_email,
       d.first_name AS doctor_fname,
       d.last_name AS doctor_lname,
       d.email AS doctor_email
FROM appointments
JOIN users p ON appointments.patient_id = p.user_id
JOIN users d ON appointments.doctor_id = d.user_id
ORDER BY appointment_date DESC
");

$fetch_error = "";
if (!$result) {
    $fetch_error = "Unable to load appointments at this time. Please try again later.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Appointments - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f5f5f5;
        }
        .header {
            background: linear-gradient(135deg, #0055cc, #00b4b4);
            color: white;
            padding: 20px;
            margin-bottom: 30px;
            border-radius: 5px;
        }
        .container {
            background: white;
            padding: 20px;
            border-radius: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        .logout-link {
            float: right;
            margin-top: -40px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
<div class="logout-link">
    <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
</div>

<div class="header">
    <h2>Manage All Appointments</h2>
</div>

<div class="container">
    <?php if(!empty($message)): ?>
        <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if(!empty($fetch_error)): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?php echo htmlspecialchars($fetch_error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php else: ?>

    <table class="table table-striped table-bordered table-hover">
        <thead class="table-light">
            <tr>
                <th>ID</th>
                <th>Patient</th>
                <th>Doctor</th>
                <th>Date & Time</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php while($row = $result->fetch_assoc()): ?>
            <tr>
                <td><?php echo htmlspecialchars($row['id']); ?></td>
                <td>
                    <?php echo htmlspecialchars($row['patient_fname'] . ' ' . $row['patient_lname']); ?>
                    <br><small><?php echo htmlspecialchars($row['patient_email']); ?></small>
                </td>
                <td>
                    <?php echo htmlspecialchars($row['doctor_fname'] . ' ' . $row['doctor_lname']); ?>
                    <br><small><?php echo htmlspecialchars($row['doctor_email']); ?></small>
                </td>
                <td><?php echo htmlspecialchars(date('M d, Y H:i', strtotime($row['appointment_date']))); ?></td>
                <td>
                    <span class="badge bg-<?php 
                        echo ($row['status'] == 'confirmed') ? 'success' : 
                             (($row['status'] == 'completed') ? 'info' : 
                              (($row['status'] == 'cancelled') ? 'danger' : 'warning')); 
                    ?>">
                        <?php echo htmlspecialchars(ucfirst($row['status'])); ?>
                    </span>
                </td>
                <td>
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <input type="hidden" name="appointment_id" value="<?php echo $row['id']; ?>">
                        <select name="status" class="form-select form-select-sm" style="display:inline; width: auto;">
                            <option value="pending" <?php echo ($row['status'] == 'pending') ? 'selected' : ''; ?>>Pending</option>
                            <option value="confirmed" <?php echo ($row['status'] == 'confirmed') ? 'selected' : ''; ?>>Confirmed</option>
                            <option value="completed" <?php echo ($row['status'] == 'completed') ? 'selected' : ''; ?>>Completed</option>
                            <option value="cancelled" <?php echo ($row['status'] == 'cancelled') ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                        <button type="submit" name="update_status" class="btn btn-primary btn-sm">Update</button>
                    </form>
                </td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>

    <?php endif; ?>
</div>

</body>
</html>