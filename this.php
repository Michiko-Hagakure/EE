<?php
session_start();
include 'db.php';

// Set timezone to Manila for the default date
date_default_timezone_set('Asia/Manila');

// Check if a user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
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

// DEFINE 10 PLACEHOLDER IMAGES
$available_images = [
    'assets/seminar_img/bg_1.jpg',
    'assets/seminar_img/bg_2.jpg',
    'assets/seminar_img/bg_3.jpg',
    'assets/seminar_img/bg_4.jpg',
    'assets/seminar_img/bg_5.jpg',
    'assets/seminar_img/bg_6.jpg',
    'assets/seminar_img/bg_7.jpg',
    'assets/seminar_img/bg_8.jpg',
    'assets/seminar_img/bg_9.jpg',
    'assets/seminar_img/bg_10.jpg',
];


// --- ATTENDANCE HELPER FUNCTION (NOW USING THE 'attendance' TABLE) ---

/**
 * Fetches the list of attended participants for a specific seminar.
 */
function getAttendeesList($conn, $seminar_id) {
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
            a.area,  /* Use area from attendance table */
            a.timestamp /* Use timestamp from attendance table */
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
        $time_dt = new DateTime($row['timestamp']);
        $row['formatted_time'] = $time_dt->format('h:i:s A');
        
        // Capitalize first letter of names
        $row['first_name'] = ucwords(strtolower($row['first_name']));
        $row['last_name'] = ucwords(strtolower($row['last_name']));

        $attendees[] = $row;
    }
    
    $stmt->close();
    return ['success' => true, 'attendees' => $attendees];
}

// --- AJAX ATTENDEE LIST ENDPOINT (for initial load/refresh) ---
if (isset($_POST['ajax_fetch_attendees']) && isset($_POST['seminar_id'])) {
    if (!isset($conn) || $conn->connect_error) {
        include 'db.php'; 
    }
    echo json_encode(getAttendeesList($conn, htmlspecialchars($_POST['seminar_id'])));
    $conn->close();
    exit();
}
// --- END: AJAX ATTENDEE LIST ENDPOINT ---


