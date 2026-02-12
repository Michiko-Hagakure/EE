<?php
// staff-dashboard.php
session_start();
include 'db.php';

// Security Gate: Ensure user is logged in as staff
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
    header("Location: login.php");
    exit();
}

$staff_id = $_SESSION['user_id'];
// 1. Fetch Admin Data (Name)
$stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$result = $stmt->get_result();
if ($userRow = $result->fetch_assoc()) {
    $adminName = $userRow['first_name'] . ' ' . $userRow['last_name'];
    $user_first_name = $userRow['first_name'];
}
$stmt->close();
 
$profilePic = $_SESSION['profile_picture_attachment'];

// --- PAGINATION LOGIC ---
$limit = 10;

// Resident Page
$res_page = isset($_GET['res_page']) ? (int)$_GET['res_page'] : 1;
$res_offset = ($res_page - 1) * $limit;
// ------------------------

// Fetch Live Analytics
$pendingResCount = $conn->query("SELECT COUNT(*) as count FROM users WHERE status = 'pending'")->fetch_assoc()['count'];
$pendingCorrCount = $conn->query("SELECT COUNT(*) as count FROM correction_details WHERE status = 'pending'")->fetch_assoc()['count'];
$totalReadings = $conn->query("SELECT COUNT(*) as count FROM user_electricity_readings")->fetch_assoc()['count'];

// Calculate total pages for UI
$total_res_pages = ceil($pendingResCount / $limit);

// UPDATED: Fetch latest items with LIMIT and OFFSET
$latestResidents = $conn->query("SELECT * FROM users WHERE status='pending' ORDER BY created_at DESC LIMIT $limit OFFSET $res_offset");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard | EE&CM</title>
    <link rel="icon" type="image/jpeg" href="logo.jpg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'lgu-dark': '#00473e',
                        'lgu-accent': '#faae2b',
                        'emerald-card': '#003d35'
                    }
                }
            }
        }
    </script>
    <style>
        .glass-header { background: rgba(255, 255, 255, 0.8); backdrop-filter: blur(12px); }
        .shadow-glow { box-shadow: 0 0 20px rgba(250, 174, 43, 0.15); }
    </style>
</head>

