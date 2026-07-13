<?php
/**
 * System Audit Trails / Activity Logs
 * Tea Factory Management System
 */

// Load sessions and DB connections
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Access restricted to Admin only
requireRoles('Admin');

// Establish Connection
$database = new Database();
$db = $database->getConnection();

$page_title = "System Activity Logs";

// Handle audit log clearing if requested
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_logs'])) {
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (!validateCSRFToken($csrf_token)) {
        $_SESSION['error_message'] = "Security token mismatch. Action denied.";
    } else {
        try {
            // Keep the last 100 entries to prevent complete data loss, or clear all
            $db->exec("DELETE FROM activity_log WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
            logActivity($db, 'Logs Cleaned', 'Admin purged activity logs older than 30 days.');
            $_SESSION['success_message'] = "Activity logs older than 30 days have been cleared successfully.";
        } catch (PDOException $e) {
            $_SESSION['error_message'] = "Failed to clear logs: " . $e->getMessage();
        }
    }
    header("Location: activity_log.php");
    exit();
}

// Fetch all logs with user names
try {
    $query = "SELECT a.*, u.full_name, u.role 
              FROM activity_log a 
              LEFT JOIN admin u ON a.user_id = u.id 
              ORDER BY a.created_at DESC";
    $stmt = $db->query($query);
    $logs = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Failed to fetch logs: " . $e->getMessage());
    $logs = [];
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper">
    <!-- Navbar Component -->
    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <div class="dashboard-container">
        
        <!-- Breadcrumb & Actions -->
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4">
            <div>
                <h3 class="fw-bold mb-1 text-success">System Audit Logs</h3>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="index.php">Dashboard</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Audit Trails</li>
                    </ol>
                </nav>
            </div>
            
            <div class="mt-2 mt-md-0">
                <form action="" method="POST" onsubmit="return confirm('Are you sure you want to purge logs older than 30 days? This action is irreversible.');">
                    <?php echo csrfInput(); ?>
                    <button type="submit" name="clear_logs" class="btn btn-outline-danger btn-sm">
                        <i class="fa-solid fa-trash-can me-1"></i> Clean Old Logs
                    </button>
                </form>
            </div>
        </div>

        <!-- Logs Container Card -->
        <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px;">
            <div class="table-responsive">
                <table id="logsTable" class="table table-striped table-hover align-middle" style="width:100%; font-size: 0.9rem;">
                    <thead class="table-success">
                        <tr>
                            <th>ID</th>
                            <th>Timestamp</th>
                            <th>User Profile</th>
                            <th>Action Type</th>
                            <th>Details</th>
                            <th>IP Address</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?php echo $log['id']; ?></td>
                                <td class="text-muted"><?php echo sanitize($log['created_at']); ?></td>
                                <td>
                                    <span class="fw-bold"><?php echo sanitize($log['full_name'] ?? 'System'); ?></span><br>
                                    <small class="text-muted" style="font-size: 0.75rem;"><?php echo sanitize($log['role'] ?? 'Automated'); ?></small>
                                </td>
                                <td>
                                    <span class="badge bg-success"><?php echo sanitize($log['action']); ?></span>
                                </td>
                                <td class="text-wrap" style="max-width: 350px;"><?php echo sanitize($log['details']); ?></td>
                                <td>
                                    <code class="text-secondary"><?php echo sanitize($log['ip_address']); ?></code>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<!-- Footer Component -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

<!-- DataTables Initialization -->
<script>
$(document).ready(function() {
    $('#logsTable').DataTable({
        order: [[1, 'desc']], // Sort by timestamp descending by default
        pageLength: 25,
        columnDefs: [
            { targets: [4], orderable: false } // Disable sorting on details
        ],
        language: {
            searchPlaceholder: "Search logs...",
            search: "<i class='fa-solid fa-magnifying-glass text-muted'></i>"
        }
    });
});
</script>
