<?php
session_start();

// Ensure user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// Include database and PHPMailer
include 'db.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

$message = '';
$message_type = '';

// Function to reset the latest submission date for a user, effectively removing the cooldown.
function removeCooldown($conn, $user_id, $table, $date_column) {
    // Set the latest submission date to 31 days ago
    $thirty_days_ago = (new DateTime())->modify('-31 days')->format('Y-m-d H:i:s');
    $stmt = $conn->prepare("UPDATE $table SET $date_column = ? WHERE user_id = ? ORDER BY $date_column DESC LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("si", $thirty_days_ago, $user_id);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            return true;
        }
    }
    return false;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Action: Remove cooldown for ALL users
    if (isset($_POST['remove_all'])) {
        $conn->query("UPDATE user_electricity_readings SET reading_date = DATE_SUB(NOW(), INTERVAL 31 DAY) WHERE reading_date > DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $conn->query("UPDATE resident_energy_audits SET submission_date = DATE_SUB(NOW(), INTERVAL 31 DAY) WHERE submission_date > DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $message = "Cooldown has been removed for all users.";
        $message_type = 'success';
    }

    // Action: Remove cooldown for a SPECIFIC user
    if (isset($_POST['remove_specific']) && !empty($_POST['user_id_to_reset'])) {
        $user_id_to_reset = (int)$_POST['user_id_to_reset'];
        
        // Fetch user details for email notification
        $stmt_user = $conn->prepare("SELECT first_name, middle_name, last_name, email FROM users WHERE user_id = ?");
        $stmt_user->bind_param("i", $user_id_to_reset);
        $stmt_user->execute();
        $result = $stmt_user->get_result();
        
        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            
            // Attempt to remove cooldown from both tables
            $reset1 = removeCooldown($conn, $user_id_to_reset, 'user_electricity_readings', 'reading_date');
            $reset2 = removeCooldown($conn, $user_id_to_reset, 'resident_energy_audits', 'submission_date');

            if ($reset1 || $reset2) {
                // Cooldown was removed, now send email
                $full_name = trim($user['first_name'] . ' ' . $user['middle_name'] . ' ' . $user['last_name']);
                $to = $user['email'];
                $subject = "Submission Cooldown Removed by Administrator";

                $mail = new PHPMailer(true);
                try {
                    $mail->SMTPDebug = 0; 
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = 'piyasigno@gmail.com';
                    $mail->Password   = 'rzax wrel dndz rpit';
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;

                    $mail->setFrom('no-reply@yourwebsite.com', 'LGU Administration');
                    $mail->addAddress($to, $full_name);
                    $mail->isHTML(true);
                    $mail->Subject = $subject;
                    $mail->Body    = "
                    <html><body>
                        <p>Hi " . htmlspecialchars($full_name) . ",</p>
                        <p>This is to inform you that the 30-day submission cooldown on your account has been removed by the administrator.</p>
                        <p>You can now submit a new electricity reading or update your energy audit form.</p>
                        <br><p>Thank you,</p><p>LGU Administration</p>
                    </body></html>";
                    
                    $mail->send();
                    $message = "Cooldown removed for " . htmlspecialchars($full_name) . " and a notification email has been sent.";
                    $message_type = 'success';

                } catch (Exception $e) {
                    error_log("Mailer Error (Cooldown Reset): " . $mail->ErrorInfo);
                    $message = "Cooldown removed for " . htmlspecialchars($full_name) . ", but the notification email could not be sent. Error: {$mail->ErrorInfo}";
                    $message_type = 'error';
                }

            } else {
                $message = "No recent submissions found for this user. No cooldown to remove.";
                $message_type = 'info';
            }
        } else {
            $message = "Selected user not found.";
            $message_type = 'error';
        }
        $stmt_user->close();
    } elseif (isset($_POST['remove_specific']) && empty($_POST['user_id_to_reset'])) {
        $message = "Please select a user from the list.";
        $message_type = 'error';
    }
}

