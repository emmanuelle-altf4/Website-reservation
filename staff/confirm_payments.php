<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

// Redirect if not staff or manager
redirectIfNotStaff();

$current_user = getCurrentUser();
$success = '';
$error = '';

// Handle payment confirmation/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['confirm_payment'])) {
        $payment_id = (int)$_POST['payment_id'];
        $reservation_id = (int)$_POST['reservation_id'];
        
        // Start transaction
        $pdo->beginTransaction();
        
        try {
            // Update payment status
            $stmt = $pdo->prepare("UPDATE payments SET payment_status = 'paid', payment_date = NOW() WHERE id = ?");
            $stmt->execute([$payment_id]);
            
            // Update reservation status
            $stmt = $pdo->prepare("UPDATE reservations SET status = 'confirmed' WHERE id = ?");
            $stmt->execute([$reservation_id]);
            
            $pdo->commit();
            $success = "Payment #$payment_id confirmed successfully!";
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Failed to confirm payment: " . $e->getMessage();
        }
        
    } elseif (isset($_POST['reject_payment'])) {
        $payment_id = (int)$_POST['payment_id'];
        $reason = $_POST['rejection_reason'] ?? '';
        
        $stmt = $pdo->prepare("UPDATE payments SET payment_status = 'failed', notes = CONCAT(notes, ' Rejected: ', ?) WHERE id = ?");
        if ($stmt->execute([$reason, $payment_id])) {
            $success = "Payment #$payment_id rejected";
        } else {
            $error = "Failed to reject payment";
        }
    }
}

// Get filter from URL
$filter = $_GET['filter'] ?? 'pending';

// Build query based on filter
$query = "
    SELECT p.*, 
           r.reservation_date, 
           r.start_time, 
           r.end_time, 
           r.guests,
           r.status as reservation_status,
           u.id as user_id,
           u.username,
           u.full_name,
           u.email,
           u.phone
    FROM payments p
    JOIN reservations r ON p.reservation_id = r.id
    JOIN users u ON p.user_id = u.id
";

if ($filter === 'pending') {
    $query .= " WHERE p.payment_status = 'pending'";
} elseif ($filter === 'paid') {
    $query .= " WHERE p.payment_status = 'paid'";
} elseif ($filter === 'failed') {
    $query .= " WHERE p.payment_status = 'failed'";
}

$query .= " ORDER BY p.created_at DESC";

$payments = $pdo->query($query)->fetchAll();

