<?php
session_start();
include 'db.php'; // Ensure this path is correct

// Set timezone to Manila
date_default_timezone_set('Asia/Manila');

// Check if a user is logged in and is a resident
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'resident') {
    // Redirect non-residents or logged-out users
    echo "<script>window.location.href='login.php';</script>";
    exit();
}

$current_user_id = $_SESSION['user_id'];

// --- AJAX ENDPOINT: Track Video View ---
if (isset($_POST['track_view']) && isset($_POST['video_id'])) {
    header('Content-Type: application/json');
    $video_id = (int)$_POST['video_id'];
    $current_datetime = date('Y-m-d H:i:s'); 

    // 1. Check if a view record already exists for this user and video
    $sql_check = "SELECT view_id FROM video_views WHERE user_id = ? AND video_id = ?";
    $stmt_check = $conn->prepare($sql_check);
    $stmt_check->bind_param("ii", $current_user_id, $video_id);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();

    $success = false;
    $message = "View already recorded and updated.";

    if ($result_check->num_rows === 0) {
        // 2. If no record exists, INSERT a new view
        $sql_insert = "INSERT INTO video_views (user_id, video_id, view_timestamp) VALUES (?, ?, ?)";
        $stmt_insert = $conn->prepare($sql_insert);
        $stmt_insert->bind_param("iis", $current_user_id, $video_id, $current_datetime);

        if ($stmt_insert->execute()) {
            $success = true;
            $message = "First view successfully recorded.";
        } else {
            $message = "Database Error: Failed to record view on insert.";
        }
        $stmt_insert->close();
    } else {
        // 3. If record exists, UPDATE the timestamp (to mark as recently watched)
        $sql_update = "UPDATE video_views SET view_timestamp = ? WHERE user_id = ? AND video_id = ?";
        $stmt_update = $conn->prepare($sql_update);
        $stmt_update->bind_param("sii", $current_datetime, $current_user_id, $video_id);
        
        if ($stmt_update->execute()) {
            $success = true; // Still a success even if only updating
        } else {
            $message = "Database Error: Failed to record view on update.";
        }
        $stmt_update->close();
    }
    
    $stmt_check->close();
    $conn->close();
    echo json_encode(['success' => $success, 'message' => $message]);
    exit();
}
// --- END AJAX ENDPOINT ---


// --- Helper Function to extract YouTube ID (from Admin file) ---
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

// --- Main Video List Fetch ---
$videos = [];
// MODIFIED SQL QUERY: Join seminar_videos (sv) with users (u) on admin_id to get the uploader's name.
$sql = "
    SELECT 
        sv.*,
        u.first_name,
        u.last_name,
        (SELECT COUNT(view_id) FROM video_views vv WHERE vv.video_id = sv.video_id AND vv.user_id = ?) as has_viewed
    FROM seminar_videos sv
    LEFT JOIN users u ON sv.admin_id = u.user_id 
    WHERE sv.is_archived = 0 /* Only show active videos */
    ORDER BY sv.upload_date DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $current_user_id);
$stmt->execute();
$result = $stmt->get_result();

while($row = $result->fetch_assoc()) {
    // Combine first_name and last_name, handle cases where admin_id might be NULL 
    $row['uploader_name'] = !empty($row['first_name']) ? htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) : 'Admin (ID: ' . $row['admin_id'] . ')';

    // Format the date for modal display
    $upload_date = new DateTime($row['upload_date']);
    $row['formatted_date'] = $upload_date->format('M d, Y h:i A');

    $videos[] = $row;
}

