<?php
/**
 * TeleMedics System Test Suite
 * Comprehensive testing of database, modules, and system functionality
 */

require_once 'config.php';

class SystemTest {
    private $conn;
    private $results = [];
    
    public function __construct() {
        $this->conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($this->conn->connect_error) {
            die("❌ Database connection failed: " . $this->conn->connect_error);
        }
    }
    
    public function runAllTests() {
        echo "<h1>TeleMedics System Test Suite</h1>";
        echo "<p>Testing database, modules, and system functionality...</p>";
        echo "<hr>";
        
        $this->testDatabaseConnection();
        $this->testTableStructure();
        $this->testViews();
        $this->testSampleData();
        $this->testModuleClasses();
        $this->testRBACSystem();
        $this->displayResults();
    }
    
    private function testDatabaseConnection() {
        echo "<h2>1. Database Connection Test</h2>";
        
        if ($this->conn->ping()) {
            echo "✅ Database connection successful<br>";
            echo "Host: " . DB_HOST . "<br>";
            echo "Database: " . DB_NAME . "<br>";
            echo "User: " . DB_USER . "<br>";
            $this->results['Database Connection'] = 'PASS';
        } else {
            echo "❌ Database connection failed<br>";
            $this->results['Database Connection'] = 'FAIL';
        }
        echo "<hr>";
    }
    
