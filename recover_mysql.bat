@echo off
REM TeleMedics MySQL Recovery Script
REM This script restarts MySQL and fixes permission issues

echo ========================================
echo TeleMedics - MySQL Recovery & Fix
echo ========================================
echo.

echo Step 1: Stopping any existing MySQL processes...
taskkill /IM mysqld.exe /F 2>nul
timeout /t 2

echo.
echo Step 2: Starting MySQL service...
net start MySQL80 2>nul
if errorlevel 1 (
    echo Trying alternate service name...
    net start MariaDB 2>nul
)

timeout /t 5

echo.
echo Step 3: Testing connection...
C:\xampp\mysql\bin\mysql.exe -u root -e "SELECT 1;" >nul 2>&1
if errorlevel 1 (
    echo ERROR: MySQL failed to start. Try manual XAMPP restart.
    goto end
)

echo MySQL started successfully!

echo.
echo Step 4: Verifying database...
C:\xampp\mysql\bin\mysql.exe -u root -e "USE telemedics_db; SELECT COUNT(*) as tables FROM information_schema.TABLES;" >nul 2>&1
if errorlevel 1 (
    echo ERROR: Cannot access telemedics_db
    goto end
)

echo Database accessible!

echo.
echo Step 5: Setting permissions for telemedics_user...
C:\xampp\mysql\bin\mysql.exe -u root -e "GRANT ALL PRIVILEGES ON telemedics_db.* TO 'telemedics_user'@'localhost' IDENTIFIED BY 'Telemedics2024'; FLUSH PRIVILEGES;" >nul 2>&1

echo.
echo ========================================
echo ✅ Recovery Complete!
echo ========================================
echo.
echo For local development, use root user:
echo   DB_USER: root
echo   DB_PASS: (empty)
echo.
echo You can now access:
echo   http://localhost/TeleMedics/setup_admin.php
echo.
:end
pause
