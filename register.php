<?php
include 'db.php';

// --- PHPMailer Classes ---
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Use the same paths found in your manage-resident.php
require 'vendor/autoload.php'; 
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';
// ----------------------------

$error_message = '';
$success_message = '';
$errors = [];

// Define a list of religions for the dropdown
$religions = [
    'ROMAN CATHOLIC', 'ISLAM', 'IGLESIA NI CRISTO', 'PROTESTANT (VARIOUS DENOMINATIONS)',
    'SEVENTH-DAY ADVENTIST', 'JEHOVAH\'S WITNESSES', 'BUDDHIST', 'HINDU',
    'AGNOSTIC', 'ATHEIST', 'BORN AGAIN CHRISTIAN', 'OTHER NON-CHRISTIAN', 'NO RELIGION'
];

// Define a list of accepted proof of residency documents
$proof_of_residency_types = [
    'MERALCO BILL/ELECTRICITY BILL',
    'WATER BILL (Maynilad, Manila Water, or Local Water District)',
    'INTERNET BILL (PLDT, Converge, Globe, etc.)',
    'CABLE BILL (Cignal, Sky Cable, etc.)'
];

// Function to generate a unique alphanumeric barcode
function generateUniqueBarcode($conn) {
    $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    $barcode_year_prefix = 'BC25'; 
    $is_unique = false;
    $generated_barcode = null;

    while (!$is_unique) {
        $randomString = '';
        for ($i = 0; $i < 4; $i++) { 
            $randomString .= $characters[rand(0, strlen($characters) - 1)];
        }
        $generated_barcode = $barcode_year_prefix . $randomString;

        $check_stmt = $conn->prepare("SELECT bar_code FROM users WHERE bar_code = ?");
        if ($check_stmt) {
            $check_stmt->bind_param("s", $generated_barcode);
            $check_stmt->execute();
            $check_stmt->store_result();
            if ($check_stmt->num_rows === 0) {
                $is_unique = true;
            }
            $check_stmt->close();
        } else {
            return null;
        }
    }
    return $generated_barcode;
}

// Function to handle single file upload with image validation
function handleFileUpload($fileInputName, $target_dir, &$attachment_name_var, &$errors) {
    if (isset($_FILES[$fileInputName]) && $_FILES[$fileInputName]['error'] == 0) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $file_mime_type = finfo_file($finfo, $_FILES[$fileInputName]['tmp_name']);
        finfo_close($finfo);

        if (!in_array($file_mime_type, $allowed_types)) {
            $errors[] = "Invalid file type for $fileInputName. Only JPG, JPEG, and PNG images are allowed.";
            return false;
        }

        $file_extension = pathinfo($_FILES[$fileInputName]['name'], PATHINFO_EXTENSION);
        $file_name = uniqid() . '.' . $file_extension;
        $target_file = $target_dir . $file_name;
        if (move_uploaded_file($_FILES[$fileInputName]['tmp_name'], $target_file)) {
            $attachment_name_var = $file_name;
            return true;
        } else {
            $errors[] = "Failed to upload file for $fileInputName. Please try again.";
            return false;
        }
    }
    return true; 
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $first_name = htmlspecialchars($_POST['first_name'] ?? '');
    $middle_name = htmlspecialchars($_POST['middle_name'] ?? '');
    $last_name = htmlspecialchars($_POST['last_name'] ?? '');
    $suffix = htmlspecialchars($_POST['suffix'] ?? 'N/A');
    $birthdate = htmlspecialchars($_POST['birthdate'] ?? '');
    $sex = htmlspecialchars($_POST['sex'] ?? '');
    $civil_status = htmlspecialchars($_POST['civil_status'] ?? '');
    $email = htmlspecialchars($_POST['email'] ?? '');
    $cellphone_number = htmlspecialchars($_POST['cellphone_number'] ?? '');
    $house_number = htmlspecialchars($_POST['house_number'] ?? '');
    $street = htmlspecialchars($_POST['street'] ?? '');
    $area = htmlspecialchars($_POST['area'] ?? '');
    $religion = htmlspecialchars($_POST['religion'] ?? '');
    $residency_status = htmlspecialchars($_POST['residency_status'] ?? ''); 
    $proof_of_residency_type = htmlspecialchars($_POST['proof_of_residency_type'] ?? '');

    // OCR result
    $is_verified = (isset($_POST['is_capri']) && $_POST['is_capri'] == "1") ? 1 : 0;
    $db_status = ($is_verified == 1) ? 'approved' : 'pending';
    $terms_agreed = isset($_POST['terms_agreed']);
    
    $proof_of_residency_attachment = null; 
    $rented_proof_attachment = null;
    $target_dir = "uploads/";

    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0777, true);
    }

    // Basic validation
    if (empty($first_name) || empty($last_name) || empty($email) || empty($cellphone_number) || empty($house_number) || empty($street) || empty($area) || empty($residency_status) || empty($proof_of_residency_type)) {
        $errors[] = "Please fill in all required fields.";
    } 

    if (empty($errors)) {
        // File Uploads
        handleFileUpload('proof_of_residency', $target_dir, $proof_of_residency_attachment, $errors);
        if ($residency_status === 'Rented') {
            handleFileUpload('rented_proof', $target_dir, $rented_proof_attachment, $errors);
        }

        if (empty($errors)) {
            // Check if email exists
            $check_stmt = $conn->prepare("SELECT email FROM users WHERE email = ?");
            $check_stmt->bind_param("s", $email);
            $check_stmt->execute();
            $check_stmt->store_result();

            if ($check_stmt->num_rows > 0) {
                $errors[] = "This email is already registered.";
            } else {
                // Generate unique data
                $barcode = generateUniqueBarcode($conn);
                $password_token = bin2hex(random_bytes(32)); // Create actual token
                $token_expiry = date('Y-m-d H:i:s', strtotime('+24 hours')); // Valid for 24 hours

                // PREPARE INSERT (Matching your Users table columns)
                $stmt = $conn->prepare("INSERT INTO users (first_name, middle_name, last_name, suffix, birthdate, sex, civil_status, email, cellphone_number, house_number, street, area, religion, residency_status, proof_of_residency_type_name, meralco_bill_attachment, rented_proof_attachment, bar_code, is_verified, status, password_token, token_expiry) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

                $stmt->bind_param("ssssssssssssssssssisss",
                    $first_name, $middle_name, $last_name, $suffix, $birthdate, $sex, $civil_status, $email, $cellphone_number, $house_number, $street, $area, $religion, $residency_status, $proof_of_residency_type, $proof_of_residency_attachment, $rented_proof_attachment, $barcode, $is_verified, $db_status, $password_token, $token_expiry
                );

               if ($stmt->execute()) {
    $status = ($is_verified == 1) ? "auto_success" : "success";

    // 1. DITO NATIN GINAGAWANG CAPITAL ANG UNANG LETRA
    // strtolower para maging small lahat, ucwords para sa First Letter capital
    $capitalized_name = ucwords(strtolower($first_name));

    // PHPMailer
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'lgu1.infrastructureutilities@gmail.com';
        $mail->Password   = 'kpyv rwvp tmxw zvoq';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Community Action for Conservation');
        
        // 2. PALITAN DIN DITO: Gamitin ang $capitalized_name para sa header ng email
        $mail->addAddress($email, $capitalized_name . ' ' . ucwords(strtolower($last_name)));
        $mail->isHTML(true);

        $email_footer = "
            <br><br>
            <p><strong>This is a system-generated email notification. Replies to this message are not monitored or answered.</strong></p>
            <p>Best Regards,</p>
            <p>Energy Efficiency Team</p>";

        if ($is_verified == 1) {
            $mail->Subject = 'Setup Your Account Password - EE&CM';
            $setup_link = "http://localhost/capri/password-setup.php?token=" . $password_token;
            
            $mail->Body = "
                <div style='font-family: Arial, sans-serif;'>
                    <h3>Registration Successful!</h3>
                    <p>Hello <strong>$capitalized_name</strong>, your account has been verified.</p>
                    <p>Kindly use the link below to set up your password and gain access to the portal.</p>
                    <p><a href='$setup_link' style='background: #28a745; color: white; padding: 12px 20px; text-decoration: none; border-radius: 5px; display: inline-block; font-weight: bold;'>SET UP PASSWORD NOW</a></p>
                    <p>If the button doesn't work, click this link: $setup_link</p>
                    $email_footer
                </div>";
        } else {
            $mail->Subject = 'Registration Received Pending - EE&CM';
            $mail->Body = "
                <div style='font-family: Arial, sans-serif;'>
                    <h3>Hello $capitalized_name!</h3>
                    <p>Thank you for registering. Your status is currently <strong>Pending</strong>.</p>
                    <p>Please go to the barangay hall with your ID or proof of residency for account verification.</p>
                    $email_footer
                </div>";
        }
        $mail->send();
    } catch (Exception $e) {
        error_log("Mail Error: " . $mail->ErrorInfo);
    }


                    header("Location: register.php?status=" . $status);
                    exit();
                } else {
                    $error_message = "Error: " . $stmt->error;
                }
                $stmt->close();
            }
            $check_stmt->close();
        }
    }
}

