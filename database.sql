-- ============================================================================
-- TELEMEDICS HEALTH MANAGEMENT SYSTEM - COMPREHENSIVE DATABASE SCHEMA
-- Based on: HL7 FHIR, WHO standards, and hospital best practices
-- ============================================================================

-- Drop existing tables to start fresh
SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS system_configurations;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS inventory_transactions;
DROP TABLE IF EXISTS pharmacy_inventory;
DROP TABLE IF EXISTS pharmacy_stock_adjustments;
DROP TABLE IF EXISTS prescription_items;
DROP TABLE IF EXISTS prescriptions;
DROP TABLE IF EXISTS lab_results;
DROP TABLE IF EXISTS lab_tests;
DROP TABLE IF EXISTS lab_test_templates;
DROP TABLE IF EXISTS billing_items;
DROP TABLE IF EXISTS invoices;
DROP TABLE IF EXISTS insurance_claims;
DROP TABLE IF EXISTS insurance_plans;
DROP TABLE IF EXISTS patient_insurance;
DROP TABLE IF EXISTS admission_charges;
DROP TABLE IF EXISTS admission_diagnosis;
DROP TABLE IF EXISTS admissions;
DROP TABLE IF EXISTS appointment_followups;
DROP TABLE IF EXISTS appointment_notes;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS medical_records;
DROP TABLE IF EXISTS vital_signs;
DROP TABLE IF EXISTS allergies;
DROP TABLE IF EXISTS chronic_conditions;
DROP TABLE IF EXISTS medical_history;
DROP TABLE IF EXISTS consultation_notes;
DROP TABLE IF EXISTS patient_encounters;
DROP TABLE IF EXISTS emergency_contacts;
DROP TABLE IF EXISTS patient_demographics;
DROP TABLE IF EXISTS patients;
DROP TABLE IF EXISTS staff_schedules;
DROP TABLE IF EXISTS staff_qualifications;
DROP TABLE IF EXISTS staff_departments;
DROP TABLE IF EXISTS staff_roles;
DROP TABLE IF EXISTS staff;
DROP TABLE IF EXISTS departments;
DROP TABLE IF EXISTS users;

-- ============================================================================
-- 1. USER MANAGEMENT & AUTHENTICATION
-- ============================================================================

