<?php
// resident-electricity-dashboard.php

// Display all types of errors
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
session_start();

// Set timezone for Asia/Manila (Philippines)
date_default_timezone_set('Asia/Manila');

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'resident') {
    header("Location: login.php");
    exit();
}

// NOTE: Assuming db.php, PHPMailer setup, and user-sidebar.php exist and are functional.
include 'db.php'; 

// Include PHPMailer dependencies for email notification
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
// You will need to ensure these files exist in your directory structure
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

$user_id = $_SESSION['user_id'];
$message = '';
$message_type = '';
$default_date = date('Y-m-d'); 

// --- NEW: Fetch user details from the 'users' table using user_id ---
$user_first_name = 'Resident'; // Default fallback
$user_email = 'lgu1.infrastructureutilities@gmail.com'; // Default fallback (if query fails)

$stmt_user = $conn->prepare("SELECT first_name, email FROM users WHERE user_id = ?");
if ($stmt_user) {
    $stmt_user->bind_param("i", $user_id);
    $stmt_user->execute();
    $result_user = $stmt_user->get_result();
    if ($result_user->num_rows > 0) {
        $user_data = $result_user->fetch_assoc();
        $user_first_name = $user_data['first_name'];
        $user_email = $user_data['email'];
    }
    $stmt_user->close();
}
// --- END NEW FETCH ---

// --- New Modal Flag Initialization ---
$show_success_modal = false;
$show_submission_limit_modal = false; 
$show_field_required_modal = false; 
// --- NEW ---
$show_correction_success_modal = false;

// --- New: Email Notification Function (UPDATED WITH GMAIL SMTPS SETTINGS) ---
function send_submission_notification($recipientEmail, $recipientName, $readingDate, $billAmount) {
    // Safety check: Skip sending email if the recipient email is the fallback placeholder
    if ($recipientEmail === 'lgu1.infrastructureutilities@gmail.com') {
        error_log("Email notification skipped: Resident email is fallback. Database lookup likely failed.");
        return ['success' => false, 'message' => "Email not sent (Database email lookup failed)."];
    }

    $mail = new PHPMailer(true);

    try {
        // Server settings (CONFIGURED FOR GMAIL SMTP - FIXED TO USE SMTPS/SSL)
        $mail->isSMTP();                                            
        $mail->Host       = 'smtp.gmail.com';                       // Set the SMTP server to send through (Gmail)
        $mail->SMTPAuth   = true;                                   // Enable SMTP authentication
        $mail->Username   = 'lgu1.infrastructureutilities@gmail.com'; 
        $mail->Password   = 'kpyv rwvp tmxw zvoq'; 
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;                                    // TCP port to connect to

        // Recipients
        $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Community Action for Conservation');
        $mail->addAddress($recipientEmail, $recipientName);
        // Content
        $mail->isHTML(true);                                  
        $mail->Subject = ' Successful Electricity Bill Submission: ' . date('F Y', strtotime($readingDate));
        $mail->Body    = "
            <p>Dear {$recipientName},</p>
            <p>This is to confirm that your MERALCO bill and reading for <strong>" . date('F j, Y', strtotime($readingDate)) . "</strong> has been successfully submitted to the Barangay Capri Energy Consumption Dashboard.</p>
            <hr>
            <p><strong>Submission Details:</strong></p>
            <ul>
                <li><strong>Bill Date:</strong> " . date('F j, Y', strtotime($readingDate)) . "</li>
                <li><strong>Total Bill Amount:</strong> PHP " . number_format($billAmount, 2) . "</li>
            </ul>
            <hr>
            <p><strong>This is a system-generated email notification. Replies to this message are not monitored or answered. You may reach us at Barangay Hall.
</strong></p>
            <p>Best Regards,</p>
            <p>Energy Efficiency Team</p>
        ";
        $mail->AltBody = "Dear {$recipientName},\n\nThis is to confirm that your MERALCO bill and reading for " . date('F j, Y', strtotime($readingDate)) . " has been successfully submitted. Bill Amount: PHP " . number_format($billAmount, 2) . ".\n\nBarangay Capri Administration";

        $mail->send();
        return ['success' => true, 'message' => "Email notification sent to {$recipientEmail}."];

    } catch (Exception $e) {
        error_log("Mailer Error: {$mail->ErrorInfo}");
        $error_detail = strpos($mail->ErrorInfo, 'SMTP Error: Could not authenticate.') !== false ? 
                        "SMTP Authentication failed (Check App Password)." : $mail->ErrorInfo;
        return ['success' => false, 'message' => "Submission successful, but notification email could not be sent. Mailer Error: {$error_detail}"];
    }
}
// --- END New: Email Notification Function ---

// --- FILE UPLOAD HANDLER FUNCTION (MODIFIED) ---
function handle_file_upload($file_key, $user_id, $is_required = true) {
    // If NO file was uploaded AND it's required
    if ($is_required && (!isset($_FILES[$file_key]) || $_FILES[$file_key]['error'] === UPLOAD_ERR_NO_FILE)) {
        $file_name_display = ($file_key === 'bill_photo_1' || $file_key === 'new_bill_file_path_1') ? 'Bill Front' : 'Bill Back/Details';
        return ['success' => false, 'message' => "File error: The MERALCO {$file_name_display} is required."];
    }
    
    // If NO file was uploaded but it's NOT required (e.g., correction form)
    if (!$is_required && (!isset($_FILES[$file_key]) || $_FILES[$file_key]['error'] === UPLOAD_ERR_NO_FILE)) {
        return ['success' => true, 'path' => null]; // Success, but no file path
    }

    if ($_FILES[$file_key]['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => "File error: A problem occurred with file '{$file_key}' upload."];
    }

    $uploadDir = 'uploads/bills/'; 
    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0777, true)) {
             return ['success' => false, 'message' => "Upload folder not found or cannot be created. Please check permissions."];
        }
    }

    $fileName = basename($_FILES[$file_key]["name"]);
    $uniqueFileName = $user_id . '_' . time() . '_' . rand(1000, 9999) . '_' . preg_replace('/[^a-zA-Z0-9\._-]/', '', $fileName); 
    $targetFilePath = $uploadDir . $uniqueFileName;
    $fileType = strtolower(pathinfo($targetFilePath, PATHINFO_EXTENSION));
    
    $allowedTypes = array('jpg','png','jpeg','pdf');
    if (!in_array($fileType, $allowedTypes)) {
        return ['success' => false, 'message' => "File error: Only JPG, JPEG, PNG, & PDF files are allowed for file '{$file_key}'."];
    }

    if ($_FILES[$file_key]["size"] > 5000000) { // 5MB limit
        return ['success' => false, 'message' => "File error: File '{$file_key}' is too large (max 5MB)."];
    }

    if (move_uploaded_file($_FILES[$file_key]["tmp_name"], $targetFilePath)) {
        return ['success' => true, 'path' => $targetFilePath];
    } else {
        return ['success' => false, 'message' => "File error: Error uploading file '{$file_key}'. Check folder permissions."];
    }
}


