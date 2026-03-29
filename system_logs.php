<?php
require_once "security_init.php";

// Require authentication and admin role
requireAuth();
requireRole('admin');

$stmt = $conn->prepare("SELECT l.*, u.first_name, u.last_name FROM system_logs l
                       LEFT JOIN users u ON l.user_id = u.user_id
                       ORDER BY l.created_at DESC LIMIT 100");
$stmt->execute();
$result = $stmt->get_result();
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Logs - TeleMedics Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f5f5f5;
        }
        .header {
            background: linear-gradient(135deg, #0055cc, #00b4b4);
            color: white;
            padding: 20px;
            margin-bottom: 30px;
            border-radius: 5px;
        }
        .container {
            background: white;
            padding: 20px;
            border-radius: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        th {
            background-color: #f9f9f9;
            font-weight: bold;
        }
        tr:hover {
            background-color: #f5f5f5;
        }
        .logout-link {
            float: right;
            margin-top: -40px;
            margin-bottom: 20px;
        }
        .action-warning {
            color: #ff6b6b;
        }
        .action-info {
            color: #4c6ef5;
        }
        .action-success {
            color: #51cf66;
        }
    </style>
</head>
<body>

<div class="logout-link">
    <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
</div>

<div class="header">
    <h2 class="mb-0">System Activity Logs</h2>
</div>

<div class="container">
    <p><strong>Total Logs:</strong> <?php echo $result->num_rows; ?> (Last 100 entries)</p>

    <table>
        <thead>
            <tr>
                <th>User</th>
                <th>Action</th>
                <th>Details</th>
                <th>Date & Time</th>
            </tr>
        </thead>
        <tbody>
            <?php while($row = $result->fetch_assoc()): ?>
            <tr>
                <td>
                    <?php 
                    if (!empty($row['first_name'])) {
                        echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']);
                    } else {
                        echo htmlspecialchars("User ID: " . $row['user_id']);
                    }
                    ?>
                </td>
                <td>
                    <?php 
                    $action = htmlspecialchars($row['action']);
                    $class = '';
                    if (strpos($action, 'delete') !== false || strpos($action, 'Delete') !== false) {
                        $class = 'action-warning';
                    } elseif (strpos($action, 'login') !== false || strpos($action, 'Login') !== false) {
                        $class = 'action-info';
                    } else {
                        $class = 'action-success';
                    }
                    ?>
                    <span class="<?php echo $class; ?>"><?php echo $action; ?></span>
                </td>
                <td><?php echo htmlspecialchars($row['details'] ?? 'N/A'); ?></td>
                <td><?php echo htmlspecialchars($row['created_at']); ?></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</div>

</body>
</html>