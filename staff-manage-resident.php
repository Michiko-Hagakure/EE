<?php
// Display all types of errors
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);// Include the database connection file
include 'db.php';

// Include PHPMailer classes from the PHPMailer-master folder
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// IMPORTANT: Update this path if you placed the PHPMailer folder somewhere else
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

// --- START: AJAX HANDLER MUST BE BEFORE SESSION CHECK ---
if (isset($_GET['action']) && $_GET['action'] == 'get_stats') {
    session_start();
    if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
        http_response_code(403);
        echo json_encode(['error' => 'Unauthorized']);
        exit();
    }

    // Clear any previous output
    if (ob_get_level()) ob_clean();
    
    try {
        // --- Data for Role Distribution Chart (Only Fully Active Users) ---
        $role_counts = [];
        $role_sql = "SELECT user_role, COUNT(*) AS count FROM users WHERE status != 'pending' AND NOT (status = 'approved' AND is_verified = 0) GROUP BY user_role";
        $role_result = $conn->query($role_sql);
        
        if (!$role_result) {
            throw new Exception("Role query failed: " . $conn->error);
        }
        
        while ($row = $role_result->fetch_assoc()) {
            $role_counts[$row['user_role']] = (int)$row['count'];
        }
        
        $chart_role_data = [
            'resident' => $role_counts['resident'] ?? 0,
            'admin' => $role_counts['admin'] ?? 0,
            'staff' => $role_counts['staff'] ?? 0
        ];

        // --- Data for Area Distribution Chart (Only Fully Active Users) ---
        $area_counts = [];
        $area_sql = "SELECT area, COUNT(*) AS count FROM users WHERE status != 'pending' AND NOT (status = 'approved' AND is_verified = 0) GROUP BY area ORDER BY area ASC";
        $area_result = $conn->query($area_sql);
        
        if (!$area_result) {
            throw new Exception("Area query failed: " . $conn->error);
        }
        
        while ($row = $area_result->fetch_assoc()) {
            $area_counts[strtoupper($row['area'])] = (int)$row['count']; 
        }
        
        $expected_areas = ['AREA 1', 'AREA 2', 'AREA 3', 'AREA 4', 'AREA 5', 'AREA 6'];
        $chart_area_data = [];
        foreach ($expected_areas as $area) {
            $chart_area_data[$area] = $area_counts[$area] ?? 0;
        }

        // --- Data for Sex Distribution Chart (Only Fully Active Users) ---
        $sex_counts = [];
        $sex_sql = "SELECT sex, COUNT(*) AS count FROM users WHERE status != 'pending' AND NOT (status = 'approved' AND is_verified = 0) GROUP BY sex";
        $sex_result = $conn->query($sex_sql);
        
        if (!$sex_result) {
            throw new Exception("Sex query failed: " . $conn->error);
        }
        
        while ($row = $sex_result->fetch_assoc()) {
            $sex_counts[$row['sex']] = (int)$row['count'];
        }
        
        $chart_sex_data = [
            'Male' => $sex_counts['Male'] ?? 0,
            'Female' => $sex_counts['Female'] ?? 0
        ];

        // --- Data for Monthly Registration Trend Chart (Only Fully Active Users) ---
        $monthly_registrations = [];
        $monthly_sql = "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS count FROM users WHERE status != 'pending' AND NOT (status = 'approved' AND is_verified = 0) GROUP BY month ORDER BY month ASC";
        $monthly_result = $conn->query($monthly_sql);
        
        if (!$monthly_result) {
            throw new Exception("Monthly query failed: " . $conn->error);
        }
        
        while ($row = $monthly_result->fetch_assoc()) {
            $monthly_registrations[$row['month']] = (int)$row['count'];
        }

        // Package all data into an array
        $data = [
            'success' => true,
            'chart_role_data' => $chart_role_data,
            'chart_area_data' => $chart_area_data,
            'chart_sex_data' => $chart_sex_data,
            'monthly_registrations' => $monthly_registrations,
        ];

        // Send data as JSON and stop execution
        header('Content-Type: application/json');
        echo json_encode($data);
        
    } catch (Exception $e) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
    }
    
    $conn->close();
    exit();
}
// --- END: AJAX HANDLER ---

// Check if the user is logged in and is an admin (FOR NORMAL PAGE LOAD)
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
    header("Location: login.php");
    exit();
}

// DITO MO ILAGAY:
$admin_id = $_SESSION['user_id']; // Kunin ang ID mula sa session
$user_first_name = "Admin";      // Default na pangalan sakaling mag-fail ang query

