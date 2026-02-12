<?php
// Start the session to ensure user ID is available
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// NOTE: 'db.php' must be included here to access $conn
include 'db.php'; 
// --- Include the local QR Code library
// NOTE: Make sure you have the 'phpqrcode' library in your project folder.
require_once 'phpqrcode/qrlib.php'; 

$staff = null;
$error_message = '';
$success_message = '';
$user_identifier = null;

// --- PROFILE PICTURE CONFIGURATION ---
const DEFAULT_PROFILE_PIC = 'noprofile.jpg';
// -------------------------------------

// CRUCIAL: SET YOUR BASE URL HERE (e.g., 'http://localhost/your_project_folder' or 'https://yourdomain.com')
$BASE_URL = 'http://localhost/capri'; // Adjust this as needed

// --- Determine Access Method and Identifier ---
$is_logged_in_user = false;

if (isset($_SESSION['user_id'])) {
    $user_identifier = $_SESSION['user_id'];
    $is_logged_in_user = true; 
} else {
    // Redirect unauthenticated users
    header("Location: login.php");
    exit();
}

// Check if the user is an staff
if ($is_logged_in_user) {
    // Fetch user role to ensure they are an staff
    $role_sql = "SELECT user_role FROM users WHERE user_id = ?";
    $role_stmt = $conn->prepare($role_sql);
    $role_stmt->bind_param("i", $user_identifier);
    $role_stmt->execute();
    $role_result = $role_stmt->get_result();
    $user_role_row = $role_result->fetch_assoc();
    $role_stmt->close();

    // The user must be explicitly 'staff'
    if (($user_role_row['user_role'] ?? 'resident') !== 'staff') {
        // Redirect non-staff users, perhaps to their resident profile
        header("Location: resident-profile.php");
        exit();
    }
}


// --- Function to Handle Picture Upload ---
function handleProfilePictureUpload($user_id, $conn, &$success, &$error) {
    if (!isset($_FILES['profile_picture']) || $_FILES['profile_picture']['error'] == UPLOAD_ERR_NO_FILE) {
        return true; 
    }
    
    if ($_FILES['profile_picture']['error'] != 0) {
        $error = "File upload error: " . $_FILES['profile_picture']['error'];
        return false;
    }

    $target_dir = "uploads/";
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0777, true);
    }

    $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
    $file_mime_type = mime_content_type($_FILES['profile_picture']['tmp_name']);

    if (!in_array($file_mime_type, $allowed_types)) {
        $error = "Invalid file type. Only JPG, JPEG, and PNG images are allowed.";
        return false;
    }

    $file_extension = pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION);
    $file_name = 'staff_profile_' . $user_id . '_' . uniqid() . '.' . $file_extension;
    $target_file = $target_dir . $file_name;

    if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $target_file)) {
        
        $old_pic_sql = "SELECT profile_picture_attachment FROM users WHERE user_id = ?";
        $old_pic_stmt = $conn->prepare($old_pic_sql);
        $old_pic_stmt->bind_param("i", $user_id);
        $old_pic_stmt->execute();
        $old_pic_result = $old_pic_stmt->get_result();
        $old_filename = $old_pic_result->fetch_assoc()['profile_picture_attachment'] ?? null;
        $old_pic_stmt->close();
        
        $update_stmt = $conn->prepare("UPDATE users SET profile_picture_attachment = ? WHERE user_id = ?");
        if ($update_stmt) {
            $update_stmt->bind_param("si", $file_name, $user_id);
            if ($update_stmt->execute()) {
                $success = "Profile picture updated successfully!";
                
                $_SESSION['profile_picture_attachment'] = $file_name;

                $old_full_path = $target_dir . $old_filename;
                if ($old_filename && $old_filename !== DEFAULT_PROFILE_PIC && file_exists($old_full_path) && $old_filename !== $file_name) {
                    unlink($old_full_path);
                }
                
                return $file_name;
            } else {
                $error = "Database error: Could not save picture path: " . $update_stmt->error;
                unlink($target_file); 
                return false;
            }
            $update_stmt->close();
        } else {
            $error = "Database error: Could not prepare update statement.";
            unlink($target_file); 
            return false;
        }
    } else {
        $error = "Failed to upload file. Check folder permissions (must be writable).";
        return false;
    }
}


