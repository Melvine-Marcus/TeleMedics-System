<?php
/**
 * M-Pesa Callback Handler
 * Receives and processes M-Pesa payment confirmations
 * URL: https://yourdomain.com/TeleMedics/payment/mpesa_callback.php
 */

require_once "../config.php";

// Set JSON content type
header('Content-type: application/json');

// Get callback data
$callback_json = file_get_contents('php://input');
$callback_data = json_decode($callback_json);

// Log all callbacks for debugging
$log_file = __DIR__ . '/mpesa_callbacks.log';
$log_entry = date('Y-m-d H:i:s') . " | " . json_encode($callback_data) . "\n";
file_put_contents($log_file, $log_entry, FILE_APPEND);

try {
    // Verify callback structure
    if (!$callback_data || !isset($callback_data->Body->stkCallback)) {
        http_response_code(400);
        echo json_encode(['ResponseCode' => '400', 'ResponseDescription' => 'Invalid callback structure']);
        exit;
    }
    
    $stk_callback = $callback_data->Body->stkCallback;
    $result_code = $stk_callback->ResultCode;
    
    // Payment successful (ResultCode 0)
    if ($result_code == 0) {
        // Extract payment details
        $checkout_request_id = $stk_callback->CheckoutRequestID;
        $merchant_request_id = $stk_callback->MerchantRequestID;
        
        // Extract metadata
        $metadata = $stk_callback->CallbackMetadata->Item;
        
        $amount = null;
        $mpesa_receipt = null;
        $transaction_date = null;
        $phone_number = null;
        
        // Parse metadata array
        foreach ($metadata as $item) {
            switch ($item->Name) {
                case 'Amount':
                    $amount = $item->Value;
                    break;
                case 'MpesaReceiptNumber':
                    $mpesa_receipt = $item->Value;
                    break;
                case 'TransactionDate':
                    $transaction_date = $item->Value;
                    break;
                case 'PhoneNumber':
                    $phone_number = '+' . $item->Value;
                    break;
            }
        }
        
        // Find invoice from checkout request
        $stmt = $conn->prepare("
            SELECT invoice_id FROM mpesa_transactions 
            WHERE checkout_request_id = ? LIMIT 1
        ");
        $stmt->bind_param('s', $checkout_request_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $invoice = $result->fetch_assoc();
            $invoice_id = $invoice['invoice_id'];
            
            // Update mpesa_transactions record
            $update_stmt = $conn->prepare("
                UPDATE mpesa_transactions 
                SET status = 'completed',
                    merchant_request_id = ?,
                    mpesa_receipt = ?,
                    response_code = '0',
                    response_message = 'Success',
                    completed_at = NOW()
                WHERE checkout_request_id = ?
            ");
            $update_stmt->bind_param('sss', $merchant_request_id, $mpesa_receipt, $checkout_request_id);
            $update_stmt->execute();
            
            // Update invoice payment status
            $invoice_update = $conn->prepare("
                UPDATE invoices 
                SET paid_amount = paid_amount + ?,
                    outstanding_amount = outstanding_amount - ?,
                    payment_method = 'mobile_money',
                    payment_status = CASE 
                        WHEN outstanding_amount - ? <= 0 THEN 'paid'
                        ELSE 'partially_paid'
                    END,
                    updated_at = NOW()
                WHERE invoice_id = ?
            ");
            $invoice_update->bind_param('dddi', $amount, $amount, $amount, $invoice_id);
            $invoice_update->execute();
            
            // Create payment receipt
            $receipt_number = 'RCP-' . date('YmdHis') . '-' . uniqid();
            
            $receipt_stmt = $conn->prepare("
                INSERT INTO payment_receipts (
                    invoice_id, receipt_number, amount_paid, payment_method_id,
                    payment_reference, payment_status, payer_phone, receipt_date
                ) SELECT ?, ?, ?, method_id, ?, 'successful', ?, NOW()
                FROM payment_methods WHERE method_code = 'mpesa'
            ");
            $receipt_stmt->bind_param('ssdss', $invoice_id, $receipt_number, $amount, $mpesa_receipt, $phone_number);
            $receipt_stmt->execute();
            
            // Log transaction
            $log_stmt = $conn->prepare("
                INSERT INTO audit_logs (
                    user_id, action_type, entity_type, entity_id, description,
                    ip_address, user_agent, status, created_at
                ) VALUES (
                    (SELECT patient_id FROM invoices WHERE invoice_id = ?),
                    'payment_received', 'invoice', ?, ?, ?, ?, 'success', NOW()
                )
            ");
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
            $description = "M-Pesa payment received: $mpesa_receipt - Amount: $amount KES";
            $log_stmt->bind_param('iiss', $invoice_id, $invoice_id, $description, $ip_address);
            $log_stmt->execute();
            
            // Success response
            http_response_code(200);
            echo json_encode([
                'ResponseCode' => '0',
                'ResponseDescription' => 'Payment processed successfully',
                'InvoiceID' => $invoice_id,
                'Amount' => $amount,
                'MPesaReceipt' => $mpesa_receipt
            ]);
        } else {
            // Invoice not found
            http_response_code(404);
            echo json_encode([
                'ResponseCode' => '404',
                'ResponseDescription' => 'Invoice not found for this transaction'
            ]);
        }
    } 
    // Payment failed or cancelled
    else {
        $error_description = $stk_callback->ResultDesc ?? 'Unknown error';
        
        // Update mpesa_transactions with failure status
        $checkout_request_id = $stk_callback->CheckoutRequestID;
        
        $update_stmt = $conn->prepare("
            UPDATE mpesa_transactions 
            SET status = 'failed',
                response_code = ?,
                response_message = ?,
                completed_at = NOW()
            WHERE checkout_request_id = ?
        ");
        $result_code_str = (string)$result_code;
        $update_stmt->bind_param('sss', $result_code_str, $error_description, $checkout_request_id);
        $update_stmt->execute();
        
        http_response_code(200);
        echo json_encode([
            'ResponseCode' => $result_code,
            'ResponseDescription' => $error_description
        ]);
    }
    
} catch (Exception $e) {
    error_log("M-Pesa Callback Error: " . $e->getMessage());
    
    http_response_code(500);
    echo json_encode([
        'ResponseCode' => '500',
        'ResponseDescription' => 'Internal server error'
    ]);
}

?>