// Check for status messages
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'auto_success') {
        $success_message = "Registration successful! You need to open your gmail account to create your password!";
    } else if ($_GET['status'] == 'success') {
        $success_message = "Registration successful! Please go to the barangay for account verification.";
    }
}
?>


<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration | EE&CM</title>
    <link rel="icon" type="image/png" href="logo.jpg" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&family=Inter:wght@400;500;600;700&family=Merriweather:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js"></script>

    <style>
        /* Shared Design from registration-process.php */
        body, html {
            margin: 0;
            font-family: 'Inter', sans-serif;
            background-color: #00473e;
            min-height: 100vh;
        }

        .top-official-banner {
            position: fixed;
            top: 0; left: 0; width: 100%; height: 40px;
            background: linear-gradient(to right, #337b26, #d8f687);
            display: flex; align-items: center; justify-content: center;
            z-index: 1000; box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .banner-content {
            font-family: 'Merriweather', serif;
            font-size: 0.85rem; font-weight: 700; color: #14450e;
            display: flex; align-items: center; gap: 8px;
        }

        .media-background {
            position: fixed;
            top: 0; left: 0; width: 100%; height: 100%;
            z-index: 1;
        }
        .media-background img {
            width: 100%; height: 100%;
            object-fit: cover;
            filter: brightness(0.4) blur(8px);
            transform: scale(1.05);
        }

        .main-wrapper {
            position: relative;
            z-index: 10;
            display: flex; align-items: center; justify-content: center;
            padding: 80px 20px 40px 20px;
        }

        /* Glassmorphism Register Card */
        .register-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(15px);
            border-radius: 30px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            max-width: 1000px;
            width: 100%;
            border: 3px solid #659800; /* Signature Green Border */
            overflow: hidden;
            animation: slideUp 0.6s ease-out;
        }

        @keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }

        .section-header {
            color: #0f4d0e;
            border-left: 4px solid #3aab09;
            padding-left: 12px;
            margin-bottom: 20px;
            font-weight: 800;
            font-family: 'Merriweather', serif;
        }

        .input-field {
            width: 100%; padding: 0.65rem;
            border: 1px solid #d1d5db; border-radius: 12px;
            background-color: #f9fafb; font-size: 0.875rem;
            transition: all 0.2s;
        }

        .input-field:focus {
            border-color: #337b26; box-shadow: 0 0 0 3px rgba(51, 123, 38, 0.2);
            outline: none; background-color: #fff;
        }

        .submit-button {
            background: linear-gradient(135deg, #0f4d0e, #3aab09);
            color: #ffffff; border-radius: 16px;
            font-weight: 800; padding: 1rem; width: 100%;
            transition: all 0.3s ease; cursor: pointer; border: none;
            text-transform: uppercase; letter-spacing: 1px;
        }

        .submit-button:hover {
            transform: translateY(-2px); box-shadow: 0 10px 20px rgba(58, 171, 9, 0.3);
        }

        /* Logic classes kept for your JS */
        .check-icon.valid { color: #22c55e; }
        .check-icon.invalid { color: #ef4444; }
        .hidden { display: none; }
        .is-hidden { opacity: 0; max-height: 0; }
        
        /* Modal Styles */
        .modal-overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(0,0,0,0.8); z-index: 2000;
            display: none; /* Hidden by default */
            align-items: center; justify-content: center;
        }
        .modal-overlay.show {
            display: flex; /* Show when this class is added */
        }
        .modal-content {
            background: white; padding: 2rem; border-radius: 20px; max-width: 500px; width: 90%;
        }
    </style>
</head>

<body>
    <div class="top-official-banner">
        <div class="banner-content">
            <i class="fas fa-shield-alt"></i>
            <span>Local Government Unit 1 - Resident Registration Portal</span>
        </div>
    </div>

    <div class="media-background">
        <img src="background.png" alt="Background">
    </div>

    <div class="main-wrapper">
        <div class="register-card p-8 md:p-12">
            <div class="text-center mb-10">
                <h2 class="text-3xl font-extrabold text-emerald-950" style="font-family: 'Merriweather';">Create Your Account</h2>
                <div class="h-1.5 w-20 bg-emerald-600 mx-auto mt-2 rounded-full"></div>
            </div>

            <?php if (!empty($error_message)): ?>
                <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-r-lg text-sm">
                    <?php echo $error_message; ?>
                </div>
            <?php endif; ?>

            <form id="registrationForm" action="register.php" method="POST" enctype="multipart/form-data" class="space-y-10">
                
                <section>
                    <h3 class="section-header uppercase tracking-wider text-sm">Personal Details</h3>
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div class="md:col-span-2">
                            <label for="first_name" class="block text-xs font-bold text-gray-700 mb-1">First Name <i class="check-icon fas fa-check-circle valid hidden"></i></label>
                            <input type="text" id="first_name" name="first_name" required class="input-field uppercase" value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>">
                        </div>
                        <div class="md:col-span-1">
                            <label for="middle_name" class="block text-xs font-bold text-gray-700 mb-1">Middle Name <i class="check-icon fas fa-check-circle valid hidden"></i></label>
                            <input type="text" id="middle_name" name="middle_name" class="input-field uppercase" value="<?php echo htmlspecialchars($_POST['middle_name'] ?? ''); ?>">
                        </div>
                        <div class="md:col-span-1">
                            <label for="last_name" class="block text-xs font-bold text-gray-700 mb-1">Last Name <i class="check-icon fas fa-check-circle valid hidden"></i></label>
                            <input type="text" id="last_name" name="last_name" required class="input-field uppercase" value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>">
                        </div>
                        
                        <div>
                            <label for="suffix" class="block text-xs font-bold text-gray-700 mb-1">Suffix</label>
                            <select id="suffix" name="suffix" class="input-field">
                                <option value="">None</option>
                                <option value="Jr." <?php echo ($_POST['suffix'] ?? '') == 'Jr.' ? 'selected' : ''; ?>>JR.</option>
                                <option value="Sr." <?php echo ($_POST['suffix'] ?? '') == 'Sr.' ? 'selected' : ''; ?>>SR.</option>
                                <option value="III" <?php echo ($_POST['suffix'] ?? '') == 'III' ? 'selected' : ''; ?>>III</option>
                            </select>
                        </div>
                        <div>
                            <label for="birthdate" class="block text-xs font-bold text-gray-700 mb-1">Birthdate <i class="check-icon fas fa-check-circle valid hidden"></i></label>
                            <input type="date" id="birthdate" name="birthdate" required class="input-field" value="<?php echo htmlspecialchars($_POST['birthdate'] ?? ''); ?>">
                        </div>
                        <div>
                            <label for="sex" class="block text-xs font-bold text-gray-700 mb-1">Sex <i class="check-icon fas fa-check-circle valid hidden"></i></label>
                            <select id="sex" name="sex" required class="input-field">
                                <option value="">Select</option>
                                <option value="Male" <?php echo ($_POST['sex'] ?? '') == 'Male' ? 'selected' : ''; ?>>MALE</option>
                                <option value="Female" <?php echo ($_POST['sex'] ?? '') == 'Female' ? 'selected' : ''; ?>>FEMALE</option>
                            </select>
                        </div>
                        <div>
                            <label for="civil_status" class="block text-xs font-bold text-gray-700 mb-1">Civil Status <i class="check-icon fas fa-check-circle valid hidden"></i></label>
                            <select id="civil_status" name="civil_status" required class="input-field">
                                <option value="">Select</option>
                                <option value="Single" <?php echo ($_POST['civil_status'] ?? '') == 'Single' ? 'selected' : ''; ?>>SINGLE</option>
                                <option value="Married" <?php echo ($_POST['civil_status'] ?? '') == 'Married' ? 'selected' : ''; ?>>MARRIED</option>
                            </select>
                        </div>
                    </div>
                </section>

                <section>
                    <h3 class="section-header uppercase tracking-wider text-sm">Contact & Background</h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="md:col-span-1">
                            <label for="email" class="block text-xs font-bold text-gray-700 mb-1">Email <i class="check-icon fas fa-check-circle valid hidden"></i></label>
                            <input type="email" id="email" name="email" required class="input-field" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                        </div>
                        <div>
                            <label for="cellphone_number" class="block text-xs font-bold text-gray-700 mb-1">Mobile # <i class="check-icon fas fa-check-circle valid hidden"></i></label>
                            <input type="text" id="cellphone_number" name="cellphone_number" required class="input-field" placeholder="09XXXXXXXXX" maxlength="11" value="<?php echo htmlspecialchars($_POST['cellphone_number'] ?? ''); ?>">
                        </div>
                        <div>
                            <label for="religion" class="block text-xs font-bold text-gray-700 mb-1">Religion <i class="check-icon fas fa-check-circle valid hidden"></i></label>
                            <select id="religion" name="religion" required class="input-field">
                                <option value="">Select Religion</option>
                                <?php foreach ($religions as $r): ?>
                                    <option value="<?php echo htmlspecialchars($r); ?>" <?php echo ($_POST['religion'] ?? '') == $r ? 'selected' : ''; ?>><?php echo htmlspecialchars($r); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </section>

                <section>
                    <h3 class="section-header uppercase tracking-wider text-sm">Address & Residency</h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                        <div>
                            <label for="house_number" class="block text-xs font-bold text-gray-700 mb-1">House # <i class="check-icon fas fa-check-circle valid hidden"></i></label>
                            <input type="text" id="house_number" name="house_number" required class="input-field uppercase" value="<?php echo htmlspecialchars($_POST['house_number'] ?? ''); ?>">
                        </div>
                        <div>
                            <label for="street" class="block text-xs font-bold text-gray-700 mb-1">Street <i class="check-icon fas fa-check-circle valid hidden"></i></label>
                            <input type="text" id="street" name="street" required class="input-field uppercase" value="<?php echo htmlspecialchars($_POST['street'] ?? ''); ?>">
                        </div>
                        <div>
                            <label for="area" class="block text-xs font-bold text-gray-700 mb-1">Area <i class="check-icon fas fa-check-circle valid hidden"></i></label>
                            <select id="area" name="area" required class="input-field">
                                <option value="">Select Area</option>
                                <option value="AREA 1" <?php echo ($_POST['area'] ?? '') == 'AREA 1' ? 'selected' : ''; ?>>AREA 1</option>
                                <option value="AREA 2" <?php echo ($_POST['area'] ?? '') == 'AREA 2' ? 'selected' : ''; ?>>AREA 2</option>
                                <option value="AREA 3" <?php echo ($_POST['area'] ?? '') == 'AREA 3' ? 'selected' : ''; ?>>AREA 3</option>
                                <option value="AREA 4" <?php echo ($_POST['area'] ?? '') == 'AREA 4' ? 'selected' : ''; ?>>AREA 4</option>
                                <option value="AREA 5" <?php echo ($_POST['area'] ?? '') == 'AREA 5' ? 'selected' : ''; ?>>AREA 5</option>
                                <option value="AREA 6" <?php echo ($_POST['area'] ?? '') == 'AREA 6' ? 'selected' : ''; ?>>AREA 6</option>
                            </select>
                        </div>
                    </div>

                    <div class="bg-gray-50 p-6 rounded-2xl border border-gray-200">
                        <div class="mb-6">
                            <label class="block text-xs font-bold text-gray-700 mb-2">Residency Status</label>
                            <div class="flex gap-6">
                                <label class="flex items-center cursor-pointer">
                                    <input type="radio" name="residency_status" id="status_owned" value="Owned" class="w-4 h-4 accent-emerald-600" <?php echo ($_POST['residency_status'] ?? '') == 'Owned' ? 'checked' : ''; ?> required>
                                    <span class="ml-2 text-sm font-semibold">Owned</span>
                                </label>
                                <label class="flex items-center cursor-pointer">
                                    <input type="radio" name="residency_status" id="status_rented" value="Rented" class="w-4 h-4 accent-emerald-600" <?php echo ($_POST['residency_status'] ?? '') == 'Rented' ? 'checked' : ''; ?>>
                                    <span class="ml-2 text-sm font-semibold">Rented</span>
                                </label>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label for="proof_of_residency_type" class="block text-xs font-bold text-gray-700 mb-1">Proof Type</label>
                                <select id="proof_of_residency_type" name="proof_of_residency_type" required class="input-field">
                                    <option value="">Select Proof Type</option>
                                    <?php foreach ($proof_of_residency_types as $p): ?>
                                        <option value="<?php echo htmlspecialchars($p); ?>"><?php echo htmlspecialchars($p); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="proof_of_residency" class="block text-xs font-bold text-gray-700 mb-1">Upload Image (OCR Scanner)</label>
                                <input type="file" id="proof_of_residency" name="proof_of_residency" required class="block w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-xs file:font-bold file:bg-emerald-100 file:text-emerald-700 hover:file:bg-emerald-200">
                            </div>
                        </div>

                        <div id="rentedProofDiv" class="mt-4 <?php echo (($_POST['residency_status'] ?? '') == 'Rented') ? '' : 'is-hidden hidden'; ?>">
                            <label for="rented_proof" class="block text-xs font-bold text-gray-700 mb-1">Landlord Authorization/Contract</label>
                            <input type="file" id="rented_proof" name="rented_proof" class="block w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-xs file:font-bold file:bg-emerald-100 file:text-emerald-700 hover:file:bg-emerald-200">
                        </div>
                    </div>
                </section>

                <input type="hidden" name="is_capri" id="is_capri" value="0">

                <div class="pt-8 border-t border-gray-100">
                    <label class="flex items-start mb-6 cursor-pointer">
                        <input type="checkbox" id="terms_checkbox" name="terms_agreed" class="mt-1 w-4 h-4 accent-emerald-600" required>
                        <span class="ml-3 text-xs text-gray-600 leading-relaxed">
                            I accept the <a href="#" id="terms_link" class="text-emerald-700 font-bold underline">Terms & Privacy Policy</a> of Barangay Capri and certify all data is correct.
                        </span>
                    </label>

                    <button type="button" id="submitFormBtn" class="submit-button">
                        Register Now
                    </button>
                    
                    <div class="text-center mt-6">
                        <a href="login.php" class="text-xs font-bold text-emerald-800 hover:underline uppercase tracking-widest">
                            Already registered? Log in
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <?php if (!empty($success_message)): ?>
        <div id="successModal" class="modal-overlay">
            <div class="modal-content">
                <div class="modal-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <h2 class="text-xl font-bold text-emerald-950 mb-1 merriweather-font">Registration Successful!</h2>
                <p class="text-gray-700 text-sm mb-4 merriweather-font"><?php echo $success_message; ?></p>
                <div class="flex flex-col space-y-2">
                    <button onclick="window.location.href='login.php'" class="w-full py-2 px-4 rounded-md bg-yellow-400 text-emerald-950 font-bold hover:bg-yellow-300 transition-colors duration-200 shadow-md text-sm merriweather-font">
                        Okay
                    </button>
                  
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div id="confirmationModal" class="modal-overlay">
        <div class="modal-content text-left !max-w-6xl">
            <h2 class="text-xl font-bold text-emerald-950 mb-2">Review your information</h2>
            <p class="text-gray-700 mb-4 text-xs">Please check your details below. If everything is correct, click Proceed.</p>
            <div id="summaryContent" class="summary-info"></div>
            <div class="flex justify-between gap-4 mt-6">
                <button id="cancelBtn" class="flex-1 py-1.5 px-3 rounded-md bg-gray-300 text-gray-800 font-bold hover:bg-gray-400 transition-colors duration-200 text-xs">Cancel</button>
                <button id="proceedBtn" class="flex-1 py-1.5 px-3 rounded-md bg-yellow-400 text-emerald-950 font-bold hover:bg-yellow-300 transition-colors duration-200 text-xs">Proceed</button>
            </div>
        </div>
    </div>

    <div id="loadingModal" class="modal-overlay" style="display:none;">
        <div class="modal-content text-center">
            <div class="flex justify-center items-center mb-4">
                <div class="spinner"></div>
            </div>
            <p class="text-gray-700 text-sm merriweather-font">Registering your account, please wait...</p>
        </div>
    </div>

    <div id="privacyModal" class="modal-overlay" style="display:none;">
        <div class="modal-content text-left !max-w-2xl">
<h2 class="text-xl font-bold text-emerald-950 mb-3 merriweather-font">Energy Efficiency System: Terms and Policy Agreement</h2>
<div class="text-gray-700 text-xs space-y-3 mb-4 max-h-80 overflow-y-auto pr-4 merriweather-font">
    <p><strong>1. Acceptance and Scope:</strong> By using the Energy Efficiency and Conservation Management System you agree to this entire Agreement. The system is designed by LGU 1 to monitor energy consumption, promote efficiency, and support sustainability programs through AI-assisted analysis.</p>
    <p><strong>2. Data Collection and Usage:</strong> We collect personal information (name, household details) and energy consumption records (kWh data, billing estimates). This data is used solely for governance, energy management, and research purposes, including generating community reports and supporting sustainability policies. Unauthorized or commercial use is strictly prohibited.</p>
    <p><strong>3. Data Privacy and Security:</strong> We comply with the Data Privacy Act of 2012 (RA 10173). Your data is stored securely in an encrypted database, and access is limited to authorized LGU personnel. Data will not be shared with third parties without your prior consent, except for legitimate LGU projects.</p>
    <p><strong>4. User Rights:</strong> You have the right to access, correct, or request deletion of your personal data stored in the System. You also have the right to withdraw consent for data collection, which may limit your access to System features. Please coordinate with the LGU office to exercise these rights.</p>
    <p><strong>5. User Responsibility:</strong> You agree to provide accurate information use the system only for its intended civic/educational purpose, and protect your login credentials. You must report any system errors or suspicious activity to the LGU administrator.</p>
    <p><strong>6. Intellectual Property and Liability:</strong> All system components, including software and AI models, are the intellectual property of LGU 1 and its developers. The LGU is not liable for discrepancies in energy forecasts or decisions made based on reports, as these are estimates.</p>
    <p><strong>7. Amendments:</strong> LGU 1 reserves the right to modify this Agreement at any time. Updates will be communicated through the system interface or official LGU announcements.</p>
    <p><strong>8. Acceptance:</strong> By proceeding with the registration/login, you confirm that you have read, understood, and agreed to the full terms of this Agreement.</p>
</div>
            <button id="closePrivacyModal" class="w-full py-2 px-4 rounded-md bg-yellow-400 text-emerald-950 font-bold hover:bg-yellow-300 transition-colors duration-200 text-sm merriweather-font">Close</button>
        </div>
    </div>
    
    <div id="termsErrorModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-icon">
                <i class="fas fa-exclamation-triangle text-red-500"></i>
            </div>
            <h2 class="text-xl font-bold text-emerald-950 mb-2 merriweather-font">Action Required</h2>
            <p class="text-gray-700 text-sm mb-4 merriweather-font">You must agree to the Terms & Privacy Policy to proceed with registration.</p>
            <button id="closeTermsErrorModal" class="w-full py-2 px-4 rounded-md bg-yellow-400 text-emerald-950 font-bold hover:bg-yellow-300 transition-colors duration-200 shadow-md text-sm merriweather-font">OK</button>
        </div>
    </div>

    <div id="errorModal" class="modal-overlay">
        <div class="modal-content text-left !max-w-md">
            <div class="modal-icon text-red-500">
                <i class="fas fa-times-circle"></i>
            </div>
            <h2 class="text-xl font-bold text-red-800 mb-2 merriweather-font">Validation Errors</h2>
            <p class="text-gray-700 mb-4 text-sm merriweather-font">Please correct the following issues:</p>
            <ul id="errorList" class="list-disc list-inside text-red-600 text-xs space-y-1 mb-4 merriweather-font">
                </ul>
            <button onclick="document.getElementById('errorModal').classList.remove('show');" class="w-full py-2 px-4 rounded-md bg-yellow-400 text-emerald-950 font-bold hover:bg-yellow-300 transition-colors duration-200 shadow-md text-sm merriweather-font">Close</button>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div id="serverErrorModal" class="modal-overlay show">
            <div class="modal-content text-left !max-w-md">
                <div class="modal-icon text-red-500">
                    <i class="fas fa-times-circle"></i>
                </div>
                <h2 class="text-xl font-bold text-red-800 mb-2 merriweather-font">Validation Errors</h2>
                <p class="text-gray-700 mb-4 text-sm merriweather-font">Please correct the following issues:</p>
                <ul class="list-disc list-inside text-red-600 text-xs space-y-1 mb-4 merriweather-font">
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
                <button onclick="document.getElementById('serverErrorModal').classList.remove('show');" class="w-full py-2 px-4 rounded-md bg-yellow-400 text-emerald-950 font-bold hover:bg-yellow-300 transition-colors duration-200 shadow-md text-sm merriweather-font">Close</button>
            </div>
        </div>
    <?php endif; ?>

    <!-- OCR Success Modal -->
    <div id="ocrSuccessModal" class="modal-overlay">
        <div class="modal-content text-center !max-w-md">
            <div class="modal-icon text-green-500">
                <i class="fas fa-check-circle"></i>
            </div>
            <h2 class="text-xl font-bold text-green-800 mb-2 merriweather-font">Document Verified!</h2>
            <p class="text-gray-700 mb-4 text-sm merriweather-font">Your CAPRI document has been successfully scanned and verified. Your account will be auto-approved.</p>
            <button id="closeOcrSuccessModal" class="w-full py-2 px-4 rounded-md bg-yellow-400 text-emerald-950 font-bold hover:bg-yellow-300 transition-colors duration-200 shadow-md text-sm merriweather-font">OK</button>
        </div>
    </div>

    <!-- OCR Not Found Modal -->
    <div id="ocrNotFoundModal" class="modal-overlay">
        <div class="modal-content text-center !max-w-md">
            <div class="modal-icon text-yellow-500">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h2 class="text-xl font-bold text-yellow-800 mb-2 merriweather-font">CAPRI Not Detected</h2>
            <p class="text-gray-700 mb-4 text-sm merriweather-font">We couldn't find "CAPRI" text in your document. Your registration will require manual approval by an admin.</p>
            <button id="closeOcrNotFoundModal" class="w-full py-2 px-4 rounded-md bg-yellow-400 text-emerald-950 font-bold hover:bg-yellow-300 transition-colors duration-200 shadow-md text-sm merriweather-font">OK</button>
        </div>
    </div>

    <script>
        $(document).ready(function() {
            // Function to handle icons next to labels
            function toggleIcons(element) {
                const value = element.val();
                let isValid = false;

                if (element.attr('id') === 'cellphone_number') {
                    // ➡️ FIX 2: Updated regex for 09 start and 11 total digits
                    const phoneRegex = /^09[0-9]{9}$/; 
                    isValid = phoneRegex.test(value);
                } else if (element.is('select') || element.attr('type') === 'date' || element.attr('id') === 'email') {
                    isValid = value.trim() !== '';
                } else if (element.attr('type') === 'file') {
                    // Check file attachment separately for its input icon
                    const isRentedProof = element.attr('id') === 'rented_proof';
                    const isRented = $('#status_rented').is(':checked');
                    
                    if (isRentedProof && !isRented) {
                        isValid = true;
                    } else {
                        isValid = element[0].files.length > 0;
                    }
                } else if (element.attr('id') === 'last_name' || (element.attr('id') === 'middle_name' && value.trim() !== '')) {
                    isValid = value.trim().length >= 2;
                } else if (element.attr('id') === 'suffix') {
                     isValid = true;
                } else if (element.attr('name') === 'residency_status') {
                     isValid = $('input[name="residency_status"]:checked').length > 0;
                     const validIcon = $('#residency-icon-valid');
                     const invalidIcon = $('#residency-icon-invalid');
                     if (isValid) {
                         validIcon.removeClass('hidden');
                         invalidIcon.addClass('hidden');
                     } else {
                         validIcon.addClass('hidden');
                         invalidIcon.addClass('hidden');
                     }
                     return;
                } else {
                    isValid = value.trim() !== '';
                }

                const label = $(`label[for='${element.attr('id')}']`);
                const validIcon = label.find('.check-icon.valid');
                const invalidIcon = label.find('.check-icon.invalid');

                if (isValid) {
                    validIcon.removeClass('hidden');
                    if (invalidIcon.length) {
                        invalidIcon.addClass('hidden');
                    }
                } else if (value.trim() !== '' && !isValid) {
                    if (validIcon.length) {
                        validIcon.addClass('hidden');
                    }
                    if (invalidIcon.length) {
                        invalidIcon.removeClass('hidden');
                    }
                } else {
                    if (validIcon.length) {
                        validIcon.addClass('hidden');
                    }
                    if (invalidIcon.length) {
                        invalidIcon.addClass('hidden');
                    }
                }
            }
            
            // Function to manage Rented Proof visibility with transition
            function toggleRentedProof() {
                const isRented = $('#status_rented').is(':checked');
                const rentedProofDiv = $('#rentedProofDiv');
                const rentedProofInput = $('#rented_proof');
                
                if (isRented) {
                    rentedProofDiv.removeClass('hidden');
                    setTimeout(() => {
                        rentedProofDiv.removeClass('is-hidden');
                    }, 10); 
                    rentedProofInput.prop('required', true);
                } else {
                    rentedProofDiv.addClass('is-hidden');
                    setTimeout(() => {
                        rentedProofDiv.addClass('hidden');
                    }, 400); 
                    rentedProofInput.prop('required', false);
                    rentedProofInput.val(''); 
                }

                toggleIcons(rentedProofInput);
            }

            // Bind event listeners to all relevant fields
            $('input, select').on('keyup blur change', function() {
                toggleIcons($(this));
            });
            $('input[type="file"]').on('change', function() {
                toggleIcons($(this));
            });
            $('input[name="residency_status"]').on('change', function() {
                toggleIcons($(this));
                toggleRentedProof();
            });
            
            // Initial check on page load to display icons for pre-filled data
            $('input, select').each(function() {
                toggleIcons($(this));
            });
            $('input[type="file"]').each(function() {
                toggleIcons($(this));
            });
            
            // Live Email Check using AJAX - Only triggers when @gmail.com is detected
            $('#email').on('blur keyup', function() {
                var email = $(this).val();
                var label = $(`label[for='${$(this).attr('id')}']`);
                var validIcon = label.find('.check-icon.valid');

                // Only check if email contains @gmail.com
                if (email !== '' && email.includes('@gmail.com')) {
                    $.ajax({
                        url: 'check_email.php',
                        method: 'POST',
                        data: { email: email },
                        success: function(response) {
                            var trimmedResponse = response.trim();
                            
                            if (trimmedResponse === 'exists') {
                                $('#email').addClass('error-field');
                                $('#email').next('.field-error-message').remove(); 
                                $('#email').after('<p class="field-error-message merriweather-font">This email is already registered.</p>');
                                validIcon.addClass('hidden'); 
                            } else if (trimmedResponse === 'not_exists') {
                                $('#email').removeClass('error-field');
                                $('#email').next('.field-error-message').remove();
                                validIcon.removeClass('hidden'); 
                            } else if (trimmedResponse === 'invalid_format') {
                                $('#email').addClass('error-field');
                                $('#email').next('.field-error-message').remove(); 
                                $('#email').after('<p class="field-error-message merriweather-font">Invalid email format.</p>');
                                validIcon.addClass('hidden');
                            }
                            // 'waiting' status - do nothing, just wait for @gmail.com
                        }
                    });
                } else {
                    // If @gmail.com is not present, clear any error messages and hide checkmark
                    $('#email').removeClass('error-field');
                    $('#email').next('.field-error-message').remove();
                    validIcon.addClass('hidden');
                }
            });

            // --- Double Check & Privacy Policy Functionality ---
            const form = document.getElementById('registrationForm');
            const submitBtn = document.getElementById('submitFormBtn');
            const termsCheckbox = document.getElementById('terms_checkbox');
            const confirmModal = document.getElementById('confirmationModal');
            const loadingModal = document.getElementById('loadingModal');
            const privacyModal = document.getElementById('privacyModal');
            const termsErrorModal = document.getElementById('termsErrorModal');
            const errorModal = document.getElementById('errorModal');
            const errorList = document.getElementById('errorList');
            const summaryContent = document.getElementById('summaryContent');
            const proceedBtn = document.getElementById('proceedBtn');
            const cancelBtn = document.getElementById('cancelBtn');
            const termsLink = document.getElementById('terms_link');
            const closePrivacyModalBtn = document.getElementById('closePrivacyModal');
            const closeTermsErrorModalBtn = document.getElementById('closeTermsErrorModal');

            submitBtn.addEventListener('click', function(event) {
                let errors = [];
                // Clear previous error styles
                $('.error-field').removeClass('error-field'); 
                $('.field-error-message').remove();

                // Client-side validation
                // Check all required fields (using jQuery selector)
                $('#registrationForm [required]:visible').each(function() {
                    const field = $(this);
                    if (field.val().trim() === '' || (field.attr('type') === 'file' && field[0].files.length === 0)) {
                        field.addClass('error-field');
                        errors.push(`Please fill in the ${$(`label[for='${field.attr('id')}']`).text().replace(/ <i.$/g, '').replace(/\(Required\)/g, '').trim()} field.`);
                    } else {
                        field.removeClass('error-field');
                    }
                });
            
                // Check for specific validations
                if ($('#last_name').val().trim().length > 0 && $('#last_name').val().trim().length < 2) {
                    $('#last_name').addClass('error-field');
                    errors.push('Last Name must be at least two characters long.');
                }

                const middleNameValue = $('#middle_name').val().trim();
                if (middleNameValue !== '' && middleNameValue.length < 2) {
                    $('#middle_name').addClass('error-field');
                    errors.push('Middle Name must be at least two characters long, if provided.');
                }

                // ➡️ FIX 2: Client-side validation for cellphone number format
                const cellNumber = $('#cellphone_number').val().trim();
                const phoneRegex = /^09[0-9]{9}$/;
                if (!phoneRegex.test(cellNumber)) {
                    $('#cellphone_number').addClass('error-field');
                    errors.push('Cellphone number must start with "09" and be exactly 11 digits (numbers only).');
                }
            
                // Check if email field has an error message from AJAX
                if ($('#email').next('.field-error-message').length > 0) {
                    $('#email').addClass('error-field');
                    errors.push('This email is already registered. Please use a different one.');
                }
                
                // File upload type validation (basic client-side check)
                const checkFileType = (input, fieldName) => {
                    if(input.files.length > 0) {
                        const file = input.files[0];
                        // In a real application, you would use a more robust way to check file type on the client side,
                        // but for this example, we'll check the file name extension as a first layer.
                        const fileName = file.name.toLowerCase();
                        const allowedExtensions = ['.jpg', '.jpeg', '.png'];
                        const isValidExtension = allowedExtensions.some(ext => fileName.endsWith(ext));

                        if (!isValidExtension) {
                             errors.push(`Invalid file type for ${fieldName}. Only JPG, JPEG, and PNG images are allowed.`);
                             $(input).addClass('error-field');
                        }
                    }
                };
                
                // 💡 Changed input name here
                checkFileType(document.getElementById('proof_of_residency'), 'Proof of Residency Image'); 
                if ($('#status_rented').is(':checked')) {
                    checkFileType(document.getElementById('rented_proof'), 'Landlord Authorization/Lease Contract');
                }


                if (!termsCheckbox.checked) {
                    termsErrorModal.classList.add('show');
                    return;
                }

                if (errors.length > 0) {
                    errorList.innerHTML = '';
                    errors.forEach(function(error) {
                        const li = document.createElement('li');
                        li.textContent = error;
                        errorList.appendChild(li);
                    });
                    errorModal.classList.add('show');
                    return;
                }
                
                // All client-side checks passed. Show Confirmation Modal
                
                const formData = new FormData(form);
                const data = Object.fromEntries(formData.entries());
                
                const personalInfoFields = ['first_name', 'middle_name', 'last_name', 'suffix', 'birthdate', 'sex', 'civil_status', 'cellphone_number'];
                // 💡 Added proof_of_residency_type to address fields
                const addressFields = ['house_number', 'street', 'area', 'religion', 'email', 'residency_status', 'proof_of_residency_type']; 
                
                let personalInfoHTML = '';
                let addressInfoHTML = '';
                let attachmentInfoHTML = '';

                const fieldNames = {
                    'first_name': 'First Name', 'middle_name': 'Middle Name', 'last_name': 'Last Name',
                    'suffix': 'Suffix', 'birthdate': 'Birthdate', 'sex': 'Sex',
                    'civil_status': 'Civil Status',
                    'cellphone_number': 'Cellphone Number',
                    'house_number': 'House Number', 'street': 'Street', 'area': 'Area',
                    'religion': 'Religion', 'email': 'Email Address',
                    'residency_status': 'Residency Status',
                    'proof_of_residency_type': 'Proof of Residency Type' // 💡 New field name
                };

                personalInfoFields.forEach(key => {
                    const value = data[key];
                    if (value && value.trim() !== '') {
                        // Removed font class from inside the summary
                        personalInfoHTML += `<p><strong>${fieldNames[key]}:</strong> ${value}</p>`;
                    }
                });

                addressFields.forEach(key => {
                    const value = data[key];
                    if (value && value.trim() !== '') {
                        // Removed font class from inside the summary
                        addressInfoHTML += `<p><strong>${fieldNames[key]}:</strong> ${value}</p>`;
                    }
                });

                // Handle file attachments for summary
                // 💡 Changed input name here
                const proofOfResidencyInput = document.getElementById('proof_of_residency'); 
                if (proofOfResidencyInput.files.length > 0) {
                    attachmentInfoHTML += `<p><strong>Proof of Residency (File):</strong> ${proofOfResidencyInput.files[0].name}</p>`;
                }
                
                if (data['residency_status'] === 'Rented') {
                    const rentedProofInput = document.getElementById('rented_proof');
                    if (rentedProofInput.files.length > 0) {
                        attachmentInfoHTML += `<p><strong>Rented Proof:</strong> ${rentedProofInput.files[0].name}</p>`;
                    }
                }
                
                if (attachmentInfoHTML === '') {
                    attachmentInfoHTML = '<p>No attachments uploaded (ERROR! Should have Proof of Residency)</p>';
                }


                summaryContent.innerHTML = `
                    <div>
                        <h4><i class="fas fa-user-circle"></i> Personal Information</h4>
                        ${personalInfoHTML}
                    </div>
                    <div>
                        <h4><i class="fas fa-map-marker-alt"></i> Address & Attachments</h4>
                        ${addressInfoHTML}
                        ${attachmentInfoHTML}
                    </div>
                `;
                confirmModal.classList.add('show');
            });

            proceedBtn.addEventListener('click', function() {
                confirmModal.classList.remove('show');
                loadingModal.classList.add('show'); // Show loading screen

                // Set a timer for 2 seconds before submitting the form
                setTimeout(function() {
                    form.submit();
                }, 2000); // 2000 milliseconds = 2 seconds
            });

            cancelBtn.addEventListener('click', function() {
                confirmModal.classList.remove('show');
            });

            termsLink.addEventListener('click', function(event) {
                event.preventDefault();
                privacyModal.classList.add('show');
            });

            closePrivacyModalBtn.addEventListener('click', function() {
                privacyModal.classList.remove('show');
            });

            closeTermsErrorModalBtn.addEventListener('click', function() {
                termsErrorModal.classList.remove('show');
            });

            // Check if there's a success message in the URL, and if so, show the modal
            const urlParams = new URLSearchParams(window.location.search);
            const statusParam = urlParams.get('status');
            
            if (statusParam === 'success' || statusParam === 'auto_success') {
                const successModal = document.getElementById('successModal');
                if (successModal) {
                    successModal.classList.add('show');
                }
                // Remove the status parameter from the URL to prevent showing the modal again on refresh
                window.history.replaceState({}, document.title, "register.php");
            } else if (statusParam === 'error') {
                // If there are PHP errors, show error modal
                const errorModal = document.getElementById('errorModal');
                if (errorModal) {
                    errorModal.classList.add('show');
                }
            }

        });

        $(document).ready(function() {
    const proofInput = document.getElementById('proof_of_residency');
    const isCapriField = document.getElementById('is_capri');
    const loadingModal = document.getElementById('loadingModal');
    const loadingText = loadingModal.querySelector('p');
    const ocrSuccessModal = document.getElementById('ocrSuccessModal');
    const ocrNotFoundModal = document.getElementById('ocrNotFoundModal');
    const closeOcrSuccessBtn = document.getElementById('closeOcrSuccessModal');
    const closeOcrNotFoundBtn = document.getElementById('closeOcrNotFoundModal');

    // Close modal button handlers
    closeOcrSuccessBtn.addEventListener('click', function() {
        ocrSuccessModal.classList.remove('show');
    });

    closeOcrNotFoundBtn.addEventListener('click', function() {
        ocrNotFoundModal.classList.remove('show');
    });

    proofInput.addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (!file) return;

        // Show the existing loading modal to indicate scanning
        loadingText.innerText = "Scanning document, please wait...";
        loadingModal.classList.add('show');

        Tesseract.recognize(file, 'eng').then(({ data: { text } }) => {
            console.log("OCR Scanned Text:", text); // Helpful for debugging
            
            // Check if "CAPRI" exists in the text (case insensitive)
            if (text.toLowerCase().includes("capri")) {
                isCapriField.value = "1";
                console.log("Auto-verify triggered");
                
                // Hide loading modal
                loadingModal.classList.remove('show');
                
                // Show success modal
                ocrSuccessModal.classList.add('show');
            } else {
                isCapriField.value = "0";
                
                // Hide loading modal
                loadingModal.classList.remove('show');
                
                // Show not found modal
                ocrNotFoundModal.classList.add('show');
            }
        })
        .catch(err => {
            console.error("OCR Error:", err);
            loadingModal.classList.remove('show');
            alert("Error scanning document. Please try again.");
        })
        .finally(() => {
            loadingText.innerText = "Registering your account, please wait..."; // Reset text
        });
    });
});
    </script>
</body>
</html>