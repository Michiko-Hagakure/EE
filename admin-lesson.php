<?php
session_start();
include 'db.php'; // Assumes db.php exists and establishes $conn

// Check if a user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    echo "<script>window.location.href='login.php';</script>";
    exit();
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


$message = '';
$error = false;
$active_tab = isset($_GET['tab']) ? htmlspecialchars($_GET['tab']) : 'view';

// --- INITIAL DOE LESSONS (Updated with Food & Beverage Sector Guidance) ---
$initial_doe_lessons = [
    [
        'id' => 1,
        'title' => 'Lesson 1: Understanding Energy Consumption Basics',
        'content' => 'A comprehensive guide from the DOE explaining how energy is measured (kWh) and identifying the most common energy-consuming appliances in a typical household.',
        'source' => 'DOE',
        'link_url' => 'https://www.doe.gov.ph/primer-on-energy-basics',
        'created_at' => '2025-01-01 10:00:00'
    ],
    [
        'id' => 2,
        'title' => 'Lesson 2: Energy Saving Tips for Air Conditioning',
        'content' => 'Detailed best practices for maximizing air conditioner efficiency, including proper thermostat settings, regular maintenance, and choosing the right unit size for your room.',
        'source' => 'DOE',
        'link_url' => 'https://www.doe.gov.ph/ac-energy-tips',
        'created_at' => '2025-01-05 14:30:00'
    ],
    [
        'id' => 3,
        'title' => 'Lesson 3: The Role of Appliances and Gadgets in the Electric Bill',
        'content' => 'This lesson focuses on "phantom load" (standby power) and provides a list of appliances ranked by their energy demand, encouraging users to unplug when not in use.',
        'source' => 'DOE',
        'link_url' => 'https://www.doe.gov.ph/phantom-load-guide',
        'created_at' => '2025-01-10 09:00:00'
    ],
    [
        'id' => 4,
        'title' => 'Lesson 4: Maximizing Natural Light and Ventilation',
        'content' => 'Tips on passive cooling and lighting techniques to reduce reliance on electric fans, lighting fixtures, and air conditioning during daytime hours.',
        'source' => 'DOE',
        'link_url' => 'https://www.doe.gov.ph/passive-design-tips',
        'created_at' => '2025-01-15 11:45:00'
    ],
    [
        'id' => 5,
        'title' => 'Lesson 5: Understanding Your Electric Meter and Bill Components',
        'content' => 'A guide on how to read the electric meter and a breakdown of the various charges (generation, transmission, distribution) found on the monthly electric bill.',
        'source' => 'DOE',
        'link_url' => 'https://www.doe.gov.ph/bill-breakdown-guide',
        'created_at' => '2025-01-20 16:00:00'
    ],
    [
        'id' => 6,
        'title' => 'Lesson 6: Energy Efficiency in Commercial Cooking & Baking',
        'content' => "Optimizing cooking processes can lead to massive savings. Key strategies include:\n\n1. Baking Efficiency: Use continuous ovens to reduce heat-up cycles and ensure ovens are always at full capacity.\n2. Advanced Controls: Implementing combustion control can reduce energy use by 4-5%.\n3. Infrared Technology: Switching to IR baking can provide 50-80% energy savings over convective methods.\n4. Heat Recovery: Steam from frying or blanching can be condensed and reused as pre-heated water.\n5. Humidification: Replacing steam systems with ultrasonic humidification can save up to 60% on energy costs.",
        'source' => 'DOE Energy Efficiency Accelerator',
        'link_url' => 'https://legacy.doe.gov.ph/sites/default/files/pdf/energy_efficiency/Energy%20Efficiency%20Guidance%20for%20Food%20and%20Beverage%20Sector%20-%20Cooking%20Processes.pdf',
        'created_at' => '2026-01-26 12:00:00'
    ],
];
// --- END INITIAL DOE LESSONS ---

// ... (Rest of your existing PHP and HTML code remains the same)
// --- DATABASE FUNCTIONS ---

/**
 * Fetches all lessons from the database or returns DOE initial lessons if table is empty/non-existent.
 */
