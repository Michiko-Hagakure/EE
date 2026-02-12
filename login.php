<?php
// Start a session to store user data
session_start();

// Include your database connection file
include 'db.php';

$error_message = '';
$success_message = '';
$email_value = '';

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = htmlspecialchars($_POST['email']);
    $password = $_POST['password'];
    $email_value = $email;

    if ($conn->connect_error) {
        $error_message = "Connection failed: " . $conn->connect_error;
        error_log("Database connection failed: " . $conn->connect_error);
    } else {
        $stmt = $conn->prepare("SELECT user_id, password, user_role, status, profile_picture_attachment, CONCAT(first_name, ' ', IF(middle_name IS NOT NULL AND middle_name != '', CONCAT(LEFT(middle_name, 1), '.'), ''), ' ', last_name) AS full_name FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();

            if (password_verify($password, $row['password'])) {
                if ($row['status'] === 'approved') {
                    // Generate 6-digit OTP
                    $otp = rand(100000, 999999);
                    $otp_expiry = date('Y-m-d H:i:s', strtotime('+2 minutes'));

                    // Store OTP in database
                    $stmt_otp = $conn->prepare("UPDATE users SET otp = ?, otp_expiry = ? WHERE email = ?");
                    $stmt_otp->bind_param("sss", $otp, $otp_expiry, $email);
                    $stmt_otp->execute();
                    $stmt_otp->close();

                    // Store user data temporarily in session
                    $_SESSION['temp_user_id'] = $row['user_id'];
                    $_SESSION['temp_user_role'] = $row['user_role'];
                    $_SESSION['temp_full_name'] = trim($row['full_name']);
                    $_SESSION['temp_profile_picture'] = $row['profile_picture_attachment'];
                    $_SESSION['temp_email'] = $email;

                    // Send OTP email
                    require_once 'send-otp.php';
                    if (sendOTPEmail($email, $otp)) {
                        $_SESSION['otp_sent'] = true;
                        header("Location: verify-otp.php");
                        exit();
                    } else {
                        $_SESSION['error_message'] = "Failed to send OTP. Please try again.";
                        header("Location: login.php");
                        exit();
                    }
                } else {
                    $_SESSION['error_message'] = "Your account is " . htmlspecialchars($row['status']) . ". Please contact the barangay administration for assistance.";
                    error_log("Login failed: Account status " . $row['status'] . " for email " . $email);
                    header("Location: login.php");
                    exit();
                }
            } else {
                $_SESSION['error_message'] = "Invalid email or password.";
                error_log("Login failed: Password mismatch for email " . $email);
                header("Location: login.php");
                exit();
            }
        } else {
            $_SESSION['error_message'] = "Invalid email or password.";
            error_log("Login failed: No user found with email " . $email);
            header("Location: login.php");
            exit();
        }
        $stmt->close();
    }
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

