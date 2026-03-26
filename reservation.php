<?php
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/otp_helper.php';
if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

// Clean up expired OTPs
cleanupExpiredOTP($pdo);

session_start();
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $full_name = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    
    // Validate inputs
    if (empty($username) || empty($email) || empty($password)) {
        $error = 'Please fill in all required fields';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters';
    } else {
        // Check if username or email exists
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        $count = $stmt->fetchColumn();
        
        if ($count > 0) {
            $error = 'Username or email already exists';
        } else {
            // Generate OTP
            $otp_code = generateOTP();
            
            // Save OTP to database
            if (saveOTP($pdo, $email, $otp_code)) {
                // Send OTP via email
                if (sendOTPEmail($email, $otp_code)) {
                    // Store registration data in session temporarily
                    $_SESSION['temp_registration'] = [
                        'username' => $username,
                        'email' => $email,
                        'password' => $password,
                        'full_name' => $full_name,
                        'phone' => $phone
                    ];
                    
                    // Redirect to OTP verification page
                    header('Location: verify_otp.php');
                    exit;
                } else {
                    $error = 'Failed to send verification email. Please try again.';
                    // Optional: Log the error for debugging
                    error_log("Failed to send OTP to: $email");
                }
            } else {
                $error = 'Failed to generate verification code. Please try again.';
            }
        }
    }
}
?>
<?php include 'includes/header.php'; ?>

<div class="auth-container">
    <h2>Create Account</h2>
    <p class="auth-subtitle">Join Villanueva Resort</p>
    
    <?php if($error): ?>
        <div class="alert alert-error">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>
    
    <form method="POST" action=".php" class="auth-form">
        <div class="form-group">
            <label for="username">
                <i class="fas fa-user"></i>
                Username *
            </label>
            <input type="text" id="username" name="username" required 
                   placeholder="Choose a username" value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
        </div>
        
        <div class="form-group">
            <label for="email">
                <i class="fas fa-envelope"></i>
                Email *
            </label>
            <input type="email" id="email" name="email" required 
                   placeholder="Enter your email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
            <small class="form-text">We'll send a verification code to this email</small>
        </div>
        
        <div class="form-group">
            <label for="full_name">
                <i class="fas fa-id-card"></i>
                Full Name
            </label>
            <input type="text" id="full_name" name="full_name" 
                   placeholder="Enter your full name" value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
        </div>
        
        <div class="form-group">
            <label for="phone">
                <i class="fas fa-phone"></i>
                Phone Number
            </label>
            <input type="tel" id="phone" name="phone" 
                   placeholder="Enter your phone number" value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
        </div>
        
        <div class="form-group">
            <label for="password">
                <i class="fas fa-lock"></i>
                Password *
            </label>
            <input type="password" id="password" name="password" required 
                   placeholder="Minimum 6 characters">
        </div>
        
        <div class="form-group">
            <label for="confirm_password">
                <i class="fas fa-lock"></i>
                Confirm Password *
            </label>
            <input type="password" id="confirm_password" name="confirm_password" required 
                   placeholder="Re-enter your password">
        </div>
        
        <div class="form-group terms">
            <label>
                <input type="checkbox" name="terms" required> 
                I agree to the <a href="terms.php">Terms and Conditions</a>
            </label>
        </div>
        
        <button type="submit" class="btn-primary btn-block">Register & Verify Email</button>
    </form>
    
    <div class="auth-footer">
        <p>Already have an account? <a href="login.php">Sign in</a></p>
    </div>
</div>

<style>
.form-text {
    display: block;
    margin-top: 5px;
    font-size: 12px;
    color: #666;
}
</style>

<?php include 'includes/footer.php'; ?>