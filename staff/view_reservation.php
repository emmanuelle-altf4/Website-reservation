<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

redirectIfNotStaff();

$reservation_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Fetch reservation details
$stmt = $pdo->prepare("SELECT r.*, u.username, u.full_name, u.email, u.phone 
                       FROM reservations r 
                       JOIN users u ON r.user_id = u.id 
                       WHERE r.id = ?");
$stmt->execute([$reservation_id]);
$reservation = $stmt->fetch();

if (!$reservation) {
    header('Location: dashboard.php?error=Reservation not found');
    exit;
}

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $new_status = $_POST['status'];
    $stmt = $pdo->prepare("UPDATE reservations SET status = ? WHERE id = ?");
    if ($stmt->execute([$new_status, $reservation_id])) {
        header("Location: view_reservation.php?id=$reservation_id&success=Status updated");
        exit;
    }
}

$base_path = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$root_path = str_replace('/staff', '', $base_path);
?>
<!DOCTYPE html>
<html>
<head>
    <title>View Reservation - Villanueva Resort</title>
    <link rel="stylesheet" href="<?php echo $root_path; ?>/assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .detail-container {
            max-width: 800px;
            margin: 2rem auto;
            padding: 2rem;
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        .detail-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }
        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-size: 0.9rem;
        }
        .detail-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
        }
        .detail-item {
            margin-bottom: 1rem;
        }
        .detail-label {
            font-size: 0.85rem;
            color: #666;
            margin-bottom: 0.25rem;
        }
        .detail-value {
            font-size: 1.1rem;
            color: #2c3e50;
            font-weight: 500;
        }
        .notes-box {
            grid-column: span 2;
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 8px;
            margin-top: 1rem;
        }
        .action-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="detail-container">
        <div class="detail-header">
            <h2>Reservation #<?php echo $reservation['id']; ?></h2>
            <span class="status-badge status-<?php echo $reservation['status']; ?>">
                <?php echo ucfirst($reservation['status']); ?>
            </span>
        </div>
        
        <div class="detail-grid">
            <div class="detail-item">
                <div class="detail-label">Customer Name</div>
                <div class="detail-value"><?php echo htmlspecialchars($reservation['full_name'] ?: $reservation['username']); ?></div>
            </div>
            
            <div class="detail-item">
                <div class="detail-label">Email</div>
                <div class="detail-value"><?php echo htmlspecialchars($reservation['email']); ?></div>
            </div>
            
            <div class="detail-item">
                <div class="detail-label">Phone</div>
                <div class="detail-value"><?php echo htmlspecialchars($reservation['phone'] ?: 'N/A'); ?></div>
            </div>
            
            <div class="detail-item">
                <div class="detail-label">Number of Guests</div>
                <div class="detail-value"><?php echo $reservation['guests']; ?></div>
            </div>
            
            <div class="detail-item">
                <div class="detail-label">Check-in Date</div>
                <div class="detail-value"><?php echo date('F j, Y', strtotime($reservation['reservation_date'])); ?></div>
            </div>
            
            <div class="detail-item">
                <div class="detail-label">Time</div>
                <div class="detail-value"><?php echo date('h:i A', strtotime($reservation['start_time'])); ?> - <?php echo date('h:i A', strtotime($reservation['end_time'])); ?></div>
            </div>
            
            <div class="detail-item">
                <div class="detail-label">Booked On</div>
                <div class="detail-value"><?php echo date('F j, Y \a\t h:i A', strtotime($reservation['created_at'])); ?></div>
            </div>
            
            <div class="detail-item">
                <div class="detail-label">Last Updated</div>
                <div class="detail-value"><?php echo date('F j, Y \a\t h:i A', strtotime($reservation['created_at'])); ?></div>
            </div>
            
            <?php if ($reservation['notes']): ?>
            <div class="notes-box">
                <div class="detail-label">Special Requests</div>
                <div class="detail-value"><?php echo nl2br(htmlspecialchars($reservation['notes'])); ?></div>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="action-buttons">
            <a href="dashboard.php" class="btn-primary">Back to Dashboard</a>
            <a href="edit_reservation.php?id=<?php echo $reservation['id']; ?>" class="btn-primary" style="background: #f39c12;">Edit</a>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>