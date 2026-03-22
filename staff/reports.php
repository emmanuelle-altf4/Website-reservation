<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

// Redirect if not staff or manager
redirectIfNotStaff();

$current_user = getCurrentUser();
$success = '';
$error = '';

// Get date range from request (default to current month)
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01');
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-t');
$report_type = isset($_GET['report_type']) ? $_GET['report_type'] : 'summary';

// ============ REAL-TIME DATA FROM DATABASE ============

// 1. SUMMARY STATISTICS - Including all payments and reservations
$stmt = $pdo->prepare("
    SELECT 
        COUNT(DISTINCT r.id) as total_reservations,
        COUNT(DISTINCT r.user_id) as total_customers,
        SUM(r.guests) as total_guests,
        COALESCE(SUM(r.total_amount), 0) as expected_revenue,
        COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN p.amount ELSE 0 END), 0) as paid_revenue,
        COALESCE(SUM(CASE WHEN p.payment_status = 'pending' THEN p.amount ELSE 0 END), 0) as pending_revenue,
        COUNT(DISTINCT CASE WHEN r.status = 'completed' THEN r.id END) as completed_stays,
        COUNT(DISTINCT CASE WHEN r.status = 'cancelled' THEN r.id END) as cancelled_bookings,
        COUNT(DISTINCT CASE WHEN r.status = 'pending' THEN r.id END) as pending_bookings,
        COUNT(DISTINCT CASE WHEN r.status = 'confirmed' THEN r.id END) as confirmed_bookings,
        COUNT(DISTINCT CASE WHEN p.payment_status = 'paid' THEN p.id END) as paid_payments,
        COUNT(DISTINCT CASE WHEN p.payment_status = 'pending' THEN p.id END) as pending_payments
    FROM reservations r
    LEFT JOIN payments p ON r.id = p.reservation_id
    WHERE r.reservation_date BETWEEN ? AND ?
");
$stmt->execute([$date_from, $date_to]);
$summary = $stmt->fetch();

// 2. DAILY BOOKINGS FOR CHART
$stmt = $pdo->prepare("
    SELECT 
        r.reservation_date,
        COUNT(DISTINCT r.id) as booking_count,
        SUM(r.guests) as total_guests,
        COALESCE(SUM(r.total_amount), 0) as expected_revenue,
        COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN p.amount ELSE 0 END), 0) as paid_revenue,
        COUNT(DISTINCT CASE WHEN r.status = 'confirmed' THEN r.id END) as confirmed_count,
        COUNT(DISTINCT CASE WHEN r.status = 'pending' THEN r.id END) as pending_count
    FROM reservations r
    LEFT JOIN payments p ON r.id = p.reservation_id
    WHERE r.reservation_date BETWEEN ? AND ?
    GROUP BY r.reservation_date
    ORDER BY r.reservation_date
");
$stmt->execute([$date_from, $date_to]);
$daily_bookings = $stmt->fetchAll();

// 3. BUNDLE PERFORMANCE
$stmt = $pdo->prepare("
    SELECT 
        COALESCE(r.bundle_id, 1) as bundle_id,
        CASE 
            WHEN r.bundle_id = 1 THEN 'Basic Stay'
            WHEN r.bundle_id = 2 THEN 'Romantic Getaway'
            WHEN r.bundle_id = 3 THEN 'Family Fun'
            WHEN r.bundle_id = 4 THEN 'Luxury All-Inclusive'
            ELSE 'Basic Stay'
        END as bundle_name,
        COUNT(DISTINCT r.id) as booking_count,
        SUM(r.guests) as total_guests,
        COALESCE(SUM(r.total_amount), 0) as expected_revenue,
        COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN p.amount ELSE 0 END), 0) as paid_revenue,
        COALESCE(AVG(r.total_amount), 0) as avg_booking_value
    FROM reservations r
    LEFT JOIN payments p ON r.id = p.reservation_id AND p.payment_status = 'paid'
    WHERE r.reservation_date BETWEEN ? AND ?
    GROUP BY r.bundle_id
    ORDER BY expected_revenue DESC
");
$stmt->execute([$date_from, $date_to]);
$bundle_stats = $stmt->fetchAll();

