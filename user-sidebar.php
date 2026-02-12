<?php
// Start the session to access stored user data
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_page = basename($_SERVER['PHP_SELF']);


function is_active_link($link_href, $current_page) {
    // Check if the link itself is the current page
    return (basename($link_href) === $current_page) ? 'active-link' : '';
}

// Define all links in a single, flat structure. LAHAT NG 'SUB' AY GINAWA NATING 'MAIN' PARA MAG-ALIGN SILA SA KALIWA.
$sidebar_links = [
    // MAIN LINKS (Left Border Style)
['type' => 'main', 'href' => 'resident-dashboard.php', 'text' => 'Home', 'icon' => 'fa-solid fa-chart-line'],
    ['type' => 'main', 'href' => 'resident-profile.php', 'text' => 'My Profile', 'icon' => 'fa-user'],

    // LAHAT NG DATING SUB LINKS AY GINAWANG MAIN/TOP-LEVEL LINKS
    ['type' => 'main', 'href' => 'resident-electricity-dashboard.php', 'text' => 'Monthly Consumption', 'icon' => 'fa-bolt'],

    
    ['type' => 'main', 'href' => 'resident-view-seminars.php', 'text' => 'Electricity Workshop', 'icon' => 'fa-calendar-check'],
['type' => 'main', 'href' => 'resident-view-seminar-videos.php', 'text' => 'Seminar Video', 'icon' => 'fa-solid fa-video'],
['type' => 'main', 'href' => 'resident-recognition.php', 'text' => 'Resident Recognition', 'icon' => 'fa-solid fa-trophy'],
['type' => 'main', 'href' => 'resident-participation.php', 'text' => 'Resident Participation', 'icon' => 'fa-solid fa-lightbulb'],
    ['type' => 'main', 'href' => 'resident-news.php', 'text' => 'News & Announcements', 'icon' => 'fa-bullhorn'],
];


// Get the full name from the session. If not set, use a default name.
$user_full_name = isset($_SESSION['full_name']) ? ucwords($_SESSION['full_name']) : 'Guest';
// Get the user's role from the session. If not set, use a default role.
$user_role = isset($_SESSION['user_role']) ? $_SESSION['user_role'] : 'User';

// Function to format the user role.
// *** FIX: Added conditional check to prevent redeclaration error ***
if (!function_exists('format_user_role')) {
    function format_user_role($role) {
        return ucwords(str_replace('_', ' ', $role));
    }
}

// --- FIX: Define the profile picture path using session data or a default (noprofile.jpg) ---
$default_path = 'noprofile.jpg';
$profile_picture_path = $default_path; // Set default first

if (isset($_SESSION['profile_picture_attachment']) && !empty($_SESSION['profile_picture_attachment'])) {
    $custom_picture_filename = $_SESSION['profile_picture_attachment'];
    // Assuming 'uploads/' is the directory for profile pictures
    $custom_picture_path = "uploads/" . $custom_picture_filename; 
    
    // Check if the physical file exists before using the custom path
    if (file_exists($custom_picture_path)) {
        $profile_picture_path = $custom_picture_path;
    }
    // If file doesn't exist, it automatically falls back to $default_path (noprofile.jpg)
}
// -----------------------------------------------------------------------------------------

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Sidebar - LGU</title>
    <link rel="icon" type="image/png" href="logo.jpg"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'lgu-bg': '#f2f7f5',
                        'lgu-headline': '#00473e', // Dark Green (Sidebar Background)
                        'lgu-paragraph': '#475d5b',
                        'lgu-button': '#faae2b', // Yellow (Highlight/Active Color)
                        'lgu-button-text': '#00473e',
                        'lgu-stroke': '#00332c', // Darker Green (Hover/Divider)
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
        /* Base style for ALL sidebar links */
        .sidebar-link-item {
            color: #ffffff; 
            /* Base padding: Icon starts at 15px offset */
            padding: 10px 15px 10px 15px; 
            display: flex;
            align-items: center;
            font-size: 0.875rem; 
            transition: background-color 0.2s, color 0.2s;
            border-radius: 0; 
            /* CRITICAL: Transparent border to prevent shift on active main link */
            border-left: 5px solid transparent; 
        }
        
        /* Hover state for links (excluding the logout item) */
        .sidebar-link-item:hover:not(.sidebar-logout-item) {
            color: #faae2b; 
            background-color: #00332c; 
        }
        
        /* *************************************************************** */
        /* *** MAIN Link Style (Left Border) - Gagamitin na sa lahat *** */
        /* *************************************************************** */
        .sidebar-main-item {
             width: 100%; 
        }
        
        .sidebar-main-item.active-link {
            color: #faae2b !important; 
            background-color: #00332c !important; 
            /* Apply the visible border */
            border-left: 5px solid #faae2b !important; 
            /* CRITICAL: Reduce padding by 5px (border width) to maintain text alignment */
            padding-left: 10px !important; 
            border-radius: 0 !important;
        }

        /* *************************************************************** */
        /* *** LOGOUT LINK STYLE (Matching Admin Sidebar - No Border) *** */
        /* *************************************************************** */
        .sidebar-logout-item {
            color: #EF4444; /* Default Red text */
            /* Remove left border by using the same padding as inactive links */
            border-left: none !important; 
            padding-left: 15px !important; 
        }
        
        .sidebar-logout-item:hover {
            color: #ffffff !important; /* White text on hover for contrast */
            background-color: #B91C1C !important; /* Darker red background */
            /* Ensure NO border is visible */
            border-left: none !important; 
        }


        /* *************************************************************** */
        /* *** SCROLLBAR STYLES *** */
        /* *************************************************************** */
        #user-sidebar nav::-webkit-scrollbar {
            width: 4px;
        }
        #user-sidebar nav::-webkit-scrollbar-track {
            background: #00332c;
        }
        #user-sidebar nav::-webkit-scrollbar-thumb {
            background: #faae2b;
            border-radius: 2px;
        }
        #user-sidebar nav::-webkit-scrollbar-thumb:hover {
            background: #e09900;
        }

        /* ADMIN MODAL STYLES */
        .modal-show #modal-content {
            scale: 1;
            opacity: 1;
        }
    </style>
