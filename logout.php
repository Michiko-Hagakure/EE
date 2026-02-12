<?php
// Start the session to access and manipulate session data
session_start();

// Unset all of the session variables. This clears the session but keeps it active.
// We are clearing the data, but not destroying the session itself yet.
$_SESSION = array();

// To be sure that the session is destroyed, we also destroy the session cookie.
// This is important for a complete and secure logout.
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Finally, destroy the session. This deletes the session file on the server.
session_destroy();

// Redirect the user to the login page after a successful logout.
header("Location: login.php");
exit();
?>
