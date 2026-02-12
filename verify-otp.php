<?php
session_start();

// Check if OTP was sent
if (!isset($_SESSION['otp_sent']) || !isset($_SESSION['temp_email'])) {
    header("Location: login.php");
    exit();
}

include 'db.php';

$error_message = '';
$success_message = '';

// Handle OTP verification
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $entered_otp = $_POST['otp'];
    $email = $_SESSION['temp_email'];

    // Validate OTP format (only numbers, 6 digits)
    if (!preg_match('/^\d{6}$/', $entered_otp)) {
        $_SESSION['error_message'] = "Invalid OTP format. Please enter 6 digits.";
        header("Location: verify-otp.php");
        exit();
    }

    // Check OTP from database
    $stmt = $conn->prepare("SELECT otp, otp_expiry FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $stored_otp = $row['otp'];
        $otp_expiry = $row['otp_expiry'];

        // Check if OTP matches and is not expired
        if ($entered_otp == $stored_otp) {
            if (strtotime($otp_expiry) > time()) {
                // OTP is valid, complete login
                $_SESSION['user_id'] = $_SESSION['temp_user_id'];
                $_SESSION['user_role'] = $_SESSION['temp_user_role'];
                $_SESSION['full_name'] = $_SESSION['temp_full_name'];
                $_SESSION['profile_picture_attachment'] = $_SESSION['temp_profile_picture'];
                $_SESSION['login_success'] = true;
                $_SESSION['success_message'] = "Login successful. Redirecting to your dashboard...";

                // Clear temporary session data
                unset($_SESSION['temp_user_id']);
                unset($_SESSION['temp_user_role']);
                unset($_SESSION['temp_full_name']);
                unset($_SESSION['temp_profile_picture']);
                unset($_SESSION['temp_email']);
                unset($_SESSION['otp_sent']);

                // Clear OTP from database
                $stmt_clear = $conn->prepare("UPDATE users SET otp = NULL, otp_expiry = NULL WHERE email = ?");
                $stmt_clear->bind_param("s", $email);
                $stmt_clear->execute();
                $stmt_clear->close();

                // Redirect based on user role
                if ($_SESSION['user_role'] === 'admin') {
                    $_SESSION['redirect_to'] = "admin-dashboard.php";
                } elseif ($_SESSION['user_role'] === 'staff') {
                    $_SESSION['redirect_to'] = "staff-dashboard.php";
                } elseif ($_SESSION['user_role'] === 'resident') {
                    $_SESSION['redirect_to'] = "resident-dashboard.php";
                }

                header("Location: verify-otp.php");
                exit();
            } else {
                $_SESSION['error_message'] = "OTP has expired. Please login again.";
                // Clear temporary session
                unset($_SESSION['temp_user_id']);
                unset($_SESSION['temp_user_role']);
                unset($_SESSION['temp_full_name']);
                unset($_SESSION['temp_profile_picture']);
                unset($_SESSION['temp_email']);
                unset($_SESSION['otp_sent']);
                header("Location: login.php");
                exit();
            }
        } else {
            $_SESSION['error_message'] = "Invalid OTP. Please try again.";
            header("Location: verify-otp.php");
            exit();
        }
    }
    $stmt->close();
}

