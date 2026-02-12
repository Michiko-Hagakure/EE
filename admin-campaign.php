<?php
session_start();
include 'db.php'; 

// Import PHPMailer classes
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Siguraduhing tama ang path ng iyong PHPMailer files
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php"); 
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


// --- ARCHIVE / RESTORE ACTIONS ---
if (isset($_GET['archive'])) {
    $id = intval($_GET['archive']);
    $conn->query("UPDATE campaigns SET status = 'archived' WHERE id = $id");
    header("Location: admin-campaign.php"); exit();
}
if (isset($_GET['restore'])) {
    $id = intval($_GET['restore']);
    $conn->query("UPDATE campaigns SET status = 'active' WHERE id = $id");
    header("Location: admin-campaign.php"); exit();
}

// --- FORM SUBMISSION WITH EMAIL NOTIFICATION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = $_POST['type'];
    $title = $_POST['title'];
    $content = $_POST['content'] ?? '';
    $link_url = $_POST['link_url'] ?? ''; 
    $media_path = '';

    // 1. Handle File Upload
    if (isset($_FILES['media']) && $_FILES['media']['error'] === 0) {
        $target_dir = "uploads/campaigns/";
        if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);
        $media_path = $target_dir . time() . "_" . basename($_FILES["media"]["name"]);
        move_uploaded_file($_FILES["media"]["tmp_name"], $media_path);
    }

    // 2. Insert into Database
    $stmt = $conn->prepare("INSERT INTO campaigns (type, title, content, link_url, media_path, status) VALUES (?, ?, ?, ?, ?, 'active')");
    $stmt->bind_param("sssss", $type, $title, $content, $link_url, $media_path);
    
    if ($stmt->execute()) {
        // --- START EMAIL NOTIFICATION ---
        $mail = new PHPMailer(true);

        try {
            // SMTP Settings
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com'; 
            $mail->SMTPAuth   = true;
            $mail->Username   = 'lgu1.infrastructureutilities@gmail.com'; 
            $mail->Password   = 'kpyv rwvp tmxw zvoq'; 
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;
            
            // Enable debug output (CHANGE TO 0 IN PRODUCTION)
            $mail->SMTPDebug  = 2; // 0 = off, 1 = client, 2 = client and server
            $mail->Debugoutput = function($str, $level) {
                error_log("SMTP Debug: $str");
            };

            $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Capri Community Feed');
            
            // Gmail requires at least one "To" address
            $mail->addAddress('lgu1.infrastructureutilities@gmail.com', 'Admin Copy');

            // Fetch active users for BCC
            $userQuery = $conn->query("SELECT email FROM users WHERE status = 'approved'");
            $emailCount = 0;
            while ($user = $userQuery->fetch_assoc()) {
                if(!empty($user['email'])) {
                    $mail->addBCC($user['email']);
                    $emailCount++;
                }
            }

            // --- EMBED IMAGE DIRECTLY IN EMAIL ---
            $imgTag = "";
            if (!empty($media_path) && file_exists($media_path)) {
                // Add the image as an embedded attachment
                $mail->addEmbeddedImage($media_path, 'campaign_image', basename($media_path));
                // Reference it using CID (Content-ID)
                $imgTag = "<div style='margin-bottom:20px;'><img src='cid:campaign_image' style='width:100%; max-width:600px; border-radius:15px;'></div>";
            }

            // Email Content
            $mail->isHTML(true);
            $mail->Subject = "New Announcement: " . $title;
            
            $linkBtn = !empty($link_url) ? "<div style='margin-top:20px;'><a href='$link_url' style='background:#003d35; color:#ffffff; padding:12px 25px; text-decoration:none; border-radius:10px; font-weight:bold;'>VIEW FULL POST</a></div>" : "";

            $mail->Body = "
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #eee;'>
                    <h2 style='color: #003d35;'>$title</h2>
                    <p style='color: #faae2b; font-weight: bold; text-transform: uppercase; font-size: 12px;'>Category: $type</p>
                    <hr style='border: 0; border-top: 1px solid #eee; margin: 20px 0;'>
                    $imgTag
                    <p style='color: #555; line-height: 1.6;'>$content</p>
                    $linkBtn
                </div>";

            $mail->send();
            
            // Success with email count
            $_SESSION['email_success'] = "Campaign posted!";
            header("Location: admin-campaign.php?success=1"); exit();
            
        } catch (Exception $e) {
            // SHOW THE ACTUAL ERROR
            error_log("Email sending failed: " . $mail->ErrorInfo);
            $_SESSION['email_error'] = "Campaign posted but email failed: " . $mail->ErrorInfo;
            header("Location: admin-campaign.php?success=1"); exit();
        }
    } else {
        $_SESSION['db_error'] = "Database error: " . $stmt->error;
        header("Location: admin-campaign.php"); exit();
    }
}

