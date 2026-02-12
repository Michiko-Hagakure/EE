<?php
// admin-dashboard.php

// 1. PHP Initialization and Database Connection (REQUIRED)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

// Ensure user is logged in and is an 'admin'
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// NOTE: Include the database connection file
include 'db.php'; 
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

// 2. Fetch Key Statistics for Stat Cards
$totalResidents = 0;
$pendingResidents = 0;
$totalReadings = 0;
$totalLiveSessions = 0; // Changed from totalAudits
$totalCorrectionInfo = 0;
$result = $conn->query("SELECT COUNT(user_id) AS count FROM users WHERE user_role = 'resident'");
$totalResidents = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT COUNT(user_id) AS count FROM users WHERE user_role = 'resident' AND status = 'pending'");
$pendingResidents = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT COUNT(reading_id) AS count FROM user_electricity_readings");
$totalReadings = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT COUNT(id) AS count FROM live_sessions");
$totalLiveSessions = $result->fetch_assoc()['count'];

// Count pending from the first table
$res1 = $conn->query("SELECT COUNT(request_id) AS count FROM correction_requests WHERE status = 'pending'");
$count1 = $res1->fetch_assoc()['count'];

// Count pending from the second table
$res2 = $conn->query("SELECT COUNT(request_id) AS count FROM correction_details WHERE status = 'pending'");
$count2 = $res2->fetch_assoc()['count'];

// This is the new variable that combines both totals
$totalCorrectionInfo = $count1 + $count2;

// 3. Fetch Data for ALL Correction Requests
$allRequests = [];
$stmt = $conn->prepare("
    SELECT 
        cr.request_id, 
        u.first_name, 
        u.last_name, 
        u.area,
        u.cellphone_number,
        u.profile_picture_attachment,
        cr.requested_at,
        cr.reason,
        cr.status,
        cr.requested_kwh,
        cr.requested_bill_amount
    FROM correction_requests cr
    JOIN users u ON cr.user_id = u.user_id
    ORDER BY cr.requested_at DESC
");
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $allRequests[] = $row;
}
$stmt->close();

$dashboardRequests = array_slice($allRequests, 0, 5);

// Section 4 in your PHP block
// 4. Fetch Data for Campaigns (Latest 2 lang)
// 4. Fetch Data for Campaigns (Latest 3)
$latestCampaigns = []; 
$stmt = $conn->prepare("
    SELECT id, title, created_at, media_path, link_url 
    FROM campaigns
    ORDER BY created_at DESC
    LIMIT 3
");
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $latestCampaigns[] = $row;
}
$stmt->close();

// REMOVE THE OLD SLICE LINE HERE

// Line 112 should now look like this (or be removed if you use LIMIT 5 in SQL)
// $dashboardCampaigns = array_slice($latestCampaigns, 0, 5);


// 5. Fetch Data for Area/Barangay Distribution Chart
$areaLabels = [];
$areaCounts = [];
$result = $conn->query("SELECT area, COUNT(user_id) AS count FROM users WHERE user_role = 'resident' GROUP BY area ORDER BY count DESC");
while ($row = $result->fetch_assoc()) {
    $areaLabels[] = $row['area'];
    $areaCounts[] = $row['count'];
}

$jsonAreaLabels = json_encode($areaLabels);
$jsonAreaCounts = json_encode($areaCounts);

