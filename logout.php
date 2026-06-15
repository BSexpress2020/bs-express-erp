<?php
// logout.php
require_once __DIR__ . '/includes/config.php'; // For BASE_URL and session_start
require_once __DIR__ . '/includes/functions.php'; // For redirect

// Unset all of the session variables.
$_SESSION = array();

// If it's desired to kill the session, also delete the session cookie.
// Note: This will destroy the session, and not just the session data!
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Finally, destroy the session.
session_destroy();

redirect(BASE_URL . 'pages/login.php?status=loggedout');
?>