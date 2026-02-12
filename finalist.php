<?php
session_start();
include 'db.php';

// --- PHPMailer Classes ---
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Using your specified paths
require 'vendor/autoload.php'; 
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php"); exit();
}

$admin_id = $_SESSION['user_id'];
$adminName = 'Admin User'; // Default fallback name

// Fetch Admin Data (Name)
$stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
if ($userRow = $result->fetch_assoc()) {
    $adminName = $userRow['first_name'] . ' ' . $userRow['last_name'];
    $user_first_name = $userRow['first_name'];
}
$stmt->close();

// --- 1. ACTION: SEND EMAIL NOTIFICATION (Individual or All) ---
if (isset($_POST['send_reward_notif'])) {
    $target_id = $_POST['submission_id'] ?? null; // Null if 'Send All'
    $filter_challenge = $_GET['f_challenge'] ?? 'ALL';

    // Fetch winners to notify
    $query_str = "SELECT u.email, u.first_name, u.last_name, cs.ranking, c.title 
                  FROM challenge_submissions cs 
                  JOIN users u ON cs.user_id = u.user_id 
                  JOIN challenges c ON cs.challenge_id = c.challenge_id 
                  WHERE cs.ranking IS NOT NULL AND cs.judging_status = 'Finalist'";
    
    if ($target_id) {
        $query_str .= " AND cs.submission_id = " . intval($target_id);
    } elseif ($filter_challenge !== 'ALL') {
        $query_str .= " AND cs.challenge_id = " . intval($filter_challenge);
    }

    $recipients = $conn->query($query_str);

    if ($recipients->num_rows > 0) {
        while ($row = $recipients->fetch_assoc()) {
            $mail = new PHPMailer(true);
            try {
                // Your SMTP Settings
                $mail->isSMTP();
                $mail->Host       = 'smtp.gmail.com';
                $mail->SMTPAuth   = true;
                $mail->Username   = 'lgu1.infrastructureutilities@gmail.com';
                $mail->Password   = 'kpyv rwvp tmxw zvoq';
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;

                $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Community Action for Conservation');
                $mail->addAddress($row['email'], $row['first_name'] . ' ' . $row['last_name']);
                $mail->isHTML(true);

                $mail->Subject = ' Claim Your Challenge Reward - ' . $row['title'];
                
                $mail->Body = "
                    <div style='font-family: Arial, sans-serif; border: 2px solid #064e3b; padding: 20px; border-radius: 15px;'>
                        <h2 style='color: #064e3b;'>Congratulations, " . $row['first_name'] . "!</h2>
                        <p>You have been ranked <strong># " . $row['ranking'] . "</strong> in the <b>" . $row['title'] . "</b>.</p>
                        <p>We highly appreciate your consistent efforts in energy conservation. Your participation helps our community move toward a sustainable future.</p>
                        <hr style='border: 0; border-top: 1px solid #eee;'>
                        <p><strong>How to claim:</strong></p>
                        <p>Please visit the <b>Barangay Hall</b> to claim your reward. Kindly bring a valid ID for verification.</p>
                        <br>
                        <p>Best Regards,</p>
                        <p><strong>Energy Efficiency Team</strong></p>
                        <p style='font-size: 10px; color: #999;'>This is a system-generated notification regarding your reward distribution.</p>
                    </div>";

                $mail->send();
            } catch (Exception $e) {
                error_log("Mail Error for " . $row['email'] . ": " . $mail->ErrorInfo);
            }
        }
    }
    header("Location: finalist.php?notified=1&view=" . ($_GET['view'] ?? 'rewards') . "&f_challenge=" . ($filter_challenge));
    exit();
}

