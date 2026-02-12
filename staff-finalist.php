<?php
include 'db.php';
session_start();

// --- PHPMailer Classes ---
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php'; 
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

// Security: Check if logged in and is a staff member
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
    header("Location: login.php"); exit();
}

// --- ACTION: SEND EMAIL REMINDER (ONLY FOR PENDING) ---
$mail_status = "";
if (isset($_POST['send_reminder'])) {
    $submission_id = $_POST['submission_id'];

    // Double-check status in database before sending
    $check = $conn->query("SELECT is_rewarded FROM challenge_submissions WHERE submission_id = ".intval($submission_id));
    $status = $check->fetch_assoc();

    if ($status && $status['is_rewarded'] == 0) {
        $recipient_email = $_POST['winner_email'];
        $recipient_name = $_POST['winner_name'];
        $rank = $_POST['winner_rank'];
        $challenge = $_POST['challenge_title'];

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'lgu1.infrastructureutilities@gmail.com';
            $mail->Password   = 'kpyv rwvp tmxw zvoq'; 
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;

            $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Staff - Reward Team');
            $mail->addAddress($recipient_email, $recipient_name);
            $mail->isHTML(true);

            $mail->Subject = "REMINDER: Your Reward for $challenge";
            $mail->Body = "
                <div style='font-family: Arial, sans-serif; border: 2px solid #059669; padding: 20px; border-radius: 15px;'>
                    <h2 style='color: #059669;'>Hello, " . htmlspecialchars($recipient_name) . "!</h2>
                    <p>This is a reminder that your reward for <strong>Rank #$rank</strong> in <b>$challenge</b> is still waiting for you.</p>
                    <p>Please visit the <strong>Barangay Hall</strong> with a valid ID to claim it.</p>
                    <br>
                    <p>Best Regards,<br><strong>Staff Operations Team</strong></p>
                </div>";

            $mail->send();
            $mail_status = "sent";
        } catch (Exception $e) {
            error_log("Mail Error: " . $mail->ErrorInfo);
            $mail_status = "error";
        }
    } else {
        $mail_status = "already_rewarded";
    }
}

// --- DATA FETCHING ---
// Fetch Top 10 Winners including their reward status
$top_query = "SELECT cs.submission_id, cs.ranking, cs.is_rewarded, u.first_name, u.last_name, u.email, u.profile_picture_attachment, c.title as challenge_title 
              FROM challenge_submissions cs
              JOIN users u ON cs.user_id = u.user_id
              JOIN challenges c ON cs.challenge_id = c.challenge_id
              WHERE cs.ranking BETWEEN 1 AND 10 
              AND cs.judging_status = 'Finalist'
              ORDER BY cs.ranking ASC";
$top_result = $conn->query($top_query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Staff Finalists & Reward Management</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-[#f8fafc] lg:ml-72 p-8 font-sans">

    <?php include 'staff-sidebar.php'; ?>

    <main class="flex-1 p-8">
        <div class="flex justify-between items-center mb-8">
            <div>
                <h1 class="text-3xl font-black text-slate-800 uppercase tracking-tight">Challenge Winners</h1>
                <p class="text-slate-500 text-sm">Reminders can only be sent to winners with <span class="text-amber-600 font-bold">Pending</span> rewards.</p>
            </div>
            <?php if($mail_status == "sent"): ?>
                <div class="bg-emerald-500 text-white px-6 py-3 rounded-2xl text-xs font-bold shadow-lg">
                    <i class="fa fa-check-circle mr-2"></i> EMAIL SENT
                </div>
            <?php elseif($mail_status == "already_rewarded"): ?>
                <div class="bg-amber-500 text-white px-6 py-3 rounded-2xl text-xs font-bold shadow-lg">
                    <i class="fa fa-exclamation-triangle mr-2"></i> ALREADY CLAIMED
                </div>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-12">
            <?php if($top_result->num_rows > 0): ?>
                <?php while($row = $top_result->fetch_assoc()): 
                    $rank = $row['ranking'];
                    $isPending = ($row['is_rewarded'] == 0);
                    $bgColor = $rank == 1 ? 'bg-yellow-100 border-yellow-400' : ($rank <= 3 ? 'bg-emerald-50 border-emerald-200' : 'bg-white border-slate-200');
                ?>
                <div class="p-6 rounded-[2.5rem] border-2 shadow-sm transition-all <?php echo $bgColor; ?>">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-4">
                            <div class="relative">
                                <img src="uploads/<?php echo $row['profile_picture_attachment'] ?: 'noprofile.jpg'; ?>" class="w-14 h-14 rounded-2xl object-cover border-2 border-white">
                                <span class="absolute -top-2 -right-2 bg-black text-white text-[10px] font-black w-6 h-6 flex items-center justify-center rounded-full">#<?php echo $rank; ?></span>
                            </div>
                            <div>
                                <h3 class="font-bold text-slate-800 leading-tight"><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></h3>
                                <div class="mt-1">
                                    <?php if($isPending): ?>
                                        <span class="text-[9px] font-black uppercase text-amber-600 bg-amber-100 px-2 py-0.5 rounded">Pending</span>
                                    <?php else: ?>
                                        <span class="text-[9px] font-black uppercase text-emerald-600 bg-emerald-100 px-2 py-0.5 rounded">Claimed</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <?php if($isPending): ?>
                        <form method="POST" onsubmit="return confirm('Send reminder to <?php echo $row['first_name']; ?>?')">
                            <input type="hidden" name="submission_id" value="<?php echo $row['submission_id']; ?>">
                            <input type="hidden" name="winner_email" value="<?php echo $row['email']; ?>">
                            <input type="hidden" name="winner_name" value="<?php echo $row['first_name']; ?>">
                            <input type="hidden" name="winner_rank" value="<?php echo $rank; ?>">
                            <input type="hidden" name="challenge_title" value="<?php echo $row['challenge_title']; ?>">
                            <button name="send_reminder" class="w-10 h-10 bg-white hover:bg-emerald-600 hover:text-white text-emerald-600 rounded-xl border border-emerald-200 transition-all flex items-center justify-center shadow-sm">
                                <i class="fa fa-paper-plane text-xs"></i>
                            </button>
                        </form>
                        <?php else: ?>
                        <div class="w-10 h-10 flex items-center justify-center text-emerald-500 bg-emerald-100 rounded-xl">
                            <i class="fa fa-check text-xs"></i>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="col-span-full p-10 text-center bg-white rounded-3xl border border-dashed border-slate-300 text-slate-400 italic">No ranked winners found.</div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>