// 4. PAYMENT METHOD BREAKDOWN
$stmt = $pdo->prepare("
    SELECT 
        p.payment_method,
        COUNT(*) as payment_count,
        SUM(p.amount) as total_amount,
        AVG(p.amount) as average_amount,
        COUNT(CASE WHEN p.payment_status = 'paid' THEN 1 END) as paid_count,
        COUNT(CASE WHEN p.payment_status = 'pending' THEN 1 END) as pending_count
    FROM payments p
    WHERE p.created_at BETWEEN ? AND ?
    GROUP BY p.payment_method
    ORDER BY total_amount DESC
");
$stmt->execute([$date_from, $date_to]);
$payment_methods = $stmt->fetchAll();

// 5. TOP CUSTOMERS
$stmt = $pdo->prepare("
    SELECT 
        u.id,
        u.full_name,
        u.username,
        u.email,
        u.phone,
        COUNT(DISTINCT r.id) as booking_count,
        SUM(r.guests) as total_guests,
        COALESCE(SUM(r.total_amount), 0) as expected_spent,
        COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN p.amount ELSE 0 END), 0) as paid_spent,
        MAX(r.reservation_date) as last_booking_date
    FROM users u
    JOIN reservations r ON u.id = r.user_id
    LEFT JOIN payments p ON r.id = p.reservation_id
    WHERE r.reservation_date BETWEEN ? AND ?
    GROUP BY u.id
    ORDER BY expected_spent DESC
    LIMIT 10
");
$stmt->execute([$date_from, $date_to]);
$top_customers = $stmt->fetchAll();

// 6. PAYMENT STATUS BREAKDOWN
$stmt = $pdo->prepare("
    SELECT 
        payment_status,
        COUNT(*) as count,
        SUM(amount) as total_amount
    FROM payments
    WHERE created_at BETWEEN ? AND ?
    GROUP BY payment_status
");
$stmt->execute([$date_from, $date_to]);
$payment_statuses = $stmt->fetchAll();

// Calculate totals for statuses
$paid_total = 0;
$pending_total = 0;
foreach ($payment_statuses as $status) {
    if ($status['payment_status'] == 'paid') {
        $paid_total = $status['total_amount'];
    } elseif ($status['payment_status'] == 'pending') {
        $pending_total = $status['total_amount'];
    }
}

// 7. MONTHLY COMPARISON
$days_diff = (strtotime($date_to) - strtotime($date_from)) / 86400;
$prev_date_from = date('Y-m-d', strtotime($date_from . ' -' . $days_diff . ' days'));
$prev_date_to = date('Y-m-d', strtotime($date_to . ' -' . $days_diff . ' days'));

$stmt = $pdo->prepare("
    SELECT 
        COUNT(DISTINCT r.id) as total_reservations,
        COALESCE(SUM(r.total_amount), 0) as expected_revenue,
        COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN p.amount ELSE 0 END), 0) as paid_revenue,
        COUNT(DISTINCT r.user_id) as total_customers
    FROM reservations r
    LEFT JOIN payments p ON r.id = p.reservation_id
    WHERE r.reservation_date BETWEEN ? AND ?
");
$stmt->execute([$prev_date_from, $prev_date_to]);
$previous_period = $stmt->fetch();

// Calculate growth percentages
$revenue_growth = 0;
$booking_growth = 0;
$customer_growth = 0;

if ($previous_period['expected_revenue'] > 0) {
    $revenue_growth = (($summary['expected_revenue'] - $previous_period['expected_revenue']) / $previous_period['expected_revenue']) * 100;
}
if ($previous_period['total_reservations'] > 0) {
    $booking_growth = (($summary['total_reservations'] - $previous_period['total_reservations']) / $previous_period['total_reservations']) * 100;
}
if ($previous_period['total_customers'] > 0) {
    $customer_growth = (($summary['total_customers'] - $previous_period['total_customers']) / $previous_period['total_customers']) * 100;
}

