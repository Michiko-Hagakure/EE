<?php
// admin-high-consumption-report.php

// Display all types of errors
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
    header("Location: login.php");
    exit();
}

// NOTE: Assumes 'db.php' handles database connection ($conn)
include 'db.php'; 

$high_consumption_records = [];

// --- 1. Handle Filter and Search Parameters ---
$selected_area = isset($_GET['area_filter']) ? $_GET['area_filter'] : 'all';
$search_term = isset($_GET['search_term']) ? trim($_GET['search_term']) : '';

// --- 2. Construct the Base SQL Query ---
// This query targets the latest reading for each user within the resident role.
$sql_base = "
    SELECT 
        u.user_id,
        u.bar_code, 
        u.first_name, 
        u.last_name, 
        u.area,
        u.street,
        r.meter_reading,
        r.bill_amount,
        r.reading_date,
        r.bill_file_path_1,
        r.bill_file_path_2
    FROM users u
    INNER JOIN user_electricity_readings r ON u.user_id = r.user_id
    WHERE u.user_role = 'resident'
    AND r.reading_date = (
        SELECT MAX(reading_date)
        FROM user_electricity_readings
        WHERE user_id = u.user_id
    )
";

$where_clauses = [];
$params = []; 
$param_types = '';

// Add Area Filter Clause
if ($selected_area !== 'all') {
    $where_clauses[] = "u.area = ?";
    $param_types .= 's';
    $params[] = $selected_area;
}

// Add Search Clause
if (!empty($search_term)) {
    $search_like = '%' . $search_term . '%';
    // Search by first name, last name, OR barcode
    $where_clauses[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.bar_code LIKE ?)";
    $param_types .= 'sss';
    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;
}

// Combine WHERE clauses
if (!empty($where_clauses)) {
    $sql_base .= " AND " . implode(" AND ", $where_clauses);
}

// Add Ordering
$sql_base .= " ORDER BY r.meter_reading DESC";

// --- 3. Analytics Calculation (Total kWh and Total Bill) ---
$sql_sum = "
    SELECT 
        SUM(r.meter_reading) as total_kwh, 
        SUM(r.bill_amount) as total_bill
    FROM users u
    INNER JOIN user_electricity_readings r ON u.user_id = r.user_id
    WHERE u.user_role = 'resident'
    AND r.reading_date = (
        SELECT MAX(reading_date)
        FROM user_electricity_readings
        WHERE user_id = u.user_id
    )
";

if (!empty($where_clauses)) {
    $sql_sum .= " AND " . implode(" AND ", $where_clauses);
}

$total_kwh = 0;
$total_bill = 0;

$stmt_sum = $conn->prepare($sql_sum);

if ($stmt_sum) {
    if (!empty($params)) {
        $bind_names = [$param_types];
        for ($i=0; $i<count($params); $i++) {
            $bind_names[] = &$params[$i];
        }
        call_user_func_array([$stmt_sum, 'bind_param'], $bind_names);
    }
    
    $stmt_sum->execute();
    $result_sum = $stmt_sum->get_result();
    if ($row_sum = $result_sum->fetch_assoc()) {
        $total_kwh = $row_sum['total_kwh'] ?? 0;
        $total_bill = $row_sum['total_bill'] ?? 0;
    }
    $stmt_sum->close();
}


// --- 4. Handle CSV Export ---
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $stmt_export = $conn->prepare($sql_base);
    
    if ($stmt_export) {
        if (!empty($params)) {
            $bind_names_export = [$param_types];
            for ($i=0; $i<count($params); $i++) {
                $bind_names_export[] = &$params[$i];
            }
            call_user_func_array([$stmt_export, 'bind_param'], $bind_names_export);
        }
        
        $stmt_export->execute();
        $result_export = $stmt_export->get_result();
        
        // CSV Headers
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=consumption_report_' . date('Ymd_His') . '.csv');
        $output = fopen('php://output', 'w');

        // Column headers for CSV
        fputcsv($output, [
            'Name', 
            'Barcode (ID)', 
            'Area', 
            'Street', 
            'Latest Reading Date', 
            'Latest Meter Reading (kWh)', 
            'Latest Bill Amount (PHP)', 
            'Bill Document Path 1', 
            'Bill Document Path 2'
        ]);

        // Output data rows
        while ($row = $result_export->fetch_assoc()) {
            fputcsv($output, [
                $row['first_name'] . ' ' . $row['last_name'],
                $row['bar_code'],
                $row['area'],
                $row['street'],
                date('M d, Y', strtotime($row['reading_date'])),
                number_format($row['meter_reading'], 2),
                number_format($row['bill_amount'], 2),
                $row['bill_file_path_1'],
                $row['bill_file_path_2']
            ]);
        }
        
        fclose($output);
        $stmt_export->close();
        exit(); // Crucial: Stop script execution after sending file
    }
}


