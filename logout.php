<?php
/**
 * Logout Controller
 * Tea Factory Management System
 */

// Load session utility
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

if (isLoggedIn()) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        // Log logout action in activity log
        logActivity($db, 'Logout Success', 'User ' . $_SESSION['username'] . ' logged out of session.');
    } catch (Exception $e) {
        error_log("Failed logging logout event: " . $e->getMessage());
    }
}

// Unset all session variables
$_SESSION = array();

// Destroy session cookie if set
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), 
        '', 
        time() - 42000,
        $params["path"], 
        $params["domain"],
        $params["secure"], 
        $params["httponly"]
    );
}

// Destroy the server-side session data
session_destroy();

// Redirect to the login screen
header("Location: /TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/authentication/login.php");
exit();
?>
