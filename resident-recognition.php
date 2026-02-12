<?php
session_start();
include 'db.php';

// Security Check: Ensure user is logged in
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'resident') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id']; // Default fallback name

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

$success_msg = "";
$error_msg = "";

// --- Handle Filters ---
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$date_condition = "";
$reading_date_cond = "";

if ($filter == 'month') {
    $date_condition = " AND created_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
    $reading_date_cond = " AND reading_date >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
} elseif ($filter == 'week') {
    $date_condition = " AND created_at >= DATE_SUB(NOW(), INTERVAL 1 WEEK)";
    $reading_date_cond = " AND reading_date >= DATE_SUB(NOW(), INTERVAL 1 WEEK)";
}

/** * Leaderboard Logic:
 * 1. Compliance: Count of electricity readings.
 * 2. Challenge Wins: Approved submissions ranked 1-10.
 * 3. Live Joins: Count of live sessions attended.
 */
$query = "SELECT 
            u.user_id, u.bar_code, u.area,
            (SELECT COUNT(*) FROM user_electricity_readings WHERE user_id = u.user_id $reading_date_cond) as total_readings,
            (SELECT COUNT(*) FROM challenge_submissions WHERE user_id = u.user_id AND status = 'Approved' AND ranking BETWEEN 1 AND 10 $date_condition) as approved_challenges,
            (SELECT COUNT(DISTINCT youtube_id, DATE(created_at)) FROM live_sessions WHERE viewer_list LIKE CONCAT('%', u.first_name, ' ', u.last_name, '%') $date_condition) as live_join_count,
            (
                (SELECT COUNT(*) FROM user_electricity_readings WHERE user_id = u.user_id $reading_date_cond) +
                (SELECT COUNT(*) FROM challenge_submissions WHERE user_id = u.user_id AND status = 'Approved' AND ranking BETWEEN 1 AND 10 $date_condition) +
                (SELECT COUNT(DISTINCT youtube_id, DATE(created_at)) FROM live_sessions WHERE viewer_list LIKE CONCAT('%', u.first_name, ' ', u.last_name, '%') $date_condition)
            ) AS engagement_score
        FROM users u
        WHERE u.user_role = 'resident' AND u.status = 'approved'
        ORDER BY engagement_score DESC 
        LIMIT 50";