if (isset($_POST['email'])) {
    $email_value = htmlspecialchars($_POST['email']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LogIn | EE&CM</title>
    <link rel="icon" type="image/jpeg" href="logo.jpg" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&family=Merriweather:wght@400;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Merriweather:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
    
    <style>
    body, html {
        height: 100%;
        margin: 0;
        font-family: 'Inter', sans-serif;
        overflow: hidden;
    }

    /* Standard Top Banner */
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

    /* Optional: Dagdag interaction kapag hino-hover ang subtext */
    .bg-branding p:hover {
        color: #ffffff;
        transition: color 0.3s ease;
    }

    /* Login Card: Aangat mula sa baba na may bounce effect */
    .login-card-floating {
        position: relative;
        z-index: 10;
        height: 670px;
        background: rgba(255, 255, 255, 0.85); /* Slightly cleaner glass */
        backdrop-filter: blur(15px);
        width: 420px;
        margin-right: 15%; 
        padding: 3rem 2.5rem;
        border-radius: 40px;
        border: 3px solid #659800; 
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
        opacity: 0;
        animation: slideUpFade 0.8s cubic-bezier(0.16, 1, 0.3, 1) 0.3s forwards;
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

    /* Subtle Hover for the card */
    .login-card-floating:hover {
        box-shadow: 0 0 20px rgba(101, 152, 0, 0.4), 
                    0 40px 100px -20px rgba(0, 0, 0, 0.6);
        transition: box-shadow 0.4s ease;
    }
    /* Input Fields Redesign */
    .input-field-wrapper {
        display: flex;
        align-items: center;
        border: 2px solid #f1f5f9;
        border-radius: 14px;
        background-color: #f8fafc;
        transition: all 0.2s ease;
    }

    .input-field-wrapper:focus-within {
        border-color: #337b26;
        background-color: #fff;
        box-shadow: 0 0 0 4px rgba(51, 123, 38, 0.1);
    }

    .input-field-wrapper .icon {
        padding: 0 1.2rem;
        color: #64748b;
        font-size: 1.1rem;
    }

    .input-field-wrapper input {
        flex: 1;
        padding: 1rem 0;
        border: none;
        outline: none;
        background: transparent;
        font-size: 1rem;
        font-weight: 500;
        color: #1e293b;
        background-color: transparent !important;
    }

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

    /* Button Micro-interaction */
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

    /* Modal Styling for consistency */
    .modal-overlay {
        backdrop-filter: blur(10px);
    }

    @media (max-width: 1200px) {
        .login-card-floating { margin-right: 10%; }
    }

    @media (max-width: 1024px) {
        .main-wrapper { justify-content: center; }
        .login-card-floating { margin-right: 0; width: 90%; max-width: 400px; }
        .bg-branding { display: none; }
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

    /* Siguraduhin na ang background image ay hindi nagbi-break */
    .media-background img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    /* Fix para sa modals para laging nasa gitna kahit naka-scroll */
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
            <div class="mb-10 text-center">
                <img src="logo.png" alt="Portal Logo" class="h-20 w-auto object-contain alihn-center mx-auto mb-4">
                <p class="text-black text-sm mt-2">Barangay Capri | LGU Official Portal</p>
            </div>

            <form id="loginForm" action="login.php" method="POST" class="space-y-6">
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-2 tracking-widest ml-1">Email Address</label>
                    <div class="input-field-wrapper">
                        <div class="icon"><i class="fas fa-envelope"></i></div>
                        <input type="email" id="email" name="email" required value="<?php echo htmlspecialchars($email_value); ?>" placeholder="Enter your email">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-2 tracking-widest ml-1">Password</label>
                    <div class="input-field-wrapper relative">
                        <div class="icon"><i class="fas fa-lock"></i></div>
                        <input type="password" id="password" name="password" required placeholder="Enter your password">
                        <span class="px-4 cursor-pointer text-gray-400 hover:text-yellow-600 transition-colors" onclick="togglePasswordVisibility()">
                            <i class="fas fa-eye" id="toggleIcon"></i>
                        </span>
                    </div>
                    <div class="flex justify-end mt-3">
                        <a href="forgot-password.php" class="text-xs font-bold text-yellow-900 hover:text-yellow-700">Forgot password?</a>
                    </div>
                </div>

                <button type="submit" id="submitBtn" class="login-button">
                    <span class="merriweather-font">SIGN IN</span>
                </button>
            </form>

            <div class="relative flex py-8 items-center">
                <div class="flex-grow border-t border-gray-100"></div>
                <span class="mx-4 text-slate-400 text-[10px] font-black tracking-widest">AUTHENTICATION</span>
                <div class="flex-grow border-t border-gray-100"></div>
            </div>

            <div class="space-y-4">
                <a href="registration-process.php" class="block w-full text-center py-3 rounded-xl font-bold text-emerald-800 border-2 border-emerald-800 hover:bg-emerald-50 transition-all">
    Create an Account
</a>
                <a href="index.php" class="block text-center text-sm text-yellow-900 hover:text-yellow-700 font-medium transition-colors">
                    <i class="fas fa-chevron-left mr-2"></i>Return Home
                </a>
            </div>
        </div>
    </div>

    <div id="successModal" class="modal-overlay">
        <div class="bg-white p-10 rounded-[40px] text-center max-w-xs w-full shadow-2xl">
            <div class="text-amber-500 text-6xl mb-6"><i class="fas fa-user-shield"></i></div>
            <h2 class="text-2xl font-black text-gray-900 mb-2">Verified!</h2>
            <p class="text-gray-400 mb-6">Entering dashboard...</p>
            <div class="flex justify-center"><div class="w-8 h-8 border-4 border-amber-500 border-t-transparent rounded-full animate-spin"></div></div>
        </div>
    </div>

    <div id="errorModal" class="modal-overlay">
        <div class="bg-white p-10 rounded-[40px] text-center max-w-xs w-full shadow-2xl border-t-8 border-red-500">
            <div class="text-red-500 text-6xl mb-6"><i class="fas fa-times-circle"></i></div>
            <h2 class="text-2xl font-black text-gray-900 mb-2">Access Denied</h2>
            <p id="errorModalMessage" class="text-gray-400 text-sm mb-8"></p>
            <button onclick="document.getElementById('errorModal').style.display = 'none';" class="w-full py-4 bg-gray-900 text-white rounded-2xl font-bold">Try Again</button>
        </div>
    </div>
</body>
</html>

    <script>
        function togglePasswordVisibility() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('toggleIcon');
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }

        // JS to PHP communication for success/error messages
        const redirectTo = "<?php echo isset($_SESSION['redirect_to']) ? $_SESSION['redirect_to'] : ''; ?>";
        const successMessage = "<?php echo $success_message; ?>";
        const errorMessage = "<?php echo $error_message; ?>";

        // Get the new modal elements
        const successModal = document.getElementById('successModal');
        const errorModal = document.getElementById('errorModal');
        const errorModalMessage = document.getElementById('errorModalMessage');


        window.onload = function() {
            if (successMessage) {
                successModal.style.display = 'flex';
                
                setTimeout(() => {
                    window.location.href = redirectTo;
                }, 2000); 
                
                window.history.replaceState({}, document.title, "login.php");

            } else if (errorMessage) {
                errorModal.style.display = 'flex';
                errorModalMessage.textContent = errorMessage;
            }
        };

        $(document).ready(function() {
            const form = document.getElementById('loginForm');
            form.addEventListener('submit', function(event) {
            });
        });
    </script>
</body>
</html>