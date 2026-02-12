<?php
// Start session and include database connection
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'db.php'; // Ensure this points to your database connection file

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// --- AJAX ATTENDANCE LOGGING ENDPOINT ---
if (isset($_POST['ajax_log']) && isset($_POST['barcode']) && isset($_POST['seminar_id'])) {
    
    // 1. Get data and sanitize/normalize the scanned barcode
    $raw_barcode = $_POST['barcode'];
    $scanned_barcode = htmlspecialchars(trim(strtoupper($raw_barcode)));

    // CRITICAL FIX: Strip the prefix if it exists (for old QR codes)
    $prefix = 'RESIDENT-ID-';
    $db_search_barcode = $scanned_barcode;
    
    if (strpos($scanned_barcode, $prefix) === 0) {
        $db_search_barcode = substr($scanned_barcode, strlen($prefix));
    }
    
    $target_seminar_id = htmlspecialchars($_POST['seminar_id']);
    
    // Fetch event name (required for the attendance table)
    $event_name = 'Unknown Event';
    if ($target_seminar_id && $target_seminar_id != '0') {
        $stmt = $conn->prepare("SELECT seminar_title FROM seminars WHERE seminar_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $target_seminar_id);
            $stmt->execute();
            $event_result = $stmt->get_result();
            if ($event_result->num_rows > 0) {
                $event_name = $event_result->fetch_assoc()['seminar_title'];
            }
            $stmt->close();
        }
    }

    $response = ['status' => 'error', 'message' => 'System error: Invalid request parameters.'];

    if ($db_search_barcode && $target_seminar_id && $target_seminar_id != '0' && $event_name != 'Unknown Event') {
        
        // 2. Look up the resident using the stripped value
        $sql = "
            SELECT user_id, first_name, last_name, status, area 
            FROM users 
            WHERE bar_code = ?
        ";
        $stmt = $conn->prepare($sql);
        
        if ($stmt) {
            $stmt->bind_param("s", $db_search_barcode);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $resident_db = $result->fetch_assoc();
                $user_id = $resident_db['user_id'];
                $resident_area = $resident_db['area']; 
                $resident_name = "{$resident_db['first_name']} {$resident_db['last_name']} ({$resident_db['area']})";
                
                // 3. Check for status and log attendance
                if ($resident_db['status'] === 'approved') {
                    $dup_sql = "SELECT attendance_id, timestamp FROM attendance WHERE user_id = ? AND event_name = ? AND DATE(timestamp) = CURDATE()";
                    $dup_stmt = $conn->prepare($dup_sql);
                    $dup_stmt->bind_param("is", $user_id, $event_name);
                    $dup_stmt->execute();
                    $dup_result = $dup_stmt->get_result();
                    
                    if ($dup_result->num_rows > 0) {
                        $dup_time = $dup_result->fetch_assoc()['timestamp'];
                        $response = ['status' => 'duplicate', 'message' => "RESIDENT ALREADY LOGGED for **{$event_name}** today.", 'resident' => $resident_name, 'timestamp' => date('M j, Y - h:i A', strtotime($dup_time))];
                    } 
                    // 4. Log the attendance
                    else {
                        $log_stmt = $conn->prepare("INSERT INTO attendance (user_id, event_name, area) VALUES (?, ?, ?)");
                        $log_stmt->bind_param("iss", $user_id, $event_name, $resident_area);
                        
                        if ($log_stmt->execute()) {
                            $response = ['status' => 'success', 'message' => "ATTENDANCE LOGGED SUCCESSFULLY!", 'resident' => $resident_name, 'timestamp' => date('M j, Y - h:i A')];
                        } else {
                            $response = ['status' => 'error', 'message' => "Database error: Could not log attendance.", 'resident' => $resident_name];
                        }
                        $log_stmt->close();
                    }
                    $dup_stmt->close();

                } else {
                    $response = ['status' => 'warning', 'message' => "PROFILE FOUND, BUT STATUS IS **" . strtoupper($resident_db['status']) . "**. Attendance not logged.", 'resident' => $resident_name];
                }

            } else {
                // Fails here if not found. We provide a clear error message with the scanned value.
                $response = ['status' => 'error', 'message' => "SCAN FAILED: Barcode **'{$scanned_barcode}'** was searched as **'{$db_search_barcode}'** but not found in user records. Please check the Barcode ID and User Status."];
            }
            $stmt->close();
        } else {
            $response = ['status' => 'error', 'message' => "System Error: Could not prepare database statement."];
        }
    } elseif (!$db_search_barcode) {
        $response = ['status' => 'error', 'message' => "ERROR: No barcode detected. Please try scanning again."];
    } elseif ($target_seminar_id == '0' || $event_name == 'Unknown Event') {
        $response = ['status' => 'error', 'message' => "ERROR: Please select an **Event** from the dropdown before scanning or entering a barcode."];
    }
    
    // Send JSON response and exit
    header('Content-Type: application/json');
    echo json_encode($response);
    exit();
}
// --- END AJAX ENDPOINT ---


