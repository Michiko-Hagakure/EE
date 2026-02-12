<?php
session_start();
date_default_timezone_set('Asia/Manila');
include 'db.php'; 

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'resident') {
    header("Location: login.php"); exit();
}

$user_id = $_SESSION['user_id']; // Default fallback name

$stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($userRow = $result->fetch_assoc()) {
    $adminName = $userRow['first_name'] . ' ' . $userRow['last_name'];
    $user_first_name = $userRow['first_name'];
}
$stmt->close();

$success_msg = "";
$error_msg = "";

$stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (isset($_POST['confirm_profile_update'])) {
    if (!empty($_FILES['new_avatar']['name'])) {
        $filename = "avatar_" . time() . "_" . $_FILES['new_avatar']['name'];
        if (move_uploaded_file($_FILES['new_avatar']['tmp_name'], "uploads/" . $filename)) {
            $upd = $conn->prepare("UPDATE users SET profile_picture_attachment = ? WHERE user_id = ?");
            $upd->bind_param("si", $filename, $user_id);
            $upd->execute();
            
            // DAGDAGAN ITO: I-update ang session para makita agad sa sidebar
            $_SESSION['profile_picture_attachment'] = $filename; 
            
            header("Location: resident-profile.php?success=Profile photo updated!"); exit();
        }
    }
}

