<?php
include 'db.php';
session_start();

// Ensure user is logged in and is a resident
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'resident') {
    header("Location: login.php"); exit();
}


$resident_id = $_SESSION['user_id'];

// 1. GET RESIDENT'S AREA AND NAME
$u_query = $conn->query("SELECT area, first_name, last_name FROM users WHERE user_id = '$resident_id'");
$u_data = $u_query->fetch_assoc();
$resident_area = $u_data['area'] ?? 'Unassigned';
$resident_name = $u_data['first_name'] ?? 'Resident';
$full_name = ($u_data['first_name'] ?? '') . ' ' . ($u_data['last_name'] ?? '');

$success_msg = "";
$error_msg = "";

// 2. HANDLE SUBMISSION
if (isset($_POST['submit_participation'])) {
    $challenge_id = $_POST['challenge_id'];
    
    // Check for duplicate
    $check = $conn->prepare("SELECT submission_id FROM challenge_submissions WHERE user_id = ? AND challenge_id = ?");
    $check->bind_param("ii", $resident_id, $challenge_id);
    $check->execute();
    $already_submitted = $check->get_result()->num_rows > 0;

    if ($already_submitted) {
        header("Location: resident-participation.php?error=already_submitted");
        exit();
    } elseif (!empty($_FILES['proof_file']['name'])) {
        $file_extension = strtolower(pathinfo($_FILES["proof_file"]["name"], PATHINFO_EXTENSION));
        $file_name = "res_" . time() . "_" . basename($_FILES["proof_file"]["name"]);
        $target_path = "uploads/challenges/" . $file_name;

        // PROHIBIT IMAGES: Support ONLY video formats
        $allowed = ['mp4', 'mov', 'avi'];
        
        if (in_array($file_extension, $allowed)) {
            if (move_uploaded_file($_FILES["proof_file"]["tmp_name"], $target_path)) {
                $stmt = $conn->prepare("INSERT INTO challenge_submissions (challenge_id, user_id, proof_attachment, status, submitted_at) VALUES (?, ?, ?, 'Pending', NOW())");
                $stmt->bind_param("iis", $challenge_id, $resident_id, $file_name);
                
                if ($stmt->execute()) {
                    header("Location: resident-participation.php?success=Your submission has been received and is pending review.");
                    exit();
                }
            }
        } else {
             header("Location: resident-participation.php?error=invalid_file_type");
             exit();
        }
    }
}

