<?php
require_once "security_init.php";

// Only admin users can register doctors
requireAuth();
requireRole('admin');

$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $errors[] = "Invalid request. Please try again.";
    } else {
        $fullname = trim($_POST['fullname'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $role = 'doctor';

        // Split fullname into first and last name
        $name_parts = explode(' ', $fullname, 2);
        $first_name = $name_parts[0] ?? '';
        $last_name = $name_parts[1] ?? '';

        $username = $email;

        // Validation
        if (empty($fullname)) {
            $errors[] = "Full name is required.";
        } elseif (count($name_parts) < 2) {
            $errors[] = "Please enter both first and last name.";
        }

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Valid email is required.";
        }

        if (empty($password) || strlen($password) < 6) {
            $errors[] = "Password must be at least 6 characters.";
        }

        if ($password !== $confirm_password) {
            $errors[] = "Passwords do not match.";
        }

        if (empty($errors)) {
            $hashed_password = password_hash($password, PASSWORD_BCRYPT);

            $check = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
            if (!$check) {
                $errors[] = "Database error. Please try again.";
            } else {
                $check->bind_param("s", $email);
                $check->execute();
                $check->store_result();

                if ($check->num_rows > 0) {
                    $errors[] = "Email already registered.";
                } else {
                    $stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, password_hash, username, role) VALUES (?, ?, ?, ?, ?, ?)");
                    if (!$stmt) {
                        $errors[] = "Database error. Please try again.";
                    } else {
                        $stmt->bind_param("ssssss", $first_name, $last_name, $email, $hashed_password, $username, $role);
                        if ($stmt->execute()) {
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
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doctor Registration - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body style="background: linear-gradient(135deg, #0055cc, #00b4b4); min-height: 100vh; display: flex; align-items: center; justify-content: center;">
<div class="register-card" style="background: white; padding: 40px; border-radius: 10px; width: 100%; max-width: 450px; box-shadow: 0 10px 30px rgba(0,0,0,0.2);">
    <h2 class="text-center">Doctor Signup</h2>

    <?php if ($success): ?>
    <div class="alert alert-success">
        <strong>✓ Registration Successful!</strong>
        <p>Your doctor account has been created. You can now <a href="login.php">login here</a>.</p>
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

        <div class="mb-3">
            <label class="form-label" for="fullname">Full Name</label>
            <input class="form-control" type="text" id="fullname" name="fullname" placeholder="First and Last Name" required>
        </div>

        <div class="mb-3">
            <label class="form-label" for="email">Email Address</label>
            <input class="form-control" type="email" id="email" name="email" placeholder="your@email.com" required>
        </div>

        <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" type="password" id="password" name="password" placeholder="At least 6 characters" required>
        </div>

        <div class="mb-3">
            <label class="form-label" for="confirm_password">Confirm Password</label>
            <input class="form-control" type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter your password" required>
        </div>

        <button class="btn btn-primary w-100" type="submit">Register as Doctor</button>
    </form>
    <?php endif; ?>

    <div class="text-center mt-3">
        <a href="login.php">Back to Login</a>
    </div>
</div>
</body>
</html>