function getActiveByType($conn, $type) {
    return $conn->query("SELECT * FROM campaigns WHERE type = '$type' AND status = 'active' ORDER BY id DESC");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Capri Feed | Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        tailwind.config = {
            theme: { extend: { colors: { 'lgu-headline': '#003d35', 'lgu-accent': '#faae2b', 'lgu-darker': '#002621' } } }
        }
    </script>
    <style>
        .glass-card { 
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        .feed-card { 
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275); 
        }
        .feed-card:hover { 
            transform: translateY(-12px) scale(1.02);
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
        .no-scrollbar::-webkit-scrollbar { display: none; }

        /* Animation para sa paglabas ng modal */
.modal-animate-in {
    animation: modalFadeIn 0.3s ease-out forwards;
}

@keyframes modalFadeIn {
    from { opacity: 0; transform: scale(0.95) translateY(10px); }
    to { opacity: 1; transform: scale(1) translateY(0); }
}

/* Custom styling para sa input focus */
.input-focus-effect {
    transition: all 0.2s ease-in-out;
}
.input-focus-effect:focus {
    box-shadow: 0 0 0 4px rgba(250, 174, 43, 0.1);
    border-color: #faae2b !important;
}

/* Para sa custom file upload */
.file-drop-area {
    border: 2px dashed #e2e8f0;
    transition: all 0.3s ease;
}
.file-drop-area:hover {
    border-color: #faae2b;
    background: #fffcf5;
}
    </style>
</head>
<body class="bg-slate-50 flex">

    <?php include 'admin-sidebar.php'; ?>

    <main class="lg:ml-72 pt-14 p-4 md:pt-6 md:p-8">

    <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
            <div class="flex items-center px-5 py-4">
                <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                    <i class="fa-solid fa-bars-staggered text-xl"></i>
                </button>

                <div class="space-y-1"> 
                    <h1 class="text-md font-bold text-white tracking-tight">
                        Announ<span class="text-lgu-accent">cements</span>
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

            <section class="hidden lg:block mb-6 lg:mt-2 lg:px-0">
                <div class="bg-lgu-headline rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-lgu-accent rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                        <div>
                            <span class="bg-lgu-accent/20 text-lgu-accent border border-lgu-accent/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Admin Panel
                            </span>
                            <h2 class="text-2xl font-extrabold mt-2 tracking-tight">
                                News <span class="text-lgu-accent">& Announcements</span> 
                            </h2>
                            <p class="text-gray-300 text-xs mt-0.5">
                                Welcome, <span class="font-bold text-white"><?php echo htmlspecialchars($user_first_name); ?></span>.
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

        <div class="max-w-4xl">
            <?php if (isset($_SESSION['email_success'])): ?>
                <div class="mb-8 p-5 bg-emerald-50 border border-emerald-100 rounded-3xl flex items-center gap-4 animate-bounce">
                    <div class="w-10 h-10 bg-emerald-500 rounded-full flex items-center justify-center text-white">
                        <i class="fa-solid fa-check"></i>
                    </div>
                    <p class="text-emerald-800 font-bold"><?php echo $_SESSION['email_success']; unset($_SESSION['email_success']); ?></p>
                </div>
            <?php endif; ?>
            </div>

        <?php 
        $sections = [
            'news' => ['label' => 'Energy News', 'icon' => 'fa-bolt'], 
            'article' => ['label' => 'Community Articles', 'icon' => 'fa-newspaper'],
            'poster' => ['label' => 'Visual Gallery', 'icon' => 'fa-image'],
            'video' => ['label' => 'Featured Videos', 'icon' => 'fa-play-circle']
        ];
        
        foreach ($sections as $type => $info): 
            $results = getActiveByType($conn, $type); 
            if ($results->num_rows > 0):
        ?>

<div class="mt-14 md:mt-8">
        <button onclick="openModal('news')" class="gradient-btn text-white px-6 py-2.5 rounded-xl font-bold text-sm flex items-center gap-2 transition-all hover:scale-105">
                    <i class="fa-solid fa-plus-circle text-base"></i>
                    <span>NEW ANNOUNCEMENT</span>
                </button>
                <br>

            <section class="mb-16">
                <div class="flex items-center gap-4 mb-8">
                    <div class="w-12 h-12 bg-white rounded-2xl shadow-sm flex items-center justify-center text-lgu-headline text-xl">
                        <i class="fa-solid <?php echo $info['icon']; ?>"></i>
                    </div>
                    <h2 class="text-2xl font-extrabold text-lgu-headline tracking-tight"><?php echo $info['label']; ?></h2>
                    <div class="h-[2px] flex-1 bg-slate-100 ml-4"></div>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-4">
                    <?php while ($item = $results->fetch_assoc()): ?>
                        <div class="feed-card group glass-card rounded-3xl overflow-hidden cursor-pointer" 
                            onclick='viewDetails(<?php echo htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8'); ?>)'>
                            
                            <div class="relative overflow-hidden aspect-video">
                                <?php if(!empty($item['media_path'])): ?>
                                    <img src="<?php echo $item['media_path']; ?>" class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110">
                                <?php else: ?>
                                    <div class="w-full h-full bg-slate-100 flex items-center justify-center text-slate-300">
                                        <i class="fa-solid fa-image text-2xl"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="p-4">
                                <div class="flex justify-between items-start mb-2">
                                    <span class="px-2 py-0.5 bg-lgu-accent/10 text-lgu-accent text-[8px] font-black uppercase tracking-widest rounded">
                                        <?php echo $item['type']; ?>
                                    </span>
                                    <span class="text-[8px] font-bold text-slate-400 uppercase tracking-widest">
                                        <?php echo date('M d', strtotime($item['created_at'])); ?>
                                    </span>
                                </div>
                                <h3 class="text-sm font-bold text-lgu-headline leading-tight mb-1 group-hover:text-lgu-accent transition-colors line-clamp-1">
                                    <?php echo $item['title']; ?>
                                </h3>
                                <p class="text-[11px] text-slate-500 leading-snug line-clamp-1">
                                    <?php echo $item['content']; ?>
                                </p>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            </section>
        <?php endif; endforeach; ?>
    </main>

    </div>

    <div id="campaignModal" class="fixed inset-0 bg-lgu-darker/30 backdrop-blur-sm z-[100] hidden flex items-center justify-center p-4">
    <div id="modalContainer" class="bg-white rounded-[2rem] w-full max-w-lg overflow-hidden shadow-2xl modal-animate-in transition-all duration-200 scale-95 opacity-0">
        <div class="px-8 py-6 border-b border-slate-100 flex justify-between items-center">
            <div>
                <h3 id="modalTitle" class="text-xl font-extrabold text-lgu-headline tracking-tight">Create Post</h3>
                <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest">Broadcast to community</p>
            </div>
            <button type="button" onclick="closeModal()" class="relative z-[110] text-slate-400 hover:text-red-500 transition-colors p-2">
                <i class="fa-solid fa-xmark text-xl pointer-events-none"></i>
            </button>
        </div>
        
        <form action="" method="POST" enctype="multipart/form-data" class="p-8 space-y-5">
            <input type="hidden" name="type" id="formType">
            
            <div>
                <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3 block">Select Category</label>
                <div class="grid grid-cols-4 gap-2">
                    <?php 
                    $cats = [
                        'news' => ['icon' => 'fa-bolt', 'label' => 'News'],
                        'article' => ['icon' => 'fa-font', 'label' => 'Article'],
                        'poster' => ['icon' => 'fa-image', 'label' => 'Poster'],
                        'video' => ['icon' => 'fa-play', 'label' => 'Video']
                    ];
                    foreach($cats as $id => $info): ?>
                        <button type="button" onclick="setType('<?php echo $id; ?>')" id="btn-<?php echo $id; ?>" 
                                class="type-btn flex flex-col items-center justify-center p-3 rounded-xl border-2 border-slate-50 transition-all gap-1">
                            <i class="fa-solid <?php echo $info['icon']; ?> text-sm"></i>
                            <span class="text-[9px] font-bold uppercase"><?php echo $info['label']; ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="space-y-4">
                <input type="text" name="title" required placeholder="Catchy Headline..." class="w-full px-5 py-3.5 bg-slate-50 border-2 border-transparent rounded-xl outline-none input-focus-effect font-bold text-slate-700">
                <input type="url" name="link_url" placeholder="External Link (Optional)" class="w-full px-5 py-3.5 bg-slate-50 border-2 border-transparent rounded-xl outline-none input-focus-effect text-sm">
                <textarea name="content" rows="3" placeholder="Tell the community..." class="w-full px-5 py-3.5 bg-slate-50 border-2 border-transparent rounded-xl outline-none input-focus-effect text-sm text-slate-600 resize-none"></textarea>

                <div class="relative">
                    <label class="file-drop-area flex flex-col items-center justify-center w-full py-4 rounded-xl cursor-pointer">
                        <span class="text-[11px] font-bold text-slate-400 uppercase">Add Cover Photo</span>
                        <input type="file" name="media" accept="image/*" class="hidden" onchange="updateFileName(this)" />
                        <span id="fileNameDisplay" class="text-[9px] text-lgu-accent mt-1 font-bold"></span>
                    </label>
                </div>
            </div>

            <button type="submit" class="w-full bg-lgu-headline text-white font-black py-4 rounded-xl shadow-lg hover:bg-black transition-all uppercase tracking-widest text-xs">
                Publish Now <i class="fa-solid fa-paper-plane ml-2"></i>
            </button>
        </form>
    </div>
