<?php
/**
 * RESTful API Endpoints
 * Integration points for external systems and mobile applications
 */

class APIHandler {
    private $db;
    private $rbac;
    private $methods = ['GET', 'POST', 'PUT', 'DELETE', 'PATCH'];
    private $api_version = '1.0';
    private $request_method;
    private $request_path;
    private $request_data;
    
    public function __construct($db, $rbac) {
        $this->db = $db;
        $this->rbac = $rbac;
        $this->request_method = $_SERVER['REQUEST_METHOD'];
        $this->request_path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $this->request_data = $this->parseRequest();
    }
    
    /**
     * Parse incoming request
     */
    private function parseRequest() {
        $data = null;
        
        switch ($this->request_method) {
            case 'GET':
                $data = $_GET;
                break;
            case 'POST':
            case 'PUT':
            case 'PATCH':
                $data = json_decode(file_get_contents('php://input'), true);
                if ($_SERVER['CONTENT_TYPE'] === 'application/x-www-form-urlencoded') {
                    parse_str(file_get_contents('php://input'), $data);
                }
                break;
        }
        
        return $data ?? [];
    }
    
    /**
     * Authenticate API request
     */
    private function authenticateRequest() {
        $headers = getallheaders();
        
        if (!isset($headers['Authorization'])) {
            $this->sendError('Unauthorized', 401);
            return false;
        }
        
        $auth_header = $headers['Authorization'];
        
        if (strpos($auth_header, 'Bearer ') === 0) {
            $token = substr($auth_header, 7);
            return $this->validateToken($token);
        }
        
        return false;
    }
    
