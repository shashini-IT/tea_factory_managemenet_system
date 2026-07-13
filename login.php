<?php
/**
 * Secure Login Portal
 * Tea Factory Management System
 */

// Load session security and DB connection
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Redirect to dashboard if session already active
if (isLoggedIn()) {
    header("Location: /TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/index.php");
    exit();
}

$error_message = '';

// Handle authentication request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    // 1. Verify CSRF Token
    if (!validateCSRFToken($csrf_token)) {
        $error_message = 'CSRF security token mismatch. Request denied.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');
        
        // 2. Validate Inputs
        if (empty($username) || empty($password)) {
            $error_message = 'Please enter both your Username and Password.';
        } else {
            // Establish Connection
            $database = new Database();
            $db = $database->getConnection();
            
            try {
                // 3. Query User using Prepared Statement
                $query = "SELECT * FROM admin WHERE username = :username LIMIT 1";
                $stmt = $db->prepare($query);
                $stmt->execute([':username' => $username]);
                $user = $stmt->fetch();
                
                if ($user) {
                    // Check user status
                    if ($user['status'] !== 'Active') {
                        $error_message = 'Your account has been deactivated. Please contact the administrator.';
                    } 
                    // 4. Verify password against secure hash
                    else if (password_verify($password, $user['password'])) {
                        // 5. Establish Session state
                        $_SESSION['user_id']   = $user['id'];
                        $_SESSION['username']  = $user['username'];
                        $_SESSION['role']      = $user['role'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['email']     = $user['email'];
                        
                        // Update Last Login timestamp
                        $login_update = "UPDATE admin SET last_login = NOW() WHERE id = :id";
                        $update_stmt = $db->prepare($login_update);
                        $update_stmt->execute([':id' => $user['id']]);
                        
                        // Write to Activity Logs
                        logActivity($db, 'Login Success', 'User ' . $user['username'] . ' successfully logged into the system.');
                        
                        // Set Flash success message and redirect
                        $_SESSION['success_message'] = 'Welcome back, ' . $user['full_name'] . '!';
                        header("Location: /TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/index.php");
                        exit();
                    } else {
                        $error_message = 'Invalid username or password.';
                        logActivity($db, 'Login Failed', 'Failed login attempt for username: ' . $username);
                    }
                } else {
                    $error_message = 'Invalid username or password.';
                }
            } catch (PDOException $e) {
                error_log("Login Query Exception: " . $e->getMessage());
                $error_message = 'An internal system error occurred. Please try again later.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Bio Tea ERP</title>
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    
    <!-- Custom CSS -->
    <link href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/assets/css/style.css" rel="stylesheet">
</head>
<body class="login-body">

    <div class="login-card">
        <!-- Login Card Header with Logo -->
        <div class="login-header">
            <img src="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/assets/images/logo.png" alt="Bio Tea ERP Logo" onerror="this.style.display='none'">
            <h4 class="mb-0">BIO TEA CEYLON</h4>
            <small class="text-white-50 uppercase tracking-wide">Enterprise Resource Planning</small>
        </div>
        
        <div class="login-form-container">
            <h5 class="text-center text-dark mb-4">Secure Officer Sign In</h5>
            
            <!-- Error Notifications -->
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger d-flex align-items-center gap-2 alert-dismissible fade show" role="alert">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <div><?php echo sanitize($error_message); ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <form action="" method="POST" class="needs-validation" novalidate>
                <!-- CSRF Token -->
                <?php echo csrfInput(); ?>
                
                <!-- Username -->
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light text-muted">
                            <i class="fa-solid fa-user"></i>
                        </span>
                        <input type="text" name="username" id="username" class="form-control" placeholder="Enter username" required autofocus autocomplete="username">
                        <div class="invalid-feedback">Please enter your username.</div>
                    </div>
                </div>
                
                <!-- Password -->
                <div class="mb-4">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light text-muted">
                            <i class="fa-solid fa-lock"></i>
                        </span>
                        <input type="password" name="password" id="password" class="form-control" placeholder="Enter password" required autocomplete="current-password">
                        <div class="invalid-feedback">Please enter your password.</div>
                    </div>
                </div>
                
                <!-- Submit -->
                <button type="submit" class="btn btn-primary-green w-100 py-2 mb-3">
                    <i class="fa-solid fa-right-to-bracket me-2"></i> Authenticate
                </button>
            </form>
            
            <div class="text-center mt-3 pt-3 border-top">
                <small class="text-muted">
                    Forgot details? Please contact the Project Supervisor or Systems Admin.
                </small>
            </div>
        </div>
    </div>

    <!-- Script imports for alert dismissals -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/assets/js/main.js"></script>
</body>
</html>
