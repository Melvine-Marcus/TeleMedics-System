<?php
require_once "config.php";
require_once __DIR__ . "/includes/AuthHelper.php";
require_once __DIR__ . "/includes/RateLimiter.php";
require_once __DIR__ . "/includes/SecurityValidator.php";

// Validate and sanitize form data
function validateFormData($data, $rules) {
    $validator = new SecurityValidator($GLOBALS['conn']);
    $sanitized = [];
    $errors = [];
    $valid = true;

    foreach ($rules as $field => $rule) {
        $value = $data[$field] ?? '';
        $sanitized[$field] = htmlspecialchars(trim($value), ENT_QUOTES, 'UTF-8');

        switch ($rule['type']) {
            case 'email':
                if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = $rule['error'] ?? "Invalid email format";
                    $valid = false;
                }
                break;
            case 'password':
                if (strlen($value) < 6) {
                    $errors[] = $rule['error'] ?? "Password must be at least 6 characters";
                    $valid = false;
                }
                break;
            case 'required':
                if (empty($value)) {
                    $errors[] = $rule['error'] ?? "$field is required";
                    $valid = false;
                }
                break;
        }
    }

    return ['valid' => $valid, 'data' => $sanitized, 'errors' => $errors];
}

// Generate CSRF token if not exists
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Check rate limiting for registration
$rate_limiter = new RateLimiter($conn, $_SERVER['REMOTE_ADDR']);
$rate_check = $rate_limiter->checkLimit('register', 3, 3600); // 3 registrations per hour

