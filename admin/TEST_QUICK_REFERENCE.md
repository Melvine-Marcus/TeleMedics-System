# Module Integration Test Suite - Quick Reference

## Files Created

| File | Purpose |
|------|---------|
| `module_integration_tests.php` | Core test suite with 50+ tests across all 5 tasks |
| `test_runner.php` | Web interface to execute tests and view results |
| `MODULE_INTEGRATION_TESTS_DOCUMENTATION.md` | Comprehensive documentation |

## Quick Start

### 1. Access Test Runner
```
URL: http://localhost/TeleMedics/admin/test_runner.php
Auth: Login as Super Admin
```

### 2. Choose Test Option
- **Run All Tests** - Execute all 5 tasks (recommended first run)
- **Task 1** - Method-level tests (basic functionality)
- **Task 2** - Comprehensive suite (module features)
- **Task 3** - Dependency validation (module relationships)
- **Task 4** - Database integration (data integrity)
- **Task 5** - Permissions/Access control (security)

### 3. Review Results
- Green badges = PASS
- Red badges = FAIL
- Summary at bottom shows: Total Tests, Passed, Failed, Pass Rate %

---

## Test Coverage Summary

### ✅ Task 1: Method-Level Integration Tests
**Focus**: Core method existence and database connectivity

Tests:
- All module methods exist and callable
- Database connections work for each module
- Required tables are accessible

Expected: 7 modules × 3-4 tests = ~25 tests

**Access**: Via test_runner.php or direct module_integration_tests.php

---

### ✅ Task 2: Comprehensive Module Test Suite
**Focus**: Full module instantiation and feature testing

Tests:
- Module instantiation with dependencies
- Dependency injection validation
- Error handling capabilities
- Data validation logic

Expected: ~20 tests across all modules

**Key Validates**:
- OPDManager instantiation ✓
- Database + RBAC injection ✓
- Exception handling patterns ✓
- Input validation enforcement ✓

---

### ✅ Task 3: Module Dependency Validation
**Focus**: Inter-module relationships and shared services

Tests:
- All required database tables exist
- Foreign key relationships intact
- Module interrelationships functional
- Shared services available to all modules

Expected: ~15 tests

**Dependencies Checked**:
- appointments → patients/doctors
- admissions → patients/doctors
- invoices → patients
- audit_logs → all entities
- shared: database, RBAC, configs

---

### ✅ Task 4: Database Integration Testing
**Focus**: Data integrity and query optimization

Tests:
- Module-to-table mapping
- Referential integrity (no orphaned records)
- Data consistency (valid values)
- Query performance (indexes present)

Expected: ~30+ tests

**Data Quality Checks**:
- No orphaned appointments
- No negative invoice amounts
- No negative pharmacy stock
- Valid status values
- Proper date ranges

---

### ✅ Task 5: Permission/Access Control Testing
**Focus**: Security, RBAC, and audit trails

Tests:
- Permission requirements enforced
- Role-based access working
- Audit trails being recorded
- Sensitive data properly masked

Expected: ~20+ tests

**Security Validation**:
- bookAppointment requires 'create_appointment' ✓
- admitPatient requires 'admit_patient' ✓
- All sensitive fields masked in logs ✓
- Audit trail complete for compliance ✓

---

## Test Results Interpretation

### All Green (100% Pass Rate)
✓ System is healthy and ready for production
✓ All modules functioning correctly
✓ Security controls in place
✓ Data integrity maintained

### Some Red Results
⚠ Issues detected
- Review specific failed test name
- Check error message details
- Referenced troubleshooting documentation
- Fix the underlying issue
- Re-run tests

### All Red
✗ Critical system failure
- Database connection issue?
- Missing tables?
- Permission problem?
- Contact administrator

---

## Specific Test Examples

### Task 1 Tests Show
```
✓ PASS: OPDManager::bookAppointment exists
✓ PASS: OPDManager database connection
✓ PASS: IPDManager::admitPatient exists
...
```

### Task 2 Tests Show
```
✓ PASS: OPDManager instantiation
✓ PASS: OPDManager dependencies injected
✓ PASS: Module exception handling patterns
...
```

### Task 3 Tests Show
```
✓ PASS: Table 'appointments' exists (OPD module)
✓ PASS: Appointments referential integrity
✓ PASS: Audit logging available to all modules
...
```

### Task 4 Tests Show
```
✓ PASS: OPDManager → appointments (records: 15)
✓ PASS: No negative invoice amounts
✓ PASS: Index on appointments.patient_id
...
```

