<?php
// add_record.php - Add medical records for patients
require_once "security_init.php";

// Require authentication and doctor or admin role
requireAuth();
if ($_SESSION['user_role'] !== 'doctor' && $_SESSION['user_role'] !== 'admin') {
    header("Location: index.php?error=access_denied");
    exit();
}

$message = "";
$message_type = "";

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Invalid request. Please try again.";
        $message_type = "error";
    } else {
        $patient_id = intval($_POST["patient_id"] ?? 0);
        $record_date = trim($_POST["record_date"] ?? '');
        $record_description = trim($_POST["description"] ?? '');
        $record_title = trim($_POST["diagnosis"] ?? '');
        $record_type = trim($_POST["record_type"] ?? 'other');

        if($patient_id > 0 && !empty($record_date) && !empty($record_description)){
            // Verify patient exists and get patient_id from users
            $check_stmt = $conn->prepare("SELECT patient_id FROM patients WHERE user_id = ?");
            $check_stmt->bind_param("i", $patient_id);
            $check_stmt->execute();
            $result = $check_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $patient_data = $result->fetch_assoc();
                $actual_patient_id = $patient_data['patient_id'];
                
                $sql = "INSERT INTO medical_records (patient_id, record_date, record_title, record_description, record_type, created_at) 
                        VALUES (?, ?, ?, ?, ?, NOW())";
                
                $stmt = $conn->prepare($sql);
                if($stmt) {
                    $stmt->bind_param("issss", $actual_patient_id, $record_date, $record_title, $record_description, $record_type);
                    
                    if($stmt->execute()) {
                        $message = "Record added successfully!";
                        $message_type = "success";
                    } else {
                        $message = "Database error: " . $stmt->error;
                        $message_type = "error";
                    }
                    $stmt->close();
                } else {
                    $message = "Database error. Please try again.";
                    $message_type = "error";
                }
            } else {
                $message = "Patient not found.";
                $message_type = "error";
            }
            $check_stmt->close();
        } else {
            $message = "Please fill all required fields.";
            $message_type = "error";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Medical Record - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f5f5f5;
            font-family: Arial, sans-serif;
        }
        .container {
            max-width: 600px;
            margin: 40px auto;
            background: white;
            padding: 30px;
            border-radius: 5px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        h2 {
            color: #333;
            margin-bottom: 30px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            color: #555;
            font-weight: bold;
        }
        input, textarea {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 3px;
            font-family: Arial, sans-serif;
        }
        textarea {
            resize: vertical;
            min-height: 100px;
        }
        button {
            width: 100%;
            padding: 10px;
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            font-weight: bold;
        }
        button:hover {
            background-color: #0056b3;
        }
        .alert {
            margin-bottom: 20px;
        }
        .logout-link {
            float: right;
            margin-top: -50px;
            margin-bottom: 20px;
        }
        .logout-link a {
            color: #007bff;
            text-decoration: none;
        }
        .logout-link a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="logout-link">
        <a href="logout.php">Logout</a>
    </div>

    <h2>Add Medical Record</h2>

    <?php 
    if(!empty($message)) {
        $alert_class = ($message_type == 'success') ? 'alert-success' : 'alert-danger';
        echo '<div class="alert ' . $alert_class . '">' . htmlspecialchars($message) . '</div>';
    }
    ?>

    <form method="post" action="add_record.php">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

        <div class="form-group">
            <label for="patient_id">Patient ID:</label>
            <input type="number" name="patient_id" id="patient_id" required>
        </div>

        <div class="form-group">
            <label for="record_type">Record Type:</label>
            <select name="record_type" id="record_type" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 3px;">
                <option value="">-- Select Record Type --</option>
                <option value="lab_report">Lab Report</option>
                <option value="imaging_report">Imaging Report</option>
                <option value="prescription">Prescription</option>
                <option value="discharge_summary">Discharge Summary</option>
                <option value="operation_note">Operation Note</option>
                <option value="pathology_report">Pathology Report</option>
                <option value="other">Other</option>
            </select>
        </div>

        <div class="form-group">
            <label for="record_date">Record Date:</label>
            <input type="date" name="record_date" id="record_date" required>
        </div>

        <div class="form-group">
            <label for="diagnosis">Diagnosis (Optional):</label>
            <input type="text" name="diagnosis" id="diagnosis" placeholder="Enter diagnosis if applicable">
        </div>

        <div class="form-group">
            <label for="description">Description:</label>
            <textarea name="description" id="description" required placeholder="Enter medical record details"></textarea>
        </div>

        <button type="submit" value="Add Record">Add Record</button>
    </form>

    <div style="margin-top: 20px; text-align: center;">
        <a href="medical_records.php">View Medical Records</a>
    </div>

</div>
</body>
</html>