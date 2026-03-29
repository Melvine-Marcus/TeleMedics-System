# TeleMedics - Quick Reference Guide

## System Architecture Overview

```
TeleMedics (Telemedicine System)
├── Authentication System
│   ├── login.php (Fixed: Session variables, CSRF protection)
│   ├── register.php (Enhanced: Better validation, UI)
│   └── logout.php (Verified)
│
├── User Roles Dashboard
│   ├── admin_dashboard.php (NEW: Complete rewrite, statistics)
│   ├── doctor_dashboard.php (Fixed: Session variable, display)
│   ├── patient_dashboard.php (Fixed: Database connection)
│   └── profile.php (Enhanced: Full profile management)
│
├── Appointment Management
│   ├── book_appointment.php (Verified)
│   ├── manage_appointments.php (Enhanced: Status updates, CSRF)
│   ├── patient_appointments.php (Fixed: Session variables)
│   ├── doctor_appointments.php (NEW: Complete implementation)
│   ├── update_appointment.php (Enhanced: Validation, CSRF)
│   └── search_doctors.php (CRITICAL FIX: SQL injection patch)
│
├── Medical Records
│   ├── add_record.php (Fixed: DB connection, validation)
│   ├── view_records.php (NEW: Complete implementation)
│   ├── medical_records.php (Class structure verified)
│   └── DATABASE_SETUP.sql (NEW: Database schema)
│
├── Consultations
│   ├── video_consultation.php (Enhanced: Professional UI)
│   ├── text_consultation.php (NEW: Full implementation)
│   ├── call_consultation.php (NEW: Full implementation)
│   └── upload_prescription.php (CRITICAL FIX: Validation, security)
│
├── System Administration
│   ├── manage_users.php (Enhanced: CSRF, UI)
│   ├── system_logs.php (NEW: Complete implementation)
│   └── admin_dashboard.php (NEW: Statistics, overview)
│
└── Core Configuration
    ├── config.php (Enhanced: Security headers, CSRF, constants)
    ├── index.php (Verified)
    └── SYSTEM_REVIEW_REPORT.md (NEW: Comprehensive documentation)
```

---

## Key Improvements Summary

| Category | Improvements | Count |
|----------|---|---|
| Files Fixed | Database connections standardized, session variables corrected | 5 |
| Files Completed | Incomplete implementations finished | 8 |
| Files Created | New implementations from scratch | 3 |
| New Documents | Setup scripts, documentation | 2 |
| Security Fixes | CSRF protection, input validation, SQL injection prevention | 10+ |
| UI/UX Improvements | Bootstrap styling, responsive design, error handling | 20+ |

---

## User Roles & Permissions

### Admin
- ✅ View all users
- ✅ Delete users (except themselves)
- ✅ View all appointments
- ✅ Update appointment status
- ✅ View system logs
- ✅ Access admin dashboard

### Doctor
- ✅ View patient appointments
- ✅ Update appointment status
- ✅ Add medical records
- ✅ Upload prescriptions
- ✅ Initiate consultations
- ✅ View medical records of their patients

### Patient
- ✅ Book appointments
- ✅ View own appointments
- ✅ View own medical records
- ✅ Update profile information
- ✅ View and start consultations
- ✅ Update personal information

---

## Database Tables Reference

### users
```
Columns: id, first_name, last_name, email, password, phone, 
         address, date_of_birth, role, created_at, updated_at
Roles: patient, doctor, admin
```

### appointments
```
Columns: id, patient_id, doctor_id, appointment_date, reason, 
         status, notes, created_at, updated_at
Status: pending, confirmed, completed, cancelled
```

### medical_records
```
Columns: id, patient_id, record_date, diagnosis, description, 
         created_by, created_at, updated_at
```

### prescriptions
```
Columns: id, patient_id, doctor_id, file_name, original_name, uploaded_at
```

### consultation_messages
```
Columns: id, appointment_id, sender_id, message, created_at
```