// Check for session messages
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Calculate remaining time for OTP
$stmt = $conn->prepare("SELECT otp_expiry FROM users WHERE email = ?");
$stmt->bind_param("s", $_SESSION['temp_email']);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$otp_expiry = $row['otp_expiry'];
$remaining_seconds = strtotime($otp_expiry) - time();
if ($remaining_seconds < 0) {
    $remaining_seconds = 0;
}
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify OTP | EE&CM</title>
    <link rel="icon" type="image/jpeg" href="logo.jpg" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&family=Merriweather:wght@400;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Merriweather:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    
    <style>
    body, html {
        height: 100%;
        margin: 0;
        font-family: 'Inter', sans-serif;
        overflow: hidden;
    }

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
        justify-content: flex-end;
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

    /* Branding Entrance */
    .bg-branding {
        position: absolute;
        left: 15%;
        top: 50%;
        transform: translateY(-50%);
        z-index: 2;
        color: white;
        max-width: 650px;
        opacity: 0;
        animation: slideInLeft 1.2s cubic-bezier(0.16, 1, 0.3, 1) forwards;
    }

    .gradient-text {
        background: linear-gradient(to right, #10b981, #facc15);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        display: inline-block;
    }

    .bg-branding h1 {
        text-shadow: 0 4px 15px rgba(0,0,0,0.5);
        font-family: 'Poppins', sans-serif;
    }

    @keyframes slideInLeft {
        from {
            opacity: 0;
            transform: translateY(-50%) translateX(-100px);
            filter: blur(10px);
        }
        to {
            opacity: 1;
            transform: translateY(-50%) translateX(0);
            filter: blur(0);
        }
    }

    .bg-branding p:hover {
        color: #ffffff;
        transition: color 0.3s ease;
    }

    /* OTP Card */
    .login-card-floating {
        position: relative;
        z-index: 10;
        height: auto;
        background: rgba(255, 255, 255, 0.85);
        backdrop-filter: blur(15px);
        width: 420px;
        margin-right: 15%; 
        padding: 3rem 2.5rem;
        border-radius: 40px;
        border: 3px solid #659800; 
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
        opacity: 0;
        animation: slideUpFade 0.8s cubic-bezier(0.16, 1, 0.3, 1) 0.3s forwards;
        display: flex;
        flex-direction: column;
        justify-content: center;
    }

    @keyframes slideUpFade {
        from {
            opacity: 0;
            transform: translateY(50px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .login-card-floating:hover {
        box-shadow: 0 0 20px rgba(101, 152, 0, 0.4), 
                    0 40px 100px -20px rgba(0, 0, 0, 0.6);
        transition: box-shadow 0.4s ease;
    }

    /* OTP Input Boxes */
    .otp-input-container {
        display: flex;
        gap: 0.5rem;
        justify-content: center;
        margin: 1.5rem 0;
    }

    .otp-input {
        width: 3.2rem;
        height: 3.8rem;
        text-align: center;
        font-size: 1.75rem;
        font-weight: 700;
        border: 2px solid #f1f5f9;
        border-radius: 14px;
        background-color: #f8fafc;
        outline: none;
        transition: all 0.2s ease;
        color: #1e293b;
    }

    .otp-input:focus {
        border-color: #337b26;
        background-color: #fff;
        box-shadow: 0 0 0 4px rgba(51, 123, 38, 0.1);
    }

    .otp-input::-webkit-outer-spin-button,
    .otp-input::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }

    .otp-input[type=number] {
        -moz-appearance: textfield;
    }

    /* Timer Display */
    .timer-display {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        font-size: 1.25rem;
        font-weight: 700;
        color: #0f4d0e;
        margin: 1rem 0;
    }

    .timer-display.expired {
        color: #dc2626;
    }

    .timer-display i {
        font-size: 1.1rem;
    }

    /* Verify Button */
    .login-button {
        width: 100%;
        padding: 1rem;
        background: linear-gradient(135deg, #0f4d0e, #3aab09);
        color: #ffffff;
        border-radius: 16px;
        font-weight: 800;
        letter-spacing: 0.5px;
        transition: all 0.3s ease;
        border: none;
        cursor: pointer;
    }

    .login-button:active {
        transform: scale(0.98);
    }

    .modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0,0,0,0.7);
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 2000;
        backdrop-filter: blur(10px);
    }

    @media (max-width: 1024px) {
        body, html {
            overflow-y: auto;
        }
        .main-wrapper {
            justify-content: center;
            align-items: center;
            padding: 60px 20px;
            height: auto;
            min-height: 100vh;
        }
        .bg-branding {
            display: none;
        }
        .login-card-floating {
            margin-right: 0;
            width: 100%;
            max-width: 450px;
            height: auto;
            padding: 2.5rem 1.5rem;
            border-radius: 30px;
        }
        .media-background {
            filter: brightness(0.4) blur(5px);
            transform: scale(1.2);
        }
        .otp-input {
            width: 2.8rem;
            height: 3.5rem;
            font-size: 1.5rem;
        }
    }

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
        .otp-input {
            width: 2.5rem;
            height: 3.2rem;
            font-size: 1.25rem;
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

        <div class="bg-branding" style="font-family: 'Poppins', sans-serif;">
            <div class="mb-6 inline-block px-4 py-2 bg-emerald-600/20 backdrop-blur-md rounded-full border border-emerald-400/30">
                <span class="text-emerald-300 text-xs font-bold uppercase tracking-[0.2em]">Barangay Capri Initiative</span>
            </div>

            <h1 class="text-7xl font-[800] mb-6 leading-[1.1] tracking-tight text-white">
                Community <br><span class="gradient-text">Action</span>,<br>
                <span class="text-white/90">for Conservation.</span>
            </h1>

            <div class="relative max-w-lg mb-10">
                <p class="relative text-xl font-medium leading-relaxed text-emerald-50/90 border-l-4 border-emerald-400 pl-6">
                    Empowering residents to practice energy efficiency and responsible electricity use.
                </p>
            </div>

            <div class="flex gap-6 mt-8">
                <div class="group flex flex-col items-center bg-white/10 backdrop-blur-sm border border-white/20 p-4 rounded-2xl w-32 transition-all hover:bg-emerald-500/20 hover:-translate-y-2">
                    <div class="text-emerald-400 text-3xl mb-2 group-hover:scale-110 transition-transform">
                        <i class="fas fa-leaf"></i>
                    </div>
                    <span class="text-[10px] text-white font-bold uppercase tracking-widest">Eco-Friendly</span>
                </div>

                <div class="group flex flex-col items-center bg-white/10 backdrop-blur-sm border border-white/20 p-4 rounded-2xl w-32 transition-all hover:bg-emerald-500/20 hover:-translate-y-2">
                    <div class="text-emerald-400 text-3xl mb-2 group-hover:scale-110 transition-transform">
                        <i class="fas fa-bolt"></i>
                    </div>
                    <span class="text-[10px] text-white font-bold uppercase tracking-widest">Save Energy</span>
                </div>

                <div class="group flex flex-col items-center bg-white/10 backdrop-blur-sm border border-white/20 p-4 rounded-2xl w-32 transition-all hover:bg-emerald-500/20 hover:-translate-y-2">
                    <div class="text-emerald-400 text-3xl mb-2 group-hover:scale-110 transition-transform">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <span class="text-[10px] text-white font-bold uppercase tracking-widest">Smart Use</span>
                </div>
            </div>
        </div>

        <div class="login-card-floating">
            <div class="mb-6 text-center">
                <img src="logo.png" alt="Portal Logo" class="h-16 w-auto object-contain mx-auto mb-3">
                <p class="text-black text-sm mt-2">Barangay Capri | LGU Official Portal</p>
            </div>

            <div class="mb-5 text-center">
                <h2 class="text-2xl font-[800] text-gray-900 mb-2" style="font-family: 'Poppins', sans-serif;">Verify Identity</h2>
                <p class="text-gray-600 text-sm">Enter the 6-digit code sent to your Gmail.</p>
            </div>

            <form id="otpForm" action="verify-otp.php" method="POST">
                <div class="otp-input-container">
                    <input type="number" class="otp-input" maxlength="1" id="otp1" data-index="0" pattern="\d" inputmode="numeric" autocomplete="off">
                    <input type="number" class="otp-input" maxlength="1" id="otp2" data-index="1" pattern="\d" inputmode="numeric" autocomplete="off">
                    <input type="number" class="otp-input" maxlength="1" id="otp3" data-index="2" pattern="\d" inputmode="numeric" autocomplete="off">
                    <input type="number" class="otp-input" maxlength="1" id="otp4" data-index="3" pattern="\d" inputmode="numeric" autocomplete="off">
                    <input type="number" class="otp-input" maxlength="1" id="otp5" data-index="4" pattern="\d" inputmode="numeric" autocomplete="off">
                    <input type="number" class="otp-input" maxlength="1" id="otp6" data-index="5" pattern="\d" inputmode="numeric" autocomplete="off">
                </div>
                <input type="hidden" name="otp" id="otpValue">

                <div id="timer" class="timer-display">
                    <i class="fas fa-clock"></i>
                    <span><?php echo gmdate("i:s", $remaining_seconds); ?></span>
                </div>

                <button type="submit" class="login-button mt-4">
                    <span style="merriweather-font">VERIFY & LOGIN</span>
                </button>
            </form>

            <div class="text-center mt-5">
                <a href="login.php" class="text-sm text-gray-600 hover:text-emerald-700 font-medium transition-colors">
                    <i class="fas fa-chevron-left mr-2"></i>Back to Login
                </a>
            </div>
        </div>
    </div>

    <div id="successModal" class="modal-overlay">
        <div class="bg-white p-10 rounded-[40px] text-center max-w-xs w-full shadow-2xl">
            <div class="text-emerald-600 text-6xl mb-6"><i class="fas fa-user-shield"></i></div>
            <h2 class="text-2xl font-black text-gray-900 mb-2">Verified!</h2>
            <p class="text-gray-400 mb-6">Entering dashboard...</p>
            <div class="flex justify-center"><div class="w-8 h-8 border-4 border-emerald-600 border-t-transparent rounded-full animate-spin"></div></div>
        </div>
    </div>

    <div id="errorModal" class="modal-overlay">
        <div class="bg-white p-10 rounded-[40px] text-center max-w-xs w-full shadow-2xl border-t-8 border-red-500">
            <div class="text-red-500 text-6xl mb-6"><i class="fas fa-times-circle"></i></div>
            <h2 class="text-2xl font-black text-gray-900 mb-2">Verification Failed</h2>
            <p id="errorModalMessage" class="text-gray-400 text-sm mb-8"></p>
            <button onclick="document.getElementById('errorModal').style.display = 'none';" class="w-full py-4 bg-gray-900 text-white rounded-2xl font-bold">Try Again</button>
        </div>
    </div>

    <script>
        // OTP Input handling
        const otpInputs = document.querySelectorAll('.otp-input');
        const otpForm = document.getElementById('otpForm');
        const otpValue = document.getElementById('otpValue');

        otpInputs.forEach((input, index) => {
            input.addEventListener('input', (e) => {
                const value = e.target.value;
                
                if (value.length > 1) {
                    e.target.value = value.slice(0, 1);
                }

                if (value.length === 1 && index < otpInputs.length - 1) {
                    otpInputs[index + 1].focus();
                }

                updateOTPValue();
            });

            input.addEventListener('keydown', (e) => {
                if (e.key === 'Backspace' && !e.target.value && index > 0) {
                    otpInputs[index - 1].focus();
                }

                if (e.key !== 'Backspace' && e.key !== 'Tab' && e.key !== 'Delete' && 
                    e.key !== 'ArrowLeft' && e.key !== 'ArrowRight' && 
                    (e.key < '0' || e.key > '9')) {
                    e.preventDefault();
                }
            });

            input.addEventListener('paste', (e) => {
                e.preventDefault();
                const pastedData = e.clipboardData.getData('text').slice(0, 6);
                if (/^\d+$/.test(pastedData)) {
                    pastedData.split('').forEach((char, i) => {
                        if (otpInputs[i]) {
                            otpInputs[i].value = char;
                        }
                    });
                    updateOTPValue();
                    if (pastedData.length === 6) {
                        otpInputs[5].focus();
                    }
                }
            });
        });

        function updateOTPValue() {
            let otp = '';
            otpInputs.forEach(input => {
                otp += input.value;
            });
            otpValue.value = otp;
        }

        // Timer countdown
        let remainingSeconds = <?php echo $remaining_seconds; ?>;
        const timerDisplay = document.querySelector('#timer span');
        
        const countdown = setInterval(() => {
            remainingSeconds--;
            
            if (remainingSeconds <= 0) {
                clearInterval(countdown);
                timerDisplay.textContent = '00:00';
                document.getElementById('timer').classList.add('expired');
                otpInputs.forEach(input => input.disabled = true);
                alert('OTP has expired. Please login again.');
                window.location.href = 'login.php';
            } else {
                const minutes = Math.floor(remainingSeconds / 60);
                const seconds = remainingSeconds % 60;
                timerDisplay.textContent = `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
                
                if (remainingSeconds <= 30) {
                    document.getElementById('timer').classList.add('expired');
                }
            }
        }, 1000);

        // Handle modal display
        const redirectTo = "<?php echo isset($_SESSION['redirect_to']) ? $_SESSION['redirect_to'] : ''; ?>";
        const successMessage = "<?php echo $success_message; ?>";
        const errorMessage = "<?php echo $error_message; ?>";
        const successModal = document.getElementById('successModal');
        const errorModal = document.getElementById('errorModal');
        const errorModalMessage = document.getElementById('errorModalMessage');

        window.onload = function() {
            otpInputs[0].focus();
            
            if (successMessage) {
                successModal.style.display = 'flex';
                setTimeout(() => { window.location.href = redirectTo; }, 2000);
            } else if (errorMessage) {
                errorModal.style.display = 'flex';
                errorModalMessage.textContent = errorMessage;
            }
        };
    </script>
</body>
</html>