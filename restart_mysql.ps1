#!/usr/bin/env powershell

# TeleMedics MySQL Emergency Restart
# This script safely restarts MySQL and recovers from crashes

Write-Host "========================================" -ForegroundColor Cyan
Write-Host "TeleMedics - MySQL Emergency Restart" -ForegroundColor Cyan  
Write-Host "========================================" -ForegroundColor Cyan
Write-Host ""

Write-Host "Step 1: Stopping MySQL processes..." -ForegroundColor Yellow
# Kill any lingering MySQL processes
Get-Process | Where-Object { $_.ProcessName -like "*mysqld*" -or $_.ProcessName -like "*MySQL*" } | ForEach-Object {
    Write-Host "  Stopping: $($_.ProcessName) (PID: $($_.Id))"
    Stop-Process -Id $_.Id -Force -ErrorAction SilentlyContinue
}

Start-Sleep -Seconds 2

Write-Host "Step 2: Clearing MySQL temp files..." -ForegroundColor Yellow
Remove-Item -Path "C:\xampp\mysql\data\ib_logfile*" -Force -ErrorAction SilentlyContinue
Write-Host "  Cleaned temp files"

Write-Host "Step 3: Starting MySQL..." -ForegroundColor Yellow
Start-Sleep -Seconds 1

# Try to start MySQL manually
& "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini" &

Write-Host "  Waiting for MySQL to start..." 
Start-Sleep -Seconds 5

Write-Host "Step 4: Testing connection..." -ForegroundColor Yellow
$testResult = & "C:\xampp\mysql\bin\mysql.exe" -u root --connect-timeout=5 -e "SELECT 1;" 2>&1

if ($LASTEXITCODE -eq 0) {
    Write-Host "✅ MySQL is online!" -ForegroundColor Green
} else {
    Write-Host "❌ MySQL failed to start" -ForegroundColor Red
    Write-Host "Error: $testResult"
    Write-Host ""
    Write-Host "🔧 Manual Fix Required:" -ForegroundColor Yellow
    Write-Host "  1. Open XAMPP Control Panel"
    Write-Host "  2. Stop all services"
    Write-Host "  3. Start MySQL/MariaDB"
    Write-Host "  4. Then run setup_admin.php"
    exit 1
}

Write-Host "Step 5: Testing database access..." -ForegroundColor Yellow
& "C:\xampp\mysql\bin\mysql.exe" -u root -e "USE telemedics_db; SELECT COUNT(*) as tables FROM information_schema.TABLES;" 2>&1 | Out-Null

if ($LASTEXITCODE -eq 0) {
    Write-Host "✅ Database accessible!" -ForegroundColor Green
} else {
    Write-Host "❌ Database not accessible" -ForegroundColor Red
    exit 1
}

Write-Host ""
Write-Host "========================================" -ForegroundColor Green
Write-Host "✅ MySQL Recovery Complete!" -ForegroundColor Green
Write-Host "========================================" -ForegroundColor Green
Write-Host ""
Write-Host "You can now access:"
Write-Host "  🌐 http://localhost/TeleMedics/setup_admin.php"
Write-Host ""

# Optional: Open browser
$response = Read-Host "Open setup page in browser? (y/n)"
if ($response -eq 'y') {
    Start-Process "http://localhost/TeleMedics/setup_admin.php"
}
