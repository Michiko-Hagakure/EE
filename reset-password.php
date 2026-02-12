<?php
// Include the database connection file
include 'db.php';

$message = '';
$message_type = ''; // 'success' or 'error'
$token_valid = false;
$user_id = null;

// Check if a token is provided in the URL
if (isset($_GET['token']) && !empty($_GET['token'])) {
    $token = htmlspecialchars($_GET['token']);

    // Find the user with this token and check expiry
    $stmt = $conn->prepare("SELECT user_id, token_expiry FROM users WHERE password_token = ?");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $user_id = $row['user_id'];
        $token_expiry = strtotime($row['token_expiry']);
        $current_time = time();

        if ($current_time < $token_expiry) {
            $token_valid = true; // Token is valid and not expired
        } else {
            $message = "Password reset link has expired. Please request a new one.";
            $message_type = 'error';
        }
    } else {
        $message = "Invalid password reset token.";
        $message_type = 'error';
    }
    $stmt->close();
} else if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Handle password reset submission
    $token = htmlspecialchars($_POST['token']);
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    // Re-validate token before allowing password change
    $stmt = $conn->prepare("SELECT user_id, token_expiry FROM users WHERE password_token = ?");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $user_id = $row['user_id'];
        $token_expiry = strtotime($row['token_expiry']);
        $current_time = time();

        if ($current_time < $token_expiry) {
            // Token is still valid
            if (empty($new_password) || empty($confirm_password)) {
                $message = "Please fill in all password fields.";
                $message_type = 'error';
                $token_valid = true; // Keep form open
            } elseif ($new_password !== $confirm_password) {
                $message = "Passwords do not match.";
                $message_type = 'error';
                $token_valid = true; // Keep form open
            } elseif (strlen($new_password) < 8 || !preg_match('/[A-Z]/', $new_password) || !preg_match('/[a-z]/', $new_password) || !preg_match('/[0-9]/', $new_password)) {
                $message = "Password must meet all requirements.";
                $message_type = 'error';
                $token_valid = true; // Keep form open
            } else {
                // Hash the new password
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

                // Update the user's password and clear the token fields
                $sql_update = "UPDATE users SET password = ?, password_token = NULL, token_expiry = NULL WHERE user_id = ?";
                $stmt_update = $conn->prepare($sql_update);
                $stmt_update->bind_param("si", $hashed_password, $user_id);

                if ($stmt_update->execute()) {
                    $message = "Your password has been successfully reset. You can now log in with your new password.";
                    $message_type = 'success';
                    $token_valid = false; // Close the form as reset is complete
                } else {
                    $message = "Failed to update password. Please try again.";
                    $message_type = 'error';
                    $token_valid = true; // Keep form open on error
                    error_log("Reset Password: Failed to update password for user_id: " . $user_id . " Error: " . $stmt_update->error);
                }
                $stmt_update->close();
            }
        } else {
            $message = "Password reset link has expired. Please request a new one.";
            $message_type = 'error';
            $token_valid = false; // Token expired, close form
        }
    } else {
        $message = "Invalid or tampered password reset token.";
        $message_type = 'error';
    }
    $stmt->close();
} else {
    // No token in GET request and not a POST submission
    $message = "No reset token provided. Please use the link from your email.";
    $message_type = 'error';
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - LGU1 Energy Efficiency & Conservation Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Merriweather:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png" href="logo.jpg" />
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            @apply antialiased;
            background-image: url('background.png');
            background-size: cover;
            background-position: center;
            position: relative;
        }
        .merriweather-font {
            font-family: 'Merriweather', serif;
        }
        .login-card {
            background: rgba(255, 255, 255, 0.94);
            border-radius: 24px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.1);
            max-width: 420px;
            width: 95%;
            padding: 1.5rem;
            z-index: 10;
            position: relative;
            border-top: 8px solid #faae2b;
            border-bottom: 4px solid #ffa8ba;
        }
        .input-field-wrapper {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
            border: 1px solid #e5e7eb;
            border-radius: 0.375rem;
            background-color: #f9fafb;
            transition: border-color 0.3s, box-shadow 0.3s;
        }
        .input-field-wrapper:focus-within {
            border-color: #facc15;
            box-shadow: 0 0 0 3px rgba(250, 204, 21, 0.2);
        }
        .input-field-wrapper .icon {
            background-color: #f2f7f7;
            border-right: 1px solid #e5e7eb;
            padding: 0.75rem 0.75rem;
            color: #9ca3af;
            border-top-left-radius: 0.375rem;
            border-bottom-left-radius: 0.375rem;
        }
        .input-field-wrapper input {
            flex-grow: 1;
            background-color: transparent;
            border: none;
            outline: none;
            padding: 0.5rem;
            font-size: 0.875rem;
        }
        .login-button {
            width: 100%;
            padding: 0.75rem;
            background-color: #eda200ff;
            color: #00473e;
            border-radius: 12px;
            font-weight: 700;
            cursor: pointer;
            border: none;
            transition: background-color 0.3s, transform 0.2s;
            box-shadow: 4px 4px 15px rgba(250, 204, 21, 0.3);
            font-size: 0.875rem;
        }
        .login-button:hover {
            background-color: #eab308;
            transform: translateY(-2px);
        }
        .error-message {
            background-color: #fef2f2;
            border: 1px solid #fca5a5;
            color: #ef4444;
            padding: 0.75rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-size: 0.75rem;
        }
        .success-message {
            background-color: #f0fdf4;
            border: 1px solid #bbf7d0;
            color: #16a34a;
            padding: 0.75rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-size: 0.75rem;
        }
        .banner {
            background: linear-gradient(90deg, #faae2b, #ffa8ba);
            color: #00473e;
            padding: 0.7rem 0;
            text-align: center;
            position: absolute;
            margin-bottom: 1.5rem;
            top: 0;
            left: 0;
            width: 100%;
            z-index: 20;
            font-weight: 600;
            font-size: 1.1rem;
            font-family: 'Merriweather', serif;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border-bottom-left-radius: 30px;
            border-bottom-right-radius: 30px;
        }
        .banner i {
            margin-right: 0.5rem;
        }
        .password-reqs {
            list-style: none;
            padding-left: 0;
            font-size: 0.75rem;
            color: #4b5563;
        }
        .password-reqs li {
            display: flex;
            align-items: center;
            margin-bottom: 0.25rem;
        }
        .password-reqs .check-icon {
            margin-right: 0.5rem;
            width: 1rem;
            text-align: center;
        }
    </style>
</head>
<body class="flex flex-col items-center justify-center min-h-screen">
    <div class="banner">
        <i class="fas fa-shield-alt"></i> Local Government Unit 1 - Official Authentication Portal
    </div>

    <div class="login-card mt-20">
        <div class="text-center mb-6">
            <img src="logo.jpg" alt="LGU1 Logo" class="w-24 h-24 mx-auto rounded-full mb-4 shadow-lg" />
            <div class="gov-subtitle">
                <i class="fa-solid fa-key fa-sm "></i> <span style="font-size: 80%;">Reset Your Password</span> 
            </div>
            <h2 class="text-center mb-3 merriweather-font" style="color: #00473e; letter-spacing: 0.5px; font-weight: 700; font-size: 200%;">Reset Password</h2>
        </div>
        
        <?php if (!empty($message)): ?>
            <div class="<?php echo $message_type === 'success' ? 'success-message' : 'error-message'; ?>" role="alert">
                <span class="block sm:inline"><?php echo htmlspecialchars($message); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($token_valid): ?>
            <form action="reset-password.php" method="POST" class="space-y-6">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                <div>
                    <label for="new_password" class="block text-sm font-medium text-gray-700 merriweather-font mb-1">
                        <i class="fas fa-lock text-gray-600 mr-2"></i>New Password
                    </label>
                    <div class="input-field-wrapper">
                        <div class="icon">
                            <i class="fas fa-lock"></i>
                        </div>
                        <input type="password" id="new_password" name="new_password" required class="w-full">
                        <span class="absolute inset-y-0 right-0 pr-3 flex items-center cursor-pointer text-gray-500 hover:text-gray-700" onclick="togglePasswordVisibility('new_password', 'toggle-new-password')">
                            <i class="fas fa-eye" id="toggle-new-password"></i>
                        </span>
                    </div>
                </div>
                <div>
                    <label for="confirm_password" class="block text-sm font-medium text-gray-700 merriweather-font mb-1">
                        <i class="fas fa-lock text-gray-600 mr-2"></i>Confirm New Password
                    </label>
                    <div class="input-field-wrapper">
                        <div class="icon">
                            <i class="fas fa-lock"></i>
                        </div>
                        <input type="password" id="confirm_password" name="confirm_password" required class="w-full">
                        <span class="absolute inset-y-0 right-0 pr-3 flex items-center cursor-pointer text-gray-500 hover:text-gray-700" onclick="togglePasswordVisibility('confirm_password', 'toggle-confirm-password')">
                            <i class="fas fa-eye" id="toggle-confirm-password"></i>
                        </span>
                    </div>
                </div>
                <ul id="password-requirements" class="password-reqs">
                    <li id="length-req" class="flex items-center"><span class="check-icon text-red-500">&#10007;</span>At least 8 characters long</li>
                    <li id="uppercase-req" class="flex items-center"><span class="check-icon text-red-500">&#10007;</span>At least 1 uppercase letter (A-Z)</li>
                    <li id="lowercase-req" class="flex items-center"><span class="check-icon text-red-500">&#10007;</span>At least 1 lowercase letter (a-z)</li>
                    <li id="number-req" class="flex items-center"><span class="check-icon text-red-500">&#10007;</span>At least 1 number (0-9)</li>
                </ul>
                <button type="submit" class="login-button">
                    <i class="fa-solid fa-check"></i> <span class="merriweather-font">Set New Password</span>
                </button>
            </form>
        <?php else: ?>
            <div class="text-center mt-4">
                <?php if ($message_type === 'success'): ?>
                    <a href="login.php" class="login-button">
                        <i class="fas fa-arrow-right-to-bracket"></i> Go to Login
                    </a>
                <?php else: ?>
                    <a href="forgot-password.php" class="login-button">
                        <i class="fas fa-arrow-right-to-bracket"></i> Request a New Link
                    </a>
                <?php endif; ?>
            </div>
            
            <div class="relative flex py-5 items-center">
                <div class="flex-grow border-t border-gray-400"></div>
                <span class="flex-shrink mx-4 text-gray-400">or</span>
                <div class="flex-grow border-t border-gray-400"></div>
            </div>

            <div class="space-y-4 text-center">
                <a href="login.php" class="text-sm font-semibold text-yellow-900 hover:text-red-600 hover:underline transition-colors duration-200 block">
                    <i class="fas fa-arrow-right-to-bracket mr-2 fa-sm"></i>Return to Login
                </a>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function togglePasswordVisibility(inputId, iconId) {
            const passwordInput = document.getElementById(inputId);
            const toggleIcon = document.getElementById(iconId);
            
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

        document.addEventListener('DOMContentLoaded', function() {
            const passwordInput = document.getElementById('new_password');
            const lengthReq = document.getElementById('length-req');
            const uppercaseReq = document.getElementById('uppercase-req');
            const lowercaseReq = document.getElementById('lowercase-req');
            const numberReq = document.getElementById('number-req');

            passwordInput.addEventListener('keyup', function() {
                const password = passwordInput.value;
                const checkmark = '<span class="check-icon text-green-500">&#10003;</span>';
                const cross = '<span class="check-icon text-red-500">&#10007;</span>';

                lengthReq.innerHTML = `${password.length >= 8 ? checkmark : cross}At least 8 characters long`;
                uppercaseReq.innerHTML = `${/[A-Z]/.test(password) ? checkmark : cross}At least 1 uppercase letter (A-Z)`;
                lowercaseReq.innerHTML = `${/[a-z]/.test(password) ? checkmark : cross}At least 1 lowercase letter (a-z)`;
                numberReq.innerHTML = `${/[0-9]/.test(password) ? checkmark : cross}At least 1 number (0-9)`;
            });
        });
    </script>
</body>
</html>