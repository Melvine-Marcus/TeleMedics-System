<?php
/**
 * Navigation Component
 * Provides consistent navigation across all pages with breadcrumbs, navbar, and smooth transitions
 */

// Get current page info
$script_name = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$user_role = $_SESSION['user_role'] ?? 'guest';

// Define navigation items by role
$nav_items = [];
if ($user_role === 'patient') {
    $nav_items = [
        ['url' => 'patient_dashboard.php', 'label' => 'Dashboard', 'icon' => 'home'],
        ['url' => 'patient_appointments.php', 'label' => 'My Appointments', 'icon' => 'calendar'],
        ['url' => 'search_doctors.php', 'label' => 'Find Doctor', 'icon' => 'search'],
        ['url' => 'medical_records.php', 'label' => 'Medical Records', 'icon' => 'file-medical'],
        ['url' => 'profile.php', 'label' => 'Profile', 'icon' => 'user'],
    ];
} elseif ($user_role === 'doctor') {
    $nav_items = [
        ['url' => 'doctor_dashboard.php', 'label' => 'Dashboard', 'icon' => 'home'],
        ['url' => 'doctor_appointments.php', 'label' => 'My Appointments', 'icon' => 'calendar'],
        ['url' => 'view_records.php', 'label' => 'Medical Records', 'icon' => 'file-medical'],
        ['url' => 'profile.php', 'label' => 'Profile', 'icon' => 'user'],
    ];
} elseif ($user_role === 'admin' || $user_role === 'super_admin') {
    $nav_items = [
        ['url' => 'admin/dashboard.php', 'label' => 'Dashboard', 'icon' => 'home'],
        ['url' => 'admin/manage_users.php', 'label' => 'Users', 'icon' => 'users'],
        ['url' => 'admin/manage_appointments.php', 'label' => 'Appointments', 'icon' => 'calendar'],
        ['url' => 'admin/manage_admins.php', 'label' => 'Admins', 'icon' => 'shield'],
        ['url' => 'admin/activity_logs.php', 'label' => 'Activity Logs', 'icon' => 'history'],
        ['url' => 'admin/module_managers.php', 'label' => 'Modules', 'icon' => 'puzzle-piece'],
    ];
}

// Function to check if current page is active
function isActive($page) {
    global $script_name;
    return basename($_SERVER['SCRIPT_NAME'] ?? '') === $page || $script_name === $page;
}

// Function to generate breadcrumb trail
function getBreadcrumb() {
    global $user_role;
    $script_name = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    
    $breadcrumbs = [
        ['url' => '#', 'label' => $user_role === 'admin' || $user_role === 'super_admin' ? 'Admin' : ($user_role === 'doctor' ? 'Doctor' : 'Patient'), 'active' => true]
    ];
    
    // Add page-specific breadcrumbs
    $breadcrumb_map = [
        'patient_dashboard.php' => [['label' => 'Dashboard', 'url' => 'patient_dashboard.php']],
        'doctor_dashboard.php' => [['label' => 'Dashboard', 'url' => 'doctor_dashboard.php']],
        'patient_appointments.php' => [['label' => 'My Appointments', 'url' => 'patient_appointments.php']],
        'doctor_appointments.php' => [['label' => 'My Appointments', 'url' => 'doctor_appointments.php']],
        'book_appointment.php' => [
            ['label' => 'Find Doctor', 'url' => 'search_doctors.php'],
            ['label' => 'Book Appointment', 'url' => '#']
        ],
        'search_doctors.php' => [['label' => 'Find Doctor', 'url' => 'search_doctors.php']],
        'medical_records.php' => [['label' => 'Medical Records', 'url' => 'view_records.php']],
        'view_records.php' => [['label' => 'Medical Records', 'url' => 'view_records.php']],
        'add_record.php' => [
            ['label' => 'Medical Records', 'url' => 'view_records.php'],
            ['label' => 'Add Record', 'url' => '#']
        ],
        'profile.php' => [['label' => 'Profile', 'url' => 'profile.php']],
        'update_appointment.php' => [
            ['label' => 'My Appointments', 'url' => 'patient_appointments.php'],
            ['label' => 'Update', 'url' => '#']
        ],
        'admin/dashboard.php' => [['label' => 'Dashboard', 'url' => 'admin/dashboard.php']],
        'admin/manage_users.php' => [['label' => 'Manage Users', 'url' => 'admin/manage_users.php']],
        'admin/manage_appointments.php' => [['label' => 'Manage Appointments', 'url' => 'admin/manage_appointments.php']],
        'admin/manage_admins.php' => [['label' => 'Manage Admins', 'url' => 'admin/manage_admins.php']],
        'admin/activity_logs.php' => [['label' => 'Activity Logs', 'url' => 'admin/activity_logs.php']],
    ];
    
    if (isset($breadcrumb_map[$script_name])) {
        return array_merge($breadcrumbs, $breadcrumb_map[$script_name]);
    }
    
    return $breadcrumbs;
}
?>

