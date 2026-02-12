<?php
session_start();
include 'db.php'; // Ensure this path is correct

// --- PHPMailer Dependencies ---
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require 'PHPMailer-master/src/Exception.php'; 
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

// Set timezone to Manila
date_default_timezone_set('Asia/Manila');

// Check if a user is logged in and is an staff
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
    echo "<script>window.location.href='login.php';</script>";
    exit();
}

// --- Email Notification Helper Function ---
function send_video_notification($recipients, $video_title, $video_description, $subject_prefix) {
    if (empty($recipients)) {
        return ['success' => true, 'message' => "No users to notify."];
    }
    
    $mail = new PHPMailer(true);

    try {
        // Server settings (Using provided Gmail settings from previous files)
        $mail->isSMTP();                                            
        $mail->Host       = 'smtp.gmail.com';                       
        $mail->SMTPAuth   = true;                                   
        $mail->Username   = 'lgu1.infrastructureutilities@gmail.com'; // staff Email
        $mail->Password   = 'kpyv rwvp tmxw zvoq';                   // staff App Password
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;            
        $mail->Port       = 465;                                    

        // Sender
        $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Staff - Video System');
        
        // Content
        $mail->isHTML(true);                                  
        $mail->Subject = $subject_prefix . ': ' . $video_title;
        $mail->Body    = "
            <p>Dear Resident,</p>
            <p>A new seminar video, **" . htmlspecialchars($video_title) . "**, has been uploaded or you've been reminded to watch it.</p>
            <hr>
            <p><strong>Video Details:</strong></p>
            <ul>
                <li><strong>Title:</strong> " . htmlspecialchars($video_title) . "</li>
                <li><strong>Description:</strong> " . nl2br(htmlspecialchars($video_description)) . "</li>
            </ul>
            <hr>
            <p>Please log in to the resident dashboard to view the video.</p>
            <p>Sincerely,</p>
            <p>Administration Team</p>
        ";
        
        // Add recipients (using Bcc is generally better for bulk emails)
        foreach ($recipients as $email) {
            // Basic validation to prevent errors
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $mail->addBCC($email);
            }
        }
        
        $mail->send();
        return ['success' => true, 'message' => "Email notification sent to " . count($recipients) . " users."];

    } catch (Exception $e) {
        error_log("Mailer Error: {$mail->ErrorInfo}");
        $error_detail = strpos($mail->ErrorInfo, 'SMTP Error: Could not authenticate.') !== false ? 
                        "SMTP Authentication failed (Check App Password)." : $mail->ErrorInfo;
        return ['success' => false, 'message' => "Email notification failed. Mailer Error: {$error_detail}"];
    }
}
// --- END Email Notification Helper Function ---

// --- AJAX ENDPOINT: Archive Video (Soft Delete) ---
if (isset($_POST['archive_video']) && isset($_POST['video_id'])) {
    header('Content-Type: application/json');
    $video_id = (int)$_POST['video_id'];

    $sql_archive = "UPDATE seminar_videos SET is_archived = 1 WHERE video_id = ?";
    
    $stmt_archive = $conn->prepare($sql_archive);
    $stmt_archive->bind_param("i", $video_id);

    if ($stmt_archive->execute()) {
        echo json_encode(['success' => true, 'message' => 'Video successfully archived.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database Error: Failed to archive video.']);
    }
    
    $stmt_archive->close();
    $conn->close();
    exit();
}

// --- AJAX ENDPOINT: Restore Video (Unarchive) ---
if (isset($_POST['restore_video']) && isset($_POST['video_id'])) {
    header('Content-Type: application/json');
    $video_id = (int)$_POST['video_id'];

    // This correctly sets is_archived back to 0 (published)
    $sql_restore = "UPDATE seminar_videos SET is_archived = 0 WHERE video_id = ?"; 
    
    $stmt_restore = $conn->prepare($sql_restore);
    $stmt_restore->bind_param("i", $video_id);

    if ($stmt_restore->execute()) {
        echo json_encode(['success' => true, 'message' => 'Video successfully restored.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database Error: Failed to restore video.']);
    }
    
    $stmt_restore->close();
    $conn->close();
    exit();
}

// --- NEW AJAX ENDPOINT: Edit Video (Title and Description) ---
if (isset($_POST['update_video']) && isset($_POST['video_id']) && isset($_POST['title']) && isset($_POST['description'])) {
    header('Content-Type: application/json');
    
    $video_id = (int)$_POST['video_id'];
    $title = htmlspecialchars($_POST['title']);
    $description = htmlspecialchars($_POST['description']);
    $current_datetime = date('Y-m-d H:i:s'); // Get the current time for update timestamp

    // Update the title, description, and the upload_date field to act as the 'updated_at' timestamp
    $sql_update = "UPDATE seminar_videos SET title = ?, description = ?, upload_date = ? WHERE video_id = ?";
    
    $stmt_update = $conn->prepare($sql_update);
    $stmt_update->bind_param("sssi", $title, $description, $current_datetime, $video_id);

    if ($stmt_update->execute()) {
        echo json_encode(['success' => true, 'message' => 'Video details successfully **updated**.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database Error: Failed to update video details.']);
    }
    
    $stmt_update->close();
    $conn->close();
    exit();
}
// --- END ARCHIVE/RESTORE/EDIT ENDPOINTS ---


// --- AJAX ENDPOINT: Send Alert to Inactive Viewers ---
if (isset($_POST['send_inactive_notification']) && isset($_POST['video_id'])) {
    header('Content-Type: application/json');
    // Sanitize and prepare data
    $video_id = (int)$_POST['video_id'];
    $video_title = htmlspecialchars($_POST['video_title']);
    $video_description = htmlspecialchars($_POST['video_description']);

    // 1. Get emails of all approved residents who have NOT viewed the video
    $inactive_emails = [];
    $sql_inactive = "
        SELECT u.email 
        FROM users u
        WHERE u.user_role = 'resident'
          AND u.status = 'approved'
          AND u.user_id NOT IN (
            SELECT user_id 
            FROM video_views 
            WHERE video_id = ?
        )
    ";
    
    $stmt_inactive = $conn->prepare($sql_inactive);
    $stmt_inactive->bind_param("i", $video_id);
    $stmt_inactive->execute();
    $result_inactive = $stmt_inactive->get_result();
    
    while ($row = $result_inactive->fetch_assoc()) {
        $inactive_emails[] = $row['email'];
    }
    $stmt_inactive->close();

    if (empty($inactive_emails)) {
        echo json_encode(['success' => true, 'message' => 'All residents have already viewed this video. No emails sent.']);
        exit();
    }

    // 2. Send the email notification
    $notification_result = send_video_notification(
        $inactive_emails, 
        $video_title, 
        $video_description, 
        'REMINDER: Watch New Seminar Video'
    );

    $conn->close();
    echo json_encode($notification_result);
    exit();
}
// --- END NEW AJAX ENDPOINT ---