// --- 1. HANDLE SEMINAR CREATION (Existing Logic) ---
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
    
    $seminar_image_url = $available_images[0]; 
    $attachments_path = null;
    $final_location = ($location === 'Other' && !empty($other_location)) ? $other_location : $location;

    $is_custom_banner_upload = isset($_FILES['seminar_banner']) && $_FILES['seminar_banner']['error'] === UPLOAD_ERR_OK;

    if (isset($_POST['seminar_image_url']) && $_POST['seminar_image_url'] !== 'CUSTOM_UPLOAD_PENDING' && !$is_custom_banner_upload) {
        $seminar_image_url = htmlspecialchars($_POST['seminar_image_url']);
    } else if ($is_custom_banner_upload) {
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
                $message = "Warning: Banner image failed to upload. Using default image.";
                $error = true;
            }
        } else {
            $message = "Warning: Invalid banner image file type. Using default image.";
            $error = true;
        }
    }
    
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
    } else {
        $_SESSION['message'] = "Error creating seminar: " . $conn->error;
        $_SESSION['error'] = true;
    }
    $stmt->close();

    header("Location: admin-create-view-seminar.php?tab=view");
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
    $seminar_image_url = $existing_image_url;
    $attachments_path = $existing_attachments_path;
    $message = '';
    $error = false;

    $is_custom_banner_upload = isset($_FILES['seminar_banner']) && $_FILES['seminar_banner']['error'] === UPLOAD_ERR_OK;
    $selected_default_image = isset($_POST['seminar_image_url']) ? htmlspecialchars($_POST['seminar_image_url']) : null;

    if ($is_custom_banner_upload) {
        $upload_dir = 'uploads/seminar_banners/';
        if (!is_dir($upload_dir)) { mkdir($upload_dir, 0777, true); }
        $file_info = pathinfo($_FILES['seminar_banner']['name']);
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        $file_extension = strtolower($file_info['extension']);
        
        if (in_array($file_extension, $allowed_extensions)) {
            $safe_filename = time() . '-' . uniqid() . '.' . $file_extension;
            $target_file = $upload_dir . $safe_filename;
            
            if (move_uploaded_file($_FILES['seminar_banner']['tmp_name'], $target_file)) {
                $seminar_image_url = $target_file; 
            } else {
                $message = "Warning: Banner image failed to upload. Retaining old image.";
                $error = true;
            }
        } else {
            $message = "Warning: Invalid banner image file type. Retaining old image.";
            $error = true;
        }
    } else if (!empty($selected_default_image) && $selected_default_image !== 'CUSTOM_UPLOAD_PENDING') {
        $seminar_image_url = $selected_default_image;
    } 

    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/seminar_attachments/';
        if (!is_dir($upload_dir)) { mkdir($upload_dir, 0777, true); }
        $file_info = pathinfo($_FILES['attachment']['name']);
        $safe_filename = time() . '-' . uniqid() . '.' . strtolower($file_info['extension']);
        $target_file = $upload_dir . $safe_filename;

        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $target_file)) {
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
        
        header("Location: admin-create-view-seminar.php?tab=view");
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


// --- AJAX ATTENDANCE LOGGING ENDPOINT ---
if (isset($_POST['ajax_log']) && isset($_POST['barcode']) && isset($_POST['seminar_id'])) {
    
    if (!isset($conn) || $conn->connect_error) {
        include 'db.php'; 
    }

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

    $attendees_data = getAttendeesList($conn, $target_seminar_id);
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

// --- MAIN PAGE LOAD LOGIC & APPROVED USERS FETCH (THE MANUAL ENTRY FIX) ---
if (!isset($conn) || $conn->connect_error) {
    include 'db.php'; 
}

$approved_users = [];
// Select users with status 'approved'. Use bar_code as primary logging value, fall back to user_id.
$sql_approved = "SELECT user_id, first_name, last_name, bar_code FROM users WHERE status = 'approved' ORDER BY last_name ASC";
$result_approved = $conn->query($sql_approved);
if ($result_approved) {
    while($row = $result_approved->fetch_assoc()) {
        // Use bar_code if available, otherwise use user_id. This is what we'll pass to logAttendance().
        $barcode_value = $row['bar_code'] ?: $row['user_id']; 
        // Display value: Use bar_code if available, otherwise prefix user_id with 'ID-' for clarity.
        $display_id = $row['bar_code'] ?: 'ID-' . $row['user_id']; 
        // Format: Last Name, First Name [Barcode/ID]
        $row['full_name'] = ucwords(strtolower($row['last_name'])) . ', ' . ucwords(strtolower($row['first_name'])) . ' [' . $display_id . ']';
        $row['barcode_value'] = $barcode_value;
        $approved_users[] = $row;
    }
}

$seminars_result = $conn->query("
    SELECT 
        s.*
    FROM seminars s
    ORDER BY s.seminar_date DESC, s.start_time DESC
");

$seminars = [];
if ($seminars_result && $seminars_result->num_rows > 0) {
    while($row = $seminars_result->fetch_assoc()) {
        $seminars[] = $row;
    }
}
$conn->close();

$active_tab = isset($_GET['tab']) ? htmlspecialchars($_GET['tab']) : 'view';
$seminars_for_attendance = $seminars; 

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seminar Management</title>
    <link rel="icon" type="image/png" href="logo1.png" />
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://unpkg.com/html5-qrcode@2.3.2/html5-qrcode.min.js"></script> 
    <script src="https://unpkg.com/html5-qrcode"></script>
    <style>
        .card-shadow { box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05), 0 4px 6px -2px rgba(0, 0, 0, 0.05); }
        .seminar-img-container { max-height: 200px; width: 100%; overflow: hidden; background-color: #f3f4f6; display: flex; justify-content: center; align-items: center; }
        .seminar-img-container img { width: 100%; height: 100%; object-fit: cover; object-position: center; }
        .truncate-description { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; text-overflow: ellipsis; }
        .image-card { cursor: pointer; border: 3px solid transparent; transition: all 0.2s; height: 80px; object-fit: cover; }
        .image-card.selected { border-color: #4f46e5; box-shadow: 0 0 0 2px #c7d2fe; }
        .image-upload-group, .attachment-upload-group { border: 3px solid transparent; transition: all 0.2s; }
        .image-upload-group.selected { border-color: #4f46e5; box-shadow: 0 0 0 2px #c7d2fe; }
        #reader { width: 100%; max-width: 400px; margin: 0 auto; border-radius: 8px; overflow: hidden; box-shadow: 0 0 0 1px #d1d5db, 0 4px 12px rgba(0,0,0,0.1); background-color: #f7f7f9; }
        #reader__dashboard { display: none !important; }
        .result-card { min-height: 150px; transition: all 0.3s ease; }
        #attendance-content div[data-config-id="html5-qrcode-code-finder"] video { width: 100% !important; height: auto !important; border-radius: 8px; }
        #modal-content { transition: transform 0.2s ease-out, opacity 0.2s ease-out; }
    </style>
</head>
<body class="bg-gray-100 font-sans">
    
    <?php include 'admin-sidebar.php'; ?>

    <div class="lg:ml-64 p-4 md:p-8 transition-all duration-300">
        <header class="flex items-center justify-between p-4 bg-white shadow-md rounded-xl mb-6">
            <div class="flex items-center space-x-2">
                <button id="sidebar-toggle" class="lg:hidden text-gray-700 p-2 focus:outline-none">
                    <i class="fa-solid fa-bars text-xl"></i>
                </button>
                <h1 class="text-xl sm:text-2xl font-bold text-gray-800"><i class="fas fa-calendar-alt mr-2 text-indigo-600"></i> Seminar Management</h1>
            </div>
        </header>

        <?php if ($message): ?>
            <div class="p-4 mb-6 text-center rounded-lg <?php echo $error ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="max-w-7xl mx-auto">
            
            <div class="mb-6 border-b border-gray-200">
                <ul class="flex flex-wrap -mb-px text-sm font-medium text-center" id="myTab" data-tabs-toggle="#myTabContent" role="tablist">
                    <li class="mr-2" role="presentation">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg <?php echo $active_tab == 'view' ? 'text-indigo-600 border-indigo-600' : 'hover:text-gray-600 hover:border-gray-300 border-transparent'; ?>" id="view-tab" type="button" role="tab" onclick="showTab('view')">
                            <i class="fas fa-list-alt mr-1"></i> View Seminars
                        </button>
                    </li>
                    <li class="mr-2" role="presentation">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg <?php echo $active_tab == 'create' ? 'text-indigo-600 border-indigo-600' : 'hover:text-gray-600 hover:border-gray-300 border-transparent'; ?>" id="create-tab" type="button" role="tab" onclick="showTab('create')">
                            <i class="fas fa-plus-circle mr-1"></i> Create Seminar
                        </button>
                    </li>
                    <li role="presentation">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg <?php echo $active_tab == 'attendance' ? 'text-indigo-600 border-indigo-600' : 'hover:text-gray-600 hover:border-gray-300 border-transparent'; ?>" id="attendance-tab" type="button" role="tab" onclick="showTab('attendance')">
                            <i class="fas fa-qrcode mr-1"></i> Attendance Scanner
                        </button>
                    </li>
                    <li role="presentation" id="edit-tab-li" class="<?php echo $active_tab == 'edit' ? '' : 'hidden'; ?>">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg <?php echo $active_tab == 'edit' ? 'text-indigo-600 border-indigo-600' : 'hover:text-gray-600 hover:border-gray-300 border-transparent'; ?>" id="edit-tab" type="button" role="tab" onclick="showTab('edit')">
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
                                ?>
                                <div class="bg-white rounded-xl overflow-hidden shadow-lg hover:shadow-xl transition-shadow duration-300 flex flex-col">
                                    <div class="seminar-img-container">
                                        <img src="<?php echo $image_url; ?>" alt="<?php echo htmlspecialchars($seminar['seminar_title']); ?>" class="w-full h-auto object-cover">
                                    </div>
                                    <div class="p-6 flex-grow">
                                        <h3 class="text-xl font-bold text-gray-900 mb-2"><?php echo htmlspecialchars($seminar['seminar_title']); ?></h3>
                                        <div class="flex items-center text-sm text-gray-600 mb-1">
                                            <i class="fas fa-calendar-alt mr-2 text-indigo-500"></i>
                                            <?php echo $seminar_dt->format('F d, Y'); ?>
                                        </div>
                                        <div class="flex items-center text-sm text-gray-600 mb-1">
                                            <i class="fas fa-clock mr-2 text-indigo-500"></i>
                                            <?php echo $seminar_dt->format('h:i A') . ' - ' . $end_dt->format('h:i A'); ?>
                                        </div>
                                        <div class="flex items-center text-sm text-gray-600 mb-4">
                                            <i class="fas fa-map-marker-alt mr-2 text-indigo-500"></i>
                                            <?php echo htmlspecialchars($seminar['location']); ?>
                                        </div>
                                        <p class="text-xs text-gray-500 truncate-description mb-4"><?php echo htmlspecialchars($seminar['description']); ?></p>

                                        <div class="mt-auto flex space-x-2">
                                            <a href="admin-seminar-details.php?seminar_id=<?php echo $seminar['seminar_id']; ?>" class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition-colors">
                                                View Details
                                            </a>
                                            <a href="admin-create-view-seminar.php?tab=edit&seminar_id=<?php echo $seminar['seminar_id']; ?>" class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors">
                                                Edit
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="create-content" class="tab-content p-4 md:p-8 bg-white rounded-xl shadow-2xl <?php echo $active_tab == 'create' ? '' : 'hidden'; ?>" role="tabpanel">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6 border-b pb-2">Create New Seminar</h2>
                    <form action="admin-create-view-seminar.php" method="POST" enctype="multipart/form-data">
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
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                            <div>
                                <label for="location" class="block text-sm font-medium text-gray-700 mb-1">Location</label>
                                <select id="location" name="location" onchange="toggleOtherLocation(this.value, 'create')" class="w-full p-3 border border-gray-300 rounded-md" required>
                                    <option value="">-- Select Location --</option>
                                    <option value="Multi-Purpose Hall">Multi-Purpose Hall</option>
                                    <option value="Covered Court">Covered Court</option>
                                    <option value="Other">Other (Specify Below)</option>
                                </select>
                            </div>
                            <div id="other_location_group" class="hidden">
                                <label for="other_location" class="block text-sm font-medium text-gray-700 mb-1">Specify Other Location</label>
                                <input type="text" name="other_location" id="other_location" class="w-full p-3 border border-gray-300 rounded-md" placeholder="e.g., Area 5 Basketball Court">
                            </div>
                            <div>
                                <label for="target_area" class="block text-sm font-medium text-gray-700 mb-1">Target Area</label>
                                <select id="target_area" name="target_area" class="w-full p-3 border border-gray-300 rounded-md" required>
                                    <?php foreach ($high_consumption_areas as $key => $value): ?>
                                        <option value="<?php echo $key; ?>"><?php echo htmlspecialchars($value); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="mb-6">
                            <label for="description" class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                            <textarea name="description" id="description" rows="4" required class="w-full p-3 border border-gray-300 rounded-md"></textarea>
                        </div>
                        
                        <div class="mb-6">
                            <label class="block text-lg font-bold text-gray-800 mb-3">Seminar Banner Image</label>
                            <input type="hidden" name="seminar_image_url" id="seminar_image_url" value="<?php echo htmlspecialchars($available_images[0]); ?>">
                            <div class="grid grid-cols-5 gap-3 mb-4" id="image-selection">
                                <?php foreach ($available_images as $index => $url): ?>
                                    <img src="<?php echo htmlspecialchars($url); ?>" class="image-card rounded-md <?php echo $index === 0 ? 'selected' : ''; ?>" data-image-url="<?php echo htmlspecialchars($url); ?>" onclick="selectDefaultImage(this, 'create')">
                                <?php endforeach; ?>
                            </div>
                            <label for="seminar_banner" class="block text-sm font-medium text-gray-700 mb-1">Or Upload Custom Banner Image (JPG/PNG/GIF)</label>
                            <div class="image-upload-group flex items-center p-3 border border-gray-300 rounded-md bg-gray-50">
                                <input type="file" name="seminar_banner" id="seminar_banner" accept="image/*" class="hidden" onchange="handleBannerUpload(this, 'create')">
                                <span id="banner-filename" class="flex-grow text-sm text-gray-500">
                                    <i class="fas fa-image mr-1"></i> Choose a banner image...
                                </span>
                                <label for="seminar_banner" class="cursor-pointer inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                    Browse
                                </label>
                            </div>
                        </div>

                        <div class="mb-8">
                            <label for="attachment" class="block text-sm font-medium text-gray-700 mb-1">Material Attachment (Optional)</label>
                            <div class="attachment-upload-group flex items-center p-3 border border-gray-300 rounded-md bg-gray-50">
                                <input type="file" name="attachment" id="attachment" class="hidden" onchange="handleAttachmentUpload(this, 'create')">
                                <span id="upload-filename" class="flex-grow text-sm text-gray-500">
                                    <i class="fas fa-file-upload mr-1"></i> Choose file...
                                </span>
                                <label for="attachment" class="cursor-pointer inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                    Browse
                                </label>
                            </div>
                        </div>

                        <div class="mt-8">
                            <button type="submit" class="w-full inline-flex justify-center py-3 px-6 border border-transparent shadow-sm text-base font-medium rounded-md text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                                <i class="fas fa-paper-plane mr-2"></i> Schedule Seminar
                            </button>
                        </div>
                    </form>
                </div>
                
                <div id="attendance-content" class="tab-content p-4 md:p-8 bg-white rounded-xl shadow-2xl <?php echo $active_tab == 'attendance' ? '' : 'hidden'; ?>" role="tabpanel">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6 border-b pb-2">Seminar Attendance Scanner</h2>

                    <div class="bg-white p-6 rounded-xl shadow-lg mb-6 border border-gray-100">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Manual Entry (For Unreadable Codes)</h3>

                        <form id="manualScanForm" class="flex flex-col sm:flex-row gap-2 mb-4">
                            <input type="text" id="manual_barcode" placeholder="Enter Barcode (e.g., RESIDENT-ID-1234) or Resident ID" class="flex-grow p-2 border border-gray-300 rounded-lg focus:ring-indigo-500 focus:border-indigo-500" required>
                            <button type="submit" class="bg-indigo-600 text-white p-2 rounded-lg hover:bg-indigo-700 transition-colors flex-shrink-0">Log Barcode/ID</button>
                        </form>

                        <div class="relative flex items-center py-2">
                            <div class="flex-grow border-t border-gray-300"></div>
                            <span class="flex-shrink mx-4 text-gray-400 text-sm">OR Select from List</span>
                            <div class="flex-grow border-t border-gray-300"></div>
                        </div>

                        <form id="manualSelectForm" class="flex flex-col sm:flex-row gap-2">
                            <select id="manual_select_user" class="flex-grow p-2 border border-gray-300 rounded-lg focus:ring-green-500 focus:border-green-500" required>
                                <option value="" disabled selected>Select Approved Resident</option>
                                <?php 
                                // This loop uses the data fetched in the PHP section above
                                foreach ($approved_users as $user) {
                                    echo '<option value="' . htmlspecialchars($user['barcode_value']) . '">' . htmlspecialchars($user['full_name']) . '</option>';
                                }
                                ?>
                            </select>
                            <button type="submit" class="bg-green-600 text-white p-2 rounded-lg hover:bg-green-700 transition-colors flex-shrink-0">Log Selected</button>
                        </form>
                    </div>
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <div class="lg:col-span-1 space-y-6">
                            <div class="bg-white p-6 rounded-xl shadow-lg border border-gray-100">
                                <label for="current_seminar_id" class="block text-sm font-medium text-gray-700 mb-2">Select Seminar to Record Attendance:</label>
                                <select id="current_seminar_id" onchange="handleSeminarChange(this.value)" class="w-full p-3 border border-gray-300 rounded-md focus:ring-indigo-500 focus:border-indigo-500">
                                    <option value="0">-- Select a Seminar --</option>
                                    <?php foreach ($seminars_for_attendance as $seminar): ?>
                                        <option value="<?php echo htmlspecialchars($seminar['seminar_id']); ?>">
                                            <?php echo htmlspecialchars($seminar['seminar_title']); ?> (<?php echo (new DateTime($seminar['seminar_date']))->format('M d, Y'); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="bg-white p-6 rounded-xl shadow-lg result-card border border-gray-100">
                                <h3 class="text-lg font-semibold text-gray-800 mb-3 text-center">Scan Status</h3>
                                <div id="scan_status_message" class="text-center p-4">
                                    Please select a seminar to begin.
                                </div>
                                <div id="scan_status_user" class="text-center py-2">
                                    </div>
                                <div id="attendee-spinner" class="hidden text-center mt-3">
                                    <i class="fas fa-spinner fa-spin text-indigo-500 text-2xl"></i>
                                </div>
                            </div>
                            
                            <div id="scanner-area" class="bg-gray-800 p-4 rounded-xl shadow-lg border-4 border-gray-700 hidden">
                                <h3 class="text-lg font-semibold text-white mb-3 text-center">Live QR/Barcode Scanner</h3>
                                <div id="reader"></div>
                            </div>
                        </div>

                        <div class="lg:col-span-2 space-y-4">
                            <div class="bg-white p-6 rounded-xl shadow-lg border border-gray-100">
                                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Attendees List (<span id="attendee-count">0</span>)</h3>
                                <div id="attendees-list-container" class="max-h-96 overflow-y-auto space-y-3">
                                    <div class="text-center text-gray-500 p-4" id="initial-attendee-message">
                                        Select a seminar to load the list of attendees.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="edit-content" class="tab-content p-4 md:p-8 bg-white rounded-xl shadow-2xl <?php echo $active_tab == 'edit' ? '' : 'hidden'; ?>" role="tabpanel">
                    <?php if ($edit_seminar): ?>
                        <h2 class="text-2xl font-bold text-gray-800 mb-6 border-b pb-2">Editing Seminar: <?php echo htmlspecialchars($edit_seminar['seminar_title']); ?></h2>
                        <form action="admin-create-view-seminar.php" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="update_seminar" value="1">
                            <input type="hidden" name="seminar_id" value="<?php echo htmlspecialchars($edit_seminar['seminar_id']); ?>">
                            <input type="hidden" name="existing_image_url" value="<?php echo htmlspecialchars($edit_seminar['seminar_image_url']); ?>">
                            <input type="hidden" name="existing_attachments_path" value="<?php echo htmlspecialchars($edit_seminar['attachments_path']); ?>">
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                                <div>
                                    <label for="edit_seminar_title" class="block text-sm font-medium text-gray-700 mb-1">Seminar Title</label>
                                    <input type="text" name="seminar_title" id="edit_seminar_title" value="<?php echo htmlspecialchars($edit_seminar['seminar_title']); ?>" required class="w-full p-3 border border-gray-300 rounded-md">
                                </div>
                                <div>
                                    <label for="edit_seminar_date" class="block text-sm font-medium text-gray-700 mb-1">Date</label>
                                    <input type="date" name="seminar_date" id="edit_seminar_date" value="<?php echo htmlspecialchars($edit_seminar['seminar_date']); ?>" required class="w-full p-3 border border-gray-300 rounded-md">
                                </div>
                                <div>
                                    <label for="edit_start_time" class="block text-sm font-medium text-gray-700 mb-1">Start Time</label>
                                    <input type="time" name="start_time" id="edit_start_time" value="<?php echo htmlspecialchars($edit_seminar['start_time']); ?>" required class="w-full p-3 border border-gray-300 rounded-md">
                                </div>
                                <div>
                                    <label for="edit_end_time" class="block text-sm font-medium text-gray-700 mb-1">End Time</label>
                                    <input type="time" name="end_time" id="edit_end_time" value="<?php echo htmlspecialchars($edit_seminar['end_time']); ?>" required class="w-full p-3 border border-gray-300 rounded-md">
                                </div>
                            </div>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                                <div>
                                    <label for="edit_location" class="block text-sm font-medium text-gray-700 mb-1">Location</label>
                                    <select id="edit_location" name="location" onchange="toggleOtherLocation(this.value, 'edit')" class="w-full p-3 border border-gray-300 rounded-md" required>
                                        <option value="">-- Select Location --</option>
                                        <?php $is_other_custom = true; foreach ($available_locations as $loc): $selected = ($edit_seminar['location'] == $loc) ? 'selected' : ''; if ($selected) $is_other_custom = false; ?>
                                            <option value="<?php echo htmlspecialchars($loc); ?>" <?php echo $selected; ?>><?php echo htmlspecialchars($loc); ?></option>
                                        <?php endforeach; ?>
                                        <?php if ($is_other_custom && !in_array($edit_seminar['location'], $available_locations)): ?>
                                            <option value="Other" selected>Other</option>
                                        <?php endif; ?>
                                    </select>
                                </div>
                                <div id="edit_other_location_group" class="<?php echo ($is_other_custom && !in_array($edit_seminar['location'], $available_locations)) ? '' : 'hidden'; ?>">
                                    <label for="edit_other_location" class="block text-sm font-medium text-gray-700 mb-1">Specify Other Location</label>
                                    <input type="text" name="other_location" id="edit_other_location" value="<?php echo $is_other_custom ? htmlspecialchars($edit_seminar['location']) : ''; ?>" class="w-full p-3 border border-gray-300 rounded-md" placeholder="e.g., Area 5 Basketball Court">
                                </div>
                                <div>
                                    <label for="edit_target_area" class="block text-sm font-medium text-gray-700 mb-1">Target Area</label>
                                    <select id="edit_target_area" name="target_area" class="w-full p-3 border border-gray-300 rounded-md" required>
                                        <?php foreach ($high_consumption_areas as $key => $value): $selected = ($edit_seminar['target_area'] == $key) ? 'selected' : ''; ?>
                                            <option value="<?php echo $key; ?>" <?php echo $selected; ?>><?php echo htmlspecialchars($value); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="mb-6">
                                <label for="edit_description" class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                                <textarea name="description" id="edit_description" rows="4" required class="w-full p-3 border border-gray-300 rounded-md"><?php echo htmlspecialchars($edit_seminar['description']); ?></textarea>
                            </div>
                            
                            <div class="mb-6">
                                <label class="block text-lg font-bold text-gray-800 mb-3">Seminar Banner Image</label>
                                <input type="hidden" name="seminar_image_url" id="edit_seminar_image_url" value="<?php echo htmlspecialchars($edit_seminar['seminar_image_url']); ?>">
                                
                                <p class="text-sm text-gray-500 mb-2">Current Image: <img src="<?php echo htmlspecialchars($edit_seminar['seminar_image_url']); ?>" alt="Current Banner" class="inline-block w-20 h-20 object-cover rounded-md border"></p>

                                <label class="block text-sm font-medium text-gray-700 mb-1 mt-4">Select New Default Image (or re-upload)</label>
                                <div class="grid grid-cols-5 gap-3 mb-4" id="edit-image-selection">
                                    <?php 
                                    $is_default_selected = in_array($edit_seminar['seminar_image_url'], $available_images);
                                    foreach ($available_images as $url): 
                                        $selected = ($edit_seminar['seminar_image_url'] == $url) ? 'selected' : '';
                                    ?>
                                        <img src="<?php echo htmlspecialchars($url); ?>" class="image-card rounded-md <?php echo $selected; ?>" data-image-url="<?php echo htmlspecialchars($url); ?>" onclick="selectDefaultImage(this, 'edit')">
                                    <?php endforeach; ?>
                                </div>

                                <label for="edit_seminar_banner" class="block text-sm font-medium text-gray-700 mb-1">Or Upload Custom Banner Image (JPG/PNG/GIF)</label>
                                <div id="edit-image-upload-group" class="image-upload-group flex items-center p-3 border border-gray-300 rounded-md bg-gray-50 <?php echo !$is_default_selected ? 'selected' : ''; ?>">
                                    <input type="file" name="seminar_banner" id="edit_seminar_banner" accept="image/*" class="hidden" onchange="handleBannerUpload(this, 'edit')">
                                    <span id="edit-banner-filename" class="flex-grow text-sm text-gray-500">
                                        <i class="fas fa-image mr-1"></i> 
                                        <?php echo !$is_default_selected ? 'New file selected or retaining custom URL' : 'Choose a banner image...'; ?>
                                    </span>
                                    <label for="edit_seminar_banner" class="cursor-pointer inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                        Browse
                                    </label>
                                </div>
                            </div>
                            
                            <div class="mb-8">
                                <label for="edit_attachment" class="block text-sm font-medium text-gray-700 mb-1">Material Attachment (Optional)</label>
                                <?php if (!empty($edit_seminar['attachments_path'])): ?>
                                    <p class="text-sm text-gray-500 mb-2">Current Attachment: <a href="<?php echo htmlspecialchars($edit_seminar['attachments_path']); ?>" target="_blank" class="text-indigo-600 hover:text-indigo-800"><i class="fas fa-file-alt mr-1"></i> View Current File</a></p>
                                <?php endif; ?>
                                <div id="edit-attachment-upload-group" class="attachment-upload-group flex items-center p-3 border border-gray-300 rounded-md bg-gray-50">
                                    <input type="file" name="attachment" id="edit_attachment" class="hidden" onchange="handleAttachmentUpload(this, 'edit')">
                                    <span id="edit-upload-filename" class="flex-grow text-sm text-gray-500">
                                        <i class="fas fa-file-upload mr-1"></i> Choose new file to replace existing (if any)...
                                    </span>
                                    <label for="edit_attachment" class="cursor-pointer inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                        Browse
                                    </label>
                                </div>
                            </div>

                            <div class="mt-8 flex space-x-4">
                                <button type="submit" class="w-full inline-flex justify-center py-3 px-6 border border-transparent shadow-sm text-base font-medium rounded-md text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                                    <i class="fas fa-save mr-2"></i> Update Seminar
                                </button>
                                <a href="admin-create-view-seminar.php?tab=view" class="w-full inline-flex justify-center py-3 px-6 border border-gray-300 shadow-sm text-base font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                    Cancel
                                </a>
                            </div>
                        </form>
                    <?php else: ?>
                        <p class="text-center py-10 text-gray-500">Select a seminar to edit from the "View Seminars" tab.</p>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </div>

    <script>
        let html5QrCode = null;
        let lastScanResult = null; // Store the last successfully scanned code

        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('-translate-x-full');
        }

        document.getElementById('sidebar-toggle').addEventListener('click', toggleSidebar);

        function handleFileAttachmentDisplay(input, type) {
            const filenameSpanId = type === 'create' ? 'upload-filename' : 'edit-upload-filename';
            const filenameSpan = document.getElementById(filenameSpanId);
            
            if (input.files.length > 0) {
                filenameSpan.innerHTML = '<i class="fas fa-file-alt mr-1"></i> ' + input.files[0].name;
            } else {
                filenameSpan.innerHTML = '<i class="fas fa-file-upload mr-1"></i> Choose file...';
            }
        }
        
        function handleBannerUpload(input, type) {
            const filenameSpanId = type === 'create' ? 'banner-filename' : 'edit-banner-filename';
            const uploadGroupClass = type === 'create' ? '.image-upload-group' : '#edit-image-upload-group';
            const hiddenInputId = type === 'create' ? 'seminar_image_url' : 'edit_seminar_image_url';
            
            const filenameSpan = document.getElementById(filenameSpanId);
            const uploadGroup = document.querySelector(uploadGroupClass);
            const hiddenInput = document.getElementById(hiddenInputId);

            if (input.files.length > 0) {
                filenameSpan.innerHTML = '<i class="fas fa-image mr-1"></i> ' + input.files[0].name;
                uploadGroup.classList.add('selected');
                
                // Deselect all default images and set hidden field to signal custom upload
                document.querySelectorAll(`#${type}-image-selection .image-card`).forEach(img => img.classList.remove('selected'));
                hiddenInput.value = 'CUSTOM_UPLOAD_PENDING';
            } else {
                filenameSpan.innerHTML = '<i class="fas fa-image mr-1"></i> Choose a banner image...';
                uploadGroup.classList.remove('selected');
                // Revert to default selected image if no file is chosen
                const selectedDefault = document.querySelector(`#${type}-image-selection .image-card.selected`);
                if (selectedDefault) {
                     hiddenInput.value = selectedDefault.getAttribute('data-image-url');
                }
            }
        }
        
        function handleAttachmentUpload(input, type) {
            const filenameSpanId = type === 'create' ? 'upload-filename' : 'edit-upload-filename';
            const filenameSpan = document.getElementById(filenameSpanId);
            
            if (input.files.length > 0) {
                filenameSpan.innerHTML = '<i class="fas fa-file-alt mr-1"></i> ' + input.files[0].name;
            } else {
                filenameSpan.innerHTML = '<i class="fas fa-file-upload mr-1"></i> Choose file...';
            }
        }

        function selectDefaultImage(imageElement, type) {
            const containerId = type === 'create' ? 'image-selection' : 'edit-image-selection';
            const hiddenInputId = type === 'create' ? 'seminar_image_url' : 'edit_seminar_image_url';
            const uploadGroupClass = type === 'create' ? '.image-upload-group' : '#edit-image-upload-group';
            const bannerInputId = type === 'create' ? 'seminar_banner' : 'edit_seminar_banner';

            document.querySelectorAll(`#${containerId} .image-card`).forEach(img => {
                img.classList.remove('selected');
            });
            imageElement.classList.add('selected');
            
            // Set the hidden field value to the selected default URL
            document.getElementById(hiddenInputId).value = imageElement.getAttribute('data-image-url');
            
            // Clear custom upload state
            const uploadGroup = document.querySelector(uploadGroupClass);
            const bannerInput = document.getElementById(bannerInputId);
            
            if (uploadGroup) uploadGroup.classList.remove('selected');
            if (bannerInput) {
                bannerInput.value = ''; // Clear the file input
                handleBannerUpload(bannerInput, type); // Update the filename span
            }
        }

        function toggleOtherLocation(value, type) {
            const group = document.getElementById(`${type}_other_location_group`);
            if (value === 'Other') {
                group.classList.remove('hidden');
            } else {
                group.classList.add('hidden');
            }
        }
        
        function showTab(tabName) {
            document.querySelectorAll('.tab-content').forEach(el => el.classList.add('hidden'));
            document.querySelectorAll('.tab-button').forEach(el => el.classList.remove('text-indigo-600', 'border-indigo-600', 'active'));
            document.querySelectorAll('.tab-button').forEach(el => el.classList.add('hover:text-gray-600', 'hover:border-gray-300', 'border-transparent'));
            
            document.getElementById(tabName + '-content').classList.remove('hidden');
            const tabButton = document.getElementById(tabName + '-tab');
            if(tabButton) {
                tabButton.classList.add('text-indigo-600', 'border-indigo-600', 'active');
                tabButton.classList.remove('hover:text-gray-600', 'hover:border-gray-300', 'border-transparent');
            }
            
            if (tabName === 'attendance') {
                const seminarId = document.getElementById('current_seminar_id').value;
                if (seminarId !== '0') {
                    startScanner();
                    fetchAttendeesList(seminarId);
                }
            } else {
                stopScanner();
            }

            document.getElementById('edit-tab-li').classList.add('hidden');
            if (tabName === 'edit') {
                 document.getElementById('edit-tab-li').classList.remove('hidden');
            }
        }

        // --- SCANNER LOGIC ---

        function startScanner() {
            const scannerArea = document.getElementById('scanner-area');
            const readerId = 'reader';

            // Only start if a seminar is selected and the scanner is not running
            if (document.getElementById('current_seminar_id').value === '0') return;

            scannerArea.classList.remove('hidden');
            
            if (!html5QrCode) {
                html5QrCode = new Html5Qrcode(readerId);
            }

            // Check if already running before starting
            if (html5QrCode.isScanning) {
                console.log("Scanner already running.");
                return;
            }

            const qrCodeSuccessCallback = (decodedText, decodedResult) => {
                if (decodedText !== lastScanResult) {
                    lastScanResult = decodedText; // Update last scanned result
                    logAttendance(decodedText);
                    
                    // Reset lastScanResult after a short delay to allow rescanning same code
                    setTimeout(() => { lastScanResult = null; }, 5000); 
                }
            };

            const config = { fps: 10, qrbox: { width: 250, height: 250 } };

            html5QrCode.start({ facingMode: "environment" }, config, qrCodeSuccessCallback)
            .catch((err) => {
                console.error("QR Code Scanner failed to start:", err);
                // Fallback message
                document.getElementById('scanner-area').innerHTML = '<p class="text-white text-center p-4">Error starting camera. Please ensure your camera is enabled and try reloading the page.</p>';
            });
        }

        function stopScanner() {
            if (html5QrCode && html5QrCode.isScanning) {
                html5QrCode.stop().catch(err => {
                    console.error("Error stopping scanner:", err);
                });
            }
            const scannerArea = document.getElementById('scanner-area');
            scannerArea.classList.add('hidden');
        }

        function handleSeminarChange(seminarId) {
            if (seminarId !== '0') {
                startScanner();
                fetchAttendeesList(seminarId);
                document.getElementById('scan_status_message').innerText = "Ready to scan! Please scan a resident's QR/Barcode.";
                document.getElementById('scan_status_message').className = 'text-center p-4 text-indigo-600 font-semibold';
            } else {
                stopScanner();
                document.getElementById('scan_status_message').innerText = "Please select a seminar to begin.";
                document.getElementById('scan_status_message').className = 'text-center p-4';
                document.getElementById('attendees-list-container').innerHTML = `<div class="text-center text-gray-500 p-4" id="initial-attendee-message">Select a seminar to load the list of attendees.</div>`;
                document.getElementById('attendee-count').innerText = '0';
            }
        }

        function renderAttendeesList(attendees) {
            const container = document.getElementById('attendees-list-container');
            const countSpan = document.getElementById('attendee-count');
            
            container.innerHTML = '';
            countSpan.innerText = attendees.length;

            if (attendees.length === 0) {
                container.innerHTML = `<div class="text-center text-gray-500 p-4">No attendees logged yet.</div>`;
                return;
            }

            attendees.forEach(attendee => {
                const item = document.createElement('div');
                item.className = 'flex items-center space-x-3 p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors border border-gray-100';
                item.innerHTML = `
                    <img src="${attendee.profile_picture_attachment || 'assets/default-pp.jpg'}" alt="${attendee.first_name}" class="w-10 h-10 rounded-full object-cover border-2 border-indigo-300 flex-shrink-0">
                    <div class="flex-grow">
                        <p class="font-semibold text-gray-900">${attendee.last_name}, ${attendee.first_name}</p>
                        <p class="text-xs text-gray-500">Area ${attendee.area}</p>
                    </div>
                    <span class="text-xs font-medium text-green-600 flex-shrink-0">${attendee.formatted_time}</span>
                `;
                container.appendChild(item);
            });
        }
        
        function fetchAttendeesList(seminarId) {
             const container = document.getElementById('attendees-list-container');
             container.innerHTML = `<div class="text-center text-gray-500 p-4"><i class="fas fa-spinner fa-spin mr-2"></i> Loading attendees...</div>`;

             fetch('admin-create-view-seminar.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax_fetch_attendees=1&seminar_id=${encodeURIComponent(seminarId)}`
             })
             .then(response => response.json())
             .then(data => {
                 if (data.success && data.attendees) {
                     renderAttendeesList(data.attendees);
                 } else {
                     container.innerHTML = `<div class="text-center text-red-500 p-4">Error loading list.</div>`;
                 }
             })
             .catch(error => {
                 console.error('Error fetching attendees:', error);
                 container.innerHTML = `<div class="text-center text-red-500 p-4">Network error.</div>`;
             });
        }


        // Function that sends the barcode/ID to the PHP endpoint
        function logAttendance(barcode) {
            const seminarId = document.getElementById('current_seminar_id').value;
            const statusBox = document.getElementById('scan_status_message');
            const statusUser = document.getElementById('scan_status_user');

            if (seminarId === '0') {
                statusBox.innerText = "❌ Please select a seminar first.";
                statusBox.className = 'text-center p-4 text-red-600 font-bold';
                return;
            }

            // Show loading state
            statusBox.innerText = "Processing entry: " + barcode + "...";
            statusBox.className = 'text-center p-4 text-yellow-600 font-semibold';
            statusUser.innerHTML = '';
            document.getElementById('attendee-spinner').classList.remove('hidden');

            // AJAX call to the PHP logging endpoint
            fetch('admin-create-view-seminar.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `ajax_log=1&barcode=${encodeURIComponent(barcode)}&seminar_id=${encodeURIComponent(seminarId)}`
            })
            .then(response => response.json())
            .then(data => {
                document.getElementById('attendee-spinner').classList.add('hidden');
                
                if (data.success) {
                    statusBox.innerText = data.message;
                    statusBox.className = 'text-center p-4 font-bold ' + (data.status === 'attended' ? 'text-yellow-600' : 'text-green-600');
                    
                    // Display user info on successful log or existing log
                    if (data.user) {
                        statusUser.innerHTML = `
                            <div class="flex items-center justify-center space-x-4">
                                <img src="${data.user.profile_picture_attachment || 'assets/default-pp.jpg'}" alt="${data.user.first_name}" class="w-12 h-12 rounded-full object-cover border-2 ${data.status === 'attended' ? 'border-yellow-500' : 'border-green-500'}">
                                <div>
                                    <p class="font-semibold text-gray-800">${data.user.first_name} ${data.user.last_name}</p>
                                    <p class="text-sm text-gray-500">Area ${data.user.area}</p>
                                </div>
                            </div>
                        `;
                    }
                    
                    // Refresh the attendee list
                    if (data.attendees) {
                        renderAttendeesList(data.attendees);
                    }
                } else {
                    // Handle user not found or other errors
                    statusBox.innerText = data.message;
                    statusBox.className = 'text-center p-4 text-red-600 font-bold';
                    statusUser.innerHTML = '';
                }
                
                // Set a timeout to clear the status after a few seconds
                setTimeout(() => {
                    statusBox.innerText = '';
                    statusBox.className = 'p-4';
                    statusUser.innerHTML = '';
                }, 5000); 
            })
            .catch(error => {
                document.getElementById('attendee-spinner').classList.add('hidden');
                statusBox.innerText = "❌ Network or Server Error. Check console.";
                statusBox.className = 'text-center p-4 text-red-600 font-bold';
                console.error('Error logging attendance:', error);
            });
        }


        document.addEventListener('DOMContentLoaded', function() {
            showTab('<?php echo $active_tab; ?>'); 
            const createDefaultImageCards = document.querySelectorAll('#image-selection .image-card');
            if (createDefaultImageCards.length > 0) selectDefaultImage(createDefaultImageCards[0], 'create');
            
            // --- Manual Entry Form Listeners (THE FIX) ---
            // 1. Barcode Input Listener (For quick manual entry/scanner input)
            document.getElementById('manualScanForm').addEventListener('submit', function(e) {
                e.preventDefault(); 
                const barcodeInput = document.getElementById('manual_barcode');
                if (barcodeInput.value.trim()) {
                    logAttendance(barcodeInput.value.trim());
                }
                barcodeInput.value = '';
            });

            // 2. Dropdown Select Listener (For unreadable codes/manual selection)
            document.getElementById('manualSelectForm').addEventListener('submit', function(e) {
                e.preventDefault(); 
                const select = document.getElementById('manual_select_user');
                if (select.value) {
                    logAttendance(select.value); // Pass the selected user's barcode_value (or user_id)
                }
            });
            // --- END Manual Entry Form Listeners ---

            const urlParams = new URLSearchParams(window.location.search);
            const redirectBarcode = urlParams.get('barcode');
            const redirectSeminarId = urlParams.get('seminar_id');
            if (redirectBarcode && redirectSeminarId) {
                document.getElementById('current_seminar_id').value = redirectSeminarId;
                showTab('attendance');
                logAttendance(redirectBarcode);
                history.replaceState(null, '', 'admin-create-view-seminar.php?tab=attendance');
            }
        });
    </script>
</body>
</html>
