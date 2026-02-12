<?php
// admin-audit.php - Admin View for Consumption-Based Intervention, Audit Assignment, and Feedback

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
session_start();
date_default_timezone_set('Asia/Manila');

include 'db.php'; // Database connection

// --- PHPMailer Setup ---
// IMPORTANT: Paths are set to PHPMailer-master/src to match your previous context.
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';


// --- GLOBAL CONFIGURATION ---
$WEB_UPLOAD_PATH = 'uploads/'; 
$DEFAULT_AVATAR_PATH = 'assets/default_avatar.png'; 
// --- END GLOBAL CONFIGURATION ---


// --- ACCESS CONTROL: Check for login and admin role ---
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
$user_id = $_SESSION['user_id'];
// --- END ACCESS CONTROL ---


// --- PHPMailer FUNCTION: Sends notification to Staff and Resident ---
function sendAuditAssignmentMail($resident_id, $staff_email, $staff_name, $resident_email, $resident_name, $scheduled_date) {
    try {
        $mail = new PHPMailer(true);
        // Server settings from your provided info
        $mail->SMTPDebug = 0; 
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'lgu1.infrastructureutilities@gmail.com'; // Your Gmail address
        $mail->Password   = 'kpyv rwvp tmxw zvoq';   // Your App Password
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        // IMPORTANT: Use the actual sending email in setFrom
        $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'LGU 1 Barangay Capri Admin'); 
        $mail->isHTML(true);

        $scheduled_display = date('F j, Y', strtotime($scheduled_date));

        // 1. Email to Staff
        $mail->addAddress($staff_email, $staff_name);
        $mail->Subject = 'NEW Audit Assignment: ' . $resident_name . ' on ' . $scheduled_display;
        $mail->Body    = "
            <p>Hi {$staff_name} ,</p>
            <p>You have been assigned a new energy consumption audit for resident {$resident_name}.</p>
            <p><strong>Scheduled Date:</strong> {$scheduled_display}</p>
            <p>Please check your Staff Audit Dashboard for resident contact and address details to coordinate the visit.</p>
            <p>Thank you !</p>
        ";
        $mail->send();
        $mail->ClearAddresses(); // Clear previous address

        // 2. Email to Resident
        $mail->addAddress($resident_email, $resident_name);
        $mail->Subject = 'Energy Audit Scheduled: ' . $scheduled_display;
        $mail->Body    = "
            <p>Dear {$resident_name} ,</p>
            <p>Your household has been scheduled for an energy consumption audit by our team.</p>
            <p><strong>Scheduled Visit Date:</strong> {$scheduled_display}</p>
            <p><strong>Assigned Staff:</strong> {$staff_name}</p>
            <p>Please ensure someone is available at your residence on this date.</p>
             <p>Best Regards,</p>
            <p>LGU 1 Barangay Capri Admin</p>
        ";
        $mail->send();

        return true;
    } catch (Exception $e) {
        // Log the error for debugging but don't stop execution
        error_log("PHPMailer Error: {$mail->ErrorInfo}");
        return false;
    }
}
// --- END PHPMailer FUNCTION ---


