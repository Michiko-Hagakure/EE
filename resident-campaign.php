<?php
session_start();
include 'db.php'; 

// Basic access control: Ensure the user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php"); exit();
}
$user_id = $_SESSION['user_id'];
$userName = 'User'; // Default fallback name

// --- START: Dynamic Database Fetch for ADMIN Stats ---

// 1. Fetch Admin Data (Name)
$stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($userRow = $result->fetch_assoc()) {
    $adminName = $userRow['first_name'] . ' ' . $userRow['last_name'];
    $user_first_name = $userRow['first_name'];
}
$stmt->close();
/**
 * Fetch only active campaigns for residents.
 */
function getActiveByType($conn, $type) {
    return $conn->query("SELECT * FROM campaigns WHERE type = '$type' AND status = 'active' ORDER BY id DESC");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Community Feed | Resident</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        tailwind.config = {
            theme: { 
                extend: { 
                    colors: { 
                        'lgu-headline': '#003d35', 
                        'lgu-accent': '#faae2b', 
                        'lgu-darker': '#002621' 
                    } 
                } 
            }
        }
    </script>
    <style>
        .glass-card { 
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        .feed-card { 
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275); 
        }
        .feed-card:hover { 
            transform: translateY(-12px) scale(1.02);
            box-shadow: 0 25px 50px -12px rgba(0, 61, 53, 0.15);
        }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
        
        .modal-animate-in {
            animation: modalFadeIn 0.3s ease-out forwards;
        }

        @keyframes modalFadeIn {
            from { opacity: 0; transform: scale(0.95) translateY(10px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }
        /* Glass Effect for Mobile Header */
.glass-header {
    background: rgba(0, 61, 53, 0.85); /* Matches lgu-headline */
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

/* Shadow Glow for Clock/Notif */
.shadow-glow {
    box-shadow: 0 0 15px rgba(250, 174, 43, 0.1);
}
    </style>
</head>
<body class="bg-slate-50 flex">

    <?php if(file_exists('resident-sidebar.php')) include 'resident-sidebar.php'; ?>

    <main class="flex-1 <?php echo file_exists('resident-sidebar.php') ? 'lg:ml-72' : ''; ?> p-6 lg:p-8">

            <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
                <div class="flex items-center px-5 py-4">
                    <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                        <i class="fa-solid fa-bars-staggered text-xl"></i>
                    </button>

                    <div class="space-y-1"> 
                        <h1 class="text-xs font-bold text-white tracking-tight">
                            News<span class="text-lgu-accent">Announcements</span>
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
       

        <?php 
        $sections = [
            'news' => ['label' => 'Energy News', 'icon' => 'fa-bolt'], 
            'article' => ['label' => 'Community Articles', 'icon' => 'fa-newspaper'],
            'poster' => ['label' => 'Visual Gallery', 'icon' => 'fa-image'],
            'video' => ['label' => 'Featured Videos', 'icon' => 'fa-play-circle']
        ];
        
        foreach ($sections as $type => $info): 
            $results = getActiveByType($conn, $type); 
            if ($results->num_rows > 0):
        ?>
         <section class="hidden md:block mb-6 pt-0 lg:mt-0">
                <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                        <div>
                            <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Resident Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                News & <span class="text-[#faae2b]">Announcements</span>
                            </h2>
                            <p class="text-gray-300 text-s mt-0.5">
                                Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($user_first_name); ?></span>!
                            </p>
                        </div>

                        <div class="flex items-center gap-3">
                            <a href="notification.php" class="relative p-2.5 bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl hover:bg-black/40 transition-all group shadow-glow">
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
            <section class="mb-16">
                <div class="flex items-center gap-4 mb-8">
                    <div class="w-12 h-12 bg-white rounded-2xl shadow-sm flex items-center justify-center text-lgu-headline text-xl">
                        <i class="fa-solid <?php echo $info['icon']; ?>"></i>
                    </div>
                    <h2 class="text-2xl font-extrabold text-lgu-headline tracking-tight"><?php echo $info['label']; ?></h2>
                    <div class="h-[2px] flex-1 bg-slate-100 ml-4"></div>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-4">
                    <?php while ($item = $results->fetch_assoc()): ?>
                        <div class="feed-card group glass-card rounded-3xl overflow-hidden cursor-pointer" 
                            onclick='viewDetails(<?php echo htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8'); ?>)'>
                            
                            <div class="relative overflow-hidden aspect-video">
                                <?php if(!empty($item['media_path'])): ?>
                                    <img src="<?php echo $item['media_path']; ?>" class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110">
                                <?php else: ?>
                                    <div class="w-full h-full bg-slate-100 flex items-center justify-center text-slate-300">
                                        <i class="fa-solid fa-image text-2xl"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="p-4">
                                <div class="flex justify-between items-start mb-2">
                                    <span class="px-2 py-0.5 bg-lgu-accent/10 text-lgu-accent text-[8px] font-black uppercase tracking-widest rounded">
                                        <?php echo $item['type']; ?>
                                    </span>
                                    <span class="text-[8px] font-bold text-slate-400 uppercase tracking-widest">
                                        <?php echo date('M d', strtotime($item['created_at'])); ?>
                                    </span>
                                </div>
                                <h3 class="text-sm font-bold text-lgu-headline leading-tight mb-1 group-hover:text-lgu-accent transition-colors line-clamp-1">
                                    <?php echo $item['title']; ?>
                                </h3>
                                <p class="text-[11px] text-slate-500 leading-snug line-clamp-1">
                                    <?php echo $item['content']; ?>
                                </p>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            </section>
        <?php endif; endforeach; ?>
    </main>

    <div id="viewModal" class="fixed inset-0 bg-lgu-darker/30 backdrop-blur-md z-[200] hidden flex items-center justify-center p-4">
        <div class="bg-white rounded-[2.5rem] w-full max-w-4xl overflow-hidden shadow-2xl flex flex-col md:flex-row h-auto max-h-[85vh] modal-animate-in">
            <div id="viewHeader" class="w-full md:w-1/2 bg-slate-100 relative min-h-[300px] flex items-center justify-center">
                <img id="viewImg" src="" class="w-full h-full object-cover">
                <iframe id="viewIframe" class="w-full h-full hidden" frameborder="0" allowfullscreen allow="autoplay; encrypted-media"></iframe>
                <button type="button" onclick="closeViewModal()" class="md:hidden absolute top-4 right-4 w-10 h-10 rounded-full bg-black/50 text-white flex items-center justify-center z-10">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            
            <div class="p-8 md:p-12 w-full md:w-1/2 flex flex-col overflow-y-auto custom-scrollbar">
                <div class="flex items-center justify-between mb-6">
                    <span id="viewType" class="text-[10px] font-black text-lgu-accent border-2 border-lgu-accent/20 px-3 py-1 rounded-lg uppercase tracking-widest"></span>
                    <button type="button" onclick="closeViewModal()" class="hidden md:block text-slate-300 hover:text-red-500 transition-colors">
                        <i class="fa-solid fa-circle-xmark text-2xl"></i>
                    </button>
                </div>
                <h2 id="viewTitle" class="text-3xl font-extrabold text-lgu-headline mb-4 leading-tight tracking-tight"></h2>
                <div id="viewDate" class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-6"></div>
                <p id="viewContent" class="text-slate-600 leading-relaxed text-sm mb-8 whitespace-pre-wrap flex-grow"></p>
                <a id="viewLink" href="#" target="_blank" class="text-center bg-slate-900 text-white px-6 py-4 rounded-xl font-bold text-[11px] uppercase tracking-widest hover:bg-lgu-headline transition-all">
                    Visit Official Link <i class="fa-solid fa-arrow-up-right-from-square ml-2"></i>
                </a>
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
        function viewDetails(item) {
            document.getElementById('viewTitle').innerText = item.title;
            document.getElementById('viewContent').innerText = item.content;
            document.getElementById('viewType').innerText = item.type;
            document.getElementById('viewDate').innerText = "Posted " + new Date(item.created_at).toLocaleDateString();
            
            const img = document.getElementById('viewImg');
            const iframe = document.getElementById('viewIframe');
            const header = document.getElementById('viewHeader');

            // Reset visibility
            img.classList.add('hidden');
            iframe.classList.add('hidden');
            iframe.src = ""; 

            if (item.type === 'video' && item.link_url) {
                header.classList.remove('hidden');
                let videoUrl = item.link_url;

                if (videoUrl.includes('youtube.com/watch?v=')) {
                    videoUrl = videoUrl.replace('watch?v=', 'embed/');
                } else if (videoUrl.includes('youtu.be/')) {
                    videoUrl = videoUrl.replace('youtu.be/', 'youtube.com/embed/');
                }

                iframe.src = videoUrl;
                iframe.classList.remove('hidden');
            } else if (item.media_path) {
                header.classList.remove('hidden');
                img.src = item.media_path;
                img.classList.remove('hidden');
            } else {
                header.classList.add('hidden');
            }

            const linkBtn = document.getElementById('viewLink');
            if(item.link_url) {
                linkBtn.href = item.link_url;
                linkBtn.classList.remove('hidden');
            } else {
                linkBtn.classList.add('hidden');
            }

            document.getElementById('viewModal').classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }

        function closeViewModal() {
            document.getElementById('viewIframe').src = "";
            document.getElementById('viewModal').classList.add('hidden');
            document.body.style.overflow = 'auto';
        }

        window.onclick = function(event) {
            const vModal = document.getElementById('viewModal');
            if (event.target == vModal) closeViewModal();
        }


    </script>
</body>
</html>