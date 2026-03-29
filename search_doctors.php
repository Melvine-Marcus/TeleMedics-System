<?php
require_once "security_init.php";

requireAuth();

// Include navigation AFTER security checks
require_once __DIR__ . "/includes/navigation.php";

$search = trim($_GET['search'] ?? '');
$doctors = [];
$error_message = '';
if (!empty($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Use prepared statement to prevent SQL injection
if (!empty($search)) {
    $search_term = "%{$search}%";
    $stmt = $conn->prepare("SELECT user_id, first_name, last_name, email, role FROM users 
                           WHERE role='doctor' AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)
                           ORDER BY first_name ASC");
    $stmt->bind_param("sss", $search_term, $search_term, $search_term);
    $stmt->execute();
    $result = $stmt->get_result();
    $doctors = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    // Get all doctors if no search
    $stmt = $conn->prepare("SELECT user_id, first_name, last_name, email, role FROM users 
                           WHERE role='doctor' 
                           ORDER BY first_name ASC");
    $stmt->execute();
    $result = $stmt->get_result();
    $doctors = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Search Doctors - TeleMedics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f5f5f5;
            font-family: Arial, sans-serif;
        }
        .container {
            max-width: 900px;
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
        .search-form {
            margin-bottom: 30px;
        }
        .search-form input {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 3px;
        }
        .search-form button {
            padding: 10px 20px;
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 3px;
            cursor: pointer;
        }
        .search-form button:hover {
            background-color: #0056b3;
        }
        .doctor-card {
            border: 1px solid #ddd;
            padding: 15px;
            margin-bottom: 15px;
            border-radius: 5px;
            background-color: #fafafa;
        }
        .doctor-card h5 {
            color: #007bff;
            margin-bottom: 5px;
        }
        .doctor-card p {
            margin: 5px 0;
            color: #666;
        }
        .book-btn {
            background-color: #28a745;
            color: white;
            padding: 8px 15px;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        .book-btn:hover {
            background-color: #218838;
        }
        .no-results {
            padding: 20px;
            background-color: #fff3cd;
            border: 1px solid #ffc107;
            border-radius: 3px;
            color: #856404;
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
    </style>
</head>
<body>
<div class="container">
    <div class="logout-link">
        <a href="logout.php">Logout</a>
    </div>

    <?php if (!empty($error_message)): ?>
    <div class="alert alert-danger">
        <?php echo htmlspecialchars($error_message); ?>
    </div>
    <?php endif; ?>

    <h2>Search Doctors</h2>

    <div class="search-form">
        <form method="GET" action="search_doctors.php">
            <input type="text" name="search" placeholder="Search by name or email" 
                   value="<?php echo htmlspecialchars($search); ?>" style="width: 70%; padding: 10px;">
            <button type="submit">Search</button>
        </form>
    </div>

    <?php if (!empty($search) && count($doctors) === 0): ?>
        <div class="no-results">
            No doctors found matching "<strong><?php echo htmlspecialchars($search); ?></strong>". 
            Try a different search term.
        </div>
    <?php elseif (count($doctors) > 0): ?>
        <div>
            <p><strong>Found <?php echo count($doctors); ?> doctor(s):</strong></p>
            <?php foreach ($doctors as $doctor): ?>
            <div class="doctor-card">
                <h5><?php echo htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']); ?></h5>
                <p><strong>Email:</strong> <?php echo htmlspecialchars($doctor['email']); ?></p>
                <p><strong>ID:</strong> <?php echo htmlspecialchars($doctor['user_id']); ?></p>
                <a href="book_appointment.php?doctor_id=<?php echo $doctor['user_id']; ?>" class="book-btn">
                    Book Appointment
                </a>
            </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="no-results">
            No doctors available. Please enter a search term.
        </div>
    <?php endif; ?>

</div>
</body>
</html>