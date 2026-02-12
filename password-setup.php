<?php
// PINANATILI ANG IYONG PHP LOGIC
include 'db.php';

$token = $_GET['token'] ?? '';
$error = '';
$success = '';

if (empty($token)) {
    header("Location: login.php");
    exit();
}

$sql = "SELECT user_id, token_expiry FROM users WHERE password_token = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $token);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $error = "Invalid or expired password reset link. Please contact the administrator.";
} else {
    $user = $result->fetch_assoc();
    $token_expiry = strtotime($user['token_expiry']);
    $current_time = time();

    if ($current_time > $token_expiry) {
        $error = "The password setup link has expired. Please contact the administrator for a new one.";
    }
}
$stmt->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($error)) {
    $newPassword = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    
    if ($newPassword !== $confirmPassword) {
        $error = "Passwords do not match. Please try again.";
    } elseif (strlen($newPassword) < 8 || !preg_match('/[A-Z]/', $newPassword) || !preg_match('/[a-z]/', $newPassword) || !preg_match('/[0-9]/', $newPassword)) {
        $error = "Password does not meet the security requirements.";
    } else {
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $updateSql = "UPDATE users SET password = ?, password_token = NULL, token_expiry = NULL, status = 'approved', is_verified = 1 WHERE user_id = ?";        
        $updateStmt = $conn->prepare($updateSql);
        $updateStmt->bind_param("si", $hashedPassword, $user['user_id']);

        if ($updateStmt->execute()) {
            $success = "Your password has been successfully set. You can now log in.";
        } else {
            $error = "An error occurred while updating your password. Please try again.";
        }
        $updateStmt->close();
    }
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Set Up Password | Barangay Capri</title>
    <link rel="icon" type="image/jpeg" href="logo.jpg" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&family=Inter:wght@400;500;600;700&family=Merriweather:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    
    <style>
        body, html { height: 100%; margin: 0; font-family: 'Inter', sans-serif; overflow: hidden; }

        .top-official-banner {
            position: fixed; top: 0; left: 0; width: 100%; height: 40px;
            background: linear-gradient(to right, #337b26, #d8f687);
            display: flex; align-items: center; justify-content: center;
            z-index: 1000; box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .banner-content { font-family: 'Merriweather', serif; font-size: 1rem; font-weight: 700; color: #14450e; display: flex; align-items: center; gap: 8px; }

        .main-wrapper {
            position: relative; height: 100vh; width: 100vw; display: flex; align-items: center; justify-content: center;
            background-color: #00473e; padding-top: 40px;
        }

        .media-background { position: absolute; top: 0; left: 0; width: 100%; height: 100%; z-index: 1; filter: brightness(0.7) blur(10px); transform: scale(1.1); }
        .media-background img { width: 100%; height: 100%; object-fit: cover; filter: brightness(0.5); }

        .card-floating {
            position: relative; z-index: 10; background: rgba(255, 255, 255, 0.9); backdrop-filter: blur(15px);
            max-width: 450px; width: 90%; padding: 2.5rem; border-radius: 40px; border: 3px solid #659800;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5); opacity: 0; animation: slideUpFade 0.8s forwards;
            zoom: 0.88; 
        }

        @keyframes slideUpFade { from { opacity: 0; transform: translateY(50px); } to { opacity: 1; transform: translateY(0); } }

        .input-field-wrapper {
            display: flex; align-items: center; border: 2px solid #f1f5f9; border-radius: 14px;
            background-color: #f8fafc; transition: all 0.2s ease; margin-top: 6px;
        }

        .input-field-wrapper:focus-within { border-color: #337b26; background-color: #fff; box-shadow: 0 0 0 4px rgba(51, 123, 38, 0.1); }
        .input-field-wrapper .icon { padding: 0 1rem; color: #64748b; }
        .input-field-wrapper input { flex: 1; padding: 0.8rem 0; border: none; outline: none; background: transparent; font-weight: 500; }

        /* Autofill clear background */
        input:-webkit-autofill { -webkit-box-shadow: 0 0 0 1000px #ffffff inset !important; -webkit-text-fill-color: #1e293b !important; }

        .requirement-item { font-size: 0.75rem; color: #64748b; margin-top: 4px; display: flex; align-items: center; gap: 6px; }

        .submit-button {
            width: 100%; padding: 1rem; background: linear-gradient(135deg, #0f4d0e, #3aab09);
            color: #ffffff; border-radius: 16px; font-weight: 800; transition: all 0.3s ease; margin-top: 1.5rem; cursor: pointer; border: none;
        }
        .submit-button:hover { transform: scale(1.02); box-shadow: 0 10px 20px rgba(58, 171, 9, 0.3); }

        .alert { padding: 1rem; border-radius: 12px; font-size: 0.85rem; font-weight: 600; margin-bottom: 1.5rem; text-align: center; }
        .alert-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

        @media (max-width: 1024px) { body, html { overflow-y: auto; } .main-wrapper { height: auto; min-height: 100vh; padding: 80px 20px; } .card-floating { zoom: 1; } }
    </style>
</head>
<body>
    <div class="top-official-banner">
        <div class="banner-content"><i class="fas fa-shield-alt"></i> <span>Local Government Unit 1 - Secure Account Setup</span></div>
    </div>

    <div class="main-wrapper">
        <div class="media-background"><img src="nature.jpeg" alt="Portal Background"></div>

        <div class="card-floating text-center">
            <div class="mb-6">
                <img src="logo.png" alt="Portal Logo" class="h-14 w-auto mx-auto mb-3">
                <h2 class="text-2xl font-black text-emerald-900 uppercase">Setup Password</h2>
                <p class="text-[11px] text-gray-500 font-medium mt-1 uppercase tracking-tighter">Barangay Capri | LGU 1 Portal</p>
            </div>

            <?php if ($error): ?><div class="alert alert-error"><?php echo $error; ?></div><?php endif; ?>
            <?php if ($success): ?><div class="alert alert-success"><?php echo $success; ?></div><a href="login.php" class="submit-button block text-center">Proceed to Login</a>
            <?php elseif (empty($error)): ?>
                <form action="" method="POST" class="text-left space-y-4">
                    <div>
                        <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest ml-1">New Password</label>
                        <div class="input-field-wrapper">
                            <div class="icon"><i class="fas fa-lock"></i></div>
                            <input type="password" id="password" name="password" required placeholder="••••••••">
                            <button type="button" onclick="toggleVisibility('password', 'toggleIcon1')" class="px-4 text-gray-400">
                                <i id="toggleIcon1" class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest ml-1">Confirm Password</label>
                        <div class="input-field-wrapper" id="confirmWrapper">
                            <div class="icon"><i class="fas fa-check-double"></i></div>
                            <input type="password" id="confirm_password" name="confirm_password" required placeholder="••••••••">
                            <button type="button" onclick="toggleVisibility('confirm_password', 'toggleIcon2')" class="px-4 text-gray-400">
                                <i id="toggleIcon2" class="fas fa-eye"></i>
                            </button>
                        </div>
                        <p id="match-msg" class="text-[10px] mt-1 ml-1 font-bold"></p>
                    </div>

                    <div class="p-3 bg-gray-50 rounded-2xl border border-gray-100">
                        <p class="text-[9px] font-black text-gray-400 uppercase mb-2 tracking-widest">Security Checklist:</p>
                        <div id="length-req" class="requirement-item"><span class="check-icon text-red-500">✘</span>At least 8 characters</div>
                        <div id="uppercase-req" class="requirement-item"><span class="check-icon text-red-500">✘</span>At least 1 uppercase letter</div>
                        <div id="number-req" class="requirement-item"><span class="check-icon text-red-500">✘</span>At least 1 number</div>
                    </div>

                    <button type="submit" class="submit-button uppercase tracking-widest">SAVE PASSWORD & VERIFY</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function toggleVisibility(inputId, iconId) {
            const input = document.getElementById(inputId);
            const icon = document.getElementById(iconId);
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        }

        const password = document.getElementById('password');
        const confirm = document.getElementById('confirm_password');
        const matchMsg = document.getElementById('match-msg');
        const confirmWrapper = document.getElementById('confirmWrapper');

        function validate() {
            const val = password.value;
            const cVal = confirm.value;

            // Requirements indicators
            const updateReq = (el, cond, txt) => {
                el.innerHTML = `<span class="${cond ? 'text-green-500' : 'text-red-500'} font-bold">${cond ? '✔' : '✘'}</span> ${txt}`;
                el.classList.toggle('text-emerald-700', cond);
            };

            updateReq(document.getElementById('length-req'), val.length >= 8, 'At least 8 characters');
            updateReq(document.getElementById('uppercase-req'), /[A-Z]/.test(val), 'At least 1 uppercase letter');
            updateReq(document.getElementById('number-req'), /[0-9]/.test(val), 'At least 1 number');

            // Confirm match logic
            if (cVal.length > 0) {
                const match = val === cVal;
                matchMsg.innerText = match ? 'Passwords match!' : 'Passwords do not match.';
                matchMsg.className = `text-[10px] mt-1 ml-1 font-bold ${match ? 'text-green-600' : 'text-red-600'}`;
                confirmWrapper.style.borderColor = match ? '#337b26' : '#ef4444';
            } else {
                matchMsg.innerText = '';
                confirmWrapper.style.borderColor = '#f1f5f9';
            }
        }

        password.addEventListener('keyup', validate);
        confirm.addEventListener('keyup', validate);
    </script>
</body>
</html>