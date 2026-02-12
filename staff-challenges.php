<?php
include 'db.php';
session_start();

// Siguraduhin na ang role ay staff
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
    header("Location: login.php"); exit();
}

$staff_id = $_SESSION['user_id'];

// 1. KUNIN ANG ASSIGNED AREA NG STAFF
$u_query = $conn->query("SELECT area, first_name, last_name FROM users WHERE user_id = '$staff_id'");
$u_data = $u_query->fetch_assoc();
$staff_area = $u_data['area'] ?? 'Unassigned';
$staff_first_name = $u_data['first_name'] ?? 'Staff';

// --- 2. ACTION LOGIC: APPROVE/REJECT RESIDENT SUBMISSION ---
if(isset($_POST['review_submission'])) {
    $sub_id = $_POST['submission_id'];
    $new_stat = $_POST['review_submission']; // 'Approved' o 'Rejected'
    $conn->query("UPDATE challenge_submissions SET status = '$new_stat' WHERE submission_id = '$sub_id'");
    header("Location: staff-challenges.php?reviewed=1"); exit();
}

// --- 3. PROPOSAL LOGIC (STAFF TO ADMIN) ---
if(isset($_POST['propose_challenge'])) {
    $title = mysqli_real_escape_string($conn, $_POST['title']);
    $desc = mysqli_real_escape_string($conn, $_POST['description']);
    $start = $_POST['start_date'];
    $end = $_POST['end_date'];
    $keyword = mysqli_real_escape_string($conn, $_POST['keyword']);
    
    $banner = $_POST['preset_banner'] ?? ''; 
    if(!empty($_FILES['custom_banner']['name'])) {
        $file_name = "staff_" . time() . "_" . basename($_FILES["custom_banner"]["name"]);
        if(move_uploaded_file($_FILES["custom_banner"]["tmp_name"], "uploads/challengeBanner/" . $file_name)) {
            $banner = $file_name;
        }
    }

    $stmt = $conn->prepare("INSERT INTO challenges (title, description, start_date, end_date, target_area, keyword, banner_image, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending', ?)");
    $stmt->bind_param("sssssssi", $title, $desc, $start, $end, $staff_area, $keyword, $banner, $staff_id);
    
    if($stmt->execute()) { header("Location: staff-challenges.php?proposed=1"); exit(); }
}

// 4. DATA FETCHING