$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$rate_check['limited']) {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errors[] = "Invalid request. Please try again.";
        AuthHelper::logActivity($conn, null, 'CSRF Attempt', 'Invalid CSRF token in registration', $_SERVER['REMOTE_ADDR']);
    } else {
        $fullname = trim($_POST['fullname'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $role = in_array($_POST['role'] ?? 'patient', ['patient', 'doctor'], true) ? $_POST['role'] : 'patient';
        $id_type = trim($_POST['id_type'] ?? '');
        $id_number = trim($_POST['id_number'] ?? '');

        // Validate form data
        $validation_rules = [
            'fullname' => ['type' => 'required', 'error' => 'Full name is required'],
            'email' => ['type' => 'email', 'error' => 'Valid email is required'],
            'password' => ['type' => 'password', 'error' => 'Password must be strong and secure']
        ];

        $validation = validateFormData(['fullname' => $fullname, 'email' => $email, 'password' => $password], $validation_rules);

        if (!$validation['valid']) {
            $errors = array_merge($errors, $validation['errors']);
        }

        if ($password !== $confirm_password) {
            $errors[] = "Passwords do not match.";
        }

        if (empty($fullname) || count(explode(' ', trim($fullname))) < 2) {
            $errors[] = "Please enter both first and last name.";
        }

        // Validate government ID (required for patients)
        if ($role === 'patient') {
            if (empty($id_type)) {
                $errors[] = "Government ID type is required for patient registration.";
            } elseif (empty($id_number)) {
                $errors[] = "Government ID number is required for patient registration.";
            } elseif (strlen($id_number) < 5) {
                $errors[] = "Please enter a valid ID number.";
            }

            // Check if ID is already registered
            if (!empty($id_number)) {
                $id_check = $conn->prepare("SELECT patient_id FROM patients WHERE national_id = ? OR passport_number = ?");
                if ($id_check) {
                    $id_check->bind_param("ss", $id_number, $id_number);
                    $id_check->execute();
                    $id_check->store_result();
                    if ($id_check->num_rows > 0) {
                        $errors[] = "This government ID is already registered in our system. Please use a different ID or login if you already have an account.";
                    }
                    $id_check->close();
                }
            }
        }

        if (empty($errors)) {
            $name_parts = explode(' ', $fullname, 2);
            $first_name = $name_parts[0];
            $last_name = $name_parts[1];
            $username = $email; // Use email as username

            $password_hash = password_hash($password, PASSWORD_BCRYPT);

            // Check if email exists
            $check = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
            if (!$check) {
                $errors[] = "Database error. Please try again.";
            } else {
                $check->bind_param("s", $email);
                $check->execute();
                $check->store_result();

                if ($check->num_rows > 0) {
                    $errors[] = "Email already registered. Please <a href='login.php'>login here</a> or use a different email.";
                } else {
                    $stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, password_hash, username, role) VALUES (?, ?, ?, ?, ?, ?)");
                    if (!$stmt) {
                        $errors[] = "Database error. Please try again.";
                    } else {
                        $stmt->bind_param("ssssss", $first_name, $last_name, $email, $password_hash, $username, $role);

                        if ($stmt->execute()) {
                            $user_id = $conn->insert_id;

                            // If patient role, create patient record with government ID
                            if ($role === 'patient') {
                                // Generate medical record number
                                $mrn = strtoupper(substr($first_name, 0, 2) . substr($last_name, 0, 2)) . date('YmdHis');
                                
                                // Store ID based on type
                                $national_id = ($id_type === 'national_id') ? $id_number : NULL;
                                $passport_number = ($id_type === 'passport') ? $id_number : NULL;

                                $patient_stmt = $conn->prepare("INSERT INTO patients (user_id, medical_record_number, first_name, last_name, national_id, passport_number, registration_date) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                                if ($patient_stmt) {
                                    $patient_stmt->bind_param("isssss", $user_id, $mrn, $first_name, $last_name, $national_id, $passport_number);
                                    if (!$patient_stmt->execute()) {
                                        error_log("Patient creation failed: " . $patient_stmt->error);
                                    }
                                    $patient_stmt->close();
                                }
                            }

                            // Record successful registration
                            $rate_limiter->recordAttempt('register', true);

                            // Log the registration
                            AuthHelper::logActivity($conn, $user_id, 'Registration', "User registered as $role with government ID verification", $_SERVER['REMOTE_ADDR']);

                            $success = true;
                        } else {
                            $errors[] = "Registration failed. Please try again.";
                        }
                        $stmt->close();
                    }
                }
                $check->close();
            }
        }
    }
} elseif ($rate_check['limited']) {
    $errors[] = "Registration limit exceeded. Please try again later.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #0055cc, #00b4b4);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: Arial, sans-serif;
        }
        .register-card {
            background: white;
            padding: 40px;
            border-radius: 10px;
            width: 100%;
            max-width: 450px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        h2 {
            color: #333;
            text-align: center;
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
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 3px;
            box-sizing: border-box;
        }
        input:focus {
            outline: none;
            border-color: #0055cc;
            box-shadow: 0 0 5px rgba(0, 85, 204, 0.3);
        }
        button {
            width: 100%;
            padding: 12px;
            background-color: #0055cc;
            color: white;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            font-weight: bold;
            font-size: 1em;
            margin-top: 20px;
        }
        button:hover {
            background-color: #004399;
        }
        .alert {
            margin-bottom: 20px;
        }
        .login-link {
            text-align: center;
            margin-top: 20px;
        }
        .login-link a {
            color: #0055cc;
            text-decoration: none;
        }
        .login-link a:hover {
            text-decoration: underline;
        }
        .success-message {
            text-align: center;
            padding: 20px;
            background-color: #d4edda;
            border: 1px solid #c3e6cb;
            border-radius: 5px;
            color: #155724;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>

<div class="register-card">
    <h2>Create Account</h2>

    <?php if ($success): ?>
    <div class="success-message">
        <strong>✓ Registration Successful!</strong>
        <p>Your account has been created. You can now <a href="login.php">login here</a>.</p>
    </div>
    <?php else: ?>

    <?php if ($rate_check['limited']): ?>
    <div class="alert alert-warning">
        Registration limit exceeded. Please try again later (<?php echo ceil($rate_check['reset_in'] / 60); ?> minutes remaining).
    </div>
    <?php else: ?>

    <?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $error): ?>
            <div>• <?php echo htmlspecialchars($error); ?></div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

        <div class="form-group">
            <label for="fullname">Full Name</label>
            <input type="text" id="fullname" name="fullname" placeholder="First and Last Name" required>
        </div>

        <div class="form-group">
            <label for="email">Email Address</label>
            <input type="email" id="email" name="email" placeholder="your@email.com" required>
        </div>

        <div class="form-group">
            <label for="role">Register as</label>
            <select id="role" name="role" class="form-control" onchange="toggleGovernmentID()" required>
                <option value="patient" selected>Patient</option>
                <option value="doctor">Doctor</option>
            </select>
        </div>

        <!-- Government ID Section (shown only for patients) -->
        <div id="gov-id-section" style="border: 1px solid #e0e0e0; padding: 15px; border-radius: 5px; margin: 10px 0; background-color: #fafafa;">
            <p style="margin: 0 0 10px 0; color: #666; font-weight: bold;">🆔 Government Issued ID Verification</p>
            <p style="margin: 0 0 15px 0; color: #888; font-size: 0.9em;">Required to prevent duplicate accounts and ensure proper patient identification</p>
            
            <div class="form-group">
                <label for="id_type">ID Type <span style="color: red;">*</span></label>
                <select id="id_type" name="id_type" class="form-control" required>
                    <option value="">-- Select ID Type --</option>
                    <option value="national_id">National ID / Citizen Card</option>
                    <option value="passport">Passport</option>
                </select>
            </div>

            <div class="form-group">
                <label for="id_number">ID Number <span style="color: red;">*</span></label>
                <input type="text" id="id_number" name="id_number" placeholder="Enter your government ID number" required pattern=".{5,}" title="ID number must be at least 5 characters">
                <small style="color: #999; display: block; margin-top: 5px;">✓ Securely stored to prevent duplicate accounts and ensure patient integrity</small>
            </div>
        </div>

        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" placeholder="At least 6 characters" required>
        </div>

        <div class="form-group">
            <label for="confirm_password">Confirm Password</label>
            <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter your password" required>
        </div>

        <button type="submit">Create Account</button>
    </form>

    <div class="login-link">
        Already have an account? <a href="login.php">Login here</a>
    </div>

    <script>
        function toggleGovernmentID() {
            const role = document.getElementById('role').value;
            const govIdSection = document.getElementById('gov-id-section');
            const idTypeSelect = document.getElementById('id_type');
            const idNumberInput = document.getElementById('id_number');
            
            if (role === 'patient') {
                govIdSection.style.display = 'block';
                idTypeSelect.required = true;
                idNumberInput.required = true;
            } else {
                govIdSection.style.display = 'none';
                idTypeSelect.required = false;
                idNumberInput.required = false;
            }
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            toggleGovernmentID();
        });
    </script>

    <?php endif; ?>
    <?php endif; ?>
</div>

</body>
</html>