<?php
session_start();
include 'db.php';

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Get Admin Info for Header
$admin_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT first_name FROM users WHERE user_id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$admin_data = $stmt->get_result()->fetch_assoc();
$user_first_name = $admin_data['first_name'] ?? 'Admin';
$stmt->close();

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

/** * Logic:
 * 1. Fetching full profile from `users` table.
 * 2. Challenges: +1 only if Approved AND ranking is 1-10.
 * 3. Total Score: Sum of counts (1 point each).
 */
$query = "SELECT 
            u.*, 
            (SELECT COUNT(*) FROM user_electricity_readings WHERE user_id = u.user_id $reading_date_cond) as total_readings,
            
            (SELECT COUNT(*) FROM challenge_submissions 
             WHERE user_id = u.user_id 
             AND status = 'Approved' 
             AND ranking BETWEEN 1 AND 10 
             $date_condition) as approved_challenges,
            
            (SELECT COUNT(DISTINCT youtube_id, DATE(created_at)) 
             FROM live_sessions 
             WHERE viewer_list LIKE CONCAT('%', u.first_name, ' ', u.last_name, '%') $date_condition) as live_join_count,
            
            (
                (SELECT COUNT(*) FROM user_electricity_readings WHERE user_id = u.user_id $reading_date_cond) +
                (SELECT COUNT(*) FROM challenge_submissions 
                  WHERE user_id = u.user_id 
                  AND status = 'Approved' 
                  AND ranking BETWEEN 1 AND 10 
                  $date_condition) +
                (SELECT COUNT(DISTINCT youtube_id, DATE(created_at)) 
                  FROM live_sessions 
                  WHERE viewer_list LIKE CONCAT('%', u.first_name, ' ', u.last_name, '%') $date_condition)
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
    <title>Admin - Recognition Board</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: { 'lgu-headline': '#00473e', 'lgu-accent': '#faae2b' }
                }
            }
        }
    </script>
</head>
<body class="bg-gray-100 font-sans">

    <?php include('admin-sidebar.php'); ?>

    <div class="lg:ml-72 pt-20 p-4 md:pt-8 md:p-8">

    <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
                <div class="flex items-center px-5 py-4">
                    <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                        <i class="fa-solid fa-bars-staggered text-xl"></i>
                    </button>

                    <div class="space-y-1"> 
                        <h1 class="text-sm font-bold text-white tracking-tight">
                            Resident<span class="text-lgu-accent">Leaderboard</span>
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
                                Admin Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Resident <span class="text-[#faae2b]">Leaderboard</span>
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
        
        <section class="mb-6 mt-10 md:mt-8">
            <div class="bg-emerald-500 rounded-2xl p-4 text-white shadow-lg border border-white/10">
                <div class="flex justify-center items-center">
                    <div class="flex bg-black/20 p-1.5 rounded-xl border border-white/10 backdrop-blur-sm w-full md:w-auto">
                        <a href="?filter=all" class="flex-1 md:flex-none text-center px-6 py-2 rounded-lg text-xs font-bold transition <?php echo $filter == 'all' ? 'bg-[#faae2b] text-black shadow-md' : 'text-gray-300 hover:text-white'; ?>">
                            ALL
                        </a>
                        <a href="?filter=month" class="flex-1 md:flex-none text-center px-6 py-2 rounded-lg text-xs font-bold transition <?php echo $filter == 'month' ? 'bg-[#faae2b] text-black shadow-md' : 'text-gray-300 hover:text-white'; ?>">
                            MONTH
                        </a>
                        <a href="?filter=week" class="flex-1 md:flex-none text-center px-6 py-2 rounded-lg text-xs font-bold transition <?php echo $filter == 'week' ? 'bg-[#faae2b] text-black shadow-md' : 'text-gray-300 hover:text-white'; ?>">
                            WEEK
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <div class="bg-white rounded-xl shadow-sm border border-emerald-900 overflow-hidden">
            <div class="p-5 border-b border-gray-100 flex justify-between items-center">
                <h3 class="font-bold text-gray-800">Top Engaged Residents</h3>
                <i class="fa-solid fa-medal text-lgu-accent"></i>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-4 text-[10px] font-bold text-gray-400 uppercase tracking-wider text-center">Rank</th>
                            <th class="px-6 py-4 text-[10px] font-bold text-gray-400 uppercase tracking-wider">Resident Profile</th>
                            <th class="px-6 py-4 text-[10px] font-bold text-gray-400 uppercase tracking-wider text-center">Compliance</th>
                            <th class="px-6 py-4 text-[10px] font-bold text-gray-400 uppercase tracking-wider text-center">Challenge Wins</th>
                            <th class="px-6 py-4 text-[10px] font-bold text-gray-400 uppercase tracking-wider text-center">Live Joins</th>
                            <th class="px-6 py-4 text-[10px] font-bold text-gray-400 uppercase tracking-wider text-center">Total Score</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php 
                        $rank = 1;
                        while($row = mysqli_fetch_assoc($result)): 
                            $fullName = htmlspecialchars($row['first_name'] . ' ' . $row['last_name'] . ($row['suffix'] ? ' ' . $row['suffix'] : ''));
                            
                            // PATH FIX: Use a relative web path instead of C:/ path
                            $imagePath = 'uploads/' . ($row['profile_picture_attachment'] ?: 'noprofile.jpg');
                        ?>
                        <tr class="hover:bg-gray-50 transition-colors group">
                            <td class="px-6 py-4 text-center">
                                <?php if($rank == 1): ?>
                                    <span class="text-xl">🥇</span>
                                <?php elseif($rank == 2): ?>
                                    <span class="text-xl">🥈</span>
                                <?php elseif($rank == 3): ?>
                                    <span class="text-xl">🥉</span>
                                <?php elseif($rank <= 10): ?>
                                    <i class="fa-solid fa-ribbon text-blue-500 text-lg"></i>
                                <?php else: ?>
                                    <span class="text-sm font-bold text-gray-300"><?php echo $rank; ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="relative">
                                        <img src="<?php echo $imagePath; ?>" 
                                             alt="Profile"
                                             class="w-12 h-12 rounded-full object-cover border-2 border-white shadow-md ring-1 ring-gray-100"
                                             onerror="this.src='uploads/default.png'">
                                        <?php if($row['is_verified']): ?>
                                            <div class="absolute -bottom-1 -right-1 bg-blue-500 text-white text-[8px] p-0.5 rounded-full ring-2 ring-white">
                                                <i class="fa-solid fa-check"></i>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <div class="text-sm font-bold text-gray-900"><?php echo $fullName; ?></div>
                                        <div class="text-[9px] text-gray-500 font-bold uppercase tracking-tight">
                                            <i class="fa-solid fa-location-dot mr-1"></i><?php echo htmlspecialchars($row['area']); ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <div class="text-sm font-bold text-blue-600"><?php echo $row['total_readings']; ?></div>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <div class="text-sm font-bold text-emerald-600"><?php echo $row['approved_challenges']; ?></div>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <div class="text-sm font-bold text-purple-600"><?php echo $row['live_join_count']; ?></div>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <div class="inline-block min-w-[40px] px-3 py-1 bg-[#00473e] text-white rounded-lg font-black text-sm shadow-sm">
                                    <?php echo $row['engagement_score']; ?>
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