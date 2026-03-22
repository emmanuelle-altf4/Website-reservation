<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

redirectIfNotLoggedIn();

$current_user = getCurrentUser();

// Get user's reservations with payment info
$stmt = $pdo->prepare("
    SELECT r.*, 
           p.id as payment_id,
           p.amount as payment_amount,
           p.payment_method,
           p.payment_status as payment_status,
           p.transaction_id,
           p.created_at as payment_date
    FROM reservations r
    LEFT JOIN payments p ON r.id = p.reservation_id
    WHERE r.user_id = ?
    ORDER BY r.created_at DESC
");
$stmt->execute([$current_user['id']]);
$reservations = $stmt->fetchAll();

$base_path = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$root_path = str_replace('/user', '', $base_path);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Dashboard - Villanueva Resort</title>
    <link rel="stylesheet" href="<?php echo $root_path; ?>/assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Modern User Dashboard CSS */
        :root {
            --primary: #b8860b;
            --primary-dark: #9e7409;
            --primary-light: #d4a13e;
            --secondary: #2c3e50;
            --success: #27ae60;
            --warning: #f39c12;
            --danger: #e74c3c;
            --info: #3498db;
            --light: #f8f9fa;
            --dark: #343a40;
            --white: #ffffff;
            --gray: #6c757d;
            --border-radius: 12px;
            --box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            --transition: all 0.3s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Montserrat', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
        }

        .user-dashboard {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 2rem;
        }

        /* Welcome Card */
        .welcome-card {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: var(--white);
            padding: 2.5rem;
            border-radius: var(--border-radius);
            margin-bottom: 2.5rem;
            box-shadow: var(--box-shadow);
            position: relative;
            overflow: hidden;
        }

        .welcome-card::before {
            content: '\f5b0';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            position: absolute;
            right: 20px;
            bottom: 20px;
            font-size: 8rem;
            opacity: 0.1;
            color: var(--white);
        }

        .welcome-card h1 {
            font-size: 2.5rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            letter-spacing: -0.5px;
        }

        .welcome-card p {
            font-size: 1.1rem;
            opacity: 0.95;
            font-weight: 300;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .stat-card {
            background: var(--white);
            padding: 2rem;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            transition: var(--transition);
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(184, 134, 11, 0.1);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(184, 134, 11, 0.15);
        }

        .stat-card::after {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, transparent 50%, rgba(184, 134, 11, 0.05) 100%);
            border-radius: 50%;
        }

        .stat-icon {
            font-size: 2.5rem;
            color: var(--primary);
            margin-bottom: 1rem;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--secondary);
            line-height: 1.2;
            margin-bottom: 0.25rem;
        }

        .stat-label {
            color: var(--gray);
            font-size: 0.95rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Section Header */
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }

        .section-header h2 {
            font-size: 1.8rem;
            font-weight: 600;
            color: var(--secondary);
            position: relative;
            padding-bottom: 0.5rem;
        }

        .section-header h2::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 60px;
            height: 3px;
            background: var(--primary);
            border-radius: 2px;
        }

        .booking-count {
            background: var(--light);
            padding: 0.5rem 1rem;
            border-radius: 30px;
            font-size: 0.9rem;
            color: var(--gray);
            font-weight: 500;
        }

        .booking-count i {
            margin-right: 0.5rem;
            color: var(--primary);
        }

        /* Reservation Cards */
        .reservation-card {
            background: var(--white);
            border-radius: var(--border-radius);
            padding: 1.8rem;
            margin-bottom: 1.5rem;
            box-shadow: var(--box-shadow);
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .reservation-card:hover {
            transform: translateX(5px);
            box-shadow: 0 15px 40px rgba(0,0,0,0.15);
        }

        .reservation-card::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: linear-gradient(to bottom, var(--primary), var(--primary-light));
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .reservation-id {
            font-size: 1.3rem;
            font-weight: 600;
            color: var(--secondary);
        }

        .reservation-id i {
            color: var(--primary);
            margin-right: 0.5rem;
            font-size: 1.1rem;
        }

        /* Status Badges */
        .payment-status {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.6rem 1.2rem;
            border-radius: 30px;
            font-size: 0.9rem;
            font-weight: 600;
            letter-spacing: 0.3px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }

        .payment-status i {
            font-size: 0.9rem;
        }

        .status-pending {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
        }

        .status-paid {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .status-failed {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .status-badge {
            display: inline-block;
            padding: 0.4rem 1rem;
            border-radius: 30px;
            font-size: 0.85rem;
            font-weight: 600;
            letter-spacing: 0.3px;
        }

        .status-pending { background: #fff3cd; color: #856404; }
        .status-confirmed { background: #d4edda; color: #155724; }
        .status-cancelled { background: #f8d7da; color: #721c24; }
        .status-completed { background: #cce5ff; color: #004085; }

        /* Reservation Details Grid - UPDATED for multi-day stays */
        .details-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 1.5rem;
            margin-bottom: 1.5rem;
            padding: 1.5rem 0;
            border-top: 1px solid rgba(0,0,0,0.05);
            border-bottom: 1px solid rgba(0,0,0,0.05);
        }

        .detail-item {
            display: flex;
            flex-direction: column;
            gap: 0.3rem;
        }

        .detail-label {
            font-size: 0.85rem;
            color: var(--gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 500;
        }

        .detail-value {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--secondary);
        }

        .detail-value i {
            color: var(--primary);
            width: 20px;
            font-size: 0.9rem;
        }

        .nights-badge {
            display: inline-block;
            background: var(--primary-light);
            color: var(--white);
            padding: 0.2rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            margin-left: 0.5rem;
        }

        /* Payment Details Card */
        .payment-details-card {
            background: linear-gradient(135deg, var(--light) 0%, #ffffff 100%);
            padding: 1.5rem;
            border-radius: 10px;
            margin: 1rem 0;
            border: 1px solid rgba(184, 134, 11, 0.1);
        }

        .payment-details-card h4 {
            color: var(--secondary);
            margin-bottom: 1rem;
            font-size: 1.1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .payment-details-card h4 i {
            color: var(--primary);
        }

        .payment-info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
        }

        .payment-info-item {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .payment-info-label {
            font-size: 0.8rem;
            color: var(--gray);
            text-transform: uppercase;
        }

        .payment-info-value {
            font-size: 1rem;
            font-weight: 600;
            color: var(--secondary);
        }

        .transaction-id {
            font-family: monospace;
            background: var(--white);
            padding: 0.3rem 0.8rem;
            border-radius: 5px;
            display: inline-block;
            font-size: 0.9rem;
            border: 1px dashed var(--primary);
        }

        /* Action Buttons */
        .action-section {
            margin-top: 1.5rem;
            display: flex;
            justify-content: flex-end;
        }

        .btn-pay {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: var(--white);
            padding: 0.8rem 2rem;
            border-radius: 30px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.8rem;
            font-weight: 600;
            font-size: 0.95rem;
            transition: var(--transition);
            border: none;
            cursor: pointer;
            box-shadow: 0 5px 15px rgba(184, 134, 11, 0.3);
        }

        .btn-pay:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(184, 134, 11, 0.4);
        }

        .btn-view {
            background: transparent;
            color: var(--primary);
            padding: 0.5rem 1.5rem;
            border-radius: 30px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 500;
            border: 2px solid var(--primary);
            transition: var(--transition);
        }

        .btn-view:hover {
            background: var(--primary);
            color: var(--white);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            background: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
        }

        .empty-state i {
            font-size: 5rem;
            color: #ddd;
            margin-bottom: 1.5rem;
        }

        .empty-state h3 {
            font-size: 1.8rem;
            color: var(--secondary);
            margin-bottom: 0.5rem;
            font-weight: 500;
        }

        .empty-state p {
            color: var(--gray);
            margin-bottom: 2rem;
            font-size: 1.1rem;
        }

        .btn-primary {
            background: var(--primary);
            color: var(--white);
            padding: 1rem 2.5rem;
            border-radius: 30px;
            text-decoration: none;
            display: inline-block;
            font-weight: 600;
            transition: var(--transition);
            border: none;
            cursor: pointer;
            box-shadow: 0 5px 15px rgba(184, 134, 11, 0.3);
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(184, 134, 11, 0.4);
        }

        /* Amount Styling */
        .amount {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--primary);
        }

        .amount i {
            font-size: 0.9rem;
            margin-right: 0.3rem;
            color: var(--primary);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .user-dashboard {
                padding: 0 1rem;
                margin: 1rem auto;
            }

            .welcome-card h1 {
                font-size: 1.8rem;
            }

            .stats-grid {
                grid-template-columns: 1fr;
                gap: 1rem;
            }

            .stat-card {
                padding: 1.5rem;
            }

            .stat-number {
                font-size: 2rem;
            }

            .section-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }

            .section-header h2 {
                font-size: 1.5rem;
            }

            .card-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .details-grid {
                grid-template-columns: 1fr 1fr;
                gap: 1rem;
            }

            .payment-info-grid {
                grid-template-columns: 1fr;
            }

            .action-section {
                justify-content: center;
            }
        }

        @media (max-width: 480px) {
            .details-grid {
                grid-template-columns: 1fr;
            }

            .payment-status {
                width: 100%;
                justify-content: center;
            }

            .btn-pay {
                width: 100%;
                justify-content: center;
            }
        }

        /* Animations */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .reservation-card {
            animation: fadeInUp 0.5s ease forwards;
        }

        .reservation-card:nth-child(1) { animation-delay: 0.1s; }
        .reservation-card:nth-child(2) { animation-delay: 0.2s; }
        .reservation-card:nth-child(3) { animation-delay: 0.3s; }
        .reservation-card:nth-child(4) { animation-delay: 0.4s; }
        .reservation-card:nth-child(5) { animation-delay: 0.5s; }
    </style>
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="user-dashboard">
        <!-- Welcome Message -->
        <div class="welcome-card">
            <h1>Welcome back, <?php echo htmlspecialchars($current_user['full_name'] ?: $current_user['username']); ?>! </h1>
            <p>Manage your bookings, track payments, and plan your next stay at Villanueva Resort.</p>
        </div>
        
        <?php
        $total_bookings = count($reservations);
        $pending_payments = count(array_filter($reservations, function($r) {
            return $r['payment_status'] == 'pending';
        }));
        $upcoming = count(array_filter($reservations, function($r) {
            return strtotime($r['reservation_date']) > time();
        }));
        
        // Calculate total spent
        $total_spent = array_sum(array_column(array_filter($reservations, function($r) {
            return $r['payment_status'] == 'paid';
        }), 'payment_amount'));
        ?>
        
        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <div class="stat-number"><?php echo $total_bookings; ?></div>
                <div class="stat-label">Total Bookings</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-number"><?php echo $pending_payments; ?></div>
                <div class="stat-label">Pending Payments</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-sun"></i>
                </div>
                <div class="stat-number"><?php echo $upcoming; ?></div>
                <div class="stat-label">Upcoming Stays</div>
            </div>
        </div>
        
        <!-- Reservations Section -->
        <div class="section-header">
            <h2>My Reservations</h2>
            <span class="booking-count">
                <i class="fas fa-list"></i> <?php echo $total_bookings; ?> total
            </span>
        </div>
        
        <?php if (empty($reservations)): ?>
            <!-- Empty State -->
            <div class="empty-state">
                <i class="fas fa-calendar-times"></i>
                <h3>No Reservations Yet</h3>
                <p>Start planning your dream vacation at Villanueva Resort</p>
                <a href="../calendar.php" class="btn-primary">Book Your Stay</a>
            </div>
        <?php else: ?>
            <!-- Reservation Cards -->
            <?php foreach ($reservations as $res): ?>
            <div class="reservation-card">
                <div class="card-header">
                    <div class="reservation-id">
                        <i class="fas fa-ticket-alt"></i>
                        Reservation #<?php echo $res['id']; ?>
                        <?php if (isset($res['nights']) && $res['nights'] > 1): ?>
                            <span class="nights-badge"><?php echo $res['nights']; ?> nights</span>
                        <?php endif; ?>
                    </div>
                    <span class="payment-status status-<?php echo $res['payment_status'] ?: 'pending'; ?>">
                        <i class="fas fa-<?php 
                            echo $res['payment_status'] == 'paid' ? 'check-circle' : 
                                ($res['payment_status'] == 'failed' ? 'exclamation-circle' : 'clock'); 
                        ?>"></i>
                        Payment: <?php echo ucfirst($res['payment_status'] ?: 'pending'); ?>
                    </span>
                </div>
                
                <!-- Reservation Details - UPDATED for multi-day stays -->
                <div class="details-grid">
                    <div class="detail-item">
                        <span class="detail-label">
                            <i class="fas fa-calendar-day"></i> Check-in
                        </span>
                        <span class="detail-value">
                            <?php echo date('F j, Y', strtotime($res['reservation_date'])); ?>
                        </span>
                    </div>
                    
                    <div class="detail-item">
                        <span class="detail-label">
                            <i class="fas fa-calendar-day"></i> Check-out
                        </span>
                        <span class="detail-value">
                            <?php 
                            if (isset($res['end_date']) && $res['end_date']) {
                                echo date('F j, Y', strtotime($res['end_date']));
                            } else {
                                echo date('F j, Y', strtotime($res['reservation_date'] . ' +1 day'));
                            }
                            ?>
                        </span>
                    </div>
                    
                    <div class="detail-item">
                        <span class="detail-label">
                            <i class="fas fa-moon"></i> Duration
                        </span>
                        <span class="detail-value">
                            <?php echo isset($res['nights']) ? $res['nights'] : 1; ?> night(s)
                        </span>
                    </div>
                    
                    <div class="detail-item">
                        <span class="detail-label">
                            <i class="fas fa-users"></i> Guests
                        </span>
                        <span class="detail-value">
                            <?php echo $res['guests']; ?> person(s)
                        </span>
                    </div>
                    
                    <div class="detail-item">
                        <span class="detail-label">
                            <i class="fas fa-tag"></i> Status
                        </span>
                        <span class="detail-value">
                            <span class="status-badge status-<?php echo $res['status']; ?>">
                                <?php echo ucfirst($res['status']); ?>
                            </span>
                        </span>
                    </div>
                    
                    <?php if (isset($res['total_amount']) && $res['total_amount'] > 0): ?>
                    <div class="detail-item">
                        <span class="detail-label">
                            <i class="fas fa-money-bill"></i> Total Amount
                        </span>
                        <span class="detail-value amount">
                            ₱<?php echo number_format($res['total_amount'], 2); ?>
                        </span>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Payment Details (if exists) -->
                <?php if ($res['payment_id']): ?>
                <div class="payment-details-card">
                    <h4>
                        <i class="fas fa-receipt"></i>
                        Payment Details
                    </h4>
                    <div class="payment-info-grid">
                        <div class="payment-info-item">
                            <span class="payment-info-label">Amount Paid</span>
                            <span class="payment-info-value amount">
                                <i class="fas fa-peso-sign"></i>
                                <?php echo number_format($res['payment_amount'], 2); ?>
                            </span>
                        </div>
                        
                        <div class="payment-info-item">
                            <span class="payment-info-label">Method</span>
                            <span class="payment-info-value">
                                <i class="fas fa-<?php 
                                    echo $res['payment_method'] == 'gcash' ? 'mobile-alt' : 
                                        ($res['payment_method'] == 'card' ? 'credit-card' : 
                                        ($res['payment_method'] == 'bank_transfer' ? 'university' : 'money-bill')); 
                                ?>"></i>
                                <?php echo ucfirst(str_replace('_', ' ', $res['payment_method'])); ?>
                            </span>
                        </div>
                        
                        <div class="payment-info-item">
                            <span class="payment-info-label">Transaction ID</span>
                            <span class="transaction-id">
                                <?php echo $res['transaction_id']; ?>
                            </span>
                        </div>
                        
                        <div class="payment-info-item">
                            <span class="payment-info-label">Payment Date</span>
                            <span class="payment-info-value">
                                <i class="far fa-calendar"></i>
                                <?php echo date('M j, Y', strtotime($res['payment_date'])); ?>
                            </span>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Bundle Information (if available) -->
                <?php if (isset($res['bundle_info']) && $res['bundle_info']): 
                    $bundle_data = json_decode($res['bundle_info'], true);
                ?>
                <div style="background: #f8f9fa; padding: 0.75rem 1rem; border-radius: 8px; margin: 1rem 0; font-size: 0.9rem;">
                    <strong><i class="fas fa-gift"></i> Bundle:</strong> <?php echo $bundle_data['name'] ?? 'Standard'; ?>
                </div>
                <?php endif; ?>
                
                <!-- Action Buttons -->
                <?php if (!$res['payment_id'] && $res['status'] == 'pending'): ?>
                <div class="action-section">
                    <a href="../payment.php?reservation_id=<?php echo $res['id']; ?>" class="btn-pay">
                        <i class="fas fa-credit-card"></i>
                        Complete Payment
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>