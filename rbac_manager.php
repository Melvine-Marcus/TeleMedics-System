<?php
/**
 * RBAC - Role-Based Access Control System
 * TeleMedics Health Management System
 * Implements comprehensive access control based on roles and permissions
 */

class RBACManager {
    private $db;
    private $user_id;
    private $user_role;
    private $user_permissions;
    
    // Define all available permissions in the system
    const PERMISSIONS = [
        // User Management
        'manage_users' => 'Create, edit, delete users',
        'view_all_users' => 'View all system users',
        'change_user_role' => 'Modify user roles',
        'lock_unlock_users' => 'Lock/unlock user accounts',
        
        // Patient Management
        'view_all_patients' => 'Access all patient records',
        'view_own_patients' => 'Access assigned patients only',
        'create_patient' => 'Register new patients',
        'edit_patient_info' => 'Update patient demographics',
        'delete_patient_record' => 'Delete patient records (admin only)',
        'access_patient_history' => 'View complete patient history',
        'export_patient_data' => 'Export patient information',
        
        // Appointments
        'create_appointment' => 'Book appointments',
        'view_all_appointments' => 'View all appointments',
        'view_own_appointments' => 'View own appointments',
        'reschedule_appointment' => 'Reschedule appointments',
        'cancel_appointment' => 'Cancel appointments',
        'confirm_appointment' => 'Confirm appointments',
        
        // Consultations & Clinical
        'create_encounter' => 'Create patient encounters',
        'write_consultation_notes' => 'Write clinical notes',
        'sign_consultation_notes' => 'Sign/authorize clinical notes',
        'view_consultation_history' => 'View consultation history',
        'conduct_video_consultation' => 'Initiate video consultations',
        'conduct_phone_consultation' => 'Initiate phone consultations',
        'conduct_chat_consultation' => 'Conduct chat consultations',
        
        // Prescriptions & Medications
        'write_prescription' => 'Issue prescriptions',
        'view_prescriptions' => 'View prescriptions',
        'modify_prescription' => 'Edit prescriptions',
        'cancel_prescription' => 'Cancel prescriptions',
        'refill_prescription' => 'Authorize prescription refills',
        'dispense_medication' => 'Dispense medications',
        'verify_prescription' => 'Verify prescriptions',
        
        // Laboratory
        'order_lab_tests' => 'Order laboratory tests',
        'view_lab_orders' => 'View lab test orders',
        'record_lab_specimen' => 'Record specimen collection',
        'enter_lab_results' => 'Enter lab test results',
        'release_lab_results' => 'Release lab results to patients',
        'view_lab_results' => 'View lab test results',
        'manage_lab_inventory' => 'Manage lab supplies',
        
        // Pharmacy
        'manage_pharmacy_inventory' => 'Manage medication inventory',
        'view_inventory' => 'View pharmacy inventory',
        'adjust_inventory' => 'Make inventory adjustments',
        'create_purchase_order' => 'Create purchase orders',
        'receive_stock' => 'Receive stock deliveries',
        'manage_expired_items' => 'Manage expired medications',
        
        // Admissions
        'admit_patient' => 'Admit patients (IPD)',
        'assign_bed' => 'Assign patient beds',
        'transfer_patient' => 'Transfer between wards',
        'discharge_patient' => 'Discharge patients',
        'create_discharge_summary' => 'Create discharge summaries',
        
        // Vital Signs
        'record_vital_signs' => 'Record vital signs',
        'view_vital_signs' => 'View vital signs',
        
        // Billing
        'create_invoice' => 'Create invoices',
        'view_invoices' => 'View invoices',
        'process_payment' => 'Process payments',
        'process_refund' => 'Process refunds',
        'manage_insurance_claims' => 'Manage insurance claims',
        'submit_claims' => 'Submit insurance claims',
        'generate_billing_reports' => 'Generate billing reports',
        'manage_payment_plans' => 'Create/modify payment plans',
        
        // Reporting
        'view_clinical_reports' => 'View clinical reports',
        'generate_clinical_reports' => 'Generate clinical reports',
        'view_financial_reports' => 'View financial reports',
        'generate_financial_reports' => 'Generate financial reports',
        'view_operational_reports' => 'View operational reports',
        'generate_operational_reports' => 'Generate operational reports',
        'view_system_logs' => 'View system audit logs',
        
        // System Administration
        'manage_departments' => 'Manage departments',
        'manage_staff' => 'Manage staff records',
        'manage_roles' => 'Manage user roles',
        'manage_permissions' => 'Manage permissions',
        'configure_system' => 'Configure system settings',
        'backup_database' => 'Backup database',
        'manage_api_keys' => 'Manage API keys',
        'view_audit_logs' => 'View audit logs',
        'manage_system_health' => 'Monitor system health'
    ];
    
