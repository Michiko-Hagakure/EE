<?php
// admin-create-view-seminar.php
include 'db.php'; 
session_start();

// --- PHPMailer Initialization ---
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php'; 
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

// Access Control
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

$admin_id = $_SESSION['user_id'];
$adminName = 'Admin User';

// Fetch Admin Data
$stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
if ($userRow = $result->fetch_assoc()) {
    $adminName = $userRow['first_name'] . ' ' . $userRow['last_name'];
    $user_first_name = $userRow['first_name'];
}
$stmt->close();

$db = isset($conn) ? $conn : $pdo;

// --- HANDLE ARCHIVE ---
if (isset($_GET['archive_id'])) {
    $id = intval($_GET['archive_id']);
    $db->query("UPDATE seminars SET is_archived = 1 WHERE seminar_id = $id");
    header("Location: admin-create-view-seminar.php?msg=archived");
    exit();
}

// --- FETCH DATA FOR EDITING ---
$edit_data = null;
if (isset($_GET['edit_id'])) {
    $e_id = intval($_GET['edit_id']);
    $res = $db->query("SELECT * FROM seminars WHERE seminar_id = $e_id");
    if ($res && $res->num_rows > 0) {
        $edit_data = $res->fetch_assoc();
    }
}

// --- HANDLE FORM SUBMISSION (CREATE & UPDATE) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_seminar'])) {
    $title = $db->real_escape_string($_POST['title']);
    $date = $db->real_escape_string($_POST['date']);
    $start = $db->real_escape_string($_POST['start']);
    $end = $db->real_escape_string($_POST['end']);
    $area = $db->real_escape_string($_POST['area']);
    $desc = $db->real_escape_string($_POST['description']);
    
    // Location Logic
    $loc_select = $_POST['location_select'];
    $location = ($loc_select === 'Other') ? $db->real_escape_string($_POST['location_other']) : $db->real_escape_string($loc_select);

    $image_url = $_POST['current_image'] ?? ""; 

    if (!empty($_FILES['seminar_image']['name'])) {
        $target_dir = "uploads/thumbnails/"; 
        if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);
        $image_url = $target_dir . "custom_" . time() . "." . pathinfo($_FILES['seminar_image']['name'], PATHINFO_EXTENSION);
        move_uploaded_file($_FILES['seminar_image']['tmp_name'], $image_url);
    } elseif (!empty($_POST['preset_banner'])) {
        $image_url = "uploads/banners/" . $_POST['preset_banner'];
    }

    $is_new = empty($_POST['seminar_id']);
    
    if (!$is_new) {
        // UPDATE
        $s_id = intval($_POST['seminar_id']);
        $sql = "UPDATE seminars SET seminar_title='$title', seminar_date='$date', start_time='$start', end_time='$end', description='$desc', location='$location', target_area='$area', seminar_image_url='$image_url' WHERE seminar_id=$s_id";
        $db->query($sql);
        $subject_prefix = "[UPDATE] ";
    } else {
        // CREATE NEW
        $sql = "INSERT INTO seminars (seminar_title, seminar_date, start_time, end_time, description, location, target_area, seminar_image_url) 
                VALUES ('$title', '$date', '$start', '$end', '$desc', '$location', '$area', '$image_url')";
        $db->query($sql);
        $subject_prefix = "[NEW] ";
    }

    // --- SHARED NOTIFICATION LOGIC (For both Create and Edit) ---
    if ($area === 'ALL AREAS') {
        $user_query = "SELECT email FROM users WHERE user_role = 'resident' AND status = 'approved'";
    } else {
        $user_query = "SELECT email FROM users WHERE user_role = 'resident' AND status = 'approved' AND area = '$area'";
    }
    
    $user_res = $db->query($user_query);

    if ($user_res && $user_res->num_rows > 0) {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'lgu1.infrastructureutilities@gmail.com';
            $mail->Password   = 'kpyv rwvp tmxw zvoq';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;

            $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Community Action for Conservation');
            
            while($user = $user_res->fetch_assoc()) {
                if(!empty($user['email'])) { $mail->addBCC($user['email']); }
            }

            // Embed Image
            if (!empty($image_url) && file_exists($image_url)) {
                $mail->addEmbeddedImage($image_url, 'seminar_pic');
                $img_tag = "<img src='cid:seminar_pic' style='width:100%; max-width:600px; border-radius:10px; margin-bottom:20px;'>";
            } else { $img_tag = ""; }

            $mail->isHTML(true);
            $mail->Subject = $subject_prefix . 'Seminar: ' . $title;

            $mail->Body = "
                <div style='font-family: Arial, sans-serif; border: 1px solid #e0e0e0; padding: 20px; max-width: 600px; margin: auto;'>
                    <div style='background: #28a745; color: white; padding: 15px; border-radius: 5px; text-align:center;'>
                        <h2 style='margin:0;'>" . ($is_new ? 'New Seminar Scheduled' : 'Seminar Details Updated') . "</h2>
                    </div>
                    <br>
                    $img_tag
                    <p>Hello Resident,</p>
                    <p>There is an " . ($is_new ? 'upcoming' : 'update to a') . " community seminar regarding <strong>$title</strong>.</p>
                    <div style='background: #f9f9f9; padding: 15px; border-left: 5px solid #28a745;'>
                        <p><strong>Venue:</strong> $location</p>
                        <p><strong>Date:</strong> " . date('F d, Y', strtotime($date)) . "</p>
                        <p><strong>Time:</strong> " . date('h:i A', strtotime($start)) . " - " . date('h:i A', strtotime($end)) . "</p>
                    </div>
                    <p><strong>Description:</strong> $desc</p>
                    <br>
                    <p style='font-size: 11px; color: #777;'>This is a system-generated email notification. Replies to this message are not monitored or answered.</p>
                    <p>Best Regards,<br><strong>Energy Efficiency Team</strong></p>
                </div>";

            $mail->send();
        } catch (Exception $e) {
            error_log("Mailer Error: " . $mail->ErrorInfo);
        }
    }

    header("Location: admin-create-view-seminar.php?msg=success");
    exit();
}