// Fetch all registered users for the dropdown
$users_list = [];
$sql_users = "SELECT user_id, bar_code, first_name, middle_name, last_name, email FROM users WHERE user_role = 'user' ORDER BY last_name, first_name ASC";
$result_users = $conn->query($sql_users);
if ($result_users) {
    while($row = $result_users->fetch_assoc()) {
        $users_list[] = $row;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Cooldown Management</title>
    <link rel="icon" type="image/png" href="logo.jpg"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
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
                        'lgu-tertiary': '#fa5246'
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .main-content {
            flex-grow: 1;
            padding: 1rem;
            transition: margin-left 0.3s ease-in-out;
        }
        @media (min-width: 1024px) {
            .main-content { margin-left: 16rem; }
        }
        .dashboard-card {
            background-color: white;
            padding: 1.5rem;
            border-radius: 0.75rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border: 1px solid #00332c;
        }
        .action-message-container {
            position: fixed;
            top: 1rem;
            right: 1rem;
            z-index: 1000;
            width: 90%;
            max-width: 400px;
        }
        .action-message {
            padding: 1rem;
            border-radius: 0.5rem;
            display: flex;
            align-items: center;
            font-weight: 500;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            animation: fadeOut 0.5s forwards 5s;
        }
        .action-message.success { background-color: #d4edda; color: #155724; border: 1px solid #28a745; }
        .action-message.error { background-color: #f8d7da; color: #721c24; border: 1px solid #dc3545; }
        .action-message.info { background-color: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
        .action-message .close-btn { margin-left: auto; background: none; border: none; font-size: 1.2rem; cursor: pointer; color: inherit; }
        @keyframes fadeOut { from { opacity: 1; } to { opacity: 0; } }
    </style>
</head>
<body class="bg-lgu-bg font-sans antialiased">
    <?php include 'admin-sidebar.php'; ?>
    <div class="main-content">
        <header class="flex items-center justify-between p-4 bg-white shadow-md rounded-xl mb-6">
            <h1 class="text-2xl font-bold text-lgu-headline">Cooldown Management</h1>
        </header>

        <?php if (!empty($message)): ?>
            <div id="action-message-container" class="action-message-container">
                <div class="action-message <?php echo htmlspecialchars($message_type); ?>">
                    <span><?php echo htmlspecialchars($message); ?></span>
                    <button class="close-btn" onclick="this.parentElement.remove();">&times;</button>
                </div>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="dashboard-card">
                <h2 class="text-xl font-bold text-lgu-headline mb-4">Remove Cooldown for Specific User</h2>
                <form method="POST" action="admin-cooldown.php" class="space-y-4">
                    <div>
                        <label for="user_id_to_reset" class="block text-sm font-medium text-lgu-paragraph">Select User</label>
                        <select id="user_id_to_reset" name="user_id_to_reset" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm p-2 focus:border-lgu-highlight focus:ring focus:ring-lgu-highlight focus:ring-opacity-50">
                            <option value="">-- Select a Resident --</option>
                            <?php foreach ($users_list as $user): ?>
                                <?php $display_name = trim($user['first_name'] . ' ' . $user['middle_name'] . ' ' . $user['last_name']); ?>
                                <option value="<?php echo $user['user_id']; ?>">
                                    <?php echo htmlspecialchars($display_name . ' (' . $user['bar_code'] . ') - ' . $user['email']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" name="remove_specific" class="w-full py-2 px-4 rounded-md bg-lgu-button text-lgu-button-text font-bold hover:bg-lgu-highlight transition-colors duration-200 shadow-md">
                        <i class="fas fa-user-check mr-2"></i>Remove Cooldown & Notify
                    </button>
                </form>
            </div>

            <div class="dashboard-card">
                <h2 class="text-xl font-bold text-lgu-headline mb-4">Remove Cooldown for All Users</h2>
                <p class="text-lgu-paragraph mb-4">This action will reset the 30-day submission cooldown for every user. This cannot be undone.</p>
                <form method="POST" action="admin-cooldown.php" onsubmit="return confirm('Are you sure you want to remove the cooldown for ALL users?');">
                    <button type="submit" name="remove_all" class="w-full py-2 px-4 rounded-md bg-lgu-tertiary text-white font-bold hover:bg-red-700 transition-colors duration-200 shadow-md">
                        <i class="fas fa-users-slash mr-2"></i>Remove All Cooldowns
                    </button>
                </form>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const actionMessageContainer = document.getElementById('action-message-container');
            if (actionMessageContainer) {
                setTimeout(() => {
                    actionMessageContainer.style.display = 'none';
                }, 5500);
            }
        });
    </script>
</body>
</html>