    /**
     * Validate API token
     */
    private function validateToken($token) {
        // Validate JWT or API key
        // For now, validate against sessions
        
        $stmt = $this->db->prepare("
            SELECT user_id FROM users
            WHERE user_id = ? AND status = 'active'
        ");
        
        // In real implementation, validate JWT token and extract user_id
        // For now, return basic validation
        return true;
    }
    
    /**
     * Route API requests
     */
    public function handleRequest() {
        // Set response headers
        header('Content-Type: application/json');
        header('X-API-Version: ' . $this->api_version);
        
        // Authenticate
        if (!$this->authenticateRequest()) {
            $this->sendError('Authentication failed', 401);
            exit;
        }
        
        // Route request
        $path_parts = explode('/', trim($this->request_path, '/'));
        
        // Remove api version if present
        if (strpos($path_parts[0], 'api') === 0) {
            array_shift($path_parts);
        }
        
        $endpoint = $path_parts[0] ?? null;
        $resource_id = $path_parts[1] ?? null;
        $action = $path_parts[2] ?? null;
        
        switch ($endpoint) {
            case 'patients':
                $this->handlePatientEndpoints($resource_id, $action);
                break;
            case 'appointments':
                $this->handleAppointmentEndpoints($resource_id, $action);
                break;
            case 'prescriptions':
                $this->handlePrescriptionEndpoints($resource_id, $action);
                break;
            case 'lab-tests':
                $this->handleLabEndpoints($resource_id, $action);
                break;
            case 'invoices':
                $this->handleBillingEndpoints($resource_id, $action);
                break;
            case 'staff':
                $this->handleStaffEndpoints($resource_id, $action);
                break;
            case 'admissions':
                $this->handleAdmissionEndpoints($resource_id, $action);
                break;
            default:
                $this->sendError('Endpoint not found', 404);
        }
    }
    
    /**
     * Handle patient endpoints
     */
    private function handlePatientEndpoints($patient_id = null, $action = null) {
        try {
            if ($this->request_method === 'GET' && !$patient_id) {
                // Get all patients
                $stmt = $this->db->prepare("
                    SELECT patient_id, medical_record_number, first_name, last_name,
                           date_of_birth, gender, phone FROM patients
                    LIMIT 100
                ");
                $stmt->execute();
                $patients = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $this->sendSuccess($patients);
                
            } elseif ($this->request_method === 'GET' && $patient_id) {
                // Get patient by ID
                $stmt = $this->db->prepare("SELECT * FROM patients WHERE patient_id = ?");
                $stmt->bind_param('i', $patient_id);
                $stmt->execute();
                $patient = $stmt->get_result()->fetch_assoc();
                
                if ($patient) {
                    $this->sendSuccess($patient);
                } else {
                    $this->sendError('Patient not found', 404);
                }
                
            } elseif ($this->request_method === 'POST') {
                // Create patient
                $required = ['first_name', 'last_name', 'date_of_birth', 'gender'];
                if (!$this->validateRequired($required)) {
                    $this->sendError('Missing required fields', 400);
                    return;
                }
                
                $stmt = $this->db->prepare("
                    INSERT INTO patients (first_name, last_name, date_of_birth, gender, 
                                        medical_record_number, registration_date)
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                
                $mrn = 'MRN-' . time();
                $stmt->bind_param(
                    'sssss',
                    $this->request_data['first_name'],
                    $this->request_data['last_name'],
                    $this->request_data['date_of_birth'],
                    $this->request_data['gender'],
                    $mrn
                );
                
                if ($stmt->execute()) {
                    $this->sendSuccess(
                        ['patient_id' => $this->db->insert_id, 'mrn' => $mrn],
                        'Patient created',
                        201
                    );
                } else {
                    $this->sendError('Failed to create patient', 500);
                }
                
            } elseif ($this->request_method === 'PUT' && $patient_id) {
                // Update patient
                $update_fields = [];
                $values = [];
                $types = '';
                
                foreach ($this->request_data as $field => $value) {
                    if (in_array($field, ['first_name', 'last_name', 'phone'])) {
                        $update_fields[] = "$field = ?";
                        $values[] = $value;
                        $types .= 's';
                    }
                }
                
                if (empty($update_fields)) {
                    $this->sendError('No valid fields to update', 400);
                    return;
                }
                
                $values[] = $patient_id;
                $types .= 'i';
                
                $query = "UPDATE patients SET " . implode(', ', $update_fields) . " WHERE patient_id = ?";
                $stmt = $this->db->prepare($query);
                $stmt->bind_param($types, ...$values);
                
                if ($stmt->execute()) {
                    $this->sendSuccess(null, 'Patient updated');
                } else {
                    $this->sendError('Failed to update patient', 500);
                }
            }
            
        } catch (Exception $e) {
            $this->sendError($e->getMessage(), 500);
        }
    }
    
    /**
     * Handle appointment endpoints
     */
    private function handleAppointmentEndpoints($appointment_id = null, $action = null) {
        try {
            if ($this->request_method === 'GET' && !$appointment_id) {
                // Get appointments
                $patient_id = $this->request_data['patient_id'] ?? null;
                
                if ($patient_id) {
                    $stmt = $this->db->prepare("
                        SELECT * FROM appointments WHERE patient_id = ?
                        ORDER BY appointment_datetime DESC LIMIT 50
                    ");
                    $stmt->bind_param('i', $patient_id);
                } else {
                    $stmt = $this->db->prepare("
                        SELECT * FROM appointments
                        ORDER BY appointment_datetime DESC LIMIT 50
                    ");
                }
                
                $stmt->execute();
                $appointments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $this->sendSuccess($appointments);
                
            } elseif ($this->request_method === 'GET' && $appointment_id) {
                // Get appointment details
                $stmt = $this->db->prepare("
                    SELECT a.*, p.first_name, p.last_name,
                           CONCAT(s.first_name, ' ', s.last_name) as doctor_name
                    FROM appointments a
                    JOIN patients p ON a.patient_id = p.patient_id
                    JOIN staff s ON a.doctor_id = s.staff_id
                    WHERE a.appointment_id = ?
                ");
                $stmt->bind_param('i', $appointment_id);
                $stmt->execute();
                $appointment = $stmt->get_result()->fetch_assoc();
                
                if ($appointment) {
                    $this->sendSuccess($appointment);
                } else {
                    $this->sendError('Appointment not found', 404);
                }
                
            } elseif ($this->request_method === 'POST') {
                // Book appointment
                $required = ['patient_id', 'doctor_id', 'appointment_date', 'appointment_time'];
                if (!$this->validateRequired($required)) {
                    $this->sendError('Missing required fields', 400);
                    return;
                }
                
                $appointment_datetime = $this->request_data['appointment_date'] . ' ' . $this->request_data['appointment_time'];
                
                $stmt = $this->db->prepare("
                    INSERT INTO appointments (patient_id, doctor_id, appointment_date, 
                                            appointment_time, appointment_datetime, status)
                    VALUES (?, ?, ?, ?, ?, 'scheduled')
                ");
                
                $stmt->bind_param(
                    'iisss',
                    $this->request_data['patient_id'],
                    $this->request_data['doctor_id'],
                    $this->request_data['appointment_date'],
                    $this->request_data['appointment_time'],
                    $appointment_datetime
                );
                
                if ($stmt->execute()) {
                    $this->sendSuccess(
                        ['appointment_id' => $this->db->insert_id],
                        'Appointment booked',
                        201
                    );
                } else {
                    $this->sendError('Failed to book appointment', 500);
                }
            }
            
        } catch (Exception $e) {
            $this->sendError($e->getMessage(), 500);
        }
    }
    
    /**
     * Handle prescription endpoints
     */
    private function handlePrescriptionEndpoints($prescription_id = null, $action = null) {
        try {
            if ($this->request_method === 'GET' && $prescription_id) {
                $stmt = $this->db->prepare("
                    SELECT p.*, CONCAT(s.first_name, ' ', s.last_name) as prescribed_by
                    FROM prescriptions p
                    JOIN staff s ON p.prescribed_by_id = s.staff_id
                    WHERE p.prescription_id = ?
                ");
                $stmt->bind_param('i', $prescription_id);
                $stmt->execute();
                $prescription = $stmt->get_result()->fetch_assoc();
                
                if ($prescription) {
                    // Get prescription items
                    $stmt = $this->db->prepare("
                        SELECT * FROM prescription_items WHERE prescription_id = ?
                    ");
                    $stmt->bind_param('i', $prescription_id);
                    $stmt->execute();
                    $prescription['items'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    
                    $this->sendSuccess($prescription);
                } else {
                    $this->sendError('Prescription not found', 404);
                }
            }
            
        } catch (Exception $e) {
            $this->sendError($e->getMessage(), 500);
        }
    }
    
    /**
     * Handle lab test endpoints
     */
    private function handleLabEndpoints($test_id = null, $action = null) {
        // Implement lab endpoints
    }
    
    /**
     * Handle billing endpoints
     */
    private function handleBillingEndpoints($invoice_id = null, $action = null) {
        // Implement billing endpoints
    }
    
    /**
     * Handle staff endpoints
     */
    private function handleStaffEndpoints($staff_id = null, $action = null) {
        // Implement staff endpoints
    }
    
    /**
     * Handle admission endpoints
     */
    private function handleAdmissionEndpoints($admission_id = null, $action = null) {
        // Implement admission endpoints
    }
    
    /**
     * Validate required fields
     */
    private function validateRequired($required_fields) {
        foreach ($required_fields as $field) {
            if (!isset($this->request_data[$field]) || empty($this->request_data[$field])) {
                return false;
            }
        }
        return true;
    }
    
    /**
     * Send success response
     */
    private function sendSuccess($data = null, $message = 'Success', $status_code = 200) {
        http_response_code($status_code);
        echo json_encode([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    }
    
    /**
     * Send error response
     */
    private function sendError($message, $status_code = 400) {
        http_response_code($status_code);
        echo json_encode([
            'success' => false,
            'message' => $message,
            'error_code' => $status_code,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    }
}
?>