// --- FORM SUBMISSION LOGIC (UNCHANGED) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_reading'])) {
    
    // Data Sanitization and Initialization
    $meter_reading = htmlspecialchars($_POST['meter_reading']);
    $reading_date = htmlspecialchars($_POST['reading_date']);
    $bill_amount = htmlspecialchars($_POST['bill_amount']);
    $agreement = isset($_POST['agreement']) ? $_POST['agreement'] : null;

    if (empty($meter_reading) || empty($reading_date) || empty($bill_amount) || $agreement === null) {
        $modal_error_message = "Please fill in all the required meter and bill details, and check the agreement box.";
        header("Location: resident-electricity-dashboard.php?show_field_required_modal=1&msg=" . urlencode($modal_error_message));
        exit();
    } else {
        
        $is_date_valid = true;
        try {
            $current_date_dt = new DateTime('now');
            $reading_date_dt = new DateTime($reading_date);
            
            if ($reading_date_dt > $current_date_dt) {
                $message = "Submission Failed: The bill date cannot be in the future. Today is " . $current_date_dt->format('F j, Y') . ".";
                $message_type = 'submission_limit_error'; 
                $is_date_valid = false;
            } 
            
            if ($is_date_valid) {
                $submission_month = $reading_date_dt->format('Y-m');

                $stmt_check = $conn->prepare("SELECT reading_id FROM user_electricity_readings WHERE user_id = ? AND DATE_FORMAT(reading_date, '%Y-%m') = ? LIMIT 1");
                if ($stmt_check) {
                    $stmt_check->bind_param("is", $user_id, $submission_month);
                    $stmt_check->execute();
                    $stmt_check->store_result();
                    
                    if ($stmt_check->num_rows > 0) {
                        $message = "You have already submitted a bill for the month of " . $reading_date_dt->format('F Y') . ". You can only submit one bill per month.";
                        $message_type = 'submission_limit_error'; 
                        $is_date_valid = false;
                    }
                    $stmt_check->close();
                }
            }

        } catch (Exception $e) {
            $message = "Invalid Date format submitted. Please check the Bill Date.";
            $message_type = 'error'; 
            $is_date_valid = false;
        }


        if ($is_date_valid) {
            // Handle file uploads (REQUIRED)
            $upload1 = handle_file_upload('bill_photo_1', $user_id, true);
            $upload2 = handle_file_upload('bill_photo_2', $user_id, true);

            if (!$upload1['success']) {
                $message = $upload1['message'];
                $message_type = 'error';
            } elseif (!$upload2['success']) {
                $message = $upload2['message'];
                $message_type = 'error';
                if (isset($upload1['path']) && file_exists($upload1['path'])) {
                    unlink($upload1['path']);
                }
            } else {
                $uploaded_file_path_1 = $upload1['path'];
                $uploaded_file_path_2 = $upload2['path'];
                
                $stmt = $conn->prepare("INSERT INTO user_electricity_readings (user_id, meter_reading, bill_amount, reading_date, bill_file_path_1, bill_file_path_2) VALUES (?, ?, ?, ?, ?, ?)");
                if ($stmt) {
                    $stmt->bind_param("isssss", $user_id, $meter_reading, $bill_amount, $reading_date, $uploaded_file_path_1, $uploaded_file_path_2);
                    
                    if ($stmt->execute()) {
                        
                        $notification_result = send_submission_notification($user_email, $user_first_name, $reading_date, $bill_amount);
                        
                        $success_message = "Your electricity reading and bill proof were submitted successfully! Check your comparison analysis.";
                        if (!$notification_result['success']) {
                            $success_message .= " NOTE: " . $notification_result['message'];
                        }

                        header("Location: resident-electricity-dashboard.php?show_success_modal=1&msg=" . urlencode($success_message));
                        exit();
                    } else {
                        $message = "Error submitting data: " . $stmt->error;
                        $message_type = 'error';
                        if ($uploaded_file_path_1 && file_exists($uploaded_file_path_1)) { unlink($uploaded_file_path_1); }
                        if ($uploaded_file_path_2 && file_exists($uploaded_file_path_2)) { unlink($uploaded_file_path_2); }
                    }
                    $stmt->close();
                } else {
                    $message = "Database error: Failed to prepare statement.";
                    $message_type = 'error';
                }
            }
        }
    }
}

