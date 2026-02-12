<?php
// Include your database connection file
include 'db.php';

header('Content-Type: application/json');

$response = ['user' => null, 'error' => ''];

try {
    // Check if the database connection is valid
    if (!$conn) {
        throw new Exception("Database connection failed.");
    }

    if (isset($_GET['user_id'])) {
        $userId = (int)$_GET['user_id'];

        // Prepare and execute a statement to fetch all relevant user data
        // All columns from the 'users' table are now selected, with 'bar_code' listed near the top.
$sql = "SELECT user_id, bar_code, first_name, middle_name, last_name, birthdate, sex, civil_status, email, cellphone_number,  house_number, street, area, religion, status, meralco_bill_attachment, rented_proof_attachment, created_at, password, user_role, password_token, token_expiry FROM users WHERE user_id = ?";        $stmt = $conn->prepare($sql);
        
        if ($stmt === false) {
            throw new Exception('Failed to prepare statement: ' . $conn->error);
        }

        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $user_data = $result->fetch_assoc();
            $response['user'] = $user_data;
        } else {
            $response['error'] = 'User not found.';
        }
        $stmt->close();
    } else {
        $response['error'] = 'User ID not provided.';
    }

} catch (Exception $e) {
    $response['error'] = 'An error occurred on the server: ' . $e->getMessage();
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}

echo json_encode($response);
?>