</head>
<body class="bg-lgu-bg">
    <div id="user-sidebar" class="fixed left-0 top-0 h-full w-64 bg-lgu-headline shadow-2xl transform -translate-x-full lg:translate-x-0 transition-transform duration-300 ease-in-out z-50 overflow-hidden flex flex-col">
        
        <div class="p-6 flex flex-col items-center border-b border-lgu-stroke">
            <div class="w-20 h-20 rounded-full overflow-hidden border-4 border-lgu-highlight mb-3">
                 <img class="w-full h-full object-cover" 
                     src="<?php echo htmlspecialchars($profile_picture_path); ?>" 
                     alt="Profile Picture">
            </div>
            <h3 class="text-white font-bold text-lg text-center"><?php echo htmlspecialchars($user_full_name); ?></h3>
            <p class="text-green-400 text-sm text-center">
                <span class="font-sans"><?php echo htmlspecialchars(format_user_role($user_role)); ?></span>
            </p>
        </div>
        
        <nav class="flex-1 overflow-y-auto overflow-x-hidden py-2">
            <ul class="space-y-1">
                <?php foreach ($sidebar_links as $link): 
                    $active_class = is_active_link($link['href'], $current_page);
                    // DATING 'sub' AY GINAWA NANG 'main' PARA MAG-ALIGN
                    $item_class = 'sidebar-main-item'; 
                ?>
                    <li>
                        <a href="<?php echo htmlspecialchars($link['href']); ?>" class="sidebar-link-item <?php echo $item_class; ?> <?php echo $active_class; ?>">
                            <i class="fa-solid <?php echo htmlspecialchars($link['icon']); ?> w-6 mr-3"></i> 
                            <?php echo htmlspecialchars($link['text']); ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
        
        <div class="p-4 border-t border-lgu-stroke mt-auto">
            <a href="#" id="logout-link" class="flex items-center justify-center text-sm font-medium sidebar-logout-item">
                <i class="fa-solid fa-right-from-bracket mr-3"></i> Logout
            </a>
        </div>
    </div>

    <div id="sidebar-overlay" class="fixed inset-0 bg-black opacity-50 z-40 lg:hidden hidden"></div>

    <div id="logout-modal" class="fixed inset-0 z-[100] hidden flex items-center justify-center bg-black bg-opacity-70" aria-modal="true" role="dialog">
        <div id="modal-content" class="bg-white p-6 rounded-lg shadow-xl max-w-sm w-full text-center transform transition-all duration-300 scale-95 opacity-0">
            <i class="fa-solid fa-spinner fa-spin-pulse text-lgu-headline text-3xl mb-3"></i>
            <p class="text-lgu-paragraph text-lg font-semibold">Logging out...</p>
        </div>
    </div>
    <script>
        // Keeping mobile toggle logic
        document.addEventListener('DOMContentLoaded', () => {
            const sidebar = document.getElementById('user-sidebar');
            const overlay = document.getElementById('sidebar-overlay');
            const toggleButton = document.getElementById('sidebar-toggle');
            
            // --- Mobile Logic ---\
            if (toggleButton) {
                toggleButton.addEventListener('click', () => {
                    sidebar.classList.remove('-translate-x-full');
                    overlay.classList.remove('hidden');
                });
            }

            // Close sidebar on click outside on mobile (using the overlay)
            if (overlay) {
                overlay.addEventListener('click', () => {
                    sidebar.classList.add('-translate-x-full');
                    overlay.classList.add('hidden');
                });
            }
            // ------------------------------------------

            // START: LOGOUT MODAL LOGIC 
            const logoutLink = document.getElementById('logout-link');
            const logoutModal = document.getElementById('logout-modal');
            
            if (logoutLink && logoutModal) {
                logoutLink.addEventListener('click', function(e) {
                    e.preventDefault(); // Stop the default link action
                    
                    // Show the modal container
                    logoutModal.classList.remove('hidden');
                    
                    // Apply the class that triggers the CSS transition/animation
                    logoutModal.classList.add('modal-show');

                    // Wait for 2 seconds (2000 milliseconds)
                    setTimeout(() => {
                        // Redirect to the logout script after the delay
                        window.location.href = 'logout.php';
                    }, 2000); 
                });
            }
            // END: LOGOUT MODAL LOGIC
        });
    </script>
</body>
</html>