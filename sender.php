<?php
// sender.php - EEACM Barangay Server (Nova Capri)

// --- Session and Security Check ---
session_start();

// !!! CRITICAL ROLE CHECK !!!
// Uncomment the block below once you have a working login.php that sets $_SESSION['user_role']
/*
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    // For local system use, you might enforce an admin role or redirect to a login page.
    header('Location: login.php'); 
    exit();
}
// For testing purposes (if no login is set up), you can temporarily hardcode an admin session:
$_SESSION['user_id'] = 1;
$_SESSION['user_role'] = 'admin';
*/

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
     // PLACEHOLDER: Since no login system was provided, this acts as a simple gate.
     // REPLACE 'admin-login.php' with your actual login page.
     die("<h1>Access Denied</h1><p>You must be logged in as an Admin to access the EEACM Data Portal.</p>");
}
// --- END Security Check ---


// --- Database Connection ---
$servername = "localhost";
$username = "ener_root";
$password = "HFfiNfPxykPO@2D7"; 
$dbname = "ener_nova_capri"; 

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// --- Configuration ---
$API_KEY = 'LGU1_ENERGY_API_KEY_QCPS6_A2B3C4D5E6F7G8H9';
$RECEIVER_URL = 'https://qcpolice.local-government-unit-1-ph.com/receiver.php';
$BARANGAY_NAME = "Nova Capri";

// --- CURL Helper Function (No change) ---
function sendCurlRequest($payload, $api_key, $receiver_url, $method = "POST", $query_params = []) {
    $url = $receiver_url;
    if (!empty($query_params) && $method === 'GET') {
        $url .= (parse_url($url, PHP_URL_QUERY) ? '&' : '?') . http_build_query($query_params);
    }
    
    $ch = curl_init($url);
    $http_headers = ['X-API-KEY: ' . $api_key];

    if ($method === 'POST') {
        $json_payload = json_encode($payload);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json_payload);
        $http_headers[] = 'Content-Type: application/json';
        $http_headers[] = 'Content-Length: ' . strlen($json_payload);
    } elseif ($method === 'GET') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "GET");
    }
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $http_headers);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    if ($curl_error) {
        return ['status' => 'error', 'message' => "cURL Error: " . $curl_error, 'http_code' => $http_code];
    }
    $response_data = json_decode($response, true);
    return ['status' => ($http_code === 200 && $response_data && $response_data['status'] === 'success' ? 'success' : 'error'), 
            'message' => ($response_data['message'] ?? $response),
            'data' => ($response_data['data'] ?? null)];
}

// --- CORE FUNCTION: Fetch Local Analytics (Corrected logic from prior turn) ---
function fetchLocalAnalytics($conn) {
    if ($conn->connect_error) {
        return ['status' => 'error', 'message' => "Database Connection Error: " . $conn->connect_error, 'analytics' => [], 'total_kwh' => 0, 'latest_date' => 'N/A'];
    }

    // 1. Find the latest reading date
    $latest_month_sql = "SELECT MAX(reading_date) AS max_date FROM user_electricity_readings";
    $latest_result = $conn->query($latest_month_sql);
    $latest_date = $latest_result ? $latest_result->fetch_assoc()['max_date'] : null;

    if (!$latest_date) {
        return ['status' => 'error', 'message' => "Error: No electricity readings found.", 'analytics' => [], 'total_kwh' => 0, 'latest_date' => 'N/A'];
    }
    
    $latest_reading_date = date('Y-m-d', strtotime($latest_date));
    $latest_month_year = date('F Y', strtotime($latest_date)); 

    // 2. EEACM Analytics - Area Averages (Must use latest readings only)
    $kwh_data_sql = "
        SELECT 
            t2.area, 
            ROUND(AVG(t1.meter_reading), 2) as avg_kwh 
        FROM user_electricity_readings t1 
        JOIN users t2 ON t1.user_id = t2.user_id 
        INNER JOIN (
            SELECT user_id, MAX(reading_date) AS max_user_date FROM user_electricity_readings GROUP BY user_id
        ) AS t_max ON t1.user_id = t_max.user_id AND t1.reading_date = t_max.max_user_date
        WHERE DATE_FORMAT(t1.reading_date, '%Y-%m-%d') = ?
        GROUP BY t2.area
    ";
    
    $stmt_kwh = $conn->prepare($kwh_data_sql);
    if (!$stmt_kwh) return ['status' => 'error', 'message' => "SQL Prepare failed for area KWH: " . $conn->error, 'analytics' => [], 'total_kwh' => 0, 'latest_date' => $latest_month_year];
    
    $stmt_kwh->bind_param('s', $latest_reading_date);
    $stmt_kwh->execute();
    $kwh_result = $stmt_kwh->get_result();
    $kwh_analytics = [];
    if ($kwh_result) {
        while ($row = $kwh_result->fetch_assoc()) {
            $kwh_analytics[] = $row;
        }
    }
    $stmt_kwh->close();

    // 3. Fetch TOTAL KWH for the latest reported month/date ONLY (To match LGU Central)
    $total_kwh_sql = "
        SELECT SUM(t1.meter_reading) as total_kwh 
        FROM user_electricity_readings t1
        INNER JOIN (
            SELECT user_id, MAX(reading_date) AS max_user_date FROM user_electricity_readings GROUP BY user_id
        ) AS t_max ON t1.user_id = t_max.user_id AND t1.reading_date = t_max.max_user_date
        WHERE DATE_FORMAT(t1.reading_date, '%Y-%m-%d') = ? 
    ";
    
    $stmt_total = $conn->prepare($total_kwh_sql);
    if (!$stmt_total) return ['status' => 'error', 'message' => "SQL Prepare failed for total KWH: " . $conn->error, 'analytics' => $kwh_analytics, 'total_kwh' => 0, 'latest_date' => $latest_month_year];
    
    $stmt_total->bind_param('s', $latest_reading_date);
    $stmt_total->execute();
    $total_kwh = $stmt_total->get_result()->fetch_assoc()['total_kwh'] ?? 0;
    $stmt_total->close();
    
    $total_kwh = round($total_kwh, 2);
    
    return ['status' => 'success', 'analytics' => $kwh_analytics, 'total_kwh' => $total_kwh, 'latest_date' => $latest_month_year];
}


