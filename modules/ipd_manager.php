<?php
/**
 * IPD (Inpatient Department) Module
 * Manages patient admissions, bed management, and discharges
 */

class IPDManager {
    private $db;
    private $rbac;
    
    public function __construct($db, $rbac) {
        $this->db = $db;
        $this->rbac = $rbac;
    }
    
    /**
     * Admit patient to hospital
     */
    public function admitPatient($patient_id, $admission_type, $admission_source, $ward_id, $bed_number, $doctor_id, $chief_complaint, $provisional_diagnosis) {
        try {
            $this->rbac->requirePermission('admit_patient');
            
            // Validate bed availability
            $bed_available = $this->checkBedAvailability($bed_number, $ward_id);
            if (!$bed_available) {
                throw new Exception("Bed is not available");
            }
            
            // Get room number from bed
            $stmt = $this->db->prepare("
                SELECT room_number FROM beds WHERE bed_number = ? AND ward_id = ?
            ");
            $stmt->bind_param('ss', $bed_number, $ward_id);
            $stmt->execute();
            $bed_info = $stmt->get_result()->fetch_assoc();
            
            if (!$bed_info) {
                throw new Exception("Bed not found");
            }
            
            $room_number = $bed_info['room_number'];
            $admission_date = date('Y-m-d H:i:s');
            $status = 'active';
            $admitting_officer = $_SESSION['user_id'] ?? null;
            
            // Create admission
            $stmt = $this->db->prepare("
                INSERT INTO admissions (
                    patient_id, admission_date, admission_type, admission_source,
                    ward_id, bed_number, room_number, attending_doctor_id,
                    admitting_officer_id, chief_complaint, provisional_diagnosis,
                    admission_status, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param(
                'issssssiiiss',
                $patient_id, $admission_date, $admission_type, $admission_source,
                $ward_id, $bed_number, $room_number, $doctor_id,
                $admitting_officer, $chief_complaint, $provisional_diagnosis, $status
            );
            
            if ($stmt->execute()) {
                $admission_id = $this->db->insert_id;
                
                // Mark bed as occupied
                $this->markBedOccupied($bed_number, $ward_id, $patient_id);
                
                // Create notification
                $this->createNotification(
                    $doctor_id,
                    'admission',
                    'New Patient Admission',
                    "New patient admitted to $ward_id - Bed: $bed_number",
                    'admissions',
                    $admission_id
                );
                
                return [
                    'success' => true,
                    'admission_id' => $admission_id,
                    'message' => 'Patient admitted successfully'
                ];
            }
            
            throw new Exception("Failed to admit patient");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Check bed availability
     */
    private function checkBedAvailability($bed_number, $ward_id) {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as occupied_count
            FROM admissions
            WHERE bed_number = ? AND ward_id = ?
            AND admission_status = 'active'
        ");
        $stmt->bind_param('ss', $bed_number, $ward_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        
        return $result['occupied_count'] === 0;
    }
    
    /**
     * Mark bed as occupied
     */
    private function markBedOccupied($bed_number, $ward_id, $patient_id) {
        // Create bed_occupancy record (if table exists)
        $stmt = $this->db->prepare("
            INSERT INTO bed_occupancy (bed_number, ward_id, patient_id, occupancy_date)
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE patient_id = ?, occupancy_date = NOW()
        ");
        $stmt->bind_param('ssii', $bed_number, $ward_id, $patient_id, $patient_id);
        $stmt->execute();
    }
    
    /**
     * Transfer patient to different bed/ward
     */
    public function transferPatient($admission_id, $new_ward_id, $new_bed_number, $reason = null) {
        try {
            $this->rbac->requirePermission('transfer_patient');
            
            // Get current admission
            $stmt = $this->db->prepare("
                SELECT patient_id, bed_number, ward_id FROM admissions
                WHERE admission_id = ? AND admission_status = 'active'
            ");
            $stmt->bind_param('i', $admission_id);
            $stmt->execute();
            $admission = $stmt->get_result()->fetch_assoc();
            
            if (!$admission) {
                throw new Exception("Active admission not found");
            }
            
            // Check new bed availability
            if (!$this->checkBedAvailability($new_bed_number, $new_ward_id)) {
                throw new Exception("New bed is not available");
            }
            
            // Free current bed
            $this->freeBed($admission['bed_number'], $admission['ward_id']);
            
            // Update admission with new bed
            $stmt = $this->db->prepare("
                UPDATE admissions
                SET bed_number = ?, ward_id = ?, updated_at = NOW()
                WHERE admission_id = ?
            ");
            $stmt->bind_param('ssi', $new_bed_number, $new_ward_id, $admission_id);
            
            if ($stmt->execute()) {
                // Mark new bed as occupied
                $this->markBedOccupied($new_bed_number, $new_ward_id, $admission['patient_id']);
                
                // Log transfer in audit
                $this->logTransfer($admission_id, $admission['ward_id'], $admission['bed_number'], $new_ward_id, $new_bed_number, $reason);
                
                return [
                    'success' => true,
                    'message' => 'Patient transferred successfully'
                ];
            }
            
            throw new Exception("Failed to transfer patient");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Free bed
     */
    private function freeBed($bed_number, $ward_id) {
        $stmt = $this->db->prepare("
            DELETE FROM bed_occupancy
            WHERE bed_number = ? AND ward_id = ?
        ");
        $stmt->bind_param('ss', $bed_number, $ward_id);
        $stmt->execute();
    }
    
    /**
     * Add admission diagnosis
     */
    public function addAdmissionDiagnosis($admission_id, $diagnosis_name, $diagnosis_type = 'principal', $icd_code = null) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO admission_diagnosis (
                    admission_id, diagnosis_name, diagnosis_type,
                    diagnosis_code, onset_date, status
                ) VALUES (?, ?, ?, ?, NOW(), 'active')
            ");
            
            $stmt->bind_param('isss', $admission_id, $diagnosis_name, $diagnosis_type, $icd_code);
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'diagnosis_id' => $this->db->insert_id,
                    'message' => 'Diagnosis added successfully'
                ];
            }
            
            throw new Exception("Failed to add diagnosis");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Record daily charges for admission
     */
    public function addAdmissionCharge($admission_id, $charge_type, $description, $quantity, $unit_price) {
        try {
            $total_amount = $quantity * $unit_price;
            
            $stmt = $this->db->prepare("
                INSERT INTO admission_charges (
                    admission_id, charge_date, charge_type, description,
                    quantity, unit_price, total_amount
                ) VALUES (?, NOW(), ?, ?, ?, ?, ?)
            ");
            
            $stmt->bind_param('isiidd', $admission_id, $charge_type, $description, $quantity, $unit_price, $total_amount);
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'charge_id' => $this->db->insert_id,
                    'amount' => $total_amount
                ];
            }
            
            throw new Exception("Failed to add charge");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Discharge patient
     */
    public function dischargePatient($admission_id, $discharge_summary, $follow_up_date = null) {
        try {
            $this->rbac->requirePermission('discharge_patient');
            
            // Get admission details
            $stmt = $this->db->prepare("
                SELECT patient_id, bed_number, ward_id FROM admissions
                WHERE admission_id = ? AND admission_status = 'active'
            ");
            $stmt->bind_param('i', $admission_id);
            $stmt->execute();
            $admission = $stmt->get_result()->fetch_assoc();
            
            if (!$admission) {
                throw new Exception("Active admission not found");
            }
            
            // Calculate length of stay
            $stmt = $this->db->prepare("
                SELECT DATEDIFF(NOW(), admission_date) as los
                FROM admissions WHERE admission_id = ?
            ");
            $stmt->bind_param('i', $admission_id);
            $stmt->execute();
            $los = $stmt->get_result()->fetch_assoc()['los'];
            
            // Update admission with discharge info
            $discharge_date = date('Y-m-d H:i:s');
            $status = 'discharged';
            $discharge_officer = $_SESSION['user_id'] ?? null;
            
            $stmt = $this->db->prepare("
                UPDATE admissions
                SET discharge_date = ?, discharge_summary = ?,
                    discharge_officer_id = ?, admission_status = ?,
                    length_of_stay = ?, follow_up_date = ? , updated_at = NOW()
                WHERE admission_id = ?
            ");
            
            $stmt->bind_param('ssisisi', $discharge_date, $discharge_summary, $discharge_officer, $status, $los, $follow_up_date, $admission_id);
            
            if ($stmt->execute()) {
                // Free bed
                $this->freeBed($admission['bed_number'], $admission['ward_id']);
                
                // Create notification
                $this->createNotification(
                    $admission['patient_id'],
                    'discharge',
                    'Discharge from Hospital',
                    "You have been discharged. Follow-up appointment: " . ($follow_up_date ?? 'As needed'),
                    'admissions',
                    $admission_id
                );
                
                return [
                    'success' => true,
                    'message' => 'Patient discharged successfully',
                    'length_of_stay' => $los
                ];
            }
            
            throw new Exception("Failed to discharge patient");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Create discharge summary
     */
    public function createDischargeSummary($admission_id, $diagnosis, $treatment_given, $medications, $follow_up_instructions) {
        try {
            $this->rbac->requirePermission('create_discharge_summary');
            
            $discharge_notes = "
            DIAGNOSIS: $diagnosis
            TREATMENT PROVIDED: $treatment_given
            MEDICATIONS AT DISCHARGE: $medications
            FOLLOW-UP INSTRUCTIONS: $follow_up_instructions
            ";
            
            // Update admission with discharge notes
            $stmt = $this->db->prepare("
                UPDATE admissions
                SET discharge_notes = ?
                WHERE admission_id = ?
            ");
            
            $stmt->bind_param('si', $discharge_notes, $admission_id);
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'message' => 'Discharge summary created successfully'
                ];
            }
            
            throw new Exception("Failed to create discharge summary");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get active admissions
     */
    public function getActiveAdmissions($limit = 50, $offset = 0) {
        try {
            $stmt = $this->db->prepare("
                SELECT a.*, p.medical_record_number, p.first_name, p.last_name,
                       CONCAT(s.first_name, ' ', s.last_name) as doctor_name
                FROM admissions a
                JOIN patients p ON a.patient_id = p.patient_id
                LEFT JOIN staff s ON a.attending_doctor_id = s.staff_id
                WHERE a.admission_status = 'active'
                ORDER BY a.admission_date DESC
                LIMIT ? OFFSET ?
            ");
            
            $stmt->bind_param('ii', $limit, $offset);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $admissions = [];
            while ($row = $result->fetch_assoc()) {
                $admissions[] = $row;
            }
            
            return [
                'success' => true,
                'admissions' => $admissions,
                'count' => count($admissions)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Log patient transfer
     */
    private function logTransfer($admission_id, $old_ward, $old_bed, $new_ward, $new_bed, $reason) {
        $description = "Transfer from $old_ward-$old_bed to $new_ward-$new_bed. Reason: $reason";
        
        $stmt = $this->db->prepare("
            INSERT INTO audit_logs (action_type, entity_type, entity_id, description, log_timestamp)
            VALUES ('patient_transfer', 'admissions', ?, ?, NOW())
        ");
        
        $stmt->bind_param('is', $admission_id, $description);
        $stmt->execute();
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
