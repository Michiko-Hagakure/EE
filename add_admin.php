<?php
// PHP registration logic for a new admin.

$error_message = '';
$success_message = '';

// Database connection details
$servername = "localhost:3307";
$username = "root";
$password = "";
$dbname = "lgu_energy_g2";

// Include PHPMailer classes from the PHPMailer-master folder
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

// IMPORTANT: Update this path if you placed the PHPMailer folder somewhere else
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

// Function to generate a random, secure password (not used in the current version as password is taken from form)
function generateSecurePassword($length = 10) {
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ!@#$%^&*()_+-=[]{}|;:,.<>?';
    $password = '';
    $character_count = strlen($characters);
    for ($i = 0; $i < $length; $i++) {
        $password .= $characters[random_int(0, $character_count - 1)];
    }
    return $password;
}

// Function to generate a unique barcode
function generateUniqueBarcode() {
    return 'LGU-ADMIN-' . uniqid();
}

// Check if the form was submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Sanitize and validate inputs
    $first_name = filter_input(INPUT_POST, 'first_name', FILTER_SANITIZE_SPECIAL_CHARS);
    $middle_name = filter_input(INPUT_POST, 'middle_name', FILTER_SANITIZE_SPECIAL_CHARS) ?: NULL; // Optional
    $last_name = filter_input(INPUT_POST, 'last_name', FILTER_SANITIZE_SPECIAL_CHARS);
    $suffix = filter_input(INPUT_POST, 'suffix', FILTER_SANITIZE_SPECIAL_CHARS) ?: NULL; // Optional
    $birthdate = $_POST['birthdate'];
    $sex = filter_input(INPUT_POST, 'sex', FILTER_SANITIZE_SPECIAL_CHARS);
    $cellphone_number = filter_input(INPUT_POST, 'cellphone_number', FILTER_SANITIZE_NUMBER_INT);
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password_plaintext = filter_input(INPUT_POST, 'password', FILTER_SANITIZE_SPECIAL_CHARS);

    // Validate required fields (first_name, last_name, sex, cellphone_number, email, password, birthdate)
    if (empty($first_name) || empty($last_name) || empty($sex) || empty($cellphone_number) || empty($email) || empty($password_plaintext) || empty($birthdate)) {
        $error_message = "Please fill in all required fields.";
    }

    // Check if email already exists
    if (empty($error_message)) {
        try {
            $conn = new mysqli($servername, $username, $password, $dbname);
            if ($conn->connect_error) {
                throw new Exception("Connection failed: " . $conn->connect_error);
            }

            $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 0) {
                $error_message = "This email is already registered. Please use a different one.";
            }
            $stmt->close();
        } catch (Exception $e) {
            $error_message = "Database error: " . $e->getMessage();
        }
    }

    if (empty($error_message)) {
        // Hash the password
        $password_hashed = password_hash($password_plaintext, PASSWORD_DEFAULT);

        // Generate barcode
        $bar_code = generateUniqueBarcode();

        // Set default values for other required/non-input fields in the 'users' table based on database schema
        $user_role = 'admin';
        $status = 'approved';
        $civil_status = 'N/A'; // Required field in DB
        $house_number = 'N/A'; // Required field in DB
        $street = 'N/A'; // Required field in DB
        $area = 'N/A'; // Required field in DB
        $religion = 'N/A'; // Required field in DB


        try {
            // Insert into database with user_role 'admin' and status 'approved'
            // Fields: first_name, middle_name, last_name, suffix, birthdate, sex, civil_status, email, cellphone_number, house_number, street, area, religion, password, user_role, status, bar_code
            $stmt = $conn->prepare("INSERT INTO users (
                first_name, middle_name, last_name, suffix, birthdate, sex, civil_status, email, cellphone_number, house_number, street, area, religion, password, user_role, status, bar_code
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");


            $stmt->bind_param("ssssssssissssssss",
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
                $area,
                $religion,
                $password_hashed,
                $user_role,
                $status,
                $bar_code
            );

            if ($stmt->execute()) {
                // Send email to the new admin
                $mail = new PHPMailer(true);
                try {
                    //Server settings
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = 'lgu1.infrastructureutilities@gmail.com'; // Your Gmail Username
                    $mail->Password   = 'kpyv rwvp tmxw zvoq'; // Your App Password
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;

                    //Recipients
                    $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Barangay Capri');
                    $mail->addAddress($email, $first_name . ' ' . $last_name);

                    //Content
                    $mail->isHTML(true);
                    $mail->Subject = 'Welcome! Your Barangay Capri Admin Account Has Been Created!';
                    $mail->Body    = "
                        <html>
                        <body>
                            <p>Hello $first_name,</p>
                            <p>Congratulations! Your Barangay Capri administrator account has been created successfully.</p>
                            <p>Here are your account details:</p>
                            <ul>
                                <li><strong>Email:</strong> $email</li>
                                <li><strong>Password:</strong> $password_plaintext</li>
                            </ul>
                            <p>For your security, please log in and change your password as soon as possible.</p>
                            <p>Thank you!</p>
                            <p>Barangay Capri Management</p>
                        </body>
                        </html>
                    ";

                    $mail->send();
                    $success_message = "Admin account created successfully! A welcome email with the password has been sent to $email.";
                } catch (Exception $e) {
                    $error_message = "Admin account created successfully, but the welcome email could not be sent. Mailer Error: {$mail->ErrorInfo}";
                }
            } else {
                $error_message = "Error: " . $stmt->error;
            }

            $stmt->close();
            $conn->close();

        } catch (Exception $e) {
            $error_message = "Error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Admin - LGU Energy</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            background-color: beige;
        }
        .required-label::after {
            content: " *";
            color: red;
            margin-left: 4px;
        }
    </style>
</head>
<body class="bg-gray-100 min-h-screen flex">
    
    <?php include 'admin-sidebar.php'; ?>

    <div id="sidebar-overlay" class="fixed inset-0 bg-black opacity-50 z-30 hidden md:hidden"></div>

    <div class="flex-1 flex flex-col md:ml-64 transition-all duration-300">
        <header class="flex items-center justify-between p-4 bg-white shadow-md rounded-xl mb-6 mt-6 ml-6 mr-6">
             <div class="flex items-center space-x-2">
                <button id="sidebar-toggle" class="lg:hidden text-gray-700 p-2 focus:outline-none">
                    <i class="fa-solid fa-bars text-xl"></i>
                </button>
                <h1 class="text-xl sm:text-2xl font-bold text-gray-800"><i class="fas fa-info-circle mr-2 text-yellow-400"></i> Add New Admin</h1>
            </div>
        </header>

            <div class="mb-6 mt-2 ml-6 mr-6">
                <a href="manage-resident.php" class="inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                    <i class="fas fa-arrow-left mr-2"></i>
                    Back
                </a>
            </div>

        <main class="p-6">
            <div class="container mx-auto">
                <div class="bg-white p-8 rounded-lg shadow-xl max-w-4xl mx-auto"> 
                    <h2 class="text-2xl font-bold text-gray-800 mb-6 text-center">Admin Registration Form</h2>
                    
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

                    <form action="add_admin.php" method="POST">
                        <div class="space-y-6">
                            <div class="border-b border-gray-200 pb-6">
                                <h3 class="text-lg font-semibold leading-6 text-gray-900 mb-4">Personal Details</h3>
                                
                                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
                                    <div>
                                        <label for="first_name" class="block text-sm font-medium text-gray-700 required-label">First Name</label>
                                        <input type="text" id="first_name" name="first_name" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring focus:ring-yellow-400 focus:ring-opacity-50 p-2">
                                    </div>
                                    <div>
                                        <label for="middle_name" class="block text-sm font-medium text-gray-700">Middle Name (Optional)</label>
                                        <input type="text" id="middle_name" name="middle_name" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring focus:ring-yellow-400 focus:ring-opacity-50 p-2">
                                    </div>
                                    <div>
                                        <label for="last_name" class="block text-sm font-medium text-gray-700 required-label">Last Name</label>
                                        <input type="text" id="last_name" name="last_name" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring focus:ring-yellow-400 focus:ring-opacity-50 p-2">
                                    </div>
                                    <div>
                                        <label for="suffix" class="block text-sm font-medium text-gray-700">Suffix (Optional)</label>
                                        <input type="text" id="suffix" name="suffix" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring focus:ring-yellow-400 focus:ring-opacity-50 p-2">
                                    </div>
                                </div>
                                
                                <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 mt-6">
                                    <div>
                                        <label for="birthdate" class="block text-sm font-medium text-gray-700 required-label">Birthdate</label>
                                        <input type="date" id="birthdate" name="birthdate" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring focus:ring-yellow-400 focus:ring-opacity-50 p-2">
                                    </div>
                                    <div>
                                        <label for="sex" class="block text-sm font-medium text-gray-700 required-label">Sex</label>
                                        <select id="sex" name="sex" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring focus:ring-yellow-400 focus:ring-opacity-50 p-2">
                                            <option value="">Select Sex</option>
                                            <option value="Male">Male</option>
                                            <option value="Female">Female</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-6">
                                <h3 class="text-lg font-semibold leading-6 text-gray-900 mb-4">Contact & Account</h3>
                                
                                <div class="grid grid-cols-1 gap-6 sm:grid-cols-3">
                                    <div>
                                        <label for="cellphone_number" class="block text-sm font-medium text-gray-700 required-label">Cellphone Number</label>
                                        <input type="tel" id="cellphone_number" name="cellphone_number" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring focus:ring-yellow-400 focus:ring-opacity-50 p-2" pattern="[0-9]{11}" placeholder="e.g., 09123456789" maxlength="11">
                                    </div>
                                    <div>
                                        <label for="email" class="block text-sm font-medium text-gray-700 required-label">Email Address</label>
                                        <input type="email" id="email" name="email" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring focus:ring-yellow-400 focus:ring-opacity-50 p-2">
                                    </div>
                                    <div>
                                        <label for="password" class="block text-sm font-medium text-gray-700 required-label">Password</label>
                                        <input type="password" id="password" name="password" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-green-500 focus:ring focus:ring-yellow-400 focus:ring-opacity-50 p-2">
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="flex justify-center mt-8">
                            <button type="submit" class="w-full md:w-1/3 px-6 py-3 bg-green-600 text-white font-semibold rounded-lg shadow-md hover:bg-green-700 transition-colors duration-300 focus:outline-none focus:ring-2 focus:ring-yellow-500 focus:ring-offset-2">
                                Add Admin
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Toggle mobile sidebar
        const sidebarToggle = document.getElementById('sidebar-toggle');
        const sidebar = document.getElementById('admin-sidebar');
        const overlay = document.getElementById('sidebar-overlay');
        // Note: Assumed admin-sidebar.php is included and contains an element with id='admin-sidebar'

        if (sidebarToggle) {
            sidebarToggle.addEventListener('click', () => {
                sidebar.classList.toggle('-translate-x-full');
                overlay.classList.toggle('hidden');
            });
        }
        
        // Close sidebar when overlay is clicked
        if (overlay) {
            overlay.addEventListener('click', () => {
                sidebar.classList.add('-translate-x-full');
                overlay.classList.add('hidden');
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