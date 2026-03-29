# TeleMedics - Complete Database & Deployment Checklist
**Generated:** March 20, 2026

---

## ✅ STEP 1: DATABASE INITIALIZATION

### 1.1 Primary Database Setup
```bash
# Execute this in MySQL/phpMyAdmin in order:
1. Run: DATABASE_SETUP.sql
   Purpose: Create all base tables (users, appointments, medical_records, etc.)
   Time: ~2 seconds
   Output: Creates ~12 core tables

2. Run: DATABASE_MIGRATION.sql
   Purpose: Add advanced features (2FA, email queue, API tokens, audit logs)
   Time: ~2 seconds
   Output: Creates ~5 new tables, adds columns to existing tables

3. Run: SCHEMA_VALIDATION_AND_FIXES.sql
   Purpose: Validate schema, add indexes, ensure all columns exist
   Time: ~1 second
   Output: Adds indexes, validates foreign keys

4. Run: INSERT_DEFAULT_ADMIN.sql
   Purpose: Create default admin account
   Time: ~1 second
   Output: Admin account ready to use
```

### 1.2 Verify Database Tables Created
```sql
-- Run this query to verify all tables exist:
SHOW TABLES;

-- Expected output (at least these tables):
users
appointments
medical_records
doctors_schedule
email_queue
login_attempts
blocked_ips
api_tokens
password_reset_tokens
audit_logs
notification_preferences
```

### 1.3 Verify Critical Columns Exist
```sql
-- Check users table has is_active column:
DESCRIBE users;
-- Should show: is_active | BOOLEAN | YES | NO | 1

-- Check appointments table structure:
DESCRIBE appointments;
-- Should show appointment_date, patient_id, doctor_id, status

-- Check medical_records has no "treatment" field:
DESCRIBE medical_records;
-- Should show: id, patient_id, record_date, diagnosis, description, created_by, created_at
```

---

## ✅ STEP 2: APPLICATION CONFIGURATION

### 2.1 Update config.php with Email Settings
```php
// config.php line 18-25
define('MAIL_HOST', 'smtp.gmail.com');           // ← CHANGE THIS
define('MAIL_PORT', 587);                        // ← CHANGE IF NEEDED
define('MAIL_USER', 'your_email@gmail.com');     // ← CHANGE THIS (Gmail account)
define('MAIL_PASS', 'your_app_password');        // ← CHANGE THIS (App-specific password from Google)
define('MAIL_FROM_EMAIL', 'noreply@telemedics.com');
define('MAIL_FROM_NAME', 'TeleMedics');
define('SUPPORT_EMAIL', 'support@telemedics.com'); // ← CHANGE THIS
define('ADMIN_EMAIL', 'admin@telemedics.com');    // ← CHANGE THIS
```

### 2.2 Gmail Setup for Email Sending
If using Gmail:
1. Enable 2FA on Gmail account
2. Go to myaccount.google.com/apppasswords
3. Create app-specific password
4. Use this password as MAIL_PASS in config.php

### 2.3 Verify Database Connection in config.php
```php
// config.php lines 6-8
define('DB_HOST', 'localhost');      // ✅ Usually correct
define('DB_USER', 'root');           // ✅ Usually correct  
define('DB_PASS', '');               // ← CHANGE IF YOUR MYSQL HAS PASSWORD
define('DB_NAME', 'telemedics_db');  // ✅ Should be this name
```

---

## ✅ STEP 3: FILE SYSTEM SETUP

### 3.1 Create Required Directories
```bash
# In Windows:
mkdir c:\xampp\htdocs\TeleMedics\uploads
mkdir c:\xampp\htdocs\TeleMedics\logs
mkdir c:\xampp\htdocs\TeleMedics\includes

# In Linux/Mac:
mkdir -p /var/www/html/TeleMedics/uploads
mkdir -p /var/www/html/TeleMedics/logs
mkdir -p /var/www/html/TeleMedics/includes
```

### 3.2 Set File Permissions
```bash
# Windows (should be automatic with XAMPP)
# Linux/Mac:
chmod 755 uploads/
chmod 755 logs/
chmod 755 includes/
chmod 644 *.php
chmod 644 config.php
```

### 3.3 Verify Required Files Exist
```bash
# These files MUST exist:
✅ config.php
✅ login.php
✅ register.php
✅ patient_dashboard.php
✅ doctor_dashboard.php
✅ admin_dashboard.php
✅ process_email_queue.php
✅ process_appointment_reminders.php
✅ includes/AuthHelper.php
✅ includes/EmailService.php
✅ includes/TwoFactorAuth.php
✅ api/ (directory with API endpoints)
```

