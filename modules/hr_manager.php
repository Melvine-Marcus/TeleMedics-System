<?php
/**
 * HR & Staff Management Module
 * Staff records, qualifications, scheduling, and performance management
 */

class HRManager {
    private $db;
    private $rbac;
    
    public function __construct($db, $rbac) {
        $this->db = $db;
        $this->rbac = $rbac;
    }
    
    /**
     * Register new staff member
     */
    public function registerStaff($user_id, $first_name, $last_name, $role_id, $department_id, $job_title, $hire_date, $national_id = null) {
        try {
            $this->rbac->requirePermission('manage_staff');
            
            // Validate department exists
            $stmt = $this->db->prepare("SELECT department_id FROM departments WHERE department_id = ?");
            $stmt->bind_param('i', $department_id);
            $stmt->execute();
            
            if ($stmt->get_result()->num_rows === 0) {
                throw new Exception("Department not found");
            }
            
            // Validate role exists
            $stmt = $this->db->prepare("SELECT role_id FROM staff_roles WHERE role_id = ?");
            $stmt->bind_param('i', $role_id);
            $stmt->execute();
            
            if ($stmt->get_result()->num_rows === 0) {
                throw new Exception("Role not found");
            }
            
            // Create staff record
            $employment_status = 'active';
            $gender = 'Other';
            
            $stmt = $this->db->prepare("
                INSERT INTO staff (
                    user_id, first_name, last_name, staff_role_id,
                    department_id, job_title, hire_date, employment_status,
                    gender, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param(
                'issiiisss',
                $user_id, $first_name, $last_name, $role_id,
                $department_id, $job_title, $hire_date, $employment_status, $gender
            );
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'staff_id' => $this->db->insert_id,
                    'message' => 'Staff member registered successfully'
                ];
            }
            
            throw new Exception("Failed to register staff member");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Add staff qualification
     */
    public function addQualification($staff_id, $qualification_name, $issuing_body, $issue_date, $expiry_date = null) {
        try {
            $this->rbac->requirePermission('manage_staff');
            
            $status = 'active';
            if ($expiry_date && strtotime($expiry_date) < time()) {
                $status = 'expired';
            }
            
            $stmt = $this->db->prepare("
                INSERT INTO staff_qualifications (
                    staff_id, qualification_name, issuing_body,
                    issue_date, expiry_date, status, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param(
                'isssss',
                $staff_id, $qualification_name, $issuing_body,
                $issue_date, $expiry_date, $status
            );
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'qualification_id' => $this->db->insert_id,
                    'message' => 'Qualification added successfully'
                ];
            }
            
            throw new Exception("Failed to add qualification");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Update staff information
     */
    public function updateStaffInfo($staff_id, $updates) {
        try {
            $this->rbac->requirePermission('manage_staff');
            
            // Build update query dynamically
            $allowed_fields = [
                'first_name', 'last_name', 'phone', 'national_id',
                'job_title', 'employment_status', 'salary_grade',
                'bank_account', 'bank_name', 'specialization'
            ];
            
            $set_clauses = [];
            $values = [];
            $types = '';
            
            foreach ($updates as $field => $value) {
                if (in_array($field, $allowed_fields)) {
                    $set_clauses[] = "$field = ?";
                    $values[] = $value;
                    $types .= 's';
                }
            }
            
            if (empty($set_clauses)) {
                throw new Exception("No valid fields to update");
            }
            
            $set_clauses[] = "updated_at = NOW()";
            $values[] = $staff_id;
            $types .= 'i';
            
            $query = "UPDATE staff SET " . implode(', ', $set_clauses) . " WHERE staff_id = ?";
            
            $stmt = $this->db->prepare($query);
            $stmt->bind_param($types, ...$values);
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'message' => 'Staff information updated successfully'
                ];
            }
            
            throw new Exception("Failed to update staff information");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Schedule staff shift
     */
    public function scheduleShift($staff_id, $shift_date, $shift_start_time, $shift_end_time, $shift_type = 'morning') {
        try {
            $this->rbac->requirePermission('manage_staff');
            
            // Validate shift doesn't conflict
            $stmt = $this->db->prepare("
                SELECT schedule_id FROM staff_schedules
                WHERE staff_id = ? AND shift_date = ?
                AND status IN ('scheduled', 'completed')
            ");
            $stmt->bind_param('is', $staff_id, $shift_date);
            $stmt->execute();
            
            if ($stmt->get_result()->num_rows > 0) {
                throw new Exception("Staff already has a scheduled shift on this date");
            }
            
            // Create shift schedule
            $status = 'scheduled';
            
            $stmt = $this->db->prepare("
                INSERT INTO staff_schedules (
                    staff_id, shift_date, shift_start_time,
                    shift_end_time, shift_type, status, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param(
                'isssss',
                $staff_id, $shift_date, $shift_start_time,
                $shift_end_time, $shift_type, $status
            );
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'schedule_id' => $this->db->insert_id,
                    'message' => 'Shift scheduled successfully'
                ];
            }
            
            throw new Exception("Failed to schedule shift");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get staff member details
     */
    public function getStaffDetails($staff_id) {
        try {
            $stmt = $this->db->prepare("
                SELECT s.*, sr.role_name, d.name as department_name,
                       u.email, u.status as account_status
                FROM staff s
                JOIN staff_roles sr ON s.staff_role_id = sr.role_id
                JOIN departments d ON s.department_id = d.department_id
                JOIN users u ON s.user_id = u.user_id
                WHERE s.staff_id = ?
            ");
            
            $stmt->bind_param('i', $staff_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                throw new Exception("Staff member not found");
            }
            
            $staff = $result->fetch_assoc();
            
            // Get qualifications
            $stmt = $this->db->prepare("
                SELECT * FROM staff_qualifications
                WHERE staff_id = ? ORDER BY issue_date DESC
            ");
            $stmt->bind_param('i', $staff_id);
            $stmt->execute();
            $qualifications = [];
            
            $qual_result = $stmt->get_result();
            while ($qual = $qual_result->fetch_assoc()) {
                $qualifications[] = $qual;
            }
            
            $staff['qualifications'] = $qualifications;
            
            // Get recent shifts
            $stmt = $this->db->prepare("
                SELECT * FROM staff_schedules
                WHERE staff_id = ? AND shift_date >= CURDATE()
                ORDER BY shift_date DESC LIMIT 10
            ");
            $stmt->bind_param('i', $staff_id);
            $stmt->execute();
            $schedules = [];
            
            $sched_result = $stmt->get_result();
            while ($sched = $sched_result->fetch_assoc()) {
                $schedules[] = $sched;
            }
            
            $staff['upcoming_schedules'] = $schedules;
            
            return [
                'success' => true,
                'staff' => $staff
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get staff directory by department
     */
    public function getStaffByDepartment($department_id) {
        try {
            $stmt = $this->db->prepare("
                SELECT s.staff_id, s.first_name, s.last_name, s.job_title,
                       s.specialization, s.phone, u.email, sr.role_name,
                       s.employment_status
                FROM staff s
                JOIN staff_roles sr ON s.staff_role_id = sr.role_id
                JOIN users u ON s.user_id = u.user_id
                WHERE s.department_id = ? AND s.employment_status = 'active'
                ORDER BY s.last_name, s.first_name
            ");
            
            $stmt->bind_param('i', $department_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $staff_list = [];
            while ($staff = $result->fetch_assoc()) {
                $staff_list[] = $staff;
            }
            
            return [
                'success' => true,
                'staff' => $staff_list,
                'count' => count($staff_list)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get active on-duty staff
     */
    public function getOnDutyStaff($department_id = null) {
        try {
            $today = date('Y-m-d');
            $current_time = date('H:i:s');
            
            $query = "
                SELECT DISTINCT s.staff_id, s.first_name, s.last_name, s.job_title,
                       sr.role_name, d.name as department_name
                FROM staff s
                JOIN staff_schedules ss ON s.staff_id = ss.staff_id
                JOIN staff_roles sr ON s.staff_role_id = sr.role_id
                JOIN departments d ON s.department_id = d.department_id
                WHERE ss.shift_date = ?
                AND ss.shift_start_time <= ?
                AND ss.shift_end_time >= ?
                AND ss.status IN ('scheduled', 'in_progress')
                AND s.employment_status = 'active'
            ";
            
            if ($department_id) {
                $query .= " AND s.department_id = ?";
            }
            
            $query .= " ORDER BY s.last_name, s.first_name";
            
            $stmt = $this->db->prepare($query);
            
            if ($department_id) {
                $stmt->bind_param('sssi', $today, $current_time, $current_time, $department_id);
            } else {
                $stmt->bind_param('sss', $today, $current_time, $current_time);
            }
            
            $stmt->execute();
            $result = $stmt->get_result();
            
            $on_duty = [];
            while ($staff = $result->fetch_assoc()) {
                $on_duty[] = $staff;
            }
            
            return [
                'success' => true,
                'on_duty_staff' => $on_duty,
                'count' => count($on_duty)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Check staff license/certification expiry
     */
    public function checkExpiringCredentials($days_threshold = 30) {
        try {
            $this->rbac->requirePermission('manage_staff');
            
            $threshold_date = date('Y-m-d', strtotime("+$days_threshold days"));
            
            $stmt = $this->db->prepare("
                SELECT sq.qualification_id, sq.qualification_name, sq.expiry_date,
                       s.staff_id, s.first_name, s.last_name, s.license_number,
                       DATEDIFF(sq.expiry_date, CURDATE()) as days_until_expiry
                FROM staff_qualifications sq
                JOIN staff s ON sq.staff_id = s.staff_id
                WHERE sq.expiry_date <= ? AND sq.expiry_date >= CURDATE()
                AND sq.status != 'expired'
                ORDER BY sq.expiry_date ASC
            ");
            
            $stmt->bind_param('s', $threshold_date);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $expiring_credentials = [];
            while ($row = $result->fetch_assoc()) {
                $expiring_credentials[] = $row;
            }
            
            return [
                'success' => true,
                'expiring_credentials' => $expiring_credentials,
                'count' => count($expiring_credentials)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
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
