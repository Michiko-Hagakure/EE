<?php
// admin-electricity-overview.php

// Display all types of errors
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
$admin_id = $_SESSION['user_id'];
$adminName = 'Admin User'; // Default fallback name

include 'db.php';

// 1. Fetch Admin Data (Name)
$stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
if ($userRow = $result->fetch_assoc()) {
    $adminName = $userRow['first_name'] . ' ' . $userRow['last_name'];
    $user_first_name = $userRow['first_name'];
}
$stmt->close();

 

// --- PHPMailer dependencies for email notification ---
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
// Ensure you have these files in your directory structure
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

// --- EXISTING: FUNCTION TO NOTIFY USER OF CORRECTION STATUS (RETAINED) ---
function send_correction_notification($conn, $request_id, $status) {
    
    // 1. Get all details needed for the email
    $stmt_get_details = $conn->prepare("
        SELECT 
            cr.reason, 
            cr.requested_at,
            u.first_name, 
            u.email,
            r.reading_date
        FROM correction_requests cr
        JOIN users u ON cr.user_id = u.user_id
        JOIN user_electricity_readings r ON cr.reading_id = r.reading_id
        WHERE cr.request_id = ?
    ");
    $stmt_get_details->bind_param("i", $request_id);
    $stmt_get_details->execute();
    $details = $stmt_get_details->get_result()->fetch_assoc();
    $stmt_get_details->close();

    if (!$details || empty($details['email'])) {
        error_log("Notification Error: Could not find user details or email for request_id: $request_id");
        return false;
    }
    
    $recipientName = $details['first_name'];
    $recipientEmail = $details['email'];
    $bill_month = date('F Y', strtotime($details['reading_date']));
    $reason = nl2br(htmlspecialchars($details['reason']));

    $mail = new PHPMailer(true);

    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com'; 
        $mail->SMTPAuth   = true;
        $mail->Username   = 'lgu1.infrastructureutilities@gmail.com'; 
        $mail->Password   = 'kpyv rwvp tmxw zvoq';                  
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        
        $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'LGU Energy Program Admin');
        $mail->addAddress($recipientEmail, $recipientName);
        $mail->isHTML(true); 

        // 2. Set content based on status
        if ($status === 'approved') {
            $mail->Subject = 'Your Correction Request Has Been Approved: ' . $bill_month;
            $mail->Body    = "
                <p>Dear {$recipientName},</p>
                <p>Good news! Your correction request for the electricity bill for <strong>{$bill_month}</strong> has been <strong>APPROVED</strong> by the administrator.</p>
                <p>Your records on the dashboard have been updated with the new information you provided.</p>
                <hr>
                <p><strong>Original Reason for Request:</strong></p>
                <blockquote style='border-left: 4px solid #ccc; padding-left: 10px; margin-left: 5px; font-style: italic;'>
                    {$reason}
                </blockquote>
                <hr>
                <p>Thank you for helping us keep the data accurate.</p>
                <p>Sincerely,</p>
                <p>LGU Administration</p>
            ";
        } else { // 'rejected'
             $mail->Subject = 'Your Correction Request Has Been Rejected: ' . $bill_month;
             $mail->Body    = "
                <p>Dear {$recipientName},</p>
                <p>Your correction request for the electricity bill for <strong>{$bill_month}</strong> has been reviewed by the administrator and was <strong>REJECTED</strong>.</p>
                <p>Your original submission data for that month will be kept. No changes have been made to your record.</p>
                <hr>
                <p><strong>Original Reason for Request:</strong></p>
                <blockquote style='border-left: 4px solid #ccc; padding-left: 10px; margin-left: 5px; font-style: italic;'>
                    {$reason}
                </blockquote>
                <hr>
                <p>If you believe this is in error or have further questions, please contact the Barangay Administration directly.</p>
                <p>Sincerely,</p>
                <p>LGU Administration</p>
            ";
        }

        $mail->send();
        return true;

    } catch (Exception $e) {
        error_log("Mailer Error for request_id $request_id: {$mail->ErrorInfo}");
        return false;
    }
}
// --- END EXISTING FUNCTION ---


