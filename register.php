<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $full_name = $_POST['full_name'] ?? '';
    $phone = $_POST['phone'] ?? '';
    
    // Validate inputs
    if (empty($username) || empty($email) || empty($password)) {
        $error = 'Please fill in all required fields';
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
            // Insert new user
            $hashed_password = hashPassword($password);
            $stmt = $pdo->prepare("INSERT INTO users (username, email, password, full_name, phone, role) 
                                   VALUES (?, ?, ?, ?, ?, 'customer')");
            
            if ($stmt->execute([$username, $email, $hashed_password, $full_name, $phone])) {
                $success = 'Registration successful! You can now login.';
            } else {
                $error = 'Registration failed. Please try again.';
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
    
    <?php if($success): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?php echo htmlspecialchars($success); ?>
        </div>
    <?php endif; ?>
    
    <form method="POST" action="" class="auth-form">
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
        
        <button type="submit" class="btn-primary btn-block">Register</button>
    </form>
    
    <div class="auth-footer">
        <p>Already have an account? <a href="login.php">Sign in</a></p>
    </div>
</div>

<?php include 'includes/footer.php'; ?>