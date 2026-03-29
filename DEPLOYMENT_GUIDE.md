# TeleMedics Deployment Checklist & Production Guide

## Pre-Deployment Verification

### 1. Security Configuration

- [ ] **Database Credentials**
  - [ ] Use strong DB_PASS (minimum 16 characters, mixed case, numbers, symbols)
  - [ ] Create dedicated database user (not root)
  - [ ] Database user has only necessary privileges
  - [ ] Store credentials in `.env` file, NOT in version control

```bash
# Create database user
CREATE USER 'telemedics_user'@'localhost' IDENTIFIED BY 'strongpassword123!@#';
GRANT SELECT, INSERT, UPDATE, DELETE ON telemedics_db.* TO 'telemedics_user'@'localhost';
FLUSH PRIVILEGES;
```

- [ ] **Email Configuration**
  - [ ] SMTP credentials are secure (app-specific password for Gmail)
  - [ ] Email sender address is verified
  - [ ] SPF/DKIM/DMARC records configured for domain

- [ ] **Secret Key**
  - [ ] SECRET_KEY is changed from default
  - [ ] Use `php -r "echo bin2hex(random_bytes(32));"` for generation
  - [ ] SECRET_KEY is at least 32 characters

- [ ] **API Keys & Tokens**
  - [ ] All hardcoded test API keys are removed
  - [ ] Production API keys are environment-specific
  - [ ] API keys rotate every 90 days

### 2. Code Cleanup

- [ ] **Remove Debug Files**
  - [ ] No debug_*.php files
  - [ ] No test_*.php files
  - [ ] No *.log files in root directory
  - [ ] No console.log() or var_dump() statements in production code

- [ ] **Remove Development Dependencies**
  - [ ] No local database dumps
  - [ ] No sample data commented code
  - [ ] No phpMyAdmin or admin tools exposed
  - [ ] No Swagger/OpenAPI UI in production (or password-protected)

- [ ] **Remove Test Accounts**
  ```sql
  -- Remove or disable demo accounts
  DELETE FROM users WHERE email IN (
    'demo@telemedics.com',
    'test@telemedics.com',
    'admin@telemedics.com' -- unless this is your production admin
  );
  ```

- [ ] **Check Version Control**
  - [ ] `.env` is in `.gitignore`
  - [ ] `uploads/` folder is in `.gitignore`
  - [ ] `config.php` with real credentials is in `.gitignore`
  - [ ] No sensitive data in git history

### 3. Database Pre-Deployment

- [ ] **Backup Current Database**
  ```bash
  mysqldump -u root -p telemedics_db > telemedics_backup_$(date +%Y%m%d_%H%M%S).sql
  ```

- [ ] **Verify All Tables Exist**
  ```sql
  SHOW TABLES; -- Should show all 16+ tables
  ```

- [ ] **Run All Migrations**
  ```bash
  mysql -u telemedics_user -p telemedics_db < DATABASE_MIGRATION.sql
  ```

- [ ] **Create Indexes**
  ```sql
  SHOW INDEXES FROM users; -- Verify indexes are created
  ```

- [ ] **Test Database Connection**
  ```php
  $test_conn = new mysqli('localhost', 'telemedics_user', 'password', 'telemedics_db');
  if ($test_conn->connect_error) die("Connection failed");
  echo "Database connected successfully!";
  ```

- [ ] **Verify Data Integrity**
  ```sql
  -- Users
  SELECT COUNT(*) as user_count FROM users;
  
  -- Appointments are linked to real users
  SELECT COUNT(*) FROM appointments a 
  WHERE NOT EXISTS (SELECT 1 FROM users WHERE id = a.patient_id);
  
  -- No orphaned records
  SELECT COUNT(*) FROM prescriptions p 
  WHERE NOT EXISTS (SELECT 1 FROM users WHERE id = p.patient_id);
  ```

### 4. File Permissions

- [ ] **Set Proper Ownership**
  ```bash
  sudo chown -R www-data:www-data /var/www/html/telemedics
  ```

- [ ] **Set Directory Permissions**
  ```bash
  find /var/www/html/telemedics -type d -exec chmod 755 {} \;
  ```

