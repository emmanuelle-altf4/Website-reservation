<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

redirectIfNotStaff();

$current_user = getCurrentUser();
$success = '';
$error = '';

// Handle payment confirmation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'confirm_payment') {
        $payment_id = (int)$_POST['payment_id'];
        $reservation_id = (int)$_POST['reservation_id'];
        
        // Update payment status
        $stmt = $pdo->prepare("UPDATE payments SET payment_status = 'paid', payment_date = NOW() WHERE id = ?");
        if ($stmt->execute([$payment_id])) {
            // Update reservation payment status
            $update = $pdo->prepare("UPDATE reservations SET payment_status = 'paid' WHERE id = ?");
            $update->execute([$reservation_id]);
            
            $success = 'Payment confirmed successfully';
        } else {
            $error = 'Failed to confirm payment';
        }
    } elseif ($_POST['action'] === 'reject_payment') {
        $payment_id = (int)$_POST['payment_id'];
        $reason = $_POST['rejection_reason'] ?? '';
        
        $stmt = $pdo->prepare("UPDATE payments SET payment_status = 'failed', notes = CONCAT(notes, ' - Rejected: ', ?) WHERE id = ?");
        if ($stmt->execute([$reason, $payment_id])) {
            $success = 'Payment rejected';
        } else {
            $error = 'Failed to reject payment';
        }
    }
}

