<?php
/**
 * M-Pesa Payment Integration Module
 * Handles M-Pesa payment processing and verification for TeleMedics
 * Safaricom M-Pesa API Integration
 */

class MPesaPaymentGateway {
    private $db;
    private $consumer_key;
    private $consumer_secret;
    private $shortcode;
    private $passkey;
    private $environment = 'sandbox'; // 'sandbox' or 'production'
    private $api_url;
    
    /**
     * M-Pesa API Endpoints
     */
    private $endpoints = [
        'sandbox' => [
            'oauth' => 'https://sandbox.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials',
            'stkpush' => 'https://sandbox.safaricom.co.ke/mpesa/stkpush/v1/processrequest',
            'stkcallback' => 'https://sandbox.safaricom.co.ke/mpesa/stkpush/v1/processcallback',
            'transactionstatus' => 'https://sandbox.safaricom.co.ke/mpesa/transactionstatus/v1/query',
            'c2b_register' => 'https://sandbox.safaricom.co.ke/mpesa/c2b/v1/registerurl',
            'c2b_simulate' => 'https://sandbox.safaricom.co.ke/mpesa/c2b/v1/simulate'
        ],
        'production' => [
            'oauth' => 'https://api.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials',
            'stkpush' => 'https://api.safaricom.co.ke/mpesa/stkpush/v1/processrequest',
            'stkcallback' => 'https://api.safaricom.co.ke/mpesa/stkpush/v1/processcallback',
            'transactionstatus' => 'https://api.safaricom.co.ke/mpesa/transactionstatus/v1/query',
            'c2b_register' => 'https://api.safaricom.co.ke/mpesa/c2b/v1/registerurl',
            'c2b_simulate' => 'https://api.safaricom.co.ke/mpesa/c2b/v1/simulate'
        ]
    ];
    
    public function __construct($db, $consumer_key, $consumer_secret, $shortcode, $passkey, $environment = 'sandbox') {
        $this->db = $db;
        $this->consumer_key = $consumer_key;
        $this->consumer_secret = $consumer_secret;
        $this->shortcode = $shortcode;
        $this->passkey = $passkey;
        $this->environment = $environment;
        $this->api_url = $this->endpoints[$environment];
    }
    
