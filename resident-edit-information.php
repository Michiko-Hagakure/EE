<?php
// Display all types of errors
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Include the database connection file
include 'db.php';

// Include PHPMailer classes
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

// Get user_id from URL
$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

if ($user_id <= 0) {
    die("Invalid access. Please use the link from your email.");
}

// Fetch user data
$sql = "SELECT * FROM users WHERE user_id = ? AND status = 'returned'";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

if (!$user) {
    die("User not found or registration has not been returned for revision.");
}

// Decode fields_to_revise from the fields_to_revise column (JSON format)
$fields_to_revise = json_decode($user['fields_to_revise'], true);
if (!is_array($fields_to_revise)) {
    $fields_to_revise = [];
}

// Map field labels to database column names
$field_mapping = [
    'First Name' => 'first_name',
    'Middle Name' => 'middle_name',
    'Last Name' => 'last_name',
    'Suffix' => 'suffix',
    'Birthdate' => 'birthdate',
    'Email' => 'email',
    'Cellphone Number' => 'cellphone_number',
    'House Number' => 'house_number',
    'Street' => 'street',
    'Area' => 'area',
    'Residency Status' => 'residency_status',
    'Proof of Residency Attachment' => 'meralco_bill_attachment',
    'Rented Proof Attachment' => 'rented_proof_attachment'
];

// Define a list of religions for the dropdown
$religions = [
    'ROMAN CATHOLIC', 'ISLAM', 'IGLESIA NI CRISTO', 'PROTESTANT (VARIOUS DENOMINATIONS)',
    'SEVENTH-DAY ADVENTIST', 'JEHOVAH\'S WITNESSES', 'BAPTIST', 'METHODIST',
    'EVANGELICAL', 'PENTECOSTAL', 'MORMON (LDS)', 'BUDDHIST', 'HINDU',
    'AGNOSTIC', 'ATHEIST', 'OTHER CHRISTIAN', 'OTHER NON-CHRISTIAN', 'NO RELIGION'
];

// Define available areas
$areas = ['AREA 1', 'AREA 2', 'AREA 3', 'AREA 4', 'AREA 5', 'AREA 6'];

