<?php
// Display all types of errors
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// Include the shared database connection file
include 'db.php';

// Check if the request method is POST and the email is set
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['email'])) {
    $email = $_POST['email'];

    // Check if email contains @gmail.com
    if (strpos($email, '@gmail.com') !== false) {
        // Validate that it's a proper email format
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            // Prepare a statement to prevent SQL injection
            $stmt = $conn->prepare("SELECT email FROM users WHERE email = ?");
            
            // Check if the statement was prepared successfully
            if ($stmt) {
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $stmt->store_result();
                
                // Check if any rows were returned
                if ($stmt->num_rows > 0) {
                    // Email exists
                    echo "exists";
                } else {
                    // Email does not exist
                    echo "not_exists";
                }
                
                $stmt->close();
            } else {
                // Log the error and return a 500 status code
                error_log("Error preparing statement: " . $conn->error);
                http_response_code(500);
            }
        } else {
            // Invalid email format
            echo "invalid_format";
        }
    } else {
        // Email doesn't contain @gmail.com yet, return waiting status
        echo "waiting";
    }
} else {
    // If the request is not valid, return a 400 status code
    http_response_code(400);
}

// Close the database connection
$conn->close();
?>