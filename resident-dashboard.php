    <?php
    // resident-dashboard.php

    // 1. PHP Initialization and Database Connection (REQUIRED)
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);

    session_start();

    // Ensure user is logged in
    if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'resident') {
        header("Location: login.php");
        exit();
    }// Initialize Billing Trend variables


    // NOTE: Include the database connection file
    include 'db.php'; 
    $user_id = $_SESSION['user_id'];

// Now you can safely use $conn for the Billing Trend logic
$billDiff = 0;
$billColor = 'text-gray-500';
$billIcon = 'fa-minus';
$billStatus = 'No Change';

// Fetch the two most recent bill amounts
$stmt_bills = $conn->prepare("SELECT bill_amount FROM user_electricity_readings WHERE user_id = ? AND is_archived = 0 ORDER BY reading_date DESC LIMIT 2");
$stmt_bills->bind_param("i", $user_id);
$stmt_bills->execute();
$bill_results = $stmt_bills->get_result()->fetch_all(MYSQLI_ASSOC);

if (count($bill_results) >= 2) {
    $latestBill = $bill_results[0]['bill_amount'];
    $prevBill = $bill_results[1]['bill_amount'];
    $billDiff = $latestBill - $prevBill;

    if ($billDiff > 0) {
        $billColor = 'text-red-500';
        $billIcon = 'fa-arrow-up';
        $billStatus = 'Higher';
    } elseif ($billDiff < 0) {
        $billColor = 'text-green-500';
        $billIcon = 'fa-arrow-down';
        $billStatus = 'Lower';
    }
}
$stmt_bills->close(); // Don't forget to close the statement!