// --- NEW: EXPORT CORRECTION REQUESTS TO CSV ---
if (isset($_GET['export_corrections']) && $_GET['export_corrections'] === 'csv') {
    if (!$conn) { include 'db.php'; }

    // Set headers for CSV download
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="pending_correction_requests_' . date('Ymd_His') . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');

    // 1. Define CSV headers
    fputcsv($output, [
        'Request ID', 'Resident Name', 'Resident Email', 'Requested At', 
        'Old Reading Date', 'Old kWh', 'Old Bill Amount', 
        'Requested Reading Date', 'Requested kWh', 'Requested Bill Amount', 
        'Reason', 'New File 1 Path', 'New File 2 Path'
    ]);

    // 2. Fetch ALL pending requests (unfiltered)
    $stmt_csv = $conn->prepare("
        SELECT 
            cr.request_id, cr.requested_at, cr.requested_kwh, cr.requested_bill_amount, cr.requested_reading_date,
            cr.reason, cr.new_bill_file_path_1, cr.new_bill_file_path_2,
            u.first_name, u.last_name, u.email,
            r.meter_reading AS old_kwh, 
            r.bill_amount AS old_bill, 
            r.reading_date AS old_date
        FROM correction_requests cr
        JOIN users u ON cr.user_id = u.user_id
        JOIN user_electricity_readings r ON cr.reading_id = r.reading_id
        WHERE cr.status = 'pending'
        ORDER BY cr.requested_at ASC
    ");
    
    $stmt_csv->execute();
    $result_csv = $stmt_csv->get_result();

    // 3. Write data to CSV
    while ($row = $result_csv->fetch_assoc()) {
        fputcsv($output, [
            $row['request_id'],
            $row['first_name'] . ' ' . $row['last_name'],
            $row['email'],
            $row['requested_at'],
            $row['old_date'],
            $row['old_kwh'],
            $row['old_bill'],
            $row['requested_reading_date'],
            $row['requested_kwh'],
            $row['requested_bill_amount'],
            $row['reason'],
            $row['new_bill_file_path_1'],
            $row['new_bill_file_path_2']
        ]);
    }

    fclose($output);
    $stmt_csv->close();
    $conn->close(); 
    exit;
}
// --- END NEW: EXPORT CORRECTION REQUESTS TO CSV ---


// --- NEW AJAX: APPROVE ALL CORRECTION REQUESTS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'approve_all_corrections') {
    if (!$conn) { include 'db.php'; }

    // 1. Fetch ALL pending requests to process
    $stmt_get_all = $conn->prepare("SELECT * FROM correction_requests WHERE status = 'pending'");
    $stmt_get_all->execute();
    $all_requests = $stmt_get_all->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_get_all->close();

    $success_count = 0;
    $error_count = 0;
    $total_to_process = count($all_requests);
    
    // Use a single transaction for the batch operation
    $conn->begin_transaction();
    
    foreach ($all_requests as $request) {
        $request_id = $request['request_id'];
        
        try {
            // 2. Build the UPDATE query for user_electricity_readings
            $updates = [];
            $params = [];
            $types = "";
            
            // --- Collect all requested changes ---
            if ($request['requested_kwh'] !== null) {
                $updates[] = "meter_reading = ?";
                $params[] = $request['requested_kwh'];
                $types .= "d";
            }
            if ($request['requested_bill_amount'] !== null) {
                $updates[] = "bill_amount = ?";
                $params[] = $request['requested_bill_amount'];
                $types .= "d";
            }
            if ($request['requested_reading_date'] !== null) {
                $updates[] = "reading_date = ?";
                $params[] = $request['requested_reading_date'];
                $types .= "s";
            }
            if ($request['new_bill_file_path_1'] !== null) {
                $updates[] = "bill_file_path_1 = ?";
                $params[] = $request['new_bill_file_path_1'];
                $types .= "s";
            }
            if ($request['new_bill_file_path_2'] !== null) {
                $updates[] = "bill_file_path_2 = ?";
                $params[] = $request['new_bill_file_path_2'];
                $types .= "s";
            }
            
            if (!empty($updates)) {
                $updates[] = "correction_status = 'corrected'"; // Mark as corrected
                
                $sql_update = "UPDATE user_electricity_readings SET " . implode(", ", $updates) . " WHERE reading_id = ?";
                $params[] = $request['reading_id'];
                $types .= "i";
                
                $stmt_update = $conn->prepare($sql_update);
                $stmt_update->bind_param($types, ...$params); 
                $stmt_update->execute();
                $stmt_update->close();
            }
            
            // 3. Update the correction_requests table status
            $stmt_status = $conn->prepare("UPDATE correction_requests SET status = 'approved', reviewed_at = NOW() WHERE request_id = ?");
            $stmt_status->bind_param("i", $request_id);
            $stmt_status->execute();
            $stmt_status->close();
            
            $success_count++;
            
            // --- Send Email Notification ---
            send_correction_notification($conn, $request_id, 'approved');

        } catch (Exception $e) {
            error_log("Batch Approval Error for request_id {$request_id}: " . $e->getMessage());
            $error_count++;
        }
    }
    
    $conn->commit(); 

    header('Content-Type: application/json');
    if ($error_count === 0) {
        $msg = $total_to_process > 0 ? "Successfully approved all {$success_count} pending correction requests. Email notifications sent." : "No pending correction requests to approve.";
        echo json_encode(['success' => true, 'message' => $msg]);
    } else {
        echo json_encode(['success' => false, 'message' => "Batch approval completed with {$success_count} successes and {$error_count} errors. Check error logs for details."]);
    }
    exit;
}
// --- END NEW AJAX: APPROVE ALL CORRECTION REQUESTS ---


// --- AJAX: SEND REMINDERS LOGIC (Unchanged) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_reminders') {
    
    if (!$conn) { include 'db.php'; }

    $stmt_non_participants_email = $conn->prepare("
        SELECT u.user_id, u.first_name, u.email
        FROM users u
        LEFT JOIN user_electricity_readings r ON u.user_id = r.user_id
        WHERE u.user_role = 'resident' AND r.user_id IS NULL AND u.email IS NOT NULL AND u.email != ''
    ");
    
    $non_participants_for_email = [];
    if ($stmt_non_participants_email) {
        $stmt_non_participants_email->execute();
        $result_non_participants_email = $stmt_non_participants_email->get_result();
        while ($row = $result_non_participants_email->fetch_assoc()) {
            $non_participants_for_email[] = $row;
        }
        $stmt_non_participants_email->close();
    }
    
    $success_count = 0;
    $total_count = count($non_participants_for_email);
    $error_details = [];

    if ($total_count > 0) {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com'; 
            $mail->SMTPAuth   = true;
            $mail->Username   = 'lgu1.infrastructureutilities@gmail.com'; 
            $mail->Password   = 'kpyv rwvp tmxw zvoq';                  
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;
            
            $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'LGU Energy Program Admin');
            $mail->isHTML(true); 
            $mail->Subject = 'URGENT REMINDER: Submit Your Latest Electricity Bill Reading';
            $base_body = "<p>Dear Resident,</p><p>This is a friendly but important reminder from the LGU Energy Program Administration.</p><p>We noticed that you have not yet submitted your latest MERALCO electricity bill reading (kWh consumption and amount).</p><p>Your participation is crucial for accurate community-wide energy consumption analysis and program improvements.</p><p><strong>Please log in to your dashboard and upload your bill as soon as possible:</strong></p><p><a href=\"http://localhost/capri/resident-electricity-dashboard.php\" style=\"background-color:#faae2b; color:#00473e; padding: 10px 20px; text-decoration: none; border-radius: 5px; font-weight: bold;\">Upload My Bill Now</a></p><p>Thank you for your cooperation in helping us build a more energy-efficient community.</p><p>Sincerely,</p><p>LGU Administration</p>";

            foreach ($non_participants_for_email as $resident) {
                try {
                    $mail->clearAddresses();
                    $mail->addAddress($resident['email'], $resident['first_name']);
                    $mail->Body    = $base_body;
                    $mail->send();
                    $success_count++;
                } catch (Exception $e) {
                    $error_details[] = "Email to {$resident['email']} failed. Mailer Error: {$mail->ErrorInfo}";
                    continue; 
                }
            }

        } catch (Exception $e) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => "Mailer setup failed. Please check your SMTP configuration: {$e->getMessage()}"]);
            exit;
        }
    }

    header('Content-Type: application/json');
    if ($success_count > 0 || $total_count === 0) {
        $msg = $total_count === 0 ? "No non-participating residents found to send reminders to." : "Successfully sent reminders to {$success_count} out of {$total_count} residents.";
        echo json_encode(['success' => true, 'message' => $msg]);
    } else {
        echo json_encode(['success' => false, 'message' => "All emails failed to send. Check mailer configuration and error logs. First error: " . $error_details[0] ?? ""]);
    }
    exit;
}

