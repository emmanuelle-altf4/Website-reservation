<?php
require_once 'config/database.php';
require_once 'includes/auth.php';

// Debug - check session status
error_log("Login page accessed - Session user_id: " . (isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 'not set'));

// If already logged in, show message instead of auto-redirect
if (isLoggedIn()) {
    $user = getCurrentUser();
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Already Logged In</title>
        <style>
            body { font-family: Arial; padding: 50px; text-align: center; }
            .box { background: #f8f9fa; padding: 30px; border-radius: 10px; max-width: 500px; margin: 0 auto; }
            h2 { color: #e74c3c; }
            a { color: #b8860b; text-decoration: none; }
        </style>
    </head>
    <body>
        <div class="box">
            <h2>⚠️ You are already logged in!</h2>
            <p>Welcome, <?php echo htmlspecialchars($user['full_name'] ?: $user['username']); ?>!</p>
            <p>You are already logged in as <strong><?php echo $user['role']; ?></strong>.</p>
            <p><a href="index.php">Go to Homepage</a> | <a href="logout.php">Logout</a></p>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        $error = 'Please enter username and password';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();
        
        if ($user && verifyPassword($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            error_log("Login successful for user: " . $user['username']);
            
            // Redirect based on role
            if ($user['role'] == 'manager') {
                header('Location: admin/dashboard.php');
            } elseif ($user['role'] == 'staff') {
                header('Location: staff/view_reservation.php');
            } else {
                header('Location: index.php');
            }
            exit;
        } else {
            $error = 'Invalid username or password';
            error_log("Login failed for username: " . $username);
        }
    }
}

// Get base path
$base_path = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
if ($base_path == '/' || $base_path == '\\') {
    $base_path = '';
}

// Set user to null for header
$user = null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Villanueva Resort</title>
    <link rel="stylesheet" href="<?php echo $base_path; ?>/assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Debug styles */
        .debug-info {
            background: #e74c3c;
            color: white;
            padding: 15px;
            margin: 20px auto;
            max-width: 400px;
            border-radius: 8px;
            text-align: center;
            font-family: monospace;
        }
        .debug-info a {
            color: white;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <!-- Simple header for login page -->
    <header class="main-header" style="position: relative;">
        <div class="header-container">
            <div class="logo">
                <a href="<?php echo $base_path; ?>/index.php">
                    <h1>VILLANUEVA<span>RESORT</span></h1>
                </a>
            </div>
            <div class="user-menu">
                <a href="<?php echo $base_path; ?>/index.php" class="btn-login">← Back to Home</a>
                <a href="<?php echo $base_path; ?>/register.php" class="btn-register">Register</a>
            </div>
        </div>
    </header>
    
    <main>
        <!--  TESTING TO-->
        <div class="debug-info">
            <strong>TESTING LANG </strong><br>
             session  <?php echo session_status() === PHP_SESSION_ACTIVE ? 'Yes' : 'No'; ?><br>
             Session id ng user = <?php echo isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 'Not set'; ?><br>
            <a href="logout.php">Force Logout</a> | <a href="clear_session.php">Clear Session</a>
        </div>
        
        <div class="auth-container">
            <h2>Welcome Back</h2>
            <p class="auth-subtitle">Sign in to your account</p>
            
            <?php if($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="" class="auth-form">
                <div class="form-group">
                    <label for="username">
                        <i class="fas fa-user"></i>
                        Username or Email
                    </label>
                    <input type="text" id="username" name="username" required 
                           placeholder="Enter your username or email"
                           value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label for="password">
                        <i class="fas fa-lock"></i>
                        Password
                    </label>
                    <input type="password" id="password" name="password" required 
                           placeholder="Enter your password">
                </div>
                
                <div class="form-options">
                    <label class="remember-me">
                        <input type="checkbox" name="remember"> Remember me
                    </label>
                    <a href="<?php echo $base_path; ?>/forgot-password.php" class="forgot-password">Forgot Password?</a>
                </div>
                
                <button type="submit" class="btn-primary btn-block">Sign In</button>
            </form>
            
            <div class="auth-footer">
                <p>Don't have an account? <a href="<?php echo $base_path; ?>/register.php">Register here</a></p>
            </div>
        </div>
    </main>
    
    <script>
    // Log when page loads
    console.log('Login page loaded');
    </script>
</body>
</html>