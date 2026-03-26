<?php
// test_email.php
require_once 'vendor/autoload.php';

$mail = new PHPMailer\PHPMailer\PHPMailer(true);

try {
    // Server settings
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'learningmanagement576@gmail.com';
    $mail->Password   = 'ahkv dpsl urcn lbmr';
    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;
    
    // Recipients
    $mail->setFrom('noreply@villanuevaresort.com', 'Villanueva Resort');
    $mail->addAddress('learningmanagement576@gmail.com'); // Replace with your email
    
    // Content
    $mail->isHTML(true);
    $mail->Subject = 'Test Email from Villanueva Resort';
    $mail->Body    = 'This is a test email to verify SMTP configuration.';
    
    $mail->send();
    echo 'Message has been sent successfully!';
} catch (Exception $e) {
    echo "Message could not be sent. Mailer Error: {$mail->ErrorInfo}";
}
?>