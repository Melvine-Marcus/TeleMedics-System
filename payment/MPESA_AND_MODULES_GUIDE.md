# Module Manager Assignment & M-Pesa Integration Guide

## 📋 Table of Contents

1. [Module Manager System](#module-manager-system)
2. [M-Pesa Payment Integration](#mpesa-payment-integration)
3. [Setup & Installation](#setup--installation)
4. [Configuration](#configuration)
5. [Testing](#testing)
6. [Troubleshooting](#troubleshooting)

---

## Module Manager System

### Overview

The Module Manager system allows the super admin to assign specific modules to admin users. Currently, the default super admin is assigned to all modules.

### Module Manager Assignment

**Assigned Modules (Default):**
- ✅ OPD Manager (Outpatient Department)
- ✅ IPD Manager (Inpatient Department)
- ✅ Pharmacy Manager (Medication Inventory)
- ✅ Billing Manager (Invoicing & Payments)
- ✅ Lab Manager (Laboratory Services)
- ✅ HR Manager (Staff Management)
- ✅ Audit & Compliance Manager (Compliance Tracking)

### Database Schema

```sql
-- Table: module_managers
CREATE TABLE module_managers (
    manager_id INT PRIMARY KEY AUTO_INCREMENT,
    module_name VARCHAR(100) NOT NULL,  -- e.g., "OPD Manager"
    module_file VARCHAR(100) NOT NULL,  -- e.g., "opd_manager.php"
    admin_id INT NOT NULL,              -- Admin managing this module
    assigned_by INT,                    -- Who made the assignment
    permissions JSON,                   -- Specific permissions
    status ENUM('active', 'inactive', 'suspended'),
    assigned_date DATETIME,
    notes TEXT
);
```

### Accessing Module Manager

**URL:** `http://domain/TeleMedics/admin/module_managers.php`

**Requirements:**
- Super Admin access only
- Must be logged in

**Features:**
- View all available modules
- See which admin manages each module
- Assign modules to different admins
- Track assignment history
- View module status

### How to Reassign a Module

```php
// Example: Reassign OPD Manager to different admin
UPDATE module_managers
SET admin_id = 2,           -- New admin ID
    assigned_by = 1,        -- Who made change
    status = 'active'
WHERE module_name = 'OPD Manager';
```

---

## M-Pesa Payment Integration

### Overview

M-Pesa integration enables patients to pay invoices via Safaricom's mobile money service. The system handles the entire payment flow from initiation to callback processing.

### Features

✅ **Payment Initiation**
- Send M-Pesa prompt to patient's phone
- Generate unique checkout request ID
- Track payment status

✅ **Payment Confirmation**
- Receive M-Pesa callback with payment details
- Automatically update invoice status
- Generate payment receipt

✅ **Transaction Tracking**
- Log all M-Pesa transactions
- Monitor payment status
- Generate payment reports

✅ **Secure Processing**
- Encrypted credentials storage
- SSL/TLS required for production
- Audit trail of all payments

### Payment Flow Diagram

```
┌─────────────────────────────────────────────────────┐
│ 1. Patient Views Invoice                            │
│    - Amount Due: KES 5,000                          │
│    - Payment Button: "Pay with M-Pesa"             │
└──────────────┬──────────────────────────────────────┘
               │
┌──────────────▼──────────────────────────────────────┐
│ 2. Enter Phone Number & Amount                      │
│    - Phone: 254712345678                           │
│    - Amount: 5,000 KES                             │
└──────────────┬──────────────────────────────────────┘
               │
┌──────────────▼──────────────────────────────────────┐
│ 3. Initiate STK Push (API Call to M-Pesa)          │
│    - Generate password with timestamp              │
│    - Send to M-Pesa API                            │
└──────────────┬──────────────────────────────────────┘
               │
┌──────────────▼──────────────────────────────────────┐
│ 4. M-Pesa Prompt Appears on Phone                  │
│    - Enter M-Pesa PIN                              │
│    - Transaction processed                          │
└──────────────┬──────────────────────────────────────┘
               │
┌──────────────▼──────────────────────────────────────┐
│ 5. Callback to System                              │
│    - M-Pesa sends transaction details              │
│    - System verifies & records payment             │
└──────────────┬──────────────────────────────────────┘
               │
┌──────────────▼──────────────────────────────────────┐
│ 6. Payment Confirmed                               │
│    - Invoice status updated to "paid"              │
│    - Receipt generated                             │
│    - Notifications sent to patient                 │
└─────────────────────────────────────────────────────┘
```

### Database Schema

```sql
-- M-Pesa Configuration
CREATE TABLE mpesa_config (
    config_id INT PRIMARY KEY AUTO_INCREMENT,
    consumer_key VARCHAR(255),        -- Safaricom API key
    consumer_secret VARCHAR(255),     -- Safaricom API secret
    shortcode VARCHAR(20),            -- Business shortcode (174379)
    passkey VARCHAR(255),             -- Pass key for STK push
    environment ENUM('sandbox', 'production'),
    business_name VARCHAR(100),
    callback_url VARCHAR(255),
    is_active BOOLEAN,
    created_at DATETIME
);

-- M-Pesa Transactions
CREATE TABLE mpesa_transactions (
    transaction_id INT PRIMARY KEY AUTO_INCREMENT,
    invoice_id INT,                   -- Related invoice
    phone_number VARCHAR(20),         -- Customer phone
    amount DECIMAL(12,2),             -- Payment amount
    transaction_type ENUM(...),       -- stk_push, payment, etc.
    status ENUM(...),                 -- pending, completed, failed
    checkout_request_id VARCHAR(100), -- M-Pesa request ID
    mpesa_receipt VARCHAR(100),       -- Receipt number
    response_data JSON,               -- Full API response
    created_at DATETIME,
    completed_at DATETIME
);

-- Payment Receipts
CREATE TABLE payment_receipts (
    receipt_id INT PRIMARY KEY AUTO_INCREMENT,
    invoice_id INT,
    receipt_number VARCHAR(100),
    amount_paid DECIMAL(15,2),
    payment_method_id INT,
    payment_reference VARCHAR(100),   -- M-Pesa receipt
    payment_status ENUM(...),
    receipt_date DATETIME
);
```

---

## Setup & Installation

### Step 1: Initialize Database Tables

Run the initialization script:

```bash
# Access via browser (as super admin)
http://domain/TeleMedics/initialize_modules_and_mpesa.php

# OR via CLI
php /path/to/TeleMedics/initialize_modules_and_mpesa.php
```

**What it does:**
- ✅ Creates all necessary database tables
- ✅ Assigns default super admin to all modules
- ✅ Configures M-Pesa with sandbox credentials
- ✅ Creates payment methods
- ✅ Logs all initialization actions

### Step 2: Verify Installation

```bash
# Check database tables
mysql> SHOW TABLES LIKE '%module%';
mysql> SHOW TABLES LIKE '%mpesa%';

# Verify module assignments
mysql> SELECT * FROM module_managers;

# Verify M-Pesa config
mysql> SELECT * FROM mpesa_config WHERE is_active = TRUE;
```

### Step 3: Required API Credentials

To use M-Pesa, you need:

1. **Safaricom Daraja Account**
   - Sign up at: https://developer.safaricom.co.ke/
   - Create an application
   - Get Consumer Key & Consumer Secret

2. **Business Shortcode**
   - Sandbox: 174379 (testing)
   - Production: Your business shortcode

3. **Passkey**
   - Used for STK Push password generation
   - Provided by Safaricom

---

## Configuration

### M-Pesa Configuration

**File:** `/admin/payment_settings.php`

```php
<?php
// Update M-Pesa Configuration
$update_query = "UPDATE mpesa_config 
SET 
    consumer_key = 'your_consumer_key_here',
    consumer_secret = 'your_consumer_secret_here',
    shortcode = 'your_shortcode_here',
    passkey = 'your_passkey_here',
    environment = 'production'  -- Change from sandbox to production
WHERE config_id = 1";

$conn->query($update_query);
?>
```

### Environment Settings

**Sandbox Mode** (for testing)
```
Environment: sandbox
Shortcode: 174379
URL: https://sandbox.safaricom.co.ke
```

**Production Mode** (live payments)
```
Environment: production
Shortcode: Your business shortcode
URL: https://api.safaricom.co.ke
```

---

## Testing

### Test M-Pesa End-to-End

**File:** `/payment/test_mpesa.php`

```php
<?php
// Test STK Push
$test_payload = [
    'phone_number' => '254712345678',
    'amount' => 1,  // 1 KES (minimum)
    'invoice_id' => 1
];

$mpesa->initiateStkPush(
    $test_payload['phone_number'],
    $test_payload['amount'],
    $test_payload['invoice_id']
);

// Check your phone for M-Pesa prompt
?>
```

### Testing Checklist

- ✅ Database tables created
- ✅ Module assignments active
- ✅ M-Pesa credentials configured
- ✅ Callback URL accessible
- ✅ Phone number format correct
- ✅ M-Pesa prompt appears
- ✅ Payment recorded in database
- ✅ Invoice status updated
- ✅ Receipt generated
- ✅ Notifications sent

---

## Troubleshooting

### Problem: "M-Pesa payment is not configured"

**Solution:**
1. Run initialization script
2. Verify M-Pesa config table has entry
3. Ensure `is_active = TRUE`

```sql
SELECT * FROM mpesa_config WHERE is_active = TRUE;
```

### Problem: "Invalid phone number format"

**Solution:**
- Use format: `254XXXXXXXXX` (international)
- Or: `07XXXXXXXXX` (local), converted to `254...`

```php
// Valid formats:
$phone = '254712345678';  // ✅ International
$phone = '0712345678';    // ✅ Local (auto-converted)

// Invalid:
$phone = '+254712345678'; // ❌ Plus sign
$phone = '712345678';     // ❌ Missing country code
```

### Problem: "Callback not received"

**Solution:**
1. Verify callback URL is publicly accessible
2. Check firewall/security rules
3. Ensure HTTPS on production
4. Check callback logs:

```bash
tail -f /path/to/TeleMedics/payment/mpesa_callbacks.log
```

### Problem: "Failed to authenticate with M-Pesa API"

**Solution:**
Check credentials:
```sql
SELECT consumer_key, consumer_secret, environment 
FROM mpesa_config WHERE is_active = TRUE;
```

- Ensure credentials are correct
- Verify environment matches (sandbox/production)
- Test in sandbox first, then migrate to production

### Problem: "Transaction shows 'pending' but payment received"

**Solution:**
1. Check M-Pesa callback log
2. Verify callback URL was called
3. Check for database errors
4. Manually sync transaction status:

```sql
-- Query M-Pesa transaction status
SELECT * FROM mpesa_transactions WHERE status = 'pending';

-- Check if receipt exists
SELECT * FROM payment_receipts WHERE payment_status = 'successful';
```

---

## API Reference

### M-Pesa Gateway Class

```php
// Initialize
$mpesa = new MPesaPaymentGateway(
    $db,
    $consumer_key,
    $consumer_secret,
    $shortcode,
    $passkey,
    'sandbox'  // or 'production'
);

// Initiate STK Push
$result = $mpesa->initiateStkPush(
    phone_number: '254712345678',
    amount: 1000,
    invoice_id: 1,
    account_reference: 'INV-001',
    transaction_description: 'Medical Service Payment'
);

// Query transaction status
$status = $mpesa->queryTransactionStatus($checkout_request_id);

// Get access token
$token = $mpesa->getAccessToken();
```

### Response Objects

**STK Push Response:**
```json
{
    "success": true,
    "checkout_request_id": "ws_CO_DMZ_...",
    "response_code": "0",
    "response_message": "Success"
}
```

**Callback Response:**
```json
{
    "Body": {
        "stkCallback": {
            "ResultCode": 0,
            "ResultDesc": "The service request has been accepted successfully.",
            "CheckoutRequestID": "ws_CO_DMZ_...",
            "MerchantRequestID": "16813-1590256260-1",
            "CallbackMetadata": {
                "Item": [
                    {"Name": "Amount", "Value": 1000},
                    {"Name": "MpesaReceiptNumber", "Value": "NLJ7RT61SQD"},
                    {"Name": "TransactionDate", "Value": 20200524120000},
                    {"Name": "PhoneNumber", "Value": 254712345678}
                ]
            }
        }
    }
}
```

---

## Security Considerations

### Best Practices

1. **Credentials Storage**
   - Encrypt sensitive fields in database
   - Use environment variables for credentials
   - Never commit credentials to version control

2. **HTTPS/SSL**
   - Required for production
   - Validate SSL certificates
   - Use TLS 1.2+

3. **Callback Validation**
   - Verify callback IP addresses (Safaricom IPs only)
   - Validate callback signature/timestamp
   - Log all callbacks for audit

4. **Data Privacy**
   - Encrypt phone numbers if storing
   - Mask sensitive data in logs
   - Comply with GDPR/data protection

### Encryption Example

```php
// Encrypt M-Pesa credentials
$encrypted = openssl_encrypt(
    $passkey,
    'AES-256-CBC',
    $encryption_key,
    false,
    $iv
);

// Store encrypted value
$update_query = "UPDATE mpesa_config SET passkey = ? WHERE config_id = 1";
$stmt = $conn->prepare($update_query);
$stmt->bind_param('s', $encrypted);
$stmt->execute();
```

---

## Links & Resources

- **Safaricom Daraja**: https://developer.safaricom.co.ke/
- **M-Pesa Documentation**: https://developer.safaricom.co.ke/Documentation
- **M-Pesa IP Addresses**: https://developer.safaricom.co.ke/api-documentation/getting-started
- **TeleMedics Docs**: `/admin/MODULE_INTEGRATION_TESTS_DOCUMENTATION.md`

---

## Support

For issues or questions:
1. Check troubleshooting section above
2. Review callback logs
3. Verify database tables
4. Check M-Pesa configuration
5. Contact system administrator

---

**Document Version:** 1.0.0  
**Last Updated:** 2026-03-22  
**Status:** Complete
