<?php
require_once '../config/database.php';

header('Content-Type: application/json');

$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

try {
    $stmt = $pdo->prepare("SELECT r.*, u.username, u.full_name 
                           FROM reservations r 
                           JOIN users u ON r.user_id = u.id 
                           WHERE MONTH(r.reservation_date) = ? 
                           AND YEAR(r.reservation_date) = ?");
    $stmt->execute([$month, $year]);
    $reservations = $stmt->fetchAll();
    
    echo json_encode([
        'success' => true,
        'data' => $reservations
    ]);
} catch(Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>