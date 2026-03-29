<?php
// Email Service Class - Handles all email communications

class EmailService {
    private $host;
    private $port;
    private $username;
    private $password;
    private $from_email;
    private $from_name;
    private $conn;

    public function __construct($host, $port, $username, $password, $from_email, $from_name, $db_connection) {
        $this->host = $host;
        $this->port = $port;
        $this->username = $username;
        $this->password = $password;
        $this->from_email = $from_email;
        $this->from_name = $from_name;
        $this->conn = $db_connection;
    }

    /**
     * Send appointment confirmation email
     */
    public function sendAppointmentConfirmation($patient_email, $patient_name, $doctor_name, $appointment_date, $consultation_type) {
        $subject = "Appointment Confirmation - TeleMedics";
        
        $body = $this->getTemplate('appointment_confirmation', [
            'patient_name' => $patient_name,
            'doctor_name' => $doctor_name,
            'appointment_date' => date('F j, Y \a\t g:i A', strtotime($appointment_date)),
            'consultation_type' => ucfirst($consultation_type),
            'app_url' => APP_URL,
            'contact_email' => SUPPORT_EMAIL
        ]);

        return $this->queueEmail($patient_email, $subject, $body, 'appointment_confirmation');
    }

    /**
     * Send appointment reminder (24 hours before)
     */
    public function sendAppointmentReminder($patient_email, $patient_name, $doctor_name, $appointment_date) {
        $subject = "Reminder: Your Appointment Tomorrow - TeleMedics";
        
        $body = $this->getTemplate('appointment_reminder', [
            'patient_name' => $patient_name,
            'doctor_name' => $doctor_name,
            'appointment_date' => date('F j, Y \a\t g:i A', strtotime($appointment_date)),
            'app_url' => APP_URL
        ]);

        return $this->queueEmail($patient_email, $subject, $body, 'appointment_reminder');
    }

    /**
     * Send prescription upload notification
     */
    public function sendPrescriptionNotification($patient_email, $patient_name, $doctor_name, $prescription_id) {
        $subject = "New Prescription Available - TeleMedics";
        
        $body = $this->getTemplate('prescription_notification', [
            'patient_name' => $patient_name,
            'doctor_name' => $doctor_name,
            'app_url' => APP_URL,
            'prescription_link' => APP_URL . '/view_records.php?type=prescription&id=' . $prescription_id
        ]);

        return $this->queueEmail($patient_email, $subject, $body, 'prescription_ready');
    }

    /**
     * Send medical record update notification
     */
    public function sendRecordUpdateNotification($user_email, $user_name, $record_type, $doctor_name) {
        $subject = "Your Medical Records Have Been Updated - TeleMedics";
        
        $body = $this->getTemplate('record_update', [
            'user_name' => $user_name,
            'record_type' => $record_type,
            'doctor_name' => $doctor_name,
            'app_url' => APP_URL
        ]);

        return $this->queueEmail($user_email, $subject, $body, 'custom');
    }

    /**
     * Send welcome email for new user
     */
    public function sendWelcomeEmail($user_email, $user_name, $user_role) {
        $subject = "Welcome to TeleMedics!";
        
        $body = $this->getTemplate('welcome', [
            'user_name' => $user_name,
            'user_role' => ucfirst($user_role),
            'app_url' => APP_URL,
            'login_url' => APP_URL . '/login.php'
        ]);

        return $this->queueEmail($user_email, $subject, $body, 'custom');
    }

    /**
     * Send password reset email
     */
    public function sendPasswordResetEmail($user_email, $user_name, $reset_token) {
        $subject = "Password Reset Request - TeleMedics";
        
        $reset_link = APP_URL . '/reset_password.php?token=' . urlencode($reset_token);
        
        $body = $this->getTemplate('password_reset', [
            'user_name' => $user_name,
            'reset_link' => $reset_link,
            'app_url' => APP_URL
        ]);

        return $this->queueEmail($user_email, $subject, $body, 'custom');
    }

    /**
     * Queue email in database for processing
     */
    private function queueEmail($recipient_email, $subject, $body, $type = 'custom', $recipient_id = null) {
        $query = "INSERT INTO email_queue (recipient_email, recipient_id, subject, body, type, status)
                  VALUES (?, ?, ?, ?, ?, 'pending')";
        
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            error_log("Queue Email Error: " . $this->conn->error);
            return false;
        }

        $stmt->bind_param("sises", $recipient_email, $recipient_id, $subject, $body, $type);
        $result = $stmt->execute();
        $stmt->close();