// --- Initial Setup and Event Name Handling ---

// 1. Fetch available seminars for the dropdown
$seminars = [];
$seminars_result = $conn->query("SELECT seminar_id, seminar_title, seminar_date FROM seminars ORDER BY seminar_date DESC");
if ($seminars_result) {
    while ($row = $seminars_result->fetch_assoc()) {
        $seminars[] = $row;
    }
}

// 2. Determine the target event for logging/viewing
$target_seminar_id = isset($_SESSION['current_seminar_id']) ? $_SESSION['current_seminar_id'] : (empty($seminars) ? null : $seminars[0]['seminar_id']);

if (isset($_POST['set_seminar_id'])) {
    $target_seminar_id = htmlspecialchars($_POST['set_seminar_id']);
    $_SESSION['current_seminar_id'] = $target_seminar_id;
    
    // Clear barcode from GET after seminar switch
    if (isset($_GET['barcode']) || isset($_POST['manual_barcode'])) {
        header("Location: admin-attendance.php");
        exit();
    }
}

$event_name = 'No Seminar Selected';
if ($target_seminar_id && $target_seminar_id != '0') {
    $stmt = $conn->prepare("SELECT seminar_title FROM seminars WHERE seminar_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $target_seminar_id);
        $stmt->execute();
        $event_result = $stmt->get_result();
        if ($event_result->num_rows > 0) {
            $event_name = $event_result->fetch_assoc()['seminar_title'];
        }
        $stmt->close();
    }
}

// --- Attendance Report Generation (The Persistent Log) ---
$attendance_list = [];
$total_attendees = 0;

if ($target_seminar_id && $target_seminar_id != '0') {
    // Fetch ALL attendance records for the currently selected event_name
    $report_sql = "
        SELECT 
            A.timestamp, 
            U.first_name, 
            U.last_name, 
            U.area, 
            U.street, 
            U.house_number,
            U.status,
            U.bar_code  
        FROM attendance A
        JOIN users U ON A.user_id = U.user_id
        WHERE A.event_name = ?
        ORDER BY A.timestamp DESC
    ";
    
    $report_stmt = $conn->prepare($report_sql);
    if ($report_stmt) {
        $report_stmt->bind_param("s", $event_name);
        $report_stmt->execute();
        $report_result = $report_stmt->get_result();
        $total_attendees = $report_result->num_rows;

        while ($row = $report_result->fetch_assoc()) {
            $attendance_list[] = $row;
        }
        $report_stmt->close();
    }
}
// --- End Attendance Report Generation ---