// --- MODIFIED AJAX: REVIEW CORRECTION REQUEST (Unchanged logic, retained for single review) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'review_correction') {
    
    if (!$conn) { include 'db.php'; }
    
    $request_id = (int)$_POST['request_id'];
    $review_action = $_POST['review_action']; // 'approve' or 'reject'
    
    if (empty($request_id) || !in_array($review_action, ['approve', 'reject'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Invalid action or request ID.']);
        exit;
    }
    
    $conn->begin_transaction();
    
    try {
        if ($review_action === 'approve') {
            // 1. Get the requested changes
            $stmt_get = $conn->prepare("SELECT * FROM correction_requests WHERE request_id = ? AND status = 'pending'");
            $stmt_get->bind_param("i", $request_id);
            $stmt_get->execute();
            $request = $stmt_get->get_result()->fetch_assoc();
            $stmt_get->close();
            
            if (!$request) {
                throw new Exception("Request not found or already reviewed.");
            }
            
            // 2. Build the UPDATE query for user_electricity_readings
            $updates = [];
            $params = [];
            $types = "";
            
            if ($request['requested_kwh'] !== null) {
                $updates[] = "meter_reading = ?";
                $params[] = $request['requested_kwh'];
                $types .= "d";
            }
            if ($request['requested_bill_amount'] !== null) {
                $updates[] = "bill_amount = ?";
                $params[] = $request['requested_bill_amount'];
                $types .= "d";
            }
            if ($request['requested_reading_date'] !== null) {
                $updates[] = "reading_date = ?";
                $params[] = $request['requested_reading_date'];
                $types .= "s";
            }
            if ($request['new_bill_file_path_1'] !== null) {
                $updates[] = "bill_file_path_1 = ?";
                $params[] = $request['new_bill_file_path_1'];
                $types .= "s";
            }
            if ($request['new_bill_file_path_2'] !== null) {
                $updates[] = "bill_file_path_2 = ?";
                $params[] = $request['new_bill_file_path_2'];
                $types .= "s";
            }
            
            if (!empty($updates)) {
                $updates[] = "correction_status = 'corrected'"; // Mark as corrected
                
                $sql_update = "UPDATE user_electricity_readings SET " . implode(", ", $updates) . " WHERE reading_id = ?";
                $params[] = $request['reading_id'];
                $types .= "i";
                
                $stmt_update = $conn->prepare($sql_update);
                $stmt_update->bind_param($types, ...$params);
                if (!$stmt_update->execute()) {
                    throw new Exception("Failed to update user reading: " . $stmt_update->error);
                }
                $stmt_update->close();
            }
            
            // 3. Update the correction_requests table
            $stmt_status = $conn->prepare("UPDATE correction_requests SET status = 'approved', reviewed_at = NOW() WHERE request_id = ?");
            $stmt_status->bind_param("i", $request_id);
            if (!$stmt_status->execute()) {
                throw new Exception("Failed to update request status: " . $stmt_status->error);
            }
            $stmt_status->close();
            
            $conn->commit();
            
            // --- Send Email Notification ---
            $email_sent = send_correction_notification($conn, $request_id, 'approved');
            $message = 'Correction request approved and record updated.';
            if (!$email_sent) {
                $message .= ' NOTE: Failed to send notification email to resident.';
            }
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => $message]);
            
        } else {
            // Action is 'reject'
            $stmt_status = $conn->prepare("UPDATE correction_requests SET status = 'rejected', reviewed_at = NOW() WHERE request_id = ?");
            $stmt_status->bind_param("i", $request_id);
            if (!$stmt_status->execute()) {
                throw new Exception("Failed to reject request: " . $stmt_status->error);
            }
            $stmt_status->close();
            
            $conn->commit();
            
            // --- Send Email Notification ---
            $email_sent = send_correction_notification($conn, $request_id, 'rejected');
            $message = 'Correction request rejected.';
            if (!$email_sent) {
                $message .= ' NOTE: Failed to send notification email to resident.';
            }
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => $message]);
        }
        
    } catch (Exception $e) {
        $conn->rollback();
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'An error occurred: ' . $e->getMessage()]);
    }
    
    exit;
}
// --- END AJAX LOGIC ---


$area_consumption_data = [];
$participation_data = ['total_residents' => 0, 'active_participants' => 0, 'participation_rate' => 0];
$top_areas = [];
$non_participants = [];
$correction_requests = []; 

