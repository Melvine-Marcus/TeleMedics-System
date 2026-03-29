<?php
require_once "security_init.php";
require_once __DIR__ . "/includes/navigation.php";

// Require authentication for profile
requireAuth();

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];

// Fetch complete user profile from database
$stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Fallbacks for missing profile fields
$profile_phone = $user['phone'] ?? '';
$profile_dob = $user['date_of_birth'] ?? '';
$profile_address = $user['address'] ?? '';

// Handle profile update
$message = "";
$message_type = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = "Invalid request. Please try again.";
        $message_type = "error";
    } else {
        $phone = trim($_POST['phone'] ?? '');
        $dob = trim($_POST['date_of_birth'] ?? '');
        $address = trim($_POST['address'] ?? '');

        $update_stmt = $conn->prepare("UPDATE users SET phone = ?, date_of_birth = ?, address = ? WHERE user_id = ?");
        $update_stmt->bind_param("sssi", $phone, $dob, $address, $user_id);

        if ($update_stmt->execute()) {
            $message = "Profile updated successfully!";
            $message_type = "success";
            
            // Refresh user data
            $stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        } else {
            $message = "Failed to update profile.";
            $message_type = "error";
        }
        $update_stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Profile - TeleMedics</title>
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
            text-align: center;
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
        input, select {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 3px;
        }
        .readonly-field {
            background-color: #f9f9f9;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 3px;
            margin-bottom: 15px;
        }
        .readonly-field label {
            font-weight: bold;
            color: #555;
            margin-bottom: 3px;
        }
        .readonly-field p {
            margin: 0;
            color: #333;
            padding: 5px 0;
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
            margin-top: 20px;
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
        .role-badge {
            display: inline-block;
            padding: 0.35rem 0.65rem;
            background-color: #0055cc;
            color: white;
            border-radius: 3px;
            font-size: 0.9em;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="logout-link">
        <a href="logout.php">Logout</a>
    </div>

    <h2>User Profile</h2>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Read-only Information -->
    <div class="readonly-field">
        <label>Full Name</label>
        <p><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></p>
    </div>

    <div class="readonly-field">
        <label>Email Address</label>
        <p><?php echo htmlspecialchars($user['email']); ?></p>
    </div>

    <div class="readonly-field">
        <label>Account Role</label>
        <p><span class="role-badge"><?php echo htmlspecialchars(ucfirst($user['role'])); ?></span></p>
    </div>

    <div class="readonly-field">
        <label>Member Since</label>
        <p><?php echo htmlspecialchars(date('F d, Y', strtotime($user['created_at'] ?? date('Y-m-d')))); ?></p>
    </div>

    <!-- Editable Information -->
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">

        <div class="form-group">
            <label for="phone">Phone Number</label>
            <input type="tel" id="phone" name="phone" placeholder="Enter phone number" 
                   value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
        </div>

        <div class="form-group">
            <label for="dob">Date of Birth</label>
            <input type="date" id="dob" name="date_of_birth"
                   value="<?php echo htmlspecialchars($user['date_of_birth'] ?? ''); ?>">
        </div>

        <div class="form-group">
            <label for="address">Address</label>
            <input type="text" id="address" name="address" placeholder="Enter your address"
                   value="<?php echo htmlspecialchars($user['address'] ?? ''); ?>">
        </div>

        <button type="submit" name="update_profile">Update Profile</button>
    </form>

    <div style="margin-top: 20px; text-align: center;">
        <a href="index.php">Back to Home</a>
    </div>
</div>
</body>
</html>