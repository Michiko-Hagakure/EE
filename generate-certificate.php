<?php
session_start();
include 'db.php';
if (!isset($_SESSION['user_id'])) exit('Access Denied');

$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
$stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) exit('User not found');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Reward_Pass_<?php echo $user['last_name']; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .reward-border { border: 8px solid #065f46; outline: 2px solid #065f46; outline-offset: 4px; }
        .logo-img { height: 90px; width: 90px; object-fit: contain; }
        @media print { .no-print { display: none; } body { background: white; padding: 0; } }
    </style>
</head>
<body class="bg-gray-200 p-10 font-serif">
    <div class="no-print text-center mb-5">
        <button onclick="window.print()" class="bg-green-700 text-white px-8 py-2 rounded shadow-lg hover:bg-green-800 transition">
            <i class="fas fa-print mr-2"></i> Print Reward Pass
        </button>
    </div>

    <div class="max-w-4xl mx-auto bg-white p-12 reward-border relative shadow-2xl">
        <div class="flex justify-between items-center mb-8 border-b-4 border-green-900 pb-6">
            <img src="logo1.jpg" alt="Barangay Logo" class="logo-img">
            <div class="text-center flex-1 px-4">
                <h2 class="text-sm font-bold text-gray-600 tracking-widest">REPUBLIC OF THE PHILIPPINES</h2>
                <h1 class="text-2xl font-black text-green-900 uppercase">Office of the Barangay Chairperson</h1>
                <p class="text-xs text-gray-500 uppercase tracking-widest mt-1">Energy Compliance & Community Welfare</p>
            </div>
            <img src="logo2.jpg" alt="LGU Logo" class="logo-img">
        </div>

        <div class="text-center my-8">
            <h1 class="text-4xl font-black text-gray-800 mb-2">REWARD PASS</h1>
            <p class="text-gray-500 uppercase tracking-widest text-sm italic">Active Participant Recognition</p>
        </div>

        <div class="text-center mb-10">
            <p class="text-lg text-gray-600">This is to certify that</p>
            <h2 class="text-4xl font-bold text-green-800 my-4 border-b-2 border-gray-200 inline-block px-10">
                <?php echo strtoupper($user['first_name'].' '.$user['last_name']); ?>
            </h2>
            <p class="text-md text-gray-700 max-w-lg mx-auto leading-relaxed mt-4">
                Has successfully maintained <b>Active Compliance</b> by consistently uploading electricity readings for 3+ months, contributing to the barangay's energy monitoring program.
            </p>
        </div>

        <div class="bg-green-50 p-6 rounded-xl border-2 border-dashed border-green-300 mb-8">
            <h3 class="font-bold text-green-800 mb-4 uppercase text-center text-sm underline">Privileges & Free Services</h3>
            <div class="grid grid-cols-2 gap-y-3 gap-x-6 text-sm">
                <div class="flex items-center"><i class="fas fa-check-circle text-green-600 mr-2"></i> 5 FREE Barangay Documents</div>
                <div class="flex items-center"><i class="fas fa-check-circle text-green-600 mr-2"></i> Priority in Relief Distribution</div>
                <div class="flex items-center"><i class="fas fa-check-circle text-green-600 mr-2"></i> Free Barangay ID Issuance</div>
                <div class="flex items-center"><i class="fas fa-check-circle text-green-600 mr-2"></i> Free Certificate of Indigency</div>
            </div>
        </div>

        <div class="flex justify-between mt-20 px-10">
            <div class="text-center w-56">
                <div class="border-t border-black pt-2 uppercase font-bold text-xs">Barangay Secretary</div>
            </div>
            <div class="text-center w-56">
                <div class="border-t border-black pt-2 uppercase font-bold text-xs">Barangay Chairperson</div>
            </div>
        </div>

        <div class="mt-12 pt-4 border-t border-gray-100 flex justify-between items-end">
            <div class="text-[10px] text-gray-400 font-mono uppercase">
                ID: <?php echo htmlspecialchars($user['bar_code']); ?> | VALID UNTIL: <?php echo date('M d, Y', strtotime('+30 days')); ?>
            </div>
            <div class="text-[10px] text-gray-400">
                Issued on: <?php echo date('F d, Y'); ?>
            </div>
        </div>
    </div>
</body>
</html>