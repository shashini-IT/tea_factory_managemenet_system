<?php
/**
 * Manual Stock Transaction / Adjustment Form
 * Tea Factory Management System
 */

// Load security sessions and database connection
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Enforce login and role check
requireRoles(['Admin', 'Factory Manager', 'Production Officer', 'Store Keeper']);

// Instantiate DB connection
$database = new Database();
$db = $database->getConnection();

$page_title = "Log Stock Adjustment";
$errors = [];

// ----------------------------------------------------
// 1. FETCH TEA GRADES & PACKAGING ITEMS FOR DROPDOWN
// ----------------------------------------------------
try {
    $tea_stmt = $db->query("SELECT id, code, grade_name, current_stock FROM tea_grade ORDER BY code ASC");
    $tea_grades = $tea_stmt->fetchAll();
    
    $pkg_stmt = $db->query("SELECT id, code, packaging_name, quantity_in_stock, unit_type FROM packaging ORDER BY code ASC");
    $packaging_items = $pkg_stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Failed to fetch stock options: " . $e->getMessage());
    $tea_grades = [];
    $packaging_items = [];
}

// ----------------------------------------------------
// 2. PROCESS FORM SUBMISSION (POST)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $errors[] = "Security token mismatch. Action denied.";
    } else {
        // Collect inputs
        $stock_type       = trim($_POST['stock_type'] ?? '');
        $tea_grade_id     = isset($_POST['tea_grade_id']) ? intval($_POST['tea_grade_id']) : null;
        $packaging_id     = isset($_POST['packaging_id']) ? intval($_POST['packaging_id']) : null;
        $transaction_type = trim($_POST['transaction_type'] ?? '');
        $quantity         = floatval($_POST['quantity'] ?? 0);
        $reference_id     = trim($_POST['reference_id'] ?? '');
        $remarks          = trim($_POST['remarks'] ?? '');
        
        // Basic Server Validation
        if (!in_array($stock_type, ['tea', 'packaging'])) $errors[] = "Please select a valid Stock Type.";
        if ($stock_type === 'tea' && empty($tea_grade_id)) $errors[] = "Please select a Tea Grade.";
        if ($stock_type === 'packaging' && empty($packaging_id)) $errors[] = "Please select a Packaging Item.";
        if (!in_array($transaction_type, ['in', 'out'])) $errors[] = "Please select Transaction Type (IN or OUT).";
        if ($quantity <= 0) $errors[] = "Quantity must be greater than 0.";
        
        // Stock level validation for OUT transactions
        if (empty($errors) && $transaction_type === 'out') {
            try {
                if ($stock_type === 'tea') {
                    $check_stmt = $db->prepare("SELECT grade_name, current_stock FROM tea_grade WHERE id = :id LIMIT 1");
                    $check_stmt->execute([':id' => $tea_grade_id]);
                    $item = $check_stmt->fetch();
                    if ($item && $quantity > $item['current_stock']) {
                        $errors[] = "Error: Insufficient stock available. Graded Tea '{$item['grade_name']}' currently has only " . number_format($item['current_stock'], 2) . " kg in stock.";
                    }
                } else {
                    $check_stmt = $db->prepare("SELECT packaging_name, quantity_in_stock FROM packaging WHERE id = :id LIMIT 1");
                    $check_stmt->execute([':id' => $packaging_id]);
                    $item = $check_stmt->fetch();
                    if ($item && $quantity > $item['quantity_in_stock']) {
                        $errors[] = "Error: Insufficient stock available. Packaging '{$item['packaging_name']}' currently has only " . intval($item['quantity_in_stock']) . " units in stock.";
                    }
                }
            } catch (PDOException $e) {
                error_log("Failed to verify stock levels: " . $e->getMessage());
                $errors[] = "Database verification failure. Try again.";
            }
        }
        
        // Execute Insertion
        if (empty($errors)) {
            try {
                $query = "INSERT INTO stock 
                            (stock_type, tea_grade_id, packaging_id, transaction_type, quantity, reference_id, remarks) 
                          VALUES 
                            (:stock_type, :tea_grade_id, :packaging_id, :transaction_type, :quantity, :reference_id, :remarks)";
                
                $stmt = $db->prepare($query);
                $stmt->execute([
                    ':stock_type'       => $stock_type,
                    ':tea_grade_id'     => $stock_type === 'tea' ? $tea_grade_id : null,
                    ':packaging_id'     => $stock_type === 'packaging' ? $packaging_id : null,
                    ':transaction_type' => $transaction_type,
                    ':quantity'         => $quantity,
                    ':reference_id'     => $reference_id,
                    ':remarks'          => $remarks
                ]);
                
                // Get item code and name for logging
                if ($stock_type === 'tea') {
                    $log_details = "Manual Adjustment (" . strtoupper($transaction_type) . "): " . number_format($quantity, 2) . " kg on Grade ID: " . $tea_grade_id;
                } else {
                    $log_details = "Manual Adjustment (" . strtoupper($transaction_type) . "): " . intval($quantity) . " units on Packaging ID: " . $packaging_id;
                }
                logActivity($db, 'Stock Adjusted', $log_details . ' (Ref: ' . $reference_id . ').');
                
                $_SESSION['success_message'] = "Stock transaction successfully saved!";
                header("Location: index.php");
                exit();
                
            } catch (PDOException $e) {
                error_log("Failed to insert stock transaction: " . $e->getMessage());
                $errors[] = "Database write error occurred: " . $e->getMessage();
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
                <h3 class="fw-bold mb-1 text-success">Log Stock Adjustment</h3>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/index.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="index.php">Inventory</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Log Transaction</li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="row g-4">
            <!-- Form Card -->
            <div class="col-12 col-lg-8">
                <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px;">
                    <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">Manual Transaction Registry</h5>
                    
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

                    <form action="" method="POST" id="adjustmentForm" class="needs-validation" novalidate>
                        <?php echo csrfInput(); ?>
                        
                        <div class="row g-3">
                            <!-- Stock Type Selector -->
                            <div class="col-md-6">
                                <label for="stock_type" class="form-label fw-semibold">Inventory Category</label>
                                <select name="stock_type" id="stock_type" class="form-select" required>
                                    <option value="" disabled selected>-- Select Category --</option>
                                    <option value="tea" <?php echo (isset($_POST['stock_type']) && $_POST['stock_type'] === 'tea') ? 'selected' : ''; ?>>Graded Tea Product</option>
                                    <option value="packaging" <?php echo (isset($_POST['stock_type']) && $_POST['stock_type'] === 'packaging') ? 'selected' : ''; ?>>Packaging Materials</option>
                                </select>
                                <div class="invalid-feedback">Please select stock category.</div>
                            </div>
                            
                            <!-- Transaction Direction -->
                            <div class="col-md-6">
                                <label for="transaction_type" class="form-label fw-semibold">Transaction Direction</label>
                                <select name="transaction_type" id="transaction_type" class="form-select" required>
                                    <option value="" disabled selected>-- Select Direction --</option>
                                    <option value="in" <?php echo (isset($_POST['transaction_type']) && $_POST['transaction_type'] === 'in') ? 'selected' : ''; ?>>Inward (Addition / Purchase / Stocking)</option>
                                    <option value="out" <?php echo (isset($_POST['transaction_type']) && $_POST['transaction_type'] === 'out') ? 'selected' : ''; ?>>Outward (Spillage / Damaged / Manual Issuing)</option>
                                </select>
                                <div class="invalid-feedback">Please choose transaction direction.</div>
                            </div>

                            <!-- Graded Tea dropdown (shown only if tea) -->
                            <div class="col-md-6 d-none" id="tea_selection_div">
                                <label for="tea_grade_id" class="form-label fw-semibold">Tea Grade Item</label>
                                <select name="tea_grade_id" id="tea_grade_id" class="form-select item-selector">
                                    <option value="" disabled selected>-- Choose Tea Grade --</option>
                                    <?php foreach ($tea_grades as $tea): ?>
                                        <option value="<?php echo $tea['id']; ?>" 
                                                data-stock="<?php echo $tea['current_stock']; ?>"
                                                data-unit="kg">
                                            <?php echo sanitize($tea['grade_name'] . ' (' . $tea['code'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback">Select tea grade.</div>
                            </div>

                            <!-- Packaging dropdown (shown only if packaging) -->
                            <div class="col-md-6 d-none" id="pkg_selection_div">
                                <label for="packaging_id" class="form-label fw-semibold">Packaging Material Item</label>
                                <select name="packaging_id" id="packaging_id" class="form-select item-selector">
                                    <option value="" disabled selected>-- Choose Packaging Item --</option>
                                    <?php foreach ($packaging_items as $pkg): ?>
                                        <option value="<?php echo $pkg['id']; ?>" 
                                                data-stock="<?php echo $pkg['quantity_in_stock']; ?>"
                                                data-unit="<?php echo sanitize($pkg['unit_type']); ?>">
                                            <?php echo sanitize($pkg['packaging_name'] . ' (' . $pkg['code'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback">Select packaging item.</div>
                            </div>

                            <!-- Current stock display (dynamically loaded) -->
                            <div class="col-md-6">
                                <label class="form-label fw-semibold text-muted">Current Ledger Balance</label>
                                <input type="text" id="balance_display" class="form-control bg-light fw-bold" placeholder="Select item to check balance" readonly>
                            </div>

                            <!-- Quantity -->
                            <div class="col-md-6">
                                <label for="quantity" class="form-label fw-semibold">Adjustment Quantity</label>
                                <div class="input-group">
                                    <input type="number" step="0.01" name="quantity" id="quantity" class="form-control" placeholder="0.00" required>
                                    <span class="input-group-text" id="qty_unit">units</span>
                                    <div class="invalid-feedback">Please enter adjustments quantity.</div>
                                </div>
                            </div>

                            <!-- Reference ID -->
                            <div class="col-md-6">
                                <label for="reference_id" class="form-label fw-semibold">Reference Document / Code</label>
                                <input type="text" name="reference_id" id="reference_id" class="form-control" 
                                       placeholder="E.g., PO-8712, AUDIT-REF-03" required>
                                <div class="invalid-feedback">Reference indicator is required.</div>
                            </div>

                            <!-- Remarks -->
                            <div class="col-md-12">
                                <label for="remarks" class="form-label fw-semibold">Adjustment Remarks / Audit Notes</label>
                                <textarea name="remarks" id="remarks" class="form-control" rows="3" 
                                          placeholder="Explain why this manual inventory adjustment is being logged..." required></textarea>
                                <div class="invalid-feedback">Please describe the purpose of the adjustment.</div>
                            </div>
                        </div>

                        <!-- Submission Actions -->
                        <div class="mt-4 border-top pt-3 d-flex justify-content-end gap-2">
                            <a href="index.php" class="btn btn-outline-secondary px-4">Cancel</a>
                            <button type="submit" class="btn btn-success px-4">
                                <i class="fa-solid fa-save me-1"></i> Register Adjustments
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Side Helper Card -->
            <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm p-4 bg-success text-white" style="border-radius: 12px; height: 100%;">
                    <h5 class="fw-bold mb-4 border-bottom border-white-20 pb-2"><i class="fa-solid fa-shield-halved"></i> Auditing and Security</h5>
                    <p class="small text-white-80">Manual adjustments allow correcting inventory tallies due to physical check audits, spillage, structural damages, or packaging imports.</p>
                    <p class="small text-white-80">Note that outbound adjustments must be verified against current stock levels. The system will restrict manual outward adjustments that lead to negative balances.</p>
                    <p class="small text-white-80 mb-0">Every transaction registered here is permanent. In case of wrong entries, you must create a reversing transaction with clear remarks to maintain transparency in audit trials.</p>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- Incorporate layout footer script dependencies -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

<!-- Form show/hide and balance auto-population scripting -->
<script>
$(document).ready(function() {
    
    // Bootstrap form validation
    const form = document.getElementById('adjustmentForm');
    form.addEventListener('submit', function(event) {
        if (!form.checkValidity()) {
            event.preventDefault();
            event.stopPropagation();
        }
        form.classList.add('was-validated');
    }, false);

    // 1. Dynamic Dropdowns visibility on Stock Type change
    $('#stock_type').on('change', function() {
        const val = $(this).val();
        $('#balance_display').val('');
        $('#quantity').val('');
        
        if (val === 'tea') {
            $('#tea_selection_div').removeClass('d-none');
            $('#tea_grade_id').attr('required', true);
            
            $('#pkg_selection_div').addClass('d-none');
            $('#packaging_id').removeAttr('required').val('');
            
            $('#qty_unit').text('kg');
        } else if (val === 'packaging') {
            $('#pkg_selection_div').removeClass('d-none');
            $('#packaging_id').attr('required', true);
            
            $('#tea_selection_div').addClass('d-none');
            $('#tea_grade_id').removeAttr('required').val('');
            
            $('#qty_unit').text('units');
        }
    }).trigger('change');

    // 2. Population of current ledger balance on item selection
    $('.item-selector').on('change', function() {
        const selectedOption = $(this).find('option:selected');
        const stock = parseFloat(selectedOption.data('stock'));
        const unit = selectedOption.data('unit');
        
        if (!isNaN(stock)) {
            $('#balance_display').val(stock.toLocaleString() + ' ' + unit);
            $('#qty_unit').text(unit);
            
            // Set decimal precision helper (packaging is integers, tea is float)
            if (unit === 'kg') {
                $('#quantity').attr('step', '0.01');
            } else {
                $('#quantity').attr('step', '1');
            }
        } else {
            $('#balance_display').val('');
        }
    });
});
</script>