$result = $db->query("SELECT * FROM seminars WHERE is_archived = 0 ORDER BY seminar_date DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Workshop & Seminar Management | Admin</title>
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
                        'lgu-tertiary': '#fa5246',
                        'lgu-accent': '#faae2b',
                        'lgu-darker': '#002621'
                    }
                }
            }
        }
    </script>
    <style>
        body {
            background: #f2f7f5;
            min-height: 100vh;
        }
        
        .glass-card { 
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .seminar-card { 
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275); 
        }
        
        .seminar-card:hover { 
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 25px 50px -12px rgba(0, 61, 53, 0.15);
        }
        
        .gradient-btn {
            background: linear-gradient(135deg, #003d35 0%, #002621 100%);
            transition: all 0.3s ease;
        }
        
        .gradient-btn:hover {
            box-shadow: 0 10px 20px -5px rgba(0, 61, 53, 0.4);
            filter: brightness(1.1);
        }
        
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }

        .preset-radio:checked + label { 
            border: 3px solid #10b981; 
            transform: scale(1.05);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }

        .modal-animate-in {
            animation: modalFadeIn 0.3s ease-out forwards;
        }

        @keyframes modalFadeIn {
            from {
                opacity: 0;
                transform: scale(0.95) translateY(-20px);
            }
            to {
                opacity: 1;
                transform: scale(1) translateY(0);
            }
        }

        @media (min-width: 1024px) {
            body {
                padding-left: 2rem; 
            }
        }
    </style>
