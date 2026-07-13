<?php
/**
 * Register New Packaging Material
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

$page_title = "Register Packaging Material";
$errors = [];

// PROCESS FORM SUBMISSION (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $errors[] = "Security token mismatch. Action denied.";
    } else {
        // Collect inputs
        $code              = strtoupper(trim($_POST['code'] ?? ''));
        $packaging_name    = trim($_POST['packaging_name'] ?? '');
        $unit_type         = trim($_POST['unit_type'] ?? 'Chests');
        $min_stock_level   = intval($_POST['min_stock_level'] ?? 10);
        $initial_stock     = intval($_POST['initial_stock'] ?? 0);
        
        // Server validation
        if (empty($code)) $errors[] = "Item code is required (e.g. PKG-BAG-10KG).";
        if (empty($packaging_name)) $errors[] = "Packaging item name is required.";
        if (empty($unit_type)) $errors[] = "Please specify the unit type.";
        if ($min_stock_level < 0) $errors[] = "Minimum stock level threshold cannot be negative.";
        if ($initial_stock < 0) $errors[] = "Initial quantity in stock cannot be negative.";
        
        // Code uniqueness check
        if (!empty($code)) {
            try {
                $check_stmt = $db->prepare("SELECT COUNT(*) FROM packaging WHERE code = :code");
                $check_stmt->execute([':code' => $code]);
                if ($check_stmt->fetchColumn() > 0) {
                    $errors[] = "A packaging material with code '{$code}' already exists.";
                }
            } catch (PDOException $e) {
                error_log("Failed to verify packaging code uniqueness: " . $e->getMessage());
            }
        }
        
        // Execute Insertion
        if (empty($errors)) {
            $db->beginTransaction();
            try {
                // A. Insert Packaging configuration
                $insert_query = "INSERT INTO packaging (code, packaging_name, quantity_in_stock, unit_type, min_stock_level) 
                                 VALUES (:code, :packaging_name, 0, :unit_type, :min_stock_level)"; // Start at 0, updated by ledger transaction
                $insert_stmt = $db->prepare($insert_query);
                $insert_stmt->execute([
                    ':code'            => $code,
                    ':packaging_name'  => $packaging_name,
                    ':unit_type'       => $unit_type,
                    ':min_stock_level' => $min_stock_level
                ]);
                
                $packaging_id = $db->lastInsertId();
                
                // B. If initial stock is greater than 0, write transaction to ledger
                if ($initial_stock > 0) {
                    $stock_query = "INSERT INTO stock (stock_type, packaging_id, transaction_type, quantity, reference_id, remarks) 
                                    VALUES ('packaging', :packaging_id, 'in', :quantity, 'INIT-STOCK', 'Initial packaging stock configuration.')";
                    $stock_stmt = $db->prepare($stock_query);
                    $stock_stmt->execute([
                        ':packaging_id' => $packaging_id,
                        ':quantity'     => $initial_stock
                    ]);
                }
                
                $db->commit();
                
                // Log activity
                logActivity($db, 'Packaging Created', 'Registered new packaging item: ' . $packaging_name . ' (' . $code . ') with initial stock ' . $initial_stock . '.');
                
                $_SESSION['success_message'] = "Packaging material {$packaging_name} successfully registered!";
                header("Location: index.php");
                exit();
                
            } catch (PDOException $e) {
                $db->rollBack();
                error_log("Failed to create packaging material: " . $e->getMessage());
                $errors[] = "Transaction failed to execute. Database error: " . $e->getMessage();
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
                <h3 class="fw-bold mb-1 text-success">Configure New Packaging</h3>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/index.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="index.php">Inventory</a></li>
                        <li class="breadcrumb-item active" aria-current="page">New Packaging</li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="row g-4">
            <!-- Form Card -->
            <div class="col-12 col-lg-8">
                <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px;">
                    <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">Packaging Specification Form</h5>
                    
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

                    <form action="" method="POST" id="pkgForm" class="needs-validation" novalidate>
                        <?php echo csrfInput(); ?>
                        
                        <div class="row g-3">
                            <!-- Code -->
                            <div class="col-md-6">
                                <label for="code" class="form-label fw-semibold">Item Reference Code</label>
                                <input type="text" name="code" id="code" class="form-control" 
                                       placeholder="E.g., PKG-CHEST-50KG" 
                                       value="<?php echo isset($_POST['code']) ? sanitize($_POST['code']) : ''; ?>" required>
                                <div class="invalid-feedback">Enter a unique item reference code.</div>
                            </div>
                            
                            <!-- Name -->
                            <div class="col-md-6">
                                <label for="packaging_name" class="form-label fw-semibold">Packaging Name</label>
                                <input type="text" name="packaging_name" id="packaging_name" class="form-control" 
                                       placeholder="E.g., Large Wooden Tea Chest (50kg)" 
                                       value="<?php echo isset($_POST['packaging_name']) ? sanitize($_POST['packaging_name']) : ''; ?>" required>
                                <div class="invalid-feedback">Enter the packaging name.</div>
                            </div>
                            
                            <!-- Unit Type -->
                            <div class="col-md-4">
                                <label for="unit_type" class="form-label fw-semibold">Stock Unit Type</label>
                                <select name="unit_type" id="unit_type" class="form-select" required>
                                    <option value="Chests" selected>Chests</option>
                                    <option value="Sacks">Sacks</option>
                                    <option value="Packets">Packets</option>
                                    <option value="Bags">Bags</option>
                                </select>
                                <div class="invalid-feedback">Choose the unit type.</div>
                            </div>

                            <!-- Min Stock Alert Limit -->
                            <div class="col-md-4">
                                <label for="min_stock_level" class="form-label fw-semibold">Minimum Stock Alert Limit</label>
                                <input type="number" name="min_stock_level" id="min_stock_level" class="form-control" 
                                       placeholder="10" value="<?php echo isset($_POST['min_stock_level']) ? intval($_POST['min_stock_level']) : '10'; ?>" required>
                                <div class="invalid-feedback">Minimum limit must be 0 or greater.</div>
                            </div>

                            <!-- Initial Stock -->
                            <div class="col-md-4">
                                <label for="initial_stock" class="form-label fw-semibold">Initial Stock Quantity</label>
                                <input type="number" name="initial_stock" id="initial_stock" class="form-control" 
                                       placeholder="0" value="<?php echo isset($_POST['initial_stock']) ? intval($_POST['initial_stock']) : '0'; ?>" required>
                                <div class="invalid-feedback">Enter starting quantity (use 0 for none).</div>
                            </div>
                        </div>

                        <!-- Submission Actions -->
                        <div class="mt-4 border-top pt-3 d-flex justify-content-end gap-2">
                            <a href="index.php" class="btn btn-outline-secondary px-4">Cancel</a>
                            <button type="submit" class="btn btn-success px-4">
                                <i class="fa-solid fa-save me-1"></i> Register Material
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Context Helper Card -->
            <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm p-4 bg-success text-white" style="border-radius: 12px; height: 100%;">
                    <h5 class="fw-bold mb-3 border-bottom border-white-20 pb-2"><i class="fa-solid fa-circle-info"></i> Packaging Alerts</h5>
                    <p class="small text-white-80">Adding a new packaging configuration allows you to track structural container items used to package finished bulk tea for delivery.</p>
                    <p class="small text-white-80 mb-0">The <strong>Minimum Stock Level</strong> trigger flags warning signs in the top navigation panel notifications whenever quantities in stock drop below this value, alerting Store Keepers to purchase replacements.</p>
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
    const form = document.getElementById('pkgForm');
    form.addEventListener('submit', function(event) {
        if (!form.checkValidity()) {
            event.preventDefault();
            event.stopPropagation();
        }
        form.classList.add('was-validated');
    }, false);
});
</script>
