<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

// Redirect if not manager
redirectIfNotManager();

$current_user = getCurrentUser();
$success = '';
$error = '';

// Get statistics
$total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_customers = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
$total_staff = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'staff'")->fetchColumn();
$total_reservations = $pdo->query("SELECT COUNT(*) FROM reservations")->fetchColumn();
$pending_reservations = $pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'pending'")->fetchColumn();
$confirmed_reservations = $pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'confirmed'")->fetchColumn();
$completed_reservations = $pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'completed'")->fetchColumn();
$cancelled_reservations = $pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'cancelled'")->fetchColumn();

// Get monthly revenue (if you have a price column, otherwise calculate based on bookings)
$current_month = date('m');
$current_year = date('Y');
$stmt = $pdo->prepare("SELECT COUNT(*) as bookings, SUM(guests) as guests 
                       FROM reservations 
                       WHERE MONTH(reservation_date) = ? AND YEAR(reservation_date) = ?");
$stmt->execute([$current_month, $current_year]);
$monthly_stats = $stmt->fetch();

// Get recent users
$recent_users = $pdo->query("SELECT * FROM users ORDER BY created_at DESC LIMIT 5")->fetchAll();

// Get recent reservations
$recent_reservations = $pdo->query("
    SELECT r.*, u.username, u.full_name 
    FROM reservations r 
    JOIN users u ON r.user_id = u.id 
    ORDER BY r.created_at DESC 
    LIMIT 10
")->fetchAll();

// Get popular dates (most booked)
$popular_dates = $pdo->query("
    SELECT reservation_date, COUNT(*) as booking_count 
    FROM reservations 
    WHERE reservation_date >= CURDATE()
    GROUP BY reservation_date 
    ORDER BY booking_count DESC 
    LIMIT 5
")->fetchAll();

// Get base path
$base_path = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
if ($base_path == '/' || $base_path == '\\') {
    $base_path = '';
}
// Remove /admin from base path for root links
$root_path = str_replace('/admin', '', $base_path);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Villanueva Resort</title>
    <link rel="stylesheet" href="<?php echo $root_path; ?>/assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Admin Panel Styles */
        .admin-wrapper {
            display: grid;
            grid-template-columns: 280px 1fr;
            min-height: 100vh;
        }
        
        /* Sidebar */
        .admin-sidebar {
            background: #2c3e50;
            color: white;
            position: fixed;
            width: 280px;
            height: 100vh;
            overflow-y: auto;
            transition: all 0.3s;
        }
        
        .sidebar-header {
            padding: 2rem 1.5rem;
            background: #1e2b37;
            text-align: center;
        }
        
        .sidebar-header h2 {
            color: white;
            margin: 0;
            font-size: 1.5rem;
            font-weight: 300;
        }
        
        .sidebar-header h2 span {
            color: #b8860b;
            font-weight: 700;
        }
        
        .sidebar-header p {
            color: #b8860b;
            margin: 0.5rem 0 0;
            font-size: 0.85rem;
        }
        
        .admin-profile {
            padding: 1.5rem;
            background: #1e2b37;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .profile-icon {
            width: 50px;
            height: 50px;
            background: #b8860b;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: white;
        }
        
        .profile-info h4 {
            margin: 0;
            color: white;
            font-size: 1rem;
        }
        
        .profile-info p {
            margin: 0.25rem 0 0;
            color: #b8860b;
            font-size: 0.85rem;
        }
        
        .sidebar-nav {
            padding: 0 1rem;
        }
        
        .sidebar-nav ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .sidebar-nav li {
            margin-bottom: 0.5rem;
        }
        
        .sidebar-nav a {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 0.75rem 1rem;
            color: #ecf0f1;
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .sidebar-nav a:hover,
        .sidebar-nav a.active {
            background: #b8860b;
            color: white;
        }
        
        .sidebar-nav a i {
            width: 20px;
            font-size: 1.1rem;
        }
        
        .sidebar-nav .nav-label {
            flex: 1;
        }
        
        .sidebar-nav .nav-badge {
            background: #e74c3c;
            color: white;
            padding: 0.25rem 0.5rem;
            border-radius: 12px;
            font-size: 0.7rem;
        }
        
        /* Main Content */
        .admin-content {
            margin-left: 280px;
            padding: 2rem;
            background: #f5f7fa;
            min-height: 100vh;
        }
        
        .content-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }
        
        .content-header h1 {
            margin: 0;
            font-size: 2rem;
            color: #2c3e50;
            font-weight: 300;
        }
        
        .header-actions {
            display: flex;
            gap: 1rem;
        }
        
        .btn-admin {
            background: #b8860b;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 5px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
        }
        
        .btn-admin:hover {
            background: #9e7409;
            transform: translateY(-2px);
        }
        
        .btn-admin-outline {
            background: transparent;
            border: 2px solid #b8860b;
            color: #b8860b;
        }
        
        .btn-admin-outline:hover {
            background: #b8860b;
            color: white;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            gap: 1.5rem;
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-icon {
            width: 70px;
            height: 70px;
            background: #f8f9fa;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
        }
        
        .stat-icon.blue { color: #3498db; }
        .stat-icon.green { color: #27ae60; }
        .stat-icon.orange { color: #f39c12; }
        .stat-icon.red { color: #e74c3c; }
        .stat-icon.purple { color: #9b59b6; }
        .stat-icon.gold { color: #b8860b; }
        
        .stat-details h3 {
            margin: 0;
            font-size: 2rem;
            color: #2c3e50;
        }
        
        .stat-details p {
            margin: 0.25rem 0 0;
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Dashboard Grid */
        .dashboard-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .dashboard-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .card-header h2 {
            margin: 0;
            font-size: 1.3rem;
            color: #2c3e50;
        }
        
        .card-header a {
            color: #b8860b;
            text-decoration: none;
            font-size: 0.9rem;
        }
        
        .user-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .user-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 0.75rem 0;
            border-bottom: 1px solid #eee;
        }
        
        .user-item:last-child {
            border-bottom: none;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            background: #f8f9fa;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #b8860b;
        }
        
        .user-info {
            flex: 1;
        }
        
        .user-info h4 {
            margin: 0;
            font-size: 0.95rem;
            color: #2c3e50;
        }
        
        .user-info p {
            margin: 0.25rem 0 0;
            font-size: 0.8rem;
            color: #999;
        }
        
        .role-badge {
            padding: 0.25rem 0.5rem;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .role-customer { background: #e3f2fd; color: #1976d2; }
        .role-staff { background: #fff3cd; color: #856404; }
        .role-manager { background: #d4edda; color: #155724; }
        
        .reservation-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem 0;
            border-bottom: 1px solid #eee;
        }
        
        .reservation-item:last-child {
            border-bottom: none;
        }
        
        .reservation-info h4 {
            margin: 0;
            font-size: 0.95rem;
            color: #2c3e50;
        }
        
        .reservation-info p {
            margin: 0.25rem 0 0;
            font-size: 0.8rem;
            color: #999;
        }
        
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        
        .status-pending { background: #fff3cd; color: #856404; }
        .status-confirmed { background: #d4edda; color: #155724; }
        .status-completed { background: #cce5ff; color: #004085; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        
        .popular-date-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem 0;
        }
        
        .date-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .date-badge {
            background: #f8f9fa;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.85rem;
        }
        
        @media (max-width: 1024px) {
            .admin-wrapper {
                grid-template-columns: 1fr;
            }
            
            .admin-sidebar {
                display: none;
            }
            
            .admin-content {
                margin-left: 0;
            }
            
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <!-- Sidebar -->
        <aside class="admin-sidebar">
            <div class="sidebar-header">
                <h2>VILLANUEVA<span>ADMIN</span></h2>
                <p>Resort Management System</p>
            </div>
            
            <div class="admin-profile">
                <div class="profile-icon">
                    <i class="fas fa-user-cog"></i>
                </div>
                <div class="profile-info">
                    <h4><?php echo htmlspecialchars($current_user['full_name'] ?: $current_user['username']); ?></h4>
                    <p>Administrator</p>
                </div>
            </div>
            
            <nav class="sidebar-nav">
                <ul>
                    <li>
                        <a href="dashboard.php" class="active">
                            <i class="fas fa-dashboard"></i>
                            <span class="nav-label">Dashboard</span>
                        </a>
                    </li>
                    <li>
                        <a href="users.php">
                            <i class="fas fa-users"></i>
                            <span class="nav-label">Users</span>
                            <span class="nav-badge"><?php echo $total_users; ?></span>
                        </a>
                    </li>
                    <li>
                        <a href="reservations.php">
                            <i class="fas fa-calendar-alt"></i>
                            <span class="nav-label">Reservations</span>
                            <span class="nav-badge"><?php echo $total_reservations; ?></span>
                        </a>
                    </li>
                    <li>
                        <a href="reports.php">
                            <i class="fas fa-chart-bar"></i>
                            <span class="nav-label">Reports</span>
                        </a>
                    </li>
                    <li>
                        <a href="settings.php">
                            <i class="fas fa-cog"></i>
                            <span class="nav-label">Settings</span>
                        </a>
                    </li>
                    <li>
                        <a href="../index.php">
                            <i class="fas fa-home"></i>
                            <span class="nav-label">Back to Site</span>
                        </a>
                    </li>
                    <li>
                        <a href="logout.php" style="color: #e74c3c;">
                            <i class="fas fa-sign-out-alt"></i>
                            <span class="nav-label">Logout</span>
                        </a>
                    </li>
                </ul>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="admin-content">
            <div class="content-header">
                <h1>Dashboard Overview</h1>
                <div class="header-actions">
                    <a href="reservations.php?filter=today" class="btn-admin btn-admin-outline">
                        <i class="fas fa-calendar-day"></i> Today's Bookings
                    </a>
                    <a href="reports.php" class="btn-admin">
                        <i class="fas fa-download"></i> Generate Report
                    </a>
                </div>
            </div>
            
            <!-- Statistics Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $total_users; ?></h3>
                        <p>Total Users</p>
                        <small><?php echo $total_customers; ?> customers, <?php echo $total_staff; ?> staff</small>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon green">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $total_reservations; ?></h3>
                        <p>Total Reservations</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon orange">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $pending_reservations; ?></h3>
                        <p>Pending</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon green">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $confirmed_reservations; ?></h3>
                        <p>Confirmed</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon purple">
                        <i class="fas fa-star"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $completed_reservations; ?></h3>
                        <p>Completed</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon red">
                        <i class="fas fa-times-circle"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $cancelled_reservations; ?></h3>
                        <p>Cancelled</p>
                    </div>
                </div>
            </div>
            
            <!-- Monthly Stats -->
            <div class="stats-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="stat-card">
                    <div class="stat-icon gold">
                        <i class="fas fa-calendar"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo date('F Y'); ?></h3>
                        <p>Current Month</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon blue">
                        <i class="fas fa-bookmark"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $monthly_stats['bookings'] ?? 0; ?></h3>
                        <p>This Month's Bookings</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon green">
                        <i class="fas fa-user-friends"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $monthly_stats['guests'] ?? 0; ?></h3>
                        <p>Total Guests</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon purple">
                        <i class="fas fa-percent"></i>
                    </div>
                    <div class="stat-details">
                        <h3><?php echo $max_slots_per_day ?? 10; ?> slots</h3>
                        <p>Per Day Capacity</p>
                    </div>
                </div>
            </div>
            
            <!-- Dashboard Grid -->
            <div class="dashboard-grid">
                <!-- Recent Users -->
                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-user-plus"></i> Recent Users</h2>
                        <a href="users.php">View All <i class="fas fa-arrow-right"></i></a>
                    </div>
                    
                    <ul class="user-list">
                        <?php foreach ($recent_users as $recent_user): ?>
                        <li class="user-item">
                            <div class="user-avatar">
                                <i class="fas fa-user-circle"></i>
                            </div>
                            <div class="user-info">
                                <h4><?php echo htmlspecialchars($recent_user['full_name'] ?: $recent_user['username']); ?></h4>
                                <p><?php echo htmlspecialchars($recent_user['email']); ?></p>
                            </div>
                            <span class="role-badge role-<?php echo $recent_user['role']; ?>">
                                <?php echo ucfirst($recent_user['role']); ?>
                            </span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                
                <!-- Recent Reservations -->
                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fas fa-clock"></i> Recent Reservations</h2>
                        <a href="reservations.php">View All <i class="fas fa-arrow-right"></i></a>
                    </div>
                    
                    <?php foreach ($recent_reservations as $res): ?>
                    <div class="reservation-item">
                        <div class="reservation-info">
                            <h4><?php echo htmlspecialchars($res['full_name'] ?: $res['username']); ?></h4>
                            <p>
                                <i class="fas fa-calendar"></i> <?php echo date('M j, Y', strtotime($res['reservation_date'])); ?>
                                • <i class="fas fa-clock"></i> <?php echo substr($res['start_time'], 0, 5); ?>
                                • <i class="fas fa-users"></i> <?php echo $res['guests']; ?> guests
                            </p>
                        </div>
                        <span class="status-badge status-<?php echo $res['status']; ?>">
                            <?php echo ucfirst($res['status']); ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Popular Dates -->
            <div class="dashboard-card">
                <div class="card-header">
                    <h2><i class="fas fa-fire"></i> Most Popular Upcoming Dates</h2>
                </div>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                    <?php foreach ($popular_dates as $date): ?>
                    <div class="popular-date-item">
                        <div class="date-info">
                            <span class="date-badge">
                                <?php echo date('M j, Y', strtotime($date['reservation_date'])); ?>
                            </span>
                        </div>
                        <span class="status-badge status-confirmed">
                            <?php echo $date['booking_count']; ?> bookings
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <div style="margin-top: 2rem; display: flex; gap: 1rem; flex-wrap: wrap;">
                <a href="user_add.php" class="btn-admin">
                    <i class="fas fa-user-plus"></i> Add New User
                </a>
                <a href="../reservation.php" class="btn-admin btn-admin-outline">
                    <i class="fas fa-plus-circle"></i> Create Reservation
                </a>
                <a href="reports.php?type=monthly" class="btn-admin btn-admin-outline">
                    <i class="fas fa-chart-line"></i> Monthly Report
                </a>
                <a href="settings.php" class="btn-admin btn-admin-outline">
                    <i class="fas fa-sliders-h"></i> System Settings
                </a>
            </div>
        </main>
    </div>
    
    <script>
    // Toggle sidebar on mobile (optional)
    function toggleSidebar() {
        document.querySelector('.admin-sidebar').classList.toggle('show');
    }
    </script>
</body>
</html>