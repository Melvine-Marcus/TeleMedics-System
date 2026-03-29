<?php
require_once "security_init.php";

// Require authentication and doctor role
requireAuth();
requireRole('doctor');

$message = "";
$message_type = "";

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Invalid request. Please try again.";
        $message_type = "error";
    } else {
        $id = intval($_POST['id'] ?? 0);
        $status = trim($_POST['status'] ?? '');
        $doctor_id = $_SESSION['user_id'];

        // Validate status
        $allowed_statuses = ['pending', 'confirmed', 'completed', 'cancelled'];
        
        if ($id <= 0) {
            $message = "Invalid appointment ID.";
            $message_type = "error";
        } elseif (!in_array($status, $allowed_statuses)) {
            $message = "Invalid status selected.";
            $message_type = "error";
        } else {
            // Verify appointment belongs to this doctor
            $check_stmt = $conn->prepare("SELECT appointment_id FROM appointments WHERE appointment_id = ? AND doctor_id = ?");
            $check_stmt->bind_param("ii", $id, $doctor_id);
            $check_stmt->execute();
            
            if ($check_stmt->get_result()->num_rows === 0) {
                $message = "Appointment not found or unauthorized.";
                $message_type = "error";
            } else {
                // Update appointment status
                $update_stmt = $conn->prepare("UPDATE appointments SET status = ? WHERE appointment_id = ?");
                $update_stmt->bind_param("si", $status, $id);
                
                if ($update_stmt->execute()) {
                    $message = "Appointment status updated successfully to " . htmlspecialchars(ucfirst($status)) . "!";
                    $message_type = "success";
                } else {
                    $message = "Failed to update appointment status.";
                    $message_type = "error";
                }
                $update_stmt->close();
            }
            $check_stmt->close();
        }
    }
}

// Redirect back to doctor appointments
header("Location: doctor_appointments.php?msg=" . urlencode($message) . "&type=" . $message_type);
exit();