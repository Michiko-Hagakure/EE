<?php

$servername = "localhost:3307";
$username = "root";
$password = ""; 
$dbname = "ener_nova_capri"; 

// Create database connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    // In a production environment, you would log this error instead of displaying it.
    die("Connection failed: " . $conn->connect_error);
}
?>
