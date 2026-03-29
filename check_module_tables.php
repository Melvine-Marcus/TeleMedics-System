<?php
require_once 'config.php';

// Check if modules table exists
$check = $conn->query("SHOW TABLES LIKE 'modules'");

if ($check->num_rows > 0) {
    echo "✅ modules table EXISTS\n";
    
    // Show table structure
    $structure = $conn->query("DESCRIBE modules");
    echo "\nTable columns:\n";
    while ($col = $structure->fetch_assoc()) {
        echo "  - " . $col['Field'] . " (" . $col['Type'] . ")\n";
    }
} else {
    echo "❌ modules table MISSING - Creating it now...\n";
    
    // Create modules table without FK to admin (will add if admin table structure correct)
    $sql = "CREATE TABLE IF NOT EXISTS modules (
        module_id INT PRIMARY KEY AUTO_INCREMENT,
        module_name VARCHAR(50) UNIQUE NOT NULL,
        module_slug VARCHAR(50) UNIQUE NOT NULL,
        module_file VARCHAR(100) NOT NULL,
        description TEXT,
        is_active BOOLEAN DEFAULT 1,
        is_initialized BOOLEAN DEFAULT 0,
        initialized_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        initialized_by_id INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_active (is_active),
        INDEX idx_initialized (is_initialized)
    )";
    
    if ($conn->query($sql)) {
        echo "✅ modules table created successfully\n";
    } else {
        echo "❌ Error creating modules table: " . $conn->error . "\n";
    }
}

// Check module_managers table
$check_managers = $conn->query("SHOW TABLES LIKE 'module_managers'");
if ($check_managers->num_rows > 0) {
    echo "\n✅ module_managers table EXISTS\n";
} else {
    echo "\n❌ module_managers table MISSING - Creating it now...\n";
    
    $sql_managers = "CREATE TABLE IF NOT EXISTS module_managers (
        manager_id INT PRIMARY KEY AUTO_INCREMENT,
        admin_id INT NOT NULL,
        module_id INT NOT NULL,
        assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uk_admin_module (admin_id, module_id),
        FOREIGN KEY (module_id) REFERENCES modules(module_id) ON DELETE CASCADE
    )";
    
    if ($conn->query($sql_managers)) {
        echo "✅ module_managers table created successfully\n";
    } else {
        echo "❌ Error creating module_managers table: " . $conn->error . "\n";
    }
}

echo "\n✅ Database tables ready for module initialization\n";
?>