    // Role definitions with default permissions
    const ROLE_PERMISSIONS = [
        'admin' => [
            'manage_users', 'view_all_users', 'change_user_role', 'lock_unlock_users',
            'view_all_patients', 'create_patient', 'edit_patient_info', 'delete_patient_record',
            'access_patient_history', 'export_patient_data',
            'create_appointment', 'view_all_appointments', 'reschedule_appointment', 'cancel_appointment',
            'create_encounter', 'write_consultation_notes', 'sign_consultation_notes', 'view_consultation_history',
            'write_prescription', 'view_prescriptions', 'modify_prescription', 'cancel_prescription',
            'order_lab_tests', 'view_lab_orders', 'enter_lab_results', 'view_lab_results',
            'manage_pharmacy_inventory', 'view_inventory', 'adjust_inventory', 'create_purchase_order',
            'admit_patient', 'assign_bed', 'transfer_patient', 'discharge_patient',
            'record_vital_signs', 'view_vital_signs',
            'create_invoice', 'view_invoices', 'process_payment', 'manage_insurance_claims',
            'view_clinical_reports', 'generate_clinical_reports', 'view_financial_reports',
            'generate_financial_reports', 'view_operational_reports', 'generate_operational_reports',
            'view_system_logs', 'manage_departments', 'manage_staff', 'manage_roles',
            'manage_permissions', 'configure_system', 'backup_database', 'manage_api_keys',
            'view_audit_logs', 'manage_system_health'
        ],
        'doctor' => [
            'view_own_patients', 'create_patient', 'edit_patient_info', 'access_patient_history',
            'create_appointment', 'view_own_appointments', 'reschedule_appointment',
            'create_encounter', 'write_consultation_notes', 'sign_consultation_notes',
            'view_consultation_history', 'conduct_video_consultation', 'conduct_phone_consultation',
            'write_prescription', 'view_prescriptions', 'modify_prescription', 'refill_prescription',
            'order_lab_tests', 'view_lab_orders', 'view_lab_results', 'release_lab_results',
            'admit_patient', 'assign_bed', 'transfer_patient', 'discharge_patient',
            'create_discharge_summary', 'record_vital_signs', 'view_vital_signs',
            'view_clinical_reports', 'generate_clinical_reports'
        ],
        'nurse' => [
            'view_own_patients', 'edit_patient_info', 'access_patient_history',
            'view_own_appointments', 'create_encounter', 'write_consultation_notes',
            'view_consultation_history', 'view_prescriptions', 'record_vital_signs',
            'view_vital_signs', 'view_lab_orders', 'view_lab_results', 'record_lab_specimen',
            'view_inventory', 'dispense_medication'
        ],
        'pharmacist' => [
            'view_prescriptions', 'verify_prescription', 'dispense_medication',
            'manage_pharmacy_inventory', 'view_inventory', 'adjust_inventory',
            'create_purchase_order', 'receive_stock', 'manage_expired_items'
        ],
        'lab_tech' => [
            'view_lab_orders', 'record_lab_specimen', 'enter_lab_results',
            'view_lab_results', 'manage_lab_inventory'
        ],
        'billing' => [
            'view_all_patients', 'create_invoice', 'view_invoices', 'process_payment',
            'process_refund', 'manage_insurance_claims', 'submit_claims',
            'generate_billing_reports', 'manage_payment_plans'
        ],
        'receptionist' => [
            'view_all_patients', 'create_patient', 'create_appointment',
            'view_all_appointments', 'reschedule_appointment', 'cancel_appointment',
            'confirm_appointment'
        ],
        'patient' => [
            'view_own_appointments', 'create_appointment', 'reschedule_appointment',
            'cancel_appointment', 'view_consultation_history', 'view_prescriptions',
            'view_lab_results', 'view_vital_signs', 'access_patient_history'
        ]
    ];
    
