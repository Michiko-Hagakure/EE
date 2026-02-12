<?php
session_start();
date_default_timezone_set('Asia/Manila'); 

include 'db.php'; 

// PHPMailer requirements
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require 'vendor/autoload.php'; 
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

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
$error_msg = "";

// --- 1. HANDLE ADMIN ACTION (APPROVE/REJECT) ---
if (isset($_POST['admin_action'])) {
    $request_id = $_POST['request_id'];
    $action = $_POST['action_type']; 
$feedback = !empty($_POST['admin_feedback']) ? htmlspecialchars($_POST['admin_feedback']) : "Your request has been processed by the admin.";
    // Fetch Request, Resident Data, and Email
    $req_stmt = $conn->prepare("SELECT c.*, u.email, u.first_name, u.last_name FROM correction_details c JOIN users u ON c.user_id = u.user_id WHERE c.request_id = ?");
    $req_stmt->bind_param("i", $request_id);
    $req_stmt->execute();
    $req = $req_stmt->get_result()->fetch_assoc();

    if ($req) {
        $user_email = $req['email'];
        $user_fullname = $req['first_name'] . ' ' . $req['last_name'];
        $requested_data = json_decode($req['requested_data'], true);

        $conn->begin_transaction();
        try {
            if ($action === 'approved') {
                $allowed = ['first_name', 'middle_name', 'last_name', 'birthdate', 'house_number', 'street', 'area'];
                foreach ($requested_data as $column => $values) {
                    // Update using the 'new' key from the nested JSON comparison structure
                    if (is_array($values) && in_array($column, $allowed) && $values['new'] !== $values['old']) {
                        $upd = $conn->prepare("UPDATE users SET $column = ? WHERE user_id = ?");
                        $upd->bind_param("si", $values['new'], $req['user_id']);
                        $upd->execute();
                    }
                }
            }
            
            // Update the correction request status
            $status_upd = $conn->prepare("UPDATE correction_details SET status = ?, admin_feedback = ? WHERE request_id = ?");
            $status_upd->bind_param("ssi", $action, $feedback, $request_id);
            $status_upd->execute();
            
            $conn->commit();

            // PHPMailer Notification
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host = 'smtp.gmail.com';
                $mail->SMTPAuth = true;
                $mail->Username = 'lgu1.infrastructureutilities@gmail.com';
                $mail->Password = 'kpyv rwvp tmxw zvoq';
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port = 587;

                $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'LGU Admin');
                $mail->addAddress($user_email);

                $mail->isHTML(true);
                $mail->Subject = 'Profile Correction Request: ' . ucfirst($action);
                
                $status_color = ($action === 'approved') ? '#10b981' : '#ef4444';
                
                $mail->Body = "
                    <div style='font-family: sans-serif; padding: 20px; color: #334155;'>
                        <div style='background: $status_color; color: white; padding: 15px; border-radius: 10px; text-align: center;'>
                            <h2 style='margin: 0;'>Request " . ucfirst($action) . "</h2>
                        </div>
                        <p style='margin-top: 20px;'>Dear <strong>$user_fullname</strong>,</p>
                        <p>Your request for profile correction has been reviewed by the admin.</p>
                        <p><strong>Admin Feedback:</strong> $feedback</p>
                        <hr style='border: 0; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                        <p style='font-size: 11px; color: #94a3b8;'>Processed on: " . date('F d, Y h:i A') . "</p>
                    </div>";

                $mail->send();
            } catch (Exception $e) {
                // Email error (silent)
            }

            $success_msg = "Request marked as " . $action . " and email sent.";
        } catch (Exception $e) {
            $conn->rollback();
            $error_msg = "Error: " . $e->getMessage();
        }
    }
}

// --- 2. FETCH DATA FOR TABLES ---

// Filter Logic for History
$f_area = $_GET['area'] ?? '';
$f_month = $_GET['month'] ?? '';
$f_year = $_GET['year'] ?? '';

$query_str = "SELECT c.*, u.first_name, u.last_name, u.area as user_area 
              FROM correction_details c 
              JOIN users u ON c.user_id = u.user_id 
              WHERE c.status IN ('approved', 'rejected')";

$params = [];
$types = "";

if ($f_area != '') {
    $query_str .= " AND u.area = ?";
    $params[] = $f_area;
    $types .= "s";
}
if ($f_month != '') {
    $query_str .= " AND MONTH(c.created_at) = ?";
    $params[] = $f_month;
    $types .= "i";
}
if ($f_year != '') {
    $query_str .= " AND YEAR(c.created_at) = ?";
    $params[] = $f_year;
    $types .= "i";
}