// --- Function to Handle Change Password ---
function handleChangePassword($user_id, $conn, $current_password, $new_password, &$success, &$error) {
    $sql = "SELECT password FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $error = "Database error: Could not prepare verification statement.";
        return false;
    }
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();

    if (!$user || !password_verify($current_password, $user['password'])) {
        $error = "The current password you entered is incorrect.";
        $_SESSION['reopen_password_modal'] = true;
        return false;
    }

    $hashed_new_password = password_hash($new_password, PASSWORD_DEFAULT);

    $update_sql = "UPDATE users SET password = ? WHERE user_id = ?";
    $update_stmt = $conn->prepare($update_sql);
    if (!$update_stmt) {
        $error = "Database error: Could not prepare update password statement.";
        $_SESSION['reopen_password_modal'] = true;
        return false;
    }
    $update_stmt->bind_param("si", $hashed_new_password, $user_id);

    if ($update_stmt->execute()) {
        $success = "Your password has been changed successfully!";
        $update_stmt->close();
        return true;
    } else {
        $error = "Database error: Could not update password: " . $update_stmt->error;
        $_SESSION['reopen_password_modal'] = true;
        $update_stmt->close();
        return false;
    }
}

// Check for change password submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && $is_logged_in_user && isset($_POST['change_password_submit'])) {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $error_message = "All password fields are required.";
        $_SESSION['reopen_password_modal'] = true;
    } elseif ($new_password !== $confirm_password) {
        $error_message = "New password and confirmation do not match.";
        $_SESSION['reopen_password_modal'] = true;
    } elseif (strlen($new_password) < 8) {
        $error_message = "New password must be at least 8 characters long.";
        $_SESSION['reopen_password_modal'] = true;
    } else {
        if (handleChangePassword($_SESSION['user_id'], $conn, $current_password, $new_password, $success_message, $error_message)) {
            header("Location: staff-profile.php?password_changed=true");
            exit();
        }
    }
}

// Check for success message after password change redirect
if (isset($_GET['password_changed']) && $_GET['password_changed'] === 'true') {
    $success_message = "Your password has been changed successfully!";
    header("Location: staff-profile.php");
    exit();
}


// Check for profile picture upload submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && $is_logged_in_user && isset($_FILES['profile_picture'])) {
    handleProfilePictureUpload($_SESSION['user_id'], $conn, $success_message, $error_message);
    if ($success_message && empty($error_message)) {
        header("Location: staff-profile.php");
        exit();
    }
}


// --- Fetch staff Data (after potential upload) ---
$sql = "SELECT * FROM users WHERE user_id = ?";

$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("i", $user_identifier);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 1) {
        $staff = $result->fetch_assoc();
    } else {
        $error_message = "Staff profile not found or ID is invalid.";
    }
    $stmt->close();
} else {
    $error_message = "Database error: Could not prepare statement.";
}


// --- Generate QR Code ---
$qr_code_image_path = null; 
$qr_code_data_to_encode = '';

if ($staff && !empty($staff['bar_code'])) {
    
    $full_barcode_id = htmlspecialchars($staff['bar_code']);
    
    // Encode ONLY the barcode ID, which the scanner will read
    $qr_code_data_to_encode = $full_barcode_id; 
    
    $qr_code_dir = 'uploads/qrcodes/';
    if (!is_dir($qr_code_dir)) {
        mkdir($qr_code_dir, 0777, true); 
    }
    // Use 'staff' prefix for the file name
    $qr_filename = 'staff_' . str_replace('-', '_', $staff['bar_code']) . '_raw.png'; 
    $qr_code_image_path = $qr_code_dir . $qr_filename;

    if (!file_exists($qr_code_image_path)) {
        // Generate the QR code image
        QRcode::png($qr_code_data_to_encode, $qr_code_image_path, 'L', 15, 2); 
    }
}