$stmt->close();
$conn->close(); 
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seminar Video</title>
    <link rel="icon" type="image/png" href="logo.jpg" />
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .video-card-img { height: 180px; width: 100%; object-fit: cover; }
        /* Modal backdrop styling - used for ALL modals */
        .modal-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.9); /* Darker backdrop for better focus */
            z-index: 50;
            display: none;
            justify-content: center;
            align-items: center;
        }
        .modal-content {
            max-width: 95%; /* Increased max-width for dual pane */
            max-height: 95%;
            overflow: hidden; /* Prevent modal scroll bar issues */
            position: relative;
            z-index: 51;
            display: flex; /* Flex container for the content */
            flex-direction: column;
        }
        /* New styles for the player area */
        .player-grid {
            display: grid;
            grid-template-columns: 1fr; /* Single column on mobile */
            overflow: hidden;
            max-height: calc(95vh - 60px); /* Height minus header, adjust as needed */
        }
        @media (min-width: 1024px) { /* Tailwind lg breakpoint */
            .player-grid {
                grid-template-columns: 2fr 1fr; /* Two-thirds for video, one-third for info */
            }
        }
        .video-player-wrapper {
            position: relative;
            padding-top: 56.25%; /* 16:9 Aspect Ratio */
            width: 100%;
            overflow: hidden;
        }
        .video-player-wrapper iframe, .video-player-wrapper video {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
        }
        .video-info-sidebar {
            overflow-y: auto; /* Allow scrolling for info pane */
            padding: 1rem;
            background-color: #1f2937; /* Darker gray for sidebar */
            color: #d1d5db;
        }
        .truncate-2-lines {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
    </style>
</head>
<body class="bg-gray-100 font-sans">
    
    <?php include 'resident-sidebar.php'; // Includes the sidebar for authenticated users (residents) ?>

    <div class="lg:ml-72 pt-20 p-4 md:pt-8 md:p-8">
        <header class="md:hidden fixed top-0 left-0 right-0 bg-white shadow-lg p-4 flex justify-start items-center space-x-3 z-40" id="mobile-header">
                <button id="sidebar-toggle" class="text-lgu-headline text-2xl p-1 rounded-md hover:bg-lgu-highlight/20 transition">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <h1 class="text-lg font-bold text-lgu-headline">Seminar Video</h1>
            </header>

            <header class="mb-6 hidden lg:block flex items-center space-x-3 border-b pb-4"> 
                <h1 class="text-3xl font-bold text-lgu-headline">Educational Videos</h1>
            </header>
            
            <div id="status-message" class="p-4 mb-6 text-center rounded-lg hidden"></div>

            <?php if (empty($videos)): ?>
                <div class="text-center py-20 text-gray-500 bg-white rounded-xl shadow-lg">
                    <i class="fas fa-chalkboard-teacher text-6xl mb-4"></i>
                    <p class="text-xl font-medium">No seminar videos are currently available or published.</p>
                    <p class="text-md">Please check back later.</p>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                    <?php foreach ($videos as $video): 
                        // Format upload_date
                        $upload_date = new DateTime($video['upload_date']);
                        $display_date = $upload_date->format('M d, Y');
                        
                        // Check for 'created_at' key existence to avoid "Undefined array key" warning
                        $is_updated = (time() - $upload_date->getTimestamp() < 86400) && (isset($video['created_at']) && $video['upload_date'] !== $video['created_at']);
                    ?>
                    <div class="bg-white rounded-xl overflow-hidden shadow-lg border border-gray-200 hover:shadow-xl transition duration-150">
                        <div class="video-card-img bg-gray-200 flex items-center justify-center relative">
                            <?php if (!empty($video['thumbnail_url'])): ?>
                                <img src="<?php echo htmlspecialchars($video['thumbnail_url']); ?>" alt="Video Thumbnail" class="video-card-img">
                            <?php else: ?>
                                <i class="fas fa-file-video text-6xl text-gray-500"></i>
                            <?php endif; ?>
                            
                            <?php if ($video['has_viewed'] > 0): ?>
                                <span class="absolute top-2 right-2 bg-green-500 text-white text-xs font-bold px-3 py-1 rounded-full shadow-md flex items-center">
                                    <i class="fas fa-check-circle mr-1"></i> VIEWED
                                </span>
                            <?php else: ?>
                                <span class="absolute top-2 right-2 bg-red-500 text-white text-xs font-bold px-3 py-1 rounded-full shadow-md flex items-center animate-pulse">
                                    <i class="fas fa-exclamation-circle mr-1"></i> NEW
                                </span>
                            <?php endif; ?>

                        </div>
                        <div class="p-4">
                            <h3 class="text-lg font-bold text-gray-900 mb-1 truncate"><?php echo htmlspecialchars($video['title']); ?></h3>
                            
                            <p class="text-sm text-gray-700 mb-1 flex items-center">
                                <i class="fas fa-user-circle text-indigo-500 mr-2"></i>
                                Uploader: <span class="font-medium ml-1"><?php echo $video['uploader_name']; ?></span>
                            </p>

                            <p class="text-xs text-gray-500 mb-2">
                                <i class="fas fa-calendar-alt mr-1"></i> 
                                <?php if ($is_updated): ?>
                                    <span class="font-medium text-indigo-500">Updated: <?php echo $upload_date->format('M d, Y h:i A'); ?></span>
                                <?php else: ?>
                                    Published: <span class="font-medium"><?php echo $display_date; ?></span>
                                <?php endif; ?>
                            </p>
                            <p class="text-sm text-gray-600 truncate-2-lines"><?php echo nl2br(htmlspecialchars($video['description'])); ?></p>
                            
                            <div class="mt-4 pt-2 border-t">
                                <button onclick="showVideoPlayerModal(
                                        '<?php echo $video['video_id']; ?>', 
                                        '<?php echo htmlspecialchars($video['video_type']); ?>', 
                                        '<?php echo htmlspecialchars($video['video_url']); ?>', 
                                        '<?php echo htmlspecialchars(addslashes($video['title'])); ?>',
                                        '<?php echo htmlspecialchars(addslashes($video['uploader_name'])); ?>', // Pass uploader name
                                        '<?php echo htmlspecialchars(addslashes($video['formatted_date'])); ?>', // Pass formatted date
                                        '<?php echo htmlspecialchars(addslashes(nl2br($video['description']))); ?>' // Pass description
                                    ); return false;"
                                   class="w-full text-center py-2 px-4 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition duration-150 ease-in-out">
                                    <i class="fas fa-play-circle mr-2"></i> Watch Video
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>
    </div>
    
    <div id="videoPlayerModal" class="modal-backdrop">
        <div class="modal-content bg-gray-900 rounded-lg shadow-xl transform transition-all w-11/12 max-w-7xl">
            <div class="p-3 flex justify-between items-center bg-gray-800 rounded-t-lg">
                <h3 id="modalHeaderTitle" class="text-xl font-bold text-white truncate mr-4 hidden lg:block">Video Seminar Player</h3>
                <h3 id="videoPlayerTitleMobile" class="text-xl font-bold text-white truncate mr-4 lg:hidden"></h3>
                <div class="flex space-x-2">
                    <button type="button" id="fullscreenButton" class="text-gray-300 hover:text-white p-2 rounded-full hover:bg-gray-700 transition" title="View Full Screen">
                        <i class="fas fa-expand text-lg"></i>
                    </button>
                    <button type="button" class="text-gray-300 hover:text-white p-2 rounded-full hover:bg-gray-700 transition" onclick="closeVideoPlayerModal()">
                        <i class="fas fa-times text-xl"></i>
                    </button>
                </div>
            </div>
            
            <div class="player-grid">
                <div class="video-player-wrapper bg-black">
                    </div>

                <div class="video-info-sidebar">
                    <h4 id="videoPlayerTitle" class="text-2xl font-bold text-white mb-4 border-b border-gray-700 pb-2"></h4>
                    
                    <div class="space-y-4 text-sm">
                        <p class="flex items-start">
                            <i class="fas fa-user-circle text-xl text-indigo-400 mr-3 mt-1"></i>
                            <div>
                                <span class="font-semibold text-gray-400 block">Uploader</span>
                                <span id="infoUploader" class="font-medium text-white"></span>
                            </div>
                        </p>
                        <p class="flex items-start">
                            <i class="fas fa-calendar-alt text-xl text-indigo-400 mr-3 mt-1"></i>
                            <div>
                                <span class="font-semibold text-gray-400 block">Published Date</span>
                                <span id="infoDate" class="font-medium text-white"></span>
                            </div>
                        </p>
                        
                        <div>
                            <span class="font-semibold text-gray-400 block mb-2 flex items-center">
                                <i class="fas fa-align-left text-xl text-indigo-400 mr-2"></i> Description
                            </span>
                            <p id="infoDescription" class="text-gray-300 whitespace-pre-line"></p>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <script>
        // --- Video Player Modal Functions ---
        function closeVideoPlayerModal() {
            const modal = document.getElementById('videoPlayerModal');
            const wrapper = document.querySelector('.video-player-wrapper');
            modal.style.display = 'none';
            
            // Crucial: Stop video playback and clear the player when closing
            wrapper.innerHTML = '';
        }

