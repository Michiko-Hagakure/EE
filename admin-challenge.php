<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php"); exit();
}

$admin_id = $_SESSION['user_id'];

// Move to Finalist Action
if (isset($_POST['make_finalist'])) {
    $sid = $_POST['submission_id'];
    $conn->query("UPDATE challenge_submissions SET judging_status = 'Finalist' WHERE submission_id = '$sid'");
    header("Location: admin-challenge.php?shortlisted=1");
    exit();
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

// --- 1. ACTION LOGIC: ADMIN POST NEW CHALLENGE ---
if(isset($_POST['admin_post_challenge'])) {
    $title = mysqli_real_escape_string($conn, $_POST['title']);
    $desc = mysqli_real_escape_string($conn, $_POST['description']);
    $start = $_POST['start_date'];
    $end = $_POST['end_date'];
    $area = $_POST['target_area'];
    $keyword = mysqli_real_escape_string($conn, $_POST['keyword']);
    $banner = "";
    if (!empty($_FILES['banner']['name'])) {
        $banner = time() . "_" . $_FILES['banner']['name'];
        move_uploaded_file($_FILES['banner']['tmp_name'], "uploads/challengeBanner/" . $banner);
    }
    $stmt = $conn->prepare("INSERT INTO challenges (title, description, start_date, end_date, target_area, keyword, banner_image, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, 'Published', ?)");
    $stmt->bind_param("sssssssi", $title, $desc, $start, $end, $area, $keyword, $banner, $admin_id);
    if($stmt->execute()) { header("Location: admin-challenge.php?posted=1"); exit(); }
}

// --- 2. ACTION LOGIC: UPDATE STATUS ---
if(isset($_POST['update_status'])) {
    $cid = $_POST['challenge_id'];
    $new_status = $_POST['update_status'];
    $conn->query("UPDATE challenges SET status = '$new_status' WHERE challenge_id = '$cid'");
    header("Location: admin-challenge.php?status_updated=1"); exit();
}

// --- 3. EXPORT LOGIC ---
if (isset($_GET['export_action'])) {
    $exp_area = $_GET['exp_area']; $exp_year = $_GET['exp_year']; $exp_month = $_GET['exp_month'];
    $ex_where = ["cs.status = 'Approved'"];
    if ($exp_area !== 'ALL') $ex_where[] = "u.area = '$exp_area'";
    if ($exp_year !== 'ALL') $ex_where[] = "YEAR(cs.submitted_at) = '$exp_year'";
    if ($exp_month !== 'ALL') $ex_where[] = "MONTH(cs.submitted_at) = '$exp_month'";
    $ex_sql = implode(" AND ", $ex_where);
    $query = $conn->query("SELECT u.first_name, u.last_name, u.area, c.title as activity, cs.submitted_at FROM challenge_submissions cs JOIN users u ON cs.user_id = u.user_id JOIN challenges c ON cs.challenge_id = c.challenge_id WHERE $ex_sql");
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="Report_'.date('Y-m-d').'.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Resident Name', 'Area', 'Activity', 'Date Approved']);
    while ($row = $query->fetch_assoc()) fputcsv($output, $row);
    fclose($output); exit;
}

// --- 4. DATA FETCHING ---
$staff_list = $conn->query("SELECT u.first_name, u.last_name, u.area, (SELECT COUNT(*) FROM challenges WHERE created_by = u.user_id AND status = 'Published') as active_count FROM users u WHERE u.user_role = 'staff'");
$pending = $conn->query("SELECT c.*, u.first_name, u.last_name FROM challenges c JOIN users u ON c.created_by = u.user_id WHERE c.status = 'Pending' ORDER BY c.created_at DESC");
$master_participation = $conn->query("SELECT cs.*, u.first_name, u.last_name, u.area, c.title as challenge_name FROM challenge_submissions cs JOIN users u ON cs.user_id = u.user_id JOIN challenges c ON cs.challenge_id = c.challenge_id WHERE cs.status = 'Approved' ORDER BY cs.submitted_at DESC LIMIT 50");
$f_area = $_GET['f_area'] ?? 'ALL';
$history_where = ($f_area !== 'ALL') ? "WHERE target_area = '$f_area'" : "";
$history = $conn->query("SELECT * FROM challenges $history_where ORDER BY created_at DESC LIMIT 20");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin - Command Center</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        tailwind.config = {
            theme: { extend: { colors: { 'lgu-headline': '#064e3b', 'lgu-accent': '#fbbf24' } } }
        }
    </script>
    <style>
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #064e3b; border-radius: 10px; }
        .glass-card { background: rgba(255, 255, 255, 0.9); backdrop-filter: blur(10px); border: 1px solid rgba(255, 255, 255, 0.2); }
        video { object-fit: cover; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 font-sans min-h-screen flex overflow-x-hidden">

    <?php include('admin-sidebar.php'); ?>
    
    <main class="flex-1 lg:ml-72 p-4 lg:p-6 lg:pt-2 space-y-6 mt-[90px] lg:mt-0">
        
        <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
            <div class="flex items-center px-5 py-4">
                <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                    <i class="fa-solid fa-bars-staggered text-xl"></i>
                </button>

                <div class="space-y-1"> 
                    <h1 class="text-sm font-bold text-white tracking-tight">
                        Challenge<span class="text-lgu-accent">Management</span>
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

        <section class="hidden md:block mb-2 lg:-mt-8">
                <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                        <div>
                            <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Admin Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Challenge <span class="text-[#faae2b]">& Activity</span> Monitoring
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

        <div class="grid grid-cols-12 gap-8">
            
            <div class="col-span-12 xl:col-span-8 space-y-10">
                
                <section class="bg-white p-5 lg:p-6 rounded-[2rem] lg:rounded-[2.5rem] shadow-lg border border-slate-100">
                    <div class="flex flex-col lg:flex-row lg:justify-between lg:items-center gap-4">
                        <!-- Header -->
                        <div class="flex items-center gap-3">
                            <div class="h-8 w-1.5 bg-lgu-accent rounded-full"></div>
                            <h2 class="text-xs font-black text-slate-400 uppercase tracking-widest">Main Controls</h2>
                        </div>
                        
                        <!-- Buttons Grid -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:flex gap-3">
                            <button onclick="document.getElementById('postModal').style.display='flex'" class="bg-lgu-headline text-white px-6 py-4 rounded-2xl font-black text-[11px] uppercase shadow-lg hover:bg-lgu-accent hover:text-lgu-headline transition-all flex items-center justify-center gap-2">
                                <i class="fa fa-plus-circle"></i> New Challenge
                            </button>
                            <a href="finalist.php" class="bg-lgu-accent text-lgu-headline px-6 py-4 rounded-2xl font-black text-[11px] uppercase shadow-lg hover:brightness-105 transition-all flex items-center justify-center gap-2">
                                <i class="fa fa-trophy"></i> View Finalists
                            </a>
                            <button onclick="document.getElementById('exportModal').style.display='flex'" class="sm:col-span-2 lg:col-span-1 bg-slate-100 text-slate-600 px-6 py-4 rounded-2xl font-black text-[11px] uppercase hover:bg-slate-200 transition-all flex items-center justify-center gap-2">
                                <i class="fa fa-file-csv"></i> Export
                            </button>
                        </div>
                    </div>
                </section>

                <section class="space-y-6">
                    <div class="flex items-center gap-3 ml-4">
                        <h2 class="text-xs font-black text-slate-400 uppercase tracking-[0.2em]">Pending from Staff</h2>
                        <span class="bg-lgu-headline text-white px-3 py-1 rounded-full text-[10px] font-black"><?= $pending->num_rows ?></span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <?php if($pending->num_rows > 0): ?>
                            <?php while($p = $pending->fetch_assoc()): ?>
                                <div class="glass-card p-6 rounded-[3rem] shadow-sm flex flex-col gap-4 border-l-8 border-lgu-accent group hover:shadow-xl transition-all">
                                    <div class="flex items-center gap-4">
                                        <img src="uploads/challengeBanner/<?php echo $p['banner_image'] ?: 'default.jpg'; ?>" class="w-16 h-16 object-cover rounded-2xl shadow-inner">
                                        <div>
                                            <h3 class="text-lg font-black text-lgu-headline uppercase leading-none italic"><?php echo $p['title']; ?></h3>
                                            <p class="text-[9px] text-slate-400 font-bold mt-1 uppercase">Operator: <?php echo $p['first_name']; ?></p>
                                        </div>
                                    </div>
                                    <form method="POST" class="flex gap-2">
                                        <input type="hidden" name="challenge_id" value="<?php echo $p['challenge_id']; ?>">
                                        <button name="update_status" value="Published" class="flex-1 bg-emerald-50 text-emerald-500 py-3 rounded-xl font-black text-[9px] uppercase hover:bg-emerald-100 hover:text-emerald-800 transition-all">Approve</button>
                                        <button name="update_status" value="Archived" class="flex-1 bg-rose-50 text-rose-500 py-3 rounded-xl font-black text-[9px] uppercase hover:bg-rose-100 transition-all">Reject</button>
                                    </form>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="col-span-1 md:col-span-2 py-20 bg-white/50 border-2 border-dashed border-emerald-900 rounded-[3rem] flex flex-col items-center justify-center">
                                <div class="relative mb-4">
                                    <i class="fa-solid fa-clipboard-check text-5xl text-slate-200"></i>
                                    <i class="fa-solid fa-slash text-2xl text-rose-300 absolute top-0 -right-2"></i>
                                </div>
                                <p class="text-[10px] font-black uppercase tracking-[0.3em] text-slate-400">All caught up!</p>
                                <p class="text-[9px] font-bold text-slate-300 uppercase mt-1">No pending approvals from staff members</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="bg-white rounded-[3.5rem] shadow-sm overflow-hidden border border-emerald-900">
                    <div class="p-8 border-b border-slate-50 flex justify-between items-center bg-slate-50/30">
                        <h2 class="text-xs font-black uppercase text-lgu-headline">Telemetry Feed (Approved Proofs)</h2>
                    </div>
                    <div class="overflow-x-auto custom-scrollbar">
                        <table class="w-full text-left">
                            <thead class="bg-slate-50/50 text-slate-600 text-[10px] border-b border-t border-emerald-900 font-black uppercase tracking-widest">
                                <tr>
                                    <th class="px-8 py-6">Subject / Resident</th>
                                    <th class="px-8 py-6">Telemetry (Video Proof)</th>
                                    <th class="px-8 py-6 text-right">Protocol</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if($master_participation->num_rows > 0): ?>
                                    <?php while($mp = $master_participation->fetch_assoc()): ?>
                                    <tr class="hover:bg-slate-50/30 transition-all group">
                                        <td class="px-8 py-8 w-1/4">
                                            <div class="font-black text-lgu-headline uppercase text-sm tracking-tighter mb-1"><?php echo $mp['first_name']." ".$mp['last_name']; ?></div>
                                            <div class="text-[10px] text-lgu-accent font-black uppercase mb-3"><?php echo $mp['area']; ?></div>
                                            <div class="text-[10px] font-bold text-slate-400 uppercase italic leading-tight">Activity: <br><span class="text-slate-600"><?php echo $mp['challenge_name']; ?></span></div>
                                        </td>
                                        <td class="px-8 py-8">
                                            <div class="relative w-full max-w-[400px] aspect-video rounded-[2rem] overflow-hidden shadow-2xl border-4 border-white group-hover:border-lgu-accent transition-all bg-black">
                                                <video class="w-full h-full" controls preload="none" poster="uploads/challengeBanner/default.jpg">
                                                    <source src="uploads/challenges/<?php echo $mp['proof_attachment']; ?>" type="video/mp4">
                                                </video>
                                            </div>
                                        </td>
                                        <td class="px-8 py-8 text-right">
                                            <?php if(isset($mp['judging_status']) && $mp['judging_status'] == 'Finalist'): ?>
                                                <div class="inline-flex items-center gap-2 bg-lgu-accent/10 text-lgu-accent px-6 py-3 rounded-2xl border border-lgu-accent/20">
                                                    <i class="fa fa-star text-xs"></i>
                                                    <span class="text-[10px] font-black uppercase italic tracking-widest">Shortlisted</span>
                                                </div>
                                            <?php else: ?>
                                                <form method="POST">
                                                    <input type="hidden" name="submission_id" value="<?php echo $mp['submission_id']; ?>">
                                                    <button name="make_finalist" class="bg-lgu-headline text-white px-8 py-4 rounded-2xl font-black text-[10px] uppercase shadow-md hover:bg-lgu-accent hover:text-lgu-headline transition-all transform hover:scale-105">
                                                        Elevate to Finalist
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="3" class="py-24 text-center">
                                            <div class="flex flex-col items-center justify-center opacity-30">
                                                <i class="fa-solid fa-video-slash text-5xl mb-4 text-lgu-headline"></i>
                                                <p class="text-xs font-black uppercase tracking-[0.4em] text-lgu-headline">No Submissions Yet</p>
                                                <p class="text-[10px] font-bold text-slate-400 mt-2 italic uppercase">Telemetry feed is currently offline</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <div class="col-span-12 xl:col-span-4 space-y-10">
                <section class="bg-emerald-50 p-10 rounded-[3.5rem] text-lgu-headline border border-emerald-900 shadow-2xl">
                    <h3 class="text-xs font-black mb-8 uppercase border-b border-emerald-800 pb-5">System Personnel</h3>
                    <div class="space-y-6">
                        <?php $staff_list->data_seek(0); while($s = $staff_list->fetch_assoc()): ?>
                        <div class="flex items-center justify-between group cursor-default">
                            <div>
                                <p class="text-[12px] font-black uppercase group-hover:text-lgu-accent transition-colors"><?php echo $s['first_name']; ?></p>
                                <p class="text-[9px] text-emerald-400/60 font-bold uppercase"><?php echo $s['area']; ?></p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="bg-emerald-800 text-lgu-accent text-[11px] font-black px-4 py-1.5 rounded-xl border border-emerald-700/50"><?php echo $s['active_count']; ?></span>
                                <div class="w-2.5 h-2.5 rounded-full <?php echo $s['active_count'] > 0 ? 'bg-lgu-accent animate-pulse' : 'bg-emerald-900'; ?>"></div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </section>

                <section class="bg-white p-10 rounded-[3.5rem] shadow-sm border border-emerald-900">
                    <div class="flex justify-between items-center mb-8">
                        <h3 class="text-xs font-black uppercase text-slate-400">Archives</h3>
                        <form method="GET">
                            <select name="f_area" onchange="this.form.submit()" class="bg-slate-50 border-0 text-[10px] font-black rounded-xl px-4 py-2 text-lgu-headline uppercase cursor-pointer">
                                <option value="ALL">All Areas</option>
                                <?php for($i=1;$i<=6;$i++) echo "<option value='Area $i' ".($f_area=="Area $i"?'selected':'').">Area $i</option>"; ?>
                            </select>
                        </form>
                    </div>
                    <div class="space-y-4 max-h-[500px] overflow-y-auto custom-scrollbar pr-3">
                        <?php while($h = $history->fetch_assoc()): ?>
                            <div class="p-5 bg-slate-50/50 rounded-[2rem] border border-slate-50 hover:border-lgu-accent hover:bg-white transition-all group">
                                <h4 class="text-[11px] font-black uppercase text-lgu-headline mb-1 italic group-hover:text-lgu-accent"><?php echo $h['title']; ?></h4>
                                <div class="flex justify-between text-[9px] font-bold text-slate-400 uppercase tracking-tighter">
                                    <span><?php echo $h['target_area']; ?></span>
                                    <span class="text-lgu-accent">#<?php echo $h['keyword']; ?></span>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                </section>
            </div>
        </div>
    </main>

    <div id="postModal" class="fixed inset-0 bg-emerald-950/80 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
        <div class="bg-white p-8 rounded-[50px] max-w-lg w-full shadow-2xl animate-in zoom-in duration-300">
            <h2 class="font-black uppercase italic text-emerald-900 mb-6 text-xl border-b border-gray-100 pb-4">Quick Post Challenge</h2>
            <form method="POST" enctype="multipart/form-data" class="space-y-4">
                <input type="text" name="title" placeholder="ACTIVITY TITLE" required class="w-full p-4 bg-gray-100 rounded-2xl border-0 font-black uppercase text-xs focus:ring-2 ring-emerald-500 outline-none">
                <textarea name="description" placeholder="DESCRIPTION" required class="w-full p-4 bg-gray-100 rounded-2xl border-0 font-bold text-xs h-24 outline-none"></textarea>
                
                <div class="grid grid-cols-2 gap-4">
                    <input type="date" name="start_date" required class="w-full p-4 bg-gray-100 rounded-2xl border-0 font-bold text-xs">
                    <input type="date" name="end_date" required class="w-full p-4 bg-gray-100 rounded-2xl border-0 font-bold text-xs">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <select name="target_area" class="w-full p-4 bg-gray-100 rounded-2xl border-0 font-black uppercase text-xs">
                        <option value="All">All Areas</option>
                        <?php for($i=1;$i<=6;$i++) echo "<option value='Area $i'>Area $i</option>"; ?>
                    </select>
                    <input type="text" name="keyword" placeholder="KEYWORD (e.g. ECO-KING)" required class="w-full p-4 bg-gray-100 rounded-2xl border-0 font-black uppercase text-xs">
                </div>

                <div class="bg-emerald-50 p-4 rounded-2xl border border-dashed border-emerald-200">
                    <p class="text-[8px] font-black text-emerald-700 uppercase mb-2">Upload Activity Banner</p>
                    <input type="file" name="banner" accept="image/*" required class="text-[10px] font-bold text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:bg-emerald-700 file:text-white file:font-black file:uppercase">
                </div>

                <div class="flex gap-4 pt-4">
                    <button type="button" onclick="document.getElementById('postModal').style.display='none'" class="flex-1 font-black uppercase text-gray-400">Cancel</button>
                    <button type="submit" name="admin_post_challenge" class="flex-1 bg-emerald-700 text-white py-4 rounded-2xl font-black uppercase shadow-lg shadow-emerald-200 hover:scale-105 transition-transform">Post & Approve</button>
                </div>
            </form>
        </div>
    </div>

    <div id="exportModal" class="fixed inset-0 bg-black/60 z-50 hidden items-center justify-center p-4">
        <div class="bg-white p-8 rounded-[40px] max-w-sm w-full shadow-2xl">
            <h2 class="font-black uppercase italic text-emerald-900 mb-6 text-lg border-b pb-2">Export Data</h2>
            <form method="GET" action="admin-challenge.php" class="space-y-4">
                <input type="hidden" name="export_action" value="1">
                <div>
                    <label class="text-[9px] font-black text-gray-400 uppercase ml-1">Area</label>
                    <select name="exp_area" class="w-full p-4 bg-gray-100 rounded-2xl border-0 font-black uppercase">
                        <option value="ALL">All Areas</option>
                        <?php for($i=1;$i<=6;$i++) echo "<option value='Area $i'>Area $i</option>"; ?>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="text-[9px] font-black text-gray-400 uppercase ml-1">Year</label>
                        <select name="exp_year" class="w-full p-4 bg-gray-100 rounded-2xl border-0 font-bold">
                            <option value="ALL">All Years</option>
                            <option value="2024">2024</option>
                            <option value="2025">2025</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-[9px] font-black text-gray-400 uppercase ml-1">Month</label>
                        <select name="exp_month" class="w-full p-4 bg-gray-100 rounded-2xl border-0 font-bold">
                            <option value="ALL">All Months</option>
                            <?php for($m=1;$m<=12;$m++) echo "<option value='$m'>".date('F', mktime(0,0,0,$m,1))."</option>"; ?>
                        </select>
                    </div>
                </div>
                <div class="flex gap-4 pt-4">
                    <button type="button" onclick="document.getElementById('exportModal').style.display='none'" class="flex-1 font-black uppercase text-gray-400">Cancel</button>
                    <button type="submit" class="flex-1 bg-emerald-900 text-white py-4 rounded-2xl font-black uppercase shadow-lg">Download</button>
                </div>
            </form>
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