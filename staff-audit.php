<?php
include 'db.php';
session_start();
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php'; 
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

// 1. SECURITY
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
    header("Location: login.php"); exit();
}

$staff_id = $_SESSION['user_id'];
$msg = isset($_GET['msg']) ? $_GET['msg'] : ""; 

// --- DYNAMIC FILTERS & SEARCH ---
$search = isset($_GET['search']) ? $_GET['search'] : '';
$f_month = isset($_GET['f_month']) ? $_GET['f_month'] : date('m');
$f_year = isset($_GET['f_year']) ? $_GET['f_year'] : date('Y');

// --- GET OPTIONS FOR FILTERS ---
$month_options = $conn->query("SELECT DISTINCT MONTH(reading_date) as m, MONTHNAME(reading_date) as mname FROM user_electricity_readings ORDER BY m ASC");
$year_options = $conn->query("SELECT DISTINCT YEAR(reading_date) as y FROM user_electricity_readings ORDER BY y DESC");

// 2. GET STAFF DATA
$stmt = $conn->prepare("SELECT area, first_name FROM users WHERE user_id = ?");
$stmt->bind_param("i", $staff_id);
$stmt->execute();
$staff_data = $stmt->get_result()->fetch_assoc();
$staff_area = $staff_data['area'];
$staff_name = $staff_data['first_name'];

// 3. HANDLE CENSUS SUBMISSION (Corrected Image Logic)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['save_census'])) {
    $rid = $_POST['resident_id']; // Captured first so images can use it
    $kwh = !empty($_POST['meter_reading']) ? $_POST['meter_reading'] : 0;
    $bill = !empty($_POST['bill_amount']) ? $_POST['bill_amount'] : 0;
    $date = $_POST['reading_date'];
    $notes = $_POST['notes'];
    
    $path1 = ""; 
    $path2 = ""; 
    $target_dir = "uploads/bills/";

    // Ensure directory exists
    if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);

    // Process Front Photo
    if (!empty($_FILES['bill_front']['name'])) {
        $ext1 = pathinfo($_FILES["bill_front"]["name"], PATHINFO_EXTENSION);
        $path1 = $target_dir . time() . "_front_" . $rid . "." . $ext1;
        move_uploaded_file($_FILES["bill_front"]["tmp_name"], $path1);
    }
    
    // Process Back Photo
    if (!empty($_FILES['bill_back']['name'])) {
        $ext2 = pathinfo($_FILES["bill_back"]["name"], PATHINFO_EXTENSION);
        $path2 = $target_dir . time() . "_back_" . $rid . "." . $ext2;
        move_uploaded_file($_FILES["bill_back"]["tmp_name"], $path2);
    }

    if($_POST['is_present'] == 'no') $notes = "[FLAG: NOT IN AREA] " . $notes; 

    // Insert with the paths included
    $ins = $conn->prepare("INSERT INTO user_electricity_readings (user_id, meter_reading, bill_amount, reading_date, bill_file_path_1, bill_file_path_2, is_census, recorded_by_staff_id, notes_etc) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)");
    $ins->bind_param("iddsssis", $rid, $kwh, $bill, $date, $path1, $path2, $staff_id, $notes);

    if($ins->execute()) { 
        // --- PHPMailer Notification ---
        $res_q = $conn->prepare("SELECT email, first_name FROM users WHERE user_id = ?");
        $res_q->bind_param("i", $rid); $res_q->execute();
        $resident = $res_q->get_result()->fetch_assoc();
        if ($resident && !empty($resident['email'])) {
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP(); $mail->Host = 'smtp.gmail.com'; $mail->SMTPAuth = true;
                $mail->Username = 'lgu1.infrastructureutilities@gmail.com'; $mail->Password = 'kpyv rwvp tmxw zvoq'; 
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; $mail->Port = 587;
                $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Community Action for Conservation');
                $mail->addAddress($resident['email'], $resident['first_name']);
                $mail->isHTML(true); $mail->Subject = 'Electricity Reading Receipt - ' . date('F Y', strtotime($date));
                $mail->Body = "<div style='font-family: sans-serif; max-width: 500px; border: 1px solid #eee; padding: 20px;'>
                        <h2 style='color: #059669;'>Monthly Reading Recorded</h2>
                        <p>Hello <strong>{$resident['first_name']}</strong>,</p>
                        <p>Your electricity reading has been recorded.</p>
                        <div style='background: #f8fafc; padding: 15px; border-radius: 10px; border-left: 4px solid #10b981;'>
                            <p><strong>Meter Reading:</strong> {$kwh} kWh</p>
                            <p><strong>Bill Amount:</strong> ₱" . number_format($bill, 2) . "</p>
                        </div>
                    </div>";
                $mail->send();
            } catch (Exception $e) { error_log("Mailer Error: " . $mail->ErrorInfo); }
        }
        header("Location: staff-audit.php?msg=Success!&f_month=$f_month&f_year=$f_year"); exit();
    }
}
// Logic for Export CSV and Analytics remains below...
// --- 5. UNIFIED ANALYTICS & RESIDENT LIST ---
$sql = "SELECT u.user_id, u.first_name, u.last_name, u.house_number, u.street,
               r.reading_id, r.meter_reading, r.bill_amount, r.reading_date, r.notes_etc,
               CASE WHEN r.reading_id IS NOT NULL THEN 1 ELSE 0 END as is_done
        FROM users u
        LEFT JOIN user_electricity_readings r ON u.user_id = r.user_id 
            AND MONTH(r.reading_date) = ? AND YEAR(r.reading_date) = ?
        WHERE u.user_role = 'resident' AND u.status = 'approved' AND u.area = ? 
        AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.street LIKE ?)";