---

## ✅ STEP 4: ADMIN ACCOUNT VERIFICATION

### 4.1 Default Admin Account Details
```
Username: MarcusM
Email: makokhanmelvin04@gmail.com
Phone: 0795207374
Password: M@eng2026
Role: admin
Status: Active
```

### 4.2 Login Test
1. Open browser: http://localhost/TeleMedics/login.php
2. Enter email: makokhanmelvin04@gmail.com
3. Enter password: M@eng2026
4. Click Login
5. Should redirect to: admin_dashboard.php

### 4.3 If Login Fails
- Verify INSERT_DEFAULT_ADMIN.sql was executed
- Check users table has the account: `SELECT * FROM users WHERE email='makokhanmelvin04@gmail.com';`
- Verify password hash: Should start with $2y$10$
- Check is_active column = 1
- Verify database connection in config.php

---

## ✅ STEP 5: CORE FUNCTIONALITY TESTING

### 5.1 Authentication Tests
```
□ Test Login Page loads
□ Test Register new patient account
□ Test Login with new patient account
□ Test Logout functionality
□ Test Session timeout after inactivity
□ Test CSRF token protection
□ Test admin-only access restrictions
```

### 5.2 Patient Dashboard Tests
```
□ Patient can view their profile
□ Patient can update phone/DOB
□ Patient can view upcoming appointments
□ Patient can view medical records
□ Appointment display shows correct doctor names
□ Medical records display correct diagnosis/treatment info
□ Empty state displays when no appointments/records
```

### 5.3 Appointment Management Tests
```
□ Patient can book appointment
□ Doctor can view assigned appointments
□ Admin can view all appointments
□ Admin can update appointment status
□ Appointment date validation works
□ Doctor availability check works
```

### 5.4 Medical Records Tests
```
□ Doctor can create medical record
□ Doctor can see patient records
□ Patient can view their records
□ Record displays correct diagnosis field
□ Record stores description correctly
□ Record date shows correctly
```

---

## ✅ STEP 6: EMAIL SYSTEM TESTING

### 6.1 Manual Email Queue Test
```bash
# Run this command to process email queue:
php /path/to/TeleMedics/process_email_queue.php

# Expected output:
[2026-03-20 10:30:45] [INFO] Email Queue Processor Started
[2026-03-20 10:30:45] [INFO] Processing 0 pending emails
[2026-03-20 10:30:45] [INFO] Email Queue Processor Completed Successfully
```

### 6.2 Set Up Cron Job (Linux/Mac)
```bash
# Edit crontab:
crontab -e

# Add this line (runs every 5 minutes):
*/5 * * * * /usr/bin/php /path/to/TeleMedics/process_email_queue.php >> /var/log/telemedics_email_queue.log 2>&1

# Add this line (runs every 15 minutes):
*/15 * * * * /usr/bin/php /path/to/TeleMedics/process_appointment_reminders.php >> /var/log/telemedics_reminders.log 2>&1
```

### 6.3 Windows Scheduled Task Alternative
```
Use Windows Task Scheduler to run process_email_queue.php every 5 minutes with php.exe
Or set up automated using XAMPP control panel
```

### 6.4 Troubleshoot Email Issues
```php
// If emails not sending:
1. Check config.php email settings are correct
2. Check MAIL_USER and MAIL_PASS are valid
3. Check if SEND_EMAILS is set to true (false in development)
4. Check EmailService.php exists and is included
5. Check process_email_queue.php log file for errors
6. Test SMTP connection manually
```

---

## ✅ STEP 7: SECURITY VERIFICATION

### 7.1 Check Security Headers
```bash
# Run this curl command to see security headers:
curl -I http://localhost/TeleMedics/

# Should see these headers:
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
X-XSS-Protection: 1; mode=block
Strict-Transport-Security: max-age=31536000
```

### 7.2 CSRF Protection Test
- Login to patient dashboard
- Don't submit profile update form, just view page source
- Should see hidden input: `<input type="hidden" name="csrf_token" value="..."`

### 7.3 Password Hashing Verification
```sql
-- Check admin password is hashed with bcrypt:
SELECT SUBSTR(password, 1, 20) FROM users WHERE email='makokhanmelvin04@gmail.com';
-- Should start with: $2y$10$
```

### 7.4 SQL Injection Prevention
- All queries use prepared statements
- All user input sanitized
- No raw SQL concatenation

