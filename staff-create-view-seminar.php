<?php
session_start();
include 'db.php';

// --- PHPMailer Integration ---
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';
// --- End PHPMailer Integration ---

// Set timezone to Manila for the default date
date_default_timezone_set('Asia/Manila');

// Check if a user is logged in and is an staff
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
    echo "<script>window.location.href='login.php';</script>";
    exit();
}

$message = '';
$error = false;
$edit_seminar = null; // Variable to hold data of the seminar being edited

// Simulated data for high-consumption areas (Area 0 is "All Areas")
$high_consumption_areas = [
    0 => "All Areas",
    1 => "Area 1", 2 => "Area 2", 3 => "Area 3",
    4 => "Area 4", 5 => "Area 5", 6 => "Area 6",
];

// Available locations for the select input
$available_locations = [
    'Multi-Purpose Hall',
    'Covered Court',
    'Other'
];

// DEFINE 10 PLACEHOLDER IMAGES (UPDATED to 1.jpg - 10.jpg)
$available_images = [
    'assets/seminar_img/1.jpg',
    'assets/seminar_img/2.jpg',
    'assets/seminar_img/3.jpg',
    'assets/seminar_img/4.jpg',
    'assets/seminar_img/5.jpg',
    'assets/seminar_img/6.jpg',
    'assets/seminar_img/7.jpg',
    'assets/seminar_img/8.jpg',
    'assets/seminar_img/9.jpg',
    'assets/seminar_img/10.jpg',
];

// Default profile image path for users without one
$DEFAULT_PROFILE_IMG = 'noprofile.jpg';


// --- ATTENDANCE HELPER FUNCTION (NOW USING THE 'attendance' TABLE) ---

/**
 * Fetches the list of attended participants for a specific seminar.
 */
function getAttendeesList($conn, $seminar_id, $default_img_path) {
    // 1. Get the seminar title based on the seminar_id
    $seminar_title = null;
    if ($seminar_id != '0') {
        $stmt_title = $conn->prepare("SELECT seminar_title FROM seminars WHERE seminar_id = ?");
        $stmt_title->bind_param("i", $seminar_id);
        $stmt_title->execute();
        $result_title = $stmt_title->get_result();
        if ($row_title = $result_title->fetch_assoc()) {
            $seminar_title = $row_title['seminar_title'];
        }
        $stmt_title->close();
    }
    
    if (!$seminar_title) {
        return ['success' => true, 'attendees' => []];
    }

    // 2. Fetch attendees from the 'attendance' table
    $attendees = [];
    $sql = "
        SELECT 
            u.first_name, 
            u.last_name,
            u.profile_picture_attachment, 
            a.area,  
            a.timestamp 
        FROM attendance a
        JOIN users u ON a.user_id = u.user_id
        WHERE a.event_name = ?
        ORDER BY a.timestamp DESC
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $seminar_title);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        // Format the time for display
$time_dt = new DateTime($row['timestamp'], new DateTimeZone('UTC')); 
        
        // 2. FORCE the conversion of the object to the Asia/Manila timezone (NEW LINE).
        $time_dt->setTimezone(new DateTimeZone('Asia/Manila')); 
        
        // 3. Format the converted time.
        $row['formatted_time'] = $time_dt->format('M d, Y h:i:s A');
        
        // Capitalize first letter of names
        $row['first_name'] = ucwords(strtolower($row['first_name']));
        $row['last_name'] = ucwords(strtolower($row['last_name']));
        
        // Apply default image if profile_picture_attachment is null/empty
        $row['profile_picture_path'] = $row['profile_picture_attachment'] 
            ? 'uploads/' . $row['profile_picture_attachment'] 
            : $default_img_path;

        $attendees[] = $row;
    }
    
    $stmt->close();
    return ['success' => true, 'attendees' => $attendees];
}

/**
 * Exports the attendees list to a CSV file.
 */
function export_attendance_csv($conn, $seminar_id) {
    $seminar_title = null;
    if ($seminar_id != '0') {
        $stmt_title = $conn->prepare("SELECT seminar_title FROM seminars WHERE seminar_id = ?");
        $stmt_title->bind_param("i", $seminar_id);
        $stmt_title->execute();
        $result_title = $stmt_title->get_result();
        if ($row_title = $result_title->fetch_assoc()) {
            $seminar_title = $row_title['seminar_title'];
        }
        $stmt_title->close();
    }
    
    if (!$seminar_title) {
        return false;
    }

    $sql = "
        SELECT 
            u.user_id,
            u.first_name, 
            u.last_name,
            a.area,
            a.timestamp
        FROM attendance a
        JOIN users u ON a.user_id = u.user_id
        WHERE a.event_name = ?
        ORDER BY a.timestamp ASC
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $seminar_title);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $filename = 'attendance_' . preg_replace('/[^a-z0-9]+/i', '_', strtolower($seminar_title)) . '_' . date('Ymd_His') . '.csv';
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        
        // CSV Headers
        fputcsv($output, ['User ID', 'First Name', 'Last Name', 'Area', 'Time Logged']);
        
        // CSV Data
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [
                $row['user_id'],
                ucwords(strtolower($row['first_name'])),
                ucwords(strtolower($row['last_name'])),
                $row['area'],
                $row['timestamp']
            ]);
        }
        
        fclose($output);
        $stmt->close();
        return true;
    }
    
    $stmt->close();
    return false;
}

// --- AJAX ATTENDEE LIST ENDPOINT (for initial load/refresh) ---
if (isset($_POST['ajax_fetch_attendees']) && isset($_POST['seminar_id'])) {
    if (!isset($conn) || $conn->connect_error) {
        include 'db.php'; 
    }
    global $DEFAULT_PROFILE_IMG;
    echo json_encode(getAttendeesList($conn, htmlspecialchars($_POST['seminar_id']), $DEFAULT_PROFILE_IMG));
    $conn->close();
    exit();
}
// --- END: AJAX ATTENDEE LIST ENDPOINT ---

// --- EXPORT CSV ENDPOINT ---
if (isset($_GET['action']) && $_GET['action'] === 'export_csv' && isset($_GET['seminar_id'])) {
    if (!isset($conn) || $conn->connect_error) {
        include 'db.php'; 
    }
    $seminar_id = htmlspecialchars($_GET['seminar_id']);
    if (export_attendance_csv($conn, $seminar_id)) {
        // Output already sent via headers and fputcsv
        exit();
    } else {
        // Fallback for error/no data
        header('Content-Type: text/plain');
        echo "Error: Could not export attendance data or no seminar found.";
        exit();
    }
}
// --- END: EXPORT CSV ENDPOINT ---


// --- 1. HANDLE SEMINAR CREATION (MODIFIED WITH EMAIL NOTIFICATION) ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['create_seminar'])) {
    if (!isset($conn) || $conn->connect_error) {
        include 'db.php'; 
    }
    
    $seminar_title = htmlspecialchars($_POST['seminar_title']);
    $seminar_date = htmlspecialchars($_POST['seminar_date']);
    $start_time = htmlspecialchars($_POST['start_time']);
    $end_time = htmlspecialchars($_POST['end_time']);
    $description = htmlspecialchars($_POST['description']);
    $location = htmlspecialchars($_POST['location']);
    $other_location = isset($_POST['other_location']) ? htmlspecialchars($_POST['other_location']) : null;
    $target_area = htmlspecialchars($_POST['target_area']);
    
    $attachments_path = null;
    $final_location = ($location === 'Other' && !empty($other_location)) ? $other_location : $location;

    // Handle Image Selection
    $seminar_image_url = $available_images[0]; // Default fallback
    $is_custom_upload_pending = (isset($_POST['seminar_image_url']) && $_POST['seminar_image_url'] === 'CUSTOM_UPLOAD_PENDING');
    $is_custom_banner_upload = isset($_FILES['seminar_banner']) && $_FILES['seminar_banner']['error'] === UPLOAD_ERR_OK;


    if (isset($_POST['seminar_image_url']) && $_POST['seminar_image_url'] !== 'CUSTOM_UPLOAD_PENDING' && !$is_custom_banner_upload) {
        // Selected a default image from modal
        $seminar_image_url = htmlspecialchars($_POST['seminar_image_url']);
    } else if ($is_custom_upload_pending && $is_custom_banner_upload) {
        // Selected custom upload AND provided a file
        $upload_dir = 'uploads/seminar_banners/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        $file_info = pathinfo($_FILES['seminar_banner']['name']);
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        $file_extension = strtolower($file_info['extension']);
        
        if (in_array($file_extension, $allowed_extensions)) {
            $safe_filename = time() . '-' . uniqid() . '.' . $file_extension;
            $target_file = $upload_dir . $safe_filename;
            
            if (move_uploaded_file($_FILES['seminar_banner']['tmp_name'], $target_file)) {
                $seminar_image_url = $target_file;
            } else {
                $message = "Warning: Custom banner image failed to upload. Using default image.";
                $error = true;
            }
        } else {
            $message = "Warning: Invalid custom banner image file type. Using default image.";
            $error = true;
        }
    }
    // Else: If 'CUSTOM_UPLOAD_PENDING' but no file, or no selection, $seminar_image_url remains the default fallback.
    
    // Handle Attachment Upload
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/seminar_attachments/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        $file_info = pathinfo($_FILES['attachment']['name']);
        $safe_filename = time() . '-' . uniqid() . '.' . strtolower($file_info['extension']);
        $target_file = $upload_dir . $safe_filename;

        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $target_file)) {
            $attachments_path = $target_file;
        }
    }

    $sql = "INSERT INTO seminars (seminar_title, seminar_date, start_time, end_time, description, location, target_area, attachments_path, seminar_image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssssssiss", $seminar_title, $seminar_date, $start_time, $end_time, $description, $final_location, $target_area, $attachments_path, $seminar_image_url);

    if ($stmt->execute()) {
        $final_message = " Seminar successfully created!";
        if (!empty($message)) {
            $final_message = $message . $final_message;
        }
        $_SESSION['message'] = $final_message;
        $_SESSION['error'] = $error;

        // --- NEW: EMAIL NOTIFICATION LOGIC ---
        // 1. Fetch all approved users
        $approved_users_result = $conn->query("SELECT first_name, last_name, email FROM users WHERE status = 'approved'");
        if ($approved_users_result && $approved_users_result->num_rows > 0) {
            
            // 2. Prepare PHPMailer
            $mail = new PHPMailer(true);
            try {
                //Server settings from manage-resident.php
                $mail->SMTPDebug = 0; 
                $mail->isSMTP();
                $mail->Host       = 'smtp.gmail.com';
                $mail->SMTPAuth   = true;
                $mail->Username   = 'lgu1.infrastructureutilities@gmail.com'; // Your Gmail address
                $mail->Password   = 'kpyv rwvp tmxw zvoq';   // Your App Password
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;
                $mail->setFrom('no-reply@yourlgu.com', 'LGU Administration');
                $mail->isHTML(true);
                $mail->Subject = 'New Seminar Announcement: ' . $seminar_title;
                
                // Format seminar details for email
                $seminar_date_formatted = date("F d, Y", strtotime($seminar_date));
                $start_time_formatted = date("h:i A", strtotime($start_time));
                $end_time_formatted = date("h:i A", strtotime($end_time));

                $mail->Body = "
                    <html>
                    <body>
                        <h2>New Seminar Announcement!</h2>
                        <p>Hello Residents,</p>
                        <p>We are pleased to announce a new seminar. Please see the details below:</p>
                        <hr>
                        <h3>{$seminar_title}</h3>
                        <p><strong>Date:</strong> {$seminar_date_formatted}</p>
                        <p><strong>Time:</strong> {$start_time_formatted} - {$end_time_formatted}</p>
                        <p><strong>Location:</strong> {$final_location}</p>
                        <p><strong>Description:</strong></p>
                        <p>{$description}</p>
                        <hr>
                        <p>We look forward to your participation!</p>
                        <p>Thank you,<br>LGU Administration</p>
                    </body>
                    </html>
                ";

                // 3. Loop through users and add them as BCC to send one email efficiently
                while ($user = $approved_users_result->fetch_assoc()) {
                    $mail->addBCC($user['email'], $user['first_name'] . ' ' . $user['last_name']);
                }

                // 4. Send the email
                $mail->send();
                $_SESSION['message'] .= " Email notifications sent to all approved residents.";

            } catch (Exception $e) {
                // Log error if email fails, but don't stop the process
                error_log("Mailer Error (Seminar Announcement): " . $mail->ErrorInfo);
                $_SESSION['message'] .= " (Warning: Could not send email notifications: {$mail->ErrorInfo})";
                $_SESSION['error'] = true;
            }
        }
        // --- END: EMAIL NOTIFICATION LOGIC ---

    } else {
        $_SESSION['message'] = "Error creating seminar: " . $conn->error;
        $_SESSION['error'] = true;
    }
    $stmt->close();

    header("Location: staff-create-view-seminar.php?tab=view");
    exit();
}