// --- 2. ACTION: SET WINNER RANKING ---
if(isset($_POST['set_rank'])) {
    $sid = $_POST['submission_id'];
    $rank = $_POST['rank_selection']; 
    $cid = $_POST['challenge_id'];
    if(!empty($rank)) {
        $conn->query("UPDATE challenge_submissions SET ranking = NULL WHERE challenge_id = '$cid' AND ranking = '$rank'");
        $conn->query("UPDATE challenge_submissions SET ranking = '$rank' WHERE submission_id = '$sid'");
    } else {
        $conn->query("UPDATE challenge_submissions SET ranking = NULL WHERE submission_id = '$sid'");
    }
    $f_url = isset($_GET['f_challenge']) ? "&f_challenge=".$_GET['f_challenge'] : "";
    header("Location: finalist.php?ranked=1".$f_url); exit();
}

// --- 3. ACTION: MARK AS REWARDED + UPLOAD PROOF ---
if (isset($_POST['mark_rewarded'])) {
    $sid = $_POST['submission_id'];
    $img1 = ""; $img2 = "";
    if (!empty($_FILES['proof1']['name'])) {
        $img1 = time() . "_proof1_" . $_FILES['proof1']['name'];
        move_uploaded_file($_FILES['proof1']['tmp_name'], "uploads/reward_proofs/" . $img1);
    }
    if (!empty($_FILES['proof2']['name'])) {
        $img2 = time() . "_proof2_" . $_FILES['proof2']['name'];
        move_uploaded_file($_FILES['proof2']['tmp_name'], "uploads/reward_proofs/" . $img2);
    }
    $stmt = $conn->prepare("UPDATE challenge_submissions SET is_rewarded = 1, reward_claimed_at = NOW(), reward_photo_1 = ?, reward_photo_2 = ? WHERE submission_id = ?");
    $stmt->bind_param("ssi", $img1, $img2, $sid);
    $stmt->execute();
    $f_url = isset($_GET['f_challenge']) ? "&f_challenge=".$_GET['f_challenge'] : "";
    header("Location: finalist.php?rewarded=1&view=rewards".$f_url); exit();
}

// --- DATA FETCHING ---
$view_mode = $_GET['view'] ?? 'judging';
$filter_challenge = $_GET['f_challenge'] ?? 'ALL';
$challenge_list = $conn->query("SELECT challenge_id, title FROM challenges ORDER BY created_at DESC");

$where_clause = "WHERE cs.judging_status = 'Finalist'";
if ($filter_challenge !== 'ALL') { $where_clause .= " AND cs.challenge_id = " . intval($filter_challenge); }