// --- Other API Functions (Unchanged) ---
function fetchDataAndSend($conn) {
    global $API_KEY, $RECEIVER_URL, $BARANGAY_NAME;
    if ($conn->connect_error) {
        return ['status' => 'error', 'message' => "Database Connection Error: " . $conn->connect_error];
    }
    // ... (Aggregates and sends data - logic is identical to previous turn) ...
    // 1. Find the latest reading date
    $latest_month_sql = "SELECT MAX(reading_date) AS max_date FROM user_electricity_readings";
    $latest_result = $conn->query($latest_month_sql);
    $latest_date = $latest_result ? $latest_result->fetch_assoc()['max_date'] : null;

    if (!$latest_date) {
        return ['status' => 'error', 'message' => "Error: No electricity readings found."];
    }
    
    $target_month = date('Y-m', strtotime($latest_date));
    $latest_reading_date = date('Y-m-d', strtotime($latest_date));
    
    // 2. Aggregate data by Area
    $sql = "
        SELECT 
            t2.area,
            COUNT(DISTINCT t1.user_id) AS total_households,
            SUM(t1.meter_reading) AS total_kwh,
            SUM(t1.bill_amount) AS total_bill,
            SUM(CASE WHEN t2.residency_status = 'Owned' THEN 1 ELSE 0 END) AS households_owned,
            SUM(CASE WHEN t2.residency_status = 'Rented' THEN 1 ELSE 0 END) AS households_rented,
            SUM(CASE WHEN t2.sex = 'Male' THEN 1 ELSE 0 END) AS sex_male_count,
            SUM(CASE WHEN t2.sex = 'Female' THEN 1 ELSE 0 END) AS sex_female_count
        FROM user_electricity_readings t1
        JOIN users t2 ON t1.user_id = t2.user_id
        INNER JOIN (
            SELECT user_id, MAX(reading_date) AS max_user_date FROM user_electricity_readings GROUP BY user_id
        ) AS t_max ON t1.user_id = t_max.user_id AND t1.reading_date = t_max.max_user_date
        WHERE DATE_FORMAT(t1.reading_date, '%Y-%m-%d') = ? 
        GROUP BY t2.area
        ORDER BY t2.area;
    ";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) return ['status' => 'error', 'message' => "SQL Prepare failed: " . $conn->error];

    $stmt->bind_param('s', $latest_reading_date);
    $stmt->execute();
    $result = $stmt->get_result();
    $summary_data = [];

    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $row['average_kwh'] = round($row['total_kwh'] / $row['total_households'], 2);
            $row['month_year'] = $target_month;
            $row['barangay'] = $BARANGAY_NAME;
            $row['households_owned'] = (int)$row['households_owned'];
            $row['households_rented'] = (int)$row['households_rented'];
            $row['sex_male_count'] = (int)$row['sex_male_count'];
            $row['sex_female_count'] = (int)$row['sex_female_count'];
            $summary_data[] = $row;
        }
    }
    $stmt->close();

    if (empty($summary_data)) {
        return ['status' => 'info', 'message' => "Query successful, but no summary records found for $target_month."];
    }

    $payload = ['data_type' => 'AreaEnergySummary', 'records' => $summary_data, 'timestamp' => time()];

    $response = sendCurlRequest($payload, $API_KEY, $RECEIVER_URL, "POST");
    $count = count($summary_data);

    if ($response['status'] === 'success') {
        return ['status' => 'success', 'message' => "SUCCESS! Sent $count Area Summary record(s) for $target_month."];
    } else {
        return ['status' => 'error', 'message' => "FAILED to send data. Error: " . $response['message']];
    }
}

