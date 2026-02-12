<?php
include 'db.php';
session_start();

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

$success_msg = "";
// Detect current date for defaults
$current_month = isset($_GET['f_month']) ? $_GET['f_month'] : date('m');
$current_year = isset($_GET['f_year']) ? $_GET['f_year'] : date('Y');
$f_area = isset($_GET['f_area']) ? $_GET['f_area'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// --- 1. CSV EXPORT LOGIC ---
if (isset($_GET['export'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="Census_Report_'.$current_month.'_'.$current_year.'.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Date', 'Resident', 'Area', 'kWh', 'Staff']);

    $sql = "SELECT r.*, res.first_name as rfn, res.last_name as rln, res.area as ra, stf.first_name as sfn, stf.last_name as sln 
            FROM user_electricity_readings r 
            JOIN users res ON r.user_id = res.user_id 
            JOIN users stf ON r.recorded_by_staff_id = stf.user_id 
            WHERE r.is_census = 1 AND MONTH(r.reading_date) = '$current_month' AND YEAR(r.reading_date) = '$current_year'";
    if($f_area) $sql .= " AND res.area = '$f_area'";
    
    $res = $conn->query($sql);
    while($row = $res->fetch_assoc()) {
        fputcsv($output, [$row['reading_date'], $row['rfn'].' '.$row['rln'], $row['ra'], $row['meter_reading'], $row['sfn'].' '.$row['sln']]);
    }
    fclose($output); exit();
}

// --- 2. STAFF ASSIGNMENT ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['assign_staff'])) {
    $sid = $_POST['staff_id'];
    $area = $_POST['assigned_area'];
    $stmt = $conn->prepare("UPDATE users SET area = ? WHERE user_id = ? AND user_role = 'staff'");
    $stmt->bind_param("si", $area, $sid);
    $stmt->execute();
}
if (isset($_POST['deactivate_user'])) {
    $uid = $_POST['target_user_id'];
    $stmt = $conn->prepare("UPDATE users SET status = 'deactivated' WHERE user_id = ?");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
}

if (isset($_POST['deactivate_all_flagged'])) {
    // I-deactivate lahat ng may flag sa readings para sa buwang ito
    $sql_deact_all = "UPDATE users SET status = 'deactivated' 
                      WHERE user_id IN (
                          SELECT user_id FROM user_electricity_readings 
                          WHERE notes_etc LIKE '%[FLAG: NOT IN AREA]%' 
                          AND MONTH(reading_date) = '$current_month' 
                          AND YEAR(reading_date) = '$current_year'
                      )";
    $conn->query($sql_deact_all);
}
// --- 3. ANALYTICS & INACTIVE COUNTS ---
$analytics = [];
$inactive_data = [];
for ($i = 1; $i <= 6; $i++) {
    $a_name = "AREA " . $i;
    $total = $conn->query("SELECT COUNT(*) as c FROM users WHERE area = '$a_name' AND user_role = 'resident' AND status = 'approved'")->fetch_assoc()['c'];
    $done = $conn->query("SELECT COUNT(DISTINCT user_id) as c FROM user_electricity_readings WHERE user_id IN (SELECT user_id FROM users WHERE area = '$a_name') AND MONTH(reading_date) = '$current_month' AND YEAR(reading_date) = '$current_year'")->fetch_assoc()['c'];
    
    $stf_res = $conn->query("SELECT first_name, last_name FROM users WHERE area = '$a_name' AND user_role = 'staff'");
    $team = [];
    while($s = $stf_res->fetch_assoc()){ $team[] = $s['first_name'] . ' ' . substr($s['last_name'], 0, 1) . '.'; }

    $analytics[$i] = [
        'total' => $total, 'done' => $done, 'pct' => ($total > 0) ? round(($done/$total)*100) : 0, 'team' => $team, 'pending' => $total - $done
    ];

    $pending_res = $conn->query("SELECT first_name, last_name, house_number, street FROM users WHERE area = '$a_name' AND user_role = 'resident' AND status = 'approved' AND user_id NOT IN (SELECT user_id FROM user_electricity_readings WHERE MONTH(reading_date) = '$current_month' AND YEAR(reading_date) = '$current_year')");
    $list = [];
    while($p = $pending_res->fetch_assoc()){ $list[] = $p; }
    $inactive_data[$i] = $list;
}

// --- 4. LOG QUERY ---
$sql = "SELECT r.*, res.first_name as res_fn, res.last_name as res_ln, res.area as res_area, stf.first_name as stf_fn, stf.last_name as stf_ln 
        FROM user_electricity_readings r 
        JOIN users res ON r.user_id = res.user_id 
        JOIN users stf ON r.recorded_by_staff_id = stf.user_id 
        WHERE r.is_census = 1 AND MONTH(r.reading_date) = '$current_month' AND YEAR(r.reading_date) = '$current_year'";
if ($f_area) $sql .= " AND res.area = '$f_area'";
if ($search) $sql .= " AND (res.first_name LIKE '%$search%' OR res.last_name LIKE '%$search%')";
$sql .= " ORDER BY r.reading_date DESC";
$activities = $conn->query($sql);

// --- 5. FETCH DEACTIVATED RESIDENTS (Marked as Not in Area this month) ---
$deactivated_sql = "SELECT r.*, res.first_name, res.last_name, res.area, res.house_number, res.street 
                    FROM user_electricity_readings r
                    JOIN users res ON r.user_id = res.user_id
                    WHERE r.notes_etc LIKE '%[FLAG: NOT IN AREA]%' 
                    AND MONTH(r.reading_date) = '$current_month' 
                    AND YEAR(r.reading_date) = '$current_year'";
$deactivated_list = $conn->query($deactivated_sql);
// --- DEFINE BASE SQL PARA SA PAGINATION ---
// --- UPDATED BASE SQL ---
$base_sql = "SELECT r.*, 
             res.first_name as res_fn, res.last_name as res_ln, res.area as res_area,
             stf.first_name as stf_fn, stf.last_name as stf_ln 
             FROM user_electricity_readings r 
             JOIN users res ON r.user_id = res.user_id 
             JOIN users stf ON r.recorded_by_staff_id = stf.user_id 
             WHERE r.is_census = 1 
             AND MONTH(r.reading_date) = '$current_month' 
             AND YEAR(r.reading_date) = '$current_year'";

if(!empty($search)) { 
    $base_sql .= " AND (res.first_name LIKE '%$search%' OR res.last_name LIKE '%$search%')"; 
}
// --- Dynamic Year and Month Logic ---
// Fetch all unique months and years that have data
$date_query = $conn->query("SELECT DISTINCT MONTH(reading_date) as m, YEAR(reading_date) as y FROM user_electricity_readings WHERE is_census = 1 ORDER BY y DESC, m DESC");

$available_dates = [];
while($date_row = $date_query->fetch_assoc()){
    $available_dates[$date_row['y']][] = $date_row['m'];
}

// Ensure current selection is valid if dates exist
$years_available = array_keys($available_dates);
if (!empty($years_available) && !in_array($current_year, $years_available)) {
    $current_year = $years_available[0];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin - Census Intelligence</title>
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
        .modal { transition: opacity 0.25s ease; }
        body.modal-active { overflow: hidden !important; }
        /* Custom scrollbar for better aesthetics */
        .custom-scrollbar::-webkit-scrollbar { width: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
        /* Glassmorphism subtle effect */
        .glass-card { background: rgba(255, 255, 255, 0.8); backdrop-filter: blur(10px); }
    </style>
</head>
<body class="lg:ml-72 pt-20 p-4 md:pt-8 md:p-8">
    <?php include('admin-sidebar.php'); ?>

    <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
            <div class="flex items-center px-5 py-4">
                <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                    <i class="fa-solid fa-bars-staggered text-xl"></i>
                </button>

                <div class="space-y-1"> 
                    <h1 class="text-md font-bold text-white tracking-tight">
                        Census<span class="text-lgu-accent">Intelligence</span>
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
                                Census <span class="text-[#faae2b]">Intelligence</span>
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

            <div class="mt-6 mb-4 flex justify-start">
                <a href="?export=1&f_area=<?php echo $f_area; ?>&f_month=<?php echo $current_month; ?>&f_year=<?php echo $current_year; ?>" 
                class="inline-flex items-center gap-2 bg-lgu-button text-lgu-button-text px-3 py-1.5 rounded-lg font-black shadow-sm hover:bg-yellow-400 transition-all duration-300 border border-yellow-600/10">
                    
                    <div class="bg-black/10 p-1 rounded-md">
                        <i class="fa-solid fa-file-export text-[10px]"></i> 
                    </div>

                    <span class="tracking-widest text-[9px] uppercase">Export Report</span>
                </a>
            </div>
            

    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-6 mb-10">
        <?php foreach($analytics as $num => $data): ?>
        <div class="bg-white p-6 rounded-[2.5rem] shadow-sm border border-emerald-900 hover:shadow-md transition-shadow relative overflow-hidden group">
            <div class="absolute top-0 right-0 p-3 opacity-10 group-hover:scale-125 transition-transform">
                <i class="fa-solid fa-location-dot text-4xl"></i>
            </div>
            <h3 class="font-black text-slate-400 text-[10px] uppercase tracking-tighter mb-1">Area <?php echo $num; ?></h3>
            <div class="flex items-baseline gap-1 mb-3">
                <span class="text-2xl font-black text-slate-800"><?php echo $data['pct']; ?></span>
                <span class="text-xs font-bold text-slate-400">%</span>
            </div>
            <div class="w-full bg-slate-100 h-2 rounded-full overflow-hidden mb-4">
                <div class="bg-emerald-500 h-full rounded-full transition-all duration-1000" style="width: <?php echo $data['pct']; ?>%"></div>
            </div>
            <div class="space-y-1">
                <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Assignee</p>
                <p class="text-[10px] font-bold text-slate-600 truncate"><?php echo !empty($data['team']) ? implode(', ', $data['team']) : 'Unassigned'; ?></p>
            </div>
            <div class="mt-4 pt-4 border-t border-slate-50 flex justify-between items-center">
                <span class="text-[10px] font-black text-emerald-600"><?php echo $data['done']; ?> <i class="fa-solid fa-check"></i></span>
                <span class="text-[10px] font-black text-rose-400"><?php echo $data['pending']; ?> <i class="fa-solid fa-clock"></i></span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="bg-white/70 backdrop-blur-md p-4 rounded-[2rem] shadow-sm border border-emerald-900 mb-10">
        <form method="GET" class="grid grid-cols-1 md:grid-cols-5 gap-3">
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                <input type="text" name="search" value="<?php echo $search; ?>" placeholder="Search resident..." class="w-full bg-white border border-slate-200 pl-10 p-3.5 rounded-2xl font-bold text-xs outline-none focus:border-emerald-500 transition">
            </div>
            <select name="f_area" class="bg-white border border-slate-200 p-3.5 rounded-2xl font-bold text-xs outline-none focus:border-emerald-500 transition appearance-none">
                <option value="">All Areas</option>
                <?php for($i=1;$i<=6;$i++): $v="AREA ".$i; ?>
                    <option value="<?php echo $v; ?>" <?php echo ($f_area==$v)?'selected':''; ?>>Area <?php echo $i; ?></option>
                <?php endfor; ?>
            </select>
            <select name="f_month" class="bg-white border border-slate-200 p-3.5 rounded-2xl font-bold text-xs outline-none focus:border-emerald-500 transition appearance-none">
                <?php if(isset($available_dates[$current_year])):
                    foreach($available_dates[$current_year] as $m): ?>
                        <option value="<?php echo sprintf("%02d", $m); ?>" <?php echo ($current_month == sprintf("%02d", $m)) ? 'selected' : ''; ?>>
                            <?php echo date('F', mktime(0, 0, 0, $m, 1)); ?>
                        </option>
                    <?php endforeach; 
                endif; ?>
            </select>
            <select name="f_year" onchange="this.form.submit()" class="bg-white border border-slate-200 p-3.5 rounded-2xl font-bold text-xs outline-none focus:border-emerald-500 transition appearance-none">
                <?php foreach($years_available as $y): ?>
                    <option value="<?php echo $y; ?>" <?php echo ($current_year == $y) ? 'selected' : ''; ?>><?php echo $y; ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="bg-emerald-500 text-white font-black p-3.5 rounded-2xl hover:bg-emerald-700 transition-all shadow-lg shadow-emerald-200 hover:shadow-none uppercase text-[10px] tracking-widest">
                Update View
            </button>
        </form>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-10">
        <div class="lg:col-span-2 bg-white rounded-[3rem] shadow-sm border border-emerald-900 overflow-hidden flex flex-col">
            <div class="p-8 border-b border-slate-50 flex justify-between items-center">
                <h2 class="text-slate-800 font-black text-sm uppercase tracking-widest">Activity Logs</h2>
                <div class="flex items-center gap-2">
                    <span class="text-[10px] font-black text-slate-400 mr-2">SHOWING TOP 5</span>
                    <span class="bg-slate-100 text-slate-600 px-4 py-1.5 rounded-full text-[10px] font-black uppercase">
                        <?php $total_logs = $conn->query($base_sql)->num_rows; echo $total_logs; ?> Total
                    </span>
                </div>
            </div>

            <?php
            $limit = 5; $page = isset($_GET['p']) ? (int)$_GET['p'] : 1; if ($page < 1) $page = 1; $offset = ($page - 1) * $limit;
            $paginated_sql = $base_sql . " ORDER BY r.reading_date DESC LIMIT $limit OFFSET $offset";
            $paginated_activities = $conn->query($paginated_sql);
            $total_pages = ceil($total_logs / $limit);
            ?>

            <div class="flex-grow">
                <table class="w-full">
                    <thead class="bg-slate-50/50 text-slate-600 text-[10px] font-black uppercase tracking-[0.2em] border-b border-t border-emerald-900">
                        <tr>
                            <th class="px-8 py-5 text-left">Resident Details</th>
                            <th class="px-8 py-5 text-left">Location</th>
                            <th class="px-8 py-5 text-left">Staff Auditor</th> 
                            <th class="px-8 py-5 text-right">Timestamp</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        <?php if($paginated_activities && $paginated_activities->num_rows > 0): ?>
                            <?php while($row = $paginated_activities->fetch_assoc()): ?>
                            <tr class="group hover:bg-slate-50/80 transition-colors">
                                <td class="px-8 py-6">
                                    <p class="font-black text-slate-800 text-sm group-hover:text-emerald-600 transition-colors"><?php echo $row['res_fn'].' '.$row['res_ln']; ?></p>
                                    <p class="text-[10px] text-slate-400 font-bold uppercase">Resident ID: #<?php echo $row['user_id']; ?></p>
                                </td>
                                <td class="px-8 py-6">
                                    <span class="bg-white border border-slate-200 text-slate-600 px-3 py-1 rounded-lg text-[9px] font-black uppercase">
                                        <?php echo $row['res_area']; ?>
                                    </span>
                                </td>
                                <td class="px-8 py-6">
                                    <div class="flex items-center gap-2">
                                        <div class="w-6 h-6 rounded-full bg-emerald-100 flex items-center justify-center text-[10px] text-emerald-600 font-bold">
                                            <?php echo substr($row['stf_fn'], 0, 1); ?>
                                        </div>
                                        <p class="text-xs font-bold text-slate-600 italic">
                                            <?php echo $row['stf_fn'].' '.$row['stf_ln']; ?>
                                        </p>
                                    </div>
                                </td>
                                <td class="px-8 py-6 text-[11px] text-slate-500 text-right font-bold">
                                    <?php echo date('M d, Y', strtotime($row['reading_date'])); ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="4" class="p-20 text-center text-slate-300 font-black text-xs uppercase tracking-widest">No matching records</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if($total_pages > 1): ?>
            <div class="p-6 border-t border-slate-50 bg-slate-50/30 flex justify-between items-center">
                <p class="text-[10px] font-black text-slate-400 uppercase">Page <?php echo $page; ?> of <?php echo $total_pages; ?></p>
                <div class="flex gap-2">
                    <?php if($page > 1): ?>
                        <a href="?p=<?php echo $page-1; ?>&f_month=<?php echo $current_month; ?>&f_year=<?php echo $current_year; ?>&search=<?php echo $search; ?>" 
                           class="p-2 px-4 bg-white border border-slate-200 rounded-xl text-[10px] font-black text-slate-600 hover:bg-slate-100 transition shadow-sm">BACK</a>
                    <?php endif; ?>
                    <div class="flex gap-1">
                        <?php for($i=1; $i<=$total_pages; $i++): ?>
                            <a href="?p=<?php echo $i; ?>&f_month=<?php echo $current_month; ?>&f_year=<?php echo $current_year; ?>&search=<?php echo $search; ?>" 
                               class="w-8 h-8 flex items-center justify-center rounded-xl text-[10px] font-black transition <?php echo ($page == $i) ? 'bg-emerald-500 text-white shadow-lg shadow-emerald-200' : 'bg-white text-slate-400 border border-slate-200 hover:bg-slate-100'; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                    </div>
                    <?php if($page < $total_pages): ?>
                        <a href="?p=<?php echo $page+1; ?>&f_month=<?php echo $current_month; ?>&f_year=<?php echo $current_year; ?>&search=<?php echo $search; ?>" 
                           class="p-2 px-4 bg-white border border-slate-200 rounded-xl text-[10px] font-black text-slate-600 hover:bg-slate-100 transition shadow-sm">NEXT</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="flex flex-col gap-8">
            <div class="bg-white p-8 rounded-[3rem] shadow-sm border border-emerald-900">
                <div class="flex items-center gap-3 mb-8">
                    <div class="w-10 h-10 rounded-2xl bg-rose-50 flex items-center justify-center text-rose-500">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>
                    <div>
                        <h2 class="text-slate-800 text-sm font-black uppercase tracking-widest">Inactivity Audit</h2>
                        <p class="text-[10px] text-slate-400 font-bold uppercase">Missing Census By Area</p>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <?php for($i=1; $i<=6; $i++): $count = count($inactive_data[$i]); ?>
                    <button onclick="openInactiveModal(<?php echo $i; ?>)" class="p-5 bg-slate-50 rounded-[2rem] hover:bg-emerald-400 group transition-all duration-500 text-left border border-emerald-900 relative overflow-hidden">
                        <div class="relative z-10">
                            <p class="text-[9px] font-black text-slate-400 group-hover:text-white uppercase transition-colors">Area <?php echo $i; ?></p>
                            <p class="text-2xl font-black text-slate-800 group-hover:text-white transition-colors"><?php echo $count; ?></p>
                        </div>
                        <i class="fa-solid fa-chevron-right absolute right-5 top-1/2 -translate-y-1/2 text-slate-200 group-hover:text-white/20 group-hover:translate-x-1 transition-all"></i>
                    </button>
                    <?php endfor; ?>
                </div>
            </div>

            <div class="bg-rose-50 p-8 rounded-[3.5rem] border border-rose-900 relative overflow-hidden">
                <div class="absolute -top-10 -right-10 w-40 h-40 bg-white/10 rounded-full blur-3xl"></div>
                <div class="relative z-10">
                    <div class="flex justify-between items-center mb-8">
                        <h2 class="text-black text-sm font-black uppercase tracking-widest">Flagged List</h2>
                        <form method="POST" onsubmit="return confirm('Deactivate ALL flagged residents?');">
                            <button name="deactivate_all_flagged" class="text-[9px] bg-rose-400 text-bold px-4 py-2 rounded-xl font-black hover:bg-rose-600 hover:text-white transition-all uppercase tracking-widest">
                                Deactivate
                            </button>
                        </form>
                    </div>
                    
                    <div class="space-y-3 max-h-[420px] overflow-y-auto pr-2 custom-scrollbar">
                        <?php 
                        $deactivated_sql = "SELECT res.user_id as uid, res.first_name, res.last_name, res.status as u_status, res.area as u_area 
                                            FROM users res
                                            LEFT JOIN user_electricity_readings r ON r.user_id = res.user_id 
                                                AND MONTH(r.reading_date) = '$current_month' 
                                                AND YEAR(r.reading_date) = '$current_year'
                                            WHERE (r.notes_etc LIKE '%[FLAG: NOT IN AREA]%' OR res.status = 'deactivated')
                                            AND res.user_role = 'resident'
                                            GROUP BY res.user_id
                                            ORDER BY res.area ASC, res.last_name ASC";
                        $deactivated_list = $conn->query($deactivated_sql);

                        if($deactivated_list && $deactivated_list->num_rows > 0): 
                            $current_group = ""; 
                            while($d = $deactivated_list->fetch_assoc()): 
                                if ($current_group !== $d['u_area']): 
                                    $current_group = $d['u_area']; ?>
                                    <div class="pt-6 pb-2 mb-2 border-b border-white/20">
                                        <span class="text-[10px] font-black text-rose-100 uppercase tracking-widest">
                                            <?= $d['u_area'] ?: 'Unassigned' ?>
                                        </span>
                                    </div>
                                <?php endif; ?>

                            <div class="p-5 bg-white/10 backdrop-blur-md rounded-3xl flex justify-between items-center border border-white/10 <?= ($d['u_status'] === 'deactivated') ? 'opacity-50 grayscale' : '' ?>">
                                <div>
                                    <p class="font-black text-white text-[13px]"><?= $d['first_name'].' '.$d['last_name']; ?></p>
                                    <p class="text-[9px] font-bold uppercase text-rose-100/70">
                                        <?= $d['u_status'] ?>
                                    </p>
                                </div>
                                <?php if($d['u_status'] !== 'deactivated'): ?>
                                <form method="POST" onsubmit="return confirm('Deactivate this user?');">
                                    <input type="hidden" name="target_user_id" value="<?= $d['uid'] ?>">
                                    <button name="deactivate_user" class="w-10 h-10 bg-white text-rose-600 rounded-2xl hover:bg-slate-900 hover:text-white transition-all shadow-lg flex items-center justify-center">
                                        <i class="fa-solid fa-user-slash text-xs"></i>
                                    </button>
                                </form>
                                <?php else: ?>
                                    <span class="text-white/40"><i class="fa-solid fa-circle-check text-sm"></i></span>
                                <?php endif; ?>
                            </div>
                        <?php endwhile; else: ?>
                            <div class="text-center py-10">
                                <i class="fa-solid fa-shield-check text-white/20 text-4xl mb-3 block"></i>
                                <p class="text-[10px] font-black text-black uppercase tracking-widest">No flagged residents</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="bg-white p-10 rounded-[4rem] shadow-2xl border border-yellow-900 relative overflow-hidden">
        <div class="absolute top-0 right-0 w-64 h-64 bg-emerald-500/10 rounded-full blur-[100px]"></div>
        <div class="relative z-10">
            <div class="flex items-center gap-4 mb-10">
                <div class="w-12 h-12 rounded-2xl bg-yellow-500 flex items-center justify-center text-lgu-headline shadow-lg shadow-emerald-500/20">
                    <i class="fa-solid fa-users-gear text-xl"></i>
                </div>
                <div class="border-b pb-4">
                    <h2 class="text-lgu-headline text-lg font-bold tracking-tight">Staff Deployment Control</h2>
                    <p class="text-slate-700 text-xs font-bold uppercase tracking-widest">Field Personnel Area Assignment</p>
                </div>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php 
                $staff = $conn->query("SELECT user_id, first_name, last_name, area FROM users WHERE user_role='staff' ORDER BY first_name ASC");
                while($s = $staff->fetch_assoc()): ?>
                <div class="flex flex-col p-6 bg-white/5 border border-emerald-900 rounded-[2.5rem] hover:bg-white/10 transition-all group">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full bg-yellow-500 flex items-center justify-center font-black text-lgu-headline border border-white/5">
                                <?= substr($s['first_name'], 0, 1) ?>
                            </div>
                            <div>
                                <p class="text-black font-black text-sm"><?php echo $s['first_name'].' '.$s['last_name']; ?></p>
                                <p class="text-[9px] text-emerald-500 font-black uppercase tracking-tighter italic"><?php echo $s['area'] ?: 'Standby / Unassigned'; ?></p>
                            </div>
                        </div>
                    </div>
                    <form method="POST" class="flex gap-2">
                        <input type="hidden" name="staff_id" value="<?php echo $s['user_id']; ?>">
                        <select name="assigned_area" class="flex-grow bg-white text-black border border-emerald-900 rounded-xl text-[10px] font-black p-3 outline-none focus:border-emerald-500 transition-all appearance-none uppercase">
                            <option value="">Standby</option>
                            <?php for($i=1;$i<=6;$i++): $a="AREA ".$i; ?>
                                <option value="<?php echo $a; ?>" <?php echo ($s['area']==$a)?'selected':''; ?>>Area <?php echo $i; ?></option>
                            <?php endfor; ?>
                        </select>
                        <button name="assign_staff" class="bg-emerald-500 text-white w-12 rounded-xl text-xs font-black hover:bg-emerald-700 hover:text-white transition-all flex items-center justify-center shadow-lg shadow-emerald-500/10">
                            <i class="fa-solid fa-save"></i>
                        </button>
                    </form>
                </div>
                <?php endwhile; ?>
            </div>
        </div>
    </div>

    <div id="inactiveModal" class="fixed inset-0 z-[100] hidden overflow-y-auto">
        <div class="flex items-center justify-center min-h-screen px-4 py-6">
            <div class="fixed inset-0 backdrop-blur-md transition-opacity" onclick="closeInactiveModal()"></div>
            <div class="relative bg-white rounded-[3rem] shadow-2xl max-w-lg w-full max-h-[85vh] overflow-hidden border border-emerald-900 transform transition-all">
                <div class="p-10 border-b border-slate-500 flex justify-between items-center bg-slate-50/50">
                    <div>
                        <h3 class="text-2xl font-black text-slate-900 tracking-tight" id="modalAreaTitle">Inactive Residents</h3>
                        <p class="text-[10px] font-black text-rose-500 uppercase tracking-[0.2em] mt-1">Census Not Yet Recorded</p>
                    </div>
                    <button onclick="closeInactiveModal()" class="w-12 h-12 flex items-center justify-center rounded-2xl bg-slate-100 text-slate-400 hover:bg-rose-500 hover:text-white transition-all text-xl"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div id="modalContent" class="p-10 overflow-y-auto max-h-[55vh] space-y-4 custom-scrollbar"></div>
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

        const inactiveData = <?php echo json_encode($inactive_data); ?>;
        function openInactiveModal(areaNum) {
            const modal = document.getElementById('inactiveModal');
            const content = document.getElementById('modalContent');
            const title = document.getElementById('modalAreaTitle');
            title.innerText = `Area ${areaNum} Missing List`;
            content.innerHTML = '';
            const list = inactiveData[areaNum];
            if(list.length === 0) {
                content.innerHTML = `<p class="text-center py-10 font-black text-emerald-500">Area is 100% complete!</p>`;
            } else {
                list.forEach(res => {
                    content.innerHTML += `<div class="p-4 bg-slate-50 border border-slate-100 rounded-2xl">
                        <p class="font-black text-slate-800 text-sm">${res.first_name} ${res.last_name}</p>
                        <p class="text-[10px] text-slate-400 font-bold uppercase">${res.house_number} ${res.street}</p>
                    </div>`;
                });
            }
            modal.classList.remove('hidden');
            document.body.classList.add('modal-active');
        }
        function closeInactiveModal() {
            document.getElementById('inactiveModal').classList.add('hidden');
            document.body.classList.remove('modal-active');
        }
    </script>
</body>
</html>