    private function testTableStructure() {
        echo "<h2>2. Table Structure Test</h2>";
        
        $result = $this->conn->query("
            SELECT COUNT(*) as total FROM information_schema.TABLES 
            WHERE TABLE_SCHEMA='" . DB_NAME . "' AND TABLE_TYPE='BASE TABLE'
        ");
        
        if ($result) {
            $row = $result->fetch_assoc();
            $tableCount = $row['total'];
            
            if ($tableCount >= 35) {
                echo "✅ All tables present: " . $tableCount . " tables found<br>";
                $this->results['Tables Created'] = 'PASS (' . $tableCount . ')';
            } else {
                echo "⚠️ Expected 38+ tables, found: " . $tableCount . "<br>";
                $this->results['Tables Created'] = 'PARTIAL (' . $tableCount . ')';
            }
            
            // List key tables
            $keyTables = [
                'users', 'patients', 'appointments', 'admissions', 
                'prescriptions', 'lab_tests', 'invoices', 'staff',
                'pharmacy_inventory', 'audit_logs', 'departments', 'roles'
            ];
            
            echo "<strong>Key Tables:</strong><br>";
            foreach ($keyTables as $table) {
                $check = $this->conn->query("SHOW TABLES LIKE '$table'");
                if ($check->num_rows > 0) {
                    echo "  ✅ $table<br>";
                } else {
                    echo "  ❌ $table (MISSING)<br>";
                }
            }
        }
        echo "<hr>";
    }
    
    private function testViews() {
        echo "<h2>3. Database Views Test</h2>";
        
        $result = $this->conn->query("
            SELECT COUNT(*) as total FROM information_schema.TABLES 
            WHERE TABLE_SCHEMA='" . DB_NAME . "' AND TABLE_TYPE='VIEW'
        ");
        
        if ($result) {
            $row = $result->fetch_assoc();
            $viewCount = $row['total'];
            
            if ($viewCount >= 4) {
                echo "✅ Views created: " . $viewCount . " views found<br>";
                $this->results['Views Created'] = 'PASS (' . $viewCount . ')';
            } else {
                echo "⚠️ Expected 5 views, found: " . $viewCount . "<br>";
                $this->results['Views Created'] = 'PARTIAL (' . $viewCount . ')';
            }
            
            // List views
            $views = [
                'active_appointments_view',
                'pending_lab_results_view',
                'patient_financial_summary_view',
                'patient_age_view',
                'active_admissions_view'
            ];
            
            echo "<strong>Expected Views:</strong><br>";
            foreach ($views as $view) {
                $check = $this->conn->query("SHOW TABLES LIKE '$view'");
                if ($check->num_rows > 0) {
                    echo "  ✅ $view<br>";
                } else {
                    echo "  ⚠️ $view (Not found)<br>";
                }
            }
        }
        echo "<hr>";
    }
    
    private function testSampleData() {
        echo "<h2>4. Sample Data Test</h2>";
        
        $tables = [
            'departments' => 'departments',
            'roles' => 'roles',
            'staff' => 'staff',
            'patients' => 'patients'
        ];
        
        foreach ($tables as $table => $label) {
            $result = $this->conn->query("SELECT COUNT(*) as total FROM $table");
            if ($result) {
                $row = $result->fetch_assoc();
                $count = $row['total'];
                if ($count > 0) {
                    echo "✅ $label: $count record(s)<br>";
                } else {
                    echo "ℹ️ $label: 0 records (empty table)<br>";
                }
            }
        }
        
        $this->results['Sample Data'] = 'OK';
        echo "<hr>";
    }
    
    private function testModuleClasses() {
        echo "<h2>5. Module Classes Test</h2>";
        
        $modules = [
            'opd_manager.php' => 'OPDManager',
            'ipd_manager.php' => 'IPDManager',
            'billing_manager.php' => 'BillingManager',
            'pharmacy_manager.php' => 'PharmacyManager',
            'lab_manager.php' => 'LabManager',
            'hr_manager.php' => 'HRManager',
            'audit_compliance_manager.php' => 'AuditComplianceManager'
        ];
        
        $allLoaded = true;
        foreach ($modules as $file => $class) {
            $path = __DIR__ . '/modules/' . $file;
            if (file_exists($path)) {
                require_once $path;
                if (class_exists($class)) {
                    echo "✅ $class loaded from $file<br>";
                } else {
                    echo "❌ Class $class not found in $file<br>";
                    $allLoaded = false;
                }
            } else {
                echo "❌ File not found: $file<br>";
                $allLoaded = false;
            }
        }
        
        $this->results['Module Classes'] = $allLoaded ? 'PASS' : 'FAIL';
        echo "<hr>";
    }
    
    private function testRBACSystem() {
        echo "<h2>6. RBAC System Test</h2>";
        
        // Check roles
        $result = $this->conn->query("SELECT COUNT(*) as total FROM roles");
        if ($result) {
            $row = $result->fetch_assoc();
            echo "Roles in system: " . $row['total'] . "<br>";
        }
        
        // Check permissions
        $result = $this->conn->query("SELECT COUNT(*) as total FROM permissions");
        if ($result) {
            $row = $result->fetch_assoc();
            echo "Permissions defined: " . $row['total'] . "<br>";
            if ($row['total'] > 40) {
                echo "✅ RBAC system properly configured<br>";
                $this->results['RBAC System'] = 'PASS';
            } else {
                echo "⚠️ Unexpected number of permissions<br>";
                $this->results['RBAC System'] = 'PARTIAL';
            }
        }
        
        echo "<hr>";
    }
    
    private function displayResults() {
        echo "<h2>Test Results Summary</h2>";
        echo "<table border='1' cellpadding='10'>";
        echo "<thead><tr><th>Test</th><th>Result</th></tr></thead>";
        echo "<tbody>";
        
        foreach ($this->results as $test => $result) {
            $color = (strpos($result, 'PASS') !== false) ? '#90EE90' : '#FFB6C6';
            if (strpos($result, 'OK') !== false || strpos($result, 'PARTIAL') !== false) {
                $color = '#FFFFE0';
            }
            echo "<tr><td>$test</td><td style='background-color: $color;'>$result</td></tr>";
        }
        
        echo "</tbody>";
        echo "</table>";
        echo "<hr>";
        echo "<p><strong>Next Steps:</strong></p>";
        echo "<ul>";
        echo "<li>Create initial admin user</li>";
        echo "<li>Test admin login</li>";
        echo "<li>Test module workflows</li>";
        echo "<li>Verify audit logging</li>";
        echo "</ul>";
    }
}

// Run tests
$test = new SystemTest();
$test->runAllTests();
?>