// Get pending payments
$pending_payments = $pdo->query("
    SELECT p.*, 
           r.reservation_date, r.guests, r.status as reservation_status,
           u.username, u.full_name, u.email, u.phone
    FROM payments p
    JOIN reservations r ON p.reservation_id = r.id
    JOIN users u ON p.user_id = u.id
    WHERE p.payment_status = 'pending'
    ORDER BY p.created_at DESC
")->fetchAll();

// Get recent confirmed payments
$confirmed_payments = $pdo->query("
    SELECT p.*, 
           r.reservation_date, r.guests,
           u.username, u.full_name
    FROM payments p
    JOIN reservations r ON p.reservation_id = r.id
    JOIN users u ON p.user_id = u.id
    WHERE p.payment_status = 'paid'
    ORDER BY p.payment_date DESC
    LIMIT 20
")->fetchAll();

$base_path = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$root_path = str_replace('/staff', '', $base_path);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Confirmation - Staff</title>
    <link rel="stylesheet" href="<?php echo $root_path; ?>/assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .payments-container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .payment-tabs {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .tab-btn {
            padding: 0.75rem 2rem;
            background: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 500;
            color: #666;
            transition: all 0.3s;
        }
        
        .tab-btn.active {
            background: #b8860b;
            color: white;
        }
        
        .payment-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border-left: 4px solid #f39c12;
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
        
        .payment-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .detail-item {
            display: flex;
            flex-direction: column;
        }
        
        .detail-label {
            font-size: 0.8rem;
            color: #666;
            margin-bottom: 0.25rem;
        }
        
        .detail-value {
            font-size: 1rem;
            color: #2c3e50;
            font-weight: 500;
        }
        
        .amount {
            font-size: 1.3rem;
            color: #b8860b;
            font-weight: 700;
        }
        
        .payment-method-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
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
            padding-top: 1rem;
            border-top: 1px solid #eee;
        }
        
        .btn-confirm {
            background: #27ae60;
            color: white;
            border: none;
            padding: 0.5rem 1.5rem;
            border-radius: 5px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-confirm:hover {
            background: #219a52;
        }
        
        .btn-reject {
            background: #e74c3c;
            color: white;
            border: none;
            padding: 0.5rem 1.5rem;
            border-radius: 5px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-reject:hover {
            background: #c0392b;
        }
        
        .rejection-form {
            display: none;
            margin-top: 1rem;
            padding: 1rem;
            background: #fee;
            border-radius: 5px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-box {
            background: white;
            padding: 1.5rem;
            border-radius: 10px;
            text-align: center;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: #b8860b;
        }
        
        .stat-label {
            color: #666;
            margin-top: 0.5rem;
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="payments-container">
        <h1>Payment Confirmations</h1>
        
        <?php if($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <?php if($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <!-- Stats -->
        <?php
        $total_pending = count($pending_payments);
        $total_amount = array_sum(array_column($pending_payments, 'amount'));
        $total_today = count(array_filter($pending_payments, function($p) {
            return date('Y-m-d', strtotime($p['created_at'])) == date('Y-m-d');
        }));
        ?>
        
        <div class="stats-grid">
            <div class="stat-box">
                <div class="stat-number"><?php echo $total_pending; ?></div>
                <div class="stat-label">Pending Payments</div>
            </div>
            <div class="stat-box">
                <div class="stat-number">₱<?php echo number_format($total_amount, 2); ?></div>
                <div class="stat-label">Total Amount</div>
            </div>
            <div class="stat-box">
                <div class="stat-number"><?php echo $total_today; ?></div>
                <div class="stat-label">Received Today</div>
            </div>
        </div>
        
        <!-- Tabs -->
        <div class="payment-tabs">
            <button class="tab-btn active" onclick="showTab('pending')">Pending Confirmations</button>
            <button class="tab-btn" onclick="showTab('confirmed')">Confirmed Payments</button>
        </div>
        
        <!-- Pending Payments Tab -->
        <div id="pending-tab" class="tab-content">
            <h2>Pending Payments (<?php echo count($pending_payments); ?>)</h2>
            
            <?php if (empty($pending_payments)): ?>
                <div style="text-align: center; padding: 3rem; background: white; border-radius: 10px;">
                    <i class="fas fa-check-circle" style="font-size: 3rem; color: #27ae60;"></i>
                    <p style="margin-top: 1rem; color: #666;">No pending payments</p>
                </div>
            <?php else: ?>
                <?php foreach ($pending_payments as $payment): ?>
                <div class="payment-card" id="payment-<?php echo $payment['id']; ?>">
                    <div class="payment-header">
                        <span class="payment-id">Payment #<?php echo $payment['id']; ?></span>
                        <span class="payment-date"><?php echo date('M j, Y h:i A', strtotime($payment['created_at'])); ?></span>
                    </div>
                    
                    <div class="payment-details">
                        <div class="detail-item">
                            <span class="detail-label">Customer</span>
                            <span class="detail-value"><?php echo htmlspecialchars($payment['full_name'] ?: $payment['username']); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Contact</span>
                            <span class="detail-value"><?php echo htmlspecialchars($payment['email']); ?><br><?php echo htmlspecialchars($payment['phone']); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Reservation Date</span>
                            <span class="detail-value"><?php echo date('M j, Y', strtotime($payment['reservation_date'])); ?></span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Guests</span>
                            <span class="detail-value"><?php echo $payment['guests']; ?> person(s)</span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Payment Method</span>
                            <span class="payment-method-badge method-<?php echo $payment['payment_method']; ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $payment['payment_method'])); ?>
                            </span>
                        </div>
                        <div class="detail-item">
                            <span class="detail-label">Amount</span>
                            <span class="amount">₱<?php echo number_format($payment['amount'], 2); ?></span>
                        </div>
                    </div>
                    
                    <?php if ($payment['notes']): ?>
                    <div style="background: #f8f9fa; padding: 1rem; border-radius: 5px; margin: 1rem 0;">
                        <strong>Notes:</strong> <?php echo htmlspecialchars($payment['notes']); ?>
                    </div>
                    <?php endif; ?>
                    
                    <div class="action-buttons">
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="action" value="confirm_payment">
                            <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                            <input type="hidden" name="reservation_id" value="<?php echo $payment['reservation_id']; ?>">
                            <button type="submit" class="btn-confirm" onclick="return confirm('Confirm this payment?')">
                                <i class="fas fa-check"></i> Confirm Payment
                            </button>
                        </form>
                        
                        <button class="btn-reject" onclick="showRejectForm(<?php echo $payment['id']; ?>)">
                            <i class="fas fa-times"></i> Reject
                        </button>
                    </div>
                    
                    <div id="reject-form-<?php echo $payment['id']; ?>" class="rejection-form">
                        <form method="POST">
                            <input type="hidden" name="action" value="reject_payment">
                            <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                            <div class="form-group">
                                <label>Reason for rejection:</label>
                                <textarea name="rejection_reason" class="form-control" rows="2" required></textarea>
                            </div>
                            <button type="submit" class="btn-reject">Submit Rejection</button>
                            <button type="button" onclick="hideRejectForm(<?php echo $payment['id']; ?>)" style="margin-left: 1rem;">Cancel</button>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <!-- Confirmed Payments Tab (hidden by default) -->
        <div id="confirmed-tab" class="tab-content" style="display: none;">
            <h2>Confirmed Payments</h2>
            
            <?php foreach ($confirmed_payments as $payment): ?>
            <div class="payment-card paid">
                <div class="payment-header">
                    <span class="payment-id">Payment #<?php echo $payment['id']; ?></span>
                    <span class="payment-date">Confirmed: <?php echo date('M j, Y', strtotime($payment['payment_date'])); ?></span>
                </div>
                
                <div class="payment-details">
                    <div class="detail-item">
                        <span class="detail-label">Customer</span>
                        <span class="detail-value"><?php echo htmlspecialchars($payment['full_name'] ?: $payment['username']); ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Reservation</span>
                        <span class="detail-value"><?php echo date('M j, Y', strtotime($payment['reservation_date'])); ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Method</span>
                        <span class="payment-method-badge method-<?php echo $payment['payment_method']; ?>">
                            <?php echo ucfirst(str_replace('_', ' ', $payment['payment_method'])); ?>
                        </span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Amount</span>
                        <span class="amount">₱<?php echo number_format($payment['amount'], 2); ?></span>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    
    <script>
    function showTab(tab) {
        // Update tabs
        document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
        event.target.classList.add('active');
        
        // Show/hide content
        if (tab === 'pending') {
            document.getElementById('pending-tab').style.display = 'block';
            document.getElementById('confirmed-tab').style.display = 'none';
        } else {
            document.getElementById('pending-tab').style.display = 'none';
            document.getElementById('confirmed-tab').style.display = 'block';
        }
    }
    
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