</div>

<div id="viewModal" class="fixed inset-0 bg-lgu-darker/30 backdrop-blur-md z-[200] hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-[2.5rem] w-full max-w-4xl overflow-hidden shadow-2xl flex flex-col md:flex-row h-auto max-h-[85vh] modal-animate-in">
        <div id="viewHeader" class="w-full md:w-1/2 bg-slate-100 relative min-h-[300px] flex items-center justify-center">
    <img id="viewImg" src="" class="w-full h-full object-cover">
    
    <iframe id="viewIframe" class="w-full h-full hidden" frameborder="0" allowfullscreen allow="autoplay; encrypted-media"></iframe>

    <button type="button" onclick="closeViewModal()" class="md:hidden absolute top-4 right-4 w-10 h-10 rounded-full bg-black/50 text-white flex items-center justify-center z-10">
        <i class="fa-solid fa-xmark"></i>
    </button>
</div>
        
        <div class="p-8 md:p-12 w-full md:w-1/2 flex flex-col overflow-y-auto custom-scrollbar">
            <div class="flex items-center justify-between mb-6">
                <span id="viewType" class="text-[10px] font-black text-lgu-accent border-2 border-lgu-accent/20 px-3 py-1 rounded-lg uppercase tracking-widest"></span>
                <button type="button" onclick="closeViewModal()" class="hidden md:block text-slate-300 hover:text-red-500 transition-colors">
                    <i class="fa-solid fa-circle-xmark text-2xl"></i>
                </button>
            </div>
            <h2 id="viewTitle" class="text-3xl font-extrabold text-lgu-headline mb-4 leading-tight tracking-tight"></h2>
            <div id="viewDate" class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-6"></div>
            <p id="viewContent" class="text-slate-600 leading-relaxed text-sm mb-8 whitespace-pre-wrap flex-grow"></p>
            <a id="viewLink" href="#" target="_blank" class="text-center bg-slate-900 text-white px-6 py-4 rounded-xl font-bold text-[11px] uppercase tracking-widest hover:bg-lgu-headline transition-all">
                View Full Source <i class="fa-solid fa-arrow-up-right-from-square ml-2"></i>
            </a>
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

    function openModal(type) {
        const modal = document.getElementById('campaignModal');
        const container = document.getElementById('modalContainer');
        setType(type);
        modal.classList.remove('hidden');
        // Konting delay para sa animation
        setTimeout(() => {
            if(container) {
                container.classList.remove('scale-95', 'opacity-0');
                container.classList.add('scale-100', 'opacity-100');
            }
        }, 10);
    }

    function closeModal() {
        const modal = document.getElementById('campaignModal');
        const container = document.getElementById('modalContainer');
        if(container) {
            container.classList.remove('scale-100', 'opacity-100');
            container.classList.add('scale-95', 'opacity-0');
        }
        setTimeout(() => {
            modal.classList.add('hidden');
        }, 200);
    }

    function setType(type) {
        const formTypeInput = document.getElementById('formType');
        if(formTypeInput) formTypeInput.value = type;
        
        const modalTitle = document.getElementById('modalTitle');
        if(modalTitle) modalTitle.innerText = "CREATE " + type.toUpperCase();
        
        document.querySelectorAll('.type-btn').forEach(btn => {
            btn.classList.remove('border-lgu-accent', 'bg-lgu-accent/5', 'text-lgu-accent', 'shadow-sm');
            btn.classList.add('border-slate-50', 'text-slate-400');
        });
        
        const activeBtn = document.getElementById('btn-' + type);
        if(activeBtn) {
            activeBtn.classList.remove('border-slate-50', 'text-slate-400');
            activeBtn.classList.add('border-lgu-accent', 'bg-lgu-accent/5', 'text-lgu-accent', 'shadow-sm');
        }
    }

    function viewDetails(item) {
    document.getElementById('viewTitle').innerText = item.title;
    document.getElementById('viewContent').innerText = item.content;
    document.getElementById('viewType').innerText = item.type;
    document.getElementById('viewDate').innerText = "Posted " + item.created_at;
    
    const img = document.getElementById('viewImg');
    const iframe = document.getElementById('viewIframe');
    const header = document.getElementById('viewHeader');

    // Reset visibility
    img.classList.add('hidden');
    iframe.classList.add('hidden');
    iframe.src = ""; // Stop any playing video

    if (item.type === 'video' && item.link_url) {
        header.classList.remove('hidden');
        let videoUrl = item.link_url;

        // Auto-convert YouTube watch links to embed links
        if (videoUrl.includes('youtube.com/watch?v=')) {
            videoUrl = videoUrl.replace('watch?v=', 'embed/');
        } else if (videoUrl.includes('youtu.be/')) {
            videoUrl = videoUrl.replace('youtu.be/', 'youtube.com/embed/');
        }

        iframe.src = videoUrl;
        iframe.classList.remove('hidden');
    } else if (item.media_path) {
        header.classList.remove('hidden');
        img.src = item.media_path;
        img.classList.remove('hidden');
    } else {
        header.classList.add('hidden');
    }

    // Handle the "View Full Source" button
    const linkBtn = document.getElementById('viewLink');
    if(item.link_url) {
        linkBtn.href = item.link_url;
        linkBtn.classList.remove('hidden');
    } else {
        linkBtn.classList.add('hidden');
    }

    document.getElementById('viewModal').classList.remove('hidden');
}

function closeViewModal() {
    // Crucial: Clear the iframe source so the music/video stops playing when closed
    document.getElementById('viewIframe').src = "";
    document.getElementById('viewModal').classList.add('hidden');
}

    function updateFileName(input) {
        const display = document.getElementById('fileNameDisplay');
        if (input.files && input.files[0]) {
            display.innerText = "File: " + input.files[0].name;
        }
    }

    // Isara ang modal kapag clinick ang labas (background)
    window.onclick = function(event) {
        const vModal = document.getElementById('viewModal');
        const cModal = document.getElementById('campaignModal');
        if (event.target == vModal) closeViewModal();
        if (event.target == cModal) closeModal();
    }
</script>
</body>
</html>