        return $result;
    }

    /**
     * Get email template
     */
    private function getTemplate($template_name, $data = []) {
        $templates = [
            'appointment_confirmation' => $this->appointmentConfirmationTemplate($data),
            'appointment_reminder' => $this->appointmentReminderTemplate($data),
            'prescription_notification' => $this->prescriptionNotificationTemplate($data),
            'record_update' => $this->recordUpdateTemplate($data),
            'welcome' => $this->welcomeTemplate($data),
            'password_reset' => $this->passwordResetTemplate($data),
        ];

        return $templates[$template_name] ?? '';
    }

    private function appointmentConfirmationTemplate($data) {
        return "
        <html>
        <body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">
            <div style=\"max-width: 600px; margin: 0 auto; border: 1px solid #ddd; border-radius: 8px; overflow: hidden;\">
                <div style=\"background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px;\">
                    <h2 style=\"margin: 0;\">Appointment Confirmed</h2>
                </div>
                <div style=\"padding: 30px;\">
                    <p>Dear {$data['patient_name']},</p>
                    <p>Your appointment has been confirmed with <strong>{$data['doctor_name']}</strong>.</p>
                    
                    <div style=\"background: #f5f5f5; padding: 20px; border-radius: 8px; margin: 20px 0;\">
                        <p><strong>Appointment Details:</strong></p>
                        <ul style=\"list-style: none; padding: 0;\">
                            <li><strong>Date & Time:</strong> {$data['appointment_date']}</li>
                            <li><strong>Type:</strong> {$data['consultation_type']}</li>
                            <li><strong>Doctor:</strong> {$data['doctor_name']}</li>
                        </ul>
                    </div>
                    
                    <p><a href=\"{$data['app_url']}\" style=\"display: inline-block; background: #667eea; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;\">View Appointment</a></p>
                    
                    <p>If you need to reschedule or cancel, please contact us at {$data['contact_email']}.</p>
                    <p>Best regards,<br>TeleMedics Team</p>
                </div>
                <div style=\"background: #f9f9f9; padding: 20px; text-align: center; font-size: 12px; color: #888; border-top: 1px solid #ddd;\">
                    <p>© " . date('Y') . " TeleMedics. All rights reserved.</p>
                </div>
            </div>
        </body>
        </html>";
    }

    private function appointmentReminderTemplate($data) {
        return "
        <html>
        <body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">
            <div style=\"max-width: 600px; margin: 0 auto; border: 1px solid #ddd; border-radius: 8px; overflow: hidden;\">
                <div style=\"background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); color: white; padding: 20px;\">
                    <h2 style=\"margin: 0;\">Appointment Reminder</h2>
                </div>
                <div style=\"padding: 30px;\">
                    <p>Dear {$data['patient_name']},</p>
                    <p>This is a reminder that you have an appointment tomorrow with <strong>{$data['doctor_name']}</strong>.</p>
                    
                    <div style=\"background: #fff3cd; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #ffc107;\">
                        <p><strong>Tomorrow at:</strong> {$data['appointment_date']}</p>
                    </div>
                    
                    <p><a href=\"{$data['app_url']}\" style=\"display: inline-block; background: #f5576c; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;\">Log In to TeleMedics</a></p>
                    
                    <p>Please ensure you are ready 5 minutes before the appointment starts.</p>
                    <p>Best regards,<br>TeleMedics Team</p>
                </div>
            </div>
        </body>
        </html>";
    }

    private function prescriptionNotificationTemplate($data) {
        return "
        <html>
        <body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">
            <div style=\"max-width: 600px; margin: 0 auto; border: 1px solid #ddd; border-radius: 8px; overflow: hidden;\">
                <div style=\"background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); color: white; padding: 20px;\">
                    <h2 style=\"margin: 0;\">New Prescription Available</h2>
                </div>
                <div style=\"padding: 30px;\">
                    <p>Dear {$data['patient_name']},</p>
                    <p>Dr. {$data['doctor_name']} has uploaded a new prescription for you.</p>
                    
                    <p style=\"margin-top: 30px;\"><a href=\"{$data['prescription_link']}\" style=\"display: inline-block; background: #00f2fe; color: #333; padding: 10px 20px; text-decoration: none; border-radius: 5px; font-weight: bold;\">View Prescription</a></p>
                    
                    <p>Log in to your TeleMedics account to view and download the prescription.</p>
                    <p>Best regards,<br>TeleMedics Team</p>
                </div>
            </div>
        </body>
        </html>";
    }

    private function recordUpdateTemplate($data) {
        return "
        <html>
        <body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">
            <div style=\"max-width: 600px; margin: 0 auto; border: 1px solid #ddd; border-radius: 8px; overflow: hidden;\">
                <div style=\"background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%); color: white; padding: 20px;\">
                    <h2 style=\"margin: 0;\">Medical Record Update</h2>
                </div>
                <div style=\"padding: 30px;\">
                    <p>Dear {$data['user_name']},</p>
                    <p>Your medical records have been updated by <strong>Dr. {$data['doctor_name']}</strong>.</p>
                    <p><strong>Record Type:</strong> {$data['record_type']}</p>
                    
                    <p style=\"margin-top: 30px;\"><a href=\"{$data['app_url']}/view_records.php\" style=\"display: inline-block; background: #38f9d7; color: #333; padding: 10px 20px; text-decoration: none; border-radius: 5px; font-weight: bold;\">View Your Records</a></p>
                    
                    <p>Best regards,<br>TeleMedics Team</p>
                </div>
            </div>
        </body>
        </html>";
    }

    private function welcomeTemplate($data) {
        return "
        <html>
        <body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">
            <div style=\"max-width: 600px; margin: 0 auto; border: 1px solid #ddd; border-radius: 8px; overflow: hidden;\">
                <div style=\"background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px;\">
                    <h1 style=\"margin: 0;\">Welcome to TeleMedics!</h1>
                </div>
                <div style=\"padding: 30px;\">
                    <p>Dear {$data['user_name']},</p>
                    <p>Welcome to TeleMedics, your trusted telemedicine platform!</p>
                    
                    <p>Your account has been successfully created as a <strong>{$data['user_role']}</strong>.</p>
                    
                    <div style=\"background: #f5f5f5; padding: 20px; border-radius: 8px; margin: 20px 0;\">
                        <p><strong>Getting Started:</strong></p>
                        <ul>
                            <li>Complete your profile with additional information</li>
                            <li>Book an appointment with a doctor</li>
                            <li>Access your medical records securely</li>
                            <li>Communicate with healthcare providers</li>
                        </ul>
                    </div>
                    
                    <p><a href=\"{$data['login_url']}\" style=\"display: inline-block; background: #667eea; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;\">Log In Now</a></p>
                    
                    <p>If you have any questions, please don't hesitate to reach out.</p>
                    <p>Best regards,<br>TeleMedics Team</p>
                </div>
            </div>
        </body>
        </html>";
    }

    private function passwordResetTemplate($data) {
        return "
        <html>
        <body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">
            <div style=\"max-width: 600px; margin: 0 auto; border: 1px solid #ddd; border-radius: 8px; overflow: hidden;\">
                <div style=\"background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); color: white; padding: 20px;\">
                    <h2 style=\"margin: 0;\">Password Reset Request</h2>
                </div>
                <div style=\"padding: 30px;\">
                    <p>Dear {$data['user_name']},</p>
                    <p>We received a request to reset your password. Click the link below to proceed:</p>
                    
                    <p style=\"margin-top: 30px; text-align: center;\">
                        <a href=\"{$data['reset_link']}\" style=\"display: inline-block; background: #f5576c; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; font-weight: bold;\">Reset Password</a>
                    </p>
                    
                    <p style=\"background: #fff3cd; padding: 15px; border-radius: 5px; margin: 20px 0;\">
                        <strong>This link will expire in 1 hour.</strong><br>
                        If you did not request a password reset, please ignore this email.
                    </p>
                    
                    <p>Best regards,<br>TeleMedics Team</p>
                </div>
            </div>
        </body>
        </html>";
    }

    /**
     * Actually send queued emails (called by cron job or scheduler)
     * This would be used in a background process
     */
    public function processQueuedEmails($limit = 10) {
        $query = "SELECT id, recipient_email, subject, body FROM email_queue 
                  WHERE status = 'pending' AND attempts < 3 
                  LIMIT ?";
        
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            error_log("Process Queue Error: " . $this->conn->error);
            return false;
        }

        $stmt->bind_param("i", $limit);
        $stmt->execute();
        $result = $stmt->get_result();

        $sent_count = 0;
        while ($email = $result->fetch_assoc()) {
            if ($this->sendEmailViaSmtp($email['recipient_email'], $email['subject'], $email['body'])) {
                $this->updateEmailStatus($email['id'], 'sent');
                $sent_count++;
            } else {
                $this->incrementEmailAttempt($email['id']);
            }
        }

        $stmt->close();
        return $sent_count;
    }

    /**
     * Send email via SMTP (implement with PHPMailer or similar in production)
     */
    private function sendEmailViaSmtp($to, $subject, $body) {
        // This is a placeholder. In production, use PHPMailer:
        // 
        // $mail = new PHPMailer(true);
        // try {
        //     $mail->isSMTP();
        //     $mail->Host = $this->host;
        //     $mail->SMTPAuth = true;
        //     $mail->Username = $this->username;
        //     $mail->Password = $this->password;
        //     $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        //     $mail->Port = $this->port;
        //     $mail->setFrom($this->from_email, $this->from_name);
        //     $mail->addAddress($to);
        //     $mail->isHTML(true);
        //     $mail->Subject = $subject;
        //     $mail->Body = $body;
        //     $mail->send();
        //     return true;
        // } catch (Exception $e) {
        //     error_log("Email send error: " . $e->getMessage());
        //     return false;
        // }

        // For development, use mail() function
        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type: text/html; charset=UTF-8\r\n";
        $headers .= "From: {$this->from_email}\r\n";
        
        return mail($to, $subject, $body, $headers);
    }

    private function updateEmailStatus($email_id, $status) {
        $query = "UPDATE email_queue SET status = ?, last_attempt = NOW() WHERE id = ?";
        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("si", $status, $email_id);
            $stmt->execute();
            $stmt->close();
            return true;
        }
        return false;
    }

    private function incrementEmailAttempt($email_id) {
        $query = "UPDATE email_queue SET attempts = attempts + 1, last_attempt = NOW() WHERE id = ?";
        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("i", $email_id);
            $stmt->execute();
            $stmt->close();
            return true;
        }
        return false;
    }
}
?>
