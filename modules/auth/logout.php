<?php
/**
 * IvoryPOS - Logout
 */

// Load config + functions FIRST so session ini settings are applied
// before the session is started.
require_once __DIR__ . '/../../includes/functions.php';

startSession();

// Log activity before logout
if (isset($_SESSION['user_id'])) {
    logActivity('Logout', 'Auth', 'User logged out');
}

// Clear session data
$_SESSION = array();

// Delete session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Destroy session
session_destroy();

// Start a new session for flash message
session_start();
setFlashMessage('success', 'You have been logged out successfully.');

// Redirect to login
redirect(BASE_URL . '/modules/auth/login.php');