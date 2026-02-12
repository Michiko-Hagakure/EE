<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

// Assuming you have 'vendor/autoload.php' for any other dependencies
require 'vendor/autoload.php'; 

$error_message = '';
$success_message = '';
$errors = [];

// Database connection details
$servername = "localhost:3307";
$username = "root";
$password = "";
$dbname = "lgu_energy_g2";

// Define a list of religions
$religions = [
    'ROMAN CATHOLIC', 'ISLAM', 'IGLESIA NI CRISTO', 'PROTESTANT (VARIOUS DENOMINATIONS)',
    'SEVENTH-DAY ADVENTIST', 'JEHOVAH\'S WITNESSES', 'BUDDHIST', 'HINDU',
    'AGNOSTIC', 'ATHEIST', 'BORN AGAIN CHRISTIAN', 'OTHER NON-CHRISTIAN', 'NO RELIGION'
];

// Define the list of valid areas
$valid_areas = ['AREA 1', 'AREA 2', 'AREA 3', 'AREA 4', 'AREA 5', 'AREA 6'];


// Function to generate a unique alphanumeric barcode
function generateUniqueBarcode($conn) {
    $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    $barcode_prefix = 'BC';
    $is_unique = false;
    $generated_barcode = null;

    while (!$is_unique) {
        $randomString = '';
        for ($i = 0; $i < 5; $i++) {
            $randomString .= $characters[rand(0, strlen($characters) - 1)];
        }
        $generated_barcode = $barcode_prefix . $randomString;

        $check_stmt = $conn->prepare("SELECT bar_code FROM users WHERE bar_code = ?");
        if ($check_stmt) {
            $check_stmt->bind_param("s", $generated_barcode);
            $check_stmt->execute();
            $check_stmt->store_result();
            if ($check_stmt->num_rows == 0) {
                $is_unique = true;
            }
            $check_stmt->close();
        } else {
            error_log("Database error during barcode check: " . $conn->error);
            return null;
        }
    }
    return $generated_barcode;
}

function generateSecureToken() {
    return bin2hex(random_bytes(32)); 
}

function getTokenExpiry() {
    return date('Y-m-d H:i:s', strtotime('+24 hours')); 
}

// PHPMailer implementation function - UPDATED SMTP DETAILS
function sendPasswordSetupEmail($recipient_email, $token, $first_name) {
    $mail = new PHPMailer(true);

    try {
        // Server settings (UPDATED based on your provided credentials)
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com'; // Gmail SMTP Host
        $mail->SMTPAuth   = true;
        $mail->Username   = 'lgu1.infrastructureutilities@gmail.com'; // Your Gmail Username
        $mail->Password   = 'kpyv rwvp tmxw zvoq'; // Your App Password
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587; 

        // Recipients (UPDATED 'From' address)
        $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'LGU Energy Admin');
        $mail->addAddress($recipient_email, $first_name);

        // Content
        $mail->isHTML(true);
        $mail->Subject = 'Account Password Setup for LGU Energy';
        
        // Setup link (UPDATED domain to your local host path)
        $setup_link = "http://localhost/capri/password-setup.php?token=" . urlencode($token); 
        
        $mail->Body    = "
            <html>
            <body>
                <h2>Welcome, " . htmlspecialchars($first_name) . "!</h2>
                <p>An account has been created for you as a resident. Your status is automatically <b>Approved</b>.</p>
                <p>Please click the link below to set up your password and access your account:</p>
                <p style='margin: 20px 0;'>
                    <a href='" . htmlspecialchars($setup_link) . "' style='background-color: #10B981; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; font-weight: bold;'>Set Up Your Password Now</a>
                </p>
                <p>If the button doesn't work, copy and paste the following link into your browser:</p>
                <p><small>" . htmlspecialchars($setup_link) . "</small></p>
                <p>This link will expire in 24 hours.</p>
                <p>Thank you.</p>
            </body>
            </html>
        ";
        $mail->AltBody = 'Your resident account has been created. Please use the following link to set your password: ' . $setup_link;

        $mail->send();
        return true;
    } catch (Exception $e) {
        // Log the error for debugging purposes
        error_log("PHPMailer Error: " . $mail->ErrorInfo);
        return false;
    }
}


