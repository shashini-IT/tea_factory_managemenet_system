<?php
/**
 * Edit Packaging Material Parameters
 * Tea Factory Management System
 */

// Load security sessions and database connection
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Enforce role access control - restricted to Admin and Factory Manager
requireRoles(['Admin', 'Factory Manager']);

// Instantiate DB connection
$database = new Database();
$db = $database->getConnection();

$page_title = "Modify Packaging Alert Thresholds";
$errors = [];

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// FETCH CURRENT PACKAGING DETAILS
try {
    $pkg_stmt = $db->prepare("SELECT * FROM packaging WHERE id = :id LIMIT 1");
    $pkg_stmt->execute([':id' => $id]);
    $packaging = $pkg_stmt->fetch();
    
    if (!$packaging) {
        $_SESSION['error_message'] = "Error: Packaging material item not found.";
        header("Location: index.php");
        exit();
    }
} catch (PDOException $e) {
    error_log("Failed to load packaging details: " . $e->getMessage());
    $_SESSION['error_message'] = "Database query failure. Please try again.";
    header("Location: index.php");
    exit();
}

// PROCESS FORM SUBMISSION (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $errors[] = "Security token mismatch. Action denied.";
    } else {
        // Collect inputs
        $packaging_name  = trim($_POST['packaging_name'] ?? '');
        $unit_type       = trim($_POST['unit_type'] ?? 'Chests');
        $min_stock_level = intval($_POST['min_stock_level'] ?? 10);
        
        // Server validation
        if (empty($packaging_name)) $errors[] = "Packaging item name is required.";
        if (empty($unit_type)) $errors[] = "Please specify the unit type.";
        if ($min_stock_level < 0) $errors[] = "Minimum stock level threshold cannot be negative.";
        
        // Execute Update
        if (empty($errors)) {
            try {
                $query = "UPDATE packaging SET 
                            packaging_name = :packaging_name, 
                            unit_type = :unit_type, 
                            min_stock_level = :min_stock_level 
                          WHERE id = :id";
                
                $stmt = $db->prepare($query);
                $stmt->execute([
                    ':packaging_name'  => $packaging_name,
                    ':unit_type'       => $unit_type,
                    ':min_stock_level' => $min_stock_level,
                    ':id'              => $id
                ]);
                
                // Log activity
                logActivity($db, 'Packaging Updated', 'Updated parameters for packaging ' . $packaging['code'] . ': ' . $packaging_name . ' (Min Stock: ' . $min_stock_level . ').');
                
                $_SESSION['success_message'] = "Packaging material configurations successfully updated!";
                header("Location: index.php");
                exit();
                
            } catch (PDOException $e) {
                error_log("Failed to update packaging: " . $e->getMessage());
                $errors[] = "Database update failure: " . $e->getMessage();
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<!-- Content Wrapper -->
<div id="content-wrapper">
    <!-- Navbar Component -->
    <?php include __DIR__ . '/../includes/navbar.php'; ?>

    <div class="dashboard-container">
        
        <!-- Welcome Info & Breadcrumbs -->
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4">
            <div>
                <h3 class="fw-bold mb-1 text-warning">Edit Packaging Thresholds</h3>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/index.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="index.php">Inventory</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Edit Packaging</li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="row g-4">
            <!-- Form Card -->
            <div class="col-12 col-lg-8">
                <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px;">
                    <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-4">
                        <h5 class="fw-bold text-dark mb-0">Modify Packaging Parameters</h5>
                        <code class="text-success fw-bold fs-6"><?php echo sanitize($packaging['code']); ?></code>
                    </div>
                    
                    <!-- PHP Validation Alerts -->
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0 list-unstyled">
                                <?php foreach ($errors as $err): ?>
                                    <li><i class="fa-solid fa-triangle-exclamation me-2"></i><?php echo sanitize($err); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form action="" method="POST" id="pkgEditForm" class="needs-validation" novalidate>
                        <?php echo csrfInput(); ?>
                        
                        <div class="row g-3">
                            <!-- Code (Read Only) -->
                            <div class="col-md-6">
                                <label class="form-label fw-semibold text-muted">Item Reference Code (Unchangeable)</label>
                                <input type="text" class="form-control bg-light fw-bold text-dark" value="<?php echo sanitize($packaging['code']); ?>" readonly>
                            </div>
                            
                            <!-- Name -->
                            <div class="col-md-6">
                                <label for="packaging_name" class="form-label fw-semibold">Packaging Name</label>
                                <input type="text" name="packaging_name" id="packaging_name" class="form-control" 
                                       value="<?php echo sanitize($packaging['packaging_name']); ?>" required>
                                <div class="invalid-feedback">Enter the packaging name.</div>
                            </div>
                            
                            <!-- Unit Type -->
                            <div class="col-md-6">
                                <label for="unit_type" class="form-label fw-semibold">Stock Unit Type</label>
                                <select name="unit_type" id="unit_type" class="form-select" required>
                                    <option value="Chests" <?php echo ($packaging['unit_type'] === 'Chests') ? 'selected' : ''; ?>>Chests</option>
                                    <option value="Sacks" <?php echo ($packaging['unit_type'] === 'Sacks') ? 'selected' : ''; ?>>Sacks</option>
                                    <option value="Packets" <?php echo ($packaging['unit_type'] === 'Packets') ? 'selected' : ''; ?>>Packets</option>
                                    <option value="Bags" <?php echo ($packaging['unit_type'] === 'Bags') ? 'selected' : ''; ?>>Bags</option>
                                </select>
                                <div class="invalid-feedback">Choose the unit type.</div>
                            </div>

                            <!-- Min Stock Alert Limit -->
                            <div class="col-md-6">
                                <label for="min_stock_level" class="form-label fw-semibold">Minimum Stock Alert Limit</label>
                                <input type="number" name="min_stock_level" id="min_stock_level" class="form-control" 
                                       value="<?php echo intval($packaging['min_stock_level']); ?>" required>
                                <div class="invalid-feedback">Minimum limit must be 0 or greater.</div>
                            </div>
                        </div>

                        <!-- Submission Actions -->
                        <div class="mt-4 border-top pt-3 d-flex justify-content-end gap-2">
                            <a href="index.php" class="btn btn-outline-secondary px-4">Cancel</a>
                            <button type="submit" class="btn btn-warning px-4">
                                <i class="fa-solid fa-save me-1"></i> Update Parameters
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Context Helper Card -->
            <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm p-4 bg-success text-white" style="border-radius: 12px; height: 100%;">
                    <h5 class="fw-bold mb-3 border-bottom border-white-20 pb-2"><i class="fa-solid fa-circle-info"></i> Alert Adjustments</h5>
                    <p class="small text-white-80">Adjusting the minimum stock level immediately affects the warning triggers across the ERP dashboard notifications panel.</p>
                    <p class="small text-white-80 mb-0">Set higher limits for high-demand items to ensure procurement has ample time to order structural container stock from suppliers.</p>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- Incorporate layout footer script dependencies -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

<!-- Form validation scripts -->
<script>
$(document).ready(function() {
    const form = document.getElementById('pkgEditForm');
    form.addEventListener('submit', function(event) {
        if (!form.checkValidity()) {
            event.preventDefault();
            event.stopPropagation();
        }
        form.classList.add('was-validated');
    }, false);
});
</script>