// 3. FETCH DATA
$challenges = $conn->query("SELECT * FROM challenges 
                            WHERE status = 'Published' 
                            AND (target_area = '$resident_area' OR target_area = 'All')
                            ORDER BY end_date ASC");

$my_subs = $conn->query("SELECT cs.*, c.title 
                         FROM challenge_submissions cs 
                         JOIN challenges c ON cs.challenge_id = c.challenge_id 
                         WHERE cs.user_id = '$resident_id' 
                         ORDER BY cs.submitted_at DESC");

// Count stats
$total_challenges = $challenges->num_rows;
$total_submissions = $my_subs->num_rows;
$approved_count = $conn->query("SELECT COUNT(*) as cnt FROM challenge_submissions WHERE user_id = '$resident_id' AND status = 'Approved'")->fetch_assoc()['cnt'];
$pending_count = $conn->query("SELECT COUNT(*) as cnt FROM challenge_submissions WHERE user_id = '$resident_id' AND status = 'Pending'")->fetch_assoc()['cnt'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Community Challenges</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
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
        
        .preview-media {
            max-height: 360px;
            width: 100%;
            object-fit: cover;
            border-radius: 12px;
        }
        
        .upload-zone {
            border: 2px dashed #cbd5e1;
            transition: all 0.3s ease;
        }
        
        .upload-zone:hover {
            border-color: #064e3b;
            background: #f8fffe;
        }
        
        .upload-zone.drag-over {
            border-color: #064e3b;
            background: #e6f7f5;
            transform: scale(1.02);
        }
        
        .fade-in {
            animation: fadeIn 0.5s ease-in;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .challenge-card {
            transition: all 0.3s ease;
        }
        
        .challenge-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(6, 78, 59, 0.15);
        }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 font-sans min-h-screen flex overflow-x-hidden">

    <?php include('resident-sidebar.php'); ?>
    
    <main class="flex-1 lg:ml-72 p-4 lg:p-6 lg:pt-2 space-y-6 mt-[90px] lg:mt-0">
        
        <!-- Mobile Header -->
        <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
                <div class="flex items-center px-5 py-4">
                    <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                        <i class="fa-solid fa-bars-staggered text-xl"></i>
                    </button>

                    <div class="space-y-1"> 
                        <h1 class="text-sm font-bold text-white tracking-tight">
                            Community<span class="text-lgu-accent">Challenges</span>
                        </h1>
                        <p class="text-gray-300 text-s">
                            Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($resident_name); ?></span>!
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
                                Community <span class="text-[#faae2b]">Challenges</span>
                            </h2>
                            <p class="text-gray-300 text-s mt-0.5">
                                Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($resident_name); ?></span>!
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

        <!-- Desktop Header with Stats -->
        <div class="hidden lg:block">
            <div class="glass-card rounded-[3rem] p-4 mb-6 shadow-sm border-2 border-emerald-100">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="font-bold text-2xl text-lgu-headline mb-2">
                            Submit your proof and make a difference in our community!
                        </h1>
                        
                    </div>
                    
                    <!-- Stats Grid -->
                    <div class="flex gap-4">
                        <div class="bg-gradient-to-br from-emerald-50 to-emerald-100 px-6 py-4 rounded-2xl border-2 border-emerald-200 text-center min-w-[100px]">
                            <div class="text-3xl font-black text-lgu-headline"><?php echo $total_challenges; ?></div>
                            <div class="text-[9px] font-black text-emerald-700 uppercase tracking-wider">Active</div>
                        </div>
                        <div class="bg-gradient-to-br from-amber-50 to-amber-100 px-6 py-4 rounded-2xl border-2 border-amber-200 text-center min-w-[100px]">
                            <div class="text-3xl font-black text-orange-600"><?php echo $pending_count; ?></div>
                            <div class="text-[9px] font-black text-orange-700 uppercase tracking-wider">Pending</div>
                        </div>
                        <div class="bg-gradient-to-br from-green-50 to-green-100 px-6 py-4 rounded-2xl border-2 border-green-200 text-center min-w-[100px]">
                            <div class="text-3xl font-black text-green-600"><?php echo $approved_count; ?></div>
                            <div class="text-[9px] font-black text-green-700 uppercase tracking-wider">Approved</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Success Alert -->
         <div class="fixed top-5 right-5 left-5 md:left-auto md:w-96 z-[100] space-y-3">
                <?php if(isset($_GET['success'])): ?>
                    <div id="status-toast" class="bg-white border-l-4 border-emerald-500 shadow-2xl rounded-xl p-4 flex items-start gap-3 animate-bounce-in">
                        <div class="bg-emerald-100 p-2 rounded-lg">
                            <i class="fa-solid fa-check-circle text-emerald-600"></i>
                        </div>
                        <div class="flex-1">
                            <h4 class="text-sm font-bold text-slate-800">Submission Successful!</h4>
                            <p class="text-xs text-slate-500"><?php echo $success_msg ?: htmlspecialchars($_GET['success']); ?></p>
                        </div>
                        <button onclick="dismissToast()" class="text-slate-400 hover:text-slate-600">
                            <i class="fa-solid fa-xmark text-xs"></i>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        

        <!-- Main Grid Layout -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            
            <!-- Challenges Column -->
            <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php if($challenges->num_rows > 0): 
                    $challenges->data_seek(0);
                    while($c = $challenges->fetch_assoc()): 
                ?>
                    <div class="challenge-card glass-card rounded-[3rem] overflow-hidden shadow-md border-2 border-emerald-900 fade-in">
                        <!-- Banner -->
                        <div class="relative overflow-hidden">
                            <img src="uploads/challengeBanner/<?php echo $c['banner_image']; ?>" 
                                 class="w-full h-56 object-cover">
                            <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"></div>
                            
                            <!-- Deadline Badge -->
                            <div class="absolute top-4 right-4">
                                <div class="bg-gradient-to-r from-amber-400 to-orange-500 text-white px-5 py-2 rounded-full shadow-lg backdrop-blur-sm">
                                    <i class="fa-solid fa-clock mr-2"></i>
                                    <span class="text-[11px] font-black uppercase tracking-wide">
                                        Ends <?php echo date('M d', strtotime($c['end_date'])); ?>
                                    </span>
                                </div>
                            </div>
                            
                            <!-- Area Badge -->
                            <div class="absolute bottom-4 left-4">
                                <div class="bg-lgu-headline/90 backdrop-blur-sm text-white px-4 py-2 rounded-full border border-white/20">
                                    <span class="text-[10px] font-black uppercase tracking-wider">
                                        #<?php echo $c['keyword']; ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Content -->
                        <div class="p-6 lg:p-8">
                            <h3 class="text-2xl font-black text-lgu-headline mb-3 uppercase">
                                <?php echo $c['title']; ?>
                            </h3>
                            <p class="text-sm text-gray-600 font-medium leading-relaxed mb-6">
                                <?php echo $c['description']; ?>
                            </p>

                            <!-- Upload Form -->
                            <form method="POST" enctype="multipart/form-data" class="upload-form">
                                <input type="hidden" name="challenge_id" value="<?php echo $c['challenge_id']; ?>">
                                
                                <div class="bg-gradient-to-br from-slate-50 to-emerald-50 rounded-[2rem] p-6 border-2 border-emerald-500">
                                    <div class="flex items-center justify-between mb-4">
                                        <label class="text-[10px] font-black text-lgu-headline uppercase tracking-wider flex items-center gap-2">
                                            <i class="fa-solid fa-video text-lgu-accent"></i>
                                            Submit Your Proof
                                        </label>
                                        <span class="text-[9px] font-black text-gray-500 bg-white px-3 py-1.5 rounded-full border-2 border-gray-200 uppercase">
                                            Video • Max 60s
                                        </span>
                                    </div>

                                    <!-- Preview Container -->
                                    <div class="preview-container hidden mb-6 fade-in">
                                        <div class="relative bg-black rounded-2xl overflow-hidden mb-4 group cursor-pointer" onclick="toggleZoom(this)">
                                            <video class="video-preview preview-media hidden" muted playsinline></video>
                                            <img class="image-preview preview-media hidden" src="">
                                            <div class="absolute inset-0 flex flex-col items-center justify-center bg-black/40 opacity-0 group-hover:opacity-100 transition-all duration-300">
                                                <i class="fa-solid fa-expand text-white text-3xl mb-2 drop-shadow-lg"></i>
                                                <span class="text-[10px] text-white font-black uppercase tracking-widest">Fullscreen</span>
                                            </div>
                                        </div>
                                        
                                        <div class="flex justify-between items-center gap-4">
                                            <button type="button" class="change-file-btn text-sm font-black text-red-600 hover:text-red-800 transition-colors uppercase">
                                                <i class="fa-solid fa-rotate-left mr-2"></i>
                                                Change
                                            </button>
                                            <button type="submit" name="submit_participation" class="bg-gradient-to-r from-lgu-headline to-emerald-700 text-white px-8 py-3 rounded-2xl font-black text-xs uppercase hover:shadow-lg transition-all">
                                                <i class="fa-solid fa-paper-plane mr-2"></i>
                                                Submit Entry
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Upload Zone -->
                                    <div class="input-wrapper">
                                        <div class="upload-zone rounded-2xl p-8 text-center cursor-pointer bg-white">
                                            <input type="file" name="proof_file" accept="video/*" required 
                                                class="file-input hidden" id="file-<?php echo $c['challenge_id']; ?>">
                                            <label for="file-<?php echo $c['challenge_id']; ?>" class="cursor-pointer">
                                                <div class="mb-4">
                                                    <i class="fa-solid fa-cloud-arrow-up text-5xl text-gray-300"></i>
                                                </div>
                                                <p class="text-sm font-black text-lgu-headline mb-1 uppercase">
                                                    Click to upload or drag and drop
                                                </p>
                                                <p class="text-[11px] text-gray-500 font-bold">
                                                    MP4, MOV or AVI (max 60 seconds)
                                                </p>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endwhile; else: ?>
                    <!-- Empty State -->
                    <div class="glass-card rounded-[3rem] shadow-md p-12 text-center border-2 border-emerald-900">
                        <div class="mb-4">
                            <i class="fa-solid fa-inbox text-6xl text-gray-300"></i>
                        </div>
                        <h3 class="text-xl font-black text-lgu-headline mb-2 uppercase italic">No Active Challenges</h3>
                        <p class="text-sm text-gray-500 font-bold">Check back soon for new community challenges!</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Submissions Sidebar -->
            <div class="lg:col-span-1">
                <div class="glass-card rounded-[3rem] shadow-md border-2 border-emerald-900 overflow-hidden sticky top-6">
                    <div class="bg-gradient-to-r from-lgu-headline to-emerald-700 text-white p-6">
                        <h3 class="text-sm font-bold uppercase tracking-wide flex items-center gap-2">
                            <i class="fa-solid fa-list-check"></i>
                            My Submissions
                        </h3>
                        <p class="text-[10px] text-white/80 mt-1 font-bold"><?php echo $total_submissions; ?> total entries</p>
                    </div>
                    
                    <div class="p-6">
                        <div class="space-y-3 max-h-[calc(100vh-280px)] overflow-y-auto custom-scrollbar pr-2">
                            <?php if($my_subs->num_rows > 0): 
                                $my_subs->data_seek(0);
                                while($ms = $my_subs->fetch_assoc()): 
                            ?>
                                <div class="group p-4 rounded-2xl border-2 border-slate-100 hover:border-lgu-accent transition-all hover:shadow-md bg-gradient-to-br from-white to-slate-50">
                                    <div class="flex items-start gap-3">
                                        <div class="flex-shrink-0 mt-1">
                                            <?php if($ms['status'] == 'Approved'): ?>
                                                <div class="w-10 h-10 bg-emerald-100 rounded-full flex items-center justify-center border-2 border-emerald-200">
                                                    <i class="fa-solid fa-check text-emerald-600 font-bold"></i>
                                                </div>
                                            <?php elseif($ms['status'] == 'Pending'): ?>
                                                <div class="w-10 h-10 bg-orange-100 rounded-full flex items-center justify-center border-2 border-orange-200">
                                                    <i class="fa-solid fa-clock text-orange-600"></i>
                                                </div>
                                            <?php else: ?>
                                                <div class="w-10 h-10 bg-red-100 rounded-full flex items-center justify-center border-2 border-red-200">
                                                    <i class="fa-solid fa-xmark text-red-600 font-bold"></i>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="flex-1 min-w-0">
                                            <p class="font-black text-xs text-lgu-headline mb-1 truncate uppercase">
                                                <?php echo $ms['title']; ?>
                                            </p>
                                            <p class="text-[10px] text-gray-500 mb-2 font-bold">
                                                <i class="fa-solid fa-calendar-days mr-1"></i>
                                                <?php echo date('M d, Y', strtotime($ms['submitted_at'])); ?>
                                            </p>
                                            <span class="inline-block text-[9px] font-black uppercase px-2.5 py-1 rounded-full
                                                <?php echo ($ms['status'] == 'Approved') ? 'text-emerald-700 bg-emerald-100 border border-emerald-200' : 
                                                           ($ms['status'] == 'Pending' ? 'text-orange-700 bg-orange-100 border border-orange-200' : 'text-red-700 bg-red-100 border border-red-200'); ?>">
                                                <?php echo $ms['status']; ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; else: ?>
                                <!-- Empty State -->
                                <div class="text-center py-12">
                                    <div class="mb-4">
                                        <i class="fa-solid fa-inbox text-4xl text-gray-300"></i>
                                    </div>
                                    <p class="text-xs text-gray-500 font-black uppercase">No submissions yet</p>
                                    <p class="text-[10px] text-gray-400 mt-1 font-bold">Start participating!</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Fullscreen Modal -->
    <div id="zoomModal" class="fixed inset-0 z-[100] hidden bg-black/95 items-center justify-center p-4 backdrop-blur-sm">
        <button type="button" onclick="closeZoom()" class="absolute top-6 right-6 text-white hover:text-gray-300 transition-colors">
            <i class="fa-solid fa-circle-xmark text-4xl drop-shadow-lg"></i>
        </button>
        <video id="zoomed-video" controls class="hidden max-w-full max-h-[90vh] rounded-2xl shadow-2xl"></video>
        <img id="zoomed-image" class="hidden max-w-full max-h-[90vh] rounded-2xl shadow-2xl" src="">
    </div>

    <!-- Error Modal -->
    <div id="errorModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4">
        <div class="bg-white rounded-[3rem] p-8 max-w-md w-full text-center shadow-2xl fade-in">
            <div class="w-16 h-16 bg-red-100 rounded-full flex items-center justify-center mx-auto mb-4 border-2 border-red-200">
                <i class="fa-solid fa-video-slash text-red-600 text-2xl"></i>
            </div>
            <h3 class="text-2xl font-black mb-2 text-lgu-headline uppercase italic" id="modalTitle">Error</h3>
            <p class="text-sm text-gray-600 mb-6 leading-relaxed font-medium" id="modalMessage"></p>
            <button onclick="closeModal()" class="w-full py-4 bg-gradient-to-r from-lgu-headline to-emerald-700 text-white font-black rounded-2xl uppercase shadow-lg transition-all hover:shadow-xl">
                Got it
            </button>
        </div>
    </div>

<script>
    function dismissToast() {
            const toast = document.getElementById('status-toast');
            if (toast) {
                toast.style.transition = "all 0.4s ease";
                toast.style.opacity = "0";
                toast.style.transform = "translateX(20px)";
                setTimeout(() => toast.remove(), 400);
            }
        }

        // Kusa mawawala after 4 seconds
        if (document.getElementById('status-toast')) {
            setTimeout(dismissToast, 4000);
        }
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
// File input handling with drag & drop
document.querySelectorAll('.file-input').forEach(input => {
    const uploadZone = input.closest('.input-wrapper').querySelector('.upload-zone');
    
    // Drag and drop events
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
        uploadZone.addEventListener(eventName, preventDefaults, false);
    });
    
    function preventDefaults(e) {
        e.preventDefault();
        e.stopPropagation();
    }
    
    ['dragenter', 'dragover'].forEach(eventName => {
        uploadZone.addEventListener(eventName, () => {
            uploadZone.classList.add('drag-over');
        }, false);
    });
    
    ['dragleave', 'drop'].forEach(eventName => {
        uploadZone.addEventListener(eventName, () => {
            uploadZone.classList.remove('drag-over');
        }, false);
    });
    
    uploadZone.addEventListener('drop', (e) => {
        const files = e.dataTransfer.files;
        if (files.length) {
            input.files = files;
            input.dispatchEvent(new Event('change'));
        }
    });
    
    // File selection handling
    input.addEventListener('change', function() {
        const file = this.files[0];
        const form = this.closest('form');
        const previewContainer = form.querySelector('.preview-container');
        const videoPreview = form.querySelector('.video-preview');
        const imagePreview = form.querySelector('.image-preview');
        const inputWrapper = form.querySelector('.input-wrapper');

        if (file) {
            const fileURL = URL.createObjectURL(file);
            
            if (file.type.startsWith('video/')) {
                const tempVid = document.createElement('video');
                tempVid.src = fileURL;
                tempVid.onloadedmetadata = function() {
                    if (tempVid.duration > 60) {
                        showErrorModal("Video Too Long", "Please upload a video that's 60 seconds or less. Your video is " + Math.round(tempVid.duration) + " seconds long.");
                        input.value = "";
                    } else {
                        imagePreview.classList.add('hidden');
                        videoPreview.classList.remove('hidden');
                        videoPreview.src = fileURL;
                        previewContainer.classList.remove('hidden');
                        inputWrapper.classList.add('hidden');
                    }
                };
            } else {
                showErrorModal("Video Required", "Please upload a video file. Images and other file types are not accepted for challenge submissions.");
                this.value = "";
            }
        }
    });
});

// Change file button
document.querySelectorAll('.change-file-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const form = this.closest('form');
        form.querySelector('.preview-container').classList.add('hidden');
        form.querySelector('.input-wrapper').classList.remove('hidden');
        form.querySelector('.file-input').value = "";
    });
});

