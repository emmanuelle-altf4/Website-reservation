<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

// Redirect if not staff or manager
redirectIfNotStaff();

$current_user = getCurrentUser();
$success = '';
$error = '';

// Handle status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'update_status') {
        $reservation_id = $_POST['reservation_id'] ?? 0;
        $new_status = $_POST['status'] ?? '';
        
        $valid_statuses = ['pending', 'confirmed', 'cancelled', 'completed'];
        if (in_array($new_status, $valid_statuses)) {
            $stmt = $pdo->prepare("UPDATE reservations SET status = ? WHERE id = ?");
            if ($stmt->execute([$new_status, $reservation_id])) {
                $success = "Reservation #$reservation_id status updated to $new_status";
            } else {
                $error = "Failed to update reservation status";
            }
        }
    }
}

// Get statistics
$total_reservations = $pdo->query("SELECT COUNT(*) FROM reservations")->fetchColumn();
$pending_count = $pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'pending'")->fetchColumn();
$confirmed_count = $pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'confirmed'")->fetchColumn();
$completed_count = $pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'completed'")->fetchColumn();
$cancelled_count = $pdo->query("SELECT COUNT(*) FROM reservations WHERE status = 'cancelled'")->fetchColumn();

// Get today's date
$today = date('Y-m-d');

