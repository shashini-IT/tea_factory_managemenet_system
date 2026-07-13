<?php
/**
 * Sidebar Navigation Component
 * Role-Based Access Control Lists
 * Tea Factory Management System
 */

// Check if helper check function exists
if (!function_exists('isLoggedIn')) {
    include_once __DIR__ . '/session.php';
}

$current_role = $_SESSION['role'] ?? '';
$current_page = basename($_SERVER['PHP_SELF']);
?>
<div id="sidebar">
    <div class="sidebar-brand">
        <img src="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/assets/images/logo.png" alt="Bio Tea Logo">
        <h5>Bio Tea ERP</h5>
    </div>
    
    <div class="nav-list">
        <!-- Dashboard (Visible to all) -->
        <a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/index.php" 
           class="nav-link <?php echo ($current_page == 'index.php' && strpos($_SERVER['REQUEST_URI'], '/dashboard/') !== false) ? 'active' : ''; ?>">
            <i class="fa-solid fa-chart-line"></i>
            <span>Dashboard</span>
        </a>

        <!-- FARMER MANAGEMENT MODULE -->
        <?php if (in_array($current_role, ['Admin', 'Factory Manager', 'Weighing Clerk', 'Accountant'])): ?>
            <div class="nav-header">Farmers</div>
            <a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/farmers/index.php" 
               class="nav-link <?php echo (strpos($_SERVER['REQUEST_URI'], '/farmers/') !== false) ? 'active' : ''; ?>">
                <i class="fa-solid fa-users"></i>
                <span>Farmer Profiles</span>
            </a>
        <?php endif; ?>

        <!-- GREEN LEAF COLLECTION MODULE -->
        <?php if (in_array($current_role, ['Admin', 'Factory Manager', 'Weighing Clerk'])): ?>
            <div class="nav-header">Leaf Collection</div>
            <a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/leaf_collection/index.php" 
               class="nav-link <?php echo (strpos($_SERVER['REQUEST_URI'], '/leaf_collection/') !== false) ? 'active' : ''; ?>">
                <i class="fa-solid fa-leaf"></i>
                <span>Daily Collection</span>
            </a>
        <?php endif; ?>

        <!-- PRODUCTION MODULE -->
        <?php if (in_array($current_role, ['Admin', 'Factory Manager', 'Production Officer'])): ?>
            <div class="nav-header">Manufacturing</div>
            <a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/production/index.php" 
               class="nav-link <?php echo (strpos($_SERVER['REQUEST_URI'], '/production/') !== false) ? 'active' : ''; ?>">
                <i class="fa-solid fa-industry"></i>
                <span>Production Batches</span>
            </a>
        <?php endif; ?>

        <!-- STOCK MANAGEMENT MODULE -->
        <?php if (in_array($current_role, ['Admin', 'Factory Manager', 'Production Officer', 'Store Keeper'])): ?>
            <div class="nav-header">Warehouse & Stock</div>
            <a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/inventory/index.php" 
               class="nav-link <?php echo (strpos($_SERVER['REQUEST_URI'], '/inventory/') !== false) ? 'active' : ''; ?>">
                <i class="fa-solid fa-boxes-stacked"></i>
                <span>Inventory Ledger</span>
            </a>
        <?php endif; ?>

        <!-- SALES MODULE -->
        <?php if (in_array($current_role, ['Admin', 'Factory Manager', 'Accountant'])): ?>
            <div class="nav-header">Sales Operations</div>
            <a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/sales/index.php" 
               class="nav-link <?php echo (strpos($_SERVER['REQUEST_URI'], '/sales/') !== false) ? 'active' : ''; ?>">
                <i class="fa-solid fa-file-invoice-dollar"></i>
                <span>Invoices & Sales</span>
            </a>
        <?php endif; ?>

        <!-- EMPLOYEE & PAYROLL MODULE -->
        <?php if (in_array($current_role, ['Admin', 'Accountant'])): ?>
            <div class="nav-header">Human Resources</div>
            <a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/employee/index.php" 
               class="nav-link <?php echo (strpos($_SERVER['REQUEST_URI'], '/employee/') !== false) ? 'active' : ''; ?>">
                <i class="fa-solid fa-user-tie"></i>
                <span>Employee Registry</span>
            </a>
            <a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/payroll/index.php" 
               class="nav-link <?php echo (strpos($_SERVER['REQUEST_URI'], '/payroll/') !== false) ? 'active' : ''; ?>">
                <i class="fa-solid fa-wallet"></i>
                <span>Payroll & OT</span>
            </a>
        <?php endif; ?>

        <!-- REPORTS MODULE -->
        <?php if (in_array($current_role, ['Admin', 'Factory Manager', 'Accountant'])): ?>
            <div class="nav-header">Analytics</div>
            <a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/reports/index.php" 
               class="nav-link <?php echo (strpos($_SERVER['REQUEST_URI'], '/reports/') !== false) ? 'active' : ''; ?>">
                <i class="fa-solid fa-file-export"></i>
                <span>Exportable Reports</span>
            </a>
        <?php endif; ?>
        
        <!-- SYSTEM LOGS & SETTINGS -->
        <?php if ($current_role === 'Admin'): ?>
            <div class="nav-header">System</div>
            <a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/activity_log.php" 
               class="nav-link <?php echo ($current_page == 'activity_log.php') ? 'active' : ''; ?>">
                <i class="fa-solid fa-clock-rotate-left"></i>
                <span>Audit Logs</span>
            </a>
            <a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/settings.php" 
               class="nav-link <?php echo ($current_page == 'settings.php') ? 'active' : ''; ?>">
                <i class="fa-solid fa-gears"></i>
                <span>Configuration</span>
            </a>
        <?php endif; ?>
    </div>
    
    <!-- Quick Logout Section -->
    <div class="p-3 border-top border-white-10 text-center">
        <small class="text-white-50 d-block mb-2">Logged in as: <strong><?php echo sanitize($_SESSION['username'] ?? 'User'); ?></strong></small>
        <span class="badge bg-success badge-role mb-3"><?php echo sanitize($current_role); ?></span>
        <a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/authentication/logout.php" class="btn btn-sm btn-outline-danger w-100">
            <i class="fa-solid fa-right-from-bracket"></i> Logout
        </a>
    </div>
</div>
