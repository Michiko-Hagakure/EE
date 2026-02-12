<?php
session_start();
include 'db.php'; 

// 1. Access Control
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// 2. Logic: Create or Update Challenge
if (isset($_POST['post_challenge'])) {
    $title = $_POST['title'];
    $desc = $_POST['description'];
    $cat = $_POST['category'];
    $diff = $_POST['difficulty'];
    $pts = intval($_POST['points']);
    $end = $_POST['end_date'];
    $target_area = $_POST['target_area'];
    $challenge_id = isset($_POST['challenge_id']) && !empty($_POST['challenge_id']) ? intval($_POST['challenge_id']) : null;

    if ($challenge_id) {
        // UPDATE EXISTING
        $stmt = $conn->prepare("UPDATE energy_challenges SET title=?, description=?, category=?, difficulty=?, points=?, end_date=?, target_area=? WHERE challenge_id=?");
        $stmt->bind_param("ssssissi", $title, $desc, $cat, $diff, $pts, $end, $target_area, $challenge_id);
        $stmt->execute();
        $msg = "updated";
    } else {
        // INSERT NEW
        $start = date('Y-m-d');
        $obj = "N/A";
        $stmt = $conn->prepare("INSERT INTO energy_challenges (title, description, category, difficulty, points, start_date, end_date, objectives, target_area) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssissss", $title, $desc, $cat, $diff, $pts, $start, $end, $obj, $target_area);
        $stmt->execute();
        $msg = "created";
    }
    header("Location: admin-view.php?msg=" . $msg);
    exit();
}

// 3. Logic: Review Submissions (Approve/Reject)
if (isset($_POST['review_submission'])) {
    $p_id = intval($_POST['participation_id']);
    $status = $_POST['status']; 
    $remarks = $_POST['remarks'];
    $c_id = intval($_POST['challenge_id']);
    
    $stmt = $conn->prepare("UPDATE challenge_participation SET status = ?, admin_remarks = ? WHERE participation_id = ?");
    $stmt->bind_param("ssi", $status, $remarks, $p_id);
    $stmt->execute();
    header("Location: admin-view.php?view_id=" . $c_id . "&msg=updated");
    exit();
}

// 4. View State
$viewing_id = (isset($_GET['view_id']) && $_GET['view_id'] !== '') ? intval($_GET['view_id']) : null;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin - Energy Challenges</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        tailwind.config = {
            theme: { extend: { colors: { 'lgu-headline': '#00473e', 'lgu-button': '#faae2b' } } }
        }
    </script>