if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    $first_name = filter_input(INPUT_POST, 'first_name', FILTER_SANITIZE_SPECIAL_CHARS);
    $middle_name = filter_input(INPUT_POST, 'middle_name', FILTER_SANITIZE_SPECIAL_CHARS) ?: NULL;
    $last_name = filter_input(INPUT_POST, 'last_name', FILTER_SANITIZE_SPECIAL_CHARS);
    $suffix = filter_input(INPUT_POST, 'suffix', FILTER_SANITIZE_SPECIAL_CHARS) ?: NULL;
    $birthdate = $_POST['birthdate'];
    $sex = filter_input(INPUT_POST, 'sex', FILTER_SANITIZE_SPECIAL_CHARS);
    $civil_status = filter_input(INPUT_POST, 'civil_status', FILTER_SANITIZE_SPECIAL_CHARS);
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $cellphone_number = filter_input(INPUT_POST, 'cellphone_number', FILTER_SANITIZE_NUMBER_INT);
    $house_number = filter_input(INPUT_POST, 'house_number', FILTER_SANITIZE_SPECIAL_CHARS);
    $street = filter_input(INPUT_POST, 'street', FILTER_SANITIZE_SPECIAL_CHARS);
    
    // Area now comes from dropdown, value is already capitalized
    $area = filter_input(INPUT_POST, 'area', FILTER_SANITIZE_SPECIAL_CHARS);
    
    $religion = filter_input(INPUT_POST, 'religion', FILTER_SANITIZE_SPECIAL_CHARS);
    
    // Token and Expiry Generation
    $password_token = generateSecureToken();
    $token_expiry = getTokenExpiry();
    
    $password_hashed = NULL; 
    $user_role = 'resident';
    $status = 'approved'; 

    if (empty($first_name)) $errors['first_name'] = "First Name is required.";
    if (empty($last_name)) $errors['last_name'] = "Last Name is required.";
    if (empty($birthdate)) $errors['birthdate'] = "Birthdate is required.";
    if (empty($sex)) $errors['sex'] = "Sex is required.";
    if (empty($civil_status)) $errors['civil_status'] = "Civil Status is required.";
    if (empty($email)) $errors['email'] = "Email is required.";
    if (empty($cellphone_number)) $errors['cellphone_number'] = "Cellphone Number is required.";
    if (empty($house_number)) $errors['house_number'] = "House Number is required.";
    if (empty($street)) $errors['street'] = "Street is required.";
    
    // Validation for Area
    if (empty($area) || !in_array($area, $valid_areas)) $errors['area'] = "Valid Area/Purok is required.";
    
    if (empty($religion)) $errors['religion'] = "Religion is required.";


    if (empty($errors)) {
        try {
            $conn = new mysqli($servername, $username, $password, $dbname);
            if ($conn->connect_error) {
                throw new Exception("Connection failed: " . $conn->connect_error);
            }

            // Check if email already exists
            $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 0) {
                $errors['email'] = "This email is already registered. Please use a different one.";
            }
            $stmt->close();
        } catch (Exception $e) {
            $error_message = "Database connection error: " . $e->getMessage();
            if (isset($conn)) $conn->close();
        }
    }


    if (empty($errors) && empty($error_message)) {
        
        $bar_code = generateUniqueBarcode($conn);

        try {
            // INSERT statement remains the same
            $stmt = $conn->prepare("INSERT INTO users (
                first_name, middle_name, last_name, suffix, birthdate, sex, civil_status, email, cellphone_number, 
                house_number, street, area, religion, 
                password, user_role, status, bar_code, 
                password_token, token_expiry
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 
                ?, ?, ?, ?, 
                ?, ?
            )");
            
            $stmt->bind_param("ssssssssissssssssss",
                $first_name,
                $middle_name,
                $last_name,
                $suffix,
                $birthdate,
                $sex,
                $civil_status,
                $email,
                $cellphone_number,
                $house_number,
                $street,
                $area, // Area is now from the validated dropdown
                $religion,
                $password_hashed, 
                $user_role,
                $status, 
                $bar_code,
                $password_token, 
                $token_expiry  
            );

            if ($stmt->execute()) {
                if (sendPasswordSetupEmail($email, $password_token, $first_name)) {
                    $success_message = "Resident account created successfully! Status is Approved and a password setup link has been emailed to " . htmlspecialchars($email) . ".";
                } else {
                    $success_message = "Resident account created successfully and is Approved, but there was an error sending the password setup email. Please check the PHPMailer configuration and logs for details.";
                }

            } else {
                $error_message = "Error: " . $stmt->error;
            }

            $stmt->close();
            if (isset($conn)) $conn->close();

        } catch (Exception $e) {
            $error_message = "Error: " . $e->getMessage();
            if (isset($conn)) $conn->close();
        }
    }

    if (!empty($errors)) {
        $error_message = "Please correct the errors below.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Resident - LGU Energy</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha512-SnH5WK+bZxgPHs44uWIX+LLMD/CD+vHMFXIlBlhD9ewfW08c2C4s3+zFSMXJ/QY/rD8E3G0R/h0K+hJ/yA7Ew==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <style>
        .required-label::after {
            content: " *";
            color: red;
            margin-left: 4px;
        }
        .error-message {
            color: red;
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }
    </style>
</head>
<body class="bg-gray-100 min-h-screen flex">
    
<?php 
// Assuming this file exists and contains the sidebar HTML
include 'admin-sidebar.php'; 
?>
    <div id="sidebar-overlay" class="fixed inset-0 bg-black opacity-50 z-30 hidden md:hidden"></div>

    <div class="flex-1 flex flex-col md:ml-64 transition-all duration-300">
        <header class="flex items-center justify-between p-4 bg-white shadow-md rounded-xl mb-6 mt-6 ml-6 mr-6">
             <div class="flex items-center space-x-2">
                <button id="sidebar-toggle" class="lg:hidden text-gray-700 p-2 focus:outline-none">
                    <i class="fa-solid fa-bars text-xl"></i>
                </button>
                <h1 class="text-xl sm:text-2xl font-bold text-gray-800"><i class="fas fa-user-plus mr-2 text-yellow-400"></i> Add New Resident</h1>
            </div>
        </header>

        <div class="mt-2 ml-6 mr-6">
                <a href="manage-resident.php" class="inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                    <i class="fas fa-arrow-left mr-2"></i>
                    Back
                </a>
            </div>

        <main class="p-6">
            <div class="container mx-auto">
                <div class="bg-white p-8 rounded-lg shadow-xl max-w-6xl mx-auto"> 
                    <h2 class="text-2xl font-bold text-gray-800 mb-6 text-center">Resident Registration Form (Admin Side)</h2>
                    
                    <?php if ($error_message): ?>
                        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
                            <span class="block sm:inline"><?= htmlspecialchars($error_message) ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($success_message): ?>
                        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4" role="alert">
                            <span class="block sm:inline"><?= htmlspecialchars($success_message) ?></span>
                        </div>
                    <?php endif; ?>

                    <form action="add_resident.php" method="POST">
                        <div class="space-y-8">
                            
                            <div class="border-b border-gray-200 pb-8">
                                <h3 class="text-lg font-semibold leading-6 text-gray-900 mb-4">1. Personal Details</h3>
                                
                                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
                                    <div>
                                        <label for="first_name" class="block text-sm font-medium text-gray-700 required-label">First Name</label>
                                        <input type="text" id="first_name" name="first_name" value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 p-2">
                                        <?php if (isset($errors['first_name'])): ?><p class="error-message"><?= $errors['first_name'] ?></p><?php endif; ?>
                                    </div>
                                    <div>
                                        <label for="middle_name" class="block text-sm font-medium text-gray-700">Middle Name (Optional)</label>
                                        <input type="text" id="middle_name" name="middle_name" value="<?= htmlspecialchars($_POST['middle_name'] ?? '') ?>" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 p-2">
                                    </div>
                                    <div>
                                        <label for="last_name" class="block text-sm font-medium text-gray-700 required-label">Last Name</label>
                                        <input type="text" id="last_name" name="last_name" value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 p-2">
                                        <?php if (isset($errors['last_name'])): ?><p class="error-message"><?= $errors['last_name'] ?></p><?php endif; ?>
                                    </div>
                                    <div>
                                        <label for="suffix" class="block text-sm font-medium text-gray-700">Suffix (Optional)</label>
                                        <input type="text" id="suffix" name="suffix" value="<?= htmlspecialchars($_POST['suffix'] ?? '') ?>" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 p-2">
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4 mt-6">
                                    <div>
                                        <label for="birthdate" class="block text-sm font-medium text-gray-700 required-label">Birthdate</label>
                                        <input type="date" id="birthdate" name="birthdate" value="<?= htmlspecialchars($_POST['birthdate'] ?? '') ?>" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 p-2">
                                        <?php if (isset($errors['birthdate'])): ?><p class="error-message"><?= $errors['birthdate'] ?></p><?php endif; ?>
                                    </div>
                                    <div>
                                        <label for="sex" class="block text-sm font-medium text-gray-700 required-label">Sex</label>
                                        <select id="sex" name="sex" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 p-2">
                                            <option value="">Select Sex</option>
                                            <option value="Male" <?= (($_POST['sex'] ?? '') === 'Male') ? 'selected' : '' ?>>Male</option>
                                            <option value="Female" <?= (($_POST['sex'] ?? '') === 'Female') ? 'selected' : '' ?>>Female</option>
                                        </select>
                                        <?php if (isset($errors['sex'])): ?><p class="error-message"><?= $errors['sex'] ?></p><?php endif; ?>
                                    </div>
                                    <div>
                                        <label for="civil_status" class="block text-sm font-medium text-gray-700 required-label">Civil Status</label>
                                        <select id="civil_status" name="civil_status" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 p-2">
                                            <option value="">Select Status</option>
                                            <option value="Single" <?= (($_POST['civil_status'] ?? '') === 'Single') ? 'selected' : '' ?>>Single</option>
                                            <option value="Married" <?= (($_POST['civil_status'] ?? '') === 'Married') ? 'selected' : '' ?>>Married</option>
                                            <option value="Widowed" <?= (($_POST['civil_status'] ?? '') === 'Widowed') ? 'selected' : '' ?>>Widowed</option>
                                            <option value="Separated" <?= (($_POST['civil_status'] ?? '') === 'Separated') ? 'selected' : '' ?>>Separated</option>
                                        </select>
                                        <?php if (isset($errors['civil_status'])): ?><p class="error-message"><?= $errors['civil_status'] ?></p><?php endif; ?>
                                    </div>
                                    <div>
                                        <label for="religion" class="block text-sm font-medium text-gray-700 required-label">Religion</label>
                                        <select id="religion" name="religion" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 p-2">
                                            <option value="">Select Religion</option>
                                            <?php foreach ($religions as $r): ?>
                                                <option value="<?= htmlspecialchars($r) ?>" <?= (($_POST['religion'] ?? '') === $r) ? 'selected' : '' ?>><?= htmlspecialchars($r) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php if (isset($errors['religion'])): ?><p class="error-message"><?= $errors['religion'] ?></p><?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="border-b border-gray-200 pb-8">
                                <h3 class="text-lg font-semibold leading-6 text-gray-900 mb-4">2. Address & Contact Details</h3>
                                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
                                    
                                    <div class="lg:col-span-1">
                                        <label for="cellphone_number" class="block text-sm font-medium text-gray-700 required-label">Cellphone Number</label>
                                        <input type="tel" id="cellphone_number" name="cellphone_number" value="<?= htmlspecialchars($_POST['cellphone_number'] ?? '') ?>" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 p-2" pattern="[0-9]{11}" placeholder="e.g., 09123456789" maxlength="11">
                                        <?php if (isset($errors['cellphone_number'])): ?><p class="error-message"><?= $errors['cellphone_number'] ?></p><?php endif; ?>
                                    </div>
                                    
                                    <div>
                                        <label for="house_number" class="block text-sm font-medium text-gray-700 required-label">House/Unit Number</label>
                                        <input type="text" id="house_number" name="house_number" value="<?= htmlspecialchars($_POST['house_number'] ?? '') ?>" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 p-2">
                                        <?php if (isset($errors['house_number'])): ?><p class="error-message"><?= $errors['house_number'] ?></p><?php endif; ?>
                                    </div>
                                    
                                    <div>
                                        <label for="street" class="block text-sm font-medium text-gray-700 required-label">Street</label>
                                        <input type="text" id="street" name="street" value="<?= htmlspecialchars($_POST['street'] ?? '') ?>" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 p-2">
                                        <?php if (isset($errors['street'])): ?><p class="error-message"><?= $errors['street'] ?></p><?php endif; ?>
                                    </div>
                                    
                                    <div>
                                        <label for="area" class="block text-sm font-medium text-gray-700 required-label">Area/Purok</label>
                                        <select id="area" name="area" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 p-2">
                                            <option value="">Select Area</option>
                                            <?php foreach ($valid_areas as $a): ?>
                                                <option value="<?= htmlspecialchars($a) ?>" <?= (($_POST['area'] ?? '') === $a) ? 'selected' : '' ?>><?= htmlspecialchars($a) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php if (isset($errors['area'])): ?><p class="error-message"><?= $errors['area'] ?></p><?php endif; ?>
                                    </div>

                                </div>
                            </div>

                            <div class="border-b border-gray-200 pb-8">
                                <h3 class="text-lg font-semibold leading-6 text-gray-900 mb-4">3. Account & Password Setup</h3>
                                
                                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                                    
                                    <div>
                                        <label for="email" class="block text-sm font-medium text-gray-700 required-label">Email Address</label>
                                        <input type="email" id="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring-green-500 p-2">
                                        <?php if (isset($errors['email'])): ?><p class="error-message"><?= $errors['email'] ?></p><?php endif; ?>
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700">Account Status</label>
                                        <input type="text" value="APPROVED (Automatic)" readonly class="mt-1 block w-full rounded-md border-gray-300 shadow-sm bg-green-50 focus:border-green-500 focus:ring-green-500 p-2 text-sm text-green-800 font-semibold">
                                    </div>
                                    
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 required-label">Password Setup Method</label>
                                        <input type="text" value="Email link (PHPMailer Integrated)" readonly class="mt-1 block w-full rounded-md border-gray-300 shadow-sm bg-yellow-50 focus:border-yellow-500 focus:ring-yellow-500 p-2 text-sm text-yellow-800">
                                        <p class="text-xs text-gray-500 mt-1">Token is saved in DB, and email is sent immediately.</p>
                                    </div>
                                    
                                </div>
                            </div>
                            
                            
                        </div>
                        
                        <div class="flex justify-center mt-10">
                            <button type="submit" class="w-full md:w-1/4 px-6 py-3 bg-green-600 text-white font-semibold rounded-lg shadow-md hover:bg-green-700 transition-colors duration-300 focus:outline-none focus:ring-2 focus:ring-yellow-500 focus:ring-offset-2">
                                Add Resident
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>

    <script>
        const sidebarToggle = document.getElementById('sidebar-toggle');
        const sidebar = document.getElementById('admin-sidebar');
        const overlay = document.getElementById('sidebar-overlay');
        
        if (sidebarToggle) {
            sidebarToggle.addEventListener('click', () => {
                const sidebar = document.getElementById('admin-sidebar'); 
                if (sidebar) {
                    sidebar.classList.toggle('-translate-x-full');
                    overlay.classList.toggle('hidden');
                }
            });
        }
        
        if (overlay) {
            overlay.addEventListener('click', () => {
                const sidebar = document.getElementById('admin-sidebar');
                if (sidebar) {
                    sidebar.classList.add('-translate-x-full');
                    overlay.classList.add('hidden');
                }
            });
        }

        document.addEventListener('DOMContentLoaded', () => {
            const successAlert = document.querySelector('.bg-green-100');
            if (successAlert) {
                setTimeout(() => {
                    successAlert.style.display = 'none';
                }, 3000); // 3000 milliseconds = 3 seconds
            }
        });
    </script>
</body>
</html>