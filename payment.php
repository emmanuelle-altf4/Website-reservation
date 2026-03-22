<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

redirectIfNotLoggedIn();

$current_user = getCurrentUser();
$error = '';
$success = '';

// Get reservation details from session or URL
$reservation_id = isset($_GET['reservation_id']) ? (int)$_GET['reservation_id'] : 0;
$reservation_data = isset($_SESSION['last_reservation']) ? $_SESSION['last_reservation'] : null;

if (!$reservation_id && $reservation_data) {
    $reservation_id = $reservation_data['id'] ?? 0;
}

if (!$reservation_id) {
    header('Location: calendar.php');
    exit;
}

// Fetch reservation details
$stmt = $pdo->prepare("
    SELECT r.*, 
           DATEDIFF(r.end_time, r.start_time) as nights,
           u.full_name, u.email, u.phone
    FROM reservations r
    JOIN users u ON r.user_id = u.id
    WHERE r.id = ? AND r.user_id = ?
");
$stmt->execute([$reservation_id, $current_user['id']]);
$reservation = $stmt->fetch();

if (!$reservation) {
    header('Location: calendar.php');
    exit;
}

// Calculate total amount (example pricing - adjust as needed)
$rate_per_night = 5000; // ₱5,000 per night
$total_amount = $rate_per_night * $reservation['guests'];

// Handle payment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payment_method = $_POST['payment_method'] ?? '';
    $gcash_number = $_POST['gcash_number'] ?? '';
    $card_number = $_POST['card_number'] ?? '';
    $card_name = $_POST['card_name'] ?? '';
    $bank_reference = $_POST['bank_reference'] ?? '';
    
    if (empty($payment_method)) {
        $error = 'Please select a payment method';
    } else {
        // Generate transaction ID
        $transaction_id = strtoupper(uniqid('TXN-'));
        
        // Insert payment record
        $stmt = $pdo->prepare("
            INSERT INTO payments 
            (reservation_id, user_id, amount, payment_method, payment_status, transaction_id, notes) 
            VALUES (?, ?, ?, ?, 'pending', ?, ?)
        ");
        
        $notes = "Payment via " . ucfirst($payment_method);
        if ($payment_method == 'gcash' && $gcash_number) {
            $notes .= " - GCash number: $gcash_number";
        } elseif ($payment_method == 'card' && $card_number) {
            $notes .= " - Card ending in: " . substr($card_number, -4);
        } elseif ($payment_method == 'bank_transfer' && $bank_reference) {
            $notes .= " - Reference: $bank_reference";
        }
        
        if ($stmt->execute([$reservation_id, $current_user['id'], $total_amount, $payment_method, $transaction_id, $notes])) {
            // Update reservation payment status
            $update = $pdo->prepare("UPDATE reservations SET payment_status = 'pending' WHERE id = ?");
            $update->execute([$reservation_id]);
            
            $success = 'Payment submitted successfully! A staff member will confirm your payment.';
            
            // Clear session data
            unset($_SESSION['last_reservation']);
        } else {
            $error = 'Failed to process payment. Please try again.';
        }
    }
}

// Get base path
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
    <title>Payment - Villanueva Resort</title>
    <link rel="stylesheet" href="<?php echo $base_path; ?>/assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .payment-container {
            max-width: 800px;
            margin: 2rem auto;
            padding: 0 2rem;
        }
        
        .booking-summary {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .summary-title {
            color: #2c3e50;
            font-size: 1.5rem;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #b8860b;
        }
        
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1.5rem;
        }
        
        .summary-item {
            display: flex;
            flex-direction: column;
        }
        
        .summary-label {
            font-size: 0.85rem;
            color: #666;
            margin-bottom: 0.25rem;
        }
        
        .summary-value {
            font-size: 1.1rem;
            color: #2c3e50;
            font-weight: 500;
        }
        
        .price-breakdown {
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid #eee;
        }
        
        .price-row {
            display: flex;
            justify-content: space-between;
            padding: 0.5rem 0;
        }
        
        .price-row.total {
            font-size: 1.2rem;
            font-weight: 600;
            color: #b8860b;
            border-top: 2px solid #eee;
            margin-top: 0.5rem;
            padding-top: 1rem;
        }
        
        .payment-methods {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .method-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin: 1.5rem 0;
        }
        
        .method-card {
            border: 2px solid #eee;
            border-radius: 10px;
            padding: 1.5rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .method-card:hover {
            border-color: #b8860b;
            transform: translateY(-2px);
        }
        
        .method-card.selected {
            border-color: #b8860b;
            background: #fff9e6;
        }
        
        .method-card i {
            font-size: 2.5rem;
            color: #b8860b;
            margin-bottom: 0.5rem;
        }
        
        .method-card h4 {
            margin: 0.5rem 0;
            color: #2c3e50;
        }
        
        .method-card p {
            font-size: 0.85rem;
            color: #666;
            margin: 0;
        }
        
        .payment-form {
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid #eee;
        }
        
        .payment-details {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
        }
        
        .payment-note {
            background: #e3f2fd;
            color: #1976d2;
            padding: 1rem;
            border-radius: 5px;
            margin: 1rem 0;
            font-size: 0.9rem;
        }
        
        .btn-payment {
            background: #b8860b;
            color: white;
            border: none;
            padding: 1rem 2rem;
            border-radius: 5px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            width: 100%;
            transition: all 0.3s;
        }
        
        .btn-payment:hover {
            background: #9e7409;
            transform: translateY(-2px);
        }
        
        .btn-payment:disabled {
            background: #ccc;
            cursor: not-allowed;
        }
        
        @media (max-width: 768px) {
            .summary-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php 
    $user = $current_user;
    include 'includes/header.php'; 
    ?>

    <div class="payment-container">
        <!-- Booking Summary -->
        <div class="booking-summary">
            <h2 class="summary-title">Booking Summary</h2>
            
            <div class="summary-grid">
                <div class="summary-item">
                    <span class="summary-label">Check-in Date</span>
                    <span class="summary-value"><?php echo date('F j, Y', strtotime($reservation['reservation_date'])); ?></span>
                </div>
                
                <div class="summary-item">
                    <span class="summary-label">Check-out Date</span>
                    <span class="summary-value"><?php echo date('F j, Y', strtotime($reservation['reservation_date'] . ' +1 day')); ?></span>
                </div>
                
                <div class="summary-item">
                    <span class="summary-label">Guest Name</span>
                    <span class="summary-value"><?php echo htmlspecialchars($reservation['full_name']); ?></span>
                </div>
                
                <div class="summary-item">
                    <span class="summary-label">Number of Guests</span>
                    <span class="summary-value"><?php echo $reservation['guests']; ?> person(s)</span>
                </div>
                
                <div class="summary-item">
                    <span class="summary-label">Check-in Time</span>
                    <span class="summary-value"><?php echo date('h:i A', strtotime($reservation['start_time'])); ?></span>
                </div>
                
                <div class="summary-item">
                    <span class="summary-label">Check-out Time</span>
                    <span class="summary-value"><?php echo date('h:i A', strtotime($reservation['end_time'])); ?></span>
                </div>
            </div>
            
            <div class="price-breakdown">
                <div class="price-row">
                    <span>Rate per night</span>
                    <span>₱<?php echo number_format($rate_per_night, 2); ?></span>
                </div>
                <div class="price-row">
                    <span>Number of guests</span>
                    <span><?php echo $reservation['guests']; ?></span>
                </div>
                <div class="price-row total">
                    <span>Total Amount</span>
                    <span>₱<?php echo number_format($total_amount, 2); ?></span>
                </div>
            </div>
        </div>
        
        <!-- Payment Methods -->
        <div class="payment-methods">
            <h2 class="summary-title">Select Payment Method</h2>
            
            <?php if($error): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <?php if($success): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
                <div style="text-align: center; margin-top: 2rem;">
                    <a href="user/dashboard.php" class="btn-primary">View My Bookings</a>
                </div>
            <?php else: ?>
            
            <form method="POST" id="paymentForm">
                <div class="method-grid">
                    <div class="method-card" data-method="gcash" onclick="selectMethod('gcash')">
                        <i class="fas fa-mobile-alt"></i>
                        <h4>GCash</h4>
                        <p>Pay via GCash mobile wallet</p>
                    </div>
                    
                    <div class="method-card" data-method="card" onclick="selectMethod('card')">
                        <i class="fas fa-credit-card"></i>
                        <h4>Credit/Debit Card</h4>
                        <p>Visa, Mastercard, JCB</p>
                    </div>
                    
                    <div class="method-card" data-method="bank_transfer" onclick="selectMethod('bank_transfer')">
                        <i class="fas fa-university"></i>
                        <h4>Bank Transfer</h4>
                        <p>BDO, BPI, Metrobank</p>
                    </div>
                    
                    <div class="method-card" data-method="cash" onclick="selectMethod('cash')">
                        <i class="fas fa-money-bill-wave"></i>
                        <h4>Cash</h4>
                        <p>Pay at the resort</p>
                    </div>
                </div>
                
                <input type="hidden" name="payment_method" id="payment_method" value="">
                
                <!-- GCash Details -->
                <div id="gcash_details" class="payment-details" style="display: none;">
                    <h4>GCash Payment</h4>
                    <div class="payment-note">
                        <i class="fas fa-info-circle"></i>
                        Send payment to GCash number: <strong>0917-123-4567</strong>
                    </div>
                    <div class="form-group">
                        <label>Your GCash Number</label>
                        <input type="text" name="gcash_number" class="form-control" placeholder="0912-345-6789">
                    </div>
                </div>
                
                <!-- Card Details -->
                <div id="card_details" class="payment-details" style="display: none;">
                    <h4>Card Payment</h4>
                    <div class="form-group">
                        <label>Card Number</label>
                        <input type="text" name="card_number" class="form-control" placeholder="**** **** **** ****">
                    </div>
                    <div class="form-group">
                        <label>Cardholder Name</label>
                        <input type="text" name="card_name" class="form-control" placeholder="As shown on card">
                    </div>
                    <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                        <div class="form-group">
                            <label>Expiry</label>
                            <input type="text" name="card_expiry" class="form-control" placeholder="MM/YY">
                        </div>
                        <div class="form-group">
                            <label>CVV</label>
                            <input type="text" name="card_cvv" class="form-control" placeholder="***">
                        </div>
                    </div>
                </div>
                
                <!-- Bank Transfer Details -->
                <div id="bank_details" class="payment-details" style="display: none;">
                    <h4>Bank Transfer</h4>
                    <div class="payment-note">
                        <i class="fas fa-info-circle"></i>
                        <strong>Bank Details:</strong><br>
                        Bank: BDO<br>
                        Account Name: Villanueva Resort<br>
                        Account Number: 1234-5678-9012<br>
                        Branch: Main Office
                    </div>
                    <div class="form-group">
                        <label>Reference Number</label>
                        <input type="text" name="bank_reference" class="form-control" placeholder="Enter bank reference number">
                    </div>
                </div>
                
                <!-- Cash Details -->
                <div id="cash_details" class="payment-details" style="display: none;">
                    <h4>Cash Payment</h4>
                    <div class="payment-note">
                        <i class="fas fa-info-circle"></i>
                        Please pay at the resort front desk upon check-in.
                    </div>
                </div>
                
                <button type="submit" class="btn-payment" id="submitBtn" disabled>
                    <i class="fas fa-lock"></i> Confirm Payment (₱<?php echo number_format($total_amount, 2); ?>)
                </button>
            </form>
            
            <p style="text-align: center; margin-top: 2rem;">
                <a href="calendar.php" style="color: #666;">← Back to Calendar</a>
            </p>
            <?php endif; ?>
        </div>
    </div>

    <script>
    let selectedMethod = '';
    
    function selectMethod(method) {
        // Remove selected class from all cards
        document.querySelectorAll('.method-card').forEach(card => {
            card.classList.remove('selected');
        });
        
        // Add selected class to clicked card
        document.querySelector(`[data-method="${method}"]`).classList.add('selected');
        
        // Hide all payment details
        document.getElementById('gcash_details').style.display = 'none';
        document.getElementById('card_details').style.display = 'none';
        document.getElementById('bank_details').style.display = 'none';
        document.getElementById('cash_details').style.display = 'none';
        
        // Show selected payment details
        document.getElementById(method + '_details').style.display = 'block';
        
        // Set payment method
        document.getElementById('payment_method').value = method;
        selectedMethod = method;
        
        // Enable submit button
        document.getElementById('submitBtn').disabled = false;
    }
    
    // Form validation
    document.getElementById('paymentForm').addEventListener('submit', function(e) {
        if (!selectedMethod) {
            e.preventDefault();
            alert('Please select a payment method');
        }
    });
    </script>

    <?php include 'includes/footer.php'; ?>
</body>
</html>