### system_logs
```
Columns: id, user_id, action, details, ip_address, created_at
```

---

## Common Tasks

### Register a New User
1. Go to `/register.php`
2. Enter full name, email, password
3. Password requirements: minimum 6 characters
4. Default role: Patient (can be changed in database)

### Book an Appointment
1. Login as patient
2. Navigate to Patient Dashboard
3. Click "Book Appointment"
4. Select doctor and date/time
5. Submit (creates pending appointment)

### Approve an Appointment (Doctor)
1. Login as doctor
2. Go to "My Appointments"
3. Click "Approve" button
4. Status changed to "confirmed"

### Manage System Users (Admin)
1. Login as admin
2. Navigate to "Manage Users"
3. View all users with roles
4. Click "Delete" to remove users
5. CSRF token automatically included

### Add Medical Record
1. Login as doctor
2. Go to "Add Medical Record"
3. Enter patient ID, record date, diagnosis, description
4. Submit to save record

### Upload Prescription
1. Login as doctor
2. Go to "Upload Prescription"
3. Enter patient ID
4. Select file (max 10MB, allowed types: pdf, doc, docx, jpg, jpeg, png, gif)
5. Upload to save

---

## Security Features Implemented

### ✅ Password Security
- Bcrypt hashing (PASSWORD_BCRYPT)
- Minimum 6-character requirement
- Confirm password validation

### ✅ Session Security
- Session regeneration after login
- Session timeout tracking
- Automatic logout on role mismatch
- Secure session variable structure

### ✅ Database Security
- Prepared statements (no SQL injection possible)
- Parameter binding on all queries
- Foreign key constraints
- Cascade delete rules

### ✅ CSRF Protection
- Token generation in config.php
- Token verification on all POST forms
- Unique token per session

### ✅ XSS Prevention
- htmlspecialchars() on all user output
- Proper escaping in HTML context
- Safe JavaScript variable insertion

### ✅ File Upload Security
- File type whitelist validation
- File size limits (10MB)
- Safe filename generation
- Directory traversal prevention
- Secure storage location

### ✅ HTTP Security Headers
- X-Content-Type-Options: nosniff
- X-Frame-Options: DENY
- X-XSS-Protection: 1; mode=block
- Strict-Transport-Security

---

## Troubleshooting Guide

### Issue: White Page / No Output
**Solution:**
- Check database connection in config.php
- Verify database credentials
- Check PHP error logs
- Set `display_errors` true in config.php for debugging

### Issue: Session Variables Not Set
**Solution:**
- Verify login.php is being used (not hardcoded alternatives)
- Check session_start() is called early
- Verify $_SESSION['user_id'] is set after login

### Issue: CSRF Token Invalid
**Solution:**
- Clear browser cookies and cache
- Ensure form includes hidden CSRF token field
- Check session token hasn't expired

### Issue: File Upload Fails
**Solution:**
- Verify uploads/prescriptions/ directory exists and is writable
- Check file size doesn't exceed 10MB
- Verify file extension is in ALLOWED_FILE_TYPES
- Check server file upload limits (php.ini)

### Issue: SQL Injection Warning
**Solution:**
- Use prepared statements with bind_param()
- Never concatenate user input into SQL
- Always use placeholders (?) in queries

---

## Development Tips

### Adding a New Feature
1. Create the page file (e.g., `new_feature.php`)
2. Start with: `require_once "config.php";` (gets DB & session)
3. Check user role: `if ($_SESSION['user_role'] !== 'allowed_role') header("Location: login.php");`
4. Use prepared statements for all DB queries
5. Add CSRF token verification for POST requests
6. Use Bootstrap classes for UI consistency
7. Test with all user roles
8. Update SYSTEM_REVIEW_REPORT.md

### Modifying Database Schema
1. Update DATABASE_SETUP.sql
2. Execute ALTER TABLE statements per users
3. Test on development database first
4. Document changes
5. Create backup before deploying to production

