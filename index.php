<?php
/**
 * IvoryPOS - Main Entry Point
 * 
 * Redirects to login if not authenticated, otherwise to dashboard
 */

// Load config + functions FIRST so session ini settings in config.php
// are applied before the session is started.
require_once __DIR__ . '/includes/functions.php';

startSession();

// If user is logged in and session is valid, go to dashboard
if (isLoggedIn() && validateSession()) {
    redirect(BASE_URL . '/modules/dashboard/index.php');
} else {
    // Clear invalid session data
    if (isset($_SESSION['user_id'])) {
        session_unset();
        session_destroy();
        session_start();
    }
    redirect(BASE_URL . '/modules/auth/login.php');
}