function get_all_lessons($conn) {
    global $initial_doe_lessons;
    $lessons = $initial_doe_lessons; // Default to DOE lessons

    // Check if the 'lessons' table exists before querying
    $check_table = $conn->query("SHOW TABLES LIKE 'lessons'");
    if ($check_table && $check_table->num_rows > 0) {
        $sql = "SELECT * FROM lessons ORDER BY created_at DESC";
        $result = $conn->query($sql);
        
        if ($result && $result->num_rows > 0) {
            // If the table has data, use it
            $lessons = $result->fetch_all(MYSQLI_ASSOC);
        }
    }
    return $lessons;
}

// Function to handle lesson creation
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['create_lesson'])) {
    
    // Check if the 'lessons' table exists before insertion
    $check_table = $conn->query("SHOW TABLES LIKE 'lessons'");
    if (!($check_table && $check_table->num_rows > 0)) {
        // If the table doesn't exist, warn the admin
        $_SESSION['message'] = "Error: The required 'lessons' database table does not exist. Please run the provided SQL code first.";
        $_SESSION['error'] = true;
    } else {
        $title = htmlspecialchars($_POST['lesson_title']);
        $content = $_POST['lesson_content']; 
        $link_url = isset($_POST['link_url']) ? htmlspecialchars($_POST['link_url']) : NULL;
        $source = isset($_POST['lesson_source']) ? htmlspecialchars($_POST['lesson_source']) : 'Admin Created';

        // Basic validation
        if (empty($title) || empty($content)) {
            $_SESSION['message'] = "Error: Title and Content are required fields.";
            $_SESSION['error'] = true;
        } else {
            $sql = "INSERT INTO lessons (title, content, source, link_url) VALUES (?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssss", $title, $content, $source, $link_url);

            if ($stmt->execute()) {
                $_SESSION['message'] = "✅ Lesson '{$title}' successfully created!";
                $_SESSION['error'] = false;
            } else {
                $_SESSION['message'] = "Error creating lesson: " . $conn->error;
                $_SESSION['error'] = true;
            }
            $stmt->close();
        }
    }
    
    // Redirect to prevent form resubmission
    header("Location: admin-lesson.php?tab=create");
    exit();
}

// Handle session messages
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $error = $_SESSION['error'];
    unset($_SESSION['message']);
    unset($_SESSION['error']);
}

// Fetch all lessons for display
$lessons = get_all_lessons($conn);
$conn->close();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lesson Management</title>
    <link rel="icon" type="image/png" href="logo.jpg" />
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Shared Styles for Admin Pages */
        .card-shadow { box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05), 0 4px 6px -2px rgba(0, 0, 0, 0.05); }
        .truncate-content { display: -webkit-box; -webkit-line-clamp: 4; -webkit-box-orient: vertical; overflow: hidden; text-overflow: ellipsis; }
        #modal-content {
            transition: transform 0.2s ease-out, opacity 0.2s ease-out;
        }
        /* Custom print styling to ensure only the lesson content is visible during print */
        @media print {
            body > * {
                display: none !important;
            }
        }
    </style>