$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recognition Board | Eco-Resident</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .my-rank-highlight {
            background-color: #ecfdf5 !important; /* Light Emerald */
            border-left: 4px solid #10b981;
        }
        .glass-header {
            background: linear-gradient(135deg, #00473e 0%, #002d27 100%);
        }
    </style>
</head>
<body class="text-slate-900">

    <?php include('resident-sidebar.php'); ?>

    <div class="lg:ml-72 p-4 md:p-8">

    <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
                <div class="flex items-center px-5 py-4">
                    <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                        <i class="fa-solid fa-bars-staggered text-xl"></i>
                    </button>

                    <div class="space-y-1"> 
                        <h1 class="text-sm font-bold text-white tracking-tight">
                            Recognition<span class="text-lgu-accent">Board</span>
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

            <section class="hidden md:block mb-6 pt-0 lg:mt-0">
                <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                        <div>
                            <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Resident Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Community <span class="text-[#faae2b]">Leaderboard</span>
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
        
        <div class="mt-24 md:mt-8 bg-white border border-emerald-900 rounded-[2rem] p-6 mb-8 shadow-sm">
            <div class="flex flex-col lg:flex-row justify-between items-center gap-6">
            <div class="flex items-center gap-5">
                <div class="hidden sm:flex w-14 h-14 bg-emerald-50 rounded-2xl items-center justify-center text-emerald-600">
                    <i class="fas fa-trophy text-2xl"></i>
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        <span class="text-[10px] font-black text-gray-400 uppercase tracking-[0.2em]">Recognition Board</span>
                    </div>
                    <h2 class="text-2xl font-black text-gray-800 tracking-tight">Track your <span class="text-emerald-500 font-extrabold">Participation</span></h2>
                </div>
            </div>  

                <div class="w-full lg:w-auto">
                    <div class="flex bg-gray-50 p-1.5 rounded-2xl border border-gray-100 items-center">
                        <a href="?filter=all" 
                        class="flex-1 lg:flex-none text-center px-6 py-2 rounded-xl text-[11px] font-black tracking-wider transition-all <?php echo $filter == 'all' ? 'bg-white text-emerald-600 shadow-sm border border-gray-100' : 'text-gray-400 hover:text-gray-600'; ?>">
                        ALL TIME
                        </a>
                        <a href="?filter=month" 
                        class="flex-1 lg:flex-none text-center px-6 py-2 rounded-xl text-[11px] font-black tracking-wider transition-all <?php echo $filter == 'month' ? 'bg-white text-emerald-600 shadow-sm border border-gray-100' : 'text-gray-400 hover:text-gray-600'; ?>">
                        MONTHLY
                        </a>
                        <a href="?filter=week" 
                        class="flex-1 lg:flex-none text-center px-6 py-2 rounded-xl text-[11px] font-black tracking-wider transition-all <?php echo $filter == 'week' ? 'bg-white text-emerald-600 shadow-sm border border-gray-100' : 'text-gray-400 hover:text-gray-600'; ?>">
                        WEEKLY
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-[2.5rem] shadow-sm border border-emerald-900 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="bg-slate-50/50">
                            <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest text-center">Rank</th>
                            <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest">Resident (ID)</th>
                            <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest text-center">Area</th>
                            <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest text-center">Points</th>
                            <th class="px-8 py-5 text-[10px] font-black text-slate-400 uppercase tracking-widest text-right">Engagement</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        <?php 
                        $rank = 1;
                        while($row = mysqli_fetch_assoc($result)): 
                            // Check if this row belongs to the logged-in user
                            $is_me = ($row['user_id'] == $user_id);
                        ?>
                        <tr class="transition-all <?php echo $is_me ? 'my-rank-highlight' : 'hover:bg-slate-50/50'; ?>">
                            <td class="px-8 py-6 text-center">
                                <?php if($rank == 1): ?>
                                    <span class="text-2xl">🥇</span>
                                <?php elseif($rank == 2): ?>
                                    <span class="text-2xl">🥈</span>
                                <?php elseif($rank == 3): ?>
                                    <span class="text-2xl">🥉</span>
                                <?php else: ?>
                                    <span class="text-sm font-bold <?php echo $is_me ? 'text-emerald-700' : 'text-slate-400'; ?>">#<?php echo $rank; ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="px-8 py-6">
                                <div class="flex items-center gap-4">
                                    <div class="w-10 h-10 rounded-xl bg-slate-100 flex items-center justify-center text-slate-400">
                                        <i class="fa-solid fa-barcode text-lg"></i>
                                    </div>
                                    <div>
                                        <div class="text-sm font-bold <?php echo $is_me ? 'text-emerald-800' : 'text-slate-700'; ?>">
                                            <?php echo htmlspecialchars($row['bar_code'] ?: 'ID-HIDDEN'); ?>
                                            <?php if($is_me): ?>
                                                <span class="ml-2 bg-emerald-600 text-white text-[9px] px-2 py-0.5 rounded-full uppercase tracking-tighter">You</span>
                                            <?php endif; ?>
                                        </div>
                                        <p class="text-[10px] text-slate-400 font-medium italic">Verified Resident</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-8 py-6 text-center">
                                <span class="text-xs font-bold text-slate-500 bg-slate-100 px-3 py-1 rounded-lg">
                                    <?php echo htmlspecialchars($row['area']); ?>
                                </span>
                            </td>
                            <td class="px-8 py-6 text-center">
                                <div class="text-sm font-black text-slate-800"><?php echo $row['engagement_score']; ?></div>
                            </td>
                            <td class="px-8 py-6 text-right">
                                <div class="flex justify-end gap-2">
                                    <div title="Compliance" class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center text-xs font-bold">
                                        <?php echo $row['total_readings']; ?>
                                    </div>
                                    <div title="Wins" class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center text-xs font-bold">
                                        <?php echo $row['approved_challenges']; ?>
                                    </div>
                                    <div title="Live" class="w-8 h-8 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center text-xs font-bold">
                                        <?php echo $row['live_join_count']; ?>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php $rank++; endwhile; ?>
                    </tbody>
                </table>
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
    </script>
</body>
</html>