<body class="bg-gray-100">

    <?php include('staff-sidebar.php'); ?>

    <div class="lg:ml-72 pt-20 p-4 md:pt-8 md:p-8">
        
        <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
                <div class="flex items-center px-5 py-4">
                    <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                        <i class="fa-solid fa-bars-staggered text-xl"></i>
                    </button>

                    <div class="space-y-1"> 
                        <h1 class="text-md font-bold text-white tracking-tight">
                            Staff<span class="text-lgu-accent">Overview</span>
                        </h1>
                        <p class="text-gray-300 text-s">
                            Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($user_first_name); ?></span>!
                        </p>
                    </div>
                        <div class="flex items-center gap-2 ml-4 sm:gap-3">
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
                                Staff Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Staff <span class="text-[#faae2b]">Overview</span>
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

        
            

            <section class="mt-6 md:mt-0 grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
                <div class="bg-white p-6 rounded-2xl shadow-sm border border-emerald-900">
                    <div class="flex justify-between items-start mb-4">
                        <div class="p-3 bg-blue-50 text-blue-600 rounded-xl"><i class="fa-solid fa-user-clock text-xl"></i></div>
                        <span class="text-[10px] font-bold text-blue-500 bg-blue-50 px-2 py-1 rounded-lg uppercase">Residents</span>
                    </div>
                    <h3 class="text-3xl font-black text-gray-800"><?php echo $pendingResCount; ?></h3>
                    <p class="text-sm text-gray-500 font-medium mt-1">Pending Verifications</p>
                </div>

                <div class="bg-white p-6 rounded-2xl shadow-sm border border-emerald-900">
                    <div class="flex justify-between items-start mb-4">
                        <div class="p-3 bg-amber-50 text-amber-600 rounded-xl"><i class="fa-solid fa-file-signature text-xl"></i></div>
                        <span class="text-[10px] font-bold text-amber-500 bg-amber-50 px-2 py-1 rounded-lg uppercase">Corrections</span>
                    </div>
                    <h3 class="text-3xl font-black text-gray-800"><?php echo $pendingCorrCount; ?></h3>
                    <p class="text-sm text-gray-500 font-medium mt-1">Information Updates</p>
                </div>

                <div class="bg-white p-6 rounded-2xl shadow-sm border border-emerald-900">
                    <div class="flex justify-between items-start mb-4">
                        <div class="p-3 bg-emerald-50 text-emerald-600 rounded-xl"><i class="fa-solid fa-bolt text-xl"></i></div>
                        <span class="text-[10px] font-bold text-emerald-500 bg-emerald-50 px-2 py-1 rounded-lg uppercase">Readings</span>
                    </div>
                    <h3 class="text-3xl font-black text-gray-800"><?php echo $totalReadings; ?></h3>
                    <p class="text-sm text-gray-500 font-medium mt-1">Total Recorded</p>
                </div>
            </section>

            <div class="grid grid-cols-1 gap-8 mb-10">
                
                <div class="bg-white rounded-3xl shadow-sm border border-emerald-900 overflow-hidden flex flex-col">
                    <div class="p-6 border-b border-emerald-900 flex justify-between items-center bg-gray-50/50">
                        <h4 class="font-bold text-gray-800 flex items-center gap-2">
                            <i class="fa-solid fa-circle-check text-emerald-500 text-xs"></i>
                            Resident Pending
                        </h4>
                        <a href="staff-manage-resident.php" class="text-xs font-bold text-emerald-600 hover:underline tracking-tight uppercase">Process All</a>
                    </div>
                    <div class="overflow-x-auto text-sm flex-grow">
                        <table class="w-full text-left">
                            <thead class="text-[10px] font-black uppercase text-gray-400 tracking-widest border-b border-gray-50">
                                <tr>
                                    <th class="p-6">Resident</th>
                                    <th class="p-6 text-center">Type</th>
                                    <th class="p-6 text-right">Documents</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                <?php while($res = $latestResidents->fetch_assoc()): ?>
                                <tr class="hover:bg-gray-50/50 transition-colors">
                                    <td class="p-6">
                                        <div class="flex items-center gap-3">
                                            <div class="h-9 w-9 bg-emerald-100 text-emerald-700 rounded-xl flex items-center justify-center font-bold text-xs uppercase">
                                                <?php echo substr($res['first_name'], 0, 1) . substr($res['last_name'], 0, 1); ?>
                                            </div>
                                            <div>
                                                <p class="font-bold text-gray-800"><?php echo htmlspecialchars($res['first_name'].' '.$res['last_name']); ?></p>
                                                <p class="text-[10px] text-gray-400 font-medium uppercase tracking-tight"><?php echo $res['area']; ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="p-6 text-center">
                                        <span class="px-3 py-1 rounded-full text-[10px] font-black uppercase <?php echo $res['residency_status'] == 'Owned' ? 'bg-purple-100 text-purple-600' : 'bg-orange-100 text-orange-600'; ?>">
                                            <?php echo $res['residency_status']; ?>
                                        </span>
                                    </td>
                                    <td class="p-6 text-right">
                                        <?php $file = ($res['residency_status'] == 'Owned') ? $res['meralco_bill_attachment'] : $res['rented_proof_attachment']; ?>
                                        <button 
                                            onclick="openModal('uploads/<?php echo $file; ?>')" 
                                            class="p-2 bg-gray-100 hover:bg-emerald-600 hover:text-white rounded-lg transition-all">
                                            <i class="fa-solid fa-eye"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="p-4 border-t border-gray-50 flex justify-between items-center bg-gray-50/30">
                        <span class="text-[10px] text-gray-400 font-bold uppercase">Page <?php echo $res_page; ?> of <?php echo max(1, $total_res_pages); ?></span>
                        <div class="flex gap-2">
                            <a href="?res_page=<?php echo max(1, $res_page - 1); ?>" class="px-3 py-1 bg-white border border-gray-200 rounded-lg text-xs font-bold text-gray-600 hover:bg-emerald-50 transition-all <?php if($res_page <= 1) echo 'opacity-50 pointer-events-none'; ?>">Prev</a>
                            <a href="?res_page=<?php echo min($total_res_pages, $res_page + 1); ?>" class="px-3 py-1 bg-white border border-gray-200 rounded-lg text-xs font-bold text-gray-600 hover:bg-emerald-50 transition-all <?php if($res_page >= $total_res_pages) echo 'opacity-50 pointer-events-none'; ?>">Next</a>
                        </div>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <div id="documentModal" class="fixed inset-0 z-[60] flex items-center justify-center p-4 opacity-0 pointer-events-none transition-all duration-300 ease-out">
    
    <div class="fixed inset-0 bg-black/40 backdrop-blur-md" onclick="closeModal()"></div>

    <div id="modalContent" class="relative transform scale-95 opacity-0 transition-all duration-500 cubic-bezier(0.34, 1.56, 0.64, 1) w-full max-w-4xl bg-white/90 backdrop-blur-xl rounded-[2rem] shadow-[0_20px_50px_rgba(0,0,0,0.3)] overflow-hidden border border-white/20">
        
        <div class="px-8 py-6 border-b border-gray-100 flex justify-between items-center bg-white/50">
            <div>
                <h3 class="text-xl font-bold text-gray-800 flex items-center gap-3">
                    <div class="p-2 bg-emerald-100 text-emerald-600 rounded-lg">
                        <i class="fa-solid fa-file-shield"></i>
                    </div>
                    Document Verification
                </h3>
                <p class="text-[10px] text-gray-400 uppercase tracking-widest font-bold mt-1 ml-11">Official Attachment Preview</p>
            </div>
            <button onclick="closeModal()" class="w-10 h-10 flex items-center justify-center rounded-full bg-gray-100 text-gray-400 hover:bg-red-50 hover:text-red-500 transition-all duration-300">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="relative bg-white/30 p-6">
            <div id="modalLoader" class="absolute inset-0 flex flex-col items-center justify-center bg-white z-10 transition-opacity duration-300">
                <div class="w-12 h-12 border-4 border-emerald-100 border-t-emerald-600 rounded-full animate-spin"></div>
                <p class="mt-4 text-sm font-medium text-gray-500 animate-pulse">Fetching document...</p>
            </div>

            <div class="w-full rounded-2xl overflow-hidden border border-gray-200 bg-white shadow-inner">
                <img id="modalImage" src="" alt="Document Preview" 
                     onload="document.getElementById('modalLoader').classList.add('opacity-0', 'pointer-events-none')"
                     class="w-full h-auto max-h-[65vh] object-contain block mx-auto transition-transform duration-500 hover:scale-105 cursor-zoom-in">
            </div>
        </div>

        <div class="px-8 py-5 flex justify-between items-center bg-gray-50/80 border-t border-gray-100">
            <span class="text-xs text-gray-400 italic">Verify carefully before approving.</span>
            <div class="flex gap-3">
                
                <button onclick="window.open(document.getElementById('modalImage').src, '_blank')" class="px-6 py-2.5 bg-emerald-600 text-white rounded-xl text-sm font-bold hover:bg-emerald-700 shadow-lg shadow-emerald-200 transition-all flex items-center gap-2">
                    <i class="fa-solid fa-expand"></i> Full View
                </button>
            </div>
        </div>
    </div>
