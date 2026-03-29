<?php
/**
 * Appointment Reminder Processor
 * Send appointment reminders 24 hours and 1 hour before appointment
 * Run via cron: 0 * * * * /usr/bin/php /path/to/process_appointment_reminders.php
 */

require_once 'config.php';
require_once 'includes/EmailService.php';

// Define email constants if not in config
if (!defined('SUPPORT_EMAIL')) {
    define('SUPPORT_EMAIL', 'support@telemedics.com');
}

// Log processing start
$log_message = "[" . date('Y-m-d H:i:s') . "] Appointment reminder processor started\n";
file_put_contents('/tmp/appointment_reminders.log', $log_message, FILE_APPEND);

try {
    // Get all pending reminders
    $query = "SELECT ar.id, ar.appointment_id, a.appointment_id as appt_id,
                     a.patient_id, a.doctor_id, a.appointment_date,
                     p.email as patient_email, p.first_name as patient_name,
                     d.first_name as doctor_first, d.last_name as doctor_last
              FROM appointment_reminders ar
              JOIN appointments a ON ar.appointment_id = a.appointment_id
              JOIN users p ON a.patient_id = p.user_id
              JOIN users d ON a.doctor_id = d.user_id
              WHERE ar.is_sent = 0 
              AND ar.reminder_time <= NOW()
              AND a.appointment_date > NOW()
              AND a.status NOT IN ('cancelled', 'completed', 'no-show')
              ORDER BY ar.reminder_time ASC
              LIMIT 50";
    
    $result = $conn->query($query);
    
    if (!$result) {
        throw new Exception("Query error: " . $conn->error);
    }

    $reminders_sent = 0;
    $doctor_name = "";

    // Create email service instance
    $emailService = new EmailService(
        MAIL_HOST,
        MAIL_PORT,
        MAIL_USER,
        MAIL_PASS,
        MAIL_FROM_EMAIL,
        MAIL_FROM_NAME,
        $conn
    );

    while ($reminder = $result->fetch_assoc()) {
        $doctor_name = $reminder['doctor_first'] . ' ' . $reminder['doctor_last'];
        
        // Send reminder email based on type
        switch ($reminder['reminder_type']) {
            case '24h':
                $subject = "Reminder: Your appointment with " . $doctor_name . " is tomorrow";
                $message = "Your appointment is scheduled for tomorrow at " . 
                          date('g:i A', strtotime($reminder['appointment_date']));
                break;
            
            case '1h':
                $subject = "Last minute reminder: Appointment with " . $doctor_name . " in 1 hour";
                $message = "Your appointment is in 1 hour at " . 
                          date('g:i A', strtotime($reminder['appointment_date']));
                break;
            
            default:
                $subject = "Appointment reminder: " . $reminder['appointment_date'];
                $message = "Reminder about your upcoming appointment.";
        }

        // Queue the email
        $sent = $emailService->sendAppointmentReminder(
            $reminder['patient_email'],
            $reminder['patient_name'],
            $doctor_name,
            $reminder['appointment_date']
        );

        if ($sent) {
            // Mark reminder as sent
            $update_query = "UPDATE appointment_reminders SET is_sent = 1, sent_at = NOW() WHERE id = ?";
            $stmt = $conn->prepare($update_query);
            if ($stmt) {
                $stmt->bind_param("i", $reminder['id']);
                $stmt->execute();
                $stmt->close();
                $reminders_sent++;
            }
        } else {
            error_log("[" . date('Y-m-d H:i:s') . "] Failed to send reminder for appointment " . 
                     $reminder['appt_id'] . " to " . $reminder['patient_email']);
        }
    }

    $success_message = "[" . date('Y-m-d H:i:s') . "] Successfully sent $reminders_sent reminders\n";
    file_put_contents('/tmp/appointment_reminders.log', $success_message, FILE_APPEND);
    
    echo "Appointment reminder processor complete. Sent: $reminders_sent reminders\n";
    
} catch (Exception $e) {
    $error_message = "[" . date('Y-m-d H:i:s') . "] Error: " . $e->getMessage() . "\n";
    file_put_contents('/tmp/appointment_reminders.log', $error_message, FILE_APPEND);
    
    error_log("Appointment reminder processor error: " . $e->getMessage());
    exit(1);
}

exit(0);
?>