// Query para makuha ang pangalan para sa banner
$stmt = $conn->prepare("SELECT first_name FROM users WHERE user_id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
if ($userRow = $result->fetch_assoc()) {
    $user_first_name = $userRow['first_name'];
}
$stmt->close();



// Fetch count of pending correction requests
$pending_count_query = $conn->query("SELECT COUNT(*) as total FROM correction_details WHERE status = 'pending'");
$pending_data = $pending_count_query->fetch_assoc();
$pending_count = $pending_data['total'] ?? 0;




// Define a list of religions for the dropdown (used in Add Resident modal)
$religions = [
    'Roman Catholic', 'Islam', 'Iglesia ni Cristo', 'Protestant (Various Denominations)',
    'Seventh-day Adventist', 'Jehovah\'s Witnesses', 'Buddhist', 'Hindu',
    'Agnostic', 'Atheist', 'Other Christian', 'Other Non-Christian', 'No Religion'
];

// Determine current filters (default to 'all' for status, area, sex)
$role_filter = $_GET['role_filter'] ?? 'all';
$area_filter = $_GET['area_filter'] ?? 'all';
$sex_filter = $_GET['sex_filter'] ?? 'all';
$search_query = $_GET['search'] ?? '';
$active_tab = $_GET['tab'] ?? 'pending'; // New: Active tab for the new tables

// Handle form submissions for user actions (approve, reject, delete, ADD)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Capture current filters to redirect back correctly
    // This ensures that after an action, the user returns to the same filtered view
    $redirect_params = '?role_filter=' . urlencode($_POST['role_filter_hidden'] ?? 'all');
    $redirect_params .= '&area_filter=' . urlencode($_POST['area_filter_hidden'] ?? 'all');
    $redirect_params .= '&sex_filter=' . urlencode(($_POST['sex_filter_hidden'] === 'Male' || $_POST['sex_filter_hidden'] === 'Female') ? $_POST['sex_filter_hidden'] : 'all');
    $redirect_params .= '&search=' . urlencode($_POST['search_query_hidden'] ?? '');
    $redirect_params .= '&tab=' . urlencode($_POST['active_tab_hidden'] ?? 'pending');

    switch ($action) {
        case 'approve':
            $userId = $_POST['user_id'];
            $token = bin2hex(random_bytes(32));
            $token_expiry = date('Y-m-d H:i:s', strtotime('+24 hours'));

            $conn->begin_transaction();
            
            try {
                $sql_update = "UPDATE users SET user_role = 'resident', status = 'approved', password_token = ?, token_expiry = ?, is_resubmit = 0, is_verified = 0, password = NULL WHERE user_id = ?";
                $stmt_update = $conn->prepare($sql_update);
                $stmt_update->bind_param("ssi", $token, $token_expiry, $userId);
                $stmt_update->execute();
                
                $affected_rows = $stmt_update->affected_rows;

                if ($affected_rows === 1) {
                    $sql_fetch = "SELECT first_name, middle_name, last_name, email FROM users WHERE user_id = ?";
                    $stmt_fetch = $conn->prepare($sql_fetch);
                    $stmt_fetch->bind_param("i", $userId);
                    $stmt_fetch->execute();
                    $result_fetch = $stmt_fetch->get_result();
                    $user = $result_fetch->fetch_assoc();

                    if ($user) {
                        $full_name = trim($user['first_name'] . ' ' . $user['middle_name'] . ' ' . $user['last_name']);
                        $to = $user['email'];
                        $subject = "Account Approved - LGU Infrastructure System";
                        $setupLink = "http://localhost/capri/password-setup.php?token=" . $token;

                        $mail = new PHPMailer(true);
                        try {
                            $mail->SMTPDebug = 0; 
                            $mail->isSMTP();
                            $mail->Host       = 'smtp.gmail.com';
                            $mail->SMTPAuth   = true;
                            $mail->Username   = 'lgu1.infrastructureutilities@gmail.com';
                            $mail->Password   = 'kpyv rwvp tmxw zvoq';
                            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                            $mail->Port       = 587;
                            $mail->setFrom('no-reply@yourwebsite.com', 'no-reply');
                            $mail->addAddress($to, $full_name);
                            $mail->isHTML(true);
                            $mail->Subject = $subject;
                            $mail->Body    = "
                            <!DOCTYPE html>
                            <html lang='en'>
                            <head>
                                <meta charset='UTF-8'>
                                <title>Account Approved</title>
                                <style>
                                    body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                                    .container { width: 90%; max-width: 600px; margin: 20px auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; }
                                    .header { font-size: 24px; color: #00473e; }
                                    .content p { margin-bottom: 20px; }
                                    .button { display: inline-block; padding: 12px 25px; background-color: #faae2b; color: #000000; text-decoration: none; font-weight: bold; border-radius: 5px; }
                                    .footer { margin-top: 20px; font-size: 14px; color: #777; }
                                    .footer p { margin: 5px 0; }
                                </style>
                            </head>
                            <body>
                                <div class='container'>
                                    <h1 class='header'>Account Approved</h1>
                                    <div class='content'>
                                        <p>Hello " . htmlspecialchars($full_name) . ",</p>
                                        <p>Great news! Your account has been successfully verified. You can now set your password and access our services.</p>
                                        <p>Please click the button below to complete your setup:</p>
                                        <p style='text-align: center;'>
                                            <a href='{$setupLink}' class='button'>Set Up Your Password</a>
                                        </p>
                                        <p>This link will expire in <strong>24 hours</strong>.</p>
                                    </div>
                                    <div class='footer'>
                                        <p>Best regards,<br>Barangay Capri Admin</p>
                                    </div>
                                </div>
                            </body>
                            </html>
                            ";

                            $mail->send();
                            $conn->commit();
                            $_SESSION['action_message'] = "Resident approved and email sent successfully.";
                            $_SESSION['action_type'] = 'success';
                            header("Location: staff-manage-resident.php" . $redirect_params);
                            exit();
                        } catch (Exception $e) {
                            $conn->rollback();
                            error_log("Mailer Error: " . $mail->ErrorInfo);
                            $_SESSION['action_message'] = "Error approving resident. Email could not be sent. Please check SMTP settings. Error: {$mail->ErrorInfo}";
                            $_SESSION['action_type'] = 'error';
                            header("Location: staff-manage-resident.php" . $redirect_params);
                            exit();
                        }
                    } else {
                        $conn->rollback();
                        $_SESSION['action_message'] = "Error approving resident: User not found.";
                        $_SESSION['action_type'] = 'error';
                        header("Location: staff-manage-resident.php" . $redirect_params);
                        exit();
                    }
                } else if ($affected_rows === 0) {
                    $conn->rollback();
                    $_SESSION['action_message'] = "This resident is already approved. No action was taken.";
                    $_SESSION['action_type'] = 'error';
                    header("Location: staff-manage-resident.php" . $redirect_params);
                    exit();
                } else {
                    $conn->rollback();
                    $_SESSION['action_message'] = "Error approving resident: Database update failed.";
                    $_SESSION['action_type'] = 'error';
                    header("Location: staff-manage-resident.php" . $redirect_params);
                    exit();
                }
            } catch (Exception $e) {
                $conn->rollback();
                $_SESSION['action_message'] = "Transaction failed during approval: " . $e->getMessage();
                $_SESSION['action_type'] = 'error';
                header("Location: staff-manage-resident.php" . $redirect_params);
                exit();
            }
            $stmt_update->close();
            break;

        case 'return':
                $userId = $_POST['user_id'];
                $fields_to_revise = $_POST['fields_to_revise'] ?? [];
                $additional_notes = isset($_POST['additional_notes']) ? trim($_POST['additional_notes']) : '';

                // Kunin ang filters para hindi mawala ang view ni admin
                $role_filter = $_POST['role_filter_hidden'] ?? '';
                $area_filter = $_POST['area_filter_hidden'] ?? '';
                $sex_filter = $_POST['sex_filter_hidden'] ?? '';
                $search_query = $_POST['search_query_hidden'] ?? '';
                $active_tab = 'pending'; 

                $conn->begin_transaction();
                try {
                    // 1. Kunin muna ang email at pangalan ng resident bago i-update
                    $sql_fetch = "SELECT first_name, last_name, email FROM users WHERE user_id = ?";
                    $stmt_fetch = $conn->prepare($sql_fetch);
                    $stmt_fetch->bind_param("i", $userId);
                    $stmt_fetch->execute();
                    $user_data = $stmt_fetch->get_result()->fetch_assoc();

                    if (!$user_data) {
                        throw new Exception("Resident not found.");
                    }

                    // Store fields to revise as JSON in the new fields_to_revise column
                    $fields_json = json_encode($fields_to_revise);

                    // 2. I-update ang status sa database to 'returned' and store fields_to_revise
                    $sql_update = "UPDATE users SET status = 'returned', fields_to_revise = ? WHERE user_id = ?";
                    $stmt_update = $conn->prepare($sql_update);
                    $stmt_update->bind_param("si", $fields_json, $userId);
                    $stmt_update->execute();

                    if ($stmt_update->affected_rows === 1) {
                        // 3. PHPMailer Logic
                        $mail = new PHPMailer(true);
                        
                        // SMTP Settings
                        $mail->isSMTP();
                        $mail->Host       = 'smtp.gmail.com';
                        $mail->SMTPAuth   = true;
                        $mail->Username   = 'lgu1.infrastructureutilities@gmail.com'; 
                        $mail->Password   = 'kpyv rwvp tmxw zvoq';
                        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                        $mail->Port       = 587;

                        // Recipients
                        $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Barangay Capri Admin');
                        $mail->addAddress($user_data['email'], $user_data['first_name'] . ' ' . $user_data['last_name']);

                        // Content
                        $mail->isHTML(true);
                        $mail->Subject = 'Registration Returned - Revision Required';
                        
                        // Build fields list for email
                        $fields_list = '';
                        if (!empty($fields_to_revise)) {
                            $fields_list = '<ul style="margin: 10px 0; padding-left: 20px;">';
                            foreach ($fields_to_revise as $field) {
                                $fields_list .= '<li style="margin: 5px 0;">' . htmlspecialchars($field) . '</li>';
                            }
                            $fields_list .= '</ul>';
                        } else {
                            $fields_list = '<p style="color: #d9534f;">No specific fields were marked for revision.</p>';
                        }

                        // Email Body design
                        $edit_link = "http://localhost/capri/resident-edit-information.php?user_id=" . $userId;
                        $mail->Body = "
                            <div style='font-family: Arial, sans-serif; padding: 20px; color: #333;'>
                                <h2 style='color: #f59e0b;'>Registration Returned for Revision</h2>
                                <p>Hello <strong>{$user_data['first_name']} {$user_data['last_name']}</strong>,</p>
                                <p>Your registration application has been reviewed and requires some corrections. Please revise the following fields:</p>
                                <div style='background: #fef3c7; border-left: 5px solid #f59e0b; padding: 15px; margin: 20px 0;'>
                                    <strong>Fields to Revise:</strong>
                                    {$fields_list}
                                </div>
                                " . (!empty($additional_notes) ? "
                                <div style='background: #e3f2fd; border-left: 5px solid #2196f3; padding: 15px; margin: 20px 0;'>
                                    <strong>Additional Notes:</strong>
                                    <p>" . nl2br(htmlspecialchars($additional_notes)) . "</p>
                                </div>
                                " : "") . "
                                <div style='text-align: center; margin: 30px 0;'>
                                    <a href='{$edit_link}' style='display: inline-block; background: #f59e0b; color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; font-weight: bold;'>Edit My Registration</a>
                                </div>
                                <p>Click the button above to edit and resubmit your registration. Once corrected, your application will be reviewed again.</p>
                                <p>If you have any questions, please visit the Barangay Hall or contact us.</p>
                                <br>
                                <p>Regards,<br><strong>Barangay Capri Administration</strong></p>
                            </div>";

                        $mail->send();
                        
                        $conn->commit();
                        $_SESSION['action_message'] = "Application returned for revision. Notification email sent to resident.";
                        $_SESSION['action_type'] = 'success';
                    } else {
                        $conn->rollback();
                        $_SESSION['action_message'] = "No changes were made to the database.";
                        $_SESSION['action_type'] = 'warning';
                    }
                } catch (Exception $e) {
                    $conn->rollback();
                    $_SESSION['action_message'] = "Error: " . $e->getMessage();
                    $_SESSION['action_type'] = 'error';
                }

                // Redirect
                $redirect_params = "?active_tab=$active_tab&role_filter=$role_filter&area_filter=$area_filter&sex_filter=$sex_filter&search_query=" . urlencode($search_query);
                header("Location: staff-manage-resident.php" . $redirect_params);
                exit();
                break;

                case 'resend_individual':
                    $userId = $_POST['user_id'];
                    
                    // Kunin ang filters (gamit ang ?? '' para iwas sa Undefined Key error)
                    $role_filter = $_POST['role_filter_hidden'] ?? '';
                    $area_filter = $_POST['area_filter_hidden'] ?? '';
                    $sex_filter = $_POST['sex_filter_hidden'] ?? ''; // Fixed Undefined Key
                    $search_query = $_POST['search_query_hidden'] ?? '';
                    $active_tab = 'inactive';

                    // PINALITAN: verification_token dapat, hindi verification_code
                    $stmt = $conn->prepare("SELECT email, first_name, last_name, password_token FROM users WHERE user_id = ?");
                    $stmt->bind_param("i", $userId);
                    $stmt->execute();
                    $user = $stmt->get_result()->fetch_assoc();

                    if ($user) {
                        $mail = new PHPMailer(true);
                        try {
                            $mail->isSMTP();
                            $mail->Host = 'smtp.gmail.com';
                            $mail->SMTPAuth = true;
                            $mail->Username = 'lgu1.infrastructureutilities@gmail.com'; 
                            $mail->Password = 'kpyv rwvp tmxw zvoq';
                            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                            $mail->Port = 587;

                            $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Barangay Capri Admin');
                            $mail->addAddress($user['email']);
                            $mail->isHTML(true);
                            $mail->Subject = 'Resend: Verification Link - Barangay Capri';
                            
                            // Gamitin ang verification_token dito
                            $setup_link = "http://localhost/capri/password-setup.php?token=" . $password_token;

                            $mail->Body = "
                                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; border: 1px solid #e0e0e0; border-radius: 8px; overflow: hidden;'>
                                    <div style='background-color: #007bff; padding: 20px; text-align: center;'>
                                        <h1 style='color: white; margin: 0; font-size: 24px;'>Barangay Capri</h1>
                                    </div>
                                    
                                    <div style='padding: 30px; background-color: #ffffff;'>
                                        <h2 style='color: #333; margin-top: 0;'>Account Setup</h2>
                                        <p style='color: #555; font-size: 16px; line-height: 1.5;'>
                                            Hello <strong>" . htmlspecialchars($user['first_name']) . "</strong>,
                                        </p>
                                        <p style='color: #555; font-size: 16px; line-height: 1.5;'>
                                            Welcome! Your registration has been approved. To complete your account setup and secure your profile, please click the button below to set your password:
                                        </p>
                                        
                                        <div style='text-align: center; margin: 30px 0;'>
                                            <a href='$setup_link' style='background-color: #28a745; color: white; padding: 14px 25px; text-decoration: none; border-radius: 5px; font-weight: bold; font-size: 16px; display: inline-block; box-shadow: 0 2px 5px rgba(0,0,0,0.1);'>
                                                SET UP MY PASSWORD
                                            </a>
                                        </div>
                                        
                                        <p style='color: #777; font-size: 14px; line-height: 1.5;'>
                                            If the button above doesn't work, you can also copy and paste the link below into your browser:
                                        </p>
                                        <p style='background-color: #f8f9fa; padding: 10px; border-radius: 4px; font-size: 12px; word-break: break-all; color: #007bff;'>
                                            $setup_link
                                        </p>
                                    </div>
                                    
                                    <div style='background-color: #f1f1f1; padding: 15px; text-align: center; color: #888; font-size: 12px;'>
                                        <p style='margin: 0;'>&copy; " . date('Y') . " Barangay Capri. All rights reserved.</p>
                                        <p style='margin: 5px 0 0;'>This is an automated message, please do not reply.</p>
                                    </div>
                                </div>
                                ";

                            $mail->send();
                            $_SESSION['action_message'] = "Link resent successfully!";
                            $_SESSION['action_type'] = 'success';
                        } catch (Exception $e) {
                            $_SESSION['action_message'] = "Mail Error: " . $mail->ErrorInfo;
                            $_SESSION['action_type'] = 'error';
                        }
                    }
                    header("Location: staff-manage-resident.php?active_tab=inactive");
                    exit();
                    break;
        
        case 'deactivate_account':
            $userId = $_POST['user_id'];
            $deactivation_reason = $_POST['deactivation_reason'] ?? '';
            $conn->begin_transaction();

            try {
                $sql_fetch = "SELECT first_name, middle_name, last_name, email FROM users WHERE user_id = ?";
                $stmt_fetch = $conn->prepare($sql_fetch);
                $stmt_fetch->bind_param("i", $userId);
                $stmt_fetch->execute();
                $result_fetch = $stmt_fetch->get_result();
                $user = $result_fetch->fetch_assoc();
                $stmt_fetch->close();

                if (!$user) {
                    $conn->rollback();
                    $_SESSION['action_message'] = "Error deactivating resident: User not found.";
                    $_SESSION['action_type'] = 'error';
                    header("Location: staff-manage-resident.php" . $redirect_params);
                    exit();
                }

                $sql_update = "UPDATE users SET status = 'deactivated', deactivation_reason = ? WHERE user_id = ?";
                $stmt_update = $conn->prepare($sql_update);
                $stmt_update->bind_param("si", $deactivation_reason, $userId);
                $stmt_update->execute();
                
                $affected_rows = $stmt_update->affected_rows;
                $stmt_update->close();

                if ($affected_rows === 1) {
                    $full_name = trim($user['first_name'] . ' ' . $user['middle_name'] . ' ' . $user['last_name']);
                    $to = $user['email'];
                    $subject = "Account Deactivation Notice - LGU Infrastructure System";

                    $mail = new PHPMailer(true);
                    try {
                        $mail->SMTPDebug = 0; 
                        $mail->isSMTP();
                        $mail->Host       = 'smtp.gmail.com';
                        $mail->SMTPAuth   = true;
                        $mail->Username   = 'lgu1.infrastructureutilities@gmail.com';
                        $mail->Password   = 'kpyv rwvp tmxw zvoq';
                        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                        $mail->Port       = 587;
                        $mail->setFrom('no-reply@yourwebsite.com', 'no-reply');
                        $mail->addAddress($to, $full_name);
                        $mail->isHTML(true);
                        $mail->Subject = $subject;
                        $mail->Body    = "
                        <!DOCTYPE html>
                        <html>
                        <head>
                            <meta charset='UTF-8'>
                            <title>Account Deactivation</title>
                            <style>
                                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                                .container { width: 90%; max-width: 600px; margin: 20px auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; }
                                .header { font-size: 24px; color: #fa5246; }
                                .content p { margin-bottom: 20px; }
                                .reason-box { background-color: #fee2e2; border-left: 4px solid #dc2626; padding: 15px; margin: 20px 0; border-radius: 4px; }
                                .footer { margin-top: 20px; font-size: 14px; color: #777; }
                                .footer p { margin: 5px 0; }
                            </style>
                        </head>
                        <body>
                            <div class='container'>
                                <h1 class='header'>Account Deactivation Notice</h1>
                                <div class='content'>
                                    <p>Hello " . htmlspecialchars($full_name) . ",</p>
                                    <p>Please be advised that your account for the LGU Infrastructure System has been <strong>deactivated</strong> by the barangay administration.</p>
                                    " . (!empty($deactivation_reason) ? "
                                    <div class='reason-box'>
                                        <strong>Reason for Deactivation:</strong><br>
                                        " . nl2br(htmlspecialchars($deactivation_reason)) . "
                                    </div>
                                    " : "") . "
                                    <p>Your data is not permanently removed but is marked as <strong>deactivated</strong> in our system.</p>
                                    <p>If you believe this is an error, please contact the Barangay Capri Admin.</p>
                                </div>
                                <div class='footer'>
                                    <p>Best regards,<br>Barangay Capri Admin</p>
                                </div>
                            </div>
                        </body>
                        </html>
                        ";
                        
                        $mail->send();
                        $conn->commit();
                        $_SESSION['action_message'] = "Resident account deactivated and email notification sent successfully.";
                        $_SESSION['action_type'] = 'success';
                        header("Location: staff-manage-resident.php" . $redirect_params);
                        exit();
                    } catch (Exception $e) {
                        $conn->rollback();
                        error_log("Mailer Error (deactivate): " . $mail->ErrorInfo);
                        $_SESSION['action_message'] = "Resident deactivated, but email notification could not be sent. Please check SMTP settings. Error: {$mail->ErrorInfo}";
                        $_SESSION['action_type'] = 'error';
                        header("Location: staff-manage-resident.php" . $redirect_params);
                        exit();
                    }
                } else if ($affected_rows === 0) {
                    $conn->rollback();
                    $_SESSION['action_message'] = "This resident account is already deactivated. No action was taken.";
                    $_SESSION['action_type'] = 'error';
                    header("Location: staff-manage-resident.php" . $redirect_params);
                    exit();
                } else {
                    $conn->rollback();
                    $_SESSION['action_message'] = "Error deactivating resident: Database update failed.";
                    $_SESSION['action_type'] = 'error';
                    header("Location: staff-manage-resident.php" . $redirect_params);
                    exit();
                }
            } catch (Exception $e) {
                $conn->rollback();
                $_SESSION['action_message'] = "Transaction failed during deactivation: " . $e->getMessage();
                $_SESSION['action_type'] = 'error';
                header("Location: staff-manage-resident.php" . $redirect_params);
                exit();
            }
            break;

        case 'restore_account':
            $userId = $_POST['user_id'];
            $token = bin2hex(random_bytes(32));
            $token_expiry = date('Y-m-d H:i:s', strtotime('+24 hours'));
            
            $conn->begin_transaction();

            try {
                // Update status to 'approved' and set a NEW password token
                $sql_update = "UPDATE users SET status = 'approved', password_token = ?, token_expiry = ? WHERE user_id = ?";
                $stmt_update = $conn->prepare($sql_update);
                $stmt_update->bind_param("ssi", $token, $token_expiry, $userId);
                $stmt_update->execute();
                
                $affected_rows = $stmt_update->affected_rows;
                
                if ($affected_rows === 1) {
                    // Fetch user details for email
                    $sql_fetch = "SELECT first_name, middle_name, last_name, email FROM users WHERE user_id = ?";
                    $stmt_fetch = $conn->prepare($sql_fetch);
                    $stmt_fetch->bind_param("i", $userId);
                    $stmt_fetch->execute();
                    $result_fetch = $stmt_fetch->get_result();
                    $user = $result_fetch->fetch_assoc();
                    $stmt_fetch->close();

                    if ($user) {
                        $full_name = trim($user['first_name'] . ' ' . $user['middle_name'] . ' ' . $user['last_name']);
                        $to = $user['email'];
                        $subject = "Account Restored - LGU Infrastructure System";
                        $setupLink = "http://localhost/capri/password-setup.php?token=" . $token;

                        $mail = new PHPMailer(true);
                        try {
                            $mail->SMTPDebug = 0; 
                            $mail->isSMTP();
                            $mail->Host       = 'smtp.gmail.com';
                            $mail->SMTPAuth   = true;
                            $mail->Username   = 'lgu1.infrastructureutilities@gmail.com';
                            $mail->Password   = 'kpyv rwvp tmxw zvoq';
                            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                            $mail->Port       = 587;
                            $mail->setFrom('no-reply@yourwebsite.com', 'no-reply');
                            $mail->addAddress($to, $full_name);
                            $mail->isHTML(true);
                            $mail->Subject = $subject;
                            
                            $mail->Body    = "
                            <!DOCTYPE html>
                            <html lang='en'>
                            <head>
                                <meta charset='UTF-8'>
                                <title>Account Restored</title>
                                <style>
                                    body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                                    .container { width: 90%; max-width: 600px; margin: 20px auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; }
                                    .header { font-size: 24px; color: #00473e; }
                                    .content p { margin-bottom: 20px; }
                                    .button { display: inline-block; padding: 12px 25px; background-color: #faae2b; color: #000000; text-decoration: none; font-weight: bold; border-radius: 5px; }
                                    .footer { margin-top: 20px; font-size: 14px; color: #777; }
                                    .footer p { margin: 5px 0; }
                                </style>
                            </head>
                            <body>
                                <div class='container'>
                                    <h1 class='header'>Account Restored</h1>
                                    <div class='content'>
                                        <p>Hello " . htmlspecialchars($full_name) . ",</p>
                                        <p>Good news! Your account for the LGU Infrastructure System has been **restored** by the barangay administration.</p>
                                        <p>To regain access, please set up your password by clicking the link below. This link will replace any previous password you may have had.</p>
                                        <p style='text-align: center;'>
                                            <a href='{$setupLink}' class='button'>Set Up Your Password</a>
                                        </p>
                                        <p>This link will expire in <strong>24 hours</strong>.</p>
                                    </div>
                                    <div class='footer'>
                                        <p>Best regards,<br>Barangay Capri Admin</p>
                                    </div>
                                </div>
                            </body>
                            </html>
                            ";

                            $mail->send();
                            $conn->commit();
                            $_SESSION['action_message'] = "Resident account restored and password setup email sent.";
                            $_SESSION['action_type'] = 'success';
                        } catch (Exception $e) {
                            $conn->rollback();
                            error_log("Mailer Error (restore): " . $mail->ErrorInfo);
                            $_SESSION['action_message'] = "Account restored, but email failed. Error: {$mail->ErrorInfo}";
                            $_SESSION['action_type'] = 'error';
                        }
                    } else {
                        $conn->rollback();
                        $_SESSION['action_message'] = "Error restoring account: User not found.";
                        $_SESSION['action_type'] = 'error';
                    }
                } else if ($affected_rows === 0) {
                    $conn->rollback();
                    $_SESSION['action_message'] = "This resident is already approved. No action was taken.";
                    $_SESSION['action_type'] = 'error';
                } else {
                    $conn->rollback();
                    $_SESSION['action_message'] = "Error restoring resident: Database update failed.";
                    $_SESSION['action_type'] = 'error';
                }
            } catch (Exception $e) {
                $conn->rollback();
                $_SESSION['action_message'] = "Transaction failed during restoration: " . $e->getMessage();
                $_SESSION['action_type'] = 'error';
            }
            $stmt_update->close();
            header("Location: staff-manage-resident.php" . $redirect_params);
            exit();
            break;

            case 'add_user':
            // Determine if it's a Resident or Admin/Staff submission
            $is_resident = isset($_POST['add_first_name']) && !empty($_POST['add_first_name']);

            // Initialize variables for insertion
            $first_name = $is_resident ? trim($_POST['add_first_name']) : (trim($_POST['admin_first_name'] ?? ''));
            $middle_name = $is_resident ? trim($_POST['add_middle_name'] ?? '') : (trim($_POST['admin_middle_name'] ?? ''));
            $last_name = $is_resident ? trim($_POST['add_last_name']) : (trim($_POST['admin_last_name'] ?? ''));
            $suffix = $is_resident ? (trim($_POST['add_suffix'] ?? '') ?: NULL) : (trim($_POST['admin_suffix'] ?? '') ?: NULL); // NULL if empty
            $birthdate = $is_resident ? ($_POST['add_birthdate'] ?: NULL) : ($_POST['admin_birthdate'] ?? NULL); // NULL if empty
            $sex = $is_resident ? trim($_POST['add_sex']) : (trim($_POST['admin_sex'] ?? ''));
            $email = $is_resident ? trim($_POST['add_email']) : (trim($_POST['admin_email'] ?? ''));
            $cellphone_number = $is_resident ? (trim($_POST['add_cellphone_number'] ?? '') ?: NULL) : (trim($_POST['admin_cellphone_number'] ?? '') ?: NULL); // NULL if empty
            
            // Resident Specific Fields
            $civil_status = $is_resident ? trim($_POST['add_civil_status']) : 'N/A';
            $religion = $is_resident ? trim($_POST['add_religion']) : 'N/A';
            $house_number = $is_resident ? trim($_POST['add_house_number']) : 'N/A';
            $street = $is_resident ? trim($_POST['add_street']) : 'N/A';
            $area = $is_resident ? trim($_POST['add_area']) : 'N/A';

            // --- FIX FOR FATAL ERROR: Set default values for NOT NULL and attachment columns ---
            // 'proof_of_residency_type_name' is NOT NULL and has no default, causing the error.
            $residency_status = 'Owned'; // Default value from DB schema
            $proof_of_residency_type_name = $is_resident ? 'Added by Admin' : 'N/A'; 
            
            // Attachment columns (can be NULL)
            $profile_picture_attachment = NULL;
            $meralco_bill_attachment = NULL;
            $rented_proof_attachment = NULL;
            $bar_code = NULL;
            // -----------------------------------------------------------------------------------
            
            // Account Specific Fields
            $user_role = $is_resident ? 'resident' : trim($_POST['admin_user_role'] ?? 'staff');
            $password_input = $is_resident ? null : ($_POST['admin_password'] ?? null); 
            
            // Initial Status and Token Handling
            $status = 'approved';
            $password_token = null;
            $token_expiry = null;
            $hashed_password = null;
            $is_verified = 0; // Default for residents (will be set to 1 after email verification)

            if ($is_resident) {
                // Resident: Generate token for password setup, no initial password
                $password_token = bin2hex(random_bytes(32));
                $token_expiry = date('Y-m-d H:i:s', strtotime('+24 hours'));
                $is_verified = 0; // Residents need to verify via email
            } else {
                // Admin/Staff: Hash the password directly, no token
                if (!$password_input) {
                    $_SESSION['action_message'] = "Error: Password is required for Admin/Staff.";
                    $_SESSION['action_type'] = 'error';
                    $_SESSION['last_tab'] = 'adminStaffFormContent';
                    header("Location: staff-manage-resident.php" . $redirect_params);
                    exit();
                }
                $hashed_password = password_hash($password_input, PASSWORD_DEFAULT);
                $is_verified = 1; // Admin/Staff are automatically verified
            }
            
            // Input Validation
            if (empty($first_name) || empty($last_name) || empty($sex) || empty($email) || empty($civil_status) || empty($user_role) || ($is_resident && (empty($house_number) || empty($street) || empty($area)))) {
                $_SESSION['action_message'] = "Error: Please fill out all required fields.";
                $_SESSION['action_type'] = 'error';
                $_SESSION['last_tab'] = $is_resident ? 'residentFormContent' : 'adminStaffFormContent';
                header("Location: staff-manage-resident.php" . $redirect_params);
                exit();
            }

            $conn->begin_transaction();

            try {
                // Check if email already exists
                $sql_check_email = "SELECT user_id FROM users WHERE email = ?";
                $stmt_check_email = $conn->prepare($sql_check_email);
                $stmt_check_email->bind_param("s", $email);
                $stmt_check_email->execute();
                $result_check_email = $stmt_check_email->get_result();
                if ($result_check_email->num_rows > 0) {
                    $conn->rollback();
                    $_SESSION['action_message'] = "Error: Email address already registered.";
                    $_SESSION['action_type'] = 'error';
                    $_SESSION['last_tab'] = $is_resident ? 'residentFormContent' : 'adminStaffFormContent';
                    header("Location: staff-manage-resident.php" . $redirect_params);
                    exit();
                }
                $stmt_check_email->close();
                
                // --- REVISED SQL: Includes all columns that need explicit values including is_verified ---
                $sql_insert = "
                    INSERT INTO users (
                        first_name, middle_name, last_name, suffix, birthdate, sex, civil_status, email, profile_picture_attachment, cellphone_number, house_number, street, area, residency_status, proof_of_residency_type_name, religion, meralco_bill_attachment, rented_proof_attachment, password, user_role, status, password_token, token_expiry, bar_code, is_verified, created_at
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()
                    )"; 
                $stmt_insert = $conn->prepare($sql_insert);
                
                // BIND PARAM: 25 parameters now (added is_verified as integer)
                // cellphone_number is string (s) to preserve leading zeros, is_verified is tinyint (i)
                $types = "ssssssssssssssssssssssssi"; 

                $stmt_insert->bind_param($types, 
                    $first_name, 
                    $middle_name, 
                    $last_name, 
                    $suffix, 
                    $birthdate, 
                    $sex, 
                    $civil_status, 
                    $email, 
                    $profile_picture_attachment,
                    $cellphone_number, 
                    $house_number, 
                    $street, 
                    $area, 
                    $residency_status,
                    $proof_of_residency_type_name,
                    $religion, 
                    $meralco_bill_attachment,
                    $rented_proof_attachment,
                    $hashed_password, 
                    $user_role, 
                    $status, 
                    $password_token, 
                    $token_expiry,
                    $bar_code,
                    $is_verified // New: Added is_verified
                );
                $stmt_insert->execute();

                if ($stmt_insert->affected_rows === 1) {
                    if ($is_resident) {
                        // --- RESIDENT LOGIC: Send Password Setup Email ---
                        $full_name = trim($first_name . ' ' . $middle_name . ' ' . $last_name);
                        $to = $email;
                        $subject = "Account Approved - LGU Infrastructure System";
                        $setupLink = "http://localhost/capri/password-setup.php?token=" . $password_token;

                        $mail = new PHPMailer(true);
                        try {
                            $mail->SMTPDebug = 0; 
                            $mail->isSMTP();
                            $mail->Host       = 'smtp.gmail.com';
                            $mail->SMTPAuth   = true;
                            $mail->Username   = 'lgu1.infrastructureutilities@gmail.com'; // Change to your actual credentials
                            $mail->Password   = 'kpyv rwvp tmxw zvoq'; // Change to your actual credentials
                            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                            $mail->Port       = 587;
                            $mail->setFrom('no-reply@yourwebsite.com', 'no-reply');
                            $mail->addAddress($to, $full_name);
                            $mail->isHTML(true);
                            $mail->Subject = $subject;
                            $mail->Body    = "
                            <!DOCTYPE html>
                            <html lang='en'>
                            <head>
                                <meta charset='UTF-8'>
                                <title>Account Approved</title>
                                <style>
                                    body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                                    .container { width: 90%; max-width: 600px; margin: 20px auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; }
                                    .header { font-size: 24px; color: #00473e; }
                                    .content p { margin-bottom: 20px; }
                                    .button { display: inline-block; padding: 12px 25px; background-color: #faae2b; color: #000000; text-decoration: none; font-weight: bold; border-radius: 5px; }
                                    .footer { margin-top: 20px; font-size: 14px; color: #777; }
                                    .footer p { margin: 5px 0; }
                                </style>
                            </head>
                            <body>
                                <div class='container'>
                                    <h1 class='header'>Account Approved</h1>
                                    <div class='content'>
                                        <p>Hello " . htmlspecialchars($full_name) . ",</p>
                                        <p>Great news! Your resident account has been successfully created and approved by the admin. You can now set your password and access our services.</p>
                                        <p>Please click the button below to complete your setup:</p>
                                        <p style='text-align: center;'>
                                            <a href='{$setupLink}' class='button'>Set Up Your Password</a>
                                        </p>
                                        <p>This link will expire in <strong>24 hours</strong>.</p>
                                    </div>
                                    <div class='footer'>
                                        <p>Best regards,<br>Barangay Capri Admin</p>
                                    </div>
                                </div>
                            </body>
                            </html>
                            ";

                            $mail->send();
                            $conn->commit();
                            $_SESSION['action_message'] = "New resident added, approved, and password setup email sent successfully.";
                            $_SESSION['action_type'] = 'success';
                            $_SESSION['last_tab'] = 'residentFormContent';
                        } catch (Exception $e) {
                            $conn->rollback();
                            error_log("Mailer Error: " . $mail->ErrorInfo);
                            $_SESSION['action_message'] = "Resident added, but email could not be sent. Please check SMTP settings. Error: {$mail->ErrorInfo}";
                            $_SESSION['action_type'] = 'error';
                            $_SESSION['last_tab'] = 'residentFormContent';
                        }
                    } else {
                        // --- ADMIN/STAFF LOGIC: Password already hashed, no email needed ---
                        $conn->commit();
                        $_SESSION['action_message'] = "New Admin/Staff account added successfully with role: " . $user_role;
                        $_SESSION['action_type'] = 'success';
                        $_SESSION['last_tab'] = 'adminStaffFormContent';
                    }
                } else {
                    $conn->rollback();
                    $_SESSION['action_message'] = "Error adding new user: Database insertion failed.";
                    $_SESSION['action_type'] = 'error';
                    $_SESSION['last_tab'] = $is_resident ? 'residentFormContent' : 'adminStaffFormContent';
                }
            } catch (Exception $e) {
                $conn->rollback();
                $_SESSION['action_message'] = "Transaction failed while adding user: " . $e->getMessage();
                $_SESSION['action_type'] = 'error';
                $_SESSION['last_tab'] = $is_resident ? 'residentFormContent' : 'adminStaffFormContent';
            }
            $stmt_insert->close();
            header("Location: staff-manage-resident.php" . $redirect_params);
            exit();
            break;
        
        case 'resend_all_inactive':
            $conn->begin_transaction();
            try {
                // 1. Find all inactive (approved, password IS NULL) users
                $sql_find = "SELECT user_id, first_name, middle_name, last_name, email FROM users WHERE status = 'approved' AND password IS NULL AND user_role = 'resident'";
                $result_find = $conn->query($sql_find);
                $users_to_notify = [];
                
                if ($result_find && $result_find->num_rows > 0) {
                    while ($row = $result_find->fetch_assoc()) {
                        $users_to_notify[] = $row;
                    }
                } else {
                    $_SESSION['action_message'] = "No inactive approved residents found to notify.";
                    $_SESSION['action_type'] = 'error'; // or 'info'
                    header("Location: staff-manage-resident.php" . $redirect_params);
                    exit();
                }
                
                // 2. Prepare update statement
                $sql_update = "UPDATE users SET password_token = ?, token_expiry = ? WHERE user_id = ?";
                $stmt_update = $conn->prepare($sql_update);
                
                $email_failures = [];
                $email_successes = 0;
                
                // 3. Loop, update token, and send mail
                foreach ($users_to_notify as $user) {
                    $token = bin2hex(random_bytes(32));
                    $token_expiry = date('Y-m-d H:i:s', strtotime('+24 hours'));
                    
                    // Update DB with new token
                    $stmt_update->bind_param("ssi", $token, $token_expiry, $user['user_id']);
                    $stmt_update->execute();
                    
                    // Send email
                    $full_name = trim($user['first_name'] . ' ' . $user['middle_name'] . ' ' . $user['last_name']);
                    $to = $user['email'];
                    $subject = "Account Approved - Set Your Password";
                    $setupLink = "http://localhost/capri/password-setup.php?token=" . $token;
                    
                    $mail = new PHPMailer(true);
                    try {
                        // (Same PHPMailer config as 'approve' case)
                        $mail->SMTPDebug = 0; 
                        $mail->isSMTP();
                        $mail->Host       = 'smtp.gmail.com';
                        $mail->SMTPAuth   = true;
                        $mail->Username   = 'lgu1.infrastructureutilities@gmail.com';
                        $mail->Password   = 'kpyv rwvp tmxw zvoq';
                        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                        $mail->Port       = 587;
                        $mail->setFrom('no-reply@yourwebsite.com', 'LGU 1 Barangay Capri Admin');
                        $mail->addAddress($to, $full_name);
                        $mail->isHTML(true);
                        $mail->Subject = $subject;
                        
                        $mail->Body    = "
                        <!DOCTYPE html>
                        <html lang='en'>
                        <head>
                            <meta charset='UTF-8'>
                            <title>Account Approved</title>
                            <style>
                                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                                .container { width: 90%; max-width: 600px; margin: 20px auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; }
                                .header { font-size: 24px; color: #00473e; }
                                .content p { margin-bottom: 20px; }
                                .button { display: inline-block; padding: 12px 25px; background-color: #faae2b; color: #000000; text-decoration: none; font-weight: bold; border-radius: 5px; }
                                .footer { margin-top: 20px; font-size: 14px; color: #777; }
                                .footer p { margin: 5px 0; }
                            </style>
                        </head>
                        <body>
                            <div class='container'>
                                <h1 class='header'>Account Approved</h1>
                                <div class='content'>
                                    <p>Hello " . htmlspecialchars($full_name) . ",</p>
                                    <p>Great news! Your account has been successfully verified. You can now set your password and access our services.</p>
                                    <p>Please click the button below to complete your setup:</p>
                                    <p style='text-align: center;'>
                                        <a href='{$setupLink}' class='button'>Set Up Your Password</a>
                                    </p>
                                    <p>This link will expire in <strong>24 hours</strong>.</p>
                                </div>
                                <div class='footer'>
                                    <p>Best regards,<br>Barangay Capri Admin</p>
                                </div>
                            </div>
                        </body>
                        </html>
                        ";
                        
                        $mail->send();
                        $email_successes++;
                    } catch (Exception $e) {
                        // Log email failure but don't stop the loop
                        $email_failures[] = $user['email'];
                        error_log("Mailer Error (resend_all) for {$user['email']}: " . $mail->ErrorInfo);
                    }
                }
                
                $stmt_update->close();
                $conn->commit();
                
                // 4. Set session message based on results
                $message = "Successfully resent links to $email_successes user(s).";
                if (!empty($email_failures)) {
                    $message .= " Failed to send to " . count($email_failures) . " user(s). Check error log.";
                    $_SESSION['action_type'] = 'error';
                } else {
                    $_SESSION['action_type'] = 'success';
                }
                $_SESSION['action_message'] = $message;
                
            } catch (Exception $e) {
                $conn->rollback();
                $_SESSION['action_message'] = "A database error occurred: " . $e->getMessage();
                $_SESSION['action_type'] = 'error';
            }
            
            header("Location: staff-manage-resident.php" . $redirect_params);
            exit();
            break;

        case 'add_resident':
            // Extract data from POST
            $first_name = htmlspecialchars($_POST['add_first_name']);
            $middle_name = htmlspecialchars($_POST['add_middle_name'] ?? '');
            $last_name = htmlspecialchars($_POST['add_last_name']);
            $sex = htmlspecialchars($_POST['add_sex']);
            $civil_status = htmlspecialchars($_POST['add_civil_status']);
            $email = htmlspecialchars($_POST['add_email']);
            $cellphone_number = htmlspecialchars($_POST['add_cellphone_number']);
            $street = htmlspecialchars($_POST['add_street']);
            $area = htmlspecialchars($_POST['add_area']);
            $religion = htmlspecialchars($_POST['add_religion']);
            $birthdate = htmlspecialchars($_POST['add_birthdate']);
            
            $password_token = bin2hex(random_bytes(32));
            $token_expiry = date('Y-m-d H:i:s', strtotime('+24 hours'));
            
            $created_at = date('Y-m-d H:i:s');
            $user_role = 'resident';
            $status = 'approved';

            if (empty($first_name) || empty($last_name) || empty($email) || empty($sex) || empty($civil_status) || empty($street) || empty($area) || empty($religion)) {
                $_SESSION['action_message'] = "Error: Please fill all required fields for adding a resident.";
                $_SESSION['action_type'] = 'error';
                header("Location: staff-manage-resident.php" . $redirect_params);
                exit();
            }

            // Check if email already exists
            $stmt_check_email = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
            $stmt_check_email->bind_param("s", $email);
            $stmt_check_email->execute();
            $stmt_check_email->store_result();
            if ($stmt_check_email->num_rows > 0) {
                $_SESSION['action_message'] = "Error: Email already exists in the system.";
                $_SESSION['action_type'] = 'error';
                header("Location: staff-manage-resident.php" . $redirect_params);
                exit();
            }
            $stmt_check_email->close();

            $conn->begin_transaction();

            try {
                $sql_insert = "INSERT INTO users (first_name, middle_name, last_name, birthdate, sex, civil_status, email, cellphone_number, street, area, religion, password_token, token_expiry, created_at, user_role, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt_insert = $conn->prepare($sql_insert);
                $stmt_insert->bind_param("ssssssssssssssss",
                    $first_name, $middle_name, $last_name, $birthdate, $sex, $civil_status, $email,
                    $cellphone_number,  $street, $area,
                    $religion, $password_token, $token_expiry, $created_at, $user_role, $status
                );

                if ($stmt_insert->execute()) {
                    $full_name_new_user = trim($first_name . ' ' . $middle_name . ' ' . $last_name);
                    $to_new_user = $email;
                    $subject_new_user = "Welcome to LGU Infrastructure System - Set Your Password!";
                        $setupLink_new_user = "http://localhost/capri/password-setup.php?token=" . $password_token;

                    $mail_new_user = new PHPMailer(true);
                    try {
                        $mail_new_user->SMTPDebug = 0; 
                        $mail_new_user->isSMTP();
                        $mail_new_user->Host       = 'smtp.gmail.com';
                        $mail_new_user->SMTPAuth   = true;
                        $mail_new_user->Username   = 'lgu1.infrastructureutilities@gmail.com';
                        $mail_new_user->Password   = 'kpyv rwvp tmxw zvoq';
                        $mail_new_user->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                        $mail_new_user->Port       = 587;
                        $mail_new_user->setFrom('no-reply@yourwebsite.com', 'no-reply');
                        $mail_new_user->addAddress($to_new_user, $full_name_new_user);
                        $mail_new_user->isHTML(true);
                        $mail_new_user->Subject = $subject_new_user;
                        $mail_new_user->Body    = "
                        <!DOCTYPE html>
                        <html lang='en'>
                        <head>
                            <meta charset='UTF-8'>
                            <title>Welcome to LGU Infrastructure System!</title>
                            <style>
                                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                                .container { width: 90%; max-width: 600px; margin: 20px auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px; }
                                .header { font-size: 24px; color: #00473e; }
                                .content p { margin-bottom: 20px; }
                                .button { display: inline-block; padding: 12px 25px; background-color: #faae2b; color: #000000; text-decoration: none; font-weight: bold; border-radius: 5px; }
                                .footer { margin-top: 20px; font-size: 14px; color: #777; }
                                .footer p { margin: 5px 0; }
                            </style>
                        </head>
                        <body>
                            <div class='container'>
                                <h1 class='header'>Welcome!</h1>
                                <div class='content'>
                                    <p>Hi " . htmlspecialchars($full_name_new_user) . ",</p>
                                    <p>Your account for the LGU Infrastructure System has been created by the administration. You are now an approved resident.</p>
                                    <p>To access your account, please set up your password by clicking the link below:</p>
                                    <p style='text-align: center;'>
                                        <a href='{$setupLink_new_user}' class='button'>Set Up Your Password</a>
                                    </p>
                                    <p>This link is valid for <strong>24 hours</strong>.</p>
                                </div>
                                <div class='footer'>
                                    <p>Best regards,<br>Barangay Capri Admin</p>
                                </div>
                            </div>
                        </body>
                        </html>
                        ";
                        
                        $mail_new_user->send();
                        $conn->commit();
                        $_SESSION['action_message'] = "New resident " . $first_name . " " . $last_name . " added. Password setup email sent.";
                        $_SESSION['action_type'] = 'success';
                        $_SESSION['last_tab'] = 'residentFormContent'; // <-- ADD THIS LINE
                        header("Location: staff-manage-resident.php?role_filter=approved"); // Redirect to approved list after adding
                        exit();
                    } catch (Exception $e) {
                        $conn->rollback();
                        error_log("Mailer Error (add_resident): " . $mail_new_user->ErrorInfo);
                        $_SESSION['action_message'] = "Resident added, but email failed. Please notify the resident to check their email later or cellphone support. Error: {$mail_new_user->ErrorInfo}";
                        $_SESSION['action_type'] = 'error';
                        $_SESSION['last_tab'] = 'residentFormContent'; // <-- ADD THIS LINE
                        header("Location: staff-manage-resident.php" . $redirect_params);
                        exit();
                    }
                } else {
                    $conn->rollback();
                    $_SESSION['action_message'] = "Error adding resident to database: " . $stmt_insert->error;
                    $_SESSION['action_type'] = 'error';
                    $_SESSION['last_tab'] = $is_resident ? 'residentFormContent' : 'adminStaffFormContent'; // <-- ADD THIS LINE
                    error_log("Error adding resident to database: " . $stmt_insert->error);
                    header("Location: staff-manage-resident.php" . $redirect_params);
                    exit();
                }
            } catch (Exception $e) {
                $conn->rollback();
                $_SESSION['action_message'] = "Transaction failed during resident addition: " . $e->getMessage();
                $_SESSION['action_type'] = 'error';
                header("Location: staff-manage-resident.php" . $redirect_params);
                exit();
            }
            $stmt_insert->close();
            break;

        default:
            $_SESSION['action_message'] = "Invalid action performed.";
            $_SESSION['action_type'] = 'error';
            header("Location: staff-manage-resident.php" . $redirect_params);
            exit();
    }
}

// Check for and display action messages
$action_message = $_SESSION['action_message'] ?? '';
$action_type = $_SESSION['action_type'] ?? '';
unset($_SESSION['action_message']);
unset($_SESSION['action_type']);


// --- Data Fetching for Charts and Table (FOR INITIAL PAGE LOAD) ---

$base_sql = "SELECT user_id, bar_code, first_name, middle_name, last_name, birthdate, sex, civil_status, email, cellphone_number, house_number, street, area, religion, status, deactivation_reason, user_role, meralco_bill_attachment, rented_proof_attachment, residency_status, created_at, proof_of_residency_type_name, password, is_verified, is_resubmit FROM users WHERE 1=1";

// --- Data for Role Distribution Chart (Only Fully Active Users) ---
// Excludes: pending users AND inactive users (approved but not verified)
$role_counts = [];
$role_sql = "SELECT user_role, COUNT(*) AS count FROM users WHERE status != 'pending' AND NOT (status = 'approved' AND is_verified = 0) GROUP BY user_role";
$role_result = $conn->query($role_sql);
if ($role_result) {
    while ($row = $role_result->fetch_assoc()) {
        $role_counts[$row['user_role']] = $row['count'];
    }
} else {
    error_log("Error fetching role counts: " . $conn->error);
}
$chart_role_data = [
    'resident' => $role_counts['resident'] ?? 0,
    'admin' => $role_counts['admin'] ?? 0,
    'staff' => $role_counts['staff'] ?? 0
];

// --- Count Inactive Users (approved but not verified) ---
$inactive_count_sql = "SELECT COUNT(*) AS count FROM users WHERE status = 'approved' AND is_verified = 0";
$inactive_count_result = $conn->query($inactive_count_sql);
$inactive_count = 0;
if ($inactive_count_result) {
    $inactive_row = $inactive_count_result->fetch_assoc();
    $inactive_count = $inactive_row['count'] ?? 0;
} else {
    error_log("Error fetching inactive count: " . $conn->error);
}

// --- Count Pending Users ---
$pending_count_sql = "SELECT COUNT(*) AS count FROM users WHERE status = 'pending'";
$pending_count_result = $conn->query($pending_count_sql);
$pending_count = 0;
if ($pending_count_result) {
    $pending_row = $pending_count_result->fetch_assoc();
    $pending_count = $pending_row['count'] ?? 0;
} else {
    error_log("Error fetching pending count: " . $conn->error);
}

// --- Count Deactivated Users ---
$deactivated_count_sql = "SELECT COUNT(*) AS count FROM users WHERE status = 'deactivated'";
$deactivated_count_result = $conn->query($deactivated_count_sql);
$deactivated_count = 0;
if ($deactivated_count_result) {
    $deactivated_row = $deactivated_count_result->fetch_assoc();
    $deactivated_count = $deactivated_row['count'] ?? 0;
} else {
    error_log("Error fetching deactivated count: " . $conn->error);
}

// --- Count Returned Users ---
$returned_count_sql = "SELECT COUNT(*) AS count FROM users WHERE status = 'returned'";
$returned_count_result = $conn->query($returned_count_sql);
$returned_count = 0;
if ($returned_count_result) {
    $returned_row = $returned_count_result->fetch_assoc();
    $returned_count = $returned_row['count'] ?? 0;
} else {
    error_log("Error fetching returned count: " . $conn->error);
}

// --- Count All Non-Pending Users (for All Residents tab) ---
// Excludes: pending users AND inactive users (approved but not verified)
$all_non_pending_count_sql = "SELECT COUNT(*) AS count FROM users WHERE status != 'pending' AND NOT (status = 'approved' AND is_verified = 0)";
$all_non_pending_count_result = $conn->query($all_non_pending_count_sql);
$all_non_pending_count = 0;
if ($all_non_pending_count_result) {
    $all_non_pending_row = $all_non_pending_count_result->fetch_assoc();
    $all_non_pending_count = $all_non_pending_row['count'] ?? 0;
} else {
    error_log("Error fetching all non-pending count: " . $conn->error);
}


// --- Data for Area Distribution Chart (Only Fully Active Users) ---
$area_counts = [];
$area_sql = "SELECT area, COUNT(*) AS count FROM users WHERE status != 'pending' AND NOT (status = 'approved' AND is_verified = 0) GROUP BY area ORDER BY area ASC";
$area_result = $conn->query($area_sql);
if ($area_result) {
    while ($row = $area_result->fetch_assoc()) {
        $area_counts[strtoupper($row['area'])] = $row['count']; 
    }
} else {
    error_log("Error fetching area counts: " . $conn->error);
}
$expected_areas = ['AREA 1', 'AREA 2', 'AREA 3', 'AREA 4', 'AREA 5', 'AREA 6'];
$chart_area_data = [];
foreach ($expected_areas as $area) {
    $chart_area_data[$area] = $area_counts[$area] ?? 0;
}


// --- Data for Sex Distribution Chart (Only Fully Active Users) ---
$sex_counts = [];
$sex_sql = "SELECT sex, COUNT(*) AS count FROM users WHERE status != 'pending' AND NOT (status = 'approved' AND is_verified = 0) GROUP BY sex";
$sex_result = $conn->query($sex_sql);
if ($sex_result) {
    while ($row = $sex_result->fetch_assoc()) {
        $sex_counts[$row['sex']] = $row['count'];
    }
} else {
    error_log("Error fetching sex counts: " . $conn->error);
}
$chart_sex_data = [
    'Male' => $sex_counts['Male'] ?? 0,
    'Female' => $sex_counts['Female'] ?? 0
];


// --- Data for Monthly Registration Trend Chart (Only Fully Active Users) ---
$monthly_registrations = [];
$monthly_sql = "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS count FROM users WHERE status != 'pending' AND NOT (status = 'approved' AND is_verified = 0) GROUP BY month ORDER BY month ASC";
$monthly_result = $conn->query($monthly_sql);
if ($monthly_result) {
    while ($row = $monthly_result->fetch_assoc()) {
        $monthly_registrations[$row['month']] = $row['count'];
    }
} else {
    error_log("Error fetching monthly registrations: " . $conn->error);
}


// --- Filter and Fetch Data for the Main Table ---

$sql_table_data = $base_sql;
$params = [];
$types = "";

// Apply role filter for table
if ($role_filter !== 'all' && in_array($role_filter, ['resident', 'admin', 'staff'])) {
    $sql_table_data .= " AND user_role = ?";
    $params[] = $role_filter;
    $types .= "s";
}

// Apply area filter for table
if ($area_filter !== 'all' && in_array($area_filter, ['AREA 1', 'AREA 2', 'AREA 3', 'AREA 4', 'AREA 5', 'AREA 6'])) {
    $sql_table_data .= " AND area = ?";
    $params[] = $area_filter;
    $types .= "s";
}

// Apply sex filter for table
if ($sex_filter !== 'all' && in_array($sex_filter, ['Male', 'Female'])) {
    $sql_table_data .= " AND sex = ?";
    $params[] = $sex_filter;
    $types .= "s";
}

// Add search functionality for table
if (!empty($search_query)) {
    $search_term_like = '%' . $search_query . '%';
    $sql_table_data .= " AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR area LIKE ? OR religion LIKE ?)";
$params = array_merge($params, [$search_term_like, $search_term_like, $search_term_like, $search_term_like, $search_term_like]);
$types .= "sssss";
}

$sql_table_data .= " ORDER BY created_at DESC";

if (!empty($params)) {
    $stmt_table = $conn->prepare($sql_table_data);
    if ($stmt_table) {
        $stmt_table->bind_param($types, ...$params);
        $stmt_table->execute();
        $table_result = $stmt_table->get_result();
    } else {
        error_log("Failed to prepare table data statement: " . $conn->error);
        $table_result = false;
    }
} else {
    $table_result = $conn->query($sql_table_data);
}

// Prepare data for JavaScript (INITIAL LOAD)
$dashboard_data_js = [
    'chart_role_data' => $chart_role_data,
    'chart_area_data' => $chart_area_data,
    'chart_sex_data' => $chart_sex_data,
    'monthly_registrations' => $monthly_registrations,
    'current_filters' => [
        'role_filter' => $role_filter,
        'area_filter' => $area_filter,
        'sex_filter' => $sex_filter,
        'search_query' => $search_query
    ]
];
$all_residents = [];
if ($table_result) {
    while ($row = $table_result->fetch_assoc()) {
        $all_residents[] = $row;
    }
}

// Sort $all_residents to prioritize: admin > staff > resident, then by created_at DESC within each role
usort($all_residents, function($a, $b) {
    // Define role priority (lower number = higher priority)
    $role_priority = [
        'admin' => 1,
        'staff' => 2,
        'resident' => 3
    ];
    
    $a_priority = $role_priority[$a['user_role']] ?? 999;
    $b_priority = $role_priority[$b['user_role']] ?? 999;
    
    // If roles are different, sort by role priority
    if ($a_priority !== $b_priority) {
        return $a_priority - $b_priority;
    }
    
    // If roles are the same, sort by created_at DESC (newest first)
    return strtotime($b['created_at']) - strtotime($a['created_at']);
});

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Residents</title>
    <link rel="icon" type="image/png" href="logo.jpg" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        body {
            font-family: 'Inter', sans-serif;
        }
        .container {
            display: flex;
            min-height: 100vh;
        }
        .main-content {
            flex-grow: 1;
            padding: 1rem;
            transition: margin-left 0.3s ease-in-out;
            max-width: 100%; /* Add this line */
        }
        @media (min-width: 1024px) {
            .main-content {
                margin-left: 16rem; /* Match the sidebar width */
            }
        }
        .action-button {
            transition: all 0.2s ease-in-out;
        }
        .action-button:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        
        /* --- START: ENHANCED MODAL STYLES --- */
        .modal-overlay {
            background-color: rgba(0, 0, 0, 0.75);
            transition: opacity 0.3s ease-in-out;
        }
        
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: scale(0.95) translateY(-20px);
            }
            to {
                opacity: 1;
                transform: scale(1) translateY(0);
            }
        }
        
        .animate-fade-in {
            animation: fadeIn 0.3s ease-out;
        }
        
        /* Styling for the new "View Details" modal (from resident-profile.php) */
        .info-card {
            background-color: white;
            padding: 1rem;
            border-radius: 0.5rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            border-left: 4px solid #faae2b; /* lgu-highlight */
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
        .info-item-grid-full {
            display: grid;
            grid-template-columns: 1fr;
            padding: 0.5rem 0;
            border-bottom: 1px dotted rgba(0, 71, 62, 0.1);
        }
        .info-item-grid-full:last-child {
            border-bottom: none;
        }
        /* --- END: NEW MODAL STYLES --- */

        /* Dashboard Card Styling */
        .dashboard-card {
            background-color: white;
            padding: 1.5rem;
            border-radius: 0.75rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border: 1px solid #00332c;
            display: flex;
            flex-direction: column;
            align-items: center; /* Center content in cards */
        }
        .dashboard-card-title {
            color: #00473e;
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 1rem;
            text-align: center;
        }
        .chart-container {
            position: relative;
            width: 100%;
            height: 250px; /* Fixed height for consistency */
            margin-top: 1rem;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        /* Action Message Styling - Modern Toast Design */
        .action-message-container {
            position: fixed;
            top: 1.25rem;
            right: 1.25rem;
            left: 1.25rem;
            z-index: 1000;
            max-width: 384px;
            margin-left: auto;
        }
        
        @media (max-width: 768px) {
            .action-message-container {
                left: 1.25rem;
                right: 1.25rem;
            }
        }
        
        .action-message {
            background-color: white;
            border-radius: 0.75rem;
            padding: 1rem;
            display: flex;
            align-items: flex-start;
            gap: 0.75rem;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            animation: bounceIn 0.4s ease-out forwards;
        }
        
        .action-message.success {
            border-left: 4px solid #10b981;
        }
        
        .action-message.error {
            border-left: 4px solid #f43f5e;
        }
        
        .action-message.warning {
            border-left: 4px solid #f59e0b;
        }
        
        .action-message-icon {
            padding: 0.5rem;
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .action-message.success .action-message-icon {
            background-color: #d1fae5;
            color: #10b981;
        }
        
        .action-message.error .action-message-icon {
            background-color: #ffe4e6;
            color: #f43f5e;
        }
        
        .action-message.warning .action-message-icon {
            background-color: #fef3c7;
            color: #f59e0b;
        }
        
        .action-message-content {
            flex: 1;
        }
        
        .action-message-title {
            font-size: 0.875rem;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 0.25rem;
        }
        
        .action-message-text {
            font-size: 0.75rem;
            color: #64748b;
        }
        
        .action-message .close-btn {
            background: none;
            border: none;
            cursor: pointer;
            color: #94a3b8;
            font-size: 0.75rem;
            padding: 0.25rem;
            transition: color 0.2s;
        }
        
        .action-message .close-btn:hover {
            color: #475569;
        }
        
        @keyframes bounceIn {
            0% { 
                opacity: 0; 
                transform: translateY(-20px) scale(0.95); 
            }
            70% { 
                transform: translateY(5px) scale(1.02); 
            }
            100% { 
                opacity: 1; 
                transform: translateY(0) scale(1); 
            }
        }
        /* Mobile-first table styling */
        @media (max-width: 767px) {
            table.min-w-full thead {
                display: none; /* Hide the table header on small screens */
            }
            table.min-w-full tr {
                display: block;
                margin-bottom: 1rem;
                border-bottom: 2px solid #ddd;
                background-color: #f9f9f9;
                border-radius: 0.5rem;
                padding: 1rem;
            }
            table.min-w-full td {
                display: block;
                text-align: right;
                border-bottom: 1px dashed #efefef;
                padding: 0.5rem 0;
                font-size: 0.9rem;
                position: relative;
            }
            table.min-w-full td:before {
                content: attr(data-label);
                position: absolute;
                left: 0;
                width: 50%;
                padding-left: 0.5rem;
                text-align: left;
                font-weight: bold;
                color: #00473e; /* lgu-headline */
            }
            table.min-w-full td:last-child {
                border-bottom: none;
            }
            table.min-w-full .px-6 {
                padding-left: 0.5rem;
                padding-right: 0.5rem;
            }
        }

        @keyframes modal-entrance {
            from { opacity: 0; transform: scale(0.95) translateY(-10px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }
        .animate-modal-entrance {
            animation: modal-entrance 0.2s ease-out forwards;
        }
    </style>
</head>
<?php
// ===================================
// PREPARE CHART DATA FOR JAVASCRIPT
// ===================================
$dashboard_data_js = [
    'chart_role_data' => ['resident' => 0, 'admin' => 0, 'staff' => 0],
    'chart_area_data' => [],
    'chart_sex_data' => ['Male' => 0, 'Female' => 0],
    'monthly_registrations' => [],
    'current_filters' => [
        'role_filter' => $role_filter,
        'area_filter' => $area_filter,
        'sex_filter' => $sex_filter,
        'search_query' => $search_query
    ]
];
?>
<body class="bg-gray-100 font-sans leading-normal tracking-normal">
    <?php include 'staff-sidebar.php'; ?>
    <div class="lg:ml-72 pt-20 p-4 md:pt-8 md:p-8">

        <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
            <div class="flex items-center px-5 py-4">
                <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                    <i class="fa-solid fa-bars-staggered text-xl"></i>
                </button>

                <div class="space-y-1"> 
                    <h1 class="text-sm font-bold text-white tracking-tight">
                        Resident<span class="text-lgu-accent">Monitoring</span>
                    </h1>
                    <p class="text-gray-300 text-s">
                        Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($user_first_name); ?></span>!
                    </p>
                </div>
                    <div class="flex items-center gap-2 sm:gap-3">
                    <a href="admin-notification.php" class="relative p-2 sm:p-2.5 bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl hover:bg-black/40 transition-all group shadow-glow">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 sm:h-6 sm:w-6 text-lgu-accent group-hover:scale-110 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                        </svg>
                        <span class="absolute top-1.5 right-1.5 sm:top-2 sm:right-2.5 flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-red-500"></span>
                        </span>
                    </a>

                    <div class="bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl px-3 py-1.5 sm:px-6 sm:py-2.5 min-w-[140px] sm:min-w-[190px] text-center shadow-glow">
                        <div id="current-date-mobile" class="text-[8px] sm:text-[10px] font-medium text-gray-300 uppercase tracking-widest leading-tight"></div>
                        <div id="current-time-mobile" class="text-base sm:text-xl font-bold text-lgu-accent tracking-tighter"></div>
                    </div>
                </div>
            </div>
        </header>

        <div class="lg:hidden mb-6 pt-4"> <button id="add-resident-btn-mobile" onclick="document.getElementById('add-resident-btn').click()" class="w-full bg-lgu-accent text-lgu-headline font-bold py-4 px-6 rounded-xl shadow-md flex items-center justify-center">
                <i class="fas fa-plus-circle mr-2"></i> Add New Resident
            </button>
        </div>

        <section class="hidden md:block mb-6 pt-0 lg:mt-0">
                <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                        <div>
                            <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Admin Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Resident <span class="text-[#faae2b]">Monitoring</span>
                            </h2>
                            <p class="text-gray-300 text-s mt-0.5">
                                Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($user_first_name); ?></span>!
                            </p>
                        </div>

                        <div class="flex items-center gap-3">
                <a href="admin-notification.php" class="relative p-2.5 bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl hover:bg-black/40 transition-all group shadow-glow">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-lgu-accent group-hover:scale-110 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                    </svg>
                    <span class="absolute top-2 right-2.5 flex h-2 w-2">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2 w-2 bg-red-500"></span>
                    </span>
                </a>

                        <div class="bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl px-6 py-2.5 min-w-[190px] text-center shadow-glow">
                            <div id="current-date" class="text-[10px] font-medium text-gray-300 uppercase tracking-widest"></div>
                            <div id="current-time" class="text-xl font-bold text-lgu-accent tracking-tighter"></div>
                        </div>
                    </div>
                            </div>
                        </div>
        </section>

        <?php if (!empty($action_message)): ?>
            <div id="action-message-container" class="action-message-container">
                <div class="action-message <?php echo htmlspecialchars($action_type); ?>">
                    <div class="action-message-icon">
                        <?php if ($action_type === 'success'): ?>
                            <i class="fa-solid fa-check-circle"></i>
                        <?php elseif ($action_type === 'error'): ?>
                            <i class="fa-solid fa-circle-exclamation"></i>
                        <?php elseif ($action_type === 'warning'): ?>
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        <?php endif; ?>
                    </div>
                    <div class="action-message-content">
                        <h4 class="action-message-title">
                            <?php 
                            if ($action_type === 'success') echo 'Success!';
                            elseif ($action_type === 'error') echo 'Oops!';
                            elseif ($action_type === 'warning') echo 'Warning!';
                            ?>
                        </h4>
                        <p class="action-message-text"><?php echo htmlspecialchars($action_message); ?></p>
                    </div>
                    <button class="close-btn" onclick="dismissActionMessage()">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>
        <?php endif; ?>

        <button id="add-resident-btn" class="hidden md:flex bg-lgu-accent hover:bg-lgu-accent/90 text-lgu-headline font-bold py-3 px-6 rounded-xl transition duration-300 items-center shadow-lg transform hover:-translate-y-1">
            <i class="fas fa-plus-circle mr-2"></i> Add New Resident
        </button>
            <br>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 -mt-2 md:mt-4 mb-6">
            <div class="dashboard-card cursor-pointer" data-filter-type="role">
                <h2 class="dashboard-card-title">Residents by Roles</h2>
                <div class="chart-container">
                    <canvas id="statusChart"></canvas>  
                </div>
            </div>
            <div class="dashboard-card cursor-pointer" data-filter-type="area">
                <h2 class="dashboard-card-title">Residents by Area</h2>
                <div class="chart-container">
                    <canvas id="areaChart"></canvas>
                </div>
            </div>
            <div class="dashboard-card cursor-pointer" data-filter-type="sex">
                <h2 class="dashboard-card-title">Residents by Sex</h2>
                <div class="chart-container">
                    <canvas id="sexChart"></canvas>
                </div>
            </div>
            <div class="dashboard-card lg:col-span-1">
                <h2 class="dashboard-card-title">Monthly Registrations</h2>
                <div class="chart-container">
                    <canvas id="monthlyRegistrationsChart"></canvas>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-xl shadow-md border border-lgu-stroke mb-6">
    <form action="staff-manage-resident.php" method="GET" class="flex flex-col sm:flex-row items-center space-y-4 sm:space-y-0 sm:space-x-4 w-full">
        
        <input type="hidden" name="role_filter" value="<?php echo htmlspecialchars($role_filter); ?>">
        <input type="hidden" name="area_filter" id="areaFilterHiddenInput" value="<?php echo htmlspecialchars($area_filter); ?>">
        <input type="hidden" name="sex_filter" value="<?php echo htmlspecialchars($sex_filter); ?>">
        <input type="hidden" name="tab" id="active-tab-input" value="<?php echo htmlspecialchars($active_tab); ?>">

        <div class="relative w-full flex-grow">
            <input type="search" name="search" placeholder="Search by name, email, or area..." value="<?php echo htmlspecialchars($search_query); ?>" class="w-full p-2 pl-10 border border-gray-300 rounded-md focus:outline-none focus:ring focus:ring-lgu-highlight focus:border-lgu-highlight text-sm">
            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
        </div>

        <div class="flex items-center gap-2 w-full sm:w-auto">
            <button type="submit" class="bg-lgu-button text-lgu-button-text font-semibold py-2 px-8 rounded-lg shadow transition duration-150 ease-in-out flex items-center justify-center w-full sm:w-auto">
                <i class="fa-solid fa-filter mr-2"></i> Apply
            </button>

            <a href="staff-manage-resident.php" class="bg-gray-500 hover:bg-gray-600 text-white font-semibold py-2 px-8 rounded-lg shadow transition duration-150 ease-in-out flex items-center justify-center w-full sm:w-auto">
                <i class="fa-solid fa-eraser mr-2"></i> Clear
            </a>
        </div>
    </form>
</div>


        <div class="bg-white p-6 rounded-xl shadow-md border border-lgu-stroke">
            <h2 class="text-xl font-semibold text-lgu-headline mb-4">User Management</h2>

            <div class="border-b border-gray-200 mb-4">
                <nav class="flex space-x-4" aria-label="Tabs">
                    <a href="?tab=pending&role_filter=all&area_filter=<?php echo htmlspecialchars($area_filter); ?>&sex_filter=<?php echo htmlspecialchars($sex_filter); ?>&search=<?php echo htmlspecialchars($search_query); ?>" 
                       class="<?php echo ($active_tab === 'pending' ? 'border-b-2 border-lgu-headline text-lgu-headline' : 'text-gray-500 hover:text-gray-700'); ?> px-3 py-2 font-medium text-sm">
                        Pending (<?php echo $pending_count; ?>)
                    </a>
                    <a href="?tab=returned&role_filter=all&area_filter=<?php echo htmlspecialchars($area_filter); ?>&sex_filter=<?php echo htmlspecialchars($sex_filter); ?>&search=<?php echo htmlspecialchars($search_query); ?>" 
                       class="<?php echo ($active_tab === 'returned' ? 'border-b-2 border-lgu-headline text-lgu-headline' : 'text-gray-500 hover:text-gray-700'); ?> px-3 py-2 font-medium text-sm">
                        Returned (<?php echo $returned_count; ?>)
                    </a>
                    <a href="?tab=all&role_filter=all&area_filter=<?php echo htmlspecialchars($area_filter); ?>&sex_filter=<?php echo htmlspecialchars($sex_filter); ?>&search=<?php echo htmlspecialchars($search_query); ?>" 
                       class="<?php echo ($active_tab === 'all' ? 'border-b-2 border-lgu-headline text-lgu-headline' : 'text-gray-500 hover:text-gray-700'); ?> px-3 py-2 font-medium text-sm">
                        All Residents (<?php echo $all_non_pending_count; ?>)
                    </a>
                    
                    <a href="?tab=inactive&role_filter=all&area_filter=<?php echo htmlspecialchars($area_filter); ?>&sex_filter=<?php echo htmlspecialchars($sex_filter); ?>&search=<?php echo htmlspecialchars($search_query); ?>" 
                       class="<?php echo ($active_tab === 'inactive' ? 'border-b-2 border-lgu-headline text-lgu-headline' : 'text-gray-500 hover:text-gray-700'); ?> px-3 py-2 font-medium text-sm">
                        Inactive (<?php echo $inactive_count; ?>)
                    </a>
                    <a href="?tab=deactivated&role_filter=all&area_filter=<?php echo htmlspecialchars($area_filter); ?>&sex_filter=<?php echo htmlspecialchars($sex_filter); ?>&search=<?php echo htmlspecialchars($search_query); ?>" 
                       class="<?php echo ($active_tab === 'deactivated' ? 'border-b-2 border-lgu-headline text-lgu-headline' : 'text-gray-500 hover:text-gray-700'); ?> px-3 py-2 font-medium text-sm">
                        Deactivated (<?php echo $deactivated_count; ?>)
                    </a>
                    
                </nav>
            </div>

            <div class="overflow-x-auto">
                <div class="p-1.5 min-w-full inline-block align-middle">
                    <div class="border rounded-lg shadow overflow-hidden">
                        
                        <?php if ($active_tab === 'pending'): ?>
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Full Name</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Area</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Proof of Residency</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Residency Status</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date Registered</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach (array_filter($all_residents, fn($r) => $r['status'] === 'pending') as $resident): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900" data-label="Full Name"><?php echo htmlspecialchars(trim($resident['first_name'] . ' ' . $resident['middle_name'] . ' ' . $resident['last_name'])); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Email"><?php echo htmlspecialchars($resident['email']); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Area"><?php echo htmlspecialchars($resident['area']); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Proof of Residency">
                                                <?php if (!empty($resident['meralco_bill_attachment'])): ?>
                                                    <a href="uploads/<?php echo htmlspecialchars($resident['meralco_bill_attachment']); ?>" target="_blank" class="text-blue-600 hover:underline flex items-center">
                                                        <i class="fa-solid fa-file-image mr-1"></i> View Proof
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-red-400 italic text-xs">No attachment</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Residency Status">
                                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                                    <?php echo $resident['residency_status'] === 'Owned' ? 'bg-indigo-100 text-indigo-800' : 'bg-orange-100 text-orange-800'; ?>">
                                                    <?php echo htmlspecialchars($resident['residency_status']); ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Date Registered"><?php echo date('Y-m-d', strtotime($resident['created_at'])); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap" data-label="Status">
                                                <?php if ($resident['status'] === 'pending' && $resident['is_resubmit'] == 1): ?>
                                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-blue-100 text-blue-800">
                                                        Pending / Resubmitted
                                                    </span>
                                                <?php else: ?>
                                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                                        <?php echo $resident['status'] === 'approved' ? 'bg-green-100 text-green-800' : 
                                                                  ($resident['status'] === 'pending' ? 'bg-yellow-100 text-yellow-800' : 
                                                                  ($resident['status'] === 'rejected' ? 'bg-red-100 text-red-800' : 'bg-gray-100 text-gray-800')); ?>">
                                                        <?php echo htmlspecialchars(ucfirst($resident['status'])); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900" data-label="Actions">
                                                <div class="flex items-center justify-center space-x-2">
                                                    <button type="button" class="view-details-btn text-lgu-button-text hover:text-lgu-highlight" data-resident-id="<?php echo htmlspecialchars($resident['user_id']); ?>">
                                                        <i class="fa-solid fa-eye text-lg"></i>
                                                    </button>
                                                    <form method="POST" action="staff-manage-resident.php" class="confirm-form" data-confirm-message="Are you sure you want to APPROVE this user? An email will be sent for password setup.">
                                                        <input type="hidden" name="user_id" value="<?php echo htmlspecialchars($resident['user_id']); ?>">
                                                        <input type="hidden" name="action" value="approve">
                                                        <input type="hidden" name="role_filter_hidden" value="<?php echo htmlspecialchars($role_filter); ?>">
                                                        <input type="hidden" name="area_filter_hidden" value="<?php echo htmlspecialchars($area_filter); ?>">
                                                        <input type="hidden" name="sex_filter_hidden" value="<?php echo htmlspecialchars($sex_filter); ?>">
                                                        <input type="hidden" name="search_query_hidden" value="<?php echo htmlspecialchars($search_query); ?>">
                                                        <input type="hidden" name="active_tab_hidden" value="<?php echo htmlspecialchars($active_tab); ?>">
                                                        <button type="submit" class="text-green-600 hover:text-green-900 ml-2" title="Approve User">
                                                            <i class="fa-solid fa-check-circle text-lg"></i>
                                                        </button>
                                                    </form>
                                                    <button type="button" 
                                                            onclick="openReturnModal('<?php echo $resident['user_id']; ?>', '<?php echo htmlspecialchars($resident['first_name'] . ' ' . $resident['last_name']); ?>')" 
                                                            class="text-yellow-600 hover:text-yellow-700 ml-2" 
                                                            title="Return for Revision">
                                                        <i class="fa-solid fa-undo text-lg"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>

                    
                            
                        <?php elseif ($active_tab === 'inactive'): ?>
                            
                            <div class="flex justify-end mb-4 px-1.5">
                                <form method="POST" action="staff-manage-resident.php" class="confirm-form" data-confirm-message="Are you sure you want to resend the password setup link to ALL inactive approved users? This will send multiple emails.">
                                    <input type="hidden" name="action" value="resend_all_inactive">
                                    <input type="hidden" name="role_filter_hidden" value="<?php echo htmlspecialchars($role_filter); ?>">
                                    <input type="hidden" name="area_filter_hidden" value="<?php echo htmlspecialchars($area_filter); ?>">
                                    <input type="hidden" name="sex_filter_hidden" value="<?php echo htmlspecialchars($sex_filter); ?>">
                                    <input type="hidden" name="search_query_hidden" value="<?php echo htmlspecialchars($search_query); ?>">
                                    <input type="hidden" name="active_tab_hidden" value="<?php echo htmlspecialchars($active_tab); ?>">
                                    <br>
                                    <button type="submit" class="bg-blue-600 text-white font-semibold py-2 px-4 rounded-lg shadow transition duration-150 ease-in-out hover:bg-blue-700" title="Resend links to all inactive users">
                                        <i class="fa-solid fa-bell mr-2"></i> Resend Setup Links to All Inactive
                                    </button>
                                </form>
                            </div>

                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Full Name</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Full Address</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date Registered</th>
                                        <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach (array_filter($all_residents, fn($r) => $r['status'] === 'approved' && $r['is_verified'] == 0) as $resident): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900" data-label="Full Name">
                                                <?php echo htmlspecialchars(trim($resident['first_name'] . ' ' . $resident['middle_name'] . ' ' . $resident['last_name'])); ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Email">
                                                <?php echo htmlspecialchars($resident['email']); ?>
                                            </td>
                                            
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Full Address">
                                                <?php 
                                                    // Kunin ang mga parts at siguraduhing hindi sila null
                                                    $h_num = isset($resident['house_number']) ? trim($resident['house_number']) : '';
                                                    $st = isset($resident['street']) ? trim($resident['street']) : '';
                                                    $ar = isset($resident['area']) ? trim($resident['area']) : '';

                                                    $address_parts = [];
                                                    
                                                    // Isa-isang i-check para siguradong kahit '0' ay papasok
                                                    if ($h_num !== '') $address_parts[] = $h_num;
                                                    if ($st !== '') $address_parts[] = $st;
                                                    if ($ar !== '') $address_parts[] = $ar;

                                                    $full_address = implode(' ', $address_parts);

                                                    // Alisin ang strtolower para hindi masira ang format ng House Number at Area
                                                    echo htmlspecialchars(ucwords($full_address)); 
                                                ?>
                                            </td>
                                            
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Date Registered"><?php echo date('Y-m-d', strtotime($resident['created_at'])); ?></td>
                                            
                                            
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900" data-label="Actions">
                                                <div class="flex items-center justify-center space-x-2">
                                                    <form method="POST" action="staff-manage-resident.php" class="confirm-form inline" data-confirm-message="Resend verification link to <?php echo htmlspecialchars($resident['email']); ?>?">
                                                        <input type="hidden" name="user_id" value="<?php echo htmlspecialchars($resident['user_id']); ?>">
                                                        <input type="hidden" name="action" value="resend_individual">
                                                        
                                                        <input type="hidden" name="role_filter_hidden" value="<?php echo htmlspecialchars($role_filter); ?>">
                                                        <input type="hidden" name="area_filter_hidden" value="<?php echo htmlspecialchars($area_filter); ?>">
                                                        <input type="hidden" name="active_tab_hidden" value="inactive">

                                                        <button type="submit" class="text-orange-500 hover:text-orange-700 ml-2" title="Resend Link">
                                                            <i class="fa-solid fa-bell text-lg"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            
                        <?php elseif ($active_tab === 'deactivated'): ?>
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Full Name</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Full Address</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Reason for Deactivation</th>
                                        <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach (array_filter($all_residents, fn($r) => $r['status'] === 'deactivated') as $resident): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900" data-label="Full Name">
                                                <?php echo htmlspecialchars(trim($resident['first_name'] . ' ' . ($resident['middle_name'] ?? '') . ' ' . $resident['last_name'])); ?>
                                            </td>

                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Email">
                                                <?php echo htmlspecialchars($resident['email']); ?>
                                            </td>

                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Full Address">
                                                <?php 
                                                    $h_num = !empty($resident['house_number']) ? $resident['house_number'] : '';
                                                    $st = !empty($resident['street']) ? $resident['street'] : '';
                                                    $ar = !empty($resident['area']) ? $resident['area'] : '';
                                                    $addr = trim("$h_num $st $ar");
                                                    echo htmlspecialchars(ucwords(strtolower($addr))); 
                                                ?>
                                            </td>

                                            <td class="px-6 py-4 text-sm text-gray-500" data-label="Reason">
                                                <span class="text-red-600 italic">
                                                    <?php echo !empty($resident['deactivation_reason']) ? htmlspecialchars($resident['deactivation_reason']) : 'No reason provided'; ?>
                                                </span>
                                            </td>

                                            

                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900" data-label="Actions">
                                                <div class="flex items-center justify-center space-x-2">
                                                    <button type="button" class="view-details-btn text-lgu-button-text hover:text-lgu-highlight" data-resident-id="<?php echo htmlspecialchars($resident['user_id']); ?>">
                                                        <i class="fa-solid fa-eye text-lg"></i>
                                                    </button>
                                                    
                                                    <form method="POST" action="staff-manage-resident.php" class="inline-block confirm-form" data-confirm-message="Are you sure you want to restore this account?">
                                                        <input type="hidden" name="action" value="restore_account">
                                                        <input type="hidden" name="user_id" value="<?php echo htmlspecialchars($resident['user_id']); ?>">
                                                        <input type="hidden" name="active_tab_hidden" value="<?php echo htmlspecialchars($active_tab); ?>">
                                                        <button type="submit" class="text-green-600 hover:text-green-900" title="Restore Account">
                                                            <i class="fa-solid fa-rotate-left text-lg"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>

                            
                        <?php elseif ($active_tab === 'returned'): ?>
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Full Name</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Area</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fields to Revise</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date Registered</th>
                                        <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach (array_filter($all_residents, fn($r) => $r['status'] === 'returned') as $resident): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900" data-label="Full Name"><?php echo htmlspecialchars(trim($resident['first_name'] . ' ' . $resident['middle_name'] . ' ' . $resident['last_name'])); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Email"><?php echo htmlspecialchars($resident['email']); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Area"><?php echo htmlspecialchars($resident['area']); ?></td>
                                            <td class="px-6 py-4 text-sm text-gray-500" data-label="Fields to Revise">
                                                <?php 
                                                $fields = json_decode($resident['fields_to_revise'], true);
                                                if (!empty($fields) && is_array($fields)): 
                                                ?>
                                                    <div class="flex flex-wrap gap-1">
                                                        <?php foreach (array_slice($fields, 0, 3) as $field): ?>
                                                            <span class="px-2 py-1 text-xs bg-yellow-100 text-yellow-800 rounded-full"><?php echo htmlspecialchars($field); ?></span>
                                                        <?php endforeach; ?>
                                                        <?php if (count($fields) > 3): ?>
                                                            <span class="px-2 py-1 text-xs bg-gray-100 text-gray-600 rounded-full">+<?php echo count($fields) - 3; ?> more</span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-gray-400 italic text-xs">No fields specified</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Date Registered"><?php echo date('Y-m-d', strtotime($resident['created_at'])); ?></td>

                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900" data-label="Actions">
                                                <div class="flex items-center justify-center space-x-2">
                                                    <button type="button" class="view-details-btn text-lgu-button-text hover:text-lgu-highlight" data-resident-id="<?php echo htmlspecialchars($resident['user_id']); ?>">
                                                        <i class="fa-solid fa-eye text-lg"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>

                            
                        <?php elseif ($active_tab === 'all'): ?>
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Full Name</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Area</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Role</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Residency Status</th>
                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date Registered</th>
                                        <th scope="col" class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach (array_filter($all_residents, fn($r) => $r['status'] !== 'pending' && !($r['status'] === 'approved' && $r['is_verified'] == 0)) as $resident): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900" data-label="Full Name"><?php echo htmlspecialchars(trim($resident['first_name'] . ' ' . $resident['middle_name'] . ' ' . $resident['last_name'])); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Email"><?php echo htmlspecialchars($resident['email']); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Area"><?php echo htmlspecialchars($resident['area']); ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Role">
                                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                                    <?php echo $resident['user_role'] === 'admin' ? 'bg-purple-100 text-purple-800' : ($resident['user_role'] === 'staff' ? 'bg-blue-100 text-blue-800' : 'bg-green-100 text-green-800'); ?>">
                                                    <?php echo htmlspecialchars(ucfirst($resident['user_role'])); ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Residency Status">
                                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                                    <?php echo $resident['residency_status'] === 'Owned' ? 'bg-gray-200 text-gray-800' : 'bg-blue-100 text-blue-800'; ?>">
                                                    <?php echo htmlspecialchars($resident['residency_status']); ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500" data-label="Date Registered"><?php echo date('Y-m-d', strtotime($resident['created_at'])); ?></td>
                                            
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900" data-label="Actions">
                                                <div class="flex items-center justify-center space-x-2">
                                                    <button type="button" class="view-details-btn text-lgu-button-text hover:text-lgu-highlight" data-resident-id="<?php echo htmlspecialchars($resident['user_id']); ?>">
                                                        <i class="fa-solid fa-eye text-lg"></i>
                                                    </button>
                                                    <?php if ($resident['status'] === 'approved'): ?>
                                                        <button type="button" 
                                                                onclick="openDeactivateModal(<?php echo htmlspecialchars($resident['user_id']); ?>, '<?php echo htmlspecialchars(trim($resident['first_name'] . ' ' . $resident['middle_name'] . ' ' . $resident['last_name']), ENT_QUOTES); ?>')"
                                                                class="text-gray-600 hover:text-red-600 ml-2" 
                                                                title="Deactivate Account">
                                                            <i class="fa-solid fa-ban text-lg"></i>
                                                        </button>
                                                    <?php elseif ($resident['status'] === 'deactivated'): ?>
                                                        <span class="text-gray-400 ml-2" title="Already Deactivated">
                                                            <i class="fa-solid fa-ban text-lg"></i>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>

                        <?php else: ?>
                            <p class="p-4 text-gray-500">No residents match the current filters or the selected tab.</p>
                        <?php endif; ?>

                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- START: ENHANCED "VIEW DETAILS" MODAL -->
<div id="residentDetailsModal" class="modal-overlay fixed inset-0 bg-black bg-opacity-80 z-50 p-4 hidden backdrop-blur-sm">
    <div class="flex items-center justify-center min-h-screen">
        <div class="bg-white shadow-2xl rounded-2xl overflow-hidden w-full max-w-5xl max-h-[95vh] transform transition-all animate-fade-in">
            <!-- Modal Header with Gradient -->
            <div class="bg-gradient-to-r from-lgu-headline to-lgu-darker text-white p-6 relative">
                <button id="closeDetailsModal" class="absolute top-4 right-4 text-white/80 hover:text-white hover:bg-white/10 rounded-full p-2 transition-all duration-200">
                    <i class="fa-solid fa-xmark text-2xl"></i>
                </button>
                <div class="flex items-center space-x-6">
                    <!-- Profile Picture -->
                    <div class="relative group">
                        <div class="w-24 h-24 rounded-full overflow-hidden border-4 border-white shadow-xl ring-4 ring-lgu-accent/30">
                            <img id="modal-profile-picture" 
                                 src="noprofile.jpg" 
                                 alt="Profile Picture"
                                 class="w-full h-full object-cover">
                        </div>
                        <!-- Role Badge -->
                        <div id="modal-role-badge" class="absolute -bottom-2 left-1/2 transform -translate-x-1/2 px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider shadow-lg bg-lgu-accent text-lgu-headline">
                            Resident
                        </div>
                    </div>
                    <!-- Name and Basic Info -->
                    <div class="flex-1">
                        <h2 class="text-3xl font-bold mb-1" id="modal-full-name">User Details</h2>
                        <p class="text-white/70 text-sm" id="modal-email-preview"></p>
                    </div>
                </div>
            </div>

            <!-- Modal Body with Two Columns -->
            <div class="p-6 md:p-8 overflow-y-auto max-h-[calc(95vh-180px)] bg-gray-50">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Left Column -->
                    <div class="space-y-6">
                        <!-- Personal Information Card -->
                        <div class="bg-white rounded-xl shadow-md p-6 border border-gray-100 hover:shadow-lg transition-shadow">
                            <div class="flex items-center mb-4">
                                <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center mr-3">
                                    <i class="fa-solid fa-user text-blue-600 text-lg"></i>
                                </div>
                                <h4 class="font-bold text-lgu-headline text-lg">Personal Information</h4>
                            </div>
                            <div class="space-y-3">
                                <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                    <span class="font-medium text-gray-600 text-sm">Date of Birth:</span>
                                    <span class="font-semibold text-lgu-headline" id="modal-detail-birthdate">N/A</span>
                                </div>
                                <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                    <span class="font-medium text-gray-600 text-sm">Gender:</span>
                                    <span class="font-semibold text-lgu-headline" id="modal-detail-sex">N/A</span>
                                </div>
                                <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                    <span class="font-medium text-gray-600 text-sm">Civil Status:</span>
                                    <span class="font-semibold text-lgu-headline" id="modal-detail-civil-status">N/A</span>
                                </div>
                                <div class="flex justify-between items-center py-2">
                                    <span class="font-medium text-gray-600 text-sm">Religion:</span>
                                    <span class="font-semibold text-lgu-headline" id="modal-detail-religion">N/A</span>
                                </div>
                            </div>
                        </div>

                        <!-- Contact Information Card -->
                        <div class="bg-white rounded-xl shadow-md p-6 border border-gray-100 hover:shadow-lg transition-shadow">
                            <div class="flex items-center mb-4">
                                <div class="w-10 h-10 bg-green-100 rounded-lg flex items-center justify-center mr-3">
                                    <i class="fa-solid fa-address-book text-green-600 text-lg"></i>
                                </div>
                                <h4 class="font-bold text-lgu-headline text-lg">Contact Information</h4>
                            </div>
                            <div class="space-y-3">
                                <div class="py-2 border-b border-gray-100">
                                    <span class="font-medium text-gray-600 text-sm block mb-1">Email Address:</span>
                                    <span class="font-semibold text-lgu-headline break-all text-sm" id="modal-detail-email">N/A</span>
                                </div>
                                <div class="py-2 border-b border-gray-100">
                                    <span class="font-medium text-gray-600 text-sm block mb-1">Contact Number:</span>
                                    <span class="font-semibold text-lgu-headline" id="modal-detail-cellphone">N/A</span>
                                </div>
                                <div class="py-2 border-b border-gray-100">
                                    <span class="font-medium text-gray-600 text-sm block mb-1">Street Address:</span>
                                    <span class="font-semibold text-lgu-headline" id="modal-detail-street">N/A</span>
                                </div>
                                <div class="py-2">
                                    <span class="font-medium text-gray-600 text-sm block mb-1">Area:</span>
                                    <span class="font-semibold text-lgu-headline" id="modal-detail-area">N/A</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column -->
                    <div class="space-y-6">
                        <!-- Account Status Card -->
                        <div class="bg-white rounded-xl shadow-md p-6 border border-gray-100 hover:shadow-lg transition-shadow">
                            <div class="flex items-center mb-4">
                                <div class="w-10 h-10 bg-purple-100 rounded-lg flex items-center justify-center mr-3">
                                    <i class="fa-solid fa-shield-halved text-purple-600 text-lg"></i>
                                </div>
                                <h4 class="font-bold text-lgu-headline text-lg">Account Status</h4>
                            </div>
                            <div class="space-y-3">
                                <div class="flex justify-between items-center py-2 border-b border-gray-100">
                                    <span class="font-medium text-gray-600 text-sm">Account Created:</span>
                                    <span class="font-semibold text-lgu-headline text-sm" id="modal-detail-created-at">N/A</span>
                                </div>
                                <div class="py-2">
                                    <span class="font-medium text-gray-600 text-sm block mb-2">Status:</span>
                                    <span class="inline-flex px-4 py-2 rounded-full text-sm font-bold" id="modal-detail-status-badge">
                                        <span id="modal-detail-status">N/A</span>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Proof of Residency Card -->
                        <div class="bg-white rounded-xl shadow-md p-6 border border-gray-100 hover:shadow-lg transition-shadow">
                            <div class="flex items-center mb-4">
                                <div class="w-10 h-10 bg-orange-100 rounded-lg flex items-center justify-center mr-3">
                                    <i class="fa-solid fa-file-contract text-orange-600 text-lg"></i>
                                </div>
                                <h4 class="font-bold text-lgu-headline text-lg">Proof of Residency</h4>
                            </div>
                            <div class="space-y-3">
                                <div class="py-2 border-b border-gray-100">
                                    <span class="font-medium text-gray-600 text-sm block mb-2" id="modal-proof-type-name">Document Type</span>
                                    <a href="#" id="modal-meralco-link" target="_blank" class="inline-flex items-center px-4 py-2 bg-blue-50 hover:bg-blue-100 text-blue-600 hover:text-blue-700 rounded-lg transition-all duration-200 font-medium text-sm">
                                        <i class="fa-solid fa-file-pdf mr-2"></i>
                                        View Document
                                    </a>
                                </div>
                                <div class="py-2" id="modal-rented-proof-container">
                                    <span class="font-medium text-gray-600 text-sm block mb-2">Rental Proof:</span>
                                    <a href="#" id="modal-rented-proof-link" target="_blank" class="inline-flex items-center px-4 py-2 bg-blue-50 hover:bg-blue-100 text-blue-600 hover:text-blue-700 rounded-lg transition-all duration-200 font-medium text-sm">
                                        <i class="fa-solid fa-file-pdf mr-2"></i>
                                        View Document
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
    <!-- END: ENHANCED "VIEW DETAILS" MODAL -->


    <!-- START: NEW REUSABLE CONFIRMATION MODAL -->
    <div id="confirmationModal" class="fixed inset-0 z-[9999] hidden flex items-center justify-center p-4">
        <div id="closeConfirmModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm"></div>
    <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeConfirmModal()"></div>
    
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden transform transition-all animate-modal-entrance">
        <div class="h-1.5 bg-emerald-500"></div>
        
        <div class="p-6">
            <div class="flex items-center gap-3 mb-5">
                <div class="bg-emerald-100 p-2.5 rounded-lg">
                    <i class="fa-solid fa-circle-check text-emerald-600 text-xl"></i>
                </div>
                <h3 class="text-xl font-bold text-slate-800">Confirm Action</h3>
            </div>

            <div class="bg-emerald-50/50 border border-emerald-100 rounded-lg p-4 mb-6">
                <p class="text-slate-600 leading-relaxed" id="confirm-message-text">
                    Are you sure you want to proceed? This action will be finalized once you click confirm.
                </p>
            </div>
            
            <div class="flex justify-end gap-3">
                <button type="button" id="cancel-button" onclick="closeConfirmModal()" 
                    class="px-5 py-2.5 text-sm font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors">
                    Cancel
                </button>
                <button type="button" id="confirm-button" 
                    class="px-5 py-2.5 text-sm font-medium text-white bg-emerald-600 hover:bg-emerald-700 shadow-lg shadow-emerald-200 rounded-xl transition-all active:scale-95">
                    Confirm
                </button>
            </div>
        </div>
    </div>
</div>
    <!-- END: NEW REUSABLE CONFIRMATION MODAL -->


<div id="addResidentModal" class="hidden fixed inset-0 z-50 overflow-auto bg-slate-900/60 backdrop-blur-md flex items-center justify-center p-4">
    <div class="bg-white rounded-[2.5rem] shadow-2xl w-full max-w-4xl max-h-[90vh] overflow-hidden flex flex-col transform transition-all">
        <!-- Header -->
        <div class="p-6 border-b flex justify-between items-center bg-gradient-to-r from-lgu-headline to-lgu-darker">
            <div>
                <h2 class="text-2xl font-bold text-white">Add New User</h2>
                <p class="text-xs text-lgu-accent mt-1">Fill in the details to create a new account</p>
            </div>
            <button id="closeAddModal" class="text-white/80 hover:text-white transition-colors duration-200">
                <i class="fa-solid fa-xmark text-2xl"></i>
            </button>
        </div>

        <!-- Tabs -->
        <div class="border-b bg-slate-50 px-6">
            <nav class="-mb-px flex space-x-8" aria-label="Tabs">
                <button type="button" id="residentTabBtn" data-target="residentFormContent" class="tab-button relative py-4 px-1 text-sm font-bold transition-colors duration-200 text-lgu-headline border-b-4 border-lgu-accent">
                    <i class="fa-solid fa-user mr-2"></i>Resident Form
                </button>
                <button type="button" id="adminStaffTabBtn" data-target="adminStaffFormContent" class="tab-button relative py-4 px-1 text-sm font-bold transition-colors duration-200 text-slate-400 hover:text-slate-600 border-b-4 border-transparent">
                    <i class="fa-solid fa-user-tie mr-2"></i>Admin / Staff Form
                </button>
            </nav>
        </div>

        <!-- Form Content -->
        <form method="POST" action="staff-manage-resident.php" class="flex-1 overflow-y-auto">
            <input type="hidden" name="action" value="add_user"> 
            
            <input type="hidden" name="role_filter_hidden" value="<?php echo htmlspecialchars($role_filter); ?>">
            <input type="hidden" name="area_filter_hidden" value="<?php echo htmlspecialchars($area_filter); ?>">
            <input type="hidden" name="sex_filter_hidden" value="<?php echo htmlspecialchars($sex_filter); ?>">
            <input type="hidden" name="search_query_hidden" value="<?php echo htmlspecialchars($search_query); ?>">
            <input type="hidden" name="active_tab_hidden" value="<?php echo htmlspecialchars($active_tab); ?>">

            <!-- RESIDENT FORM CONTENT -->
            <div id="residentFormContent" class="tab-content p-8 space-y-6">
                <!-- Personal Details Section -->
                <div class="bg-gradient-to-br from-blue-50 to-indigo-50 p-6 rounded-2xl border-2 border-blue-100">
                    <div class="flex items-center mb-4">
                        <div class="bg-blue-500 p-3 rounded-xl mr-3">
                            <i class="fa-solid fa-id-card text-white text-lg"></i>
                        </div>
                        <h3 class="text-lg font-bold text-slate-800">Personal Details</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="add_first_name" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                First Name <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="add_first_name" id="add_first_name" required 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all duration-200"
                                placeholder="Juan">
                        </div>
                        <div>
                            <label for="add_middle_name" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Middle Name
                            </label>
                            <input type="text" name="add_middle_name" id="add_middle_name" 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all duration-200"
                                placeholder="Santos">
                        </div>
                        <div>
                            <label for="add_last_name" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Last Name <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="add_last_name" id="add_last_name" required 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all duration-200"
                                placeholder="Dela Cruz">
                        </div>
                        <div>
                            <label for="add_birthdate" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Birthdate
                            </label>
                            <input type="date" name="add_birthdate" id="add_birthdate" 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all duration-200">
                        </div>
                        <div>
                            <label for="add_sex" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Sex <span class="text-red-500">*</span>
                            </label>
                            <select name="add_sex" id="add_sex" required 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all duration-200">
                                <option value="">Select Sex</option>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                            </select>
                        </div>
                        <div>
                            <label for="add_civil_status" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Civil Status <span class="text-red-500">*</span>
                            </label>
                            <select name="add_civil_status" id="add_civil_status" required 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all duration-200">
                                <option value="">Select Status</option>
                                <option value="Single">Single</option>
                                <option value="Married">Married</option>
                                <option value="Divorced">Divorced</option>
                                <option value="Widowed">Widowed</option>
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label for="add_religion" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Religion <span class="text-red-500">*</span>
                            </label>
                            <select name="add_religion" id="add_religion" required 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-200 transition-all duration-200">
                                <option value="">Select Religion</option>
                                <?php foreach ($religions as $r): ?>
                                    <option value="<?php echo htmlspecialchars($r); ?>"><?php echo htmlspecialchars($r); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Contact & Address Section -->
                <div class="bg-gradient-to-br from-emerald-50 to-teal-50 p-6 rounded-2xl border-2 border-emerald-100">
                    <div class="flex items-center mb-4">
                        <div class="bg-emerald-500 p-3 rounded-xl mr-3">
                            <i class="fa-solid fa-address-book text-white text-lg"></i>
                        </div>
                        <h3 class="text-lg font-bold text-slate-800">Contact & Address</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="add_email" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Email <span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fa-solid fa-envelope text-slate-400"></i>
                                </div>
                                <input type="email" name="add_email" id="add_email" required 
                                    class="w-full pl-10 p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200 transition-all duration-200"
                                    placeholder="juan@example.com">
                            </div>
                        </div>
                        <div>
                            <label for="add_cellphone_number" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Cellphone Number
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fa-solid fa-phone text-slate-400"></i>
                                </div>
                                <input type="number" name="add_cellphone_number" id="add_cellphone_number" 
                                    class="w-full pl-10 p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200 transition-all duration-200"
                                    placeholder="09123456789" minlength="10" maxlength="11">
                            </div>
                        </div>
                        <div>
                            <label for="add_house_number" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                House Number <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="add_house_number" id="add_house_number" required 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200 transition-all duration-200"
                                placeholder="123">
                        </div>
                        <div>
                            <label for="add_street" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Street Address <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="add_street" id="add_street" required 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200 transition-all duration-200"
                                placeholder="Rizal Street">
                        </div>
                        <div class="md:col-span-2">
                            <label for="add_area" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Area <span class="text-red-500">*</span>
                            </label>
                            <select name="add_area" id="add_area" required 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-200 transition-all duration-200">
                                <option value="">Select Area</option>
                                <option value="AREA 1">Area 1</option>
                                <option value="AREA 2">Area 2</option>
                                <option value="AREA 3">Area 3</option>
                                <option value="AREA 4">Area 4</option>
                                <option value="AREA 5">Area 5</option>
                                <option value="AREA 6">Area 6</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ADMIN/STAFF FORM CONTENT -->
            <div id="adminStaffFormContent" class="tab-content hidden p-8 space-y-6">
                <!-- Admin/Staff Details Section -->
                <div class="bg-gradient-to-br from-purple-50 to-pink-50 p-6 rounded-2xl border-2 border-purple-100">
                    <div class="flex items-center mb-4">
                        <div class="bg-purple-500 p-3 rounded-xl mr-3">
                            <i class="fa-solid fa-user-tie text-white text-lg"></i>
                        </div>
                        <h3 class="text-lg font-black uppercase italic text-slate-800">Admin / Staff Details</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="admin_first_name" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                First Name <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="admin_first_name" id="admin_first_name" required 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-purple-500 focus:ring-2 focus:ring-purple-200 transition-all duration-200"
                                placeholder="Juan">
                        </div>
                        <div>
                            <label for="admin_middle_name" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Middle Name
                            </label>
                            <input type="text" name="admin_middle_name" id="admin_middle_name" 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-purple-500 focus:ring-2 focus:ring-purple-200 transition-all duration-200"
                                placeholder="Santos">
                        </div>
                        <div>
                            <label for="admin_last_name" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Last Name <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="admin_last_name" id="admin_last_name" required 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-purple-500 focus:ring-2 focus:ring-purple-200 transition-all duration-200"
                                placeholder="Dela Cruz">
                        </div>
                        <div>
                            <label for="admin_suffix" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Suffix (e.g., Jr., Sr.)
                            </label>
                            <input type="text" name="admin_suffix" id="admin_suffix" 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-purple-500 focus:ring-2 focus:ring-purple-200 transition-all duration-200"
                                placeholder="Jr.">
                        </div>
                        <div>
                            <label for="admin_birthdate" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Birthdate
                            </label>
                            <input type="date" name="admin_birthdate" id="admin_birthdate" 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-purple-500 focus:ring-2 focus:ring-purple-200 transition-all duration-200">
                        </div>
                        <div>
                            <label for="admin_sex" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Sex <span class="text-red-500">*</span>
                            </label>
                            <select name="admin_sex" id="admin_sex" required 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-purple-500 focus:ring-2 focus:ring-purple-200 transition-all duration-200">
                                <option value="">Select Sex</option>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                            </select>
                        </div>
                        <div>
                            <label for="admin_email" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Email <span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fa-solid fa-envelope text-slate-400"></i>
                                </div>
                                <input type="email" name="admin_email" id="admin_email" required 
                                    class="w-full pl-10 p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-purple-500 focus:ring-2 focus:ring-purple-200 transition-all duration-200"
                                    placeholder="admin@example.com">
                            </div>
                        </div>
                        <div>
                            <label for="admin_cellphone_number" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Cellphone Number
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fa-solid fa-phone text-slate-400"></i>
                                </div>
                                <input type="number" name="admin_cellphone_number" id="admin_cellphone_number" 
                                    class="w-full pl-10 p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-purple-500 focus:ring-2 focus:ring-purple-200 transition-all duration-200"
                                    placeholder="09123456789" minlength="10" maxlength="11">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Account Details Section -->
                <div class="bg-gradient-to-br from-amber-50 to-orange-50 p-6 rounded-2xl border-2 border-amber-100">
                    <div class="flex items-center mb-4">
                        <div class="bg-amber-500 p-3 rounded-xl mr-3">
                            <i class="fa-solid fa-key text-white text-lg"></i>
                        </div>
                        <h3 class="text-lg font-black uppercase italic text-slate-800">Account Details</h3>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="admin_user_role" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                User Role <span class="text-red-500">*</span>
                            </label>
                            <select name="admin_user_role" id="admin_user_role" required 
                                class="w-full p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-amber-500 focus:ring-2 focus:ring-amber-200 transition-all duration-200">
                                <option value="">Select Role</option>
                                <option value="admin">Admin</option>
                                <option value="staff">Staff</option>
                            </select>
                        </div>
                        <div>
                            <label for="admin_password" class="block text-xs font-bold text-slate-700 mb-2 uppercase tracking-wide">
                                Password <span class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                    <i class="fa-solid fa-lock text-slate-400"></i>
                                </div>
                                <input type="password" name="admin_password" id="admin_password" required 
                                    class="w-full pl-10 p-3 bg-white border-2 border-slate-200 rounded-xl text-sm focus:border-amber-500 focus:ring-2 focus:ring-amber-200 transition-all duration-200"
                                    placeholder="Enter secure password">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Footer Buttons -->
            <div class="p-6 border-t bg-slate-50 flex justify-end gap-3">
                <button type="button" id="cancelAddModal" 
                    class="px-6 py-3 bg-slate-200 text-slate-700 font-bold rounded-xl hover:bg-slate-300 transition-all duration-200 transform hover:scale-105">
                    <i class="fa-solid fa-xmark mr-2"></i>Cancel
                </button>
                <button type="submit" 
                    class="px-6 py-3 bg-gradient-to-r from-lgu-headline to-lgu-darker text-white font-bold rounded-xl shadow-lg hover:shadow-xl transition-all duration-200 transform hover:scale-105">
                    <i class="fa-solid fa-user-plus mr-2"></i>Add User
                </button>
            </div>
        </form>

    </div>
</div>

<div id="returnModal" class="fixed inset-0 z-[9999] hidden flex items-center justify-center p-4">
    <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeReturnModal()"></div>
    
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-2xl overflow-hidden transform transition-all animate-modal-entrance">
        <div class="h-1.5 bg-amber-500"></div>
        
        <div class="p-6">
            <div class="flex items-center gap-3 mb-5">
                <div class="bg-amber-100 p-2.5 rounded-lg">
                    <i class="fa-solid fa-file-pen text-amber-600 text-xl"></i>
                </div>
                <div>
                    <h3 class="text-xl font-bold text-slate-800">Return for Revision</h3>
                    <p class="text-sm text-slate-500">Select fields that require correction for <span id="return_user_name" class="font-semibold text-slate-700"></span></p>
                </div>
            </div>

            <form action="staff-manage-resident.php" method="POST" class="space-y-5">
                <input type="hidden" name="action" value="return">
                <input type="hidden" name="user_id" id="return_user_id">
                
                <input type="hidden" name="role_filter_hidden" value="<?php echo htmlspecialchars($role_filter); ?>">
                <input type="hidden" name="area_filter_hidden" value="<?php echo htmlspecialchars($area_filter); ?>">
                <input type="hidden" name="sex_filter_hidden" value="<?php echo htmlspecialchars($sex_filter); ?>">
                <input type="hidden" name="search_query_hidden" value="<?php echo htmlspecialchars($search_query); ?>">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-2 p-4 bg-slate-50 border border-slate-100 rounded-xl max-h-64 overflow-y-auto custom-scrollbar">
                    <?php 
                    $fields = [
                        "First Name", "Middle Name", "Last Name", "Suffix", 
                        "Birthdate", "Email", "Cellphone Number", "House Number", 
                        "Street", "Area", "Residency Status", 
                        "Proof of Residency Attachment", "Rented Proof Attachment"
                    ];
                    foreach ($fields as $field): 
                    ?>
                    <label class="group flex items-center gap-3 p-2.5 bg-white border border-slate-200 rounded-lg cursor-pointer hover:border-amber-400 hover:shadow-sm transition-all">
                        <input type="checkbox" name="fields_to_revise[]" value="<?php echo $field; ?>" 
                               class="w-4 h-4 rounded text-amber-600 focus:ring-amber-500 border-slate-300">
                        <span class="text-sm font-medium text-slate-600 group-hover:text-amber-700 transition-colors"><?php echo $field; ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Instructions for Resident</label>
                    <textarea 
                        name="additional_notes" 
                        class="w-full border border-slate-200 rounded-xl p-3 text-sm focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none transition" 
                        rows="3" 
                        placeholder="Provide specific details on what needs to be fixed..."></textarea>
                </div>
                
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeReturnModal()" 
                        class="px-5 py-2.5 text-sm font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors">
                        Cancel
                    </button>
                    <button type="submit" 
                        class="px-5 py-2.5 text-sm font-medium text-white bg-amber-600 hover:bg-amber-700 shadow-lg shadow-amber-200 rounded-xl transition-all active:scale-95 flex items-center gap-2">
                        <i class="fa-solid fa-paper-plane text-xs"></i>
                        Send Revision Request
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Deactivate Modal -->
<div id="deactivateModal" class="fixed inset-0 z-[9999] hidden flex items-center justify-center p-4">
    <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" onclick="closeDeactivateModal()"></div>
    
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden transform transition-all animate-modal-entrance">
        <div class="h-1.5 bg-rose-500"></div>
        
        <div class="p-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="bg-rose-100 p-2.5 rounded-lg">
                    <i class="fa-solid fa-user-slash text-rose-600"></i>
                </div>
                <h3 class="text-xl font-bold text-slate-800">Deactivate Account</h3>
            </div>

            <form action="staff-manage-resident.php" method="POST" class="space-y-4">
                <input type="hidden" name="action" value="deactivate_account">
                <input type="hidden" name="user_id" id="deactivate_user_id">
                
                <input type="hidden" name="role_filter_hidden" value="<?php echo htmlspecialchars($role_filter); ?>">
                <input type="hidden" name="area_filter_hidden" value="<?php echo htmlspecialchars($area_filter); ?>">
                <input type="hidden" name="sex_filter_hidden" value="<?php echo htmlspecialchars($sex_filter); ?>">
                <input type="hidden" name="search_query_hidden" value="<?php echo htmlspecialchars($search_query); ?>">
                <input type="hidden" name="active_tab_hidden" value="<?php echo htmlspecialchars($active_tab); ?>">

                <div class="bg-slate-50 border border-slate-100 rounded-lg p-3">
                    <p class="text-sm text-slate-600">
                        You are about to deactivate: <span id="deactivate_user_name" class="font-bold text-slate-900"></span>
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Reason for Deactivation</label>
                    <textarea 
                        name="deactivation_reason" 
                        required 
                        class="w-full border border-slate-200 rounded-xl p-3 text-sm focus:ring-2 focus:ring-rose-500 focus:border-rose-500 outline-none transition" 
                        rows="4" 
                        placeholder="Explain why this account is being deactivated..."></textarea>
                    <p class="mt-2 text-[11px] text-slate-400 italic">This reason will be included in the notification email sent to the user.</p>
                </div>
                
                <div class="flex justify-end gap-3 pt-2">
                    <button type="button" onclick="closeDeactivateModal()" 
                        class="px-5 py-2.5 text-sm font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors">
                        Cancel
                    </button>
                    <button type="submit" 
                        class="px-5 py-2.5 text-sm font-medium text-white bg-rose-600 hover:bg-rose-700 shadow-lg shadow-rose-200 rounded-xl transition-all active:scale-95">
                        Deactivate Now
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
        <?php include('ai.php'); ?>



    <script>
        document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('addResidentModal');
    const closeBtn = document.getElementById('closeAddModal');
    const cancelBtn = document.getElementById('cancelAddModal');
    const tabButtons = document.querySelectorAll('.tab-button');
    const tabContents = document.querySelectorAll('.tab-content');
    const form = modal.querySelector('form');
    const actionInput = form.querySelector('input[name="action"]');

    // PHP variable to determine if the modal should be opened and which tab to show
    const lastActiveTab = "<?php 
        if (isset($_SESSION['last_tab'])) {
            echo $_SESSION['last_tab']; 
            unset($_SESSION['last_tab']); // Clear the session variable after use
        } else {
            echo 'residentFormContent'; // Default tab
        }
    ?>";

    function updateClock() {
    const now = new Date();
    
    // Options para sa format
    const timeOptions = { 
        timeZone: 'Asia/Manila', 
        hour: '2-digit', 
        minute: '2-digit', 
        second: '2-digit', 
        hour12: true 
    };
    const dateOptions = { 
        timeZone: 'Asia/Manila', 
        weekday: 'long', 
        year: 'numeric', 
        month: 'long', 
        day: 'numeric' 
    };

    const timeString = now.toLocaleTimeString('en-US', timeOptions);
    const dateString = now.toLocaleDateString('en-US', dateOptions);

    // Desktop View IDs (Yung nasa loob ng md:block section)
    const dTime = document.getElementById('current-time');
    const dDate = document.getElementById('current-date');
    if (dTime) dTime.textContent = timeString;
    if (dDate) dDate.textContent = dateString;

    // Mobile View IDs (Yung nasa fixed header mo)
    const mTime = document.getElementById('current-time-mobile');
    const mDate = document.getElementById('current-date-mobile');
    if (mTime) mTime.textContent = timeString;
    if (mDate) mDate.textContent = dateString;
}

// Patakbuhin ang orasan tuwing 1 segundo
setInterval(updateClock, 1000);
updateClock();

    // Function to set or remove required attributes on fields within a content area
    function toggleRequiredFields(contentElement, isRequired) {
        const fields = contentElement.querySelectorAll('input, select, textarea');
        
        fields.forEach(field => {
            if (field.getAttribute('data-original-required') === 'true') {
                if (isRequired) {
                    field.setAttribute('required', 'required');
                } else {
                    field.removeAttribute('required');
                }
            }
        });
    }

    // Initialization Step 1: Mark all fields that are REQUIRED in HTML with a data attribute.
    tabContents.forEach(content => {
        const fields = content.querySelectorAll('[required]');
        fields.forEach(field => {
            field.setAttribute('data-original-required', 'true');
        });
        toggleRequiredFields(content, false);
    });

    // Main Tab Switching Logic
    function switchTab(targetId) {
        // 1. Update active tab style
        tabButtons.forEach(btn => {
            btn.classList.remove('text-lgu-headline', 'border-lgu-accent');
            btn.classList.add('text-slate-400', 'border-transparent');
            if (btn.getAttribute('data-target') === targetId) {
                btn.classList.add('text-lgu-headline', 'border-lgu-accent');
                btn.classList.remove('text-slate-400', 'border-transparent');
            }
        });

        // 2. Switch content visibility AND manage required fields
        tabContents.forEach(content => {
            content.classList.add('hidden');
            toggleRequiredFields(content, false);
        });
        const activeContent = document.getElementById(targetId);
        activeContent.classList.remove('hidden');
        toggleRequiredFields(activeContent, true);

        // 3. Update the hidden action input value
        // Note: Since we use a unified 'add_user' action, this is mainly for completeness
        actionInput.value = 'add_user'; 
    }

    tabButtons.forEach(button => {
        button.addEventListener('click', function() {
            switchTab(this.getAttribute('data-target'));
        });
    });

    // --- NEW LOGIC: Check and restore state after form submission ---
    // 1. Switch to the last active tab (either default or from session)
    switchTab(lastActiveTab);

    // 2. If there's an action message (success or error), open the modal.
    // This allows the user to correct errors or immediately add another user.
    <?php if (isset($_SESSION['action_message'])): ?>
        modal.classList.remove('hidden');
        // We assume your action message is handled by other part of PHP/JS
    <?php endif; ?>
    // -----------------------------------------------------------------

    // Modal close handlers
    closeBtn.addEventListener('click', () => modal.classList.add('hidden'));
    cancelBtn.addEventListener('click', () => modal.classList.add('hidden'));
});
        // Data passed from PHP (all_residents)
        const allResidentsData = <?php echo json_encode($all_residents); ?>;
        const residentsMap = {};
        allResidentsData.forEach(resident => {
            residentsMap[resident.user_id] = resident;
        });

        // ===================================
        // MODAL/SIDEBAR LOGIC
        // ===================================

        const sidebarToggle = document.getElementById('sidebar-toggle');
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebar-overlay');
        const detailsModal = document.getElementById('residentDetailsModal');
        const closeDetailsModal = document.getElementById('closeDetailsModal');
        const addResidentModal = document.getElementById('addResidentModal');
        const addResidentBtn = document.getElementById('add-resident-btn');
        const closeAddModal = document.getElementById('closeAddModal');
        const cancelAddModal = document.getElementById('cancelAddModal');
        const activeTabInput = document.getElementById('active-tab-input');
        const areaFilterDropdown = document.getElementById('areaFilterDropdown');
        const areaFilterHiddenInput = document.getElementById('areaFilterHiddenInput');
        const chartCards = document.querySelectorAll('.dashboard-card');


        // --- START: ENHANCED "VIEW DETAILS" MODAL LOGIC ---
        function showResidentDetails(resident) {
            const fullName = `${resident.first_name} ${resident.middle_name || ''} ${resident.last_name}`.replace(/\s+/g, ' ').trim();
            
            // Set Profile Picture (same logic as sidebar)
            const profilePicElement = document.getElementById('modal-profile-picture');
            const defaultPicture = 'noprofile.jpg';
            
            if (resident.profile_picture_attachment && resident.profile_picture_attachment.trim() !== '') {
                const customPicturePath = 'uploads/' + resident.profile_picture_attachment;
                profilePicElement.src = customPicturePath;
                profilePicElement.onerror = function() {
                    this.src = defaultPicture;
                };
            } else {
                profilePicElement.src = defaultPicture;
            }
            
            // Set Role Badge
            const roleBadge = document.getElementById('modal-role-badge');
            const roleText = resident.user_role.charAt(0).toUpperCase() + resident.user_role.slice(1);
            roleBadge.textContent = roleText;
            
            // Change badge color based on role
            roleBadge.className = 'absolute -bottom-2 left-1/2 transform -translate-x-1/2 px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider shadow-lg';
            if (resident.user_role === 'admin') {
                roleBadge.classList.add('bg-purple-500', 'text-white');
            } else if (resident.user_role === 'staff') {
                roleBadge.classList.add('bg-blue-500', 'text-white');
            } else {
                roleBadge.classList.add('bg-lgu-accent', 'text-lgu-headline');
            }
            
            // Set Header and Name
            document.getElementById('modal-full-name').textContent = fullName;
            document.getElementById('modal-email-preview').textContent = resident.email || 'N/A';
            
            // Personal Info
            document.getElementById('modal-detail-birthdate').textContent = resident.birthdate || 'N/A';
            document.getElementById('modal-detail-sex').textContent = resident.sex || 'N/A';
            document.getElementById('modal-detail-civil-status').textContent = resident.civil_status || 'N/A';
            document.getElementById('modal-detail-religion').textContent = resident.religion || 'N/A';
            
            // Contact & Account Info
            document.getElementById('modal-detail-email').textContent = resident.email || 'N/A';
            document.getElementById('modal-detail-cellphone').textContent = resident.cellphone_number || 'N/A';
            document.getElementById('modal-detail-street').textContent = resident.street || 'N/A';
            document.getElementById('modal-detail-area').textContent = resident.area || 'N/A';
            document.getElementById('modal-detail-created-at').textContent = resident.created_at ? new Date(resident.created_at).toLocaleDateString() : 'N/A';

            // Dynamic Status with Enhanced Badge
            const statusBadge = document.getElementById('modal-detail-status-badge');
            let statusText = resident.status.toUpperCase();
            statusBadge.className = 'inline-flex px-4 py-2 rounded-full text-sm font-bold';
            
            if (resident.status === 'approved') {
                statusText = (resident.password === null) ? 'APPROVED (INACTIVE)' : 'APPROVED (ACTIVE)';
                if (resident.password === null) {
                    statusBadge.classList.add('bg-yellow-100', 'text-yellow-800');
                } else {
                    statusBadge.classList.add('bg-green-100', 'text-green-800');
                }
            } else if (resident.status === 'pending') {
                statusBadge.classList.add('bg-orange-100', 'text-orange-800');
            } else if (resident.status === 'deactivated') {
                statusBadge.classList.add('bg-red-100', 'text-red-800');
            } else {
                statusBadge.classList.add('bg-gray-100', 'text-gray-800');
            }
            
            document.getElementById('modal-detail-status').textContent = statusText;

            // Proof of Residency
            const meralcoLink = document.getElementById('modal-meralco-link');
            const proofTypeNameEl = document.getElementById('modal-proof-type-name');
            proofTypeNameEl.textContent = resident.proof_of_residency_type_name || 'Proof of Residency';
            
            if (resident.meralco_bill_attachment) {
                meralcoLink.href = 'uploads/' + resident.meralco_bill_attachment;
                meralcoLink.classList.remove('hidden', 'opacity-50', 'pointer-events-none');
            } else {
                meralcoLink.href = '#';
                meralcoLink.classList.add('opacity-50', 'pointer-events-none');
                meralcoLink.querySelector('i').className = 'fa-solid fa-ban mr-2';
                meralcoLink.childNodes[2].textContent = 'Not Available';
            }

            // Rented Proof
            const rentedProofContainer = document.getElementById('modal-rented-proof-container');
            const rentedProofLink = document.getElementById('modal-rented-proof-link');
            if (resident.residency_status === 'Rented' && resident.rented_proof_attachment) {
                rentedProofLink.href = 'uploads/' + resident.rented_proof_attachment;
                rentedProofLink.classList.remove('hidden', 'opacity-50', 'pointer-events-none');
                rentedProofContainer.classList.remove('hidden');
            } else {
                rentedProofContainer.classList.add('hidden');
            }

            // Show the modal
            detailsModal.classList.remove('hidden');
        }

        // Event listener for view details buttons (using delegation for dynamic content)
        document.addEventListener('click', (e) => {
            if (e.target.closest('.view-details-btn')) {
                const button = e.target.closest('.view-details-btn');
                const userId = button.getAttribute('data-resident-id');
                const resident = residentsMap[userId];
                if (resident) {
                    showResidentDetails(resident);
                }
            }
        });

        // Close details modal event listeners
        if (closeDetailsModal) {
            closeDetailsModal.addEventListener('click', () => {
                detailsModal.classList.add('hidden');
            });
            detailsModal.addEventListener('click', (e) => {
                if (e.target.id === 'residentDetailsModal') {
                    detailsModal.classList.add('hidden');
                }
            });
        }
        // --- END: NEW "VIEW DETAILS" MODAL LOGIC ---
        
        // Open/Close Add Resident Modal
        if (addResidentBtn && closeAddModal && cancelAddModal) {
            addResidentBtn.addEventListener('click', () => {
                addResidentModal.classList.remove('hidden');
            });
            const closeModal = () => addResidentModal.classList.add('hidden');
            closeAddModal.addEventListener('click', closeModal);
            cancelAddModal.addEventListener('click', closeModal);
            addResidentModal.addEventListener('click', (e) => {
                if (e.target.id === 'addResidentModal') {
                    closeModal();
                }
            });
        }

        // --- START: NEW CONFIRMATION MODAL LOGIC ---
        const confirmationModal = document.getElementById('confirmationModal');
        const confirmButton = document.getElementById('confirm-button');
        const cancelButton = document.getElementById('cancel-button');
        const closeConfirmModal = document.getElementById('closeConfirmModal');
        const confirmMessageText = document.getElementById('confirm-message-text');
        
        let formToSubmit = null;

        document.addEventListener('DOMContentLoaded', function() {
    const confirmationModal = document.getElementById('confirmationModal');
    const confirmButton = document.getElementById('confirm-button');
    const cancelButton = document.getElementById('cancel-button');
    const closeConfirmModal = document.getElementById('closeConfirmModal');
    const confirmMessageText = document.getElementById('confirm-message-text');
    
    let formToSubmit = null;

    // Open Modal Logic
    document.querySelectorAll('.confirm-form').forEach(form => {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            formToSubmit = e.target;
            const message = e.target.getAttribute('data-confirm-message');
            
            if (confirmMessageText) {
                confirmMessageText.textContent = message || 'Are you sure you want to proceed?';
            }
            
            // UI Color logic (Blue/Red/Green)
            const actionInput = formToSubmit.querySelector("input[name='action']");
            if (actionInput && confirmButton) {
                const action = actionInput.value;
                confirmButton.className = "px-5 py-2.5 text-sm font-medium text-white rounded-xl transition-all active:scale-95 shadow-lg"; // Reset base style
                
                if (action === 'deactivate_account' || action === 'reject') {
                    confirmButton.classList.add('bg-red-600', 'hover:bg-red-700', 'shadow-red-200');
                    confirmButton.textContent = 'Confirm Deactivate/Reject';
                } else if (action === 'approve' || action === 'restore_account') {
                    confirmButton.classList.add('bg-emerald-600', 'hover:bg-emerald-700', 'shadow-emerald-200');
                    confirmButton.textContent = 'Confirm Approve/Restore';
                } else {
                    confirmButton.classList.add('bg-blue-600', 'hover:bg-blue-700', 'shadow-blue-200');
                    confirmButton.textContent = 'Confirm';
                }
            }

            if (confirmationModal) confirmationModal.classList.remove('hidden');
        });
    });

    function hideConfirmModal() {
        if (confirmationModal) confirmationModal.classList.add('hidden');
        formToSubmit = null;
    }

    // SAFE LISTENERS (Hindi mag-e-error kahit wala yung ID sa HTML)
    if (confirmButton) {
        confirmButton.addEventListener('click', () => {
            if (formToSubmit) formToSubmit.submit();
            hideConfirmModal();
        });
    }

    if (cancelButton) cancelButton.addEventListener('click', hideConfirmModal);
    
    // Eto yung nago-cause ng error mo kanina, nilagyan natin ng "if"
    if (closeConfirmModal) closeConfirmModal.addEventListener('click', hideConfirmModal);

    if (confirmationModal) {
        confirmationModal.addEventListener('click', (e) => {
            if (e.target.id === 'confirmationModal') hideConfirmModal();
        });
    }
});
        // --- END: NEW CONFIRMATION MODAL LOGIC ---



        // ===================================
        // FILTERING/CHART LOGIC WITH AJAX
        // ===================================

        // Chart Data from PHP (with fallback)
        const dashboardData = <?php echo json_encode($dashboard_data_js); ?> || {
            chart_role_data: { resident: 0, admin: 0, staff: 0 },
            chart_area_data: {},
            chart_sex_data: { Male: 0, Female: 0 },
            monthly_registrations: {},
            current_filters: {
                role_filter: 'all',
                area_filter: 'all',
                sex_filter: 'all',
                search_query: ''
            }
        };

        // Get canvas elements
        const roleCanvas = document.getElementById('statusChart');
        const areaCanvas = document.getElementById('areaChart');
        const sexCanvas = document.getElementById('sexChart');
        const monthlyCanvas = document.getElementById('monthlyRegistrationsChart');

        // Initialize chart variables
        let roleChart, areaChart, sexChart, monthlyChart;

        // Function to safely create/update charts
        function initializeCharts(data) {
            // Role Chart
            if (roleCanvas) {
                const roleCtx = roleCanvas.getContext('2d');
                const roleLabels = ['Resident', 'Admin', 'Staff'];
                const roleCounts = [
                    data.chart_role_data?.resident || 0,
                    data.chart_role_data?.admin || 0,
                    data.chart_role_data?.staff || 0
                ];

                if (roleChart) {
                    roleChart.destroy();
                }

                roleChart = new Chart(roleCtx, {
                    type: 'doughnut',
                    data: {
                        labels: roleLabels,
                        datasets: [{
                            data: roleCounts,
                            backgroundColor: ['#00473e', '#7c3aed', '#3b82f6'],
                            hoverOffset: 8
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: { boxWidth: 12, padding: 10, font: { size: 11 } }
                            },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return context.label + ': ' + context.parsed;
                                    }
                                }
                            }
                        }
                    }
                });
            }

            // Area Chart
            if (areaCanvas) {
                const areaCtx = areaCanvas.getContext('2d');
                const areaLabels = Object.keys(data.chart_area_data || {});
                const areaCounts = Object.values(data.chart_area_data || {});

                if (areaChart) {
                    areaChart.destroy();
                }

                areaChart = new Chart(areaCtx, {
                    type: 'bar',
                    data: {
                        labels: areaLabels,
                        datasets: [{
                            label: 'Residents',
                            data: areaCounts,
                            backgroundColor: '#00473e',
                            borderRadius: 6
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: { 
                                callbacks: {
                                    label: (context) => 'Count: ' + context.parsed.y
                                }
                            }
                        },
                        scales: {
                            x: { grid: { display: false } },
                            y: {
                                beginAtZero: true,
                                ticks: { precision: 0 }
                            }
                        }
                    }
                });
            }

            // Sex Chart
            if (sexCanvas) {
                const sexCtx = sexCanvas.getContext('2d');
                const sexLabels = ['Male', 'Female'];
                const sexCounts = [
                    data.chart_sex_data?.Male || 0,
                    data.chart_sex_data?.Female || 0
                ];

                if (sexChart) {
                    sexChart.destroy();
                }

                sexChart = new Chart(sexCtx, {
                    type: 'pie',
                    data: {
                        labels: sexLabels,
                        datasets: [{
                            data: sexCounts,
                            backgroundColor: ['#3b82f6', '#ec4899'],
                            hoverOffset: 8
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: true,
                                position: 'bottom',
                                labels: { boxWidth: 12, padding: 10, font: { size: 11 } }
                            }
                        }
                    }
                });
            }

            // Monthly Registrations Chart
            if (monthlyCanvas) {
    const monthlyCtx = monthlyCanvas.getContext('2d');
    
    const monthlyLabels = Object.keys(data.monthly_registrations || {});
    const monthlyCounts = Object.values(data.monthly_registrations || {});

    if (monthlyChart) {
        monthlyChart.destroy();
    }

    monthlyChart = new Chart(monthlyCtx, {
        type: 'bar', // Ginawa nating Bar
        data: {
            labels: monthlyLabels,
            datasets: [{
                label: 'New Registrations',
                data: monthlyCounts,
                // --- DESIGN UPDATES ---
                backgroundColor: 'rgba(16, 185, 129, 0.8)', // Emerald-500 na may konting transparency
                hoverBackgroundColor: '#059669', // Mas madilim na green kapag na-hover
                borderRadius: 8, // Ginagawang rounded ang taas ng bar
                borderSkipped: false,
                barPercentage: 0.6, // Kapal ng bar
                categoryPercentage: 0.8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#1e293b',
                    padding: 12,
                    cornerRadius: 8,
                    displayColors: false,
                    callbacks: {
                        label: function(context) {
                            return ` Total: ${context.parsed.y} Residents`;
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: { display: false }, // Tinanggal ang vertical lines para malinis
                    ticks: {
                        color: '#64748b',
                        font: { family: 'Inter, sans-serif', size: 12 }
                    }
                },
                y: {
                    beginAtZero: true,
                    grid: {
                        color: '#f1f5f9', // Horizontal lines na lang ang natira
                        drawBorder: false
                    },
                    ticks: {
                        precision: 0,
                        color: '#64748b'
                    }
                }
            }
        }
    });
}
        }

        // Fetch chart data from server
        function fetchAndUpdateCharts() {
            fetch('staff-manage-resident.php?action=get_stats')
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('Chart data received:', data);
                    if (data.success !== false) {
                        initializeCharts(data);
                    } else {
                        console.error('Server returned error:', data.error);
                        initializeCharts(dashboardData);
                    }
                })
                .catch(error => {
                    console.error('Error fetching chart data:', error);
                    initializeCharts(dashboardData);
                });
        }

        // Initialize charts on page load
        fetchAndUpdateCharts();

        // Chart Card Click Handler for Filtering
        chartCards.forEach(card => {
            card.addEventListener('click', (e) => {
                const filterType = card.getAttribute('data-filter-type');
                
                let filterValue = 'all';

                if (filterType === 'role' && e.target.tagName === 'CANVAS' && roleChart) {
                    const activePoint = roleChart.getElementsAtEventForMode(e, 'nearest', { intersect: true }, true);
                    
                    if (activePoint.length > 0) {
                        const index = activePoint[0].index;
                        const label = roleChart.data.labels[index].toLowerCase();
                        filterValue = label;
                    } else {
                        window.location.href = 'staff-manage-resident.php?tab=resident&role_filter=all&area_filter=all&sex_filter=all&search=';
                        return;
                    }
                } else if (filterType === 'area' && e.target.tagName === 'CANVAS' && areaChart) {
                    const activePoint = areaChart.getElementsAtEventForMode(e, 'index', { intersect: false }, true);

                    if (activePoint.length > 0) {
                        const index = activePoint[0].index;
                        filterValue = areaChart.data.labels[index];
                    } else {
                        window.location.href = 'staff-manage-resident.php?tab=resident&role_filter=all&area_filter=all&sex_filter=all&search=';
                        return;
                    }
                } else if (filterType === 'sex' && e.target.tagName === 'CANVAS' && sexChart) {
                    const activePoint = sexChart.getElementsAtEventForMode(e, 'nearest', { intersect: true }, true);

                    if (activePoint.length > 0) {
                        const index = activePoint[0].index;
                        filterValue = sexChart.data.labels[index];
                    } else {
                        window.location.href = 'staff-manage-resident.php?tab=resident&role_filter=all&area_filter=all&sex_filter=all&search=';
                        return;
                    }
                } else {
                    return;
                }

                let newUrl = 'staff-manage-resident.php?';
                newUrl += `role_filter=${filterType === 'role' ? filterValue : dashboardData.current_filters.role_filter}`;
                newUrl += `&area_filter=${filterType === 'area' ? filterValue : dashboardData.current_filters.area_filter}`;
                newUrl += `&sex_filter=${filterType === 'sex' ? filterValue : dashboardData.current_filters.sex_filter}`;
                newUrl += `&search=${dashboardData.current_filters.search_query}`;
                
                let newTab;
                if (filterType === 'role') {
                    newTab = filterValue === 'resident' ? 'all' : filterValue;
                } else {
                    newTab = activeTabInput ? activeTabInput.value : 'pending';
                }
                newUrl += `&tab=${newTab}`;

                window.location.href = newUrl;
            });
        });

        function openReturnModal(userId, userName) {
        console.log("Return button clicked!"); // Lalabas ito sa Console (F12) kung gumagana ang button
        const modal = document.getElementById('returnModal');
        document.getElementById('return_user_id').value = userId;
        document.getElementById('return_user_name').innerText = userName;
        
        modal.classList.remove('hidden'); // Pakita ang modal
    }

    function closeReturnModal() {
        document.getElementById('returnModal').classList.add('hidden'); // Tago ang modal
    }

    function openDeactivateModal(userId, userName) {
        const modal = document.getElementById('deactivateModal');
        document.getElementById('deactivate_user_id').value = userId;
        document.getElementById('deactivate_user_name').innerText = userName;
        
        modal.classList.remove('hidden'); // Show the modal
    }

    function closeDeactivateModal() {
        document.getElementById('deactivateModal').classList.add('hidden'); // Hide the modal
    }


        // Sidebar Toggle Logic
        document.addEventListener('DOMContentLoaded', () => {
    // Hanapin ang sidebar-toggle-fancy
    const sidebarToggle = document.getElementById('sidebar-toggle-fancy');
    const sidebar = document.getElementById('staff-sidebar'); // Check if this matches admin-sidebar.php ID
    const overlay = document.getElementById('sidebar-overlay');

    if (sidebarToggle && sidebar && overlay) {
        sidebarToggle.addEventListener('click', () => {
            sidebar.classList.remove('-translate-x-full');
            overlay.classList.remove('hidden');
            setTimeout(() => overlay.classList.add('opacity-100'), 10);
            document.body.style.overflow = 'hidden';
        });

        overlay.addEventListener('click', () => {
            sidebar.classList.add('-translate-x-full');
            overlay.classList.remove('opacity-100');
            setTimeout(() => {
                overlay.classList.add('hidden');
                document.body.style.overflow = 'auto';
            }, 300);
        });
    }

});
    </script>

    <script>
        // Action Message Toast Dismiss Function
        function dismissActionMessage() {
            const toast = document.getElementById('action-message-container');
            if (toast) {
                toast.style.transition = "all 0.4s ease";
                toast.style.opacity = "0";
                toast.style.transform = "translateX(20px)";
                setTimeout(() => toast.remove(), 400);
            }
        }

        // Auto-dismiss after 4 seconds
        if (document.getElementById('action-message-container')) {
            setTimeout(dismissActionMessage, 4000);
        }
    </script>
</body>
</html>