<?php
require_once "../config.php";
require_once "../admin_helpers.php";

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$admin_id = $_SESSION['admin_id'];
$page = intval($_GET['page'] ?? 1);
$limit = 50;
$offset = ($page - 1) * $limit;
$filter_action = $_GET['action'] ?? '';
$filter_admin = $_GET['admin'] ?? '';
$filter_date = $_GET['date'] ?? '';

// Build query with filters
$where_clauses = [];
$params = [];
$param_types = '';

if (!empty($filter_action)) {
    $where_clauses[] = "al.action LIKE ?";
    $params[] = "%$filter_action%";
    $param_types .= 's';
}

if (!empty($filter_admin)) {
    $where_clauses[] = "al.admin_id = ?";
    $params[] = intval($filter_admin);
    $param_types .= 'i';
}

if (!empty($filter_date)) {
    $where_clauses[] = "DATE(al.created_at) = ?";
    $params[] = $filter_date;
    $param_types .= 's';
}

$where_sql = !empty($where_clauses) ? "WHERE " . implode(" AND ", $where_clauses) : "";

// Get total logs count
$count_sql = "SELECT COUNT(*) as total FROM admin_logs al $where_sql";
$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($param_types, ...$params);
}
$count_stmt->execute();
$count_result = $count_stmt->get_result()->fetch_assoc();
$total_logs = $count_result['total'] ?? 0;
$total_pages = ceil($total_logs / $limit);
$count_stmt->close();

// Fetch activity logs with admin details
$sql = "SELECT al.id, al.action, al.entity_type, al.entity_id, al.description, al.status, al.ip_address,
               al.created_at, a.first_name, a.last_name, a.email
        FROM admin_logs al
        LEFT JOIN admins a ON al.admin_id = a.id
        $where_sql
        ORDER BY al.created_at DESC
        LIMIT ? OFFSET ?";

$params[] = $limit;
$param_types .= 'i';
$params[] = $offset;
$param_types .= 'i';

$stmt = $conn->prepare($sql);
if (!empty($param_types)) {
    $stmt->bind_param($param_types, ...$params);
}
$stmt->execute();
$logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC) ?? [];
$stmt->close();

// Get unique actions for filter
$actions_result = $conn->query("SELECT DISTINCT action FROM admin_logs ORDER BY action");
$actions = $actions_result->fetch_all(MYSQLI_ASSOC) ?? [];

// Get admins for filter
$admins_result = $conn->query("SELECT id, first_name, last_name FROM admins ORDER BY first_name");
$all_admins = $admins_result->fetch_all(MYSQLI_ASSOC) ?? [];

// Function to get badge color based on status
function getStatusBadgeClass($status) {
    switch ($status) {
        case 'success': return 'bg-success';
        case 'failed': return 'bg-danger';
        case 'warning': return 'bg-warning';
        default: return 'bg-secondary';
    }
}