---

## ✅ STEP 8: PERFORMANCE CHECK

### 8.1 Database Query Performance
```sql
-- Check appointment query performance:
EXPLAIN SELECT a.id, a.appointment_date, a.status, a.reason,
               u.first_name, u.last_name, u.email
        FROM appointments a
        JOIN users u ON a.doctor_id = u.id
        WHERE a.patient_id = 1 AND a.appointment_date >= CURDATE() 
        ORDER BY a.appointment_date ASC;

-- Should show: Rows = ~5 or less, no full table scans
```

### 8.2 Page Load Times
- Login page: < 1 second
- Dashboard: < 2 seconds
- Appointment booking: < 2 seconds
- Medical records: < 2 seconds

### 8.3 Database Optimization
- Run: ANALYZE TABLE users;
- Run: ANALYZE TABLE appointments;
- Run: OPTIMIZE TABLE medical_records;

---

## ✅ STEP 9: ERROR LOG VERIFICATION

### 9.1 Check for PHP Errors
```bash
# Windows (XAMPP):
tail -f c:\xampp\apache\logs\error.log

# Linux:
tail -f /var/log/apache2/error.log

# Should show NO PHP errors related to:
- Undefined variables
- Undefined columns
- Database connection failures
- Missing files
```

### 9.2 Check for Missing Tables
```bash
# Run this command:
php -r "require 'config.php'; mysqli_query($conn, 'SELECT 1') ? print('✓ Connected') : print('✗ Failed');"
```

---

## ✅ STEP 10: FINAL DEPLOYMENT CHECKLIST

### Completion Status
```
Database Setup:
  ✓ DATABASE_SETUP.sql executed
  ✓ DATABASE_MIGRATION.sql executed
  ✓ SCHEMA_VALIDATION_AND_FIXES.sql executed
  ✓ INSERT_DEFAULT_ADMIN.sql executed
  ✓ All tables verified to exist
  ✓ All columns validated

Configuration:
  ✓ config.php updated with email settings
  ✓ Database credentials verified
  ✓ File permissions set correctly

File System:
  ✓ uploads/ directory created
  ✓ logs/ directory created
  ✓ includes/ directory verified
  ✓ All required PHP files exist

Testing:
  ✓ Admin login works
  ✓ Patient registration works
  ✓ Patient dashboard functions
  ✓ Appointment booking works
  ✓ Medical records work
  ✓ Email queue processor tested

Security:
  ✓ CSRF protection enabled
  ✓ Password hashing verified
  ✓ SQL injection prevention confirmed
  ✓ Security headers present

Performance:
  ✓ Page load times acceptable
  ✓ Database queries optimized
  ✓ No N+1 query problems

Production Ready:
  ✓ Error logs clean
  ✓ All functionality tested
  ✓ Admin account accessible
  ✓ System documentation complete
```

---

## 📞 Troubleshooting Guide

### Issue: Can't connect to database
**Solution:**
- Verify MySQL is running
- Check credentials in config.php
- Verify telemedics_db database exists
- Run: `mysql -u root -p telemedics_db < DATABASE_SETUP.sql`

### Issue: Admin login fails
**Solution:**
- Verify INSERT_DEFAULT_ADMIN.sql was executed
- Check `SELECT * FROM users WHERE role='admin';` returns results
- Verify email and password match the script
- Clear browser cookies and cache

### Issue: Patient dashboard shows errors
**Solution:**
- Check error logs for PHP errors
- Verify medical_records table exists: `DESCRIBE medical_records;`
- Verify appointments table has correct columns
- Run SCHEMA_VALIDATION_AND_FIXES.sql again

### Issue: Emails not sending
**Solution:**
- Verify MAIL_USER and MAIL_PASS in config.php are correct
- Set SEND_EMAILS to true (not development mode)
- Run process_email_queue.php manually to check errors
- Verify EmailService.php exists and EmailService class is defined
- Check email_queue table has pending emails

### Issue: 404 errors on pages
**Solution:**
- Verify .htaccess file exists
- Check Apache mod_rewrite is enabled
- Verify file names match exactly (case-sensitive on Linux)
- Clear browser cache

---

## ✅ DEPLOYMENT COMPLETE

**Status:** When all steps are completed and all checkboxes are checked, the TeleMedics system is ready for production use.

**Deployment Date:** ________________  
**Deployed By:** ________________  
**Server:** ________________  
**Environment:** Production  

---

*Last updated: March 20, 2026*