// --- HANDLE PASSWORD CHANGE ---
if (isset($_POST['change_password'])) {
    $current_pass = $_POST['current_password'];
    $new_pass = $_POST['new_password'];
    $confirm_pass = $_POST['confirm_password'];

    if (password_verify($current_pass, $user['password'])) {
        if ($new_pass === $confirm_pass) {
            $hashed_password = password_hash($new_pass, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
            $upd->bind_param("si", $hashed_password, $user_id);
            $upd->execute();
            $success_msg = "Password updated successfully!";
        } else { $error_msg = "New passwords do not match."; }
    } else { $error_msg = "Incorrect current password."; }
}

// --- HANDLE CORRECTION REQUEST ---
if (isset($_POST['confirm_info_request'])) {
    $data = json_encode([
        'first_name'  => ['old' => $user['first_name'],  'new' => $_POST['first_name']],
        'middle_name' => ['old' => $user['middle_name'], 'new' => $_POST['middle_name']],
        'last_name'   => ['old' => $user['last_name'],   'new' => $_POST['last_name']],
        'birthdate'   => ['old' => $user['birthdate'],   'new' => $_POST['birthdate']],
        'house_number'=> ['old' => $user['house_number'], 'new' => $_POST['house_number']],
        'street'      => ['old' => $user['street'],       'new' => $_POST['street']],
        'area'        => ['old' => $user['area'],         'new' => $_POST['area']]
    ]);

    $uploaded_files = [];
    for ($i = 1; $i <= 3; $i++) {
        if (!empty($_FILES["proof_$i"]['name'])) {
            $filename = "proof_" . time() . "_$i_" . $_FILES["proof_$i"]['name'];
            move_uploaded_file($_FILES["proof_$i"]['tmp_name'], "uploads/" . $filename);
            $uploaded_files[] = $filename;
        }
    }
    $proof_json = json_encode($uploaded_files);

    $ins = $conn->prepare("INSERT INTO correction_details (user_id, requested_data, reason_for_change, proof_attachment, status) VALUES (?, ?, ?, ?, 'pending')");
    $ins->bind_param("isss", $user_id, $data, $_POST['reason_note'], $proof_json);
    $ins->execute();
    header("Location: resident-profile.php?success=Correction request submitted!"); exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Resident Profile</title>
    <script src="https://cdn.tailwindcss.com"></script>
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

        @keyframes bounceIn {
    0% { opacity: 0; transform: translateY(-20px) scale(0.95); }
    70% { transform: translateY(5px) scale(1.02); }
    100% { opacity: 1; transform: translateY(0) scale(1); }
}
.animate-bounce-in {
    animation: bounceIn 0.4s ease-out forwards;
}
    </style>
</head>
<body class="bg-slate-50 font-sans">
    <?php include('resident-sidebar.php'); ?>
    <main class="lg:ml-72 pt-20 p-4 md:pt-8 md:p-8">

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
                            Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($user_first_name); ?></span>!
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
                                Resident Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                My <span class="text-[#faae2b]">Profile</span>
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

    
            
           <div class="fixed top-5 right-5 left-5 md:left-auto md:w-96 z-[100] space-y-3">
                <?php if($success_msg || isset($_GET['success'])): ?>
                    <div id="status-toast" class="bg-white border-l-4 border-emerald-500 shadow-2xl rounded-xl p-4 flex items-start gap-3 animate-bounce-in">
                        <div class="bg-emerald-100 p-2 rounded-lg">
                            <i class="fa-solid fa-check-circle text-emerald-600"></i>
                        </div>
                        <div class="flex-1">
                            <h4 class="text-sm font-bold text-slate-800">Success!</h4>
                            <p class="text-xs text-slate-500"><?php echo $success_msg ?: htmlspecialchars($_GET['success']); ?></p>
                        </div>
                        <button onclick="dismissToast()" class="text-slate-400 hover:text-slate-600">
                            <i class="fa-solid fa-xmark text-xs"></i>
                        </button>
                    </div>
                <?php endif; ?>

                <?php if($error_msg): ?>
                    <div id="status-toast" class="bg-white border-l-4 border-rose-500 shadow-2xl rounded-xl p-4 flex items-start gap-3 animate-bounce-in">
                        <div class="bg-rose-100 p-2 rounded-lg">
                            <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
                        </div>
                        <div class="flex-1">
                            <h4 class="text-sm font-bold text-slate-800">Oops!</h4>
                            <p class="text-xs text-slate-500"><?=$error_msg?></p>
                        </div>
                        <button onclick="dismissToast()" class="text-slate-400 hover:text-slate-600">
                            <i class="fa-solid fa-xmark text-xs"></i>
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <header class="mb-6 hidden lg:flex items-center justify-between border-b pb-4"> 
                <div class="flex gap-3">
                    <button onclick="toggleModal('passwordModal', true)" class="bg-lgu-accent text-lgu-headline px-4 py-2.5 rounded-xl text-sm font-bold flex items-center gap-2 hover:bg-yellow-400 transition-colors">
                        <i class="fa-solid fa-key text-xs"></i>Change Password
                    </button>
                    
                    <button onclick="toggleModal('editModal', true)" class="bg-rose-500 text-lgu-headline px-4 py-2.5 rounded-xl text-sm font-bold hover:bg-rose-600 transition-colors flex items-center gap-2">
                        <i class="fa-solid fa-pen-to-square text-xs"></i>
                        Request Correction
                    </button>
                </div>
            </header>

            <header class="pt-6 mb-6 flex lg:hidden items-center justify-between border-b pb-4">
                <div class="flex gap-3">
                    <button onclick="toggleModal('passwordModal', true)" class="bg-lgu-accent text-lgu-headline px-4 py-2.5 rounded-xl text-sm font-bold flex items-center gap-2 hover:bg-yellow-400 transition-colors">
                        <i class="fa-solid fa-key text-xs"></i>Change Password
                    </button>
                    
                    <button onclick="toggleModal('editModal', true)" class="bg-rose-500 text-lgu-headline px-4 py-2.5 rounded-xl text-sm font-bold hover:bg-rose-600 transition-colors flex items-center gap-2">
                        <i class="fa-solid fa-pen-to-square text-xs"></i>
                        Request Correction
                    </button>
                </div>
            </header>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 pt-0 lg:pt-0">
    
                <div class="lg:col-span-1 bg-white rounded-[2.5rem] p-8 shadow-sm border border-emerald-900 flex flex-col items-center text-center h-full">
                    <div class="flex flex-col items-center">
                        <div class="relative w-32 h-32 bg-slate-100 rounded-full border-4 border-emerald-50 overflow-hidden">
                            <?php if(!empty($user['profile_picture_attachment'])): ?>
                                <img src="uploads/<?=$user['profile_picture_attachment']?>" class="w-full h-full object-cover">
                            <?php else: ?>
                                <div class="w-full h-full flex items-center justify-center text-slate-300">
                                    <i class="fa-solid fa-user text-5xl"></i>
                                </div>
                            <?php endif; ?>
                        </div>

                        <button type="button" 
                                onclick="document.getElementById('avatar_input').click()" 
                                class="mt-3 text-sm font-medium text-emerald-600 hover:text-emerald-700 flex items-center gap-2 transition-colors cursor-pointer">
                            <i class="fa-solid fa-camera"></i>
                            Change Profile Picture
                        </button>

                        <form id="avatarForm" method="POST" enctype="multipart/form-data" class="hidden">
                            <input type="file" id="avatar_input" name="new_avatar" accept="image/*" onchange="promptAvatarConfirm()">
                        </form>
                    </div>
                    
                    <div class="mt-4">
                        <h2 class="text-xl font-bold text-slate-800"><?=$user['first_name'].' '.$user['last_name']?></h2>
                        <p class="text-xs text-emerald-600 font-black uppercase tracking-widest mt-1"><?=$user['user_role']?></p>
                    </div>

                    <div class="mt-6 w-full pt-6 border-t border-slate-50 space-y-3 text-left">
                        <div class="flex items-center gap-3 text-slate-500"><i class="fa-solid fa-envelope w-4"></i><span class="text-xs font-medium"><?=$user['email']?></span></div>
                        <div class="flex items-center gap-3 text-slate-500"><i class="fa-solid fa-phone w-4"></i><span class="text-xs font-medium"><?=$user['cellphone_number']?></span></div>
                    </div>
                </div>

                <div class="lg:col-span-2 bg-white rounded-[2.5rem] p-8 shadow-sm border border-emerald-900 h-full">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-10">
                        <div>
                            <h3 class="text-[10px] font-black uppercase text-slate-400 mb-6 tracking-[0.2em]">Personal Information</h3>
                            <div class="space-y-4">
                                <div><label class="text-[10px] text-slate-400 font-bold uppercase">Full Name</label><p class="text-sm font-bold text-slate-700"><?=$user['first_name']?> <?=$user['middle_name']?> <?=$user['last_name']?> <?=$user['suffix']?></p></div>
                                <div><label class="text-[10px] text-slate-400 font-bold uppercase">Birthdate</label><p class="text-sm font-bold text-slate-700"><?=date("F d, Y", strtotime($user['birthdate']))?></p></div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div><label class="text-[10px] text-slate-400 font-bold uppercase">Sex</label><p class="text-sm font-bold text-slate-700"><?=$user['sex']?></p></div>
                                    <div><label class="text-[10px] text-slate-400 font-bold uppercase">Civil Status</label><p class="text-sm font-bold text-slate-700"><?=$user['civil_status']?></p></div>
                                </div>
                            </div>
                        </div>
                        <div>
                            <h3 class="text-[10px] font-black uppercase text-slate-400 mb-6 tracking-[0.2em]">Address Details</h3>
                            <div class="space-y-4">
                                <div><label class="text-[10px] text-slate-400 font-bold uppercase">House Number & Street</label><p class="text-sm font-bold text-slate-700"><?=$user['house_number']?> <?=$user['street']?></p></div>
                                <div><label class="text-[10px] text-slate-400 font-bold uppercase">Area / Barangay</label><p class="text-sm font-bold text-slate-700"><?=$user['area']?></p></div>
                                <div><label class="text-[10px] text-slate-400 font-bold uppercase">Residency</label><p class="text-sm font-bold text-slate-700"><?=$user['residency_status']?></p></div>
                                <div class="pt-2"><span class="px-3 py-1 bg-emerald-100 text-emerald-700 text-[9px] font-black uppercase rounded-full">Verified Resident</span></div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        

        <div id="avatarModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-md hidden z-[60] items-center justify-center p-4">
            <div class="bg-white rounded-[2rem] w-full max-w-sm shadow-2xl p-8 text-center">
                <div class="w-20 h-20 bg-emerald-50 text-emerald-600 rounded-full flex items-center justify-center mx-auto mb-4 text-2xl">
                    <i class="fa-solid fa-image"></i>
                </div>
                <h2 class="text-xl font-bold mb-2">Change Profile Photo?</h2>
                <p class="text-slate-500 text-sm mb-6">Are you sure you want to update your profile picture with the selected file?</p>
                <div class="grid grid-cols-2 gap-3">
                    <button type="button" onclick="cancelAvatar()" class="py-3 bg-slate-100 text-slate-600 font-bold rounded-xl uppercase text-xs">No, Cancel</button>
                    <button type="button" onclick="document.getElementById('avatarForm').submit()" class="py-3 bg-emerald-600 text-white font-bold rounded-xl uppercase text-xs shadow-lg shadow-emerald-100">Yes, Change</button>
                    <input type="hidden" name="confirm_profile_update" form="avatarForm" value="1">
                </div>
            </div>
        </div>

        <div id="passwordModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-md hidden z-50 items-center justify-center p-4">
            <form method="POST" class="bg-white rounded-[2.5rem] w-full max-w-md shadow-2xl">
                <div class="p-6 border-b flex justify-between bg-slate-50"><h2 class="font-black uppercase italic">Change Password</h2><button type="button" onclick="toggleModal('passwordModal', false)"><i class="fa-solid fa-xmark"></i></button></div>
                <div class="p-8 space-y-4">
                    <input type="password" name="current_password" required class="w-full p-4 bg-slate-50 border rounded-2xl text-sm" placeholder="Current Password">
                    <input type="password" name="new_password" required class="w-full p-4 bg-slate-50 border rounded-2xl text-sm" placeholder="New Password">
                    <input type="password" name="confirm_password" required class="w-full p-4 bg-slate-50 border rounded-2xl text-sm" placeholder="Confirm New Password">
                </div>
                <div class="p-6 border-t"><button type="submit" name="change_password" class="w-full bg-slate-900 text-white font-black py-4 rounded-2xl uppercase text-xs">Update Password</button></div>
            </form>
        </div>

        <div id="editModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-md hidden z-50 items-center justify-center p-4">
            <form method="POST" enctype="multipart/form-data" class="bg-white rounded-[2.5rem] w-full max-w-4xl max-h-[90vh] overflow-hidden flex flex-col shadow-2xl">
                <div class="p-6 border-b flex justify-between bg-slate-50"><h2 class="font-black uppercase italic">Submit Correction</h2><button type="button" onclick="toggleModal('editModal', false)"><i class="fa-solid fa-xmark"></i></button></div>
                <div class="p-8 overflow-y-auto grid grid-cols-1 md:grid-cols-2 gap-8">
                    <div class="space-y-4">
                        <div class="grid grid-cols-3 gap-2">
                                <input type="text" name="first_name" id="f_name" value="<?=$user['first_name']?>" oninput="checkRequirements()" class="p-3 border rounded-xl text-sm">
                            <input type="text" name="middle_name" id="m_name" value="<?=$user['middle_name']?>" oninput="checkRequirements()" class="p-3 border rounded-xl text-sm">
                            <input type="text" name="last_name" id="l_name" value="<?=$user['last_name']?>" oninput="checkRequirements()" class="p-3 border rounded-xl text-sm">
                        </div>
                        <input type="date" name="birthdate" id="bday" value="<?=$user['birthdate']?>" oninput="checkRequirements()" class="w-full p-3 border rounded-xl text-sm">
                        <div class="grid grid-cols-3 gap-2">
                            <input type="text" name="house_number" id="h_num" value="<?=$user['house_number']?>" oninput="checkRequirements()" class="p-3 border rounded-xl text-sm">
                            <input type="text" name="street" id="street" value="<?=$user['street']?>" oninput="checkRequirements()" class="p-3 border rounded-xl text-sm">
                            <input type="text" name="area" id="area" value="<?=$user['area']?>" oninput="checkRequirements()" class="p-3 border rounded-xl text-sm">
                        </div>
                        <textarea name="reason_note" required class="w-full p-4 border rounded-2xl text-sm h-24" placeholder="Reason for change..."></textarea>
                    </div>
                    <div class="bg-slate-50 p-6 rounded-[2rem] border space-y-4">
                       <div id="req-box" class="text-[10px] space-y-2">
                    <p class="text-slate-400 font-bold uppercase">Requirements:</p>
                    <div id="req-name" class="hidden p-2 bg-blue-50 text-blue-700 rounded-lg">
                        <i class="fa-solid fa-id-card mr-1"></i> Latest PSA or Valid ID required for name change.
                    </div>
                    <div id="req-bday" class="hidden p-2 bg-red-50 text-red-700 rounded-lg">PSA Birth Cert required.</div>
                    <div id="req-addr" class="hidden p-2 bg-emerald-50 text-emerald-700 rounded-lg">Brgy Cert/Bill required.</div>
                </div>
                        <div class="space-y-2">
                            <input type="file" name="proof_1" required class="block w-full text-xs">
                            <input type="file" id="p2" name="proof_2" class="hidden block w-full text-xs">
                            <input type="file" id="p3" name="proof_3" class="hidden block w-full text-xs">
                        </div>
                    </div>
                </div>
                <div class="p-6 border-t"><button type="submit" name="confirm_info_request" class="w-full bg-emerald-600 text-white font-black py-4 rounded-2xl uppercase">Submit</button></div>
            </form>
        </div>
    </main>

        <?php include('ai.php'); ?>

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
        function toggleModal(id, show) { 
            const el = document.getElementById(id);
            el.classList.toggle('hidden', !show); 
            el.classList.toggle('flex', show); 
        }

        function promptAvatarConfirm() {
            if(document.getElementById('avatar_input').files.length > 0) {
                toggleModal('avatarModal', true);
            }
        }

        function cancelAvatar() {
            document.getElementById('avatar_input').value = "";
            toggleModal('avatarModal', false);
        }

        function checkRequirements() {
            const nameC = document.getElementById('f_name').value !== "<?=$user['first_name']?>" || document.getElementById('l_name').value !== "<?=$user['last_name']?>";
            const bdayC = document.getElementById('bday').value !== "<?=$user['birthdate']?>";
            const addrC = document.getElementById('h_num').value !== "<?=$user['house_number']?>" || document.getElementById('street').value !== "<?=$user['street']?>" || document.getElementById('area').value !== "<?=$user['area']?>";
            document.getElementById('req-name').classList.toggle('hidden', !nameC);
            document.getElementById('req-bday').classList.toggle('hidden', !bdayC);
            document.getElementById('req-addr').classList.toggle('hidden', !addrC);
            let count = (nameC?1:0)+(bdayC?1:0)+(addrC?1:0);
            document.getElementById('p2').classList.toggle('hidden', count < 2);
            document.getElementById('p3').classList.toggle('hidden', count < 3);
        }
        function checkRequirements() {
    // Check if First Name, Middle Name, or Last Name has been changed
    const nameC = 
        document.getElementById('f_name').value !== "<?=$user['first_name']?>" || 
        document.querySelector('input[name="middle_name"]').value !== "<?=$user['middle_name']?>" || 
        document.getElementById('l_name').value !== "<?=$user['last_name']?>";

    const bdayC = document.getElementById('bday').value !== "<?=$user['birthdate']?>";
    
    const addrC = 
        document.getElementById('h_num').value !== "<?=$user['house_number']?>" || 
        document.getElementById('street').value !== "<?=$user['street']?>" || 
        document.getElementById('area').value !== "<?=$user['area']?>";

    // Show/Hide requirement alerts
    document.getElementById('req-name').classList.toggle('hidden', !nameC);
    document.getElementById('req-bday').classList.toggle('hidden', !bdayC);
    document.getElementById('req-addr').classList.toggle('hidden', !addrC);

    // Dynamic file input visibility logic
    let count = (nameC ? 1 : 0) + (bdayC ? 1 : 0) + (addrC ? 1 : 0);
    document.getElementById('p2').classList.toggle('hidden', count < 2);
    document.getElementById('p3').classList.toggle('hidden', count < 3);
}
    </script>
</body>
</html>