</head>
<body class="bg-gray-100 font-sans">
    
    <?php include 'admin-sidebar.php'; // Include the existing admin sidebar ?>

    <div class="lg:ml-72 pt-20 p-4 md:pt-8 md:p-8">
        <header class="lg:hidden fixed top-0 left-0 right-0 bg-white/80 backdrop-blur-md z-[45] border-b border-gray-100">
                <div class="flex items-center px-5 py-4">
                    <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                        <i class="fa-solid fa-bars-staggered text-xl"></i>
                    </button>

                    <div class="flex items-center space-x-2">
                        <h1 class="text-lg font-bold text-lgu-headline tracking-tight">Lesson<span class="text-lgu-accent">Management</span></h1>
                    </div>
                </div>
            </header>

            <header class="mb-6 hidden lg:flex items-center justify-between border-b pb-4"> 
                <h1 class="text-3xl font-bold text-lgu-headline">Lesson Management</h1>
            </header>



            <section class="mb-6">
                <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                        <div>
                            <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Admin Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Empowering <span class="text-[#faae2b]">Personnel,</span> for Excellence.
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

        <?php if ($message): ?>
            <div class="p-4 mb-6 text-center rounded-lg <?php echo $error ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="main-content">
            
            <div class="mb-6 border-b border-gray-200">
                <ul class="flex flex-wrap -mb-px text-sm font-medium text-center" id="myTab" data-tabs-toggle="#myTabContent" role="tablist">
                    <li class="mr-2" role="presentation">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg <?php echo $active_tab == 'view' ? 'text-green-600 border-green-600' : 'hover:text-gray-600 hover:border-gray-300 border-transparent'; ?>" id="view-tab" type="button" role="tab" onclick="showTab('view')">
                            <i class="fas fa-chalkboard-teacher mr-1"></i> View Lesson
                        </button>
                    </li>
                    <li class="mr-2" role="presentation">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg <?php echo $active_tab == 'create' ? 'text-green-600 border-green-600' : 'hover:text-gray-600 hover:border-gray-300 border-transparent'; ?>" id="create-tab" type="button" role="tab" onclick="showTab('create')">
                            <i class="fas fa-pen-to-square mr-1"></i> Create Lesson
                        </button>
                    </li>
                </ul>
            </div>

            <div id="tabContent">
                
                <div id="view-content" class="tab-content p-4 md:p-6 bg-white border border-emerald-900 rounded-xl shadow-2xl <?php echo $active_tab == 'view' ? '' : 'hidden'; ?>" role="tabpanel">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6 border-b pb-2">All Energy Management Lessons</h2>
                    
                    <?php if (empty($lessons)): ?>
                        <div class="text-center py-10 text-gray-500">
                            <i class="fas fa-exclamation-circle text-5xl mb-3"></i>
                            <p class="text-lg">No lessons have been created yet.</p>
                            <button onclick="showTab('create')" class="mt-4 inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                                Create Your First Lesson
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                            <?php foreach ($lessons as $lesson): ?>
                                <div class="bg-white rounded-xl p-6 shadow-lg hover:shadow-xl transition-shadow duration-300 border border-emerald-900 flex flex-col">
                                    <h3 class="text-xl font-bold text-gray-900 mb-2"><?php echo htmlspecialchars($lesson['title']); ?></h3>
                                    
                                    <div class="flex items-center text-xs text-gray-500 mb-3">
                                        <i class="fas fa-info-circle mr-1 text-green-500"></i>
                                        Source: <span class="font-medium ml-1"><?php echo htmlspecialchars($lesson['source'] ?? 'N/A'); ?></span>
                                        <?php if (isset($lesson['created_at'])): ?>
                                            <span class="ml-3">|</span>
                                            <i class="fas fa-calendar-alt ml-3 mr-1 text-gray-400"></i>
                                            Date: <?php echo date('M d, Y', strtotime($lesson['created_at'])); ?>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <p class="text-sm text-gray-700 truncate-content mb-4 flex-grow">
                                        <?php echo nl2br(htmlspecialchars($lesson['content'])); ?>
                                    </p>

                                    <div class="mt-auto flex justify-between items-center pt-2 border-t border-gray-100">
                                        <button onclick="showLessonModal(<?php echo htmlspecialchars(json_encode($lesson)); ?>)" 
                                            class="inline-flex items-center px-3 py-1.5 text-xs font-medium rounded-md text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500 transition-colors">
                                            <i class="fas fa-eye mr-1"></i> Read Full Lesson
                                        </button>
                                        
                                        <?php if (!empty($lesson['link_url'])): ?>
                                            <a href="<?php echo htmlspecialchars($lesson['link_url']); ?>" target="_blank" class="text-xs text-blue-600 hover:text-blue-800 transition-colors">
                                                View Original <i class="fas fa-external-link-alt ml-1"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div id="create-content" class="tab-content p-4 md:p-8 bg-white rounded-xl shadow-2xl <?php echo $active_tab == 'create' ? '' : 'hidden'; ?>" role="tabpanel">
                    <h2 class="text-2xl font-bold text-gray-800 mb-6 border-b pb-2">Create New Lesson or Module</h2>
                    <form action="admin-lesson.php" method="POST">
                        <input type="hidden" name="create_lesson" value="1">
                        
                        <div class="mb-6">
                            <label for="lesson_title" class="block text-sm font-medium text-gray-700 mb-1">Lesson Title</label>
                            <input type="text" name="lesson_title" id="lesson_title" required class="w-full p-3 border border-gray-300 rounded-md focus:ring-green-500 focus:border-green-500">
                        </div>
                        
                        <div class="mb-6">
                            <label for="lesson_content" class="block text-sm font-medium text-gray-700 mb-1">Lesson Content</label>
                            <textarea name="lesson_content" id="lesson_content" rows="8" required class="w-full p-3 border border-gray-300 rounded-md focus:ring-green-500 focus:border-green-500"></textarea>
                        </div>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                            <div>
                                <label for="lesson_source" class="block text-sm font-medium text-gray-700 mb-1">Source (e.g., DOE, Barangay Admin, UN)</label>
                                <input type="text" name="lesson_source" id="lesson_source" value="LGU 1 Barangay Capri Admin" class="w-full p-3 border border-gray-300 rounded-md focus:ring-green-500 focus:border-green-500">
                            </div>
                            <div>
                                <label for="link_url" class="block text-sm font-medium text-gray-700 mb-1">External Link (Optional)</label>
                                <input type="url" name="link_url" id="link_url" placeholder="https://example.com/more-details" class="w-full p-3 border border-gray-300 rounded-md focus:ring-green-500 focus:border-green-500">
                            </div>
                        </div>

                        <div class="mt-8">
                            <button type="submit" class="w-full inline-flex justify-center py-3 px-6 border border-transparent shadow-sm text-base font-medium rounded-md text-white bg-green-600 hover:bg-green-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-green-500">
                                <i class="fas fa-save mr-2"></i> Save Lesson
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <div id="lesson-modal" class="fixed inset-0 z-50 flex items-center justify-center hidden">
        <div class="fixed inset-0 bg-black bg-opacity-60"></div>
        <div id="modal-content" class="relative z-10 w-full max-w-2xl p-6 mx-4 bg-white rounded-xl shadow-2xl transform scale-95 opacity-0">
            <button onclick="hideLessonModal()" class="absolute top-4 right-4 text-gray-500 hover:text-gray-800 focus:outline-none">
                <i class="fas fa-times text-2xl"></i>
            </button>
            
            <div class="text-left">
                <h3 id="modal-title" class="text-2xl font-bold text-gray-900 mb-4 border-b pb-2">Lesson Title</h3>
                
                <div class="flex justify-between items-center text-sm text-gray-600 mb-4">
                    <span id="modal-source" class="font-medium text-green-700">Source: DOE</span>
                    <a id="modal-link" href="#" target="_blank" class="text-blue-600 hover:text-blue-800 hidden">
                        View Original Link <i class="fas fa-external-link-alt ml-1"></i>
                    </a>
                </div>

                <div id="modal-body" class="text-gray-700 text-base max-h-96 overflow-y-auto pr-2">
                    Lesson content will be displayed here.
                </div>
                
                <div class="mt-4 pt-4 border-t border-gray-100 flex justify-end space-x-3">
                    <button onclick="downloadLessonContent('txt')" class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors">
                        <i class="fas fa-file-alt mr-2"></i> Download as TXT
                    </button>
                    <button onclick="downloadLessonContent('pdf')" class="inline-flex items-center px-4 py-2 border border-transparent text-sm font-medium rounded-md shadow-sm text-white bg-red-600 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition-colors">
                        <i class="fas fa-file-pdf mr-2"></i> Print/Save as PDF
                    </button>
                </div>
                </div>
        </div>
    </div>


    <script>
        function updateClock() {
            const now = new Date();
            
            // Format time for PH (Asia/Manila)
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

            document.getElementById('current-time').textContent = timeString;
            document.getElementById('current-date').textContent = dateString;
        }

        setInterval(updateClock, 1000);
        updateClock(); // Initial call

        // --- Sidebar Toggle (re-used from other admin pages) ---
        const sidebarToggle = document.getElementById('sidebar-toggle');
        const sidebar = document.getElementById('sidebar');
        sidebarToggle.addEventListener('click', () => {
            sidebar.classList.toggle('-translate-x-full');
        });
        
        // --- Tab Management (re-used from admin-create-view-seminar.php) ---
        function showTab(tabId) {
            document.querySelectorAll('.tab-content').forEach(content => content.classList.add('hidden'));
            document.querySelectorAll('button[role="tab"]').forEach(button => {
                button.classList.remove('text-green-600', 'border-green-600');
                button.classList.add('hover:text-gray-600', 'hover:border-gray-300', 'border-transparent');
            });

            document.getElementById(`${tabId}-content`).classList.remove('hidden');
            const tabButton = document.getElementById(`${tabId}-tab`);
            tabButton.classList.add('text-green-600', 'border-green-600');
            tabButton.classList.remove('hover:text-gray-600', 'hover:border-gray-300', 'border-transparent');
            
            // Update URL for tab persistence on refresh
            const url = new URL(window.location);
            url.searchParams.set('tab', tabId);
            history.replaceState({}, '', url);
        }
        
        // --- Lesson Modal Logic ---
        const lessonModal = document.getElementById('lesson-modal');
        const modalContent = lessonModal.querySelector('#modal-content');
        const modalTitle = document.getElementById('modal-title');
        const modalBody = document.getElementById('modal-body');
        const modalSource = document.getElementById('modal-source');
        const modalLink = document.getElementById('modal-link');

        // Variable to hold the current lesson data
        let currentLessonData = {};

        function showLessonModal(lessonData) {
            currentLessonData = lessonData; // Store the data
            
            modalTitle.textContent = lessonData.title;
            // Display content with preserved newlines
            modalBody.innerHTML = lessonData.content.replace(/\n/g, '<br>'); 
            modalSource.textContent = `Source: ${lessonData.source || 'N/A'}`;
            
            if (lessonData.link_url) {
                modalLink.href = lessonData.link_url;
                modalLink.classList.remove('hidden');
            } else {
                modalLink.classList.add('hidden');
            }

            lessonModal.classList.remove('hidden');
            // Animate modal open
            setTimeout(() => modalContent.classList.remove('scale-95', 'opacity-0'), 10);
        }

        function hideLessonModal() {
            // Animate modal close
            modalContent.classList.add('scale-95', 'opacity-0');
            setTimeout(() => lessonModal.classList.add('hidden'), 200);
        }

        // Close modal when clicking outside
        lessonModal.addEventListener('click', (e) => {
            if (e.target.classList.contains('bg-opacity-60')) { // Target the overlay
                hideLessonModal();
            }
        });

        // UPDATED: Function to handle both TXT download and PDF/Print
        function downloadLessonContent(type) {
            const title = currentLessonData.title || 'Lesson_Content';
            const content = currentLessonData.content || '';
            const filename = title.replace(/[^a-z0-9]/gi, '_');

            const fileContent = 
`Lesson Title: ${title}
Source: ${currentLessonData.source || 'N/A'}
External Link: ${currentLessonData.link_url || 'N/A'}

==================================================

${content}`;

            if (type === 'txt') {
                // --- TXT DOWNLOAD ---
                const blob = new Blob([fileContent], { type: 'text/plain' });
                const a = document.createElement('a');
                a.download = `${filename}.txt`; 
                a.href = window.URL.createObjectURL(blob);
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);

            } else if (type === 'pdf') {
                // --- PDF/PRINT DOWNLOAD (using browser's print function) ---
                
                // 1. Prepare HTML content for printing (using <br> from modalBody)
                const printableHTML = `
                    <html>
                    <head>
                        <title>${title}</title>
                        <style>
                            @page { margin: 1in; }
                            body { font-family: Arial, sans-serif; font-size: 11pt; line-height: 1.5; padding: 20px; }
                            h1 { font-size: 18pt; margin-bottom: 5px; }
                            .meta { font-size: 10pt; color: #555; border-bottom: 1px solid #ccc; padding-bottom: 10px; margin-bottom: 15px; }
                            .content { white-space: pre-wrap; } /* Ensures original line breaks from content string are respected */
                        </style>
                    </head>
                    <body>
                        <h1>${title}</h1>
                        <p class="meta">
                            Source: ${currentLessonData.source || 'N/A'} | 
                            Link: ${currentLessonData.link_url || 'N/A'}
                        </p>
                        <div class="content">${modalBody.innerHTML}</div>
                    </body>
                    </html>
                `;
                
                // 2. Hide the lesson modal temporarily
                hideLessonModal(); 
                
                // 3. Create a temporary print frame
                const printFrame = document.createElement('iframe');
                printFrame.style.display = 'none';
                document.body.appendChild(printFrame);
                
                const printDoc = printFrame.contentWindow.document;
                printDoc.open();
                printDoc.write(printableHTML);
                printDoc.close();
                
                // 4. Trigger the print dialog (which allows the user to choose "Save as PDF")
                printFrame.contentWindow.focus();
                printFrame.contentWindow.print();
                
                // 5. Clean up the print frame after a delay
                setTimeout(() => {
                    document.body.removeChild(printFrame);
                }, 100); 
            }
        }

        // Initialize tab on load
        document.addEventListener('DOMContentLoaded', function() {
            showTab('<?php echo $active_tab; ?>');
        });
    </script>
</body>
</html>