    /**
     * Generate access token for M-Pesa API
     */
    public function getAccessToken() {
        try {
            $auth = base64_encode($this->consumer_key . ':' . $this->consumer_secret);
            
            $curl = curl_init();
            curl_setopt_array($curl, [
                CURLOPT_URL => $this->api_url['oauth'],
                CURLOPT_HTTPHEADER => [
                    'Authorization: Basic ' . $auth
                ],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30
            ]);
            
            $response = curl_exec($curl);
            $http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);
            
            if ($http_code == 200) {
                $result = json_decode($response);
                return $result->access_token;
            }
            
            throw new Exception("Failed to get access token: " . $response);
            
        } catch (Exception $e) {
            error_log("M-Pesa Token Error: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Initiate STK Push (Prompt for M-Pesa PIN)
     * This shows M-Pesa prompt on user's phone
     */
    public function initiateStkPush($phone_number, $amount, $invoice_id, $account_reference = null, $transaction_description = null) {
        try {
            // Validate inputs
            if (!preg_match('/^254\d{9}$/', $phone_number)) {
                throw new Exception("Invalid phone number format. Use 254XXXXXXXXX");
            }
            
            if ($amount < 1) {
                throw new Exception("Amount must be at least KES 1");
            }
            
            // Get access token
            $access_token = $this->getAccessToken();
            if (!$access_token) {
                throw new Exception("Failed to authenticate with M-Pesa API");
            }
            
            // Prepare timestamp
            $timestamp = date('YmdHis');
            
            // Generate password: Base64(shortcode + passkey + timestamp)
            $password = base64_encode($this->shortcode . $this->passkey . $timestamp);
            
            // Prepare request payload
            $payload = [
                'BusinessShortCode' => $this->shortcode,
                'Password' => $password,
                'Timestamp' => $timestamp,
                'TransactionType' => 'CustomerPayBillOnline',
                'Amount' => (int)$amount,
                'PartyA' => $phone_number,
                'PartyB' => $this->shortcode,
                'PhoneNumber' => $phone_number,
                'CallBackURL' => $this->getCallbackUrl(),
                'AccountReference' => $account_reference ?? 'INV-' . $invoice_id,
                'TransactionDesc' => $transaction_description ?? 'Medical Service Payment'
            ];
            
            // Send request
            $curl = curl_init();
            curl_setopt_array($curl, [
                CURLOPT_URL => $this->api_url['stkpush'],
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $access_token,
                    'Content-Type: application/json'
                ],
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30
            ]);
            
            $response = curl_exec($curl);
            $http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);
            
            $result = json_decode($response, true);
            
            if ($http_code == 200 && $result['ResponseCode'] == '0') {
                // Log the request
                $this->logMpesaTransaction(
                    $invoice_id,
                    $phone_number,
                    $amount,
                    'stk_push',
                    'pending',
                    $result
                );
                
                return [
                    'success' => true,
                    'checkout_request_id' => $result['CheckoutRequestID'],
                    'response_code' => $result['ResponseCode'],
                    'response_message' => $result['ResponseDescription'],
                    'message' => 'STK Push initiated successfully. Please check your phone.'
                ];
            }
            
            throw new Exception($result['ResponseDescription'] ?? 'Failed to initiate STK Push');
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Process M-Pesa callback (handle payment confirmation)
     */
    public function processCallback($callback_data) {
        try {
            $request_body = file_get_contents("php://input");
            $data = json_decode($request_body);
            
            if (!$data) {
                throw new Exception("Invalid callback data");
            }
            
            $result_code = $data->Body->stkCallback->ResultCode;
            
            if ($result_code == 0) {
                // Payment successful
                $checkout_request_id = $data->Body->stkCallback->CheckoutRequestID;
                $merchant_request_id = $data->Body->stkCallback->MerchantRequestID;
                $amount = $data->Body->stkCallback->CallbackMetadata->Item[0]->Value;
                $mpesa_receipt = $data->Body->stkCallback->CallbackMetadata->Item[1]->Value;
                $transaction_date = $data->Body->stkCallback->CallbackMetadata->Item[3]->Value;
                $phone_number = $data->Body->stkCallback->CallbackMetadata->Item[4]->Value;
                
                // Extract invoice ID from the merchant request or account reference
                $invoice_id = $this->getInvoiceIdFromCheckout($checkout_request_id);
                
                if ($invoice_id) {
                    // Update payment status
                    $this->updateInvoicePayment(
                        $invoice_id,
                        $amount,
                        'mobile_money',
                        $mpesa_receipt,
                        'paid'
                    );
                    
                    // Log successful transaction
                    $this->logMpesaTransaction(
                        $invoice_id,
                        $phone_number,
                        $amount,
                        'payment',
                        'completed',
                        [
                            'CheckoutRequestID' => $checkout_request_id,
                            'MerchantRequestID' => $merchant_request_id,
                            'MpesaReceipt' => $mpesa_receipt,
                            'TransactionDate' => $transaction_date
                        ]
                    );
                    
                    return [
                        'success' => true,
                        'message' => 'Payment processed successfully',
                        'invoice_id' => $invoice_id,
                        'amount' => $amount,
                        'receipt' => $mpesa_receipt
                    ];
                }
            } else {
                // Payment failed
                $error_message = $data->Body->stkCallback->ResultDesc;
                
                $this->logMpesaTransaction(
                    null,
                    null,
                    0,
                    'payment',
                    'failed',
                    [
                        'ResultCode' => $result_code,
                        'ResultDesc' => $error_message
                    ]
                );
            }
            
        } catch (Exception $e) {
            error_log("M-Pesa Callback Error: " . $e->getMessage());
        }
    }
    
    /**
     * Get transaction status from M-Pesa
     */
    public function queryTransactionStatus($checkout_request_id) {
        try {
            $access_token = $this->getAccessToken();
            if (!$access_token) {
                throw new Exception("Failed to authenticate with M-Pesa API");
            }
            
            $timestamp = date('YmdHis');
            $password = base64_encode($this->shortcode . $this->passkey . $timestamp);
            
            $payload = [
                'BusinessShortCode' => $this->shortcode,
                'Password' => $password,
                'Timestamp' => $timestamp,
                'CheckoutRequestID' => $checkout_request_id
            ];
            
            $curl = curl_init();
            curl_setopt_array($curl, [
                CURLOPT_URL => $this->api_url['transactionstatus'],
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $access_token,
                    'Content-Type: application/json'
                ],
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30
            ]);
            
            $response = curl_exec($curl);
            $http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);
            
            $result = json_decode($response, true);
            
            if ($http_code == 200) {
                return [
                    'success' => true,
                    'status' => $result['ResultCode'] == 0 ? 'completed' : 'pending',
                    'data' => $result
                ];
            }
            
            throw new Exception("Failed to query transaction status");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get callback URL
     */
    private function getCallbackUrl() {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
        $domain = $_SERVER['HTTP_HOST'];
        return $protocol . $domain . '/TeleMedics/payment/mpesa_callback.php';
    }
    
    /**
     * Update invoice with payment information
     */
    private function updateInvoicePayment($invoice_id, $amount, $payment_method, $reference, $status) {
        try {
            $stmt = $this->db->prepare("
                UPDATE invoices 
                SET paid_amount = paid_amount + ?,
                    outstanding_amount = outstanding_amount - ?,
                    payment_method = ?,
                    payment_status = ?,
                    updated_at = NOW()
                WHERE invoice_id = ?
            ");
            
            $stmt->bind_param('ddssi', $amount, $amount, $payment_method, $status, $invoice_id);
            return $stmt->execute();
            
        } catch (Exception $e) {
            error_log("Invoice Update Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Log M-Pesa transactions
     */
    private function logMpesaTransaction($invoice_id, $phone, $amount, $type, $status, $data) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO mpesa_transactions (
                    invoice_id, phone_number, amount, transaction_type,
                    status, response_data, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $response_json = json_encode($data);
            $stmt->bind_param('isdsss', $invoice_id, $phone, $amount, $type, $status, $response_json);
            return $stmt->execute();
            
        } catch (Exception $e) {
            error_log("M-Pesa Log Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get invoice ID from checkout request ID
     */
    private function getInvoiceIdFromCheckout($checkout_request_id) {
        try {
            $stmt = $this->db->prepare("
                SELECT invoice_id FROM mpesa_transactions 
                WHERE checkout_request_id = ? LIMIT 1
            ");
            $stmt->bind_param('s', $checkout_request_id);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_assoc();
            
            return $result ? $result['invoice_id'] : null;
            
        } catch (Exception $e) {
            error_log("Checkout Lookup Error: " . $e->getMessage());
            return null;
        }
    }
}

?>