// --- Determine the staff's Profile Picture Path ---
$profile_picture_filename = $_SESSION['profile_picture_attachment'] ?? ($staff['profile_picture_attachment'] ?? null);
$custom_path = "uploads/" . $profile_picture_filename;

if (!empty($profile_picture_filename) && file_exists($custom_path)) {
    $profile_picture_path = $custom_path;
} else {
    $profile_picture_path = DEFAULT_PROFILE_PIC;
}

// Function to format name with middle initial
function format_full_name($user) {
    $name = "{$user['first_name']} ";
    if (!empty($user['middle_name'])) {
        $name .= substr($user['middle_name'], 0, 1) . ". ";
    }
    $name .= $user['last_name'];
    if (!empty($user['suffix'])) {
        $name .= " " . $user['suffix'];
    }
    return htmlspecialchars(strtoupper(trim($name)));
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $staff ? 'My Profile' : 'Access Error'; ?></title>
    <link rel="icon" type="image/jpeg" href="logo.jpg"> 
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'lgu-bg': '#f2f7f5',
                        'lgu-headline': '#00473e', 
                        'lgu-paragraph': '#475d5b',
                        'lgu-button': '#faae2b', 
                        'lgu-button-text': '#00473e',
                        'lgu-stroke': '#00332c', 
                        'lgu-main': '#f2f7f5',
                        'lgu-highlight': '#faae2b',
                        'lgu-secondary': '#ffa8ba',
                        'lgu-tertiary': '#fa5246'
                    }
                }
            }
        }
    </script>
    <style>
        html { overflow-y: scroll; }
        body { font-family: 'Inter', sans-serif; }
        .min-h-screen-minus-nav { 
            min-height: calc(100vh - 4rem); 
        }
        .info-item-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            padding: 0.5rem 0;
            border-bottom: 1px dotted rgba(0, 71, 62, 0.1);
        }
        .info-item-grid:last-child {
            border-bottom: none;
        }

        /* Modal Styles (QR, Picture, Password) */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.75);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 50;
            visibility: hidden; 
            opacity: 0; 
            transition: opacity 0.3s, visibility 0.3s;
            pointer-events: none;
        }
        .modal-overlay.active {
            visibility: visible;
            opacity: 1;
            pointer-events: auto;
        }

        .modal-content {
            background-color: #fff;
            padding: 2rem;
            border-radius: 1rem;
            max-width: 90%;
            width: 500px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
            animation: fadeIn 0.3s;
            position: relative;
            padding-bottom: 5rem;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: scale(0.9); }
            to { opacity: 1; transform: scale(1); }
        }
        
        .close-modal-btn {
            position: absolute;
            top: 20px; 
            right: 20px; 
            color: white; 
            background: rgba(0, 0, 0, 0.3); 
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            z-index: 60; 
            border: none;
            transition: background 0.2s, color 0.2s;
        }
        .close-modal-btn:hover {
            background: #fa5246; 
            color: white;
        }

        .bottom-controls {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            display: flex;
            justify-content: flex-start;
            align-items: center;
            padding: 1rem 2rem;
            border-top: 1px solid #e0e0e0;
            background-color: #fff; 
            border-radius: 0 0 1rem 1rem; 
        }

        .bottom-controls button,
        .bottom-controls a {
            transition: color 0.2s, background-color 0.2s;
            font-size: 0.95rem;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: none;
            margin-right: 0.75rem;
            color: #00473e; 
            background-color: #f2f7f5; 
        }
        .bottom-controls button:hover,
        .bottom-controls a:hover {
            background-color: #faae2b; 
        }
        
        @page {
            margin: 0 !important;
            padding: 0 !important;
            size: auto; 
        }

        @media print {
            body > *:not(#qrModal) {
                display: none !important;
                visibility: hidden !important;
            }

            #qrModal {
                display: block !important;
                visibility: visible !important;
                opacity: 1 !important;
                position: absolute !important; 
                left: 0 !important;
                top: 0 !important;
                width: 100% !important;
                height: 100% !important;
                background-color: white !important; 
                padding: 0 !important;
                margin: 0 !important;
                overflow: hidden !important;
            }

            #qrModal .modal-content {
                width: 100% !important;
                height: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                background-color: white !important;
                box-shadow: none !important;
                border-radius: 0 !important;
                display: flex !important;
                flex-direction: column !important;
                justify-content: center !important;
                align-items: center !important;
            }
            
            .bottom-controls, .close-modal-btn { 
                display: none !important; 
            }
            
            .qr-code-box {
                box-shadow: none !important;
                border: none !important; 
                max-width: 400px !important; 
                margin: 0 auto !important;
                padding: 0 !important;
                text-align: center !important;
            }
            
            #modalName {
                font-size: 24pt !important;
                color: #000 !important;
                margin-top: 50px !important; 
            }
            
            #modalQRImage {
                width: 300px !important; 
                height: 300px !important;
            }

            #modalQRData {
                font-size: 14pt !important;
                color: #000 !important;
            }
        }
    </style>
