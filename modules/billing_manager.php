<?php
/**
 * Billing & Invoicing Module
 * Complete billing, payment processing, and insurance claims management
 */

class BillingManager {
    private $db;
    private $rbac;
    private $currency = 'KES';
    
    public function __construct($db, $rbac, $currency = 'KES') {
        $this->db = $db;
        $this->rbac = $rbac;
        $this->currency = $currency;
    }
    
    /**
     * Create invoice
     */
    public function createInvoice($patient_id, $admission_id = null, $encounter_id = null) {
        try {
            $this->rbac->requirePermission('create_invoice');
            
            // Generate invoice number
            $invoice_number = $this->generateInvoiceNumber();
            
            // Get patient details
            $stmt = $this->db->prepare("
                SELECT first_name, last_name FROM patients WHERE patient_id = ?
            ");
            $stmt->bind_param('i', $patient_id);
            $stmt->execute();
            $patient = $stmt->get_result()->fetch_assoc();
            
            if (!$patient) {
                throw new Exception("Patient not found");
            }
            
            // Create invoice
            $invoice_date = date('Y-m-d H:i:s');
            $due_date = date('Y-m-d', strtotime('+30 days'));
            $status = 'draft';
            $issued_by = $_SESSION['user_id'] ?? null;
            $total_amount = 0;
            $net_amount = 0;
            
            $stmt = $this->db->prepare("
                INSERT INTO invoices (
                    invoice_number, patient_id, admission_id, encounter_id,
                    invoice_date, due_date, total_amount, net_amount,
                    payment_status, invoice_status, issued_by_id, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param(
                'siiiissddssi',
                $invoice_number, $patient_id, $admission_id, $encounter_id,
                $invoice_date, $due_date, $total_amount, $net_amount,
                $status, $status, $issued_by
            );
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'invoice_id' => $this->db->insert_id,
                    'invoice_number' => $invoice_number,
                    'message' => 'Invoice created successfully'
                ];
            }
            
            throw new Exception("Failed to create invoice");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Generate unique invoice number
     */
    private function generateInvoiceNumber() {
        $prefix = 'INV-' . date('Ymd');
        $date = date('Y-m-d');
        
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as count FROM invoices WHERE DATE(invoice_date) = ?
        ");
        $stmt->bind_param('s', $date);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        
        $sequence = str_pad($result['count'] + 1, 4, '0', STR_PAD_LEFT);
        return $prefix . '-' . $sequence;
    }
    
    /**
     * Add item to invoice
     */
    public function addInvoiceItem($invoice_id, $item_description, $item_code, $quantity, $unit_price, $item_type) {
        try {
            $item_total = $quantity * $unit_price;
            
            $stmt = $this->db->prepare("
                INSERT INTO billing_items (
                    invoice_id, item_description, item_code, item_quantity,
                    item_unit_price, item_total_price, item_type, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param(
                'isidds',
                $invoice_id, $item_description, $item_code, $quantity,
                $unit_price, $item_total, $item_type
            );
            
            if ($stmt->execute()) {
                // Update invoice total
                $this->recalculateInvoiceTotal($invoice_id);
                
                return [
                    'success' => true,
                    'item_id' => $this->db->insert_id,
                    'item_total' => $item_total
                ];
            }
            
            throw new Exception("Failed to add item to invoice");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Add admission charges to invoice
     */
    public function addAdmissionCharges($invoice_id, $admission_id) {
        try {
            // Get admission charges
            $stmt = $this->db->prepare("
                SELECT charge_type, description, quantity, unit_price, total_amount
                FROM admission_charges
                WHERE admission_id = ?
            ");
            $stmt->bind_param('i', $admission_id);
            $stmt->execute();
            $charges = $stmt->get_result();
            
            $total_added = 0;
            
            while ($charge = $charges->fetch_assoc()) {
                $item_description = $charge['charge_type'] . ' - ' . $charge['description'];
                $item_code = 'ADM-' . $admission_id;
                
                $stmt = $this->db->prepare("
                    INSERT INTO billing_items (
                        invoice_id, item_description, item_code, item_quantity,
                        item_unit_price, item_total_price, item_type, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                
                $stmt->bind_param(
                    'isidds',
                    $invoice_id, $item_description, $item_code,
                    $charge['quantity'], $charge['unit_price'],
                    $charge['total_amount'], $charge['charge_type']
                );
                
                if ($stmt->execute()) {
                    $total_added += $charge['total_amount'];
                }
            }
            
            // Recalculate invoice total
            $this->recalculateInvoiceTotal($invoice_id);
            
            return [
                'success' => true,
                'items_added' => $charges->num_rows,
                'total_added' => $total_added
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Recalculate invoice totals
     */
    private function recalculateInvoiceTotal($invoice_id) {
        try {
            // Calculate total from billing items
            $stmt = $this->db->prepare("
                SELECT SUM(item_total_price) as total FROM billing_items
                WHERE invoice_id = ?
            ");
            $stmt->bind_param('i', $invoice_id);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_assoc();
            
            $total = $result['total'] ?? 0;
            $tax_amount = $total * 0.16; // 16% VAT
            $net_amount = $total + $tax_amount;
            
            $stmt = $this->db->prepare("
                UPDATE invoices
                SET total_amount = ?, tax_amount = ?, net_amount = ?
                WHERE invoice_id = ?
            ");
            $stmt->bind_param('dddi', $total, $tax_amount, $net_amount, $invoice_id);
            $stmt->execute();
            
        } catch (Exception $e) {
            error_log("Error recalculating invoice total: " . $e->getMessage());
        }
    }
    
    /**
     * Apply discount to invoice
     */
    public function applyDiscount($invoice_id, $discount_amount, $reason = null) {
        try {
            $this->rbac->requirePermission('create_invoice');
            
            // Get current invoice total
            $stmt = $this->db->prepare("
                SELECT net_amount FROM invoices WHERE invoice_id = ?
            ");
            $stmt->bind_param('i', $invoice_id);
            $stmt->execute();
            $invoice = $stmt->get_result()->fetch_assoc();
            
            if (!$invoice) {
                throw new Exception("Invoice not found");
            }
            
            // Apply discount
            $new_net_amount = $invoice['net_amount'] - $discount_amount;
            
            $stmt = $this->db->prepare("
                UPDATE invoices
                SET discount_amount = ?, net_amount = ?, updated_at = NOW()
                WHERE invoice_id = ?
            ");
            $stmt->bind_param('ddi', $discount_amount, $new_net_amount, $invoice_id);
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'new_total' => $new_net_amount,
                    'message' => 'Discount applied successfully'
                ];
            }
            
            throw new Exception("Failed to apply discount");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Process payment for invoice
     */
    public function processPayment($invoice_id, $payment_amount, $payment_method) {
        try {
            $this->rbac->requirePermission('process_payment');
            
            // Get invoice
            $stmt = $this->db->prepare("
                SELECT net_amount, paid_amount, patient_id
                FROM invoices WHERE invoice_id = ?
            ");
            $stmt->bind_param('i', $invoice_id);
            $stmt->execute();
            $invoice = $stmt->get_result()->fetch_assoc();
            
            if (!$invoice) {
                throw new Exception("Invoice not found");
            }
            
            $outstanding = $invoice['net_amount'] - $invoice['paid_amount'];
            
            if ($payment_amount > $outstanding) {
                throw new Exception("Payment amount exceeds outstanding balance");
            }
            
            // Update invoice
            $new_paid_amount = $invoice['paid_amount'] + $payment_amount;
            $new_outstanding = $outstanding - $payment_amount;
            
            if ($new_outstanding <= 0) {
                $payment_status = 'paid';
            } else {
                $payment_status = 'partially_paid';
            }
            
            $stmt = $this->db->prepare("
                UPDATE invoices
                SET paid_amount = ?, outstanding_amount = ?,
                    payment_method = ?, payment_status = ?, updated_at = NOW()
                WHERE invoice_id = ?
            ");
            
            $stmt->bind_param('ddssi', $new_paid_amount, $new_outstanding, $payment_method, $payment_status, $invoice_id);
            
            if ($stmt->execute()) {
                // Create payment receipt
                $receipt_number = $this->generateReceiptNumber();
                $this->createPaymentReceipt($invoice_id, $payment_amount, $payment_method, $receipt_number);
                
                // Create notification
                $this->createNotification(
                    $invoice['patient_id'],
                    'payment',
                    'Payment Received',
                    "We have received your payment of $this->currency $payment_amount. Receipt: $receipt_number",
                    'invoices',
                    $invoice_id
                );
                
                return [
                    'success' => true,
                    'receipt_number' => $receipt_number,
                    'message' => 'Payment processed successfully'
                ];
            }
            
            throw new Exception("Failed to process payment");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Generate receipt number
     */
    private function generateReceiptNumber() {
        return 'REC-' . date('YmdHis') . '-' . bin2hex(random_bytes(2));
    }
    
    /**
     * Create payment receipt
     */
    private function createPaymentReceipt($invoice_id, $amount, $payment_method, $receipt_number) {
        // Record in ledger/receipt table if exists
        // For now, just log to audit
        $stmt = $this->db->prepare("
            INSERT INTO audit_logs (action_type, entity_type, entity_id, description, log_timestamp)
            VALUES ('payment_recorded', 'invoices', ?, ?, NOW())
        ");
        
        $description = "Payment of $amount via $payment_method. Receipt: $receipt_number";
        $stmt->bind_param('is', $invoice_id, $description);
        $stmt->execute();
    }
    
    /**
     * Submit insurance claim
     */
    public function submitInsuranceClaim($invoice_id, $patient_insurance_id, $claim_amount) {
        try {
            $this->rbac->requirePermission('submit_claims');
            
            // Generate claim number
            $claim_number = 'CLM-' . date('Ymd') . '-' . rand(1000, 9999);
            
            // Create claim
            $status = 'submitted';
            $submitted_by = $_SESSION['user_id'] ?? null;
            
            $stmt = $this->db->prepare("
                INSERT INTO insurance_claims (
                    invoice_id, patient_insurance_id, claim_number,
                    claim_date, claim_amount, claim_status,
                    submitted_by_id, submitted_date, created_at
                ) VALUES (?, ?, ?, NOW(), ?, ?, ?, NOW(), NOW())
            ");
            
            $stmt->bind_param(
                'iisdii',
                $invoice_id, $patient_insurance_id, $claim_number,
                $claim_amount, $status, $submitted_by
            );
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'claim_id' => $this->db->insert_id,
                    'claim_number' => $claim_number,
                    'message' => 'Insurance claim submitted successfully'
                ];
            }
            
            throw new Exception("Failed to submit claim");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get invoice details
     */
    public function getInvoiceDetails($invoice_id) {
        try {
            $stmt = $this->db->prepare("
                SELECT i.*, p.medical_record_number, p.first_name, p.last_name,
                       s.first_name as issued_by_first, s.last_name as issued_by_last
                FROM invoices i
                JOIN patients p ON i.patient_id = p.patient_id
                LEFT JOIN staff s ON i.issued_by_id = s.staff_id
                WHERE i.invoice_id = ?
            ");
            
            $stmt->bind_param('i', $invoice_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                throw new Exception("Invoice not found");
            }
            
            $invoice = $result->fetch_assoc();
            
            // Get invoice items
            $stmt = $this->db->prepare("
                SELECT * FROM billing_items WHERE invoice_id = ?
            ");
            $stmt->bind_param('i', $invoice_id);
            $stmt->execute();
            $items_result = $stmt->get_result();
            
            $items = [];
            while ($item = $items_result->fetch_assoc()) {
                $items[] = $item;
            }
            
            $invoice['items'] = $items;
            
            return [
                'success' => true,
                'invoice' => $invoice
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Generate financial reports
     */
    public function generateFinancialReport($start_date, $end_date, $report_type = 'summary') {
        try {
            $this->rbac->requirePermission('generate_financial_reports');
            
            $query = "
                SELECT 
                    COUNT(DISTINCT invoice_id) as total_invoices,
                    SUM(net_amount) as total_billed,
                    SUM(paid_amount) as total_collected,
                    SUM(outstanding_amount) as outstanding_balance,
                    payment_status,
                    DATE(invoice_date) as date
                FROM invoices
                WHERE invoice_date BETWEEN ? AND ?
                GROUP BY DATE(invoice_date), payment_status
                ORDER BY DATE DESC
            ";
            
            $stmt = $this->db->prepare($query);
            $stmt->bind_param('ss', $start_date, $end_date);
            $stmt->execute();
            $results = $stmt->get_result();
            
            $report_data = [];
            while ($row = $results->fetch_assoc()) {
                $report_data[] = $row;
            }
            
            return [
                'success' => true,
                'report_type' => 'financial_summary',
                'date_range' => "$start_date to $end_date",
                'data' => $report_data
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Create notification
     */
    private function createNotification($recipient_id, $notification_type, $title, $message, $entity_type, $entity_id) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO notifications (recipient_id, notification_type, title, message, related_entity_type, related_entity_id, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param('issssi', $recipient_id, $notification_type, $title, $message, $entity_type, $entity_id);
            $stmt->execute();
        } catch (Exception $e) {
            error_log("Failed to create notification: " . $e->getMessage());
        }
    }
}

// Direct access test support for Module Manager 'Test Handler'
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'])) {
    echo '<div style="padding:20px; font-family:Arial, sans-serif; background:#f8f9fa; color:#333;">';
    echo '<h2>Module Handler: </h2>';
    echo '<p>Module file imported successfully and module class is available.</p>';
    echo '<p>For action, invoke methods via API / module manager integration.</p>';
    echo '</div>';
    exit();
}
?>