// Function to get action icon
function getActionIcon($action) {
    $icons = [
        'admin_login' => 'fa-sign-in-alt',
        'admin_logout' => 'fa-sign-out-alt',
        'admin_created' => 'fa-user-plus',
        'admin_deleted' => 'fa-user-times',
        'admin_updated' => 'fa-user-edit',
        'user_created' => 'fa-user-plus',
        'user_deleted' => 'fa-user-times',
        'user_updated' => 'fa-user-edit',
        'appointment_created' => 'fa-calendar-plus',
        'appointment_deleted' => 'fa-calendar-times',
        'appointment_updated' => 'fa-calendar-edit',
        'account_locked' => 'fa-lock',
        'settings_changed' => 'fa-cogs',
    ];
    return $icons[$action] ?? 'fa-circle';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Logs - TeleMedics Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #667eea;
            --secondary: #764ba2;
            --success: #48bb78;
            --danger: #f56565;
            --dark: #1a202c;
            --light: #f7fafc;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, var(--light) 0%, #e6e6ff 100%);
            min-height: 100vh;
            padding-bottom: 50px;
        }

        .navbar {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            box-shadow: 0 4px 20px rgba(102, 126, 234, 0.2);
            padding: 15px 0;
        }

        .navbar-brand {
            font-weight: 700;
            font-size: 22px;
        }

        .logout-btn {
            background-color: rgba(255,255,255,0.2);
            border: 1px solid rgba(255,255,255,0.3);
            color: white;
            padding: 8px 16px;
            border-radius: 6px;
            transition: all 0.3s;
        }

        .logout-btn:hover {
            background-color: var(--danger);
            border-color: var(--danger);
        }

        .container {
            max-width: 1400px;
            padding: 30px 20px;
        }

        .page-header {
            background: white;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            border-left: 5px solid var(--primary);
        }

        .page-header h1 {
            color: var(--dark);
            margin-bottom: 5px;
            font-weight: 700;
        }

        .section {
            background: white;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .section-title {
            color: var(--dark);
            margin-bottom: 25px;
            font-weight: 700;
            font-size: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            border-bottom: 2px solid var(--light);
            padding-bottom: 15px;
        }

        .section-title i {
            color: var(--primary);
        }

        .filters {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
            padding: 20px;
            background: var(--light);
            border-radius: 8px;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-group label {
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            color: #718096;
            margin-bottom: 8px;
        }

        .filter-group input,
        .filter-group select {
            border: 2px solid #e2e8f0;
            border-radius: 6px;
            padding: 8px 12px;
            font-size: 14px;
        }

        .filter-group input:focus,
        .filter-group select:focus {
            border-color: var(--primary);
            outline: none;
        }

        .filter-buttons {
            display: flex;
            gap: 10px;
            align-items: flex-end;
        }

        .filter-buttons button {
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-filter {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
        }

        .btn-filter:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.3);
        }

        .btn-clear {
            background: #e2e8f0;
            color: #4a5568;
        }

        .btn-clear:hover {
            background: #cbd5e0;
        }

        .log-row {
            padding: 20px;
            border-left: 4px solid var(--light);
            border-bottom: 1px solid #e2e8f0;
            transition: all 0.3s;
        }

        .log-row:hover {
            background: var(--light);
            border-left-color: var(--primary);
        }

        .log-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 12px;
        }

        .log-action {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
            color: var(--dark);
        }

        .log-action i {
            color: var(--primary);
            font-size: 18px;
        }

        .log-metadata {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            font-size: 12px;
            color: #718096;
        }

        .log-metadata-item {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .log-metadata-item i {
            color: var(--primary);
        }

        .badge-status {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .log-description {
            padding-top: 10px;
            color: #4a5568;
            font-size: 14px;
        }

        .pagination {
            margin-top: 30px;
            justify-content: center;
        }

        .pagination .page-link {
            color: var(--primary);
            border-color: #e2e8f0;
        }

        .pagination .page-item.active .page-link {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border-color: var(--primary);
        }

        .pagination .page-link:hover {
            color: var(--secondary);
            border-color: var(--primary);
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #cbd5e0;
        }

        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }

        .log-count {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: inline-block;
        }

        @media (max-width: 768px) {
            .container {
                padding: 15px 10px;
            }

            .section {
                padding: 20px;
            }

            .filters {
                grid-template-columns: 1fr;
            }

            .filter-buttons {
                flex-direction: column;
            }

            .log-header {
                flex-direction: column;
            }

            .log-metadata {
                gap: 10px;
            }
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="dashboard.php">
                <i class="fas fa-shield-alt"></i> TeleMedics Admin
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php"><i class="fas fa-chart-line"></i> Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="manage_admins.php"><i class="fas fa-users-cog"></i> Manage Admins</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="activity_logs.php"><i class="fas fa-history"></i> Activity Logs</a>
                    </li>
                    <li class="nav-item ms-3">
                        <a href="logout.php" class="logout-btn">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container">
        <!-- Page Header -->
        <div class="page-header">
            <h1><i class="fas fa-history"></i> Admin Activity Logs</h1>
            <p class="text-muted mb-0">Monitor all administrative actions and system changes</p>
        </div>

        <!-- Section -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-filter"></i> Filter Logs
            </div>

            <!-- Filters -->
            <form method="GET" action="">
                <div class="filters">
                    <div class="filter-group">
                        <label for="action">Action</label>
                        <select name="action" id="action">
                            <option value="">All Actions</option>
                            <?php foreach ($actions as $a): ?>
                            <option value="<?php echo htmlspecialchars($a['action']); ?>" 
                                    <?php echo $filter_action === $a['action'] ? 'selected' : ''; ?>>
                                <?php echo ucfirst(str_replace('_', ' ', $a['action'])); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label for="admin">Admin</label>
                        <select name="admin" id="admin">
                            <option value="">All Admins</option>
                            <?php foreach ($all_admins as $a): ?>
                            <option value="<?php echo $a['id']; ?>" 
                                    <?php echo $filter_admin == $a['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($a['first_name'] . ' ' . $a['last_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label for="date">Date</label>
                        <input type="date" name="date" id="date" value="<?php echo htmlspecialchars($filter_date); ?>">
                    </div>

                    <div class="filter-buttons">
                        <button type="submit" class="btn-filter">
                            <i class="fas fa-search"></i> Filter
                        </button>
                        <a href="activity_logs.php" class="btn-clear">
                            <i class="fas fa-redo"></i> Clear
                        </a>
                    </div>
                </div>
            </form>

            <div class="log-count">
                <i class="fas fa-database"></i> Showing <?php echo count($logs); ?> of <?php echo $total_logs; ?> total logs
            </div>

            <!-- Logs -->
            <div>
                <?php if (!empty($logs)): ?>
                    <?php foreach ($logs as $log): ?>
                    <div class="log-row">
                        <div class="log-header">
                            <div class="log-action">
                                <i class="fas <?php echo getActionIcon($log['action']); ?>"></i>
                                <?php echo ucfirst(str_replace('_', ' ', $log['action'])); ?>
                            </div>
                            <span class="badge badge-status <?php echo getStatusBadgeClass($log['status']); ?>">
                                <?php echo ucfirst($log['status']); ?>
                            </span>
                        </div>

                        <div class="log-metadata">
                            <div class="log-metadata-item">
                                <i class="fas fa-user-circle"></i>
                                <strong><?php echo htmlspecialchars(($log['first_name'] ?? 'Unknown') . ' ' . ($log['last_name'] ?? '')); ?></strong>
                            </div>
                            <div class="log-metadata-item">
                                <i class="fas fa-envelope"></i>
                                <?php echo htmlspecialchars($log['email'] ?? 'N/A'); ?>
                            </div>
                            <div class="log-metadata-item">
                                <i class="fas fa-network-wired"></i>
                                <?php echo htmlspecialchars($log['ip_address'] ?? 'Unknown'); ?>
                            </div>
                            <div class="log-metadata-item">
                                <i class="fas fa-clock"></i>
                                <?php echo date('M d, Y H:i:s', strtotime($log['created_at'])); ?>
                            </div>
                        </div>

                        <?php if (!empty($log['description'])): ?>
                        <div class="log-description">
                            <strong>Details:</strong> <?php echo htmlspecialchars($log['description']); ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <nav>
                        <ul class="pagination">
                            <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=1<?php echo !empty($filter_action) ? '&action=' . urlencode($filter_action) : ''; ?><?php echo !empty($filter_admin) ? '&admin=' . $filter_admin : ''; ?><?php echo !empty($filter_date) ? '&date=' . $filter_date : ''; ?>">
                                    <i class="fas fa-chevron-left"></i> First
                                </a>
                            </li>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo !empty($filter_action) ? '&action=' . urlencode($filter_action) : ''; ?><?php echo !empty($filter_admin) ? '&admin=' . $filter_admin : ''; ?><?php echo !empty($filter_date) ? '&date=' . $filter_date : ''; ?>">
                                    Previous
                                </a>
                            </li>
                            <?php endif; ?>

                            <li class="page-item active">
                                <span class="page-link"><?php echo $page; ?> / <?php echo $total_pages; ?></span>
                            </li>

                            <?php if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo !empty($filter_action) ? '&action=' . urlencode($filter_action) : ''; ?><?php echo !empty($filter_admin) ? '&admin=' . $filter_admin : ''; ?><?php echo !empty($filter_date) ? '&date=' . $filter_date : ''; ?>">
                                    Next
                                </a>
                            </li>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo $total_pages; ?><?php echo !empty($filter_action) ? '&action=' . urlencode($filter_action) : ''; ?><?php echo !empty($filter_admin) ? '&admin=' . $filter_admin : ''; ?><?php echo !empty($filter_date) ? '&date=' . $filter_date : ''; ?>">
                                    Last <i class="fas fa-chevron-right"></i>
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                    <?php endif; ?>

                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <p>No activity logs found</p>
                        <small class="text-muted">Try adjusting your filters</small>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>