// --- STAFF ASSIGNMENT ACTION ---
if (isset($_POST['assign_staff'])) {
    $resident_id = filter_var($_POST['resident_id'], FILTER_VALIDATE_INT);
    $staff_id = filter_var($_POST['staff_id'], FILTER_VALIDATE_INT);
    $scheduled_date = $_POST['scheduled_date'];
    $mail_msg = '';

    if ($resident_id && $staff_id && !empty($scheduled_date)) {
        // 1. Check if a Pending/Ongoing audit already exists
        $check_stmt = $conn->prepare("SELECT assignment_id FROM audit_assignments WHERE resident_user_id = ? AND status IN ('Pending', 'Ongoing')");
        $check_stmt->bind_param("i", $resident_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            echo "<script>alert('ERROR: A pending or ongoing audit already exists for this resident. Wait for completion.'); window.location.href='admin-audit.php';</script>";
        } else {
             // 2. Insert new assignment
            $insert_stmt = $conn->prepare("INSERT INTO audit_assignments (resident_user_id, staff_user_id, assigned_date, scheduled_date, status, reason) VALUES (?, ?, NOW(), ?, 'Pending', 'High Usage')");
            $insert_stmt->bind_param("iis", $resident_id, $staff_id, $scheduled_date);
            
            if ($insert_stmt->execute()) {
                // 3. Fetch emails/names and send notification
                $stmt_emails = $conn->prepare("SELECT u_staff.email AS staff_email, u_res.email AS resident_email, 
                                                      u_staff.first_name AS staff_name, u_res.first_name AS resident_name, u_res.user_id AS resident_id
                                               FROM users u_staff, users u_res 
                                               WHERE u_staff.user_id = ? AND u_res.user_id = ?");
                $stmt_emails->bind_param("ii", $staff_id, $resident_id);
                $stmt_emails->execute();
                $emails_result = $stmt_emails->get_result()->fetch_assoc();
                $stmt_emails->close();

                $staff_email = $emails_result['staff_email'] ?? null;
                $resident_email = $emails_result['resident_email'] ?? null;
                $staff_name = $emails_result['staff_name'] ?? 'Staff Member';
                $resident_name = $emails_result['resident_name'] ?? 'Resident';

                if ($staff_email && $resident_email) {
                    $mail_success = sendAuditAssignmentMail($resident_id, $staff_email, $staff_name, $resident_email, $resident_name, $scheduled_date);
                    $mail_msg = $mail_success ? ' and email notifications sent.' : ' but email notification failed. (Check server logs)';
                } else {
                    $mail_msg = ' but email notification skipped (missing email address).';
                }

                echo "<script>alert('Staff successfully assigned for audit on {$scheduled_date}{$mail_msg}'); window.location.href='admin-audit.php';</script>";
                exit();
            } else {
                echo "<script>alert('ERROR: Failed to assign staff.'); window.location.href='admin-audit.php';</script>";
            }
            $insert_stmt->close();
        }
        $check_stmt->close();
    }
    exit(); 
}
// --- END STAFF ASSIGNMENT ACTION ---


// --- SETUP & AUTO-FLAG LOGIC ---
$three_months_ago = date('Y-m-01', strtotime('-3 months'));
$staff_list = []; 

// Fetch staff members for the assignment dropdown (FIXED: Removed 'is_active' column reference)
if (isset($conn)) {
    $stmt_staff = $conn->query("SELECT user_id, CONCAT(first_name, ' ', last_name) AS staff_name FROM users WHERE user_role = 'staff'");
    if ($stmt_staff) {
        while ($row = $stmt_staff->fetch_assoc()) {
            $staff_list[] = $row;
        }
    }
}
// Calculate global average consumption (Placeholder logic - replace with your actual calculation)
$global_avg_kwh = 100; 

// --- DATA FETCHING: FLAG HIGH CONSUMPTION RESIDENTS & FEEDBACK ---
$sql_flagged_residents = "
SELECT 
    u.user_id,
    u.first_name,
    u.last_name,
    u.profile_picture_attachment,
    CONCAT(u.first_name, ' ', u.last_name) AS resident_name, 
    COALESCE(SUM(r.meter_reading), 0) AS total_kwh_3_months,
    -- Get the latest audit assignment details
    a.status AS audit_status,
    a.scheduled_date,
    a.assignment_id AS latest_assignment_id, 
    CONCAT(s.first_name, ' ', s.last_name) AS staff_assigned
FROM 
    users u
LEFT JOIN 
    user_electricity_readings r ON u.user_id = r.user_id AND r.reading_date >= ? AND r.correction_status = 'original'
LEFT JOIN (
    SELECT 
        resident_user_id, status, scheduled_date, staff_user_id, assignment_id
    FROM 
        audit_assignments
    WHERE 
        (resident_user_id, assignment_id) IN (
            SELECT resident_user_id, MAX(assignment_id)
            FROM audit_assignments
            GROUP BY resident_user_id
        )
) AS a ON u.user_id = a.resident_user_id
LEFT JOIN
    users s ON a.staff_user_id = s.user_id
WHERE 
    u.user_role = 'resident' 
GROUP BY 
    u.user_id
HAVING
    total_kwh_3_months > ?
ORDER BY 
    total_kwh_3_months DESC
LIMIT 100";


$flagged_residents = [];

if (isset($conn)) {
    $stmt_residents = $conn->prepare($sql_flagged_residents);
    if ($stmt_residents) {
        $stmt_residents->bind_param("sd", $three_months_ago, $global_avg_kwh); 
        $stmt_residents->execute();
        $result_residents = $stmt_residents->get_result();
        
        while ($row = $result_residents->fetch_assoc()) {
            // Profile Picture URL Logic
            $attachment = $row['profile_picture_attachment'];
            $row['profile_pic_url'] = (empty($attachment) ? $DEFAULT_AVATAR_PATH : $WEB_UPLOAD_PATH . $attachment); 
            
            // NEW: Fetch Latest Feedback if audit is completed
            $row['latest_rating'] = null; 
            if (($row['audit_status'] ?? 'None') == 'Completed' && $row['latest_assignment_id']) {
                $stmt_rating = $conn->prepare("SELECT rating, comments FROM audit_feedback WHERE assignment_id = ?");
                $stmt_rating->bind_param("i", $row['latest_assignment_id']);
                $stmt_rating->execute();
                $rating_result = $stmt_rating->get_result()->fetch_assoc();
                $stmt_rating->close();
                
                if ($rating_result) {
                    $row['latest_rating'] = $rating_result;
                }
            }
            $flagged_residents[] = $row;
        }
        $stmt_residents->close();
    }
}
// --- END DATA FETCHING ---

// --- ADMIN DASHBOARD SUMMARY STATS (Placeholder) ---
// Note: You should replace these placeholders with actual DB counts
$summary_stats = [
    'flagged_residents' => count($flagged_residents),
    'visits_pending' => 0,
    'visits_ongoing' => 0,
    'audits_completed' => 0,
];

if (isset($conn)) {
    $stats_result = $conn->query("SELECT status, COUNT(*) as count FROM audit_assignments GROUP BY status");
    if ($stats_result) {
        while ($row = $stats_result->fetch_assoc()) {
            if ($row['status'] == 'Pending') $summary_stats['visits_pending'] = $row['count'];
            if ($row['status'] == 'Ongoing') $summary_stats['visits_ongoing'] = $row['count'];
            if ($row['status'] == 'Completed') $summary_stats['audits_completed'] = $row['count'];
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Audit & Intervention</title>
    <link rel="icon" type="image/png" href="logo.jpg"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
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
                        'lgu-headline': '#00473e', 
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
        } 
        .dashboard-card { background-color: white; padding: 1.5rem; border-radius: 0.5rem; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05); border: 1px solid #e5e7eb; }
        .lgu-headline { color: #00473e; }
        .action-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; gap: 10px; flex-wrap: wrap; }
        .search-form { display: flex; flex-grow: 1; max-width: 400px; }
        .profile-pic-sm {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid #e5e7eb;
        }
    </style>
</head>

<body class="bg-gray-100 font-sans p-4 md:p-8">

    <?php include 'admin-sidebar.php'; // Ensure your sidebar is included ?>
    
    <div id="sidebar-overlay" class="fixed inset-0 bg-black/50 z-50 hidden lg:hidden"></div>

    <div class="main-content">
        <div class="main-content-wrapper">
             <header class="md:hidden fixed top-0 left-0 right-0 bg-white shadow-lg p-4 flex justify-start items-center space-x-3 z-40" id="mobile-header">
                <button id="sidebar-toggle" class="text-lgu-headline text-2xl p-1 rounded-md hover:bg-lgu-highlight/20 transition">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <h1 class="text-lg font-bold text-lgu-headline">Audit Assignment</h1>
            </header>
            
            <header class="mb-6 mt-14 lg:mt-0 hidden lg:block flex items-center space-x-3 border-b pb-4"> 
                <h1 class="text-3xl font-bold text-lgu-headline">Intervention & Audit Assignment</h1>
            </header>
            
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                <div class="dashboard-card text-center bg-blue-50 border-blue-200">
                    <p class="text-xs uppercase text-blue-600 font-semibold">Flagged Residents</p>
                    <p class="text-3xl font-bold text-blue-800"><?php echo $summary_stats['flagged_residents']; ?></p>
                </div>
                <div class="dashboard-card text-center bg-yellow-50 border-yellow-200">
                    <p class="text-xs uppercase text-yellow-600 font-semibold">Visits Pending</p>
                    <p class="text-3xl font-bold text-yellow-800"><?php echo $summary_stats['visits_pending']; ?></p>
                </div>
                <div class="dashboard-card text-center bg-orange-50 border-orange-200">
                    <p class="text-xs uppercase text-orange-600 font-semibold">Visits Ongoing</p>
                    <p class="text-3xl font-bold text-orange-800"><?php echo $summary_stats['visits_ongoing']; ?></p>
                </div>
                <div class="dashboard-card text-center bg-green-50 border-green-200">
                    <p class="text-xs uppercase text-green-600 font-semibold">Audits Completed</p>
                    <p class="text-3xl font-bold text-green-800"><?php echo $summary_stats['audits_completed']; ?></p>
                </div>
            </div>
            
            <div class="dashboard-card">
                <h2 class="text-xl font-semibold text-gray-800 mb-4 border-b pb-2">Flagged Residents (High Consumption)</h2>
                
                <div class="action-bar">
                    <form class="search-form" method="GET" action="admin-audit.php">
                        <input type="text" name="search" placeholder="Search Resident Name or ID..." 
                               class="form-input-control text-sm p-2 border border-gray-300 rounded-l-md w-full">
                        <button type="submit" class="bg-blue-500 text-white p-2 rounded-r-md hover:bg-blue-600">Search</button>
                    </form>
                </div>
                
                <?php if (!empty($flagged_residents)): ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Resident</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total 3 Mos. kWh</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Audit Status</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Assigned Staff</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Resident Feedback</th> 
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Action / Schedule</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($flagged_residents as $resident): ?>
                            <tr>
                                <td class="px-4 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                    <div class="flex items-center">
                                         <img src="<?php echo htmlspecialchars($resident['profile_pic_url']); ?>" alt="Profile" class="profile-pic-sm mr-2">
                                         <span class="font-semibold"><?php echo strtoupper(htmlspecialchars($resident['resident_name'])); ?></span>
                                    </div>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap text-sm font-bold text-red-600"><?php echo number_format($resident['total_kwh_3_months'], 2); ?></td>
                                <td class="px-4 py-4 whitespace-nowrap text-sm">
                                    <span class="p-1 rounded text-xs font-medium 
                                        <?php 
                                            $status = $resident['audit_status'] ?? 'None';
                                            if ($status == 'Pending') echo 'bg-yellow-100 text-yellow-800';
                                            else if ($status == 'Ongoing') echo 'bg-orange-100 text-orange-800';
                                            else if ($status == 'Completed') echo 'bg-green-100 text-green-800';
                                            else echo 'bg-gray-100 text-gray-800';
                                        ?>">
                                        <?php echo htmlspecialchars($status); ?>
                                    </span>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap text-sm text-gray-500">
                                     <?php 
                                        if ($resident['staff_assigned']) {
                                            echo htmlspecialchars($resident['staff_assigned']) . " (" . date('M j', strtotime($resident['scheduled_date'] ?? '')) . ")";
                                        } else {
                                            echo 'N/A';
                                        }
                                    ?>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap text-sm">
                                    <?php if (($resident['audit_status'] ?? 'None') == 'Completed' && $resident['latest_rating']): ?>
                                        <button onclick="viewFeedback('<?php echo htmlspecialchars($resident['resident_name']); ?>', <?php echo $resident['latest_rating']['rating']; ?>, '<?php echo htmlspecialchars(addslashes($resident['latest_rating']['comments'])); ?>')" 
                                            class="text-sm text-purple-600 hover:text-purple-800 font-medium bg-purple-50 p-1 rounded">
                                            <i class="fas fa-star mr-1"></i><?php echo $resident['latest_rating']['rating']; ?> / 5
                                        </button>
                                    <?php else: ?>
                                        <span class="text-gray-400">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap text-sm">
                                    <?php 
                                        $current_status = $resident['audit_status'];
                                        // Allow assignment if status is None (NULL) or Completed
                                        if (empty($current_status) || $current_status == 'Completed'): 
                                    ?>
                                        <button onclick="openAssignModal(<?php echo $resident['user_id']; ?>, '<?php echo htmlspecialchars(strtoupper($resident['resident_name'])); ?>')" class="text-sm text-accent-btn hover:text-accent-hover font-medium">Assign Staff</button>
                                    <?php else: ?>
                                        <span class="text-xs text-indigo-600 font-medium">Audit <?php echo $current_status; ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="p-8 text-center text-gray-500 bg-gray-50 rounded-lg border border-dashed border-gray-300">
                    <i class="fas fa-exclamation-circle text-4xl text-gray-400 mb-3"></i>
                    <p class="font-medium">No Residents Currently Flagged for High Consumption</p>
                </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
    
    <div id="assign-modal" class="fixed inset-0 bg-gray-600 bg-opacity-75 z-50 hidden justify-center items-center">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-md mx-4">
            <form action="admin-audit.php" method="POST" class="p-6">
                <h3 id="modal-title" class="text-xl font-bold text-gray-800 border-b pb-2 mb-4">Assign Staff for Audit</h3>
                
                <input type="hidden" name="resident_id" id="resident-id-input">
                
                <div class="mb-4">
                    <label for="staff_id" class="block text-sm font-medium text-gray-700">Select Staff Member</label>
                    <select id="staff_id" name="staff_id" required class="mt-1 block w-full py-2 px-3 border border-gray-300 bg-white rounded-md shadow-sm focus:outline-none focus:ring-accent-btn focus:border-accent-btn sm:text-sm">
                        <option value="">-- Select Staff --</option>
                        <?php foreach ($staff_list as $staff): ?>
                            <option value="<?php echo $staff['user_id']; ?>"><?php echo htmlspecialchars($staff['staff_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="mb-6">
                    <label for="scheduled_date" class="block text-sm font-medium text-gray-700">Scheduled Audit Date</label>
                    <input type="date" id="scheduled_date" name="scheduled_date" required min="<?php echo date('Y-m-d'); ?>"
                           class="mt-1 block w-full py-2 px-3 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-accent-btn focus:border-accent-btn sm:text-sm">
                    <p class="text-xs text-gray-500 mt-1">Both staff and resident will be notified via email.</p>
                </div>
                
                <div class="flex justify-end space-x-3">
                    <button type="button" onclick="hideAssignModal()" class="py-2 px-4 rounded-md text-sm font-semibold text-gray-700 border border-gray-300 hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" name="assign_staff" class="py-2 px-4 rounded-md text-sm font-semibold text-white bg-accent-btn hover:bg-accent-hover transition-colors">Assign & Notify</button>
                </div>
            </form>
        </div>
    </div>
    
    <div id="feedback-details-modal" class="fixed inset-0 bg-gray-600 bg-opacity-75 z-50 hidden justify-center items-center">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-md mx-4 p-6">
            <h3 class="text-xl font-bold text-gray-800 border-b pb-2 mb-4">Resident Feedback Details</h3>
            <p class="text-sm font-semibold mb-2">Resident: <span id="feedback-resident-name" class="font-normal text-gray-700"></span></p>
            
            <div class="mb-4">
                <p class="block text-sm font-medium text-gray-700 mb-1">Rating Given:</p>
                <div id="modal-star-rating" class="star-rating text-3xl mt-1 space-x-1 text-yellow-400">
                    </div>
            </div>
            
            <div class="mb-6">
                <p class="block text-sm font-medium text-gray-700 mb-1">Comments:</p>
                <p id="feedback-comments" class="p-3 bg-gray-50 border border-gray-200 rounded-md text-sm italic text-gray-600">No comments provided.</p>
            </div>
            
            <div class="flex justify-end">
                <button type="button" onclick="hideFeedbackModal()" class="py-2 px-4 rounded-md text-sm font-semibold text-gray-700 border border-gray-300 hover:bg-gray-50 transition-colors">Close</button>
            </div>
        </div>
    </div>
    
    <script>
        function openAssignModal(residentId, residentName) {
            document.getElementById('resident-id-input').value = residentId;
            document.getElementById('modal-title').textContent = `Assign Staff for Audit: ${residentName}`;
            document.getElementById('assign-modal').classList.remove('hidden');
            document.getElementById('assign-modal').classList.add('flex');
            document.body.style.overflow = 'hidden';
        }

        function hideAssignModal() {
            document.getElementById('assign-modal').classList.add('hidden');
            document.getElementById('assign-modal').classList.remove('flex');
            document.body.style.overflow = '';
        }
        
        // NEW Feedback Modal Functions
        function viewFeedback(residentName, rating, comments) {
            document.getElementById('feedback-resident-name').textContent = residentName;
            
            const starContainer = document.getElementById('modal-star-rating');
            starContainer.innerHTML = '';
            for (let i = 1; i <= 5; i++) {
                const icon = document.createElement('i');
                icon.className = `fas fa-star ${i <= rating ? 'text-yellow-400' : 'text-gray-300'}`;
                starContainer.appendChild(icon);
            }
            
            const commentsEl = document.getElementById('feedback-comments');
            commentsEl.textContent = comments || 'No comments provided.';
            
            document.getElementById('feedback-details-modal').classList.remove('hidden');
            document.getElementById('feedback-details-modal').classList.add('flex');
            document.body.style.overflow = 'hidden';
        }

        function hideFeedbackModal() {
            document.getElementById('feedback-details-modal').classList.add('hidden');
            document.getElementById('feedback-details-modal').classList.remove('flex');
            document.body.style.overflow = '';
        }
        
        // Sidebar toggle logic (preserved)
        document.addEventListener('DOMContentLoaded', () => {
            const sidebarToggle = document.getElementById('sidebar-toggle');
            const overlay = document.getElementById('sidebar-overlay');
            const actualSidebar = document.querySelector('.sidebar'); 

            if (sidebarToggle) {
                 sidebarToggle.addEventListener('click', () => {
                    if (actualSidebar) {
                        actualSidebar.classList.toggle('translate-x-full');
                        actualSidebar.classList.toggle('translate-x-0');
                    }
                    overlay.classList.toggle('hidden');
                 });
            }
            if (overlay) {
                overlay.addEventListener('click', () => {
                    if (actualSidebar) {
                        actualSidebar.classList.add('translate-x-full');
                        actualSidebar.classList.remove('translate-x-0');
                    }
                    overlay.classList.add('hidden');
                });
            }
        });
    </script>
</body>
</html>