// --- 5. Execute the Main Query for Display ---
$stmt_latest_consumption = $conn->prepare($sql_base);

if ($stmt_latest_consumption) {
    if (!empty($params)) {
        // Prepare the array for bind_param arguments dynamically
        $bind_names = [$param_types];
        for ($i=0; $i<count($params); $i++) {
            $bind_names[] = &$params[$i];
        }
        // Use call_user_func_array to call bind_param with dynamic arguments
        call_user_func_array([$stmt_latest_consumption, 'bind_param'], $bind_names);
    }
    
    $stmt_latest_consumption->execute();
    $result_latest = $stmt_latest_consumption->get_result();
    while ($row = $result_latest->fetch_assoc()) {
        $high_consumption_records[$row['user_id']] = $row;
    }
    $stmt_latest_consumption->close();
}


// --- 6. Fetch History for each record (for the history dropdown) ---
foreach ($high_consumption_records as $user_id => $record) {
    $stmt_history = $conn->prepare("
        SELECT 
            meter_reading,
            bill_amount,
            reading_date,
            bill_file_path_1,
            bill_file_path_2
        FROM user_electricity_readings
        WHERE user_id = ?
        ORDER BY reading_date DESC
        LIMIT 10 OFFSET 1 -- Fetch up to 10 previous readings (skipping the latest one)
    ");
    $history = [];
    if ($stmt_history) {
        $stmt_history->bind_param("i", $user_id);
        $stmt_history->execute();
        $result_history = $stmt_history->get_result();
        while ($row = $result_history->fetch_assoc()) {
            $history[] = $row;
        }
        $stmt_history->close();
    }
    
    $high_consumption_records[$user_id]['history'] = $history;
}

$conn->close();

// --- 7. Get available areas for the filter dropdown ---
$areas = ['Area 1', 'Area 2', 'Area 3', 'Area 4', 'Area 5', 'Area 6'];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Consumption Analytics & Report</title>
    <link rel="icon" type="image/png" href="logo.jpg" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'lgu-bg': '#f2f7f5',
                        'lgu-headline': '#00473e', /* Dark Green */
                        'lgu-paragraph': '#475d5b',
                        'lgu-button': '#faae2b',
                        'lgu-button-text': '#00473e',
                        'lgu-stroke': '#00332c',
                        'lgu-highlight': '#faae2b',
                        'lgu-tertiary': '#fa5246', /* Red/Orange for high consumption */
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        
        /* Mobile Sidebar specific styles */
        /* The sidebar wrapper controls the sliding */
        #sidebarWrapper {
            position: fixed;
            top: 0;
            left: 0;
            z-index: 50; /* Above everything else */
            height: 100vh;
            width: 16rem; 
            transform: translateX(-100%);
            transition: transform 0.3s ease-in-out;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.2);
            /* On large screens, it is always visible and the transform is overridden */
        }
        #sidebarWrapper.translate-x-0 {
            transform: translateX(0) !important;
        }

        /* Main Content margin adjustment */
        .main-content { 
            transition: margin-left 0.3s ease-in-out; 
            /* On Mobile, add padding to clear the fixed mobile header */
            padding-top: 5rem; 
        }
        @media (min-width: 1024px) { 
            /* On Desktop, add margin for the fixed sidebar */
            .main-content { 
                margin-left: 16rem; 
                padding-top: 2rem; /* Restore standard padding */
            } 
            /* On Desktop, make the sidebar permanently visible and static */
            #sidebarWrapper {
                transform: translateX(0);
                display: block;
            }
            #sidebarOverlay {
                display: none;
            }
        }

        .report-card { background-color: white; padding: 1.5rem; border-radius: 0.75rem; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); border: 1px solid #e0e0e0; }
        .history-row { display: none; }
        
        /* --- Modal CSS --- */
        .bill-modal { 
            position: fixed; 
            z-index: 1000; 
            left: 0; 
            top: 0; 
            width: 100%; 
            height: 100%; 
            background-color: rgba(0, 0, 0, 0.7); 
            display: flex;
            align-items: center; 
            justify-content: center; 
            padding: 1rem; 
        }
        .bill-modal-content { 
            background-color: white; 
            border-radius: 0.75rem; 
            max-width: 95%; 
            width: 1200px;
            max-height: 90vh; 
            overflow-y: auto; 
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.3); 
            padding: 1.5rem; 
            position: relative; 
            margin: auto;
        }
        .bill-document-container { 
            height: 400px; 
            display: flex; 
            align-items: center; 
            justify-content: center; 
            overflow: hidden; 
            border: 1px dashed #ccc; 
            background-color: #f9f9f9; 
        }
        .bill-document-container img, .bill-document-container iframe { 
            width: 100%; 
            height: 100%; 
            object-fit: contain; 
        }
        .close-btn { 
            position: absolute; 
            top: 10px; 
            right: 25px; 
            color: #aaa; 
            font-size: 28px; 
            font-weight: bold; 
            cursor: pointer; 
        }
        #billDocumentsModal { display: none; }
    </style>