// --- AJAX ENDPOINT TO FETCH VIEWER DETAILS ---
if (isset($_POST['fetch_viewers']) && isset($_POST['video_id'])) {
    header('Content-Type: application/json');
    $video_id = (int)$_POST['video_id'];
    $viewers_list = [];

    $sql_viewers = "
        SELECT 
            u.first_name, 
            u.last_name, 
            u.email, 
            u.bar_code,
            MAX(vv.view_timestamp) AS last_viewed_at
        FROM video_views vv
        JOIN users u ON vv.user_id = u.user_id
        WHERE vv.video_id = ?
        GROUP BY u.user_id 
        ORDER BY last_viewed_at DESC
    ";
    
    $stmt_viewers = $conn->prepare($sql_viewers);
    $stmt_viewers->bind_param("i", $video_id);
    $stmt_viewers->execute();
    $result_viewers = $stmt_viewers->get_result();
    
    while($row = $result_viewers->fetch_assoc()) {
        $viewers_list[] = [
            'name' => strtoupper(htmlspecialchars($row['first_name'] . ' ' . $row['last_name'])),
            'email' => strtoupper(htmlspecialchars($row['email'])),
            'barcode' => strtoupper(htmlspecialchars($row['bar_code'] ?? 'N/A')),
            'last_viewed_at' => (new DateTime($row['last_viewed_at']))->format('M d, Y h:i A'),
        ];
    }
    $stmt_viewers->close();
    $conn->close();
    echo json_encode(['success' => true, 'viewers' => $viewers_list]);
    exit();
}
// --- END AJAX ENDPOINT ---


// --- PRG Pattern Implementation: Load and Clear Messages ---
$message = '';
$error = false;
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $error = $_SESSION['error'];
    unset($_SESSION['message']);
    unset($_SESSION['error']);
}

// --- Helper Function to extract YouTube ID ---
function getYoutubeId($url) {
    $parts = parse_url($url);
    if (isset($parts['query'])) {
        parse_str($parts['query'], $params);
        if (isset($params['v'])) { return $params['v']; }
    }
    if (isset($parts['path'])) {
        $path_parts = explode('/', trim($parts['path'], '/'));
        if (in_array('embed', $path_parts) && count($path_parts) > 1) { return $path_parts[1]; }
        if (count($path_parts) == 1 && $parts['host'] == 'youtu.be') { return $path_parts[0]; }
    }
    return false;
}

// --- Form Submission Handling (For upload/insert - Initial Email Alert) ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['upload_video'])) {
    $title = htmlspecialchars($_POST['title']);
    $description = htmlspecialchars($_POST['description']);
    $video_source = htmlspecialchars($_POST['video_source']);
    $staff_id = $_SESSION['user_id'];
    
    $video_url = null;
    $video_type = null;
    $thumbnail_url = null;
    $upload_success = false;

    // --- Video upload logic ---
    if ($video_source === 'youtube') {
        $url = htmlspecialchars($_POST['youtube_url']);
        $youtube_id = getYoutubeId($url);

        if ($youtube_id) {
            $video_url = $youtube_id;
            $video_type = 'youtube';
            $thumbnail_url = "https://img.youtube.com/vi/{$youtube_id}/mqdefault.jpg";
            $upload_success = true;
        } else {
            $_SESSION['message'] = "Invalid YouTube URL provided.";
            $_SESSION['error'] = true;
        }

    } elseif ($video_source === 'disk') {
        $video_file_ok = isset($_FILES['video_file']) && $_FILES['video_file']['error'] === UPLOAD_ERR_OK;
        $thumb_file_ok = isset($_FILES['thumbnail_file']) && $_FILES['thumbnail_file']['error'] === UPLOAD_ERR_OK;

        if ($video_file_ok && $thumb_file_ok) {
            $video_upload_dir = 'uploads/videos/';
            $thumb_upload_dir = 'uploads/thumbnails/';
            if (!is_dir($video_upload_dir)) { mkdir($video_upload_dir, 0777, true); }
            if (!is_dir($thumb_upload_dir)) { mkdir($thumb_upload_dir, 0777, true); }

            $video_info = pathinfo($_FILES['video_file']['name']);
            $video_safe_filename = time() . '-' . uniqid() . '.' . strtolower($video_info['extension']);
            $video_target_file = $video_upload_dir . $video_safe_filename;
            $allowed_video_types = ['mp4', 'webm', 'ogg'];

            $thumb_info = pathinfo($_FILES['thumbnail_file']['name']);
            $thumb_safe_filename = time() . '-thumb-' . uniqid() . '.' . strtolower($thumb_info['extension']);
            $thumb_target_file = $thumb_upload_dir . $thumb_safe_filename;
            $allowed_thumb_types = ['jpg', 'jpeg', 'png', 'webp'];

            if (in_array(strtolower($video_info['extension']), $allowed_video_types) && in_array(strtolower($thumb_info['extension']), $allowed_thumb_types)) {
                if (move_uploaded_file($_FILES['video_file']['tmp_name'], $video_target_file) && move_uploaded_file($_FILES['thumbnail_file']['tmp_name'], $thumb_target_file)) {
                    $video_url = $video_target_file;
                    $thumbnail_url = $thumb_target_file; 
                    $video_type = 'upload';
                    $upload_success = true;
                } else {
                    $_SESSION['message'] = "Error moving one or both of the uploaded files.";
                    $_SESSION['error'] = true;
                }
            } else {
                $_SESSION['message'] = "Invalid file type. Video must be MP4/WebM/OGG and Thumbnail must be JPG/PNG/WebP.";
                $_SESSION['error'] = true;
            }
        } else {
            $_SESSION['message'] = "Both a video file and a thumbnail image are required for disk uploads.";
            $_SESSION['error'] = true;
        }
    }

    if ($upload_success) {
        // is_archived will default to 0 (active/published)
        $sql = "INSERT INTO seminar_videos (title, description, video_type, video_url, thumbnail_url, staff_id, is_archived) VALUES (?, ?, ?, ?, ?, ?, 0)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssssi", $title, $description, $video_type, $video_url, $thumbnail_url, $staff_id);
        
        if ($stmt->execute()) {
            $_SESSION['message'] = "Video '{$title}' successfully uploaded and published! 🎉";
            $_SESSION['error'] = false;
            
            // --- Email Notification Logic (Send to All) ---
            $resident_emails = [];
            $sql_emails = "SELECT email FROM users WHERE user_role = 'resident' AND status = 'approved'";
            $result_emails = $conn->query($sql_emails); 
            if ($result_emails) {
                while ($row = $result_emails->fetch_assoc()) {
                    $resident_emails[] = $row['email'];
                }
            }

            if (!empty($resident_emails)) {
                $notification_result = send_video_notification(
                    $resident_emails,
                    $title,
                    $description,
                    'NEW SEMINAR VIDEO AVAILABLE'
                );
                
                $_SESSION['message'] .= " (" . $notification_result['message'] . ")";
            }
            // --- END Email Notification Logic ---


        } else {
            $_SESSION['message'] = "Database Error: " . $conn->error;
            $_SESSION['error'] = true;
        }
        $stmt->close();
    }
    
    // Redirect to prevent form resubmission and display the status message
    header("Location: staff-upload-seminar-video.php");
    exit();
}
// --- END Form Submission Handling ---


// --- Main Video List Fetch (Split into Published and Archived) ---
$total_residents = 0;
$sql_residents = "SELECT COUNT(user_id) as total FROM users WHERE user_role = 'resident' AND status = 'approved'";
$resident_result = $conn->query($sql_residents);
if ($resident_result) {
    $row = $resident_result->fetch_assoc();
    $total_residents = $row['total'];
}