// --- NEW: CORRECTION REQUEST SUBMISSION LOGIC ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_correction_request'])) {
    
    // 1. Get Data
    $reading_id = (int)$_POST['correction_reading_id'];
    $reason = htmlspecialchars($_POST['correction_reason']);
    
    // Check which fields the user wants to update. If empty, set to NULL.
    $requested_kwh = !empty($_POST['correction_kwh']) ? htmlspecialchars($_POST['correction_kwh']) : null;
    $requested_bill_amount = !empty($_POST['correction_bill_amount']) ? htmlspecialchars($_POST['correction_bill_amount']) : null;
    $requested_reading_date = !empty($_POST['correction_reading_date']) ? htmlspecialchars($_POST['correction_reading_date']) : null;

    // 2. Validate
    if (empty($reason)) {
        $message = "Submission Error: A reason for the correction is required.";
        $message_type = 'error';
    } elseif (empty($requested_kwh) && empty($requested_bill_amount) && empty($requested_reading_date) && empty($_FILES['new_bill_file_path_1']['name']) && empty($_FILES['new_bill_file_path_2']['name'])) {
        $message = "Submission Error: You must provide at least one correction (e.g., a new kWh value, new bill amount, or new file).";
        $message_type = 'error';
    } else {
        
        // 3. Handle File Uploads (NOT required)
        $upload1 = handle_file_upload('new_bill_file_path_1', $user_id, false);
        $upload2 = handle_file_upload('new_bill_file_path_2', $user_id, false);
        
        if (!$upload1['success']) {
            $message = $upload1['message'];
            $message_type = 'error';
        } elseif (!$upload2['success']) {
            $message = $upload2['message'];
            $message_type = 'error';
            // Clean up file 1 if it succeeded
            if ($upload1['path'] && file_exists($upload1['path'])) {
                unlink($upload1['path']);
            }
        } else {
            // 4. Insert into new `correction_requests` table
            $new_file_1_path = $upload1['path'];
            $new_file_2_path = $upload2['path'];
            
            $stmt_corr = $conn->prepare("
                INSERT INTO correction_requests 
                (user_id, reading_id, reason, requested_kwh, requested_bill_amount, requested_reading_date, new_bill_file_path_1, new_bill_file_path_2, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
            ");
            
            if ($stmt_corr) {
                $stmt_corr->bind_param("iissssss", $user_id, $reading_id, $reason, $requested_kwh, $requested_bill_amount, $requested_reading_date, $new_file_1_path, $new_file_2_path);
                
                if ($stmt_corr->execute()) {
                    // Success! Redirect to a new success modal
                    $success_message = "Your correction request has been submitted successfully. An administrator will review it shortly.";
                    header("Location: resident-electricity-dashboard.php?show_correction_success_modal=1&msg=" . urlencode($success_message));
                    exit();
                } else {
                    $message = "Database Error: Could not submit correction request. " . $stmt_corr->error;
                    $message_type = 'error';
                }
                $stmt_corr->close();
            } else {
                $message = "Database Error: Failed to prepare correction statement.";
                $message_type = 'error';
            }
            
            // Clean up files if DB insert failed
            if ($message_type === 'error') {
                if ($new_file_1_path && file_exists($new_file_1_path)) { unlink($new_file_1_path); }
                if ($new_file_2_path && file_exists($new_file_2_path)) { unlink($new_file_2_path); }
            }
        }
    }
}
// --- END CORRECTION LOGIC ---


// --- STATUS MESSAGE & MODAL HANDLING (MODIFIED) ---
if (isset($_GET['show_success_modal']) && $_GET['show_success_modal'] == 1) {
    $show_success_modal = true;
    $message = isset($_GET['msg']) ? htmlspecialchars($_GET['msg']) : "Your electricity reading submitted successfully!";
    $message_type = 'success';
} elseif (isset($_GET['show_correction_success_modal']) && $_GET['show_correction_success_modal'] == 1) {
    // NEW: Handle correction success
    $show_correction_success_modal = true;
    $message = isset($_GET['msg']) ? htmlspecialchars($_GET['msg']) : "Correction request submitted!";
    $message_type = 'success';
} elseif (isset($_GET['show_field_required_modal']) && $_GET['show_field_required_modal'] == 1) { 
    $show_field_required_modal = true;
    $message = isset($_GET['msg']) ? htmlspecialchars($_GET['msg']) : "Please fill in all the required meter and bill details.";
    $message_type = 'error'; 
} else if (isset($_GET['msg'])) {
    $message = $_GET['msg'];
    $message_type = $_GET['type'];
}

// Check if PHP hit the submission limit/date error to show the custom modal
if ($message_type === 'submission_limit_error') {
    $show_submission_limit_modal = true;
}
// Do not show the generic error modal if it was a submission limit error
if ($message_type === 'error' && $show_submission_limit_modal) {
    $message = '';
    $message_type = '';
}


// --- DATA FETCHING AND COMPARISON UI (Fetches the two latest readings) (UNCHANGED) ---
$current_data = null;
$previous_data = null;
$all_submissions = []; 
$submissions_by_month = [];


$stmt_comparison = $conn->prepare("SELECT meter_reading, bill_amount, reading_date, reading_id FROM user_electricity_readings WHERE user_id = ? ORDER BY reading_date DESC, created_at DESC LIMIT 2");
if ($stmt_comparison) {
    $stmt_comparison->bind_param("i", $user_id);
    $stmt_comparison->execute();
    $result_comparison = $stmt_comparison->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_comparison->close();
    
    if (count($result_comparison) >= 1) {
        $current_data = $result_comparison[0];
    }
    if (count($result_comparison) >= 2) {
        $previous_data = $result_comparison[1];
    }
}

// ---------------------------------------------------------------------------------
// --- MODIFIED: Year Selection and Data Fetching Logic for Submission History ---
// ---------------------------------------------------------------------------------

$current_year = date('Y');
$display_year = isset($_GET['history_year']) && is_numeric($_GET['history_year']) && strlen($_GET['history_year']) == 4 ? (int)$_GET['history_year'] : (int)$current_year;

$available_years = [];
$stmt_years = $conn->prepare("SELECT DISTINCT YEAR(reading_date) as submission_year FROM user_electricity_readings WHERE user_id = ? ORDER BY submission_year DESC");
if ($stmt_years) {
    $stmt_years->bind_param("i", $user_id);
    $stmt_years->execute();
    $result_years = $stmt_years->get_result();
    while ($row = $result_years->fetch_assoc()) {
        $available_years[] = $row['submission_year'];
    }
    $stmt_years->close();
}

if (empty($available_years) || !in_array($current_year, $available_years)) {
    $available_years[] = $current_year;
    rsort($available_years); // Keep them sorted
}

// 3. Fetch submissions for the selected display year
// 3. Fetch submissions with Staff Names for the Census field
$submissions_by_month = [];
$stmt_history = $conn->prepare("
    SELECT 
        r.reading_id, 
        r.meter_reading, 
        r.bill_amount, 
        r.reading_date, 
        r.created_at, 
        r.bill_file_path_1, 
        r.bill_file_path_2,
        r.correction_status,
      
      
        r.notes_etc,
        r.recorded_by_staff_id,
        -- Fetch the staff name from the users table
        CONCAT(u_staff.first_name, ' ', u_staff.last_name) AS staff_full_name,
        (SELECT c.status FROM correction_requests c WHERE c.reading_id = r.reading_id AND c.status = 'pending' LIMIT 1) as pending_request_status
    FROM user_electricity_readings r
    -- Join users table to get the staff member's name
    LEFT JOIN users u_staff ON r.recorded_by_staff_id = u_staff.user_id
    WHERE r.user_id = ? AND YEAR(r.reading_date) = ? 
    ORDER BY r.reading_date DESC, r.created_at DESC
");

if ($stmt_history) {
    // Note: If you got an ArgumentCountError before, ensure these match the '?' in your WHERE clause
    $stmt_history->bind_param("ii", $user_id, $display_year); 
    $stmt_history->execute();
    $all_submissions = $stmt_history->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_history->close();

    // Map all submissions by 'YYYY-MM' for quick lookup
    foreach ($all_submissions as $submission) {
        $month_key = date('Y-m', strtotime($submission['reading_date']));
        if (!isset($submissions_by_month[$month_key])) {
            $submissions_by_month[$month_key] = $submission;
        }
    }
}

// Helper functions for UI (UNCHANGED)
function format_currency($amount) { return 'PHP ' . number_format((float)abs($amount), 2); }
function get_trend_info($diff, $trend_type) {
    $color = 'text-gray-600';
    $icon = 'fa-minus';
    if ($diff > 0) {
        $color = 'text-red-600'; 
        $icon = 'fa-arrow-up';
    } elseif ($diff < 0) {
        $color = 'text-blue-600'; 
        $icon = 'fa-arrow-down';
    }
    return ['color' => $color, 'icon' => $icon];
}

$comparison = ['usage_diff' => null, 'usage_trend' => 'Neutral', 'bill_diff' => null, 'bill_trend' => 'Neutral', 'has_data' => $current_data !== null];

if ($current_data && $previous_data) {
    $current_kwh = (float)$current_data['meter_reading'];
    $previous_kwh = (float)$previous_data['meter_reading'];
    $current_bill = (float)$current_data['bill_amount'];
    $previous_bill = (float)$previous_data['bill_amount'];
    
    $comparison['usage_diff'] = $current_kwh - $previous_kwh;
    if ($comparison['usage_diff'] > 0) { $comparison['usage_trend'] = 'Increase'; } elseif ($comparison['usage_diff'] < 0) { $comparison['usage_trend'] = 'Decrease'; }
    
    $comparison['bill_diff'] = $current_bill - $previous_bill;
    if ($comparison['bill_diff'] > 0) { $comparison['bill_trend'] = 'Increase'; } elseif ($comparison['bill_diff'] < 0) { $comparison['bill_trend'] = 'Decrease'; }
}

$conn->close();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monthly Consumption</title>
    <link rel="icon" type="image/png" href="logo.jpg"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'base-bg': '#f8f8f8', 
                        'primary-text': '#1f2937', 
                        'secondary-text': '#4b5563', 
                        'accent-btn': '#10b981', 
                        'accent-hover': '#059669', 
                        'card-bg': 'white', 
                        'border-color': '#e5e7eb', 
                    },
                    boxShadow: {
                        'custom': '0 1px 3px 0 rgba(0, 0, 0, 0.05), 0 1px 2px 0 rgba(0, 0, 0, 0.05)',
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .main-content-wrapper { max-width: 1400px; margin: 0 auto; }
        .main-content { transition: margin-left 0.3s ease-in-out; }

        @media (min-width: 1024px) { 
            .main-content { margin-left: 16rem; } 
            .dashboard-grid {
                display: grid;
                grid-template-columns: 1fr 2fr;
                gap: 1.5rem;
            }
            .submit-form-container { order: 1; }
            .comparison-container { order: 2; }
        } 
        
        @media (max-width: 1023px) {
            .submit-form-container { order: 1; }
            .comparison-container { order: 2; }
            .mobile-sidebar-toggle { display: block !important; }
        }
        
        .dashboard-card { background-color: white; padding: 1.5rem; border-radius: 0.5rem; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05); border: 1px solid #e5e7eb; }
        .modal { position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0, 0, 0, 0.6); display: none; align-items: center; justify-content: center; padding: 1rem; }
        .formal-modal-content { background-color: white; border-radius: 0.5rem; max-width: 90%; width: 500px; box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2); padding: 2rem; text-align: left; position: relative; }
        
        #recordDetailModal .formal-modal-content { width: 100%; max-width: 900px; }
        /* NEW: Correction modal width */
        #correctionRequestModal .formal-modal-content { width: 100%; max-width: 700px; }


        @media print {
            body { background-color: white !important; margin: 0; padding: 0; }
            #recordDetailModal { display: block !important; position: static; background: none; width: auto; height: auto; }
            .formal-modal-content { width: 100% !important; max-width: none !important; padding: 1rem; box-shadow: none; }
            #print-area .grid { display: block; }
            #print-area .space-y-4,
            #print-area .space-y-6 { margin-bottom: 1rem; }
            #closeRecordDetailModalBtn,
            .flex.justify-end.space-x-3.mt-6,
            .border-t.pt-4,
            .p-4.bg-yellow-50 {
                display: none !important;
            }
            .h-40 { height: auto !important; }
            #file1Image, #file2Image { display: block !important; width: 100% !important; max-width: 100% !important; height: auto !important; }
        }
        .hidden { display: none !important; }