$finalists = $conn->query("SELECT cs.*, u.first_name, u.last_name, u.email, u.area, c.title as challenge_name, c.is_finalized 
                           FROM challenge_submissions cs 
                           JOIN users u ON cs.user_id = u.user_id 
                           JOIN challenges c ON cs.challenge_id = c.challenge_id 
                           $where_clause
                           ORDER BY cs.ranking IS NULL, cs.ranking ASC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo $view_mode == 'rewards' ? '🎁 Reward Distribution' : '🏆 Finalist Management'; ?> - Admin Panel</title>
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
        .gradient-header {
            background: linear-gradient(135deg, #064e3b 0%, #065f46 100%);
        }
        .stat-card {
            position: relative;
            overflow: hidden;
        }
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 100px;
            height: 100px;
            background: radial-gradient(circle, rgba(251,191,36,0.1) 0%, transparent 70%);
        }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 font-sans min-h-screen flex overflow-x-hidden">

    <?php include('admin-sidebar.php'); ?>
    
    <main class="flex-1 lg:ml-72 p-4 lg:p-6 lg:pt-2 space-y-6 mt-[90px] lg:mt-0">
        
        <!-- Mobile Header -->
        <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
            <div class="flex items-center px-5 py-4">
                <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                    <i class="fa-solid fa-bars-staggered text-xl"></i>
                </button>

                <div class="space-y-1"> 
                    <h1 class="text-md font-bold text-white tracking-tight">
                        Finalist<span class="text-lgu-accent">Rewarding</span>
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

        <!-- Success Notifications -->
        <?php if(isset($_GET['ranked'])): ?>
            <div class="bg-emerald-50 border-l-4 border-emerald-500 p-4 rounded-xl shadow-sm animate-in slide-in-from-top">
                <div class="flex items-center">
                    <i class="fas fa-check-circle text-emerald-500 text-xl mr-3"></i>
                    <p class="text-emerald-800 font-bold text-sm">Ranking updated successfully!</p>
                </div>
            </div>
        <?php endif; ?>

        <?php if(isset($_GET['rewarded'])): ?>
            <div class="bg-emerald-50 border-l-4 border-emerald-500 p-4 rounded-xl shadow-sm animate-in slide-in-from-top">
                <div class="flex items-center">
                    <i class="fas fa-gift text-emerald-500 text-xl mr-3"></i>
                    <p class="text-emerald-800 font-bold text-sm">Reward distribution recorded with proof!</p>
                </div>
            </div>
        <?php endif; ?>

        <?php if(isset($_GET['notified'])): ?>
            <div class="bg-blue-50 border-l-4 border-blue-500 p-4 rounded-xl shadow-sm animate-in slide-in-from-top">
                <div class="flex items-center">
                    <i class="fas fa-envelope text-blue-500 text-xl mr-3"></i>
                    <p class="text-blue-800 font-bold text-sm">Email notifications sent successfully!</p>
                </div>
            </div>
        <?php endif; ?>

        <section class="hidden md:block mb-6 pt-0 lg:mt-0">
                <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                        <div>
                            <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Admin Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Finalist <span class="text-[#faae2b]">Rewarding</span>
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

        <!-- Main Header Section -->
        <div class="gradient-header rounded-[2.5rem] shadow-xl p-6 border-b-4 border-lgu-accent">
            <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-lgu-accent/20 rounded-2xl flex items-center justify-center">
                        <i class="fas <?php echo $view_mode == 'rewards' ? 'fa-gift' : 'fa-trophy'; ?> text-2xl text-lgu-accent"></i>
                    </div>
                    <div>
                        <h1 class="text-xl lg:text-2xl font-black uppercase italic text-white tracking-tight">
                            <?php echo $view_mode == 'rewards' ? 'Reward Distribution' : 'Top 10 Judging'; ?>
                        </h1>
                        <p class="text-emerald-200 font-bold uppercase text-[9px] tracking-wide">
                            <?php echo $view_mode == 'rewards' ? 'Transparency & Proof' : 'Rank & Evaluate'; ?>
                        </p>
                    </div>
                </div>
                
                <div class="flex flex-wrap gap-3 items-center">
                    <!-- Filter Dropdown -->
                    <form method="GET" class="inline-flex">
                        <input type="hidden" name="view" value="<?php echo $view_mode; ?>">
                        <select name="f_challenge" onchange="this.form.submit()" 
                                class="px-6 py-3.5 bg-white/90 border-0 rounded-xl font-black text-[11px] text-lgu-headline uppercase cursor-pointer hover:bg-white transition-all shadow-md min-w-[200px]">
                            <option value="ALL">🏆 All Challenges</option>
                            <?php 
                            $challenge_list->data_seek(0);
                            while($cl = $challenge_list->fetch_assoc()): 
                            ?>
                                <option value="<?php echo $cl['challenge_id']; ?>" <?php echo ($filter_challenge == $cl['challenge_id']) ? 'selected' : ''; ?>>
                                    <?php echo strtoupper($cl['title']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </form>

                    <?php if($view_mode == 'rewards'): ?>
                    <form method="POST" onsubmit="return confirm('Send email notifications to all filtered winners?')">
                        <button name="send_reward_notif" class="bg-blue-600 text-white px-5 py-3 rounded-xl font-black text-[10px] uppercase shadow-lg hover:bg-blue-500 transition-all hover:scale-105">
                            <i class="fa fa-paper-plane mr-2"></i> Notify All
                        </button>
                    </form>
                    <?php endif; ?>
                    
                    <a href="finalist.php?view=<?php echo $view_mode == 'rewards' ? 'judging' : 'rewards'; ?>&f_challenge=<?php echo $filter_challenge; ?>" 
                       class="bg-lgu-accent text-lgu-headline px-5 py-3 rounded-xl font-black text-[10px] uppercase shadow-lg hover:bg-yellow-400 transition-all hover:scale-105">
                        <i class="fa <?php echo $view_mode == 'rewards' ? 'fa-gavel' : 'fa-gift'; ?> mr-2"></i>
                        <?php echo $view_mode == 'rewards' ? 'Judging' : 'Rewards'; ?>
                    </a>
                </div>
            </div>
        </div>

        <!-- Stats Overview (for rewards view) -->
        <?php if($view_mode == 'rewards'): 
            $total_winners = $conn->query("SELECT COUNT(*) as count FROM challenge_submissions WHERE judging_status = 'Finalist' AND ranking IS NOT NULL")->fetch_assoc()['count'];
            $rewarded_count = $conn->query("SELECT COUNT(*) as count FROM challenge_submissions WHERE judging_status = 'Finalist' AND is_rewarded = 1")->fetch_assoc()['count'];
            $pending_count = $total_winners - $rewarded_count;
        ?>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 lg:gap-6">
            <div class="stat-card bg-white rounded-[2rem] p-6 shadow-md border border-emerald-900">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-[9px] font-black uppercase text-slate-400 tracking-wide">Total Winners</p>
                        <h3 class="text-3xl font-black text-lgu-headline mt-1"><?php echo $total_winners; ?></h3>
                    </div>
                    <div class="w-14 h-14 bg-blue-50 rounded-2xl flex items-center justify-center">
                        <i class="fas fa-trophy text-2xl text-blue-500"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card bg-white rounded-[2rem] p-6 shadow-md border border-emerald-900">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-[9px] font-black uppercase text-slate-400 tracking-wide">Rewarded</p>
                        <h3 class="text-3xl font-black text-emerald-600 mt-1"><?php echo $rewarded_count; ?></h3>
                    </div>
                    <div class="w-14 h-14 bg-emerald-50 rounded-2xl flex items-center justify-center">
                        <i class="fas fa-check-circle text-2xl text-emerald-500"></i>
                    </div>
                </div>
            </div>
            
            <div class="stat-card bg-white rounded-[2rem] p-6 shadow-md border border-emerald-900">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-[9px] font-black uppercase text-slate-400 tracking-wide">Pending</p>
                        <h3 class="text-3xl font-black text-amber-600 mt-1"><?php echo $pending_count; ?></h3>
                    </div>
                    <div class="w-14 h-14 bg-amber-50 rounded-2xl flex items-center justify-center">
                        <i class="fas fa-clock text-2xl text-amber-500"></i>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Finalist Cards Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 lg:gap-6">
            <?php if($finalists->num_rows > 0): 
                while($f = $finalists->fetch_assoc()): 
            ?>
                
                <?php if($view_mode == 'judging'): ?>
                <!-- JUDGING MODE CARD -->
                <div class="bg-white rounded-[2rem] shadow-md border-2 <?php echo $f['ranking'] ? 'border-lgu-accent' : 'border-slate-100'; ?> p-6 hover:shadow-xl transition-all">
                    <!-- Challenge Badge -->
                    <div class="flex items-center justify-between mb-4">
                        <span class="bg-emerald-50 text-emerald-700 px-3 py-1.5 rounded-xl font-black text-[9px] uppercase tracking-wide border border-emerald-100">
                            <i class="fas fa-flag mr-1"></i> <?php echo $f['challenge_name']; ?>
                        </span>
                        <?php if($f['ranking']): ?>
                        <span class="bg-lgu-accent text-lgu-headline px-3 py-1.5 rounded-xl font-black text-[9px] uppercase">
                            <i class="fas fa-medal mr-1"></i> #<?php echo $f['ranking']; ?>
                        </span>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Participant Info -->
                    <div class="mb-4">
                        <h2 class="text-lg font-black uppercase text-lgu-headline"><?php echo $f['first_name']." ".$f['last_name']; ?></h2>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wide">
                            <i class="fas fa-map-marker-alt mr-1"></i> <?php echo $f['area']; ?>
                        </p>
                    </div>
                    
                    <!-- Video Preview -->
                    <video class="w-full h-48 rounded-[1.5rem] bg-black mb-4 shadow-md border-2 border-slate-100" controls>
                        <source src="uploads/challenges/<?php echo $f['proof_attachment']; ?>" type="video/mp4">
                    </video>
                    
                    <!-- Ranking Form -->
                    <form method="POST" class="flex gap-3">
                        <input type="hidden" name="submission_id" value="<?php echo $f['submission_id']; ?>">
                        <input type="hidden" name="challenge_id" value="<?php echo $f['challenge_id']; ?>">
                        <select name="rank_selection" class="flex-1 p-3.5 bg-slate-50 border-2 border-slate-100 rounded-xl font-black text-[11px] text-lgu-headline uppercase hover:border-lgu-accent transition-all">
                            <option value="">⭐ Unranked</option>
                            <?php for($i=1; $i<=10; $i++): ?>
                                <option value="<?php echo $i; ?>" <?php echo ($f['ranking']==$i?'selected':''); ?>>
                                    🏆 Top <?php echo $i; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                        <button name="set_rank" class="bg-lgu-headline text-white px-6 rounded-xl font-black uppercase text-[10px] hover:bg-emerald-600 transition-all shadow-md">
                            <i class="fas fa-save mr-1"></i> Save
                        </button>
                    </form>
                </div>

                <?php elseif($f['ranking']): ?>
                <!-- REWARD MODE CARD (only show ranked winners) -->
                <div class="bg-white rounded-[2rem] shadow-md border-2 <?php echo $f['is_rewarded'] ? 'border-emerald-400' : 'border-amber-200'; ?> p-6 hover:shadow-xl transition-all">
                    <!-- Header with Rank & Email -->
                    <div class="flex justify-between items-start mb-4">
                        <div>
                            <span class="inline-block bg-gradient-to-r from-yellow-400 to-amber-500 text-white px-3 py-1.5 rounded-xl font-black text-[10px] uppercase shadow-md mb-2">
                                <i class="fas fa-crown mr-1"></i> Rank #<?php echo $f['ranking']; ?>
                            </span>
                            <h2 class="text-lg font-black uppercase text-lgu-headline"><?php echo $f['first_name']." ".$f['last_name']; ?></h2>
                            <p class="text-[10px] font-bold text-slate-400 uppercase">
                                <i class="fas fa-map-marker-alt mr-1"></i> <?php echo $f['area']; ?>
                            </p>
                        </div>
                        <form method="POST">
                            <input type="hidden" name="submission_id" value="<?php echo $f['submission_id']; ?>">
                            <button name="send_reward_notif" 
                                    class="w-10 h-10 bg-blue-50 hover:bg-blue-100 rounded-xl flex items-center justify-center transition-all group border border-blue-100" 
                                    title="Send email notification">
                                <i class="fas fa-envelope text-blue-500 group-hover:scale-110 transition-transform"></i>
                            </button>
                        </form>
                    </div>

                    <!-- Challenge Info -->
                    <div class="bg-slate-50 rounded-xl p-3 mb-4 border border-slate-100">
                        <p class="text-[9px] font-black text-slate-400 uppercase mb-1">Challenge</p>
                        <p class="text-[11px] font-black text-lgu-headline uppercase"><?php echo $f['challenge_name']; ?></p>
                    </div>

                    <?php if($f['is_rewarded']): ?>
                        <!-- Reward Proof Display -->
                        <div class="space-y-3">
                            <div class="flex items-center gap-2 text-emerald-600 mb-3">
                                <i class="fas fa-check-circle text-lg"></i>
                                <span class="text-[10px] font-black uppercase">Reward Distributed</span>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div class="relative group">
                                    <img src="uploads/reward_proofs/<?php echo $f['reward_photo_1']; ?>" 
                                         class="w-full h-32 object-cover rounded-xl border-2 border-emerald-200 shadow-sm hover:shadow-md transition-all cursor-pointer" 
                                         onclick="window.open(this.src, '_blank')">
                                    <div class="absolute inset-0 bg-black/0 group-hover:bg-black/10 rounded-xl transition-all"></div>
                                </div>
                                <?php if($f['reward_photo_2']): ?>
                                <div class="relative group">
                                    <img src="uploads/reward_proofs/<?php echo $f['reward_photo_2']; ?>" 
                                         class="w-full h-32 object-cover rounded-xl border-2 border-emerald-200 shadow-sm hover:shadow-md transition-all cursor-pointer" 
                                         onclick="window.open(this.src, '_blank')">
                                    <div class="absolute inset-0 bg-black/0 group-hover:bg-black/10 rounded-xl transition-all"></div>
                                </div>
                                <?php endif; ?>
                            </div>
                            <p class="text-[9px] text-slate-400 font-bold text-center mt-2">
                                <i class="far fa-clock mr-1"></i> 
                                Claimed: <?php echo date('M d, Y', strtotime($f['reward_claimed_at'])); ?>
                            </p>
                        </div>
                    <?php else: ?>
                        <!-- Reward Distribution Form -->
                        <div class="bg-amber-50 border-2 border-amber-200 rounded-xl p-4">
                            <div class="flex items-center gap-2 text-amber-600 mb-3">
                                <i class="fas fa-exclamation-triangle"></i>
                                <span class="text-[10px] font-black uppercase">Pending Distribution</span>
                            </div>
                            <form method="POST" enctype="multipart/form-data" class="space-y-3">
                                <input type="hidden" name="submission_id" value="<?php echo $f['submission_id']; ?>">
                                
                                <div>
                                    <label class="text-[9px] font-black text-slate-500 uppercase block mb-1.5">
                                        <i class="fas fa-camera mr-1"></i> Proof Photo 1 *
                                    </label>
                                    <input type="file" name="proof1" accept="image/*" required
                                           class="w-full text-[10px] font-bold text-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-lgu-headline file:text-white file:font-black file:uppercase file:text-[9px] hover:file:bg-emerald-600 transition-all">
                                </div>
                                
                                <div>
                                    <label class="text-[9px] font-black text-slate-500 uppercase block mb-1.5">
                                        <i class="fas fa-camera mr-1"></i> Proof Photo 2 (Optional)
                                    </label>
                                    <input type="file" name="proof2" accept="image/*"
                                           class="w-full text-[10px] font-bold text-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:bg-slate-400 file:text-white file:font-black file:uppercase file:text-[9px] hover:file:bg-slate-500 transition-all">
                                </div>
                                
                                <button name="mark_rewarded" 
                                        class="w-full bg-emerald-600 text-white py-3.5 rounded-xl font-black uppercase text-[10px] shadow-lg hover:bg-emerald-500 hover:scale-105 transition-all">
                                    <i class="fas fa-hand-holding-heart mr-2"></i> Confirm Handover & Upload Proof
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
            <?php endwhile; else: ?>
                <!-- Empty State -->
                <div class="col-span-full">
                    <div class="bg-white rounded-[2rem] p-12 text-center shadow-sm border border-slate-100">
                        <div class="w-20 h-20 bg-slate-100 rounded-full flex items-center justify-center mx-auto mb-4">
                            <i class="fas fa-inbox text-4xl text-slate-300"></i>
                        </div>
                        <h3 class="text-xl font-black text-slate-400 uppercase mb-2">No Finalists Found</h3>
                        <p class="text-sm text-slate-400 font-medium">Try adjusting your filters or check back later.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    </main>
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