<?php
/**
 * Pharmacy Management Module
 * Medication inventory, dispensing, and stock control
 */

class PharmacyManager {
    private $db;
    private $rbac;
    
    public function __construct($db, $rbac) {
        $this->db = $db;
        $this->rbac = $rbac;
    }
    
    /**
     * Add medication to inventory
     */
    public function addMedication($medication_code, $medication_name, $strength, $dosage_form, $manufacturer, $quantity, $unit_cost, $selling_price, $expiry_date, $batch_number) {
        try {
            $this->rbac->requirePermission('manage_pharmacy_inventory');
            
            // Check if medication already exists
            $stmt = $this->db->prepare("SELECT inventory_id FROM pharmacy_inventory WHERE medication_code = ?");
            $stmt->bind_param('s', $medication_code);
            $stmt->execute();
            
            if ($stmt->get_result()->num_rows > 0) {
                throw new Exception("Medication code already exists");
            }
            
            // Determine status based on quantity
            $status = 'in_stock';
            if ($quantity === 0) {
                $status = 'out_of_stock';
            }
            
            // Insert medication
            $manufacturing_date = date('Y-m-d');
            $stmt = $this->db->prepare("
                INSERT INTO pharmacy_inventory (
                    medication_code, medication_name, strength, dosage_form,
                    manufacturer, batch_number, manufacturing_date, expiry_date,
                    quantity_in_stock, unit_cost, selling_price, status, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param(
                'ssssssssidds',
                $medication_code, $medication_name, $strength, $dosage_form,
                $manufacturer, $batch_number, $manufacturing_date, $expiry_date,
                $quantity, $unit_cost, $selling_price, $status
            );
            
            if ($stmt->execute()) {
                $inventory_id = $this->db->insert_id;
                
                // Log stock adjustment
                $this->recordStockAdjustment($inventory_id, 'purchase', $quantity, "Initial stock purchase");
                
                return [
                    'success' => true,
                    'inventory_id' => $inventory_id,
                    'message' => 'Medication added to inventory'
                ];
            }
            
            throw new Exception("Failed to add medication");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Update medication stock
     */
    public function updateStock($inventory_id, $quantity_adjusted, $adjustment_type, $reason) {
        try {
            // Get current stock
            $stmt = $this->db->prepare("
                SELECT quantity_in_stock FROM pharmacy_inventory WHERE inventory_id = ?
            ");
            $stmt->bind_param('i', $inventory_id);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_assoc();
            
            if (!$result) {
                throw new Exception("Medication not found");
            }
            
            $old_quantity = $result['quantity_in_stock'];
            $new_quantity = $old_quantity + $quantity_adjusted;
            
            if ($new_quantity < 0) {
                throw new Exception("Insufficient stock available");
            }
            
            // Update stock
            $status = $new_quantity === 0 ? 'out_of_stock' : 'in_stock';
            
            $stmt = $this->db->prepare("
                UPDATE pharmacy_inventory
                SET quantity_in_stock = ?, status = ?, updated_at = NOW()
                WHERE inventory_id = ?
            ");
            
            $stmt->bind_param('isi', $new_quantity, $status, $inventory_id);
            
            if ($stmt->execute()) {
                // Record adjustment
                $this->recordStockAdjustment($inventory_id, $adjustment_type, $quantity_adjusted, $reason);
                
                // Check if stock is below minimum level and create alert
                $this->checkStockLevel($inventory_id);
                
                return [
                    'success' => true,
                    'new_quantity' => $new_quantity,
                    'message' => 'Stock updated successfully'
                ];
            }
            
            throw new Exception("Failed to update stock");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Record stock adjustment
     */
    private function recordStockAdjustment($inventory_id, $adjustment_type, $quantity_adjusted, $reason) {
        try {
            // Get current quantity
            $stmt = $this->db->prepare("
                SELECT quantity_in_stock FROM pharmacy_inventory WHERE inventory_id = ?
            ");
            $stmt->bind_param('i', $inventory_id);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_assoc();
            
            $quantity_before = $result['quantity_in_stock'];
            $quantity_after = $quantity_before + $quantity_adjusted;
            $approved_by = $_SESSION['user_id'] ?? null;
            
            $stmt = $this->db->prepare("
                INSERT INTO pharmacy_stock_adjustments (
                    inventory_id, adjustment_type, quantity_before,
                    quantity_adjusted, quantity_after, reason,
                    approved_by_id, created_by_id, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param(
                'isiiisi',
                $inventory_id, $adjustment_type, $quantity_before,
                $quantity_adjusted, $quantity_after, $reason,
                $approved_by, $approved_by
            );
            
            $stmt->execute();
            
        } catch (Exception $e) {
            error_log("Error recording stock adjustment: " . $e->getMessage());
        }
    }
    
    /**
     * Check if medication stock is below minimum level
     */
    private function checkStockLevel($inventory_id) {
        try {
            $stmt = $this->db->prepare("
                SELECT quantity_in_stock, minimum_stock_level, medication_name
                FROM pharmacy_inventory WHERE inventory_id = ?
            ");
            $stmt->bind_param('i', $inventory_id);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_assoc();
            
            if ($result && $result['quantity_in_stock'] <= $result['minimum_stock_level']) {
                // Create alert notification
                $message = "Low stock alert: " . $result['medication_name'];
                
                $stmt = $this->db->prepare("
                    INSERT INTO notifications (
                        recipient_id, notification_type, title, message,
                        related_entity_type, related_entity_id, created_at
                    ) SELECT user_id, 'stock_alert', 'Low Stock Alert', ?, 'pharmacy_inventory', ?, NOW()
                    FROM users WHERE role_id IN (SELECT role_id FROM staff_roles WHERE role_name = 'pharmacist')
                ");
                
                $stmt->bind_param('si', $message, $inventory_id);
                $stmt->execute();
            }
            
        } catch (Exception $e) {
            error_log("Error checking stock level: " . $e->getMessage());
        }
    }
    
    /**
     * Get medication by code or name
     */
    public function getMedication($search_term, $search_type = 'code') {
        try {
            $search_column = $search_type === 'code' ? 'medication_code' : 'medication_name';
            
            $stmt = $this->db->prepare("
                SELECT * FROM pharmacy_inventory
                WHERE $search_column LIKE ?
                AND status NOT IN ('discontinued', 'recalled')
            ");
            
            $search_param = "%$search_term%";
            $stmt->bind_param('s', $search_param);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $medications = [];
            while ($row = $result->fetch_assoc()) {
                $medications[] = $row;
            }
            
            return [
                'success' => true,
                'medications' => $medications,
                'count' => count($medications)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Dispense medication
     */
    public function dispenseMedication($prescription_item_id, $quantity_dispensed, $notes = null) {
        try {
            $this->rbac->requirePermission('dispense_medication');
            
            // Get prescription item details
            $stmt = $this->db->prepare("
                SELECT pi.prescription_id, pi.medication_name, pi.quantity,
                       p.patient_id
                FROM prescription_items pi
                JOIN prescriptions p ON pi.prescription_id = p.prescription_id
                WHERE pi.item_id = ?
            ");
            $stmt->bind_param('i', $prescription_item_id);
            $stmt->execute();
            $prescription_item = $stmt->get_result()->fetch_assoc();
            
            if (!$prescription_item) {
                throw new Exception("Prescription item not found");
            }
            
            // Get medication from inventory
            $stmt = $this->db->prepare("
                SELECT inventory_id, quantity_in_stock FROM pharmacy_inventory
                WHERE medication_name = ?
                ORDER BY expiry_date ASC LIMIT 1
            ");
            $stmt->bind_param('s', $prescription_item['medication_name']);
            $stmt->execute();
            $medication = $stmt->get_result()->fetch_assoc();
            
            if (!$medication) {
                throw new Exception("Medication not available in inventory");
            }
            
            if ($medication['quantity_in_stock'] < $quantity_dispensed) {
                throw new Exception("Insufficient quantity in stock");
            }
            
            // Update inventory
            $this->updateStock($medication['inventory_id'], -$quantity_dispensed, 'dispensed', "Dispensed to patient");
            
            // Record transaction
            $dispensed_by = $_SESSION['user_id'] ?? null;
            
            $stmt = $this->db->prepare("
                INSERT INTO inventory_transactions (
                    inventory_id, patient_id, prescription_item_id,
                    transaction_type, quantity_transacted, dispensed_by_id, notes,
                    transaction_date, created_at
                ) VALUES (?, ?, ?, 'dispensed', ?, ?, ?, NOW(), NOW())
            ");
            
            $stmt->bind_param(
                'iiiiis',
                $medication['inventory_id'], $prescription_item['patient_id'],
                $prescription_item_id, $quantity_dispensed, $dispensed_by, $notes
            );
            
            if ($stmt->execute()) {
                // Update prescription item status
                $status = 'completed';
                $update_stmt = $this->db->prepare("
                    UPDATE prescription_items SET status = ? WHERE item_id = ?
                ");
                $update_stmt->bind_param('si', $status, $prescription_item_id);
                $update_stmt->execute();
                
                return [
                    'success' => true,
                    'transaction_id' => $this->db->insert_id,
                    'message' => 'Medication dispensed successfully'
                ];
            }
            
            throw new Exception("Failed to dispense medication");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get medication expiry alerts
     */
    public function getExpiryAlerts($days_threshold = 30) {
        try {
            $this->rbac->requirePermission('manage_pharmacy_inventory');
            
            $threshold_date = date('Y-m-d', strtotime("+$days_threshold days"));
            
            $stmt = $this->db->prepare("
                SELECT inventory_id, medication_code, medication_name, batch_number,
                       expiry_date, quantity_in_stock,
                       DATEDIFF(expiry_date, CURDATE()) as days_until_expiry
                FROM pharmacy_inventory
                WHERE expiry_date <= ? AND expiry_date >= CURDATE()
                AND status NOT IN ('discontinued', 'recalled')
                ORDER BY expiry_date ASC
            ");
            
            $stmt->bind_param('s', $threshold_date);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $expiry_items = [];
            while ($row = $result->fetch_assoc()) {
                $expiry_items[] = $row;
            }
            
            return [
                'success' => true,
                'expiry_alerts' => $expiry_items,
                'count' => count($expiry_items)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Write off expired medications
     */
    public function writeOffExpiredMedications() {
        try {
            $this->rbac->requirePermission('manage_pharmacy_inventory');
            
            // Find expired medications
            $stmt = $this->db->prepare("
                SELECT inventory_id, quantity_in_stock FROM pharmacy_inventory
                WHERE expiry_date < CURDATE() AND status != 'discontinued'
            ");
            $stmt->execute();
            $result = $stmt->get_result();
            
            $writeoff_count = 0;
            
            while ($medication = $result->fetch_assoc()) {
                // Update status to discontinued
                $update_stmt = $this->db->prepare("
                    UPDATE pharmacy_inventory SET status = 'discontinued'
                    WHERE inventory_id = ?
                ");
                $update_stmt->bind_param('i', $medication['inventory_id']);
                $update_stmt->execute();
                
                // Record adjustment
                $this->recordStockAdjustment(
                    $medication['inventory_id'],
                    'expiry',
                    -$medication['quantity_in_stock'],
                    'Medication expired - written off'
                );
                
                $writeoff_count++;
            }
            
            return [
                'success' => true,
                'writeoff_count' => $writeoff_count,
                'message' => "$writeoff_count medications written off"
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get inventory summary
     */
    public function getInventorySummary() {
        try {
            $stmt = $this->db->prepare("
                SELECT 
                    COUNT(*) as total_medications,
                    SUM(quantity_in_stock) as total_units,
                    COUNT(CASE WHEN status = 'low_stock' THEN 1 END) as low_stock_items,
                    COUNT(CASE WHEN status = 'out_of_stock' THEN 1 END) as out_of_stock_items,
                    SUM(quantity_in_stock * unit_cost) as inventory_value
                FROM pharmacy_inventory
                WHERE status NOT IN ('discontinued', 'recalled')
            ");
            
            $stmt->execute();
            $summary = $stmt->get_result()->fetch_assoc();
            
            return [
                'success' => true,
                'summary' => $summary
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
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