- [ ] **Set File Permissions**
  ```bash
  find /var/www/html/telemedics -type f -exec chmod 644 {} \;
  ```

- [ ] **Uploads Directory Writable**
  ```bash
  chmod 775 /var/www/html/telemedics/uploads
  ```

- [ ] **Config File Not Executable**
  ```bash
  chmod 600 /var/www/html/telemedics/config.php
  ```

### 5. Web Server Configuration

**Apache (.htaccess)**
```apache
# Remove directory listing
<FilesMatch "^\.">
    Order allow,deny
    Deny from all
</FilesMatch>

# Block sensitive files
<FilesMatch "\.(env|config|sql|log)$">
    Order allow,deny
    Deny from all
</FilesMatch>

# Enable mod_rewrite for clean URLs
<IfModule mod_rewrite.c>
    RewriteEngine on
    RewriteBase /telemedics/
    RewriteRule ^index\.html$ - [L]
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    # RewriteRule . index.php [L]
</IfModule>

# Set charset
AddCharset UTF-8 .html .php .js .css
```

**Nginx Configuration**
```nginx
server {
    listen 443 ssl http2;
    server_name telemedics.com www.telemedics.com;

    ssl_certificate /etc/ssl/certs/your_cert.crt;
    ssl_certificate_key /etc/ssl/private/your_key.key;

    # Security headers
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "DENY" always;
    add_header X-XSS-Protection "1; mode=block" always;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

    # Deny access to sensitive files
    location ~ /\. { 
        deny all; 
    }
    location ~ \.(env|sql|log|config)$ { 
        deny all; 
    }

    # PHP configuration
    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}

# Redirect HTTP to HTTPS
server {
    listen 80;
    server_name telemedics.com www.telemedics.com;
    return 301 https://$server_name$request_uri;
}
```

### 6. SSL/HTTPS

- [ ] **Install SSL Certificate**
  ```bash
  # Using Certbot with Let's Encrypt
  sudo certbot certonly --webroot -w /var/www/html/telemedics -d telemedics.com -d www.telemedics.com
  ```

- [ ] **Verify SSL Configuration**
  ```bash
  openssl s_client -connect telemedics.com:443
  ```

- [ ] **Test SSL Grade**
  - Visit: https://www.ssllabs.com/ssltest/

- [ ] **Enable HSTS**
  - Already set in config.php: `Strict-Transport-Security: max-age=31536000`

- [ ] **Force HTTPS Redirect**
  - Redirect all HTTP requests to HTTPS
  - Update $APP_URL to use https://

### 7. PHP Configuration

- [ ] **Update php.ini for Production**
  ```ini
  # Security settings
  expose_php = Off
  display_errors = Off
  log_errors = On
  error_log = /var/log/php_errors.log
  
  # Performance
  memory_limit = 256M
  max_execution_time = 60
  max_input_time = 60
  file_uploads = On
  upload_max_filesize = 10M
  post_max_size = 10M
  
  # Session security
  session.sid_length = 32
  session.sid_bits_per_character = 6
  session.use_only_cookies = 1
  session.cookie_httponly = 1
  session.cookie_secure = 1
  session.cookie_samesite = Strict
  ```

- [ ] **Disable Dangerous Functions**
  ```ini
  disable_functions = system,exec,shell_exec,passthru,proc_open,proc_close,popen,parse_ini_file,show_source
  ```

- [ ] **Verify PHP Version**
  - Minimum: PHP 7.4
  - Recommended: PHP 8.0+
  - Command: `php -v`

### 8. Cron Jobs Setup

- [ ] **Email Queue Processor**
  ```bash
  # Every 5 minutes
  */5 * * * * /usr/bin/php /var/www/html/telemedics/process_email_queue.php >> /var/log/telemedics_email.log 2>&1
  ```

- [ ] **Appointment Reminders**
  ```bash
  # Every hour at minute 0
  0 * * * * /usr/bin/php /var/www/html/telemedics/process_appointment_reminders.php >> /var/log/telemedics_reminders.log 2>&1
  ```

- [ ] **Database Backup**
  ```bash
  # Daily at 2 AM
  0 2 * * * mysqldump -u telemedics_user -p'password' telemedics_db | gzip > /var/backups/telemedics_$(date +\%Y\%m\%d).sql.gz
  ```