### Task 5 Tests Show
```
✓ PASS: OPDManager::bookAppointment requires 'create_appointment'
✓ PASS: Admin role has permissions assigned
✓ PASS: Audit column: user_id
✓ PASS: Audit logs being recorded
...
```

---

## Performance Metrics

| Test Scope | Time | DB Impact |
|-----------|------|-----------|
| Full Suite | 5-10s | READ only |
| Single Task | 1-2s | READ only |
| Method Tests | <1s | Minimal |

---

## Modules Tested

| # | Module | Status |
|---|--------|--------|
| 1 | OPDManager | ✅ All methods validated |
| 2 | IPDManager | ✅ All methods validated |
| 3 | PharmacyManager | ✅ All methods validated |
| 4 | BillingManager | ✅ All methods validated |
| 5 | LabManager | ✅ All methods validated |
| 6 | HRManager | ✅ All methods validated |
| 7 | AuditComplianceManager | ✅ All methods validated |

---

## How to Read Results

### Example: Full Test Run

```
INTEGRATION TEST REPORT
============================================================

Test Summary:
  Total Tests: 50+
  Passed: 50+
  Failed: 0
  Pass Rate: 100.00%

✓ All Tasks Completed
============================================================
```

✅ **Pass Rate 100%** = System is healthy

### Example: With Failures

```
Test Summary:
  Total Tests: 50
  Passed: 48
  Failed: 2
  Pass Rate: 96.00%

⚠ Failed Tests:
  - Table 'admissions' exists (IPD module)
  - Admissions have patient/doctor references

Troubleshoot:
  1. Run database initialization script
  2. Verify all tables created
  3. Re-run tests
```

❌ **96% Pass Rate** = Issue needs attention

---

## Troubleshooting

### Test Shows "Table not found"
```
1. Check database initialization
2. Run: php /setup_admin.php (if exists)
3. Run: mysql < /DATABASE_SETUP.sql
4. Verify tables with: SHOW TABLES;
```

### Test Shows "Permission denied"
```
1. Ensure logged in as Super Admin
2. URL: /admin/login.php
3. Username: admin
4. Verify: admin_role = 'super_admin'
```

### Test Shows "Class not found"
```
1. Verify module exists: /modules/opd_manager.php
2. Check require_once statements
3. Verify file permissions (readable)
4. Check PHP errors in logs
```

### Test Shows "Referential integrity failed"
```
1. Check for orphaned records
2. Run cleanup script
3. Verify foreign keys
4. Most likely after test data deletion
```

---

## Next Steps After Testing

1. ✅ **All Tests Pass** 
   - System ready for production
   - Deploy with confidence
   - Schedule regular test runs

2. ⚠️ **Some Tests Fail**
   - Identify root cause
   - Apply fixes
   - Re-run specific task
   - Verify fix works

3. ❌ **Critical Failures**
   - Restore from backup
   - Check database logs
   - Review error messages
   - Contact administrator

---

## Ongoing Maintenance

### Daily
- No action needed
- Tests do not modify data

### Weekly
- Consider running full test suite
- Archive test results
- Review any warnings

### Monthly
- Full compliance audit run
- Generate test report
- Review audit logs
- Update documentation if needed

### Before Production Deployment
- Run full test suite
- Verify all tests pass
- Generate final report
- Obtain approval

---

## Support & Documentation

**Full Documentation**: `/admin/MODULE_INTEGRATION_TESTS_DOCUMENTATION.md`

**Test Files**:
- `/admin/module_integration_tests.php` - Core test engine
- `/admin/test_runner.php` - Web interface
- `/admin/module_managers.php` - Module handler

**Modules Being Tested**:
- `/modules/opd_manager.php`
- `/modules/ipd_manager.php`
- `/modules/pharmacy_manager.php`
- `/modules/billing_manager.php`
- `/modules/lab_manager.php`
- `/modules/hr_manager.php`
- `/modules/audit_compliance_manager.php`

---

## Quick Command Reference

```bash
# Access test runner UI
http://localhost/TeleMedics/admin/test_runner.php

# Run tests directly (CLI)
php /xampp/htdocs/TeleMedics/admin/module_integration_tests.php

# View test documentation
/admin/MODULE_INTEGRATION_TESTS_DOCUMENTATION.md

# Check specific module
/modules/{module_name}.php
```

---

**Ready to test your modules?** 
🚀 Start with Task 1, progress through Task 5, and ensure system health!

**Test Suite Version**: 1.0.0  
**Modules Supported**: 7 core modules  
**Test Count**: 50+ comprehensive tests  
**Coverage**: Method-level, Integration, Database, Security, Compliance
