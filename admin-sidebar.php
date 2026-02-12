<?php
// Start the session to access stored user data
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_page = basename($_SERVER['PHP_SELF']);


function is_active_link($link_href, $current_page) {
    return (basename($link_href) === $current_page) ? 'active' : '';
}


function is_submenu_parent_active($submenu_links, $current_page) {
    foreach ($submenu_links as $link_info) {
        if (basename($link_info['href']) === $current_page) {
            return true;
        }
    }
    return false;
}

// Function to format the user role.
function format_user_role($role) {
    return ucwords(str_replace('_', ' ', $role));
}


// --- Submenu Definitions ---
$energy_submenu_links = [
    

    ['href' => 'admin-electricity-overview.php', 'text' => 'Monthly Consumption Overview'],
    ['href' => 'admin-high-consumption-report.php', 'text' => 'Energy Consumption Report'],
];


$audit_submenu_links = [
             ['href' => 'admin-census.php', 'text' => 'CIT Census Collection'],

];

$program_submenu_links = [
    ['href' => 'admin-create-view-seminar.php', 'text' => 'Workshop & Seminar'],
    ['href' => 'admin-live.php', 'text' => 'Live Workshop & Seminar'],

    ['href' => 'admin-lesson.php', 'text' => 'Learning Hub'],

];


$green_building_submenu_links = [
    ['href' => 'admin-recognition.php', 'text' => 'Energy Recognition'],
    ['href' => 'admin-challenge.php', 'text' => 'Energy Challenge'],
];


$campaign_submenu_links = [
    ['href' => 'admin-campaign.php', 'text' => 'Energy News'],

];
// --- End Submenu Definitions ---


// Get the full name from the session. If not set, use a default name.
$user_full_name = isset($_SESSION['full_name']) ? ucwords($_SESSION['full_name']) : 'Guest Admin'; 
// Get the user's role from the session. If not set, use a default role.
$user_role = isset($_SESSION['user_role']) ? $_SESSION['user_role'] : 'Admin';


// >>> CONSISTENT PROFILE PICTURE LOGIC <<<
// CRITICAL: Set new default image
$default_placeholder_path = 'noprofile.jpg'; 

$profile_picture_path = $default_placeholder_path;

// Check the session for a custom profile picture filename
if (isset($_SESSION['profile_picture_attachment']) && !empty($_SESSION['profile_picture_attachment'])) {
    $custom_picture_filename = $_SESSION['profile_picture_attachment'];
    // Assuming 'uploads/' is the directory for profile pictures
    $custom_picture_path = "uploads/" . $custom_picture_filename; 
    
    // Check if the physical file exists (Ensures file wasn't deleted or moved)
    if (file_exists($custom_picture_path)) {
        $profile_picture_path = $custom_picture_path;
    }
}
// >>> END CONSISTENT PROFILE PICTURE LOGIC <<<

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Sidebar - LGU</title>
    <link rel="icon" type="image/png" href="logo.jpg"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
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
        /* Modern Scrollbar */
        #admin-sidebar nav::-webkit-scrollbar {
            width: 5px;
        }
        #admin-sidebar nav::-webkit-scrollbar-track {
            background: transparent;
        }
        #admin-sidebar nav::-webkit-scrollbar-thumb {
            background: rgba(250, 174, 43, 0.2);
            border-radius: 20px;
        }
        #admin-sidebar nav::-webkit-scrollbar-thumb:hover {
            background: #faae2b;
        }

        /* Active State Enhancements */
        .sidebar-link.active {
            background: linear-gradient(90deg, rgba(250, 174, 43, 0.1) 0%, rgba(250, 174, 43, 0) 100%);
            color: #faae2b !important;
            border-right: 4px solid #faae2b;
        }

        .sidebar-link.active i {
            color: #faae2b;
            filter: drop-shadow(0 0 5px rgba(250, 174, 43, 0.5));
        }

        /* Smooth Dropdown Animation */
        .submenu-container {
            display: grid;
            grid-template-rows: 0fr;
            transition: grid-template-rows 0.3s ease-out;
        }
        .submenu-container.open {
            grid-template-rows: 1fr;
        }
        .submenu-content {
            overflow: hidden;
        }
    </style>
