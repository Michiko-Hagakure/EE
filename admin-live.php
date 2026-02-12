<?php
include 'db.php';
session_start();

// PHPMailer Headers
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php'; 
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php"); exit();
}

$admin_id = $_SESSION['user_id'];
$adminName = 'Admin User'; // Default fallback name

// --- START: Dynamic Database Fetch for ADMIN Stats ---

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

// --- ADMIN API ---
if (isset($_GET['action'])) {
    header('Content-Type: application/json');

    if ($_GET['action'] == 'fetch_admin_data') {
        $status_check = $conn->query("SELECT value FROM settings WHERE name = 'live_stream_id' LIMIT 1")->fetch_assoc();
        $is_live = !empty($status_check['value']);

        if (!$is_live) {
            $conn->query("UPDATE users SET is_watching_live = 0");
            echo json_encode(['viewers' => [], 'chats' => []]);
        } else {
            $viewers = $conn->query("SELECT first_name, last_name, profile_picture_attachment FROM users WHERE is_watching_live = 1 AND last_seen > NOW() - INTERVAL 10 SECOND")->fetch_all(MYSQLI_ASSOC);
            $chats = $conn->query("SELECT c.*, u.profile_picture_attachment FROM live_chat c LEFT JOIN users u ON c.user_id = u.user_id WHERE c.session_id = 0 ORDER BY c.created_at DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
            echo json_encode(['viewers' => $viewers, 'chats' => array_reverse($chats)]);
        }
        exit();
    }

    if ($_GET['action'] == 'fetch_archive_chat' && isset($_GET['session_id'])) {
        $sid = (int)$_GET['session_id'];
        $chats = $conn->query("SELECT c.*, u.profile_picture_attachment FROM live_chat c LEFT JOIN users u ON c.user_id = u.user_id WHERE c.session_id = '$sid' ORDER BY c.created_at ASC")->fetch_all(MYSQLI_ASSOC);
        echo json_encode($chats);
        exit();
    }

    if ($_GET['action'] == 'stop_live') {
        $current_stream = $conn->query("SELECT value FROM settings WHERE name = 'live_stream_id' LIMIT 1")->fetch_assoc();
        $yt_id = $current_stream['value'];

        if($yt_id) {
            $v_query = $conn->query("SELECT DISTINCT first_name, last_name FROM users WHERE is_watching_live = 1 OR last_seen > NOW() - INTERVAL 2 HOUR");
            $names = []; 
            while($row = $v_query->fetch_assoc()) { $names[] = $row['first_name'] . ' ' . $row['last_name']; }
            $viewer_string = implode(', ', $names);
            $count = count($names);

            $stmt = $conn->prepare("INSERT INTO live_sessions (youtube_id, total_viewers, viewer_list, status) VALUES (?, ?, ?, 'finished')");
            $stmt->bind_param("sis", $yt_id, $count, $viewer_string);
            $stmt->execute();
            $new_session_id = $conn->insert_id;

            $conn->query("UPDATE live_chat SET session_id = '$new_session_id' WHERE session_id = 0");
            $conn->query("UPDATE settings SET value = '' WHERE name = 'live_stream_id'");
            $conn->query("UPDATE users SET is_watching_live = 0");
        }
        echo json_encode(['status' => 'success']); exit();
    }
}

// START LIVE
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_live'])) {
    $input_url = $_POST['youtube_id'];
    $stream_id = '';
    $platform = '';
    
    // Check for YouTube
    if (preg_match('%(?:youtube\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?)/|.*[?&]v=)|youtu\.be/|youtube\.com/live/)([^"&?/ ]{11})%i', $input_url, $match)) {
        $stream_id = $match[1];
        $platform = 'youtube';
    }
    // Check for Facebook Live
    elseif (preg_match('%facebook\.com/([^/]+)/videos/(\d+)%i', $input_url, $match)) {
        $stream_id = $match[2]; // Video ID
        $platform = 'facebook';
    }
    elseif (preg_match('%facebook\.com/watch/?\?v=(\d+)%i', $input_url, $match)) {
        $stream_id = $match[1];
        $platform = 'facebook';
    }
    elseif (preg_match('%facebook\.com/video\.php\?v=(\d+)%i', $input_url, $match)) {
        $stream_id = $match[1];
        $platform = 'facebook';
    }
    elseif (preg_match('%fb\.watch/([a-zA-Z0-9_-]+)%i', $input_url, $match)) {
        $stream_id = $input_url; // Use full URL for fb.watch
        $platform = 'facebook';
    }
    // If no pattern matched, assume it's a direct ID
    else {
        $stream_id = $conn->real_escape_string($input_url);
        $platform = 'youtube'; // Default to YouTube
    }
    
    // Store both the stream ID and platform
    $stream_data = json_encode(['id' => $stream_id, 'platform' => $platform]);
    $conn->query("UPDATE settings SET value = '$stream_data' WHERE name = 'live_stream_id'");
    
    $user_res = $conn->query("SELECT email FROM users WHERE status = 'approved' AND email IS NOT NULL");
    if ($user_res->num_rows > 0) {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com'; $mail->SMTPAuth = true;
            $mail->Username = 'lgu1.infrastructureutilities@gmail.com';
            $mail->Password = 'kpyv rwvp tmxw zvoq';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; $mail->Port = 587;
            $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Community Hub');
            while($u = $user_res->fetch_assoc()) { $mail->addBCC($u['email']); }
            $mail->isHTML(true); 
            $mail->Subject = 'WE ARE LIVE!';
            $mail->Body = "<div style='font-family:Arial;text-align:center;padding:40px;'><h1 style='color:#10b981;'>WE ARE LIVE</h1><p>Join the community session now</p><div style='margin-top:40px;padding:60px;background:#f8fafc;border-radius:20px;'><a href='http://localhost/public_html/resident-view-live.php' style='background:#10b981;color:white;padding:15px 40px;border-radius:12px;text-decoration:none;font-weight:bold;'>JOIN STREAM NOW</a></div></div>";
            $mail->send();
        } catch (Exception $e) { }
    }
    header("Location: admin-live.php"); exit();
}

