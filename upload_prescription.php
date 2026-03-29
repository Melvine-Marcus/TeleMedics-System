<?php
require_once "security_init.php";

// Require authentication and doctor role
requireAuth();
requireRole('doctor');

$message = "";
$message_type = "";

if(isset($_POST['upload'])){
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Invalid request. Please try again.";
        $message_type = "error";
    } else {
        $patient_id = intval($_POST['patient_id'] ?? 0);
        $doctor_id = $_SESSION['user_id'];

        // Check if patient exists
        $check_stmt = $conn->prepare("SELECT user_id FROM users WHERE user_id = ? AND role = 'patient'");
        $check_stmt->bind_param("i", $patient_id);
        $check_stmt->execute();

        if ($check_stmt->get_result()->num_rows === 0) {
            $message = "Patient not found.";
            $message_type = "error";
        } elseif (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $message = "File upload error. Please try again.";
            $message_type = "error";
        } else {
            $file = $_FILES['file'];
            $file_name = basename($file['name']);
            $file_size = $file['size'];
            $tmp_file = $file['tmp_name'];

            // Validate file size
            if ($file_size > MAX_FILE_SIZE) {
                $message = "File exceeds maximum size of 10MB.";
                $message_type = "error";
            } else {
                // Validate file extension
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                if (!in_array($file_ext, ALLOWED_FILE_TYPES)) {
                    $message = "File type not allowed. Allowed types: " . implode(", ", ALLOWED_FILE_TYPES);
                    $message_type = "error";
                } else {
                    // Create safe file name
                    $new_file_name = "prescription_" . $doctor_id . "_" . $patient_id . "_" . time() . "." . $file_ext;
                    $upload_folder = "uploads/prescriptions/";

                    // Create folder if it doesn't exist
                    if (!is_dir($upload_folder)) {
                        mkdir($upload_folder, 0755, true);
                    }

                    $file_path = $upload_folder . $new_file_name;

                    if (move_uploaded_file($tmp_file, $file_path)) {
                        // Save to database
                        $stmt = $conn->prepare("INSERT INTO prescriptions(patient_id, doctor_id, file_name, original_name, uploaded_at) 
                                               VALUES(?, ?, ?, ?, NOW())");
                        $stmt->bind_param("iiss", $patient_id, $doctor_id, $new_file_name, $file_name);
                        
                        if ($stmt->execute()) {
                            $message = "Prescription uploaded successfully!";
                            $message_type = "success";
                        } else {
                            $message = "Database error: " . $stmt->error;
                            $message_type = "error";
                            unlink($file_path); // Delete uploaded file if DB error
                        }
                        $stmt->close();
                    } else {
                        $message = "Failed to upload file. Please try again.";
                        $message_type = "error";
                    }
                }
            }
        }
        $check_stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Prescription - TeleMedics</title>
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
        input {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 3px;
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
        .file-info {
            background-color: #f9f9f9;
            padding: 10px;
            border-radius: 3px;
            margin-top: 10px;
            font-size: 0.9em;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="logout-link">
        <a href="logout.php">Logout</a>
    </div>

    <h2>Upload Prescription</h2>

    <?php 
    if(!empty($message)) {
        $alert_class = ($message_type == 'success') ? 'alert-success' : 'alert-danger';
        echo '<div class="alert ' . $alert_class . '">' . htmlspecialchars($message) . '</div>';
    }
    ?>

    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

        <div class="form-group">
            <label for="patient_id">Patient ID:</label>
            <input type="number" name="patient_id" id="patient_id" placeholder="Enter patient ID" required>
        </div>

        <div class="form-group">
            <label for="file">Select File:</label>
            <input type="file" name="file" id="file" required accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.gif">
            <div class="file-info">
                <strong>Max file size:</strong> 10MB<br>
                <strong>Allowed types:</strong> PDF, DOC, DOCX, JPG, PNG, GIF
            </div>
        </div>

        <button type="submit" name="upload">Upload Prescription</button>
    </form>

</div>
</body>
</html>