// --- 1. Fetch Area Consumption Data --- (Unchanged)
$stmt_area_consumption = $conn->prepare("
    SELECT u.area, AVG(r.meter_reading) AS avg_kwh, AVG(r.bill_amount) AS avg_bill
    FROM user_electricity_readings r
    JOIN users u ON r.user_id = u.user_id
    WHERE u.user_role = 'resident'
    GROUP BY u.area ORDER BY u.area
");
if ($stmt_area_consumption) {
    $stmt_area_consumption->execute();
    $result_consumption = $stmt_area_consumption->get_result();
    while ($row = $result_consumption->fetch_assoc()) {
        $area_consumption_data[] = $row;
    }
    $stmt_area_consumption->close();
}

// --- 2. Calculate Dashboard Statistics --- (Unchanged)
$stmt_total_residents = $conn->prepare("SELECT COUNT(user_id) AS total FROM users WHERE user_role = 'resident'");
if ($stmt_total_residents) {
    $stmt_total_residents->execute();
    $participation_data['total_residents'] = (int)$stmt_total_residents->get_result()->fetch_assoc()['total'];
    $stmt_total_residents->close();
}
$stmt_active_participants = $conn->prepare("
    SELECT COUNT(DISTINCT u.user_id) AS active_count
    FROM users u JOIN user_electricity_readings r ON u.user_id = r.user_id
    WHERE u.user_role = 'resident'
");
if ($stmt_active_participants) {
    $stmt_active_participants->execute();
    $participation_data['active_participants'] = (int)$stmt_active_participants->get_result()->fetch_assoc()['active_count'];
    $stmt_active_participants->close();
}
$total = $participation_data['total_residents'];
$active = $participation_data['active_participants'];
if ($total > 0) {
    $participation_data['participation_rate'] = ($active / $total) * 100;
}


// --- 3. Fetch Top Consuming Areas (MODIFIED for Priority Score) ---

// Step 3a: Get all relevant area data
$stmt_top_areas_data = $conn->prepare("
    SELECT 
        u.area, 
        AVG(r.meter_reading) AS avg_kwh, 
        AVG(r.bill_amount) AS avg_bill,
        COUNT(DISTINCT u.user_id) AS participants_count
    FROM user_electricity_readings r
    JOIN users u ON r.user_id = u.user_id
    WHERE u.user_role = 'resident'
    GROUP BY u.area
");

$all_area_metrics = [];
if ($stmt_top_areas_data) {
    $stmt_top_areas_data->execute();
    $result_metrics = $stmt_top_areas_data->get_result();
    while ($row = $result_metrics->fetch_assoc()) {
        // Calculate the Priority Score: Average kWh * Number of Participants
        $row['priority_score'] = $row['avg_kwh'] * $row['participants_count'];
        $all_area_metrics[] = $row;
    }
    $stmt_top_areas_data->close();
}

// Step 3b: Sort by Priority Score
usort($all_area_metrics, function($a, $b) {
    // Sort descending by priority_score
    return $b['priority_score'] <=> $a['priority_score'];
});

// Step 3c: Select the top 5 areas
$top_areas = array_slice($all_area_metrics, 0, 5);
// --- END MODIFIED FETCHING FOR PRIORITY SCORE ---


// --- 4. Fetch Non-Participating Residents --- (Unchanged)
$stmt_non_participants = $conn->prepare("
    SELECT u.user_id, u.bar_code, u.first_name, u.last_name, u.email, u.area, u.street
    FROM users u
    LEFT JOIN user_electricity_readings r ON u.user_id = r.user_id
    WHERE u.user_role = 'resident' AND r.user_id IS NULL
    ORDER BY u.area, u.street, u.first_name
");
if ($stmt_non_participants) {
    $stmt_non_participants->execute();
    $result_non_participants = $stmt_non_participants->get_result();
    while ($row = $result_non_participants->fetch_assoc()) {
        $non_participants[] = $row;
    }
    $stmt_non_participants->close();
}

// --- 5. Fetch Pending Correction Requests (MODIFIED for search) ---
$search_query = isset($_GET['search_corrections']) ? trim($_GET['search_corrections']) : '';
$correction_requests = [];

$sql_corrections = "
    SELECT 
        cr.*, 
        u.first_name, u.last_name, u.email,
        r.meter_reading AS old_kwh, 
        r.bill_amount AS old_bill, 
        r.reading_date AS old_date
    FROM correction_requests cr
    JOIN users u ON cr.user_id = u.user_id
    JOIN user_electricity_readings r ON cr.reading_id = r.reading_id
    WHERE cr.status = 'pending'
";

// Add search condition
$params = [];
$types = "";

if (!empty($search_query)) {
    // Search by first name, last name, or email
    $sql_corrections .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)";
    $like_term = "%" . $search_query . "%";
    $params[] = $like_term;
    $params[] = $like_term;
    $params[] = $like_term;
    $types .= "sss";
}

$sql_corrections .= " ORDER BY cr.requested_at ASC";

$stmt_corrections = $conn->prepare($sql_corrections);

if ($stmt_corrections) {
    if (!empty($params)) {
        // Use splat operator to bind dynamic parameters
        $stmt_corrections->bind_param($types, ...$params); 
    }
    $stmt_corrections->execute();
    $result_corrections = $stmt_corrections->get_result();
    while ($row = $result_corrections->fetch_assoc()) {
        $correction_requests[] = $row;
    }
    $stmt_corrections->close();
}
// --- END MODIFIED FETCHING ---


$conn->close();

// Prepare data for Chart.js
$area_labels = array_column($area_consumption_data, 'area');
$avg_kwh_data = array_column($area_consumption_data, 'avg_kwh');
$avg_bill_data = array_column($area_consumption_data, 'avg_bill');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Electricity Overview</title>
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
                        'lgu-highlight': '#faae2b',
                        'lgu-tertiary': '#fa5246', 
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .main-content { transition: margin-left 0.3s ease-in-out; }
        @media (min-width: 1024px) { .main-content { margin-left: 16rem; } }
        .dashboard-card { background-color: white; padding: 1.5rem; border-radius: 0.75rem; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); border: 1px solid #00332c; }
        .scrollable-list { max-height: 450px; overflow-y: auto; }
        .modal { position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0, 0, 0, 0.5); display: none; align-items: center; justify-content: center; padding: 1rem; }
        .formal-modal-content { background-color: white; border-radius: 0.75rem; max-width: 90%; width: 500px; box-shadow: 0 10px 15px rgba(0, 0, 0, 0.2); padding: 2rem; text-align: center; position: relative; }
        /* Correction request table styles */
        .correction-table td { padding: 0.75rem 1rem; vertical-align: top; }
        .correction-table .label { font-size: 0.75rem; color: #475d5b; text-transform: uppercase; }
        .correction-table .value { font-weight: 600; color: #00473e; }
        .correction-table .value-old { color: #475d5b; text-decoration: line-through; }
        .correction-table .value-new { color: #fa5246; font-weight: 700; }
    </style>
</head>
<body class="bg-lgu-bg font-sans antialiased">
    <?php include 'admin-sidebar.php'; ?>

    <div class="lg:ml-72 pt-24 p-4 md:pt-4 md:p-8">
        <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
            <div class="flex items-center px-5 py-4">
                <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                    <i class="fa-solid fa-bars-staggered text-xl"></i>
                </button>

                <div class="space-y-1"> 
                    <h1 class="text-md font-bold text-white tracking-tight">
                        Electricity<span class="text-lgu-accent">Monitoring</span>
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

            <section class="hidden md:block mb-6 pt-4 lg:mt-0">
                <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                        <div>
                            <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Admin Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Electricity <span class="text-[#faae2b]">Consumption</span> Overview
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

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8 md:mt-4">
            <div class="dashboard-card border-l-4 border-lgu-headline">
                <p class="text-sm font-medium text-lgu-paragraph">Total Registered Residents</p>
                <p class="text-3xl font-bold text-lgu-headline mt-1"><?php echo number_format($participation_data['total_residents']); ?></p>
            </div>
            <div class="dashboard-card border-l-4 border-lgu-headline">
                <p class="text-sm font-medium text-lgu-paragraph">Active Participants (Submitted Bills)</p>
                <p class="text-3xl font-bold text-lgu-headline mt-1"><?php echo number_format($participation_data['active_participants']); ?></p>
            </div>
            <div class="dashboard-card border-l-4 border-lgu-headline">
                <p class="text-sm font-medium text-lgu-paragraph">Program Participation Rate</p>
                <p class="text-3xl font-bold text-lgu-highlight mt-1"><?php echo number_format($participation_data['participation_rate'], 1); ?>%</p>
            </div>
        </div>
        
        <div class="grid grid-cols-1 gap-6 mb-8">
            <div class="lg:col-span-3 dashboard-card">
                <h2 class="text-xl font-bold text-lgu-headline mb-4 flex items-center">
                     Pending Correction Requests (<?php echo count($correction_requests); ?>)
                     <?php if (!empty($search_query)): ?>
                        <span class="ml-3 text-sm font-normal text-lgu-paragraph">(Filtered by: "<?php echo htmlspecialchars($search_query); ?>")</span>
                     <?php endif; ?>
                </h2>

                <div class="flex flex-col md:flex-row justify-between items-center mb-6 space-y-4 md:space-y-0 md:space-x-4">
                    <form method="GET" class="w-full md:w-1/3 flex space-x-2">
                        <input type="text" name="search_corrections" id="search_corrections" placeholder="Search by name or email..." 
                               class="flex-1 p-2 border border-gray-300 rounded-lg focus:ring-lgu-button focus:border-lgu-button" 
                               value="<?php echo htmlspecialchars($search_query); ?>">
                        <button type="submit" class="p-2 bg-lgu-headline text-white rounded-lg hover:bg-lgu-stroke transition">
                            <i class="fas fa-search"></i>
                        </button>
                        <?php if (!empty($search_query)): ?>
                            <a href="admin-electricity-overview.php" class="p-2 bg-gray-300 text-lgu-headline rounded-lg hover:bg-gray-400 transition" title="Clear Search">
                                <i class="fas fa-times"></i>
                            </a>
                        <?php endif; ?>
                    </form>

                    <div class="flex space-x-3">
                        <a href="admin-electricity-overview.php?export_corrections=csv" class="py-2 px-4 rounded-md bg-green-600 text-white font-bold hover:bg-green-700 transition-colors shadow-md flex items-center">
                            <i class="fas fa-file-csv mr-2"></i> Export to CSV
                        </a>
                        <button id="approveAllBtn" type="button" class="py-2 px-4 rounded-md bg-lgu-tertiary text-white font-bold hover:bg-red-600 transition-colors shadow-md flex items-center disabled:opacity-50" <?php echo count($correction_requests) === 0 ? 'disabled' : ''; ?>>
                            <i class="fas fa-check-double mr-2"></i> Approve All (<?php echo count($correction_requests); ?>)
                        </button>
                    </div>
                </div>
                <?php if (empty($correction_requests)): ?>
                <div class="p-6 text-center text-green-600 bg-green-50 rounded-lg border border-dashed border-green-300">
                    <i class="fas fa-check-double text-2xl mb-2"></i>
                    <p class="font-semibold">No pending correction requests <?php echo !empty($search_query) ? 'matching your search' : 'from residents'; ?>.</p>
                </div>
                <?php else: ?>
                <div class="scrollable-list border rounded-lg shadow-inner">
                    <table class="min-w-full divide-y divide-gray-200 correction-table">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-bold text-lgu-headline uppercase tracking-wider">Resident</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-lgu-headline uppercase tracking-wider">Original Reading</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-lgu-headline uppercase tracking-wider">Requested Changes</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-lgu-headline uppercase tracking-wider">Reason</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-lgu-headline uppercase tracking-wider">New Files</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-lgu-headline uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($correction_requests as $req): ?>
                            <tr id="request-row-<?php echo $req['request_id']; ?>" class="hover:bg-gray-50">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="value"><?php echo htmlspecialchars($req['first_name'] . ' ' . $req['last_name']); ?></span>
                                    <br>
                                    <span class="text-sm text-blue-600 hover:text-blue-800"><a href="mailto:<?php echo htmlspecialchars($req['email']); ?>"><?php echo htmlspecialchars($req['email']); ?></a></span>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="label">Date:</span> <span class="value"><?php echo htmlspecialchars(date('M j, Y', strtotime($req['old_date']))); ?></span><br>
                                    <span class="label">kWh:</span> <span class="value"><?php echo number_format($req['old_kwh'], 2); ?></span><br>
                                    <span class="label">Bill:</span> <span class="value">PHP <?php echo number_format($req['old_bill'], 2); ?></span>
                                </td>
                                <td class="px-6 py-4">
                                    <?php if ($req['requested_reading_date']): ?>
                                        <span class="label">Date:</span> <span class="value-old"><?php echo htmlspecialchars(date('M j, Y', strtotime($req['old_date']))); ?></span> <i class="fas fa-arrow-right text-xs"></i> <span class="value-new"><?php echo htmlspecialchars(date('M j, Y', strtotime($req['requested_reading_date']))); ?></span><br>
                                    <?php endif; ?>
                                    <?php if ($req['requested_kwh']): ?>
                                        <span class="label">kWh:</span> <span class="value-old"><?php echo number_format($req['old_kwh'], 2); ?></span> <i class="fas fa-arrow-right text-xs"></i> <span class="value-new"><?php echo number_format($req['requested_kwh'], 2); ?></span><br>
                                    <?php endif; ?>
                                    <?php if ($req['requested_bill_amount']): ?>
                                        <span class="label">Bill:</span> <span class="value-old">PHP <?php echo number_format($req['old_bill'], 2); ?></span> <i class="fas fa-arrow-right text-xs"></i> <span class="value-new">PHP <?php echo number_format($req['requested_bill_amount'], 2); ?></span><br>
                                    <?php endif; ?>
                                    <?php if (!$req['requested_reading_date'] && !$req['requested_kwh'] && !$req['requested_bill_amount']) echo '<span class="text-xs text-gray-500">No value changes</span>'; ?>
                                </td>
                                <td class="px-6 py-4 text-sm text-lgu-paragraph max-w-xs whitespace-normal break-words">
                                    <?php echo nl2br(htmlspecialchars($req['reason'])); ?>
                                </td>
                                <td class="px-6 py-4 text-sm">
                                    <?php if ($req['new_bill_file_path_1']): ?>
                                        <a href="<?php echo htmlspecialchars($req['new_bill_file_path_1']); ?>" target="_blank" class="text-blue-600 hover:underline">New File 1 <i class="fas fa-external-link-alt text-xs"></i></a><br>
                                    <?php endif; ?>
                                    <?php if ($req['new_bill_file_path_2']): ?>
                                        <a href="<?php echo htmlspecialchars($req['new_bill_file_path_2']); ?>" target="_blank" class="text-blue-600 hover:underline">New File 2 <i class="fas fa-external-link-alt text-xs"></i></a>
                                    <?php endif; ?>
                                    <?php if (!$req['new_bill_file_path_1'] && !$req['new_bill_file_path_2']) echo '<span class="text-xs text-gray-500">No new files</span>'; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <button type="button" class="review-request-btn py-1 px-3 rounded-md bg-green-500 text-white font-bold hover:bg-green-600" data-action="approve" data-id="<?php echo $req['request_id']; ?>">
                                        <i class="fas fa-check"></i> Approve
                                    </button>
                                    <button type="button" class="review-request-btn py-1 px-3 rounded-md bg-lgu-tertiary text-white font-bold hover:bg-red-600 mt-2" data-action="reject" data-id="<?php echo $req['request_id']; ?>">
                                        <i class="fas fa-times"></i> Reject
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 mb-8">
            <div class="dashboard-card">
                <h2 class="text-xl font-bold text-lgu-headline mb-4 flex items-center">
                 Household Power Consumption by Area
                </h2>
                <div class="h-96">
                    <canvas id="areaConsumptionChart"></canvas>
                    <p id="area-consumption-no-data" class="text-center text-gray-500 mt-10" style="display: none;">No consumption data submitted yet.</p>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
            
            <div class="lg:col-span-1 dashboard-card">
                <h2 class="text-xl font-bold text-lgu-headline mb-4 flex items-center">
                     Top Areas need for seminar
                </h2>
                <ul class="space-y-3">
                    <?php if (empty($top_areas)): ?>
                    <li class="p-3 bg-gray-50 rounded-lg text-lgu-paragraph">No areas to display.</li>
                    <?php else: ?>
                    <?php foreach ($top_areas as $index => $area): ?>
                    <li class="p-3 rounded-lg border-l-4 <?php echo $index === 0 ? 'border-lgu-tertiary bg-red-100/30' : 'border-lgu-button bg-lgu-bg'; ?> shadow">
                        <span class="text-lg font-bold text-lgu-headline"> <?php echo htmlspecialchars($area['area']); ?></span>
                        <div class="flex justify-between text-sm mt-1">
                            <span class="text-lgu-paragraph">Avg. kWh: </span>
                            <span class="font-semibold text-lgu-headline"><?php echo number_format($area['avg_kwh'], 2); ?> kWh</span>
                        </div>
                        <div class="flex justify-between text-xs">
                            <span class="text-lgu-paragraph">Participants:</span>
                            <span class="font-semibold text-lgu-headline"><?php echo number_format($area['participants_count']); ?></span>
                        </div>
                         <div class="flex justify-between text-xs mt-1 border-t border-gray-200 pt-1">
                            <span class="text-lgu-paragraph font-bold">Priority Score:</span>
                            <span class="font-bold text-lgu-tertiary"><?php echo number_format($area['priority_score'], 0); ?></span>
                        </div>
                    </li>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="lg:col-span-2 dashboard-card">
                <div class="flex justify-between items-center mb-4">
                    <h2 class="text-xl font-bold text-lgu-headline flex items-center">
                    Inactive Residents (<?php echo count($non_participants); ?>)
                    </h2>
                    <button id="sendRemindersBtn" type="button" class="py-2 px-4 rounded-md bg-lgu-button text-lgu-button-text font-bold hover:bg-lgu-highlight transition-colors duration-200 shadow-md flex items-center disabled:opacity-50" <?php echo count($non_participants) === 0 ? 'disabled' : ''; ?>>
                        <i class="fas fa-bell mr-2"></i> Send Reminders to All
                    </button>
                </div>
                <?php if (empty($non_participants)): ?>
                <div class="p-6 text-center text-green-600 bg-green-50 rounded-lg border border-dashed border-green-300">
                    <i class="fas fa-check-double text-2xl mb-2"></i>
                    <p class="font-semibold">Excellent! All registered residents have submitted at least one reading.</p>
                </div>
                <?php else: ?>
                <div class="scrollable-list border rounded-lg shadow-inner">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-bold text-lgu-headline uppercase tracking-wider">Barcode</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-lgu-headline uppercase tracking-wider">Name</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-lgu-headline uppercase tracking-wider">Area</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-lgu-headline uppercase tracking-wider">Street</th>
                                <th class="px-6 py-3 text-left text-xs font-bold text-lgu-headline uppercase tracking-wider">Email</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($non_participants as $resident): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-lgu-tertiary"><?php echo htmlspecialchars($resident['bar_code']); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-lgu-headline"><?php echo htmlspecialchars($resident['first_name'] . ' ' . $resident['last_name']); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-lgu-paragraph"><?php echo htmlspecialchars($resident['area']); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-lgu-paragraph"><?php echo htmlspecialchars($resident['street']); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-blue-600 hover:text-blue-800"><a href="mailto:<?php echo htmlspecialchars($resident['email']); ?>"><?php echo htmlspecialchars($resident['email']); ?></a></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>

        </div>

    </div>

    <div id="notificationModal" class="modal">
        <div class="formal-modal-content">
            <h3 id="notificationTitle" class="text-xl font-bold mb-3 text-lgu-headline"></h3>
            <p id="notificationMessage" class="text-lgu-paragraph mb-6"></p>
            <button id="closeNotificationBtn" class="py-2 px-4 rounded-md bg-lgu-button text-lgu-button-text font-bold hover:bg-lgu-highlight transition-colors">Close</button>
        </div>
    </div>
    
    <div id="reminderConfirmModal" class="modal">
        <div class="formal-modal-content">
            <h3 class="text-xl font-bold mb-3 text-lgu-tertiary">Confirm Email Reminders</h3>
            <p class="text-lgu-paragraph mb-6">Are you sure you want to send email reminders to the **<?php echo count($non_participants); ?>** non-participating residents listed below?</p>
            <div class="flex justify-center space-x-4">
                <button id="cancelReminderBtn" class="py-2 px-4 rounded-md bg-gray-300 text-gray-700 font-bold hover:bg-gray-400 transition-colors">Cancel</button>
                <button id="confirmReminderBtn" class="py-2 px-4 rounded-md bg-lgu-tertiary text-white font-bold hover:bg-red-600 transition-colors flex items-center">
                    <i class="fas fa-paper-plane mr-2"></i> Send <?php echo count($non_participants); ?> Reminders
                </button>
            </div>
        </div>
    </div>

    <div id="correctionReviewModal" class="modal">
        <div class="formal-modal-content">
            <h3 id="correctionReviewTitle" class="text-xl font-bold mb-3 text-lgu-tertiary">Confirm Action</h3>
            <p id="correctionReviewMessage" class="text-lgu-paragraph mb-6">Are you sure you want to [ACTION] this correction request? This action will permanently modify the resident's record.</p>
            <div class="flex justify-center space-x-4">
                <button id="cancelReviewBtn" class="py-2 px-4 rounded-md bg-gray-300 text-gray-700 font-bold hover:bg-gray-400 transition-colors">Cancel</button>
                <button id="confirmReviewBtn" class="py-2 px-4 rounded-md bg-lgu-tertiary text-white font-bold hover:bg-red-600 transition-colors flex items-center">
                    <i class="fas fa-check-circle mr-2"></i> Confirm
                </button>
            </div>
        </div>
    </div>

    <div id="batchApproveModal" class="modal">
        <div class="formal-modal-content">
            <h3 class="text-xl font-bold mb-3 text-lgu-tertiary">Confirm Batch Approval</h3>
            <p class="text-lgu-paragraph mb-6">Are you sure you want to **APPROVE ALL** <span id="batchCountSpan" class="font-bold text-red-600"></span> pending correction requests? This action is irreversible and will update all resident records and send **email notifications** to all residents.</p>
            <div class="flex justify-center space-x-4">
                <button id="cancelBatchBtn" class="py-2 px-4 rounded-md bg-gray-300 text-gray-700 font-bold hover:bg-gray-400 transition-colors">Cancel</button>
                <button id="confirmBatchBtn" class="py-2 px-4 rounded-md bg-red-600 text-white font-bold hover:bg-red-700 transition-colors flex items-center">
                    <i class="fas fa-check-double mr-2"></i> Approve All
                </button>
            </div>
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
        
        // Data for Chart.js
        const areaLabels = <?php echo json_encode($area_labels); ?>;
        const avgKwhData = <?php echo json_encode(array_map('floatval', $avg_kwh_data)); ?>;
        const avgBillData = <?php echo json_encode(array_map('floatval', $avg_bill_data)); ?>;

        document.addEventListener('DOMContentLoaded', function() {
            const sendRemindersBtn = document.getElementById('sendRemindersBtn');
            const notificationModal = document.getElementById('notificationModal');
            const closeNotificationBtn = document.getElementById('closeNotificationBtn');
            const reminderConfirmModal = document.getElementById('reminderConfirmModal');
            const cancelReminderBtn = document.getElementById('cancelReminderBtn');
            const confirmReminderBtn = document.getElementById('confirmReminderBtn');
            
            const correctionReviewModal = document.getElementById('correctionReviewModal');
            const cancelReviewBtn = document.getElementById('cancelReviewBtn');
            const confirmReviewBtn = document.getElementById('confirmReviewBtn');
            let currentReviewAction = '';
            let currentReviewRequestId = 0;

            // NEW: Batch Approval Elements
            const approveAllBtn = document.getElementById('approveAllBtn');
            const batchApproveModal = document.getElementById('batchApproveModal');
            const batchCountSpan = document.getElementById('batchCountSpan');
            const cancelBatchBtn = document.getElementById('cancelBatchBtn');
            const confirmBatchBtn = document.getElementById('confirmBatchBtn');


            // --- Chart Rendering --- (Unchanged)
            if (areaLabels.length > 0) {
                const ctx = document.getElementById('areaConsumptionChart').getContext('2d');
                new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: areaLabels,
                        datasets: [
                            { label: 'Average kWh', data: avgKwhData, backgroundColor: '#00473e', yAxisID: 'y-kwh-area', },
                            { label: 'Average Bill', data: avgBillData, type: 'line', fill: false, borderColor: '#faae2b', borderWidth: 3, yAxisID: 'y-bill-area', tension: 0.4, }
                        ]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        plugins: { legend: { display: true, labels: { color: '#475d5b' } }, tooltip: { callbacks: { label: (c) => c.dataset.label + ': ' + (c.dataset.yAxisID === 'y-kwh-area' ? c.raw.toFixed(2) + ' kWh' : 'PHP ' + c.raw.toFixed(2)) } } },
                        scales: {
                            'y-kwh-area': { type: 'linear', position: 'left', beginAtZero: true, title: { display: true, text: 'Average kWh', color: '#00473e' }, ticks: { color: '#475d5b', callback: (v) => v.toFixed(2) } },
                            'y-bill-area': { type: 'linear', position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, title: { display: true, text: 'Average Bill (PHP)', color: '#faae2b' }, ticks: { callback: (v) => 'PHP ' + v.toFixed(2), color: '#475d5b' } },
                            x: { ticks: { color: '#475d5b' } }
                        }
                    }
                });
            } else {
                document.getElementById('area-consumption-no-data').style.display = 'block';
            }


            // --- Notification Logic (Unchanged) ---
            function showNotification(message, type) {
                const title = type === 'success' ? 'Success!' : 'Error!';
                const titleColor = type === 'success' ? 'text-green-600' : 'text-red-600';

                document.getElementById('notificationTitle').textContent = title;
                document.getElementById('notificationTitle').className = `text-xl font-bold mb-3 ${titleColor}`;
                document.getElementById('notificationMessage').textContent = message;
                notificationModal.style.display = 'flex';
            }
            closeNotificationBtn.onclick = () => notificationModal.style.display = 'none';

            // --- Reminder Logic (Unchanged) ---
            function executeSendReminders() {
                reminderConfirmModal.style.display = 'none';
                const originalText = sendRemindersBtn.innerHTML;
                sendRemindersBtn.disabled = true;
                sendRemindersBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Sending...';

                fetch('admin-electricity-overview.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', },
                    body: 'action=send_reminders'
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) showNotification(data.message, 'success');
                    else showNotification('Failed to send reminders: ' + data.message, 'error');
                })
                .catch(error => {
                    showNotification('An error occurred during the reminder process.', 'error');
                })
                .finally(() => {
                    sendRemindersBtn.disabled = false;
                    sendRemindersBtn.innerHTML = originalText;
                });
            }

            if (sendRemindersBtn) {
                sendRemindersBtn.addEventListener('click', function() {
                    if (this.disabled) return; 
                    if (<?php echo count($non_participants); ?> > 0) {
                        reminderConfirmModal.style.display = 'flex';
                    } else {
                        showNotification('No non-participating residents found.', 'success');
                    }
                });
            }
            if (cancelReminderBtn) cancelReminderBtn.addEventListener('click', () => reminderConfirmModal.style.display = 'none');
            if (confirmReminderBtn) confirmReminderBtn.addEventListener('click', executeSendReminders);


            // --- Correction Review Logic (Individual) --- (Unchanged)
            function executeReviewRequest() {
                correctionReviewModal.style.display = 'none';
                
                const approveBtn = document.querySelector(`.review-request-btn[data-action="approve"][data-id="${currentReviewRequestId}"]`);
                const rejectBtn = document.querySelector(`.review-request-btn[data-action="reject"][data-id="${currentReviewRequestId}"]`);
                
                approveBtn.disabled = true;
                rejectBtn.disabled = true;
                // Visually update the row being processed
                const row = document.getElementById(`request-row-${currentReviewRequestId}`);
                if (row) row.style.backgroundColor = '#fffbe6'; // Light yellow background
                
                approveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

                fetch('admin-electricity-overview.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', },
                    body: `action=review_correction&request_id=${currentReviewRequestId}&review_action=${currentReviewAction}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showNotification(data.message, 'success');
                        // Fade out and remove the row
                        const row = document.getElementById(`request-row-${currentReviewRequestId}`);
                        row.style.transition = 'opacity 0.5s';
                        row.style.opacity = '0';
                        setTimeout(() => row.remove(), 500); // Use remove() instead of style.display = 'none'
                    } else {
                        showNotification('Failed to review request: ' + data.message, 'error');
                        approveBtn.disabled = false;
                        rejectBtn.disabled = false;
                        approveBtn.innerHTML = '<i class="fas fa-check"></i> Approve';
                        if (row) row.style.backgroundColor = ''; // Clear background
                    }
                })
                .catch(error => {
                    showNotification('An error occurred during the review process.', 'error');
                    approveBtn.disabled = false;
                    rejectBtn.disabled = false;
                    approveBtn.innerHTML = '<i class="fas fa-check"></i> Approve';
                    if (row) row.style.backgroundColor = ''; // Clear background
                });
            }
            
            document.querySelectorAll('.review-request-btn').forEach(button => {
                button.addEventListener('click', function() {
                    currentReviewAction = this.getAttribute('data-action');
                    currentReviewRequestId = this.getAttribute('data-id');
                    
                    const title = document.getElementById('correctionReviewTitle');
                    const msg = document.getElementById('correctionReviewMessage');
                    const confirmBtn = document.getElementById('confirmReviewBtn');
                    
                    if (currentReviewAction === 'approve') {
                        title.textContent = 'Confirm Approval';
                        msg.textContent = 'Are you sure you want to APPROVE this request? This will permanently update the resident\'s submission data and send an email notification.';
                        confirmBtn.className = 'py-2 px-4 rounded-md bg-green-500 text-white font-bold hover:bg-green-600 flex items-center';
                        confirmBtn.innerHTML = '<i class="fas fa-check-circle mr-2"></i> Approve';
                    } else {
                        title.textContent = 'Confirm Rejection';
                        msg.textContent = 'Are you sure you want to REJECT this request? The resident\'s original data will be kept and they will receive an email notification.';
                        confirmBtn.className = 'py-2 px-4 rounded-md bg-lgu-tertiary text-white font-bold hover:bg-red-600 flex items-center';
                        confirmBtn.innerHTML = '<i class="fas fa-times-circle mr-2"></i> Reject';
                    }
                    
                    correctionReviewModal.style.display = 'flex';
                });
            });

            if (cancelReviewBtn) cancelReviewBtn.addEventListener('click', () => correctionReviewModal.style.display = 'none');
            if (confirmReviewBtn) confirmReviewBtn.addEventListener('click', executeReviewRequest);
            

            // --- NEW: Batch Approval Logic ---
            function executeBatchApproval() {
                batchApproveModal.style.display = 'none';
                const originalText = approveAllBtn.innerHTML;
                approveAllBtn.disabled = true;
                approveAllBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Processing... (Might take a while)';
                
                // Perform AJAX call for batch approval
                fetch('admin-electricity-overview.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', },
                    body: 'action=approve_all_corrections'
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showNotification(data.message, 'success');
                        // Reload the page to clear the list and update the count
                        setTimeout(() => window.location.href = window.location.pathname, 1500); 
                    } else {
                        showNotification('Batch Approval Failed: ' + data.message, 'error');
                        // Reload anyway to show remaining requests
                        setTimeout(() => window.location.reload(), 1500); 
                    }
                })
                .catch(error => {
                    showNotification('An error occurred during batch approval.', 'error');
                })
                .finally(() => {
                    approveAllBtn.disabled = false;
                    approveAllBtn.innerHTML = originalText;
                });
            }

            if (approveAllBtn) {
                approveAllBtn.addEventListener('click', function() {
                    const pendingCount = <?php echo count($correction_requests); ?>;
                    if (pendingCount > 0) {
                        batchCountSpan.textContent = pendingCount;
                        batchApproveModal.style.display = 'flex';
                    } else {
                        showNotification('No pending correction requests to approve.', 'success');
                    }
                });
            }

            if (cancelBatchBtn) cancelBatchBtn.addEventListener('click', () => batchApproveModal.style.display = 'none');
            if (confirmBatchBtn) confirmBatchBtn.addEventListener('click', executeBatchApproval);
            // --- END NEW Batch Approval Logic ---


            // Close modals when clicking outside
            window.addEventListener('click', function(event) {
                if (event.target === reminderConfirmModal) reminderConfirmModal.style.display = 'none';
                if (event.target === correctionReviewModal) correctionReviewModal.style.display = 'none';
                if (event.target === batchApproveModal) batchApproveModal.style.display = 'none'; 
            });

        });

        // --- Sidebar Toggle Logic --- (Unchanged)
        document.addEventListener('DOMContentLoaded', () => {
            const sidebarToggle = document.getElementById('sidebar-toggle');
            const sidebar = document.getElementById('admin-sidebar');
            const overlay = document.getElementById('sidebar-overlay');

            const openSidebar = () => {
                if (sidebar) sidebar.classList.remove('-translate-x-full');
                if (overlay) overlay.classList.remove('hidden');
                document.body.style.overflow = 'hidden';
            };
            const closeSidebar = () => {
                if (sidebar) sidebar.classList.add('-translate-x-full');
                if (overlay) overlay.classList.add('hidden');
                document.body.style.overflow = '';
            };

            if (sidebarToggle && sidebar && overlay) {
                sidebarToggle.addEventListener('click', () => {
                    if (sidebar.classList.contains('-translate-x-full')) openSidebar();
                    else closeSidebar();
                });
                overlay.addEventListener('click', closeSidebar);
            }
        });
    </script>
</body>
</html>