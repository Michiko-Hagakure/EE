<?php
session_start();
include 'db.php';

// Set timezone to Manila
date_default_timezone_set('Asia/Manila');

// Check if a user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Check if seminar_id is provided in the URL
if (!isset($_GET['seminar_id']) || !is_numeric($_GET['seminar_id'])) {
    $_SESSION['message'] = "Invalid seminar specified.";
    $_SESSION['error'] = true;
    header('Location: admin-create-view-seminar.php?tab=view');
    exit();
}

$seminar_id = (int)$_GET['seminar_id'];
$default_img_path = 'assets/default_avatar.png'; // Defined for use in loops
$manila_tz = new DateTimeZone('Asia/Manila');
$utc_tz = new DateTimeZone('UTC');

// --- Fetch Seminar Details ---
$stmt = $conn->prepare("SELECT * FROM seminars WHERE seminar_id = ?");
$stmt->bind_param("i", $seminar_id);
$stmt->execute();
$result = $stmt->get_result();
$seminar = $result->fetch_assoc();
$stmt->close();

if (!$seminar) {
    $_SESSION['message'] = "Seminar not found.";
    $_SESSION['error'] = true;
    header('Location: admin-create-view-seminar.php?tab=view');
    exit();
}

$seminar_title = $seminar['seminar_title'];

// --- Fetch Attendees List ---
$attendees = [];
$stmt_attendees = $conn->prepare("
    SELECT u.first_name, u.last_name, u.email, u.cellphone_number, u.profile_picture_attachment, a.area, a.timestamp
    FROM attendance a
    JOIN users u ON a.user_id = u.user_id
    WHERE a.event_name = ?
    ORDER BY u.last_name ASC, u.first_name ASC
");
$stmt_attendees->bind_param("s", $seminar_title);
$stmt_attendees->execute();
$result_attendees = $stmt_attendees->get_result();

// Process fetched attendees with real-time conversion
while ($row = $result_attendees->fetch_assoc()) {
    // 1. Create DateTime object assuming timestamp is UTC
    $time_dt = new DateTime($row['timestamp'], $utc_tz);
    
    // 2. FORCE the conversion of the object to the Asia/Manila timezone
    $time_dt->setTimezone($manila_tz);
    
    // 3. Format the converted time and store it
    $row['formatted_time'] = $time_dt->format('M d, Y, h:i A');

    // Capitalize first letter of names
    $row['first_name'] = ucwords(strtolower($row['first_name']));
    $row['last_name'] = ucwords(strtolower($row['last_name']));
    
    // Apply default image if profile_picture_attachment is null/empty
    $row['profile_picture_path'] = $row['profile_picture_attachment']
        ? 'uploads/' . $row['profile_picture_attachment']
        : $default_img_path;

    $attendees[] = $row;
}
$stmt_attendees->close();

// --- NEW: Fetch Joiners List (Joined but not Attended) ---
$joiners = [];
$stmt_joiners = $conn->prepare("
    SELECT u.first_name, u.last_name, u.email, u.cellphone_number, u.profile_picture_attachment, u.area, sj.joined_at
    FROM seminar_joins sj
    JOIN users u ON sj.user_id = u.user_id
    WHERE sj.seminar_id = ? 
    AND sj.user_id NOT IN (
        SELECT a.user_id FROM attendance a WHERE a.event_name = ?
    )
    ORDER BY u.last_name ASC, u.first_name ASC
");
$stmt_joiners->bind_param("is", $seminar_id, $seminar_title);
$stmt_joiners->execute();
$result_joiners = $stmt_joiners->get_result();

// Process fetched joiners with real-time conversion
while ($row = $result_joiners->fetch_assoc()) {
    // 1. Create DateTime object assuming joined_at is UTC
    $time_dt = new DateTime($row['joined_at'], $utc_tz);
    
    // 2. FORCE the conversion of the object to the Asia/Manila timezone
    $time_dt->setTimezone($manila_tz);
    
    // 3. Format the converted time and store it
    $row['formatted_time'] = $time_dt->format('M d, Y, h:i A');

    // Capitalize first letter of names
    $row['first_name'] = ucwords(strtolower($row['first_name']));
    $row['last_name'] = ucwords(strtolower($row['last_name']));
    
    // Apply default image if profile_picture_attachment is null/empty
    $row['profile_picture_path'] = $row['profile_picture_attachment']
        ? 'uploads/' . $row['profile_picture_attachment']
        : $default_img_path;

    $joiners[] = $row;
}
$stmt_joiners->close();

// --- Handle CSV Export (Updated to use explicit timezone conversion) ---
if (isset($_GET['export']) && in_array($_GET['export'], ['attendees_csv', 'joiners_csv'])) {
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '_', $seminar['seminar_title'])));
    $export_type = $_GET['export'];
    
    if ($export_type === 'attendees_csv') {
        $filename = "attendance_" . $slug . "_" . date('Y-m-d') . ".csv";
        $data_to_export = $attendees;
        $headers = ['#', 'LAST NAME', 'FIRST NAME', 'AREA', 'Contact (Email)', 'Contact (Cellphone)', 'Time Logged (Asia/Manila)'];
        $time_column = 'timestamp';
    } else { // joiners_csv
        $filename = "joiners_" . $slug . "_" . date('Y-m-d') . ".csv";
        $data_to_export = $joiners;
        $headers = ['#', 'LAST NAME', 'FIRST NAME', 'AREA', 'Contact (Email)', 'Contact (Cellphone)', 'Time Joined (Asia/Manila)'];
        $time_column = 'joined_at';
    }

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $output = fopen('php://output', 'w');
    fputcsv($output, $headers);

    foreach ($data_to_export as $index => $item) {
        // Explicitly convert from UTC (DB) to Manila (Display) for CSV
        $time_dt = new DateTime($item[$time_column], $utc_tz);
        $time_dt->setTimezone($manila_tz);
        
        fputcsv($output, [
            $index + 1,
            strtoupper($item['last_name']),
            strtoupper($item['first_name']),
            strtoupper($item['area']),
            $item['email'],
            $item['cellphone_number'],
            $time_dt->format('Y-m-d h:i A') // Manilla Time for CSV
        ]);
    }

    fclose($output);
    exit();
}
$conn->close();