// --- Start HTML Structure with Tailwind CSS and Sidebar ---
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Logger | Admin Panel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/html5-qrcode"></script>

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'lgu-main': '#1f2937', // Dark Gray/Navy (Sidebar BG)
                        'lgu-secondary': '#f9fafb', // Light Background
                        'lgu-accent': '#10b981', // Emerald Green (Highlight/Accent)
                        'lgu-button': '#3b82f6', // Blue (Primary Button)
                        'lgu-button-text': '#ffffff', // White
                        'lgu-tertiary': '#f59e0b', // Amber/Yellow (Secondary Highlight)
                    },
                }
            }
        }
    </script>
    
    <style>
        /* Specific Styles for Scanner and Modal */
        #reader {
            width: 100%;
            max-width: 350px; 
            margin: 0 auto;
            border-radius: 8px;
            border: 4px solid #10b981; /* Emerald Green border for active scanner */
        }
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0,0,0,0.7);
        }
        .modal-content {
            background-color: #ffffff;
            margin: 10% auto;
            padding: 30px;
            border-radius: 12px;
            max-width: 450px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.3);
            text-align: center;
            animation: fadeIn 0.3s;
        }
        .close-btn {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
        }
        .close-btn:hover, .close-btn:focus {
            color: #000;
            text-decoration: none;
            cursor: pointer;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        /* Ensure table content wraps properly and fits screen */
        .table-responsive {
            overflow-x: auto;
        }
        
        /* ADJUSTMENT: Max width removed for main content to fill space */
        .main-content-container {
            width: 100%;
            min-height: 100vh; /* Ensure it covers full height */
        }

        /* ADJUSTMENT: Responsive table styling for better mobile view */
        @media (max-width: 640px) {
            .table-responsive table {
                display: block;
            }
            .table-responsive thead {
                display: none; /* Hide header on mobile for card-like view (optional) */
            }
            .table-responsive tr {
                display: block;
                margin-bottom: 0.75rem;
                border: 1px solid #e5e7eb;
                border-radius: 8px;
            }
            .table-responsive td {
                display: block;
                text-align: right;
                padding-left: 50%;
                position: relative;
            }
            .table-responsive td::before {
                content: attr(data-label);
                position: absolute;
                left: 0;
                width: 50%;
                padding-left: 1rem;
                font-weight: 600;
                text-align: left;
                white-space: nowrap;
            }
        }
    </style>
</head>
<body class="bg-lgu-bg font-sans antialiased">
    
    <?php include 'admin-sidebar.php'; ?> 

    <div class="flex-1 p-4 sm:p-6 lg:p-8 main-content-container">
        <div class="w-full mx-auto">
            
            <h1 class="text-3xl font-extrabold text-lgu-main mb-6 border-b pb-3">
                <i class="fa-solid fa-qrcode mr-3 text-lgu-accent"></i> Resident Attendance Logger
            </h1>
            
            <div class="bg-white p-5 rounded-xl shadow-lg mb-8 border border-lgu-accent/50">
                <form action="admin-attendance.php" method="POST" class="flex flex-col sm:flex-row items-center gap-4">
                    <label for="set_seminar_id" class="font-bold text-lg text-lgu-main whitespace-nowrap">Target Event:</label>
                    <select id="set_seminar_id" name="set_seminar_id" onchange="this.form.submit()" class="w-full p-3 border border-gray-300 rounded-lg bg-gray-50 focus:ring-lgu-accent focus:border-lgu-accent text-lgu-main">
                        <?php if (empty($seminars)): ?>
                            <option value="0">No Active Seminars Found</option>
                        <?php else: ?>
                            <option value="0" <?php echo ($target_seminar_id == '0' || $target_seminar_id === null) ? 'selected' : ''; ?>>-- Select an Event --</option>
                            <?php foreach ($seminars as $seminar): ?>
                                <option 
                                    value="<?php echo htmlspecialchars($seminar['seminar_id']); ?>" 
                                    <?php echo ($target_seminar_id == $seminar['seminar_id']) ? 'selected' : ''; ?>
                                >
                                    <?php echo htmlspecialchars($seminar['seminar_title']) . ' (' . date('M j, Y', strtotime($seminar['seminar_date'])) . ')'; ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </form>
                <p class="text-sm text-gray-500 mt-3 text-center">
                    Attendance is currently being logged for: 
                    <span class="font-bold text-lgu-accent"><?php echo htmlspecialchars($event_name); ?></span>
                </p>
                <input type="hidden" id="current_seminar_id" value="<?php echo htmlspecialchars($target_seminar_id ?? '0'); ?>">
            </div>
            
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
                
                <div class="lg:col-span-2 bg-white p-6 rounded-xl shadow-md border border-gray-200">
                    <h3 class="font-bold text-xl mb-4 text-lgu-main"><i class="fas fa-video mr-2 text-lgu-accent"></i> Live QR Code Scanner</h3>
                    <div id="reader"></div> 
                    <p class="text-xs text-gray-500 mt-4 text-center">Ensure the camera is focused on the resident's QR code (from their profile).</p>
                </div>

                <div class="lg:col-span-1 bg-white p-6 rounded-xl shadow-md border border-gray-200">
                    <h3 class="font-bold text-xl mb-4 text-lgu-main"><i class="fas fa-keyboard mr-2 text-lgu-button"></i> Manual Barcode Entry</h3>
                    <form id="manualScanForm">
                        <label for="manual_barcode" class="block text-sm font-semibold text-lgu-main mb-2">Resident Barcode ID</label>
                        <div class="flex">
                            <input type="text" id="manual_barcode" name="manual_barcode" placeholder="Enter BCXXXXX" class="flex-grow p-3 rounded-l-lg border border-r-0 border-gray-300 focus:outline-none focus:ring-2 focus:ring-lgu-button transition-all duration-200 uppercase" required>
                            <button type="submit" class="bg-lgu-button text-lgu-button-text font-bold py-3 px-6 rounded-r-lg shadow-md hover:bg-blue-700 transition-colors duration-200">
                                <i class="fas fa-arrow-right"></i> Log
                            </button>
                        </div>
                        <p class="text-sm text-gray-500 mt-2">Example: BC25001</p>
                    </form>
                </div>
            </div>

            <div class="bg-white p-6 rounded-xl shadow-md border border-gray-200">
                <h2 class="text-2xl font-bold text-lgu-main mb-4 border-b pb-2">
                    <i class="fas fa-list-ul mr-2 text-lgu-accent"></i> Current Attendance Log
                    <span class="text-xl text-lgu-accent ml-2">(<?php echo $total_attendees; ?> Total)</span>
                </h2>

                <div class="table-responsive" id="attendance-table-container">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-100">
                            <tr>
                                <th class="py-3 px-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider whitespace-nowrap">Time In</th>
                                <th class="py-3 px-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider whitespace-nowrap">Resident Name</th>
                                <th class="py-3 px-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider whitespace-nowrap">Area</th>
                                <th class="py-3 px-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider whitespace-nowrap">Address</th>
                                <th class="py-3 px-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider whitespace-nowrap">Barcode ID</th> 
                                <th class="py-3 px-4 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider whitespace-nowrap">Status</th>
                            </tr>
                        </thead>
                        <tbody id="attendance-table-body" class="bg-white divide-y divide-gray-200">
                            <?php if (!empty($attendance_list)): ?>
                                <?php foreach ($attendance_list as $entry): ?>
                                    <tr class="hover:bg-gray-50 <?php echo (date('Y-m-d', strtotime($entry['timestamp'])) == date('Y-m-d')) ? 'bg-lgu-accent/10' : ''; ?>">
                                        <td class="py-3 px-4 font-bold text-sm text-green-700 whitespace-nowrap" data-label="Time In:">
                                            <?php echo date('M j, Y - h:i A', strtotime($entry['timestamp'])); ?>
                                        </td>
                                        <td class="py-3 px-4 font-semibold text-lgu-main whitespace-nowrap" data-label="Resident Name:">
                                            <?php echo htmlspecialchars("{$entry['first_name']} {$entry['last_name']}"); ?>
                                        </td>
                                        <td class="py-3 px-4 font-extrabold text-lgu-tertiary whitespace-nowrap" data-label="Area:">
                                            <?php echo htmlspecialchars($entry['area']); ?>
                                        </td>
                                        <td class="py-3 px-4 text-gray-600 whitespace-nowrap" data-label="Address:">
                                            <?php echo htmlspecialchars($entry['house_number'] . ' ' . $entry['street']); ?>
                                        </td>
                                        <td class="py-3 px-4 font-mono text-xs text-gray-700 whitespace-nowrap" data-label="Barcode ID:">
                                            <?php echo htmlspecialchars($entry['bar_code']); ?> 
                                        </td>
                                        <td class="py-3 px-4 whitespace-nowrap" data-label="Status:">
                                            <span class="font-bold text-sm <?php echo $entry['status'] === 'approved' ? 'text-lgu-accent' : 'text-red-500'; ?>">
                                                <?php echo ucfirst($entry['status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="py-10 text-center text-gray-500 bg-gray-50">
                                        <i class="fa-solid fa-calendar-check text-4xl mb-2"></i>
                                        <p>No attendance records found for **<?php echo htmlspecialchars($event_name); ?>**.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
        </div>
    </div>
    
    <div id="attendanceModal" class="modal">
        <div class="modal-content">
            <span class="close-btn">&times;</span>
            <div id="modalIcon" class="text-7xl mb-4"></div>
            <h3 id="modalTitle" class="text-2xl font-bold mb-2 text-lgu-main"></h3>
            <p id="modalMessage" class="text-gray-700 mb-4"></p>
            <p id="modalResident" class="text-md font-semibold text-gray-500 mb-6"></p>
            <button onclick="closeModal()" class="bg-lgu-button text-white font-bold py-2 px-6 rounded-lg hover:bg-blue-700 transition-colors shadow-lg">
                Continue Scanning
            </button>
        </div>
    </div>
    
    <script>
        // Global variable to hold the scanner object
        let html5QrcodeScanner;
        // Global flag to prevent re-submitting if the scanner fires multiple times
        window.isScanningForAttendance = false; 

        // --- Modal Control Functions ---
        const modal = document.getElementById('attendanceModal');
        const closeModal = () => {
            modal.style.display = 'none';
            // Resume the scanner after the user closes the modal
            if (html5QrcodeScanner) {
                 // Check if the scanner element is still in the DOM before rendering
                 const readerElement = document.getElementById('reader');
                 if (readerElement) {
                    html5QrcodeScanner.render(onScanSuccess, onScanFailure);
                    window.isScanningForAttendance = false;
                 }
            }
            // Use a full refresh to update the attendance table (simplest way)
            location.reload(true);
        };

        document.querySelector('.close-btn').onclick = closeModal;
        window.onclick = (event) => {
            if (event.target == modal) {
                closeModal();
            }
        };
        
        function showModal(status, message, residentName, timestamp = '') {
            const modalTitle = document.getElementById('modalTitle');
            const modalMessage = document.getElementById('modalMessage');
            const modalIcon = document.getElementById('modalIcon');
            const modalResident = document.getElementById('modalResident');
            
            let iconHtml = '';
            let color = '';

            // Set content based on status
            if (status === 'success') {
                iconHtml = '<i class="fa-solid fa-check-circle text-lgu-accent"></i>'; // Emerald Green
                modalTitle.textContent = "Attendance Logged!";
                color = 'text-lgu-accent';
            } else if (status === 'duplicate') {
                iconHtml = '<i class="fa-solid fa-info-circle text-lgu-button"></i>'; // Blue
                modalTitle.textContent = "Already Logged";
                color = 'text-lgu-button';
            } else if (status === 'warning') {
                iconHtml = '<i class="fa-solid fa-exclamation-triangle text-lgu-tertiary"></i>'; // Amber/Yellow
                modalTitle.textContent = "Status Alert";
                color = 'text-lgu-tertiary';
            } else { // error
                iconHtml = '<i class="fa-solid fa-times-circle text-red-500"></i>';
                modalTitle.textContent = "Scan Failed!";
                color = 'text-red-500';
                residentName = ''; // No resident name for generic errors
            }

            modalIcon.innerHTML = iconHtml;
            modalTitle.className = `text-2xl font-bold mb-2 ${color}`;
            // Replace ** markdown with <b> HTML for styling
            modalMessage.innerHTML = message.replace(/\*\*(.*?)\*\*/g, '<b>$1</b>'); 
            
            // Set resident information
            if (residentName) {
                 modalResident.textContent = `Resident: ${residentName}`;
                 if (status === 'success' || status === 'duplicate') {
                    modalResident.textContent += ` | Time: ${timestamp}`;
                 }
            } else {
                 modalResident.textContent = '';
            }
            
            modal.style.display = 'block';
        }

        // --- AJAX Logging Function ---
        async function logAttendance(barcode) {
            const seminarId = document.getElementById('current_seminar_id').value;
            
            if (!seminarId || seminarId === '0') {
                 showModal('error', 'Please select a **Target Event** from the dropdown first.');
                 // Reset scanning flag to allow re-scan after error
                 window.isScanningForAttendance = false; 
                 return;
            }
            
            const formData = new FormData();
            formData.append('ajax_log', '1'); // Flag for the PHP endpoint
            formData.append('barcode', barcode);
            formData.append('seminar_id', seminarId);
            
            try {
                const response = await fetch('admin-attendance.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                // Show modal with the result
                showModal(data.status, data.message, data.resident || 'N/A', data.timestamp);

            } catch (error) {
                console.error('Attendance logging failed:', error);
                showModal('error', 'A **connection error** occurred. Check the server or your console.');
                // Reset scanning flag on error
                window.isScanningForAttendance = false;
            }
        }
        
        // --- Barcode Extractor and Submission Handler (Crucial for image/screenshot scan) ---
        function submitBarcode(decodedText) {
             let barcodeValue = '';
             
             // 1. Try to parse as a full URL (scanned from resident-profile QR)
             try {
                const url = new URL(decodedText);
                barcodeValue = url.searchParams.get("barcode"); 
             } catch (error) {
                // 2. If it fails (not a URL), assume it's the raw barcode ID 
                barcodeValue = decodedText;
             }

            // CRITICAL STEP: TRIM and UPPERCASE to normalize the value before sending to PHP
            if (barcodeValue) {
                barcodeValue = barcodeValue.trim().toUpperCase();
            }

            if (barcodeValue) {
                // Update the manual input field for visual feedback
                document.getElementById('manual_barcode').value = barcodeValue;
                logAttendance(barcodeValue);
            } else {
                showModal('error', 'The scanned QR code is **invalid** or missing the Barcode ID. Scanned Text: ' + decodedText.substring(0, 30));
                // Reset scanning flag
                window.isScanningForAttendance = false; 
            }
        }

        // --- Scanner Success Function (The Trigger for Auto-Attendance) ---
        function onScanSuccess(decodedText, decodedResult) {
            console.log(`QR Code Scanned: ${decodedText}`);

            // Stop processing if we've already initiated a scan submission
            if (window.isScanningForAttendance) return;
            window.isScanningForAttendance = true; 
            
            // CRITICAL STEP: Stop the camera stream BEFORE making the AJAX call
            if (html5QrcodeScanner) {
                if (typeof html5QrcodeScanner.stop === 'function') {
                    html5QrcodeScanner.stop().then((ignore) => {
                        console.log("Scanner stopped successfully. Logging attendance...");
                        submitBarcode(decodedText);
                    }).catch((err) => {
                        // Sometimes stopping fails, we proceed anyway
                        console.error("Failed to stop scanner, proceeding with log:", err);
                        submitBarcode(decodedText); 
                    });
                } else {
                    console.warn("Scanner stop function not available. Proceeding with log.");
                    submitBarcode(decodedText);
                }
            } else {
                submitBarcode(decodedText);
            }
        }

        // --- Scanner Failure Function (Optional) ---
        function onScanFailure(error) {
            // console.warn(`QR error = ${error}`);
        }

        // --- Initialization ---
        document.addEventListener('DOMContentLoaded', (event) => {
            
            // 1. Initialize the live scanner
            html5QrcodeScanner = new Html5QrcodeScanner(
                "reader", // The ID of the div element where the scanner will appear
                { fps: 10, qrbox: { width: 250, height: 250 }, facingMode: "environment" },
                false
            );
            
            // Only render the scanner if a valid seminar ID is selected
            const currentSeminarId = document.getElementById('current_seminar_id').value;
            if (currentSeminarId !== '0' && currentSeminarId !== '') {
                 html5QrcodeScanner.render(onScanSuccess, onScanFailure);
            } else {
                // Show a message if no event is selected
                document.getElementById('reader').innerHTML = '<div class="p-10 text-center text-gray-500"><i class="fas fa-exclamation-circle text-4xl mb-2"></i><p class="mt-2">Please select an event to activate the scanner.</p></div>';
            }

            // 2. Handle Manual Form Submission (Prevent default submit and use AJAX)
            document.getElementById('manualScanForm').addEventListener('submit', function(e) {
                e.preventDefault();
                const barcode = document.getElementById('manual_barcode').value.trim();
                if (barcode) {
                    logAttendance(barcode);
                }
            });
            
            // 3. Handle Mobile Redirect (from a full URL scan)
            const urlParams = new URLSearchParams(window.location.search);
            const redirectBarcode = urlParams.get('barcode');
            
            if (redirectBarcode) {
                // Immediately log the attendance via AJAX 
                logAttendance(redirectBarcode);
                
                // Clear the URL parameter
                history.replaceState(null, '', 'admin-attendance.php');
            }
        });
    </script>
</body>
</html>