</head>
<body class="bg-lgu-bg font-sans">

    <button id="sidebar-open" class="fixed top-4 left-4 z-40 p-3 bg-white shadow-lg rounded-xl text-lgu-headline lg:hidden hover:scale-105 transition-transform">
        <i class="fa-solid fa-bars-staggered text-xl"></i>
    </button>

    <div id="admin-sidebar" class="fixed left-0 top-0 h-full w-72 bg-lgu-headline text-white shadow-[25px_0_50px_-15px_rgba(0,0,0,0.5)] transform -translate-x-full lg:translate-x-0 transition-all duration-500 cubic-bezier(0.4, 0, 0.2, 1) z-50 flex flex-col border-r border-white/5">
    
        
        <div class="relative p-8 flex flex-col items-center bg-lgu-darker">
            <div class="relative group">
                <div class="absolute -inset-1 bg-gradient-to-r from-lgu-accent to-yellow-600 rounded-full blur opacity-25 group-hover:opacity-50 transition duration-1000"></div>
                <div class="relative w-24 h-24 rounded-full overflow-hidden border-2 border-lgu-accent/50 shadow-2xl">
                    <img class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-110" 
                         src="<?php echo htmlspecialchars($profile_picture_path); ?>" 
                         alt="Profile">
                </div>
            </div>
            
            <div class="mt-4 text-center">
                <h3 class="font-bold text-xl tracking-tight"><?php echo htmlspecialchars($user_full_name); ?></h3>
                <span class="inline-block mt-1 px-3 py-1 rounded-full bg-lgu-accent/10 border border-lgu-accent/20 text-lgu-accent text-[10px] uppercase tracking-widest font-black">
                    <?php echo htmlspecialchars(format_user_role($user_role)); ?>
                </span>
            </div>
        </div>

        <nav class="flex-1 overflow-y-auto px-4 py-6 space-y-8">
            
            <div>
                <p class="px-4 text-[10px] font-bold text-lgu-text-dim uppercase tracking-[0.2em] mb-4">Core Management</p>
                <ul class="space-y-2">
                    <li>
                        <a href="admin-dashboard.php" class="sidebar-link flex items-center px-4 py-3 text-sm font-medium rounded-xl text-gray-400 hover:text-white hover:bg-white/5 transition-all group <?php echo is_active_link('admin-dashboard.php', $current_page); ?>">
                            <i class="fa-solid fa-chart-pie mr-3 text-lg transition-transform group-hover:scale-110"></i> 
                            <span>Dashboard</span>
                        </a>
                    </li>
                    <li>
                        <a href="manage-resident.php" class="sidebar-link flex items-center px-4 py-3 text-sm font-medium rounded-xl text-gray-400 hover:text-white hover:bg-white/5 transition-all group <?php echo is_active_link('manage-resident.php', $current_page); ?>">
                            <i class="fa-solid fa-users-viewfinder mr-3 text-lg transition-transform group-hover:scale-110"></i> 
                            <span>Residents</span>
                        </a>
                    </li>
                    <li>
                        <a href="admin-profile.php" class="sidebar-link flex items-center px-4 py-3 text-sm font-medium rounded-xl text-gray-400 hover:text-white hover:bg-white/5 transition-all group <?php echo is_active_link('admin-profile.php', $current_page); ?>">
                            <i class="fa-solid fa-id-card-clip mr-3 text-lg transition-transform group-hover:scale-110"></i> 
                            <span>My Account</span>
                        </a>
                    </li>
                </ul>
            </div>
            
            <div>
                <p class="px-4 text-[10px] font-bold text-lgu-text-dim uppercase tracking-[0.2em] mb-4">Energy Modules</p>
                <ul class="space-y-3">
                    <?php 
                    $modules = [
                        ['id' => 'energy', 'label' => 'Consumption', 'icon' => 'fa-bolt-lightning', 'links' => $energy_submenu_links],
                        ['id' => 'audit', 'label' => 'Energy Audit', 'icon' => 'fa-magnifying-glass-chart', 'links' => $audit_submenu_links],
                        ['id' => 'edu', 'label' => 'Education', 'icon' => 'fa-book-open-reader', 'links' => $program_submenu_links],
                        ['id' => 'green', 'label' => 'Green Building', 'icon' => 'fa-leaf', 'links' => $green_building_submenu_links],
                        ['id' => 'campaign', 'label' => 'Campaigns', 'icon' => 'fa-bullhorn', 'links' => $campaign_submenu_links],
                    ];

                    foreach ($modules as $mod): 
                        $is_open = is_submenu_parent_active($mod['links'], $current_page);
                    ?>
                    <li>
                        <button class="sidebar-dropdown group w-full flex items-center justify-between px-4 py-3 text-sm font-medium text-gray-400 hover:text-white hover:bg-white/5 rounded-xl transition-all">
                            <div class="flex items-center">
                                <i class="fa-solid <?php echo $mod['icon']; ?> mr-3 text-lg w-6"></i>
                                <span><?php echo $mod['label']; ?></span>
                            </div>
                            <i class="fa-solid fa-chevron-down text-[10px] transform transition-transform duration-300 <?php echo $is_open ? 'rotate-180' : ''; ?>"></i>
                        </button>
                        <div class="submenu-container <?php echo $is_open ? 'open' : ''; ?>">
                            <div class="submenu-content">
                                <ul class="mt-2 ml-10 space-y-1 border-l border-white/10">
                                    <?php foreach ($mod['links'] as $link): ?>
                                    <li>
                                        <a href="<?php echo htmlspecialchars($link['href']); ?>" class="sidebar-link block py-2 px-4 text-xs text-gray-500 hover:text-lgu-accent transition-colors <?php echo is_active_link($link['href'], $current_page); ?>">
                                            <?php echo htmlspecialchars($link['text']); ?>
                                        </a>
                                    </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </nav>

        <div class="p-6 bg-lgu-darker/50 backdrop-blur-md border-t border-white/5">
            <a href="request_fund.php" class="flex items-center px-4 py-3 text-sm font-medium text-blue-400 hover:bg-blue-400/10 rounded-xl transition-all mb-2 group">
                <i class="fa-solid fa- Holmes mr-3 group-hover:rotate-12 transition-transform"></i>
                <span>Integration Hub</span>
            </a>
            <a href="#" id="logout-link" class="flex items-center px-4 py-3 text-sm font-medium text-red-400 hover:bg-red-400/10 rounded-xl transition-all group">
                <i class="fa-solid fa-power-off mr-3 group-hover:scale-110 transition-transform"></i>
                <span>Logout</span>
            </a>
        </div>
    </div>
    
    <div id="sidebar-overlay" class="fixed inset-0 bg-lgu-darker/30 backdrop-blur-sm z-40 lg:hidden hidden transition-opacity duration-300"></div>

    <div id="logout-modal" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4 backdrop-blur-md bg-lgu-darker/30">
        <div class="bg-white p-8 rounded-3xl shadow-2xl max-w-sm w-full text-center transform transition-all duration-500 scale-90 opacity-0" id="modal-content">
            <div class="w-20 h-20 bg-lgu-bg rounded-full flex items-center justify-center mx-auto mb-6">
                <i class="fa-solid fa-door-open text-lgu-logout text-3xl animate-bounce"></i>
            </div>
            <h2 class="text-2xl font-bold text-lgu-headline mb-2">Signing Out</h2>
            <p class="text-gray-500 text-sm">Please wait while we secure your session...</p>
            <div class="mt-6 flex justify-center space-x-1">
                <div class="w-2 h-2 bg-lgu-accent rounded-full animate-bounce [animation-delay:-0.3s]"></div>
                <div class="w-2 h-2 bg-lgu-accent rounded-full animate-bounce [animation-delay:-0.15s]"></div>
                <div class="w-2 h-2 bg-lgu-accent rounded-full animate-bounce"></div>
            </div>
        </div>
    </div>

    <!-- Session Timeout Warning Modal -->
    <div id="timeout-warning-modal" class="fixed inset-0 z-[100] hidden flex items-center justify-center p-4 backdrop-blur-md bg-lgu-darker/30">
        <div class="bg-white p-8 rounded-3xl shadow-2xl max-w-sm w-full text-center transform transition-all duration-500 scale-90 opacity-0" id="timeout-modal-content">
            <div class="w-20 h-20 bg-lgu-bg rounded-full flex items-center justify-center mx-auto mb-6">
                <i class="fa-solid fa-clock text-orange-500 text-3xl animate-pulse"></i>
            </div>
            <h2 class="text-2xl font-bold text-lgu-headline mb-2">Session Expiring</h2>
            <p class="text-gray-500 text-sm mb-1">You'll be logged out due to inactivity in</p>
            <p class="text-5xl font-black text-orange-500 my-4 tabular-nums" id="countdown-display">60</p>
            <p class="text-gray-400 text-xs mb-6">seconds</p>
            <!-- Progress Bar -->
            <div class="h-1.5 bg-gray-100 rounded-full overflow-hidden mb-6">
                <div id="countdown-progress" class="h-full bg-orange-400 transition-all duration-1000 ease-linear" style="width: 100%"></div>
            </div>
            <div class="flex gap-3">
                <button id="stay-logged-in-btn" class="flex-1 bg-lgu-headline text-white font-bold py-3 px-4 rounded-xl hover:bg-lgu-darker transition-all text-sm">
                    Stay Logged In
                </button>
                <button id="logout-now-btn" class="flex-1 bg-gray-100 text-gray-600 font-bold py-3 px-4 rounded-xl hover:bg-gray-200 transition-all text-sm">
                    Logout
                </button>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
        

        // --- Sidebar & Overlay Elements ---
        const sidebar = document.getElementById('admin-sidebar');
        const overlay = document.getElementById('sidebar-overlay');
        const openBtn = document.getElementById('sidebar-toggle-fancy'); 

        function openSidebar() {
            sidebar.classList.remove('-translate-x-full');
            overlay.classList.remove('hidden');
            setTimeout(() => overlay.classList.add('opacity-100'), 10);
            document.body.style.overflow = 'hidden'; // Lock scrolling
        }

        function closeSidebar() {
            sidebar.classList.add('-translate-x-full');
            overlay.classList.remove('opacity-100');
            setTimeout(() => {
                overlay.classList.add('hidden');
                document.body.style.overflow = 'auto'; // Unlock scrolling
            }, 300);
        }

        // Listeners
        if (openBtn) openBtn.addEventListener('click', openSidebar);
        if (overlay) overlay.addEventListener('click', closeSidebar);

        // --- Dropdown Logic (From your original code) ---
        const dropdownButtons = document.querySelectorAll('.sidebar-dropdown');
        dropdownButtons.forEach(button => {
            button.addEventListener('click', () => {
                const container = button.nextElementSibling;
                const arrow = button.querySelector('.fa-chevron-down');
                container.classList.toggle('open');
                if(arrow) arrow.classList.toggle('rotate-180');
            });
        });

        // --- Logout Logic (From your original code) ---
        const logoutLink = document.getElementById('logout-link');
        const logoutModal = document.getElementById('logout-modal');
        const modalContent = document.getElementById('modal-content');
        
        if (logoutLink && logoutModal) {
            logoutLink.addEventListener('click', function(e) {
                e.preventDefault();
                sessionStorage.clear();
                localStorage.clear();
            
                logoutModal.classList.remove('hidden');
                setTimeout(() => {
                    modalContent.classList.remove('scale-90', 'opacity-0');
                    modalContent.classList.add('scale-100', 'opacity-100');
                }, 10);

                setTimeout(() => {
                    window.location.href = 'logout.php';
                }, 2200); 
            });
        }
    });
    </script>
</body>
</html>