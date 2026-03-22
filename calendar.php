<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

// Get current user (this will be null if not logged in)
$current_user = getCurrentUser();
$role = $current_user ? ($current_user['role'] ?? 'guest') : 'guest';

// Get month and year from URL or use current
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('m');
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

// Validate month and year
if ($month < 1 || $month > 12) $month = (int)date('m');
if ($year < 2020 || $year > 2030) $year = (int)date('Y');

// Calculate previous and next month
$prev_month = $month == 1 ? 12 : $month - 1;
$prev_year = $month == 1 ? $year - 1 : $year;
$next_month = $month == 12 ? 1 : $month + 1;
$next_year = $month == 12 ? $year + 1 : $year;

// Pass user to header
$user = $current_user;
?>
<?php include 'includes/header.php'; ?>

<div class="calendar-container">
    <div class="calendar-sidebar">
        <div class="mini-calendar">
            <h3><?php echo date('F Y', strtotime("$year-$month-01")); ?></h3>
            <div class="mini-calendar-grid">
                <span>SU</span><span>MO</span><span>TU</span><span>WE</span><span>TH</span><span>FR</span><span>SA</span>
                <?php
                // Get first day of month
                $first_day = mktime(0,0,0,$month,1,$year);
                $days_in_month = cal_days_in_month(CAL_GREGORIAN, $month, $year);
                $starting_weekday = date('w', $first_day);
                
                // Add empty cells for days before month starts
                for($i = 0; $i < $starting_weekday; $i++) {
                    echo '<span class="empty-day"></span>';
                }
                
                // Add days of the month
                for($day = 1; $day <= $days_in_month; $day++) {
                    $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                    $today_class = ($date == date('Y-m-d')) ? 'today' : '';
                    echo "<span class='$today_class'>$day</span>";
                }
                ?>
            </div>
        </div>
        
        <div class="calendar-filters">
            <h3>My Calendars</h3>
            <ul>
                <li><label><input type="checkbox" checked> Calendar</label></li>
                <li><label><input type="checkbox" checked> Birthdays</label></li>
                <li><label><input type="checkbox" checked> School</label></li>
            </ul>
        </div>
        
        <div class="today-section">
            <h3>Today</h3>
            <p class="today-date"><?php echo date('F j, Y'); ?></p>
        </div>
    </div>

    <div class="calendar-main">
        <div class="calendar-header">
            <div class="month-navigation">
                <a href="?month=<?php echo $prev_month; ?>&year=<?php echo $prev_year; ?>" class="nav-btn">&lt;</a>
                <h2><?php echo date('F Y', strtotime("$year-$month-01")); ?></h2>
                <a href="?month=<?php echo $next_month; ?>&year=<?php echo $next_year; ?>" class="nav-btn">&gt;</a>
            </div>
            
            <?php if($current_user): ?>
            <a href="reservation.php" class="btn-primary">Make Reservation</a>
            <?php else: ?>
            <a href="login.php" class="btn-primary">Login to Book</a>
            <?php endif; ?>
        </div>

        <div class="calendar-weekdays">
            <div>Sunday</div><div>Monday</div><div>Tuesday</div><div>Wednesday</div>
            <div>Thursday</div><div>Friday</div><div>Saturday</div>
        </div>

        <div class="calendar-grid" id="calendar-grid" 
             data-month="<?php echo $month; ?>" 
             data-year="<?php echo $year; ?>"
             data-role="<?php echo $role; ?>">
            <?php
            // Generate calendar days
            $first_day = mktime(0,0,0,$month,1,$year);
            $days_in_month = cal_days_in_month(CAL_GREGORIAN, $month, $year);
            $starting_weekday = date('w', $first_day);
            
            // Get reservations for this month
            try {
                $stmt = $pdo->prepare("SELECT r.*, u.username, u.full_name 
                                       FROM reservations r 
                                       JOIN users u ON r.user_id = u.id 
                                       WHERE MONTH(r.reservation_date) = ? 
                                       AND YEAR(r.reservation_date) = ?
                                       ORDER BY r.reservation_date, r.start_time");
                $stmt->execute([$month, $year]);
                $reservations = $stmt->fetchAll();
            } catch (Exception $e) {
                $reservations = [];
                error_log("Error fetching reservations: " . $e->getMessage());
            }
            
            // Organize reservations by date
            $reservations_by_date = [];
            foreach($reservations as $res) {
                $date = $res['reservation_date'];
                if(!isset($reservations_by_date[$date])) {
                    $reservations_by_date[$date] = [];
                }
                $reservations_by_date[$date][] = $res;
            }
            
            // Generate empty cells for days before month starts
            for($i = 0; $i < $starting_weekday; $i++) {
                echo '<div class="calendar-day empty"></div>';
            }
            
            // Generate days of the month
            for($day = 1; $day <= $days_in_month; $day++) {
                $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
                $has_reservations = isset($reservations_by_date[$date]);
                $day_class = 'calendar-day';
                
                if($has_reservations) {
                    $day_class .= ' has-reservations';
                    
                    // Define max slots per day (you can adjust this)
                    $total_slots = 8; // Example: 8 slots per day
                    $booked_slots = count($reservations_by_date[$date]);
                    
                    // Check if fully booked (for customer view)
                    if($role == 'customer' && $booked_slots >= $total_slots) {
                        $day_class .= ' fully-booked';
                    }
                }
                
                // Add today class
                if($date == date('Y-m-d')) {
                    $day_class .= ' today';
                }
                
                echo '<div class="' . $day_class . '" data-date="' . $date . '">';
                echo '<div class="day-number">' . $day . '</div>';
                
                if($has_reservations) {
                    echo '<div class="day-reservations">';
                    
                    if($role == 'customer') {
                        // Customer view - show as red indicators for taken slots
                        foreach($reservations_by_date[$date] as $res) {
                            $status_class = strtolower($res['status']);
                            if($status_class == 'confirmed' || $status_class == 'pending') {
                                echo '<div class="reservation-indicator ' . $status_class . '" title="Booked"></div>';
                            }
                        }
                        
                        // Show count if multiple bookings
                        $booked_count = count($reservations_by_date[$date]);
                        if($booked_count > 0) {
                            echo '<span class="booking-count">' . $booked_count . ' booking' . ($booked_count > 1 ? 's' : '') . '</span>';
                        }
                    } else {
                        // Staff/Manager view - show details
                        foreach($reservations_by_date[$date] as $res) {
                            $status_class = strtolower($res['status']);
                            echo '<div class="reservation-item ' . $status_class . '" data-id="' . $res['id'] . '">';
                            echo '<span class="time">' . substr($res['start_time'], 0, 5) . '</span>';
                            echo '<span class="customer">' . htmlspecialchars($res['full_name'] ?: $res['username']) . '</span>';
                            echo '<span class="status">' . $res['status'] . '</span>';
                            echo '</div>';
                        }
                    }
                    
                    echo '</div>';
                } else {
                    // No reservations - show available for customers
                    if($role == 'customer' && $current_user) {
                        echo '<div class="available-indicator">Available</div>';
                    }
                }
                
                echo '</div>';
            }
            
            // Fill remaining cells if needed
            $total_cells = $starting_weekday + $days_in_month;
            $remaining_cells = 42 - $total_cells; // 42 is 6 rows * 7 days
            if($remaining_cells > 0 && $remaining_cells < 7) {
                for($i = 0; $i < $remaining_cells; $i++) {
                    echo '<div class="calendar-day empty"></div>';
                }
            }
            ?>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
<script src="assets/js/calendar.js"></script>