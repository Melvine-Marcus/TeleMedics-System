<?php
/**
 * Payment Processing Page
 * Handles invoice payment initiation via M-Pesa or other methods
 */

require_once "../config.php";
require_once "../admin_helpers.php";
require_once "../security_init.php";

// Verify authentication
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

$invoice_id = $_GET['invoice_id'] ?? null;
$payment_method = $_POST['payment_method'] ?? 'mpesa';
$phone_number = $_POST['phone_number'] ?? '';
$amount = $_POST['amount'] ?? 0;
$message = '';
$message_type = '';
$invoice = null;
$outstanding = 0;

// Get list of pending invoices for this patient
$user_id = $_SESSION['user_id'];
$pending_invoices = null;

// Fetch invoice details if selected
if ($invoice_id) {
    $invoice_query = "
        SELECT i.*, CONCAT(p.first_name, ' ', p.last_name) as patient_name, p.patient_id
        FROM invoices i
        JOIN patients p ON i.patient_id = p.patient_id
        WHERE i.invoice_id = ? AND (i.outstanding_amount > 0 OR i.payment_status != 'paid')
    ";
    
    $stmt = $conn->prepare($invoice_query);
    $stmt->bind_param('i', $invoice_id);
    $stmt->execute();
    $invoice_result = $stmt->get_result();
    
    if ($invoice_result->num_rows === 0) {
        $message = "Invoice not found or already fully paid.";
        $message_type = 'danger';
        $invoice_id = null;
    } else {
        $invoice = $invoice_result->fetch_assoc();
        $outstanding = $invoice['outstanding_amount'] ?? $invoice['net_amount'];
    }
} else {
    // Get list of all pending invoices
    $pending_query = "
        SELECT i.invoice_id, i.invoice_number, i.invoice_date, i.net_amount, 
               i.outstanding_amount, CONCAT(p.first_name, ' ', p.last_name) as patient_name
        FROM invoices i
        JOIN patients p ON i.patient_id = p.patient_id
        WHERE (i.outstanding_amount > 0 OR i.payment_status IN ('pending', 'partially_paid'))
        ORDER BY i.invoice_date DESC
        LIMIT 50
    ";
    
    $pending_invoices = $conn->query($pending_query);
}