if (isset($conn)) $conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Overview</title> 
    <link rel="icon" type="image/jpeg" href="logo.jpg"> 
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'emerald': {
                            '50': '#f0fdf4', '100': '#dcfce7', '200': '#bbf7d0', '500': '#10b981', '600': '#059669', '950': '#022c22'
                        },
                        'lgu-headline': '#00473e', 
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .main-content-wrapper { max-width: 1400px; margin: 0 auto; }
        .modal-container {
            backface-visibility: hidden;
            -webkit-font-smoothing: antialiased;
        }
        .modal-body::-webkit-scrollbar { width: 6px; }
        .modal-body::-webkit-scrollbar-thumb { background-color: #d1d5db; border-radius: 10px; }
    </style>
</head>
<body class="bg-gray-100 font-sans">
    
    <div class="lg:ml-72 pt-14 p-4 md:pt-4 md:p-8">

        <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
            <div class="flex items-center px-5 py-4">
                <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                    <i class="fa-solid fa-bars-staggered text-xl"></i>
                </button>

                <div class="space-y-1"> 
                    <h1 class="text-md font-bold text-white tracking-tight">
                        Admin<span class="text-lgu-accent">Dashboard</span>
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


        <?php include('admin-sidebar.php'); ?>

        <div class="main-content"> 
            
            <section class="hidden md:block mb-6 pt-4 lg:mt-0">
                <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex justify-between items-center">
                        <div>
                            <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Admin Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Admin <span class="text-[#faae2b]">Dashboard</span>
                            </h2>
                            <p class="text-gray-300 text-sm mt-0.5">
                                Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($user_first_name); ?></span>!
                            </p>
                        </div>

                        <div class="flex items-center gap-4">
                            <a href="admin-notification.php" class="relative p-2.5 bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl hover:bg-black/40 transition-all group">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-[#faae2b] group-hover:scale-110 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                </svg>
                            </a>

                            <div class="bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl px-6 py-2.5 min-w-[190px] text-center shadow-lg">
                                <div id="current-date" class="text-[10px] font-medium text-gray-300 uppercase tracking-widest"></div>
                                <div id="current-time" class="text-xl font-bold text-[#faae2b] tracking-tighter"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-6 mb-8 mt-20 md:mt-0.5">
                <div class="bg-white rounded-xl shadow-sm p-5 border border-emerald-900">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-sm font-medium text-gray-500 uppercase tracking-wider">Total Residents</h3>
                        <i class="fa-solid fa-users text-xl text-emerald-500"></i>
                    </div>
                    <span class="text-3xl font-bold text-gray-900"><?php echo number_format($totalResidents); ?></span>
                    <p class="text-xs mt-2 text-gray-500">Registered users</p>
                </div>
                <div class="bg-white rounded-xl shadow-sm p-5 border border-emerald-900">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-sm font-medium text-gray-500 uppercase tracking-wider">Pending Registrations</h3>
                        <i class="fa-solid fa-user-plus text-xl text-yellow-500"></i>
                    </div>
                    <span class="text-3xl font-bold text-gray-900"><?php echo number_format($pendingResidents); ?></span>
                    <p class="text-xs mt-2">
                        <a href="manage-resident.php?status_filter=pending" class="font-semibold text-yellow-600 hover:underline">Review Now</a>
                    </p>
                </div>
                <div class="bg-white rounded-xl shadow-sm p-5 border border-emerald-900">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-sm font-medium text-gray-500 uppercase tracking-wider">Total Monitoring</h3>
                        <i class="fa-solid fa-bolt text-xl text-blue-500"></i>
                    </div>
                    <span class="text-3xl font-bold text-gray-900"><?php echo number_format($totalReadings); ?></span>
                    <p class="text-xs mt-2 text-gray-500">Total bills recorded</p>
                </div>
                <div class="bg-white rounded-xl shadow-sm p-5 border border-emerald-900">
    <div class="flex items-center justify-between mb-3">
        <h3 class="text-sm font-medium text-gray-500 uppercase tracking-wider">Total Live Sessions</h3>
        <i class="fa-solid fa-video text-xl text-purple-500"></i> 
    </div>
    <span class="text-3xl font-bold text-gray-900"><?php echo number_format($totalLiveSessions); ?></span>
    <p class="text-xs mt-2 text-gray-500">Recorded broadcasts</p>
</div>
      <div class="bg-white rounded-xl shadow-sm p-5 border border-emerald-900">
    <div class="flex items-center justify-between mb-3">
        <h3 class="text-sm font-medium text-gray-500 uppercase tracking-wider">Correction Information</h3>
        <i class="fa-solid fa-circle-exclamation text-xl text-red-500"></i> 
    </div>
    <span class="text-3xl font-bold text-gray-900">
        <?php echo number_format($totalCorrectionInfo); ?>
    </span>
    <p class="text-xs mt-2">
        <a href="javascript:void(0)" onclick="openCorrectionChoiceModal()" class="font-semibold text-red-600 hover:underline">View Pending Tasks</a>
    </p>
</div>
            </section>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-1 bg-white rounded-xl shadow-sm p-4 border border-emerald-900">
                    <h3 class="text-lg font-bold text-gray-800 mb-4 border-b pb-2">Resident by Area</h3>
                    <?php if (count($areaCounts) > 0) : ?>
                        <div class="relative h-72 w-full mx-auto">
                            <canvas id="areaDistributionChart"></canvas>
                        </div>
                    <?php else : ?>
                        <div class="text-center p-12 bg-gray-50 rounded-lg border border-dashed border-gray-300">
                            <i class="fa-solid fa-map-pin text-4xl text-gray-400 mb-3"></i>
                            <p class="text-sm text-gray-500">No resident data available.</p>
                        </div>
                    <?php endif; ?>
                </div>

<div class="lg:col-span-2 bg-white rounded-xl shadow-sm p-5 border border-emerald-900">
    <div class="flex justify-between items-center mb-4 border-b border-gray-100 pb-3">
         <h3 class="text-lg font-bold text-gray-800">Latest Campaigns</h3>
         <a href="admin-campaign.php" class="text-xs font-semibold text-emerald-600 hover:underline">Manage All</a>
    </div>

    <div class="grid grid-cols-1 gap-4">
        <?php if (!empty($latestCampaigns)): ?>
            <?php foreach ($latestCampaigns as $camp): ?>
            <div class="flex items-center gap-4 p-2 rounded-xl hover:bg-gray-50 transition-all border border-transparent">
                
                <div class="flex-shrink-0">
                    <?php if (!empty($camp['media_path'])): ?>
                        <img src="<?php echo htmlspecialchars($camp['media_path']); ?>" 
                             class="w-24 h-16 rounded-lg object-cover shadow-sm border border-gray-100">
                    <?php else: ?>
                        <div class="w-24 h-16 rounded-lg bg-gray-50 flex items-center justify-center border border-dashed">
                            <i class="fa-solid fa-image text-gray-300"></i>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="flex-grow min-w-0">
                    <h4 class="text-sm font-bold text-gray-900 truncate mb-1">
                        <?php echo htmlspecialchars($camp['title']); ?>
                    </h4>
                    
                    <div class="flex flex-col gap-0.5">
                        <div class="flex items-center text-[10px] text-gray-400 font-bold uppercase tracking-tight">
                            <i class="fa-solid fa-calendar-day w-4"></i>
                            <?php echo date('M d, Y', strtotime($camp['created_at'])); ?>
                        </div>

                        <?php if (!empty($camp['link_url'])): ?>
                            <a href="<?php echo htmlspecialchars($camp['link_url']); ?>" target="_blank" 
                               class="flex items-center text-[10px] text-blue-500 font-bold hover:text-blue-700 truncate">
                                <i class="fa-solid fa-link w-4"></i>
                                <span class="truncate">Visit Link</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="text-center py-6">
                <p class="text-gray-400 text-xs italic">No campaigns found.</p>
            </div>
        <?php endif; ?>
    </div>
</div>
               

   

    <div id="allRequestsModal" class="fixed inset-0 z-[60] hidden overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-center justify-center min-h-screen px-4 py-6 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-black bg-opacity-60 transition-opacity" onclick="closeRequestsModal()"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
            <div class="modal-container inline-block align-bottom bg-white rounded-xl text-left shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-5xl sm:w-full border border-gray-200">
                <div class="bg-white px-6 pt-5 pb-4 sm:p-8">
                    <div class="flex justify-between items-center mb-6 border-b border-gray-100 pb-4">
                        <h3 class="text-2xl font-bold text-gray-900" id="modal-title">Correction Requests History</h3>
                        <button onclick="closeRequestsModal()" class="text-gray-400 hover:text-gray-600 transition">
                            <i class="fa-solid fa-xmark text-2xl"></i>
                        </button>
                    </div>
                    <div class="modal-body overflow-y-auto max-h-[65vh] pr-2">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50 sticky top-0 z-10">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-widest">Resident</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-widest">Proposed Change</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-widest">Status</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-widest">Date</th>
                                    <th class="px-6 py-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-widest">Contact</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-100">
                                <?php foreach ($allRequests as $req): ?>
                                <tr class="hover:bg-gray-50 transition">
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900">
                                        <?php echo htmlspecialchars($req['first_name'] . ' ' . $req['last_name']); ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                                        <span class="text-emerald-700 font-semibold"><?php echo $req['requested_kwh']; ?> kWh</span>
                                        <span class="mx-1">•</span>
                                        <span class="text-gray-500">₱<?php echo number_format($req['requested_bill_amount'], 2); ?></span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="px-3 py-1 text-xs font-bold rounded-full <?php 
                                            echo ($req['status'] === 'approved') ? 'bg-emerald-100 text-emerald-800' : (($req['status'] === 'rejected') ? 'bg-red-100 text-red-800' : 'bg-yellow-100 text-yellow-800'); ?>">
                                            <?php echo strtoupper($req['status']); ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <?php echo date('M d, Y', strtotime($req['requested_at'])); ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600 font-mono">
                                        <?php echo $req['cellphone_number']; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="bg-gray-50 px-6 py-4 sm:flex sm:flex-row-reverse rounded-b-xl border-t border-gray-100">
                    <button type="button" onclick="closeRequestsModal()" class="w-full sm:w-auto px-6 py-2 bg-white border border-gray-300 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-100 transition shadow-sm">
                        Close History
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php include('ai.php'); ?>
    
    <script>
        // FUNCTION FOR LIVE CLOCK (Philippines Timezone)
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

        function openRequestsModal() {
            const modal = document.getElementById('allRequestsModal');
            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }

        function closeRequestsModal() {
            const modal = document.getElementById('allRequestsModal');
            modal.classList.add('hidden');
            document.body.style.overflow = 'auto';
        }

        function openResidentsModal() {
            const modal = document.getElementById('allResidentsModal');
            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }

        function closeResidentsModal() {
            const modal = document.getElementById('allResidentsModal');
            modal.classList.add('hidden');
            document.body.style.overflow = 'auto';
        }

        document.addEventListener('DOMContentLoaded', () => {
            const ctx = document.getElementById('areaDistributionChart');
            if (ctx) {
                const areaLabels = <?php echo $jsonAreaLabels; ?>;
                const areaCounts = <?php echo $jsonAreaCounts; ?>;
                const colors = ['#10b981', '#3b82f6', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4'];
                
                new Chart(ctx, {
                    type: 'doughnut', 
                    data: {
                        labels: areaLabels,
                        datasets: [{
                            data: areaCounts,
                            backgroundColor: areaLabels.map((_, i) => colors[i % colors.length]),
                            borderWidth: 2,
                            borderColor: '#ffffff'
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { position: 'bottom', labels: { boxWidth: 12, padding: 15 } }
                        }
                    }
                });
            }

            const sidebar = document.getElementById('user-sidebar'); 
            const toggleBtn = document.getElementById('sidebar-toggle');
            const overlay = document.getElementById('sidebar-overlay');

            if (toggleBtn) {
                toggleBtn.addEventListener('click', () => {
                    sidebar.classList.toggle('-translate-x-full');
                    overlay.classList.toggle('hidden');
                });
            }
            if (overlay) {
                overlay.addEventListener('click', () => {
                    sidebar.classList.add('-translate-x-full');
                    overlay.classList.add('hidden');
                });
            }
        });
        function openCorrectionChoiceModal() {
    document.getElementById('correctionChoiceModal').classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeCorrectionChoiceModal() {
    document.getElementById('correctionChoiceModal').classList.add('hidden');
    document.body.style.overflow = 'auto';
}
    </script>
    <div id="correctionChoiceModal" class="fixed inset-0 z-[70] hidden overflow-y-auto">
    <div class="flex items-center justify-center min-h-screen px-4">
        <div class="fixed inset-0 bg-black/60 transition-opacity" onclick="closeCorrectionChoiceModal()"></div>
        <div class="relative bg-white rounded-2xl max-w-sm w-full p-6 shadow-2xl border border-gray-200">
            <h3 class="text-xl font-bold text-gray-900 mb-4 text-left">Select for Correction</h3>
            <div class="space-y-3">
                <a href="admin-electricity-overview.php" class="block w-full p-4 rounded-xl border border-gray-100 hover:bg-emerald-50 hover:border-emerald-500 transition-all">
                    <div class="font-bold text-emerald-700"><i class="fa-solid fa-bolt mr-2"></i>Electricity Correction</div>
                    <div class="text-xs text-gray-500">Manage kWh and billing corrections</div>
                </a>
                <a href="admin-profile.php" class="block w-full p-4 rounded-xl border border-gray-100 hover:bg-blue-50 hover:border-blue-500 transition-all">
                    <div class="font-bold text-blue-700"><i class="fa-solid fa-user-gear mr-2"></i>Profile Corrections</div>
                    <div class="text-xs text-gray-500">Manage resident information updates</div>
                </a>
            </div>
            <button onclick="closeCorrectionChoiceModal()" class="mt-4 w-full text-sm text-gray-400 hover:text-gray-600">Close</button>
        </div>
    </div>
</div>
</body>
</html> 