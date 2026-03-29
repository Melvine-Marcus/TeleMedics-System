# TeleMedics Health Management System
## Complete Hospital Information System - Redesigned

**System Version:** 2.0  
**Last Updated:** 2024  
**Based on:** The Nairobi Hospital Standards & International Best Practices

---

## Table of Contents

1. [System Overview](#system-overview)
2. [Architecture](#architecture)
3. [Installation & Setup](#installation--setup)
4. [Database Schema](#database-schema)
5. [Modules Overview](#modules-overview)
6. [User Roles & Permissions](#user-roles--permissions)
7. [API Documentation](#api-documentation)
8. [Security Features](#security-features)
9. [Compliance & Standards](#compliance--standards)
10. [Troubleshooting](#troubleshooting)

---

## System Overview

TeleMedics is a comprehensive hospital information and management system designed to handle all aspects of healthcare delivery:

### Core Features
- **Patient Management** - Complete patient records and demographics
- **Appointment Management** - OPD scheduling and follow-ups
- **Inpatient Management** - IPD admissions, transfers, discharges
- **Consultation Management** - Clinical notes and progress tracking
- **Prescription Management** - Drug dispensing and pharmacy integration
- **Laboratory Management** - Test ordering and result tracking
- **Billing & Insurance** - Invoicing and insurance claim processing
- **Staff Management** - HR and staff scheduling
- **Audit & Compliance** - Complete audit trails and regulatory compliance
- **Telemedicine** - Video, phone, and chat consultations
- **Integration API** - External system integration capabilities

---

## Architecture

### Technology Stack
- **Backend:** PHP 7.4+
- **Database:** MySQL 5.7+
- **Architecture:** MVC-based, Object-Oriented
- **API:** RESTful JSON API v1.0

### Key Components

```
TeleMedics/
├── database.sql                 # Complete database schema
├── config.php                   # Configuration file
├── auth_manager.php            # Authentication & sessions
├── rbac_manager.php            # Role-based access control
├── security_validator.php      # Input validation & sanitization
├── api_handler.php             # REST API handler
├── modules/
│   ├── opd_manager.php         # Outpatient management
│   ├── ipd_manager.php         # Inpatient management
│   ├── billing_manager.php     # Invoicing & payments
│   ├── pharmacy_manager.php    # Medication management
│   ├── lab_manager.php         # Laboratory management
│   ├── hr_manager.php          # Staff management
│   └── audit_compliance_manager.php  # Audit & compliance
└── [Web UI files]
```

---

## Installation & Setup

### Prerequisites
- PHP 7.4 or higher
- MySQL 5.7 or higher
- Apache/Nginx web server
- OpenSSL enabled
- cURL enabled

### Installation Steps

#### 1. Database Setup
```bash
# Import database schema
mysql -u root -p < database.sql

# Or via phpMyAdmin:
# 1. Create new database: telemedics_db
# 2. Import database.sql file
```

#### 2. Configuration
```php
// config.php
$db_host = 'localhost';
$db_user = 'telemedics_user';
$db_password = 'secure_password';
$db_name = 'telemedics_db';
$db_port = 3306;
```

#### 3. File Permissions
```bash
chmod 755 /path/to/TeleMedics
chmod 755 /path/to/TeleMedics/uploads
chmod 755 /path/to/TeleMedics/modules
```

#### 4. Initial Setup
- Access system via browser
- Create admin account
- Configure system settings
- Set up departments
- Register staff members

---

## Database Schema

### Core Tables

#### Users & Authentication
- `users` - System users with login credentials
- `audit_logs` - Complete audit trail
- `notifications` - User notifications

#### Organizational Structure
- `departments` - Hospital departments
- `staff_roles` - User role definitions
- `staff` - Staff member records
- `staff_schedules` - Staff shift schedules

#### Patient Management
- `patients` - Core patient data
- `patient_demographics` - Patient addresses and contacts
- `emergency_contacts` - Patient emergency contacts
- `medical_history` - Patient medical history
- `chronic_conditions` - Chronic disease tracking
- `allergies` - Patient allergies
- `vital_signs` - Regular vital signs monitoring

#### Clinical Operations
- `patient_encounters` - Patient visit records
- `consultation_notes` - Clinical notes
- `appointments` - Appointment scheduling
- `admissions` - Inpatient admissions
- `medical_records` - Document management

#### Pharmacy
- `pharmacy_inventory` - Medication inventory
- `prescriptions` - Prescription records
- `prescription_items` - Individual medications
- `inventory_transactions` - Medication dispensing

#### Laboratory
- `lab_test_templates` - Available tests
- `lab_tests` - Test orders
- `lab_results` - Test results

#### Billing
- `invoices` - Patient invoices
- `billing_items` - Invoice line items
- `insurance_plans` - Insurance products
- `insurance_claims` - Insurance claims

---

## Modules Overview

### 1. OPD Manager (Outpatient Department)
**File:** `modules/opd_manager.php`

**Functions:**
- Book appointments with availability checking
- Get available time slots
- Reschedule/cancel appointments
- Create patient encounters
- Write consultation notes
- Sign clinical notes
- Create follow-up appointments

**Usage:**
```php
$opd = new OPDManager($db, $rbac);

// Book appointment
$result = $opd->bookAppointment(
    $patient_id, 
    $doctor_id, 
    '2024-02-15', 
    '10:30', 
    $department_id,
    'Follow-up consultation'
);

// Get available slots
$slots = $opd->getAvailableSlots($doctor_id, '2024-02-15', 30);
```

### 2. IPD Manager (Inpatient Department)
**File:** `modules/ipd_manager.php`

**Functions:**
- Admit patients
- Assign/change beds
- Transfer patients between wards
- Record diagnoses
- Add daily charges
- Discharge patients
- Create discharge summaries

**Usage:**
```php
$ipd = new IPDManager($db, $rbac);

// Admit patient
$result = $ipd->admitPatient(
    $patient_id,
    'emergency',
    'opd',
    'ICU-A',
    'ICU-A-01',
    $doctor_id,
    'Chief complaint',
    'Provisional diagnosis'
);

// Discharge patient
$result = $ipd->dischargePatient(
    $admission_id,
    'Discharge summary text',
    '2024-02-20'
);
```

### 3. Billing Manager
**File:** `modules/billing_manager.php`

**Functions:**
- Create invoices
- Add items to invoices
- Apply discounts
- Process payments
- Submit insurance claims
- Generate financial reports

**Usage:**
```php
$billing = new BillingManager($db, $rbac);

// Create invoice
$invoice = $billing->createInvoice($patient_id, $admission_id);

// Add items
$billing->addInvoiceItem(
    $invoice['invoice_id'],
    'Consultation',
    'CONS-001',
    1,
    5000,
    'service'
);

// Process payment
$payment = $billing->processPayment($invoice_id, 5000, 'cash');
```

### 4. Pharmacy Manager
**File:** `modules/pharmacy_manager.php`

**Functions:**
- Add medications to inventory
- Update stock levels
- Get medication info
- Dispense medications
- Track expiry dates
- Generate inventory reports

**Usage:**
```php
$pharmacy = new PharmacyManager($db, $rbac);

// Add medication
$result = $pharmacy->addMedication(
    'PARACETAMOL-500',
    'Paracetamol',
    '500mg',
    'tablet',
    'Manufacturer',
    1000,
    50,
    150,
    '2025-12-31'
);

// Dispense medication
$result = $pharmacy->dispenseMedication($prescription_item_id, 20);
```

### 5. Lab Manager
**File:** `modules/lab_manager.php`

**Functions:**
- Order lab tests
- Record specimen collection
- Enter test results
- Release results to patients
- Create test templates
- Generate lab statistics

**Usage:**
```php
$lab = new LabManager($db, $rbac);

// Order test
$result = $lab->orderLabTest(
    $patient_id,
    $template_id,
    $doctor_id,
    'routine'
);

// Enter results
$lab->enterLabResults($lab_test_id, [
    ['parameter' => 'Hemoglobin', 'value' => 14.5, 'unit' => 'g/dL']
]);
```

### 6. HR Manager
**File:** `modules/hr_manager.php`

**Functions:**
- Register staff members
- Add qualifications
- Schedule shifts
- Get staff information
- Check credential expiry
- Track on-duty staff

**Usage:**
```php
$hr = new HRManager($db, $rbac);

// Register staff
$result = $hr->registerStaff(
    $user_id,
    'John',
    'Doe',
    2, // doctor role
    1, // department
    'Consultant',
    '2024-01-01'
);

// Schedule shift
$hr->scheduleShift($staff_id, '2024-02-15', '08:00:00', '16:00:00');
```

### 7. Audit & Compliance Manager
**File:** `modules/audit_compliance_manager.php`

**Functions:**
- Log all system actions
- Generate compliance reports
- Monitor suspicious activities
- Archive old logs
- Data protection status

**Usage:**
```php
$audit = new AuditComplianceManager($db, $rbac);

// Log action
$audit->logAction(
    $user_id,
    'patient_update',
    'patients',
    $patient_id,
    'Updated patient info',
    $_SERVER['REMOTE_ADDR'],
    $old_values,
    $new_values
);

// Generate compliance report
$report = $audit->generateComplianceReport('2024-01-01', '2024-01-31');
```

---

## User Roles & Permissions

### System Roles

| Role | Patients | Appointments | Prescriptions | Lab | Billing | Reports |
|------|----------|--------------|---------------|-----|---------|---------|
| Admin | Full | Full | Full | Full | Full | Full |
| Doctor | Assigned | Own | Write | Order | View | Clinical |
| Nurse | Assigned | View | View | Record | - | - |
| Pharmacist | - | - | Dispense | - | - | Pharmacy |
| Lab Tech | - | - | - | Enter | - | Lab |
| Billing | All | View | View | View | Full | Financial |
| Receptionist | All | Book | - | - | View | - |
| Patient | Own | Own | Own | Own | Own | Own |

### Permission Groups

**Clinical Permissions:**
- `view_own_patients`
- `write_consultation_notes`
- `order_lab_tests`
- `dispense_medication`

**Administrative Permissions:**
- `manage_users`
- `manage_departments`
- `configure_system`

**Financial Permissions:**
- `create_invoice`
- `process_payment`
- `manage_insurance_claims`

---

## API Documentation

### Authentication
All API requests require Bearer token in Authorization header:
```http
Authorization: Bearer {token}
```

### Endpoints

#### Patients
```
GET    /api/patients              # List all patients
GET    /api/patients/{id}         # Get patient details
POST   /api/patients              # Create patient
PUT    /api/patients/{id}         # Update patient
```

#### Appointments
```
GET    /api/appointments          # List appointments
GET    /api/appointments/{id}     # Get appointment details
POST   /api/appointments          # Book appointment
PUT    /api/appointments/{id}     # Update appointment
```

#### Prescriptions
```
GET    /api/prescriptions/{id}    # Get prescription
POST   /api/prescriptions         # Create prescription
```

#### Lab Tests
```
GET    /api/lab-tests/{id}        # Get test details
POST   /api/lab-tests             # Order test
PUT    /api/lab-tests/{id}        # Update results
```

#### Invoices
```
GET    /api/invoices/{id}         # Get invoice
POST   /api/invoices              # Create invoice
PUT    /api/invoices/{id}/payment # Record payment
```

### Response Format
```json
{
  "success": true,
  "message": "Success",
  "data": {...},
  "timestamp": "2024-02-15T10:30:00"
}
```

---

## Security Features

### 1. Authentication
- Secure password hashing (bcrypt 12 rounds)
- Session management with timeout
- IP address and user agent validation
- Account lockout after failed attempts
- Password change enforcement

### 2. Authorization
- Role-based access control (RBAC)
- Fine-grained permission system
- Resource-level access control
- Audit trail of all access

### 3. Data Protection
- SQL injection prevention (prepared statements)
- XSS protection (output encoding)
- CSRF token validation
- Input validation and sanitization
- Rate limiting

### 4. Encryption
- Database password hashing
- Sensitive data masking in logs
- HTTPS requirement (config)

### 5. Audit Logging
- Complete activity audit trail
- Failed login tracking
- Data access logging
- Suspicious activity detection

---

## Compliance & Standards

### HIPAA Compliance
- ✓ Access controls
- ✓ Audit logging
- ✓ Data encryption
- ✓ Breach notification process
- ✓ Business associate agreements

### GDPR Compliance
- ✓ Data protection impact assessments
- ✓ Right to access data
- ✓ Data retention policies
- ✓ Privacy by design
- ✓ Consent management

### Local Standards
- ✓ Kenya Data Protection Act
- ✓ Hospital accreditation standards
- ✓ Ministry of Health guidelines
- ✓ Professional ethics compliance

### Best Practices
- ✓ WHO healthcare standards
- ✓ HL7 FHIR compliance ready
- ✓ ICD-10 coding support
- ✓ Clinical workflow optimization

---

## Configuration

### Key Settings (system_configurations table)
```
system_name                    = TeleMedics Health Management System
hospital_name                  = The Nairobi Hospital
timezone                       = Africa/Nairobi
currency                       = KES
appointment_slot_duration      = 30 (minutes)
enable_telemedicine            = true
enable_mobile_app              = true
require_appointment_confirmation = true
prescription_refill_days       = 30
insurance_claim_grace_period   = 30
```

---

## Troubleshooting

### Common Issues

#### Database Connection Error
**Problem:** Cannot connect to database
**Solution:**
1. Check database credentials in config.php
2. Verify MySQL service is running
3. Check user permissions
4. Verify database name is correct

#### Permission Denied Errors
**Problem:** User sees "Access Denied"
**Solution:**
1. Check user role assignments
2. Verify staff record exists for user
3. Check department assignments
4. Review RBAC permissions

#### Payment Processing Issues
**Problem:** Payments not being recorded
**Solution:**
1. Check invoicing module permissions
2. Verify invoice exists
3. Check currency settings
4. Review audit logs for errors

#### Session Timeout Issues
**Problem:** Session expires too quickly
**Solution:**
1. Adjust session.gc_maxlifetime in config
2. Check server time synchronization
3. Review session_timeout setting
4. Check browser cookie settings

---

## Maintenance

### Regular Tasks
- **Daily:** Check system health, review error logs
- **Weekly:** Backup database, review audit logs
- **Monthly:** Archive old logs, update certifications
- **Quarterly:** Security audits, permission reviews

### Backup Procedures
```bash
# Daily backup
mysqldump -u user -p database_name > backup_$(date +%Y%m%d).sql

# Monthly archive
tar -czf telemedics_backup_$(date +%Y%m).tar.gz backup_files/
```

---

## Support & Documentation

**For detailed implementation:**
1. Review individual module files
2. Check code comments and docblocks
3. Review database schema comments
4. Consult API documentation

**For system architecture:**
- See architecture diagrams in System Design document
- Review database schema structure
- Check module dependencies

---

## Version History

| Version | Date | Changes |
|---------|------|---------|
| 1.0 | [Original] | Initial system |
| 2.0 | 2024 | Complete redesign with all modules, standards compliance, security hardening |

---

## License & Contact

**System:** TeleMedics v2.0  
**Organization:** The Nairobi Hospital  
**Contact:** [System Administrator Contact]

---

**Last Updated:** 2024  
**Next Review:** Quarterly
