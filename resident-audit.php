<?php
// resident-audit.php - Resident View for Consumption Status and Audit Tracker

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
session_start();
date_default_timezone_set('Asia/Manila');

include 'db.php'; // Database connection

// --- GLOBAL CONFIGURATION ---
$WEB_UPLOAD_PATH = 'uploads/'; 
$DEFAULT_AVATAR_PATH = 'assets/default_avatar.png'; 
$HIGH_USAGE_THRESHOLD_KWH = 200; // Simulated high usage baseline for flagging
// --- END GLOBAL CONFIGURATION ---


// --- ACCESS CONTROL: Check for login and resident role ---
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'resident') {
    header("Location: login.php");
    exit();
}
$user_id = $_SESSION['user_id'];
// --- END ACCESS CONTROL ---


// --- FEEDBACK SUBMISSION ACTION ---
if (isset($_POST['submit_feedback'])) {
    $assignment_id = filter_var($_POST['assignment_id'], FILTER_VALIDATE_INT);
    $rating = filter_var($_POST['rating'], FILTER_VALIDATE_INT);
    $comments = trim($_POST['comments']);
    
    // Check if feedback already exists for this specific assignment
    $check_stmt = $conn->prepare("SELECT feedback_id FROM audit_feedback WHERE assignment_id = ?");
    $check_stmt->bind_param("i", $assignment_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows > 0) {
        echo "<script>alert('You have already submitted feedback for this audit.'); window.location.href='resident-audit.php';</script>";
    } elseif ($assignment_id && $rating && $rating >= 1 && $rating <= 5) {
        // Insert Feedback
        $insert_stmt = $conn->prepare("INSERT INTO audit_feedback (assignment_id, resident_user_id, rating, comments, feedback_date) VALUES (?, ?, ?, ?, NOW())");
        $insert_stmt->bind_param("iiss", $assignment_id, $user_id, $rating, $comments);
        
        if ($insert_stmt->execute()) {
            echo "<script>alert('Thank you for your feedback! It has been submitted.'); window.location.href='resident-audit.php';</script>";
            exit();
        } else {
            echo "<script>alert('ERROR: Failed to submit feedback. (DB Error)');</script>";
        }
        $insert_stmt->close();
    } else {
        echo "<script>alert('ERROR: Invalid feedback data.');</script>";
    }
    exit();
}
// --- END FEEDBACK SUBMISSION ACTION ---


// --- DATA FETCHING FOR RESIDENT ---
$current_audit = null;
$consumption_data = [];
$feedback_history = null; // Latest findings
$is_flagged = false;
$flag_message = "";
$feedback_given = false;
$latest_completed_assignment_id = null;


