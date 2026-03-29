# TeleMedics Admin Permissions & Module Management

## 🔐 Role-Based Access Control (RBAC)

### Current Admin Role Hierarchy

**1. Super Admin (super_admin)**
- ✅ **Express rights to entire system**
- Full access to all administrative functions
- Can create, edit, delete admin accounts
- Can manage all module handlers/managers
- Can access all clinical modules
- Can view all audit logs and system reports
- Cannot be deleted by other admins
- Unrestricted access to all features

**2. Admin (admin)**
- Limited administrative functions
- Cannot create or manage other admin accounts
- Can view and manage users/staff
- Can manage clinical workflows
- Can generate reports

**3. Moderator (moderator)**
- Read-only access to most features
- Limited content moderation
- Cannot modify system settings

---

## 📋 Module Managers (Backend Handlers)

### Only Super Admin Can:
- ✅ Access and configure module managers
- ✅ Initialize new handlers
- ✅ Modify handler business logic
- ✅ Update module configurations

### Module Managers Available:

| Module | Handler File | Purpose |
|--------|-------------|---------|
| **OPD** | `opd_manager.php` | Outpatient Department management |
| **IPD** | `ipd_manager.php` | Inpatient Department management |
| **Pharmacy** | `pharmacy_manager.php` | Medication inventory & dispensing |
| **Billing** | `billing_manager.php` | Invoicing & payment processing |
| **Lab** | `lab_manager.php` | Lab tests & results |
| **HR** | `hr_manager.php` | Staff & scheduling |
| **Audit/Compliance** | `audit_compliance_manager.php` | Compliance tracking |

---

## 🔒 Permission Enforcement

### Admin Creation & Management
**File:** `admin/manage_admins.php`
```php
// Only super_admin can access this page
if ($_SESSION['admin_role'] !== 'super_admin') {
    header("Location: dashboard.php");
    die("You do not have permission to access this page.");
}
```

### Module Handler Access
**File:** `modules/*.php`
```php
// Module managers are restricted to admin session users
if (!isset($_SESSION['admin_id'])) {
    header("Location: ../login.php");
    exit();
}
```

---

## 🧪 Admin Testing Links

### Admin Panel Access

| Feature | URL | Required Role |
|---------|-----|----------------|
| **Admin Dashboard** | `http://localhost/TeleMedics/admin/dashboard.php` | Any admin |
| **Manage Admins** | `http://localhost/TeleMedics/admin/manage_admins.php` | Super Admin ⭐ |
| **Activity Logs** | `http://localhost/TeleMedics/admin/activity_logs.php` | Any admin |
| **Edit Admin Profile** | `http://localhost/TeleMedics/admin/edit_admin.php` | Any admin |
| **Admin Login** | `http://localhost/TeleMedics/admin/login.php` | Public |

### Module Manager Testing Links (Admin-Only Access)

| Module | Handler URL | Test Function |
|--------|-----------|-------------|
| **OPD Manager** | `http://localhost/TeleMedics/modules/opd_manager.php` | Test appointment scheduling, consultations, follow-ups |
| **IPD Manager** | `http://localhost/TeleMedics/modules/ipd_manager.php` | Test admissions, bed management, discharges |
| **Pharmacy Manager** | `http://localhost/TeleMedics/modules/pharmacy_manager.php` | Test prescription dispensing, inventory |
| **Billing Manager** | `http://localhost/TeleMedics/modules/billing_manager.php` | Test invoicing, payments, refunds |
| **Lab Manager** | `http://localhost/TeleMedics/modules/lab_manager.php` | Test lab orders, specimen tracking, results |
| **HR Manager** | `http://localhost/TeleMedics/modules/hr_manager.php` | Test staff management, scheduling |
| **Audit/Compliance** | `http://localhost/TeleMedics/modules/audit_compliance_manager.php` | Test audit logging, compliance reports |

---

## 📝 Current Test Admin Account

**Login Details:**
- **URL:** `http://localhost/TeleMedics/admin/login.php`
- **Username:** admin
- **Password:** Admin123!@
- **Role:** Super Admin
- **Email:** admin@telemedics.local

---

## ✅ Verification Flow

### Super Admin Testing Steps:
1. Login to: `http://localhost/TeleMedics/admin/login.php`
2. Access Dashboard: `http://localhost/TeleMedics/admin/dashboard.php`
3. Test Admin Management: `http://localhost/TeleMedics/admin/manage_admins.php`
   - **Expected:** Can create new admin accounts
4. Test Module Handlers: Access any module file directly
   - **Expected:** Full access to all module functions
5. View Activity Logs: `http://localhost/TeleMedics/admin/activity_logs.php`
   - **Expected:** All admin actions logged and visible

### Non-Super Admin Testing Steps:
1. Create secondary admin via: `http://localhost/TeleMedics/admin/manage_admins.php`
2. Login with secondary admin account
3. Try to access: `http://localhost/TeleMedics/admin/manage_admins.php`
   - **Expected:** Access denied message
4. Access Dashboard: `http://localhost/TeleMedics/admin/dashboard.php`
   - **Expected:** Can view but limited features

---

## 🔓 Access Control Implementation

### Database Tables Involved:
- **admins** - Admin user accounts (16 columns)
- **admin_logs** - Audit trail of admin actions (14 columns)
- **users** - All system users (includes admin synced users)

### Session Control:
- `$_SESSION['admin_id']` - Admin record ID
- `$_SESSION['admin_role']` - Role: super_admin | admin | moderator
- `$_SESSION['admin_email']` - Admin email
- `$_SESSION['admin_name']` - Admin full name

### Key Security Features:
✅ Super Admin has express rights to entire system  
✅ Only Super Admin can create/manage other admins  
✅ Only authenticated admins can access module handlers  
✅ All admin actions are logged with IP address & user agent  
✅ Password hashing with bcrypt (cost 12)  
✅ Session validation with IP/User-Agent checking  

---

## 📊 Quick Reference

**Who can create module managers/handlers?**
→ **Super Admin ONLY**

**Who can create new admin accounts?**
→ **Super Admin ONLY**

**Who can access all modules?**
→ **Any authenticated admin** (but module managers controlled by super_admin)

**Who has express rights to entire system?**
→ **Super Admin ONLY**
