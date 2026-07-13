<?php
/**
 * Top Navbar Component
 * Tea Factory Management System
 */

// Safe Database query for notifications (if database class/connection is loaded)
$notifications = [];
if (isset($db) && $db instanceof PDO) {
    try {
        // Check for Low Stock warnings
        $low_stock_query = "SELECT COUNT(*) as count FROM packaging WHERE quantity_in_stock <= min_stock_level";
        $stmt_warn = $db->query($low_stock_query);
        $low_pkg_count = $stmt_warn->fetch()['count'] ?? 0;
        
        if ($low_pkg_count > 0) {
            $notifications[] = [
                'icon' => 'fa-triangle-exclamation',
                'class' => 'text-warning',
                'message' => $low_pkg_count . " packaging items are low in stock!"
            ];
        }

        // Check for pending leaf collection approvals (Manager/Admin only)
        if (in_array($_SESSION['role'] ?? '', ['Admin', 'Factory Manager'])) {
            $pending_leaves_query = "SELECT COUNT(*) as count FROM leaf_collection WHERE status = 'Pending'";
            $stmt_leaves = $db->query($pending_leaves_query);
            $pending_leaves_count = $stmt_leaves->fetch()['count'] ?? 0;
            
            if ($pending_leaves_count > 0) {
                $notifications[] = [
                    'icon' => 'fa-leaf',
                    'class' => 'text-success',
                    'message' => $pending_leaves_count . " collection records pending approval"
                ];
            }
        }
    } catch (Exception $e) {
        error_log("Failed to fetch notification status: " . $e->getMessage());
    }
}
?>
<nav class="top-navbar">
    <!-- Left: Toggle Sidebar Button & Title -->
    <div class="d-flex align-items-center">
        <button id="sidebarToggle" class="toggle-btn me-3">
            <i class="fa-solid fa-bars"></i>
        </button>
        <span class="d-none d-md-inline-block text-muted font-weight-500">
            <?php echo date('l, F j, Y'); ?>
        </span>
    </div>
    
    <!-- Right: Notifications & User Profile -->
    <div class="d-flex align-items-center gap-3">
        
        <!-- Notifications Dropdown -->
        <div class="dropdown">
            <button class="btn btn-link text-success position-relative p-1" type="button" id="notifDropdown" data-bs-toggle="dropdown" aria-expanded="false" style="text-decoration: none;">
                <i class="fa-regular fa-bell fa-lg"></i>
                <?php if (count($notifications) > 0): ?>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.65rem; padding: 0.25em 0.5em;">
                        <?php echo count($notifications); ?>
                    </span>
                <?php endif; ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 py-2" aria-labelledby="notifDropdown" style="width: 280px; font-size: 0.9rem;">
                <li class="dropdown-header border-bottom pb-2">System Notifications</li>
                <?php if (count($notifications) > 0): ?>
                    <?php foreach ($notifications as $notif): ?>
                        <li>
                            <a class="dropdown-item py-2 d-flex align-items-start gap-2" href="#">
                                <i class="fa-solid <?php echo $notif['icon']; ?> <?php echo $notif['class']; ?> mt-1"></i>
                                <span class="text-wrap"><?php echo sanitize($notif['message']); ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                <?php else: ?>
                    <li class="py-3 text-center text-muted">
                        <i class="fa-regular fa-circle-check text-success fa-2x mb-2 d-block"></i>
                        No alerts or pending tasks!
                    </li>
                <?php endif; ?>
            </ul>
        </div>

        <!-- User Options Dropdown -->
        <div class="dropdown">
            <div class="user-profile dropdown-toggle" id="userMenu" data-bs-toggle="dropdown" aria-expanded="false">
                <div class="text-end d-none d-sm-inline-block">
                    <h6 class="mb-0 fw-semibold text-dark" style="font-size: 0.9rem;"><?php echo sanitize($_SESSION['full_name'] ?? 'User'); ?></h6>
                    <small class="text-muted" style="font-size: 0.75rem;"><?php echo sanitize($_SESSION['role'] ?? 'Staff'); ?></small>
                </div>
                <img src="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/assets/images/user_placeholder.png" 
                     onerror="this.src='https://ui-avatars.com/api/?name=<?php echo urlencode($_SESSION['full_name'] ?? 'User'); ?>&background=0f5132&color=fff';" 
                     alt="Profile Picture">
            </div>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 py-2 mt-2" aria-labelledby="userMenu">
                <li class="px-3 py-2 border-bottom mb-2">
                    <h6 class="mb-0 fw-bold"><?php echo sanitize($_SESSION['full_name'] ?? 'User'); ?></h6>
                    <small class="text-muted"><?php echo sanitize($_SESSION['email'] ?? 'user@email.com'); ?></small>
                </li>
                <?php if (($_SESSION['role'] ?? '') === 'Admin'): ?>
                    <li>
                        <a class="dropdown-item py-2" href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/settings.php">
                            <i class="fa-solid fa-gears text-muted me-2"></i> System Settings
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item py-2" href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/activity_log.php">
                            <i class="fa-solid fa-history text-muted me-2"></i> Audit Trails
                        </a>
                    </li>
                <?php endif; ?>
                <li>
                    <a class="dropdown-item py-2 text-danger" href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/authentication/logout.php">
                        <i class="fa-solid fa-right-from-bracket me-2"></i> Log Out
                    </a>
                </li>
            </ul>
        </div>
        
    </div>
</nav>
