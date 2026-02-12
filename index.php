<?php
// Include the database connection file
// This assumes db.php is in the same directory and contains the $conn variable.
require_once 'db.php';

// --- INITIALIZE VARIABLES WITH FALLBACKS ---
$total_approved_users = '0';
$dynamic_bill_output_text = '₱0 Change<br>0 KWH Change';
$bill_status_class = 'text-white';
$total_seminars = '0';

// Check if the connection is successful before querying
if ($conn && $conn->connect_error === null) {
    try {
        // --- 1. Total Approved Users (status = 'approved') ---
        $sql_users = "SELECT COUNT(user_id) AS total_users FROM users WHERE status = 'approved'";
        $result_users = $conn->query($sql_users);
        if ($result_users && $result_users->num_rows > 0) {
            $user_data = $result_users->fetch_assoc();
            // Use number_format for a cleaner display (e.g., 1,500)
            $total_approved_users = number_format($user_data['total_users']);
        }

        // --- 3. Total Conducted Seminars ---
        $sql_seminars = "SELECT COUNT(seminar_id) AS total_seminars FROM seminars";
        $result_seminars = $conn->query($sql_seminars);
        if ($result_seminars && $result_seminars->num_rows > 0) {
            $seminar_data = $result_seminars->fetch_assoc();
            $total_seminars = number_format($seminar_data['total_seminars']);
        }
        
        // --- NEW: FETCH ACTIVE NEWS ONLY ---
        $sql_news = "SELECT title, created_at AS date_and_venue, content AS description, link_url AS official_source_url, media_path AS image_url 
             FROM campaigns 
             WHERE status = 'active' AND type = 'news' 
             ORDER BY id DESC";
$result_news = $conn->query($sql_news);
$active_news = [];
if ($result_news && $result_news->num_rows > 0) {
    while ($row = $result_news->fetch_assoc()) {
        // Optional: Format the date for a cleaner look
        $row['date_and_venue'] = date('F j, Y', strtotime($row['date_and_venue']));
        $active_news[] = $row;
    }
}
        // --- 2. Month-over-Month Bill & KWH Comparison Logic ---
        
        // LOGIC: Define Current (CP) and Previous (PP) Periods based on the server's current date.
        $current_period_start = date('Y-m-01'); 
        $current_period_end = date('Y-m-t');   
        
        $previous_month_timestamp = strtotime('last month');
        $previous_period_start = date('Y-m-01', $previous_month_timestamp); 
        $previous_period_end = date('Y-m-t', $previous_month_timestamp);   

        
        // Query for Current Month (using 'meter_reading')
        $sql_current = "SELECT SUM(bill_amount) AS total_bill, SUM(meter_reading) AS total_kwh
                            FROM user_electricity_readings
                            WHERE reading_date BETWEEN '{$current_period_start}' AND '{$current_period_end}'";
        $result_current = $conn->query($sql_current);
        $current_data = ($result_current && $result_current->num_rows > 0) ? $result_current->fetch_assoc() : ['total_bill' => 0.0, 'total_kwh' => 0.0];
        $current_bill = (float) ($current_data['total_bill'] ?? 0);
        $current_kwh = (float) ($current_data['total_kwh'] ?? 0);

        // Query for Previous Month
        $sql_previous = "SELECT SUM(bill_amount) AS total_bill, SUM(meter_reading) AS total_kwh
                              FROM user_electricity_readings
                              WHERE reading_date BETWEEN '{$previous_period_start}' AND '{$previous_period_end}'";
        $result_previous = $conn->query($sql_previous);
        $previous_data = ($result_previous && $result_previous->num_rows > 0) ? $result_previous->fetch_assoc() : ['total_bill' => 0.0, 'total_kwh' => 0.0];
        $previous_bill = (float) ($previous_data['total_bill'] ?? 0);
        $previous_kwh = (float) ($previous_data['total_kwh'] ?? 0);

        // Calculate differences
        $bill_change = $current_bill - $previous_bill;
        $kwh_change = $current_kwh - $previous_kwh;

        // --- ARROW AND COLOR LOGIC ---
        
        // BILL LOGIC (Negative change is Good/Darker Green for visual comfort, Positive change is Bad/Red)
        if ($bill_change < 0) {
            $bill_arrow_icon = "<i class='fa-solid fa-arrow-down'></i>"; // Savings!
            $bill_text_color = "text-emerald-400"; 
        } elseif ($bill_change > 0) {
            $bill_arrow_icon = "<i class='fa-solid fa-arrow-up'></i>"; // Increase
            $bill_text_color = "text-red-400";
        } else {
            $bill_arrow_icon = ""; // No change
            $bill_text_color = "text-white";
        }
        
        // KWH LOGIC (Negative change is Good/Darker Green for visual comfort, Positive change is Bad/Red)
        if ($kwh_change < 0) {
            $kwh_arrow_icon = "<i class='fa-solid fa-arrow-down'></i>"; // Savings!
            $kwh_text_color = "text-emerald-400"; 
        } elseif ($kwh_change > 0) {
            $kwh_arrow_icon = "<i class='fa-solid fa-arrow-up'></i>"; // Increase
            $kwh_text_color = "text-red-400";
        } else {
            $kwh_arrow_icon = ""; // No change
            $kwh_text_color = "text-white";
        }

        // Format output string
        $bill_change_formatted = number_format(abs($bill_change), 0);
        $kwh_change_formatted = number_format(abs($kwh_change), 0);
        
        // Construct the final HTML output
        $dynamic_bill_output_text = "
            <span class='{$bill_text_color}'>
                ₱{$bill_change_formatted} {$bill_arrow_icon}
            </span>
            <br>
            <span class='{$kwh_text_color}'>
                {$kwh_change_formatted} KWH {$kwh_arrow_icon}
            </span>";
        
    } catch (Exception $e) {
        // Database Error
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Energy Efficiency & Conservation Management</title>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png" href="logo.jpg" />
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Plus Jakarta Sans', 'sans-serif'],
                    },
                    colors: {
                        'emerald': {
                            '50': '#ecfdf5', '100': '#d1fae5', '200': '#a7f3d0', '300': '#6ee7b7', '400': '#34d399', 
                            '500': '#10b981', '600': '#059669', '700': '#047857', '800': '#065f46', '900': '#064e3b', '950': '#022c22'
                        },
                    },
                }
            }
        }
    </script>
    
    <style>
        body { @apply bg-slate-50 text-slate-900 overflow-x-hidden; }
        
        .glass-header {
            background: rgba(2, 44, 34, 0.85);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .hero-gradient {
            background: linear-gradient(135deg, rgba(2, 44, 34, 0.9) 0%, rgba(6, 78, 59, 0.8) 100%);
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .stat-card:hover {
            background: rgba(255, 255, 255, 0.1);
            transform: translateY(-5px);
            border-color: #fbbf24;
        }

        .service-card {
            @apply bg-white p-8 rounded-3xl shadow-sm border border-slate-100 transition-all duration-500;
        }

        .service-card:hover {
            @apply shadow-2xl -translate-y-2 border-emerald-200;
        }

        .scroll-reveal {
            opacity: 0;
            transform: translateY(20px);
            transition: all 0.7s ease-out;
        }

        .scroll-reveal.active {
            opacity: 1;
            transform: translateY(0);
        }

        .tab-active {
            @apply bg-emerald-700 text-white shadow-lg ring-2 ring-emerald-500 ring-offset-2;
        }
        
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: #f8fafc; }
        ::-webkit-scrollbar-thumb { background: #10b981; border-radius: 5px; }

        /* Square Sidebar Tabs sa Pinaka-Left */
        .social-sidebar-left {
            position: fixed;
            left: 0; /* Nakadikit sa gilid */
            top: 50%;
            transform: translateY(-50%);
            display: flex;
            flex-direction: column;
            z-index: 100;
        }

        .sidebar-tab {
            width: 45px;
            height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 20px;
            transition: all 0.3s ease;
            border-radius: 0 8px 8px 0; /* Rounded lang sa kanto sa kanan */
            margin-bottom: 2px;
        }

        .sidebar-tab:hover {
            width: 55px; /* Hahaba nang kaunti pag hinerover */
            padding-left: 10px;
        }

        .tab-fb { background: #1877F2; }
        .tab-ig { background: linear-gradient(45deg, #f09433 0%,#e6683c 25%,#dc2743 50%,#cc2366 75%,#bc1888 100%); }
    </style>
</head>
<body class="antialiased">

<header class="fixed top-0 left-0 right-0 z-50 glass-header transition-all duration-500">
    <nav class="container mx-auto px-6 py-4 flex items-center justify-between">
        <a href="#home" class="flex items-center space-x-3 text-white group">
            <div class="relative">
                <img src="logo.jpg" alt="Logo" class="w-12 h-12 rounded-full ring-2 ring-emerald-500 transition-transform duration-300 group-hover:scale-110" />
            </div>
            <div class="flex flex-col">
                <span class="text-lg font-extrabold tracking-tight leading-none">Community Action for Conservation</span>
                <span class="text-[10px] uppercase tracking-[0.2em] text-emerald-400 font-bold">Energy Efficiency & Conservation Management</span>
            </div>
        </a>

        <div class="hidden md:flex space-x-10 items-center">
            <a href="#home" class="text-sm font-semibold text-emerald-50 hover:text-emerald-400 transition-colors uppercase tracking-wider">Home</a>
            <a href="#about" class="text-sm font-semibold text-emerald-50 hover:text-emerald-400 transition-colors uppercase tracking-wider">Services</a>
            <a href="#process" class="text-sm font-semibold text-emerald-50 hover:text-emerald-400 transition-colors uppercase tracking-wider">Process</a>
            <a href="login.php" class="px-6 py-2.5 bg-yellow-400 text-emerald-950 rounded-full font-bold hover:bg-yellow-300 transition-all transform hover:scale-105 shadow-[0_0_20px_rgba(251,191,36,0.3)]">
                Sign Up
            </a>
        </div>

        <button id="mobile-menu-btn" class="md:hidden text-white p-2">
            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
        </button>
    </nav>
    <div id="mobile-menu" class="hidden md:hidden bg-emerald-950 border-t border-emerald-900 py-6 px-6 space-y-4">
        <a href="#home" class="block text-white font-medium">Home</a>
        <a href="#about" class="block text-white font-medium">Services</a>
        <a href="#process" class="block text-white font-medium">Process</a>
        <a href="login.php" class="block w-full text-center py-3 bg-yellow-400 text-emerald-950 rounded-xl font-bold">Sign Up</a>
    </div>
</header>

<main>
    <section id="home" class="relative min-h-screen flex items-center pt-20 overflow-hidden">
        <div class="absolute inset-0 z-0">
            <div class="absolute inset-0 hero-gradient"></div>
            <img src="qc.jpg" class="w-full h-full object-cover" alt="Background">
        </div>

        <div class="container mx-auto px-6 relative z-10">
            <div class="grid lg:grid-cols-2 gap-16 items-center">
                <div class="text-center lg:text-left">
                    <span class="inline-block px-4 py-1.5 mt-2 bg-emerald-500/20 border border-emerald-400/30 rounded-full text-emerald-400 text-xs font-bold uppercase tracking-widest mb-6 scroll-reveal">
                        Barangay Capri Initiative
                    </span>
                    <h1 class="text-5xl lg:text-7xl font-extrabold text-white leading-[1.1] mb-8 scroll-reveal">
                        Empowering <br><span class="text-transparent bg-clip-text bg-gradient-to-r from-yellow-400 to-emerald-400">Sustainable</span> Futures
                    </h1>
                    <p class="text-xl text-emerald-50/80 mb-10 max-w-xl mx-auto lg:mx-0 leading-relaxed scroll-reveal" data-delay="100">
                        Transforming energy consumption patterns through data-driven insights and community-focused conservation strategies.
                    </p>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-12">
                        <div class="stat-card p-6 rounded-2xl scroll-reveal" data-delay="200">
                            <h3 class="text-3xl font-black text-yellow-400 mb-1"><?php echo $total_approved_users; ?></h3>
                            <p class="text-[10px] uppercase font-bold tracking-widest text-white/60">Approved Residents</p>
                        </div>
                        
                        <div class="stat-card p-6 rounded-2xl scroll-reveal border-yellow-400/50" data-delay="300">
                            <h3 class="text-xl font-black text-white leading-tight">
                                <?php echo $dynamic_bill_output_text; ?>
                            </h3>
                            <p class="text-[10px] uppercase font-bold tracking-widest text-white/60 mt-2">MoM Trend Analysis</p>
                        </div>

                        <div class="stat-card p-6 rounded-2xl scroll-reveal" data-delay="400">
                            <h3 class="text-3xl font-black text-yellow-400 mb-1"><?php echo $total_seminars; ?></h3>
                            <p class="text-[10px] uppercase font-bold tracking-widest text-white/60">Seminars Held</p>
                        </div>
                    </div>

                    <a href="#process" class="inline-flex items-center px-10 py-4 mb-4 bg-white text-emerald-950 rounded-full font-extrabold text-lg hover:bg-emerald-50 transition-all transform hover:scale-105 shadow-2xl group">
                        Save Energy Today!
                        <i class="fa-solid fa-arrow-right ml-3 transition-transform group-hover:translate-x-2"></i>
                    </a>
                </div>

                <div class="hidden lg:block scroll-reveal" data-delay="500">
                    <div class="relative p-4 bg-white/5 rounded-[2.5rem] border border-white/10 backdrop-blur-sm shadow-2xl">
                        <div class="relative overflow-hidden rounded-[2rem] shadow-inner bg-black aspect-video">
                            <video class="w-full h-full object-cover opacity-80" autoplay muted loop playsinline poster="qc.jpg">
                                <source src="energysaving.mp4" type="video/mp4">
                            </video>
                            <div class="absolute inset-0 bg-gradient-to-t from-emerald-950/80 via-transparent to-transparent"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="about" class="py-24 bg-white">
        <div class="container mx-auto px-6">
            <div class="text-center max-w-3xl mx-auto mb-20">
                <h2 class="text-4xl lg:text-5xl font-black text-slate-900 mb-6 scroll-reveal">Available Services</h2>
                <p class="text-slate-500 text-lg scroll-reveal" data-delay="100">Smart ways to save energy and lower your bills, right here in our neighborhood.</p>
            </div>
            
            <div class="grid md:grid-cols-3 lg:grid-cols-5 gap-6">
                <div class="service-card scroll-reveal" data-delay="0">
                    <div class="w-14 h-14 bg-emerald-100 text-emerald-600 rounded-2xl flex items-center justify-center mb-6 text-2xl">
                        <i class="fa-solid fa-chart-area"></i>
                    </div>
                    <h3 class="text-lg font-bold text-slate-900 mb-3">Usage Monitoring</h3>
                    <p class="text-slate-500 text-sm leading-relaxed">See your power use as it happens so you can stop wasting money.</p>
                </div>

                <div class="service-card scroll-reveal" data-delay="100">
                    <div class="w-14 h-14 bg-yellow-100 text-yellow-600 rounded-2xl flex items-center justify-center mb-6 text-2xl">
                        <i class="fa-solid fa-clipboard-list"></i>
                    </div>
                    <h3 class="text-lg font-bold text-slate-900 mb-3">Housing Census</h3>
                    <p class="text-slate-500 text-sm leading-relaxed">Find out which appliances are costing you the most money and how to stop it.</p>
                </div>

                <div class="service-card scroll-reveal" data-delay="200">
                    <div class="w-14 h-14 bg-blue-100 text-blue-600 rounded-2xl flex items-center justify-center mb-6 text-2xl">
                        <i class="fa-solid fa-chalkboard-user"></i>
                    </div>
                    <h3 class="text-lg font-bold text-slate-900 mb-3">Energy Seminars</h3>
                    <p class="text-slate-500 text-sm leading-relaxed">Simple tips to help you save energy without changing your whole life.</p>
                </div>

                <div class="service-card scroll-reveal" data-delay="300">
                    <div class="w-14 h-14 bg-purple-100 text-purple-600 rounded-2xl flex items-center justify-center mb-6 text-2xl">
                        <i class="fa-solid fa-newspaper"></i>
                    </div>
                    <h3 class="text-lg font-bold text-slate-900 mb-3">Alerts & News</h3>
                    <p class="text-slate-500 text-sm leading-relaxed">Get quick alerts about power outages, bills, and local utility news.</p>
                </div>

                <div class="service-card scroll-reveal" data-delay="400">
                    <div class="w-14 h-14 bg-rose-100 text-rose-600 rounded-2xl flex items-center justify-center mb-6 text-2xl">
                        <i class="fa-solid fa-robot"></i>
                    </div>
                    <h3 class="text-lg font-bold text-slate-900 mb-3">AI Support</h3>
                    <p class="text-slate-500 text-sm leading-relaxed">A 24/7 smart helper to answer your questions about bills or saving energy.</p>
                </div>
            </div>
        </div>
    </section>

    <section id="process" class="py-24 relative overflow-hidden bg-slate-900">
        <div class="absolute inset-0 opacity-20">
            <img src="bg1.jpg" class="w-full h-full object-cover" alt="bg">
            <div class="absolute inset-0 bg-emerald-950"></div>
        </div>

        <div class="container mx-auto px-6 relative z-10 text-center">
    <h2 class="text-4xl font-black text-white mb-6 scroll-reveal">Our 3-Step Plan to Save</h2>
    <p class="text-emerald-100/60 max-w-2xl mx-auto mb-16 text-lg scroll-reveal" data-delay="100">
        We turn simple energy-saving tips into a smart system that helps our whole neighborhood lower their bills.
    </p>

    <div class="grid md:grid-cols-3 gap-8">
        <div class="bg-white/5 backdrop-blur-md p-10 rounded-[2rem] border border-white/10 text-center group scroll-reveal" data-delay="200">
            <div class="w-16 h-16 bg-yellow-400 text-emerald-950 rounded-2xl flex items-center justify-center mx-auto mb-8 text-2xl font-bold shadow-xl">1</div>
            <h3 class="text-xl font-bold text-white mb-4">Home Energy Check</h3>
            <p class="text-slate-400 leading-relaxed">We list your appliances to see exactly how much power—and money—each one is using.</p>
        </div>

        <div class="bg-white/5 backdrop-blur-md p-10 rounded-[2rem] border border-white/10 text-center group scroll-reveal" data-delay="300">
            <div class="w-16 h-16 bg-emerald-500 text-white rounded-2xl flex items-center justify-center mx-auto mb-8 text-2xl font-bold shadow-xl">2</div>
            <h3 class="text-xl font-bold text-white mb-4">Easy Habits & Alerts</h3>
            <p class="text-slate-400 leading-relaxed">We share simple ways to save and send you quick alerts about power outages or bill changes.</p>
        </div>

        <div class="bg-white/5 backdrop-blur-md p-10 rounded-[2rem] border border-white/10 text-center group scroll-reveal" data-delay="400">
            <div class="w-16 h-16 bg-white text-emerald-950 rounded-2xl flex items-center justify-center mx-auto mb-8 text-2xl font-bold shadow-xl">3</div>
            <h3 class="text-xl font-bold text-white mb-4">See Your Savings</h3>
            <p class="text-slate-400 leading-relaxed">We track how much money you've saved and how much greener our community is becoming.</p>
        </div>
    </div>
</div>
    </section>

  

    <section id="news" class="py-24 bg-slate-50 border-y border-slate-200">
        <div class="container mx-auto px-6">
            <div class="flex flex-col md:flex-row md:items-end justify-between mb-12 gap-6">
                <div class="max-w-2xl">
                    <h2 class="text-4xl font-black text-slate-900 mb-4 scroll-reveal">Community News & Events</h2>
                    <p class="text-slate-500 text-lg scroll-reveal" data-delay="100">Stay updated with energy advisories and community programs in Barangay Capri.</p>
                </div>
                <a href="https://www.facebook.com/profile.php?id=61586008665241" target="_blank" class="text-emerald-600 font-bold hover:text-emerald-700 transition-colors inline-flex items-center scroll-reveal">
                    View more on Facebook <i class="fa-solid fa-chevron-right ml-2 text-xs"></i>
                </a>
            </div>

            <?php if (!empty($active_news)): ?>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
        <?php foreach ($active_news as $news): ?>
            <div class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden hover:shadow-xl transition-all duration-500 group scroll-reveal">
                <div class="relative h-56 overflow-hidden">
                    <img src="<?php echo htmlspecialchars($news['image_url'] ?? 'qc.jpg'); ?>" 
                         alt="News Image" 
                         class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110">
                    <div class="absolute top-4 left-4">
                        <span class="px-3 py-1 bg-emerald-600 text-white text-[10px] font-bold uppercase tracking-widest rounded-full shadow-lg">
                            Latest Update
                        </span>
                    </div>
                </div>
                <div class="p-8">
                    <div class="flex items-center text-emerald-600 text-xs font-bold uppercase tracking-widest mb-3">
                        <i class="fa-solid fa-calendar-day mr-2"></i>
                        <?php echo htmlspecialchars($news['date_and_venue']); ?>
                    </div>
                    <h3 class="text-xl font-extrabold text-slate-900 mb-4 line-clamp-2 leading-tight group-hover:text-emerald-600 transition-colors">
                        <?php echo htmlspecialchars($news['title']); ?>
                    </h3>
                    <p class="text-slate-500 text-sm leading-relaxed mb-6 line-clamp-3">
                        <?php echo htmlspecialchars($news['description']); ?>
                    </p>
                    <?php if (!empty($news['official_source_url'])): ?>
                        <a href="<?php echo htmlspecialchars($news['official_source_url']); ?>" target="_blank" class="inline-flex items-center text-slate-900 font-bold text-sm hover:text-emerald-600 transition-colors">
                            Read More <i class="fa-solid fa-arrow-up-right-from-square ml-2 text-xs"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
                <div class="text-center py-20 bg-white rounded-[2rem] border-2 border-dashed border-slate-200 scroll-reveal">
                    <p class="text-slate-400 font-medium">No active news announcements at this time.</p>
                </div>
            <?php endif; ?>
        </div>
    </section>

   
</main>

<footer class="bg-emerald-950 pt-20 pb-10 border-t border-slate-200">
    <div class="container mx-auto px-6">
        <div class="grid lg:grid-cols-4 gap-12 mb-16">
            <div class="col-span-1 lg:col-span-1">
                <a href="#" class="flex items-center space-x-3 text-slate-900 mb-6">
                    <img src="logo.jpg" class="w-16 h-16 rounded-full shadow-md" alt="logo">
                    <span class="text-white text-xl leading-tight">LGU 1 Energy Efficiency<br>and Conservation <br>Management</span>
                </a>
                <p class="text-slate-400 text-sm leading-relaxed mb-6">
                    Empowering Barangay Capri residents to achieve a sustainable future through effective energy conservation.
                </p>
                <div class="flex space-x-4">
                    <a href="https://www.facebook.com/profile.php?id=61586008665241" class="w-10 h-10 rounded-full bg-white border border-slate-200 flex items-center justify-center text-emerald-600 hover:bg-emerald-600 hover:text-white hover:border-emerald-600 transition-all shadow-sm">
                        <i class="fa-brands fa-facebook-f"></i>
                    </a>
                    <a href="#" class="w-10 h-10 rounded-full bg-white border border-slate-200 flex items-center justify-center text-emerald-600 hover:bg-emerald-600 hover:text-white hover:border-emerald-600 transition-all shadow-sm">
                        <i class="fa-brands fa-instagram"></i>
                    </a>
                </div>
            </div>

            <div>
                <h4 class="text-white font-bold mb-6 uppercase tracking-widest text-xs">Quick Links</h4>
                <ul class="space-y-4">
                    <li><a href="#home" class="text-slate-400 hover:text-emerald-600 text-sm transition-colors font-medium">Home Dashboard</a></li>
                    <li><a href="#about" class="text-slate-400 hover:text-emerald-600 text-sm transition-colors font-medium">Service Overview</a></li>
                    <li><a href="#process" class="text-slate-400 hover:text-emerald-600 text-sm transition-colors font-medium">Our Process</a></li>
                    <li><a href="login.php" class="text-slate-400 hover:text-emerald-600 text-sm transition-colors font-medium">Citizen Login</a></li>
                </ul>
            </div>

            <div>
                <h4 class="text-white font-bold mb-6 uppercase tracking-widest text-xs">Contact Information</h4>
                <ul class="space-y-4">
                    <li class="flex items-center space-x-3 group">
                        <i class="fa-solid fa-envelope text-emerald-500"></i>
                        <span class="text-slate-400 text-sm group-hover:text-emerald-600 transition-colors">lgu1energyefficiency@gmail.com</span>
                    </li>
                    <li class="flex items-start space-x-3 group">
                        <i class="fa-solid fa-location-dot text-emerald-500 mt-1"></i>
                        <span class="text-slate-400 text-sm group-hover:text-emerald-600 transition-colors">Barangay Capri, Novaliches,<br>Quezon City</span>
                    </li>
                </ul>
            </div>

            <div>
    <h4 class="text-white font-bold mb-6 uppercase tracking-widest text-xs">Legal Transparency</h4>
    <ul class="space-y-4">
        <li><a href="javascript:void(0)" id="terms-link" class="text-slate-400 hover:text-emerald-600 text-sm transition-colors font-medium">Terms of Service</a></li>
        <li><a href="javascript:void(0)" id="privacy-link" class="text-slate-400 hover:text-emerald-600 text-sm transition-colors font-medium">Privacy Policy</a></li>
    </ul>
</div>
        </div>
        
        <div class="text-center">
            <p class="text-slate-400 text-xs font-semibold uppercase tracking-[0.2em]">
                &copy; 2025 - 2026  Community Action for Conservation • EE&CM
            </p>
        </div>
    </div>
</footer>

<div id="termsModal" class="hidden fixed inset-0 bg-slate-950/90 backdrop-blur-sm flex items-center justify-center p-6 z-[100] transition-all duration-300">
    
    <div class="bg-white rounded-[2rem] shadow-2xl max-w-4xl w-full h-[80vh] flex flex-col overflow-hidden transform transition-all duration-300">
        
        <div class="flex justify-between items-center p-10 pb-4">
            <h3 class="text-2xl font-black text-emerald-900 uppercase tracking-tight">Terms of Service</h3>
            <button id="close-terms-modal-btn" class="w-10 h-10 rounded-full bg-slate-100 flex items-center justify-center hover:bg-rose-100 hover:text-rose-600 transition-all">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto px-10 pb-10 custom-scrollbar">
    <div class="text-slate-600 space-y-4 text-sm leading-relaxed">
        <p>
            <strong>1.</strong> The <strong>Energy Efficiency and Conservation Management System</strong> is designed to support the Local Government Unit and community users in monitoring and improving energy usage. By accessing and using the system, users agree to comply with the rules and conditions outlined in this policy.
        </p>

        <p>
            <strong>2.</strong> Users are responsible for providing accurate and truthful information during registration and system use. Any misuse of the system, including unauthorized access, data manipulation, or activities that disrupt system operations, is strictly prohibited. System administrators reserve the right to suspend or terminate accounts that violate these terms.
        </p>

        <p>
            <strong>3.</strong> The system is designed exclusively for legitimate and authorized activities related to energy tracking, documentation, and conservation initiatives. Users are prohibited from using the platform for personal benefit, deceptive practices, or any behavior that may compromise the security or reliability of the system.
        </p>

        <p>
            <strong>4.</strong>The Local Government Unit retains the authority to modify system functions, policies, and access permissions to improve efficiency, enhance security, and ensure compliance with applicable regulations. Continued use of the system signifies agreement with any updated terms and conditions.
        </p>

        <p class="font-bold text-emerald-900 mt-6 pt-6 border-t">
            By using this system, you acknowledge and agree to comply with this policy.
        </p>
    </div>
</div>

    </div>
</div>


<div id="privacyModal" class="hidden fixed inset-0 bg-slate-950/90 backdrop-blur-sm flex items-center justify-center p-6 z-[100] transition-all duration-300">
    
    <div class="bg-white rounded-[2rem] shadow-2xl max-w-4xl w-full h-[80vh] flex flex-col overflow-hidden transform transition-all duration-300">
        
        <div class="flex justify-between items-center p-10 pb-4">
            <h3 class="text-2xl font-black text-emerald-900 uppercase tracking-tight">Privacy Policy</h3>
            <button id="close-privacy-modal-btn" class="w-10 h-10 rounded-full bg-slate-100 flex items-center justify-center hover:bg-rose-100 hover:text-rose-600 transition-all">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto px-10 pb-10 custom-scrollbar">
    <div class="text-slate-600 space-y-4 text-sm leading-relaxed">

        <p>
            <strong>1.</strong> The <strong>Energy Efficiency and Conservation Management System</strong> respects the privacy of all users and is committed to protecting personal and operational data. The system collects only the information necessary for energy monitoring, reporting, and system administration. This may include user details, login credentials, and energy consumption records.
        </p>

        <p>
            <strong>2.</strong> All information gathered by the system is used solely for operational functions, data evaluation, reporting, and the development of programs related to energy efficiency and conservation. The LGU does not engage in the selling, sharing, or improper use of user data, and only authorized staff are permitted to access sensitive records.
        </p>

        <p>
            <strong>3.</strong> Protective measures, including data encryption, role-based permissions, and secure login processes, are in place to safeguard information from unauthorized use, loss, or alteration. Ongoing system maintenance and monitoring are conducted to maintain strong data security.
        </p>

        <p>
            <strong>4.</strong> Users are entitled to view, update, and request changes to their personal details. Any issues or concerns regarding privacy or system protection may be raised with the LGU system administrator for proper handling.
        </p>

        <p class="font-bold text-emerald-900 mt-6 pt-6 border-t border-slate-100">
            By continuing to use this platform, you acknowledge that you have read and understood this Privacy Policy.
        </p>

    </div>
</div>

    </div>
</div>

<div id="privacyConsentModal" class="fixed inset-0 bg-slate-950/95 backdrop-blur-md flex items-center justify-center p-4 z-[200] hidden opacity-0 transition-all duration-500">
    <div class="bg-white rounded-[2.5rem] shadow-2xl w-full max-w-4xl max-h-[90vh] flex flex-col transform transition-all duration-500 scale-95 overflow-hidden">
        <div class="p-8 bg-emerald-50 border-b border-emerald-100">
            <h3 class="text-3xl font-black text-emerald-950 flex items-center">
                <div class="w-12 h-12 rounded-xl bg-emerald-500 text-white flex items-center justify-center mr-4">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>
                Data Privacy Consent
            </h3>
        </div>

        <div class="flex-shrink-0 p-2 bg-slate-50 border-b border-slate-100 px-8 flex space-x-2">
            <button id="english-tab-btn" class="py-2.5 px-6 rounded-xl font-bold text-sm transition-all">English</button>
            <button id="tagalog-tab-btn" class="py-2.5 px-6 rounded-xl font-bold text-sm transition-all">Tagalog</button>
        </div>

        <div class="flex-grow p-10 overflow-y-auto space-y-6 text-slate-600">
            <div id="english-content">
                <h4 class="font-black text-xl mb-4 text-emerald-900 uppercase tracking-tight">Notice of Consent (R.A. 10173)</h4>
                <p class="leading-relaxed">By clicking "I Agree," you signify your consent to the collection and processing of your personal data by LGU 1 Energy Efficiency and Conservation Management System for managing energy consumption within Barangay Capri.</p>
                <div class="grid sm:grid-cols-2 gap-4 mt-8">
                    <div class="p-5 rounded-2xl bg-emerald-50/50 border border-emerald-100">
                        <p class="font-bold text-emerald-800 text-sm mb-2 uppercase tracking-widest">Data Collected</p>
                        <p class="text-sm">Name, Address, Contact Info, and KWH Usage history.</p>
                    </div>
                    <div class="p-5 rounded-2xl bg-emerald-50/50 border border-emerald-100">
                        <p class="font-bold text-emerald-800 text-sm mb-2 uppercase tracking-widest">Security</p>
                        <p class="text-sm">Centralized encryption and strict authorized-only access.</p>
                    </div>
                </div>
            </div>

            <div id="tagalog-content" class="hidden">
                <h4 class="font-black text-xl mb-4 text-emerald-900 uppercase tracking-tight">PAUNAWA NG PAHINTULOT (R.A. 10173)</h4>
                <p class="leading-relaxed">Sa pag-click ng "Sumasang-ayon Ako," nagpapahayag ka ng iyong pahintulot sa pangongolekta at pagproseso ng iyong personal na datos para sa layunin ng pamamahala ng pagkonsumo ng enerhiya sa Barangay Capri.</p>
            </div>
        </div>
        
        <div class="p-8 bg-slate-50 border-t border-slate-100 flex justify-center">
            <button id="accept-privacy-btn" class="w-full sm:w-auto bg-emerald-600 text-white font-black text-lg px-16 py-4 rounded-full hover:bg-emerald-700 transition-all transform hover:scale-105 shadow-xl">
                I Agree (Sumasang-ayon Ako)
            </button>
        </div>
    </div>
</div>

<div class="social-sidebar-left">
    <a href="https://www.facebook.com/profile.php?id=61586008665241" target="_blank" class="sidebar-tab tab-fb" title="Facebook">
        <i class="fa-brands fa-facebook-f"></i>
    </a>
    <a href="#" target="_blank" class="sidebar-tab tab-ig" title="Instagram">
        <i class="fa-brands fa-instagram"></i>
    </a>
</div>

<script>
    // Intersection Observer for Reveal Animations
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                const delay = entry.target.getAttribute('data-delay') || 0;
                setTimeout(() => entry.target.classList.add('active'), delay);
            } else {
                entry.target.classList.remove('active');
            }
        });
    }, { threshold: 0.1 });

    document.querySelectorAll('.scroll-reveal').forEach(el => observer.observe(el));

   // Utility function para sa Modal Logic
    const toggleModal = (modal, show) => {
        const inner = modal.querySelector('div:nth-child(1)');
        if (show) {
            modal.classList.remove('hidden');
            // Force reflow para sa animation
            void modal.offsetWidth; 
            modal.classList.add('opacity-100');
            if(inner) {
                inner.classList.remove('scale-95');
                inner.classList.add('scale-100');
            }
        } else {
            if(inner) {
                inner.classList.remove('scale-100');
                inner.classList.add('scale-95');
            }
            modal.classList.remove('opacity-100');
            setTimeout(() => {
                modal.classList.add('hidden');
            }, 300); // Tugma sa duration-300 transition
        }
    };

    // --- EVENT LISTENERS PARA SA FOOTER LINKS ---
    
    // Terms of Service Link
    document.getElementById('terms-link').addEventListener('click', function(e) {
        e.preventDefault(); // Pipigilan ang default behavior ng href
        toggleModal(document.getElementById('termsModal'), true);
    });

    // Privacy Policy Link
    document.getElementById('privacy-link').addEventListener('click', function(e) {
        e.preventDefault(); // Pipigilan ang default behavior ng href
        toggleModal(document.getElementById('privacyModal'), true);
    });

    // Close Buttons para sa Modals
    document.getElementById('close-terms-modal-btn').onclick = () => toggleModal(document.getElementById('termsModal'), false);
    document.getElementById('close-privacy-modal-btn').onclick = () => toggleModal(document.getElementById('privacyModal'), false);

    // --- CONSENT MODAL AT IBA PANG LOGIC ---
    
    const consentModal = document.getElementById('privacyConsentModal');
    const switchTab = (lang) => {
        const isEng = lang === 'english';
        document.getElementById('english-tab-btn').className = isEng ? 'py-2.5 px-6 rounded-xl font-bold text-sm tab-active' : 'py-2.5 px-6 rounded-xl font-bold text-sm text-slate-500 hover:bg-slate-200';
        document.getElementById('tagalog-tab-btn').className = !isEng ? 'py-2.5 px-6 rounded-xl font-bold text-sm tab-active' : 'py-2.5 px-6 rounded-xl font-bold text-sm text-slate-500 hover:bg-slate-200';
        document.getElementById('english-content').classList.toggle('hidden', !isEng);
        document.getElementById('tagalog-content').classList.toggle('hidden', isEng);
        document.getElementById('accept-privacy-btn').textContent = isEng ? 'I Agree' : 'Sumasang-ayon ako';
    };

    document.getElementById('english-tab-btn').onclick = () => switchTab('english');
    document.getElementById('tagalog-tab-btn').onclick = () => switchTab('tagalog');
    document.getElementById('accept-privacy-btn').onclick = () => toggleModal(consentModal, false);

    // Ipakita ang Consent Modal pag-load ng page
    window.onload = () => {
        switchTab('english');
        toggleModal(consentModal, true);
    };

    // Mobile Menu
    document.getElementById('mobile-menu-btn').onclick = () => document.getElementById('mobile-menu').classList.toggle('hidden');
</script>
</body>
</html>