function fetchLguFeedback($conn) {
    global $API_KEY, $RECEIVER_URL, $BARANGAY_NAME;
    // ... (Fetches feedback from receiver - logic is identical to previous turn) ...
    $response = sendCurlRequest(
        [], 
        $API_KEY, 
        $RECEIVER_URL, 
        "GET", 
        ['action' => 'get_feedback', 'barangay' => $BARANGAY_NAME]
    );

    if ($response['status'] === 'success' && !empty($response['data'])) {
        return ['status' => 'success', 'message' => "SUCCESS! Fetched " . count($response['data']) . " Area Feedback/Advice record(s).", 'data' => $response['data']];
    } elseif ($response['status'] === 'success') {
        return ['status' => 'info', 'message' => "No new reviewed feedback found from LGU Central."];
    } else {
        return ['status' => 'error', 'message' => "FAILED to fetch feedback. Error: " . ($response['message'] ?? 'Unknown API error.')];
    }
}


// --- Main Logic: Handle AJAX Requests (Return JSON) ---
if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    $action = $_GET['action'];
    $response = ['status' => 'error', 'message' => 'Invalid action'];

    if ($action === 'send_summary') {
        $response = fetchDataAndSend($conn);
    } elseif ($action === 'get_feedback') {
        $response = fetchLguFeedback($conn);
    } elseif ($action === 'get_analytics') {
        $response = fetchLocalAnalytics($conn);
    }
    
    $conn->close();
    echo json_encode($response);
    exit;
}

