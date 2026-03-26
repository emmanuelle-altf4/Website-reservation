<?php
/**
 * OTP Helper Functions
 */

// Function to generate random 6-digit OTP
function generateOTP() {
    return str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

// Function to send OTP via email
function sendOTPEmail($email, $otp_code) {
    require_once 'vendor/autoload.php';
    
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com'; // Your SMTP server
        $mail->SMTPAuth   = true;
        $mail->Username   = 'learningmanagement576@gmail.com'; // Your email
        $mail->Password   = 'ahkv dpsl urcn lbmr'; // Your app password
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        
        // Recipients
        $mail->setFrom('noreply@villanuevaresort.com', 'Villanueva Resort');
        $mail->addAddress($email);
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = 'Email Verification - Villanueva Resort';
        $mail->Body    = "
        <html>
        <body>
            <h2>Email Verification</h2>
            <p>Your OTP code is: <strong>{$otp_code}</strong></p>
            <p>This code will expire in 10 minutes.</p>
        </body>
        </html>
        ";
        
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Mailer Error: " . $mail->ErrorInfo);
        return false;
    }
}

// Function to save OTP to database
function saveOTP($pdo, $email, $otp_code) {
    // Delete any existing unverified OTP for this email
    $stmt = $pdo->prepare("DELETE FROM otp_verifications WHERE email = ? AND is_verified = 0");
    $stmt->execute([$email]);
    
    // Set expiration time (10 minutes from now)
    $expires_at = date('Y-m-d H:i:s', strtotime('+10 minutes'));
    
    // Save new OTP
    $stmt = $pdo->prepare("INSERT INTO otp_verifications (email, otp_code, expires_at) VALUES (?, ?, ?)");
    return $stmt->execute([$email, $otp_code, $expires_at]);
}

// Function to verify OTP
function verifyOTP($pdo, $email, $otp_code) {
    $stmt = $pdo->prepare("SELECT * FROM otp_verifications WHERE email = ? AND otp_code = ? AND is_verified = 0 AND expires_at > NOW()");
    $stmt->execute([$email, $otp_code]);
    $otp_data = $stmt->fetch();
    
    if ($otp_data) {
        // Mark as verified
        $stmt = $pdo->prepare("UPDATE otp_verifications SET is_verified = 1 WHERE id = ?");
        $stmt->execute([$otp_data['id']]);
        return true;
    }
    
    return false;
}

// Function to check if email is verified
function isEmailVerified($pdo, $email) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM otp_verifications WHERE email = ? AND is_verified = 1");
    $stmt->execute([$email]);
    return $stmt->fetchColumn() > 0;
}

// Function to cleanup expired OTPs
function cleanupExpiredOTP($pdo) {
    $stmt = $pdo->prepare("DELETE FROM otp_verifications WHERE expires_at <= NOW() AND is_verified = 0");
    return $stmt->execute();
}
?>