</head>
<body class="bg-gray-100 font-sans p-4 md:p-8">
    <?php include 'staff-sidebar.php'; // INCLUDE THE ADMIN SIDEBAR ?> 

    <header class="md:hidden fixed top-0 left-0 right-0 bg-white shadow-lg p-4 flex justify-start items-center space-x-3 z-40">
        <button id="sidebar-toggle" class="text-lgu-headline text-2xl p-1 rounded-md hover:bg-lgu-highlight/20 transition">
            <i class="fa-solid fa-bars"></i>
        </button>
        <h1 class="text-lg font-bold text-lgu-headline">Staff Profile</h1>
    </header>

    <div class="md:ml-64 p-4 pt-20 md:pt-10 min-h-screen-minus-nav">
        <div class="w-full max-w-6xl mx-auto">
            
            <?php if ($staff): ?>

            <?php if (!empty($error_message)): ?>
            <div class="bg-lgu-tertiary/10 border border-lgu-tertiary text-lgu-tertiary px-4 py-3 rounded relative mb-4" role="alert">
                <span class="block sm:inline font-semibold"><?php echo htmlspecialchars($error_message); ?></span> 
            </div>
            <?php endif; ?>
            
            <?php if (!empty($success_message)): ?>
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4" role="alert">
                <span class="block sm:inline font-semibold"><?php echo htmlspecialchars($success_message); ?></span> 
            </div>
            <?php endif; ?>

            <div class="bg-white shadow-2xl rounded-xl overflow-hidden mb-6 border-t-8 border-lgu-highlight">
                <div class="p-6 md:p-8 flex flex-col md:flex-row gap-6">

                    <div class="flex flex-col items-center md:items-start w-full md:w-1/3 border-b md:border-b-0 md:border-r border-lgu-stroke/20 pb-6 md:pb-0 md:pr-6">
                        
                        <div class="text-center mb-6 w-full">
                            <img id="profileImage" class="w-40 h-40 object-cover rounded-full border-4 border-lgu-headline shadow-xl mx-auto" 
                                 src="<?php echo htmlspecialchars($profile_picture_path); ?>" alt="Staff Profile Picture">
                            
                            <button onclick="openPicModal()" class="mt-4 w-full max-w-[160px] mx-auto cursor-pointer text-sm text-lgu-button hover:text-lgu-highlight/80 font-semibold transition duration-200 block text-center">
                                Change Picture
                            </button>
                            <button onclick="openPasswordModal()" class="mt-2 w-full max-w-[160px] mx-auto cursor-pointer text-sm text-lgu-headline hover:text-lgu-stroke font-semibold transition duration-200 block text-center border-t border-lgu-stroke/20 pt-2">
                                Change Password
                            </button>
                        </div>

                        <div class="bg-lgu-main/50 p-4 rounded-lg border border-lgu-highlight/50 w-full">
                            <h3 class="font-bold text-lg text-lgu-headline mb-4 text-center uppercase">
                                STAFF ID CARD 
                            </h3>
                            <?php if ($qr_code_image_path): ?>
                                <div class="text-center">
                                    <img id="qrCodeImage" src="<?php echo $qr_code_image_path; ?>" alt="STaff QR Code" 
                                         class="w-48 h-48 mx-auto mb-2 border-4 border-lgu-headline/10 p-2 bg-white shadow-xl cursor-pointer hover:shadow-2xl transition"
                                         onclick="openQRModal('<?php echo htmlspecialchars($qr_code_image_path); ?>', '<?php echo htmlspecialchars($qr_code_data_to_encode); ?>', '<?php echo format_full_name($staff); ?>')">
                                    <p class="text-xs text-lgu-paragraph font-medium mt-2">ID: <?php echo htmlspecialchars($staff['bar_code'] ?? 'N/A'); ?></p>
                                    <p class="text-sm text-lgu-headline font-semibold mt-1"><?php echo format_full_name($staff); ?></p>
                                </div>
                            <?php else: ?>
                                <p class="text-center text-sm text-lgu-paragraph">No Barcode ID associated with this staff account.</p>
                            <?php endif; ?>
                        </div>
                        
                    </div>

                    <div class="flex flex-col w-full md:w-2/3">
                        <h3 class="text-2xl font-bold text-lgu-headline mb-6 border-b pb-2">
                            <?php echo format_full_name($staff); ?>
                        </h3>

                        <div class="flex flex-col space-y-4"> 
                            
                            <div class="bg-white p-4 rounded-lg shadow-xl border-l-4 border-lgu-highlight">
                                <h4 class="font-bold text-lgu-headline mb-4 text-lg border-b pb-2">PERSONAL INFORMATION</h4>
                                
                                <div class="info-item-grid">
                                    <span class="font-medium text-lgu-paragraph">Date of Birth:</span>
                                    <span class="font-semibold text-lgu-headline"><?php echo htmlspecialchars($staff['birthdate'] ?? 'N/A'); ?></span>
                                </div>
                                <div class="info-item-grid">
                                    <span class="font-medium text-lgu-paragraph">Gender:</span>
                                    <span class="font-semibold text-lgu-headline"><?php echo htmlspecialchars(ucfirst($staff['sex'] ?? 'N/A')); ?></span>
                                </div>
                                <div class="info-item-grid">
                                    <span class="font-medium text-lgu-paragraph">Civil Status:</span>
                                    <span class="font-semibold text-lgu-headline"><?php echo htmlspecialchars(ucfirst($staff['civil_status'] ?? 'N/A')); ?></span>
                                </div>
                                <div class="info-item-grid">
                                    <span class="font-medium text-lgu-paragraph">Religion:</span>
                                    <span class="font-semibold text-lgu-headline"><?php echo htmlspecialchars($staff['religion'] ?? 'N/A'); ?></span>
                                </div>
                            </div>

                            <div class="bg-white p-4 rounded-lg shadow-xl border-l-4 border-lgu-highlight">
                                <h4 class="font-bold text-lgu-headline mb-4 text-lg border-b pb-2">CONTACT & ACCOUNT INFO</h4>
                                
                                <div class="info-item-grid">
                                    <span class="font-medium text-lgu-paragraph">Username (Email):</span>
                                    <span class="font-semibold text-lgu-headline"><?php echo htmlspecialchars($staff['email'] ?? 'N/A'); ?></span>
                                </div>
                                <div class="info-item-grid">
                                    <span class="font-medium text-lgu-paragraph">Contact Number:</span>
                                    <span class="font-semibold text-lgu-headline"><?php echo htmlspecialchars($staff['cellphone_number'] ?? 'N/A'); ?></span>
                                </div>
                                <div class="info-item-grid">
                                    <span class="font-medium text-lgu-paragraph">Bar Code ID:</span>
                                    <span class="font-semibold text-lgu-headline"><?php echo htmlspecialchars($staff['bar_code'] ?? 'N/A'); ?></span>
                                </div>
                                <div class="info-item-grid">
                                    <span class="font-medium text-lgu-paragraph">Full Address:</span>
                                    <span class="font-semibold text-lgu-headline">
                                        <?php 
                                            $full_address_parts = [];
                                            if (!empty($staff['house_number'])) $full_address_parts[] = strtoupper(htmlspecialchars($staff['house_number']));
                                            if (!empty($staff['street'])) $full_address_parts[] = strtoupper(htmlspecialchars($staff['street']));
                                            if (!empty($staff['area'])) $full_address_parts[] = strtoupper(htmlspecialchars($staff['area']));
                                            echo implode(', ', $full_address_parts) ?: 'N/A';
                                        ?>
                                    </span>
                                </div>
                                <div class="info-item-grid">
                                    <span class="font-medium text-lgu-paragraph">Account Created:</span>
                                    <span class="font-semibold text-lgu-headline">
                                        <?php 
                                            echo htmlspecialchars(
                                                isset($staff['created_at']) ? 
                                                (new DateTime($staff['created_at']))->format('F d, Y') : 
                                                'N/A'
                                            ); 
                                        ?>
                                    </span>
                                </div>
                                <div class="info-item-grid">
                                    <span class="font-medium text-lgu-paragraph">Account Status:</span>
                                    <span class="font-semibold text-lgu-headline">
                                        <?php echo htmlspecialchars(ucfirst($staff['status'] ?? 'N/A')); ?>
                                    </span>
                                </div>
                            </div>
                            
                            </div>
                    </div>
                    </div>
            </div>

            <?php else: // Error state when staff data is not found ?>
                <div class="bg-white shadow-xl rounded-xl p-8 max-w-lg mx-auto text-center">
                    <i class="fa-solid fa-triangle-exclamation text-lgu-tertiary text-6xl mb-4"></i>
                    <h2 class="text-2xl font-bold text-lgu-headline mb-4">Profile Not Found</h2>
                    <p class="text-lgu-paragraph">The staff profile could not be loaded or the ID is invalid.</p>
                    <a href="login.php" class="mt-6 inline-block bg-lgu-button hover:bg-lgu-highlight text-lgu-button-text font-bold py-2 px-4 rounded transition duration-200">
                        Go to Login
                    </a>
                </div>
            <?php endif; ?>

        </div>
    </div>


    <div id="picModal" class="modal-overlay" onclick="closePicModal(event)">
        <div class="modal-content">
            <h3 class="text-xl font-bold text-lgu-headline mb-4 border-b pb-2">Change Profile Picture</h3>
            <form method="POST" enctype="multipart/form-data" action="staff-profile.php" id="picUploadForm">
                <div class="flex flex-col items-center mb-4">
                    <img id="picPreview" class="w-24 h-24 object-cover rounded-full border-2 border-lgu-headline shadow-lg mb-4" 
                         src="<?php echo htmlspecialchars($profile_picture_path); ?>" alt="Picture Preview" onerror="this.src='<?php echo DEFAULT_PROFILE_PIC; ?>'">
                    
                    <label for="profile_picture" class="cursor-pointer bg-lgu-button hover:bg-lgu-highlight text-lgu-button-text font-bold py-2 px-4 rounded transition duration-200 block text-center w-full max-w-[250px]">
                        <i class="fa-solid fa-cloud-arrow-up mr-2"></i> Choose Image
                    </label>
                    <input type="file" name="profile_picture" id="profile_picture" accept="image/jpeg, image/png" class="hidden" required>
                    <p id="fileInputText" class="text-xs text-lgu-paragraph mt-2">Max file size: 5MB (JPG, JPEG, PNG)</p>
                </div>
                
                <div class="flex justify-end space-x-3 mt-6">
                    <button type="button" onclick="closePicModal(null)" class="bg-gray-300 hover:bg-gray-400 text-lgu-headline font-bold py-2 px-4 rounded transition duration-200">
                        Cancel
                    </button>
                    <button type="submit" name="upload_pic_submit" id="submitPicButton" disabled class="bg-lgu-headline/80 hover:bg-lgu-headline text-white font-bold py-2 px-4 rounded transition duration-200 disabled:opacity-50 disabled:cursor-not-allowed">
                        Upload Picture
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="passwordModal" class="modal-overlay" onclick="closePasswordModal(event)">
        <div class="modal-content">
            <h3 class="text-xl font-bold text-lgu-headline mb-4 border-b pb-2">Change Password</h3>
            <form method="POST" action="staff-profile.php">
                
                <?php if (isset($_POST['change_password_submit']) && !empty($error_message) && $is_logged_in_user): ?>
                    <div class="bg-lgu-tertiary/10 border border-lgu-tertiary text-lgu-tertiary px-4 py-3 rounded relative mb-4" role="alert">
                        <span class="block sm:inline font-semibold"><?php echo htmlspecialchars($error_message); ?></span> 
                    </div>
                <?php endif; ?>

                <div class="mb-4">
                    <label for="current_password" class="block text-lgu-paragraph text-sm font-medium mb-1">Current Password:</label>
                    <input type="password" id="current_password" name="current_password" class="w-full p-3 border border-gray-300 rounded focus:ring-2 focus:ring-lgu-highlight focus:border-lgu-highlight transition duration-150" required>
                </div>
                <div class="mb-4">
                    <label for="new_password" class="block text-lgu-paragraph text-sm font-medium mb-1">New Password (Min 8 chars):</label>
                    <input type="password" id="new_password" name="new_password" class="w-full p-3 border border-gray-300 rounded focus:ring-2 focus:ring-lgu-highlight focus:border-lgu-highlight transition duration-150" minlength="8" required>
                </div>
                <div class="mb-6">
                    <label for="confirm_password" class="block text-lgu-paragraph text-sm font-medium mb-1">Confirm New Password:</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="w-full p-3 border border-gray-300 rounded focus:ring-2 focus:ring-lgu-highlight focus:border-lgu-highlight transition duration-150" minlength="8" required>
                </div>
                
                <div class="flex justify-end space-x-3">
                    <button type="submit" name="change_password_submit" class="bg-lgu-headline hover:bg-lgu-stroke text-white font-bold py-2 px-4 rounded transition duration-200">
                        Confirm Change
                    </button>
                    <button type="button" onclick="closePasswordModal(null)" class="bg-gray-300 hover:bg-gray-400 text-lgu-headline font-bold py-2 px-4 rounded transition duration-200">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <div id="qrModal" class="modal-overlay" onclick="closeQRModal(event)">
        
        <button onclick="closeQRModal(null)" class="close-modal-btn">
            <i class="fa-solid fa-xmark fa-xl"></i>
        </button>
        
        <div class="modal-content">
            
            <div class="qr-code-box border-4 border-lgu-stroke/20 p-6 rounded-lg bg-white shadow-2xl text-center">
                <h3 class="text-2xl font-bold text-lgu-headline mb-2 uppercase" id="modalName"></h3>
                <p class="text-lgu-paragraph mb-4 text-sm">QR BARCODE</p>
                <img id="modalQRImage" src="" alt="Staff QR Code" class="w-64 h-64 mx-auto mb-4 border-4 border-gray-100 p-2 bg-white">
                <p class="text-xs text-lgu-paragraph"><strong><code id="modalQRData" class="font-mono break-all"></code></strong></p>
            </div>

            <div class="bottom-controls">
                <button onclick="printQR()">
                    <i class="fa-solid fa-print mr-1"></i> Print
                </button>
                <a id="downloadQRButton">
                    <i class="fa-solid fa-download mr-1"></i> Download
                </a>
            </div>
            
        </div>
    </div>


    <script>
        // --- PROFILE PICTURE MODAL FUNCTIONS ---
        const picModal = document.getElementById('picModal');
        const profilePictureInput = document.getElementById('profile_picture');
        const picPreview = document.getElementById('picPreview');
        const submitPicButton = document.getElementById('submitPicButton');
        const fileInputText = document.getElementById('fileInputText');

        function openPicModal() {
            picModal.classList.add('active');
        }

        function closePicModal(event) {
            if (event === null || event.target === picModal) {
                picModal.classList.remove('active');
            }
        }

        profilePictureInput.addEventListener('change', function(event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = (e) => {
                    picPreview.src = e.target.result;
                    picPreview.classList.remove('hidden');
                };
                reader.readAsDataURL(file);
                submitPicButton.disabled = false;
                fileInputText.textContent = file.name;
            } else {
                picPreview.src = "<?php echo htmlspecialchars($profile_picture_path); ?>"; 
                submitPicButton.disabled = true;
                fileInputText.textContent = 'Max file size: 5MB (JPG, JPEG, PNG)';
            }
        });

        // --- CHANGE PASSWORD MODAL FUNCTIONS ---
        const passwordModal = document.getElementById('passwordModal');

        function openPasswordModal() {
            passwordModal.classList.add('active');
        }

        function closePasswordModal(event) {
            if (event === null || event.target === passwordModal) {
                passwordModal.classList.remove('active');
            }
        }

        // Re-open modal on password change failure
        <?php if (isset($_SESSION['reopen_password_modal']) && $_SESSION['reopen_password_modal'] === true && $is_logged_in_user): ?>
            document.addEventListener('DOMContentLoaded', function() {
                openPasswordModal();
            });
            <?php unset($_SESSION['reopen_password_modal']); ?>
        <?php endif; ?>
        
        // --- QR CODE MODAL FUNCTIONS ---
        const qrModal = document.getElementById('qrModal');
        const modalQRImage = document.getElementById('modalQRImage');
        const modalQRData = document.getElementById('modalQRData');
        const modalName = document.getElementById('modalName');
        const downloadButton = document.getElementById('downloadQRButton');

        function openQRModal(imagePath, qrData, staffName) { 
            modalQRImage.src = imagePath;
            modalQRData.textContent = qrData;
            modalName.textContent = staffName;
            downloadButton.href = imagePath;
            
            const barcodeId = qrData || 'Unknown';
            downloadButton.download = `Staff_QR_ID_${barcodeId}.png`; 
            
            qrModal.classList.add('active'); 
        }

        function closeQRModal(event) {
            if (event === null || event.target === qrModal) {
                qrModal.classList.remove('active');
            }
        }

        function printQR() {
            window.print();
        }
        
        // --- SIDEBAR TOGGLE (Placeholder logic to keep the page functional) ---
        const sidebarToggle = document.getElementById('sidebar-toggle');
        
        if(sidebarToggle) {
             sidebarToggle.addEventListener('click', () => {
                 // In a real implementation, this would toggle a class on the sidebar
                 console.log("Sidebar toggle clicked. Need to implement actual sidebar show/hide.");
             });
        }
    </script>
</body>
</html>