// Zoom functionality
function toggleZoom(el) {
    const form = el.closest('form');
    const vid = form.querySelector('.video-preview');
    const modal = document.getElementById('zoomModal');
    
    modal.classList.replace('hidden', 'flex');
    if (!vid.classList.contains('hidden')) {
        document.getElementById('zoomed-image').classList.add('hidden');
        const zVid = document.getElementById('zoomed-video');
        zVid.classList.remove('hidden');
        zVid.src = vid.src;
        zVid.play();
    }
}

function closeZoom() {
    const modal = document.getElementById('zoomModal');
    modal.classList.replace('flex', 'hidden');
    const zVid = document.getElementById('zoomed-video');
    zVid.pause();
    zVid.src = '';
}

// Error modal
function showErrorModal(title, message) {
    document.getElementById('modalTitle').innerText = title;
    document.getElementById('modalMessage').innerText = message;
    document.getElementById('errorModal').classList.replace('hidden', 'flex');
}

function closeModal() {
    document.getElementById('errorModal').classList.replace('flex', 'hidden');
}

// Auto-hide success alert
setTimeout(() => {
    const alert = document.getElementById('success-alert');
    if(alert) {
        alert.style.transition = 'opacity 0.5s ease';
        alert.style.opacity = '0';
        setTimeout(() => alert.remove(), 500);
    }
}, 5000);

// Close modals on escape key
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        closeZoom();
        closeModal();
    }
});

// Mobile sidebar toggle (if you have sidebar toggle functionality)
const sidebarToggle = document.getElementById('sidebar-toggle-fancy');
if (sidebarToggle) {
    sidebarToggle.addEventListener('click', function() {
        // Add your sidebar toggle logic here
        const sidebar = document.querySelector('.sidebar'); // adjust selector as needed
        if (sidebar) {
            sidebar.classList.toggle('active');
        }
    });
}
</script>
</body>
</html>