</div>

    <?php include('ai.php'); ?>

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

        const sidebar = document.getElementById('user-sidebar');
        const overlay = document.getElementById('sidebar-overlay');
        const toggleBtn = document.getElementById('sidebar-toggle');

        toggleBtn?.addEventListener('click', () => {
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        });

        overlay?.addEventListener('click', () => {
            sidebar.classList.add('-translate-x-full');
            overlay.classList.add('hidden');
        });

        function openModal(fileUrl) {
    const modal = document.getElementById('documentModal');
    const modalContent = document.getElementById('modalContent');
    const modalImg = document.getElementById('modalImage');
    const loader = document.getElementById('modalLoader');
    
    // Reset loader and image
    loader.classList.remove('opacity-0', 'pointer-events-none');
    modalImg.src = fileUrl;
    
    // Show Modal Container
    modal.classList.remove('opacity-0', 'pointer-events-none');
    modal.classList.add('opacity-100');
    
    // Pop-in Animation
    setTimeout(() => {
        modalContent.classList.remove('scale-95', 'opacity-0');
        modalContent.classList.add('scale-100', 'opacity-100');
    }, 10);

    document.body.style.overflow = 'hidden';
}

function closeModal() {
    const modal = document.getElementById('documentModal');
    const modalContent = document.getElementById('modalContent');
    
    // Pop-out Animation
    modalContent.classList.remove('scale-100', 'opacity-100');
    modalContent.classList.add('scale-95', 'opacity-0');
    
    modal.classList.remove('opacity-100');
    modal.classList.add('opacity-0');

    setTimeout(() => {
        modal.classList.add('pointer-events-none');
        document.getElementById('modalImage').src = '';
        document.body.style.overflow = 'auto';
    }, 300);
}
    </script>
</body>
</html>