// Format dates and times for display
$seminar_dt = new DateTime("{$seminar['seminar_date']} {$seminar['start_time']}");
$end_dt = new DateTime("{$seminar['seminar_date']} {$seminar['end_time']}");

// Set up variables for description shortening and modal content
$full_description = htmlspecialchars($seminar['description']);
$max_length = 200; // Maximum characters before truncation
$is_long = strlen($seminar['description']) > $max_length;
$short_description = $is_long ? substr($seminar['description'], 0, $max_length) . '...' : $seminar['description'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seminar Details</title>
    <link rel="icon" type="image/png" href="logo1.png" />
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Custom CSS to prevent text overflow in the small panel */
        .description-truncate {
            /* This property is crucial for breaking long strings without spaces */
            word-wrap: break-word; 
            overflow-wrap: break-word;
        }
        /* Custom styles for the modal (Minimalist and Expansive) */
        .modal {
            transition: opacity 0.3s ease-in-out;
        }
        .modal-content {
            /* Start slightly smaller and fade in */
            transform: translateY(20px); 
            transition: transform 0.3s ease-in-out;
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.15); /* Soft, subtle shadow */
        }
        .modal.open .modal-content {
            /* Slide up to final position */
            transform: translateY(0); 
        }
    </style>
</head>
<body class="bg-gray-100 font-sans">
    
    <?php include 'admin-sidebar.php'; ?>

    <div class="lg:ml-64 p-4 md:p-8">
        <header class="flex items-center justify-between p-4 bg-white shadow-md rounded-xl mb-6">
             <div class="flex items-center space-x-2">
                <button id="sidebar-toggle" class="lg:hidden text-gray-700 p-2 focus:outline-none">
                    <i class="fa-solid fa-bars text-xl"></i>
                </button>
                <h1 class="text-xl sm:text-2xl font-bold text-gray-800"><i class="fas fa-info-circle mr-2 text-indigo-600"></i> Seminar Details</h1>
            </div>
        </header>

        <div class="max-w-7xl mx-auto">
            <div class="mb-6">
                <a href="admin-create-view-seminar.php?tab=view" class="inline-flex items-center px-4 py-2 border border-gray-300 text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 transition-colors">
                    <i class="fas fa-arrow-left mr-2"></i> Back
                </a>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <div class="lg:col-span-1 bg-white p-6 rounded-xl shadow-lg">
                    <img src="<?php echo htmlspecialchars($seminar['seminar_image_url']); ?>" alt="Seminar Image" class="w-full h-48 object-cover rounded-lg mb-4">
                    <h2 class="text-2xl font-bold text-gray-900 mb-4"><?php echo htmlspecialchars($seminar['seminar_title']); ?></h2>
                    <div class="space-y-3 text-gray-700">
                        <p class="flex items-start"><i class="fas fa-calendar-alt fa-fw mr-3 mt-1 text-indigo-500"></i> <strong>Date:</strong> <span class="ml-2"><?php echo $seminar_dt->format('F j, Y'); ?></span></p>
                        <p class="flex items-start"><i class="fas fa-clock fa-fw mr-3 mt-1 text-indigo-500"></i> <strong>Time:</strong> <span class="ml-2"><?php echo $seminar_dt->format('h:i A') . ' - ' . $end_dt->format('h:i A'); ?></span></p>
                        <p class="flex items-start"><i class="fas fa-map-marker-alt fa-fw mr-3 mt-1 text-indigo-500"></i> <strong>Location:</strong> <span class="ml-2"><?php echo htmlspecialchars($seminar['location']); ?></span></p>
                        <p class="flex items-start"><i class="fas fa-bullseye fa-fw mr-3 mt-1 text-indigo-500"></i> <strong>Target Area:</strong> <span class="ml-2">Area <?php echo htmlspecialchars($seminar['target_area']); ?></span></p>
                        <?php if (!empty($seminar['attachments_path'])): ?>
                            <p class="flex items-start"><i class="fas fa-paperclip fa-fw mr-3 mt-1 text-indigo-500"></i> <strong>Materials:</strong> 
                                <a href="<?php echo htmlspecialchars($seminar['attachments_path']); ?>" target="_blank" class="ml-2 text-indigo-600 hover:underline">Download Attachment</a>
                            </p>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Description Section with View More Modal Trigger -->
                    <div class="mt-6 border-t pt-4">
                        <h3 class="font-semibold text-gray-800 mb-2">Description</h3>
                        <div class="text-gray-600 text-sm description-truncate">
                            <p class="whitespace-pre-wrap">
                                <?php echo nl2br(htmlspecialchars($short_description)); ?>
                            </p>
                            <?php if ($is_long): ?>
                                <button id="view-more-btn" class="text-indigo-600 hover:text-indigo-800 text-sm mt-1 focus:outline-none font-medium">
                                    View More <i class="fas fa-chevron-right text-xs ml-1"></i>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <!-- End Description Section -->

                </div>

                <div class="lg:col-span-2 bg-white p-6 rounded-xl shadow-lg">
                    <!-- TABS for Attendees and Joiners -->
                    <div class="mb-4 border-b border-gray-200">
                        <ul class="flex flex-wrap -mb-px text-sm font-medium text-center" id="reportTab">
                            <li class="mr-2">
                                <button class="inline-block p-4 border-b-2 rounded-t-lg tab-button" onclick="showTab('attendees')">Attendees (<?php echo count($attendees); ?>)</button>
                            </li>
                            <li>
                                <button class="inline-block p-4 border-b-2 rounded-t-lg tab-button" onclick="showTab('joiners')">Joiners (<?php echo count($joiners); ?>)</button>
                            </li>
                        </ul>
                    </div>

                    <!-- Attendees Content -->
                    <div id="attendees-content" class="tab-content">
                        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-4">
                            <h2 class="text-2xl font-bold text-gray-800 uppercase">Attendance Report</h2>
                            <a href="?seminar_id=<?php echo $seminar_id; ?>&export=attendees_csv" class="mt-3 sm:mt-0 inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-green-600 hover:bg-green-700">
                                <i class="fas fa-file-csv mr-2"></i> Export Attendees
                            </a>
                        </div>
                        <div class="overflow-x-auto">
                            <?php if (empty($attendees)): ?>
                                <div class="text-center py-10 text-gray-500"><i class="fas fa-user-times text-4xl mb-3"></i><p>No attendance recorded yet.</p></div>
                            <?php else: ?>
                                <!-- ATTENDEES TABLE -->
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">#</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Picture</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Name</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Contact</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Time Logged</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($attendees as $index => $attendee): ?>
                                        <tr>
                                            <td class="px-4 py-4 text-sm text-gray-500"><?php echo $index + 1; ?></td>
                                            <td class="px-4 py-4"><img src="<?php echo htmlspecialchars($attendee['profile_picture_path']); ?>" onerror="this.onerror=null;this.src='<?php echo $default_img_path; ?>';" class="h-10 w-10 rounded-full object-cover"></td>
                                            <td class="px-4 py-4 text-sm font-medium text-gray-900"><?php echo htmlspecialchars(strtoupper($attendee['last_name'] . ', ' . $attendee['first_name'])); ?></td>
                                            <td class="px-4 py-4 text-sm text-gray-500">
                                                <div><?php echo htmlspecialchars($attendee['email']); ?></div>
                                                <div class="text-xs text-gray-400"><?php echo htmlspecialchars($attendee['cellphone_number']); ?></div>
                                            </td>
                                            <td class="px-4 py-4 text-sm text-gray-500"><?php echo $attendee['formatted_time']; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Joiners Content -->
                    <div id="joiners-content" class="tab-content hidden">
                        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-4">
                            <h2 class="text-2xl font-bold text-gray-800 uppercase">Joiners Report</h2>
                            <a href="?seminar_id=<?php echo $seminar_id; ?>&export=joiners_csv" class="mt-3 sm:mt-0 inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-blue-600 hover:bg-blue-700">
                                <i class="fas fa-file-csv mr-2"></i> Export Joiners
                            </a>
                        </div>
                        <div class="overflow-x-auto">
                           <?php if (empty($joiners)): ?>
                                <div class="text-center py-10 text-gray-500"><i class="fas fa-user-slash text-4xl mb-3"></i><p>No residents have joined this seminar yet.</p></div>
                            <?php else: ?>
                                <!-- JOINERS TABLE -->
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">#</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Picture</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Name</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Contact</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Time Joined</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($joiners as $index => $joiner): ?>
                                        <tr>
                                            <td class="px-4 py-4 text-sm text-gray-500"><?php echo $index + 1; ?></td>
                                            <td class="px-4 py-4"><img src="<?php echo htmlspecialchars($joiner['profile_picture_path']); ?>" onerror="this.onerror=null;this.src='<?php echo $default_img_path; ?>';" class="h-10 w-10 rounded-full object-cover"></td>
                                            <td class="px-4 py-4 text-sm font-medium text-gray-900"><?php echo htmlspecialchars(strtoupper($joiner['last_name'] . ', ' . $joiner['first_name'])); ?></td>
                                            <td class="px-4 py-4 text-sm text-gray-500">
                                                <div><?php echo htmlspecialchars($joiner['email']); ?></div>
                                                <div class="text-xs text-gray-400"><?php echo htmlspecialchars($joiner['cellphone_number']); ?></div>
                                            </td>
                                            <td class="px-4 py-4 text-sm text-gray-500"><?php echo $joiner['formatted_time']; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Full Description Modal (Updated for better aesthetics and size) -->
    <div id="description-modal" class="modal fixed inset-0 z-50 bg-gray-900 bg-opacity-80 hidden flex items-center justify-center opacity-0 transition-opacity duration-300" onclick="closeModal()">
        <!-- Added better responsiveness to modal-content for "expansive" look -->
        <div class="modal-content bg-white rounded-xl shadow-2xl p-6 w-11/12 sm:w-10/12 md:w-3/4 lg:w-2/3 xl:w-1/2 max-h-[90vh] overflow-y-auto" onclick="event.stopPropagation()">
            <div class="flex justify-between items-start border-b border-gray-100 pb-3 mb-4">
                <h3 class="text-2xl font-light text-gray-800 flex-grow pr-4">Full Description: <span class="font-bold"><?php echo htmlspecialchars($seminar['seminar_title']); ?></span></h3>
                <button onclick="closeModal()" class="text-gray-500 hover:text-indigo-600 focus:outline-none p-1 transition-colors">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            <!-- The full description content -->
            <div id="modal-description-content" class="text-gray-700 whitespace-pre-wrap text-base leading-relaxed">
                <?php echo nl2br($full_description); ?>
            </div>
        </div>
    </div>
    <!-- End Full Description Modal -->

    <script>
        // Function to set up the tab switching logic
        function showTab(tabName) {
            document.querySelectorAll('.tab-content').forEach(content => content.classList.add('hidden'));
            document.getElementById(tabName + '-content').classList.remove('hidden');

            document.querySelectorAll('.tab-button').forEach(button => button.classList.remove('text-indigo-600', 'border-indigo-600'));
            const activeButton = document.querySelector(`button[onclick="showTab('${tabName}')"]`);
            activeButton.classList.add('text-indigo-600', 'border-indigo-600');
        }

        // Function to open the modal
        function openModal() {
            const modal = document.getElementById('description-modal');
            modal.classList.remove('hidden', 'opacity-0');
            modal.classList.add('opacity-100', 'open');
            document.body.classList.add('overflow-hidden'); // Prevent background scrolling
        }

        // Function to close the modal
        function closeModal() {
            const modal = document.getElementById('description-modal');
            modal.classList.remove('opacity-100', 'open');
            modal.classList.add('opacity-0');
            setTimeout(() => {
                modal.classList.add('hidden');
                document.body.classList.remove('overflow-hidden'); // Restore background scrolling
            }, 300);
        }

        document.addEventListener('DOMContentLoaded', function() {
            showTab('attendees'); // Show attendees tab by default
            
            // Sidebar toggle logic
            const sidebarToggle = document.getElementById('sidebar-toggle');
            const sidebar = document.getElementById('sidebar');

            if (sidebarToggle && sidebar) {
                sidebarToggle.addEventListener('click', () => {
                    sidebar.classList.toggle('-translate-x-full');
                });
            }

            // Description View More MODAL trigger logic
            const viewMoreBtn = document.getElementById('view-more-btn');
            
            if (viewMoreBtn) {
                viewMoreBtn.addEventListener('click', openModal);
            }

            // Close modal on escape key press
            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape' && !document.getElementById('description-modal').classList.contains('hidden')) {
                    closeModal();
                }
            });
        });
    </script>
</body>
</html>