</head>
<body class="lg:ml-72 pt-20 md:pt-8 pr-2 md:pr-4 bg-lgu-bg min-h-screen">
    <?php include('admin-sidebar.php'); ?>
    
    <!-- Desktop Header -->
    <section class="hidden md:block mb-6 pt-2 lg:mt-0">
        <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
            <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
            
            <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                <div>
                    <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                        Admin Panel
                    </span>
                    <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                        Workshop & <span class="text-[#faae2b]">Seminar</span>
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

    <!-- Mobile Header -->
    <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
        <div class="flex items-center justify-between px-5 py-4">
            <div class="flex items-center gap-4">
                <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100">
                    <i class="fa-solid fa-bars-staggered text-xl"></i>
                </button>

                <div class="space-y-1"> 
                    <h1 class="text-sm font-bold text-white tracking-tight">
                        Workshop & <span class="text-lgu-accent">Seminar</span>
                    </h1>
                    <p class="text-gray-300 text-xs">
                        Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($user_first_name); ?></span>!
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <a href="admin-notification.php" class="relative p-2 bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl hover:bg-black/40 transition-all group">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-lgu-accent" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                    </svg>
                </a>

                <div class="bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl px-3 py-1.5 min-w-[140px] text-center">
                    <div id="current-date-mobile" class="text-[8px] font-medium text-gray-300 uppercase tracking-widest leading-tight"></div>
                    <div id="current-time-mobile" class="text-base font-bold text-lgu-accent tracking-tighter"></div>
                </div>
            </div>
        </div>
    </header>

    <!-- Create Button -->
    <div class="mb-6 flex justify-end">
        <button onclick="openModal()" class="gradient-btn text-white px-8 py-4 rounded-2xl font-bold text-sm shadow-xl hover:shadow-2xl transition-all flex items-center gap-3 group">
            <i class="fa-solid fa-plus-circle text-xl group-hover:rotate-90 transition-transform duration-300"></i>
            <span class="uppercase tracking-wide">Create New Seminar</span>
        </button>
    </div>

    <!-- Seminars Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
        <?php if($result && $result->num_rows > 0): ?>
            <?php while($row = $result->fetch_assoc()): ?>
                <div class="seminar-card glass-card rounded-[2rem] overflow-hidden shadow-lg hover:shadow-2xl">
                    <div class="relative h-48 bg-gradient-to-br from-emerald-400 to-emerald-600 overflow-hidden">
                        <img src="<?= $row['seminar_image_url'] ?>" 
                             class="w-full h-full object-cover" 
                             onerror="this.src='https://via.placeholder.com/400x300/10b981/ffffff?text=Seminar'">
                        <div class="absolute top-4 right-4">
                            <span class="bg-white/90 backdrop-blur-sm text-emerald-700 px-3 py-1.5 rounded-full text-[9px] font-black uppercase tracking-wider shadow-lg">
                                <i class="fa-solid fa-calendar mr-1"></i><?= $row['target_area'] ?>
                            </span>
                        </div>
                        <div class="absolute inset-0 bg-gradient-to-t from-black/60 to-transparent"></div>
                    </div>
                    
                    <div class="p-6">
                        <div class="flex items-center gap-2 mb-3">
                            <i class="fa-solid fa-calendar-days text-lgu-accent text-sm"></i>
                            <span class="text-[11px] font-bold text-lgu-paragraph uppercase tracking-wide">
                                <?= date('F d, Y', strtotime($row['seminar_date'])) ?>
                            </span>
                        </div>
                        
                        <h3 class="text-lg font-black text-lgu-headline mb-2 leading-tight">
                            <?= htmlspecialchars($row['seminar_title']) ?>
                        </h3>
                        
                        <div class="space-y-2 mb-4">
                            <div class="flex items-center gap-2 text-xs text-lgu-paragraph">
                                <i class="fa-solid fa-clock text-emerald-500"></i>
                                <span><?= date('h:i A', strtotime($row['start_time'])) ?> - <?= date('h:i A', strtotime($row['end_time'])) ?></span>
                            </div>
                            <div class="flex items-center gap-2 text-xs text-lgu-paragraph">
                                <i class="fa-solid fa-location-dot text-red-500"></i>
                                <span><?= htmlspecialchars($row['location']) ?></span>
                            </div>
                        </div>
                        
                        <p class="text-xs text-lgu-paragraph/80 mb-4 line-clamp-2">
                            <?= htmlspecialchars($row['description']) ?>
                        </p>
                        
                        <div class="flex gap-2">
                            <button onclick='viewDetails(<?= json_encode($row) ?>)' 
                                    class="flex-1 bg-gradient-to-r from-emerald-500 to-emerald-600 text-white px-4 py-2.5 rounded-xl text-xs font-bold uppercase tracking-wide hover:from-emerald-600 hover:to-emerald-700 transition-all shadow-md">
                                <i class="fa-solid fa-eye mr-1"></i>View
                            </button>
                            <button onclick='editSeminar(<?= json_encode($row) ?>)' 
                                    class="flex-1 bg-blue-500 text-white px-4 py-2.5 rounded-xl text-xs font-bold uppercase tracking-wide hover:bg-blue-600 transition-all shadow-md">
                                <i class="fa-solid fa-pen-to-square mr-1"></i>Edit
                            </button>
                            <a href="?archive_id=<?= $row['seminar_id'] ?>" 
                               onclick="return confirm('Archive this seminar?')"
                               class="bg-red-500 text-white px-4 py-2.5 rounded-xl text-xs font-bold uppercase tracking-wide hover:bg-red-600 transition-all shadow-md flex items-center justify-center">
                                <i class="fa-solid fa-box-archive"></i>
                            </a>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="col-span-full">
                <div class="glass-card rounded-[3rem] border-2 border-dashed border-slate-200 p-16 text-center">
                    <div class="w-24 h-24 bg-gradient-to-br from-slate-50 to-slate-100 rounded-3xl flex items-center justify-center mx-auto mb-6">
                        <i class="fa-solid fa-calendar-xmark text-5xl text-slate-400"></i>
                    </div>
                    <h3 class="text-2xl font-bold text-lgu-headline mb-3">No Active Seminars</h3>
                    <p class="text-lgu-paragraph text-sm mb-6">Create your first seminar to get started</p>
                    <button onclick="openModal()" class="gradient-btn text-white px-8 py-3 rounded-xl font-bold text-sm shadow-lg">
                        <i class="fa-solid fa-plus mr-2"></i>Create Seminar
                    </button>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Create/Edit Modal -->
    <div id="seminarModal" class="fixed inset-0 bg-lgu-darker/30 backdrop-blur-md z-[200] hidden flex items-center justify-center p-4">
        <div id="modalContainer" class="glass-card rounded-[2.5rem] w-full max-w-2xl max-h-[90vh] overflow-hidden shadow-2xl transform transition-all duration-300 scale-95 opacity-0">
            <div class="bg-gradient-to-r from-emerald-500 to-emerald-600 p-6 text-white flex justify-between items-center">
                <div>
                    <h3 id="modalTitle" class="text-2xl font-black uppercase tracking-tight">Create Seminar</h3>
                    <p class="text-emerald-100 text-xs mt-1">Fill in the details and notify residents</p>
                </div>
                <button onclick="closeModal()" class="w-10 h-10 bg-white/20 hover:bg-white/30 rounded-xl transition-all flex items-center justify-center">
                    <i class="fa-solid fa-xmark text-2xl"></i>
                </button>
            </div>

            <form action="" method="POST" enctype="multipart/form-data" class="p-8 space-y-5 overflow-y-auto custom-scrollbar" style="max-height: calc(90vh - 100px);">
                <input type="hidden" id="seminar_id" name="seminar_id">
                <input type="hidden" id="current_image" name="current_image">

                <div>
                    <label class="block text-xs font-black text-lgu-headline uppercase tracking-wide mb-2">
                        <i class="fa-solid fa-heading text-emerald-500 mr-2"></i>Seminar Title
                    </label>
                    <input type="text" id="title" name="title" required 
                           class="w-full p-3 bg-slate-50 border-2 border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-sm font-medium transition-all"
                           placeholder="Enter seminar title...">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-black text-lgu-headline uppercase tracking-wide mb-2">
                            <i class="fa-solid fa-calendar text-blue-500 mr-2"></i>Date
                        </label>
                        <input type="date" id="date" name="date" required 
                               class="w-full p-3 bg-slate-50 border-2 border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-black text-lgu-headline uppercase tracking-wide mb-2">
                            <i class="fa-solid fa-location-dot text-red-500 mr-2"></i>Target Area
                        </label>
                        <select id="area" name="area" required
                                class="w-full p-3 bg-slate-50 border-2 border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 text-sm font-medium">
                            <?php $areas = ['ALL AREAS','AREA 1','AREA 2','AREA 3','AREA 4','AREA 5','AREA 6'];
                            foreach($areas as $a) { echo "<option value='$a'>$a</option>"; } ?>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-black text-lgu-headline uppercase tracking-wide mb-2">
                            <i class="fa-solid fa-clock text-emerald-500 mr-2"></i>Start Time
                        </label>
                        <input type="time" id="start" name="start" required
                               class="w-full p-3 bg-slate-50 border-2 border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-black text-lgu-headline uppercase tracking-wide mb-2">
                            <i class="fa-solid fa-clock text-orange-500 mr-2"></i>End Time
                        </label>
                        <input type="time" id="end" name="end" required
                               class="w-full p-3 bg-slate-50 border-2 border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 text-sm">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-black text-lgu-headline uppercase tracking-wide mb-2">
                        <i class="fa-solid fa-map-marker-alt text-purple-500 mr-2"></i>Location
                    </label>
                    <select id="location_select" name="location_select" onchange="toggleLocation(this.value)" 
                            class="w-full p-3 bg-slate-50 border-2 border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 text-sm font-medium mb-3">
                        <option value="Covered Court">Covered Court</option>
                        <option value="Multi-purpose Hall">Multi-purpose Hall</option>
                        <option value="Other">Other (Specify)</option>
                    </select>
                    <input type="text" id="location_other" name="location_other" placeholder="Type specific venue..." 
                           class="hidden w-full p-3 border-2 border-yellow-300 rounded-xl bg-yellow-50 text-sm focus:ring-2 focus:ring-yellow-500">
                </div>

                <div>
                    <label class="block text-xs font-black text-lgu-headline uppercase tracking-wide mb-2">
                        <i class="fa-solid fa-align-left text-indigo-500 mr-2"></i>Description
                    </label>
                    <textarea id="description" name="description" rows="4" 
                              class="w-full p-3 bg-slate-50 border-2 border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 text-sm resize-none"
                              placeholder="Enter seminar description..."></textarea>
                </div>

                <div>
                    <label class="block text-xs font-black text-emerald-600 mb-3 uppercase tracking-wide">
                        <i class="fa-solid fa-images mr-2"></i>Banner Options
                    </label>
                    <div class="grid grid-cols-5 gap-3">
                        <?php $files = glob("uploads/banners/*.{jpg,jpeg,png,webp}", GLOB_BRACE);
                        foreach(array_slice($files, 0, 5) as $idx => $file): $fname = basename($file); ?>
                        <div class="relative">
                            <input type="radio" name="preset_banner" value="<?= $fname ?>" id="pre<?= $idx ?>" class="sr-only preset-radio">
                            <label for="pre<?= $idx ?>" class="block cursor-pointer border-2 border-slate-200 rounded-xl overflow-hidden transition-all hover:border-emerald-300">
                                <img src="<?= $file ?>" class="h-16 w-full object-cover">
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-black text-lgu-headline uppercase tracking-wide mb-2">
                        <i class="fa-solid fa-upload text-pink-500 mr-2"></i>Or Upload Custom Image
                    </label>
                    <input type="file" name="seminar_image" accept="image/*"
                           class="w-full text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 transition-all">
                </div>

                <div class="flex gap-3 pt-4">
                    <button type="button" onclick="closeModal()" 
                            class="flex-1 bg-slate-200 text-slate-700 px-6 py-3 rounded-xl font-bold text-sm uppercase tracking-wide hover:bg-slate-300 transition-all">
                        <i class="fa-solid fa-times mr-2"></i>Cancel
                    </button>
                    <button type="submit" name="save_seminar" 
                            class="flex-1 gradient-btn text-white px-6 py-3 rounded-xl font-bold text-sm uppercase tracking-wide shadow-xl">
                            <i class="fa-solid fa-paper-plane mr-2"></i><span id="submitBtn">Post & Notify</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- View Details Modal -->
    <div id="viewModal" class="fixed inset-0 bg-lgu-darker/30 backdrop-blur-md z-[200] hidden flex items-center justify-center p-4">
        <div class="glass-card rounded-[2.5rem] w-full max-w-4xl overflow-hidden shadow-2xl flex flex-col md:flex-row h-auto max-h-[85vh] modal-animate-in">
            <div class="w-full md:w-1/2 bg-slate-100 relative min-h-[300px] flex items-center justify-center">
                <img id="viewImg" src="" class="w-full h-full object-cover">
                <button type="button" onclick="closeViewModal()" class="md:hidden absolute top-4 right-4 w-10 h-10 rounded-full bg-black/50 text-white flex items-center justify-center z-10">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            
            <div class="p-8 md:p-12 w-full md:w-1/2 flex flex-col overflow-y-auto custom-scrollbar">
                <div class="flex items-center justify-between mb-6">
                    <span id="viewArea" class="text-[10px] font-black text-emerald-600 border-2 border-emerald-600/20 bg-emerald-50 px-3 py-1 rounded-lg uppercase tracking-widest"></span>
                    <button type="button" onclick="closeViewModal()" class="hidden md:block text-slate-300 hover:text-red-500 transition-colors">
                        <i class="fa-solid fa-circle-xmark text-2xl"></i>
                    </button>
                </div>
                
                <h2 id="viewTitle" class="text-3xl font-extrabold text-lgu-headline mb-4 leading-tight tracking-tight"></h2>
                
                <div class="space-y-3 mb-6">
                    <div class="flex items-center gap-3 text-sm">
                        <i class="fa-solid fa-calendar-days text-blue-500"></i>
                        <span id="viewDate" class="font-bold text-lgu-paragraph"></span>
                    </div>
                    <div class="flex items-center gap-3 text-sm">
                        <i class="fa-solid fa-clock text-emerald-500"></i>
                        <span id="viewTime" class="font-bold text-lgu-paragraph"></span>
                    </div>
                    <div class="flex items-center gap-3 text-sm">
                        <i class="fa-solid fa-location-dot text-red-500"></i>
                        <span id="viewLocation" class="font-bold text-lgu-paragraph"></span>
                    </div>
                </div>
                
                <div class="mb-4">
                    <h4 class="text-xs font-black text-lgu-headline uppercase tracking-wide mb-2">Description</h4>
                    <p id="viewDescription" class="text-slate-600 leading-relaxed text-sm whitespace-pre-wrap"></p>
                </div>
            </div>
        </div>
    </div>

    <script>
        function updateClock() {
            const now = new Date();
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

        function openModal() {
            document.getElementById('modalTitle').innerText = 'CREATE SEMINAR';
            document.getElementById('submitBtn').innerText = 'Post & Notify';
            document.getElementById('seminarModal').querySelector('form').reset();
            document.getElementById('seminar_id').value = '';
            document.getElementById('current_image').value = '';
            
            const modal = document.getElementById('seminarModal');
            const container = document.getElementById('modalContainer');
            modal.classList.remove('hidden');
            setTimeout(() => {
                container.classList.remove('scale-95', 'opacity-0');
                container.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function closeModal() {
            const modal = document.getElementById('seminarModal');
            const container = document.getElementById('modalContainer');
            container.classList.remove('scale-100', 'opacity-100');
            container.classList.add('scale-95', 'opacity-0');
            setTimeout(() => modal.classList.add('hidden'), 200);
        }

        function editSeminar(data) {
            document.getElementById('modalTitle').innerText = 'UPDATE SEMINAR';
            document.getElementById('submitBtn').innerText = 'Update & Notify';
            document.getElementById('seminar_id').value = data.seminar_id;
            document.getElementById('title').value = data.seminar_title;
            document.getElementById('date').value = data.seminar_date;
            document.getElementById('start').value = data.start_time;
            document.getElementById('end').value = data.end_time;
            document.getElementById('area').value = data.target_area;
            document.getElementById('description').value = data.description;
            document.getElementById('current_image').value = data.seminar_image_url;
            
            const locSelect = document.getElementById('location_select');
            if(['Covered Court', 'Multi-purpose Hall'].includes(data.location)) {
                locSelect.value = data.location;
            } else {
                locSelect.value = 'Other';
                document.getElementById('location_other').value = data.location;
            }
            toggleLocation(locSelect.value);
            
            openModal();
        }

        function viewDetails(data) {
            document.getElementById('viewTitle').innerText = data.seminar_title;
            document.getElementById('viewDate').innerText = new Date(data.seminar_date).toLocaleDateString('en-US', { 
                weekday: 'long', 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric' 
            });
            document.getElementById('viewTime').innerText = data.start_time.substring(0,5) + ' - ' + data.end_time.substring(0,5);
            document.getElementById('viewLocation').innerText = data.location;
            document.getElementById('viewArea').innerText = data.target_area;
            document.getElementById('viewDescription').innerText = data.description;
            document.getElementById('viewImg').src = data.seminar_image_url;
            
            document.getElementById('viewModal').classList.remove('hidden');
        }

        function closeViewModal() {
            document.getElementById('viewModal').classList.add('hidden');
        }

        function toggleLocation(val) {
            const el = document.getElementById('location_other');
            if(val === 'Other') { 
                el.classList.remove('hidden'); 
                el.required = true; 
            } else { 
                el.classList.add('hidden'); 
                el.required = false; 
            }
        }

        window.onclick = function(event) {
            const vModal = document.getElementById('viewModal');
            const cModal = document.getElementById('seminarModal');
            if (event.target == vModal) closeViewModal();
            if (event.target == cModal) closeModal();
        }
    </script>
</body>
</html>