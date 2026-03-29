# TeleMedics Testing & Validation Guide

## Table of Contents
1. [Setup & Prerequisites](#setup--prerequisites)
2. [Database Testing](#database-testing)
3. [Authentication Testing](#authentication-testing)
4. [Two-Factor Authentication Testing](#two-factor-authentication-testing)
5. [Rate Limiting Testing](#rate-limiting-testing)
6. [Email System Testing](#email-system-testing)
7. [API Testing](#api-testing)
8. [Security Testing](#security-testing)
9. [Performance Testing](#performance-testing)

---

## Setup & Prerequisites

### Database Setup

```bash
# 1. Create the database
mysql -u root -p
CREATE DATABASE telemedics_db;
USE telemedics_db;

# 2. Run the initial schema
SOURCE /path/to/DATABASE_INIT_WITH_SAMPLES.sql;

# 3. Run migrations
SOURCE /path/to/DATABASE_MIGRATION.sql;
```

### Test Accounts

```
Admin Account:
- Email: admin@telemedics.com
- Password: admin123456

Doctor Account:
- Email: sarah.johnson@telemedics.com
- Password: admin123456

Patient Account:
- Email: john.smith@example.com
- Password: admin123456
```

---

## Database Testing

### Test 1: Verify Table Creation

```sql
-- Check all tables exist
SHOW TABLES;

-- Expected tables:
-- - users
-- - appointments
-- - medical_records
-- - prescriptions
-- - consultation_messages
-- - system_logs
-- - available_slots
-- - email_queue
-- - login_attempts
-- - blocked_ips
-- - api_tokens
-- - password_reset_tokens
-- - audit_logs
-- - sessions
-- - notification_preferences
-- - appointment_reminders
```

### Test 2: Verify Sample Data

```sql
-- Check sample users
SELECT COUNT(*) FROM users; -- Should be: 1 admin + 4 doctors + 5 patients = 10

-- Check sample appointments
SELECT COUNT(*) FROM appointments; -- Should be: 8

-- Check sample medical records
SELECT COUNT(*) FROM medical_records; -- Should be: 4

-- Check available slots
SELECT COUNT(*) FROM available_slots; -- Should be: 11
```

### Test 3: Verify Foreign Keys

```sql
-- Try to delete a user with related records
SET FOREIGN_KEY_CHECKS=1;
DELETE FROM users WHERE id = 5; -- Should fail or cascade

-- Check cascade behavior
SELECT * FROM appointments WHERE patient_id = 5; -- Should be empty after cascade
```

---

## Authentication Testing

### Test 1: Login with Valid Credentials

```
Steps:
1. Navigate to http://localhost/TELEMEDICS/login.php
2. Enter email: john.smith@example.com
3. Enter password: admin123456
4. Click "Sign In"

Expected Result:
- User redirected to patient_dashboard.php
- Session variables set correctly
- Last login updated in database
```

### Test 2: Login with Invalid Credentials

```
Steps:
1. Navigate to login.php
2. Enter email: john.smith@example.com
3. Enter password: wrongpassword
4. Click "Sign In"

Expected Result:
- Error message displayed
- User remains on login page
- No session created
- Login attempt recorded in login_attempts table
```

### Test 3: SQL Injection Prevention

```
Steps:
1. Navigate to login.php
2. Email: admin@telemedics.com' OR '1'='1
3. Password: anything
4. Click "Sign In"

Expected Result:
- Error message displayed
- Email treated as literal string
- No SQL injection possible
```

---

## Two-Factor Authentication Testing

### Test 1: Setup 2FA

```
Steps:
1. Log in with patient account
2. Go to profile.php
3. Click "Enable 2FA"
4. Scan QR code with Google Authenticator/Authy
5. Enter 6-digit code
6. Save backup codes

Expected Result:
- QR code displays correctly
- Secret key saved to database
- Backup codes generated (10 codes)
- 2FA status shows as enabled
```

### Test 2: Login with 2FA Enabled

```
Steps:
1. Log out
2. Log in with email and password
3. Redirect to verify_2fa.php
4. Enter 6-digit code from authenticator app
5. Click "Verify"

Expected Result:
- Redirect to dashboard after verification
- Session fully authenticated
- Failed code shows error message
```

### Test 3: Backup Code Usage

```
Steps:
1. Log in with email and password
2. On verify_2fa.php, switch to "Backup Code" tab
3. Enter one of the saved backup codes
4. Click "Verify"

Expected Result:
- Login successful
- Backup code marked as used
- Backup code count decreases by 1
- Code cannot be reused
```

---

## Rate Limiting Testing

### Test 1: Login Attempt Limiting

```
Steps:
1. Use RateLimiter class with 5 attempt limit
2. Make 6 failed login attempts within 5 minutes
3. 6th attempt should be blocked

Expected Result:
- First 5 attempts recorded
- 6th attempt shows: "Too many attempts. Try again in XXX seconds"
- Rate limit resets after 5 minutes (300 seconds)
```

### Test 2: Check Rate Limit Headers

```
PHP Code:
```php
$limiter = new RateLimiter($conn, $email);
$check = $limiter->checkLimit('login', 5, 300);

// Headers should show:
// X-RateLimit-Limit: 5
// X-RateLimit-Remaining: 4 (after first attempt)
// X-RateLimit-Reset: [unix timestamp]
```

### Test 3: IP Blocking

```
Steps:
1. Trigger 10+ failed login attempts from one IP
2. System should block the IP
3. Further requests should be rejected

Expected Result:
- IP added to blocked_ips table
- "Your IP has been blocked. Contact support" message
- Unblocking can be done manually via database
```

---

## Email System Testing

### Test 1: Queue Email

```php
require_once 'config.php';
require_once 'includes/EmailService.php';

$email_service = new EmailService(
    MAIL_HOST, MAIL_PORT, MAIL_USER, MAIL_PASS,
    MAIL_FROM_EMAIL, MAIL_FROM_NAME, $conn
);

// Send appointment confirmation
$result = $email_service->sendAppointmentConfirmation(
    'john.smith@example.com',
    'John Smith',
    'Dr. Sarah Johnson',
    '2026-01-15 10:00:00',
    'video'
);

// Expected Result:
// - Returns true
// - Email queued in email_queue table with status 'pending'
```

### Test 2: Process Queued Emails

```bash
# Run email processor
php /path/to/process_email_queue.php

# Check results
mysql -e "SELECT * FROM email_queue WHERE status = 'sent';"
```

### Test 3: Email Template Rendering

```
Expected HTML Structure:
- Professional HTML layout
- Logo/branding
- Clear appointment details
- Call-to-action button
- Footer with contact info
- Mobile responsive
```

---

## API Testing (Upcoming Phase)

### API Endpoints to Test

1. **Authentication**
   - POST /api/auth/register
   - POST /api/auth/login
   - POST /api/auth/logout
   - POST /api/auth/refresh-token

2. **Appointments**
   - GET /api/appointments
   - POST /api/appointments
   - PUT /api/appointments/{id}
   - DELETE /api/appointments/{id}

3. **Medical Records**
   - GET /api/records
   - POST /api/records
   - GET /api/records/{id}

4. **User Profile**
   - GET /api/user/profile
   - PUT /api/user/profile

---

## Security Testing

### Test 1: CSRF Protection

```php
// Attempt request without CSRF token
POST /add_record.php
Content-Type: application/x-www-form-urlencoded

patient_id=1&diagnosis=Test

// Expected Result:
// Error: "Invalid security token"
```

### Test 2: XSS Prevention

```
Input: <script>alert('XSS')</script>
Field: Medical diagnosis text

Expected Result:
- Script tags are escaped
- Output: &lt;script&gt;alert('XSS')&lt;/script&gt;
- No alert is triggered
```

### Test 3: File Upload Validation

```
Test Cases:
1. Upload malicious .exe file
   Expected: Rejected - "Invalid file type"

2. Upload 100MB PDF
   Expected: Rejected - "File too large (max 10MB)"

3. Upload valid PDF
   Expected: Uploaded successfully

4. Upload file without extension
   Expected: Rejected - "Invalid file type"
```

### Test 4: SQL Injection in Search

```
Search Query: '; DROP TABLE users; --

Expected Result:
- Query uses prepared statements
- No injection possible
- Returns no results or error message
- Table remains intact
```

---

## Performance Testing

### Test 1: Database Query Performance

```sql
-- Check query execution time
EXPLAIN SELECT * FROM appointments 
WHERE doctor_id = 2 AND appointment_date > NOW();

-- Expected: Uses indexes, Low cost
```

### Test 2: Load Testing - Appointments

```bash
# Using Apache Bench
ab -n 1000 -c 10 http://localhost/TELEMEDICS/doctor_appointments.php

# Expected:
# - Mean response time < 500ms
# - No database connection errors
# - All requests successful
```

### Test 3: Session Management

```
Steps:
1. Log in
2. Check sessions table
3. Make multiple requests
4. Check last_activity updates
5. Wait for session timeout
6. Verify automatic logout

Expected Result:
- Session created and active
- last_activity updates on each request
- Session expires after 3600 seconds (1 hour)
- Automatic redirect to login after timeout
```

---

## Test Checklist

### Database
- [ ] All 16 tables created
- [ ] Sample data inserted
- [ ] Foreign keys working
- [ ] Indexes created
- [ ] Character set UTF-8MB4

### Authentication
- [ ] Login with valid credentials
- [ ] Login with invalid credentials
- [ ] Logout clears session
- [ ] Session regeneration on login
- [ ] SQL injection prevention

### 2FA
- [ ] QR code generation
- [ ] TOTP code verification
- [ ] Backup code generation
- [ ] Backup code usage
- [ ] 2FA disable functionality

### Rate Limiting
- [ ] Failed attempt tracking
- [ ] Rate limit enforcement
- [ ] IP detection working
- [ ] IP blocking functionality
- [ ] Rate limit headers set

### Email System
- [ ] Email queue creation
- [ ] Email template rendering
- [ ] Batch email processing
- [ ] Retry mechanisms
- [ ] Error logging

### Security
- [ ] CSRF tokens on forms
- [ ] XSS prevention (output escaping)
- [ ] SQL injection prevention
- [ ] File upload validation
- [ ] Security headers set

### File Organization
- [ ] All classes in includes/ folder
- [ ] Config.php centralized
- [ ] No hardcoded credentials
- [ ] No debug files in production

---

## Troubleshooting

### Database Connection Error
```
Error: "Database Connection Failed"
Solution:
1. Check DB_HOST, DB_USER, DB_PASS in config.php
2. Verify MySQL service is running
3. Check user permissions

mysql -u root -p -e "SELECT 1;"
```

### 2FA Not Working
```
Error: "Invalid authentication code"
Possible Causes:
1. Time sync issue - verify system time
   ntpdate -s time.nist.gov (Linux)
2. Secret key corrupted - regenerate
3. User timezone issues - check

SELECT user_id, two_fa_secret FROM users WHERE two_fa_enabled = 1;
```

### Email Not Sending
```
Error: No emails sent
Solutions:
1. Check MAIL_HOST, MAIL_PORT, MAIL_USER, MAIL_PASS
2. Enable "Less secure apps" (Gmail)
3. Check firewall blocking SMTP port
4. Review error logs:

tail -f /tmp/email_queue.log
```

### Rate Limiting False Positives
```
Error: "Too many attempts" on first try
Possible Causes:
1. Previous user data in login_attempts table
2. IP detection wrong (load balancer)
3. Time window too narrow

DELETE FROM login_attempts; -- Clear all attempts
```

---

## Automation

### Create PHPUnit Test Suite

```bash
composer require phpunit/phpunit
php vendor/bin/phpunit tests/
```

### Cron Jobs Setup

```bash
# Process emails every 5 minutes
*/5 * * * * /usr/bin/php /path/to/process_email_queue.php >> /var/log/telemedics_email.log 2>&1

# Send appointment reminders every hour
0 * * * * /usr/bin/php /path/to/process_appointment_reminders.php >> /var/log/telemedics_reminders.log 2>&1

# Database backup daily at 2 AM
0 2 * * * mysqldump -u root -p'password' telemedics_db > /backups/db_$(date +\%Y\%m\%d).sql
```

---

## Success Criteria

✅ All database tests pass
✅ Authentication works for all roles
✅ 2FA setup and login successful
✅ Rate limiting prevents brute force
✅ Emails queue and send properly
✅ Security tests pass (no XSS, SQL injection, CSRF)
✅ Response times < 500ms
✅ Session management working
✅ File uploads validated
✅ All system logs recorded