// Get all reservations grouped by booking (you'll need a booking group identifier)
// For now, we'll group by user_id and consecutive dates
$stmt = $pdo->prepare("
    SELECT 
        r.*,
        u.username,
        u.full_name,
        u.email,
        u.phone,
        DATE(r.reservation_date) as single_date,
        TIME(r.start_time) as start_time,
        TIME(r.end_time) as end_time
    FROM reservations r
    JOIN users u ON r.user_id = u.id
    WHERE r.reservation_date >= ?
    ORDER BY r.user_id, r.reservation_date
");
$stmt->execute([$today]);
$all_reservations = $stmt->fetchAll();

// Group consecutive dates into bookings
$grouped_bookings = [];
$current_booking = null;

foreach ($all_reservations as $res) {
    $user_id = $res['user_id'];
    $current_date = $res['single_date'];
    
    // If this is a new user or we don't have a current booking
    if (!isset($grouped_bookings[$user_id])) {
        $grouped_bookings[$user_id] = [];
        $current_booking = [
            'user_id' => $user_id,
            'username' => $res['username'],
            'full_name' => $res['full_name'],
            'email' => $res['email'],
            'phone' => $res['phone'],
            'guests' => $res['guests'],
            'status' => $res['status'],
            'start_date' => $current_date,
            'end_date' => $current_date,
            'check_in_time' => $res['start_time'],
            'check_out_time' => $res['end_time'],
            'reservation_ids' => [$res['id']],
            'notes' => $res['notes']
        ];
        $grouped_bookings[$user_id][] = $current_booking;
    } else {
        // Check if this date is consecutive to the last booking for this user
        $last_booking = end($grouped_bookings[$user_id]);
        $last_date = $last_booking['end_date'];
        $next_date = date('Y-m-d', strtotime($last_date . ' +1 day'));
        
        if ($current_date == $next_date && 
            $last_booking['status'] == $res['status'] && 
            $last_booking['guests'] == $res['guests']) {
            // Extend the existing booking
            $last_booking['end_date'] = $current_date;
            $last_booking['reservation_ids'][] = $res['id'];
            // Update the last booking in the array
            $grouped_bookings[$user_id][key($grouped_bookings[$user_id])] = $last_booking;
        } else {
            // Start a new booking
            $new_booking = [
                'user_id' => $user_id,
                'username' => $res['username'],
                'full_name' => $res['full_name'],
                'email' => $res['email'],
                'phone' => $res['phone'],
                'guests' => $res['guests'],
                'status' => $res['status'],
                'start_date' => $current_date,
                'end_date' => $current_date,
                'check_in_time' => $res['start_time'],
                'check_out_time' => $res['end_time'],
                'reservation_ids' => [$res['id']],
                'notes' => $res['notes']
            ];
            $grouped_bookings[$user_id][] = $new_booking;
        }
    }
}

// Flatten the grouped bookings for display
$bookings_list = [];
foreach ($grouped_bookings as $user_bookings) {
    foreach ($user_bookings as $booking) {
        $bookings_list[] = $booking;
    }
}

// Sort by start date (most recent first)
usort($bookings_list, function($a, $b) {
    return strtotime($b['start_date']) - strtotime($a['start_date']);
});

// Get today's active bookings
$today_bookings = array_filter($bookings_list, function($booking) use ($today) {
    return $booking['start_date'] <= $today && $booking['end_date'] >= $today;
});

// Get upcoming bookings
$upcoming_bookings = array_filter($bookings_list, function($booking) use ($today) {
    return $booking['start_date'] > $today;
});

// Get recent bookings (last 30 days)
$last_month = date('Y-m-d', strtotime('-30 days'));
$recent_bookings = array_filter($bookings_list, function($booking) use ($last_month, $today) {
    return $booking['end_date'] >= $last_month && $booking['end_date'] < $today;
});

// Get base path
$base_path = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
if ($base_path == '/' || $base_path == '\\') {
    $base_path = '';
}
// Get pending payments count
$pending_payments_count = $pdo->query("SELECT COUNT(*) FROM payments WHERE payment_status = 'pending'")->fetchColumn();
// Remove /staff from base path for root links
$root_path = str_replace('/staff', '', $base_path);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard - Villanueva Resort</title>
    <link rel="stylesheet" href="<?php echo $root_path; ?>/assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Staff Dashboard Styles */
        .staff-container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .welcome-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 2rem;
            border-radius: 15px;
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .welcome-section h1 {
            margin: 0;
            font-size: 2rem;
            font-weight: 300;
            color: white;
        }
        
        .welcome-section p {
            margin: 0.5rem 0 0;
            opacity: 0.9;
            color: white;
        }
        
        .date-time {
            background: rgba(255,255,255,0.2);
            padding: 1rem;
            border-radius: 10px;
            text-align: center;
        }
        
        .date-time .date {
            font-size: 1.2rem;
            font-weight: 600;
        }
        
        .date-time .time {
            font-size: 1.5rem;
            font-weight: 700;
            margin-top: 0.25rem;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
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
            gap: 1rem;
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            background: #f8f9fa;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
        }
        
        .stat-icon.pending { color: #f39c12; }
        .stat-icon.confirmed { color: #27ae60; }
        .stat-icon.completed { color: #3498db; }
        .stat-icon.cancelled { color: #e74c3c; }
        .stat-icon.total { color: #b8860b; }
        
        .stat-info h3 {
            margin: 0;
            font-size: 1.8rem;
            color: #2c3e50;
        }
        
        .stat-info p {
            margin: 0;
            color: #666;
            font-size: 0.9rem;
        }
        
        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .action-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            text-decoration: none;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: all 0.3s;
        }
        
        .action-card:hover {
            background: #b8860b;
            color: white;
            transform: translateY(-5px);
        }
        
        .action-card:hover .action-icon {
            background: rgba(255,255,255,0.2);
            color: white;
        }
        
        .action-icon {
            width: 50px;
            height: 50px;
            background: #f8f9fa;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: #b8860b;
            transition: all 0.3s;
        }
        
        .action-content h4 {
            margin: 0 0 0.25rem;
            font-size: 1.1rem;
        }
        
        .action-content p {
            margin: 0;
            color: #666;
            font-size: 0.85rem;
        }
        
        .action-card:hover .action-content p {
            color: white;
        }

        /* Logout Card Override */
        .action-card.logout-card:hover {
            background: #dc3545 !important;
            color: white;
            transform: translateY(-5px);
        }

        .action-card.logout-card:hover .action-icon {
            background: rgba(220, 53, 69, 0.2) !important;
            color: white;
        }

        .action-card.logout-card:hover .action-content {
            color: white;
        }

        /* Section Styles */
        .dashboard-section {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .section-header h2 {
            margin: 0;
            font-size: 1.5rem;
            color: #2c3e50;
        }
        
        .section-header .badge {
            background: #b8860b;
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.85rem;
        }
        
        /* Table Styles - Updated for grouped display */
        .table-responsive {
            overflow-x: auto;
        }
        
        .reservation-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .reservation-table th {
            background: #f8f9fa;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: #2c3e50;
            font-size: 0.9rem;
        }
        
        .reservation-table td {
            padding: 1rem;
            border-bottom: 1px solid #eee;
            color: #666;
            vertical-align: middle;
        }
        
        .reservation-table tr:hover {
            background: #f8f9fa;
        }
        
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
            display: inline-block;
        }
        
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        
        .status-confirmed {
            background: #d4edda;
            color: #155724;
        }
        
        .status-cancelled {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-completed {
            background: #cce5ff;
            color: #004085;
        }
        
        .date-range {
            font-weight: 500;
            color: #2c3e50;
        }
        
        .date-range small {
            display: block;
            font-size: 0.75rem;
            color: #999;
            margin-top: 0.25rem;
        }
        
        .customer-info {
            display: flex;
            flex-direction: column;
        }
        
        .customer-name {
            font-weight: 600;
            color: #2c3e50;
        }
        
        .customer-email {
            font-size: 0.8rem;
            color: #999;
        }
        
        .contact-info {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
            font-size: 0.85rem;
        }
        
        .contact-info i {
            width: 16px;
            color: #b8860b;
        }
        
        .action-buttons {
            display: flex;
            gap: 0.5rem;
        }
        
        .btn-icon {
            width: 32px;
            height: 32px;
            border-radius: 6px;
            border: none;
            background: #f8f9fa;
            color: #666;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-icon:hover {
            background: #b8860b;
            color: white;
        }
        
        .btn-icon.view:hover {
            background: #3498db;
        }
        
        .btn-icon.edit:hover {
            background: #f39c12;
        }
        
        .status-select {
            padding: 0.25rem;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 0.8rem;
            width: 100px;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .nights-count {
            font-size: 0.75rem;
            color: #999;
            margin-left: 0.25rem;
        }
        
        @media (max-width: 768px) {
            .welcome-section {
                flex-direction: column;
                text-align: center;
                gap: 1rem;
            }
            
            .reservation-table th:nth-child(5),
            .reservation-table td:nth-child(5) {
                display: none;
            }
        }
    </style>
</head>
<body>
    <?php 
    $user = $current_user;
    ?>

    <div class="staff-container">
        <!-- Welcome Section -->
        <div class="welcome-section">
            <div>
                <h1>Welcome back, <?php echo htmlspecialchars($user['full_name'] ?: $user['username']); ?>!</h1>
                <p>Here's what's happening at Villanueva Resort today.</p>
            </div>
            <div class="date-time">
                <div class="date"><?php echo date('l, F j, Y'); ?></div>
                <div class="time" id="currentTime"><?php echo date('h:i:s A'); ?></div>
            </div>
        </div>

        <!-- Success/Error Messages -->
        <?php if($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>
        
        <?php if($error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

       
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon total">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $total_reservations; ?></h3>
                    <p>Total Reservations</p>
                </div>
            </div>

            
            <div class="stat-card">
                <div class="stat-icon pending">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $pending_count; ?></h3>
                    <p>Pending</p>
                </div>
            </div>

            
            <div class="stat-card">
                <div class="stat-icon confirmed">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $confirmed_count; ?></h3>
                    <p>Confirmed</p>
                </div>
            </div>

            
            <div class="stat-card">
                <div class="stat-icon completed">
                    <i class="fas fa-star"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $completed_count; ?></h3>
                    <p>Completed</p>
                </div>
            </div>

            
            <div class="stat-card">
                <div class="stat-icon cancelled">
                    <i class="fas fa-times-circle"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $cancelled_count; ?></h3>
                    <p>Cancelled</p>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <a href="calendar.php" class="action-card">
                <div class="action-icon">
                    <i class="fas fa-calendar"></i>
                </div>
                <div class="action-content">
                    <h4>View Calendar</h4>
                    <p>See all reservations</p>
                </div>
            </a>

            <!-- Add to staff/dashboard.php quick actions -->
<a href="confirm_payments.php" class="action-card">
    <div class="action-icon" style="color: #27ae60;">
        <i class="fas fa-money-bill-wave"></i>
    </div>
    <div class="action-content">
        <h4>Confirm Payments</h4>
        <p><?php echo $pending_payments_count ?? 0; ?> pending</p>
    </div>
</a>
            <a href="reservation.php" class="action-card">
                <div class="action-icon">
                    <i class="fas fa-plus-circle"></i>
                </div>
                <div class="action-content">
                    <h4>New Reservation</h4>
                    <p>Create booking for guest</p>
                </div>
            </a>
            
            <a href="reports.php" class="action-card">
                <div class="action-icon">
                    <i class="fas fa-chart-bar"></i>
                </div>
                <div class="action-content">
                    <h4>Reports</h4>
                    <p>View analytics</p>
                </div>
            </a>
            
            <a href="settings.php" class="action-card">
                <div class="action-icon">
                    <i class="fas fa-cog"></i>
                </div>
                <div class="action-content">
                    <h4>Settings</h4>
                    <p>Configure preferences</p>
                </div>
            </a>

            <a href="<?php echo $root_path; ?>/logout.php" class="action-card logout-card" style="background: #f8d7da; border: 1px solid #f5c6cb;">
                <div class="action-icon" style="color: #e74c3c; background: rgba(231, 76, 60, 0.1);">
                    <i class="fas fa-sign-out-alt"></i>
                </div>
                <div class="action-content" style="color: #721c24;">
                    <h4>Logout</h4>
                    <p>End your session</p>
                </div>
            </a>
        </div>

        <!-- Today's Active Bookings -->
        <div class="dashboard-section">
            <div class="section-header">
                <h2>Today's Active Bookings</h2>
                <span class="badge"><?php echo count($today_bookings); ?> bookings</span>
            </div>
            
            <div class="table-responsive">
                <table class="reservation-table">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Customer</th>
                            <th>Guests</th>
                            <th>Status</th>
                            <th>Date Range</th>
                            <th>Contact</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($today_bookings)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 2rem; color: #999;">
                                    <i class="fas fa-calendar-check" style="font-size: 2rem; margin-bottom: 0.5rem;"></i>
                                    <br>No active bookings for today
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($today_bookings as $booking): 
                                $nights = (strtotime($booking['end_date']) - strtotime($booking['start_date'])) / 86400;
                            ?>
                            <tr>
                                <td>
                                    <?php echo date('h:i A', strtotime($booking['check_in_time'])); ?>
                                    <br><small style="color: #999;">Check-in</small>
                                </td>
                                <td>
                                    <div class="customer-info">
                                        <span class="customer-name"><?php echo htmlspecialchars($booking['full_name'] ?: $booking['username']); ?></span>
                                        <?php if ($booking['notes']): ?>
                                            <small style="color: #f39c12;">📝 Has notes</small>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td><?php echo $booking['guests']; ?></td>
                                <td>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="reservation_id" value="<?php echo $booking['reservation_ids'][0]; ?>">
                                        <select name="status" class="status-select" onchange="this.form.submit()">
                                            <option value="pending" <?php echo $booking['status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                            <option value="confirmed" <?php echo $booking['status'] == 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                                            <option value="completed" <?php echo $booking['status'] == 'completed' ? 'selected' : ''; ?>>Completed</option>
                                            <option value="cancelled" <?php echo $booking['status'] == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                        </select>
                                    </form>
                                </td>
                                <td>
                                    <span class="date-range">
                                        <?php echo date('M j', strtotime($booking['start_date'])); ?> - 
                                        <?php echo date('M j, Y', strtotime($booking['end_date'])); ?>
                                        <small><?php echo $nights; ?> night<?php echo $nights > 1 ? 's' : ''; ?></small>
                                    </span>
                                </td>
                                <td>
                                    <div class="contact-info">
                                        <span><i class="fas fa-phone"></i> <?php echo htmlspecialchars($booking['phone'] ?: 'N/A'); ?></span>
                                        <span><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($booking['email']); ?></span>
                                    </div>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn-icon view" onclick="viewReservation(<?php echo $booking['reservation_ids'][0]; ?>)" title="View Details">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <button class="btn-icon edit" onclick="editReservation(<?php echo $booking['reservation_ids'][0]; ?>)" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Upcoming Bookings -->
        <div class="dashboard-section">
            <div class="section-header">
                <h2>Upcoming Bookings</h2>
                <span class="badge"><?php echo count($upcoming_bookings); ?> upcoming</span>
            </div>
            
            <div class="table-responsive">
                <table class="reservation-table">
                    <thead>
                        <tr>
                            <th>Check-in</th>
                            <th>Customer</th>
                            <th>Guests</th>
                            <th>Status</th>
                            <th>Date Range</th>
                            <th>Contact</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($upcoming_bookings)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 2rem; color: #999;">
                                    <i class="fas fa-calendar-plus" style="font-size: 2rem; margin-bottom: 0.5rem;"></i>
                                    <br>No upcoming bookings
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($upcoming_bookings as $booking): 
                                $nights = (strtotime($booking['end_date']) - strtotime($booking['start_date'])) / 86400;
                            ?>
                            <tr>
                                <td>
                                    <?php echo date('M j, Y', strtotime($booking['start_date'])); ?>
                                    <br><small style="color: #999;"><?php echo date('h:i A', strtotime($booking['check_in_time'])); ?></small>
                                </td>
                                <td>
                                    <div class="customer-info">
                                        <span class="customer-name"><?php echo htmlspecialchars($booking['full_name'] ?: $booking['username']); ?></span>
                                    </div>
                                </td>
                                <td><?php echo $booking['guests']; ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $booking['status']; ?>">
                                        <?php echo ucfirst($booking['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="date-range">
                                        <?php echo date('M j', strtotime($booking['start_date'])); ?> - 
                                        <?php echo date('M j, Y', strtotime($booking['end_date'])); ?>
                                        <small><?php echo $nights; ?> night<?php echo $nights > 1 ? 's' : ''; ?></small>
                                    </span>
                                </td>
                                <td>
                                    <div class="contact-info">
                                        <span><i class="fas fa-phone"></i> <?php echo htmlspecialchars($booking['phone'] ?: 'N/A'); ?></span>
                                    </div>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn-icon view" onclick="viewReservation(<?php echo $booking['reservation_ids'][0]; ?>)" title="View Details">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Bookings (Last 30 Days) -->
        <div class="dashboard-section">
            <div class="section-header">
                <h2>Recent Activity</h2>
                <span class="badge">Last 30 days</span>
            </div>
            
            <div class="table-responsive">
                <table class="reservation-table">
                    <thead>
                        <tr>
                            <th>Stay Date</th>
                            <th>Customer</th>
                            <th>Guests</th>
                            <th>Status</th>
                            <th>Date Range</th>
                            <th>Contact</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_bookings as $booking): 
                            $nights = (strtotime($booking['end_date']) - strtotime($booking['start_date'])) / 86400;
                        ?>
                        <tr>
                            <td>
                                <?php echo date('M j', strtotime($booking['start_date'])); ?>
                                <br><small style="color: #999;">Checked <?php echo $booking['start_date'] < $today ? 'in' : 'out'; ?></small>
                            </td>
                            <td>
                                <div class="customer-info">
                                    <span class="customer-name"><?php echo htmlspecialchars($booking['full_name'] ?: $booking['username']); ?></span>
                                    <span class="customer-email"><?php echo htmlspecialchars($booking['email']); ?></span>
                                </div>
                            </td>
                            <td><?php echo $booking['guests']; ?></td>
                            <td>
                                <span class="status-badge status-<?php echo $booking['status']; ?>">
                                    <?php echo ucfirst($booking['status']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="date-range">
                                    <?php echo date('M j', strtotime($booking['start_date'])); ?> - 
                                    <?php echo date('M j, Y', strtotime($booking['end_date'])); ?>
                                </span>
                            </td>
                            <td>
                                <div class="contact-info">
                                    <span><i class="fas fa-phone"></i> <?php echo htmlspecialchars($booking['phone'] ?: 'N/A'); ?></span>
                                </div>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <button class="btn-icon view" onclick="viewReservation(<?php echo $booking['reservation_ids'][0]; ?>)" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Monthly Statistics Summary -->
        <div class="dashboard-section">
            <div class="section-header">
                <h2>Monthly Summary - <?php echo date('F Y'); ?></h2>
            </div>
            
            <?php
            // Get monthly statistics
            $stmt = $pdo->prepare("SELECT 
                                   COUNT(*) as total,
                                   SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed,
                                   SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                                   SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                                   SUM(guests) as total_guests
                                   FROM reservations 
                                   WHERE MONTH(reservation_date) = ? AND YEAR(reservation_date) = ?");
            $stmt->execute([date('m'), date('Y')]);
            $monthly_stats = $stmt->fetch();
            ?>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 1rem;">
                <div style="text-align: center; padding: 1rem; background: #f8f9fa; border-radius: 10px;">
                    <div style="font-size: 2rem; font-weight: 600; color: #2c3e50;"><?php echo $monthly_stats['total'] ?? 0; ?></div>
                    <div style="color: #666;">Total Bookings</div>
                </div>
                <div style="text-align: center; padding: 1rem; background: #f8f9fa; border-radius: 10px;">
                    <div style="font-size: 2rem; font-weight: 600; color: #27ae60;"><?php echo $monthly_stats['confirmed'] ?? 0; ?></div>
                    <div style="color: #666;">Confirmed</div>
                </div>
                <div style="text-align: center; padding: 1rem; background: #f8f9fa; border-radius: 10px;">
                    <div style="font-size: 2rem; font-weight: 600; color: #3498db;"><?php echo $monthly_stats['completed'] ?? 0; ?></div>
                    <div style="color: #666;">Completed</div>
                </div>
                <div style="text-align: center; padding: 1rem; background: #f8f9fa; border-radius: 10px;">
                    <div style="font-size: 2rem; font-weight: 600; color: #e74c3c;"><?php echo $monthly_stats['cancelled'] ?? 0; ?></div>
                    <div style="color: #666;">Cancelled</div>
                </div>
                <div style="text-align: center; padding: 1rem; background: #f8f9fa; border-radius: 10px;">
                    <div style="font-size: 2rem; font-weight: 600; color: #b8860b;"><?php echo $monthly_stats['total_guests'] ?? 0; ?></div>
                    <div style="color: #666;">Total Guests</div>
                </div>
            </div>
        </div>
    </div>

    <script>
    // Update time every second
    function updateTime() {
        const now = new Date();
        const timeString = now.toLocaleTimeString('en-US', { 
            hour: '2-digit', 
            minute: '2-digit', 
            second: '2-digit',
            hour12: true 
        });
        document.getElementById('currentTime').textContent = timeString;
    }
    setInterval(updateTime, 1000);

    // View reservation details
    function viewReservation(id) {
        window.location.href = `view_reservation.php?id=${id}`;
    }

    // Edit reservation
    function editReservation(id) {
        window.location.href = `edit_reservation.php?id=${id}`;
    }

    // Confirm status changes
    document.querySelectorAll('.status-select').forEach(select => {
        select.addEventListener('change', function(e) {
            const newStatus = this.value;
            if (!confirm(`Are you sure you want to change the status to ${newStatus}?`)) {
                e.preventDefault();
                this.value = this.getAttribute('data-original') || this.value;
            }
        });
        
        // Store original value
        select.setAttribute('data-original', select.value);
    });
    </script>

    <?php include '../includes/footer.php'; ?>
</body>
</html>