</head>
<body class="bg-lgu-bg font-sans antialiased">
    <?php include 'staff-sidebar.php'; ?>
            
        <div class="lg:ml-64 pt-20 p-4 md:pt-8 md:p-8">

        <header class="md:hidden fixed top-0 left-0 right-0 bg-white shadow-lg p-4 flex justify-start items-center space-x-3 z-40" id="mobile-header">
                <button id="sidebar-toggle" class="text-lgu-headline text-2xl p-1 rounded-md hover:bg-lgu-highlight/20 transition">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <h1 class="text-lg font-bold text-lgu-headline">Consumption Analytics & Report</h1>
            </header>
                
                <header class="mb-6 hidden lg:block flex items-center space-x-3 border-b pb-4"> 
                <h1 class="text-3xl font-bold text-lgu-headline">Consumption Analytics & Report</h1>
            </header>
                
                <div class="report-card">
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                        <div class="bg-white p-4 rounded-lg border border-gray-200 flex justify-between items-center shadow-md">
                            <div>
                                <p class="text-sm font-medium text-lgu-paragraph">Total Latest kWh Readings (Filtered)</p>
                                <p class="text-3xl font-extrabold text-lgu-headline mt-1">
                                    <?php echo number_format($total_kwh, 2); ?>
                                    <span class="text-lg font-semibold text-lgu-paragraph">kWh</span>
                                </p>
                            </div>
                        </div>
                        
                        <div class="bg-white p-4 rounded-lg border border-gray-200 flex justify-between items-center shadow-md">
                            <div>
                                <p class="text-sm font-medium text-lgu-paragraph">Total Latest Bill Amounts (Filtered)</p>
                                <p class="text-3xl font-extrabold text-lgu-headline mt-1">
                                    <span class="text-lg font-semibold text-lgu-paragraph">PHP</span>
                                    <?php echo number_format($total_bill, 2); ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <h2 class="text-xl font-bold text-lgu-headline mb-4">
                        Latest Readings per Resident (Filtered)
                    </h2>
                    
                    <div class="mb-4 pb-4 border-b border-gray-200">
                        <form id="filterForm" method="GET" class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-4 gap-3 items-end">
                            
                            <div class="col-span-2 md:col-span-1">
                                <label for="area_filter" class="block text-xs font-medium text-lgu-paragraph mb-1">Filter by Area</label> 
                                <select id="area_filter" name="area_filter" class="w-full border border-gray-300 rounded-md shadow-sm p-2.5 text-lgu-paragraph focus:ring-lgu-button focus:border-lgu-button">
                                    <option value="all" <?php echo ($selected_area === 'all') ? 'selected' : ''; ?>>All Areas</option>
                                    <?php foreach ($areas as $area): ?>
                                        <option value="<?php echo htmlspecialchars($area); ?>" <?php echo ($selected_area === $area) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($area); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-span-2 md:col-span-1">
                                <label for="search_term" class="block text-xs font-medium text-lgu-paragraph mb-1">Search Name/Barcode</label>
                                <div class="relative">
                                    <input type="text" id="search_term" name="search_term" value="<?php echo htmlspecialchars($search_term); ?>" placeholder="Search by name or barcode" class="w-full border border-gray-300 rounded-md shadow-sm p-2.5 pl-10 text-lgu-paragraph focus:ring-lgu-button focus:border-lgu-button">
                                    <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                                </div>
                            </div>

                            <div class="col-span-1">
                                <button id="exportCsvBtn" type="button" class="w-full py-2.5 px-3 bg-lgu-headline text-white font-bold rounded-md hover:bg-lgu-stroke transition-colors shadow-md flex items-center justify-center text-sm">
                                    <i class="fas fa-file-csv mr-2"></i> Export CSV
                                </button>
                            </div>
                            
                            <div class="col-span-1">
                                <button onclick="window.location.href='staff-high-consumption-report.php'" type="button" class="w-full py-2.5 px-3 bg-gray-200 text-lgu-headline font-bold rounded-md hover:bg-gray-300 transition-colors shadow-md flex items-center justify-center text-sm">
                                    <i class="fas fa-sync-alt mr-2"></i> Refresh
                                </button>
                            </div>

                        </form>
                    </div>
                    
                    <?php if (empty($high_consumption_records)): ?>
                        <div class="p-6 text-center text-gray-500 bg-gray-50 rounded-lg border border-dashed border-gray-300">
                            <i class="fas fa-exclamation-circle text-2xl mb-2"></i>
                            <p class="font-semibold">No records found matching the current filters.</p>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto shadow-lg rounded-lg border border-gray-200">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-lgu-headline text-white">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wider">Rank</th>
                                        <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wider">Name & Barcode</th>
                                        <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wider">Area/Street</th>
                                        <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wider">Latest Reading (kWh)</th>
                                        <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wider">Bill Amount</th>
                                        <th class="px-6 py-3 text-left text-xs font-bold uppercase tracking-wider">Reading Date</th>
                                        <th class="px-6 py-3 text-center text-xs font-bold uppercase tracking-wider">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php $rank = 1; foreach ($high_consumption_records as $user_id => $record): ?>
                                        <tr class="hover:bg-yellow-50/50">
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-lgu-headline">#<?php echo $rank++; ?></td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <div class="text-sm font-semibold text-lgu-headline uppercase">
                                                    <?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?>
                                                </div>
                                                <div class="text-xs text-lgu-paragraph">ID: <?php echo htmlspecialchars($record['bar_code']); ?></div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-lgu-paragraph">
                                                <div class="font-medium"><?php echo htmlspecialchars($record['area']); ?></div>
                                                <div class="text-xs text-gray-500 uppercase">
                                                    <?php echo htmlspecialchars($record['street']); ?>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-lg font-extrabold text-lgu-tertiary">
                                                <?php echo number_format($record['meter_reading'], 2); ?> kWh
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-lgu-headline">
                                                PHP <?php echo number_format($record['bill_amount'], 2); ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-lgu-paragraph">
                                                <?php echo date('M d, Y', strtotime($record['reading_date'])); ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                                <?php if (!empty($record['bill_file_path_1']) && trim($record['bill_file_path_1']) !== ''): ?>
                                                    <button 
                                                        type="button" 
                                                        class="view-bill-modal-btn py-1.5 px-3 text-xs font-bold rounded-full bg-blue-500 text-white hover:bg-blue-600 transition-colors duration-200 shadow-md mb-1 lg:mb-0"
                                                        data-bill-1="<?php echo htmlspecialchars($record['bill_file_path_1']); ?>"
                                                        data-bill-2="<?php echo htmlspecialchars($record['bill_file_path_2'] ?? ''); ?>"
                                                    >
                                                        <i class="fas fa-file-invoice mr-1"></i> View Bill
                                                    </button>
                                                <?php endif; ?>
                                                
                                                <button 
                                                    type="button" 
                                                    class="toggle-history-btn py-1.5 px-3 text-xs font-bold rounded-full bg-lgu-button text-lgu-button-text hover:bg-lgu-highlight transition-colors duration-200 shadow-md block w-full lg:inline-block lg:w-auto mt-2 lg:mt-0"
                                                    data-user-id="<?php echo $user_id; ?>"
                                                >
                                                    <i class="fas fa-history mr-1"></i> View History
                                                </button>
                                                
                                            </td>
                                        </tr>

                                        <tr class="history-row bg-gray-100" id="history-row-<?php echo $user_id; ?>">
                                            <td colspan="7" class="p-4 border-t-4 border-lgu-tertiary/50">
                                                <h4 class="text-sm font-bold text-lgu-headline mb-2">History Readings (Previous Months)</h4>
                                                <?php if (empty($record['history'])): ?>
                                                    <p class="text-xs text-lgu-paragraph italic">No previous historical readings available for this resident.</p>
                                                <?php else: ?>
                                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                                                        <?php foreach ($record['history'] as $history_entry): ?>
                                                            <div class="bg-white p-3 rounded-lg border border-gray-200 shadow-sm flex justify-between items-center text-xs">
                                                                <div>
                                                                    <div class="font-bold text-lgu-paragraph"><?php echo date('M Y', strtotime($history_entry['reading_date'])); ?></div>
                                                                    <div class="text-lgu-headline font-semibold"><?php echo number_format($history_entry['meter_reading'], 2); ?> kWh</div>
                                                                </div>
                                                                <div class="text-right">
                                                                    <div class="font-medium text-lgu-tertiary">PHP <?php echo number_format($history_entry['bill_amount'], 2); ?></div>
                                                                    
                                                                    <?php if (!empty($history_entry['bill_file_path_1']) && trim($history_entry['bill_file_path_1']) !== ''): ?>
                                                                        <button
                                                                            type="button" 
                                                                            class="view-bill-modal-btn text-blue-500 hover:text-blue-700 ml-2"
                                                                            data-bill-1="<?php echo htmlspecialchars($history_entry['bill_file_path_1']); ?>"
                                                                            data-bill-2="<?php echo htmlspecialchars($history_entry['bill_file_path_2'] ?? ''); ?>"
                                                                            title="View Bill Documents"
                                                                        >
                                                                            <i class="fas fa-file-invoice"></i> View Bill
                                                                        </button>
                                                                    <?php else: ?>
                                                                        <span class="text-gray-400">No Bill</span>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
    </div>

    <div id="billDocumentsModal" class="bill-modal" onclick="closeModalOnOutsideClick(event)">
        <div class="bill-modal-content">
            <span class="close-btn" onclick="$('#billDocumentsModal').hide()">&times;</span>
            <h2 class="text-2xl font-bold text-lgu-headline mb-4 border-b pb-2">View Uploaded Bill Documents</h2>
            
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                
                <div class="flex flex-col">
                    <h3 class="font-semibold text-lgu-headline mb-2">Document 1: MERALCO Bill (Front/Main)</h3>
                    <div id="document1Display" class="bill-document-container flex-grow border-lgu-headline">
                        <p class="text-lgu-paragraph text-sm">Document will load here.</p>
                    </div>
                </div>
                
                <div class="flex flex-col">
                    <h3 class="font-semibold text-lgu-headline mb-2">Document 2: Bill Proof/Secondary Document (Optional)</h3>
                    <div id="document2Display" class="bill-document-container flex-grow border-dashed border-gray-400">
                        <p class="text-lgu-paragraph text-sm">Document will load here (Optional).</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // --- Document Rendering Functions (No Change) ---
        function isImage(path) {
            return /\.(jpe?g|png|gif)$/i.test(path);
        }

        function closeModalOnOutsideClick(event) {
            if (event.target === document.getElementById('billDocumentsModal')) {
                $('#billDocumentsModal').hide();
            }
        }
        
        function renderDocument(containerId, filePath, isOptional) {
            const container = $(`#${containerId}`);
            container.empty();
            
            if (filePath && filePath.trim() !== '') {
                if (isImage(filePath)) {
                    const img = $('<img>').attr('src', filePath).attr('alt', 'Bill Document').addClass('object-contain');
                    container.html(img);
                } else if (filePath.toLowerCase().endsWith('.pdf')) {
                    container.html(`<iframe src="${filePath}" style="width:100%; height:100%; border:none;"></iframe>`);
                } else {
                    container.html(`<div class="p-4 text-center"><p class="text-sm text-red-600 font-semibold mb-2">File type not supported for inline preview.</p><a href="${filePath}" target="_blank" class="text-blue-500 hover:underline"><i class="fas fa-download mr-1"></i> Download File</a></div>`);
                }
            } else if (isOptional) {
                 container.html('<p class="text-lgu-paragraph text-sm italic">No secondary document was uploaded.</p>');
            } else {
                 container.html('<p class="text-lgu-paragraph text-sm italic text-red-500 font-semibold">No primary document path found.</p>');
            }
        }

            // --- Instant Filtering Logic (Unchanged) ---
            let searchTimeout = null;
            const filterForm = $('#filterForm');
            const searchTermInput = $('#search_term');
            const areaFilterSelect = $('#area_filter');

            areaFilterSelect.on('change', function() {
                filterForm.submit();
            });

            searchTermInput.on('input', function() {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(function() {
                    filterForm.submit();
                }, 500);
            });

            searchTermInput.on('keypress', function(e) {
                if (e.which === 13) {
                    e.preventDefault();
                    clearTimeout(searchTimeout);
                    filterForm.submit();
                }
            });

            // --- CSV Export Logic (Unchanged) ---
            $('#exportCsvBtn').on('click', function() {
                const area = areaFilterSelect.val();
                const search = searchTermInput.val();
                
                let exportUrl = '?export=csv';
                if (area !== 'all') {
                    exportUrl += '&area_filter=' + encodeURIComponent(area);
                }
                if (search.trim() !== '') {
                    exportUrl += '&search_term=' + encodeURIComponent(search);
                }

                window.location.href = exportUrl;
            });


            // --- History Toggle Logic (Unchanged) ---
            $('.toggle-history-btn').on('click', function() {
                const userId = $(this).data('user-id');
                const historyRow = $('#history-row-' + userId);
                const button = $(this); 

                historyRow.toggle(300, function() {
                    if (historyRow.is(':visible')) {
                        button.html('<i class="fas fa-minus-circle mr-1"></i> Hide History');
                        button.removeClass('bg-lgu-button text-lgu-button-text').addClass('bg-lgu-tertiary text-white');
                    } else {
                        button.html('<i class="fas fa-history mr-1"></i> View History');
                        button.removeClass('bg-lgu-tertiary text-white').addClass('bg-lgu-button text-lgu-button-text');
                    }
                });
            });

            // --- View Bill Modal Logic (Unchanged) ---
            $('.view-bill-modal-btn').on('click', function() {
                const billPath1 = $(this).data('bill-1');
                const billPath2 = $(this).data('bill-2');

                renderDocument('document1Display', billPath1, false); 
                renderDocument('document2Display', billPath2, true);  

                $('#billDocumentsModal').show();
            });

            document.addEventListener('DOMContentLoaded', () => {
        const sidebarToggle = document.getElementById('sidebar-toggle');
        const sidebar = document.getElementById('staff-sidebar'); // Check this ID, it was 'admin-sidebar' in the image
        const overlay = document.getElementById('sidebar-overlay');

        // Function to open the sidebar
        const openSidebar = () => {
            // Assuming '-translate-x-full' hides the sidebar off-screen to the left
            sidebar.classList.remove('-translate-x-full');
            // 'hidden' is likely a utility class (like from Tailwind CSS) that sets display: none
            overlay.classList.remove('hidden');
            // Prevents background scrolling when the sidebar is open
            document.body.style.overflow = 'hidden';
        };

        // Function to close the sidebar
        const closeSidebar = () => {
            sidebar.classList.add('-translate-x-full');
            overlay.classList.add('hidden');
            document.body.style.overflow = ''; // Resets scrolling
        };

        if (sidebarToggle && sidebar && overlay) {
            // 1. Toggle button handler: Opens and closes the sidebar
            sidebarToggle.addEventListener('click', () => {
                // Check if the sidebar is currently open (i.e., if it does NOT have the hidden class)
                if (sidebar.classList.contains('-translate-x-full')) {
                    openSidebar();
                } else {
                    closeSidebar();
                }
            });

            // 2. Overlay click handler: Closes the sidebar when clicking outside of it
            overlay.addEventListener('click', closeSidebar);
            
            // OPTIONAL: Add a way to close it with the Escape key
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !sidebar.classList.contains('-translate-x-full')) {
                    closeSidebar();
                }
            });
        }
    });
    </script>
</body>
</html>