$success_message = '';
$error_message = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn->begin_transaction();
    
    try {
        // Build UPDATE query dynamically based on editable fields
        $update_fields = [];
        $params = [];
        $types = '';
        
        foreach ($fields_to_revise as $field_label) {
            if (isset($field_mapping[$field_label])) {
                $db_column = $field_mapping[$field_label];
                
                // Handle file uploads
                if ($field_label === 'Proof of Residency Attachment' && isset($_FILES['meralco_bill_attachment']) && $_FILES['meralco_bill_attachment']['error'] === 0) {
                    $file = $_FILES['meralco_bill_attachment'];
                    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                    $new_filename = uniqid() . '.' . $extension;
                    $upload_path = 'uploads/' . $new_filename;
                    
                    if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                        $update_fields[] = "meralco_bill_attachment = ?";
                        $params[] = $new_filename;
                        $types .= 's';
                    }
                } elseif ($field_label === 'Rented Proof Attachment' && isset($_FILES['rented_proof_attachment']) && $_FILES['rented_proof_attachment']['error'] === 0) {
                    $file = $_FILES['rented_proof_attachment'];
                    $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                    $new_filename = uniqid() . '.' . $extension;
                    $upload_path = 'uploads/' . $new_filename;
                    
                    if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                        $update_fields[] = "rented_proof_attachment = ?";
                        $params[] = $new_filename;
                        $types .= 's';
                    }
                } else {
                    // Handle regular fields
                    if (isset($_POST[$db_column])) {
                        $update_fields[] = "$db_column = ?";
                        $params[] = $_POST[$db_column];
                        
                        // Determine type
                        if ($db_column === 'cellphone_number') {
                            $types .= 'i';
                        } else {
                            $types .= 's';
                        }
                    }
                }
            }
        }
        
        // Update status back to pending and set is_resubmit flag
        $update_fields[] = "status = 'pending'";
        $update_fields[] = "fields_to_revise = NULL";
        $update_fields[] = "is_resubmit = 1";
        
        if (!empty($update_fields)) {
            $sql_update = "UPDATE users SET " . implode(', ', $update_fields) . " WHERE user_id = ?";
            $types .= 'i';
            $params[] = $user_id;
            
            $stmt_update = $conn->prepare($sql_update);
            $stmt_update->bind_param($types, ...$params);
            $stmt_update->execute();
            
            if ($stmt_update->affected_rows > 0) {
                // Get updated user data
                $sql_user = "SELECT first_name, middle_name, last_name, email FROM users WHERE user_id = ?";
                $stmt_user = $conn->prepare($sql_user);
                $stmt_user->bind_param("i", $user_id);
                $stmt_user->execute();
                $user_data = $stmt_user->get_result()->fetch_assoc();
                
                // Get all staff and admin emails
                $sql_staff_admin = "SELECT email, first_name FROM users WHERE user_role IN ('staff', 'admin') AND status = 'approved'";
                $result_staff_admin = $conn->query($sql_staff_admin);
                
                if ($result_staff_admin && $result_staff_admin->num_rows > 0) {
                    $mail = new PHPMailer(true);
                    
                    try {
                        // SMTP Settings
                        $mail->isSMTP();
                        $mail->Host       = 'smtp.gmail.com';
                        $mail->SMTPAuth   = true;
                        $mail->Username   = 'lgu1.infrastructureutilities@gmail.com';
                        $mail->Password   = 'kpyv rwvp tmxw zvoq';
                        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                        $mail->Port       = 587;
                        
                        $mail->setFrom('lgu1.infrastructureutilities@gmail.com', 'Barangay Capri System');
                        
                        // Add all staff and admin as recipients
                        while ($staff = $result_staff_admin->fetch_assoc()) {
                            $mail->addAddress($staff['email'], $staff['first_name']);
                        }
                        
                        $mail->isHTML(true);
                        $mail->Subject = 'Resubmitted Registration - ' . $user_data['first_name'] . ' ' . $user_data['last_name'];
                        
                        $full_name = trim($user_data['first_name'] . ' ' . $user_data['middle_name'] . ' ' . $user_data['last_name']);
                        $review_link = "http://localhost/capri/manage-resident.php?tab=pending";
                        
                        $mail->Body = "
                            <div style='font-family: Arial, sans-serif; padding: 20px; color: #333;'>
                                <h2 style='color: #2563eb;'>Registration Resubmitted</h2>
                                <p>A resident has resubmitted their registration after making the requested revisions.</p>
                                
                                <div style='background: #f3f4f6; border-left: 5px solid #2563eb; padding: 15px; margin: 20px 0;'>
                                    <strong>Resident Details:</strong>
                                    <p style='margin: 5px 0;'><strong>Name:</strong> {$full_name}</p>
                                    <p style='margin: 5px 0;'><strong>Email:</strong> {$user_data['email']}</p>
                                    <p style='margin: 5px 0;'><strong>User ID:</strong> {$user_id}</p>
                                </div>
                                
                                <p>Please review the updated registration in the pending section.</p>
                                
                                <div style='text-align: center; margin: 30px 0;'>
                                    <a href='{$review_link}' style='display: inline-block; background: #2563eb; color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; font-weight: bold;'>Review Registration</a>
                                </div>
                                
                                <p style='color: #6b7280; font-size: 12px; margin-top: 20px;'>
                                    This is an automated notification from the Barangay Capri Registration System.
                                </p>
                            </div>
                        ";
                        
                        $mail->send();
                        $conn->commit();
                        $success_message = "Your registration has been successfully updated and resubmitted for review. Staff and admin have been notified via email.";
                    } catch (Exception $e) {
                        // Even if email fails, commit the update
                        $conn->commit();
                        $success_message = "Your registration has been successfully updated and resubmitted for review. (Note: Email notification could not be sent)";
                    }
                } else {
                    $conn->commit();
                    $success_message = "Your registration has been successfully updated and resubmitted for review.";
                }
            } else {
                $conn->rollback();
                $error_message = "No changes were detected. Please make sure to update the required fields.";
            }
        }
    } catch (Exception $e) {
        $conn->rollback();
        $error_message = "Error updating registration: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Registration - Barangay Capri</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gradient-to-br from-orange-50 to-yellow-50 min-h-screen">
    <div class="container mx-auto px-4 py-8 max-w-4xl">
        <!-- Header -->
        <div class="bg-white rounded-lg shadow-lg p-6 mb-6">
            <div class="flex items-center gap-4">
                <div class="bg-orange-100 p-3 rounded-lg">
                    <i class="fas fa-edit text-orange-600 text-2xl"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-gray-800">Edit Your Registration</h1>
                    <p class="text-gray-600">Update the required fields to resubmit your application</p>
                </div>
            </div>
        </div>

        <?php if ($success_message): ?>
        <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded shadow">
            <div class="flex items-center">
                <i class="fas fa-check-circle mr-3"></i>
                <p><?php echo htmlspecialchars($success_message); ?></p>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($error_message): ?>
        <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded shadow">
            <div class="flex items-center">
                <i class="fas fa-exclamation-circle mr-3"></i>
                <p><?php echo htmlspecialchars($error_message); ?></p>
            </div>
        </div>
        <?php endif; ?>

        <!-- Fields to Revise Notice -->
        <div class="bg-yellow-50 border-l-4 border-yellow-500 p-4 mb-6 rounded shadow">
            <div class="flex items-start">
                <i class="fas fa-info-circle text-yellow-600 mt-1 mr-3"></i>
                <div>
                    <h3 class="font-bold text-yellow-800 mb-2">Fields Requiring Revision:</h3>
                    <?php if (!empty($fields_to_revise)): ?>
                    <ul class="list-disc list-inside text-yellow-700 space-y-1">
                        <?php foreach ($fields_to_revise as $field): ?>
                        <li><?php echo htmlspecialchars($field); ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php else: ?>
                    <p class="text-yellow-700">No specific fields were marked. Please review your entire application.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Edit Form -->
        <form method="POST" enctype="multipart/form-data" class="bg-white rounded-lg shadow-lg p-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                
                <!-- Personal Information Section -->
                <div class="md:col-span-2">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 pb-2 border-b-2 border-orange-500">
                        Personal Information
                    </h2>
                </div>

                <?php 
                function isEditable($field_label, $fields_to_revise) {
                    return in_array($field_label, $fields_to_revise);
                }
                
                function renderField($label, $db_column, $user, $fields_to_revise, $type = 'text', $options = []) {
                    $is_editable = isEditable($label, $fields_to_revise);
                    $value = htmlspecialchars($user[$db_column] ?? '');
                    $disabled = $is_editable ? '' : 'disabled';
                    $bg_class = $is_editable ? 'bg-yellow-50 border-yellow-300' : 'bg-gray-100';
                    
                    echo '<div class="form-group">';
                    echo '<label class="block text-sm font-semibold text-gray-700 mb-2">';
                    echo htmlspecialchars($label);
                    if ($is_editable) {
                        echo ' <span class="text-red-500">*</span>';
                    }
                    echo '</label>';
                    
                    if ($type === 'select') {
                        echo "<select name='$db_column' class='w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-orange-500 focus:outline-none $bg_class' $disabled>";
                        echo "<option value=''>Select...</option>";
                        foreach ($options as $option) {
                            $selected = ($user[$db_column] === $option) ? 'selected' : '';
                            echo "<option value='" . htmlspecialchars($option) . "' $selected>" . htmlspecialchars($option) . "</option>";
                        }
                        echo "</select>";
                    } elseif ($type === 'file') {
                        if (!empty($value)) {
                            echo "<p class='text-sm text-gray-600 mb-2'>Current file: <a href='uploads/$value' target='_blank' class='text-blue-600 hover:underline'>View</a></p>";
                        }
                        if ($is_editable) {
                            echo "<input type='file' name='$db_column' accept='image/*,application/pdf' class='w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-orange-500 focus:outline-none $bg_class'>";
                        }
                    } else {
                        echo "<input type='$type' name='$db_column' value='$value' class='w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-orange-500 focus:outline-none $bg_class' $disabled>";
                    }
                    
                    echo '</div>';
                }
                ?>

                <?php renderField('First Name', 'first_name', $user, $fields_to_revise); ?>
                <?php renderField('Middle Name', 'middle_name', $user, $fields_to_revise); ?>
                <?php renderField('Last Name', 'last_name', $user, $fields_to_revise); ?>
                <?php renderField('Suffix', 'suffix', $user, $fields_to_revise); ?>
                <?php renderField('Birthdate', 'birthdate', $user, $fields_to_revise, 'date'); ?>
                <?php renderField('Sex', 'sex', $user, $fields_to_revise, 'select', ['Male', 'Female']); ?>
                <?php renderField('Civil Status', 'civil_status', $user, $fields_to_revise, 'select', ['Single', 'Married', 'Widowed', 'Separated']); ?>
                <?php renderField('Email', 'email', $user, $fields_to_revise, 'email'); ?>
                <?php renderField('Cellphone Number', 'cellphone_number', $user, $fields_to_revise, 'tel'); ?>
                <?php renderField('Religion', 'religion', $user, $fields_to_revise, 'select', $religions); ?>

                <!-- Address Section -->
                <div class="md:col-span-2 mt-4">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 pb-2 border-b-2 border-orange-500">
                        Address Information
                    </h2>
                </div>

                <?php renderField('House Number', 'house_number', $user, $fields_to_revise); ?>
                <?php renderField('Street', 'street', $user, $fields_to_revise); ?>
                <?php renderField('Area', 'area', $user, $fields_to_revise, 'select', $areas); ?>
                <?php renderField('Residency Status', 'residency_status', $user, $fields_to_revise, 'select', ['Owned', 'Rented']); ?>

                <!-- Documents Section -->
                <div class="md:col-span-2 mt-4">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 pb-2 border-b-2 border-orange-500">
                        Required Documents
                    </h2>
                </div>

                <div class="md:col-span-2">
                    <?php renderField('Proof of Residency Attachment', 'meralco_bill_attachment', $user, $fields_to_revise, 'file'); ?>
                </div>

                <?php if ($user['residency_status'] === 'Rented'): ?>
                <div class="md:col-span-2">
                    <?php renderField('Rented Proof Attachment', 'rented_proof_attachment', $user, $fields_to_revise, 'file'); ?>
                </div>
                <?php endif; ?>

            </div>

            <!-- Submit Button -->
            <div class="mt-8 flex justify-end gap-4">
                <a href="index.php" class="px-6 py-3 bg-gray-300 hover:bg-gray-400 text-gray-800 font-semibold rounded-lg transition">
                    Cancel
                </a>
                <button type="submit" class="px-6 py-3 bg-orange-600 hover:bg-orange-700 text-white font-semibold rounded-lg shadow-lg transition transform hover:scale-105">
                    <i class="fas fa-paper-plane mr-2"></i>
                    Resubmit Registration
                </button>
            </div>
        </form>

        <!-- Help Section -->
        <div class="mt-6 bg-blue-50 border-l-4 border-blue-500 p-4 rounded shadow">
            <div class="flex items-start">
                <i class="fas fa-question-circle text-blue-600 mt-1 mr-3"></i>
                <div>
                    <h3 class="font-bold text-blue-800 mb-2">Need Help?</h3>
                    <p class="text-blue-700 text-sm">
                        If you have any questions about the required revisions, please visit the Barangay Hall 
                        or contact us. Only the highlighted fields can be edited.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Show/hide rented proof attachment based on residency status
        document.addEventListener('DOMContentLoaded', function() {
            const residencyStatus = document.querySelector('select[name="residency_status"]');
            if (residencyStatus) {
                residencyStatus.addEventListener('change', function() {
                    // This would require a page reload to show/hide the rented proof field
                    // For now, we'll just alert the user
                    if (this.value === 'Rented') {
                        alert('If you change to Rented status, you will need to upload a rented proof attachment after submitting.');
                    }
                });
            }
        });
    </script>
</body>
</html>