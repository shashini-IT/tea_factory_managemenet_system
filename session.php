<?php
/**
 * Session Management & Security Utilities
 * Tea Factory Management System
 */

// Start session securely if not already started
if (session_status() === PHP_SESSION_NONE) {
    // Force HttpOnly on session cookies to mitigate XSS-based session hijacking
    ini_set('session.cookie_httponly', 1);
    
    // Enable secure session cookie if running on HTTPS
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
        ini_set('session.cookie_secure', 1);
    }
    
    // Mitigate session identifier being passed in URLs
    ini_set('session.use_only_cookies', 1);
    
    session_start();
}

/**
 * Sanitize output strings for preventing Cross-Site Scripting (XSS)
 * @param mixed $data
 * @return mixed
 */
function sanitize($data) {
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }
    return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8');
}

/**
 * Generate CSRF Token for form verification
 * @return string
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF Token
 * @param string|null $token
 * @return bool
 */
function validateCSRFToken($token) {
    if (!isset($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Render a hidden CSRF token input field
 * @return string
 */
function csrfInput() {
    return '<input type="hidden" name="csrf_token" value="' . sanitize(generateCSRFToken()) . '">';
}

/**
 * Check if user is logged in
 * @return bool
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

/**
 * Enforce authentication. Redirects to login if session is empty.
 */
function requireLogin() {
    if (!isLoggedIn()) {
        // Try to identify relative path to redirect correctly
        $redirectUrl = "/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/authentication/login.php";
        header("Location: " . $redirectUrl);
        exit();
    }
}

/**
 * Require specific user roles to view the requested page.
 * @param array|string $allowed_roles
 */
function requireRoles($allowed_roles) {
    requireLogin();
    if (!is_array($allowed_roles)) {
        $allowed_roles = [$allowed_roles];
    }
    if (!in_array($_SESSION['role'], $allowed_roles)) {
        $_SESSION['error_message'] = "Unauthorized access! You do not have permissions to access that page.";
        header("Location: /TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/index.php");
        exit();
    }
}

/**
 * Log activity in activity_log table for auditing
 * @param PDO $db Connection resource
 * @param string $action Log category/action type
 * @param string|null $details Specific details of action
 */
function logActivity($db, $action, $details = null) {
    $user_id = $_SESSION['user_id'] ?? null;
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    
    try {
        $query = "INSERT INTO activity_log (user_id, action, details, ip_address) VALUES (:user_id, :action, :details, :ip_address)";
        $stmt = $db->prepare($query);
        $stmt->execute([
            ':user_id' => $user_id,
            ':action' => $action,
            ':details' => $details,
            ':ip_address' => $ip_address
        ]);
    } catch (PDOException $e) {
        error_log("Failed to log activity: " . $e->getMessage());
    }
}

/**
 * Fetch and clear flash messages using SweetAlert2 script format
 * @return string
 */
function getFlashMessages() {
    $html = "";
    if (isset($_SESSION['success_message'])) {
        $msg = addslashes($_SESSION['success_message']);
        $html .= "<script>
            document.addEventListener('DOMContentLoaded', function() {
                Swal.fire({
                    icon: 'success',
                    title: 'Success!',
                    text: '{$msg}',
                    timer: 3000,
                    confirmButtonColor: '#198754'
                });
            });
        </script>";
        unset($_SESSION['success_message']);
    }
    if (isset($_SESSION['error_message'])) {
        $msg = addslashes($_SESSION['error_message']);
        $html .= "<script>
            document.addEventListener('DOMContentLoaded', function() {
                Swal.fire({
                    icon: 'error',
                    title: 'Error!',
                    text: '{$msg}',
                    timer: 4000,
                    confirmButtonColor: '#dc3545'
                });
            });
        </script>";
        unset($_SESSION['error_message']);
    }
    return $html;
}
?>