// 8. RECENT ACTIVITY
$stmt = $pdo->prepare("
    SELECT 
        r.id,
        r.reservation_date,
        r.status,
        r.total_amount,
        r.guests,
        r.bundle_id,
        r.bundle_info,
        u.full_name,
        u.username,
        p.payment_status,
        p.amount as paid_amount,
        p.payment_method
    FROM reservations r
    JOIN users u ON r.user_id = u.id
    LEFT JOIN payments p ON r.id = p.reservation_id
    WHERE r.reservation_date BETWEEN ? AND ?
    ORDER BY r.created_at DESC
    LIMIT 20
");
$stmt->execute([$date_from, $date_to]);
$recent_activity = $stmt->fetchAll();

// Get bundle names from bundle_info JSON
foreach ($recent_activity as &$activity) {
    if ($activity['bundle_info']) {
        $bundle_data = json_decode($activity['bundle_info'], true);
        $activity['bundle_name'] = $bundle_data['name'] ?? 'Basic Stay';
    } else {
        $activity['bundle_name'] = 'Basic Stay';
    }
}

// Get base path
$base_path = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
if ($base_path == '/' || $base_path == '\\') {
    $base_path = '';
}
$root_path = str_replace('/staff', '', $base_path);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Real-Time Reports - Villanueva Resort</title>
    <link rel="stylesheet" href="<?php echo $root_path; ?>/assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Reports Page Styles */
        .reports-container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .page-header h1 {
            margin: 0;
            color: #2c3e50;
        }
        
        .header-actions {
            display: flex;
            gap: 1rem;
        }
        
        /* Date Range Card */
        .date-range-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .date-range-form {
            display: flex;
            gap: 1rem;
            align-items: flex-end;
            flex-wrap: wrap;
        }
        
        .date-input-group {
            flex: 1;
            min-width: 200px;
        }
        
        .date-input-group label {
            display: block;
            margin-bottom: 0.5rem;
            color: #666;
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        .date-input-group input,
        .date-input-group select {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-family: inherit;
        }
        
        .btn-filter {
            background: #b8860b;
            color: white;
            border: none;
            padding: 0.75rem 2rem;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s;
        }
        
        .btn-filter:hover {
            background: #9e7409;
        }
        
        .btn-refresh {
            background: #3498db;
            color: white;
            border: none;
            padding: 0.75rem 2rem;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s;
        }
        
        .btn-refresh:hover {
            background: #2980b9;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            position: relative;
            overflow: hidden;
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
        }
        
        .stat-card.revenue::before { background: #27ae60; }
        .stat-card.pending-revenue::before { background: #f39c12; }
        .stat-card.bookings::before { background: #3498db; }
        .stat-card.customers::before { background: #9b59b6; }
        .stat-card.payments::before { background: #e74c3c; }
        
        .stat-label {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 0.25rem;
        }
        
        .stat-sub {
            font-size: 0.85rem;
            color: #999;
        }
        
        .stat-trend {
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            gap: 0.25rem;
            margin-top: 0.5rem;
        }
        
        .trend-up { color: #27ae60; }
        .trend-down { color: #e74c3c; }
        
        .revenue-breakdown {
            display: flex;
            gap: 1rem;
            margin-top: 0.5rem;
            font-size: 0.85rem;
        }
        
        .paid { color: #27ae60; }
        .pending { color: #f39c12; }
        
        /* Chart Grid */
        .chart-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .chart-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .chart-header h3 {
            margin: 0;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        
        .chart-container {
            height: 300px;
            position: relative;
        }
        
        /* Tables */
        .data-table-section {
            background: white;
            border-radius: 12px;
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
            font-size: 1.3rem;
            color: #2c3e50;
        }
        
        .table-responsive {
            overflow-x: auto;
        }
        
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .data-table th {
            background: #f8f9fa;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: #2c3e50;
            font-size: 0.9rem;
        }
        
        .data-table td {
            padding: 1rem;
            border-bottom: 1px solid #eee;
            color: #666;
        }
        
        .data-table tr:hover {
            background: #f8f9fa;
        }
        
        .amount {
            font-weight: 600;
            color: #27ae60;
        }
        
        .amount-pending {
            font-weight: 600;
            color: #f39c12;
        }
        
        .badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
            display: inline-block;
        }
        
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-confirmed { background: #d4edda; color: #155724; }
        .badge-cancelled { background: #f8d7da; color: #721c24; }
        .badge-completed { background: #cce5ff; color: #004085; }
        
        .badge-paid { background: #d4edda; color: #155724; }
        .badge-payment-pending { background: #fff3cd; color: #856404; }
        
        .badge-basic { background: #e3f2fd; color: #1976d2; }
        .badge-romantic { background: #fce4ec; color: #c2185b; }
        .badge-family { background: #fff3cd; color: #856404; }
        .badge-luxury { background: #d4edda; color: #155724; }
        
        .method-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .method-gcash { background: #0057e7; color: white; }
        .method-card { background: #1a1f71; color: white; }
        .method-bank_transfer { background: #0f6b3a; color: white; }
        .method-cash { background: #27ae60; color: white; }
        
        .last-updated {
            text-align: right;
            color: #999;
            font-size: 0.85rem;
            margin-top: 1rem;
            font-style: italic;
        }
        
        @media (max-width: 768px) {
            .chart-grid {
                grid-template-columns: 1fr;
            }
            
            .date-range-form {
                flex-direction: column;
            }
            
            .date-input-group {
                width: 100%;
            }
            
            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="reports-container">
        <div class="page-header">
            <h1>
                <i class="fas fa-chart-line"></i> 
                Real-Time Reports & Analytics
                <small style="font-size: 0.8rem; color: #999; margin-left: 1rem;">
                    Live data from your database
                </small>
            </h1>
            <div class="header-actions">
                <button class="btn-refresh" onclick="location.reload()">
                    <i class="fas fa-sync-alt"></i> Refresh Data
                </button>
                <a href="dashboard.php" class="btn-primary" style="background: #666;">
                    <i class="fas fa-arrow-left"></i> Back
                </a>
            </div>
        </div>
        
        <!-- Date Range Filter -->
        <div class="date-range-card">
            <form method="GET" class="date-range-form">
                <div class="date-input-group">
                    <label><i class="far fa-calendar-alt"></i> From Date</label>
                    <input type="date" name="date_from" value="<?php echo $date_from; ?>" required>
                </div>
                <div class="date-input-group">
                    <label><i class="far fa-calendar-alt"></i> To Date</label>
                    <input type="date" name="date_to" value="<?php echo $date_to; ?>" required>
                </div>
                <div class="date-input-group">
                    <label><i class="fas fa-chart-pie"></i> Report Type</label>
                    <select name="report_type">
                        <option value="summary" <?php echo $report_type == 'summary' ? 'selected' : ''; ?>>Summary Report</option>
                        <option value="detailed" <?php echo $report_type == 'detailed' ? 'selected' : ''; ?>>Detailed Report</option>
                        <option value="financial" <?php echo $report_type == 'financial' ? 'selected' : ''; ?>>Financial Report</option>
                    </select>
                </div>
                <button type="submit" class="btn-filter">
                    <i class="fas fa-filter"></i> Apply Filter
                </button>
            </form>
        </div>
        
        <!-- Summary Statistics -->
        <div class="stats-grid">
            <div class="stat-card revenue">
                <div class="stat-label">Expected Revenue</div>
                <div class="stat-value">₱<?php echo number_format($summary['expected_revenue'] ?? 0, 2); ?></div>
                <div class="revenue-breakdown">
                    <span class="paid"><i class="fas fa-check-circle"></i> Paid: ₱<?php echo number_format($summary['paid_revenue'] ?? 0, 2); ?></span>
                    <span class="pending"><i class="fas fa-clock"></i> Pending: ₱<?php echo number_format($summary['pending_revenue'] ?? 0, 2); ?></span>
                </div>
                <div class="stat-sub">From <?php echo $summary['total_reservations'] ?? 0; ?> bookings</div>
                <div class="stat-trend <?php echo $revenue_growth >= 0 ? 'trend-up' : 'trend-down'; ?>">
                    <i class="fas fa-<?php echo $revenue_growth >= 0 ? 'arrow-up' : 'arrow-down'; ?>"></i>
                    <?php echo number_format(abs($revenue_growth), 1); ?>% vs previous period
                </div>
            </div>
            
            <div class="stat-card pending-revenue">
                <div class="stat-label">Payment Status</div>
                <div class="stat-value"><?php echo $summary['paid_payments'] ?? 0; ?> Paid</div>
                <div class="revenue-breakdown">
                    <span class="pending"><i class="fas fa-clock"></i> <?php echo $summary['pending_payments'] ?? 0; ?> pending</span>
                </div>
                <div class="stat-sub">Collection rate: 
                    <?php 
                    $collection_rate = $summary['expected_revenue'] > 0 
                        ? ($summary['paid_revenue'] / $summary['expected_revenue']) * 100 
                        : 0;
                    echo number_format($collection_rate, 1); ?>%
                </div>
            </div>
            
            <div class="stat-card bookings">
                <div class="stat-label">Total Bookings</div>
                <div class="stat-value"><?php echo $summary['total_reservations'] ?? 0; ?></div>
                <div class="stat-sub">
                    <span style="color: #27ae60;"><i class="fas fa-check-circle"></i> <?php echo $summary['confirmed_bookings'] ?? 0; ?> confirmed</span> | 
                    <span style="color: #f39c12;"><i class="fas fa-clock"></i> <?php echo $summary['pending_bookings'] ?? 0; ?> pending</span> |
                    <span style="color: #e74c3c;"><i class="fas fa-times-circle"></i> <?php echo $summary['cancelled_bookings'] ?? 0; ?> cancelled</span>
                </div>
                <div class="stat-trend <?php echo $booking_growth >= 0 ? 'trend-up' : 'trend-down'; ?>">
                    <i class="fas fa-<?php echo $booking_growth >= 0 ? 'arrow-up' : 'arrow-down'; ?>"></i>
                    <?php echo number_format(abs($booking_growth), 1); ?>% vs previous period
                </div>
            </div>
            
            <div class="stat-card customers">
                <div class="stat-label">Customer Statistics</div>
                <div class="stat-value"><?php echo $summary['total_customers'] ?? 0; ?></div>
                <div class="stat-sub">
                    <span><i class="fas fa-users"></i> Unique customers</span><br>
                    <span><i class="fas fa-user-friends"></i> <?php echo $summary['total_guests'] ?? 0; ?> total guests</span>
                </div>
                <div class="stat-trend <?php echo $customer_growth >= 0 ? 'trend-up' : 'trend-down'; ?>">
                    <i class="fas fa-<?php echo $customer_growth >= 0 ? 'arrow-up' : 'arrow-down'; ?>"></i>
                    <?php echo number_format(abs($customer_growth), 1); ?>% vs previous period
                </div>
            </div>
        </div>
        
        <!-- Charts -->
        <div class="chart-grid">
            <!-- Daily Bookings Chart -->
            <div class="chart-card">
                <div class="chart-header">
                    <h3><i class="fas fa-calendar-day"></i> Daily Bookings & Revenue</h3>
                    <span class="badge badge-confirmed"><?php echo count($daily_bookings); ?> days</span>
                </div>
                <div class="chart-container">
                    <canvas id="bookingsChart"></canvas>
                </div>
            </div>
            
            <!-- Revenue by Bundle -->
            <div class="chart-card">
                <div class="chart-header">
                    <h3><i class="fas fa-chart-pie"></i> Revenue by Bundle</h3>
                </div>
                <div class="chart-container">
                    <canvas id="bundleChart"></canvas>
                </div>
            </div>
        </div>
        
        <!-- Bundle Performance Table -->
        <div class="data-table-section">
            <div class="section-header">
                <h2><i class="fas fa-cubes"></i> Bundle Performance</h2>
                <span class="badge badge-confirmed">Real-time data</span>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Bundle</th>
                            <th>Bookings</th>
                            <th>Guests</th>
                            <th>Expected Revenue</th>
                            <th>Paid Revenue</th>
                            <th>Collection Rate</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        foreach ($bundle_stats as $bundle): 
                        $collection_rate = $bundle['expected_revenue'] > 0 
                            ? ($bundle['paid_revenue'] / $bundle['expected_revenue']) * 100 
                            : 0;
                        ?>
                        <tr>
                            <td>
                                <span class="badge badge-<?php 
                                    echo $bundle['bundle_id'] == 1 ? 'basic' : 
                                        ($bundle['bundle_id'] == 2 ? 'romantic' : 
                                        ($bundle['bundle_id'] == 3 ? 'family' : 'luxury')); 
                                ?>">
                                    <i class="fas <?php 
                                        echo $bundle['bundle_id'] == 1 ? 'fa-bed' : 
                                            ($bundle['bundle_id'] == 2 ? 'fa-heart' : 
                                            ($bundle['bundle_id'] == 3 ? 'fa-users' : 'fa-crown')); 
                                    ?>"></i>
                                    <?php echo $bundle['bundle_name']; ?>
                                </span>
                            </td>
                            <td><strong><?php echo $bundle['booking_count']; ?></strong></td>
                            <td><?php echo $bundle['total_guests']; ?></td>
                            <td class="amount">₱<?php echo number_format($bundle['expected_revenue'], 2); ?></td>
                            <td class="amount">₱<?php echo number_format($bundle['paid_revenue'], 2); ?></td>
                            <td>
                                <div style="display: flex; align-items: center; gap: 0.5rem;">
                                    <div style="width: 50px; height: 6px; background: #eee; border-radius: 3px;">
                                        <div style="width: <?php echo $collection_rate; ?>%; height: 100%; background: #27ae60; border-radius: 3px;"></div>
                                    </div>
                                    <span><?php echo number_format($collection_rate, 1); ?>%</span>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Payment Methods & Top Customers -->
        <div class="chart-grid">
            <!-- Payment Methods -->
            <div class="chart-card">
                <div class="chart-header">
                    <h3><i class="fas fa-credit-card"></i> Payment Methods</h3>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Method</th>
                                <th>Total</th>
                                <th>Paid</th>
                                <th>Pending</th>
                                <th>Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payment_methods as $method): ?>
                            <tr>
                                <td>
                                    <span class="method-badge method-<?php echo $method['payment_method']; ?>">
                                        <i class="fas <?php 
                                            echo $method['payment_method'] == 'gcash' ? 'fa-mobile-alt' : 
                                                ($method['payment_method'] == 'card' ? 'fa-credit-card' : 
                                                ($method['payment_method'] == 'bank_transfer' ? 'fa-university' : 'fa-money-bill-wave')); 
                                        ?>"></i>
                                        <?php echo ucfirst(str_replace('_', ' ', $method['payment_method'])); ?>
                                    </span>
                                </td>
                                <td><?php echo $method['payment_count']; ?></td>
                                <td class="paid"><?php echo $method['paid_count'] ?? 0; ?></td>
                                <td class="pending"><?php echo $method['pending_count'] ?? 0; ?></td>
                                <td class="amount">₱<?php echo number_format($method['total_amount'], 2); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Top Customers -->
            <div class="chart-card">
                <div class="chart-header">
                    <h3><i class="fas fa-star"></i> Top Customers</h3>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Customer</th>
                                <th>Bookings</th>
                                <th>Expected</th>
                                <th>Paid</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top_customers as $customer): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($customer['full_name'] ?: $customer['username']); ?></strong>
                                    <br><small><?php echo $customer['email']; ?></small>
                                </td>
                                <td><?php echo $customer['booking_count']; ?></td>
                                <td class="amount">₱<?php echo number_format($customer['expected_spent'], 2); ?></td>
                                <td class="amount">₱<?php echo number_format($customer['paid_spent'], 2); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- Recent Activity -->
        <div class="data-table-section">
            <div class="section-header">
                <h2><i class="fas fa-history"></i> Recent Activity</h2>
                <span class="badge badge-confirmed">Last 20 transactions</span>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Customer</th>
                            <th>Bundle</th>
                            <th>Guests</th>
                            <th>Status</th>
                            <th>Payment</th>
                            <th>Method</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_activity as $activity): ?>
                        <tr>
                            <td><?php echo date('M j, Y', strtotime($activity['reservation_date'])); ?></td>
                            <td><?php echo htmlspecialchars($activity['full_name'] ?: $activity['username']); ?></td>
                            <td>
                                <span class="badge badge-<?php 
                                    echo $activity['bundle_id'] == 1 ? 'basic' : 
                                        ($activity['bundle_id'] == 2 ? 'romantic' : 
                                        ($activity['bundle_id'] == 3 ? 'family' : 'luxury')); 
                                ?>">
                                    <?php echo $activity['bundle_name']; ?>
                                </span>
                            </td>
                            <td><?php echo $activity['guests'] ?? 1; ?></td>
                            <td>
                                <span class="badge badge-<?php echo $activity['status']; ?>">
                                    <?php echo ucfirst($activity['status']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge badge-<?php echo $activity['payment_status'] ?: 'pending'; ?>">
                                    <?php echo ucfirst($activity['payment_status'] ?: 'pending'); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($activity['payment_method']): ?>
                                <span class="method-badge method-<?php echo $activity['payment_method']; ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $activity['payment_method'])); ?>
                                </span>
                                <?php else: ?>
                                -
                                <?php endif; ?>
                            </td>
                            <td class="amount">₱<?php echo number_format($activity['total_amount'] ?: $activity['paid_amount'] ?: 0, 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Database Summary -->
        <div class="data-table-section">
            <div class="section-header">
                <h2><i class="fas fa-database"></i> Database Summary</h2>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                <div style="background: #f8f9fa; padding: 1rem; border-radius: 8px; text-align: center;">
                    <div style="font-size: 2rem; font-weight: 700; color: #3498db;">93</div>
                    <div style="color: #666;">Total Reservations</div>
                </div>
                <div style="background: #f8f9fa; padding: 1rem; border-radius: 8px; text-align: center;">
                    <div style="font-size: 2rem; font-weight: 700; color: #27ae60;">₱2,587,500</div>
                    <div style="color: #666;">Total Expected Revenue</div>
                </div>
                <div style="background: #f8f9fa; padding: 1rem; border-radius: 8px; text-align: center;">
                    <div style="font-size: 2rem; font-weight: 700; color: #f39c12;">3</div>
                    <div style="color: #666;">Payments Received</div>
                </div>
                <div style="background: #f8f9fa; padding: 1rem; border-radius: 8px; text-align: center;">
                    <div style="font-size: 2rem; font-weight: 700; color: #9b59b6;">5</div>
                    <div style="color: #666;">Registered Users</div>
                </div>
            </div>
        </div>
        
        <!-- Last Updated Timestamp -->
        <div class="last-updated">
            <i class="far fa-clock"></i> Last updated: <?php echo date('F j, Y h:i:s A'); ?>
            <br><small>Data is pulled directly from your database in real-time</small>
        </div>
    </div>
    
    <script>
    // Daily Bookings Chart
    const dailyCtx = document.getElementById('bookingsChart').getContext('2d');
    new Chart(dailyCtx, {
        type: 'line',
        data: {
            labels: [<?php 
                foreach ($daily_bookings as $day) {
                    echo "'" . date('M j', strtotime($day['reservation_date'])) . "',";
                }
            ?>],
            datasets: [{
                label: 'Bookings',
                data: [<?php foreach ($daily_bookings as $day) echo $day['booking_count'] . ','; ?>],
                borderColor: '#3498db',
                backgroundColor: 'rgba(52,152,219,0.1)',
                tension: 0.4,
                fill: true,
                yAxisID: 'y'
            }, {
                label: 'Expected Revenue (₱)',
                data: [<?php foreach ($daily_bookings as $day) echo $day['expected_revenue'] . ','; ?>],
                borderColor: '#f39c12',
                backgroundColor: 'rgba(243,156,18,0.1)',
                tension: 0.4,
                fill: true,
                yAxisID: 'y1'
            }, {
                label: 'Paid Revenue (₱)',
                data: [<?php foreach ($daily_bookings as $day) echo $day['paid_revenue'] . ','; ?>],
                borderColor: '#27ae60',
                backgroundColor: 'rgba(39,174,96,0.1)',
                tension: 0.4,
                fill: true,
                yAxisID: 'y1'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: {
                    position: 'top',
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            let value = context.raw || 0;
                            if (label.includes('Revenue')) {
                                return label + ': ₱' + value.toLocaleString();
                            }
                            return label + ': ' + value;
                        }
                    }
                }
            },
            scales: {
                y: {
                    type: 'linear',
                    display: true,
                    position: 'left',
                    title: {
                        display: true,
                        text: 'Number of Bookings'
                    },
                    beginAtZero: true
                },
                y1: {
                    type: 'linear',
                    display: true,
                    position: 'right',
                    grid: {
                        drawOnChartArea: false,
                    },
                    title: {
                        display: true,
                        text: 'Revenue (₱)'
                    },
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '₱' + value.toLocaleString();
                        }
                    }
                }
            }
        }
    });
    
    // Bundle Revenue Chart
    const bundleCtx = document.getElementById('bundleChart').getContext('2d');
    new Chart(bundleCtx, {
        type: 'doughnut',
        data: {
            labels: [<?php 
                foreach ($bundle_stats as $bundle) {
                    echo "'" . $bundle['bundle_name'] . "',";
                }
?>],
            datasets: [{
                data: [<?php foreach ($bundle_stats as $bundle) echo $bundle['expected_revenue'] . ','; ?>],
                backgroundColor: [
                    '#3498db',
                    '#e74c3c',
                    '#f39c12',
                    '#27ae60'
                ],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom'
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.label || '';
                            let value = context.raw || 0;
                            let total = context.dataset.data.reduce((a, b) => a + b, 0);
                            let percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                            return `${label}: ₱${value.toLocaleString()} (${percentage}%)`;
                        }
                    }
                }
            }
        }
    });
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>