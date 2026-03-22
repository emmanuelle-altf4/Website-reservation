<?php
// Include config to get database connection
require_once __DIR__ . '/../config/database.php';

// Ensure we have access to the user data
if (!isset($user)) {
    // Try to get user from session if not set
    if (isset($_SESSION['user_id']) && file_exists(__DIR__ . '/auth.php')) {
        require_once __DIR__ . '/auth.php';
        $user = getCurrentUser();
    } else {
        $user = null;
    }
}

$current_page = basename($_SERVER['PHP_SELF']);

// Get the base path for relative URLs
$base_path = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
if ($base_path == '/' || $base_path == '\\') {
    $base_path = '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Villanueva Resort</title>
    <!-- Use relative path for CSS -->
    <link rel="stylesheet" href="<?php echo $base_path; ?>/assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Emergency fix for links - ensures they work */
        .btn-login, .btn-register, .btn-logout, .main-nav a, .logo a {
            cursor: pointer !important;
            pointer-events: auto !important;
            z-index: 9999 !important;
            position: relative !important;
        }
    </style>
</head>
<body>
    <header class="main-header">
        <div class="header-container">
            <div class="logo">
                <a href="<?php echo $base_path; ?>/index.php">
                    <h1>VILLANUEVA<span>RESORT</span></h1>
                </a>
            </div>
            
            <nav class="main-nav">
                <ul>
                    <li><a href="<?php echo $base_path; ?>/index.php" class="<?php echo $current_page == 'index.php' ? 'active' : ''; ?>">Home</a></li>
                    <li><a href="<?php echo $base_path; ?>/calendar.php" class="<?php echo $current_page == 'calendar.php' ? 'active' : ''; ?>">Calendar</a></li>
                    <li><a href="<?php echo $base_path; ?>/index.php#amenities">Amenities</a></li>
                    <li><a href="<?php echo $base_path; ?>/index.php#gallery">Gallery</a></li>
                    <li><a href="<?php echo $base_path; ?>/index.php#contact">Contact</a></li>
                    <li><a href="<?php echo $base_path; ?>/dashboard.php">Dashboard</a></li>
                   
                    
                    <?php if($user && isset($user['role']) && $user['role'] == 'manager'): ?>
                    <li><a href="<?php echo $base_path; ?>/admin/dashboard.php">Admin</a></li>
                    <?php endif; ?>
                    
                    <?php if($user && isset($user['role']) && $user['role'] == 'staff'): ?>
                    <li><a href="<?php echo $base_path; ?>/staff/dashboard.php">Dashboard</a></li>
                    <li><a href="<?php echo $base_path; ?>/staff/confirm_payments.php">Confirm Payments</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
            
            <div class="user-menu">
                <?php if(isset($_SESSION['user_id']) && $user): ?>
                    <span class="welcome-text">Welcome, <?php echo htmlspecialchars($user['full_name'] ?: $user['username']); ?></span>
                    <a href="<?php echo $base_path; ?>/logout.php" class="btn-logout">Logout</a>
                <?php else: ?>
                    <a href="<?php echo $base_path; ?>/login.php" class="btn-login">Login</a>
                    <a href="<?php echo $base_path; ?>/register.php" class="btn-register">Register</a>
                <?php endif; ?>
            </div>
            
            <button class="mobile-menu-btn">
                <i class="fas fa-bars"></i>
            </button>
        </div>
    </header>
    
    <!-- Simple JavaScript to ensure links work -->
    <script>
    (function() {
        // Ensure links work properly
        document.addEventListener('click', function(e) {
            // Find if the clicked element or its parent is a link
            let target = e.target;
            while (target && target.tagName !== 'A' && target !== document.body) {
                target = target.parentElement;
            }
            
            // If we found a link and it has a valid href
            if (target && target.tagName === 'A' && target.href && !target.href.startsWith('javascript:')) {
                console.log('Link clicked:', target.href);
                // Let the browser handle it normally - we're just logging
            }
        });
        
        // Mobile menu toggle
        document.addEventListener('DOMContentLoaded', function() {
            const mobileBtn = document.querySelector('.mobile-menu-btn');
            const navMenu = document.querySelector('.main-nav ul');
            
            if (mobileBtn && navMenu) {
                mobileBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    navMenu.classList.toggle('show');
                });
            }
            
            console.log('Header initialized with base path: <?php echo $base_path; ?>');
        });
    })();
    </script>
    
    <main>