<!-- Global Styles for Smooth Navigation -->
<style>
    :root {
        --nav-height: 60px;
        --sidebar-width: 250px;
        --transition-speed: 0.3s;
        --primary-color: #0055cc;
        --secondary-color: #00b4b4;
        --text-color: #333;
        --bg-light: #f5f5f5;
    }

    * {
        transition: background-color var(--transition-speed) ease, 
                    color var(--transition-speed) ease,
                    opacity var(--transition-speed) ease;
    }

    body {
        margin: 0;
        padding: 0;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background-color: var(--bg-light);
    }

    /* Page Fade In Animation */
    body.page-loading {
        opacity: 0;
        animation: pageIn 0.5s ease-out forwards;
    }

    @keyframes pageIn {
        from {
            opacity: 0;
            transform: translateY(10px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    /* Navigation Bar */
    .navbar {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        height: var(--nav-height);
        background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        z-index: 1000;
        display: flex;
        align-items: center;
        padding: 0 20px;
        color: white;
    }

    .navbar-brand {
        font-size: 1.3em;
        font-weight: bold;
        margin-right: auto;
        cursor: pointer;
        text-decoration: none;
        color: white;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .navbar-brand:hover {
        opacity: 0.9;
    }

    .navbar-menu {
        display: flex;
        gap: 5px;
        align-items: center;
    }

    .navbar-item {
        padding: 8px 15px;
        border-radius: 4px;
        cursor: pointer;
        text-decoration: none;
        color: rgba(255,255,255,0.9);
        font-size: 0.95em;
        transition: all 0.3s ease;
    }

    .navbar-item:hover {
        background-color: rgba(255,255,255,0.2);
        color: white;
        transform: translateY(-2px);
    }

    .navbar-item.active {
        background-color: rgba(255,255,255,0.3);
        color: white;
        font-weight: bold;
    }

    .navbar-logout {
        padding: 8px 15px;
        background-color: rgba(255,255,255,0.2);
        border: 1px solid rgba(255,255,255,0.3);
        border-radius: 4px;
        cursor: pointer;
        text-decoration: none;
        color: white;
        font-size: 0.95em;
    }

    .navbar-logout:hover {
        background-color: rgba(255,255,255,0.3);
    }

    /* Main Content Area */
    main {
        margin-top: var(--nav-height);
        min-height: calc(100vh - var(--nav-height));
        animation: slideIn 0.4s ease-out;
    }

    @keyframes slideIn {
        from {
            opacity: 0;
            transform: translateX(-20px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }

    /* Breadcrumb Navigation */
    .breadcrumb-container {
        background-color: white;
        padding: 15px 20px;
        border-bottom: 1px solid #e0e0e0;
        font-size: 0.9em;
        margin-bottom: 20px;
    }

    .breadcrumb {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 5px;
    }

    .breadcrumb-item {
        display: inline-flex;
        align-items: center;
    }

    .breadcrumb-item a {
        color: var(--primary-color);
        text-decoration: none;
        padding: 5px 8px;
        border-radius: 3px;
        transition: all 0.3s ease;
    }

    .breadcrumb-item a:hover {
        background-color: rgba(0, 85, 204, 0.1);
        text-decoration: underline;
    }

    .breadcrumb-separator {
        color: #999;
        margin: 0 5px;
    }

    .breadcrumb-item.active {
        color: #666;
        font-weight: 500;
        padding: 5px 8px;
    }

    /* Smooth Scrolling */
    html {
        scroll-behavior: smooth;
    }

    /* Loading Indicator */
    .loading-spinner {
        display: none;
        position: fixed;
        top: var(--nav-height);
        left: 0;
        right: 0;
        height: 3px;
        background: linear-gradient(90deg, transparent, var(--secondary-color), transparent);
        animation: loading 1.5s infinite;
        z-index: 999;
    }

    .loading-spinner.show {
        display: block;
    }

    @keyframes loading {
        0% {
            transform: translateX(-100%);
        }
        100% {
            transform: translateX(100%);
        }
    }

    /* Back to Top Button */
    .back-to-top {
        position: fixed;
        bottom: 30px;
        right: 30px;
        width: 50px;
        height: 50px;
        background-color: var(--primary-color);
        color: white;
        border: none;
        border-radius: 50%;
        cursor: pointer;
        display: none;
        align-items: center;
        justify-content: center;
        box-shadow: 0 2px 8px rgba(0,0,0,0.2);
        z-index: 100;
        transition: all 0.3s ease;
        font-size: 1.2em;
    }

    .back-to-top.show {
        display: flex;
    }

    .back-to-top:hover {
        background-color: var(--secondary-color);
        transform: translateY(-3px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.3);
    }

    /* Page Transition Classes */
    .page-transition-enter {
        animation: pageEnter 0.4s ease-out;
    }

    @keyframes pageEnter {
        from {
            opacity: 0;
            transform: translateY(20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    /* Responsive Design */
    @media (max-width: 768px) {
        .navbar-menu {
            gap: 0;
        }

        .navbar-item {
            padding: 8px 10px;
            font-size: 0.85em;
        }

        .breadcrumb {
            font-size: 0.8em;
        }

        .back-to-top {
            bottom: 20px;
            right: 20px;
            width: 45px;
            height: 45px;
        }
    }
</style>

<!-- Navigation Bar Component -->
<nav class="navbar">
    <a href="<?php echo $user_role === 'admin' || $user_role === 'super_admin' ? 'admin/dashboard.php' : (($user_role === 'doctor') ? 'doctor_dashboard.php' : 'patient_dashboard.php'); ?>" class="navbar-brand">
        <span>🏥</span> TeleMedics
    </a>
    <div class="navbar-menu">
        <?php foreach ($nav_items as $item): ?>
            <a href="<?php echo $item['url']; ?>" class="navbar-item <?php echo isActive($item['url']) ? 'active' : ''; ?>">
                <?php echo htmlspecialchars($item['label']); ?>
            </a>
        <?php endforeach; ?>
        <a href="logout.php" class="navbar-logout">Logout</a>
    </div>
</nav>

<!-- Loading Spinner -->
<div class="loading-spinner" id="loadingSpinner"></div>

<!-- Breadcrumb Navigation -->
<?php if (isset($_SESSION['user_id'])): ?>
<div class="breadcrumb-container">
    <div class="breadcrumb">
        <?php 
        $breadcrumbs = getBreadcrumb();
        foreach ($breadcrumbs as $index => $crumb): 
            if ($index > 0): ?>
                <span class="breadcrumb-separator">/</span>
            <?php endif; ?>
            <?php if (isset($crumb['active']) && $crumb['active']): ?>
                <div class="breadcrumb-item active">
                    <?php echo htmlspecialchars($crumb['label']); ?>
                </div>
            <?php else: ?>
                <div class="breadcrumb-item">
                    <a href="<?php echo htmlspecialchars($crumb['url']); ?>">
                        <?php echo htmlspecialchars($crumb['label']); ?>
                    </a>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Main Content Wrapper -->
<main class="page-transition-enter">

<!-- Back to Top Button -->
<button class="back-to-top" id="backToTopBtn" onclick="window.scrollTo({top: 0, behavior: 'smooth'});">
    ↑
</button>

<!-- JavaScript for Smooth Navigation -->
<script>
    // Add page loading animation
    window.addEventListener('load', function() {
        document.body.classList.add('page-loading');
    });

    // Handle "Back to Top" button visibility
    window.addEventListener('scroll', function() {
        const backToTopBtn = document.getElementById('backToTopBtn');
        if (window.pageYOffset > 300) {
            backToTopBtn.classList.add('show');
        } else {
            backToTopBtn.classList.remove('show');
        }
    });

    // Show loading spinner on link click
    document.querySelectorAll('a').forEach(link => {
        link.addEventListener('click', function(e) {
            // Only show spinner for internal navigation (not anchors or external links)
            if (this.href && 
                !this.href.includes('#') && 
                this.hostname === window.location.hostname &&
                this.target !== '_blank') {
                const spinner = document.getElementById('loadingSpinner');
                if (spinner) {
                    spinner.classList.add('show');
                    setTimeout(() => spinner.classList.remove('show'), 500);
                }
            }
        });
    });

    // Form submission handling
    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', function() {
            const spinner = document.getElementById('loadingSpinner');
            if (spinner) {
                spinner.classList.add('show');
            }
        });
    });

    // Close mobile menu when link is clicked
    function closeMobileMenu() {
        // This can be extended for mobile menu functionality
    }
</script>
