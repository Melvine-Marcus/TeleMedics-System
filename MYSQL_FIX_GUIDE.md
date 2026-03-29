# TeleMedics MySQL Fix Instructions

## ⚠️ Current Issue
MySQL crashed during permission changes. Need manual restart via XAMPP.

## 🔧 How to Fix (3 Steps)

### Step 1: Open XAMPP Control Panel
- Find XAMPP in system
- Open "xampp-control.exe" or launch from C:\xampp\xampp-control.exe

### Step 2: Restart MySQL
In XAMPP Control Panel:
1. Find "MySQL" or "MariaDB" row
2. Click red **"Stop"** button (if it shows Running)
3. Wait 3 seconds
4. Click green **"Start"** button
5. Wait 5 seconds - should show "Running" in green

### Step 3: Verify Connection
Open browser: `http://localhost/TeleMedics/setup_admin.php`

You should see the admin setup form.

---

## 💾 Alternative: Manual MySQL Restart

If XAMPP Control Panel doesn't work, use Command Prompt:

```cmd
:: In Administrator Command Prompt

:: Stop MySQL
net stop MySQL80

:: Wait 3 seconds
timeout /t 3

:: Start MySQL  
net start MySQL80
```

---

## ✅ Connection Settings (Fixed in config.php)

For **LOCAL DEVELOPMENT** (XAMPP):
```php
DB_HOST: localhost
DB_USER: root
DB_PASS: (empty)
DB_NAME: telemedics_db
```

This is now configured in your `config.php` file.

---

## 🎯 After MySQL Restarts

1. **Go to:** http://localhost/TeleMedics/setup_admin.php
2. **You'll see:** Admin setup form
3. **Click:** "Create Admin Account" button
4. **Then:** Try login at http://localhost/TeleMedics/login.php

---

## 📝 Troubleshooting

### "Can't connect to MySQL"
- XAMPP Control Panel → Start MySQL
- Wait 5 seconds
- Refresh browser

### "Access denied"  
- Check DB_USER in config.php is 'root'
- Check DB_PASS is empty (no password)

### Still having issues?
- Close XAMPP completely
- Restart XAMPP Control Panel
- Start all services in order: Apache, MySQL, then access system

---

## 🚀 Report Back When:
- MySQL shows "Running" (green) in XAMPP Control Panel
- You can see the setup form at setup_admin.php
- Admin account is created
- You can login successfully