// --- Initial Data Load for HTML Page (Return HTML) ---
$initial_analytics_data = fetchLocalAnalytics($conn);
// This variable is needed for the sidebar.
$latest_month_year = $initial_analytics_data['latest_date'];
$conn->close();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Integration Sample</title>
        <link rel="icon" type="image/png" href="logo.jpg" />

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* General Admin Layout */
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 0; background-color: #f4f7f6; display: flex; }
        /* MODIFIED: Adjusted for responsiveness. Original was: .main-content { margin-left: 250px; padding: 20px; width: calc(100% - 250px); min-height: 100vh; } */
        .main-content { margin-left: 250px; padding: 20px; width: calc(100% - 250px); min-height: 100vh; box-sizing: border-box; } /* Added box-sizing for consistency */
        .container { max-width: 1200px; margin: 0 auto; }
        h1 { color: #0056b3; border-bottom: 2px solid #0056b3; padding-bottom: 10px; margin-bottom: 20px; font-weight: 300; }
        h2 { color: #333; margin-top: 30px; font-weight: 500; font-size: 1.4em; border-bottom: 1px solid #ddd; padding-bottom: 5px; }
        
        /* Dashboard Elements */
        .card { background: #fff; padding: 20px; border-radius: 6px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); margin-bottom: 20px; }
        
        /* Analytics Grid */
        .analytics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-top: 15px; }
        .analytic-box { padding: 25px; border-radius: 6px; background-color: #f5f8ff; border: 1px solid #cceeff; text-align: center; }
        .analytic-box h4 { margin: 0; font-size: 1.8em; color: #0056b3; font-weight: 600; }
        .analytic-box p { margin: 5px 0 0; font-size: 0.9em; color: #666; }
        
        /* KWH Status */
        .kwh-low { color: #1e7e34; font-weight: 600; }
        .kwh-high { color: #dc3545; font-weight: 600; }
        
        /* Buttons */
        .submit-btn { background-color: #0056b3; color: white; padding: 12px 20px; border: none; border-radius: 4px; cursor: pointer; font-size: 1em; transition: background-color 0.2s; margin-top: 10px; width: 100%; max-width: 400px; } /* Added width: 100% for better mobile button display */
        .submit-btn:hover { background-color: #004080; }
        
        /* Messages */
        .message { padding: 10px; border-radius: 4px; margin-top: 15px; font-weight: 500; font-size: 0.9em; border: 1px solid; display: none; }
        .message.success { background-color: #e8f9e8; color: #1e7e34; border-color: #1e7e34; }
        .message.error { background-color: #fde8e8; color: #dc3545; border-color: #dc3545; }
        
        /* Feedback Section */
        .feedback-box { border: 1px solid #ddd; padding: 15px; margin-top: 10px; border-radius: 4px; background: #fcfcfc; }
        .feedback-box strong { color: #0056b3; }
        
        /* Modal Styles (kept the same) */
        .modal-overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%; background-color: rgba(0, 0, 0, 0.6); display: none; justify-content: center; align-items: center; z-index: 1000;
        }
        .modal-content {
            background: white; padding: 25px; border-radius: 8px; box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2); width: 90%; max-width: 400px; text-align: center;
        }
        .modal-actions {
            display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px;
        }
        .modal-actions .confirm-btn { background-color: #0056b3; padding: 8px 15px; margin-top: 0; }
        .modal-actions .cancel-btn { background-color: #95a5a6; padding: 8px 15px; margin-top: 0; }

        /* --- MEDIA QUERY FOR MOBILE RESPONSIVENESS --- */
        @media screen and (max-width: 768px) {
            /* This section adjusts the fixed sidebar layout for smaller screens */
            body { 
                /* Ensures the body flows vertically, allowing the sidebar to stack on top if not hidden. 
                   If 'admin-sidebar.php' is implemented as a fixed-position sidebar, it will need specific mobile styling 
                   in that file to be hidden or collapsed. Here we just fix the main content area. */
                display: block; 
            }
            
            .main-content {
                /* Remove the fixed margin left to allow the content to take full width */
                margin-left: 0;
                width: 100%;
                padding: 15px; /* Slightly less padding on mobile */
            }

            .analytics-grid {
                /* On smaller devices, make the grid stack 1 item per row */
                grid-template-columns: 1fr;
                gap: 15px;
            }

            /* Adjust button width for smaller screens */
            .submit-btn {
                max-width: 100%; 
            }
        }
    </style>
    <script>
    let currentFeedbackData = [];
    const BARANGAY_NAME = "<?php echo $BARANGAY_NAME; ?>";

    function showMessage(message, isSuccess) {
        const messageBox = document.getElementById('statusMessage');
        messageBox.textContent = message;
        messageBox.className = 'message ' + (isSuccess ? 'success' : 'error');
        messageBox.style.display = 'block';
        setTimeout(() => { messageBox.style.display = 'none'; }, 5000); 
    }
    
    function formatNumber(num, decimals = 0) {
        return parseFloat(num).toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    }

    function renderFeedback(data) {
        const feedbackContainer = document.getElementById('feedbackContainer');
        if (!data || data.length === 0) {
            feedbackContainer.innerHTML = '<p style="margin-top: 10px; color: #666;">No new reviewed feedback found from LGU Central.</p>';
            return;
        }

        let html = '';
        data.forEach(feedback => {
            html += `
                <div class="feedback-box">
                    <p><strong>REPORT:</strong> Area ${feedback.area_name} (${feedback.month_year}) - <strong>Avg. Load: ${formatNumber(feedback.average_kwh, 2)} kWh</strong></p>
                    <p style="margin: 5px 0 10px 0; font-size: 0.9em; border-bottom: 1px dotted #ccc; padding-bottom: 5px;">
                        <strong>Context:</strong> Households (${feedback.total_households ?? 'N/A'}) | Owned: ${feedback.households_owned ?? 0} | Rented: ${feedback.households_rented ?? 0}
                    </p>
                    <p><strong>LGU POLICY ADVICE:</strong> ${feedback.lgu_feedback.replace(/\n/g, '<br>')}</p>
                    <p style="font-size: 0.8em; color: #666; margin-top: 5px;">Reviewed by <strong>${feedback.reviewed_by}</strong> on ${feedback.reviewed_at.substring(0, 10)}</p>
                </div>
            `;
        });
        feedbackContainer.innerHTML = html;
        currentFeedbackData = data; 
    }
    
    function renderAnalytics(data) {
        const analyticsGrid = document.getElementById('analyticsGrid');
        
        const totalLabelText = data.latest_date && data.latest_date !== 'N/A' 
            ? `Total Monthly Consumption (${data.latest_date})` 
            : `Total Monthly Consumption (No Data)`;
            
        let html = `
            <div class="analytic-box">
                <p>${totalLabelText}</p>
                <h4>${formatNumber(data.total_kwh, 0)} kWh</h4>
            </div>
        `;
        
        data.analytics.forEach(analytic => {
            const kwhClass = analytic.avg_kwh > 200 ? 'kwh-high' : 'kwh-low';
            html += `
                <div class="analytic-box">
                    <p>Avg. kWh/HH (Area ${analytic.area})</p>
                    <h4 class="${kwhClass}">${formatNumber(analytic.avg_kwh, 2)}</h4>
                </div>
            `;
        });
        analyticsGrid.innerHTML = html;
    }

    async function submitForm() {
        closeModal();
        showMessage('Sending summary data to LGU Central...', false);
        
        try {
            const response = await fetch('sender.php?action=send_summary', {
                method: 'GET',
                headers: { 'Content-Type': 'application/json' }
            });
            const data = await response.json();
            
            if (data.status === 'success') {
                showMessage(data.message, true);
                fetchLguFeedback();
            } else {
                showMessage(data.message, false); 
            }
        } catch (error) {
            showMessage('Network error during submission. Check server logs.', false);
        }
    }
    
    async function fetchLguFeedback() {
        try {
            const response = await fetch(`sender.php?action=get_feedback&barangay=${BARANGAY_NAME}`, {
                method: 'GET'
            });
            const data = await response.json();
            
            if (data.status === 'success' && JSON.stringify(data.data) !== JSON.stringify(currentFeedbackData)) {
                renderFeedback(data.data);
                if (currentFeedbackData.length < data.data.length) {
                     showMessage('New feedback received from LGU Central!', true);
                }
            }
        } catch (error) {
            console.error('Network error during feedback fetch:', error);
        }
    }
    
    async function fetchLocalAnalytics() {
        try {
            const response = await fetch(`sender.php?action=get_analytics`, { method: 'GET' });
            const data = await response.json();
            
            if (data.status === 'success') {
                renderAnalytics(data);
            }
        } catch (error) {
            console.error('Network error during analytics fetch:', error);
        }
    }

    function openModal() { document.getElementById('confirmationModal').style.display = 'flex'; }
    function closeModal() { document.getElementById('confirmationModal').style.display = 'none'; }

    document.addEventListener('DOMContentLoaded', () => {
        // Initial render
        renderAnalytics(<?php echo json_encode($initial_analytics_data); ?>);

        // Start polling for new feedback every 5 seconds
        setInterval(fetchLguFeedback, 5000); 
        // Start polling for new local analytics every 10 seconds
        setInterval(fetchLocalAnalytics, 10000); 
        
        // Initial fetch for feedback
        fetchLguFeedback();
    });
    </script>
</head>
<body>
    
    <?php include 'admin-sidebar.php'; ?>

    <div class="main-content">
        <div class="container">
            <h1>EEACM Data Submission Dashboard</h1>

            <div id="statusMessage" class="message" style="display: none;"></div>
            
            <div class="card">
                <h2>LGU 1 Energy Efficiency.. Summary</h2>
                <div class="analytics-grid" id="analyticsGrid">
                    <?php if ($initial_analytics_data['status'] !== 'success'): ?>
                        <p style="color: red; grid-column: 1 / -1;"><?php echo htmlspecialchars($initial_analytics_data['message']); ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card">
                <h2>1. Send Latest Area Summary to Renewable?</h2>
                <div>
                    <button type="button" onclick="openModal()" class="submit-btn">
                        <i class="fas fa-upload"></i> SEND LATEST AREA SUMMARY & DEMOGRAPHICS
                    </button>
                </div>
            </div>

            <div class="card">
                <h2>2. LGU 1 Renewable Energy Feedback</h2>
                <div id="feedbackContainer" style="margin-top: 15px;">
                    <p>Loading Feedback</p>
                </div>
            </div>
        </div>
    </div>
    
    <div id="confirmationModal" class="modal-overlay">
        <div class="modal-content">
            <h3>Confirm Data Submission</h3>
            <p>Are you sure you want to <strong>SEND</strong> the latest Area Summary and Demographic data to LGU Central? This action updates the RENEWABLE policy dashboard.</p>
            <div class="modal-actions">
                <button type="button" onclick="closeModal()" class="cancel-btn">Cancel</button>
                <button type="button" onclick="submitForm()" class="confirm-btn">Confirm Send</button>
            </div>
        </div>
    </div>
</body>
</html>