$res = $conn->query("SELECT value FROM settings WHERE name = 'live_stream_id' LIMIT 1");
$stream_data = $res->fetch_assoc()['value'] ?? "";

// Parse stream data
$current_stream_id = "";
$current_platform = "";
if (!empty($stream_data)) {
    $decoded = json_decode($stream_data, true);
    if ($decoded && isset($decoded['id']) && isset($decoded['platform'])) {
        $current_stream_id = $decoded['id'];
        $current_platform = $decoded['platform'];
    } else {
        // Backwards compatibility - if it's not JSON, assume it's a YouTube ID
        $current_stream_id = $stream_data;
        $current_platform = 'youtube';
    }
}

$replays = $conn->query("SELECT * FROM live_sessions ORDER BY created_at DESC")->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Live Management</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
            background: #f2f7f5;
            min-height: 100vh;
        }
        
        body.modal-active { overflow: hidden !important; }
        
        .active-tab { 
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            box-shadow: 0 8px 16px rgba(16, 185, 129, 0.3);
        }
        
        .inactive-tab {
            background: rgba(255, 255, 255, 0.6);
            color: #475d5b;
            border: 1px solid rgba(0, 61, 53, 0.1);
        }
        
        .glass-card {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
        }
        
        /* Sidebar Styles */
        .sidebar-link {
            transition: all 0.3s ease;
        }
        
        .sidebar-link:hover {
            background: rgba(16, 185, 129, 0.1);
            transform: translateX(5px);
        }
        
        .sidebar-link.active {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }
        
        #sidebar {
            transition: transform 0.3s ease-in-out;
        }
        
        @media (max-width: 1023px) {
            #sidebar {
                transform: translateX(-100%);
            }
            #sidebar.active {
                transform: translateX(0);
            }
        }

        @media (min-width: 1024px) {
            body {
                /* Binawasan ang gap sa pagitan ng sidebar at content */
                padding-left: 2rem; 
            }
            .max-w-none {
                /* Sinisiguradong sagad sa kanan */
                padding-right: 1rem;
            }
        }
        
        .gradient-border {
            position: relative;
            background: white;
            border-radius: 2.5rem;
        }
        
        .gradient-border::before {
            content: '';
            position: absolute;
            inset: 0;
            border-radius: 2.5rem;
            padding: 2px;
            background: linear-gradient(135deg, #10b981, #3b82f6);
            -webkit-mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
            -webkit-mask-composite: xor;
            mask-composite: exclude;
        }
        
        .pulse-dot {
            animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
        }
        
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: .5; }
        }
        
        .custom-scrollbar::-webkit-scrollbar {
            width: 8px;
        }
        
        .custom-scrollbar::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 10px;
        }
        
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: rgba(16, 185, 129, 0.5);
            border-radius: 10px;
        }
        
        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: rgba(16, 185, 129, 0.8);
        }
    </style>
