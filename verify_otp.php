<?php
// verify_otp.php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/otp_helper.php';

session_start();

// Clean up expired OTPs
cleanupExpiredOTP($pdo);

// Check if we have registration data in session
if (!isset($_SESSION['temp_registration'])) {
    header('Location: register.php');
    exit;
}

$temp_data = $_SESSION['temp_registration'];
$email = $temp_data['email'];
$error = '';
$success = '';
$resend_success = '';

// Handle OTP verification
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['verify'])) {
        $otp_code = $_POST['otp_code'] ?? '';
        
        if (empty($otp_code)) {
            $error = 'Please enter the OTP code';
        } elseif (verifyOTP($pdo, $email, $otp_code)) {
            // OTP verified, create the user account
            $hashed_password = password_hash($temp_data['password'], PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (username, email, password, full_name, phone, role) 
                                   VALUES (?, ?, ?, ?, ?, 'customer')");
            
            if ($stmt->execute([
                $temp_data['username'],
                $temp_data['email'],
                $hashed_password,
                $temp_data['full_name'],
                $temp_data['phone']
            ])) {
                // Clear temp session data
                unset($_SESSION['temp_registration']);
                
                $success = 'Registration successful! You can now login.';
                // Redirect after 3 seconds
                header("refresh:3;url=login.php");
            } else {
                $error = 'Registration failed. Please try again.';
            }
        } else {
            $error = 'Invalid or expired OTP code. Please try again.';
        }
    } elseif (isset($_POST['resend'])) {
        // Resend OTP
        $otp_code = generateOTP();
        
        if (saveOTP($pdo, $email, $otp_code) && sendOTPEmail($email, $otp_code)) {
            $resend_success = 'A new OTP has been sent to your email address.';
        } else {
            $error = 'Failed to send OTP. Please try again.';
        }
    }
}

// Get remaining time for OTP
$stmt = $pdo->prepare("SELECT expires_at FROM otp_verifications WHERE email = ? AND is_verified = 0 AND expires_at > NOW() ORDER BY created_at DESC LIMIT 1");
$stmt->execute([$email]);
$otp_info = $stmt->fetch();
$expires_at = $otp_info ? strtotime($otp_info['expires_at']) : 0;
?>
<?php include 'includes/header.php'; ?>

<div class="auth-container">
    <h2>Verify Your Email</h2>
    <p class="auth-subtitle">Please enter the OTP sent to <strong><?php echo htmlspecialchars($email); ?></strong></p>
    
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
        <div class="text-center">
            <p>Redirecting to login page...</p>
            <a href="login.php" class="btn-primary">Click here if not redirected</a>
        </div>
    <?php else: ?>
        <?php if($resend_success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($resend_success); ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="" class="auth-form">
            <div class="form-group">
                <label for="otp_code">
                    <i class="fas fa-key"></i>
                    OTP Code *
                </label>
                <input type="text" id="otp_code" name="otp_code" required 
                       placeholder="Enter 6-digit OTP code" maxlength="6" pattern="[0-9]{6}">
                <small class="form-text">We've sent a 6-digit code to your email. Please check your inbox or spam folder.</small>
            </div>
            
            <?php if($expires_at > 0): ?>
                <div class="timer-info">
                    <i class="fas fa-hourglass-half"></i>
                    Code expires in: <span id="countdown-timer"></span>
                </div>
            <?php endif; ?>
            
            <button type="submit" name="verify" class="btn-primary btn-block">Verify Email</button>
        </form>
        
        <div class="auth-footer">
            <p>Didn't receive the code? <button type="button" onclick="resendOTP()" class="link-button">Resend OTP</button></p>
            <p><a href="register.php">← Back to Registration</a></p>
        </div>
        
        <form method="POST" action="" id="resendForm" style="display: none;">
            <input type="hidden" name="resend" value="1">
        </form>
    <?php endif; ?>
</div>

<style>
.link-button {
    background: none;
    border: none;
    color: #3498db;
    cursor: pointer;
    font-size: inherit;
    text-decoration: underline;
    padding: 0;
}
.link-button:hover {
    color: #2980b9;
}
.timer-info {
    text-align: center;
    margin: 15px 0;
    padding: 10px;
    background: #f8f9fa;
    border-radius: 5px;
    color: #666;
}
.timer-info i {
    margin-right: 5px;
}
#countdown-timer {
    font-weight: bold;
    color: #e74c3c;
}
.text-center {
    text-align: center;
    margin-top: 20px;
}
.form-text {
    display: block;
    margin-top: 5px;
    font-size: 12px;
    color: #666;
}
</style>

<script>
function resendOTP() {
    if (confirm('Resend OTP verification code to <?php echo htmlspecialchars($email); ?>?')) {
        document.getElementById('resendForm').submit();
    }
}

<?php if($expires_at > 0): ?>
// Countdown timer
function updateCountdown() {
    const expiresAt = <?php echo $expires_at * 1000; ?>; // Convert to milliseconds
    const now = new Date().getTime();
    const distance = expiresAt - now;
    
    if (distance < 0) {
        document.getElementById('countdown-timer').innerHTML = 'Expired';
        document.querySelector('button[name="verify"]').disabled = true;
        document.querySelector('button[name="verify"]').style.opacity = '0.5';
        return;
    }
    
    const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
    const seconds = Math.floor((distance % (1000 * 60)) / 1000);
    
    document.getElementById('countdown-timer').innerHTML = minutes + 'm ' + seconds + 's';
    
    setTimeout(updateCountdown, 1000);
}

updateCountdown();
<?php endif; ?>
</script>

<?php include 'includes/footer.php'; ?>