- [ ] **Clean Old Sessions**
  ```bash
  # Daily at 3 AM
  0 3 * * * mysql -u telemedics_user -p'password' telemedics_db -e "DELETE FROM sessions WHERE expires_at < NOW();"
  ```

- [ ] **Clean Old Logs**
  ```bash
  # Weekly, keep 30 days
  0 4 * * 0 find /var/log/telemedics* -mtime +30 -delete
  ```

### 9. Monitoring & Logging

- [ ] **Error Logging**
  ```bash
  # Create log directory
  mkdir -p /var/log/telemedics
  chmod 755 /var/log/telemedics
  
  # Update config.php
  define('ERROR_LOG_PATH', '/var/log/telemedics/php_errors.log');
  ```

- [ ] **Application Logging**
  ```php
  // Log important events
  error_log("Critical: " . $message, 3, "/var/log/telemedics/app.log");
  ```

- [ ] **Setup Log Rotation**
  ```bash
  # Create /etc/logrotate.d/telemedics
  /var/log/telemedics/*.log {
      daily
      rotate 30
      compress
      delaycompress
      notifempty
      create 0640 www-data www-data
      sharedscripts
      postrotate
          systemctl reload php-fpm > /dev/null 2>&1 || true
      endscript
  }
  ```

- [ ] **Monitor System Resources**
  - [ ] Disk space monitoring
  - [ ] Memory usage alerts
  - [ ] Database performance monitoring
  - [ ] API response time logging

### 10. Backup & Disaster Recovery

- [ ] **Full Database Backup**
  ```bash
  mysqldump -u telemedics_user -p telemedics_db > /backups/telemedics_full.sql
  ```

- [ ] **Backup Upload Directory**
  ```bash
  tar -czf /backups/uploads_$(date +%Y%m%d).tar.gz /var/www/html/telemedics/uploads/
  ```

- [ ] **Backup Configuration**
  ```bash
  cp /var/www/html/telemedics/config.php /backups/config_$(date +%Y%m%d).php
  ```

- [ ] **Test Restoration**
  - Actually restore a backup to verify it works
  - Document restoration procedure

- [ ] **Backup Storage**
  - [ ] Local backups: /backups/ directory
  - [ ] Remote backups: Cloud storage (AWS S3, Google Cloud, etc.)
  - [ ] Keep 30+ days of backups
  - [ ] Test restore at least monthly

### 11. DNS & Domain Setup

- [ ] **DNS Records**
  ```
  A Record: telemedics.com -> xx.xx.xx.xx
  CNAME: www.telemedics.com -> telemedics.com
  MX Record: mail.telemedics.com -> yy.yy.yy.yy
  SPF: v=spf1 mx include:sendgrid.net ~all
  DKIM: DNS record from mail provider
  DMARC: v=DMARC1; p=reject; rua=mailto:admin@telemedics.com
  ```

- [ ] **Verify DNS Propagation**
  ```bash
  nslookup telemedics.com
  dig telemedics.com +short
  ```

### 12. Final Pre-Launch Tests

- [ ] **Test User Registration**
  - Create new user account
  - Verify confirmation email received
  - Login with new account

- [ ] **Test Core Workflows**
  - Patient books appointment
  - Doctor views appointments
  - Medical record upload
  - Prescription upload

- [ ] **Load Testing**
  ```bash
  ab -n 100 -c 10 https://telemedics.com/index.php
  ```

- [ ] **Security Scanning**
  - [ ] Run OWASP ZAP scan
  - [ ] Check for SQL injection vulnerabilities
  - [ ] Verify CSRF protection
  - [ ] Test XSS prevention

- [ ] **Performance Baseline**
  - Homepage load time: < 2 seconds
  - API response time: < 500ms
  - Database query time: < 100ms

---

## Deployment Steps

### Production Deployment

1. **Pre-Deployment Checklist**
   ```bash
   # Run security check
   ./deploy/security_check.sh
   ```

2. **Deploy Code**
   ```bash
   cd /var/www/html
   git clone https://github.com/yourorg/telemedics.git
   cd telemedics
   git checkout production
   ```

