<?php
// =======================================================
// A04: Insecure Design - Security Headers
// =======================================================
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

// =======================================================
// A04: Insecure Design - CORS Headers
// =======================================================
// This allows specific domains to communicate with your API.
// It is crucial for security.
$allowed_origins = [
    'https://qcitizen-homes.local-government-unit-1-ph.com',
    'https://applicant-housing.local-government-unit-1-ph.com',
    'https://pm.local-government-unit-1-ph.com',
    'https://energy.local-government-unit-1-ph.com',
    'https://road-trans.local-government-unit-1-ph.com',
    'https://lang-reg.local-government-unit-1-ph.com',
    'https://facilities.local-government-unit-1-ph.com',
    'https://community.local-government-unit-1-ph.com',
    'https://billing.local-government-unit-1-ph.com',
    'https://renew-energy.local-government-unit-1-ph.com',
    'https://planning.local-government-unit-1-ph.com',
    'https://staff-billing.local-government-unit-1-ph.com', // YOU MUST ADD THIS LINE
    'http://localhost',
    'http://localhost:3000',
    'http://localhost:8000',
    'http://localhost:8080'
];

if (isset($_SERVER['HTTP_ORIGIN']) && in_array($_SERVER['HTTP_ORIGIN'], $allowed_origins)) {
    header('Access-Control-Allow-Origin: ' . $_SERVER['HTTP_ORIGIN']);
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
}

// =======================================================
// Database Connection Configuration
// =======================================================
// A05: Security Misconfiguration - Define credentials as constants
define('OPENAI_API_KEY', 'AIzaSyDfxyJV53vC5SG5lap2GYQCbTBVpaslc6M'); 
define('DB_HOST', 'localhost');
define('DB_USER', 'ener_root');
define('DB_PASS', 'HFfiNfPxykPO@2D7');
define('DB_NAME', 'ener_nova_capri');

// A08: Software and Data Integrity Failures - Secure PDO connection
function getConnection() {
    static $pdo = null;

    if ($pdo === null) {
        try {
            // A03: Injection - Prevent SQL injection by using prepared statements
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_PERSISTENT => false,
                PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false,
                PDO::ATTR_TIMEOUT => 30
            ];
            
            $pdo = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER,
                DB_PASS,
                $options
            );
        } catch (PDOException $e) {
            // A09: Security Logging - Log database connection errors
            error_log("Database connection failed: " . $e->getMessage());
            return null;
        }
    }
    
    return $pdo;
}

// =======================================================
// Session & Input Security
// =======================================================
// A05: Security Misconfiguration - Secure session configuration
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_secure', 0); // Set to 1 for HTTPS
    ini_set('session.cookie_samesite', 'Strict');
    session_start();
}

// A03: Injection - Input Sanitization Function
function sanitize($input) {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

// A04: Insecure Design - CSRF Token Generation
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}