.custom-file-upload {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.75rem;
    border: 2px dashed #d1d5db; /* gray-300 */
    border-radius: 0.5rem;
    cursor: pointer;
    background-color: #f9fafb; /* gray-50 */
}
.custom-file-upload:hover { border-color: #3b82f6; } /* Highlight on hover */
        .custom-file-upload { display: flex; align-items: center; justify-content: space-between; cursor: pointer; padding: 0.5rem 0.75rem; border-radius: 0.375rem; border: 1px solid #e5e7eb; background-color: white; transition: all 0.15s; }
        .custom-file-upload:hover { border-color: #059669; box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.05); }
        .file-status-text { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; flex-grow: 1; padding-right: 0.5rem; }
        
        .history-item { display: flex; align-items: center; justify-content: center; flex-direction: column; text-align: center; min-height: 100px; padding: 1rem; border-radius: 0.5rem; border: 1px solid #e5e7eb; transition: all 0.15s; background-color: white; }
        .history-item.submitted { border-color: #10b981; background-color: #ecfdf5; cursor: pointer; box-shadow: 0 1px 3px rgba(16, 185, 129, 0.1); }
        .history-item.submitted:hover { background-color: #d1fae5; border-color: #059669; }
        .history-item.not-submitted { cursor: pointer; opacity: 0.6; background-color: #f9fafb; border-style: dashed; }
        .history-item.not-submitted:hover { opacity: 0.9; background-color: #f3f4f6; }
        .history-item-icon { color: #4b5563; }
    </style>
</head>
<body class="bg-gray-100 font-sans">
    
    <?php include 'resident-sidebar.php'; ?> 

        <div class="lg:ml-72 pt-20 p-4 md:pt-8 md:p-8">
        
            <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
                <div class="flex items-center px-5 py-4">
                    <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                        <i class="fa-solid fa-bars-staggered text-xl"></i>
                    </button>

                    <div class="space-y-1"> 
                        <h1 class="text-sm font-bold text-white tracking-tight">
                            Monthly<span class="text-lgu-accent">Electricity</span>
                        </h1>
                        <p class="text-gray-300 text-s">
                            Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($user_first_name); ?></span>!
                        </p>
                    </div>
                        <div class="flex items-center gap-2 ml-2 sm:gap-3">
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

           <section class="hidden lg:block mb-6 pt-4 lg:mt-0">
                <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                        <div>
                            <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Resident Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Resident <span class="text-[#faae2b]">Dashboard</span>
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

            <?php if (!empty($message) && !$show_success_modal && !$show_submission_limit_modal && !$show_field_required_modal && !$show_correction_success_modal): ?>
                <div id="action-message-container" class="mb-6">
                    <div class="action-message <?php echo htmlspecialchars($message_type === 'success' ? 'bg-green-100 text-green-800 border-green-300' : 'bg-red-100 text-red-800 border-red-300'); ?> p-3 rounded-md border font-medium flex items-center shadow-custom">
                        <i class="fas <?php echo $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle'; ?> mr-2"></i>
                        <span><?php echo htmlspecialchars($message); ?></span>
                    </div>
                </div>
            <?php endif; ?>

            
            
            <div class="dashboard-grid grid grid-cols-1 gap-6 mb-6 lg:grid-cols-3 mt-4">
                
                <div class="lg:col-span-1 lg:sticky lg:top-4 lg:h-fit">
                    <div class="submit-form-container dashboard-card h-fit">
                    
                    
                        <h2 class="text-xl font-semibold text-primary-text mb-4 border-b pb-2">Electricity Bill Submission</h2>
                        
                        <div id="billFormContent">
                            <form action="resident-electricity-dashboard.php" method="POST" class="space-y-5" id="readingForm" enctype="multipart/form-data">
                                
                                <div>
                                    <label for="reading_date" class="block text-sm font-medium text-secondary-text">Bill Date</label>
                                    <input type="date" id="reading_date" name="reading_date" value="<?php echo htmlspecialchars($default_date); ?>" class="mt-1 block w-full rounded-md border border-border-color shadow-sm p-2 focus:border-accent-btn focus:ring focus:ring-accent-btn focus:ring-opacity-50 transition duration-150" required>
                                </div>
                                
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label for="meter_reading" class="block text-sm font-medium text-secondary-text">Meter Reading (kWh)</label>
                                        <input type="number" step="0.01" min="0" placeholder="example: 1250 kWh" id="meter_reading" name="meter_reading" class="mt-1 block w-full rounded-md border border-border-color shadow-sm p-2 focus:border-accent-btn focus:ring focus:ring-accent-btn focus:ring-opacity-50 transition duration-150" required>
                                    </div>

                                    <div>
                                        <label for="bill_amount" class="block text-sm font-medium text-secondary-text">Total Bill (PHP)</label>
                                        <input type="number" step="0.01" min="0" placeholder="example: 2500.00" id="bill_amount" name="bill_amount" class="mt-1 block w-full rounded-md border border-border-color shadow-sm p-2 focus:border-accent-btn focus:ring focus:ring-accent-btn focus:ring-opacity-50 transition duration-150" required>
                                    </div>
                                </div>

                                <div class="space-y-3 pt-2 border-t border-border-color">
                                    <label class="block text-sm font-semibold text-primary-text">Proof of Electricity Billing</label>
                                    
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                            <div class="space-y-2">
                                                <label class="block text-xs font-medium text-secondary-text mb-1">Bill Front Side (Required)</label>
                                                
                                                <input type="file" id="bill_photo_1" name="bill_photo_1" accept="image/png, image/jpeg" class="hidden" onchange="handlePreview(this, 'preview-container-1', 'img-1')">
                                                <label for="bill_photo_1" class="custom-file-upload" id="label-1">
                                                    <span class="text-sm text-secondary-text">Choose File</span>
                                                    <span class="text-accent-btn text-lg"><i class="fas fa-upload"></i></span>
                                                </label>

                                                <div id="preview-container-1" class="hidden relative border rounded-lg p-2 bg-gray-50">
                                                    <img id="img-1" src="#" class="h-32 w-full object-cover rounded mb-2">
                                                    <div class="flex justify-between items-center">
                                                        <button type="button" onclick="document.getElementById('bill_photo_1').click()" class="text-xs text-accent-btn hover:underline">Change File</button>
                                                        <button type="button" onclick="viewLargeImage('img-1')" class="text-xs bg-gray-200 px-2 py-1 rounded hover:bg-gray-300">View Full</button>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="space-y-2">
                                                <label class="block text-xs font-medium text-secondary-text mb-1">Bill Back / Details (Required)</label>
                                                
                                                <input type="file" id="bill_photo_2" name="bill_photo_2" accept="image/png, image/jpeg" class="hidden" onchange="handlePreview(this, 'preview-container-2', 'img-2')">
                                                <label for="bill_photo_2" class="custom-file-upload" id="label-2">
                                                    <span class="text-sm text-secondary-text">Choose File</span>
                                                    <span class="text-accent-btn text-lg"><i class="fas fa-upload"></i></span>
                                                </label>

                                                <div id="preview-container-2" class="hidden relative border rounded-lg p-2 bg-gray-50">
                                                    <img id="img-2" src="#" class="h-32 w-full object-cover rounded mb-2">
                                                    <div class="flex justify-between items-center">
                                                        <button type="button" onclick="document.getElementById('bill_photo_2').click()" class="text-xs text-accent-btn hover:underline">Change File</button>
                                                        <button type="button" onclick="viewLargeImage('img-2')" class="text-xs bg-gray-200 px-2 py-1 rounded hover:bg-gray-300">View Full</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                            <p class="text-xs text-gray-500 pt-1">Formats: JPG, PNG. Max 5MB per file.</p>
                                </div>

                                <div class="flex items-start pt-2 border-t border-border-color">
                                    <input type="checkbox" id="agreement" name="agreement" class="mt-1 h-4 w-4 rounded border-gray-300 text-accent-btn focus:ring-accent-btn" required>
                                    <label for="agreement" class="ml-2 text-sm text-secondary-text">
                                        By checking this I agree to the 
                                        <a href="#" id="view-terms-link-bottom" class="text-blue-600 hover:text-blue-700 underline font-medium" onclick="showTermsModal(event);">Terms & Privacy Policy</a> 
                                        of Conservation Action for Conservation Barangay Capri.
                                    </label>
                                </div>
                                <input type="hidden" name="submit_reading" id="submit_reading_flag" value="">


                                <button type="button" id="submitBtn" class="w-full py-2.5 px-4 rounded-md bg-accent-btn text-white font-semibold hover:bg-accent-hover transition-colors duration-200 shadow-md">
                                    Submit My Reading
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="comparison-container lg:col-span-2 space-y-6">
                    <div class="dashboard-card">
                        <h2 class="text-xl font-semibold text-primary-text mb-4 border-b pb-2">
                            Latest Usage Comparison
                        </h2>
                        
                        <?php if (!$comparison['has_data'] || (is_array($current_data) && !is_array($previous_data))): ?>
                            <div class="p-8 text-center text-secondary-text bg-gray-50 rounded-lg border border-dashed border-border-color">
                                <div class="text-4xl text-gray-400 mb-3 font-semibold">!</div>
                                <p class="font-medium">
                                    <?php echo !$comparison['has_data'] ? 'No Submissions Yet' : 'Only One Reading'; ?>
                                </p>
                                <p class="text-sm mt-1">Submit two bills to unlock the month-over-month comparison.</p>
                            </div>
                        <?php else: ?>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-center">
                                
                                <div class="p-4 rounded-lg bg-gray-50 border border-border-color">
                                    <p class="text-xs font-medium uppercase text-secondary-text">Current Bill (<?php echo htmlspecialchars(date('M Y', strtotime($current_data['reading_date']))); ?>)</p>
                                    <p class="text-2xl font-bold text-primary-text my-1"><?php echo htmlspecialchars(number_format($current_data['meter_reading'], 2)); ?> kWh</p>
                                    <p class="text-lg font-semibold text-secondary-text"><?php echo format_currency($current_data['bill_amount']); ?></p>
                                </div>
                                
                                <div class="p-4 rounded-lg bg-gray-50 border border-border-color">
                                    <p class="text-xs font-medium uppercase text-secondary-text">Previous Bill (<?php echo htmlspecialchars(date('M Y', strtotime($previous_data['reading_date']))); ?>)</p>
                                    <p class="text-2xl font-bold text-primary-text my-1"><?php echo htmlspecialchars(number_format($previous_data['meter_reading'], 2)); ?> kWh</p>
                                    <p class="text-lg font-semibold text-secondary-text"><?php echo format_currency($previous_data['bill_amount']); ?></p>
                                </div>
                                
                                <div class="p-4 rounded-lg bg-white border border-accent-btn text-left shadow-custom">
                                    <p class="text-sm font-semibold text-primary-text mb-2 border-b pb-1">Consumption Change</p>
                                    <?php $usage_trend = get_trend_info($comparison['usage_diff'], 'usage'); ?>
                                    <p class="text-xl font-bold <?php echo $usage_trend['color']; ?>">
                                        <i class="fas <?php echo $usage_trend['icon']; ?> mr-2 text-lg"></i>
                                        <?php 
                                            echo htmlspecialchars(number_format(abs($comparison['usage_diff']), 2)); 
                                        ?> kWh
                                    </p>
                                    
                                    <p class="text-sm font-semibold text-primary-text mb-2 mt-4 border-b pb-1">Bill Amount Change</p>
                                    <?php $bill_trend = get_trend_info($comparison['bill_diff'], 'bill'); ?>
                                    <p class="text-xl font-bold <?php echo $bill_trend['color']; ?>">
                                        <i class="fas <?php echo $bill_trend['icon']; ?> mr-2 text-lg"></i>
                                        <?php 
                                            echo format_currency($comparison['bill_diff']); 
                                        ?>
                                    </p>
                                </div>
                            </div>
                            
                            <div class="mt-6 p-4 rounded-lg border-l-4 border-accent-btn bg-gray-50 border-t border-b border-r border-border-color">
                                <h3 class="font-semibold text-primary-text mb-1">Summary:</h3>
                                <p class="text-sm text-secondary-text">
                                    Your electricity consumption has <?php echo strtolower($comparison['usage_trend']); ?> by <?php 
                                        echo htmlspecialchars(number_format(abs($comparison['usage_diff']), 2)); 
                                    ?> kWh. 
                                    Your total bill amount has <?php echo strtolower($comparison['bill_trend']); ?> by <?php 
                                        echo format_currency($comparison['bill_diff']); 
                                    ?> compared to the last submission.
                                </p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="dashboard-card">
                        <div class="flex justify-between items-center mb-4 border-b pb-2">
                            <h2 class="text-xl font-semibold text-primary-text">
                            Electricity Records (<?php echo htmlspecialchars($display_year); ?>)
                            </h2>
                            <form method="GET" action="resident-electricity-dashboard.php" class="flex items-center space-x-2">
                                <label for="history_year" class="text-sm text-secondary-text font-medium">View Year:</label>
                                <select name="history_year" id="history_year" onchange="this.form.submit()" class="p-1 rounded-md border border-border-color shadow-sm text-sm focus:border-accent-btn focus:ring focus:ring-accent-btn focus:ring-opacity-50">
                                    <?php foreach ($available_years as $year): ?>
                                        <option value="<?php echo htmlspecialchars($year); ?>" <?php echo ($year == $display_year) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($year); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                        
                        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-3">
                            <?php 
                                $months = [
                                    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 
                                    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 
                                    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
                                ];
                                
                                foreach ($months as $month_num => $month_name):
                                    $month_key_check = $display_year . '-' . str_pad($month_num, 2, '0', STR_PAD_LEFT);
                                    $is_submitted = isset($submissions_by_month[$month_key_check]);
                                    $submission = $is_submitted ? $submissions_by_month[$month_key_check] : null;

                                    $data_json = '';
                                    $onclick_handler = '';
                                    $item_class = 'not-submitted';
                                    
                                    if ($is_submitted) {
                                        $data_json = json_encode([
                                            'id' => $submission['reading_id'],
                                            'month' => date('F Y', strtotime($submission['reading_date'])),
                                            'kwh_raw' => (float)$submission['meter_reading'], // NEW: Raw value
                                            'bill_raw' => (float)$submission['bill_amount'], // NEW: Raw value
                                            'date_raw' => $submission['reading_date'], // NEW: Raw value
                                            'kwh' => number_format($submission['meter_reading'], 2) . ' kWh',
                                            'bill' => format_currency($submission['bill_amount']),
                                            'date_read' => date('M j, Y', strtotime($submission['reading_date'])),
                                            'date_submitted' => date('M j, Y h:i A', strtotime($submission['created_at'])),
                                            'file1' => $submission['bill_file_path_1'],
                                            'file2' => $submission['bill_file_path_2'],
                                            'correction_status' => $submission['correction_status'], // 'original' or 'corrected'
                                            'pending_request' => $submission['pending_request_status'],
                                            'notes_etc' => $submission['notes_etc'] ?? 'N/A',
                                            'staff_name' => (!empty($submission['staff_full_name'])) ? $submission['staff_full_name'] : 'N/A'
                                            
                                        ]);
                                        $onclick_handler = 'onclick="showRecordDetailModal(this)"';
                                        $item_class = 'submitted';
                                    } else {
                                        $onclick_handler = 'onclick="showNoDataModal(\'' . htmlspecialchars($month_name . ' ' . $display_year, ENT_QUOTES, 'UTF-8') . '\')"';
                                    }
                            ?>
                                <div 
                                    class="history-item <?php echo $item_class; ?>" 
                                    <?php echo $is_submitted ? "data-record='" . htmlspecialchars($data_json, ENT_QUOTES, 'UTF-8') . "'" : ''; ?>
                                    <?php echo $onclick_handler; ?>
                                >
                                    <i class="fas fa-file-invoice <?php echo $is_submitted ? 'text-accent-btn' : 'text-gray-400'; ?> text-2xl mb-2"></i>
                                    <span class="font-semibold text-primary-text">
                                        <?php echo $month_name; ?>
                                    </span>
                                    <?php if ($is_submitted): ?>
                                        <?php if ($submission['correction_status'] == 'corrected'): ?>
                                            <span class="text-xs text-blue-600 mt-1 font-semibold">
                                                <i class="fas fa-check-double"></i> Corrected
                                            </span>
                                        <?php elseif ($submission['pending_request_status'] == 'pending'): ?>
                                            <span class="text-xs text-yellow-600 mt-1 font-semibold">
                                                <i class="fas fa-hourglass-half"></i> Pending Review
                                            </span>
                                        <?php else: ?>
                                            <span class="text-xs mt-1 opacity-0 h-4 block">&nbsp;</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-400 mt-1">
                                            No Bill
                                        </span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                
            </div>
        </div>
    
    
    <div id="recordDetailModal" class="modal">
        <div class="formal-modal-content">
            <button id="closeRecordDetailModalBtn" class="absolute top-3 right-4 text-gray-400 hover:text-gray-600 text-2xl" onclick="closeRecordDetailModal()">&times;</button>
            <h2 class="text-xl font-bold text-primary-text mb-4 border-b pb-2" id="modalTitle">Bill Submission Details</h2>
            
            <div id="print-area">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="space-y-4">
                        <div class="p-4 bg-gray-50 rounded-lg border border-border-color">
                            <h3 class="font-semibold text-lg text-primary-text mb-2" id="billMonthDisplay">Bill for: Loading...</h3>
                            
                            <div class="text-sm space-y-2">
                                <p><strong><i class="fas fa-calendar-alt text-accent-btn mr-2"></i> Reading Date:</strong> <span id="readingDateDisplay"></span></p>
                                <p><strong><i class="fas fa-tachometer-alt text-accent-btn mr-2"></i> Meter Reading:</strong> <span id="kwhDisplay" class="font-mono font-bold"></span></p>
                                <p><strong><i class="fas fa-money-bill-wave text-accent-btn mr-2"></i> Total Bill Amount:</strong> <span id="billAmountDisplay" class="font-mono font-bold"></span></p>
                                <p><strong><i class="fas fa-upload text-accent-btn mr-2"></i> Submitted On:</strong> <span id="submittedDateDisplay"></span></p>
                                <p><strong><i class="fas fa-user-shield text-accent-btn mr-2"></i> Staff Census:</strong> <span id="staffDisplay">N/A</span></p>
<p><strong><i class="fas fa-sticky-note text-accent-btn mr-2"></i> Notes:</strong> <span id="notesDisplay"></span></p>
                                <p id="correctionStatusDisplay" class="font-semibold"></p>
                            </div>
                        </div>

                        <div class="p-4 bg-yellow-50 text-yellow-800 rounded-lg border border-yellow-200 text-sm">
                            <p class="font-medium flex items-start"><i class="fas fa-lightbulb text-lg mr-2 mt-1"></i> Note: Full consumption data (kWh difference) can be viewed in the main comparison section.</p>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <h3 class="font-semibold text-primary-text">Uploaded Bill Proofs</h3>
                        
                        <div class="border border-border-color rounded-lg overflow-hidden">
                            <p class="text-xs font-medium bg-gray-100 p-2 border-b">Bill Front Side</p>
                            <a id="file1Link" target="_blank" class="block w-full h-40 flex items-center justify-center bg-white hover:bg-gray-50 transition-colors">
                                <img id="file1Image" src="" alt="Bill Front" class="max-h-full max-w-full object-contain p-2">
                                <i id="file1Icon" class="fas fa-file-pdf text-6xl text-red-500 hidden"></i>
                            </a>
                        </div>

                        <div class="border border-border-color rounded-lg overflow-hidden">
                            <p class="text-xs font-medium bg-gray-100 p-2 border-b">Bill Back / Details</p>
                            <a id="file2Link" target="_blank" class="block w-full h-40 flex items-center justify-center bg-white hover:bg-gray-50 transition-colors">
                                <img id="file2Image" src="" alt="Bill Back" class="max-h-full max-w-full object-contain p-2">
                                <i id="file2Icon" class="fas fa-file-pdf text-6xl text-red-500 hidden"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex justify-end space-x-3 mt-6 border-t pt-4">
                <button type="button" id="reportErrorBtn" class="px-5 py-2 rounded-md bg-yellow-500 text-white font-semibold hover:bg-yellow-600 transition-colors shadow-md">
                    <i class="fas fa-exclamation-triangle mr-2"></i> Report Error
                </button>
                <button type="button" id="printRecordBtn" class="px-5 py-2 rounded-md bg-blue-600 text-white font-semibold hover:bg-blue-700 transition-colors shadow-md">
                    <i class="fas fa-print mr-2"></i> Print Record
                </button>
            </div>
        </div>
    </div>
    
    <div id="correctionRequestModal" class="modal">
        <div class="formal-modal-content">
            <button class="absolute top-3 right-4 text-gray-400 hover:text-gray-600 text-2xl" onclick="closeCorrectionModal()">&times;</button>
            <h2 class="text-xl font-bold text-primary-text mb-4 border-b pb-2">Request Correction for <span id="correctionModalTitleMonth"></span></h2>
            
            <form action="resident-electricity-dashboard.php" method="POST" enctype="multipart/form-data" class="space-y-4" id="correctionForm">
                <input type="hidden" name="correction_reading_id" id="correction_reading_id" value="">
                
                <div>
                    <label for="correction_reason" class="block text-sm font-medium text-secondary-text">Reason for Correction (Required)</label>
                    <textarea id="correction_reason" name="correction_reason" rows="3" class="mt-1 block w-full rounded-md border border-border-color shadow-sm p-2 focus:border-accent-btn focus:ring focus:ring-accent-btn focus:ring-opacity-50" placeholder="e.g., I entered the wrong kWh value. It should be 250, not 205." required></textarea>
                </div>
                
                <p class="text-sm font-semibold text-primary-text pt-2 border-t">Enter New Values (Optional)</p>
                <p class="text-xs text-gray-500 -mt-3">Only fill in the fields you need to change. Leave blank to keep the original value.</p>
                
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="correction_reading_date" class="block text-sm font-medium text-secondary-text">New Bill Date</label>
                        <input type="date" id="correction_reading_date" name="correction_reading_date" class="mt-1 block w-full rounded-md border border-border-color shadow-sm p-2 focus:border-accent-btn focus:ring focus:ring-accent-btn focus:ring-opacity-50 transition duration-150">
                    </div>
                    <div>
                        <label for="correction_kwh" class="block text-sm font-medium text-secondary-text">New kWh</label>
                        <input type="number" step="0.01" min="0" placeholder="New kWh" id="correction_kwh" name="correction_kwh" class="mt-1 block w-full rounded-md border border-border-color shadow-sm p-2 focus:border-accent-btn focus:ring focus:ring-accent-btn focus:ring-opacity-50 transition duration-150">
                    </div>
                    <div>
                        <label for="correction_bill_amount" class="block text-sm font-medium text-secondary-text">New Bill (PHP)</label>
                        <input type="number" step="0.01" min="0" placeholder="New Amount" id="correction_bill_amount" name="correction_bill_amount" class="mt-1 block w-full rounded-md border border-border-color shadow-sm p-2 focus:border-accent-btn focus:ring focus:ring-accent-btn focus:ring-opacity-50 transition duration-150">
                    </div>
                </div>

                <p class="text-sm font-semibold text-primary-text pt-2 border-t">Upload New Bill Proofs (Optional)</p>
                
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="new_bill_file_path_1" class="block text-xs font-medium text-secondary-text mb-1">New Bill Front</label>
                        <input type="file" id="new_bill_file_path_1" name="new_bill_file_path_1" accept="image/png, image/jpeg, application/pdf" class="hidden">
                        <label for="new_bill_file_path_1" class="custom-file-upload" id="file-upload-label-corr-1">
                            <span class="file-status-text text-sm text-secondary-text" id="file-status-corr-1">Choose File</span>
                            <span class="text-accent-btn text-lg" id="file-icon-corr-1"><i class="fas fa-upload"></i></span>
                        </label>
                    </div>
                    <div>
                        <label for="new_bill_file_path_2" class="block text-xs font-medium text-secondary-text mb-1">New Bill Back</label>
                        <input type="file" id="new_bill_file_path_2" name="new_bill_file_path_2" accept="image/png, image/jpeg, application/pdf" class="hidden">
                        <label for="new_bill_file_path_2" class="custom-file-upload" id="file-upload-label-corr-2">
                            <span class="file-status-text text-sm text-secondary-text" id="file-status-corr-2">Choose File</span>
                            <span class="text-accent-btn text-lg" id="file-icon-corr-2"><i class="fas fa-upload"></i></span>
                        </label>
                    </div>
                </div>
                
                <div class="flex justify-end space-x-3 mt-6 border-t pt-4">
                    <button type="button" class="px-5 py-2 rounded-md bg-gray-200 text-gray-700 font-semibold hover:bg-gray-300 transition-colors" onclick="closeCorrectionModal()">Cancel</button>
                    <button type="submit" name="submit_correction_request" class="px-5 py-2 rounded-md bg-accent-btn text-white font-semibold hover:bg-accent-hover transition-colors shadow-md">
                        <i class="fas fa-paper-plane mr-2"></i> Submit Request
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="noDataModal" class="modal">
        <div class="formal-modal-content">
            <div class="flex flex-col items-center">
                <i class="fas fa-calendar-times text-5xl text-gray-500 mb-4"></i>
                <h3 class="text-xl font-bold text-primary-text mb-2">No Submission Found</h3>
                <p class="text-secondary-text text-center mb-6">
                    There is no electricity bill record submitted for <span id="noDataMonthDisplay" class="font-semibold"></span>.
                </p>
                <button id="noDataModalOkBtn" class="py-2.5 px-6 mt-4 rounded-md bg-accent-btn text-white font-semibold hover:bg-accent-hover transition-colors duration-200 w-full">Close</button>
            </div>
        </div>
    </div>
    
    <div id="honestyModal" class="modal"> 
        <div class="formal-modal-content">
            <h3 class="text-xl font-bold mb-4">Statement of Declaration</h3>
            <p>I confirm that the meter reading and billing amount entered are correct, and that the uploaded files are authentic copies of the MERALCO bill for the stated billing period.</p>
            <div class="mt-4 flex justify-end space-x-3">
                <button id="honestyCancelBtn" class="py-2 px-4 rounded-md border">Cancel</button>
                <button id="honestyConfirmBtn" class="py-2 px-4 rounded-md bg-accent-btn text-white">I Agree & Submit</button>
            </div>
        </div>
    </div>
    
   <div id="termsModal" class="modal">
    <div class="formal-modal-content" style="max-width: 900px; width: 90%; padding: 0;">
        
        <div class="bg-white p-6 rounded-t-lg border-b border-border-color">
            <div class="flex items-center space-x-3">
                <div class="flex-shrink-0">
                    <svg class="h-8 w-8 text-gray-700" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.286zm0 13.036h.008v.008h-.008v-.008z" />
                    </svg>
                </div>
                <h3 class="text-xl font-bold text-primary-text">Terms and Privacy Policy</h3>
            </div>
        </div>
        
        <div class="p-6 max-h-[55vh] overflow-y-auto bg-gray-50 text-secondary-text text-sm space-y-6">
            
            <section class="space-y-3">
                <h4 class="text-md font-bold text-primary-text uppercase border-b border-gray-200 pb-1">Terms of Use</h4>
                <p>The Energy Efficiency and Conservation Management System is designed to support the Local Government Unit and community users in monitoring and improving energy usage. By accessing and using the system, users agree to comply with the rules and conditions outlined in this policy.</p>
                <p>Users are responsible for providing accurate and truthful information during registration and system use. Any misuse of the system, including unauthorized access, data manipulation, or activities that disrupt system operations, is strictly prohibited.</p>
                <p>The system is designed exclusively for legitimate and authorized activities connected to energy tracking and conservation initiatives. Users are prohibited from using the platform for personal benefit or deceptive practices.</p>
                <p>The LGU maintains the authority to modify system functions and policies. By continuing to use the system, users agree to follow any updated terms.</p>
            </section>

            <section class="space-y-3">
                <h4 class="text-md font-bold text-primary-text uppercase border-b border-gray-200 pb-1">Privacy Policy</h4>
                <p>We respect user privacy and are committed to protecting data. The system collects only information necessary for energy monitoring, reporting, and administration, including user details and consumption records.</p>
                <p>All information is used solely for operational functions and program development. The LGU does not sell or share user data; only authorized staff may access sensitive records.</p>
                <p>Protective measures like data encryption and role-based permissions are in place to safeguard information from unauthorized use or loss.</p>
                <p>Users are entitled to view or update their personal details. Concerns may be raised with the LGU system administrator for appropriate handling.</p>
            </section>

            <div class="pt-4 border-t border-gray-200">
                <p class="font-bold text-green-700 text-center">
                    By using this system, you acknowledge and agree to these terms.
                </p>
            </div>
        </div>

        <div class="bg-white p-4 rounded-b-lg border-t border-border-color">
            <button class="w-full py-3 px-6 rounded-md bg-accent-btn text-white font-bold hover:bg-accent-hover transition-colors" onclick="closeTermsModal()">
                I Understand and Close
            </button>
        </div>
    </div>
</div>

    <div id="fieldRequiredModal" class="modal">
        <div class="formal-modal-content">
            <h3 class="text-xl font-bold mb-4 text-red-600">Required Fields Missing</h3>
            <p class="text-secondary-text mb-4">Please fill in the following required items:</p>
            <ul id="missingFieldsList" class="list-disc list-inside space-y-1 ml-4 text-red-700">
                </ul>
            <button class="py-2.5 px-6 mt-4 rounded-md bg-red-500 text-white w-full" onclick="document.getElementById('fieldRequiredModal').style.display='none'">OK</button>
        </div>
    </div>
    
    <div id="submissionLimitModal" class="modal">
        <div class="formal-modal-content">
            <h3 class="text-xl font-bold mb-4">Submission Error</h3>
            <p><?php echo htmlspecialchars($message); ?></p>
            <button class="py-2.5 px-6 mt-4 rounded-md bg-red-500 text-white w-full" onclick="document.getElementById('submissionLimitModal').style.display='none'">OK</button>
        </div>
    </div>
    
    <div id="successModal" class="modal transition-opacity duration-300 ease-in-out">
        <div class="formal-modal-content">
            <h3 class="text-xl font-bold mb-4 text-accent-btn">Submission Successful!</h3>
            <p><?php echo htmlspecialchars($message); ?></p>
            <button id="successModalOkBtn" class="py-2.5 px-6 mt-4 rounded-md bg-accent-btn text-white w-full">OK</button>
        </div>
    </div>

    <div id="correctionSuccessModal" class="modal transition-opacity duration-300 ease-in-out">
        <div class="formal-modal-content">
            <h3 class="text-xl font-bold mb-4 text-accent-btn">Request Submitted!</h3>
            <p><?php echo htmlspecialchars($message); ?></p>
            <button id="correctionSuccessModalOkBtn" class="py-2.5 px-6 mt-4 rounded-md bg-accent-btn text-white w-full">OK</button>
        </div>
    </div>

    <script>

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
        // --- JAVASCRIPT FUNCTIONS ---
        let currentRecordData = {}; // NEW: Store data for the correction modal

        function isImage(filePath) {
            const ext = filePath.split('.').pop().toLowerCase();
            return ['jpg', 'jpeg', 'png'].includes(ext);
        }

        function showTermsModal(event) {
            if (event) event.preventDefault(); 
            document.getElementById('termsModal').style.display = 'flex';
        }
        function closeTermsModal() {
            document.getElementById('termsModal').style.display = 'none';
        }

        // --- MODIFIED: showRecordDetailModal ---
        function showRecordDetailModal(element) {
            currentRecordData = JSON.parse(element.getAttribute('data-record')); // Store globally
            const modal = document.getElementById('recordDetailModal');
            const reportErrorBtn = document.getElementById('reportErrorBtn');
            const correctionStatusDisplay = document.getElementById('correctionStatusDisplay');

            // 1. Populate Details
            document.getElementById('modalTitle').textContent = `Bill Submission Details for ${currentRecordData.month}`;
            document.getElementById('billMonthDisplay').textContent = `Bill for: ${currentRecordData.month}`;
            document.getElementById('readingDateDisplay').textContent = currentRecordData.date_read;
            document.getElementById('kwhDisplay').textContent = currentRecordData.kwh;
            document.getElementById('billAmountDisplay').textContent = currentRecordData.bill;
            document.getElementById('submittedDateDisplay').textContent = currentRecordData.date_submitted;
  document.getElementById('staffDisplay').textContent = currentRecordData.staff_name;

    document.getElementById('notesDisplay').textContent = currentRecordData.notes_etc || 'N/A';
            
            // 2. Handle file/image display
            function setupFileDisplay(file, imgEl, linkEl, iconEl) {
                linkEl.href = file;
                imgEl.src = file;
                if (isImage(file)) {
                    imgEl.style.display = 'block';
                    iconEl.style.display = 'none';
                    imgEl.alt = 'Uploaded Bill Photo';
                } else {
                    imgEl.style.display = 'none';
                    iconEl.style.display = 'block';
                    iconEl.classList.remove('hidden');
                    imgEl.alt = 'Uploaded Document (PDF)';
                }
            }
            setupFileDisplay(currentRecordData.file1, document.getElementById('file1Image'), document.getElementById('file1Link'), document.getElementById('file1Icon'));
            setupFileDisplay(currentRecordData.file2, document.getElementById('file2Image'), document.getElementById('file2Link'), document.getElementById('file2Icon'));

            // 3. Handle Correction Status Display
            if (currentRecordData.correction_status === 'corrected') {
                correctionStatusDisplay.textContent = 'Status: This record has been corrected.';
                correctionStatusDisplay.className = 'font-semibold text-blue-600';
                reportErrorBtn.style.display = 'inline-block'; // Can report error on a corrected item
                reportErrorBtn.disabled = false;
            } else if (currentRecordData.pending_request === 'pending') {
                correctionStatusDisplay.textContent = 'Status: A correction request is pending review.';
                correctionStatusDisplay.className = 'font-semibold text-yellow-600';
                reportErrorBtn.disabled = true;
                reportErrorBtn.style.display = 'inline-block';
            } else {
                correctionStatusDisplay.textContent = '';
                reportErrorBtn.disabled = false;
                reportErrorBtn.style.display = 'inline-block';
            }

            // 4. Show Modal
            modal.style.display = 'flex';
        }

        function closeRecordDetailModal() {
            document.getElementById('recordDetailModal').style.display = 'none';
        }

        // --- NEW: Correction Modal Functions ---
        function showCorrectionModal() {
            const modal = document.getElementById('correctionRequestModal');
            
            // 1. Pre-fill data
            document.getElementById('correctionModalTitleMonth').textContent = currentRecordData.month;
            document.getElementById('correction_reading_id').value = currentRecordData.id;
            
            // 2. Pre-fill editable fields with ORIGINAL data as placeholders
            document.getElementById('correction_reading_date').value = currentRecordData.date_raw;
            document.getElementById('correction_kwh').placeholder = `Original: ${currentRecordData.kwh_raw}`;
            document.getElementById('correction_bill_amount').placeholder = `Original: ${currentRecordData.bill_raw}`;

            // 3. Reset form fields
            document.getElementById('correctionForm').reset();
            // Reset file inputs
            document.getElementById('file-status-corr-1').textContent = 'Choose File';
            document.getElementById('file-icon-corr-1').innerHTML = '<i class="fas fa-upload"></i>';
            document.getElementById('file-status-corr-2').textContent = 'Choose File';
            document.getElementById('file-icon-corr-2').innerHTML = '<i class="fas fa-upload"></i>';
            
            // 4. Show modal
            closeRecordDetailModal(); // Close the details modal
            modal.style.display = 'flex';
        }

        function closeCorrectionModal() {
            document.getElementById('correctionRequestModal').style.display = 'none';
        }
        
        // Function to handle 'No Content' clicks
        function showNoDataModal(month) {
            const modal = document.getElementById('noDataModal');
            document.getElementById('noDataMonthDisplay').textContent = month;
            modal.style.display = 'flex';
            document.getElementById('noDataModalOkBtn').onclick = () => modal.style.display = 'none';
            modal.onclick = (event) => { if (event.target === modal) modal.style.display = 'none'; };
        }


        document.addEventListener('DOMContentLoaded', function() {
            
            // --- File Input Handlers ---
            function setupFileInput(inputId, statusId, iconId) {
                const input = document.getElementById(inputId);
                const status = document.getElementById(statusId);
                const icon = document.getElementById(iconId);
                if (input) {
                    input.addEventListener('change', function() {
                        if (input.files.length > 0) {
                            status.textContent = input.files[0].name;
                            icon.innerHTML = '<i class="fas fa-check-circle"></i>';
                            icon.classList.remove('text-accent-btn');
                            icon.classList.add('text-blue-600');
                        } else {
                            status.textContent = 'Choose File';
                            icon.innerHTML = '<i class="fas fa-upload"></i>';
                            icon.classList.remove('text-blue-600');
                            icon.classList.add('text-accent-btn');
                        }
                    });
                }
            }
            // Original form
            setupFileInput('bill_photo_1', 'file-status-1', 'file-icon-1');
            setupFileInput('bill_photo_2', 'file-status-2', 'file-icon-2');
            // Correction form
            setupFileInput('new_bill_file_path_1', 'file-status-corr-1', 'file-icon-corr-1');
            setupFileInput('new_bill_file_path_2', 'file-status-corr-2', 'file-icon-corr-2');


            // --- Form Submission Logic (Pre-check and Honesty Modal) ---
            const form = document.getElementById('readingForm');
            const submitBtn = document.getElementById('submitBtn');
            const honestyModal = document.getElementById('honestyModal');
            const honestyConfirmBtn = document.getElementById('honestyConfirmBtn');
            const honestyCancelBtn = document.getElementById('honestyCancelBtn');
            const agreementCheckbox = document.getElementById('agreement');
            const submitFlag = document.getElementById('submit_reading_flag');
            const fieldRequiredModal = document.getElementById('fieldRequiredModal');

            if (submitBtn) {
                submitBtn.addEventListener('click', function(e) {
                    e.preventDefault();

                    const meterReading = document.getElementById('meter_reading').value;
                    const billAmount = document.getElementById('bill_amount').value;
                    const readingDate = document.getElementById('reading_date').value;
                    const file1 = document.getElementById('bill_photo_1').files.length;
                    const file2 = document.getElementById('bill_photo_2').files.length;

                    const missingFieldsList = document.getElementById('missingFieldsList');
                    let missingItems = [];
                    
                    if (!meterReading) missingItems.push('Meter Reading (kWh)');
                    if (!billAmount) missingItems.push('Total Bill Amount (PHP)');
                    if (!readingDate) missingItems.push('Bill Date');
                    if (!file1) missingItems.push('MERALCO Bill Proof: Bill Front Side');
                    if (!file2) missingItems.push('MERALCO Bill Proof: Bill Back / Details');
                    if (!agreementCheckbox.checked) missingItems.push('Agreement Checkbox (Terms & Privacy Policy)');

                    if (missingItems.length > 0) {
                        missingFieldsList.innerHTML = '';
                        missingItems.forEach(item => {
                            const li = document.createElement('li');
                            li.textContent = item;
                            missingFieldsList.appendChild(li);
                        });
                        fieldRequiredModal.style.display = 'flex';
                        return;
                    }
                    
                    honestyModal.style.display = 'flex';
                });
            }

            if (honestyCancelBtn) honestyCancelBtn.addEventListener('click', () => honestyModal.style.display = 'none');
            if (honestyConfirmBtn) {
                honestyConfirmBtn.addEventListener('click', function() {
                    honestyModal.style.display = 'none';
                    submitFlag.value = '1';
                    form.submit();
                });
            }
        
            // NEW: Add listener for Report Error button
            const reportErrorBtn = document.getElementById('reportErrorBtn');
            if (reportErrorBtn) {
                reportErrorBtn.addEventListener('click', showCorrectionModal);
            }


            // --- Success Modal Logic (Clean Refresh) ---
            const successModal = document.getElementById('successModal');
            const okBtn = document.getElementById('successModalOkBtn');
            const showSuccessModal = <?php echo json_encode($show_success_modal); ?>;
            const messageContainer = document.getElementById('action-message-container');
            
            if (showSuccessModal) {
                successModal.style.display = 'flex';
                if (messageContainer) messageContainer.style.display = 'none';
                okBtn.addEventListener('click', () => window.location.href = window.location.pathname); 
                successModal.addEventListener('click', (e) => { if (e.target === successModal) window.location.href = window.location.pathname; });
            }

            // NEW: Correction Success Modal
            const correctionSuccessModal = document.getElementById('correctionSuccessModal');
            const corrOkBtn = document.getElementById('correctionSuccessModalOkBtn');
            const showCorrectionSuccessModal = <?php echo json_encode($show_correction_success_modal); ?>;
            
            if (showCorrectionSuccessModal) {
                correctionSuccessModal.style.display = 'flex';
                if (messageContainer) messageContainer.style.display = 'none';
                corrOkBtn.addEventListener('click', () => window.location.href = window.location.pathname);
                correctionSuccessModal.addEventListener('click', (e) => { if (e.target === correctionSuccessModal) window.location.href = window.location.pathname; });
            }

            // --- Submission Limit Modal ---
            const submissionLimitModal = document.getElementById('submissionLimitModal');
            const showSubmissionLimitModal = <?php echo json_encode($show_submission_limit_modal); ?>;
            if (showSubmissionLimitModal) {
                submissionLimitModal.style.display = 'flex';
            }


            // --- Print Button Logic ---
            const printRecordBtn = document.getElementById('printRecordBtn');
            if (printRecordBtn) {
                printRecordBtn.addEventListener('click', function() {
                    const printContents = document.getElementById('print-area').innerHTML;
                    const originalContents = document.body.innerHTML;
                    document.body.innerHTML = printContents;
                    document.body.style.backgroundColor = 'white';
                    window.print();
                    document.body.innerHTML = originalContents;
                    document.body.style.backgroundColor = '';
                    window.location.reload(); 
                });
            }
            
            // --- Sidebar JS (Assuming it's in user-sidebar.php) ---
            // Removed conflicting JS
        });
        function handlePreview(input, containerId, imgId) {
    const container = document.getElementById(containerId);
    const img = document.getElementById(imgId);
    const label = input.nextElementSibling; // The "Choose File" label

    if (input.files && input.files[0]) {
        const reader = new FileReader();

        reader.onload = function(e) {
            img.src = e.target.result;
            container.classList.remove('hidden');
            label.classList.add('hidden'); // Hide the big "Choose File" button
        }

        reader.readAsDataURL(input.files[0]);
    }
}

// Function to view the image full screen in a new tab
function viewLargeImage(imgId) {
    const imgSrc = document.getElementById(imgId).src;
    const newTab = window.open();
    newTab.document.body.innerHTML = `<img src="${imgSrc}" style="max-width:100%; height:auto; display:block; margin:auto;">`;
}

function openModal(date, kwh, bill, note, path1, path2) {
    // Set text values
    document.getElementById('modalDate').innerText = date;
    document.getElementById('modalKwh').innerText = kwh + ' kWh';
    document.getElementById('modalBill').innerText = '₱' + parseFloat(bill).toLocaleString(undefined, {minimumFractionDigits: 2});
    document.getElementById('modalNotes').innerText = note || 'No additional notes provided.';

    // Handle Bill Image 1 (Front)
    const img1 = document.getElementById('modalImg1');
    if (path1 && path1 !== "") {
        img1.src = path1;
        img1.parentElement.style.display = 'block';
    } else {
        img1.parentElement.style.display = 'none';
    }

    // Handle Bill Image 2 (Back)
    const img2 = document.getElementById('modalImg2');
    if (path2 && path2 !== "") {
        img2.src = path2;
        img2.parentElement.style.display = 'block';
    } else {
        img2.parentElement.style.display = 'none';
    }

    // Show the modal
    document.getElementById('readingModal').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('readingModal').classList.add('hidden');
}
    </script>
</body>
</html>