// Get statistics
$stats = $pdo->query("
    SELECT 
        SUM(CASE WHEN payment_status = 'pending' THEN 1 ELSE 0 END) as pending_count,
        SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as paid_count,
        SUM(CASE WHEN payment_status = 'failed' THEN 1 ELSE 0 END) as failed_count,
        SUM(CASE WHEN payment_status = 'pending' THEN amount ELSE 0 END) as pending_amount,
        SUM(CASE WHEN payment_status = 'paid' THEN amount ELSE 0 END) as paid_amount
    FROM payments
")->fetch();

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
    <title>Payment Confirmations - Staff</title>
    <link rel="stylesheet" href="<?php echo $root_path; ?>/assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Staff Payment Styles */
        .payments-container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }
        
        .page-header h1 {
            margin: 0;
            color: #2c3e50;
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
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
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        
        .stat-icon.pending { background: #fff3cd; color: #856404; }
        .stat-icon.paid { background: #d4edda; color: #155724; }
        .stat-icon.failed { background: #f8d7da; color: #721c24; }
        .stat-icon.amount { background: #cce5ff; color: #004085; }
        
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
        
        /* Filter Tabs */
        .filter-tabs {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 2rem;
            background: white;
            padding: 0.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        
        .filter-tab {
            padding: 0.75rem 2rem;
            border: none;
            background: transparent;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.95rem;
            font-weight: 500;
            color: #666;
            transition: all 0.3s;
        }
        
        .filter-tab:hover {
            background: #f8f9fa;
        }
        
        .filter-tab.active {
            background: #b8860b;
            color: white;
        }
        
        .filter-tab.pending.active { background: #f39c12; }
        .filter-tab.paid.active { background: #27ae60; }
        .filter-tab.failed.active { background: #e74c3c; }
        
        /* Payment Cards */
        .payment-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border-left: 4px solid #f39c12;
            transition: transform 0.3s;
        }
        
        .payment-card:hover {
            transform: translateX(5px);
        }
        
        .payment-card.paid {
            border-left-color: #27ae60;
        }
        
        .payment-card.failed {
            border-left-color: #e74c3c;
        }
        
        .payment-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .payment-id {
            font-size: 1.1rem;
            font-weight: 600;
            color: #2c3e50;
        }
        
        .payment-date {
            color: #666;
            font-size: 0.9rem;
        }
        
        .payment-badge {
            padding: 0.25rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-paid { background: #d4edda; color: #155724; }
        .badge-failed { background: #f8d7da; color: #721c24; }
        
        .customer-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 8px;
            margin: 1rem 0;
        }
        
        .info-item {
            display: flex;
            flex-direction: column;
        }
        
        .info-label {
            font-size: 0.8rem;
            color: #666;
            margin-bottom: 0.25rem;
        }
        
        .info-value {
            font-size: 1rem;
            color: #2c3e50;
            font-weight: 500;
        }
        
        .payment-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
            margin: 1rem 0;
            padding: 1rem 0;
            border-top: 1px solid #eee;
            border-bottom: 1px solid #eee;
        }
        
        .detail-box {
            text-align: center;
            padding: 0.5rem;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .detail-label {
            font-size: 0.8rem;
            color: #666;
        }
        
        .detail-value {
            font-size: 1.2rem;
            font-weight: 600;
            color: #b8860b;
        }
        
        .method-badge {
            display: inline-block;
            padding: 0.25rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .method-gcash { background: #0057e7; color: white; }
        .method-card { background: #1a1f71; color: white; }
        .method-bank_transfer { background: #0f6b3a; color: white; }
        .method-cash { background: #27ae60; color: white; }
        
        .action-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .btn-confirm {
            background: #27ae60;
            color: white;
            border: none;
            padding: 0.75rem 2rem;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s;
        }
        
        .btn-confirm:hover {
            background: #219a52;
            transform: translateY(-2px);
        }
        
        .btn-reject {
            background: #e74c3c;
            color: white;
            border: none;
            padding: 0.75rem 2rem;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s;
        }
        
        .btn-reject:hover {
            background: #c0392b;
            transform: translateY(-2px);
        }
        
        .btn-view {
            background: #3498db;
            color: white;
            border: none;
            padding: 0.75rem 2rem;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s;
        }
        
        .rejection-form {
            display: none;
            margin-top: 1rem;
            padding: 1rem;
            background: #fee;
            border-radius: 8px;
        }
        
        .rejection-form textarea {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #fcc;
            border-radius: 5px;
            margin-bottom: 1rem;
            font-family: inherit;
        }
        
        .transaction-id {
            font-family: monospace;
            background: #f8f9fa;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
        }
        
        .empty-state {
            text-align: center;
            padding: 4rem;
            background: white;
            border-radius: 12px;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #ddd;
            margin-bottom: 1rem;
        }
        
        .empty-state h3 {
            color: #666;
            margin-bottom: 0.5rem;
        }
        
        .empty-state p {
            color: #999;
        }
        
        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .filter-tabs {
                flex-wrap: wrap;
            }
            
            .filter-tab {
                flex: 1;
                text-align: center;
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="payments-container">
        <div class="page-header">
            <h1>Payment Confirmations</h1>
            <div>
                <a href="dashboard.php" class="btn-primary" style="background: #666;">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
        </div>
        
        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon pending">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $stats['pending_count'] ?? 0; ?></h3>
                    <p>Pending Payments</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon paid">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $stats['paid_count'] ?? 0; ?></h3>
                    <p>Confirmed Payments</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon failed">
                    <i class="fas fa-times-circle"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $stats['failed_count'] ?? 0; ?></h3>
                    <p>Failed Payments</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon amount">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <div class="stat-info">
                    <h3>₱<?php echo number_format($stats['pending_amount'] ?? 0, 2); ?></h3>
                    <p>Pending Amount</p>
                </div>
            </div>
        </div>
        
        <!-- Success/Error Messages -->
        <?php if($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <!-- Filter Tabs -->
        <div class="filter-tabs">
            <a href="?filter=pending" class="filter-tab <?php echo $filter == 'pending' ? 'active pending' : ''; ?>">
                <i class="fas fa-clock"></i> Pending (<?php echo $stats['pending_count'] ?? 0; ?>)
            </a>
            <a href="?filter=paid" class="filter-tab <?php echo $filter == 'paid' ? 'active paid' : ''; ?>">
                <i class="fas fa-check-circle"></i> Confirmed (<?php echo $stats['paid_count'] ?? 0; ?>)
            </a>
            <a href="?filter=failed" class="filter-tab <?php echo $filter == 'failed' ? 'active failed' : ''; ?>">
                <i class="fas fa-times-circle"></i> Failed (<?php echo $stats['failed_count'] ?? 0; ?>)
            </a>
            <a href="?filter=all" class="filter-tab <?php echo $filter == 'all' ? 'active' : ''; ?>">
                <i class="fas fa-list"></i> All Payments
            </a>
        </div>
        
        <!-- Payments List -->
        <?php if (empty($payments)): ?>
            <div class="empty-state">
                <i class="fas fa-credit-card"></i>
                <h3>No payments found</h3>
                <p>There are no <?php echo $filter; ?> payments to display.</p>
            </div>
        <?php else: ?>
            <?php foreach ($payments as $payment): ?>
            <div class="payment-card <?php echo $payment['payment_status']; ?>">
                <div class="payment-header">
                    <div>
                        <span class="payment-id">Payment #<?php echo $payment['id']; ?></span>
                        <span class="payment-badge badge-<?php echo $payment['payment_status']; ?>">
                            <?php echo ucfirst($payment['payment_status']); ?>
                        </span>
                        <span class="method-badge method-<?php echo $payment['payment_method']; ?>">
                            <?php echo ucfirst(str_replace('_', ' ', $payment['payment_method'])); ?>
                        </span>
                    </div>
                    <span class="payment-date">
                        <i class="far fa-clock"></i> <?php echo date('M j, Y h:i A', strtotime($payment['created_at'])); ?>
                    </span>
                </div>
                
                <!-- Customer Information -->
                <div class="customer-info">
                    <div class="info-item">
                        <span class="info-label">Customer Name</span>
                        <span class="info-value"><?php echo htmlspecialchars($payment['full_name'] ?: $payment['username']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Email</span>
                        <span class="info-value"><?php echo htmlspecialchars($payment['email']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Phone</span>
                        <span class="info-value"><?php echo htmlspecialchars($payment['phone'] ?: 'N/A'); ?></span>
                    </div>
                </div>
                
                <!-- Payment Details -->
                <div class="payment-details">
                    <div class="detail-box">
                        <div class="detail-label">Amount</div>
                        <div class="detail-value">₱<?php echo number_format($payment['amount'], 2); ?></div>
                    </div>
                    <div class="detail-box">
                        <div class="detail-label">Reservation Date</div>
                        <div class="detail-value"><?php echo date('M j, Y', strtotime($payment['reservation_date'])); ?></div>
                    </div>
                    <div class="detail-box">
                        <div class="detail-label">Guests</div>
                        <div class="detail-value"><?php echo $payment['guests']; ?></div>
                    </div>
                    <div class="detail-box">
                        <div class="detail-label">Transaction ID</div>
                        <div class="detail-value transaction-id"><?php echo $payment['transaction_id']; ?></div>
                    </div>
                </div>
                
                <!-- Payment Notes (if any) -->
                <?php if ($payment['notes']): ?>
                <div style="background: #f8f9fa; padding: 0.75rem; border-radius: 5px; margin: 1rem 0; font-size: 0.9rem;">
                    <strong>Notes:</strong> <?php echo htmlspecialchars($payment['notes']); ?>
                </div>
                <?php endif; ?>
                
                <!-- Action Buttons (only for pending payments) -->
                <?php if ($payment['payment_status'] == 'pending'): ?>
                <div class="action-buttons">
                    <form method="POST" style="display: inline;" onsubmit="return confirm('Confirm this payment? This will update the reservation status to confirmed.')">
                        <input type="hidden" name="confirm_payment" value="1">
                        <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                        <input type="hidden" name="reservation_id" value="<?php echo $payment['reservation_id']; ?>">
                        <button type="submit" class="btn-confirm">
                            <i class="fas fa-check"></i> Confirm Payment
                        </button>
                    </form>
                    
                    <button class="btn-reject" onclick="showRejectForm(<?php echo $payment['id']; ?>)">
                        <i class="fas fa-times"></i> Reject
                    </button>
                    
                    <a href="view_reservation.php?id=<?php echo $payment['reservation_id']; ?>" class="btn-view">
                        <i class="fas fa-eye"></i> View Details
                    </a>
                </div>
                
                <!-- Rejection Form -->
                <div id="reject-form-<?php echo $payment['id']; ?>" class="rejection-form">
                    <form method="POST">
                        <input type="hidden" name="reject_payment" value="1">
                        <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                        <label for="reason-<?php echo $payment['id']; ?>">Reason for rejection:</label>
                        <textarea name="rejection_reason" id="reason-<?php echo $payment['id']; ?>" rows="2" required></textarea>
                        <div style="display: flex; gap: 0.5rem;">
                            <button type="submit" class="btn-reject">Submit Rejection</button>
                            <button type="button" class="btn-view" onclick="hideRejectForm(<?php echo $payment['id']; ?>)">Cancel</button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <script>
    function showRejectForm(id) {
        document.getElementById('reject-form-' + id).style.display = 'block';
    }
    
    function hideRejectForm(id) {
        document.getElementById('reject-form-' + id).style.display = 'none';
    }
    </script>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>