$query_str .= " ORDER BY c.request_id DESC";
$hist_stmt = $conn->prepare($query_str);

if ($params) {
    $hist_stmt->bind_param($types, ...$params);
}
$hist_stmt->execute();
$history = $hist_stmt->get_result();
// --- ADD THIS ABOVE THE <!DOCTYPE html> ---
// Fetch unique years from database for the filter
$years_query = $conn->query("SELECT DISTINCT YEAR(created_at) as yr FROM correction_details WHERE status IN ('approved', 'rejected') ORDER BY yr DESC");

// Fetch unique months from database for the filter
$months_query = $conn->query("SELECT DISTINCT MONTH(created_at) as mon FROM correction_details WHERE status IN ('approved', 'rejected') ORDER BY mon ASC");
// Fetch Pending Requests
$pending = $conn->query("SELECT c.*, u.first_name, u.last_name, u.area 
                        FROM correction_details c 
                        JOIN users u ON c.user_id = u.user_id 
                        WHERE c.status = 'pending' 
                        ORDER BY c.created_at DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin | Management</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'lgu-bg': '#f8fafc',
                        'lgu-headline': '#003d35',
                        'lgu-darker': '#002924',
                        'lgu-accent': '#faae2b',
                        'lgu-text-dim': '#94a3b8',
                        'lgu-logout': '#c4221c',
                    },
                    boxShadow: {
                        'glow': '0 0 15px -3px rgba(250, 174, 43, 0.4)',
                    }
                }
            }
        }
    </script>
    <style>
        /* Pinapantay ang scrollbar sa sidebar style mo */
        ::-webkit-scrollbar { width: 5px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: rgba(0, 61, 53, 0.2); border-radius: 20px; }
        ::-webkit-scrollbar-thumb:hover { background: #faae2b; }
        
        /* Tinatanggal ang margin issue sa mobile/desktop transition */
        .main-content {
            margin-left: 0;
            transition: all 0.3s ease-in-out;
        }
        @media (min-width: 1024px) {
            .main-content {
                margin-left: 18rem; /* Eksaktong 288px o w-72 */
            }
        }
    </style>
</head>
<body class="bg-[#f8fafc] font-sans text-slate-900 overflow-x-hidden">
    <?php include('admin-sidebar.php'); ?>

    <main class="main-content min-h-screen">
        <div class="p-6 lg:p-8 pt-20 lg:pt-0 max-w-[1600px] mx-auto space-y-5">

            <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
                <div class="flex items-center px-5 py-4">
                    <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                        <i class="fa-solid fa-bars-staggered text-xl"></i>
                    </button>

                    <div class="space-y-1"> 
                        <h1 class="text-md font-bold text-white tracking-tight">
                            Account<span class="text-lgu-accent">Monitoring</span>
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

            <section class="hidden md:block mb-6 pt-4 lg:mt-0">
                <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                        <div>
                            <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Admin Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Account <span class="text-[#faae2b]">Monitoring</span>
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

            <?php if($success_msg): ?>
                <div class="bg-emerald-50 border-l-4 border-emerald-500 text-emerald-800 p-5 rounded-r-2xl flex items-center shadow-sm animate-in fade-in duration-500">
                    <i class="fa-solid fa-circle-check mr-3 text-lg"></i>
                    <span class="font-medium text-sm"><?=$success_msg?></span>
                </div>
            <?php endif; ?>

            <section class="space-y-6">
                <div class="flex items-center gap-3">
                    <div class="h-8 w-1.5 bg-[#faae2b] rounded-full"></div>
                    <h2 class="text-lg font-bold text-lgu-headline">Pending Review</h2>
                    <span class="bg-gray-100 text-gray-900 px-3 py-1 rounded-full text-xs font-bold border">
                        <?= $pending->num_rows ?>
                    </span>

                </div>

                <div class="bg-white rounded-[2.5rem] border border-emerald-900 shadow-xl shadow-slate-200/50 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left">
                            <thead class="bg-slate-50 border-b border-slate-100">
                                <tr>
                                    <th class="px-8 py-6 text-[10px] font-bold uppercase text-slate-400 tracking-widest">Resident</th>
                                    <th class="px-8 py-6 text-[10px] font-bold uppercase text-slate-400 tracking-widest">Documents</th>
                                    <th class="px-8 py-6 text-[10px] font-bold uppercase text-slate-400 tracking-widest">Reasoning</th>
                                    <th class="px-8 py-6 text-[10px] font-bold uppercase text-slate-400 tracking-widest text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if($pending->num_rows > 0): ?>
                                    <?php while($r = $pending->fetch_assoc()): ?>
                                    <tr class="group hover:bg-slate-50 transition-colors">
                                        <td class="px-8 py-7">
                                            <div class="font-bold text-slate-800 text-sm"><?=$r['first_name'].' '.$r['last_name']?></div>
                                            <div class="text-[10px] text-[#faae2b] font-extrabold uppercase mt-0.5"><?=$r['area']?></div>
                                        </td>
                                        <td class="px-8 py-7">
                                            <div class="flex flex-wrap gap-2">
                                                <?php 
                                                $proofs = json_decode($r['proof_attachment'], true);
                                                if (is_array($proofs)) {
                                                    foreach ($proofs as $idx => $file) {
                                                        echo "<a href='uploads/$file' target='_blank' class='bg-white text-slate-600 px-3 py-1.5 rounded-xl text-[9px] font-black border border-slate-200 hover:border-[#faae2b] hover:text-[#003d35] shadow-sm transition-all'>DOC ".($idx+1)."</a>";
                                                    }
                                                } else {
                                                    echo "<a href='uploads/{$r['proof_attachment']}' target='_blank' class='bg-white text-slate-600 px-3 py-1.5 rounded-xl text-[9px] font-black border border-slate-200 hover:border-[#faae2b] shadow-sm transition-all tracking-tighter'>VIEW PROOF</a>";
                                                }
                                                ?>
                                            </div>
                                        </td>
                                        <td class="px-8 py-7">
                                            <p class="text-xs text-slate-500 leading-relaxed italic line-clamp-2 max-w-[250px]">"<?=$r['reason_for_change']?>"</p>
                                        </td>
                                        <td class="px-8 py-7 text-right">
                                            <button onclick='openReview(<?= json_encode($r) ?>)' class="bg-[#003d35] text-white px-7 py-3 rounded-2xl text-[10px] font-black uppercase hover:bg-[#faae2b] hover:text-[#003d35] transition-all transform hover:scale-105 active:scale-95 shadow-lg shadow-emerald-900/10 tracking-widest">
                                                Review
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="py-24 text-center">
                                            <div class="flex flex-col items-center opacity-30">
                                                <i class="fa-solid fa-folder-open text-5xl mb-4 text-[#003d35]"></i>
                                                <p class="text-xs font-black uppercase tracking-[0.4em] text-[#003d35]">No Pending Tasks</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <section class="space-y-6 pt-6">
                <div class="flex flex-col lg:flex-row justify-between items-end gap-4">
                    <div class="flex items-center gap-3">
                        <div class="h-8 w-1.5 bg-slate-300 rounded-full"></div>
                        <h2 class="text-lg font-bold text-slate-400">History</h2>
                    </div>
                    
                    <form method="GET" class="flex flex-wrap items-center gap-2 bg-white p-2 rounded-2xl border border-emerald-900 shadow-sm">
                        <select name="area" class="px-4 py-2.5 rounded-xl text-[10px] font-black uppercase bg-slate-50 border-none outline-none focus:ring-2 focus:ring-[#faae2b] transition-all">
                            <option value="">All Areas</option>
                            <?php for($i=1;$i<=6;$i++) echo "<option value='Area $i' ".($f_area=="Area $i"?'selected':'').">Area $i</option>"; ?>
                        </select>
                        <select name="month" class="px-4 py-2.5 rounded-xl text-[10px] font-black uppercase bg-slate-50 border-none outline-none focus:ring-2 focus:ring-[#faae2b] transition-all">
                            <option value="">All Months</option>
                            <?php while($m_row = $months_query->fetch_assoc()): 
                                $m_val = $m_row['mon'];
                                $m_name = date('F', mktime(0, 0, 0, $m_val, 1));
                            ?>
                                <option value="<?= $m_val ?>" <?= ($f_month == $m_val) ? 'selected' : '' ?>><?= $m_name ?></option>
                            <?php endwhile; ?>
                        </select>
                        <select name="year" class="px-4 py-2.5 rounded-xl text-[10px] font-black uppercase bg-slate-50 border-none outline-none focus:ring-2 focus:ring-[#faae2b] transition-all">
                            <option value="">All Years</option>
                            <?php while($y_row = $years_query->fetch_assoc()): 
                                $y_val = $y_row['yr'];
                            ?>
                                <option value="<?= $y_val ?>" <?= ($f_year == $y_val) ? 'selected' : '' ?>><?= $y_val ?></option>
                            <?php endwhile; ?>
                        </select>
                        <button type="submit" class="bg-[#faae2b] text-[#003d35] px-6 py-2.5 rounded-xl text-[10px] font-black uppercase hover:bg-[#003d35] hover:text-white transition-all shadow-md">
                            Apply Filter
                        </button>
                    </form>
                </div>

                <div class="bg-white rounded-[2.5rem] border border-emerald-900 overflow-hidden shadow-sm">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100">
                                    <th class="px-8 py-5 text-[10px] font-bold uppercase text-slate-400 tracking-wider">Resident</th>
                                    <th class="px-8 py-5 text-[10px] font-bold uppercase text-slate-400 tracking-wider">Data Comparison</th>
                                    <th class="px-8 py-5 text-[10px] font-bold uppercase text-slate-400 tracking-wider">Status</th>
                                    <th class="px-8 py-5 text-[10px] font-bold uppercase text-slate-400 tracking-wider">Processed</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-50">
                                <?php while($h = $history->fetch_assoc()): ?>
                                <tr class="text-sm hover:bg-slate-50/50 transition-all">
                                    <td class="px-8 py-6">
                                        <div class="font-bold text-slate-700"><?=$h['first_name'].' '.$h['last_name']?></div>
                                        <div class="text-[9px] text-slate-400 font-extrabold uppercase tracking-tight"><?=$h['user_area']?></div>
                                    </td>
                                    <td class="px-8 py-6">
                                        <div class="flex flex-col gap-1.5">
                                            <?php 
                                            $data = json_decode($h['requested_data'], true);
                                            $changes_found = false;
                                            foreach($data as $key => $v): 
                                                if(isset($v['old']) && $v['new'] !== $v['old']): 
                                                    $changes_found = true; ?>
                                                <div class="flex items-center gap-2">
                                                    <span class="text-[9px] font-black text-slate-300 w-16 uppercase"><?=str_replace('_',' ',$key)?></span>
                                                    <div class="flex items-center gap-2 bg-slate-50 px-2 py-0.5 rounded-lg border border-slate-100">
                                                        <span class="text-[10px] text-slate-400 line-through"><?=$v['old']?></span>
                                                        <i class="fa-solid fa-arrow-right text-[8px] text-[#faae2b]"></i>
                                                        <span class="text-[10px] text-emerald-600 font-black"><?=$v['new']?></span>
                                                    </div>
                                                </div>
                                            <?php endif; endforeach; ?>
                                        </div>
                                    </td>
                                    <td class="px-8 py-6">
                                        <?php if($h['status']=='approved'): ?>
                                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[9px] font-black uppercase bg-emerald-50 text-emerald-600 border border-emerald-100">
                                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Approved
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[9px] font-black uppercase bg-rose-50 text-rose-600 border border-rose-100">
                                                <span class="h-1.5 w-1.5 rounded-full bg-rose-500"></span> Rejected
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-8 py-6 text-slate-400 text-[10px] font-black flex items-center gap-2">
                                        <i class="fa-regular fa-calendar-check text-slate-300"></i>
                                        <?= date("M d, Y", strtotime($h['created_at'])) ?>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <div id="reviewModal" class="fixed inset-0 bg-[#002924]/60 backdrop-blur-sm hidden z-[100] items-center justify-center p-6 transition-all duration-300">
    <div id="modalContainer" class="bg-white rounded-[2.5rem] w-full max-w-xl shadow-2xl border border-white overflow-hidden transform transition-all duration-300 opacity-0 scale-95">
        <div class="px-8 pt-8 pb-4 flex justify-between items-center">
            <div>
                <h3 class="font-black text-xl uppercase italic text-[#003d35]">Review Changes</h3>
                <p class="text-slate-400 text-[10px] font-bold uppercase tracking-widest mt-1">Data Comparison</p>
            </div>
            <button type="button" onclick="closeModal()" class="h-10 w-10 flex items-center justify-center rounded-full hover:bg-slate-100 text-slate-400 hover:text-rose-500 transition-all">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>
        
        <div class="px-8 py-4">
            <ul id="changeList" class="space-y-3 max-h-[300px] overflow-y-auto pr-2">
                </ul>
        </div>

        <div class="p-8 bg-slate-50 border-t border-slate-100">
            <form method="POST" class="space-y-6" id="actionForm">
                <input type="hidden" name="request_id" id="m_id">
                <input type="hidden" name="action_type" id="m_type">
                
<div>
    <label class="text-[10px] font-black uppercase text-slate-400 mb-2 block tracking-widest">
        Admin Feedback (Optional)
    </label>
    <textarea name="admin_feedback" placeholder="Reason for approval or rejection (optional)..." 
        class="w-full p-4 bg-white border border-slate-200 rounded-2xl text-sm h-32 outline-none focus:ring-4 focus:ring-[#faae2b]/20 focus:border-[#faae2b] transition-all"></textarea>
</div>

<div class="grid grid-cols-2 gap-4">
    <button type="button" onclick="handleAdminAction('rejected')" 
        class="py-4 bg-white border border-slate-200 text-slate-500 font-black rounded-2xl uppercase text-[10px] hover:bg-rose-50 hover:text-rose-600 hover:border-rose-200 transition-all">
        Reject
    </button>
    <button type="button" onclick="handleAdminAction('approved')" 
        class="py-4 bg-[#003d35] text-white font-black rounded-2xl uppercase text-[10px] hover:bg-[#faae2b] hover:text-[#003d35] shadow-lg transition-all">
        Approve & Update
    </button>
</div>
            </form>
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

        function openReview(data) {
        // I-set ang ID sa hidden field
        document.getElementById('m_id').value = data.request_id;
        
        const list = document.getElementById('changeList'); 
        list.innerHTML = "";
        
        const requested = JSON.parse(data.requested_data);
        
        for (let key in requested) {
            const item = requested[key];
            if (typeof item === 'object' && item.new !== item.old) {
                list.innerHTML += `
                <li class="bg-white border border-slate-100 p-4 rounded-2xl shadow-sm text-sm">
                    <div class="text-[9px] text-[#faae2b] font-black uppercase tracking-widest mb-2">${key.replace(/_/g,' ')}</div>
                    <div class="grid grid-cols-11 items-center gap-2">
                        <div class="col-span-5 bg-slate-50 p-2 rounded-lg text-slate-400 line-through text-center text-xs italic">${item.old}</div>
                        <div class="col-span-1 text-center"><i class="fa-solid fa-arrow-right text-[#faae2b] text-[10px]"></i></div>
                        <div class="col-span-5 bg-emerald-50 p-2 rounded-lg text-emerald-700 font-bold text-center border border-emerald-100 text-xs">${item.new}</div>
                    </div>
                </li>`;
            }
        }
        
        if(list.innerHTML === "") {
            list.innerHTML = "<div class='p-10 text-center text-slate-400 text-[10px] font-black uppercase italic'>No changes detected in values.</div>";
        }

        // --- ITO ANG FIX SA PAG-LABAS NG MODAL ---
        const modal = document.getElementById('reviewModal');
        const container = document.getElementById('modalContainer');
        
        modal.classList.replace('hidden', 'flex'); // Pakita ang overlay
        
        // Wait sandali para mag-trigger ang CSS transition
        setTimeout(() => {
            container.classList.remove('opacity-0', 'scale-95');
            container.classList.add('opacity-100', 'scale-100');
        }, 10);
    }

    function closeModal() {
        const modal = document.getElementById('reviewModal');
        const container = document.getElementById('modalContainer');
        
        // Simulan ang fade out animation
        container.classList.remove('opacity-100', 'scale-100');
        container.classList.add('opacity-0', 'scale-95');
        
        // Itago ang modal pagkatapos ng animation (300ms)
        setTimeout(() => {
            modal.classList.replace('flex', 'hidden');
        }, 300);
    }
    function handleAdminAction(type) {
    const feedback = document.querySelector('textarea[name="admin_feedback"]').value;
    const actionForm = document.getElementById('actionForm');
    
    // Set the hidden type field
    document.getElementById('m_type').value = type;

    // Show the Success Animation
    Swal.fire({
        title: type === 'approved' ? 'Approved!' : 'Rejected!',
        text: 'Processing request and sending email...',
        icon: type === 'approved' ? 'success' : 'error',
        showConfirmButton: false,
        timer: 2000, // Show for 2 seconds
        timerProgressBar: true,
        willClose: () => {
            // This actually submits the form after the animation finishes
            const submitBtn = document.createElement('input');
            submitBtn.type = 'hidden';
            submitBtn.name = 'admin_action';
            actionForm.appendChild(submitBtn);
            actionForm.submit();
        }
    });
}
    </script>
</body>
</html>