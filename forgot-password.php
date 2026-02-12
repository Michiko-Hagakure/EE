<?php
// Include the database connection file
include 'db.php';

// Include PHPMailer classes
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// IMPORTANT: Update this path if you placed the PHPMailer folder somewhere else
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

$message = '';
$message_type = ''; // 'success' or 'error'

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = htmlspecialchars($_POST['email']);

    if (empty($email)) {
        $message = "Please enter your email address.";
        $message_type = 'error';
    } else {
        // Check if the email exists in the database
        $stmt = $conn->prepare("SELECT user_id, first_name, middle_name, last_name FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $userId = $user['user_id'];
            $full_name = trim($user['first_name'] . ' ' . $user['middle_name'] . ' ' . $user['last_name']);

            // Generate a unique token for password reset
            $token = bin2hex(random_bytes(32));
            $token_expiry = date('Y-m-d H:i:s', strtotime('+1 hour')); // Token valid for 1 hour

            // Store the token and its expiry in the database
            $sql_update = "UPDATE users SET password_token = ?, token_expiry = ? WHERE user_id = ?";
            $stmt_update = $conn->prepare($sql_update);
            $stmt_update->bind_param("ssi", $token, $token_expiry, $userId);
            
            if ($stmt_update->execute()) {
                // Send password reset email
                $mail = new PHPMailer(true);
                try {
                    // Server settings
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com'; // Your SMTP host
                    $mail->SMTPAuth   = true;
                    // ⭐⭐⭐ IMPORTANT: Replace with your Gmail and App Password ⭐⭐⭐
                    $mail->Username   = 'lgu1.infrastructureutilities@gmail.com';
                            $mail->Password   = 'kpyv rwvp tmxw zvoq';
                            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                            $mail->Port       = 587;
                            $mail->setFrom('no-reply@yourwebsite.com', 'LGU 1 Barangay Capri Admin');
                    $mail->addAddress($email, $full_name);

                    // Content
                    $mail->isHTML(true);
                    $mail->Subject = 'Password Reset Request for LGU Infrastructure System';
                    $resetLink = "http://energy.local-government-unit-1-ph.com/reset-password.php?token=" . $token;
                    $mail->Body    = "
                        <html>
                        <head>
                            <title>Password Reset Request</title>
                        </head>
                        <body>
                            <p>Hi " . htmlspecialchars($full_name) . ",</p>
                            <p>We received a request to reset the password for your account.</p>
                            <p>To reset your password, please click the link below:</p>
                            <p><a href='{$resetLink}'>Reset Your Password</a></p>
                            <p>This link is valid for 1 hour. If you did not request a password reset, please ignore this email.</p>
                            <br>
                            <p>Thank you,</p>
                            <p>LGU Administration</p>
                        </body>
                        </html>
                    ";

                    $mail->send();
                    $message = "A password reset link has been sent to your email address. Please check your inbox (and spam folder).";
                    $message_type = 'success';
                } catch (Exception $e) {
                    $message = "Message could not be sent. Mailer Error: {$mail->ErrorInfo}. Please try again later or contact support.";
                    $message_type = 'error';
                    error_log("Mailer Error (Forgot Password): " . $mail->ErrorInfo);
                }
            } else {
                $message = "Failed to generate reset token. Please try again.";
                $message_type = 'error';
                error_log("Forgot Password: Failed to update token for user_id: " . $userId . " Error: " . $stmt_update->error);
            }
            $stmt_update->close();
        } else {
            $message = "No account found with that email address.";
            $message_type = 'error';
        }
        $stmt->close();
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recovery| EE&CM</title>
    <link rel="icon" type="image/jpeg" href="logo.jpg" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&family=Inter:wght@400;500;600;700&family=Merriweather:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    
    <style>
        body, html {
            height: 100%;
            margin: 0;
            font-family: 'Inter', sans-serif;
            overflow: hidden; /* Tinanggal ang scrollbar gaya ng request mo */
        }

        /* Top Official Banner mula sa login.php */
        .top-official-banner {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 40px;
            background: linear-gradient(to right, #337b26, #d8f687);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .banner-content {
            font-family: 'Merriweather', serif;
            font-size: 1rem;
            font-weight: 700;
            color: #14450e;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .main-wrapper {
            position: relative;
            height: 100vh;
            width: 100vw;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: #00473e;
            padding-top: 40px;
        }

        .media-background {
            position: absolute;
            top: 0; left: 0; width: 100%; height: 100%;
            z-index: 1;
            filter: brightness(0.7) blur(10px); 
            transform: scale(1.1);
        }

        .media-background img {
            width: 100%; height: 100%;
            object-fit: cover;
            filter: brightness(0.5);
        }

        /* Glassmorphism Card mula sa login.php */
        .card-floating {
            position: relative;
            z-index: 10;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(15px);
            max-width: 420px;
            width: 90%;
            padding: 3rem 2.5rem;
            border-radius: 40px;
            border: 3px solid #659800; 
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            opacity: 0;
            animation: slideUpFade 0.8s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }

        @keyframes slideUpFade {
            from { opacity: 0; transform: translateY(50px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .input-field-wrapper {
            display: flex;
            align-items: center;
            border: 2px solid #f1f5f9;
            border-radius: 14px;
            background-color: #f8fafc;
            transition: all 0.2s ease;
            margin-top: 8px;
        }

        .input-field-wrapper:focus-within {
            border-color: #337b26;
            background-color: #fff;
            box-shadow: 0 0 0 4px rgba(51, 123, 38, 0.1);
        }

        .input-field-wrapper .icon {
            padding: 0 1.2rem;
            color: #64748b;
        }

        /* 1. Tinatanggal ang asul/yellow background ng Chrome/Edge Autofill */
input:-webkit-autofill,
input:-webkit-autofill:hover, 
input:-webkit-autofill:focus,
input:-webkit-autofill:active {
    -webkit-background-clip: text;
    -webkit-text-fill-color: #1e293b !important; /* Kulay ng font mo */
    transition: background-color 5000s ease-in-out 0s; /* 'Fake' na transparent background */
    box-shadow: inset 0 0 20px 20px transparent; /* Sinisiguradong walang kulay sa loob */
}

/* 2. Tinatanggal ang default focus ring para sumunod sa rounded border mo */
input:focus {
    outline: none !important;
    box-shadow: none !important;
}

        .input-field-wrapper input {
            flex: 1;
            padding: 1rem 0;
            border: none;
            outline: none;
            background: transparent !important;
            font-size: 1rem;
            font-weight: 500;
        }

        .submit-button {
            width: 100%;
            padding: 1rem;
            background: linear-gradient(135deg, #0f4d0e, #3aab09);
            color: #ffffff;
            border-radius: 16px;
            font-weight: 800;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            margin-top: 1.5rem;
        }

        .submit-button:hover {
            transform: scale(1.02);
            box-shadow: 0 10px 20px rgba(58, 171, 9, 0.3);
        }

        .alert {
            padding: 1rem;
            border-radius: 12px;
            font-size: 0.85rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
            text-align: center;
        }
        .alert-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

        @media (max-width: 1024px) {
            body, html { overflow-y: auto; }
            .main-wrapper { height: auto; min-height: 100vh; padding: 80px 20px; }
        }

        /* Para sa Tablets at Mobile */
    @media (max-width: 1024px) {
        body, html {
            overflow-y: auto; /* Payagan ang scrolling sa mobile */
        }
        .main-wrapper {
            justify-content: center;
            align-items: center;
            padding: 60px 20px; /* Dagdag space para sa banner */
            height: auto;
            min-height: 100vh;
        }
        .bg-branding {
            display: none; /* Itago ang malaking text sa kaliwa para kumasya ang login card */
        }
        .login-card-floating {
            margin-right: 0;
            width: 100%;
            max-width: 450px;
            height: auto; /* Hayaan itong lumaki base sa content */
            padding: 2.5rem 1.5rem;
            border-radius: 30px;
        }
        .media-background {
            filter: brightness(0.4) blur(5px);
            transform: scale(1.2);
        }
    }

    /* Para sa Small Mobile Devices */
    @media (max-width: 480px) {
        .top-official-banner {
            height: auto;
            padding: 8px 10px;
        }
        .banner-content {
            font-size: 0.75rem;
            text-align: center;
        }
        .login-card-floating {
            padding: 2rem 1.25rem;
            border-width: 2px;
        }
        .login-card-floating h1, .login-card-floating p {
            font-size: 0.9rem;
        }
        .text-7xl {
            font-size: 3rem;
        }
        /* Ayusin ang mga modal para kumasya sa maliit na screen */
        #successModal > div, #errorModal > div {
            width: 90%;
            padding: 2rem;
            margin: 0 auto;
        }
    }
    </style>
</head>
<body>
    <div class="top-official-banner">
        <div class="banner-content">
            <i class="fas fa-shield-alt"></i> <span>Local Government Unit 1 - Official Authentication Portal</span>
        </div>
    </div>

    <div class="main-wrapper">
        <div class="media-background">
            <img src="nature.jpeg" alt="Portal Background"> 
        </div>

        <div class="card-floating text-center">
            <div class="mb-8">
                <img src="logo.png" alt="Portal Logo" class="h-20 w-auto mx-auto mb-4">
                <h2 class="text-2xl font-black text-emerald-900 merriweather-font uppercase">Password Recovery</h2>
                <p class="text-sm text-gray-500 mt-2 font-medium">Enter your email to receive a reset link</p>
            </div>

            <?php if (!empty($message)): ?>
                <div class="alert <?php echo $message_type === 'success' ? 'alert-success' : 'alert-error'; ?>">
                    <?php echo $message; ?>
                </div>
            <?php endif; ?>

            <form action="forgot-password.php" method="POST" class="text-left">
                <div>
                    <label class="block text-xs font-bold text-gray-400 uppercase tracking-widest ml-1">Email Address</label>
                    <div class="input-field-wrapper">
                        <div class="icon"><i class="fas fa-envelope"></i></div>
                        <input type="email" id="email" name="email" required placeholder="Enter your email">
                    </div>
                </div>
                
                <button type="submit" class="submit-button">
                    <i class="fa-solid fa-paper-plane mr-2"></i> SEND RESET LINK
                </button>
            </form>

            <div class="relative flex py-8 items-center">
                <div class="flex-grow border-t border-gray-100"></div>
                <span class="mx-4 text-gray-300 text-[10px] font-black tracking-widest uppercase">Go Back</span>
                <div class="flex-grow border-t border-gray-100"></div>
            </div>

            <div class="space-y-4">
                <a href="login.php" class="block w-full text-center py-3 rounded-xl font-bold text-emerald-800 border-2 border-emerald-800 hover:bg-emerald-50 transition-all">
                    Return to Login
                </a>
            </div>
        </div>
    </div>
</body>
</html>