// A. PENDING SUBMISSIONS (From residents in the staff's area)
$resident_subs = $conn->query("SELECT cs.*, u.first_name, u.last_name, c.title as activity_name 
                               FROM challenge_submissions cs 
                               JOIN users u ON cs.user_id = u.user_id 
                               JOIN challenges c ON cs.challenge_id = c.challenge_id 
                               WHERE u.area = '$staff_area' AND cs.status = 'Pending'
                               ORDER BY cs.submitted_at ASC");

// B. CHALLENGES FOR THIS AREA (Admin posts or approved staff posts)
$area_activities = $conn->query("SELECT c.*, u.first_name as creator_fn, u.user_role as creator_role 
                                 FROM challenges c 
                                 JOIN users u ON c.created_by = u.user_id
                                 WHERE (c.target_area = '$staff_area' OR c.target_area = 'All') 
                                 AND c.status = 'Published' 
                                 ORDER BY c.created_at DESC");

// C. STAFF'S OWN PROPOSAL HISTORY
$my_proposals = $conn->query("SELECT * FROM challenges WHERE created_by = '$staff_id' ORDER BY challenge_id DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Staff - Management Board</title>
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
        input[type="radio"]:checked + .banner-img { border: 3px solid #fbbf24; transform: scale(1.05); filter: grayscale(0%); }
        .banner-img { transition: all 0.2s; filter: grayscale(60%); border: 3px solid transparent; border-radius: 0.5rem; }
        video { object-fit: cover; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 font-sans min-h-screen flex overflow-x-hidden">

    <?php include 'staff-sidebar.php'; ?>

    <main class="flex-1 lg:ml-72 p-4 lg:p-6 lg:pt-2 space-y-6 mt-[90px] lg:mt-0">

        <!-- Mobile Header -->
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
                        Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($staff_first_name); ?></span>!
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

        <!-- Desktop Hero Banner -->
        <section class="hidden md:block mb-2 lg:-mt-8">
            <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                <div class="absolute bottom-0 left-20 w-24 h-24 bg-emerald-400 rounded-full opacity-5"></div>
                <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                    <div>
                        <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                            Staff Panel
                        </span>
                        <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                            Challenge <span class="text-[#faae2b]">Management</span>
                        </h2>
                        <p class="text-gray-300 text-sm mt-0.5">Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($staff_first_name); ?></span>!</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <a href="staff-notification.php" class="relative p-2.5 bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl hover:bg-black/40 transition-all group">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-lgu-accent group-hover:scale-110 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                            <span class="absolute top-2 right-2.5 flex h-2 w-2">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2 w-2 bg-red-500"></span>
                            </span>
                        </a>
                        <div class="bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl px-6 py-2.5 min-w-[190px] text-center">
                            <div id="current-date" class="text-[10px] font-medium text-gray-300 uppercase tracking-widest"></div>
                            <div id="current-time" class="text-xl font-bold text-lgu-accent tracking-tighter"></div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Flash Messages -->
        <?php if(isset($_GET['reviewed'])): ?>
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-6 py-4 rounded-2xl font-bold text-sm flex items-center gap-3">
                <i class="fa fa-check-circle text-emerald-500"></i> Resident submission has been reviewed.
            </div>
        <?php endif; ?>
        <?php if(isset($_GET['proposed'])): ?>
            <div class="bg-amber-50 border border-amber-200 text-amber-800 px-6 py-4 rounded-2xl font-bold text-sm flex items-center gap-3">
                <i class="fa fa-paper-plane text-amber-500"></i> Proposal sent to Admin for review!
            </div>
        <?php endif; ?>

        <!-- Main Controls -->
        <section class="bg-white p-5 lg:p-6 rounded-[2rem] lg:rounded-[2.5rem] shadow-lg border border-emerald-900">
            <div class="flex flex-col lg:flex-row lg:justify-between lg:items-center gap-4">
                <div class="flex items-center gap-3">
                    <div class="h-8 w-1.5 bg-lgu-accent rounded-full"></div>
                    <h2 class="text-xs font-black text-slate-400 uppercase tracking-widest">Main Controls</h2>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:flex gap-3">
                    <button onclick="document.getElementById('proposeModal').style.display='flex'" class="bg-lgu-headline text-white px-6 py-4 rounded-2xl font-black text-[11px] uppercase shadow-lg hover:bg-lgu-accent hover:text-lgu-headline transition-all flex items-center justify-center gap-2">
                        <i class="fa fa-plus-circle"></i> Propose Challenge
                    </button>
                    <a href="staff-challenges.php" class="bg-slate-100 text-slate-600 px-6 py-4 rounded-2xl font-black text-[11px] uppercase hover:bg-slate-200 transition-all flex items-center justify-center gap-2">
                        <i class="fa fa-refresh"></i> Refresh
                    </a>
                </div>
            </div>
        </section>

        <!-- Two-column layout -->
        <div class="grid grid-cols-12 gap-8">

            <!-- LEFT: Main Content -->
            <div class="col-span-12 xl:col-span-8 space-y-10">

                <!-- Active Challenges Strip -->
                <section class="space-y-4">
                    <div class="flex items-center gap-3 ml-4">
                        <h2 class="text-xs font-black text-slate-400 uppercase tracking-[0.2em]">Active Challenges — <?php echo htmlspecialchars($staff_area); ?></h2>
                        <span class="bg-lgu-headline text-white px-3 py-1 rounded-full text-[10px] font-black"><?php echo $area_activities->num_rows; ?></span>
                    </div>
                    <div class="flex gap-4 overflow-x-auto pb-2 custom-scrollbar">
                        <?php if($area_activities->num_rows > 0): while($act = $area_activities->fetch_assoc()): ?>
                            <div class="glass-card min-w-[260px] p-4 rounded-[2rem] shadow-sm flex items-center gap-4 border border-emerald-900 hover:border-lgu-accent transition-all group">
                                <img src="uploads/challengeBanner/<?php echo $act['banner_image'] ?: 'default.jpg'; ?>" class="w-14 h-14 rounded-2xl object-cover shadow-md flex-shrink-0">
                                <div class="flex-1 min-w-0">
                                    <div class="mb-1">
                                        <?php if($act['creator_role'] == 'admin'): ?>
                                            <span class="bg-amber-100 text-amber-700 px-2 py-0.5 rounded-full text-[7px] font-black uppercase">Admin Post</span>
                                        <?php else: ?>
                                            <span class="bg-emerald-100 text-emerald-700 px-2 py-0.5 rounded-full text-[7px] font-black uppercase">Staff Post</span>
                                        <?php endif; ?>
                                    </div>
                                    <h4 class="font-black text-lgu-headline uppercase leading-tight truncate text-[11px] group-hover:text-lgu-accent transition-colors"><?php echo htmlspecialchars($act['title']); ?></h4>
                                    <p class="text-[8px] text-slate-400 font-bold uppercase mt-0.5"><?php echo htmlspecialchars($act['target_area']); ?> &mdash; #<?php echo htmlspecialchars($act['keyword']); ?></p>
                                </div>
                            </div>
                        <?php endwhile; else: ?>
                            <div class="w-full bg-white p-10 rounded-[2rem] text-center border-2 border-dashed border-emerald-900">
                                <i class="fa fa-flag-checkered text-4xl text-slate-200 mb-3"></i>
                                <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">No active challenges for your area</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- Resident Submissions -->
                <section class="space-y-6">
                    <div class="flex items-center gap-3 ml-4">
                        <h2 class="text-xs font-black text-slate-400 uppercase tracking-[0.2em]">Pending Resident Submissions</h2>
                        <span class="bg-lgu-headline text-white px-3 py-1 rounded-full text-[10px] font-black"><?php echo $resident_subs->num_rows; ?></span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <?php if($resident_subs->num_rows > 0): $resident_subs->data_seek(0); while($s = $resident_subs->fetch_assoc()): ?>
                            <div class="glass-card p-6 rounded-[3rem] shadow-sm flex flex-col gap-4 border-l-8 border-lgu-accent group hover:shadow-xl transition-all">
                                <div class="flex items-center gap-4">
                                    <div class="w-12 h-12 rounded-2xl bg-lgu-headline flex items-center justify-center flex-shrink-0 shadow">
                                        <span class="text-lgu-accent font-black text-sm uppercase"><?php echo strtoupper(substr($s['first_name'],0,1)); ?></span>
                                    </div>
                                    <div>
                                        <h3 class="text-sm font-black text-lgu-headline uppercase leading-none italic"><?php echo htmlspecialchars($s['first_name']." ".$s['last_name']); ?></h3>
                                        <p class="text-[9px] text-lgu-accent font-bold mt-1 uppercase"><?php echo htmlspecialchars($s['activity_name']); ?></p>
                                        <p class="text-[8px] text-slate-400 font-bold uppercase">Submitted: <?php echo date('M d, Y', strtotime($s['submitted_at'])); ?></p>
                                    </div>
                                </div>

                                <div class="relative w-full aspect-video rounded-[1.5rem] overflow-hidden shadow-2xl border-4 border-white group-hover:border-lgu-accent transition-all bg-black">
                                    <video class="w-full h-full" controls preload="none">
                                        <source src="uploads/challenges/<?php echo $s['proof_attachment']; ?>" type="video/mp4">
                                    </video>
                                </div>

                                <form method="POST" class="flex gap-2">
                                    <input type="hidden" name="submission_id" value="<?php echo $s['submission_id']; ?>">
                                    <button name="review_submission" value="Approved" class="flex-1 bg-emerald-50 text-emerald-600 py-3 rounded-xl font-black text-[9px] uppercase hover:bg-emerald-100 hover:text-emerald-800 transition-all">
                                        <i class="fa fa-check mr-1"></i> Approve
                                    </button>
                                    <button name="review_submission" value="Rejected" class="flex-1 bg-rose-50 text-rose-500 py-3 rounded-xl font-black text-[9px] uppercase hover:bg-rose-100 transition-all">
                                        <i class="fa fa-times mr-1"></i> Reject
                                    </button>
                                </form>
                            </div>
                        <?php endwhile; else: ?>
                            <div class="col-span-full bg-white p-16 rounded-[3rem] text-center border-2 border-dashed border-emerald-900 flex flex-col items-center justify-center opacity-60">
                                <div class="relative mb-4">
                                    <i class="fa-solid fa-clipboard-check text-5xl text-slate-200"></i>
                                    <i class="fa-solid fa-slash text-2xl text-rose-300 absolute top-0 -right-2"></i>
                                </div>
                                <p class="text-[10px] font-black uppercase tracking-[0.3em] text-slate-600">All caught up!</p>
                                <p class="text-[9px] font-bold text-slate-600 uppercase mt-1">No pending videos for <?php echo htmlspecialchars($staff_area); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

            </div>

            <!-- RIGHT: Sidebar Panels -->
            <div class="col-span-12 xl:col-span-4 space-y-10">

                <!-- Proposal History -->
                <section class="bg-emerald-50 p-8 rounded-[3.5rem] text-lgu-headline border border-emerald-900 shadow-2xl">
                    <h3 class="text-xs font-black mb-6 uppercase border-b border-emerald-800 pb-4">My Proposal History</h3>
                    <div class="space-y-4 max-h-[340px] overflow-y-auto custom-scrollbar pr-1">
                        <?php if($my_proposals->num_rows > 0): while($row = $my_proposals->fetch_assoc()): ?>
                            <div class="flex items-center justify-between gap-3 group cursor-default">
                                <div class="flex items-center gap-3 min-w-0">
                                    <img src="uploads/challengeBanner/<?php echo $row['banner_image'] ?: 'default.jpg'; ?>" class="w-10 h-10 rounded-xl object-cover flex-shrink-0 shadow">
                                    <div class="min-w-0">
                                        <p class="text-[11px] font-black uppercase leading-tight truncate group-hover:text-lgu-accent transition-colors"><?php echo htmlspecialchars($row['title']); ?></p>
                                        <p class="text-[8px] text-emerald-400/80 font-bold uppercase">#<?php echo htmlspecialchars($row['keyword'] ?? '—'); ?></p>
                                    </div>
                                </div>
                                <div class="flex-shrink-0">
                                    <?php
                                        $badge = match($row['status']) {
                                            'Published'  => 'bg-emerald-800 text-lgu-accent border-emerald-700/50',
                                            'Pending'    => 'bg-amber-800/40 text-amber-300 border-amber-700/30',
                                            'Archived'   => 'bg-red-900/40 text-red-300 border-red-800/30',
                                            default      => 'bg-slate-700 text-slate-300 border-slate-600'
                                        };
                                    ?>
                                    <span class="<?php echo $badge; ?> text-[8px] font-black px-3 py-1.5 rounded-xl border"><?php echo htmlspecialchars($row['status']); ?></span>
                                </div>
                            </div>
                        <?php endwhile; else: ?>
                            <div class="py-8 text-center opacity-50">
                                <i class="fa fa-inbox text-3xl text-emerald-800 mb-2"></i>
                                <p class="text-[9px] font-black uppercase text-emerald-800">No proposals yet</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- Archives / Challenge Log -->
                <section class="bg-white p-8 rounded-[3.5rem] shadow-sm border border-emerald-900">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-xs font-black uppercase text-slate-400">Area Archives</h3>
                    </div>
                    <div class="space-y-4 max-h-[400px] overflow-y-auto custom-scrollbar pr-1">
                        <?php
                        $archive_q = $conn->query("SELECT * FROM challenges WHERE (target_area = '$staff_area' OR target_area = 'All') ORDER BY created_at DESC LIMIT 15");
                        while($h = $archive_q->fetch_assoc()): ?>
                            <div class="p-4 bg-slate-50/50 rounded-[1.5rem] border border-slate-100 hover:border-lgu-accent hover:bg-white transition-all group">
                                <h4 class="text-[11px] font-black uppercase text-lgu-headline mb-1 italic group-hover:text-lgu-accent"><?php echo htmlspecialchars($h['title']); ?></h4>
                                <div class="flex justify-between text-[9px] font-bold text-slate-400 uppercase tracking-tighter">
                                    <span><?php echo htmlspecialchars($h['target_area']); ?></span>
                                    <span class="text-lgu-accent">#<?php echo htmlspecialchars($h['keyword']); ?></span>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>
                </section>

            </div>
        </div>

    </main>

    <!-- Propose Challenge Modal -->
    <div id="proposeModal" class="fixed inset-0 bg-emerald-950/80 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
        <div class="bg-white p-8 rounded-[50px] max-w-lg w-full shadow-2xl overflow-y-auto max-h-[90vh] custom-scrollbar">
            <h2 class="font-black uppercase italic text-emerald-900 mb-6 text-xl border-b border-gray-100 pb-4">
                <i class="fa fa-paper-plane mr-2 text-lgu-accent"></i> Propose New Challenge
            </h2>
            <form method="POST" enctype="multipart/form-data" class="space-y-4">
                <input type="text" name="title" placeholder="CHALLENGE TITLE" required class="w-full p-4 bg-gray-100 rounded-2xl border-0 font-black uppercase text-xs focus:ring-2 ring-emerald-500 outline-none">
                <textarea name="description" placeholder="INSTRUCTIONS & DESCRIPTION" required class="w-full p-4 bg-gray-100 rounded-2xl border-0 font-bold text-xs h-24 outline-none resize-none"></textarea>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="text-[9px] font-black text-gray-400 uppercase ml-1">Start Date</label>
                        <input type="date" name="start_date" required class="w-full p-4 bg-gray-100 rounded-2xl border-0 font-bold text-xs mt-1">
                    </div>
                    <div>
                        <label class="text-[9px] font-black text-gray-400 uppercase ml-1">End Date</label>
                        <input type="date" name="end_date" required class="w-full p-4 bg-gray-100 rounded-2xl border-0 font-bold text-xs mt-1">
                    </div>
                </div>
                <input type="text" name="keyword" placeholder="KEYWORD (e.g. ECO-KING)" required class="w-full p-4 bg-amber-50 rounded-2xl border-0 font-black uppercase text-xs text-amber-800 ring-1 ring-amber-200 outline-none">

                <div class="bg-emerald-50 p-4 rounded-2xl border border-dashed border-emerald-200">
                    <p class="text-[8px] font-black text-emerald-700 uppercase mb-3">Select Banner Image</p>
                    <div class="grid grid-cols-4 gap-2 max-h-32 overflow-y-auto p-1 custom-scrollbar">
                        <?php 
                        $dir = "uploads/challengeBanner/";
                        $images = glob($dir . "*.{jpg,jpeg,png,webp}", GLOB_BRACE);
                        if($images){
                            foreach($images as $idx => $img): $fn = basename($img); ?>
                            <label class="cursor-pointer">
                                <input type="radio" name="preset_banner" value="<?php echo $fn; ?>" class="hidden" <?php echo $idx==0?'checked':''; ?>>
                                <img src="<?php echo $img; ?>" class="banner-img h-12 w-full object-cover">
                            </label>
                        <?php endforeach; } ?>
                    </div>
                    <p class="text-[8px] font-black text-emerald-700 uppercase mt-3 mb-2">Or Upload Custom</p>
                    <input type="file" name="custom_banner" accept="image/*" class="text-[9px] font-bold text-gray-500 file:mr-3 file:py-2 file:px-4 file:rounded-full file:border-0 file:bg-emerald-700 file:text-white file:font-black file:uppercase">
                </div>

                <div class="flex gap-4 pt-4">
                    <button type="button" onclick="document.getElementById('proposeModal').style.display='none'" class="flex-1 font-black uppercase text-gray-400 hover:text-gray-600 transition-colors">Cancel</button>
                    <button type="submit" name="propose_challenge" class="flex-1 bg-emerald-700 text-white py-4 rounded-2xl font-black uppercase shadow-lg shadow-emerald-200 hover:scale-105 transition-transform">
                        <i class="fa fa-paper-plane mr-2"></i> Send to Admin
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function updateClock() {
            const now = new Date();
            const timeOptions = { timeZone: 'Asia/Manila', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true };
            const dateOptions = { timeZone: 'Asia/Manila', weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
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
    </script>

</body>
</html>