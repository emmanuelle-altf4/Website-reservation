<?php
// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'config/database.php';
require_once 'includes/auth.php';

redirectIfNotLoggedIn();

$current_user = getCurrentUser();
$error = '';
$success = '';
$show_payment_modal = false;
$reservation_data = [];

// Bundle definitions
$bundles = [
    1 => [
        'name' => 'Private Bundle',
        'description' => 'Perfect for budget-conscious travelers',
        'includes' => [
            'Standard Room Accommodation',
            'choose 1 pool for ernesto',
            'Welcome Drinks'
        ],
        'price_multiplier' => 1.0,
        'icon' => 'fa-bed'
    ],
    2 => [
        'name' => 'Private Bundle 2',
        'description' => 'perfect for gatherings or special occasions',
        'includes' => [
            '2 rooms with airconditioning',
            '2 pools for ernesto',
            'free wifi'
        ],
        'price_multiplier' => 1.5,
        'icon' => 'fa-heart'
    ],
    3 => [
        'name' => 'Private Bundle 3',
        'description' => 'Great for families with kids or those who want extra amenities',
        'includes' => [
            '4 rooms with airconditioning',
            'free wifi',
            'Private Pools Access'
        ],
        'price_multiplier' => 1.8,
        'icon' => 'fa-users'
    ],
    4 => [
        'name' => 'null bundle hehehhe',
        'description' => 'null bundle hehehhe',
        'includes' => [
            'null bundle hehehhe',
            'null bundle hehehhe',
            'null bundle hehehhe',
            'null bundle hehehhe',
            'null bundle hehehhe',
            'null bundle hehehhe',
            'null bundle hehehhe',
            'null bundle hehehhe'
        ],
        'price_multiplier' => 2.5,
        'icon' => 'fa-crown'
    ]
];

// Get current month and year for calendar
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

// Validate month and year
if ($month < 1 || $month > 12) $month = (int)date('m');
if ($year < 2024 || $year > 2026) $year = (int)date('Y');

// Calculate previous and next month
$prev_month = $month == 1 ? 12 : $month - 1;
$prev_year = $month == 1 ? $year - 1 : $year;
$next_month = $month == 12 ? 1 : $month + 1;
$next_year = $month == 12 ? $year + 1 : $year;