// 1. Fetch Published Videos (is_archived = 0)
$published_videos = [];
$sql_published = "
    SELECT 
        sv.*,
        (SELECT COUNT(DISTINCT vv.user_id) FROM video_views vv WHERE vv.video_id = sv.video_id) as view_count
    FROM seminar_videos sv
    WHERE sv.is_archived = 0 /* Only show active videos */
    ORDER BY sv.upload_date DESC
";
$published_result = $conn->query($sql_published);
if ($published_result) {
    while($row = $published_result->fetch_assoc()) {
        $published_videos[] = $row;
    }
}

// 2. Fetch Archived Videos (is_archived = 1)
$archived_videos = [];
$sql_archived = "
    SELECT 
        sv.*,
        (SELECT COUNT(DISTINCT vv.user_id) FROM video_views vv WHERE vv.video_id = sv.video_id) as view_count
    FROM seminar_videos sv
    WHERE sv.is_archived = 1 /* Only show archived videos */
    ORDER BY sv.upload_date DESC
";
$archived_result = $conn->query($sql_archived);
if ($archived_result) {
    while($row = $archived_result->fetch_assoc()) {
        $archived_videos[] = $row;
    }
}


$conn->close(); 
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seminar Videos</title>
    <link rel="icon" type="image/png" href="logo.jpg" />
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .video-card-img { height: 180px; width: 100%; object-fit: cover; }
        .hidden-content { display: none; }
        /* Modal backdrop styling - used for ALL modals */
        .modal-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.75); /* Darker backdrop for video modal */
            z-index: 50;
            display: none;
            justify-content: center;
            align-items: center;
        }
        .modal-content {
            max-width: 90%;
            max-height: 90%;
            overflow-y: auto;
            position: relative;
            z-index: 51;
        }
        /* Custom underline style for interactive text */
        .link-dashed {
            text-decoration: none;
            border-bottom: 1px dashed;
        }
        .link-dashed:hover {
            border-bottom: 1px solid;
        }
    </style>
</head>
<body class="bg-gray-100 font-sans">
    
    <?php include 'staff-sidebar.php'; ?>

    <div class="lg:ml-64 pt-20 p-4 md:pt-8 md:p-8">
        <header class="md:hidden fixed top-0 left-0 right-0 bg-white shadow-lg p-4 flex justify-start items-center space-x-3 z-40" id="mobile-header">
                <button id="sidebar-toggle" class="text-lgu-headline text-2xl p-1 rounded-md hover:bg-lgu-highlight/20 transition">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <h1 class="text-lg font-bold text-lgu-headline">Video Management</h1>
            </header>

            <header class="mb-6 hidden lg:block flex items-center space-x-3 border-b pb-4"> 
                <h1 class="text-3xl font-bold text-lgu-headline">Video Management</h1>
            </header>

        <div class="main-content">
            
            <?php if ($message): ?>
                <div id="status-message" class="p-4 mb-6 text-center rounded-lg <?php echo $error ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php else: ?>
                <div id="status-message" class="p-4 mb-6 text-center rounded-lg hidden"></div>
            <?php endif; ?>

            <div class="mb-2 flex justify-start">
                <button onclick="showUploadModal()" class="inline-flex items-center justify-center py-3 px-6 border border-transparent shadow-lg text-base font-medium rounded-xl text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition duration-150 ease-in-out">
                    <i class="fas fa-plus mr-2"></i> Upload New Video
                </button>
            </div>