</head>
<body class="lg:ml-72 pt-20 md:pt-8 pr-2 md:pr-4 bg-lgu-bg min-h-screen">
    <?php include('admin-sidebar.php'); ?>
    
    
    <section class="hidden md:block mb-6 pt-0 lg:mt-0">
                <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                        <div>
                            <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Admin Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Livestream <span class="text-[#faae2b]">Management</span>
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
    <!-- Mobile Header -->
    <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
            <div class="flex items-center px-5 py-4">
                <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                    <i class="fa-solid fa-bars-staggered text-xl"></i>
                </button>

                <div class="space-y-1"> 
                    <h1 class="text-sm font-bold text-white tracking-tight">
                        Livestream<span class="text-lgu-accent">Management</span>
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

    <!-- Archive Detail Modal -->
    <div id="detailModal" class="fixed inset-0 z-[100] hidden">
        <div class="flex items-center justify-center min-h-screen px-4 py-6">
            <div class="fixed inset-0 bg-black/80 backdrop-blur-md transition-opacity" onclick="closeModal()"></div>
            <div class="relative bg-white rounded-[3rem] shadow-2xl max-w-6xl w-full max-h-[90vh] overflow-hidden border border-emerald-500/20 transform transition-all">
                <div class="p-6 md:p-8 border-b border-slate-200 flex justify-between items-center bg-gradient-to-r from-emerald-50 to-white">
                    <div>
                        <h2 class="text-xl md:text-2xl font-black text-lgu-headline tracking-tight">Session <span class="text-emerald-500">Archive</span></h2>
                        <p id="m-date" class="text-[10px] text-lgu-paragraph font-bold uppercase tracking-widest mt-1"></p>
                    </div>
                    <button onclick="closeModal()" class="w-10 h-10 md:w-12 md:h-12 flex items-center justify-center rounded-2xl bg-slate-100 text-slate-400 hover:bg-rose-500 hover:text-white transition-all text-lg md:text-xl">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="grid grid-cols-12 h-[calc(90vh-120px)]">
                    <div class="col-span-12 lg:col-span-7 bg-slate-900 flex flex-col">
                        <div id="m-video" class="flex-grow bg-black"></div>
                        <div class="p-6 bg-slate-800/50 border-t border-slate-700">
                            <h4 class="text-xs font-black text-emerald-400 uppercase mb-3 tracking-wider">Participant List</h4>
                            <div id="m-viewers" class="text-sm text-slate-300 max-h-[150px] overflow-y-auto custom-scrollbar bg-slate-900/50 p-4 rounded-2xl border border-slate-700/50"></div>
                        </div>
                    </div>
                    <div class="col-span-12 lg:col-span-5 bg-slate-50 flex flex-col border-l border-slate-200">
                        <div class="p-4 border-b border-slate-200 text-center bg-white">
                            <span class="text-[10px] font-black text-slate-700 uppercase tracking-widest">Chat History</span>
                        </div>
                        <div id="m-chat" class="flex-grow overflow-y-auto p-6 space-y-3 custom-scrollbar"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="max-w-none w-full space-y-6 ml-0 pt-6 lg:pt-0">
        <!-- Header -->
        <div class="bg-white p-4 md:p-5 rounded-3xl shadow-lg border border-emerald-900 relative overflow-hidden">
            <div class="absolute top-0 right-0 w-64 h-64 bg-emerald-500/5 rounded-full blur-[80px]"></div>
            
            <div class="relative z-10 flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                <div>
                    <p class="inline-block bg-emerald-100 text-emerald-700 px-3 py-1 rounded-lg text-xs md:text-sm font-black uppercase tracking-widest shadow-sm">
                        Broadcasting Control Center
                    </p>
                </div>
                
                <div class="flex bg-slate-50 p-1 rounded-xl border border-slate-200 shadow-sm">
                    <button onclick="switchTab('live')" id="tab-live" class="active-tab px-5 py-2 rounded-lg font-bold text-[10px] uppercase tracking-wider transition-all">
                        Live Control
                    </button>
                    <button onclick="switchTab('drive')" id="tab-drive" class="inactive-tab px-5 py-2 rounded-lg font-bold text-[10px] uppercase tracking-wider transition-all">
                        Video Drive
                    </button>
                </div>
            </div>
        </div>

        <!-- Live Control Section -->
        <div id="section-live" class="space-y-8">
            <div class="grid grid-cols-12 gap-8">
                <!-- Main Stream Area -->
                <div class="col-span-12 lg:col-span-8 space-y-6">
                    <!-- Control Panel -->
                    <div class="bg-white p-6 md:p-8 rounded-[3rem] shadow-xl border border-emerald-900">
                        <div class="flex items-center gap-4 mb-6">
                            <div class="w-12 h-12 rounded-2xl bg-lgu-button flex items-center justify-center text-lgu-headline shadow-lg shadow-yellow-500/20">
                                <i class="fa-solid fa-tower-broadcast text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-lgu-headline text-lg font-bold tracking-tight">Stream Controls</h2>
                                <p class="text-lgu-paragraph text-xs font-bold uppercase tracking-widest">Broadcast Manager</p>
                            </div>
                        </div>
                        <form method="POST" class="flex flex-col sm:flex-row gap-3">
                            <input type="text" name="youtube_id" placeholder="Enter YouTube or Facebook Live Link" 
                                   class="flex-grow bg-slate-50 border border-slate-200 rounded-2xl px-6 py-4 text-lgu-headline text-sm font-semibold placeholder:text-slate-400 focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition-all" required>
                            <button name="update_live" class="bg-gradient-to-r from-emerald-500 to-emerald-600 text-white px-8 md:px-10 py-4 rounded-2xl font-black text-xs uppercase tracking-wider hover:from-emerald-600 hover:to-emerald-700 transition-all shadow-lg shadow-emerald-500/30 whitespace-nowrap">
                                <i class="fa-solid fa-circle-dot mr-2"></i>Go Live
                            </button>
                            <button type="button" onclick="stopLive()" class="bg-gradient-to-r from-rose-500 to-rose-600 text-white px-8 md:px-10 py-4 rounded-2xl font-black text-xs uppercase tracking-wider hover:from-rose-600 hover:to-rose-700 transition-all shadow-lg shadow-rose-500/30 whitespace-nowrap">
                                <i class="fa-solid fa-circle-stop mr-2"></i>Stop
                            </button>
                        </form>
                    </div>

                    <!-- Video Player -->
                    <div class="bg-white p-6 rounded-[3rem] shadow-xl border border-emerald-900">
                        <div class="bg-slate-900 rounded-[2.5rem] overflow-hidden aspect-video border-4 border-slate-800 shadow-2xl relative">
                            <?php if($current_stream_id): ?>
                                <?php if($current_platform === 'youtube'): ?>
                                    <iframe width="100%" height="100%" src="https://www.youtube.com/embed/<?= $current_stream_id ?>?autoplay=1&mute=1" frameborder="0" allowfullscreen class="absolute inset-0"></iframe>
                                <?php elseif($current_platform === 'facebook'): ?>
                                    <div class="absolute inset-0 bg-slate-900 flex items-center justify-center">
                                        <iframe src="https://www.facebook.com/plugins/video.php?href=https%3A%2F%2Fwww.facebook.com%2Ffacebook%2Fvideos%2F<?= $current_stream_id ?>%2F&show_text=false&width=734&t=0" 
                                                width="100%" 
                                                height="100%" 
                                                style="border:none;overflow:hidden" 
                                                scrolling="no" 
                                                frameborder="0" 
                                                allowfullscreen="true" 
                                                allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share" 
                                                class="absolute inset-0">
                                        </iframe>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <div class="flex h-full items-center justify-center flex-col">
                                    <i class="fa-solid fa-broadcast-tower text-slate-600 text-6xl mb-4 opacity-30"></i>
                                    <p class="text-lgu-paragraph font-bold uppercase tracking-widest text-sm">Broadcast Offline</p>
                                    <p class="text-slate-500 text-xs mt-2">Enter a YouTube or Facebook link to start streaming</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Live Viewers Section -->
                    <div class="bg-white p-6 md:p-8 rounded-[3rem] shadow-xl border border-emerald-900">
                        <div class="flex items-center justify-between mb-6">
                            <div class="flex items-center gap-3">
                                <div class="w-3 h-3 rounded-full bg-emerald-500 pulse-dot"></div>
                                <h3 class="text-lgu-headline font-bold tracking-tight">Active Viewers</h3>
                            </div>
                            <span id="viewerCount" class="bg-emerald-50 text-emerald-600 px-5 py-2 rounded-full text-xs font-black border border-emerald-200">
                                0 WATCHING
                            </span>
                        </div>
                        <div id="viewerList" class="flex flex-wrap gap-3 min-h-[100px] p-4 bg-slate-50 rounded-2xl border border-slate-100"></div>
                    </div>
                </div>

                <!-- Chat Sidebar -->
                <div class="col-span-12 lg:col-span-4">
                    <div class="bg-white p-6 md:p-8 rounded-[3rem] shadow-xl border border-emerald-900 lg:h-[900px] h-[600px] flex flex-col lg:sticky lg:top-8">
                        <div class="flex items-center gap-3 mb-6">
                            <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-blue-400 to-blue-600 flex items-center justify-center text-white shadow-lg shadow-blue-500/20">
                                <i class="fa-solid fa-comments text-xl"></i>
                            </div>
                            <div>
                                <h3 class="text-lgu-headline font-bold tracking-tight">Live Chat</h3>
                                <p class="text-lgu-paragraph text-xs font-bold uppercase tracking-widest">Real-Time Messages</p>
                            </div>
                        </div>
                        <div id="chatBox" class="flex-grow overflow-y-auto space-y-3 pr-2 custom-scrollbar"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Video Drive Section -->
        <div id="section-drive" class="hidden">
            <div class="bg-white p-8 md:p-10 rounded-[4rem] shadow-2xl border border-slate-200 relative overflow-hidden">
                <div class="absolute top-0 right-0 w-64 h-64 bg-blue-500/5 rounded-full blur-[100px]"></div>
                <div class="relative z-10">
                    <div class="flex items-center gap-4 mb-10">
                        <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-blue-400 to-blue-600 flex items-center justify-center text-white shadow-lg shadow-blue-500/20">
                            <i class="fa-solid fa-video text-xl"></i>
                        </div>
                        <div>
                            <h2 class="text-lgu-headline text-lg font-bold tracking-tight">Video Archive</h2>
                            <p class="text-lgu-paragraph text-xs font-bold uppercase tracking-widest">Past Stream Sessions</p>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <?php if(count($replays) > 0): ?>
                            <?php foreach($replays as $r): 
                                // Parse platform data
                                $stream_data = $r['youtube_id'];
                                $stream_id = $stream_data;
                                $platform = 'youtube';
                                
                                $decoded = json_decode($stream_data, true);
                                if ($decoded && isset($decoded['id']) && isset($decoded['platform'])) {
                                    $stream_id = $decoded['id'];
                                    $platform = $decoded['platform'];
                                }
                                
                                // Determine thumbnail
                                if ($platform === 'youtube') {
                                    $thumbnail = "https://img.youtube.com/vi/{$stream_id}/mqdefault.jpg";
                                } else {
                                    // Facebook doesn't have direct thumbnail URL, use a placeholder or platform icon
                                    $thumbnail = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='400' height='300'%3E%3Crect fill='%231877f2' width='400' height='300'/%3E%3Ctext x='50%25' y='50%25' dominant-baseline='middle' text-anchor='middle' font-family='Arial' font-size='60' fill='white'%3EFacebook Live%3C/text%3E%3C/svg%3E";
                                }
                            ?>
                                <div class="group bg-slate-50 border border-slate-200 rounded-[2.5rem] overflow-hidden hover:border-emerald-400 hover:shadow-2xl hover:shadow-emerald-500/10 transition-all duration-300">
                                    <div class="aspect-video bg-slate-900 relative overflow-hidden">
                                        <img src="<?= $thumbnail ?>" class="w-full h-full object-cover opacity-60 group-hover:opacity-80 group-hover:scale-105 transition-all duration-300">
                                        <div class="absolute inset-0 bg-gradient-to-t from-black/60 to-transparent"></div>
                                        <?php if ($platform === 'facebook'): ?>
                                            <div class="absolute top-4 right-4 bg-blue-600 text-white px-3 py-1 rounded-full text-xs font-bold">
                                                <i class="fab fa-facebook mr-1"></i> Facebook
                                            </div>
                                        <?php else: ?>
                                            <div class="absolute top-4 right-4 bg-red-600 text-white px-3 py-1 rounded-full text-xs font-bold">
                                                <i class="fab fa-youtube mr-1"></i> YouTube
                                            </div>
                                        <?php endif; ?>
                                        <div class="absolute inset-0 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-all duration-300">
                                            <button onclick='viewDetails(<?= json_encode($r) ?>)' class="bg-white text-lgu-headline px-6 md:px-8 py-3 md:py-4 rounded-full font-black text-xs uppercase tracking-wider shadow-2xl hover:bg-emerald-500 hover:text-white transition-all">
                                                <i class="fa-solid fa-play mr-2"></i>View Details
                                            </button>
                                        </div>
                                    </div>
                                    <div class="p-6">
                                        <p class="text-[10px] font-black text-emerald-500 uppercase tracking-widest mb-2">
                                            <?= date('F d, Y', strtotime($r['created_at'])) ?>
                                        </p>
                                        <h4 class="text-lgu-headline font-bold text-base mb-2">Community Session #<?= $r['id'] ?></h4>
                                        <div class="flex items-center gap-2 text-lgu-paragraph text-sm">
                                            <i class="fa-solid fa-users text-xs"></i>
                                            <span class="font-semibold"><?= $r['total_viewers'] ?> Participants</span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="col-span-full text-center py-20">
                                <i class="fa-solid fa-video-slash text-slate-300 text-6xl mb-4 block"></i>
                                <p class="text-lgu-headline font-bold text-lg">No archived sessions yet</p>
                                <p class="text-lgu-paragraph text-sm mt-2">Start a live stream to create your first archive</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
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

        function switchTab(t) {
            document.getElementById('section-live').classList.toggle('hidden', t === 'drive');
            document.getElementById('section-drive').classList.toggle('hidden', t === 'live');
            
            const liveTab = document.getElementById('tab-live');
            const driveTab = document.getElementById('tab-drive');
            
            if (t === 'live') {
                liveTab.classList.remove('inactive-tab');
                liveTab.classList.add('active-tab');
                driveTab.classList.remove('active-tab');
                driveTab.classList.add('inactive-tab');
            } else {
                driveTab.classList.remove('inactive-tab');
                driveTab.classList.add('active-tab');
                liveTab.classList.remove('active-tab');
                liveTab.classList.add('inactive-tab');
            }
        }

        function viewDetails(session) {
            document.getElementById('m-date').innerText = "STREAMED ON " + new Date(session.created_at).toLocaleString('en-US', { 
                weekday: 'long', 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
            
            // Parse the youtube_id field which may contain JSON for platform info
            let streamData = session.youtube_id;
            let streamId = streamData;
            let platform = 'youtube'; // default
            
            try {
                let parsed = JSON.parse(streamData);
                if (parsed && parsed.id && parsed.platform) {
                    streamId = parsed.id;
                    platform = parsed.platform;
                }
            } catch(e) {
                // Not JSON, assume it's a direct YouTube ID
            }
            
            // Display appropriate embed
            if (platform === 'youtube') {
                document.getElementById('m-video').innerHTML = `<iframe width="100%" height="100%" src="https://www.youtube.com/embed/${streamId}" frameborder="0" allowfullscreen></iframe>`;
            } else if (platform === 'facebook') {
                document.getElementById('m-video').innerHTML = `
                    <iframe src="https://www.facebook.com/plugins/video.php?href=https%3A%2F%2Fwww.facebook.com%2Ffacebook%2Fvideos%2F${streamId}%2F&show_text=false&width=734&t=0" 
                            width="100%" 
                            height="100%" 
                            style="border:none;overflow:hidden" 
                            scrolling="no" 
                            frameborder="0" 
                            allowfullscreen="true" 
                            allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share">
                    </iframe>`;
            }
            
            document.getElementById('m-viewers').innerText = session.viewer_list || "No participants recorded.";
            
            fetch('admin-live.php?action=fetch_archive_chat&session_id=' + session.id)
            .then(r => r.json())
            .then(data => {
                document.getElementById('m-chat').innerHTML = data.map(c => `
                    <div class="flex gap-3 bg-white p-4 rounded-2xl border border-slate-200 shadow-sm hover:shadow-md transition-all">
                        <img src="uploads/${c.profile_picture_attachment || 'noprofile.jpg'}" class="w-10 h-10 rounded-full object-cover border-2 border-emerald-200">
                        <div class="flex-grow">
                            <p class="text-emerald-600 font-black text-xs uppercase tracking-wide">${c.name}</p>
                            <p class="text-lgu-paragraph text-sm mt-1 leading-relaxed">${c.message}</p>
                        </div>
                    </div>`).join('');
            });
            document.getElementById('detailModal').classList.remove('hidden');
        }

        function closeModal() { 
            document.getElementById('detailModal').classList.add('hidden'); 
        }

        function updateAdminData() {
            fetch('admin-live.php?action=fetch_admin_data').then(r => r.json()).then(data => {
                const viewerCount = data.viewers.length;
                document.getElementById('viewerCount').innerText = `${viewerCount} WATCHING`;
                
                document.getElementById('viewerList').innerHTML = data.viewers.map(v => `
                    <div class="flex items-center gap-2 bg-gradient-to-r from-emerald-50 to-emerald-100 p-3 pr-5 rounded-full border border-emerald-200 shadow-sm hover:shadow-md transition-all">
                        <img src="uploads/${v.profile_picture_attachment || 'noprofile.jpg'}" class="w-8 h-8 rounded-full object-cover border-2 border-white">
                        <span class="text-xs font-bold text-lgu-headline">${v.first_name} ${v.last_name}</span>
                    </div>`).join('') || '<div class="col-span-full text-center py-8"><i class="fa-solid fa-user-slash text-slate-300 text-3xl mb-2 block"></i><p class="text-lgu-paragraph text-sm font-semibold">No active viewers</p></div>';

                document.getElementById('chatBox').innerHTML = data.chats.map(c => `
                    <div class="flex items-start gap-3 bg-slate-50 p-4 rounded-2xl border border-slate-200 hover:bg-slate-100 transition-all">
                        <img src="uploads/${c.profile_picture_attachment || 'noprofile.jpg'}" class="w-9 h-9 rounded-full object-cover border-2 border-emerald-200 flex-shrink-0">
                        <div class="flex-grow min-w-0">
                            <p class="text-emerald-600 font-black text-xs uppercase tracking-wide">${c.name}</p>
                            <p class="text-lgu-paragraph text-sm mt-1 leading-relaxed break-words">${c.message}</p>
                        </div>
                    </div>`).join('') || '<div class="text-center py-10"><i class="fa-solid fa-comment-slash text-slate-300 text-4xl mb-3 block"></i><p class="text-lgu-paragraph text-sm font-semibold">No messages yet</p></div>';
            });
        }

        function stopLive() {
            if(confirm("Are you sure you want to end the live stream? This will archive the session and notify all viewers.")) {
                fetch('admin-live.php?action=stop_live').then(() => location.reload());
            }
        }

        setInterval(updateAdminData, 3000);
        updateAdminData();
    </script>
</body>
</html>