// --- 2. HANDLE SEMINAR EDIT/FETCH ---
if (isset($_GET['tab']) && $_GET['tab'] === 'edit' && isset($_GET['seminar_id']) && is_numeric($_GET['seminar_id'])) {
    if (!isset($conn) || $conn->connect_error) {
        include 'db.php'; 
    }
    
    $seminar_id_to_edit = $_GET['seminar_id'];
    $stmt = $conn->prepare("SELECT * FROM seminars WHERE seminar_id = ?");
    $stmt->bind_param("i", $seminar_id_to_edit);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 1) {
        $edit_seminar = $result->fetch_assoc();
        $active_tab = 'edit';
    } else {
        $message = "Error: Seminar not found.";
        $error = true;
        $active_tab = 'view';
    }
    $stmt->close();
}


// --- 3. HANDLE SEMINAR UPDATE SUBMISSION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_seminar'])) {
    if (!isset($conn) || $conn->connect_error) {
        include 'db.php'; 
    }

    $seminar_id = htmlspecialchars($_POST['seminar_id']);
    $seminar_title = htmlspecialchars($_POST['seminar_title']);
    $seminar_date = htmlspecialchars($_POST['seminar_date']);
    $start_time = htmlspecialchars($_POST['start_time']);
    $end_time = htmlspecialchars($_POST['end_time']);
    $description = htmlspecialchars($_POST['description']);
    $location = htmlspecialchars($_POST['location']);
    $other_location = isset($_POST['other_location']) ? htmlspecialchars($_POST['other_location']) : null;
    $target_area = htmlspecialchars($_POST['target_area']);
    $existing_image_url = htmlspecialchars($_POST['existing_image_url']);
    $existing_attachments_path = htmlspecialchars($_POST['existing_attachments_path']);
    
    $final_location = ($location === 'Other' && !empty($other_location)) ? $other_location : $location;
    $seminar_image_url = $existing_image_url; // Default to existing URL
    $attachments_path = $existing_attachments_path;
    $message = '';
    $error = false;

    // Handle Image Selection
    $is_custom_upload_pending = (isset($_POST['selected_image_url']) && $_POST['selected_image_url'] === 'CUSTOM_UPLOAD_PENDING');
    $is_custom_banner_upload = isset($_FILES['seminar_banner_edit']) && $_FILES['seminar_banner_edit']['error'] === UPLOAD_ERR_OK;
    $selected_default_image = isset($_POST['selected_image_url']) ? htmlspecialchars($_POST['selected_image_url']) : null;

    if ($is_custom_upload_pending && $is_custom_banner_upload) {
        $upload_dir = 'uploads/seminar_banners/';
        if (!is_dir($upload_dir)) { mkdir($upload_dir, 0777, true); }
        $file_info = pathinfo($_FILES['seminar_banner_edit']['name']);
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        $file_extension = strtolower($file_info['extension']);
        
        if (in_array($file_extension, $allowed_extensions)) {
            $safe_filename = time() . '-' . uniqid() . '.' . $file_extension;
            $target_file = $upload_dir . $safe_filename;
            
            if (move_uploaded_file($_FILES['seminar_banner_edit']['tmp_name'], $target_file)) {
                $seminar_image_url = $target_file; 
            } else {
                $message = "Warning: Custom banner image failed to upload. Retaining old image.";
                $error = true;
            }
        } else {
            $message = "Warning: Invalid custom banner image file type. Retaining old image.";
            $error = true;
        }
    } else if (!empty($selected_default_image) && $selected_default_image !== 'CUSTOM_UPLOAD_PENDING') {
        // Selected a new default image
        $seminar_image_url = $selected_default_image;
    } 

    // Handle Attachment Upload (uses a different file input name for edit form)
    if (isset($_FILES['attachment_edit']) && $_FILES['attachment_edit']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/seminar_attachments/';
        if (!is_dir($upload_dir)) { mkdir($upload_dir, 0777, true); }
        $file_info = pathinfo($_FILES['attachment_edit']['name']);
        $safe_filename = time() . '-' . uniqid() . '.' . strtolower($file_info['extension']);
        $target_file = $upload_dir . $safe_filename;

        if (move_uploaded_file($_FILES['attachment_edit']['tmp_name'], $target_file)) {
            $attachments_path = $target_file;
        }
    }
    
    $sql = "UPDATE seminars SET seminar_title=?, seminar_date=?, start_time=?, end_time=?, description=?, location=?, target_area=?, attachments_path=?, seminar_image_url=? WHERE seminar_id=?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssssssissi", $seminar_title, $seminar_date, $start_time, $end_time, $description, $final_location, $target_area, $attachments_path, $seminar_image_url, $seminar_id);

    if ($stmt->execute()) {
        $final_message = "Seminar successfully updated!";
        if (!empty($message)) {
            $final_message = $message . $final_message; 
        }
        $_SESSION['message'] = $final_message;
        $_SESSION['error'] = $error;
        
        header("Location: staff-create-view-seminar.php?tab=view");
        exit();
    } else {
        $message = "Error updating seminar: " . $conn->error;
        $error = true;
        $active_tab = 'edit';
        
        $stmt_re = $conn->prepare("SELECT * FROM seminars WHERE seminar_id = ?");
        $stmt_re->bind_param("i", $seminar_id);
        $stmt_re->execute();
        $result_re = $stmt_re->get_result();
        $edit_seminar = $result_re->fetch_assoc();
        $stmt_re->close();
    }
    $stmt->close();
}


// --- 4. HANDLE SEMINAR ARCHIVAL (MODIFIED) ---
if (isset($_POST['action']) && $_POST['action'] === 'archive_seminar' && isset($_POST['seminar_id']) && is_numeric($_POST['seminar_id'])) {
    if (!isset($conn) || $conn->connect_error) {
        include 'db.php';
    }

    $seminar_id_to_archive = $_POST['seminar_id'];

    // Update the seminar entry to set is_archived = 1
    // (Assuming a column named 'is_archived' (TINYINT(1)) exists)
    $stmt = $conn->prepare("UPDATE seminars SET is_archived = 1 WHERE seminar_id = ?");
    $stmt->bind_param("i", $seminar_id_to_archive);

    if ($stmt->execute()) {
        $_SESSION['message'] = "Seminar successfully archived.";
        $_SESSION['error'] = false;
    } else {
        $_SESSION['message'] = "Error archiving seminar: " . $conn->error;
        $_SESSION['error'] = true;
    }
    $stmt->close();
    
    header("Location: staff-create-view-seminar.php?tab=view");
    exit();
}
// --- END: HANDLE SEMINAR ARCHIVAL ---

// --- 5. HANDLE SEMINAR RESTORE (NEW) ---
if (isset($_POST['action']) && $_POST['action'] === 'restore_seminar' && isset($_POST['seminar_id']) && is_numeric($_POST['seminar_id'])) {
    if (!isset($conn) || $conn->connect_error) {
        include 'db.php';
    }

    $seminar_id_to_restore = $_POST['seminar_id'];

    // Update the seminar entry to set is_archived = 0
    $stmt = $conn->prepare("UPDATE seminars SET is_archived = 0 WHERE seminar_id = ?");
    $stmt->bind_param("i", $seminar_id_to_restore);

    if ($stmt->execute()) {
        $_SESSION['message'] = "Seminar successfully restored.";
        $_SESSION['error'] = false;
    } else {
        $_SESSION['message'] = "Error restoring seminar: " . $conn->error;
        $_SESSION['error'] = true;
    }
    $stmt->close();
    
    header("Location: staff-create-view-seminar.php?tab=archive"); // Go back to archive tab
    exit();
}
// --- END: HANDLE SEMINAR RESTORE ---


