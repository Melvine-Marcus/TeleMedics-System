<?php
/**
 * OPD (Outpatient Department) Module
 * Manages outpatient appointments, consultations, and follow-ups
 */

class OPDManager {
    private $db;
    private $rbac;
    
    public function __construct($db, $rbac) {
        $this->db = $db;
        $this->rbac = $rbac;
    }
    
    /**
     * Book new appointment
     */
    public function bookAppointment($patient_id, $doctor_id, $appointment_date, $appointment_time, $department_id, $purpose, $consultation_mode = 'in_person') {
        try {
            // Authorize access
            $this->rbac->requirePermission('create_appointment');
            
            // Validate appointment date is in future
            $appointment_datetime = "$appointment_date $appointment_time";
            if (strtotime($appointment_datetime) <= time()) {
                throw new Exception("Appointment date/time must be in the future");
            }
            
            // Check doctor availability
            $availability = $this->checkDoctorAvailability($doctor_id, $appointment_date, $appointment_time);
            if (!$availability['available']) {
                throw new Exception("Doctor is not available at this time: " . $availability['reason']);
            }
            
            // Validate consultation mode for telemedicine
            if (in_array($consultation_mode, ['video', 'phone', 'chat'])) {
                $config_stmt = $this->db->prepare("
                    SELECT config_value FROM system_configurations
                    WHERE config_key = 'enable_telemedicine'
                ");
                $config_stmt->execute();
                $config = $config_stmt->get_result()->fetch_assoc();
                
                if ($config['config_value'] !== 'true') {
                    throw new Exception("Telemedicine is not enabled");
                }
            }
            
            // Create appointment
            $status = 'scheduled';
            $created_by = $_SESSION['user_id'] ?? null;
            
            $stmt = $this->db->prepare("
                INSERT INTO appointments (
                    patient_id, doctor_id, department_id, appointment_date,
                    appointment_time, appointment_datetime, appointment_type,
                    purpose, status, consultation_mode, created_by_id, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, 'consultation', ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param(
                'iiiissssssi',
                $patient_id, $doctor_id, $department_id, $appointment_date,
                $appointment_time, $appointment_datetime, $purpose, $status, $consultation_mode, $created_by
            );
            
            if ($stmt->execute()) {
                $appointment_id = $this->db->insert_id;
                
                // Create notification for patient
                $this->createNotification(
                    $patient_id,
                    'appointment',
                    'Appointment Confirmed',
                    "Your appointment on $appointment_date at $appointment_time has been confirmed",
                    'appointments',
                    $appointment_id
                );
                
                // Create notification for doctor
                $this->createNotification(
                    $doctor_id,
                    'appointment',
                    'New Appointment',
                    "New appointment scheduled for $appointment_date at $appointment_time",
                    'appointments',
                    $appointment_id
                );
                
                return [
                    'success' => true,
                    'appointment_id' => $appointment_id,
                    'message' => 'Appointment booked successfully'
                ];
            }
            
            throw new Exception("Failed to book appointment");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Check doctor availability
     */
    private function checkDoctorAvailability($doctor_id, $appointment_date, $appointment_time) {
        // Check if doctor has scheduled working hours
        $stmt = $this->db->prepare("
            SELECT shift_type FROM staff_schedules
            WHERE staff_id = ? AND shift_date = ?
        ");
        $stmt->bind_param('is', $doctor_id, $appointment_date);
        $stmt->execute();
        $schedule = $stmt->get_result()->fetch_assoc();
        
        if (!$schedule) {
            return ['available' => false, 'reason' => 'Doctor has no scheduled hours'];
        }
        
        // Check for conflicting appointments
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as conflict_count
            FROM appointments
            WHERE doctor_id = ?
            AND appointment_date = ?
            AND appointment_time = ?
            AND status NOT IN ('cancelled')
        ");
        $stmt->bind_param('iss', $doctor_id, $appointment_date, $appointment_time);
        $stmt->execute();
        $conflict = $stmt->get_result()->fetch_assoc();
        
        if ($conflict['conflict_count'] > 0) {
            return ['available' => false, 'reason' => 'Time slot already booked'];
        }
        
        return ['available' => true];
    }
    
    /**
     * Get available appointment slots for doctor
     */
    public function getAvailableSlots($doctor_id, $date, $duration_minutes = 30) {
        try {
            $slots = [];
            $slot_duration = intval($duration_minutes);
            
            // Get doctor's schedule for this date
            $stmt = $this->db->prepare("
                SELECT shift_start_time, shift_end_time FROM staff_schedules
                WHERE staff_id = ? AND shift_date = ?
            ");
            $stmt->bind_param('is', $doctor_id, $date);
            $stmt->execute();
            $schedule = $stmt->get_result()->fetch_assoc();
            
            if (!$schedule) {
                return ['available_slots' => []];
            }
            
            // Get booked appointments for this date
            $stmt = $this->db->prepare("
                SELECT appointment_time FROM appointments
                WHERE doctor_id = ? AND appointment_date = ?
                AND status NOT IN ('cancelled')
            ");
            $stmt->bind_param('is', $doctor_id, $date);
            $stmt->execute();
            $booked_result = $stmt->get_result();
            
            $booked_times = [];
            while ($row = $booked_result->fetch_assoc()) {
                $booked_times[] = $row['appointment_time'];
            }
            
            // Generate available slots
            $start_time = strtotime($schedule['shift_start_time']);
            $end_time = strtotime($schedule['shift_end_time']);
            
            for ($current = $start_time; $current < $end_time; $current += ($slot_duration * 60)) {
                $slot_time = date('H:i', $current);
                
                if (!in_array($slot_time, $booked_times)) {
                    $slots[] = [
                        'time' => $slot_time,
                        'available' => true
                    ];
                }
            }
            
            return ['available_slots' => $slots];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Reschedule appointment
     */
    public function rescheduleAppointment($appointment_id, $new_date, $new_time) {
        try {
            $this->rbac->requirePermission('reschedule_appointment');
            
            // Get current appointment
            $stmt = $this->db->prepare("
                SELECT patient_id, doctor_id, appointment_date, appointment_time
                FROM appointments WHERE appointment_id = ?
            ");
            $stmt->bind_param('i', $appointment_id);
            $stmt->execute();
            $appointment = $stmt->get_result()->fetch_assoc();
            
            if (!$appointment) {
                throw new Exception("Appointment not found");
            }
            
            // Check new doctor availability
            $availability = $this->checkDoctorAvailability($appointment['doctor_id'], $new_date, $new_time);
            if (!$availability['available']) {
                throw new Exception("New time slot unavailable: " . $availability['reason']);
            }
            
            // Update appointment
            $new_datetime = "$new_date $new_time";
            $stmt = $this->db->prepare("
                UPDATE appointments
                SET appointment_date = ?, appointment_time = ?,
                    appointment_datetime = ?, updated_at = NOW()
                WHERE appointment_id = ?
            ");
            $stmt->bind_param('sssi', $new_date, $new_time, $new_datetime, $appointment_id);
            
            if ($stmt->execute()) {
                // Notify patient and doctor
                $this->createNotification(
                    $appointment['patient_id'],
                    'appointment',
                    'Appointment Rescheduled',
                    "Your appointment has been rescheduled to $new_date at $new_time",
                    'appointments',
                    $appointment_id
                );
                
                return [
                    'success' => true,
                    'message' => 'Appointment rescheduled successfully'
                ];
            }
            
            throw new Exception("Failed to reschedule appointment");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Cancel appointment
     */
    public function cancelAppointment($appointment_id, $reason = null) {
        try {
            $this->rbac->requirePermission('cancel_appointment');
            
            // Get appointment details
            $stmt = $this->db->prepare("
                SELECT patient_id, doctor_id, status FROM appointments WHERE appointment_id = ?
            ");
            $stmt->bind_param('i', $appointment_id);
            $stmt->execute();
            $appointment = $stmt->get_result()->fetch_assoc();
            
            if (!$appointment) {
                throw new Exception("Appointment not found");
            }
            
            if ($appointment['status'] === 'cancelled') {
                throw new Exception("Appointment is already cancelled");
            }
            
            // Cancel appointment
            $cancelled_by = $_SESSION['user_id'] ?? null;
            $stmt = $this->db->prepare("
                UPDATE appointments
                SET status = 'cancelled', cancellation_reason = ?,
                    cancelled_by_id = ?, cancelled_at = NOW()
                WHERE appointment_id = ?
            ");
            $stmt->bind_param('sii', $reason, $cancelled_by, $appointment_id);
            
            if ($stmt->execute()) {
                // Notify patient
                $this->createNotification(
                    $appointment['patient_id'],
                    'appointment',
                    'Appointment Cancelled',
                    "Your appointment has been cancelled. Reason: " . ($reason ?? 'No reason provided'),
                    'appointments',
                    $appointment_id
                );
                
                return [
                    'success' => true,
                    'message' => 'Appointment cancelled successfully'
                ];
            }
            
            throw new Exception("Failed to cancel appointment");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Create patient encounter (consultation record)
     */
    public function createEncounter($patient_id, $doctor_id, $department_id, $visit_reason, $appointment_id = null) {
        try {
            $this->rbac->requirePermission('create_encounter');
            
            // Validate patient exists
            $stmt = $this->db->prepare("SELECT patient_id FROM patients WHERE patient_id = ?");
            $stmt->bind_param('i', $patient_id);
            $stmt->execute();
            if ($stmt->get_result()->num_rows === 0) {
                throw new Exception("Patient not found");
            }
            
            // Create encounter
            $encounter_type = 'consultation';
            $status = 'active';
            $priority = 'routine';
            
            $stmt = $this->db->prepare("
                INSERT INTO patient_encounters (
                    patient_id, encounter_date, encounter_type,
                    consulting_doctor_id, department_id,
                    visit_reason, status, priority
                ) VALUES (?, NOW(), ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->bind_param(
                'isiiiss',
                $patient_id, $encounter_type, $doctor_id, $department_id,
                $visit_reason, $status, $priority
            );
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'encounter_id' => $this->db->insert_id,
                    'message' => 'Encounter created successfully'
                ];
            }
            
            throw new Exception("Failed to create encounter");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Write consultation notes
     */
    public function writeConsultationNotes($encounter_id, $note_type, $note_content, $diagnosis = null) {
        try {
            $this->rbac->requirePermission('write_consultation_notes');
            
            // Get encounter details
            $stmt = $this->db->prepare("
                SELECT patient_id FROM patient_encounters WHERE encounter_id = ?
            ");
            $stmt->bind_param('i', $encounter_id);
            $stmt->execute();
            $encounter = $stmt->get_result()->fetch_assoc();
            
            if (!$encounter) {
                throw new Exception("Encounter not found");
            }
            
            $created_by = $_SESSION['user_id'] ?? null;
            $is_draft = true;
            
            $stmt = $this->db->prepare("
                INSERT INTO consultation_notes (
                    encounter_id, patient_id, created_by_id,
                    note_type, note_content, diagnosis_suggested,
                    is_draft, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param(
                'iiissi',
                $encounter_id, $encounter['patient_id'], $created_by,
                $note_type, $note_content, $diagnosis, $is_draft
            );
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'note_id' => $this->db->insert_id,
                    'message' => 'Consultation note saved as draft'
                ];
            }
            
            throw new Exception("Failed to save consultation note");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Sign/finalize consultation notes
     */
    public function signConsultationNotes($note_id, $signature_data = null) {
        try {
            $this->rbac->requirePermission('sign_consultation_notes');
            
            $signed_by = $_SESSION['user_id'] ?? null;
            $is_signed = true;
            
            $stmt = $this->db->prepare("
                UPDATE consultation_notes
                SET is_signed = ?, signed_by_id = ?, signed_at = NOW(), is_draft = false
                WHERE note_id = ?
            ");
            
            $stmt->bind_param('iii', $is_signed, $signed_by, $note_id);
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'message' => 'Consultation notes signed successfully'
                ];
            }
            
            throw new Exception("Failed to sign consultation notes");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get appointment details
     */
    public function getAppointmentDetails($appointment_id) {
        try {
            $stmt = $this->db->prepare("
                SELECT a.*, p.medical_record_number, p.first_name, p.last_name,
                       p.date_of_birth, p.gender, p.phone,
                       s.first_name as doctor_first, s.last_name as doctor_last,
                       d.name as department_name
                FROM appointments a
                JOIN patients p ON a.patient_id = p.patient_id
                JOIN staff s ON a.doctor_id = s.staff_id
                LEFT JOIN departments d ON a.department_id = d.department_id
                WHERE a.appointment_id = ?
            ");
            
            $stmt->bind_param('i', $appointment_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                throw new Exception("Appointment not found");
            }
            
            return [
                'success' => true,
                'appointment' => $result->fetch_assoc()
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Create follow-up appointment
     */
    public function createFollowUp($original_appointment_id, $followup_period) {
        try {
            $this->rbac->requirePermission('create_appointment');
            
            // Get original appointment
            $stmt = $this->db->prepare("
                SELECT patient_id, doctor_id, department_id, appointment_date
                FROM appointments WHERE appointment_id = ?
            ");
            $stmt->bind_param('i', $original_appointment_id);
            $stmt->execute();
            $appointment = $stmt->get_result()->fetch_assoc();
            
            if (!$appointment) {
                throw new Exception("Original appointment not found");
            }
            
            // Calculate follow-up date
            $followup_date = $this->calculateFollowupDate($appointment['appointment_date'], $followup_period);
            $followup_time = '10:00'; // Default morning time
            
            // Create follow-up record
            $status = 'pending';
            $stmt = $this->db->prepare("
                INSERT INTO appointment_followups (
                    original_appointment_id, followup_period,
                    scheduled_date, status
                ) VALUES (?, ?, ?, ?)
            ");
            
            $stmt->bind_param('isss', $original_appointment_id, $followup_period, $followup_date, $status);
            
            if ($stmt->execute()) {
                $followup_id = $this->db->insert_id;
                
                // Notify patient about follow-up
                $this->createNotification(
                    $appointment['patient_id'],
                    'appointment',
                    'Follow-up Appointment Required',
                    "You have a follow-up appointment scheduled for $followup_date",
                    'appointment_followups',
                    $followup_id
                );
                
                return [
                    'success' => true,
                    'followup_id' => $followup_id,
                    'scheduled_date' => $followup_date,
                    'message' => 'Follow-up appointment scheduled successfully'
                ];
            }
            
            throw new Exception("Failed to create follow-up");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Calculate follow-up date
     */
    private function calculateFollowupDate($reference_date, $period) {
        $date = new DateTime($reference_date);
        
        switch ($period) {
            case '1_day': $date->add(new DateInterval('P1D')); break;
            case '3_days': $date->add(new DateInterval('P3D')); break;
            case '1_week': $date->add(new DateInterval('P1W')); break;
            case '2_weeks': $date->add(new DateInterval('P2W')); break;
            case '1_month': $date->add(new DateInterval('P1M')); break;
            case '3_months': $date->add(new DateInterval('P3M')); break;
            case '6_months': $date->add(new DateInterval('P6M')); break;
            case '1_year': $date->add(new DateInterval('P1Y')); break;
            default: $date->add(new DateInterval('P1W'));
        }
        
        return $date->format('Y-m-d');
    }
    
    /**
     * Create notification
     */
    private function createNotification($recipient_id, $notification_type, $title, $message, $entity_type, $entity_id) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO notifications (recipient_id, notification_type, title, message, related_entity_type, related_entity_id, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param('issssi', $recipient_id, $notification_type, $title, $message, $entity_type, $entity_id);
            $stmt->execute();
        } catch (Exception $e) {
            error_log("Failed to create notification: " . $e->getMessage());
        }
    }
}

// Direct access test support for Module Manager 'Test Handler'
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'])) {
    echo '<div style="padding:20px; font-family:Arial, sans-serif; background:#f8f9fa; color:#333;">';
    echo '<h2>Module Handler: </h2>';
    echo '<p>Module file imported successfully and module class is available.</p>';
    echo '<p>For action, invoke methods via API / module manager integration.</p>';
    echo '</div>';
    exit();
}
?>