    public function __construct($db, $user_id = null) {
        $this->db = $db;
        $this->user_id = $user_id;
        if ($user_id) {
            $this->loadUserPermissions();
        }
    }
    
    /**
     * Load user permissions from database
     */
    private function loadUserPermissions() {
        try {
            $query = "
                SELECT sr.role_name, sr.permissions
                FROM staff s
                JOIN staff_roles sr ON s.staff_role_id = sr.role_id
                WHERE s.user_id = ?
            ";
            
            $stmt = $this->db->prepare($query);
            $stmt->bind_param('i', $this->user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $this->user_role = $row['role_name'];
                
                // Get permissions for this role
                if (isset(self::ROLE_PERMISSIONS[$this->user_role])) {
                    $this->user_permissions = self::ROLE_PERMISSIONS[$this->user_role];
                } else {
                    $this->user_permissions = [];
                }
            }
            
            $stmt->close();
        } catch (Exception $e) {
            error_log("Error loading user permissions: " . $e->getMessage());
            $this->user_permissions = [];
        }
    }
    
    /**
     * Check if user has a specific permission
     */
    public function hasPermission($permission) {
        return in_array($permission, $this->user_permissions ?? []);
    }
    
    /**
     * Check if user has any of the specified permissions
     */
    public function hasAnyPermission($permissions) {
        if (!is_array($permissions)) {
            $permissions = [$permissions];
        }
        return count(array_intersect($permissions, $this->user_permissions ?? [])) > 0;
    }
    
    /**
     * Check if user has all specified permissions
     */
    public function hasAllPermissions($permissions) {
        if (!is_array($permissions)) {
            $permissions = [$permissions];
        }
        return count(array_intersect($permissions, $this->user_permissions ?? [])) === count($permissions);
    }
    
    /**
     * Get user's role
     */
    public function getUserRole() {
        return $this->user_role;
    }
    
    /**
     * Get all permissions for user
     */
    public function getUserPermissions() {
        return $this->user_permissions ?? [];
    }
    
    /**
     * Check if user is admin
     */
    public function isAdmin() {
        return $this->user_role === 'admin';
    }
    
    /**
     * Check if user is doctor
     */
    public function isDoctor() {
        return $this->user_role === 'doctor';
    }
    
    /**
     * Check if user is nurse
     */
    public function isNurse() {
        return $this->user_role === 'nurse';
    }
    
    /**
     * Check if user is patient
     */
    public function isPatient() {
        return $this->user_role === 'patient';
    }
    
    /**
     * Enforce permission - throw exception if no access
     */
    public function requirePermission($permission) {
        if (!$this->hasPermission($permission)) {
            throw new Exception("Access Denied: You do not have permission to: $permission");
        }
    }
    
    /**
     * Get all available roles and their permissions
     */
    public static function getAllRoles() {
        return self::ROLE_PERMISSIONS;
    }
    
    /**
     * Get permissions description for a role
     */
    public static function getRolePermissions($role) {
        return self::ROLE_PERMISSIONS[$role] ?? [];
    }
    
    /**
     * Get all available permissions
     */
    public static function getAllPermissions() {
        return self::PERMISSIONS;
    }
    
    /**
     * Check patient data access - ensure user can only access their own data or assigned patients
     */
    public function canAccessPatient($patient_id, $current_user_id = null) {
        // Admin and doctors can access all patients
        if ($this->isAdmin() || $this->isDoctor()) {
            return true;
        }
        
        // Patients can only access their own records
        if ($this->isPatient()) {
            return $patient_id == $current_user_id;
        }
        
        // Other staff with limited access
        return false;
    }
}
?>