// Get all reservations for this month to check availability
try {
    $stmt = $pdo->prepare("SELECT reservation_date, COUNT(*) as booking_count 
                           FROM reservations 
                           WHERE MONTH(reservation_date) = ? 
                           AND YEAR(reservation_date) = ?
                           AND status != 'cancelled'
                           GROUP BY reservation_date");
    $stmt->execute([$month, $year]);
    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $bookings = [];
    error_log("Error fetching bookings: " . $e->getMessage());
}

// Create an array of booked dates with counts
$booked_dates = [];
$max_slots_per_day = 10; // Maximum number of reservations per day

foreach ($bookings as $booking) {
    $booked_dates[$booking['reservation_date']] = (int)$booking['booking_count'];
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['check_in']) && isset($_POST['check_out'])) {
    $check_in = $_POST['check_in'] ?? '';
    $check_out = $_POST['check_out'] ?? '';
    $check_in_time = $_POST['check_in_time'] ?? '14:00';
    $check_out_time = $_POST['check_out_time'] ?? '11:00';
    $guests = (int)($_POST['guests'] ?? 1);
    $bundle_id = (int)($_POST['bundle_id'] ?? 1);
    $notes = $_POST['notes'] ?? '';
    
    if (empty($check_in) || empty($check_out)) {
        $error = 'Please select check-in and check-out dates';
    } elseif (strtotime($check_in) > strtotime($check_out)) {
        $error = 'Check-out date must be after check-in date';
    } elseif ($guests < 1) {
        $error = 'Number of guests must be at least 1';
    } elseif ($guests > 100) {
        $error = 'Maximum 100 guests allowed per booking';
    } else {
        // Check if dates are available
        $current_date = $check_in;
        $unavailable_dates = [];
        
        while (strtotime($current_date) <= strtotime($check_out)) {
            // Check if this date is fully booked
            $booked_count = isset($booked_dates[$current_date]) ? $booked_dates[$current_date] : 0;
            if ($booked_count >= $max_slots_per_day) {
                $unavailable_dates[] = $current_date;
            }
            $current_date = date('Y-m-d', strtotime($current_date . ' +1 day'));
        }
        
        if (!empty($unavailable_dates)) {
            $error = 'The following dates are fully booked: ' . implode(', ', $unavailable_dates);
        } else {
            // Insert reservation (one per day for multi-day stays)
            $success_count = 0;
            $first_reservation_id = null;
            $current_date = $check_in;
            $nights = (strtotime($check_out) - strtotime($check_in)) / 86400;
            
            // Calculate price based on bundle
            $base_rate_per_night = 5000; // Base price ₱5,000 per night
            $bundle_multiplier = $bundles[$bundle_id]['price_multiplier'] ?? 1.0;
            $rate_per_night = $base_rate_per_night * $bundle_multiplier;
            $total_amount = $rate_per_night * $guests * $nights;
            
            // Bundle info for storage
            $bundle_info = json_encode([
                'id' => $bundle_id,
                'name' => $bundles[$bundle_id]['name'],
                'multiplier' => $bundle_multiplier
            ]);
            
            while (strtotime($current_date) <= strtotime($check_out)) {
                $stmt = $pdo->prepare("INSERT INTO reservations 
                                       (user_id, reservation_date, start_time, end_time, guests, notes, status, bundle_id, bundle_info, total_amount) 
                                       VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?)");
                if ($stmt->execute([$current_user['id'], $current_date, $check_in_time, $check_out_time, $guests, $notes, $bundle_id, $bundle_info, $total_amount])) {
                    $success_count++;
                    if (!$first_reservation_id) {
                        $first_reservation_id = $pdo->lastInsertId();
                    }
                }
                $current_date = date('Y-m-d', strtotime($current_date . ' +1 day'));
            }
            
            if ($success_count > 0) {
                // Store reservation data for payment modal
                $reservation_data = [
                    'id' => $first_reservation_id,
                    'check_in' => $check_in,
                    'check_out' => $check_out,
                    'guests' => $guests,
                    'nights' => $success_count,
                    'bundle_id' => $bundle_id,
                    'bundle_name' => $bundles[$bundle_id]['name'],
                    'total_amount' => $total_amount,
                    'check_in_time' => $check_in_time,
                    'check_out_time' => $check_out_time,
                    'rate_per_night' => $rate_per_night
                ];
                $show_payment_modal = true;
                
                // Refresh bookings after successful reservation
                $stmt = $pdo->prepare("SELECT reservation_date, COUNT(*) as booking_count 
                                       FROM reservations 
                                       WHERE MONTH(reservation_date) = ? 
                                       AND YEAR(reservation_date) = ?
                                       AND status != 'cancelled'
                                       GROUP BY reservation_date");
                $stmt->execute([$month, $year]);
                $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $booked_dates = [];
                foreach ($bookings as $booking) {
                    $booked_dates[$booking['reservation_date']] = (int)$booking['booking_count'];
                }
            } else {
                $error = 'Failed to submit reservation';
            }
        }
    }
}

// Handle payment submission from modal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_payment'])) {
    $reservation_id = $_POST['reservation_id'] ?? 0;
    $payment_method = $_POST['payment_method'] ?? '';
    $total_amount = $_POST['total_amount'] ?? 0;
    
    if (empty($payment_method)) {
        $error = 'Please select a payment method';
    } else {
        // Generate transaction ID
        $transaction_id = strtoupper(uniqid('VILLANUEVA-'));
        
        // Insert payment record
        $stmt = $pdo->prepare("INSERT INTO payments 
                               (reservation_id, user_id, amount, payment_method, payment_status, transaction_id) 
                               VALUES (?, ?, ?, ?, 'pending', ?)");
        
        if ($stmt->execute([$reservation_id, $current_user['id'], $total_amount, $payment_method, $transaction_id])) {
            $success = "Payment submitted successfully! Your transaction ID is: $transaction_id. A staff member will confirm your payment.";
        } else {
            $error = 'Failed to process payment';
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
    <title>Make a Reservation - Villanueva Resort</title>
    <link rel="stylesheet" href="<?php echo $base_path; ?>/assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Reservation styles */
        .reservation-container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 2rem;
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 2rem;
        }
        
        .calendar-section {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        
        .booking-form-section {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            height: fit-content;
            position: sticky;
            top: 100px;
        }
        
        .calendar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .month-nav {
            display: flex;
            gap: 0.5rem;
            align-items: center;
        }
        
        .month-nav a {
            width: 35px;
            height: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f8f9fa;
            border-radius: 50%;
            color: #666;
            text-decoration: none;
            transition: all 0.3s;
        }
        
        .month-nav a:hover {
            background: #b8860b;
            color: white;
        }
        
        .calendar-weekdays {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 5px;
            margin-bottom: 5px;
        }
        
        .calendar-weekday {
            text-align: center;
            font-weight: 600;
            color: #666;
            padding: 0.5rem;
            font-size: 0.9rem;
        }
        
        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 5px;
            margin-bottom: 1rem;
        }
        
        .calendar-day {
            aspect-ratio: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            background: #f8f9fa;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s;
            position: relative;
            padding: 0.5rem;
            border: 2px solid transparent;
            min-height: 80px;
        }
        
        .calendar-day:hover:not(.empty):not(.past):not(.fully-booked) {
            background: #e9ecef;
            transform: scale(1.05);
            border-color: #b8860b;
        }
        
        .calendar-day.selected-checkin {
            background: #27ae60;
            color: white;
            border-color: #27ae60;
        }
        
        .calendar-day.selected-checkout {
            background: #e74c3c;
            color: white;
            border-color: #e74c3c;
        }
        
        .calendar-day.in-range {
            background: #fff3cd;
            border-color: #f39c12;
        }
        
        .calendar-day.fully-booked {
            background: #fee;
            color: #999;
            cursor: not-allowed;
            position: relative;
            opacity: 0.7;
            border-color: #e74c3c;
        }
        
        .calendar-day.fully-booked::after {
            content: "❌";
            position: absolute;
            top: 2px;
            right: 2px;
            font-size: 0.7rem;
        }
        
        .calendar-day.partially-booked {
            background: #fff3cd;
            border-color: #f39c12;
        }
        
        .calendar-day.past {
            background: #e9ecef;
            color: #999;
            cursor: not-allowed;
            opacity: 0.6;
        }
        
        .calendar-day.empty {
            background: transparent;
            cursor: default;
        }
        
        .day-number {
            font-weight: 600;
            font-size: 1.1rem;
        }
        
        .availability-badge {
            font-size: 0.7rem;
            padding: 2px 6px;
            border-radius: 12px;
            margin-top: 4px;
            font-weight: 500;
            text-align: center;
            width: fit-content;
        }
        
        .available-badge {
            background: #27ae60;
            color: white;
        }
        
        .limited-badge {
            background: #f39c12;
            color: white;
        }
        
        .booked-badge {
            background: #e74c3c;
            color: white;
        }
        
        .slot-count {
            font-size: 0.65rem;
            color: #666;
            margin-top: 2px;
        }
        
        .selected-dates {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
        }
        
        .date-range {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .date-box {
            background: white;
            padding: 0.75rem 1rem;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            flex: 1;
            text-align: center;
        }
        
        .date-box label {
            display: block;
            font-size: 0.75rem;
            color: #666;
            margin-bottom: 0.25rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .date-box .date-value {
            font-weight: 600;
            color: #2c3e50;
            font-size: 1rem;
        }
        
        .time-select {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        /* Bundle Cards */
        .bundle-section {
            margin-bottom: 1.5rem;
        }
        
        .bundle-section h4 {
            margin-bottom: 1rem;
            color: #2c3e50;
        }
        
        .bundle-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1rem;
        }
        
        .bundle-card {
            border: 2px solid #eee;
            border-radius: 10px;
            padding: 1rem;
            cursor: pointer;
            transition: all 0.3s;
            position: relative;
            overflow: hidden;
        }
        
        .bundle-card:hover {
            border-color: #b8860b;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(184,134,11,0.1);
        }
        
        .bundle-card.selected {
            border-color: #b8860b;
            background: #fff9e6;
        }
        
        .bundle-card.popular::before {
            content: "🔥 Most Popular";
            position: absolute;
            top: 10px;
            right: -30px;
            background: #e74c3c;
            color: white;
            padding: 0.25rem 2rem;
            font-size: 0.7rem;
            font-weight: 600;
            transform: rotate(45deg);
        }
        
        .bundle-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 0.75rem;
        }
        
        .bundle-icon {
            width: 40px;
            height: 40px;
            background: #b8860b;
            color: white;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }
        
        .bundle-name {
            flex: 1;
        }
        
        .bundle-name h5 {
            margin: 0;
            font-size: 1rem;
            color: #2c3e50;
        }
        
        .bundle-name p {
            margin: 0;
            font-size: 0.8rem;
            color: #666;
        }
        
        .bundle-price {
            font-weight: 700;
            color: #b8860b;
        }
        
        .bundle-features {
            margin-top: 0.75rem;
            padding-top: 0.75rem;
            border-top: 1px solid #eee;
        }
        
        .bundle-features ul {
            margin: 0;
            padding-left: 1.2rem;
            font-size: 0.8rem;
            color: #666;
        }
        
        .bundle-features li {
            margin-bottom: 0.25rem;
        }
        
        .price-breakdown {
            background: #f8f9fa;
            padding: 0.75rem;
            border-radius: 5px;
            margin-top: 0.75rem;
            font-size: 0.85rem;
        }
        
        .price-row {
            display: flex;
            justify-content: space-between;
            padding: 0.25rem 0;
        }
        
        .price-row.total {
            font-weight: 700;
            color: #b8860b;
            border-top: 1px solid #ddd;
            margin-top: 0.25rem;
            padding-top: 0.5rem;
        }
        
        .legend {
            display: flex;
            gap: 1.5rem;
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid #eee;
            flex-wrap: wrap;
        }
        
        .legend-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.85rem;
        }
        
        .legend-color {
            width: 20px;
            height: 20px;
            border-radius: 4px;
        }
        
        .legend-color.available { 
            background: #f8f9fa; 
            border: 2px solid #27ae60; 
        }
        .legend-color.selected-checkin { 
            background: #27ae60; 
        }
        .legend-color.selected-checkout { 
            background: #e74c3c; 
        }
        .legend-color.partially-booked { 
            background: #fff3cd; 
            border: 2px solid #f39c12; 
        }
        .legend-color.fully-booked { 
            background: #fee; 
            border: 2px solid #e74c3c; 
        }
        
        .reset-btn {
            background: none;
            border: 1px solid #ddd;
            padding: 0.5rem 1.5rem;
            border-radius: 5px;
            cursor: pointer;
            color: #666;
            transition: all 0.3s;
            font-size: 0.9rem;
        }
        
        .reset-btn:hover {
            background: #f8f9fa;
            border-color: #999;
        }
        
        .form-group {
            margin-bottom: 1.2rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.3rem;
            color: #666;
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-family: inherit;
            font-size: 0.95rem;
            transition: border-color 0.3s;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #b8860b;
        }
        
        /* Manual guest input styling */
        .guest-input-group {
            display: flex;
            align-items: center;
            border: 1px solid #ddd;
            border-radius: 5px;
            overflow: hidden;
        }
        
        .guest-input-group input {
            flex: 1;
            border: none;
            border-radius: 0;
            text-align: center;
            font-size: 1rem;
            padding: 0.75rem 0;
        }
        
        .guest-input-group input:focus {
            outline: none;
        }
        
        .guest-btn {
            background: #f8f9fa;
            border: none;
            padding: 0.75rem 1rem;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 600;
            color: #666;
            transition: all 0.2s;
        }
        
        .guest-btn:hover {
            background: #b8860b;
            color: white;
        }
        
        .guest-btn.minus:hover {
            background: #e74c3c;
        }
        
        .guest-btn.plus:hover {
            background: #27ae60;
        }
        
        .guest-hint {
            font-size: 0.75rem;
            color: #999;
            margin-top: 0.25rem;
        }
        
        .btn-primary {
            background: #b8860b;
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 5px;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-primary:hover:not(:disabled) {
            background: #9e7409;
            transform: translateY(-2px);
        }
        
        .btn-primary:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 5px;
            margin-bottom: 1.5rem;
        }
        
        .alert-error {
            background: #fee;
            color: #e74c3c;
            border: 1px solid #fcc;
        }
        
        .alert-success {
            background: #efe;
            color: #27ae60;
            border: 1px solid #cfc;
        }
        
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.6);
            z-index: 9999;
            overflow-y: auto;
        }
        
        .modal-content {
            background: white;
            max-width: 600px;
            margin: 50px auto;
            padding: 2rem;
            border-radius: 20px;
            position: relative;
            animation: modalSlideIn 0.3s ease;
        }
        
        @keyframes modalSlideIn {
            from {
                transform: translateY(-100px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        
        .modal-header {
            text-align: center;
            margin-bottom: 2rem;
        }
        
        .modal-header h2 {
            color: #b8860b;
            margin: 1rem 0 0.5rem;
        }
        
        .modal-header .success-icon {
            width: 80px;
            height: 80px;
            background: #27ae60;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            margin: 0 auto;
        }
        
        .modal-close {
            position: absolute;
            top: 1rem;
            right: 1rem;
            font-size: 1.5rem;
            cursor: pointer;
            color: #999;
            transition: color 0.3s;
        }
        
        .modal-close:hover {
            color: #e74c3c;
        }
        
        .booking-summary {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 10px;
            margin-bottom: 2rem;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            padding: 0.75rem 0;
            border-bottom: 1px solid #eee;
        }
        
        .summary-row:last-child {
            border-bottom: none;
        }
        
        .summary-label {
            color: #666;
            font-weight: 500;
        }
        
        .summary-value {
            color: #2c3e50;
            font-weight: 600;
        }
        
        .bundle-name-display {
            color: #b8860b;
            font-weight: 600;
        }
        
        .total-amount {
            font-size: 1.3rem;
            color: #b8860b;
            font-weight: 700;
        }
        
        .payment-methods {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
            margin: 1.5rem 0;
        }
        
        .payment-method-card {
            border: 2px solid #eee;
            border-radius: 10px;
            padding: 1rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .payment-method-card:hover {
            border-color: #b8860b;
            transform: translateY(-2px);
        }
        
        .payment-method-card.selected {
            border-color: #b8860b;
            background: #fff9e6;
        }
        
        .payment-method-card i {
            font-size: 2rem;
            color: #b8860b;
            margin-bottom: 0.5rem;
        }
        
        .payment-method-card h4 {
            margin: 0.5rem 0 0.25rem;
            color: #2c3e50;
        }
        
        .payment-method-card p {
            font-size: 0.8rem;
            color: #666;
            margin: 0;
        }
        
        .payment-details {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 8px;
            margin: 1rem 0;
            display: none;
        }
        
        .payment-details.show {
            display: block;
        }
        
        .bank-details {
            background: #e3f2fd;
            padding: 1rem;
            border-radius: 5px;
            margin: 1rem 0;
            font-size: 0.9rem;
        }
        
        .bank-details p {
            margin: 0.25rem 0;
        }
        
        /* QR Code Styles */
        .qr-code-container {
            text-align: center;
            padding: 1.5rem;
            background: white;
            border-radius: 10px;
            margin: 1rem 0;
        }
        
        .qr-code-container img {
            max-width: 250px;
            height: auto;
            margin: 1rem 0;
            border: 1px solid #eee;
            border-radius: 10px;
            padding: 10px;
            background: white;
        }
        
        .qr-instructions {
            background: #f0f9ff;
            border-left: 4px solid #0057e7;
            padding: 1rem;
            text-align: left;
            border-radius: 5px;
            margin: 1rem 0;
        }
        
        .qr-instructions ol {
            margin: 0.5rem 0 0 1.5rem;
            color: #334155;
        }
        
        .qr-instructions li {
            margin: 0.25rem 0;
        }
        
        .gcash-number {
            font-size: 1.2rem;
            font-weight: 700;
            color: #0057e7;
            letter-spacing: 1px;
        }
        
        .modal-footer {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
        }
        
        .modal-footer button {
            flex: 1;
            padding: 1rem;
            border: none;
            border-radius: 5px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-confirm-payment {
            background: #b8860b;
            color: white;
        }
        
        .btn-confirm-payment:hover {
            background: #9e7409;
            transform: translateY(-2px);
        }
        
        .btn-later {
            background: #f8f9fa;
            color: #666;
            border: 1px solid #ddd;
        }
        
        .btn-later:hover {
            background: #e9ecef;
        }
        
        .note-cash-only {
            background: #fef3c7;
            border: 1px solid #fbbf24;
            color: #92400e;
            padding: 0.75rem;
            border-radius: 5px;
            margin: 1rem 0;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .note-cash-only i {
            font-size: 1.1rem;
        }
        
        @media (max-width: 768px) {
            .reservation-container {
                grid-template-columns: 1fr;
            }
            
            .booking-form-section {
                position: static;
            }
            
            .time-select {
                grid-template-columns: 1fr;
            }
            
            .legend {
                gap: 1rem;
            }
            
            .modal-content {
                margin: 20px;
                padding: 1.5rem;
            }
            
            .payment-methods {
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

    <!-- Payment Modal -->
    <?php if ($show_payment_modal): ?>
    <div id="paymentModal" class="modal" style="display: block;">
        <div class="modal-content">
            <span class="modal-close" onclick="closePaymentModal()">&times;</span>
            
            <div class="modal-header">
                <div class="success-icon">
                    <i class="fas fa-check"></i>
                </div>
                <h2>Booking Confirmed!</h2>
                <p style="color: #666;">Please complete your payment to secure your reservation</p>
            </div>
            
            <div class="booking-summary">
                <h3 style="margin-top: 0;">Booking Summary</h3>
                
                <div class="summary-row">
                    <span class="summary-label">Bundle:</span>
                    <span class="summary-value bundle-name-display"><?php echo $reservation_data['bundle_name']; ?></span>
                </div>
                
                <div class="summary-row">
                    <span class="summary-label">Check-in:</span>
                    <span class="summary-value"><?php echo date('F j, Y', strtotime($reservation_data['check_in'])); ?> (<?php echo date('h:i A', strtotime($reservation_data['check_in_time'])); ?>)</span>
                </div>
                
                <div class="summary-row">
                    <span class="summary-label">Check-out:</span>
                    <span class="summary-value"><?php echo date('F j, Y', strtotime($reservation_data['check_out'])); ?> (<?php echo date('h:i A', strtotime($reservation_data['check_out_time'])); ?>)</span>
                </div>
                
                <div class="summary-row">
                    <span class="summary-label">Nights:</span>
                    <span class="summary-value"><?php echo $reservation_data['nights']; ?> night(s)</span>
                </div>
                
                <div class="summary-row">
                    <span class="summary-label">Guests:</span>
                    <span class="summary-value"><?php echo $reservation_data['guests']; ?> person(s)</span>
                </div>
                
                <div class="summary-row">
                    <span class="summary-label">Rate per night:</span>
                    <span class="summary-value">₱<?php echo number_format($reservation_data['rate_per_night'], 2); ?></span>
                </div>
                
                <div class="summary-row total-amount">
                    <span class="summary-label">Total Amount:</span>
                    <span class="summary-value">₱<?php echo number_format($reservation_data['total_amount'], 2); ?></span>
                </div>
            </div>
            
            <form method="POST" id="paymentForm">
                <input type="hidden" name="process_payment" value="1">
                <input type="hidden" name="reservation_id" value="<?php echo $reservation_data['id']; ?>">
                <input type="hidden" name="total_amount" value="<?php echo $reservation_data['total_amount']; ?>">
                <input type="hidden" name="payment_method" id="selectedPaymentMethod" value="">
                
                <h3>Select Payment Method</h3>
                
                <!-- Note about cash payments -->
                <div class="note-cash-only">
                    <i class="fas fa-info-circle"></i>
                    <strong>Note:</strong> Cash payments are only available for walk-in bookings at the resort.
                </div>
                
                <div class="payment-methods">
                    <div class="payment-method-card" onclick="selectPaymentMethod('gcash')">
                        <i class="fas fa-mobile-alt"></i>
                        <h4>GCash</h4>
                        <p>Pay via mobile wallet</p>
                    </div>
                    
                    <div class="payment-method-card" onclick="selectPaymentMethod('card')">
                        <i class="fas fa-credit-card"></i>
                        <h4>Credit Card</h4>
                        <p>Visa, Mastercard, JCB</p>
                    </div>
                    
                    <div class="payment-method-card" onclick="selectPaymentMethod('bank_transfer')">
                        <i class="fas fa-university"></i>
                        <h4>Bank Transfer</h4>
                        <p>BDO, BPI, Metrobank</p>
                    </div>
                    
                    <!-- Cash payment option removed for online bookings -->
                </div>
                
                <!-- GCash Details with QR Code -->
                <div id="gcash_details" class="payment-details">
                    <h4>GCash Payment</h4>
                    
                    <div class="qr-code-container">
                        <p><strong>Scan QR Code to Pay</strong></p>
                        <!-- Replace with your actual QR code image path -->
                        <img src="<?php echo $base_path; ?>/assets/images/qrcode.png" alt="GCash QR Code" onerror="this.src='https://via.placeholder.com/250x250?text=GCash+QR+Code'">
                        
                        <div class="gcash-number">
                            <i class="fas fa-mobile-alt"></i> 0965 085 0607
                        </div>
                        
                        <div class="qr-instructions">
                            <strong>How to pay via GCash:</strong>
                            <ol>
                                <li>Open GCash app on your mobile phone</li>
                                <li>Click "Scan QR" and scan the QR code above</li>
                                <li>Enter the exact amount: <strong>₱<?php echo number_format($reservation_data['total_amount'], 2); ?></strong></li>
                                <li>Add your Reservation #<?php echo $reservation_data['id']; ?> in the notes</li>
                                <li>Complete the payment and save the reference number</li>
                                <li>Click "Confirm Payment" below after sending</li>
                            </ol>
                        </div>
                        
                        <div style="background: #f8f9fa; padding: 0.75rem; border-radius: 5px; margin-top: 1rem;">
                            <p style="margin: 0; font-size: 0.9rem;">
                                <i class="fas fa-info-circle" style="color: #0057e7;"></i>
                                Amount to pay: <strong>₱<?php echo number_format($reservation_data['total_amount'], 2); ?></strong>
                            </p>
                        </div>
                    </div>
                </div>
                
                <!-- Bank Transfer Details -->
                <div id="bank_details" class="payment-details">
                    <h4>Bank Transfer</h4>
                    <div class="bank-details">
                        <p><strong>Bank:</strong> BDO</p>
                        <p><strong>Account Name:</strong> Villanueva Resort</p>
                        <p><strong>Account Number:</strong> 1234-5678-9012</p>
                        <p><strong>Branch:</strong> Main Office</p>
                        <p><small>Use your Reservation #<?php echo $reservation_data['id']; ?> as reference</small></p>
                    </div>
                </div>
                
                <!-- Card Details -->
                <div id="card_details" class="payment-details">
                    <h4>Card Payment</h4>
                    <p>You will be redirected to our secure payment gateway.</p>
                </div>
                
                <div class="modal-footer">
                    <button type="submit" class="btn-confirm-payment" id="confirmPaymentBtn" disabled>
                        <i class="fas fa-lock"></i> Confirm Payment
                    </button>
                    <button type="button" class="btn-later" onclick="closePaymentModal()">
                        Pay Later
                    </button>
                </div>
            </form>
            
            <p style="text-align: center; margin-top: 1rem; font-size: 0.85rem; color: #999;">
                <i class="fas fa-shield-alt"></i> Your payment information is secure
            </p>
        </div>
    </div>
    <?php endif; ?>

    <div class="reservation-container">
        <div class="calendar-section">
            <div class="calendar-header">
                <h3>Select Your Dates</h3>
                <div class="month-nav">
                    <a href="?month=<?php echo $prev_month; ?>&year=<?php echo $prev_year; ?>">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                    <span style="font-weight: 600; min-width: 150px; text-align: center;">
                        <?php echo date('F Y', strtotime("$year-$month-01")); ?>
                    </span>
                    <a href="?month=<?php echo $next_month; ?>&year=<?php echo $next_year; ?>">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                </div>
            </div>
            
            <div class="calendar-weekdays">
                <div class="calendar-weekday">Sun</div>
                <div class="calendar-weekday">Mon</div>
                <div class="calendar-weekday">Tue</div>
                <div class="calendar-weekday">Wed</div>
                <div class="calendar-weekday">Thu</div>
                <div class="calendar-weekday">Fri</div>
                <div class="calendar-weekday">Sat</div>
            </div>
            
            <div class="calendar-grid" id="datePicker">
                <?php
                // Get first day of month
                $first_day = mktime(0, 0, 0, $month, 1, $year);
                $days_in_month = cal_days_in_month(CAL_GREGORIAN, $month, $year);
                $starting_weekday = date('w', $first_day);
                $today = date('Y-m-d');
                
                // Add empty cells for days before month starts
                for ($i = 0; $i < $starting_weekday; $i++) {
                    echo '<div class="calendar-day empty"></div>';
                }
                
                // Generate days of the month
                for ($day = 1; $day <= $days_in_month; $day++) {
                    $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                    $is_past = strtotime($date) < strtotime(date('Y-m-d'));
                    $booked_count = isset($booked_dates[$date]) ? (int)$booked_dates[$date] : 0;
                    $available_slots = $max_slots_per_day - $booked_count;
                    
                    $day_class = 'calendar-day';
                    $data_available = 'true';
                    
                    if ($is_past) {
                        $day_class .= ' past';
                        $data_available = 'false';
                    } elseif ($booked_count >= $max_slots_per_day) {
                        $day_class .= ' fully-booked';
                        $data_available = 'false';
                    } elseif ($booked_count > 0) {
                        $day_class .= ' partially-booked';
                    }
                    
                    // Determine badge based on availability
                    $badge = '';
                    $slot_display = '';
                    
                    if (!$is_past) {
                        if ($booked_count >= $max_slots_per_day) {
                            $badge = '<span class="availability-badge booked-badge">Fully Booked</span>';
                        } elseif ($available_slots <= 2) {
                            $badge = '<span class="availability-badge limited-badge">Limited</span>';
                            $slot_display = '<span class="slot-count">' . $available_slots . ' slots left</span>';
                        } elseif ($available_slots > 0) {
                            $badge = '<span class="availability-badge available-badge">Available</span>';
                            $slot_display = '<span class="slot-count">' . $available_slots . ' slots</span>';
                        }
                    }
                    
                    echo '<div class="' . $day_class . '" 
                               data-date="' . $date . '" 
                               data-available="' . ($available_slots > 0 ? 'true' : 'false') . '"
                               data-booked="' . $booked_count . '"
                               data-slots="' . $available_slots . '"
                               title="' . $available_slots . ' slots available">';
                    echo '<span class="day-number">' . $day . '</span>';
                    echo $badge;
                    echo $slot_display;
                    echo '</div>';
                }
                ?>
            </div>
            
            <div class="legend">
                <div class="legend-item">
                    <div class="legend-color available"></div>
                    <span>Available</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color partially-booked"></div>
                    <span>Partially Booked</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color selected-checkin"></div>
                    <span>Check-in</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color selected-checkout"></div>
                    <span>Check-out</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color fully-booked"></div>
                    <span>Fully Booked</span>
                </div>
            </div>
        </div>
        
        <div class="booking-form-section">
            <h3 style="margin-top: 0;">Complete Your Booking</h3>
            
            <?php if($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <?php if($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>
            
            <div class="selected-dates" id="selectedDates">
                <div class="date-range">
                    <div class="date-box">
                        <label>Check-in</label>
                        <span class="date-value" id="checkInDisplay">Not selected</span>
                    </div>
                    <i class="fas fa-arrow-right" style="color: #b8860b; margin: 0 10px;"></i>
                    <div class="date-box">
                        <label>Check-out</label>
                        <span class="date-value" id="checkOutDisplay">Not selected</span>
                    </div>
                </div>
                <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                    <button class="reset-btn" id="resetDates" type="button">
                        <i class="fas fa-redo-alt"></i> Reset Dates
                    </button>
                </div>
            </div>
            
            <form method="POST" action="" id="bookingForm">
                <input type="hidden" name="check_in" id="checkInInput" value="">
                <input type="hidden" name="check_out" id="checkOutInput" value="">
                <input type="hidden" name="bundle_id" id="bundleIdInput" value="1">
                
                <div class="time-select">
                    <div class="form-group">
                        <label for="check_in_time">Check-in Time</label>
                        <select id="check_in_time" name="check_in_time" class="form-control">
                            <option value="14:00">2:00 PM</option>
                            <option value="15:00">3:00 PM</option>
                            <option value="16:00">4:00 PM</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="check_out_time">Check-out Time</label>
                        <select id="check_out_time" name="check_out_time" class="form-control">
                            <option value="11:00">11:00 AM</option>
                            <option value="12:00">12:00 PM</option>
                            <option value="13:00">1:00 PM</option>
                        </select>
                    </div>
                </div>
                
                <!-- Bundle Selection -->
                <div class="bundle-section">
                    <h4>Choose Your Bundle</h4>
                    <div class="bundle-grid">
                        <?php foreach ($bundles as $id => $bundle): ?>
                        <div class="bundle-card <?php echo $id == 2 ? 'popular' : ''; ?> <?php echo $id == 1 ? 'selected' : ''; ?>" 
                             onclick="selectBundle(<?php echo $id; ?>)"
                             id="bundle-<?php echo $id; ?>">
                            <div class="bundle-header">
                                <div class="bundle-icon">
                                    <i class="fas <?php echo $bundle['icon']; ?>"></i>
                                </div>
                                <div class="bundle-name">
                                    <h5><?php echo $bundle['name']; ?></h5>
                                    <p><?php echo $bundle['description']; ?></p>
                                </div>
                                <div class="bundle-price">
                                    ₱<?php echo number_format(5000 * $bundle['price_multiplier']); ?>/night
                                </div>
                            </div>
                            <div class="bundle-features">
                                <ul>
                                    <?php foreach (array_slice($bundle['includes'], 0, 3) as $feature): ?>
                                    <li><?php echo $feature; ?></li>
                                    <?php endforeach; ?>
                                    <?php if (count($bundle['includes']) > 3): ?>
                                    <li><em>+<?php echo count($bundle['includes']) - 3; ?> more items</em></li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Manual Guest Input -->
                <div class="form-group">
                    <label for="guests">Number of Guests</label>
                    <div class="guest-input-group">
                        <button type="button" class="guest-btn minus" onclick="decrementGuests()">−</button>
                        <input type="number" id="guests" name="guests" class="form-control" 
                               value="1" min="1" max="100" step="1" required
                               onchange="updateGuests()" style="text-align: center;">
                        <button type="button" class="guest-btn plus" onclick="incrementGuests()">+</button>
                    </div>
                    <div class="guest-hint">
                        <i class="fas fa-info-circle"></i> Minimum 1 guest, maximum 100 guests
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="notes">Special Requests</label>
                    <textarea id="notes" name="notes" rows="3" class="form-control" 
                              placeholder="Any special requirements? (Dietary restrictions, accessibility needs, celebrations, etc.)"></textarea>
                </div>
                
                <!-- Live Price Preview -->
                <div class="price-breakdown" id="pricePreview" style="display: none;">
                    <div class="price-row">
                        <span>Base rate:</span>
                        <span>₱<span id="baseRatePreview">5,000</span>/night</span>
                    </div>
                    <div class="price-row">
                        <span>Bundle multiplier:</span>
                        <span id="bundleMultiplierPreview">1.0x</span>
                    </div>
                    <div class="price-row">
                        <span>Final rate:</span>
                        <span>₱<span id="finalRatePreview">5,000</span>/night</span>
                    </div>
                    <div class="price-row">
                        <span>Number of nights:</span>
                        <span id="nightsPreview">0</span>
                    </div>
                    <div class="price-row">
                        <span>Guests:</span>
                        <span id="guestsPreview">1</span>
                    </div>
                    <div class="price-row total">
                        <span>Total:</span>
                        <span>₱<span id="totalPricePreview">0</span></span>
                    </div>
                </div>
                
                <button type="submit" class="btn-primary" style="width: 100%;" id="submitBtn" disabled>
                    <i class="fas fa-calendar-check"></i> Complete Reservation
                </button>
            </form>
            
            <p style="text-align: center; margin-top: 1.5rem; margin-bottom: 0;">
                <a href="calendar.php" style="color: #b8860b; text-decoration: none;">
                    <i class="fas fa-arrow-left"></i> Back to Calendar
                </a>
            </p>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Bundle data from PHP
        const bundles = <?php echo json_encode($bundles); ?>;
        const baseRate = 5000;
        
        // Get all calendar days that are clickable
        const calendarDays = document.querySelectorAll('.calendar-day:not(.empty):not(.past):not(.fully-booked)');
        const checkInDisplay = document.getElementById('checkInDisplay');
        const checkOutDisplay = document.getElementById('checkOutDisplay');
        const checkInInput = document.getElementById('checkInInput');
        const checkOutInput = document.getElementById('checkOutInput');
        const bundleIdInput = document.getElementById('bundleIdInput');
        const guestsInput = document.getElementById('guests');
        const submitBtn = document.getElementById('submitBtn');
        const resetBtn = document.getElementById('resetDates');
        const pricePreview = document.getElementById('pricePreview');
        
        let checkInDate = null;
        let checkOutDate = null;
        let selectionPhase = 'checkin';
        let selectedBundleId = 1;
        
        // Format date for display
        function formatDate(dateString) {
            const options = { year: 'numeric', month: 'short', day: 'numeric' };
            return new Date(dateString).toLocaleDateString(undefined, options);
        }
        
        // Clear selection classes
        function clearSelectionClasses() {
            document.querySelectorAll('.calendar-day').forEach(day => {
                day.classList.remove('selected-checkin', 'selected-checkout', 'in-range');
            });
        }
        
        // Update UI based on selected dates
        function updateSelectionUI() {
            clearSelectionClasses();
            
            if (!checkInDate) return;
            
            const checkInElement = document.querySelector(`.calendar-day[data-date="${checkInDate}"]`);
            if (checkInElement) {
                checkInElement.classList.add('selected-checkin');
            }
            
            if (checkOutDate) {
                const checkOutElement = document.querySelector(`.calendar-day[data-date="${checkOutDate}"]`);
                if (checkOutElement) {
                    checkOutElement.classList.add('selected-checkout');
                }
                
                let currentDate = new Date(checkInDate);
                const endDate = new Date(checkOutDate);
                currentDate.setDate(currentDate.getDate() + 1);
                
                while (currentDate < endDate) {
                    const dateStr = currentDate.toISOString().split('T')[0];
                    const dayElement = document.querySelector(`.calendar-day[data-date="${dateStr}"]`);
                    if (dayElement && !dayElement.classList.contains('fully-booked')) {
                        dayElement.classList.add('in-range');
                    }
                    currentDate.setDate(currentDate.getDate() + 1);
                }
            }
            
            updatePricePreview();
        }
        
        // Calculate and update price preview
        function updatePricePreview() {
            if (!checkInDate || !checkOutDate) {
                pricePreview.style.display = 'none';
                return;
            }
            
            const nights = Math.ceil((new Date(checkOutDate) - new Date(checkInDate)) / (1000 * 60 * 60 * 24));
            const guests = parseInt(guestsInput.value) || 1;
            const bundle = bundles[selectedBundleId];
            const finalRate = baseRate * bundle.price_multiplier;
            const total = finalRate * guests * nights;
            
            document.getElementById('nightsPreview').textContent = nights;
            document.getElementById('guestsPreview').textContent = guests;
            document.getElementById('baseRatePreview').textContent = baseRate.toLocaleString();
            document.getElementById('bundleMultiplierPreview').textContent = bundle.price_multiplier + 'x';
            document.getElementById('finalRatePreview').textContent = finalRate.toLocaleString();
            document.getElementById('totalPricePreview').textContent = total.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            
            pricePreview.style.display = 'block';
        }
        
        // Handle calendar day clicks
        calendarDays.forEach(day => {
            day.addEventListener('click', function() {
                const date = this.dataset.date;
                const isAvailable = this.dataset.available === 'true';
                
                if (!isAvailable) {
                    alert('This date is fully booked. Please select another date.');
                    return;
                }
                
                if (selectionPhase === 'checkin' || !checkInDate) {
                    checkInDate = date;
                    checkOutDate = null;
                    checkInDisplay.textContent = formatDate(date);
                    checkOutDisplay.textContent = 'Not selected';
                    checkInInput.value = date;
                    checkOutInput.value = '';
                    selectionPhase = 'checkout';
                    submitBtn.disabled = true;
                } else if (selectionPhase === 'checkout') {
                    if (new Date(date) <= new Date(checkInDate)) {
                        alert('Check-out date must be after check-in date');
                        return;
                    }
                    
                    let currentDate = new Date(checkInDate);
                    const endDate = new Date(date);
                    let allAvailable = true;
                    let unavailableDate = '';
                    
                    while (currentDate <= endDate) {
                        const dateStr = currentDate.toISOString().split('T')[0];
                        const dayElement = document.querySelector(`.calendar-day[data-date="${dateStr}"]`);
                        if (dayElement && dayElement.dataset.available === 'false') {
                            allAvailable = false;
                            unavailableDate = formatDate(dateStr);
                            break;
                        }
                        currentDate.setDate(currentDate.getDate() + 1);
                    }
                    
                    if (allAvailable) {
                        checkOutDate = date;
                        checkOutDisplay.textContent = formatDate(date);
                        checkOutInput.value = date;
                        selectionPhase = 'complete';
                        submitBtn.disabled = false;
                    } else {
                        alert(`Sorry, ${unavailableDate} is fully booked. Please select different dates.`);
                    }
                }
                
                updateSelectionUI();
            });
        });
        
        // Reset selection
        resetBtn.addEventListener('click', function() {
            checkInDate = null;
            checkOutDate = null;
            checkInDisplay.textContent = 'Not selected';
            checkOutDisplay.textContent = 'Not selected';
            checkInInput.value = '';
            checkOutInput.value = '';
            selectionPhase = 'checkin';
            submitBtn.disabled = true;
            clearSelectionClasses();
            pricePreview.style.display = 'none';
        });
        
        // Validate form before submission
        document.getElementById('bookingForm').addEventListener('submit', function(e) {
            if (!checkInDate || !checkOutDate) {
                e.preventDefault();
                alert('Please select both check-in and check-out dates');
            }
            
            const guests = parseInt(guestsInput.value);
            if (guests < 1 || guests > 100) {
                e.preventDefault();
                alert('Number of guests must be between 1 and 100');
            }
        });
        
        // Listen for guest changes
        guestsInput.addEventListener('input', updatePricePreview);
        guestsInput.addEventListener('change', updatePricePreview);
        
        // Add event listeners for calendar days after they're created
        updateSelectionUI();
    });
    
    // Bundle selection function
    function selectBundle(bundleId) {
        // Remove selected class from all bundle cards
        document.querySelectorAll('.bundle-card').forEach(card => {
            card.classList.remove('selected');
        });
        
        // Add selected class to clicked card
        document.getElementById('bundle-' + bundleId).classList.add('selected');
        
        // Update hidden input
        document.getElementById('bundleIdInput').value = bundleId;
        
        // Trigger price update
        if (typeof updatePricePreview === 'function') {
            updatePricePreview();
        }
    }
    
    // Guest counter functions
    function incrementGuests() {
        const input = document.getElementById('guests');
        let value = parseInt(input.value) || 1;
        if (value < 100) {
            input.value = value + 1;
            updatePricePreview();
        }
    }
    
    function decrementGuests() {
        const input = document.getElementById('guests');
        let value = parseInt(input.value) || 1;
        if (value > 1) {
            input.value = value - 1;
            updatePricePreview();
        }
    }
    
    function updateGuests() {
        const input = document.getElementById('guests');
        let value = parseInt(input.value) || 1;
        if (value < 1) value = 1;
        if (value > 100) value = 100;
        input.value = value;
        updatePricePreview();
    }
    
    // Payment Modal Functions
    let selectedMethod = '';
    
    function selectPaymentMethod(method) {
        // Remove selected class from all cards
        document.querySelectorAll('.payment-method-card').forEach(card => {
            card.classList.remove('selected');
        });
        
        // Add selected class to clicked card
        event.currentTarget.classList.add('selected');
        
        // Hide all payment details
        document.getElementById('gcash_details')?.classList.remove('show');
        document.getElementById('bank_details')?.classList.remove('show');
        document.getElementById('card_details')?.classList.remove('show');
        
        // Show selected payment details
        if (method === 'gcash') {
            document.getElementById('gcash_details')?.classList.add('show');
        } else if (method === 'bank_transfer') {
            document.getElementById('bank_details')?.classList.add('show');
        } else if (method === 'card') {
            document.getElementById('card_details')?.classList.add('show');
        }
        
        // Set hidden input value
        document.getElementById('selectedPaymentMethod').value = method;
        selectedMethod = method;
        
        // Enable confirm button
        document.getElementById('confirmPaymentBtn').disabled = false;
    }
    
    function closePaymentModal() {
        document.getElementById('paymentModal').style.display = 'none';
        // Redirect to calendar or dashboard after closing
        window.location.href = 'calendar.php';
    }
    
    // Close modal if clicked outside
    window.onclick = function(event) {
        const modal = document.getElementById('paymentModal');
        if (event.target == modal) {
            closePaymentModal();
        }
    }
    </script>

    <?php include 'includes/footer.php'; ?>
</body>
</html>