// Handle payment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_payment'])) {
    try {
        // Validate payment details
        if ($payment_method === 'mobile_money') {
            if (empty($phone_number)) {
                throw new Exception("Phone number is required for M-Pesa payment");
            }
            
            // Validate phone format (Kenyan format)
            if (!preg_match('/^254\d{9}$/', $phone_number) && !preg_match('/^0\d{9}$/', $phone_number)) {
                throw new Exception("Invalid phone number format. Use format: 254XXXXXXXXX or 07XXXXXXXX");
            }
            
            // Format phone to international format
            if (substr($phone_number, 0, 1) === '0') {
                $phone_number = '254' . substr($phone_number, 1);
            }
            
            if ($amount < 1 || $amount > $outstanding) {
                throw new Exception("Payment amount must be between 1 and " . $outstanding);
            }
            
            // Get M-Pesa configuration
            $config_query = "SELECT * FROM mpesa_config WHERE is_active = TRUE LIMIT 1";
            $config_result = $conn->query($config_query);
            
            if ($config_result->num_rows === 0) {
                throw new Exception("M-Pesa payment is not configured. Please contact administrator.");
            }
            
            $mpesa_config = $config_result->fetch_assoc();
            
            // Initialize M-Pesa gateway
            require_once __DIR__ . '/mpesa_gateway.php';
            
            $mpesa = new MPesaPaymentGateway(
                $conn,
                $mpesa_config['consumer_key'],
                $mpesa_config['consumer_secret'],
                $mpesa_config['shortcode'],
                $mpesa_config['passkey'],
                $mpesa_config['environment']
            );
            
            // Initiate STK Push
            $result = $mpesa->initiateStkPush(
                $phone_number,
                $amount,
                $invoice_id,
                'INV-' . $invoice['invoice_number'],
                'Medical Service Payment'
            );
            
            if ($result['success']) {
                // Store checkout request ID
                $checkout_id = $result['checkout_request_id'];
                
                // Update mpesa_transactions with checkout ID
                $update_stmt = $conn->prepare("
                    UPDATE mpesa_transactions 
                    SET checkout_request_id = ?,
                        phone_number = ?
                    WHERE invoice_id = ? AND status = 'pending'
                    ORDER BY transaction_id DESC LIMIT 1
                ");
                $update_stmt->bind_param('ssi', $checkout_id, $phone_number, $invoice_id);
                $update_stmt->execute();
                
                $message = "✓ Payment request sent! Please check your phone for M-Pesa prompt.";
                $message_type = 'success';
                
            } else {
                throw new Exception($result['message'] ?? 'Failed to initiate payment');
            }
            
        } elseif ($payment_method === 'cash') {
            // Manual cash payment record
            if ($amount < 1 || $amount > $outstanding) {
                throw new Exception("Invalid payment amount");
            }
            
            // Update invoice
            $update_stmt = $conn->prepare("
                UPDATE invoices 
                SET paid_amount = paid_amount + ?,
                    outstanding_amount = outstanding_amount - ?,
                    payment_method = 'cash',
                    payment_status = CASE 
                        WHEN outstanding_amount - ? <= 0 THEN 'paid'
                        ELSE 'partially_paid'
                    END,
                    updated_at = NOW()
                WHERE invoice_id = ?
            ");
            $update_stmt->bind_param('dddi', $amount, $amount, $amount, $invoice_id);
            
            if ($update_stmt->execute()) {
                // Create payment receipt
                $receipt_number = 'RCP-' . date('YmdHis') . '-' . uniqid();
                
                $receipt_stmt = $conn->prepare("
                    INSERT INTO payment_receipts (
                        invoice_id, receipt_number, amount_paid, payment_method_id,
                        payment_status, payment_date
                    ) SELECT ?, ?, ?, method_id, 'successful', NOW()
                    FROM payment_methods WHERE method_code = 'cash'
                ");
                $receipt_stmt->bind_param('isd', $invoice_id, $receipt_number, $amount);
                $receipt_stmt->execute();
                
                $message = "✓ Cash payment recorded successfully. Receipt: $receipt_number";
                $message_type = 'success';
                
                // Refresh invoice
                $stmt = $conn->prepare($invoice_query);
                $stmt->bind_param('i', $invoice_id);
                $stmt->execute();
                $invoice = $stmt->get_result()->fetch_assoc();
                
            } else {
                throw new Exception("Failed to record payment");
            }
            
        } else {
            throw new Exception("Unsupported payment method");
        }
        
    } catch (Exception $e) {
        $message = "✗ Error: " . $e->getMessage();
        $message_type = 'error';
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Process Payment - TeleMedics</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; padding: 40px 20px; }
        .payment-container { max-width: 600px; margin: 0 auto; background: white; border-radius: 12px; padding: 40px; box-shadow: 0 10px 40px rgba(0,0,0,0.2); }
        .invoice-header { background: #f8f9fa; padding: 20px; border-radius: 8px; margin-bottom: 30px; border-left: 4px solid #667eea; }
        .payment-method-btn { padding: 15px; margin: 10px 0; border: 2px solid #ddd; border-radius: 8px; cursor: pointer; transition: all 0.3s; }
        .payment-method-btn:hover { border-color: #667eea; background: #f8f9ff; }
        .payment-method-btn.active { border-color: #667eea; background: #f0f4ff; }
        .form-section { margin: 20px 0; }
        .alert { margin: 20px 0; }
        .stat-box { text-align: center; padding: 15px; background: #f8f9fa; border-radius: 8px; margin: 10px 0; }
        .stat-label { font-size: 0.9em; color: #666; }
        .stat-value { font-size: 1.8em; font-weight: bold; color: #667eea; }
    </style>
</head>
<body>
    <div class="payment-container">
        <h1 class="mb-4">💳 Process Payment</h1>
        
        <?php if (!$invoice_id): ?>
            <h3 class="mb-4">Select an Invoice to Pay</h3>
            
            <?php if ($pending_invoices && $pending_invoices->num_rows > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>Invoice #</th>
                                <th>Date</th>
                                <th>Patient</th>
                                <th>Total</th>
                                <th>Outstanding</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($inv = $pending_invoices->fetch_assoc()): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($inv['invoice_number']); ?></strong></td>
                                    <td><?php echo date('d M Y', strtotime($inv['invoice_date'])); ?></td>
                                    <td><?php echo htmlspecialchars($inv['patient_name']); ?></td>
                                    <td>KES <?php echo number_format($inv['net_amount'], 2); ?></td>
                                    <td>
                                        <strong style="color: #dc3545;">
                                            KES <?php echo number_format($inv['outstanding_amount'] ?? 0, 2); ?>
                                        </strong>
                                    </td>
                                    <td>
                                        <a href="?invoice_id=<?php echo $inv['invoice_id']; ?>" class="btn btn-sm btn-primary">
                                            <i class="fas fa-credit-card"></i> Pay
                                        </a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> No pending invoices found. All invoices are fully paid!
                </div>
            <?php endif; ?>
        <?php elseif ($invoice): ?>
            
            <!-- Invoice Details -->
            <div class="invoice-header">
                <h5>Invoice Details</h5>
                <div class="row">
                    <div class="col-sm-6">
                        <p><strong>Invoice #:</strong> <?php echo htmlspecialchars($invoice['invoice_number']); ?></p>
                        <p><strong>Date:</strong> <?php echo date('d M Y', strtotime($invoice['invoice_date'])); ?></p>
                    </div>
                    <div class="col-sm-6">
                        <p><strong>Patient:</strong> <?php echo htmlspecialchars($invoice['patient_name']); ?></p>
                        <p><strong>Total Amount:</strong> KES <?php echo number_format($invoice['net_amount'], 2); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Amount Summary -->
            <div class="row">
                <div class="col-sm-4">
                    <div class="stat-box">
                        <div class="stat-label">Total Amount</div>
                        <div class="stat-value">KES <?php echo number_format($invoice['net_amount'], 0); ?></div>
                    </div>
                </div>
                <div class="col-sm-4">
                    <div class="stat-box">
                        <div class="stat-label">Already Paid</div>
                        <div class="stat-value">KES <?php echo number_format($invoice['paid_amount'] ?? 0, 0); ?></div>
                    </div>
                </div>
                <div class="col-sm-4">
                    <div class="stat-box">
                        <div class="stat-label">Outstanding</div>
                        <div class="stat-value" style="color: #dc3545;">KES <?php echo number_format($outstanding, 0); ?></div>
                    </div>
                </div>
            </div>
            
            <!-- Messages -->
            <?php if (!empty($message)): ?>
                <div class="alert <?php echo $message_type === 'success' ? 'alert-success' : 'alert-danger'; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            
            <!-- Payment Form -->
            <form method="POST" class="mt-4">
                <div class="form-section">
                    <label class="form-label"><strong>Select Payment Method</strong></label>
                    
                    <div class="payment-method-btn active" onclick="selectMethod('mobile_money', this)">
                        <i class="fas fa-mobile-alt"></i> <strong>M-Pesa (Recommended)</strong>
                        <small class="d-block text-muted">Fast and secure mobile money payment</small>
                    </div>
                    
                    <div class="payment-method-btn" onclick="selectMethod('cash', this)">
                        <i class="fas fa-money-bill"></i> <strong>Cash Payment</strong>
                        <small class="d-block text-muted">Pay at reception desk</small>
                    </div>
                    
                    <input type="hidden" id="payment_method" name="payment_method" value="mobile_money">
                </div>
                
                <!-- M-Pesa Section -->
                <div id="mpesa_section" class="form-section">
                    <div class="mb-3">
                        <label for="phone_number" class="form-label">Phone Number</label>
                        <input type="text" class="form-control" id="phone_number" name="phone_number" 
                               placeholder="254XXXXXXXXX or 07XXXXXXXX" value="<?php echo htmlspecialchars($invoice['phone']); ?>">
                        <small class="text-muted">Enter your phone number linked to M-Pesa</small>
                    </div>
                    
                    <div class="mb-3">
                        <label for="amount" class="form-label">Payment Amount (KES)</label>
                        <input type="number" class="form-control" id="amount" name="amount" 
                               min="1" max="<?php echo $outstanding; ?>" value="<?php echo (int)$outstanding; ?>" placeholder="Amount">
                        <small class="text-muted">Maximum: KES <?php echo number_format($outstanding, 0); ?></small>
                    </div>
                </div>
                
                <!-- Cash Section (Hidden by default) -->
                <div id="cash_section" class="form-section" style="display: none;">
                    <div class="mb-3">
                        <label for="cash_amount" class="form-label">Cash Payment Amount (KES)</label>
                        <input type="number" class="form-control" id="cash_amount" name="amount" 
                               min="1" max="<?php echo $outstanding; ?>" value="<?php echo (int)$outstanding; ?>" placeholder="Amount">
                        <small class="text-muted">Amount to pay in cash at reception</small>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> Please proceed to the reception desk with the amount shown.
                    </div>
                </div>
                
                <div class="d-grid gap-2">
                    <button type="submit" name="process_payment" class="btn btn-primary btn-lg">
                        <i class="fas fa-lock"></i> Process Payment
                    </button>
                    <a href="<?php echo htmlspecialchars($_SERVER['HTTP_REFERER'] ?? '../patient_appointments.php'); ?>" class="btn btn-secondary">
                        Cancel
                    </a>
                </div>
            </form>
            
            <!-- Info Box -->
            <div class="alert alert-info mt-4">
                <strong><i class="fas fa-shield-alt"></i> Secure Payment</strong><br>
                Your payment information is encrypted and secure. M-Pesa is provided by Safaricom.
            </div>
        
        <?php else: ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        function selectMethod(method, element) {
            // Update radio button
            document.getElementById('payment_method').value = method;
            
            // Update button styling
            document.querySelectorAll('.payment-method-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            element.classList.add('active');
            
            // Show/hide sections
            if (method === 'mobile_money') {
                document.getElementById('mpesa_section').style.display = 'block';
                document.getElementById('cash_section').style.display = 'none';
            } else if (method === 'cash') {
                document.getElementById('mpesa_section').style.display = 'none';
                document.getElementById('cash_section').style.display = 'block';
            }
        }
    </script>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php

?>
