<?php
// resident-view-seminars.php
include 'db.php'; 
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'resident') {
    header("Location: login.php");
    exit();
}

$db = isset($conn) ? $conn : $pdo;
$user_id = $_SESSION['user_id'];

// 1. Fetch Admin Data (Name)
$stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($userRow = $result->fetch_assoc()) {
    $adminName = $userRow['first_name'] . ' ' . $userRow['last_name'];
    $user_first_name = $userRow['first_name'];
} else {
    $adminName = "Admin";
    $user_first_name = "Resident";
}

$stmt_user = $db->prepare("SELECT first_name, area FROM users WHERE user_id = ?");
$stmt_user->bind_param("i", $user_id);
$stmt_user->execute();
$user_data = $stmt_user->get_result()->fetch_assoc();
$user_area = $user_data['area'];

$stmt_sem = $db->prepare("SELECT * FROM seminars 
                         WHERE is_archived = 0 
                         AND (target_area = 'ALL AREAS' OR target_area = ?) 
                         ORDER BY seminar_date ASC");
$stmt_sem->bind_param("s", $user_area);
$stmt_sem->execute();
$seminars = $stmt_sem->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seminars | Capri Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'emerald': { '50': '#f0fdf4', '500': '#10b981', '600': '#059669', '700': '#047857' },
                        'lgu-headline': '#00473e',
                        'lgu-darker': '#002621'
                    },
                    borderRadius: { '3xl': '1.5rem', '4xl': '2rem' }
                }
            }
        }
    </script>
    <style>
        .line-clamp-2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        
        /* Matching the Campaign Portal Animation */
        .modal-animate-in {
            animation: modalFadeIn 0.3s ease-out forwards;
        }

        @keyframes modalFadeIn {
            from { opacity: 0; transform: scale(0.95) translateY(10px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }

        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }

        /* Like Animation */
        @keyframes heartPop {
            0% { transform: scale(1); }
            50% { transform: scale(1.4); }
            100% { transform: scale(1); }
        }
        .animate-like { animation: heartPop 0.45s cubic-bezier(0.175, 0.885, 0.32, 1.275); color: #ef4444 !important; }
    </style>
</head>
<body class="bg-gray-50 min-h-screen">

    <?php if(file_exists('resident-sidebar.php')) include('resident-sidebar.php'); ?>

        <main class="lg:ml-72 min-h-screen p-4 md:p-8 pt-24 lg:pt-8">

        <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
                <div class="flex items-center px-5 py-4">
                    <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                        <i class="fa-solid fa-bars-staggered text-xl"></i>
                    </button>

                    <div class="space-y-1"> 
                        <h1 class="text-xs font-bold text-white tracking-tight">
                            Community<span class="text-lgu-accent">Seminars</span>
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
            <section class="hidden md:block mb-6 pt-0 lg:mt-0">
                <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                        <div>
                            <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Resident Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Community <span class="text-[#faae2b]">Seminars</span>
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

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php if ($seminars->num_rows > 0): ?>
                    <?php while($row = $seminars->fetch_assoc()): ?>
                    <div class="group bg-white rounded-4xl shadow-sm border border-gray-100 overflow-hidden flex flex-col hover:shadow-xl transition-all duration-500 cursor-pointer"
                        onclick='openSeminarModal(<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8'); ?>)'>
                        
                        <div class="h-48 w-full relative overflow-hidden">
                            <img src="<?= $row['seminar_image_url'] ?>" class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110" onerror="this.src='https://via.placeholder.com/600x400?text=Capri+Seminar'">
                        </div>

                        <div class="p-6">
                            <h2 class="text-xl font-bold text-gray-900 mb-2 group-hover:text-emerald-600 transition-colors">
                                <?= htmlspecialchars($row['seminar_title']) ?>
                            </h2>

                            <div class="space-y-2 mb-5">
                                <div class="flex items-center gap-2 text-[13px] font-medium text-gray-500">
                                    <i class="fa-solid fa-calendar text-emerald-500 w-4 text-center"></i>
                                    <?= date('M d, Y', strtotime($row['seminar_date'])) ?>
                                </div>
                                <div class="flex items-center gap-2 text-[13px] font-medium text-gray-500">
                                    <i class="fa-solid fa-location-dot text-orange-400 w-4 text-center"></i>
                                    <span class="truncate"><?= htmlspecialchars($row['location']) ?></span>
                                </div>
                            </div>

                            <button class="block w-full text-center bg-gray-100 group-hover:bg-emerald-600 group-hover:text-white text-gray-700 font-bold py-3.5 rounded-2xl transition">
                            View Seminar
                            </button>
                        </div>
                    </div>
                    <?php endwhile; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <div id="seminarModal" class="fixed inset-0 bg-lgu-darker/30 backdrop-blur-md z-[200] hidden flex items-center justify-center p-4">
        <div class="bg-white rounded-[2.5rem] w-full max-w-5xl overflow-hidden shadow-2xl flex flex-col md:flex-row h-auto max-h-[90vh] modal-animate-in">
            
            <div class="w-full md:w-1/2 bg-slate-100 relative min-h-[300px]">
                <img id="modalImg" src="" class="w-full h-full object-cover">
                <button onclick="closeSeminarModal()" class="md:hidden absolute top-4 right-4 w-10 h-10 rounded-full bg-black/50 text-white flex items-center justify-center z-10">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            
            <div class="p-8 md:p-12 w-full md:w-1/2 flex flex-col overflow-y-auto custom-scrollbar">
                <div class="flex items-center justify-between mb-6">
                    <span id="modalArea" class="text-[10px] font-black text-emerald-600 border-2 border-emerald-100 px-3 py-1 rounded-lg uppercase tracking-widest"></span>
                    <button onclick="closeSeminarModal()" class="hidden md:block text-slate-300 hover:text-red-500 transition-colors">
                        <i class="fa-solid fa-circle-xmark text-2xl"></i>
                    </button>
                </div>

                <h2 id="modalTitle" class="text-3xl font-extrabold text-lgu-headline mb-4 leading-tight tracking-tight"></h2>
                
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-8">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                            <i class="fa-solid fa-calendar"></i>
                        </div>
                        <div>
                            <p class="text-[10px] uppercase font-bold text-gray-400">Date</p>
                            <p id="modalDate" class="text-sm font-bold text-gray-700"></p>
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-orange-50 text-orange-600 flex items-center justify-center">
                            <i class="fa-solid fa-location-dot"></i>
                        </div>
                        <div>
                            <p class="text-[10px] uppercase font-bold text-gray-400">Location</p>
                            <p id="modalLocation" class="text-sm font-bold text-gray-700 truncate"></p>
                        </div>
                    </div>
                </div>

                <div class="border-t border-gray-100 pt-6 flex-grow">
                    <p class="text-[10px] uppercase font-bold text-gray-400 mb-2">Seminar Description</p>
                    <p id="modalDesc" class="text-slate-600 leading-relaxed text-sm whitespace-pre-wrap"></p>
                </div>

                <div class="mt-8 flex gap-3">
                    
                    <button onclick="closeSeminarModal()" class="flex-1 w-14 h-14 bg-rose-200 text-rose-500 font-bold rounded-2xl hover:bg-rose-300 transition-all shadow-lg shadow-emerald-100">
                        Dismiss
                    </button>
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

        function toggleLike(btn, event) {
            event.stopPropagation();
            const heartIcon = btn.querySelector('i');
            heartIcon.classList.toggle('animate-like');
            if(heartIcon.classList.contains('animate-like')) {
                btn.classList.add('text-red-500');
            } else {
                btn.classList.remove('text-red-500');
            }
        }

        function openSeminarModal(data) {
            document.getElementById('modalImg').src = data.seminar_image_url || 'https://via.placeholder.com/600x400?text=Capri+Seminar';
            document.getElementById('modalTitle').innerText = data.seminar_title;
            document.getElementById('modalArea').innerText = data.target_area;
            document.getElementById('modalDate').innerText = new Date(data.seminar_date).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
            document.getElementById('modalLocation').innerText = data.location;
            document.getElementById('modalDesc').innerText = data.description;

            document.getElementById('seminarModal').classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }

        function closeSeminarModal() {
            document.getElementById('seminarModal').classList.add('hidden');
            document.body.style.overflow = 'auto';
        }

        window.onclick = function(event) {
            const modal = document.getElementById('seminarModal');
            if (event.target == modal) closeSeminarModal();
        }
    </script>
</body>
</html>