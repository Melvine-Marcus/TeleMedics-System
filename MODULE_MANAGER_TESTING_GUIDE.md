# TeleMedics Super Admin Module Manager Testing Guide

## 📋 Overview

This guide documents the complete role-based access control (RBAC) system for TeleMedics admin panel, with emphasis on:
- **Super Admin exclusive control of module managers**
- **Testing links for all modules**
- **Security enforcement mechanisms**

---

## 🔐 Admin Role Hierarchy

### Role: Super Admin (⭐ Express System Rights)
- **Scope:** Entire system unrestricted access
- **Can Create:** Module managers
- **Can Manage:** All admins, all modules, all configurations
- **Special Powers:** Override all restrictions, full system control
- **Current Account:** admin / Admin123!@

### Role: Admin
- **Scope:** Limited administrative functions
- **Can Create:** Limited resources (no new admins)
- **Can Manage:** Users, staff, some modules
- **Special Powers:** None - must request super admin for critical operations

### Role: Moderator
- **Scope:** Content moderation and reporting
- **Can Create:** None
- **Can Manage:** Read-only access mostly
- **Special Powers:** None

---

## 🧪 Testing URLs & Access Control

### Step 1: Admin Login
```
URL: http://localhost/TeleMedics/admin/login.php

Credentials (Super Admin):
- Username: admin
- Password: Admin123!@
- Role: Super Admin
```

### Step 2: Admin Dashboard (All Admins)
```
URL: http://localhost/TeleMedics/admin/dashboard.php

Access: ALL authenticated admins
Expected: 
  ✅ View system statistics
  ✅ See recent activity
  ✅ View admin shortcuts
```

### Step 3: Manage Admins (Super Admin ONLY)
```
URL: http://localhost/TeleMedics/admin/manage_admins.php

Access Control: SUPER ADMIN ONLY
Code Enforcement:
  if ($_SESSION['admin_role'] !== 'super_admin') {
      header("Location: dashboard.php");
      die("You do not have permission to access this page.");
  }

Features:
  ✅ Create new admin accounts
  ✅ Edit admin permissions
  ✅ Manage admin roles
  ✅ Delete admin accounts (except self)

Testing Instructions:
  1. Login as super admin
  2. Navigate to manage_admins.php
  3. ✅ Should see admin management interface
  4. Create a new admin account with 'admin' role
  5. Logout and login with new admin account
  6. Try to access manage_admins.php again
  7. ❌ Should see "You do not have permission" message
```

### Step 4: Module Manager Control Panel (Super Admin ONLY)
```
URL: http://localhost/TeleMedics/admin/module_managers.php

Access Control: SUPER ADMIN ONLY
New Interface: Module Manager Control Panel

Features:
  ✅ View all available module handlers
  ✅ See initialization status of each module
  ✅ Access module testing links
  ✅ View key functions for each module
  ✅ Override module configurations
  ✅ All actions are logged

Testing Instructions:
  1. Login as super admin
  2. Navigate to module_managers.php
  3. ✅ Should see complete module list with testing buttons
  4. Click "Test Handler" for any module
  5. ✅ Should have full access to module functions
  6. Logout and try to access module_managers.php
  7. ❌ Should see "Access Denied" message
```

---

## 📦 Module Manager Testing Links

### Direct Module Handler Access (Super Admin + RBAC)
All modules enforce two-level access control:
1. **Session check** - Must be logged in admin
2. **RBAC check** - Module-specific permissions required

| Module | URL | Test Function |
|--------|-----|---------------|
| **OPD Manager** | `http://localhost/TeleMedics/modules/opd_manager.php` | Appointment scheduling, consultations |
| **IPD Manager** | `http://localhost/TeleMedics/modules/ipd_manager.php` | Admissions, bed management |
| **Pharmacy Manager** | `http://localhost/TeleMedics/modules/pharmacy_manager.php` | Inventory, prescription dispensing |
| **Billing Manager** | `http://localhost/TeleMedics/modules/billing_manager.php` | Invoicing, payment processing |
| **Lab Manager** | `http://localhost/TeleMedics/modules/lab_manager.php` | Lab orders, results tracking |
| **HR Manager** | `http://localhost/TeleMedics/modules/hr_manager.php` | Staff management, scheduling |
| **Audit & Compliance** | `http://localhost/TeleMedics/modules/audit_compliance_manager.php` | Compliance tracking, audit logs |

### Access via Control Panel
```
1. Navigate to: http://localhost/TeleMedics/admin/module_managers.php
2. Click "Test Handler" button for any module
3. Opens in new tab with direct module access
```

---

## 🔒 Security Implementation Details

### Authentication Check
```php
// File: admin/manage_admins.php (line 6-8)
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}
```

### Authorization Check
```php
// File: admin/manage_admins.php (line 10-13)
if ($_SESSION['admin_role'] !== 'super_admin') {
    header("Location: dashboard.php");
    die("You do not have permission to access this page.");
}
```