</head>
<body class="bg-gray-100 font-sans">

    <div class="flex">
        <div class="lg:block"><?php include('admin-sidebar.php'); ?></div>

        <main class="flex-1 p-4 md:p-8 lg:ml-72 w-full">
            
            
                <div class="flex flex-col md:flex-row justify-between items-start md:items-end gap-4 mb-8">
                    <div>
                        <h1 class="text-3xl font-bold text-lgu-headline">Energy Tasks</h1>
                        <p class="text-slate-500">Manage submissions and verify resident participation</p>
                    </div>
                    <button onclick="openCreateModal()" class="bg-lgu-button text-white px-6 py-3 rounded-xl font-bold shadow-lg hover:opacity-90 transition">
                        <i class="fas fa-plus mr-2"></i> CREATE NEW CHALLENGE
                    </button>
                </div>

                <?php if ($viewing_id === null): ?>
                <div class="flex items-center justify-between mb-6">
                    <h3 class="font-bold text-gray-800 uppercase text-xs tracking-wider bg-emerald-100 px-3 py-1.5 rounded-md flex items-center gap-2">
                        <i class="fa-solid fa- list-check"></i> Active Tasks & Challenges
                    </h3>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
                    <?php 
                    $challenges = $conn->query("SELECT * FROM energy_challenges ORDER BY created_at DESC");
                    while($row = $challenges->fetch_assoc()): 
                        $c_id = $row['challenge_id'];
                        $p_count = $conn->query("SELECT COUNT(*) as total FROM challenge_participation WHERE challenge_id = $c_id AND status = 'pending'")->fetch_assoc()['total'];
                    ?>
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 flex flex-col justify-between hover:shadow-md transition-shadow relative overflow-hidden group">
                        <div class="absolute top-0 left-0 w-1 h-full <?php echo $row['status'] == 'active' ? 'bg-emerald-500' : 'bg-gray-300'; ?>"></div>
                        
                        <div>
                            <div class="flex justify-between items-start mb-4">
                                <span class="px-2.5 py-1 text-[10px] font-bold rounded-lg <?php echo $row['status'] == 'active' ? 'bg-emerald-50 text-emerald-600' : 'bg-gray-100 text-gray-500'; ?>">
                                    <?php echo strtoupper($row['status']); ?>
                                </span>
                                <div class="flex gap-2 opacity-0 group-hover:opacity-100 transition-opacity">
                                    <button onclick='openEditModal(<?php echo json_encode($row); ?>)' class="w-8 h-8 flex items-center justify-center rounded-full bg-emerald-50 text-emerald-600 hover:bg-emerald-600 hover:text-white transition">
                                        <i class="fa-solid fa-pen-to-square text-xs"></i>
                                    </button>
                                    <a href="?archive_id=<?php echo $c_id; ?>" class="w-8 h-8 flex items-center justify-center rounded-full bg-red-50 text-red-500 hover:bg-red-500 hover:text-white transition" onclick="return confirm('Archive record?')">
                                        <i class="fa-solid fa-trash-can text-xs"></i>
                                    </a>
                                </div>
                            </div>

                            <h4 class="text-lg font-bold text-gray-900 leading-tight mb-1"><?php echo htmlspecialchars($row['title']); ?></h4>
                            <div class="flex items-center gap-2 text-[10px] text-gray-400 font-bold uppercase tracking-wide mb-4">
                                <span><?php echo $row['difficulty']; ?></span>
                                <span>•</span>
                                <span class="text-emerald-600"><?php echo $row['points']; ?> PTS</span>
                            </div>

                            <div class="space-y-3 mb-6">
                                <div class="flex items-center text-sm text-gray-600">
                                    <i class="fa-solid fa-location-dot w-5 text-gray-400"></i>
                                    <span class="font-medium"><?php echo $row['target_area']; ?></span>
                                </div>
                                <div class="flex items-center text-sm text-gray-600">
                                    <i class="fa-solid fa-calendar-day w-5 text-gray-400"></i>
                                    <span>Ends: <?php echo date('M d, Y', strtotime($row['end_date'])); ?></span>
                                </div>
                            </div>
                        </div>

                        <a href="admin-view.php?view_id=<?php echo $c_id; ?>" class="w-full flex items-center justify-between p-3 rounded-xl transition font-bold text-xs <?php echo $p_count > 0 ? 'bg-amber-50 text-amber-700 hover:bg-amber-100' : 'bg-gray-50 text-gray-400 hover:bg-gray-100'; ?>">
                            <span class="flex items-center">
                                <i class="fa-solid fa-clipboard-check mr-2 text-sm"></i> 
                                SUBMISSIONS
                            </span>
                            <span class="bg-white px-2 py-1 rounded-md shadow-sm">
                                <?php echo $p_count; ?> PENDING
                            </span>
                        </a>
                    </div>
                    <?php endwhile; ?>
                
                            </tbody>
                        </table>
                    </div>
                </div>

            <?php else: ?>
                <div class="mb-6 flex items-center justify-between">
                    <a href="admin-view.php" class="bg-white border p-2 px-4 rounded-lg text-slate-600 hover:bg-slate-100 font-bold text-sm shadow-sm">
                        <i class="fas fa-arrow-left mr-2"></i> BACK TO CHALLENGES
                    </a>
                    <h2 class="text-xl font-black text-slate-800 uppercase tracking-tight">Reviewing Participant Evidence</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
                    <?php 
                    $sql = "SELECT p.*, CONCAT(u.first_name, ' ', u.last_name) as user_full_name 
                            FROM challenge_participation p 
                            JOIN users u ON p.user_id = u.user_id 
                            WHERE p.challenge_id = $viewing_id AND p.status = 'pending'";
                    
                    $subs = $conn->query($sql);
                    
                    if(!$subs || $subs->num_rows == 0):
                        echo "<div class='col-span-full text-center p-20 bg-white rounded-3xl italic text-slate-400 border-2 border-dashed'>No pending submissions for this challenge.</div>";
                    else:
                        while($sub = $subs->fetch_assoc()):
                            $file_name = basename($sub['file_path']);
                            $media_url = "uploads/participation/" . $file_name;
                    ?>
                    <div class="bg-white rounded-3xl border shadow-sm overflow-hidden flex flex-col hover:shadow-md transition">
                        <div class="aspect-video bg-black flex items-center justify-center overflow-hidden">
                            <?php if($sub['file_type'] == 'video'): ?>
                                <video controls class="w-full h-full">
                                    <source src="<?php echo $media_url; ?>" type="video/mp4">
                                </video>
                            <?php else: ?>
                                <img src="<?php echo $media_url; ?>" class="w-full h-full object-contain cursor-pointer" onclick="window.open(this.src)">
                            <?php endif; ?>
                        </div>

                        <div class="p-5 flex-1">
                            <div class="flex justify-between items-start mb-2">
                                <h4 class="font-bold text-slate-800"><?php echo htmlspecialchars($sub['user_full_name']); ?></h4>
                                <span class="text-[9px] text-slate-400 uppercase font-bold"><?php echo date('M d, g:i A', strtotime($sub['submitted_at'])); ?></span>
                            </div>
                            <p class="text-xs text-slate-500 italic mb-4">"<?php echo htmlspecialchars($sub['caption']); ?>"</p>

                            <form action="admin-view.php" method="POST" class="space-y-3">
                                <input type="hidden" name="participation_id" value="<?php echo $sub['participation_id']; ?>">
                                <input type="hidden" name="challenge_id" value="<?php echo $viewing_id; ?>">
                                <input type="hidden" name="status" id="status_<?php echo $sub['participation_id']; ?>" value="approved">
                                
                                <textarea name="remarks" placeholder="Add remarks or feedback..." class="w-full border p-3 rounded-xl text-xs outline-none focus:border-indigo-500 bg-slate-50"></textarea>
                                
                                <div class="grid grid-cols-2 gap-2">
                                    <button type="submit" name="review_submission" onclick="document.getElementById('status_<?php echo $sub['participation_id']; ?>').value='approved'" class="bg-emerald-600 text-white py-2 rounded-xl font-bold text-xs hover:bg-emerald-700 transition">APPROVE</button>
                                    <button type="submit" name="review_submission" onclick="document.getElementById('status_<?php echo $sub['participation_id']; ?>').value='rejected'" class="bg-red-50 text-red-600 py-2 rounded-xl font-bold text-xs hover:bg-red-100 transition">REJECT</button>
                                </div>
                            </form>
                        </div>
                    </div>
                    <?php endwhile; endif; ?>
                </div>
            <?php endif; ?>

        </main>
    </div>

    <div id="createModal" class="hidden fixed inset-0 bg-slate-900/80 flex items-center justify-center z-[100] p-4">
        <div class="bg-white rounded-3xl w-full max-w-2xl overflow-hidden shadow-2xl">
            <div class="bg-emerald-900 p-6 text-white font-bold flex justify-between items-center">
                <span id="modalHeader"><i class="fas fa-plus-circle mr-2"></i> Post New Energy Challenge</span>
                <button onclick="closeModal()" class="text-2xl hover:text-red-400 transition">&times;</button>
            </div>
            <form id="challengeForm" action="admin-view.php" method="POST" class="p-8 grid grid-cols-1 md:grid-cols-2 gap-5">
                <input type="hidden" name="challenge_id" id="form_id">

                <div class="md:col-span-2">
                    <label class="text-[10px] font-black uppercase text-slate-400">Challenge Title</label>
                    <input type="text" name="title" id="form_title" placeholder="e.g. 30-Day Aircon Efficiency" class="w-full border-2 p-3 rounded-xl outline-none focus:border-emerald-500 font-bold" required>
                </div>

                <div class="md:col-span-2">
                    <label class="text-[10px] font-black uppercase text-slate-400">Target Area (Who can see this?)</label>
                    <select name="target_area" id="form_target_area" class="w-full border-2 p-3 rounded-xl outline-none focus:border-emerald-500 text-sm font-semibold bg-white" required>
                        <option value="All">All Areas (Entire Barangay)</option>
                        <option value="Area 1">Area 1 Only</option>
                        <option value="Area 2">Area 2 Only</option>
                        <option value="Area 3">Area 3 Only</option>
                        <option value="Area 4">Area 4 Only</option>
                        <option value="Area 5">Area 5 Only</option>
                    </select>
                </div>
                
                <div>
                    <label class="text-[10px] font-black uppercase text-slate-400">Category</label>
                    <select name="category" id="form_category" class="w-full border-2 p-3 rounded-xl outline-none focus:border-emerald-500 text-sm font-semibold bg-white">
                        <option value="General Energy Practices">1. General Energy Practices</option>
                        <option value="Cleaning & Maintenance">2. Cleaning & Maintenance</option>
                        <option value="Appliance Usage & Management">3. Appliance Usage & Management</option>
                        <option value="Lighting Efficiency">4. Lighting Efficiency</option>
                        <option value="Cooling & Ventilation">5. Cooling & Ventilation</option>
                        <option value="Household Behavior & Lifestyle">6. Household Behavior & Lifestyle</option>
                        <option value="Safety & Proper Usage">7. Safety & Proper Usage</option>
                        <option value="Renewable & Alternative Practices">8. Renewable & Alternative Practices</option>
                        <option value="Community & Participation">9. Community & Participation</option>
                        <option value="Others">10. Others (Specify)</option>
                    </select>
                </div>

                <div>
                    <label class="text-[10px] font-black uppercase text-slate-400">Difficulty</label>
                    <select name="difficulty" id="form_difficulty" class="w-full border-2 p-3 rounded-xl outline-none focus:border-emerald-500 text-sm bg-white">
                        <option>Easy</option>
                        <option>Medium</option>
                        <option>Advanced</option>
                    </select>
                </div>

                <div class="md:col-span-2">
                    <label class="text-[10px] font-black uppercase text-slate-400">Objectives / Instructions</label>
                    <textarea name="description" id="form_description" placeholder="Instructions for the residents..." class="w-full border-2 p-3 rounded-xl outline-none focus:border-emerald-500 font-medium" rows="3"></textarea>
                </div>

                <div>
                    <label class="text-[10px] font-black uppercase text-slate-400">Points to Earn</label>
                    <input type="number" name="points" id="form_points" value="10" class="w-full border-2 p-3 rounded-xl font-bold text-emerald-600">
                </div>

                <div>
                    <label class="text-[10px] font-black uppercase text-slate-400">End Date</label>
                    <input type="date" name="end_date" id="form_end_date" class="w-full border-2 p-3 rounded-xl font-bold" required>
                </div>

                <button type="submit" name="post_challenge" class="md:col-span-2 bg-emerald-900 text-white py-4 rounded-2xl font-bold hover:bg-emerald-800 transition shadow-lg tracking-widest uppercase">
                    Save Challenge Info
                </button>
            </form>
        </div>
    </div>

    <script>
        // Open modal for NEW challenge
        function openCreateModal() {
            document.getElementById('challengeForm').reset();
            document.getElementById('form_id').value = '';
            document.getElementById('modalHeader').innerHTML = '<i class="fas fa-plus-circle mr-2"></i> Post New Energy Challenge';
            document.getElementById('createModal').classList.remove('hidden');
        }

        // Open modal for EDITING challenge
        function openEditModal(data) {
            document.getElementById('modalHeader').innerHTML = '<i class="fas fa-edit mr-2"></i> Edit Energy Challenge';
            
            // Fill form with data
            document.getElementById('form_id').value = data.challenge_id;
            document.getElementById('form_title').value = data.title;
            document.getElementById('form_target_area').value = data.target_area;
            document.getElementById('form_category').value = data.category;
            document.getElementById('form_difficulty').value = data.difficulty;
            document.getElementById('form_description').value = data.description;
            document.getElementById('form_points').value = data.points;
            document.getElementById('form_end_date').value = data.end_date;

            document.getElementById('createModal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('createModal').classList.add('hidden');
        }
    </script>

</body>
</html>