$search_param = "%$search%";
$stmt = $conn->prepare($sql);
$stmt->bind_param("iissss", $f_month, $f_year, $staff_area, $search_param, $search_param, $search_param);
$stmt->execute();
$all_residents = $stmt->get_result();

$residents_data = [];
$done_count = 0;
while($row = $all_residents->fetch_assoc()) {
    if($row['is_done']) $done_count++;
    $residents_data[] = $row;
}
$total_count = count($residents_data);
$pending_count = $total_count - $done_count;
$progress_pct = ($total_count > 0) ? round(($done_count / $total_count) * 100) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Staff Duty - Census Tracking</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
    
    :root {
        --sidebar-bg: #003d33; /* Dark Slate Green */
        --main-bg: #f9fafb;
        --accent-emerald: #10b981;
    }

    body { 
        font-family: 'Plus Jakarta Sans', sans-serif; 
        background-color: var(--main-bg);
        color: #1f2937;
    }

    /* Sidebar Alignment */
    .sidebar-container {
        background-color: var(--sidebar-bg);
        width: 280px;
        height: 100vh;
        position: fixed;
        left: 0;
        top: 0;
    }

    /* Stats Card Style from Screenshot */
    .stat-card-premium {
        background: white;
        border: 1px solid #e5e7eb;
        border-radius: 1.25rem;
        padding: 1.5rem;
        position: relative;
        transition: all 0.2s ease;
    }

    .stat-label-tag {
        position: absolute;
        top: 1rem;
        right: 1rem;
        font-size: 0.65rem;
        font-weight: 800;
        text-transform: uppercase;
        padding: 0.25rem 0.5rem;
        border-radius: 0.375rem;
    }

    /* Table/List Container */
    .content-table-card {
        background: white;
        border: 1px solid #003d3320;
        border-radius: 1.5rem;
        overflow: hidden;
    }

    .resident-item {
        border-bottom: 1px solid #f3f4f6;
        padding: 1.25rem 1.5rem;
        transition: background 0.2s;
    }

    .resident-item:last-child { border-bottom: none; }
    .resident-item:hover { background-color: #f9fafb; }

    /* Action Buttons */
    .btn-view {
        background: #f3f4f6;
        color: #4b5563;
        padding: 0.5rem;
        border-radius: 0.75rem;
        transition: all 0.2s;
    }
    .btn-view:hover { background: #e5e7eb; color: #111827; }

    /* KEYFRAME ANIMATIONS */
    @keyframes modalEntry {
        0% { transform: scale(0.9) translateY(40px); opacity: 0; }
        100% { transform: scale(1) translateY(0); opacity: 1; }
    }
    
    @keyframes slideUp {
        0% { transform: translateY(20px); opacity: 0; }
        100% { transform: translateY(0); opacity: 1; }
    }

    .animate-modal-entry {
        animation: modalEntry 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
    }

    .animate-slide-up {
        animation: slideUp 0.6s ease-out forwards;
    }

    /* Custom Scrollbar */
    .custom-scrollbar::-webkit-scrollbar { width: 6px; }
    .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
    .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #cbd5e1; }

</style>
</head>
<body class="bg-gray-100 font-sans">
    <?php include('staff-sidebar.php'); ?>

<div class="lg:ml-72 pt-20 p-4 md:pt-8 md:p-8">

    <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
                <div class="flex items-center px-5 py-4">
                    <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                        <i class="fa-solid fa-bars-staggered text-xl"></i>
                    </button>

                    <div class="space-y-1"> 
                        <h1 class="text-sm font-bold text-white tracking-tight">
                            My<span class="text-lgu-accent">Profile</span>
                        </h1>
                        <p class="text-gray-300 text-s">
                            Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($staff_name); ?></span>!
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
                                Staff Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Census <span class="text-[#faae2b]">Intelligence</span>
                            </h2>
                            <p class="text-gray-300 text-s mt-0.5">
                                Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($staff_name); ?></span>!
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

    <div class="mt-8 md:mt-0 grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
        <div class="bg-white p-6 rounded-[2.5rem] shadow-sm border border-emerald-900 flex items-center gap-5">
            <div class="relative flex items-center justify-center">
                <svg class="w-16 h-16 transform -rotate-90">
                    <circle cx="32" cy="32" r="28" stroke="currentColor" stroke-width="6" fill="transparent" class="text-slate-100" />
                    <circle cx="32" cy="32" r="28" stroke="currentColor" stroke-width="6" fill="transparent" 
                            stroke-dasharray="175.9" stroke-dashoffset="<?php echo 175.9 - (175.9 * $progress_pct / 100); ?>" 
                            class="text-emerald-500" />
                </svg>
                <span class="absolute text-[10px] font-black"><?php echo $progress_pct; ?>%</span>
            </div>
            <div>
                <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Monthly Goal</p>
                <p class="text-xl font-black text-slate-800">Coverage</p>
            </div>
        </div>
        <div class="bg-emerald-50 p-6 rounded-[2.5rem] text-white border border-emerald-900">
            <p class="text-emerald-900 text-[10px] font-black uppercase tracking-widest">Completed</p>
            <p class="text-3xl font-black text-emerald-900"><?php echo $done_count; ?></p>
        </div>
        <div class="bg-rose-50 p-6 rounded-[2.5rem] text-white border border-rose-900">
            <p class="text-rose-900 text-[10px] font-black uppercase tracking-widest">Pending</p>
            <p class="text-3xl font-black text-rose-900"><?php echo $pending_count; ?></p>
        </div>
    </div>

    <?php if($msg): ?>
        <div class="bg-emerald-500 text-white p-4 rounded-2xl mb-8 font-black text-center shadow-md"><?php echo htmlspecialchars($msg); ?></div>
    <?php endif; ?>

    <div class="bg-white p-6 rounded-[2rem] border border-emerald-900 mb-6 shadow-sm">
        <form id="filterForm" method="GET" class="flex flex-wrap gap-4 items-end">
            <div class="flex-1 min-w-[250px]">
                <label class="text-[10px] font-black text-slate-400 uppercase ml-2">Live Search</label>
                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-slate-300 text-xs"></i>
                    <input type="text" name="search" id="searchInput" value="<?php echo htmlspecialchars($search); ?>" 
                           placeholder="Type to search name or street..." 
                           class="w-full bg-slate-50 border-none pl-10 p-3 rounded-xl font-bold focus:ring-2 ring-emerald-500/20">
                </div>
            </div>
            <div>
                <label class="text-[10px] font-black text-slate-400 uppercase ml-2">Month</label>
                <select name="f_month" onchange="this.form.submit()" class="w-full bg-slate-50 border-none p-3 rounded-xl font-bold">
                    <?php while($m = $month_options->fetch_assoc()): ?>
                        <option value="<?php echo $m['m']; ?>" <?php if($f_month == $m['m']) echo 'selected'; ?>><?php echo $m['mname']; ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div>
                <label class="text-[10px] font-black text-slate-400 uppercase ml-2">Year</label>
                <select name="f_year" onchange="this.form.submit()" class="w-full bg-slate-50 border-none p-3 rounded-xl font-bold">
                    <?php while($y = $year_options->fetch_assoc()): ?>
                        <option value="<?php echo $y['y']; ?>" <?php if($f_year == $y['y']) echo 'selected'; ?>><?php echo $y['y']; ?></option>
                    <?php endwhile; ?>
                </select>
            </div>
            <a href="?export_csv=1&f_month=<?php echo $f_month; ?>&f_year=<?php echo $f_year; ?>" 
               class="bg-emerald-600 text-white px-6 py-3 rounded-xl font-black flex items-center gap-2 hover:bg-emerald-700 transition">
                <i class="fa-solid fa-file-csv"></i> Export CSV
            </a>
        </form>
    </div>

    <div class="mb-12">
        <h2 class="text-slate-400 text-[10px] font-black uppercase tracking-widest mb-4 px-2">Resident Management</h2>
        <div class="grid gap-3">
            <?php if(empty($residents_data)): ?>
                <div class="p-8 text-center bg-white rounded-[2rem] border border-dashed border-slate-300 font-bold text-slate-400">No residents found in this area.</div>
            <?php else: ?>
                <?php foreach($residents_data as $r): ?>
                    <div class="bg-white p-4 rounded-[1.5rem] shadow-sm border border-emerald-900 flex justify-between items-center <?php echo $r['is_done'] ? 'opacity-70' : ''; ?>">
                        <div class="flex items-center gap-4 px-2">
                            <div class="w-10 h-10 <?php echo $r['is_done'] ? 'bg-emerald-50 text-emerald-500' : 'bg-slate-50 text-slate-400'; ?> rounded-xl flex items-center justify-center">
                                <i class="fa-solid <?php echo $r['is_done'] ? 'fa-check-double' : 'fa-user'; ?>"></i>
                            </div>
                            <div>
                                <p class="font-black text-slate-800 leading-tight"><?php echo $r['first_name'].' '.$r['last_name']; ?></p>
                                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-tight"><?php echo $r['house_number'].' '.$r['street']; ?></p>
                            </div>
                        </div>
                        <div class="flex items-center gap-6">
                            <?php if($r['is_done']): ?>
                                <div class="text-right">
                                    <p class="text-emerald-600 font-black text-sm"><?php echo number_format($r['meter_reading'], 1); ?> kWh</p>
                                    <p class="text-[9px] text-slate-400 font-bold uppercase">₱<?php echo number_format($r['bill_amount'], 2); ?></p>
                                </div>
                                <span class="bg-emerald-100 text-emerald-600 px-4 py-2 rounded-xl font-black text-[10px] uppercase">COMPLETED</span>
                            <?php else: ?>
                                <button onclick="openForm(<?php echo $r['user_id']; ?>, '<?php echo $r['first_name'].' '.$r['last_name']; ?>')" 
                                        class="bg-[#00473e] text-white px-6 py-2 rounded-xl font-black text-xs hover:bg-emerald-800 transition shadow-lg">RECORD</button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

    <div id="censusModal" class="fixed inset-0 bg-slate-950/40 backdrop-blur-md hidden flex items-center justify-center z-50 p-4 transition-all duration-500">
    
    <form method="POST" enctype="multipart/form-data" 
          class="bg-white w-full max-w-3xl rounded-[3rem] overflow-hidden shadow-[0_32px_64px_-15px_rgba(0,0,0,0.3)] border border-white transform transition-all duration-300 scale-95 opacity-0 animate-modal-entry">
        
        <div class="bg-gradient-to-r from-[#00473e] to-[#00695c] p-10 text-white relative overflow-hidden">
            <div class="absolute -top-24 -right-24 w-48 h-48 bg-emerald-400/20 rounded-full blur-3xl"></div>
            
            <div class="relative z-10 flex justify-between items-center">
                <div>
                    <p class="text-emerald-300 text-[10px] font-black uppercase tracking-[0.4em] mb-1">New Entry For</p>
                    <h2 id="residentName" class="text-3xl font-black italic tracking-tighter uppercase leading-none"></h2>
                </div>
                <button type="button" onclick="closeModal()" class="w-12 h-12 rounded-full bg-white/10 flex items-center justify-center hover:bg-rose-500 hover:rotate-90 transition-all duration-300 shadow-inner">
                    <i class="fa-solid fa-xmark text-xl"></i>
                </button>
            </div>
        </div>

        <div class="p-10 space-y-8 max-h-[75vh] overflow-y-auto custom-scrollbar bg-slate-50/30">
            <input type="hidden" name="resident_id" id="modal_res_id">
            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-10">
                <div class="space-y-6">
                    <div class="relative">
                        <label class="text-[10px] font-black text-slate-400 uppercase ml-2 tracking-widest mb-2 block">Resident Status</label>
                        <select name="is_present" id="presenceStatus" onchange="toggleCensusFields()" 
                                class="w-full bg-white border-2 border-slate-100 p-4 rounded-2xl font-black text-slate-700 focus:border-emerald-500 focus:ring-4 ring-emerald-500/10 transition-all outline-none appearance-none shadow-sm cursor-pointer">
                            <option value="yes">🟢 Resident in Place</option>
                            <option value="no">🔴 Not in Area Anymore</option>
                        </select>
                    </div>
                    
                    <div id="censusDataFields" class="grid grid-cols-2 gap-4 animate-slide-up">
                        <div class="group">
                            <label class="text-[10px] font-black text-slate-400 uppercase ml-2 tracking-widest mb-2 block">Reading (kWh)</label>
                            <div class="relative">
                                <input type="number" step="0.01" name="meter_reading" placeholder="0.00"
                                       class="w-full bg-white border-2 border-slate-100 p-4 pl-5 rounded-2xl font-black text-xl text-emerald-600 focus:border-emerald-500 transition-all outline-none shadow-sm">
                            </div>
                        </div>
                        <div>
                            <label class="text-[10px] font-black text-slate-400 uppercase ml-2 tracking-widest mb-2 block">Amount (₱)</label>
                            <input type="number" step="0.01" name="bill_amount" placeholder="0.00"
                                   class="w-full bg-white border-2 border-slate-100 p-4 rounded-2xl font-black text-xl text-slate-800 focus:border-emerald-500 transition-all outline-none shadow-sm">
                        </div>
                    </div>

                    <div class="space-y-2">
                        <label class="text-[10px] font-black text-slate-400 uppercase ml-2 tracking-widest block">Photo Evidence</label>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="relative group h-36 bg-white rounded-[2rem] border-2 border-dashed border-slate-200 hover:border-emerald-400 transition-all overflow-hidden flex flex-col items-center justify-center">
                                <input type="file" name="bill_front" accept="image/*" onchange="previewImage(this, 'preview_front')" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">
                                <img id="preview_front" src="#" class="hidden w-full h-full object-cover">
                                <div id="icon_front" class="flex flex-col items-center group-hover:scale-110 transition-transform">
                                    <i class="fa-solid fa-camera-retro text-slate-300 text-2xl mb-2"></i>
                                    <span class="text-[9px] font-black text-slate-400 uppercase">Front Page</span>
                                </div>
                            </div>
                            <div class="relative group h-36 bg-white rounded-[2rem] border-2 border-dashed border-slate-200 hover:border-emerald-400 transition-all overflow-hidden flex flex-col items-center justify-center">
                                <input type="file" name="bill_back" accept="image/*" onchange="previewImage(this, 'preview_back')" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">
                                <img id="preview_back" src="#" class="hidden w-full h-full object-cover">
                                <div id="icon_back" class="flex flex-col items-center group-hover:scale-110 transition-transform">
                                    <i class="fa-solid fa-camera-retro text-slate-300 text-2xl mb-2"></i>
                                    <span class="text-[9px] font-black text-slate-400 uppercase">Back Page</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col">
                    <label class="text-[10px] font-black text-slate-400 uppercase ml-2 tracking-widest mb-2 block">Internal Staff Notes</label>
                    <textarea name="notes" placeholder="Write any specific observations here..." 
                              class="w-full flex-grow bg-white border-2 border-slate-100 p-6 rounded-[2rem] font-medium text-slate-600 focus:border-emerald-500 transition-all outline-none shadow-sm min-h-[150px] lg:min-h-full"></textarea>
                </div>
            </div>

            <div class="pt-6 border-t border-slate-100 flex flex-col lg:flex-row items-center justify-between gap-6">
                <div class="flex items-center gap-4 bg-slate-100/50 p-2 pl-4 rounded-2xl">
                    <i class="fa-solid fa-calendar-day text-slate-400 text-xs"></i>
                    <input type="date" name="reading_date" value="<?php echo date('Y-m-d'); ?>" 
                           class="bg-transparent border-none font-black text-slate-600 outline-none text-xs">
                </div>
                
                <button type="submit" name="save_census" 
                        class="w-full lg:w-auto bg-[#00473e] hover:bg-black text-white font-black px-12 py-5 rounded-2xl shadow-2xl shadow-emerald-900/20 uppercase tracking-[0.2em] text-xs transition-all active:scale-95 group">
                    Submit Record <i class="fa-solid fa-arrow-right ml-2 group-hover:translate-x-2 transition-transform"></i>
                </button>
            </div>
        </div>
    </form>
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
    // 1. LIVE SEARCH LOGIC
    // Automatically submits the filter form after the user stops typing for 500ms
    const searchInput = document.getElementById('searchInput');
    let typingTimer;
    if (searchInput) {
        searchInput.addEventListener('input', () => {
            clearTimeout(typingTimer);
            typingTimer = setTimeout(() => {
                document.getElementById('filterForm').submit();
            }, 500);
        });
    }

    // 2. IMAGE PREVIEW LOGIC
    // Reads the file from the input and shows it in the <img> tag
    function previewImage(input, previewId) {
        const preview = document.getElementById(previewId);
        // Identify which icon to hide based on which preview is active
        const iconId = previewId === 'preview_front' ? 'icon_front' : 'icon_back';
        const icon = document.getElementById(iconId);

        if (input.files && input.files[0]) {
            const reader = new FileReader();

            reader.onload = function(e) {
                preview.src = e.target.result;
                preview.classList.remove('hidden'); // Show the image
                if (icon) icon.classList.add('hidden'); // Hide the camera icon
            }

            reader.readAsDataURL(input.files[0]);
        } else {
            preview.src = "#";
            preview.classList.add('hidden');
            if (icon) icon.classList.remove('hidden');
        }
    }

    // 3. OPEN MODAL & RESET LOGIC
    // Prepares the modal for a specific resident and clears old data
    function openForm(id, name) {
        // Set resident data
        document.getElementById('modal_res_id').value = id;
        document.getElementById('residentName').innerText = name;
        
        // RESET IMAGES: Prevents showing the previous resident's photos
        const previews = ['preview_front', 'preview_back'];
        const icons = ['icon_front', 'icon_back'];

        previews.forEach(pId => {
            const img = document.getElementById(pId);
            if (img) {
                img.src = "#";
                img.classList.add('hidden');
            }
        });

        icons.forEach(iId => {
            const icon = document.getElementById(iId);
            if (icon) icon.classList.remove('hidden');
        });

        // Show the modal
        document.getElementById('censusModal').classList.remove('hidden');
    }

    // 4. RESIDENT STATUS TOGGLE
    // Hides kWh and Amount fields if the resident is "Not in Area Anymore"
    function toggleCensusFields() {
        const status = document.getElementById('presenceStatus').value;
        const fields = document.getElementById('censusDataFields');
        if (fields) {
            fields.style.display = (status === 'no') ? 'none' : 'grid';
        }
    }

    // 5. MODAL CLOSE LOGIC
    function closeModal() {
        const modal = document.getElementById('censusModal');
        const modalForm = modal.querySelector('form');

        // 1. Palitan ang animation class ng Exit animation
        modalForm.classList.remove('animate-modal-entry');
        modalForm.classList.add('animate-modal-exit');

        // 2. Fade out ang background overlay
        modal.style.transition = "opacity 0.3s ease";
        modal.style.opacity = "0";

        // 3. Hintayin matapos ang animation bago tuluyang i-hidden
        setTimeout(() => {
            modal.classList.add('hidden');
            
            // I-reset ang mga styles para sa susunod na pag-open
            modal.style.opacity = "1"; 
            modalForm.classList.remove('animate-modal-exit');
            modalForm.classList.add('animate-modal-entry');
        }, 300); // Dapat match sa duration ng CSS (0.3s)
    }

    // Isara kapag click sa labas (overlay)
    window.onclick = function(event) {
        const modal = document.getElementById('censusModal');
        if (event.target == modal) {
            closeModal();
        }
    }
</script>
</body>
</html>