async function trackView(videoId) {
            try {
                const response = await fetch('resident-view-seminar-videos.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `track_view=true&video_id=${videoId}`
                });
                
                const data = await response.json();
                
                if (data.success) {
                    console.log(`View tracking successful: ${data.message}`);
                    // FIX: REMOVED the line to prevent auto-closing the modal:
                    // setTimeout(() => window.location.reload(), 1000); 
                    
                    // OPTIONAL IMPROVEMENT: You could add logic here to manually update 
                    // the 'NEW' badge to 'VIEWED' without a full reload, but removing 
                    // the reload is the minimum fix.
                } else {
                    console.error(`View tracking failed: ${data.message}`);
                }
            } catch (error) {
                console.error('Network Error during view tracking:', error);
            }
        }

        function showVideoPlayerModal(videoId, videoType, videoUrl, videoTitle, uploaderName, formattedDate, description) {
            const modal = document.getElementById('videoPlayerModal');
            const wrapper = document.querySelector('.video-player-wrapper');
            const fullscreenButton = document.getElementById('fullscreenButton');
            let videoHTML = '';
            
            // --- Set Info Sidebar Content ---
            document.getElementById('videoPlayerTitle').textContent = videoTitle;
            document.getElementById('videoPlayerTitleMobile').textContent = videoTitle; 
            document.getElementById('infoUploader').textContent = uploaderName;
            document.getElementById('infoDate').textContent = formattedDate;
            document.getElementById('infoDescription').innerHTML = description;
            
            // --- Set Video Player HTML ---
            if (videoType === 'youtube') {
                const embedUrl = `https://www.youtube.com/embed/${videoUrl}?autoplay=1&rel=0&fs=1`;
                videoHTML = `
                    <iframe id="videoIframe"
                        src="${embedUrl}" 
                        frameborder="0" 
                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen" 
                        allowfullscreen>
                    </iframe>`;
                
                // Full screen handler targets the iframe
                fullscreenButton.onclick = () => {
                    const iframe = document.getElementById('videoIframe');
                    if (iframe && iframe.requestFullscreen) {
                        iframe.requestFullscreen().catch(() => {
                            if (wrapper.requestFullscreen) wrapper.requestFullscreen();
                        });
                    } else if (wrapper.requestFullscreen) {
                        wrapper.requestFullscreen();
                    }
                };

            } else if (videoType === 'upload') {
                videoHTML = `
                    <video id="videoElement"
                        src="${videoUrl}" 
                        controls 
                        autoplay 
                        preload="auto"
                        playsinline>
                        Your browser does not support the video tag.
                    </video>`;
                    
                // Full screen handler targets the video element
                fullscreenButton.onclick = () => {
                     const video = document.getElementById('videoElement');
                    if (video && video.requestFullscreen) {
                        video.requestFullscreen();
                    } else if (wrapper.requestFullscreen) {
                        wrapper.requestFullscreen();
                    }
                };

            } else {
                wrapper.innerHTML = `<p class="text-white text-center p-10">Error: Video source not recognized.</p>`;
                fullscreenButton.style.display = 'none';
                modal.style.display = 'flex';
                return; 
            }

            wrapper.innerHTML = videoHTML;
            fullscreenButton.style.display = 'inline-flex';
            modal.style.display = 'flex';
            
            // CRITICAL: Call the view tracking function immediately upon opening
            trackView(videoId);
        }

        // --- Event Listeners for Modals (FIXED LOGIC to prevent auto-close) ---
        // Only close the modal if the click target IS the modal-backdrop itself.
        document.getElementById('videoPlayerModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeVideoPlayerModal();
            }
        });
        
        // --- Global ESC Key Listener (Handles Modal & Sidebar) ---
        document.addEventListener('keydown', (event) => {
            const modal = document.getElementById('videoPlayerModal');
            // 1. Modal Close (Priority)
            if (event.key === 'Escape' && modal && modal.style.display !== 'none') {
                closeVideoPlayerModal();
                return; // Stop here if modal was closed
            }

            // 2. Sidebar Close
            const sidebar = document.getElementById('user-sidebar'); 
            const overlay = document.getElementById('sidebar-overlay'); 

            if (event.key === 'Escape' && sidebar && !sidebar.classList.contains('-translate-x-full')) {
                sidebar.classList.add('-translate-x-full');
                if(overlay) overlay.classList.add('hidden');
                document.body.style.overflow = '';
            }
        });

    </script>
    
</body>
</html>