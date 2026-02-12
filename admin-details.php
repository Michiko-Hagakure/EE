<?php
// admin-details.php - Page for managing/viewing all resident accounts

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

// Ensure user is logged in and is an 'admin'
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit();
}

// NOTE: Include the database connection file
include 'db.php'; 
include_once 'config.php'; 

$admin_id = $_SESSION['user_id'];
$allResidents = [];

// 1. Fetch All Resident Data
$sql = "
    SELECT 
        user_id, 
        first_name, 
        last_name, 
        area, 
        contact_number, 
        email, 
        status, 
        created_at
    FROM users 
    WHERE user_role = 'resident'
    ORDER BY created_at DESC
";
$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $allResidents[] = $row;
    }
}

// Close the database connection
if (isset($conn)) $conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage All Residents</title> 
    <link rel="icon" type="image/jpeg" href="logo.jpg"> 

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .main-content { transition: margin-left 0.3s ease-in-out; }
    </style>
</head>
<body class="bg-gray-100 font-sans">
    
    <div class="lg:ml-64 pt-20 p-4 md:pt-8 md:p-8">

        <header class="mb-6 flex items-center space-x-3 border-b pb-4"> 
            <h1 class="text-2xl font-bold text-gray-800"><i class="fa-solid fa-users mr-2 text-emerald-600"></i> All Resident Accounts</h1>
        </header>

        <?php 
            // Assuming admin-sidebar.php exists and handles the navigation menu
            include('admin-sidebar.php'); 
        ?>

        <div class="main-content bg-white p-6 rounded-xl shadow-sm border border-gray-100">
            <div class="flex justify-between items-center mb-6">
                <p class="text-gray-600">Total Registered Residents: <span class="font-bold text-lg text-emerald-600"><?php echo count($allResidents); ?></span></p>
                <input type="text" id="searchInput" placeholder="Search by name, area, or email..." class="border border-gray-300 p-2 rounded-lg w-1/3 focus:ring-emerald-500 focus:border-emerald-500">
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200" id="residentsTable">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">ID</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Name</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Area</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Contact / Email</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Registered</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Action</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (count($allResidents) > 0): ?>
                            <?php foreach ($allResidents as $resident): ?>
                            <tr class="resident-row">
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($resident['user_id']); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?php echo htmlspecialchars($resident['first_name'] . ' ' . $resident['last_name']); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($resident['area']); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                    <?php echo htmlspecialchars($resident['contact_number']); ?><br>
                                    <span class="text-xs text-blue-500"><?php echo htmlspecialchars($resident['email']); ?></span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                        <?php 
                                            if ($resident['status'] === 'approved') {
                                                echo 'bg-emerald-100 text-emerald-800';
                                            } elseif ($resident['status'] === 'pending') {
                                                echo 'bg-yellow-100 text-yellow-800';
                                            } else {
                                                echo 'bg-red-100 text-red-800';
                                            }
                                        ?>">
                                        <?php echo ucfirst(htmlspecialchars($resident['status'])); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500"><?php echo date('M d, Y', strtotime($resident['created_at'])); ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <a href="manage-resident.php?id=<?php echo $resident['user_id']; ?>" class="text-indigo-600 hover:text-indigo-900">Manage</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="7" class="px-6 py-4 text-center text-gray-500">No resident accounts found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            // Function for real-time table search (client-side)
            const searchInput = document.getElementById('searchInput');
            const tableBody = document.querySelector('#residentsTable tbody');
            const rows = tableBody.querySelectorAll('.resident-row');

            searchInput.addEventListener('keyup', (e) => {
                const searchValue = e.target.value.toLowerCase();

                rows.forEach(row => {
                    let text = row.textContent.toLowerCase();
                    if (text.includes(searchValue)) {
                        row.style.display = '';
                    } else {
                        row.style.display = 'none';
                    }
                });
            });

            // Assuming sidebar script exists on this page as well
            // --- SIDEBAR TOGGLE LOGIC (Copied from dashboard) ---
            const sidebar = document.getElementById('user-sidebar'); 
            // NOTE: You need to ensure the admin-sidebar.php file includes elements with these IDs
            const toggleBtn = document.getElementById('sidebar-toggle-btn'); 
            const overlay = document.getElementById('sidebar-overlay');
            const mobileHeader = document.getElementById('mobile-header');
            const closeBtn = document.getElementById('sidebar-close-btn');

            function toggleSidebar() {
                if (!sidebar || !mobileHeader) {
                    return;
                }
                
                const isHidden = sidebar.classList.contains('-translate-x-full');
                
                if (isHidden) {
                    sidebar.classList.remove('-translate-x-full');
                    overlay.classList.remove('hidden');
                    document.body.style.overflow = 'hidden'; 
                    mobileHeader.classList.add('hidden');
                } else {
                    sidebar.classList.add('-translate-x-full');
                    overlay.classList.add('hidden');
                    document.body.style.overflow = '';
                    mobileHeader.classList.remove('hidden');
                }
            }
            if (toggleBtn) toggleBtn.addEventListener('click', toggleSidebar);
            if (closeBtn) closeBtn.addEventListener('click', toggleSidebar); 
            if (overlay) overlay.addEventListener('click', toggleSidebar);
        });
    </script>
</body>
</html>