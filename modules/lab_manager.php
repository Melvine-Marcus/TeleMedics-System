<?php
/**
 * Laboratory Management Module
 * Test ordering, specimen handling, result management and reporting
 */

class LabManager {
    private $db;
    private $rbac;
    
    public function __construct($db, $rbac) {
        $this->db = $db;
        $this->rbac = $rbac;
    }
    
    /**
     * Order lab test
     */
    public function orderLabTest($patient_id, $template_id, $doctor_id, $priority = 'routine', $encounter_id = null, $admission_id = null) {
        try {
            $this->rbac->requirePermission('order_lab_tests');
            
            // Validate template exists
            $stmt = $this->db->prepare("SELECT test_name FROM lab_test_templates WHERE template_id = ?");
            $stmt->bind_param('i', $template_id);
            $stmt->execute();
            
            if ($stmt->get_result()->num_rows === 0) {
                throw new Exception("Test template not found");
            }
            
            // Create lab test order
            $status = 'ordered';
            $order_date = date('Y-m-d H:i:s');
            
            $stmt = $this->db->prepare("
                INSERT INTO lab_tests (
                    patient_id, encounter_id, admission_id, template_id,
                    ordered_by_id, order_date, status, priority, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param(
                'iiiiiiss',
                $patient_id, $encounter_id, $admission_id, $template_id,
                $doctor_id, $order_date, $status, $priority
            );
            
            if ($stmt->execute()) {
                $lab_test_id = $this->db->insert_id;
                
                // Create notification
                $this->createNotification(
                    $doctor_id,
                    'lab_order',
                    'Lab Test Ordered',
                    'New lab test order has been placed',
                    'lab_tests',
                    $lab_test_id
                );
                
                return [
                    'success' => true,
                    'lab_test_id' => $lab_test_id,
                    'message' => 'Lab test ordered successfully'
                ];
            }
            
            throw new Exception("Failed to order lab test");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Record specimen collection
     */
    public function recordSpecimenCollection($lab_test_id, $specimen_notes = null) {
        try {
            $this->rbac->requirePermission('record_lab_specimen');
            
            $specimen_collected_date = date('Y-m-d H:i:s');
            $specimen_collected_by = $_SESSION['user_id'] ?? null;
            $status = 'specimen_collected';
            
            $stmt = $this->db->prepare("
                UPDATE lab_tests
                SET specimen_collected_date = ?, specimen_collected_by_id = ?,
                    specimen_notes = ?, status = ?, updated_at = NOW()
                WHERE lab_test_id = ?
            ");
            
            $stmt->bind_param('sisis', $specimen_collected_date, $specimen_collected_by, $specimen_notes, $status, $lab_test_id);
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'message' => 'Specimen collection recorded'
                ];
            }
            
            throw new Exception("Failed to record specimen collection");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Enter lab test results
     */
    public function enterLabResults($lab_test_id, $results_data) {
        try {
            $this->rbac->requirePermission('enter_lab_results');
            
            // Update lab test status
            $status = 'completed';
            $result_date = date('Y-m-d H:i:s');
            
            $stmt = $this->db->prepare("
                UPDATE lab_tests
                SET result_date = ?, status = ?, updated_at = NOW()
                WHERE lab_test_id = ?
            ");
            
            $stmt->bind_param('ssi', $result_date, $status, $lab_test_id);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to update lab test status");
            }
            
            // Insert individual results
            if (is_array($results_data)) {
                foreach ($results_data as $result) {
                    $this->insertResultValue($lab_test_id, $result);
                }
            }
            
            return [
                'success' => true,
                'message' => 'Lab results entered successfully'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Insert individual result value
     */
    private function insertResultValue($lab_test_id, $result_data) {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO lab_results (
                    lab_test_id, test_parameter, result_value,
                    result_value_text, unit, reference_range, abnormal_flag,
                    result_notes, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $abnormal_flag = $result_data['abnormal'] ?? 'normal';
            
            $stmt->bind_param(
                'isdsssss',
                $lab_test_id, $result_data['parameter'],
                $result_data['value'] ?? null,
                $result_data['value_text'] ?? null,
                $result_data['unit'] ?? null,
                $result_data['reference_range'] ?? null,
                $abnormal_flag,
                $result_data['notes'] ?? null
            );
            
            $stmt->execute();
            
        } catch (Exception $e) {
            error_log("Error inserting result value: " . $e->getMessage());
        }
    }
    
    /**
     * Release lab results to patient
     */
    public function releaseLabResults($lab_test_id) {
        try {
            $this->rbac->requirePermission('release_lab_results');
            
            // Get lab test and patient info
            $stmt = $this->db->prepare("
                SELECT lt.patient_id, ltt.test_name
                FROM lab_tests lt
                JOIN lab_test_templates ltt ON lt.template_id = ltt.template_id
                WHERE lt.lab_test_id = ?
            ");
            $stmt->bind_param('i', $lab_test_id);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_assoc();
            
            if (!$result) {
                throw new Exception("Lab test not found");
            }
            
            // Create notification for patient
            $this->createNotification(
                $result['patient_id'],
                'lab_result',
                'Lab Results Available',
                "Your " . $result['test_name'] . " results are ready. Please consult your doctor.",
                'lab_tests',
                $lab_test_id
            );
            
            return [
                'success' => true,
                'message' => 'Lab results released to patient'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get lab results
     */
    public function getLabResults($lab_test_id) {
        try {
            $this->rbac->requirePermission('view_lab_results');
            
            $stmt = $this->db->prepare("
                SELECT lt.*, ltt.test_name, ltt.test_category,
                       p.medical_record_number, p.first_name, p.last_name,
                       CONCAT(s.first_name, ' ', s.last_name) as ordered_by
                FROM lab_tests lt
                JOIN lab_test_templates ltt ON lt.template_id = ltt.template_id
                JOIN patients p ON lt.patient_id = p.patient_id
                LEFT JOIN staff s ON lt.ordered_by_id = s.staff_id
                WHERE lt.lab_test_id = ?
            ");
            
            $stmt->bind_param('i', $lab_test_id);
            $stmt->execute();
            $test_result = $stmt->get_result()->fetch_assoc();
            
            if (!$test_result) {
                throw new Exception("Lab test not found");
            }
            
            // Get individual results
            $stmt = $this->db->prepare("
                SELECT * FROM lab_results WHERE lab_test_id = ?
                ORDER BY created_at ASC
            ");
            $stmt->bind_param('i', $lab_test_id);
            $stmt->execute();
            $results_query = $stmt->get_result();
            
            $results = [];
            while ($row = $results_query->fetch_assoc()) {
                $results[] = $row;
            }
            
            $test_result['results'] = $results;
            
            return [
                'success' => true,
                'lab_test' => $test_result
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Create lab test template
     */
    public function createTestTemplate($test_code, $test_name, $test_category, $specimen_type, $reference_value_low, $reference_value_high, $reference_unit, $turnaround_minutes, $test_cost) {
        try {
            $this->rbac->requirePermission('manage_lab_inventory');
            
            $status = 'active';
            
            $stmt = $this->db->prepare("
                INSERT INTO lab_test_templates (
                    test_code, test_name, test_category, specimen_type,
                    reference_value_low, reference_value_high, reference_unit,
                    turnaround_time_minutes, test_cost, status, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->bind_param(
                'ssssddsdd',
                $test_code, $test_name, $test_category, $specimen_type,
                $reference_value_low, $reference_value_high, $reference_unit,
                $turnaround_minutes, $test_cost, $status
            );
            
            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'template_id' => $this->db->insert_id,
                    'message' => 'Test template created successfully'
                ];
            }
            
            throw new Exception("Failed to create test template");
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get pending lab tests
     */
    public function getPendingTests($limit = 50, $offset = 0) {
        try {
            $stmt = $this->db->prepare("
                SELECT lt.*, ltt.test_name, p.medical_record_number,
                       p.first_name, p.last_name,
                       CONCAT(s.first_name, ' ', s.last_name) as ordered_by
                FROM lab_tests lt
                JOIN lab_test_templates ltt ON lt.template_id = ltt.template_id
                JOIN patients p ON lt.patient_id = p.patient_id
                LEFT JOIN staff s ON lt.ordered_by_id = s.staff_id
                WHERE lt.status IN ('ordered', 'specimen_collected', 'in_progress')
                ORDER BY 
                    CASE WHEN lt.priority = 'stat' THEN 1
                         WHEN lt.priority = 'urgent' THEN 2
                         ELSE 3 END,
                    lt.order_date ASC
                LIMIT ? OFFSET ?
            ");
            
            $stmt->bind_param('ii', $limit, $offset);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $pending_tests = [];
            while ($row = $result->fetch_assoc()) {
                $pending_tests[] = $row;
            }
            
            return [
                'success' => true,
                'pending_tests' => $pending_tests,
                'count' => count($pending_tests)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get lab statistics/analytics
     */
    public function getLabStatistics($start_date, $end_date) {
        try {
            $this->rbac->requirePermission('generate_operational_reports');
            
            $stats = [];
            
            // Total tests
            $stmt = $this->db->prepare("
                SELECT COUNT(*) as total_tests,
                       COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed,
                       COUNT(CASE WHEN status = 'in_progress' THEN 1 END) as in_progress,
                       COUNT(CASE WHEN priority = 'stat' THEN 1 END) as stat_tests,
                       COUNT(CASE WHEN priority = 'urgent' THEN 1 END) as urgent_tests
                FROM lab_tests
                WHERE order_date BETWEEN ? AND ?
            ");
            $stmt->bind_param('ss', $start_date, $end_date);
            $stmt->execute();
            $stats['overview'] = $stmt->get_result()->fetch_assoc();
            
            // Tests by category
            $stmt = $this->db->prepare("
                SELECT ltt.test_category, COUNT(*) as count
                FROM lab_tests lt
                JOIN lab_test_templates ltt ON lt.template_id = ltt.template_id
                WHERE lt.order_date BETWEEN ? AND ?
                GROUP BY ltt.test_category
            ");
            $stmt->bind_param('ss', $start_date, $end_date);
            $stmt->execute();
            $category_result = $stmt->get_result();
            
            $categories = [];
            while ($row = $category_result->fetch_assoc()) {
                $categories[] = $row;
            }
            $stats['by_category'] = $categories;
            
            // Average turnaround time
            $stmt = $this->db->prepare("
                SELECT AVG(TIMESTAMPDIFF(MINUTE, lt.specimen_collected_date, lt.result_date)) as avg_turnaround
                FROM lab_tests lt
                WHERE lt.status = 'completed'
                AND lt.result_date BETWEEN ? AND ?
                AND lt.specimen_collected_date IS NOT NULL
            ");
            $stmt->bind_param('ss', $start_date, $end_date);
            $stmt->execute();
            $stats['turnaround'] = $stmt->get_result()->fetch_assoc();
            
            return [
                'success' => true,
                'statistics' => $stats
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