3. **Setup Configuration**
   ```bash
   cp .env.example .env
   # Edit .env with production values
   chmod 600 .env
   ```

4. **Install Dependencies**
   ```bash
   # If using Composer
   composer install --no-dev --optimize-autoloader
   ```

5. **Create Database**
   ```bash
   mysql -u telemedics_user -p telemedics_db < DATABASE_INIT_WITH_SAMPLES.sql
   mysql -u telemedics_user -p telemedics_db < DATABASE_MIGRATION.sql
   ```

6. **Set Permissions**
   ```bash
   sudo chown -R www-data:www-data /var/www/html/telemedics
   chmod -R 755 /var/www/html/telemedics
   chmod 600 /var/www/html/telemedics/.env
   chmod 775 /var/www/html/telemedics/uploads
   ```

7. **Setup SSL**
   ```bash
   sudo certbot certonly --webroot -w /var/www/html/telemedics \
     -d telemedics.com -d www.telemedics.com
   ```

8. **Configure Web Server**
   ```bash
   # Apache
   sudo a2enmod rewrite ssl
   sudo systemctl restart apache2
   
   # Nginx
   sudo systemctl restart nginx
   ```

9. **Setup Cron Jobs**
   ```bash
   crontab -e
   # Add all cron jobs from section 8
   ```

10. **Initialize Monitoring**
    ```bash
    # Setup log rotation
    sudo cp deploy/logrotate.conf /etc/logrotate.d/telemedics
    
    # Setup monitoring alerts
    # Use services like Datadog, New Relic, or Sentry
    ```

---

## Post-Deployment Monitoring

### Daily Checks

- [ ] Website is accessible (https://telemedics.com)
- [ ] Login functionality works
- [ ] No PHP errors in logs
- [ ] Database is responsive
- [ ] Email queue is processing
- [ ] Backups are running

### Weekly Checks

- [ ] Review security logs
- [ ] Check disk space usage
- [ ] Monitor email delivery rates
- [ ] API response times
- [ ] Database query performance
- [ ] Failed login attempts

### Monthly Checks

- [ ] Run security scans
- [ ] Audit user accounts
- [ ] Review audit logs
- [ ] Test backup restoration
- [ ] Security patches applied
- [ ] Performance review

---

## Rollback Procedure

If critical issues occur post-deployment:

1. **Stop New Deployments**
   ```bash
   # Hold git HEAD at known good version
   git revert HEAD
   ```

2. **Restore from Backup**
   ```bash
   # Restore database
   mysql -u telemedics_user -p telemedics_db < /backups/telemedics_full.sql
   
   # Restore uploads
   rm -rf /var/www/html/telemedics/uploads/*
   tar -xzf /backups/uploads_YYYYMMDD.tar.gz -C /
   ```

3. **Verify Service**
   ```bash
   # Check website
   curl -I https://telemedics.com
   
   # Check database
   mysql -u telemedics_user -p -e "SELECT COUNT(*) FROM users;"
   ```

4. **Alert Team**
   - Notify all stakeholders
   - Document what went wrong
   - Plan remediation

---

## Production Environment Variables

Create `.env` file with these values:

```env
# Database
DB_HOST=localhost
DB_USER=telemedics_user
DB_PASS=strongpassword123!@#
DB_NAME=telemedics_db

# Application
APP_NAME=TeleMedics
APP_URL=https://telemedics.com
APP_ENV=production
SECRET_KEY=generate-with-random-bytes

# Email
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USER=noreply@telemedics.com
MAIL_PASS=app-specific-password
MAIL_FROM_EMAIL=noreply@telemedics.com
MAIL_FROM_NAME=TeleMedics
SUPPORT_EMAIL=support@telemedics.com

# Security
SESSION_TIMEOUT=3600
MAX_FILE_SIZE=10485760

# API
JWT_SECRET=strong-jwt-secret-key
API_RATE_LIMIT=100
```

---

## Success Indicators

✅ Website fully operational
✅ All tests passing
✅ Zero PHP errors
✅ Email system functional
✅ Backups automated
✅ Logs properly configured
✅ SSL certificate valid
✅ All cron jobs running
✅ Monitoring alerts active
✅ Team trained on operations