// --- AJAX ATTENDANCE LOGGING ENDPOINT ---
if (isset($_POST['ajax_log']) && isset($_POST['barcode']) && isset($_POST['seminar_id'])) {
    
    if (!isset($conn) || $conn->connect_error) {
        include 'db.php'; 
    }
    global $DEFAULT_PROFILE_IMG;

    $raw_barcode = $_POST['barcode'];
    $scanned_barcode = htmlspecialchars(trim(strtoupper($raw_barcode)));

    $prefix = 'RESIDENT-ID-';
    $db_search_barcode = $scanned_barcode;
    
    if (strpos($scanned_barcode, $prefix) === 0) {
        $db_search_barcode = substr($scanned_barcode, strlen($prefix));
    }
    
    $target_seminar_id = htmlspecialchars($_POST['seminar_id']);
    
    $event_name = null;
    if ($target_seminar_id && $target_seminar_id !== '0') {
        $stmt_event = $conn->prepare("SELECT seminar_title FROM seminars WHERE seminar_id = ?");
        $stmt_event->bind_param("i", $target_seminar_id);
        $stmt_event->execute();
        $result_event = $stmt_event->get_result();
        if ($row_event = $result_event->fetch_assoc()) {
            $event_name = $row_event['seminar_title'];
        }
        $stmt_event->close();
    }
    
    if (!$event_name) {
         echo json_encode(['success' => false, 'message' => "Error: Seminar not found or ID is invalid.", 'attendees' => []]);
         if (isset($conn)) $conn->close();
         exit();
    }

    $user_id = null;
    $user_info = null;
    $sql_user_lookup = "SELECT user_id, first_name, last_name, area, profile_picture_attachment FROM users WHERE bar_code = ? OR user_id = ?";
    $stmt_user = $conn->prepare($sql_user_lookup);
    $stmt_user->bind_param("ss", $db_search_barcode, $db_search_barcode);
    $stmt_user->execute();
    $result_user = $stmt_user->get_result();
    
    if ($row_user = $result_user->fetch_assoc()) {
        $user_id = $row_user['user_id'];
        $row_user['first_name'] = ucwords(strtolower($row_user['first_name']));
        $row_user['last_name'] = ucwords(strtolower($row_user['last_name']));
        
        // FIX 1: Add profile path calculation for the live scan status card
        $row_user['profile_picture_path'] = $row_user['profile_picture_attachment'] 
            ? 'uploads/' . $row_user['profile_picture_attachment'] 
            : $DEFAULT_PROFILE_IMG;

        $user_info = $row_user;
    }
    $stmt_user->close();

    if ($user_id === null) {
        echo json_encode(['success' => false, 'message' => "Error: User with Barcode/ID '{$db_search_barcode}' not found.", 'attendees' => []]);
        if (isset($conn)) $conn->close();
        exit();
    }

    $response = ['success' => false, 'message' => ""];
    
    $stmt_check_attendance = $conn->prepare("SELECT COUNT(*) AS count FROM attendance WHERE user_id = ? AND event_name = ?");
    $stmt_check_attendance->bind_param("is", $user_id, $event_name);
    $stmt_check_attendance->execute();
    $result_check_attendance = $stmt_check_attendance->get_result();
    $row_check_attendance = $result_check_attendance->fetch_assoc();
    $is_attended_before = $row_check_attendance['count'] > 0;
    $stmt_check_attendance->close();

    if ($is_attended_before) {
        $response['success'] = true;
        $response['message'] = "⚠️ Already Logged: {$user_info['first_name']} {$user_info['last_name']} has already attended.";
        $response['user'] = $user_info;
        $response['status'] = 'attended';
    } else {
        $user_area = $user_info['area'];
        $stmt_insert = $conn->prepare("INSERT INTO attendance (user_id, event_name, area, timestamp) VALUES (?, ?, ?, NOW())");
        $stmt_insert->bind_param("iss", $user_id, $event_name, $user_area);

        if ($stmt_insert->execute()) {
            $response['success'] = true;
            $response['message'] = "✅ Success: {$user_info['first_name']} {$user_info['last_name']} attendance logged.";
            $response['user'] = $user_info;
            $response['status'] = 'new_attendance';
        } else {
            $response['message'] = "❌ Database error logging attendance: " . $conn->error;
        }
        $stmt_insert->close();
    }

    $attendees_data = getAttendeesList($conn, $target_seminar_id, $DEFAULT_PROFILE_IMG);
    $response['attendees'] = $attendees_data['attendees'];

    echo json_encode($response);
    if (isset($conn)) $conn->close();
    exit();
}
// --- END: AJAX ATTENDANCE LOGGING ENDPOINT ---


if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $error = $_SESSION['error'];
    unset($_SESSION['message']);
    unset($_SESSION['error']);
}

// --- MAIN PAGE LOAD LOGIC & APPROVED USERS FETCH (The manual select list is no longer used but kept for integrity) ---
if (!isset($conn) || $conn->connect_error) {
    include 'db.php'; 
}

$approved_users = [];
// This array is no longer used for the Manual Select dropdown but is kept for reference.
$sql_approved = "SELECT user_id, first_name, last_name, bar_code, profile_picture_attachment FROM users WHERE status = 'approved' ORDER BY last_name ASC";
$result_approved = $conn->query($sql_approved);
if ($result_approved) {
    while($row = $result_approved->fetch_assoc()) {
        $barcode_value = $row['bar_code'] ?: $row['user_id']; 
        $display_id = $row['bar_code'] ?: 'ID-' . $row['user_id']; 
        $row['full_name'] = ucwords(strtolower($row['last_name'])) . ', ' . ucwords(strtolower($row['first_name'])) . ' [' . $display_id . ']';
        $row['barcode_value'] = $barcode_value;
        $approved_users[] = $row;
    }
}

