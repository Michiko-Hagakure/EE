<?php
session_start();
include 'db.php';

// PHPMailer Classes
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php'; 
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

// Security Check: Staff or Admin access
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_role'], ['staff', 'admin'])) {
    header("Location: login.php");
    exit();
}

// --- Handle Bulk Email Action ---
$email_status = "";
if (isset($_POST['send_mass_reminder'])) {
    $mail = new PHPMailer(true);
    try {
        // SMTP Server Settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'lgu1.infrastructureutilities@gmail.com';
        $mail->Password   = 'kpyv rwvp tmxw zvoq';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Barangay Capri Community Action');

        // Fetch all approved residents
        $res_query = "SELECT email, first_name, last_name FROM users WHERE user_role = 'resident' AND status = 'approved'";
        $residents = mysqli_query($conn, $res_query);

        $mail->isHTML(true);
        $mail->Subject = 'Community Notice: Stay Active in Barangay Capri Activities!';

        while ($row = mysqli_fetch_assoc($residents)) {
            $mail->clearAddresses();
            $mail->addAddress($row['email'], $row['first_name'] . ' ' . $row['last_name']);
            
            $mail->Body = "
                <div style='font-family: sans-serif; max-width: 600px; margin: auto; border: 1px solid #e2e8f0; border-radius: 15px; padding: 20px;'>
                    <h2 style='color: #00473e;'>Hello, " . htmlspecialchars($row['first_name']) . "!</h2>
                    <p>We've noticed the community is thriving, and we want <strong>YOU</strong> to be a bigger part of it!</p>
                    <p>Don't forget to participate in our ongoing challenges and submit your electricity readings. Top residents are recognized on our leaderboard and earn special rewards.</p>
                    <div style='background: #f0fdf4; padding: 15px; border-radius: 10px; margin: 20px 0;'>
                        <p style='margin: 0; color: #166534; font-weight: bold;'>Ways to contribute:</p>
                        <ul style='color: #166534;'>
                            <li>Join Community Challenges</li>
                            <li>Comply with Electricity Monitoring</li>
                            <li>Attend Live Information Sessions</li>
                            <li>Learn from Campaigns</li>
                        </ul>
                    </div>
                    <p>Let's work together for a greener Barangay Capri!</p>
                    <hr style='border: 0; border-top: 1px solid #eee; margin: 20px 0;'>
                    <p style='font-size: 11px; color: #94a3b8;'>Best Regards,<br><strong>Barangay Capri Energy Efficiency Team</strong></p>
                </div>";
            $mail->send();
        }
        $email_status = "success";
    } catch (Exception $e) {
        $email_status = "error";
        error_log("Mass Mail Error: " . $mail->ErrorInfo);
    }
}

// --- Leaderboard Data Fetching ---
$filter = $_GET['filter'] ?? 'all';
$date_condition = ($filter == 'month') ? " AND created_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)" : (($filter == 'week') ? " AND created_at >= DATE_SUB(NOW(), INTERVAL 1 WEEK)" : "");

$query = "SELECT u.*, 
            (SELECT COUNT(*) FROM user_electricity_readings WHERE user_id = u.user_id) as total_readings,
            (SELECT COUNT(*) FROM challenge_submissions WHERE user_id = u.user_id AND status = 'Approved' AND ranking BETWEEN 1 AND 10 $date_condition) as approved_challenges,
            (SELECT COUNT(DISTINCT youtube_id, DATE(created_at)) FROM live_sessions WHERE viewer_list LIKE CONCAT('%', u.first_name, ' ', u.last_name, '%') $date_condition) as live_join_count,
            ((SELECT COUNT(*) FROM user_electricity_readings WHERE user_id = u.user_id) +
             (SELECT COUNT(*) FROM challenge_submissions WHERE user_id = u.user_id AND status = 'Approved' AND ranking BETWEEN 1 AND 10 $date_condition) +
             (SELECT COUNT(DISTINCT youtube_id, DATE(created_at)) FROM live_sessions WHERE viewer_list LIKE CONCAT('%', u.first_name, ' ', u.last_name, '%') $date_condition)
            ) AS engagement_score
          FROM users u WHERE u.user_role = 'resident' AND u.status = 'approved'
          ORDER BY engagement_score DESC LIMIT 50";
