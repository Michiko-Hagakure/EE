<?php
include 'db.php';
session_start();

// Ensure user is logged in and is a resident
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'resident') {
    header("Location: login.php"); exit();
}

$uid = $_SESSION['user_id'];

// Get resident name for header
$user = $conn->query("SELECT first_name FROM users WHERE user_id = '$uid'")->fetch_assoc();
$user_first_name = $user['first_name'] ?? 'Resident';

// --- RESIDENT API ---
if (isset($_GET['action'])) {
    header('Content-Type: application/json');

    // 1. HEARTBEAT & STATUS CHECK: Detects if Admin went Live
    if ($_GET['action'] == 'check_status') {
        $res = $conn->query("SELECT value FROM settings WHERE name = 'live_stream_id' LIMIT 1");
        $stream_data = $res->fetch_assoc()['value'] ?? "";
        
        // Parse stream data
        $stream_id = "";
        $platform = "";
        if (!empty($stream_data)) {
            $decoded = json_decode($stream_data, true);
            if ($decoded && isset($decoded['id']) && isset($decoded['platform'])) {
                $stream_id = $decoded['id'];
                $platform = $decoded['platform'];
            } else {
                // Backwards compatibility - if it's not JSON, assume it's a YouTube ID
                $stream_id = $stream_data;
                $platform = 'youtube';
            }
        }
        
        // Update presence
        $conn->query("UPDATE users SET is_watching_live = 1, last_seen = NOW() WHERE user_id = '$uid'");
        
        echo json_encode(['stream_id' => $stream_id, 'platform' => $platform]);
        exit();
    }

    // 2. LEAVE: Removes resident from "Who is Watching" immediately
    if ($_GET['action'] == 'leave') {
        $conn->query("UPDATE users SET is_watching_live = 0 WHERE user_id = '$uid'");
        echo json_encode(['status' => 'left']);
        exit();
    }

    // 3. FETCH LIVE CHAT
    if ($_GET['action'] == 'fetch_chat') {
        $chats = $conn->query("SELECT c.*, u.profile_picture_attachment FROM live_chat c LEFT JOIN users u ON c.user_id = u.user_id WHERE c.session_id = 0 ORDER BY c.created_at DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
        echo json_encode(['chats' => array_reverse($chats)]);
        exit();
    }

    // 4. SEND CHAT MESSAGE
    if ($_GET['action'] == 'send_chat' && isset($_POST['msg'])) {
        $user = $conn->query("SELECT first_name, last_name FROM users WHERE user_id = '$uid'")->fetch_assoc();
        $full_name = $user['first_name'] . ' ' . $user['last_name'];
        $msg = $conn->real_escape_string($_POST['msg']);
        $conn->query("INSERT INTO live_chat (user_id, name, message, session_id) VALUES ('$uid', '$full_name', '$msg', 0)");
        echo json_encode(['status' => 'success']);
        exit();
    }
}

// Initial page load check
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

// Fetch recorded sessions
$replays = $conn->query("SELECT * FROM live_sessions WHERE status = 'finished' ORDER BY created_at DESC")->fetch_all(MYSQLI_ASSOC);

// Parse each replay's stream data
foreach ($replays as &$replay) {
    $stream_id = $replay['youtube_id'];
    $platform = 'youtube'; // default
    
    $decoded = json_decode($replay['youtube_id'], true);
    if ($decoded && isset($decoded['id']) && isset($decoded['platform'])) {
        $stream_id = $decoded['id'];
        $platform = $decoded['platform'];
    }
    
    $replay['parsed_stream_id'] = $stream_id;
    $replay['parsed_platform'] = $platform;
}
unset($replay); // Break reference
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Community Hub | Live Seminar</title>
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

        @media (min-width: 1024px) {
            body {
                padding-left: 2rem; 
            }
            .max-w-none {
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
    <?php include('resident-sidebar.php'); ?>
    
    <!-- Desktop Header -->
    <section class="hidden md:block mb-6 pt-0 lg:mt-0">
        <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
            <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
            
            <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                <div>
                    <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                        Resident Panel
                    </span>
                    <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                        Live <span class="text-[#faae2b]">Seminar</span>
                    </h2>
                    <p class="text-gray-300 text-s mt-0.5">
                        Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($user_first_name); ?></span>!
                    </p>
                </div>

                <div class="flex items-center gap-3">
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
        <div class="flex items-center justify-between px-5 py-4">
            <div class="flex items-center gap-4">
                <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100">
                    <i class="fa-solid fa-bars-staggered text-xl"></i>
                </button>

                <div class="space-y-1"> 
                    <h1 class="text-sm font-bold text-white tracking-tight">
                        Live <span class="text-lgu-accent">Seminar</span>
                    </h1>
                    <p class="text-gray-300 text-xs">
                        Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($user_first_name); ?></span>!
                    </p>
                </div>
            </div>

            <div class="bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl px-3 py-1.5 min-w-[140px] text-center shadow-glow">
                <div id="current-date-mobile" class="text-[8px] font-medium text-gray-300 uppercase tracking-widest leading-tight"></div>
                <div id="current-time-mobile" class="text-base font-bold text-lgu-accent tracking-tighter"></div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <div class="max-w-none mx-auto">
        <!-- Tab Navigation -->
        <div class="flex justify-center mb-8 pt-4 md:pt-0">
            <div class="inline-flex bg-white/60 p-1.5 rounded-2xl border border-slate-200/50 shadow-lg backdrop-blur-sm">
                <button onclick="switchTab('live')" id="tab-live" class="px-8 py-3 rounded-xl font-bold text-xs active-tab transition-all">
                    <i class="fa-solid fa-circle-dot mr-2"></i>LIVE NOW
                </button>
                <button onclick="switchTab('drive')" id="tab-drive" class="px-8 py-3 rounded-xl font-bold text-xs inactive-tab transition-all">
                    <i class="fa-solid fa-folder-open mr-2"></i>VIDEO ARCHIVE
                </button>
            </div>
        </div>

        <!-- Live Section -->
        <div id="section-live" class="grid grid-cols-12 gap-6">
            <div class="col-span-12 lg:col-span-8" id="videoWrapper">
                <div id="videoContainer">
                    <div class="glass-card rounded-[2.5rem] aspect-video border-2 border-dashed border-emerald-200 flex flex-col items-center justify-center shadow-xl">
                        <div class="w-16 h-16 bg-gradient-to-br from-emerald-50 to-emerald-100 rounded-2xl flex items-center justify-center mb-4">
                            <i class="fa-solid fa-clock text-3xl text-emerald-500"></i>
                        </div>
                        <span class="text-lgu-paragraph font-bold uppercase tracking-widest text-sm">Checking stream status...</span>
                    </div>
                 </div>
            </div>

            <div class="col-span-12 lg:col-span-4 glass-card rounded-[2.5rem] border border-emerald-900 p-6 flex flex-col h-[600px] shadow-xl">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[11px] font-black text-lgu-headline uppercase tracking-widest">Live Community Chat</h3>
                    <div class="flex items-center gap-2">
                        <div class="w-2 h-2 rounded-full bg-emerald-500 pulse-dot"></div>
                        <span class="text-[9px] font-bold text-emerald-600">ACTIVE</span>
                    </div>
                </div>
                <div id="chatBox" class="flex-grow overflow-y-auto space-y-3 mb-4 text-[11px] pr-2 custom-scrollbar"></div>
                
                <div id="chatInputArea" class="hidden">
                    <div class="flex gap-2 bg-white p-2 rounded-2xl border-2 border-emerald-200 shadow-lg">
                        <input id="chatInput" type="text" placeholder="Join the discussion..." class="flex-grow bg-transparent px-3 text-xs outline-none text-lgu-headline placeholder-lgu-paragraph/50">
                        <button onclick="sendChat()" class="bg-gradient-to-r from-emerald-500 to-emerald-600 text-white w-10 h-10 rounded-xl hover:from-emerald-600 hover:to-emerald-700 transition-all shadow-lg">
                            <i class="fa-solid fa-paper-plane"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Video Archive Section -->
        <div id="section-drive" class="hidden">
            <?php if(count($replays) > 0): ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <?php foreach($replays as $r): ?>
                        <div class="glass-card rounded-[2rem] border border-slate-200 overflow-hidden shadow-xl hover:shadow-2xl transition-all group">
                            <div class="relative aspect-video bg-black">
                                <?php if ($r['parsed_platform'] === 'youtube'): ?>
                                    <iframe width="100%" height="100%" src="https://www.youtube.com/embed/<?= $r['parsed_stream_id'] ?>" frameborder="0" allowfullscreen></iframe>
                                <?php elseif ($r['parsed_platform'] === 'facebook'): ?>
                                    <iframe src="https://www.facebook.com/plugins/video.php?href=https%3A%2F%2Fwww.facebook.com%2Ffacebook%2Fvideos%2F<?= $r['parsed_stream_id'] ?>%2F&show_text=false&width=734&t=0" 
                                            width="100%" 
                                            height="100%" 
                                            style="border:none;overflow:hidden" 
                                            scrolling="no" 
                                            frameborder="0" 
                                            allowfullscreen="true" 
                                            allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share">
                                    </iframe>
                                <?php endif; ?>
                                <div class="absolute top-4 right-4">
                                    <span class="bg-black/70 backdrop-blur-sm text-white px-3 py-1 rounded-full text-[9px] font-bold uppercase">
                                        <i class="fa-solid fa-play mr-1"></i>Replay
                                    </span>
                                </div>
                            </div>
                            <div class="p-6 bg-gradient-to-br from-white to-emerald-50/30">
                                <div class="flex justify-between items-center mb-2">
                                    <span class="text-emerald-600 font-black text-[10px] uppercase tracking-wide">
                                        <i class="fa-solid fa-calendar mr-1"></i><?= date('F d, Y', strtotime($r['created_at'])) ?>
                                    </span>
                                    <span class="bg-emerald-100 text-emerald-700 px-2 py-1 rounded-lg text-[9px] font-bold">
                                        <i class="fa-solid fa-users mr-1"></i><?= $r['total_viewers'] ?> Viewers
                                    </span>
                                </div>
                                <h4 class="text-lgu-headline font-bold text-sm">Community Session #<?= $r['id'] ?></h4>
                                <p class="text-lgu-paragraph text-xs mt-1">Recorded livestream session</p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="glass-card rounded-[3rem] border-2 border-dashed border-emerald-900 p-16 text-center">
                    <div class="w-20 h-20 bg-gradient-to-br from-slate-50 to-slate-100 rounded-2xl flex items-center justify-center mx-auto mb-6">
                        <i class="fa-solid fa-video-slash text-4xl text-slate-400"></i>
                    </div>
                    <h3 class="text-xl font-bold text-lgu-headline mb-2">No Archived Sessions Yet</h3>
                    <p class="text-lgu-paragraph text-sm">Past live sessions will appear here once they're completed</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        let currentVideoID = null;
        let currentPlatform = null;

        // Clock Update Function
        function updateClock() {
            const now = new Date();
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

            const dTime = document.getElementById('current-time');
            const dDate = document.getElementById('current-date');
            if (dTime) dTime.textContent = timeString;
            if (dDate) dDate.textContent = dateString;

            const mTime = document.getElementById('current-time-mobile');
            const mDate = document.getElementById('current-date-mobile');
            if (mTime) mTime.textContent = timeString;
            if (mDate) mDate.textContent = dateString;
        }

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

        // REAL-TIME STATUS CHECK
      // REAL-TIME STATUS CHECK
function checkLiveStatus() {
    fetch('resident-view-live.php?action=check_status')
    .then(r => r.json())
    .then(data => {
        const wrapper = document.getElementById('videoWrapper');
        const chatInputArea = document.getElementById('chatInputArea');

        if (data.stream_id !== currentVideoID || data.platform !== currentPlatform) {
            currentVideoID = data.stream_id;
            currentPlatform = data.platform;

            if (data.stream_id && data.platform) {
                let embedHTML = '';
                
                if (data.platform === 'youtube') {
                    // Added controls=1, enablejsapi=1, and forced z-index/pointer-events
                    embedHTML = `<iframe 
                        style="width:100%; height:100%; position:relative; z-index:50; pointer-events:auto;" 
                        src="https://www.youtube.com/embed/${data.stream_id}?autoplay=1&mute=1&controls=1&rel=0&enablejsapi=1" 
                        frameborder="0" 
                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" 
                        allowfullscreen>
                    </iframe>`;
                } else if (data.platform === 'facebook') {
                    // Added z-index and pointer-events for Facebook as well
                    embedHTML = `
                        <iframe 
                            src="https://www.facebook.com/plugins/video.php?href=https%3A%2F%2Fwww.facebook.com%2Ffacebook%2Fvideos%2F${data.stream_id}%2F&show_text=false&autoplay=true&mute=true&container_width=734" 
                            style="width:100%; height:100%; border:none; overflow:hidden; position:relative; z-index:50; pointer-events:auto;" 
                            scrolling="no" 
                            frameborder="0" 
                            allowfullscreen="true" 
                            allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share">
                        </iframe>`;
                }
                
                wrapper.innerHTML = `
                    <div class="gradient-border overflow-hidden aspect-video shadow-2xl bg-black" style="position:relative; z-index:1;">
                        <div class="rounded-[2.5rem] overflow-hidden h-full" style="position:relative; z-index:2;">
                            ${embedHTML}
                        </div>
                    </div>
                    <div class="mt-4 glass-card p-4 rounded-2xl border border-emerald-200 flex items-center gap-3 shadow-lg">
                        <div class="flex items-center gap-2">
                            <div class="w-3 h-3 rounded-full bg-emerald-500 pulse-dot"></div>
                            <span class="text-[11px] font-black text-emerald-600 uppercase tracking-widest">Live Now</span>
                        </div>
                        <div class="h-4 w-px bg-slate-300"></div>
                        <span class="text-[10px] text-lgu-paragraph font-semibold">Community Session in Progress</span>
                    </div>`;
                chatInputArea.classList.remove('hidden');
                updateChat(); 
            } else {
                wrapper.innerHTML = `
                    <div class="glass-card rounded-[2.5rem] aspect-video border-2 border-dashed border-emerald-900 flex flex-col items-center justify-center shadow-xl">
                        <div class="w-16 h-16 bg-gradient-to-br from-slate-50 to-slate-100 rounded-2xl flex items-center justify-center mb-4">
                            <i class="fa-solid fa-video-slash text-3xl text-slate-400"></i>
                        </div>
                        <span class="text-lgu-paragraph font-bold uppercase tracking-widest text-sm">No Active Live Stream</span>
                        <p class="text-lgu-paragraph/60 text-xs mt-2">Check back later or view archived sessions</p>
                    </div>`;
                chatInputArea.classList.add('hidden');
            }
        }
    });
}

        window.addEventListener('beforeunload', function() {
            fetch('resident-view-live.php?action=leave', { keepalive: true });
        });

        function updateChat() {
            if(!currentVideoID) return;

            fetch('resident-view-live.php?action=fetch_chat')
            .then(r => r.json())
            .then(data => {
                const box = document.getElementById('chatBox');
                const isAtBottom = box.scrollHeight - box.clientHeight <= box.scrollTop + 50;
                box.innerHTML = data.chats.map(c => `
                    <div class="flex items-start gap-3 group">
                        <img src="uploads/${c.profile_picture_attachment || 'noprofile.jpg'}" class="w-8 h-8 rounded-full object-cover border-2 border-emerald-200 flex-shrink-0">
                        <div class="flex-grow min-w-0">
                            <span class="text-emerald-600 font-black text-[9px] uppercase tracking-wide">${c.name}</span>
                            <p class="text-lgu-paragraph text-xs mt-1 bg-white p-3 rounded-2xl rounded-tl-md border border-slate-200 shadow-sm group-hover:shadow-md transition-all">${c.message}</p>
                        </div>
                    </div>`).join('');
                if (isAtBottom) box.scrollTop = box.scrollHeight;
            });
        }

        function sendChat() {
            const input = document.getElementById('chatInput');
            if(!input.value.trim()) return;
            let fd = new FormData(); fd.append('msg', input.value);
            fetch('resident-view-live.php?action=send_chat', { method: 'POST', body: fd }).then(() => { 
                input.value = ''; updateChat(); 
            });
        }

        // Enter key to send
        document.addEventListener('DOMContentLoaded', function() {
            const chatInput = document.getElementById('chatInput');
            if(chatInput) {
                chatInput.addEventListener('keypress', function(e) {
                    if(e.key === 'Enter') {
                        sendChat();
                    }
                });
            }
        });

        setInterval(checkLiveStatus, 3000); 
        setInterval(updateChat, 3000); 
        
        checkLiveStatus();
        updateChat();
    </script>
</body>
</html>