// MODIFIED: Only select non-archived seminars for the main list and attendance dropdown
$seminars_result = $conn->query("
    SELECT 
        s.*
    FROM seminars s
    WHERE s.is_archived = 0
    ORDER BY s.seminar_date DESC, s.start_time DESC
");

$seminars = [];
if ($seminars_result && $seminars_result->num_rows > 0) {
    while($row = $seminars_result->fetch_assoc()) {
        $seminars[] = $row;
    }
}
$seminars_for_attendance = $seminars; // Use the same active list for the attendance dropdown

// NEW: Fetch Archived Seminars
$archived_seminars_result = $conn->query("
    SELECT 
        s.*
    FROM seminars s
    WHERE s.is_archived = 1
    ORDER BY s.seminar_date DESC, s.start_time DESC
");

$archived_seminars = [];
if ($archived_seminars_result && $archived_seminars_result->num_rows > 0) {
    while($row_archived = $archived_seminars_result->fetch_assoc()) {
        $archived_seminars[] = $row_archived;
    }
}
// END NEW

$conn->close();

// --- Set initial active tab based on URL or a session/cookie if not in URL ---
$active_tab = isset($_GET['tab']) ? htmlspecialchars($_GET['tab']) : 'view';

// Initial selected image URL for the modal (used for logic in both Create and Edit)
$initial_selected_image_url = $available_images[0];
if ($active_tab === 'edit' && $edit_seminar && in_array($edit_seminar['seminar_image_url'], $available_images)) {
    $initial_selected_image_url = $edit_seminar['seminar_image_url'];
}

// Check if location is "Other" for Edit tab initialization
$is_other = $active_tab === 'edit' && $edit_seminar && !in_array($edit_seminar['location'], $available_locations);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Workshop & Seminar</title>
    <link rel="icon" type="image/png" href="logo.jpg" />
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://unpkg.com/html5-qrcode@2.3.2/html5-qrcode.min.js"></script> 
    <script src="https://unpkg.com/html5-qrcode"></script>
    <style>
        .card-shadow { box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05), 0 4px 6px -2px rgba(0, 0, 0, 0.05); }
        .seminar-img-container { max-height: 200px; width: 100%; overflow: hidden; background-color: #f3f4f6; display: flex; justify-content: center; align-items: center; }
        .seminar-img-container img { width: 100%; height: 100%; object-fit: cover; object-position: center; }
        .truncate-description { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; text-overflow: ellipsis; }
        /* Image Card styles for Modal/Default Image Selection */
        .image-card { cursor: pointer; border: 3px solid transparent; transition: all 0.2s; height: 80px; width: 100%; object-fit: cover; }
        .image-card.selected { border-color: #4f46e5; box-shadow: 0 0 0 2px #c7d2fe; }
        .image-upload-group { border: 3px solid transparent; transition: all 0.2s; }
        .image-upload-group.selected { border-color: #4f46e5; box-shadow: 0 0 0 2px #c7d2fe; }
        #reader { width: 100%; max-width: 400px; margin: 0 auto; border-radius: 8px; overflow: hidden; box-shadow: 0 0 0 1px #d1d5db, 0 4px 12px rgba(0,0,0,0.1); background-color: #f7f7f9; }
        #reader__dashboard { display: none !important; }
        .result-card { min-height: 150px; transition: all 0.3s ease; }
        #attendance-content div[data-config-id="html5-qrcode-code-finder"] video { width: 100% !important; height: auto !important; border-radius: 8px; }
        .profile-thumb { width: 40px; height: 40px; object-fit: cover; border-radius: 50%; }
        /* FIX 1: Modal Backdrop/Content Styles for the default image selector */
        .modal-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }
        #modal-content { transition: transform 0.2s ease-out, opacity 0.2s ease-out; }
    </style>
</head>
<body class="bg-gray-100 font-sans">
    
    <?php include 'staff-sidebar.php'; ?>

    <div class="lg:ml-64 pt-20 p-4 md:pt-8 md:p-8">
        <header class="md:hidden fixed top-0 left-0 right-0 bg-white shadow-lg p-4 flex justify-start items-center space-x-3 z-40" id="mobile-header">
                <button id="sidebar-toggle" class="text-lgu-headline text-2xl p-1 rounded-md hover:bg-lgu-highlight/20 transition">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <h1 class="text-lg font-bold text-lgu-headline">Workshop and Seminar</h1>
            </header>

            <header class="mb-6 hidden lg:block flex items-center space-x-3 border-b pb-4"> 
                <h1 class="text-3xl font-bold text-lgu-headline">Workshop and Seminar</h1>
            </header>

        <?php if ($message): ?>
            <div class="p-4 mb-6 text-center rounded-lg <?php echo $error ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="main-content">
            
            <div class="mb-6 border-b border-gray-200 ">
                <ul class="flex flex-wrap -mb-px text-sm font-medium text-center" id="myTab" data-tabs-toggle="#myTabContent" role="tablist">
                    <li class="mr-2" role="presentation">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg tab-button <?php echo $active_tab == 'view' ? 'text-indigo-600 border-indigo-600' : 'hover:text-gray-600 hover:border-gray-300 border-transparent'; ?>" id="view-tab" type="button" role="tab" onclick="showTab('view')">
                            <i class="fas fa-list-alt mr-1"></i> View Seminars
                        </button>
                    </li>
                    <li class="mr-2" role="presentation">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg tab-button <?php echo $active_tab == 'create' ? 'text-indigo-600 border-indigo-600' : 'hover:text-gray-600 hover:border-gray-300 border-transparent'; ?>" id="create-tab" type="button" role="tab" onclick="showTab('create')">
                            <i class="fas fa-plus-circle mr-1"></i> Create Seminar
                        </button>
                    </li>
                    <li role="presentation">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg tab-button <?php echo $active_tab == 'attendance' ? 'text-indigo-600 border-indigo-600' : 'hover:text-gray-600 hover:border-gray-300 border-transparent'; ?>" id="attendance-tab" type="button" role="tab" onclick="showTab('attendance')">
                            <i class="fas fa-qrcode mr-1"></i> Attendance Scanner
                        </button>
                    </li>
                    <!-- NEW ARCHIVE TAB -->
                    <li class="mr-2" role="presentation">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg tab-button <?php echo $active_tab == 'archive' ? 'text-indigo-600 border-indigo-600' : 'hover:text-gray-600 hover:border-gray-300 border-transparent'; ?>" id="archive-tab" type="button" role="tab" onclick="showTab('archive')">
                            <i class="fas fa-archive mr-1"></i> Archive
                        </button>
                    </li>
                    <!-- END NEW ARCHIVE TAB -->
                    <li role="presentation" id="edit-tab-li" class="<?php echo $active_tab == 'edit' ? '' : 'hidden'; ?>">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg tab-button <?php echo $active_tab == 'edit' ? 'text-indigo-600 border-indigo-600' : 'hover:text-gray-600 hover:border-gray-300 border-transparent'; ?>" id="edit-tab" type="button" role="tab" onclick="showTab('edit')">
                            <i class="fas fa-edit mr-1"></i> Edit Seminar
                        </button>
                    </li>
                </ul>
            </div>

            <div id="tabContent">
                
                <div id="view-content" class="tab-content p-4 md:p-6 bg-white rounded-xl shadow-2xl <?php echo $active_tab == 'view' ? '' : 'hidden'; ?>" role="tabpanel">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6 border-b pb-2">All Scheduled Seminars</h2>

                    <?php if (empty($seminars)): ?>
                        <div class="text-center py-10 text-gray-500">
                            <i class="fas fa-exclamation-circle text-5xl mb-3"></i>
                            <p class="text-lg">No seminars have been created yet.</p>
                            <button onclick="showTab('create')" class="mt-4 inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                Create Your First Seminar
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                            <?php foreach ($seminars as $seminar): ?>
                                <?php 
                                    $seminar_dt = new DateTime("{$seminar['seminar_date']} {$seminar['start_time']}");
                                    $end_dt = new DateTime("{$seminar['seminar_date']} {$seminar['end_time']}");
                                    $image_url = htmlspecialchars($seminar['seminar_image_url'] ?? $available_images[0]);
                                    $target_area_display = $high_consumption_areas[$seminar['target_area']] ?? 'All Areas'; 
                                ?>
                                <div class="bg-white rounded-xl overflow-hidden shadow-lg hover:shadow-xl transition-shadow duration-300 flex flex-col">
                                    <div class="seminar-img-container">
                                        <img src="<?php echo $image_url; ?>" alt="<?php echo htmlspecialchars($seminar['seminar_title']); ?>" class="w-full h-auto object-cover">
                                    </div>
                                    <div class="p-6 flex-grow">
                                        <h3 class="text-xl font-bold text-gray-900 mb-2"><?php echo htmlspecialchars($seminar['seminar_title']); ?></h3>
                                        <div class="flex items-center text-sm font-semibold text-indigo-700 mb-2 p-1 bg-indigo-50 rounded-md">
                                            <i class="fas fa-bullseye mr-2 text-indigo-500"></i> Target: <?php echo htmlspecialchars($target_area_display); ?>
                                        </div>
                                        <div class="flex items-center text-sm text-gray-600 mb-1">
                                            <i class="fas fa-calendar-alt mr-2 text-indigo-500"></i> <?php echo $seminar_dt->format('F d, Y'); ?>
                                        </div>
                                        <div class="flex items-center text-sm text-gray-600 mb-1">
                                            <i class="fas fa-clock mr-2 text-indigo-500"></i> <?php echo $seminar_dt->format('h:i A') . ' - ' . $end_dt->format('h:i A'); ?>
                                        </div>
                                        <div class="flex items-center text-sm text-gray-600 mb-4">
                                            <i class="fas fa-map-marker-alt mr-2 text-indigo-500"></i> <?php echo htmlspecialchars($seminar['location']); ?>
                                        </div>
                                        <p class="text-xs text-gray-500 truncate-description mb-4"><?php echo htmlspecialchars($seminar['description']); ?></p>

                                        <div class="mt-auto flex space-x-2">
                                            <!-- MODIFIED: Changed button to <a> tag linking to details page -->
                                            <a href="staff-seminar-details.php?seminar_id=<?php echo $seminar['seminar_id']; ?>" class="inline-flex items-center px-3 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition-colors">
                                                <i class="fas fa-info-circle mr-1"></i> Details
                                            </a>
                                            
                                            <a href="staff-create-view-seminar.php?tab=edit&seminar_id=<?php echo $seminar['seminar_id']; ?>" class="inline-flex items-center px-3 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors">
                                                <i class="fas fa-edit mr-1"></i> Edit
                                            </a>
                                            <!-- MODIFIED: Changed to Archive button -->
                                            <form id="delete-form-<?php echo $seminar['seminar_id']; ?>" method="POST" action="staff-create-view-seminar.php" class="inline-block">
                                                <input type="hidden" name="action" value="archive_seminar">
                                                <input type="hidden" name="seminar_id" value="<?php echo $seminar['seminar_id']; ?>">
                                                <button type="button" onclick="openArchiveModal(<?php echo $seminar['seminar_id']; ?>, '<?php echo htmlspecialchars(addslashes($seminar['seminar_title'])); ?>')" class="inline-flex items-center px-3 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-yellow-600 hover:bg-yellow-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500 transition-colors">
                                                    <i class="fas fa-archive mr-1"></i> Archive
                                                </button>
                                            </form>
                                            <!-- END MODIFICATION -->
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="create-content" class="tab-content p-4 md:p-8 bg-white rounded-xl shadow-2xl <?php echo $active_tab == 'create' ? '' : 'hidden'; ?>" role="tabpanel">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6 border-b pb-2">Create New Seminar</h2>
                    <form action="staff-create-view-seminar.php" method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="create_seminar" value="1">
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                            
                            <div>
                                <label for="seminar_title" class="block text-sm font-medium text-gray-700 mb-1">Seminar Title</label>
                                <input type="text" name="seminar_title" id="seminar_title" required class="w-full p-3 border border-gray-300 rounded-md">
                            </div>
                            
                            <div>
                                <label for="seminar_date" class="block text-sm font-medium text-gray-700 mb-1">Date</label>
                                <input type="date" name="seminar_date" id="seminar_date" required class="w-full p-3 border border-gray-300 rounded-md">
                            </div>
                            
                            <div>
                                <label for="start_time" class="block text-sm font-medium text-gray-700 mb-1">Start Time</label>
                                <input type="time" name="start_time" id="start_time" required class="w-full p-3 border border-gray-300 rounded-md">
                            </div>
                            
                            <div>
                                <label for="end_time" class="block text-sm font-medium text-gray-700 mb-1">End Time</label>
                                <input type="time" name="end_time" id="end_time" required class="w-full p-3 border border-gray-300 rounded-md">
                            </div>
                        </div>

                        <div class="mb-6">
                            <label class="block text-sm font-medium text-gray-700 mb-2">Banner Image</label>
                            
                            <div class="mt-1 flex items-center space-x-4">
                                <input type="hidden" name="seminar_image_url" id="selected_image_url_create" value="<?php echo htmlspecialchars($available_images[0]); ?>">
                                
                                <div class="flex-shrink-0 w-20 h-20 rounded-lg overflow-hidden border border-gray-300 flex items-center justify-center">
                                    <img id="banner_preview_create" src="<?php echo htmlspecialchars($available_images[0]); ?>" alt="Banner Preview" class="w-full h-full object-cover">
                                </div>

                                <button type="button" onclick="openImageSelectionModal('create')" class="px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                    <i class="fas fa-image mr-2"></i> Select/Upload Banner
                                </button>
                            </div>
                        </div>

                        <div class="mb-6">
                            <label for="description" class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                            <textarea name="description" id="description" rows="4" required class="w-full p-3 border border-gray-300 rounded-md"></textarea>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                            <div>
                                <label for="location" class="block text-sm font-medium text-gray-700 mb-1">Location</label>
                                <select name="location" id="location_create" onchange="toggleOtherLocation('create')" required class="w-full p-3 border border-gray-300 rounded-md">
                                    <?php foreach ($available_locations as $loc): ?>
                                        <option value="<?php echo htmlspecialchars($loc); ?>"><?php echo htmlspecialchars($loc); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div id="other_location_group_create" class="hidden">
                                <label for="other_location" class="block text-sm font-medium text-gray-700 mb-1">Specify Other Location</label>
                                <input type="text" name="other_location" id="other_location_create" class="w-full p-3 border border-gray-300 rounded-md" placeholder="e.g., Barangay Hall Annex">
                            </div>
                            
                            <div>
                                <label for="target_area" class="block text-sm font-medium text-gray-700 mb-1">Target Area</label>
                                <select name="target_area" id="target_area" required class="w-full p-3 border border-gray-300 rounded-md">
                                    <?php foreach ($high_consumption_areas as $key => $area): ?>
                                        <option value="<?php echo $key; ?>"><?php echo htmlspecialchars($area); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div>
                                <label for="attachment" class="block text-sm font-medium text-gray-700 mb-1">Optional Attachment (PDF, DOCX, etc.)</label>
                                <input type="file" name="attachment" id="attachment" class="w-full p-3 border border-gray-300 rounded-md bg-white">
                                <p class="mt-1 text-xs text-gray-500">Max file size 5MB.</p>
                            </div>
                        </div>

                        <div class="mt-8">
                            <button type="submit" class="w-full flex justify-center py-3 px-4 border border-transparent rounded-md shadow-sm text-lg font-medium text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                <i class="fas fa-calendar-plus mr-2"></i> Schedule Seminar
                            </button>
                        </div>
                    </form>
                </div>
                
                <div id="edit-content" class="tab-content p-4 md:p-8 bg-white rounded-xl shadow-2xl <?php echo $active_tab == 'edit' ? '' : 'hidden'; ?>" role="tabpanel">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6 border-b pb-2">Edit Seminar: <?php echo $edit_seminar ? htmlspecialchars($edit_seminar['seminar_title']) : 'Select a Seminar'; ?></h2>
                    
                    <?php if ($edit_seminar): ?>
                        <form action="staff-create-view-seminar.php" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="update_seminar" value="1">
                            <input type="hidden" name="seminar_id" value="<?php echo htmlspecialchars($edit_seminar['seminar_id']); ?>">
                            <input type="hidden" name="existing_image_url" id="existing_image_url_edit" value="<?php echo htmlspecialchars($edit_seminar['seminar_image_url']); ?>">
                            <input type="hidden" name="existing_attachments_path" id="existing_attachments_path_edit" value="<?php echo htmlspecialchars($edit_seminar['attachments_path'] ?? ''); ?>">

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                                
                                <div>
                                    <label for="seminar_title_edit" class="block text-sm font-medium text-gray-700 mb-1">Seminar Title</label>
                                    <input type="text" name="seminar_title" id="seminar_title_edit" value="<?php echo htmlspecialchars($edit_seminar['seminar_title']); ?>" required class="w-full p-3 border border-gray-300 rounded-md">
                                </div>
                                
                                <div>
                                    <label for="seminar_date_edit" class="block text-sm font-medium text-gray-700 mb-1">Date</label>
                                    <input type="date" name="seminar_date" id="seminar_date_edit" value="<?php echo htmlspecialchars($edit_seminar['seminar_date']); ?>" required class="w-full p-3 border border-gray-300 rounded-md">
                                </div>
                                
                                <div>
                                    <label for="start_time_edit" class="block text-sm font-medium text-gray-700 mb-1">Start Time</label>
                                    <input type="time" name="start_time" id="start_time_edit" value="<?php echo htmlspecialchars($edit_seminar['start_time']); ?>" required class="w-full p-3 border border-gray-300 rounded-md">
                                </div>
                                
                                <div>
                                    <label for="end_time_edit" class="block text-sm font-medium text-gray-700 mb-1">End Time</label>
                                    <input type="time" name="end_time" id="end_time_edit" value="<?php echo htmlspecialchars($edit_seminar['end_time']); ?>" required class="w-full p-3 border border-gray-300 rounded-md">
                                </div>
                            </div>

                            <div class="mb-6">
                                <label class="block text-sm font-medium text-gray-700 mb-2">Banner Image</label>
                                
                                <div class="mt-1 flex items-center space-x-4">
                                    <input type="hidden" name="selected_image_url" id="selected_image_url_edit" value="<?php echo htmlspecialchars($edit_seminar['seminar_image_url']); ?>">
                                    
                                    <div class="flex-shrink-0 w-20 h-20 rounded-lg overflow-hidden border border-gray-300 flex items-center justify-center">
                                        <img id="banner_preview_edit" src="<?php echo htmlspecialchars($edit_seminar['seminar_image_url']); ?>" alt="Banner Preview" class="w-full h-full object-cover">
                                    </div>

                                    <button type="button" onclick="openImageSelectionModal('edit', '<?php echo htmlspecialchars($edit_seminar['seminar_image_url']); ?>')" class="px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                        <i class="fas fa-image mr-2"></i> Change Banner
                                    </button>
                                </div>
                            </div>

                            <div class="mb-6">
                                <label for="description_edit" class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                                <textarea name="description" id="description_edit" rows="4" required class="w-full p-3 border border-gray-300 rounded-md"><?php echo htmlspecialchars($edit_seminar['description']); ?></textarea>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                                <div>
                                    <label for="location_edit" class="block text-sm font-medium text-gray-700 mb-1">Location</label>
                                    <select name="location" id="location_edit" onchange="toggleOtherLocation('edit')" required class="w-full p-3 border border-gray-300 rounded-md">
                                        <?php 
                                            $current_location = htmlspecialchars($edit_seminar['location']);
                                            $is_other_selected = !in_array($current_location, $available_locations);
                                        ?>
                                        <?php foreach ($available_locations as $loc): ?>
                                            <option value="<?php echo htmlspecialchars($loc); ?>" <?php echo ($current_location === $loc || ($loc === 'Other' && $is_other_selected)) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($loc); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div id="other_location_group_edit" class="<?php echo $is_other_selected ? '' : 'hidden'; ?>">
                                    <label for="other_location_edit" class="block text-sm font-medium text-gray-700 mb-1">Specify Other Location</label>
                                    <input type="text" name="other_location" id="other_location_edit" class="w-full p-3 border border-gray-300 rounded-md" placeholder="e.g., Barangay Hall Annex" value="<?php echo $is_other_selected ? htmlspecialchars($current_location) : ''; ?>">
                                </div>
                                
                                <div>
                                    <label for="target_area_edit" class="block text-sm font-medium text-gray-700 mb-1">Target Area</label>
                                    <select name="target_area" id="target_area_edit" required class="w-full p-3 border border-gray-300 rounded-md">
                                        <?php foreach ($high_consumption_areas as $key => $area): ?>
                                            <option value="<?php echo $key; ?>" <?php echo $edit_seminar['target_area'] == $key ? 'selected' : ''; ?>><?php echo htmlspecialchars($area); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div>
                                    <label for="attachment_edit" class="block text-sm font-medium text-gray-700 mb-1">Optional Attachment (PDF, DOCX, etc.)</label>
                                    <input type="file" name="attachment_edit" id="attachment_edit" class="w-full p-3 border border-gray-300 rounded-md bg-white">
                                    <?php if (!empty($edit_seminar['attachments_path'])): ?>
                                        <p class="mt-1 text-xs text-gray-500">Current File: <a href="<?php echo htmlspecialchars($edit_seminar['attachments_path']); ?>" target="_blank" class="text-indigo-600 hover:text-indigo-800">View/Download Existing</a></p>
                                    <?php endif; ?>
                                    <p class="mt-1 text-xs text-gray-500">Upload a new file to replace the existing one.</p>
                                </div>
                            </div>

                            <div class="mt-8">
                                <button type="submit" class="w-full flex justify-center py-3 px-4 border border-transparent rounded-md shadow-sm text-lg font-medium text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                                    <i class="fas fa-save mr-2"></i> Save Changes
                                </button>
                            </div>
                        </form>
                    <?php else: ?>
                        <div class="text-center py-10 text-gray-500">
                            <i class="fas fa-search text-5xl mb-3"></i>
                            <p class="text-lg">Please select a seminar from the 'View Seminars' tab to edit.</p>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="attendance-content" class="tab-content p-4 md:p-8 bg-white rounded-xl shadow-2xl <?php echo $active_tab == 'attendance' ? '' : 'hidden'; ?>" role="tabpanel">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6 border-b pb-2">Seminar Attendance Scanner</h2>

                    <div class="mb-6">
                        <label for="current_seminar_id" class="block text-sm font-medium text-gray-700 mb-1">Select Seminar for Attendance</label>
                        <select name="current_seminar_id" id="current_seminar_id" onchange="updateSeminarListButton(this.value)" required class="w-full p-3 border border-gray-300 rounded-md">
                            <option value="0">--- Select a Seminar ---</option>
                            <?php foreach ($seminars_for_attendance as $seminar): ?>
                                <?php $seminar_dt = new DateTime("{$seminar['seminar_date']}"); ?>
                                <option value="<?php echo htmlspecialchars($seminar['seminar_id']); ?>">
                                    <?php echo htmlspecialchars($seminar['seminar_title']); ?> (<?php echo $seminar_dt->format('M d, Y'); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div id="attendance_controls" class="hidden grid grid-cols-1 lg:grid-cols-3 gap-6">
                        
                        <div class="lg:col-span-2 bg-gray-50 p-4 rounded-xl shadow-inner flex flex-col items-center">
                            <h3 class="text-xl font-semibold text-gray-700 mb-4">Live Scanner</h3>
                            <div id="reader"></div>
                            <div class="mt-4 flex space-x-4">
                                <button id="start-scanner-btn" onclick="startScanner()" class="px-4 py-2 bg-indigo-600 text-white font-medium rounded-md shadow-sm hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                    <i class="fas fa-video mr-2"></i> Start Camera
                                </button>
                                <button id="stop-scanner-btn" onclick="stopScanner()" class="px-4 py-2 bg-red-600 text-white font-medium rounded-md shadow-sm hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500" disabled>
                                    <i class="fas fa-stop-circle mr-2"></i> Stop Camera
                                </button>
                            </div>
                            
                            <div id="scanner-status-card" class="result-card mt-6 w-full p-4 border rounded-xl shadow-lg transition-colors duration-300 bg-white border-gray-200">
                                <p class="text-lg font-medium text-gray-500" id="scan-message">Awaiting Scan...</p>
                            </div>
                        </div>
                        
                        <div class="lg:col-span-1 bg-white p-4 rounded-xl shadow-xl flex flex-col h-full">
                            <h3 class="text-xl font-semibold text-gray-700 mb-4 flex justify-between items-center border-b pb-2">
                                Current Attendees (<span id="attendee-count">0</span>)
                            </h3>

                            <div class="mb-4">
                                <button id="export-csv-btn" onclick="exportCSV()" class="w-full px-4 py-2 bg-teal-600 text-white font-medium rounded-md shadow-sm hover:bg-teal-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-teal-500" disabled>
                                    <i class="fas fa-file-csv mr-2"></i> Export to CSV
                                </button>
                            </div>

                            <div id="attendees-list-container" class="overflow-y-auto flex-grow space-y-3">
                                </div>

                            <div class="mt-4 border-t pt-4">
                                <h4 class="text-sm font-semibold text-gray-700 mb-2">Manual Log (Optional)</h4>
                                <div class="flex space-x-2">
                                    <input type="text" id="manual_barcode_input" placeholder="Enter Resident ID or Barcode" class="flex-grow p-2 border border-gray-300 rounded-md text-sm">
                                    <button onclick="manualLog()" class="px-4 py-2 bg-gray-500 text-white font-medium rounded-md shadow-sm hover:bg-gray-600">
                                        Log
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- NEW ARCHIVE TAB CONTENT -->
                <div id="archive-content" class="tab-content p-4 md:p-6 bg-white rounded-xl shadow-2xl <?php echo $active_tab == 'archive' ? '' : 'hidden'; ?>" role="tabpanel">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6 border-b pb-2">Archived Seminars</h2>

                    <?php if (empty($archived_seminars)): ?>
                        <div class="text-center py-10 text-gray-500">
                            <i class="fas fa-box-open text-5xl mb-3"></i>
                            <p class="text-lg">There are no archived seminars.</p>
                        </div>
                    <?php else: ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                            <?php foreach ($archived_seminars as $seminar): ?>
                                <?php 
                                    $seminar_dt = new DateTime("{$seminar['seminar_date']} {$seminar['start_time']}");
                                    $end_dt = new DateTime("{$seminar['seminar_date']} {$seminar['end_time']}");
                                    $image_url = htmlspecialchars($seminar['seminar_image_url'] ?? $available_images[0]);
                                    $target_area_display = $high_consumption_areas[$seminar['target_area']] ?? 'All Areas'; 
                                ?>
                                <div class="bg-gray-100 rounded-xl overflow-hidden shadow-lg flex flex-col opacity-70">
                                    <div class="seminar-img-container">
                                        <img src="<?php echo $image_url; ?>" alt="<?php echo htmlspecialchars($seminar['seminar_title']); ?>" class="w-full h-auto object-cover">
                                    </div>
                                    <div class="p-6 flex-grow">
                                        <h3 class="text-xl font-bold text-gray-700 mb-2"><?php echo htmlspecialchars($seminar['seminar_title']); ?></h3>
                                        <div class="flex items-center text-sm font-semibold text-indigo-700 mb-2 p-1 bg-indigo-50 rounded-md">
                                            <i class="fas fa-bullseye mr-2 text-indigo-500"></i> Target: <?php echo htmlspecialchars($target_area_display); ?>
                                        </div>
                                        <div class="flex items-center text-sm text-gray-600 mb-1">
                                            <i class="fas fa-calendar-alt mr-2 text-indigo-500"></i> <?php echo $seminar_dt->format('F d, Y'); ?>
                                        </div>
                                        <div class="flex items-center text-sm text-gray-600 mb-4">
                                            <i class="fas fa-map-marker-alt mr-2 text-indigo-500"></i> <?php echo htmlspecialchars($seminar['location']); ?>
                                        </div>
                                        
                                        <div class="mt-auto flex space-x-2">
                                            <a href="staff-seminar-details.php?seminar_id=<?php echo $seminar['seminar_id']; ?>" class="inline-flex items-center px-3 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-gray-500 hover:bg-gray-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-400 transition-colors">
                                                <i class="fas fa-info-circle mr-1"></i> View
                                            </a>
                                            
                                            <form method="POST" action="staff-create-view-seminar.php" class="inline-block">
                                                <input type="hidden" name="action" value="restore_seminar">
                                                <input type="hidden" name="seminar_id" value="<?php echo $seminar['seminar_id']; ?>">
                                                <button type="submit" class="inline-flex items-center px-3 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors">
                                                    <i class="fas fa-undo-alt mr-1"></i> Restore
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <!-- END NEW ARCHIVE TAB CONTENT -->

            </div>

        </div> </div> <div id="image-selection-modal" class="hidden fixed inset-0 bg-gray-900 bg-opacity-80 overflow-y-auto h-full w-full z-50 transition-opacity duration-300 opacity-0" onclick="closeImageSelectionModal()">
        <div id="modal-content" class="relative top-1/2 -translate-y-1/2 mx-auto p-6 border w-11/12 max-w-4xl shadow-2xl rounded-xl bg-white transition-transform duration-300 scale-95" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b pb-3 mb-4">
                <h3 class="text-xl font-bold text-gray-800">Select Seminar Banner Image</h3>
                <button type="button" onclick="closeImageSelectionModal()" class="text-gray-400 hover:text-gray-700">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <input type="hidden" id="modal_context_tab">
            <input type="hidden" id="modal_selected_image_url">

            <div class="max-h-96 overflow-y-auto pr-2">
                
                <h4 class="text-lg font-semibold text-gray-700 mb-3">Choose a Default Image</h4>
                <div class="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-5 gap-4 mb-6">
                    <?php foreach ($available_images as $index => $image_path): ?>
                        <div class="relative">
                            <img src="<?php echo htmlspecialchars($image_path); ?>" 
                                alt="Default Image <?php echo $index + 1; ?>" 
                                class="image-card"
                                data-image-url="<?php echo htmlspecialchars($image_path); ?>"
                                onclick="selectImage(this)">
                            <i class="fas fa-check-circle text-indigo-600 absolute top-1 right-1 hidden text-xl bg-white rounded-full"></i>
                        </div>
                    <?php endforeach; ?>
                </div>

                <h4 class="text-lg font-semibold text-gray-700 mb-3 border-t pt-4">Upload Custom Banner</h4>
                <div id="custom-upload-card" class="image-upload-group p-4 border-2 border-dashed rounded-lg bg-gray-50">
                    <label for="seminar_banner_modal" class="block text-sm font-medium text-gray-700 mb-2">
                        Upload a new image file (JPG, PNG, GIF)
                    </label>
                    <input type="file" id="seminar_banner_modal" class="w-full p-2 border border-gray-300 rounded-md bg-white" accept="image/*" onchange="selectCustomUpload(this)">
                    <p id="custom-upload-status" class="mt-2 text-sm text-gray-500">No file selected. Click "Select" after choosing a file to use it.</p>
                </div>
            </div>

            <div class="mt-6 flex justify-end">
                <button type="button" onclick="confirmImageSelection()" class="px-6 py-2 bg-indigo-600 text-white font-medium rounded-md shadow-md hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                    <i class="fas fa-check-circle mr-2"></i> Select Image
                </button>
            </div>
        </div>
    </div>
    
    <!-- MODIFIED: This modal is no longer used by the "Details" button, but is kept for the "Archive" button -->
    <div id="archive-confirmation-modal" class="modal-backdrop fixed inset-0 bg-gray-900 bg-opacity-75 flex items-center justify-center p-4 transition-opacity duration-300 hidden" onclick="closeModal('archive-confirmation-modal')">
        <div id="archive-confirmation-modal-content" class="bg-white rounded-2xl shadow-2xl w-full max-w-lg transform transition-transform duration-300 scale-95" onclick="event.stopPropagation()">
            
            <div class="p-6">
                <div class="flex items-center space-x-4">
                    <div class="flex-shrink-0 w-12 h-12 flex items-center justify-center rounded-full bg-yellow-100">
                        <i class="fas fa-exclamation-triangle text-2xl text-yellow-600"></i>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold text-gray-900" id="archive-modal-title">Confirm Archive</h3>
                        <p class="text-sm text-gray-500" id="archive-modal-desc">This will move the seminar to the archive.</p>
                    </div>
                </div>

                <div class="mt-4 p-4 bg-yellow-50 border-l-4 border-yellow-500 text-yellow-700 rounded-md">
                    <p class="font-semibold mb-1" id="archive-modal-warning-text">Are you sure you want to archive the following seminar? It will be hidden from the main list.</p>
                    <p class="font-mono text-base font-bold" id="archive-seminar-title"></p>
                </div>

                <form id="confirm-archive-form" method="POST" action="staff-create-view-seminar.php" class="mt-6">
                    <input type="hidden" name="action" value="archive_seminar">
                    <input type="hidden" name="seminar_id" id="archive-seminar-id">
                    
                    <div class="flex justify-end space-x-3">
                        <button type="button" onclick="closeModal('archive-confirmation-modal')" class="px-4 py-2 text-sm font-medium rounded-md text-gray-700 bg-gray-200 hover:bg-gray-300 transition-colors">
                            Cancel
                        </button>
                        <button type="submit" id="archive-modal-submit-btn" class="px-4 py-2 text-sm font-medium rounded-md text-white bg-yellow-600 hover:bg-yellow-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500 transition-colors">
                            <i class="fas fa-archive mr-2"></i> Yes, Archive Seminar
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script>
        // Store PHP high_consumption_areas array in JavaScript
        const highConsumptionAreas = <?php echo json_encode($high_consumption_areas); ?>;

        function showTab(tabName) {
            // Update URL
            const url = new URL(window.location);
            url.searchParams.set('tab', tabName);
            // Preserve the scroll position
            const scrollPos = window.scrollY;
            url.searchParams.set('scroll_pos', scrollPos); 
            history.pushState({ tab: tabName, scrollPos: scrollPos }, '', url.toString());

            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.add('hidden');
            });

            // Deactivate all tab buttons
            document.querySelectorAll('.tab-button').forEach(button => {
                button.classList.remove('text-indigo-600', 'border-indigo-600');
                button.classList.add('hover:text-gray-600', 'hover:border-gray-300', 'border-transparent');
            });

            // Show the selected tab content
            const activeContent = document.getElementById(tabName + '-content');
            if (activeContent) {
                activeContent.classList.remove('hidden');
            }

            // Activate the selected tab button
            const activeButton = document.getElementById(tabName + '-tab');
            if (activeButton) {
                activeButton.classList.add('text-indigo-600', 'border-indigo-600');
                activeButton.classList.remove('hover:text-gray-600', 'hover:border-gray-300', 'border-transparent');
            }

            // Handle visibility of the Edit tab in the menu
            document.getElementById('edit-tab-li').classList.toggle('hidden', tabName !== 'edit');

            // Handle special tab actions
            if (tabName === 'attendance') {
                updateSeminarListButton(document.getElementById('current_seminar_id').value);
                // Ensure scanner starts only if a seminar is selected
                if (document.getElementById('current_seminar_id').value !== '0') {
                    // Start scanner function will be called on selection change or if redirected
                }
            } else {
                stopScanner(); // Stop scanner if moving away from attendance tab
            }

             // Restore scroll position only if coming from popstate (back/forward)
            const savedScrollPos = url.searchParams.get('scroll_pos');
            if (savedScrollPos) {
                 window.scrollTo(0, parseInt(savedScrollPos));
                 url.searchParams.delete('scroll_pos'); // Clean up scroll param after use
                 history.replaceState(null, '', url.toString());
            }
        }

        // --- IMAGE SELECTION MODAL FUNCTIONS ---
        function openImageSelectionModal(contextTab, initialUrl = null) {
            document.getElementById('modal_context_tab').value = contextTab;
            
            // Set initial selection
            let selectedUrl;
            if (contextTab === 'create') {
                selectedUrl = document.getElementById('selected_image_url_create').value;
            } else if (contextTab === 'edit' && initialUrl) {
                selectedUrl = initialUrl;
            } else {
                 // Fallback to the hidden input for the edit form if initialUrl is null
                 selectedUrl = document.getElementById('selected_image_url_edit').value;
            }
            document.getElementById('modal_selected_image_url').value = selectedUrl;

            // Reset custom upload elements
            const customFileInput = document.getElementById('seminar_banner_modal');
            customFileInput.value = '';
            updateCustomUploadStatus(null); 

            // Highlight the currently selected item (default image or custom upload card)
            document.querySelectorAll('.image-card').forEach(card => {
                const isSelected = card.getAttribute('data-image-url') === selectedUrl;
                card.classList.toggle('selected', isSelected);
                card.nextElementSibling.classList.toggle('hidden', !isSelected);
            });
            
            // Highlight custom upload card if the selected URL is CUSTOM_UPLOAD_PENDING or a custom path
            const isCustomSelected = selectedUrl === 'CUSTOM_UPLOAD_PENDING' || (selectedUrl && !isDefaultImage(selectedUrl));
            document.getElementById('custom-upload-card').classList.toggle('selected', isCustomSelected);


            // Show Modal with Animation
            const modal = document.getElementById('image-selection-modal');
            modal.classList.remove('hidden', 'opacity-0');
            modal.classList.add('opacity-100');
            modal.querySelector('#modal-content').classList.remove('scale-95');
            modal.querySelector('#modal-content').classList.add('scale-100');
            document.body.style.overflow = 'hidden';
        }

        function closeImageSelectionModal() {
            const modal = document.getElementById('image-selection-modal');
            modal.classList.remove('opacity-100');
            modal.querySelector('#modal-content').classList.remove('scale-100');
            modal.querySelector('#modal-content').classList.add('scale-95');
            
            setTimeout(() => {
                modal.classList.add('hidden');
                document.body.style.overflow = '';
            }, 300); 
        }

        function isDefaultImage(url) {
            const defaultImages = [
                <?php foreach ($available_images as $image_path): ?>
                    '<?php echo $image_path; ?>',
                <?php endforeach; ?>
            ];
            return defaultImages.includes(url);
        }

        function selectImage(element) {
            document.querySelectorAll('.image-card').forEach(card => {
                card.classList.remove('selected');
                card.nextElementSibling.classList.add('hidden');
            });
            document.getElementById('custom-upload-card').classList.remove('selected');
            
            element.classList.add('selected');
            element.nextElementSibling.classList.remove('hidden');
            document.getElementById('modal_selected_image_url').value = element.getAttribute('data-image-url');
            
            // Clear custom file input if a default image is selected
            document.getElementById('seminar_banner_modal').value = '';
            updateCustomUploadStatus(null);
        }

        function selectCustomUpload(fileInput) {
            const uploadCard = document.getElementById('custom-upload-card');
            
            // Deselect all default images
            document.querySelectorAll('.image-card').forEach(card => {
                card.classList.remove('selected');
                card.nextElementSibling.classList.add('hidden');
            });

            if (fileInput.files.length > 0) {
                // Select custom upload
                uploadCard.classList.add('selected');
                document.getElementById('modal_selected_image_url').value = 'CUSTOM_UPLOAD_PENDING';
                updateCustomUploadStatus(fileInput.files[0].name);
            } else {
                // If the user cleared the file input without selecting a default, default back to first option
                uploadCard.classList.remove('selected');
                document.getElementById('modal_selected_image_url').value = '<?php echo $available_images[0]; ?>';
                updateCustomUploadStatus(null);
                
                // Also visually select the first default image
                const firstDefault = document.querySelector('.image-card');
                if (firstDefault) {
                    firstDefault.classList.add('selected');
                    firstDefault.nextElementSibling.classList.remove('hidden');
                }
            }
        }

        function updateCustomUploadStatus(fileName) {
            const statusElement = document.getElementById('custom-upload-status');
            if (fileName) {
                statusElement.textContent = `File Ready: ${fileName}. Click 'Select Image' to confirm.`;
                statusElement.classList.remove('text-gray-500');
                statusElement.classList.add('text-green-600');
            } else {
                statusElement.textContent = 'No file selected. Click "Select" after choosing a file to use it.';
                statusElement.classList.remove('text-green-600');
                statusElement.classList.add('text-gray-500');
            }
        }

        function confirmImageSelection() {
            const contextTab = document.getElementById('modal_context_tab').value;
            const selectedUrl = document.getElementById('modal_selected_image_url').value;
            const customFileInput = document.getElementById('seminar_banner_modal');
            let previewElement, targetHiddenInput, targetFileInputName;
            
            if (contextTab === 'create') {
                previewElement = document.getElementById('banner_preview_create');
                targetHiddenInput = document.getElementById('selected_image_url_create');
                targetFileInputName = 'seminar_banner';
            } else { // 'edit'
                previewElement = document.getElementById('banner_preview_edit');
                targetHiddenInput = document.getElementById('selected_image_url_edit');
                targetFileInputName = 'seminar_banner_edit';
            }
            
            // 1. Update the hidden input in the form
            targetHiddenInput.value = selectedUrl;

            // 2. Update the hidden file input in the form
            let targetFileInput = document.querySelector(`input[name="${targetFileInputName}"]`);
            if (!targetFileInput) {
                // If it doesn't exist (because it's usually the one in the modal), we need to handle it.
                // For custom upload, we can't transfer the File object directly due to security.
                // The main form must read the file from the correct input.

                // FINAL SOLUTION: RENAME the modal's input to the correct name and move it to the form.
                
                // 1. Find the target form
                const targetForm = document.getElementById(contextTab + '-content').querySelector('form');
                
                // 2. Clear any old custom inputs (if switching between file and default)
                let existingMovedInput = targetForm.querySelector(`input[name="${targetFileInputName}"]`);
                if (existingMovedInput) { existingMovedInput.remove(); }
                
                // 3. Move the input from the modal to the form and rename it
                customFileInput.name = targetFileInputName;
                targetForm.appendChild(customFileInput);
                customFileInput.style.display = 'none'; // Keep it hidden

                // 4. Update the preview
                if (selectedUrl === 'CUSTOM_UPLOAD_PENDING' && customFileInput.files.length > 0) {
                    const reader = new FileReader();
                    reader.onload = function(e) { previewElement.src = e.target.result; };
                    reader.readAsDataURL(customFileInput.files[0]);
                } else {
                    // Not custom upload, so ensure the main form's file input is clear/non-existent 
                    let mainFormFileInput = targetForm.querySelector(`input[name="${targetFileInputName}"]`);
                    if (mainFormFileInput) { mainFormFileInput.value = ''; }
                    
                    // Reset the modal's file input name back (optional but good practice)
                    customFileInput.name = 'seminar_banner_modal';

                    // Update the preview using the selected URL
                    previewElement.src = selectedUrl;
                }
                 
            } else {
                 // For custom upload, we must handle the file input. Since the original form already has the file inputs
                 // named `seminar_banner` (create) and `seminar_banner_edit` (edit), we will keep those, 
                 // and the server logic relies on the hidden input.
                 
                if (selectedUrl === 'CUSTOM_UPLOAD_PENDING') {
                     // If selectedUrl is CUSTOM_UPLOAD_PENDING, we must use the file from the modal input.
                     const customFileInputModal = document.getElementById('seminar_banner_modal');
                     const targetForm = document.getElementById(contextTab + '-content').querySelector('form');
                     const targetFileInputName = contextTab === 'create' ? 'seminar_banner' : 'seminar_banner_edit';
                     
                     // Remove original form input (if present)
                     let existingFormFileInput = targetForm.querySelector(`input[name="${targetFileInputName}"]`);
                     if(existingFormFileInput) existingFormFileInput.remove();
                     
                     // Move and rename modal input
                     customFileInputModal.name = targetFileInputName;
                     customFileInputModal.style.display = 'none';
                     targetForm.appendChild(customFileInputModal);
                     
                     // Update the preview
                     const reader = new FileReader();
                     reader.onload = function(e) { previewElement.src = e.target.result; };
                     reader.readAsDataURL(customFileInputModal.files[0]);
                     
                 } else {
                      // Case: Default image selected OR custom upload cancelled/cleared.
                      
                      // Ensure the modal's file input is not used by renaming it back.
                      customFileInput.name = 'seminar_banner_modal'; // Ensure modal input has non-POST name
                      
                      // Clear the original form's file input to prevent accidental old file submission.
                      const targetFileInputName = contextTab === 'create' ? 'seminar_banner' : 'seminar_banner_edit';
                      let originalFormFileInput = document.querySelector(`input[name="${targetFileInputName}"]`);
                      if (originalFormFileInput) { originalFormFileInput.value = ''; }
                      
                      previewElement.src = selectedUrl;
                 }
            }
             
            closeImageSelectionModal();
        }
        // --- END IMAGE SELECTION MODAL FUNCTIONS ---

        function toggleOtherLocation(context) {
            const select = document.getElementById('location_' + context);
            const otherGroup = document.getElementById('other_location_group_' + context);
            const otherInput = document.getElementById('other_location_' + context);

            if (select.value === 'Other') {
                otherGroup.classList.remove('hidden');
                otherInput.setAttribute('required', 'required');
            } else {
                otherGroup.classList.add('hidden');
                otherInput.removeAttribute('required');
                otherInput.value = '';
            }
        }

        // --- ATTENDANCE SCANNER FUNCTIONS ---
        let html5QrCode = null;
        let qrCodeSuccessCallback = (decodedText, decodedResult) => {
            stopScanner();
            logAttendance(decodedText);
        };

        function startScanner() {
            const seminarId = document.getElementById('current_seminar_id').value;
            if (seminarId === '0') {
                alert('Please select a seminar first.');
                return;
            }
            
            const config = {
                fps: 10,
                qrbox: { width: 250, height: 250 },
                aspectRatio: 1.0,
                disableFlip: false
            };
            
            html5QrCode = new Html5Qrcode("reader");
            
            // Start scanning, requesting front camera first (user facing)
            Html5Qrcode.getCameras().then(devices => {
                if (devices && devices.length) {
                    // Try to find the back camera first (environment)
                    const backCamera = devices.find(device => device.label.toLowerCase().includes('back') || device.label.toLowerCase().includes('environment'));
                    const cameraId = backCamera ? backCamera.id : devices[0].id;
                    
                    html5QrCode.start(
                        cameraId, 
                        config, 
                        qrCodeSuccessCallback,
                        (errorMessage) => {
                            // Scan error
                        }
                    ).catch((err) => {
                        document.getElementById('scan-message').textContent = "Error: Could not start scanner. " + err;
                    });

                    // Update button states
                    document.getElementById('start-scanner-btn').disabled = true;
                    document.getElementById('stop-scanner-btn').disabled = false;
                    document.getElementById('scan-message').textContent = "Camera active. Point at a Resident ID Barcode/QR Code.";
                } else {
                    document.getElementById('scan-message').textContent = "Error: No camera found.";
                }
            }).catch(err => {
                 document.getElementById('scan-message').textContent = "Error accessing cameras: " + err;
            });
        }

        function stopScanner() {
            if (html5QrCode && html5QrCode.isScanning) {
                html5QrCode.stop().then((ignore) => {
                    document.getElementById('start-scanner-btn').disabled = false;
                    document.getElementById('stop-scanner-btn').disabled = true;
                    document.getElementById('scan-message').textContent = "Scanner stopped. Click Start Camera to resume.";
                }).catch((err) => {
                    // Stop failed, perhaps camera is already off
                });
            }
            html5QrCode = null;
        }

        function logAttendance(barcode) {
            const seminarId = document.getElementById('current_seminar_id').value;
            const messageElement = document.getElementById('scan-message');
            
            if (seminarId === '0') {
                messageElement.textContent = "Error: Please select a seminar before scanning.";
                return;
            }

            messageElement.textContent = "Processing barcode: " + barcode;
            messageElement.classList.remove('bg-green-100', 'bg-yellow-100', 'border-green-400', 'border-yellow-400');
            messageElement.classList.add('text-gray-700');

            fetch('staff-create-view-seminar.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `ajax_log=1&barcode=${encodeURIComponent(barcode)}&seminar_id=${encodeURIComponent(seminarId)}`
            })
            .then(response => response.json())
            .then(data => {
                const card = document.getElementById('scanner-status-card');
                
                messageElement.textContent = data.message;
                card.classList.remove('bg-white', 'border-gray-200');

                if (data.success) {
                    if (data.status === 'new_attendance') {
                        card.classList.add('bg-green-100', 'border-green-400');
                    } else if (data.status === 'attended') {
                        card.classList.add('bg-yellow-100', 'border-yellow-400');
                    }
                    
                    // Display user info in the card
                    if (data.user) {
                         let userCardHtml = `
                            <div class="flex items-center space-x-3 mt-2">
                                <img src="${data.user.profile_picture_path}" alt="Profile" class="w-12 h-12 object-cover rounded-full border-2 border-white shadow-md">
                                <div>
                                    <p class="text-base font-bold text-gray-800">${data.user.first_name} ${data.user.last_name}</p>
                                    <p class="text-sm text-gray-600">Area: ${data.user.area}</p>
                                </div>
                            </div>
                        `;
                        // Clear previous user info before adding new one
                        const prevUserInfo = card.querySelector('.flex.items-center.space-x-3');
                        if (prevUserInfo) prevUserInfo.remove();
                        messageElement.insertAdjacentHTML('afterend', userCardHtml);
                    }
                    
                    refreshAttendeesList(data.attendees);

                } else {
                    card.classList.add('bg-red-100', 'border-red-400');
                    // Clear previous user info if scan failed
                    const prevUserInfo = card.querySelector('.flex.items-center.space-x-3');
                    if (prevUserInfo) prevUserInfo.remove();
                }

                // Auto-start scanner again after a short delay for next scan
                setTimeout(() => {
                    startScanner();
                    messageElement.textContent = "Ready for next scan...";
                    card.classList.remove('bg-green-100', 'border-green-400', 'bg-yellow-100', 'border-yellow-400', 'bg-red-100', 'border-red-400');
                    card.classList.add('bg-white', 'border-gray-200');
                    const prevUserInfo = card.querySelector('.flex.items-center.space-x-3');
                    if (prevUserInfo) prevUserInfo.remove();
                }, 3000); 

            })
            .catch(error => {
                messageElement.textContent = `Communication Error: ${error}`;
                document.getElementById('scanner-status-card').classList.add('bg-red-100', 'border-red-400');
                
                // Auto-start scanner again after a delay
                setTimeout(() => {
                    startScanner();
                }, 3000); 
            });
        }

        function manualLog() {
            const barcode = document.getElementById('manual_barcode_input').value;
            if (barcode.trim() === "") {
                alert("Please enter a barcode or Resident ID.");
                return;
            }
            logAttendance(barcode);
            document.getElementById('manual_barcode_input').value = ''; // Clear input after logging
        }

        function refreshAttendeesList(attendeesData) {
            const listContainer = document.getElementById('attendees-list-container');
            const attendeeCount = document.getElementById('attendee-count');
            listContainer.innerHTML = ''; 

            attendeeCount.textContent = attendeesData.length;

            if (attendeesData.length === 0) {
                listContainer.innerHTML = '<p class="text-gray-500 text-sm text-center py-4">No attendees logged yet.</p>';
                return;
            }

            attendeesData.forEach(attendee => {
                const item = document.createElement('div');
                item.className = 'flex items-center justify-between p-3 bg-gray-50 rounded-lg border border-gray-200';
                item.innerHTML = `
                    <div class="flex items-center space-x-3">
                        <img src="${attendee.profile_picture_path}" alt="Profile" class="profile-thumb border-2 border-white shadow-sm">
                        <div>
                            <p class="text-sm font-semibold text-gray-800">${attendee.first_name} ${attendee.last_name}</p>
                            <p class="text-xs text-gray-500">Area: ${attendee.area}</p>
                        </div>
                    </div>
                    <span class="text-xs font-medium text-indigo-600">${attendee.formatted_time}</span>
                `;
                listContainer.appendChild(item);
            });
        }

        function updateSeminarListButton(seminarId) {
            const controls = document.getElementById('attendance_controls');
            const exportBtn = document.getElementById('export-csv-btn');
            
            if (seminarId !== '0') {
                controls.classList.remove('hidden');
                exportBtn.disabled = false;
                exportBtn.onclick = () => window.location.href = `staff-create-view-seminar.php?action=export_csv&seminar_id=${seminarId}`;
                
                // Fetch and display initial/updated attendee list
                fetchAttendees(seminarId);
                
                // If scanner is not running, start it automatically when a seminar is selected
                if (!html5QrCode || !html5QrCode.isScanning) {
                    startScanner();
                }

            } else {
                controls.classList.add('hidden');
                exportBtn.disabled = true;
                refreshAttendeesList([]); // Clear list
                stopScanner();
            }
        }
        
        function fetchAttendees(seminarId) {
            fetch('staff-create-view-seminar.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax_fetch_attendees=1&seminar_id=${encodeURIComponent(seminarId)}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    refreshAttendeesList(data.attendees);
                } else {
                    document.getElementById('attendees-list-container').innerHTML = `<p class="text-red-500 text-sm text-center py-4">Error loading attendees: ${data.message}</p>`;
                    document.getElementById('attendee-count').textContent = '0';
                }
            })
            .catch(error => {
                document.getElementById('attendees-list-container').innerHTML = `<p class="text-red-500 text-sm text-center py-4">Network Error: ${error}</p>`;
                document.getElementById('attendee-count').textContent = '0';
            });
        }
        
        // --- MODAL FUNCTIONS ---

        // Generic function to close any modal
        function closeModal(modalId) {
            const modal = document.getElementById(modalId);
            const modalContent = modal.querySelector('div[id$="-content"]'); // Finds the content div
            
            if (modalContent) {
                modalContent.classList.remove('scale-100');
                modalContent.classList.add('scale-95');
            }
            
            // Wait for transition to finish before hiding completely
            setTimeout(() => {
                modal.classList.add('hidden');
                document.body.style.overflow = '';
            }, 300); 
        }

        // --- NEW ARCHIVE CONFIRMATION MODAL FUNCTION ---
        function openArchiveModal(seminarId, seminarTitle) {
            const modal = document.getElementById('archive-confirmation-modal');
            
            // Populate hidden fields and title
            document.getElementById('archive-seminar-id').value = seminarId;
            document.getElementById('archive-seminar-title').textContent = seminarTitle;

            // Show Modal with Animation
            modal.classList.remove('hidden', 'opacity-0');
            modal.querySelector('#archive-confirmation-modal-content').classList.remove('scale-95');
            modal.querySelector('#archive-confirmation-modal-content').classList.add('scale-100');
            document.body.style.overflow = 'hidden';
        }
        // --- END NEW ARCHIVE CONFIRMATION MODAL FUNCTION ---


        // Fix for browser back/forward buttons
        window.addEventListener('popstate', function(event) {
            const urlParams = new URLSearchParams(window.location.search);
            const tab = urlParams.get('tab') || 'view';
            showTab(tab);
        });
        

        document.addEventListener('DOMContentLoaded', () => {
            // Sidebar toggle logic
            const sidebarToggle = document.getElementById('sidebar-toggle');
            const sidebar = document.getElementById('staff-sidebar');
            const overlay = document.getElementById('sidebar-overlay');

            if (sidebarToggle && sidebar && overlay) {
                sidebarToggle.addEventListener('click', () => {
                    sidebar.classList.remove('-translate-x-full');
                    overlay.classList.remove('hidden');
                    document.body.style.overflow = 'hidden';
                });
            }


            // Initialize the correct tab view on load
            showTab('<?php echo $active_tab; ?>');

            // Initialize Location field visibility on load for Edit tab
            <?php if ($active_tab === 'edit' && $edit_seminar && $is_other): ?>
                document.getElementById('other_location_group_edit').classList.remove('hidden');
            <?php endif; ?>
            
            // Check for attendance redirect parameters and process the scan
            const urlParams = new URLSearchParams(window.location.search);
            const redirectBarcode = urlParams.get('barcode');
            const redirectSeminarId = urlParams.get('seminar_id');
            
            if (redirectBarcode && redirectSeminarId) {
                // Set the select element and navigate to the attendance tab
                document.getElementById('current_seminar_id').value = redirectSeminarId;
                showTab('attendance');
                logAttendance(redirectBarcode); // This initiates the logging and list refresh
                // Clean the URL after processing
                history.replaceState(null, '', 'staff-create-view-seminar.php?tab=attendance');
            }
        });
        
    </script>
</body>
</html>