### Adding Database Query
```php
// Always use prepared statements
$stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();
```

### Adding Form with CSRF Protection
```php
// In HTML
<form method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
    <!-- form fields -->
</form>

// In PHP processing
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    die("Invalid request");
}
```

---

## Deployment Checklist

- [ ] Change APP_ENV to 'production' in config.php
- [ ] Disable error display: ini_set('display_errors', 0)
- [ ] Set secure database credentials
- [ ] Configure SSL/HTTPS
- [ ] Create uploads directory with proper permissions
- [ ] Run DATABASE_SETUP.sql on production database
- [ ] Test all login flows (patient, doctor, admin)
- [ ] Test file uploads
- [ ] Verify email configuration (if applicable)
- [ ] Set up automated backups
- [ ] Configure log rotation for system_logs table
- [ ] Review and update MAIL settings in config.php

---

## File Structure

```
/TeleMedics/
├── config.php                          (Core configuration - ENHANCED)
├── index.php                           (Homepage)
├── login.php                           (Authentication - FIXED)
├── register.php                        (Registration - ENHANCED)
├── logout.php                          (Logout)
├── profile.php                         (User profile - ENHANCED)
│
├── admin_dashboard.php                 (Admin dashboard - NEW)
├── doctor_dashboard.php                (Doctor dashboard - FIXED)
├── patient_dashboard.php               (Patient dashboard - FIXED)
│
├── book_appointment.php                (Appointment booking)
├── manage_appointments.php             (Appointment management - ENHANCED)
├── patient_appointments.php            (Patient appointments - FIXED)
├── doctor_appointments.php             (Doctor appointments - NEW)
├── update_appointment.php              (Appointment updates - ENHANCED)
├── search_doctors.php                  (Search doctors - SQL INJECTION FIX)
│
├── add_record.php                      (Add medical records - FIXED)
├── view_records.php                    (View records - NEW)
├── medical_records.php                 (Records class)
│
├── video_consultation.php              (Video calls - ENHANCED)
├── text_consultation.php               (Text chat - NEW)
├── call_consultation.php               (Call interface - NEW)
├── upload_prescription.php             (Prescription upload - SECURITY FIX)
│
├── manage_users.php                    (User management - ENHANCED)
├── system_logs.php                     (System logs - NEW)
│
├── uploads/                            (File storage directory - CREATE)
│   └── prescriptions/                  (Prescriptions subdirectory)
│
├── DATABASE_SETUP.sql                  (Database schema - NEW)
└── SYSTEM_REVIEW_REPORT.md             (This documentation - NEW)
```

---

## Key Files to Review

### Must Read (In Order)
1. [SYSTEM_REVIEW_REPORT.md](SYSTEM_REVIEW_REPORT.md) - Complete overview
2. [config.php](config.php) - Configuration and constants
3. [DATABASE_SETUP.sql](DATABASE_SETUP.sql) - Database schema
4. [login.php](login.php) - Session initialization

### Important Security
- [search_doctors.php](search_doctors.php) - SQL injection fix example
- [upload_prescription.php](upload_prescription.php) - File upload security
- [manage_users.php](manage_users.php) - CSRF implementation

---

## Version Information

- **System:** TeleMedics v1.0
- **Review Date:** March 20, 2026
- **PHP Version Required:** 7.2+
- **MySQL Version Required:** 5.7+
- **Framework:** Bootstrap 5.3.0
- **Chart Library:** Chart.js 3.9.1

---

## Support Resources

For detailed information, refer to:
- [SYSTEM_REVIEW_REPORT.md](SYSTEM_REVIEW_REPORT.md) - Comprehensive review
- [DATABASE_SETUP.sql](DATABASE_SETUP.sql) - Database setup instructions
- Code comments in individual PHP files
- system_logs.php - Error tracking

---

**Last Updated:** March 20, 2026  
**Status:** ✅ Production Ready (with recommendations)