$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Staff | Community Recognition</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-slate-50 font-sans">

    <?php include('staff-sidebar.php'); ?>

    <div class="lg:ml-72 p-8">
        
        <div class="flex flex-col md:flex-row justify-between items-center mb-10 bg-[#00473e] p-8 rounded-[2rem] text-white shadow-xl">
            <div>
                <h1 class="text-3xl font-black">Recognition Board</h1>
                <p class="text-emerald-100 opacity-80">Monitor resident engagement and encourage participation.</p>
            </div>
            
            <form method="POST" onsubmit="return confirm('Send reminder email to all residents?');">
                <button type="submit" name="send_mass_reminder" class="bg-amber-400 hover:bg-amber-500 text-amber-950 px-6 py-3 rounded-xl font-bold flex items-center gap-2 transition-all shadow-lg">
                    <i class="fa-solid fa-paper-plane"></i> Send Mass Engagement Email
                </button>
            </form>
        </div>

        <?php if($email_status == 'success'): ?>
            <div class="bg-emerald-100 border-l-4 border-emerald-500 text-emerald-700 p-4 mb-6 rounded-r-xl font-bold flex items-center">
                <i class="fa-solid fa-circle-check mr-2"></i> Mass email sent successfully to all residents!
            </div>
        <?php endif; ?>

        <div class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                <h3 class="font-black text-slate-800 uppercase tracking-tight text-sm">Active Resident Rankings</h3>
                <div class="flex gap-2">
                    <a href="?filter=all" class="px-3 py-1 text-[10px] font-bold rounded-lg <?php echo $filter=='all'?'bg-[#00473e] text-white':'bg-white border text-slate-400'?>">ALL</a>
                    <a href="?filter=month" class="px-3 py-1 text-[10px] font-bold rounded-lg <?php echo $filter=='month'?'bg-[#00473e] text-white':'bg-white border text-slate-400'?>">MONTH</a>
                </div>
            </div>
            <table class="w-full text-left">
                <thead class="bg-slate-50 text-[10px] font-black text-slate-400 uppercase tracking-wider">
                    <tr>
                        <th class="px-6 py-4 text-center">Rank</th>
                        <th class="px-6 py-4">Resident</th>
                        <th class="px-6 py-4 text-center">Readings</th>
                        <th class="px-6 py-4 text-center">Challenge Wins</th>
                        <th class="px-6 py-4 text-center">Live Joins</th>
                        <th class="px-6 py-4 text-center">Total Score</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php $rank = 1; while($row = mysqli_fetch_assoc($result)): ?>
                    <tr class="hover:bg-slate-50/50 transition-colors group">
                        <td class="px-6 py-4 text-center font-bold text-slate-400"><?php echo $rank++; ?></td>
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-3">
                                <img src="uploads/<?php echo $row['profile_picture_attachment'] ?: 'default.png'; ?>" class="w-10 h-10 rounded-full object-cover">
                                <div>
                                    <div class="text-sm font-bold text-slate-800"><?php echo $row['first_name'].' '.$row['last_name']; ?></div>
                                    <div class="text-[9px] text-slate-400 font-bold uppercase"><?php echo $row['area']; ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 text-center text-sm font-bold text-blue-600"><?php echo $row['total_readings']; ?></td>
                        <td class="px-6 py-4 text-center text-sm font-bold text-emerald-600"><?php echo $row['approved_challenges']; ?></td>
                        <td class="px-6 py-4 text-center text-sm font-bold text-purple-600"><?php echo $row['live_join_count']; ?></td>
                        <td class="px-6 py-4 text-center">
                            <span class="px-3 py-1 bg-[#00473e] text-white rounded-lg font-black text-xs"><?php echo $row['engagement_score']; ?></span>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>