$userName = 'Resident User'; // Default fallback name

    // --- START: Dynamic Database Fetch ---

    // 1. Fetch User Data (Name)
    $stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($userRow = $result->fetch_assoc()) {
        $userName = $userRow['first_name'] . ' ' . $userRow['last_name'];

        $user_first_name = $userRow['first_name'];
    }
    $stmt->close();

    // 2. Fetch Latest 2 Electricity Readings (for the main stats cards)
    $latestReadingKWH = 0.00;
    $latestBillAmount = 0.00;
    $latestReadingDate = 'N/A';
    $dueDate = 'N/A';
    $previousReadingKWH = 0.00;

    $stmt = $conn->prepare("SELECT meter_reading, bill_amount, reading_date 
                            FROM user_electricity_readings 
                            WHERE user_id = ? 
                            ORDER BY reading_date DESC 
                            LIMIT 2");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $readings = [];
    while ($row = $result->fetch_assoc()) {
        $readings[] = $row;
    }
    $stmt->close();

    if (count($readings) > 0) {
        $latestReadingKWH = $readings[0]['meter_reading'];
        $latestBillAmount = $readings[0]['bill_amount'];
        $latestReadingDate = $readings[0]['reading_date'];
        $dueDate = date('M d, Y', strtotime($latestReadingDate . ' + 15 days'));
        
        if (count($readings) > 1) {
            $previousReadingKWH = $readings[1]['meter_reading'];
        }
    }

    // 3. Calculate Estimated Savings (as a percentage comparison)
    // We calculate the *consumption* for the latest month (based on latest reading - previous reading)
    $latestConsumption = $latestReadingKWH - $previousReadingKWH; // Consumption for the latest period
    $previousConsumption = 0; // To accurately calculate previous consumption, we need 3 readings, but for a simple comparison trend, we use the KWH difference
    $kwhDifference = $latestReadingKWH - $previousReadingKWH;

    $energySavings = 0.0;
    $trendColor = 'text-gray-500'; // Default
    $trendIcon = 'fa-minus';

    if ($previousReadingKWH > 0 && $latestReadingKWH > 0) {
        // Assuming 'previousReadingKWH' here is the reading from 2 months ago, making the difference the consumption
        // This logic is slightly flawed without 3 readings, but we adapt based on the existing two-reading fetch:
        // We compare current reading to previous reading. If current is lower, it implies better control/savings.
        
        // Simple comparison of total reading difference:
        if ($kwhDifference < 0) {
            // Savings (Total reading went down, which is only possible if data is erroneous or meter reset)
            // Let's stick to showing the difference in KWH between the latest two readings as 'change'
            $trendColor = 'text-green-500'; 
            $trendIcon = 'fa-arrow-down';
            $energySavings = abs($kwhDifference);
            $trendText = 'Less (Error in data structure or meter reset)';
        } elseif ($kwhDifference > 0) {
            // Increase in reading (normal meter progression)
            // To be meaningful, let's assume we fetched 3 readings for a proper month-to-month consumption comparison for the card, 
            // but since we only fetched 2, we display the change from the last total reading.
            $trendColor = 'text-red-500'; 
            $trendIcon = 'fa-arrow-up';
            $energySavings = abs($kwhDifference);
            $trendText = 'Increase in total reading';
        } else {
            $trendText = 'No change in total reading';
        }
    } else {
        $energySavings = 0;
        $trendText = 'N/A';
    }



    // --- START: Dynamic Data Fetch for CHART (Last 6 Months of Consumption) ---

    // Fetch up to 7 readings: needed to calculate the consumption for the last 6 months (7th reading is the starting point)
    // --- START: Dynamic Data Fetch for CHART ---
    $stmt_chart = $conn->prepare("SELECT reading_date, meter_reading FROM user_electricity_readings WHERE user_id = ? AND is_archived = 0 ORDER BY reading_date DESC LIMIT 7"); 
    $stmt_chart->bind_param("i", $user_id);
    $stmt_chart->execute();
    $raw_chart_readings = $stmt_chart->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt_chart->close();

    $raw_chart_readings = array_reverse($raw_chart_readings); 

    $chartLabels = [];
    $chartKwhData = [];
    $trendSummary = "Kulang sa data para makita ang trend."; 
    $consumptionDiff = 0; // Initialize for the stat card

    if (count($raw_chart_readings) >= 2) {
        for ($i = 1; $i < count($raw_chart_readings); $i++) {
            $consumption = $raw_chart_readings[$i]['meter_reading'] - $raw_chart_readings[$i-1]['meter_reading'];
            $chartLabels[] = date('M Y', strtotime($raw_chart_readings[$i]['reading_date']));
            $chartKwhData[] = round($consumption, 2);
        }

        if (count($chartKwhData) >= 2) {
            $latestMonthUsage = end($chartKwhData); 
            $prevMonthUsage = $chartKwhData[count($chartKwhData) - 2]; 
            $consumptionDiff = $latestMonthUsage - $prevMonthUsage;

            // Generate Summary Text for the Chart Area
            if ($consumptionDiff > 0) {
                $trendSummary = "Ayon sa huling reading, tumaas ng " . number_format($consumptionDiff, 2) . " kWh ang konsumo mo kumpara sa nakaraang buwan.";
            } elseif ($consumptionDiff < 0) {
                $trendSummary = "Magaling! Bumaba ng " . number_format(abs($consumptionDiff), 2) . " kWh ang konsumo mo kumpara sa nakaraang buwan.";
            } else {
                $trendSummary = "Pareho lang ang konsumo mo kumpara sa nakaraang buwan. Panatilihin ang matalinong paggamit ng kuryente!";
            }
        }
    }
    $jsonChartLabels = json_encode($chartLabels);
    $jsonChartKwhData = json_encode($chartKwhData);
    // --- END: Dynamic Data Fetch for CHART ---


    // --- START: Dynamic Data Fetch for LGU News (UPDATED) ---
    // --- START: Dynamic Data Fetch for Seminars (LGU News) ---
    $newsItems = [];
    // We fetch the 3 most recent non-archived seminars
    $stmt_news = $conn->prepare("SELECT seminar_title, seminar_date, location, seminar_image_url 
                                FROM seminars 
                                WHERE is_archived = 0
                                ORDER BY seminar_date DESC, seminar_id DESC 
                                LIMIT 3");

    $stmt_news->execute();
    $result_news = $stmt_news->get_result();

    while ($row = $result_news->fetch_assoc()) {
        $newsItems[] = [
            'title' => $row['seminar_title'], 
            // Formatting the date to be more readable
            'date'  => date('M d, Y', strtotime($row['seminar_date'])), 
            'location' => $row['location'],
            'image' => $row['seminar_image_url'], 
            // Redirect to the seminars view page
            'url'   => 'resident-view-seminars.php', 
        ];
    }
    $stmt_news->close();
    // --- END: Dynamic Data Fetch for Seminars ---
    // --- END: Dynamic Data Fetch for LGU News ---


    // Close the database connection
    if (isset($conn)) $conn->close();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Resident Overview</title> 
            <link rel="icon" type="image/jpeg" href="logo.jpg"> 

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <script src="https://cdn.tailwindcss.com"></script>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
        <script>
            tailwind.config = {
                theme: {
                    extend: {
                        colors: {
                            'emerald': {
                                '50': '#f0fdf4', '100': '#dcfce7', '200': '#bbf7d0', '500': '#10b981', '600': '#059669', '950': '#022c22'
                            },
                            'lgu-headline': '#00473e', // Dark Green
                        }
                    }
                }
            }
        </script>
        <style>
            body {
                font-family: 'Inter', sans-serif;
                @apply bg-gray-100 text-gray-900; 
            }
            .custom-scrollbar::-webkit-scrollbar { width: 4px; }
            .custom-scrollbar::-webkit-scrollbar-thumb { background: #059669; border-radius: 4px; }
        </style>
    </head>
    <body class="bg-gray-100 font-sans">
        
        <div class="lg:flex">

        <header class="lg:hidden fixed top-0 left-0 right-0 bg-[#003d35] backdrop-blur-md z-[45] border-b border-gray-100">
                <div class="flex items-center px-5 py-4">
                    <button id="sidebar-toggle-fancy" class="relative w-11 h-11 flex items-center justify-center rounded-xl bg-gray-50 text-lgu-headline hover:bg-lgu-accent hover:text-white transition-all duration-300 shadow-sm border border-gray-100 mr-4">
                        <i class="fa-solid fa-bars-staggered text-xl"></i>
                    </button>

                    <div class="space-y-1"> 
                        <h1 class="text-sm font-bold text-white tracking-tight">
                            Resident<span class="text-lgu-accent">Dashboard</span>
                        </h1>
                        <p class="text-gray-300 text-s">
                            Hello, <span class="font-bold text-white"><?php echo htmlspecialchars($user_first_name); ?></span>!
                        </p>
                    </div>
                        <div class="flex items-center gap-2 sm:gap-3">
                        <a href="admin-notification.php" class="relative p-2 sm:p-2.5 bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl hover:bg-black/40 transition-all group shadow-glow">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 sm:h-6 sm:w-6 text-lgu-accent group-hover:scale-110 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                            <span class="absolute top-1.5 right-1.5 sm:top-2 sm:right-2.5 flex h-2 w-2">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2 w-2 bg-red-500"></span>
                            </span>
                        </a>

                        <div class="bg-black/20 backdrop-blur-sm border border-white/10 rounded-xl px-3 py-1.5 sm:px-6 sm:py-2.5 min-w-[140px] sm:min-w-[190px] text-center shadow-glow">
                            <div id="current-date-mobile" class="text-[8px] sm:text-[10px] font-medium text-gray-300 uppercase tracking-widest leading-tight"></div>
                            <div id="current-time-mobile" class="text-base sm:text-xl font-bold text-lgu-accent tracking-tighter"></div>
                        </div>
                    </div>
                </div>
            </header>

            <?php 
                include('resident-sidebar.php'); 
            ?>

            <main class="flex-grow p-4 md:p-8 lg:ml-72 w-full pt-14 lg:pt-4"> 
                
                <section class="hidden md:block mb-6 pt-4 lg:mt-0">
                <div class="bg-[#003d35] rounded-2xl p-5 text-white shadow-lg relative overflow-hidden">
                    
                    <div class="absolute top-0 right-0 -mt-6 -mr-6 w-32 h-32 bg-[#faae2b] rounded-full opacity-10"></div>
                    
                    <div class="relative z-10 flex flex-col md:flex-row justify-between items-center gap-4">
                        <div>
                            <span class="bg-[#faae2b]/20 text-[#faae2b] border border-[#faae2b]/30 px-3 py-0.5 rounded-full text-[10px] font-bold tracking-widest uppercase">
                                Resident Panel
                            </span>
                            <h2 class="text-2xl font-bold mt-2 tracking-tight text-white">
                                Resident <span class="text-[#faae2b]">Dashboard</span>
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

                <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8 pt-12 sm:pt-0">
                    
                    <div class="bg-white rounded-xl shadow-sm p-5 border border-emerald-900">
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="text-sm font-medium text-gray-500 uppercase tracking-wider">Total Meter Reading</h3>
                            <i class="fa-solid fa-charging-station text-xl text-emerald-500"></i>
                        </div>
                        <div class="flex items-end justify-between">
                            <span class="text-3xl font-bold text-gray-900"><?php echo number_format($latestReadingKWH ?: 0, 2); ?></span>
                            <span class="text-base text-gray-500">kWh</span>
                        </div>
                        <p class="text-xs mt-2">
                            <span class="font-semibold text-gray-500">
                                Reading Date: <?php echo $latestReadingDate; ?>
                            </span> 
                        </p>
                    </div>

                    <div class="bg-white rounded-xl shadow-sm p-5 border border-emerald-900">
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="text-sm font-medium text-gray-500 uppercase tracking-wider">Latest Bill</h3>
                            <i class="fa-solid fa-money-bill-wave text-xl text-red-500"></i>
                        </div>
                        <span class="text-3xl font-bold text-gray-900">₱<?php echo number_format($latestBillAmount, 2); ?></span>
                        <p class="text-xs mt-2">
                            <span class="font-semibold text-emerald-600">
                                <?php echo $dueDate; ?>
                            </span> is the due date
                        </p>
                    </div>

                    
                        <div class="bg-white rounded-xl shadow-sm p-5 border border-emerald-900">
                            <div class="flex items-center justify-between mb-3">
                                <h3 class="text-sm font-medium text-gray-500 uppercase tracking-wider">Consumption Trend</h3>
                                <i class="fa-solid fa-lightbulb text-xl text-yellow-500"></i>
                            </div>
                            <div class="flex items-end justify-between">
                                <?php 
                                    $diffColor = 'text-gray-500';
                                    $diffIcon = 'fa-minus';
                                    $statusText = 'No Change';

                                    if ($consumptionDiff > 0) {
                                        $diffColor = 'text-red-500';
                                        $diffIcon = 'fa-arrow-up';
                                        $statusText = 'Higher';
                                    } elseif ($consumptionDiff < 0) {
                                        $diffColor = 'text-green-500';
                                        $diffIcon = 'fa-arrow-down';
                                        $statusText = 'Lower';
                                    }
                                ?>
                                <span class="text-3xl font-bold <?php echo $diffColor; ?>">
                                    <?php echo number_format(abs($consumptionDiff), 2); ?>
                                </span>
                                <span class="text-base text-gray-500">kWh</span>
                            </div>
                            <p class="text-xs mt-2">
                                <span class="font-semibold <?php echo $diffColor; ?>">
                                    <i class="fa-solid <?php echo $diffIcon; ?> mr-1"></i> 
                                    <?php echo $statusText; ?> than last month's usage
                                </span>
                            </p>
                        </div>

                    <div class="bg-white rounded-xl shadow-sm p-5 border border-emerald-900">
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="text-sm font-medium text-gray-500 uppercase tracking-wider">Billing Trend</h3>
                            <i class="fa-solid fa-money-bill-wave text-xl text-blue-500"></i>
                        </div>
                        <div class="flex items-end justify-between">
                            <span class="text-3xl font-bold <?php echo $billColor; ?>">
                                ₱<?php echo number_format(abs($billDiff), 2); ?>
                            </span>
                            <span class="text-base text-gray-500">PHP</span>
                        </div>
                        <p class="text-xs mt-2">
                            <span class="font-semibold <?php echo $billColor; ?>">
                                <i class="fa-solid <?php echo $billIcon; ?> mr-1"></i> 
                                <?php echo $billStatus; ?> than last month
                            </span>
                        </p>
                    </div>
                </section>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    
                    <div class="lg:col-span-1 space-y-6 order-1 lg:order-none">

                        <div class="bg-white rounded-xl shadow-sm p-4 border border-emerald-900">
                            <h3 class="text-base font-bold text-gray-800 mb-3 border-b pb-2">Quick Actions</h3>
                            <div class="grid grid-cols-3 gap-3 text-center">
                                <?php 
                                $quick_actions = [
                                    ['url' => 'resident-electricity-dashboard.php', 'icon' => 'fa-receipt', 'text' => 'View Bill', 'color' => 'emerald'],
                                    ['url' => 'resident-participation.php', 'icon' => 'fa-trophy', 'text' => 'Challenge', 'color' => 'yellow'],
                                    ['url' => 'resident-view-seminars.php', 'icon' => 'fa-graduation-cap', 'text' => 'Seminars', 'color' => 'blue'],
                                ];

                                foreach ($quick_actions as $action) :
                                ?>
                                    <a href="<?php echo $action['url']; ?>" class="group p-2 bg-gray-50 rounded-lg hover:bg-<?php echo $action['color']; ?>-100 transition duration-200">
                                        <i class="fa-solid <?php echo $action['icon']; ?> text-xl text-<?php echo $action['color']; ?>-600 mb-1"></i>
                                        <p class="text-xs font-medium text-gray-700 mt-1"><?php echo $action['text']; ?></p>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>

    <div class="bg-white rounded-xl shadow-sm p-4 border border-emerald-900">
        <h3 class="text-base font-bold text-gray-800 mb-3 border-b pb-2">Latest LGU Events</h3>
        <div class="space-y-3 custom-scrollbar overflow-y-auto" style="max-height: 250px;">
            
            <?php if (empty($newsItems)): ?>
                <p class="text-xs text-gray-500 text-center py-4">No upcoming events found.</p>
            <?php else: ?>
                <?php foreach ($newsItems as $news) : ?>
                <a href="<?php echo htmlspecialchars($news['url']); ?>" class="flex items-start border border-emerald-100 rounded-lg overflow-hidden hover:shadow-sm transition duration-200">
                    <div class="flex-shrink-0 w-1/3 h-16 bg-gray-100 overflow-hidden">
                        <img src="<?php echo htmlspecialchars($news['image']); ?>" alt="Event Image" class="w-full h-full object-cover" onerror="this.onerror=null;this.src='https://placehold.co/100x64/E5E7EB/4B5563?text=EVENT';">
                    </div>
                    <div class="p-2 w-2/3">
                        <p class="font-medium text-xs text-gray-800 leading-tight mb-1 line-clamp-2"><?php echo htmlspecialchars($news['title']); ?></p>
                        <p class="text-[10px] text-gray-500 mb-1"><i class="fa-regular fa-calendar-alt mr-1"></i> <?php echo $news['date']; ?></p>
                        <p class="text-[10px] text-emerald-600 truncate"><i class="fa-solid fa-location-dot mr-1"></i> <?php echo htmlspecialchars($news['location']); ?></p>
                    </div>
                </a>
                <?php endforeach; ?>
            <?php endif; ?>

        </div>
        <div class="mt-4 text-right">
            <a href="resident-view-seminars.php" class="text-xs text-emerald-600 font-medium hover:underline">
                View All Events <i class="fa-solid fa-arrow-right ml-1"></i>
            </a>
        </div>
    </div>
                    </div>
                    
                    <div class="lg:col-span-2 bg-white rounded-xl shadow-sm p-4 border border-emerald-900 order-2 lg:order-none">
                        <h3 class="text-lg font-bold text-gray-800 mb-3">Electricity Consumption Trend</h3>
                        
                        <p class="mb-4 text-gray-700 text-sm p-3 bg-emerald-50 border border-emerald-200 rounded-lg">
                            <i class="fa-solid fa-chart-line text-emerald-600 mr-2"></i> 
                            Summary: <?php echo $trendSummary; ?>
                        </p>
                        
                        <?php if (count($chartKwhData) > 0) : ?>
                            <div class="relative h-72">
                                <canvas id="dashboardConsumptionChart"></canvas>
                            </div>
                        <?php else : ?>
                            <div class="text-center p-12 bg-gray-50 rounded-lg border border-dashed border-gray-300">
                                <i class="fa-solid fa-cloud-bolt text-4xl text-gray-400 mb-3"></i>
                                <p class="text-lg font-medium text-gray-600">No Data.</p>
                                <p class="text-sm text-gray-500 mt-1">Please ensure you have at least two recorded meter readings to view the trend.</p>
                            </div>
                        <?php endif; ?>
                    </div>

                </div>
            </main>
        </div>
        
        <button class="fab-btn" id="toggleChatbotBtn" title="Open Chatbot">
            <i class="fa-solid fa-robot text-2xl"></i>
        </button>

        <?php include('ai.php'); ?>
        
        <script>

            function updateClock() {
    const now = new Date();
    
    // Options para sa format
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

    // Desktop View IDs (Yung nasa loob ng md:block section)
    const dTime = document.getElementById('current-time');
    const dDate = document.getElementById('current-date');
    if (dTime) dTime.textContent = timeString;
    if (dDate) dDate.textContent = dateString;

    // Mobile View IDs (Yung nasa fixed header mo)
    const mTime = document.getElementById('current-time-mobile');
    const mDate = document.getElementById('current-date-mobile');
    if (mTime) mTime.textContent = timeString;
    if (mDate) mDate.textContent = dateString;
}

// Patakbuhin ang orasan tuwing 1 segundo
setInterval(updateClock, 1000);
updateClock();

            document.addEventListener('DOMContentLoaded', () => {
                
                // --- 1. CHART.JS INITIALIZATION ---
                const ctx = document.getElementById('dashboardConsumptionChart');
                
                if (ctx) {
                    // PHP Data is injected here by the server
                    const labels = <?php echo $jsonChartLabels; ?>;
                    const kwhData = <?php echo $jsonChartKwhData; ?>;

                    new Chart(ctx, {
                        type: 'line', 
                        data: {
                            labels: labels,
                            datasets: [
                                {
                                    label: 'Monthly KWH (Konsumo)',
                                    data: kwhData,
                                    backgroundColor: 'rgba(16, 185, 129, 0.7)', // Emerald-500
                                    borderColor: 'rgba(5, 150, 105, 1)',
                                    borderWidth: 3,
                                    fill: true,
                                    tension: 0.3,
                                    pointBackgroundColor: 'rgba(5, 150, 105, 1)',
                                    pointBorderColor: '#fff',
                                    pointHoverRadius: 6,
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            interaction: {
                                mode: 'index',
                                intersect: false,
                            },
                            plugins: {
                                legend: {
                                    display: true,
                                    position: 'top',
                                    labels: {
                                        font: {
                                            size: 14
                                        }
                                    }
                                },
                                tooltip: {
                                    callbacks: {
                                        title: function(context) {
                                            return context[0].label;
                                        },
                                        label: function(context) {
                                            // Simple label format: 150.00 kWh
                                            let label = context.dataset.label || '';
                                            if (context.parsed.y !== null) {
                                                label = 'Konsumo: ' + context.parsed.y.toFixed(2) + ' kWh';
                                            }
                                            return label;
                                        }
                                    }
                                }
                            },
                            scales: {
                                y: {
                                    title: {
                                        display: true,
                                        text: 'Konsumo (kWh)',
                                        font: { weight: 'bold' }
                                    },
                                    beginAtZero: true
                                },
                                x: {
                                    title: {
                                        display: true,
                                        text: 'Buwan (Month)',
                                        font: { weight: 'bold' }
                                    }
                                }
                            }
                        }
                    });
                }  
            });          
        </script>
    </body>
    </html>