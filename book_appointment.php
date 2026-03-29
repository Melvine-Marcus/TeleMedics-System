<?php
require_once 'security_init.php';

// Require authentication and patient role
requireAuth();
requireRole('patient');

$patient_id = $_SESSION['user_id'];
$doctor_id = intval($_GET['doctor_id'] ?? 0);
$message = '';
$message_type = '';

// Validate doctor
$doctor = null;
if ($doctor_id > 0) {
    $stmt = $conn->prepare('SELECT user_id, first_name, last_name, email FROM users WHERE user_id = ? AND role = "doctor" LIMIT 1');
    $stmt->bind_param('i', $doctor_id);
    $stmt->execute();
    $doctor = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if (!$doctor) {
    $_SESSION['error_message'] = 'Doctor not found. Please select another doctor.';
    header('Location: search_doctors.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_appointment']) && $doctor) {
    // Validate form data
    $validation_rules = [
        'appointment_date' => ['type' => 'date', 'error' => 'Invalid appointment date'],
        'appointment_time' => ['type' => 'required', 'error' => 'Appointment time is required'],
        'purpose' => ['type' => 'required', 'error' => 'Purpose is required']
    ];

    $validation = validateFormData($_POST, $validation_rules);

    if (!$validation['valid']) {
        $message = implode('<br>', $validation['errors']);
        $message_type = 'error';
    } else {
        $slot_date = $validation['data']['appointment_date'];
        $slot_time = $validation['data']['appointment_time'];
        $purpose = $validation['data']['purpose'];
        $appointment_type = $validation['data']['appointment_type'] ?? 'consultation';

        // Additional validation: check if date is not in the past
        $appointment_datetime = strtotime("$slot_date $slot_time");
        if ($appointment_datetime < time()) {
            $message = 'Cannot book appointment in the past.';
            $message_type = 'error';
        } else {
            $insert = $conn->prepare("INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, appointment_type, purpose, status, created_at)
                                      VALUES (?, ?, ?, ?, ?, ?, 'scheduled', NOW())");
            $insert->bind_param('iissss', $patient_id, $doctor_id, $slot_date, $slot_time, $appointment_type, $purpose);

            if ($insert->execute()) {
                // Log the appointment booking
                logActivity('Book Appointment', "Booked appointment with Dr. {$doctor['first_name']} {$doctor['last_name']} on $slot_date at $slot_time");

                // Store success message in session and redirect to avoid form resubmission
                $_SESSION['success_message'] = 'Appointment booked successfully!';
                header('Location: patient_appointments.php');
                exit();
            } else {
                $message = 'Failed to book appointment: ' . $conn->error;
                $message_type = 'error';
            }

            $insert->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Appointment - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body style="background:#f4f6fb;">
<div class="container mt-5 mb-5" style="max-width:700px;">
    <div class="card shadow-sm">
        <div class="card-body">
            <h3 class="card-title">Book Appointment</h3>
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'danger'; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <?php if ($doctor): ?>
                <p><strong>Doctor:</strong> <?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']); ?></p>
                <form method="POST" novalidate>
                    <input type="hidden" name="book_appointment" value="1">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                    <div class="mb-3">
                        <label class="form-label">Date</label>
                        <input type="date" name="appointment_date" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Time</label>
                        <input type="time" name="appointment_time" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Purpose</label>
                        <input type="text" name="purpose" class="form-control" placeholder="Reason for appointment" value="General consultation">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Appointment Type</label>
                        <select name="appointment_type" class="form-select">
                            <option value="consultation">Consultation</option>
                            <option value="follow_up">Follow-up</option>
                            <option value="procedure">Procedure</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Confirm Booking</button>
                    <a href="patient_appointments.php" class="btn btn-secondary ms-2">Cancel</a>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>