// 1. Fetch Latest Audit Status
$stmt_audit = $conn->prepare("
    SELECT 
        a.assignment_id, a.status, a.scheduled_date, a.reason,
        CONCAT(s.first_name, ' ', s.last_name) AS staff_name
    FROM 
        audit_assignments a
    JOIN 
        users s ON a.staff_user_id = s.user_id
    WHERE 
        a.resident_user_id = ? 
    ORDER BY a.assignment_id DESC LIMIT 1
");
if ($stmt_audit) {
    $stmt_audit->bind_param("i", $user_id);
    $stmt_audit->execute();
    $current_audit = $stmt_audit->get_result()->fetch_assoc();
    $stmt_audit->close();
}

// 2. Fetch Monthly Consumption for Chart (Last 6 months)
$stmt_consumption = $conn->prepare("
    SELECT 
        DATE_FORMAT(reading_date, '%Y-%m') as month_year, 
        SUM(meter_reading) as total_kwh,
        SUM(bill_amount) as total_bill
    FROM 
        user_electricity_readings
    WHERE 
        user_id = ? AND reading_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY 
        month_year
    ORDER BY 
        month_year ASC
");
if ($stmt_consumption) {
    $stmt_consumption->bind_param("i", $user_id);
    $stmt_consumption->execute();
    $result_consumption = $stmt_consumption->get_result();
    while ($row = $result_consumption->fetch_assoc()) {
        $consumption_data[] = $row;
    }
    $stmt_consumption->close();
}

// 3. Check for high usage flag (3-month stable high consumption check)
if (count($consumption_data) >= 3) {
    $last_3_kwh = array_slice($consumption_data, -3);
    $total_kwh_last_3 = array_sum(array_column($last_3_kwh, 'total_kwh'));
    $average_kwh_last_3 = $total_kwh_last_3 / 3;
    
    if ($average_kwh_last_3 > $HIGH_USAGE_THRESHOLD_KWH) {
        $is_flagged = true;
        $flag_message = "Your household’s average energy use (KWh) of " . number_format($average_kwh_last_3, 2) . " has been consistently higher than our baseline for the past 3 months. A staff visit may be scheduled to help identify saving opportunities.";
    }
}

// 4. Fetch Latest Findings/Recommendations AND Check for Feedback Status
if ($current_audit && $current_audit['status'] == 'Completed') {
    $latest_completed_assignment_id = $current_audit['assignment_id'];
    
    // Fetch Findings
    $stmt_findings = $conn->prepare("
        SELECT 
            f.recommendations, f.finding_details, a.scheduled_date
        FROM 
            audit_assignments a
        JOIN 
            audit_findings f ON a.assignment_id = f.assignment_id
        WHERE 
            a.assignment_id = ? 
    ");
    if ($stmt_findings) {
        $stmt_findings->bind_param("i", $latest_completed_assignment_id);
        $stmt_findings->execute();
        $feedback_history = $stmt_findings->get_result()->fetch_assoc();
        $stmt_findings->close();
    }
    
    // Check if feedback was already given for this assignment
    $stmt_check_feedback = $conn->prepare("SELECT feedback_id FROM audit_feedback WHERE assignment_id = ?");
    if ($stmt_check_feedback) {
        $stmt_check_feedback->bind_param("i", $latest_completed_assignment_id);
        $stmt_check_feedback->execute();
        if ($stmt_check_feedback->get_result()->num_rows > 0) {
            $feedback_given = true;
        }
        $stmt_check_feedback->close();
    }
}

// Optional: Request Audit Logic
if (isset($_POST['request_audit'])) {
    if (!$current_audit || ($current_audit['status'] !== 'Pending' && $current_audit['status'] !== 'Ongoing')) {
        $insert_stmt = $conn->prepare("INSERT INTO audit_assignments (resident_user_id, staff_user_id, assigned_date, scheduled_date, status, reason) VALUES (?, ?, NOW(), ?, 'Pending', 'Resident Request')");
        
        // Placeholder Staff ID (must exist in 'staff' role)
        $placeholder_staff_id = 1; 
        $future_date = date('Y-m-d', strtotime('+7 days'));
        
        $insert_stmt->bind_param("iis", $user_id, $placeholder_staff_id, $future_date);
        if ($insert_stmt->execute()) {
            echo "<script>alert('Audit visit requested successfully! We will contact you soon.'); window.location.href='resident-audit.php';</script>";
            exit();
        } else {
            echo "<script>alert('ERROR: Failed to submit audit request.');</script>";
        }
        $insert_stmt->close();
    } else {
         echo "<script>alert('You already have an active audit: {$current_audit['status']}.');</script>";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Energy Status</title>
    <link rel="icon" type="image/png" href="logo.jpg"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'base-bg': '#f8f8f8', 
                        'primary-text': '#1f2937', 
                        'secondary-text': '#4b5563', 
                        'accent-btn': '#10b981', 
                        'accent-hover': '#059669', 
                        'card-bg': 'white', 
                        'border-color': '#e5e7eb', 
                        'lgu-headline': '#00473e', 
                    },
                    boxShadow: {
                        'custom': '0 1px 3px 0 rgba(0, 0, 0, 0.05), 0 1px 2px 0 rgba(0, 0, 0, 0.05)',
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .main-content-wrapper { max-width: 1400px; margin: 0 auto; }
        .main-content { transition: margin-left 0.3s ease-in-out; }
        @media (min-width: 1024px) { 
            .main-content { margin-left: 16rem; } 
        } 
        .dashboard-card { background-color: white; padding: 1.5rem; border-radius: 0.5rem; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05); border: 1px solid #e5e7eb; }
        .lgu-headline { color: #00473e; }
        .star-rating i { cursor: pointer; color: #e5e7eb; transition: color 0.2s; }
        .star-rating i.filled { color: #facc15; }
    </style>
</head>

<body class="bg-gray-100 font-sans p-4 md:p-8">

    <?php include 'user-sidebar.php'; // Resident sidebar ?>
    
    <div id="sidebar-overlay" class="fixed inset-0 bg-black/50 z-30 hidden lg:hidden"></div>

    <div class="main-content">
        <div class="main-content-wrapper">
            <header class="mb-6 mt-14 lg:mt-0 hidden lg:block flex items-center space-x-3 border-b pb-4"> 
                <h1 class="text-3xl font-bold text-lgu-headline">My Energy Status</h1>
            </header>

            <?php if ($is_flagged): ?>
            <div class="p-4 mb-6 bg-red-100 border-l-4 border-red-500 text-red-700 rounded-lg" role="alert">
                <p class="font-bold"><i class="fas fa-exclamation-triangle mr-2"></i>Urgent Alert: High Usage Detected</p>
                <p class="text-sm"><?php echo $flag_message; ?></p>
            </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                <div class="dashboard-card lg:col-span-1">
                    <h2 class="text-xl font-semibold text-gray-800 mb-4 border-b pb-2">Audit Status Tracker</h2>
                    
                    <?php if ($current_audit): ?>
                        <div class="p-4 rounded-lg 
                            <?php 
                                $status = $current_audit['status'];
                                if ($status == 'Pending') echo 'bg-yellow-50 border border-yellow-300';
                                else if ($status == 'Ongoing') echo 'bg-orange-50 border border-orange-300';
                                else if ($status == 'Completed') echo 'bg-green-50 border border-green-300';
                                else echo 'bg-gray-50 border border-gray-300';
                            ?>">
                            <p class="text-lg font-bold text-gray-800 mb-1">Status: <?php echo htmlspecialchars($status); ?></p>
                            <p class="text-sm text-gray-600">
                                <?php if ($status == 'Pending' || $status == 'Ongoing'): ?>
                                    Staff Assigned: <?php echo htmlspecialchars($current_audit['staff_name']); ?><br>
                                    Scheduled Visit: <?php echo date('M j, Y', strtotime($current_audit['scheduled_date'])); ?>
                                <?php elseif ($status == 'Completed'): ?>
                                    Audit completed on <?php echo date('M j, Y', strtotime($current_audit['scheduled_date'])); ?>. See recommendations below.
                                <?php else: ?>
                                    No active audit.
                                <?php endif; ?>
                            </p>
                        </div>
                    <?php else: ?>
                        <div class="p-4 bg-gray-50 border border-gray-300 text-center rounded-lg">
                            <p class="text-sm text-gray-600">No active or scheduled audit.</p>
                            <form method="POST" action="resident-audit.php">
                                <button type="submit" name="request_audit" class="mt-3 text-sm py-2 px-4 rounded-md text-white bg-blue-500 hover:bg-blue-600">Request Voluntary Audit Visit</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="dashboard-card lg:col-span-2">
                    <h2 class="text-xl font-semibold text-gray-800 mb-4 border-b pb-2">Monthly Electricity Trend (kWh)</h2>
                    <div class="h-64">
                        <canvas id="consumptionChart"></canvas>
                    </div>
                    <p class="mt-4 text-xs text-gray-500">The chart shows your kWh consumption over the last 6 months. The red dashed line is the simulated Barangay Average (<?php echo $HIGH_USAGE_THRESHOLD_KWH; ?> kWh).</p>
                </div>
            </div>

            <div class="dashboard-card">
                <h2 class="text-xl font-semibold text-gray-800 mb-4 border-b pb-2">Personalized Energy Saving Tips & Audit Findings</h2>
                
                <?php if ($feedback_history): ?>
                    <h3 class="font-bold text-lg text-green-700 mb-2">Latest Audit Summary (<?php echo date('M j, Y', strtotime($feedback_history['scheduled_date'])); ?>)</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <p class="font-semibold text-gray-700">Staff Findings:</p>
                            <ul class="list-disc list-inside ml-2 text-sm text-gray-600">
                                <?php 
                                    $findings = json_decode($feedback_history['finding_details'] ?? '[]', true);
                                    if (is_array($findings) && !empty($findings)) {
                                        foreach($findings as $f) {
                                            echo "<li>" . htmlspecialchars($f) . "</li>";
                                        }
                                    } else {
                                        echo "<li>No specific findings recorded.</li>";
                                    }
                                ?>
                            </ul>
                        </div>
                        <div>
                            <p class="font-semibold text-gray-700">Recommendations:</p>
                            <p class="text-sm text-gray-600"><?php echo nl2br(htmlspecialchars($feedback_history['recommendations'])); ?></p>
                        </div>
                    </div>
                <?php else: ?>
                    <h3 class="font-bold text-lg text-gray-500 mb-2">General Energy Tips:</h3>
                    <ul class="list-disc list-inside ml-2 text-sm text-gray-600">
                        <li>Unplug electronic devices when not in use (phantom load).</li>
                        <li>Switch to LED bulbs for all lighting fixtures.</li>
                        <li>Clean your air conditioner filters monthly to maintain efficiency.</li>
                        <li>Consider attending our next Energy Saving Seminar on May 15th!</li>
                    </ul>
                <?php endif; ?>
            </div>
            
            <div class="dashboard-card mt-6">
                 <h2 class="text-xl font-semibold text-gray-800 mb-4 border-b pb-2">Feedback & Audit History</h2>
                 
                 <?php if ($latest_completed_assignment_id && !$feedback_given): ?>
                    <p class="text-sm text-gray-600 mb-3">Please rate your experience with the staff audit visit from <?php echo date('M j, Y', strtotime($current_audit['scheduled_date'])); ?>.</p>
                    <button onclick="openFeedbackModal(<?php echo $latest_completed_assignment_id; ?>)" class="text-sm py-2 px-4 rounded-md text-white bg-purple-600 hover:bg-purple-700">Submit Feedback</button>
                 <?php elseif ($feedback_given): ?>
                     <div class="p-3 bg-indigo-50 border border-indigo-300 rounded-md">
                        <p class="text-sm text-indigo-700 font-semibold"><i class="fas fa-check-circle mr-2"></i>Feedback Submitted</p>
                        <p class="text-xs text-indigo-600 mt-1">Thank you! Your feedback for the latest audit has been recorded.</p>
                     </div>
                 <?php else: ?>
                    <p class="text-sm text-gray-500">No completed audit history available for feedback.</p>
                 <?php endif; ?>
            </div>

        </div>
    </div>
    
    <div id="feedback-modal" class="fixed inset-0 bg-gray-600 bg-opacity-75 z-50 hidden justify-center items-center">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-md mx-4 p-6">
            <h3 class="text-xl font-bold text-gray-800 border-b pb-2 mb-4">Rate Your Audit Experience</h3>
            <form method="POST" action="resident-audit.php">
                <input type="hidden" name="assignment_id" id="feedback-assignment-id-input">
                
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700">Staff Rating (1=Poor, 5=Excellent)</label>
                    <div id="star-rating" class="star-rating text-3xl mt-1 space-x-1">
                        <i class="far fa-star" data-rating="1"></i>
                        <i class="far fa-star" data-rating="2"></i>
                        <i class="far fa-star" data-rating="3"></i>
                        <i class="far fa-star" data-rating="4"></i>
                        <i class="far fa-star" data-rating="5"></i>
                    </div>
                    <input type="hidden" name="rating" id="rating-input" required value="">
                </div>
                
                <div class="mb-6">
                    <label for="comments" class="block text-sm font-medium text-gray-700">Comments (Optional)</label>
                    <textarea id="comments" name="comments" rows="3" class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm p-2"></textarea>
                </div>
                
                <div class="flex justify-end space-x-3">
                    <button type="button" onclick="hideFeedbackModal()" class="py-2 px-4 rounded-md text-sm font-semibold text-gray-700 border border-gray-300 hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" name="submit_feedback" class="py-2 px-4 rounded-md text-sm font-semibold text-white bg-accent-btn hover:bg-accent-hover transition-colors">Submit Feedback</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        // Chart.js initialization
        document.addEventListener('DOMContentLoaded', () => {
            const chartData = <?php echo json_encode($consumption_data); ?>;
            const labels = chartData.map(d => {
                const parts = d.month_year.split('-');
                return new Date(parts[0], parts[1] - 1).toLocaleString('default', { month: 'short', year: '2-digit' });
            });
            const dataKwh = chartData.map(d => d.total_kwh);
            const barangayAvg = Array(labels.length).fill(<?php echo $HIGH_USAGE_THRESHOLD_KWH; ?>); 

            const ctx = document.getElementById('consumptionChart').getContext('2d');
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'My kWh Consumption',
                            data: dataKwh,
                            borderColor: '#3b82f6', // Blue
                            backgroundColor: 'rgba(59, 130, 246, 0.1)',
                            fill: true,
                            tension: 0.3
                        },
                        {
                            label: 'Barangay Avg. kWh (Threshold)',
                            data: barangayAvg,
                            borderColor: '#ef4444', // Red
                            borderDash: [5, 5],
                            backgroundColor: 'transparent',
                            pointRadius: 0,
                            tension: 0.3
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'kWh'
                            }
                        }
                    }
                }
            });

            // Feedback Modal/Star Rating Logic
            const starRating = document.getElementById('star-rating');
            const ratingInput = document.getElementById('rating-input');
            const stars = starRating.querySelectorAll('i');

            stars.forEach(star => {
                star.addEventListener('click', (e) => {
                    const rating = e.target.getAttribute('data-rating');
                    ratingInput.value = rating;
                    
                    // Update star visual
                    stars.forEach(s => {
                        const sRating = s.getAttribute('data-rating');
                        if (sRating <= rating) {
                            s.classList.remove('far');
                            s.classList.add('fas', 'filled');
                        } else {
                            s.classList.remove('fas', 'filled');
                            s.classList.add('far');
                        }
                    });
                });
            });
        });
        
        function openFeedbackModal(assignmentId) {
            document.getElementById('feedback-assignment-id-input').value = assignmentId;
            document.getElementById('feedback-modal').classList.remove('hidden');
            document.getElementById('feedback-modal').classList.add('flex');
            document.body.style.overflow = 'hidden';
            
            // Reset stars/rating on open
            const ratingInput = document.getElementById('rating-input');
            ratingInput.value = '';
            document.getElementById('star-rating').querySelectorAll('i').forEach(s => {
                s.classList.remove('fas', 'filled');
                s.classList.add('far');
            });
             document.getElementById('comments').value = '';
        }

        function hideFeedbackModal() {
            document.getElementById('feedback-modal').classList.add('hidden');
            document.getElementById('feedback-modal').classList.remove('flex');
            document.body.style.overflow = '';
        }
    </script>
</body>
</html>