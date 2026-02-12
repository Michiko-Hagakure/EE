<?php
// PHPMailer - Standalone version (no Composer required)
// Download PHPMailer from: https://github.com/PHPMailer/PHPMailer/archive/refs/heads/master.zip
// Extract and place the 'src' folder as 'PHPMailer' in the same directory as this file

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// IMPORTANT: Update this path if you placed the PHPMailer folder somewhere else
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

function sendOTPEmail($to_email, $otp) {
    $mail = new PHPMailer(true);

    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'lgu1.infrastructureutilities@gmail.com'; // Your Gmail
        $mail->Password   = 'kpyv rwvp tmxw zvoq'; // Gmail App Password (16 characters)
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->CharSet    = 'UTF-8';

        // Disable SSL verification (for local testing only)
        $mail->SMTPOptions = array(
            'ssl' => array(
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            )
        );

        // Recipients
        $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Barangay Capri Authentication');
        $mail->addAddress($to_email);

        // Content
        $mail->isHTML(true);
        $mail->Subject = 'Login Verification Code';
        
        // Load email template
        ob_start();
        include 'email-template.php';
        $email_body = ob_get_clean();
        
        $mail->Body = $email_body;
        $mail->AltBody = "Hello, your One-Time Password (OTP) for login is: $otp. This code will expire in 2 minutes.";

        $mail->send();
        error_log("OTP email sent successfully to: $to_email");
        return true;
    } catch (Exception $e) {
        error_log("Email sending failed: {$mail->ErrorInfo}");
        return false;
    }
}
?>