<br>

            <div class="p-6 bg-white rounded-xl shadow-2xl mb-12">
                <h2 class="text-2xl font-bold text-gray-800 mb-6 border-b pb-2 flex items-center">
                    <i class="fas fa-video text-indigo-500 mr-3"></i> Published Videos 
                    <span class="ml-3 text-sm font-medium text-white bg-indigo-500 px-3 py-1 rounded-full"><?php echo count($published_videos); ?></span>
                </h2>
                
                <?php if (empty($published_videos)): ?>
                    <div class="text-center py-10 text-gray-500">
                        <i class="fas fa-cloud-upload-alt text-5xl mb-3"></i>
                        <p class="text-lg">No active videos are currently published. Click "Upload New Video" to begin.</p>
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                        <?php foreach ($published_videos as $video): 
                            $inactive_count = max(0, $total_residents - ($video['view_count'] ?? 0));
                            // Format upload_date for display
                            $upload_date = new DateTime($video['upload_date']);
                            $display_date = $upload_date->format('M d, Y');
                            $is_updated = (time() - $upload_date->getTimestamp() < 60); // Simple check if updated within last minute
                        ?>
                        <div class="bg-white rounded-xl overflow-hidden shadow-lg border border-gray-200 hover:shadow-xl transition duration-150">
                            <div class="video-card-img bg-gray-200 flex items-center justify-center">
                                <?php if (!empty($video['thumbnail_url'])): ?>
                                    <img src="<?php echo htmlspecialchars($video['thumbnail_url']); ?>" alt="Video Thumbnail" class="video-card-img">
                                <?php else: ?>
                                    <i class="fas fa-file-video text-6xl text-gray-500"></i>
                                <?php endif; ?>
                            </div>
                            <div class="p-4">
                                <h3 class="text-lg font-bold text-gray-900 mb-1 truncate"><?php echo htmlspecialchars($video['title']); ?></h3>
                                <p class="text-xs text-gray-500 mb-2">
                                    <i class="fas fa-upload mr-1"></i> 
                                    <?php if ($is_updated): ?>
                                        <span class="font-medium text-indigo-500">Updated: <?php echo $upload_date->format('M d, Y h:i A'); ?></span>
                                    <?php else: ?>
                                        Uploaded: <span class="font-medium"><?php echo $display_date; ?></span>
                                    <?php endif; ?>
                                </p>
                                <p class="text-sm text-gray-600 truncate-2-lines"><?php echo htmlspecialchars($video['description']); ?></p>
                                
                                <div class="mt-4 pt-2 border-t flex flex-col space-y-3">
                                    <button onclick="showVideoPlayerModal(
                                            '<?php echo $video['video_id']; ?>', 
                                            '<?php echo htmlspecialchars($video['video_type']); ?>', 
                                            '<?php echo htmlspecialchars($video['video_url']); ?>', 
                                            '<?php echo htmlspecialchars(addslashes($video['title'])); ?>'
                                        ); return false;"
                                       class="w-full text-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition duration-150 ease-in-out">
                                        <i class="fas fa-play-circle mr-2"></i> View Video
                                    </button>

                                    <div class="grid grid-cols-4 gap-3 pt-2 border-t">
                                        
                                        <a href="#" onclick="showViewersModal(<?php echo $video['video_id']; ?>, '<?php echo htmlspecialchars(addslashes($video['title'])); ?>'); return false;" 
                                           class="text-center text-xs font-bold text-indigo-600 hover:text-indigo-800 link-dashed flex flex-col items-center p-1 rounded hover:bg-indigo-50"
                                           title="Click to see who has viewed the video">
                                            <i class="fas fa-eye text-base mb-1"></i> 
                                            <span><?php echo number_format($video['view_count'] ?? 0); ?> Views</span>
                                        </a>
                                        
                                        <?php if ($inactive_count > 0): ?>
                                            <a href="#" onclick="sendInactiveViewerAlert(<?php echo $video['video_id']; ?>, '<?php echo htmlspecialchars(addslashes($video['title'])); ?>', '<?php echo htmlspecialchars(addslashes($video['description'])); ?>', <?php echo $inactive_count; ?>); return false;" 
                                               class="text-center text-xs text-red-500 hover:text-red-700 link-dashed flex flex-col items-center p-1 rounded hover:bg-red-50" 
                                               title="Click to send a reminder email to non-viewers">
                                                <i class="fas fa-bell text-base mb-1"></i> 
                                                <span>Alert <?php echo number_format($inactive_count); ?></span>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-center text-xs text-green-500 flex flex-col items-center p-1 rounded" title="All active residents have viewed this video">
                                                <i class="fas fa-check-circle text-base mb-1"></i> 
                                                <span>Complete</span>
                                            </span>
                                        <?php endif; ?>
                                        
                                        <a href="#" onclick="showEditModal(<?php echo $video['video_id']; ?>, '<?php echo htmlspecialchars(addslashes($video['title'])); ?>', '<?php echo htmlspecialchars(addslashes($video['description'])); ?>'); return false;" 
                                           class="text-center text-xs text-gray-700 hover:text-yellow-700 transition duration-150 flex flex-col items-center p-1 rounded hover:bg-gray-50"
                                           title="Edit Title and Description">
                                            <i class="fas fa-pencil-alt text-base mb-1"></i> 
                                            <span>Edit</span>
                                        </a>

                                        <a href="#" onclick="showArchiveConfirmModal(<?php echo $video['video_id']; ?>, '<?php echo htmlspecialchars(addslashes($video['title'])); ?>'); return false;" 
                                           class="text-center text-xs text-gray-700 hover:text-red-800 transition duration-150 flex flex-col items-center p-1 rounded hover:bg-gray-50"
                                           title="Archive this video">
                                            <i class="fas fa-archive text-base mb-1"></i> 
                                            <span>Archive</span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="p-6 bg-white rounded-xl shadow-2xl">
                <h2 class="text-2xl font-bold text-gray-800 mb-6 border-b pb-2 flex items-center">
                    <i class="fas fa-box-archive text-gray-500 mr-3"></i> Archived Videos 
                    <span class="ml-3 text-sm font-medium text-white bg-gray-500 px-3 py-1 rounded-full"><?php echo count($archived_videos); ?></span>
                </h2>
                
                <?php if (empty($archived_videos)): ?>
                    <div class="text-center py-10 text-gray-500">
                        <i class="fas fa-box-open text-5xl mb-3"></i>
                        <p class="text-lg">The archive is currently empty.</p>
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                        <?php foreach ($archived_videos as $video): ?>
                        <div class="bg-gray-50 rounded-xl overflow-hidden shadow-md border border-gray-300 relative opacity-80">
                            <div class="absolute inset-0 bg-gray-900 opacity-20 z-10"></div>
                            
                            <div class="video-card-img bg-gray-400 flex items-center justify-center">
                                <?php if (!empty($video['thumbnail_url'])): ?>
                                    <img src="<?php echo htmlspecialchars($video['thumbnail_url']); ?>" alt="Video Thumbnail" class="video-card-img filter grayscale">
                                <?php else: ?>
                                    <i class="fas fa-box-archive text-6xl text-white"></i>
                                <?php endif; ?>
                            </div>
                            <div class="p-4 relative z-20"> 
                                <h3 class="text-lg font-bold text-gray-900 mb-1 truncate"><?php echo htmlspecialchars($video['title']); ?></h3>
                                <p class="text-xs text-gray-500 mb-2">
                                    <i class="fas fa-upload mr-1"></i> Uploaded: 
                                    <span class="font-medium"><?php echo (new DateTime($video['upload_date']))->format('M d, Y'); ?></span>
                                </p>
                                <p class="text-sm text-gray-600 truncate-2-lines"><?php echo htmlspecialchars($video['description']); ?></p>
                                
                                <div class="mt-4 pt-2 border-t flex justify-between">
                                    <span class="text-sm font-medium text-gray-500 flex items-center">
                                        <i class="fas fa-eye mr-1"></i> Views: <?php echo number_format($video['view_count'] ?? 0); ?>
                                    </span>
                                    <a href="#" onclick="showRestoreConfirmModal(<?php echo $video['video_id']; ?>, '<?php echo htmlspecialchars(addslashes($video['title'])); ?>'); return false;" class="text-green-600 hover:text-green-800 transition duration-150 font-medium">
                                        <i class="fas fa-undo mr-1"></i> Restore
                                    </a>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
    
    <div id="videoPlayerModal" class="modal-backdrop">
        <div class="modal-content bg-gray-900 rounded-lg shadow-xl transform transition-all w-11/12 max-w-5xl">
            <div class="p-3 flex justify-between items-center bg-gray-800 rounded-t-lg">
                <h3 id="videoPlayerTitle" class="text-xl font-bold text-white truncate mr-4"></h3>
                <div class="flex space-x-2">
                    <button type="button" id="fullscreenButton" class="text-gray-300 hover:text-white p-2 rounded-full hover:bg-gray-700 transition" title="View Full Screen">
                        <i class="fas fa-expand text-lg"></i>
                    </button>
                    <button type="button" class="text-gray-300 hover:text-white p-2 rounded-full hover:bg-gray-700 transition" onclick="closeVideoPlayerModal()">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div id="videoContainer" class="relative w-full" style="padding-top: 56.25%;"> 
                </div>
            
        </div>
    </div>
    
    <div id="uploadModal" class="modal-backdrop">
        <div class="modal-content bg-white rounded-lg shadow-xl transform transition-all sm:w-full sm:max-w-4xl p-6">
            <div class="flex justify-between items-center border-b pb-3 mb-6">
                <h3 class="text-2xl font-bold text-gray-900 flex items-center"><i class="fas fa-cloud-upload-alt mr-2 text-indigo-600"></i> Upload New Seminar Video</h3>
                <button type="button" class="text-gray-400 hover:text-gray-600" onclick="closeUploadModal()">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            
            <form action="staff-upload-seminar-video.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="upload_video" value="1">
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                    <div>
                        <label for="title" class="block text-sm font-medium text-gray-700 mb-1">Video Title</label>
                        <input type="text" name="title" id="title" required class="w-full p-3 border border-gray-300 rounded-md">
                    </div>
                    <div>
                        <label for="video_source" class="block text-sm font-medium text-gray-700 mb-1">Video Source</label>
                        <select id="video_source" name="video_source" onchange="toggleVideoSource(this.value)" class="w-full p-3 border border-gray-300 rounded-md" required>
                            <option value="youtube">YouTube URL</option>
                            <option value="disk">Upload from Disk</option>
                        </select>
                    </div>
                </div>

                <div id="youtube_upload" class="mb-6">
                    <label for="youtube_url" class="block text-sm font-medium text-gray-700 mb-1">YouTube Video URL</label>
                    <input type="url" name="youtube_url" id="youtube_url" placeholder="e.g., https://www.youtube.com/watch?v=dQw4w9WgXcQ" class="w-full p-3 border border-gray-300 rounded-md">
                </div>

                <div id="disk_upload" class="hidden-content mb-6 space-y-4">
                    <div>
                        <label for="video_file" class="block text-sm font-medium text-gray-700 mb-1">Video File (MP4, WebM, OGG)</label>
                        <input type="file" name="video_file" id="video_file" accept="video/mp4,video/webm,video/ogg" class="w-full p-3 border border-gray-300 rounded-md bg-gray-50">
                        <p class="text-xs text-gray-500 mt-1">Maximum file size is limited by your server configuration.</p>
                    </div>
                    <div>
                        <label for="thumbnail_file" class="block text-sm font-medium text-gray-700 mb-1">Thumbnail Image (JPG, PNG, WebP)</label>
                        <input type="file" name="thumbnail_file" id="thumbnail_file" accept="image/jpeg,image/png,image/webp" class="w-full p-3 border border-gray-300 rounded-md bg-gray-50">
                        <p class="text-xs text-gray-500 mt-1">This image will be the cover for your uploaded video.</p>
                    </div>
                </div>
                
                <div class="mb-6">
                    <label for="description" class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                    <textarea name="description" id="description" rows="3" class="w-full p-3 border border-gray-300 rounded-md"></textarea>
                </div>

                <div class="mt-6">
                    <button type="submit" class="w-full inline-flex justify-center py-3 px-6 border border-transparent shadow-sm text-base font-medium rounded-md text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                        <i class="fas fa-cloud-upload-alt mr-2"></i> Upload & Publish Video (Alerts All Residents)
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <div id="editVideoModal" class="modal-backdrop">
        <div class="modal-content bg-white rounded-lg shadow-xl transform transition-all sm:w-full sm:max-w-xl p-6">
            <div class="flex justify-between items-center border-b pb-3 mb-6">
                <h3 class="text-2xl font-bold text-gray-900 flex items-center"><i class="fas fa-pencil-alt mr-2 text-yellow-600"></i> Edit Video Details</h3>
                <button type="button" class="text-gray-400 hover:text-gray-600" onclick="closeEditModal()">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            
            <form id="editVideoForm">
                <input type="hidden" name="update_video" value="1">
                <input type="hidden" name="video_id" id="edit_video_id">
                
                <div class="mb-4">
                    <label for="edit_title" class="block text-sm font-medium text-gray-700 mb-1">Video Title</label>
                    <input type="text" name="title" id="edit_title" required class="w-full p-3 border border-gray-300 rounded-md">
                </div>
                
                <div class="mb-6">
                    <label for="edit_description" class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                    <textarea name="description" id="edit_description" rows="4" class="w-full p-3 border border-gray-300 rounded-md"></textarea>
                </div>

                <div class="mt-6 flex justify-end">
                    <button type="submit" class="inline-flex justify-center py-3 px-6 border border-transparent shadow-sm text-base font-medium rounded-md text-white bg-yellow-600 hover:bg-yellow-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500">
                        <i class="fas fa-save mr-2"></i> Save Changes & Update Time
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="viewersModal" class="modal-backdrop">
        <div class="modal-content bg-white rounded-lg shadow-xl transform transition-all sm:w-full sm:max-w-4xl p-6">
            <div class="flex justify-between items-start border-b pb-3 mb-4">
                <h3 id="modalTitle" class="text-xl font-bold text-gray-900">Viewers for: </h3>
                <button type="button" class="text-gray-400 hover:text-gray-600" onclick="closeViewersModal()">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            
            <div class="mb-4">
                <input type="text" id="viewerSearch" onkeyup="filterViewers()" placeholder="SEARCH VIEWER (NAME, EMAIL, OR BARCODE)..." class="w-full p-3 border border-gray-300 rounded-md uppercase focus:ring-indigo-500 focus:border-indigo-500">
            </div>

            <div id="viewersTableContainer" class="max-h-96 overflow-y-auto">
                <p id="loadingMessage" class="text-center text-gray-500 py-10"><i class="fas fa-spinner fa-spin mr-2"></i> LOADING VIEWERS...</p>
            </div>
        </div>
    </div>
    
    <div id="archiveConfirmModal" class="modal-backdrop">
        <div class="modal-content bg-white rounded-lg shadow-xl transform transition-all sm:w-full sm:max-w-md p-6">
            
            <div class="text-center">
                <i class="fas fa-archive text-4xl text-blue-500 mb-4"></i>
                <h3 id="archiveTitle" class="text-xl font-bold text-gray-900 mb-2">Archive Video</h3>
                <p id="archiveMessage" class="text-sm text-gray-500 mb-6">
                    This action will **archive** the video. It will no longer be visible to residents but **data will be preserved for transparency**. Are you sure?
                </p>
            </div>

            <div class="flex justify-end space-x-3">
                <button type="button" class="inline-flex justify-center py-2 px-4 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500" onclick="closeArchiveConfirmModal()">
                    Cancel
                </button>
                <button type="button" id="confirmArchiveBtn" class="inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                    <i class="fas fa-check mr-2"></i> Confirm Archive
                </button>
            </div>
        </div>
    </div>
    
    <div id="restoreConfirmModal" class="modal-backdrop">
        <div class="modal-content bg-white rounded-lg shadow-xl transform transition-all sm:w-full sm:max-w-md p-6">
            
            <div class="text-center">
                <i class="fas fa-undo-alt text-4xl text-green-500 mb-4"></i>
                <h3 id="restoreTitle" class="text-xl font-bold text-gray-900 mb-2">Restore Video</h3>
                <p id="restoreMessage" class="text-sm text-gray-500 mb-6">
                    This action will **restore** the video from the archive. It will be immediately visible to all residents under Published Videos. Are you sure?
                </p>
            </div>

            <div class="flex justify-end space-x-3">
                <button type="button" class="inline-flex justify-center py-2 px-4 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500" onclick="closeRestoreConfirmModal()">
                    Cancel
                </button>
                <button type="button" id="confirmRestoreBtn" class="inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                    <i class="fas fa-check mr-2"></i> Confirm Restore
                </button>
            </div>
        </div>
    </div>

    <div id="reminderConfirmModal" class="modal-backdrop">
        <div class="modal-content bg-white rounded-lg shadow-xl transform transition-all sm:w-full sm:max-w-md p-6">
            
            <div class="text-center">
                <i class="fas fa-exclamation-triangle text-4xl text-yellow-500 mb-4"></i>
                <h3 id="reminderTitle" class="text-xl font-bold text-gray-900 mb-2">Alert Inactive Viewers</h3>
                <p id="reminderMessage" class="text-sm text-gray-500 mb-6">
                    </p>
            </div>

            <div class="flex justify-end space-x-3">
                <button type="button" class="inline-flex justify-center py-2 px-4 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500" onclick="closeReminderConfirmModal()">
                    Cancel
                </button>
                <button type="button" id="sendReminderBtn" class="inline-flex justify-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-red-600 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500">
                    <i class="fas fa-paper-plane mr-2"></i> Send Reminder Email
                </button>
            </div>
        </div>
    </div>

    <script>
        let viewerData = []; 
        
        // --- Video Player Modal Functions ---
        function closeVideoPlayerModal() {
            const modal = document.getElementById('videoPlayerModal');
            const container = document.getElementById('videoContainer');
            modal.style.display = 'none';
            
            // Crucial: Stop video playback and clear the player when closing
            container.innerHTML = '';
        }

        function showVideoPlayerModal(videoId, videoType, videoUrl, videoTitle) {
            const modal = document.getElementById('videoPlayerModal');
            const container = document.getElementById('videoContainer');
            const titleElement = document.getElementById('videoPlayerTitle');
            const fullscreenButton = document.getElementById('fullscreenButton');
            let videoHTML = '';

            titleElement.textContent = videoTitle;

            if (videoType === 'youtube') {
                // Embed YouTube video with autoplay, related videos off, and fullscreen enabled
                const embedUrl = `https://www.youtube.com/embed/${videoUrl}?autoplay=1&rel=0&fs=1`;
                videoHTML = `
                    <iframe id="videoIframe"
                        class="absolute top-0 left-0 w-full h-full" 
                        src="${embedUrl}" 
                        frameborder="0" 
                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen" 
                        allowfullscreen>
                    </iframe>`;
                    
                // Full screen handler for YouTube iframe
                fullscreenButton.onclick = () => {
                    const iframe = document.getElementById('videoIframe');
                    if (iframe && iframe.requestFullscreen) {
                        // Request fullscreen on the iframe element
                        iframe.requestFullscreen().catch(err => {
                            console.log(`Error attempting to enable full-screen on iframe: ${err.message} (${err.name})`);
                            // Fallback to request fullscreen on the modal container if iframe fails (often due to browser restrictions)
                            if (modal.requestFullscreen) {
                                 modal.requestFullscreen();
                            }
                        });
                    } else if (modal.requestFullscreen) {
                        // Fallback: request fullscreen on the modal element
                        modal.requestFullscreen();
                    } else {
                         alert("Your browser does not support the Full Screen API.");
                    }
                };

            } else if (videoType === 'upload') {
                // Embed uploaded video with autoplay and controls
                videoHTML = `
                    <video id="videoElement"
                        class="absolute top-0 left-0 w-full h-full"
                        src="${videoUrl}" 
                        controls 
                        autoplay 
                        preload="auto"
                        playsinline>
                        Your browser does not support the video tag.
                    </video>`;
                    
                // Full screen handler for HTML video element
                fullscreenButton.onclick = () => {
                     const video = document.getElementById('videoElement');
                    if (video && video.requestFullscreen) {
                        video.requestFullscreen();
                    } else if (modal.requestFullscreen) {
                        // Fallback: request fullscreen on the modal element
                        modal.requestFullscreen();
                    } else {
                         alert("Your browser does not support the Full Screen API.");
                    }
                };

            } else {
                container.innerHTML = `<p class="text-white text-center p-10">Error: Video source not recognized.</p>`;
                fullscreenButton.style.display = 'none';
            }

            container.innerHTML = videoHTML;
            fullscreenButton.style.display = 'inline-flex'; // Show the button
            modal.style.display = 'flex';
        }
        
        // --- Upload Modal Functions ---
        function showUploadModal() {
            document.getElementById('uploadModal').style.display = 'flex';
        }
        function closeUploadModal() {
            document.getElementById('uploadModal').style.display = 'none';
        }

        // Toggle input fields based on video source selection
        function toggleVideoSource(source) {
            const youtubeDiv = document.getElementById('youtube_upload');
            const diskDiv = document.getElementById('disk_upload');
            const youtubeInput = document.getElementById('youtube_url');
            const diskInput = document.getElementById('video_file');
            const thumbnailInput = document.getElementById('thumbnail_file');

            youtubeInput.removeAttribute('required');
            diskInput.removeAttribute('required');
            thumbnailInput.removeAttribute('required');

            if (source === 'youtube') {
                youtubeDiv.classList.remove('hidden-content');
                diskDiv.classList.add('hidden-content');
                youtubeInput.setAttribute('required', 'required');
                diskInput.value = '';
                thumbnailInput.value = ''; 
            } else if (source === 'disk') {
                youtubeDiv.classList.add('hidden-content');
                diskDiv.classList.remove('hidden-content');
                diskInput.setAttribute('required', 'required');
                thumbnailInput.setAttribute('required', 'required');
                youtubeInput.value = '';
            }
        }

        // --- NEW Edit Modal Functions ---
        function showEditModal(videoId, title, description) {
            document.getElementById('edit_video_id').value = videoId;
            document.getElementById('edit_title').value = title;
            document.getElementById('edit_description').value = description;
            document.getElementById('editVideoModal').style.display = 'flex';
        }
        
        function closeEditModal() {
            document.getElementById('editVideoModal').style.display = 'none';
        }

        document.getElementById('editVideoForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            const form = e.target;
            const videoId = document.getElementById('edit_video_id').value;
            const title = document.getElementById('edit_title').value;
            const description = document.getElementById('edit_description').value;

            const statusMessageDiv = document.getElementById('status-message');
            closeEditModal();

            // Display loading message
            statusMessageDiv.classList.remove('hidden', 'bg-green-100', 'text-green-700', 'bg-red-100', 'text-red-700');
            statusMessageDiv.classList.add('bg-yellow-100', 'text-yellow-700');
            statusMessageDiv.innerHTML = `<i class="fas fa-spinner fa-spin mr-2"></i> Updating video "${title}"... Please wait.`;

            const formData = new URLSearchParams();
            formData.append('update_video', '1');
            formData.append('video_id', videoId);
            formData.append('title', title);
            formData.append('description', description);

            try {
                const response = await fetch('staff-upload-seminar-video.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: formData.toString()
                });
                
                const data = await response.json();
                
                if (data.success) {
                    statusMessageDiv.classList.remove('bg-yellow-100', 'text-yellow-700', 'bg-red-100', 'text-red-700');
                    statusMessageDiv.classList.add('bg-green-100', 'text-green-700');
                    statusMessageDiv.innerHTML = `<i class="fas fa-check-circle mr-2"></i> ${data.message} Reloading list to show updated time...`;
                    setTimeout(() => window.location.reload(), 1500); 
                } else {
                    statusMessageDiv.classList.remove('bg-yellow-100', 'text-yellow-700', 'bg-green-100', 'text-green-700');
                    statusMessageDiv.classList.add('bg-red-100', 'text-red-700');
                    statusMessageDiv.innerHTML = `<i class="fas fa-times-circle mr-2"></i> ERROR: ${data.message}`;
                }
            } catch (error) {
                statusMessageDiv.classList.remove('bg-yellow-100', 'text-yellow-700', 'bg-green-100', 'text-green-700');
                statusMessageDiv.classList.add('bg-red-100', 'text-red-700');
                statusMessageDiv.innerHTML = `<i class="fas fa-exclamation-triangle mr-2"></i> CRITICAL ERROR: Could not connect to the server.`;
                console.error('Fetch error:', error);
            }
        });

        // --- Viewers Modal Functions ---
        function filterViewers() {
            const searchTerm = document.getElementById('viewerSearch').value.toUpperCase().trim();
            const tableContainer = document.getElementById('viewersTableContainer');
            
            tableContainer.innerHTML = ''; 

            const filteredViewers = viewerData.filter(viewer => 
                viewer.name.includes(searchTerm) || 
                viewer.email.includes(searchTerm) ||
                viewer.barcode.includes(searchTerm)
            );
            
            if (filteredViewers.length === 0) {
                tableContainer.innerHTML = `
                    <div class="text-center py-5 text-gray-500">
                        <i class="fas fa-search-minus text-4xl mb-2"></i>
                        <p>NO RESULTS FOUND FOR "${searchTerm}"</p>
                    </div>
                `;
                return;
            }

            // Generate table HTML for filtered data
            let tableHTML = `
                <div class="overflow-x-auto rounded-lg border">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">RESIDENT NAME</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">BARCODE</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider hidden sm:table-cell">EMAIL</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">LAST VIEWED</th>
                            </tr>
                        </thead>
                        <tbody id="viewersTableBody" class="bg-white divide-y divide-gray-200">
            `;
            
            filteredViewers.forEach(viewer => {
                tableHTML += `
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">${viewer.name}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700 font-mono">${viewer.barcode}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 hidden sm:table-cell">${viewer.email}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">${viewer.last_viewed_at}</td>
                    </tr>
                `;
            });

            tableHTML += `</tbody></table></div>`;
            tableContainer.innerHTML = tableHTML;
        }

        function closeViewersModal() {
            document.getElementById('viewersModal').style.display = 'none';
        }

        async function showViewersModal(videoId, videoTitle) {
            const modal = document.getElementById('viewersModal');
            const modalTitle = document.getElementById('modalTitle');
            const tableContainer = document.getElementById('viewersTableContainer');
            const loadingMessage = document.getElementById('loadingMessage');
            const viewerSearch = document.getElementById('viewerSearch');
            
            modalTitle.textContent = `Viewers for: "${videoTitle}"`;
            tableContainer.innerHTML = ''; 
            viewerSearch.value = ''; 
            loadingMessage.style.display = 'block';
            modal.style.display = 'flex'; 

            try {
                const response = await fetch('staff-upload-seminar-video.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `fetch_viewers=true&video_id=${videoId}`
                });
                
                const data = await response.json();

                if (data.success) {
                    loadingMessage.style.display = 'none'; 
                    viewerData = data.viewers; 
                    
                    if (viewerData.length === 0) {
                        tableContainer.innerHTML = `
                            <div class="text-center py-5 text-gray-500">
                                <i class="fas fa-user-slash text-4xl mb-2"></i>
                                <p>NO UNIQUE RESIDENTS HAVE VIEWED THIS VIDEO YET.</p>
                            </div>
                        `;
                    } else {
                        filterViewers(); 
                    }
                } else {
                    tableContainer.innerHTML = '<p class="text-center text-red-700 py-10">ERROR: FAILED TO FETCH VIEWER DATA.</p>';
                }

            } catch (error) {
                loadingMessage.style.display = 'none';
                console.error('Fetch error:', error);
                tableContainer.innerHTML = '<p class="text-center text-red-700 py-10">NETWORK ERROR: COULD NOT CONNECT TO SERVER.</p>';
            }
        }
        
        // --- Reminder Confirmation/Send Logic ---
        function closeReminderConfirmModal() {
            document.getElementById('reminderConfirmModal').style.display = 'none';
        }

        function showReminderConfirmModal(videoId, videoTitle, videoDescription, inactiveCount) {
            const modal = document.getElementById('reminderConfirmModal');
            const messageElement = document.getElementById('reminderMessage');
            const confirmButton = document.getElementById('sendReminderBtn');

            messageElement.innerHTML = `Are you sure you want to send an email reminder to the <span class="font-bold text-red-600">${inactiveCount} residents</span> who have NOT yet viewed the video titled <strong>"${videoTitle}"</strong>?`;

            confirmButton.onclick = () => {
                closeReminderConfirmModal();
                sendReminderEmail(videoId, videoTitle, videoDescription, inactiveCount);
            };

            modal.style.display = 'flex';
        }

        function sendInactiveViewerAlert(videoId, videoTitle, videoDescription, inactiveCount) {
            if (inactiveCount === 0) {
                alert("All active residents have already viewed this video. No reminder will be sent.");
                return;
            }
            
            showReminderConfirmModal(videoId, videoTitle, videoDescription, inactiveCount);
        }

        async function sendReminderEmail(videoId, videoTitle, videoDescription, inactiveCount) {
            const statusMessageDiv = document.getElementById('status-message');
            
            // Display loading message
            statusMessageDiv.classList.remove('hidden', 'bg-green-100', 'text-green-700', 'bg-red-100', 'text-red-700');
            statusMessageDiv.classList.add('bg-yellow-100', 'text-yellow-700');
            statusMessageDiv.innerHTML = `<i class="fas fa-spinner fa-spin mr-2"></i> Sending reminders to ${inactiveCount} residents... Please wait.`;
            
            try {
                const response = await fetch('staff-upload-seminar-video.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `send_inactive_notification=true&video_id=${videoId}&video_title=${encodeURIComponent(videoTitle)}&video_description=${encodeURIComponent(videoDescription)}`
                });
                
                const data = await response.json();
                
                // Update status message based on result
                if (data.success) {
                    statusMessageDiv.classList.remove('bg-yellow-100', 'text-yellow-700', 'bg-red-100', 'text-red-700');
                    statusMessageDiv.classList.add('bg-green-100', 'text-green-700');
                    statusMessageDiv.innerHTML = `<i class="fas fa-check-circle mr-2"></i> Success! ${data.message} <br>The view count data will update on the next page refresh.`;
                } else {
                    statusMessageDiv.classList.remove('bg-yellow-100', 'text-yellow-700', 'bg-green-100', 'text-green-700');
                    statusMessageDiv.classList.add('bg-red-100', 'text-red-700');
                    statusMessageDiv.innerHTML = `<i class="fas fa-times-circle mr-2"></i> ERROR: Failed to send notifications. ${data.message}`;
                    console.error('Email Error:', data.message);
                }
            } catch (error) {
                statusMessageDiv.classList.remove('bg-yellow-100', 'text-yellow-700', 'bg-green-100', 'text-green-700');
                statusMessageDiv.classList.add('bg-red-100', 'text-red-700');
                statusMessageDiv.innerHTML = `<i class="fas fa-exclamation-triangle mr-2"></i> CRITICAL ERROR: Could not connect to the server to send the reminder.`;
                console.error('Fetch error:', error);
            }
        }
        
        // --- Archive Modal Logic ---
        function closeArchiveConfirmModal() {
            document.getElementById('archiveConfirmModal').style.display = 'none';
        }
        
        function showArchiveConfirmModal(videoId, videoTitle) {
            const modal = document.getElementById('archiveConfirmModal');
            const messageElement = document.getElementById('archiveMessage');
            const confirmButton = document.getElementById('confirmArchiveBtn');

            // Update message content
            messageElement.innerHTML = `This action will **archive** the video titled <strong>"${videoTitle}"</strong>. It will no longer be visible to residents but **data will be preserved for transparency**. Are you sure?`;

            // Set the click handler for the confirmation button
            confirmButton.onclick = () => {
                closeArchiveConfirmModal();
                archiveVideo(videoId, videoTitle);
            };

            modal.style.display = 'flex';
        }

        async function archiveVideo(videoId, videoTitle) {
            const statusMessageDiv = document.getElementById('status-message');
            
            // Display loading message
            statusMessageDiv.classList.remove('hidden', 'bg-green-100', 'text-green-700', 'bg-red-100', 'text-red-700');
            statusMessageDiv.classList.add('bg-yellow-100', 'text-yellow-700');
            statusMessageDiv.innerHTML = `<i class="fas fa-spinner fa-spin mr-2"></i> Archiving video: "${videoTitle}"... Please wait.`;
            
            try {
                const response = await fetch('staff-upload-seminar-video.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `archive_video=true&video_id=${videoId}`
                });
                
                const data = await response.json();
                
                // Update status message based on result and refresh
                if (data.success) {
                    statusMessageDiv.classList.remove('bg-yellow-100', 'text-yellow-700', 'bg-red-100', 'text-red-700');
                    statusMessageDiv.classList.add('bg-green-100', 'text-green-700');
                    statusMessageDiv.innerHTML = `<i class="fas fa-check-circle mr-2"></i> ${data.message} Reloading list...`;
                    // Reload the page to show the updated list without the archived video
                    setTimeout(() => window.location.reload(), 1500); 
                } else {
                    statusMessageDiv.classList.remove('bg-yellow-100', 'text-yellow-700', 'bg-green-100', 'text-green-700');
                    statusMessageDiv.classList.add('bg-red-100', 'text-red-700');
                    statusMessageDiv.innerHTML = `<i class="fas fa-times-circle mr-2"></i> ${data.message}`;
                    console.error('Archive Error:', data.message);
                }
            } catch (error) {
                statusMessageDiv.classList.remove('bg-yellow-100', 'text-yellow-700', 'bg-green-100', 'text-green-700');
                statusMessageDiv.classList.add('bg-red-100', 'text-red-700');
                statusMessageDiv.innerHTML = `<i class="fas fa-exclamation-triangle mr-2"></i> CRITICAL ERROR: Could not connect to the server to archive the video.`;
                console.error('Fetch error:', error);
            }
        }
        
        // --- Restore Modal Logic ---
        function closeRestoreConfirmModal() {
            document.getElementById('restoreConfirmModal').style.display = 'none';
        }
        
        function showRestoreConfirmModal(videoId, videoTitle) {
            const modal = document.getElementById('restoreConfirmModal');
            const messageElement = document.getElementById('restoreMessage');
            const confirmButton = document.getElementById('confirmRestoreBtn');

            // Update message content
            messageElement.innerHTML = `This action will **restore** the video titled <strong>"${videoTitle}"</strong> from the archive. It will be immediately visible to all residents under Published Videos. Are you sure?`;

            // **THIS IS THE CRITICAL BINDING**
            confirmButton.onclick = () => {
                closeRestoreConfirmModal();
                // Call the corrected AJAX handler
                restoreVideo(videoId, videoTitle); 
            };

            modal.style.display = 'flex';
        }

        async function restoreVideo(videoId, videoTitle) {
            const statusMessageDiv = document.getElementById('status-message');
            
            // Display loading message
            statusMessageDiv.classList.remove('hidden', 'bg-green-100', 'text-green-700', 'bg-red-100', 'text-red-700');
            statusMessageDiv.classList.add('bg-yellow-100', 'text-yellow-700');
            statusMessageDiv.innerHTML = `<i class="fas fa-spinner fa-spin mr-2"></i> Restoring video: "${videoTitle}"... Please wait.`;
            
            try {
                // Ensure the body correctly sends 'restore_video=true' to hit the PHP endpoint
                const response = await fetch('staff-upload-seminar-video.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `restore_video=true&video_id=${videoId}`
                });
                
                const data = await response.json();
                
                // Update status message based on result and refresh
                if (data.success) {
                    statusMessageDiv.classList.remove('bg-yellow-100', 'text-yellow-700', 'bg-red-100', 'text-red-700');
                    statusMessageDiv.classList.add('bg-green-100', 'text-green-700');
                    statusMessageDiv.innerHTML = `<i class="fas fa-check-circle mr-2"></i> ${data.message} Reloading list...`;
                    // Reload the page to show the updated list (video moved to Published)
                    setTimeout(() => window.location.reload(), 1500); 
                } else {
                    statusMessageDiv.classList.remove('bg-yellow-100', 'text-yellow-700', 'bg-green-100', 'text-green-700');
                    statusMessageDiv.classList.add('bg-red-100', 'text-red-700');
                    statusMessageDiv.innerHTML = `<i class="fas fa-times-circle mr-2"></i> ${data.message}`;
                    console.error('Restore Error:', data.message);
                }
            } catch (error) {
                statusMessageDiv.classList.remove('bg-yellow-100', 'text-yellow-700', 'bg-green-100', 'text-green-700');
                statusMessageDiv.classList.add('bg-red-100', 'text-red-700');
                statusMessageDiv.innerHTML = `<i class="fas fa-exclamation-triangle mr-2"></i> CRITICAL ERROR: Could not connect to the server to restore the video.`;
                console.error('Fetch error:', error);
            }
        }
        
        // --- Event Listeners for Modals ---
        document.getElementById('videoPlayerModal').addEventListener('click', function(e) {
            const modalContent = document.querySelector('#videoPlayerModal > .modal-content');
            if (e.target === this || (modalContent && !modalContent.contains(e.target))) {
                closeVideoPlayerModal();
            }
        });
        document.getElementById('viewersModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeViewersModal();
            }
        });
        document.getElementById('reminderConfirmModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeReminderConfirmModal();
            }
        });
        document.getElementById('archiveConfirmModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeArchiveConfirmModal();
            }
        });
        document.getElementById('restoreConfirmModal').addEventListener('click', function(e) {
            const modalContent = document.querySelector('#restoreConfirmModal > .modal-content');
            if (e.target === this || (modalContent && !modalContent.contains(e.target))) {
                closeRestoreConfirmModal();
            }
        });
        document.getElementById('uploadModal').addEventListener('click', function(e) {
            const modalContent = document.querySelector('#uploadModal > .modal-content');
            if (e.target === this || (modalContent && !modalContent.contains(e.target))) {
                closeUploadModal();
            }
        });
        document.getElementById('editVideoModal').addEventListener('click', function(e) {
            const modalContent = document.querySelector('#editVideoModal > .modal-content');
            if (e.target === this || (modalContent && !modalContent.contains(e.target))) {
                closeEditModal();
            }
        });


        // Initialize the correct fields on load
        document.addEventListener('DOMContentLoaded', function() {
            const videoSourceSelect = document.getElementById('video_source');
            if (videoSourceSelect) {
                toggleVideoSource(videoSourceSelect.value);
            }
        });
        
        // Sidebar Toggle Logic
        document.addEventListener('DOMContentLoaded', () => {
        const sidebarToggle = document.getElementById('sidebar-toggle');
        const sidebar = document.getElementById('staff-sidebar'); 
        const overlay = document.getElementById('sidebar-overlay');

        const openSidebar = () => {
            sidebar.classList.remove('-translate-x-full');
            overlay.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        };

        const closeSidebar = () => {
            sidebar.classList.add('-translate-x-full');
            overlay.classList.add('hidden');
            document.body.style.overflow = '';
        };

        if (sidebarToggle && sidebar && overlay) {
            sidebarToggle.addEventListener('click', () => {
                if (sidebar.classList.contains('-translate-x-full')) {
                    openSidebar();
                } else {
                    closeSidebar();
                }
            });

            overlay.addEventListener('click', closeSidebar);
            
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !sidebar.classList.contains('-translate-x-full')) {
                    closeSidebar();
                }
            });
        }
    });

    </script>
    
</body>
</html>