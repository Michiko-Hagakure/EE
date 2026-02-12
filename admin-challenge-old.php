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
// --- 1. ACTION LOGIC: ADMIN POST NEW CHALLENGE (AUTO-APPROVED) ---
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

    // Status is 'Published' automatically because it's the Admin
    $stmt = $conn->prepare("INSERT INTO challenges (title, description, start_date, end_date, target_area, keyword, banner_image, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, 'Published', ?)");
    $stmt->bind_param("sssssssi", $title, $desc, $start, $end, $area, $keyword, $banner, $admin_id);
    
    if($stmt->execute()) {
        header("Location: admin-challenge.php?posted=1");
        exit();
    }
}

// --- 2. ACTION LOGIC: APPROVE/REJECT STAFF PROPOSAL ---
if(isset($_POST['update_status'])) {
    $cid = $_POST['challenge_id'];
    $new_status = $_POST['update_status']; // 'Published' or 'Archived' (Rejected)
    $conn->query("UPDATE challenges SET status = '$new_status' WHERE challenge_id = '$cid'");
}

// --- 3. EXPORT LOGIC (CSV) ---
if (isset($_GET['export_action'])) {
    $exp_area = $_GET['exp_area'];
    $exp_year = $_GET['exp_year'];
    $exp_month = $_GET['exp_month'];

    $ex_where = ["cs.status = 'Approved'"];
    if ($exp_area !== 'ALL') $ex_where[] = "u.area = '$exp_area'";
    if ($exp_year !== 'ALL') $ex_where[] = "YEAR(cs.submitted_at) = '$exp_year'";
    if ($exp_month !== 'ALL') $ex_where[] = "MONTH(cs.submitted_at) = '$exp_month'";
    
    $ex_sql = implode(" AND ", $ex_where);
    $query = $conn->query("SELECT u.first_name, u.last_name, u.area, c.title, cs.submitted_at 
                           FROM challenge_submissions cs 
                           JOIN users u ON cs.user_id = u.user_id 
                           JOIN challenges c ON cs.challenge_id = c.challenge_id 
                           WHERE $ex_sql");

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="Challenge_Report_'.date('Y-m-d').'.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Resident', 'Area', 'Activity', 'Date Approved']);
    while ($row = $query->fetch_assoc()) fputcsv($output, $row);
    fclose($output);
    exit;
}

// --- 4. DATA FETCHING ---
$staff_list = $conn->query("SELECT u.first_name, u.last_name, u.area, 
                           (SELECT COUNT(*) FROM challenges WHERE created_by = u.user_id AND status = 'Published') as active_count 
                           FROM users u WHERE u.user_role = 'staff'");

$pending = $conn->query("SELECT c.*, u.first_name, u.last_name FROM challenges c 
                         JOIN users u ON c.created_by = u.user_id 
                         WHERE c.status = 'Pending' ORDER BY c.created_at DESC");

$master_participation = $conn->query("SELECT cs.*, u.first_name, u.last_name, u.area, c.title as challenge_name
                                      FROM challenge_submissions cs
                                      JOIN users u ON cs.user_id = u.user_id
                                      JOIN challenges c ON cs.challenge_id = c.challenge_id
                                      WHERE cs.status = 'Approved'
                                      ORDER BY cs.submitted_at DESC LIMIT 50");

$f_area = $_GET['f_area'] ?? 'ALL';
$history_where = ($f_area !== 'ALL') ? "WHERE target_area = '$f_area'" : "";
$history = $conn->query("SELECT * FROM challenges $history_where ORDER BY created_at DESC LIMIT 20");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin - Master Challenge Board</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #10b981; border-radius: 10px; }
    </style>
</head>
<body class="bg-gray-50 text-[11px] flex min-h-screen">
    <?php include('admin-sidebar.php'); ?>
    
    <main class="flex-1 lg:ml-72 p-6 w-full">
  <div class="mb-8 flex justify-between items-center bg-white p-6 rounded-[35px] shadow-sm border border-emerald-50">
    <div>
        <h1 class="text-2xl font-black text-emerald-900 uppercase italic">Admin Master Control</h1>
        <p class="text-gray-400 font-bold uppercase text-[9px]">Challenge Management & Global Monitoring</p>
    </div>
    <div class="flex gap-3">
        <a href="finalist.php" class="bg-yellow-500 text-white px-6 py-3 rounded-2xl font-black text-[9px] uppercase shadow-lg shadow-yellow-100 hover:bg-yellow-600 transition-all flex items-center">
            <i class="fa fa-trophy mr-2"></i> Finalists
        </a>

        <button onclick="document.getElementById('postModal').style.display='flex'" class="bg-emerald-600 text-white px-6 py-3 rounded-2xl font-black text-[9px] uppercase shadow-lg shadow-emerald-100 hover:bg-emerald-700 transition-all">
            <i class="fa fa-plus mr-2"></i> Create New Challenge
        </button>

        <button onclick="document.getElementById('exportModal').style.display='flex'" class="bg-emerald-900 text-white px-6 py-3 rounded-2xl font-black text-[9px] uppercase shadow-lg shadow-emerald-100">
            <i class="fa fa-file-export mr-2"></i> Export Data
        </button>
    </div>
</div>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-8">
            
            <div class="xl:col-span-2 space-y-8">
                
                <div>
                    <h2 class="text-[10px] font-black text-gray-400 uppercase mb-4 italic ml-4 tracking-widest">Pending Staff Proposals</h2>
                    <?php if($pending->num_rows > 0): while($p = $pending->fetch_assoc()): ?>
                        <div class="bg-white p-6 rounded-[40px] shadow-sm border border-orange-100 flex gap-6 items-center mb-4">
                            <img src="uploads/challengeBanner/<?php echo $p['banner_image'] ?: 'default.jpg'; ?>" class="w-24 h-24 object-cover rounded-[25px]">
                            <div class="flex-1">
                                <span class="bg-orange-50 text-orange-600 px-3 py-1 rounded-full font-black text-[8px] uppercase"><?php echo $p['target_area']; ?></span>
                                <h3 class="text-lg font-black text-gray-800 uppercase mt-1 leading-tight"><?php echo $p['title']; ?></h3>
                                <p class="text-gray-400 font-bold italic">Staff: <?php echo $p['first_name']." ".$p['last_name']; ?></p>
                            </div>
                            <form method="POST" class="flex flex-col gap-2">
                                <input type="hidden" name="challenge_id" value="<?php echo $p['challenge_id']; ?>">
                                <button name="update_status" value="Published" class="bg-emerald-600 text-white px-6 py-3 rounded-2xl font-black uppercase shadow-md hover:bg-emerald-700">Approve</button>
                                <button name="update_status" value="Archived" class="bg-red-50 text-red-400 px-6 py-3 rounded-2xl font-black uppercase hover:bg-red-100">Reject</button>
                            </form>
                        </div>
                    <?php endwhile; else: ?>
                        <div class="p-10 bg-white rounded-[40px] text-center border-2 border-dashed border-gray-100 text-gray-300 font-black italic uppercase">No New Proposals</div>
                    <?php endif; ?>
                </div>

               <div class="bg-white rounded-[40px] shadow-sm border border-gray-100 overflow-hidden">
    <div class="p-6 bg-emerald-950 flex justify-between items-center">
        <h2 class="font-black text-white uppercase italic">Global Approved Participants</h2>
        <span class="bg-emerald-500 text-white px-3 py-1 rounded-full text-[8px] font-black uppercase tracking-tighter shadow-lg">Verified Submissions</span>
    </div>
    <div class="overflow-x-auto custom-scrollbar">
        <table class="w-full text-left">
            <thead class="bg-gray-50 text-[8px] font-black uppercase text-gray-400">
                <tr>
                    <th class="p-5">Resident / Area</th>
                    <th class="p-5">Challenge</th>
                    <th class="p-5">Proof Video</th>
                    <th class="p-5 text-right">Date Approved</th>
                    <th class="p-5">Judging Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                <?php if($master_participation->num_rows > 0): while($mp = $master_participation->fetch_assoc()): ?>
                <tr class="hover:bg-gray-50/50 transition-colors">
                    <td class="p-5">
                        <p class="font-black text-gray-800 uppercase"><?php echo $mp['first_name']." ".$mp['last_name']; ?></p>
                        <p class="text-[8px] text-emerald-600 font-black uppercase"><?php echo $mp['area']; ?></p>
                    </td>
                    <td class="p-5 font-bold text-gray-500 uppercase leading-tight"><?php echo $mp['challenge_name']; ?></td>
                    <td class="p-5">
                        <video class="w-32 h-20 rounded-2xl bg-black shadow-inner" controls>
                            <source src="uploads/challenges/<?php echo $mp['proof_attachment']; ?>" type="video/mp4">
                        </video>
                    </td>
                    <td class="p-5 text-right text-gray-400 font-black">
                        <?php echo date('M d, Y', strtotime($mp['submitted_at'])); ?>
                    </td>
                    <td class="p-5">
                        <?php if(isset($mp['judging_status']) && $mp['judging_status'] == 'Finalist'): ?>
                            <span class="bg-yellow-100 text-yellow-700 px-3 py-2 rounded-xl font-black uppercase text-[8px] flex items-center w-fit">
                                <i class="fa fa-star mr-1"></i> Shortlisted
                            </span>
                        <?php else: ?>
                            <form method="POST">
                                <input type="hidden" name="submission_id" value="<?php echo $mp['submission_id']; ?>">
                                <button name="make_finalist" class="bg-emerald-100 text-emerald-700 px-4 py-2 rounded-xl font-black uppercase text-[8px] hover:bg-emerald-200 transition-all">
                                    Add to Finalists
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; else: ?>
                    <tr><td colspan="5" class="p-10 text-center text-gray-300 italic font-black uppercase">No records found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
            </div>

            <div class="xl:col-span-1 space-y-8">
                <div class="bg-white p-6 rounded-[40px] shadow-sm border border-gray-100">
                    <h2 class="text-[9px] font-black text-gray-400 uppercase mb-4 italic border-b pb-2">Staff Availability</h2>
                    <div class="space-y-3">
                        <?php $staff_list->data_seek(0); while($s = $staff_list->fetch_assoc()): ?>
                            <div class="flex items-center justify-between bg-gray-50 p-3 rounded-2xl border border-gray-100">
                                <div class="flex items-center gap-3">
                                    <div class="w-2 h-2 rounded-full <?php echo $s['active_count'] > 0 ? 'bg-emerald-500 shadow-[0_0_8px_#10b981]' : 'bg-gray-300'; ?>"></div>
                                    <div>
                                        <p class="font-black text-gray-800 uppercase"><?php echo $s['first_name']; ?></p>
                                        <p class="text-[7px] text-gray-400 font-bold uppercase"><?php echo $s['area']; ?></p>
                                    </div>
                                </div>
                                <span class="bg-white px-2 py-1 rounded-lg text-[8px] font-black text-emerald-700 border border-emerald-50"><?php echo $s['active_count']; ?> Live</span>
                            </div>
                        <?php endwhile; ?>
                    </div>
                </div>

                <div class="bg-white rounded-[40px] shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-6 bg-gray-50 border-b flex justify-between items-center">
                        <h2 class="font-black text-gray-600 uppercase italic">Area Filter</h2>
                        <form method="GET">
                            <select name="f_area" onchange="this.form.submit()" class="bg-white border-0 text-[10px] font-black rounded-xl px-3 py-2 uppercase shadow-sm outline-none">
                                <option value="ALL">All Areas</option>
                                <?php for($i=1;$i<=6;$i++) echo "<option value='Area $i' ".($f_area=="Area $i"?'selected':'').">Area $i</option>"; ?>
                            </select>
                        </form>
                    </div>
                    <div class="divide-y divide-gray-50">
                        <?php while($h = $history->fetch_assoc()): ?>
                            <div class="p-5 flex justify-between items-center hover:bg-gray-50 transition-all cursor-default">
                                <div>
                                    <p class="font-black text-gray-800 uppercase line-clamp-1"><?php echo $h['title']; ?></p>
                                    <p class="text-[8px] font-bold text-gray-400 uppercase tracking-tighter"><?php echo $h['target_area']; ?></p>
                                </div>
                                <span class="px-3 py-1 rounded-full font-black uppercase text-[7px] <?php echo $h['status']=='Published'?'bg-emerald-100 text-emerald-700':'bg-red-100 text-red-600'; ?>">
                                    <?php echo $h['status'] == 'Published' ? 'Active' : 'Closed'; ?>
                                </span>
                            </div>
                        <?php endwhile; ?>
                    </div>
                </div>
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
</body>
</html>