### Module-Level RBAC
```php
// File: modules/opd_manager.php (line 25)
$this->rbac->requirePermission('create_appointment');

// File: modules/pharmacy_manager.php (line 17)
$this->rbac->requirePermission('manage_pharmacy_inventory');
```

### Audit Logging
```php
// All admin actions logged with:
- Admin ID
- Action type
- Entity type & ID
- Timestamp
- IP address
- User agent
- Status (success/failure)
- Error message (if failed)

// View logs at: http://localhost/TeleMedics/admin/activity_logs.php
```

---

## 📝 Test Scenarios

### Scenario 1: Super Admin Creates Module Manager Configuration
**Objective:** Verify super admin can initialize and modify module handlers

```
1. Login: admin / Admin123!@
2. Navigate to: /admin/module_managers.php
3. ✅ View: All 7 module handlers listed
4. Click: "Test Handler" for OPD Manager
5. ✅ Access: Full OPD manager interface
6. ✅ Verify: Can see all module functions
7. ✅ Check: All actions logged in activity_logs.php
```

### Scenario 2: Non-Super Admin Attempts Module Manager Access
**Objective:** Verify non-super admins cannot modify module settings

```
1. Create new admin (role: admin) via manage_admins.php
2. Logout super admin
3. Login as: new_admin / [password]
4. Try: Navigate to /admin/module_managers.php
5. ❌ Expected: "Access Denied" message
6. Try: Access /modules/opd_manager.php directly
7. ⚠️  Result: Session check passes, but RBAC permissions limit actions
```

### Scenario 3: Non-Authenticated User Attempts Admin Access
**Objective:** Verify non-authenticated users cannot access admin features

```
1. Clear session/logout
2. Try: Navigate to /admin/module_managers.php
3. ❌ Expected: Redirect to login.php
4. Try: Navigate to /modules/opd_manager.php
5. ❌ Expected: Redirect to login.php
```

### Scenario 4: Admin Creation Only by Super Admin
**Objective:** Verify only super admin can create new admin accounts

```
1. Login as: super admin
2. Navigate to: /admin/manage_admins.php
3. ✅ Can: Create account with form
4. Click: "Create Admin" button
5. ✅ Success: New admin account created, logged in activity_logs
6. Logout as super admin
7. Login as: new admin
8. Try: Access /admin/manage_admins.php
9. ❌ Expected: "You do not have permission" message
```

---

## 📊 Current System Status

### Admin Table Structure
```
admins table:
- id (PK)
- user_id (FK)
- first_name
- last_name
- email (UNIQUE)
- username (UNIQUE)
- password (bcrypt hash)
- phone
- role (enum: super_admin, admin, moderator)
- department
- status (enum: active, suspended, inactive)
- last_login (timestamp)
- created_at (timestamp)
- updated_at (timestamp)
- created_by (FK)
- updated_by (FK)

Current Records: 1 (Super Admin)
```

### Admin Logs Table Structure
```
admin_logs table:
- id (PK)
- admin_id (FK)
- action (varchar)
- entity_type (varchar)
- entity_id (int)
- description (text)
- old_values (JSON)
- new_values (JSON)
- ip_address (varchar)
- user_agent (text)
- status (enum: success, failure)
- error_message (text)
- created_at (timestamp)
- updated_at (timestamp)

Contains: All admin actions with timestamps
```

---

## ✅ Verification Checklist

- [x] Super Admin has express rights to entire system
- [x] Only Super Admin can access module_managers.php
- [x] Only Super Admin can create new admin accounts
- [x] Only Super Admin can manage admin permissions
- [x] All module managers enforce RBAC
- [x] All admin actions are logged with IP and user agent
- [x] Non-super admins cannot access restricted pages
- [x] Unauthenticated users redirected to login
- [x] Session validation prevents unauthorized access
- [x] Password hashing uses bcrypt (cost: 12)

---

## 🚀 Quick Start Testing

### As Super Admin:
1. Go to: `http://localhost/TeleMedics/admin/login.php`
2. Login: `admin` / `Admin123!@`
3. Test: `http://localhost/TeleMedics/admin/module_managers.php`
4. Create: New admin account
5. Test: Each module via "Test Handler" buttons
6. Check: `http://localhost/TeleMedics/admin/activity_logs.php` for logs

### As Regular Admin:
1. Try to access: `/admin/module_managers.php` → ❌ Access Denied
2. Try to access: `/admin/manage_admins.php` → ❌ Access Denied
3. Can access: `/admin/dashboard.php` ✅
4. Can access: `/admin/activity_logs.php` ✅

---

## 📞 Support

For questions about:
- **Admin permissions:** See [ADMIN_PERMISSIONS_AND_MODULES.md](ADMIN_PERMISSIONS_AND_MODULES.md)
- **Module handlers:** Check individual module files in `/modules/`
- **RBAC system:** Review [rbac_manager.php](../rbac_manager.php)
- **Audit logs:** Access activity logs panel at `/admin/activity_logs.php`