CREATE TABLE users (
    user_id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    status ENUM('active', 'inactive', 'suspended', 'locked') DEFAULT 'active',
    last_login DATETIME,
    password_changed_at DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by INT,
    updated_by INT,
    INDEX idx_email(email),
    INDEX idx_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 2. DEPARTMENTS & ORGANIZATIONAL STRUCTURE
-- ============================================================================

CREATE TABLE departments (
    department_id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    head_id INT,
    phone VARCHAR(20),
    email VARCHAR(100),
    location VARCHAR(100),
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_dept_name(name),
    FOREIGN KEY (head_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 3. STAFF MANAGEMENT
-- ============================================================================

CREATE TABLE staff_roles (
    role_id INT PRIMARY KEY AUTO_INCREMENT,
    role_name VARCHAR(50) UNIQUE NOT NULL,
    description TEXT,
    permissions JSON,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE staff (
    staff_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    middle_name VARCHAR(50),
    date_of_birth DATE,
    gender ENUM('M', 'F', 'Other'),
    phone VARCHAR(20),
    national_id VARCHAR(20) UNIQUE,
    staff_role_id INT NOT NULL,
    department_id INT NOT NULL,
    job_title VARCHAR(100),
    employment_status ENUM('active', 'on_leave', 'suspended', 'terminated') DEFAULT 'active',
    hire_date DATE NOT NULL,
    termination_date DATE,
    license_number VARCHAR(50),
    license_expiry DATE,
    specialization VARCHAR(100),
    salary_grade VARCHAR(20),
    bank_account VARCHAR(50),
    bank_name VARCHAR(100),
    address TEXT,
    emergency_contact_name VARCHAR(100),
    emergency_contact_phone VARCHAR(20),
    professional_photo LONGBLOB,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT,
    FOREIGN KEY (staff_role_id) REFERENCES staff_roles(role_id) ON DELETE RESTRICT,
    FOREIGN KEY (department_id) REFERENCES departments(department_id) ON DELETE RESTRICT,
    INDEX idx_department(department_id),
    INDEX idx_role(staff_role_id),
    UNIQUE KEY unique_license(license_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE staff_qualifications (
    qualification_id INT PRIMARY KEY AUTO_INCREMENT,
    staff_id INT NOT NULL,
    qualification_name VARCHAR(100) NOT NULL,
    issuing_body VARCHAR(100),
    issue_date DATE,
    expiry_date DATE,
    certificate_file LONGBLOB,
    status ENUM('active', 'expired', 'pending_renewal') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (staff_id) REFERENCES staff(staff_id) ON DELETE CASCADE,
    INDEX idx_staff(staff_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE staff_schedules (
    schedule_id INT PRIMARY KEY AUTO_INCREMENT,
    staff_id INT NOT NULL,
    department_id INT,
    shift_date DATE NOT NULL,
    shift_start_time TIME NOT NULL,
    shift_end_time TIME NOT NULL,
    shift_type ENUM('morning', 'evening', 'night', 'flexible') DEFAULT 'morning',
    status ENUM('scheduled', 'completed', 'cancelled', 'no_show') DEFAULT 'scheduled',
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (staff_id) REFERENCES staff(staff_id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(department_id) ON DELETE SET NULL,
    INDEX idx_date(shift_date),
    INDEX idx_staff(staff_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 4. PATIENT MANAGEMENT - CORE
-- ============================================================================

CREATE TABLE patients (
    patient_id INT PRIMARY KEY AUTO_INCREMENT,
    medical_record_number VARCHAR(50) UNIQUE NOT NULL,
    user_id INT,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    middle_name VARCHAR(50),
    date_of_birth DATE NOT NULL,
    age INT,
    gender ENUM('M', 'F', 'Other', 'Prefer not to say') NOT NULL,
    marital_status ENUM('single', 'married', 'divorced', 'widowed', 'prefer_not_to_say'),
    blood_group ENUM('O+', 'O-', 'B+', 'B-', 'A+', 'A-', 'AB+', 'AB-', 'Unknown') DEFAULT 'Unknown',
    national_id VARCHAR(20),
    passport_number VARCHAR(20),
    patient_photo LONGBLOB,
    occupation VARCHAR(100),
    religion VARCHAR(50),
    insurance_status ENUM('insured', 'self_pay', 'cash_pay', 'pending') DEFAULT 'self_pay',
    patient_status ENUM('active', 'inactive', 'deceased', 'transferred') DEFAULT 'active',
    registration_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_visit_date DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    UNIQUE KEY unique_mrn(medical_record_number),
    INDEX idx_patient_name(first_name, last_name),
    INDEX idx_dob(date_of_birth),
    INDEX idx_status(patient_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE patient_demographics (
    demographic_id INT PRIMARY KEY AUTO_INCREMENT,
    patient_id INT NOT NULL,
    permanent_address TEXT,
    current_address TEXT,
    city VARCHAR(50),
    postal_code VARCHAR(20),
    country VARCHAR(50),
    home_phone VARCHAR(20),
    work_phone VARCHAR(20),
    employee_id VARCHAR(50),
    employer_name VARCHAR(100),
    employer_address TEXT,
    employer_phone VARCHAR(20),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    UNIQUE KEY unique_patient(patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE emergency_contacts (
    contact_id INT PRIMARY KEY AUTO_INCREMENT,
    patient_id INT NOT NULL,
    contact_name VARCHAR(100) NOT NULL,
    relationship VARCHAR(50) NOT NULL,
    phone_number VARCHAR(20) NOT NULL,
    email VARCHAR(100),
    address TEXT,
    is_primary BOOLEAN DEFAULT FALSE,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    INDEX idx_patient(patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 5. PATIENT CLINICAL DATA
-- ============================================================================

CREATE TABLE medical_history (
    history_id INT PRIMARY KEY AUTO_INCREMENT,
    patient_id INT NOT NULL,
    history_type ENUM('surgical', 'medical', 'family', 'social') NOT NULL,
    description TEXT NOT NULL,
    onset_date DATE,
    resolution_date DATE,
    status ENUM('active', 'resolved', 'unknown') DEFAULT 'active',
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    INDEX idx_patient(patient_id),
    INDEX idx_type(history_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE chronic_conditions (
    condition_id INT PRIMARY KEY AUTO_INCREMENT,
    patient_id INT NOT NULL,
    condition_code VARCHAR(20),
    condition_name VARCHAR(100) NOT NULL,
    icd_code VARCHAR(10),
    diagnosis_date DATE,
    status ENUM('active', 'resolved', 'monitoring') DEFAULT 'active',
    severity ENUM('mild', 'moderate', 'severe') DEFAULT 'moderate',
    treatment_plan TEXT,
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    INDEX idx_patient(patient_id),
    INDEX idx_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE allergies (
    allergy_id INT PRIMARY KEY AUTO_INCREMENT,
    patient_id INT NOT NULL,
    allergen_name VARCHAR(100) NOT NULL,
    allergen_type ENUM('medication', 'food', 'environmental', 'other') NOT NULL,
    reaction_description TEXT,
    severity ENUM('mild', 'moderate', 'severe', 'life_threatening') DEFAULT 'moderate',
    onset_date DATE,
    status ENUM('active', 'resolved', 'unknown') DEFAULT 'active',
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    INDEX idx_patient(patient_id),
    INDEX idx_severity(severity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vital_signs (
    vital_id INT PRIMARY KEY AUTO_INCREMENT,
    patient_id INT NOT NULL,
    measurement_date DATETIME NOT NULL,
    temperature_celsius DECIMAL(5,2),
    temperature_fahrenheit DECIMAL(5,2),
    systolic_bp INT,
    diastolic_bp INT,
    heart_rate INT,
    respiratory_rate INT,
    oxygen_saturation DECIMAL(5,2),
    weight_kg DECIMAL(6,2),
    height_cm DECIMAL(5,2),
    bmi DECIMAL(5,2),
    blood_glucose_mg_dl DECIMAL(7,2),
    pain_scale INT,
    measured_by_id INT,
    location VARCHAR(100),
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    FOREIGN KEY (measured_by_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    INDEX idx_patient(patient_id),
    INDEX idx_date(measurement_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 6. PATIENT ENCOUNTERS & CONSULTATIONS
-- ============================================================================

CREATE TABLE patient_encounters (
    encounter_id INT PRIMARY KEY AUTO_INCREMENT,
    patient_id INT NOT NULL,
    encounter_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    encounter_type ENUM('OPD', 'IPD', 'ER', 'consultation', 'follow_up', 'home_visit') NOT NULL,
    consulting_doctor_id INT,
    department_id INT,
    visit_reason TEXT NOT NULL,
    chief_complaint TEXT,
    presenting_symptoms TEXT,
    encounter_status ENUM('active', 'completed', 'cancelled', 'no_show') DEFAULT 'active',
    priority ENUM('routine', 'urgent', 'emergency') DEFAULT 'routine',
    referred_by VARCHAR(100),
    referred_to VARCHAR(100),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    FOREIGN KEY (consulting_doctor_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    FOREIGN KEY (department_id) REFERENCES departments(department_id) ON DELETE SET NULL,
    INDEX idx_patient(patient_id),
    INDEX idx_date(encounter_date),
    INDEX idx_doctor(consulting_doctor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE consultation_notes (
    note_id INT PRIMARY KEY AUTO_INCREMENT,
    encounter_id INT NOT NULL,
    patient_id INT NOT NULL,
    created_by_id INT NOT NULL,
    note_type ENUM('history', 'physical_exam', 'assessment', 'diagnosis', 'plan', 'follow_up', 'discharge') DEFAULT 'assessment',
    note_title VARCHAR(200),
    note_content LONGTEXT NOT NULL,
    clinical_findings TEXT,
    diagnosis_suggested VARCHAR(500),
    assessment TEXT,
    treatment_plan TEXT,
    medications_prescribed TEXT,
    investigations_ordered TEXT,
    referred_to TEXT,
    is_draft BOOLEAN DEFAULT FALSE,
    is_signed BOOLEAN DEFAULT FALSE,
    signed_at DATETIME,
    signed_by_id INT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (encounter_id) REFERENCES patient_encounters(encounter_id) ON DELETE CASCADE,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    FOREIGN KEY (created_by_id) REFERENCES staff(staff_id) ON DELETE RESTRICT,
    FOREIGN KEY (signed_by_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    INDEX idx_encounter(encounter_id),
    INDEX idx_patient(patient_id),
    INDEX idx_created_by(created_by_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE medical_records (
    record_id INT PRIMARY KEY AUTO_INCREMENT,
    patient_id INT NOT NULL,
    encounter_id INT,
    record_type ENUM('lab_report', 'imaging_report', 'prescription', 'discharge_summary', 'operation_note', 'pathology_report', 'other') NOT NULL,
    record_title VARCHAR(200),
    record_description TEXT,
    document_file LONGBLOB,
    file_path VARCHAR(255),
    file_type VARCHAR(50),
    uploaded_by_id INT,
    record_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    is_confidential BOOLEAN DEFAULT FALSE,
    status ENUM('active', 'archived', 'deleted') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    FOREIGN KEY (encounter_id) REFERENCES patient_encounters(encounter_id) ON DELETE SET NULL,
    FOREIGN KEY (uploaded_by_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    INDEX idx_patient(patient_id),
    INDEX idx_type(record_type),
    INDEX idx_date(record_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 7. APPOINTMENTS & SCHEDULING (OPD)
-- ============================================================================

CREATE TABLE appointments (
    appointment_id INT PRIMARY KEY AUTO_INCREMENT,
    patient_id INT NOT NULL,
    doctor_id INT NOT NULL,
    department_id INT,
    appointment_date DATE NOT NULL,
    appointment_time TIME NOT NULL,
    appointment_datetime DATETIME,
    duration_minutes INT DEFAULT 30,
    appointment_type ENUM('consultation', 'follow_up', 'procedure', 'vaccination', 'checkup') DEFAULT 'consultation',
    purpose TEXT,
    status ENUM('scheduled', 'confirmed', 'in_progress', 'completed', 'cancelled', 'no_show', 'rescheduled') DEFAULT 'scheduled',
    priority ENUM('routine', 'urgent') DEFAULT 'routine',
    consultation_mode ENUM('in_person', 'video', 'phone', 'chat') DEFAULT 'in_person',
    reminder_sent BOOLEAN DEFAULT FALSE,
    reminder_sent_at DATETIME,
    notes TEXT,
    cancellation_reason TEXT,
    cancelled_by_id INT,
    cancelled_at DATETIME,
    created_by_id INT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    FOREIGN KEY (doctor_id) REFERENCES staff(staff_id) ON DELETE RESTRICT,
    FOREIGN KEY (department_id) REFERENCES departments(department_id) ON DELETE SET NULL,
    FOREIGN KEY (cancelled_by_id) REFERENCES users(user_id) ON DELETE SET NULL,
    FOREIGN KEY (created_by_id) REFERENCES users(user_id) ON DELETE SET NULL,
    INDEX idx_date(appointment_date),
    INDEX idx_patient(patient_id),
    INDEX idx_doctor(doctor_id),
    INDEX idx_status(status),
    INDEX idx_datetime(appointment_datetime)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointment_notes (
    note_id INT PRIMARY KEY AUTO_INCREMENT,
    appointment_id INT NOT NULL,
    note_content TEXT,
    created_by_id INT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (appointment_id) REFERENCES appointments(appointment_id) ON DELETE CASCADE,
    FOREIGN KEY (created_by_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointment_followups (
    followup_id INT PRIMARY KEY AUTO_INCREMENT,
    original_appointment_id INT NOT NULL,
    followup_appointment_id INT,
    followup_period ENUM('1_day', '3_days', '1_week', '2_weeks', '1_month', '3_months', '6_months', '1_year') DEFAULT '1_week',
    scheduled_date DATE,
    status ENUM('pending', 'scheduled', 'completed', 'cancelled') DEFAULT 'pending',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (original_appointment_id) REFERENCES appointments(appointment_id) ON DELETE CASCADE,
    FOREIGN KEY (followup_appointment_id) REFERENCES appointments(appointment_id) ON DELETE SET NULL,
    INDEX idx_scheduled(scheduled_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 8. ADMISSIONS & INPATIENT MANAGEMENT (IPD)
-- ============================================================================

CREATE TABLE admissions (
    admission_id INT PRIMARY KEY AUTO_INCREMENT,
    patient_id INT NOT NULL,
    admission_date DATETIME NOT NULL,
    discharge_date DATETIME,
    admission_type ENUM('emergency', 'emergency_icu', 'planned', 'transfer') DEFAULT 'emergency',
    admission_source ENUM('opd', 'er', 'transfer', 'referral') DEFAULT 'opd',
    ward_id VARCHAR(50),
    bed_number VARCHAR(20),
    room_number VARCHAR(20),
    attending_doctor_id INT,
    admitting_officer_id INT,
    discharge_officer_id INT,
    insurance_id INT,
    chief_complaint TEXT,
    provisional_diagnosis TEXT,
    admission_status ENUM('active', 'discharged', 'absconded', 'transferred', 'deceased') DEFAULT 'active',
    length_of_stay INT,
    discharge_summary LONGTEXT,
    discharge_notes TEXT,
    complications TEXT,
    readmission_within_30_days BOOLEAN DEFAULT FALSE,
    follow_up_date DATE,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE RESTRICT,
    FOREIGN KEY (attending_doctor_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    FOREIGN KEY (admitting_officer_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    FOREIGN KEY (discharge_officer_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    FOREIGN KEY (insurance_id) REFERENCES insurance_plans(insurance_id) ON DELETE SET NULL,
    INDEX idx_patient(patient_id),
    INDEX idx_admission_date(admission_date),
    INDEX idx_status(admission_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admission_diagnosis (
    diagnosis_id INT PRIMARY KEY AUTO_INCREMENT,
    admission_id INT NOT NULL,
    diagnosis_code VARCHAR(10),
    diagnosis_name VARCHAR(200) NOT NULL,
    diagnosis_type ENUM('principal', 'secondary', 'comorbidity') DEFAULT 'principal',
    onset_date DATE,
    severity ENUM('mild', 'moderate', 'severe') DEFAULT 'moderate',
    status ENUM('active', 'resolved', 'monitoring') DEFAULT 'active',
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admission_id) REFERENCES admissions(admission_id) ON DELETE CASCADE,
    INDEX idx_admission(admission_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admission_charges (
    charge_id INT PRIMARY KEY AUTO_INCREMENT,
    admission_id INT NOT NULL,
    charge_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    charge_type ENUM('bed', 'consultation', 'procedure', 'medication', 'investigation', 'service', 'equipment', 'special_care') NOT NULL,
    description VARCHAR(200),
    quantity INT DEFAULT 1,
    unit_price DECIMAL(12,2) NOT NULL,
    total_amount DECIMAL(12,2) NOT NULL,
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admission_id) REFERENCES admissions(admission_id) ON DELETE CASCADE,
    INDEX idx_admission(admission_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 9. PRESCRIPTIONS & MEDICATIONS
-- ============================================================================

CREATE TABLE prescriptions (
    prescription_id INT PRIMARY KEY AUTO_INCREMENT,
    patient_id INT NOT NULL,
    encounter_id INT,
    prescribed_by_id INT NOT NULL,
    admission_id INT,
    prescription_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    start_date DATE NOT NULL,
    end_date DATE,
    duration_days INT,
    status ENUM('active', 'completed', 'cancelled', 'on_hold', 'expired') DEFAULT 'active',
    refills_allowed INT DEFAULT 0,
    refills_remaining INT DEFAULT 0,
    instruction_notes TEXT,
    is_confidential BOOLEAN DEFAULT FALSE,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    FOREIGN KEY (encounter_id) REFERENCES patient_encounters(encounter_id) ON DELETE SET NULL,
    FOREIGN KEY (prescribed_by_id) REFERENCES staff(staff_id) ON DELETE RESTRICT,
    FOREIGN KEY (admission_id) REFERENCES admissions(admission_id) ON DELETE SET NULL,
    INDEX idx_patient(patient_id),
    INDEX idx_status(status),
    INDEX idx_date(prescription_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE prescription_items (
    item_id INT PRIMARY KEY AUTO_INCREMENT,
    prescription_id INT NOT NULL,
    medication_code VARCHAR(20),
    medication_name VARCHAR(200) NOT NULL,
    strength VARCHAR(50),
    dosage_form ENUM('tablet', 'capsule', 'liquid', 'injection', 'cream', 'drops', 'inhaler', 'patch', 'suppository', 'suspension', 'syrup') DEFAULT 'tablet',
    strength_unit VARCHAR(20),
    quantity INT NOT NULL,
    unit_measurement VARCHAR(20),
    dosage DECIMAL(10,2) NOT NULL,
    dosage_unit VARCHAR(20),
    frequency ENUM('once_daily', 'twice_daily', 'thrice_daily', 'four_times_daily', 'every_4_hours', 'every_6_hours', 'every_8_hours', 'every_12_hours', 'as_needed', 'once_weekly', 'custom') DEFAULT 'twice_daily',
    route ENUM('oral', 'injectable', 'topical', 'inhalation', 'rectal', 'vaginal', 'subcutaneous', 'intramuscular', 'intravenous') DEFAULT 'oral',
    is_generic BOOLEAN DEFAULT FALSE,
    special_instructions TEXT,
    side_effects_warning TEXT,
    duration_days INT,
    refillable BOOLEAN DEFAULT FALSE,
    status ENUM('active', 'completed', 'cancelled', 'substituted') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (prescription_id) REFERENCES prescriptions(prescription_id) ON DELETE CASCADE,
    INDEX idx_prescription(prescription_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 10. LABORATORY MANAGEMENT
-- ============================================================================

CREATE TABLE lab_test_templates (
    template_id INT PRIMARY KEY AUTO_INCREMENT,
    test_code VARCHAR(20) UNIQUE NOT NULL,
    test_name VARCHAR(200) NOT NULL,
    test_category ENUM('hematology', 'chemistry', 'microbiology', 'immunology', 'serology', 'urinalysis', 'stool_analysis', 'toxicology', 'imaging', 'genetics', 'other') DEFAULT 'chemistry',
    description TEXT,
    specimen_type VARCHAR(100),
    specimen_volume VARCHAR(50),
    sample_instructions TEXT,
    turnaround_time_minutes INT,
    reference_value_low DECIMAL(10,3),
    reference_value_high DECIMAL(10,3),
    reference_unit VARCHAR(50),
    reference_range_text VARCHAR(200),
    normal_value_male VARCHAR(100),
    normal_value_female VARCHAR(100),
    critical_value_low DECIMAL(10,3),
    critical_value_high DECIMAL(10,3),
    test_cost DECIMAL(10,2),
    is_billable BOOLEAN DEFAULT TRUE,
    status ENUM('active', 'inactive', 'deprecated') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_code(test_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lab_tests (
    lab_test_id INT PRIMARY KEY AUTO_INCREMENT,
    patient_id INT NOT NULL,
    encounter_id INT,
    admission_id INT,
    template_id INT NOT NULL,
    ordered_by_id INT NOT NULL,
    order_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    specimen_collected_date DATETIME,
    specimen_collected_by_id INT,
    specimen_notes TEXT,
    result_date DATETIME,
    result_reviewed_by_id INT,
    status ENUM('ordered', 'specimen_collected', 'in_progress', 'completed', 'cancelled', 'rejected') DEFAULT 'ordered',
    priority ENUM('routine', 'urgent', 'stat') DEFAULT 'routine',
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    FOREIGN KEY (encounter_id) REFERENCES patient_encounters(encounter_id) ON DELETE SET NULL,
    FOREIGN KEY (admission_id) REFERENCES admissions(admission_id) ON DELETE SET NULL,
    FOREIGN KEY (template_id) REFERENCES lab_test_templates(template_id) ON DELETE RESTRICT,
    FOREIGN KEY (ordered_by_id) REFERENCES staff(staff_id) ON DELETE RESTRICT,
    FOREIGN KEY (specimen_collected_by_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    FOREIGN KEY (result_reviewed_by_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    INDEX idx_patient(patient_id),
    INDEX idx_date(order_date),
    INDEX idx_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lab_results (
    result_id INT PRIMARY KEY AUTO_INCREMENT,
    lab_test_id INT NOT NULL,
    test_parameter VARCHAR(200) NOT NULL,
    result_value DECIMAL(15,5),
    result_value_text VARCHAR(500),
    unit VARCHAR(50),
    reference_range VARCHAR(100),
    abnormal_flag ENUM('normal', 'low', 'high', 'critical', 'pending') DEFAULT 'normal',
    result_notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (lab_test_id) REFERENCES lab_tests(lab_test_id) ON DELETE CASCADE,
    INDEX idx_lab_test(lab_test_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 11. PHARMACY MANAGEMENT
-- ============================================================================

CREATE TABLE pharmacy_inventory (
    inventory_id INT PRIMARY KEY AUTO_INCREMENT,
    medication_code VARCHAR(20) UNIQUE NOT NULL,
    medication_name VARCHAR(200) NOT NULL,
    strength VARCHAR(50),
    dosage_form ENUM('tablet', 'capsule', 'liquid', 'injection', 'cream', 'drops', 'inhaler', 'patch', 'suppository', 'suspension', 'syrup') DEFAULT 'tablet',
    manufacturer VARCHAR(100),
    batch_number VARCHAR(50),
    manufacturing_date DATE,
    expiry_date DATE NOT NULL,
    quantity_in_stock INT NOT NULL DEFAULT 0,
    minimum_stock_level INT DEFAULT 10,
    maximum_stock_level INT DEFAULT 100,
    reorder_qty INT DEFAULT 50,
    unit_cost DECIMAL(10,2),
    selling_price DECIMAL(10,2),
    storage_location VARCHAR(100),
    storage_temperature VARCHAR(50),
    storage_condition TEXT,
    is_controlled_substance BOOLEAN DEFAULT FALSE,
    requires_prescription BOOLEAN DEFAULT FALSE,
    status ENUM('in_stock', 'low_stock', 'out_of_stock', 'discontinued', 'recalled') DEFAULT 'in_stock',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_code(medication_code),
    INDEX idx_expiry(expiry_date),
    INDEX idx_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pharmacy_stock_adjustments (
    adjustment_id INT PRIMARY KEY AUTO_INCREMENT,
    inventory_id INT NOT NULL,
    adjustment_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    adjustment_type ENUM('purchase', 'adjustment', 'write_off', 'damage', 'expiry', 'transfer', 'return') NOT NULL,
    quantity_before INT,
    quantity_adjusted INT,
    quantity_after INT,
    reason TEXT,
    reference_number VARCHAR(50),
    approved_by_id INT,
    created_by_id INT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (inventory_id) REFERENCES pharmacy_inventory(inventory_id) ON DELETE CASCADE,
    FOREIGN KEY (approved_by_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    FOREIGN KEY (created_by_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    INDEX idx_date(adjustment_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_transactions (
    transaction_id INT PRIMARY KEY AUTO_INCREMENT,
    inventory_id INT NOT NULL,
    patient_id INT,
    prescription_item_id INT,
    transaction_type ENUM('dispensed', 'returned', 'lost', 'sample', 'other') DEFAULT 'dispensed',
    quantity_transacted INT NOT NULL,
    transaction_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    dispensed_by_id INT,
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (inventory_id) REFERENCES pharmacy_inventory(inventory_id) ON DELETE CASCADE,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE SET NULL,
    FOREIGN KEY (dispensed_by_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    INDEX idx_date(transaction_date),
    INDEX idx_inventory(inventory_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 12. INSURANCE & PATIENT PAYMENT
-- ============================================================================

CREATE TABLE insurance_plans (
    insurance_id INT PRIMARY KEY AUTO_INCREMENT,
    plan_number VARCHAR(50) UNIQUE NOT NULL,
    plan_name VARCHAR(100) NOT NULL,
    provider_name VARCHAR(100) NOT NULL,
    provider_contact VARCHAR(20),
    plan_type ENUM('HMO', 'PPO', 'Indemnity', 'Group', 'Government') DEFAULT 'HMO',
    coverage_percentage INT DEFAULT 80,
    max_coverage_annual DECIMAL(15,2),
    deductible DECIMAL(10,2) DEFAULT 0,
    co_payment DECIMAL(10,2) DEFAULT 0,
    pre_authorization_required BOOLEAN DEFAULT FALSE,
    status ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_plan(plan_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE patient_insurance (
    patient_insurance_id INT PRIMARY KEY AUTO_INCREMENT,
    patient_id INT NOT NULL,
    insurance_id INT NOT NULL,
    policy_number VARCHAR(50) UNIQUE NOT NULL,
    member_id VARCHAR(50) UNIQUE NOT NULL,
    effective_date DATE NOT NULL,
    expiry_date DATE,
    relationship_to_subscriber VARCHAR(50),
    subscriber_name VARCHAR(100),
    subscriber_contact VARCHAR(20),
    coverage_status ENUM('active', 'inactive', 'pending', 'expired') DEFAULT 'active',
    coverage_amount DECIMAL(15,2),
    claims_made INT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE CASCADE,
    FOREIGN KEY (insurance_id) REFERENCES insurance_plans(insurance_id) ON DELETE RESTRICT,
    INDEX idx_patient(patient_id),
    INDEX idx_status(coverage_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 13. BILLING & INVOICING
-- ============================================================================

CREATE TABLE invoices (
    invoice_id INT PRIMARY KEY AUTO_INCREMENT,
    invoice_number VARCHAR(50) UNIQUE NOT NULL,
    patient_id INT NOT NULL,
    admission_id INT,
    encounter_id INT,
    invoice_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    due_date DATE,
    bill_from_date DATE,
    bill_to_date DATE,
    total_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
    insurance_amount DECIMAL(15,2) DEFAULT 0,
    patient_responsibility DECIMAL(15,2) DEFAULT 0,
    discount_amount DECIMAL(15,2) DEFAULT 0,
    tax_amount DECIMAL(15,2) DEFAULT 0,
    net_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
    paid_amount DECIMAL(15,2) DEFAULT 0,
    outstanding_amount DECIMAL(15,2) DEFAULT 0,
    payment_status ENUM('draft', 'issued', 'partially_paid', 'paid', 'overdue', 'cancelled') DEFAULT 'draft',
    payment_method ENUM('cash', 'card', 'check', 'bank_transfer', 'mobile_money', 'insurance', 'mixed') DEFAULT 'cash',
    invoice_status ENUM('draft', 'issued', 'sent', 'received', 'approved', 'paid', 'cancelled') DEFAULT 'draft',
    notes TEXT,
    issued_by_id INT,
    approved_by_id INT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (patient_id) REFERENCES patients(patient_id) ON DELETE RESTRICT,
    FOREIGN KEY (admission_id) REFERENCES admissions(admission_id) ON DELETE SET NULL,
    FOREIGN KEY (encounter_id) REFERENCES patient_encounters(encounter_id) ON DELETE SET NULL,
    FOREIGN KEY (issued_by_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    FOREIGN KEY (approved_by_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    UNIQUE KEY unique_invoice_number(invoice_number),
    INDEX idx_patient(patient_id),
    INDEX idx_date(invoice_date),
    INDEX idx_status(payment_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE billing_items (
    billing_item_id INT PRIMARY KEY AUTO_INCREMENT,
    invoice_id INT NOT NULL,
    item_description VARCHAR(300) NOT NULL,
    item_code VARCHAR(20),
    item_quantity INT NOT NULL DEFAULT 1,
    item_unit_price DECIMAL(12,2) NOT NULL,
    item_total_price DECIMAL(12,2) NOT NULL,
    item_type ENUM('service', 'medication', 'procedure', 'investigation', 'bed', 'equipment', 'other') DEFAULT 'service',
    department VARCHAR(100),
    notes TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (invoice_id) REFERENCES invoices(invoice_id) ON DELETE CASCADE,
    INDEX idx_invoice(invoice_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE insurance_claims (
    claim_id INT PRIMARY KEY AUTO_INCREMENT,
    invoice_id INT NOT NULL,
    patient_insurance_id INT NOT NULL,
    claim_number VARCHAR(50) UNIQUE NOT NULL,
    claim_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    claim_amount DECIMAL(15,2),
    approved_amount DECIMAL(15,2),
    claim_status ENUM('submitted', 'received', 'processing', 'approved', 'rejected', 'partially_approved', 'paid') DEFAULT 'submitted',
    reject_reason TEXT,
    submitted_date DATETIME,
    approved_date DATETIME,
    paid_date DATETIME,
    reference_number VARCHAR(50),
    notes TEXT,
    submitted_by_id INT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (invoice_id) REFERENCES invoices(invoice_id) ON DELETE RESTRICT,
    FOREIGN KEY (patient_insurance_id) REFERENCES patient_insurance(patient_insurance_id) ON DELETE RESTRICT,
    FOREIGN KEY (submitted_by_id) REFERENCES staff(staff_id) ON DELETE SET NULL,
    UNIQUE KEY unique_claim_number(claim_number),
    INDEX idx_status(claim_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- 14. SYSTEM AUDIT & LOGGING
-- ============================================================================

CREATE TABLE audit_logs (
    log_id BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    action_type VARCHAR(50) NOT NULL,
    entity_type VARCHAR(100),
    entity_id INT,
    table_name VARCHAR(100),
    description TEXT,
    old_values LONGTEXT,
    new_values LONGTEXT,
    ip_address VARCHAR(45),
    user_agent VARCHAR(500),
    status ENUM('success', 'failure', 'error') DEFAULT 'success',
    error_message TEXT,
    log_timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL,
    INDEX idx_user(user_id),
    INDEX idx_timestamp(log_timestamp),
    INDEX idx_type(action_type),
    INDEX idx_entity(entity_type, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    notification_id INT PRIMARY KEY AUTO_INCREMENT,
    recipient_id INT NOT NULL,
    sender_id INT,
    notification_type ENUM('appointment', 'prescription', 'lab_result', 'billing', 'system', 'message') DEFAULT 'system',
    title VARCHAR(200),
    message TEXT,
    related_entity_type VARCHAR(100),
    related_entity_id INT,
    is_read BOOLEAN DEFAULT FALSE,
    read_at DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (recipient_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (sender_id) REFERENCES users(user_id) ON DELETE SET NULL,
    INDEX idx_recipient(recipient_id),
    INDEX idx_read(is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE system_configurations (
    config_id INT PRIMARY KEY AUTO_INCREMENT,
    config_key VARCHAR(100) UNIQUE NOT NULL,
    config_value LONGTEXT,
    config_type ENUM('string', 'number', 'boolean', 'json') DEFAULT 'string',
    description TEXT,
    is_editable BOOLEAN DEFAULT TRUE,
    last_modified_by_id INT,
    last_modified_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (last_modified_by_id) REFERENCES users(user_id) ON DELETE SET NULL,
    UNIQUE KEY unique_key(config_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SAMPLE DATA INITIALIZATION
-- ============================================================================

-- Insert default roles
INSERT INTO staff_roles (role_id, role_name, description, permissions) VALUES
(1, 'admin', 'System Administrator - Full Access', JSON_OBJECT('all_permissions', true)),
(2, 'doctor', 'Doctor/Physician', JSON_OBJECT('view_patients', true, 'create_appointments', true, 'write_prescriptions', true, 'order_tests', true)),
(3, 'nurse', 'Nurse', JSON_OBJECT('view_patients', true, 'record_vitals', true, 'dispense_medication', true)),
(4, 'pharmacist', 'Pharmacist', JSON_OBJECT('manage_pharmacy', true, 'dispense_medication', true, 'view_prescriptions', true)),
(5, 'lab_tech', 'Laboratory Technician', JSON_OBJECT('record_lab_tests', true, 'view_results', true)),
(6, 'billing', 'Billing Officer', JSON_OBJECT('create_invoices', true, 'manage_payments', true, 'process_claims', true)),
(7, 'receptionist', 'Receptionist', JSON_OBJECT('book_appointments', true, 'register_patients', true, 'manage_scheduling', true)),
(8, 'patient', 'Patient', JSON_OBJECT('view_own_records', true, 'book_appointments', true, 'view_prescriptions', true));

-- Insert system configurations
INSERT INTO system_configurations (config_key, config_value, config_type, description) VALUES
('system_name', 'TeleMedics Health Management System', 'string', 'Hospital system name'),
('hospital_name', 'The Nairobi Hospital', 'string', 'Main hospital name'),
('timezone', 'Africa/Nairobi', 'string', 'System timezone'),
('currency', 'KES', 'string', 'Default currency'),
('appointment_slot_duration', '30', 'number', 'Appointment duration in minutes'),
('max_online_appointments_per_day', '20', 'number', 'Maximum online appointments per doctor per day'),
('default_lab_turnaround_time', '24', 'number', 'Default lab test turnaround time in hours'),
('enable_telemedicine', 'true', 'boolean', 'Enable telemedicine consultations'),
('enable_mobile_app', 'true', 'boolean', 'Enable mobile application'),
('require_appointment_confirmation', 'true', 'boolean', 'Require patient confirmation for appointments'),
('prescription_refill_days', '30', 'number', 'Days valid for prescription refill'),
('insurance_claim_grace_period', '30', 'number', 'Days to submit insurance claim after service');

-- ============================================================================
-- CREATE VIEWS FOR COMMON QUERIES
-- ============================================================================

CREATE VIEW patient_age_view AS
SELECT 
    patient_id,
    first_name,
    last_name,
    date_of_birth,
    YEAR(CURDATE()) - YEAR(date_of_birth) - (DATE_FORMAT(CURDATE(), '%m%d') < DATE_FORMAT(date_of_birth, '%m%d')) AS age
FROM patients;

CREATE VIEW active_appointments_view AS
SELECT 
    a.appointment_id,
    p.patient_id,
    p.medical_record_number,
    CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
    s.first_name AS doctor_first_name,
    s.last_name AS doctor_last_name,
    a.appointment_datetime,
    a.appointment_type,
    a.status,
    d.name AS department,
    a.consultation_mode
FROM appointments a
JOIN patients p ON a.patient_id = p.patient_id
JOIN staff s ON a.doctor_id = s.staff_id
JOIN departments d ON a.department_id = d.department_id
WHERE a.status IN ('scheduled', 'confirmed', 'in_progress');

CREATE VIEW pending_lab_results_view AS
SELECT 
    lt.lab_test_id,
    p.medical_record_number,
    CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
    ltt.test_name,
    lt.order_date,
    lt.status,
    TIMEDIFF(CURRENT_TIMESTAMP, lt.order_date) AS pending_duration
FROM lab_tests lt
JOIN patients p ON lt.patient_id = p.patient_id
JOIN lab_test_templates ltt ON lt.template_id = ltt.template_id
WHERE lt.status IN ('specimen_collected', 'in_progress');

CREATE VIEW patient_financial_summary_view AS
SELECT 
    p.patient_id,
    p.medical_record_number,
    CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
    SUM(i.total_amount) AS total_billed,
    SUM(i.paid_amount) AS total_paid,
    SUM(i.outstanding_amount) AS outstanding_balance,
    COUNT(DISTINCT i.invoice_id) AS invoice_count,
    MAX(i.invoice_date) AS last_invoice_date
FROM patients p
LEFT JOIN invoices i ON p.patient_id = i.patient_id
GROUP BY p.patient_id, p.medical_record_number, p.first_name, p.last_name;

CREATE VIEW active_admissions_view AS
SELECT 
    adm.admission_id,
    p.medical_record_number,
    CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
    adm.admission_date,
    adm.ward_id,
    adm.bed_number,
    CONCAT(s.first_name, ' ', s.last_name) AS attending_doctor,
    CAST(TIMEDIFF(NOW(), adm.admission_date) AS CHAR) AS length_of_stay
FROM admissions adm
JOIN patients p ON adm.patient_id = p.patient_id
LEFT JOIN staff s ON adm.attending_doctor_id = s.staff_id
WHERE adm.admission_status = 'active';

-- ============================================================================
-- CREATE INDEXES FOR PERFORMANCE
-- ============================================================================

CREATE INDEX idx_users_email_status ON users(email, status);
CREATE INDEX idx_patients_mrn_status ON patients(medical_record_number, patient_status);
CREATE INDEX idx_appointments_datetime_status ON appointments(appointment_datetime, status);
CREATE INDEX idx_invoices_patient_date ON invoices(patient_id, invoice_date);
CREATE INDEX idx_lab_tests_patient_status ON lab_tests(patient_id, status);
CREATE INDEX idx_admissions_patient_date ON admissions(patient_id, admission_date);
CREATE INDEX idx_prescriptions_patient_status ON prescriptions(patient_id, status);
CREATE INDEX idx_pharmacy_inventory_expiry ON pharmacy_inventory(expiry_date, status);
CREATE INDEX idx_encounters_patient_date ON patient_encounters(patient_id, encounter_date);
CREATE INDEX idx_consultation_notes_encounter ON consultation_notes(encounter_id, created_at);

-- ============================================================================
-- COMPLETE - Database initialization successful
-- ============================================================================
