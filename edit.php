<?php
/**
 * Edit Leaf Collection Record
 * Tea Factory Management System
 */

// Load security sessions and database connection
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Enforce role access control
requireRoles(['Admin', 'Factory Manager', 'Weighing Clerk']);

// Instantiate DB connection
$database = new Database();
$db = $database->getConnection();

$page_title = "Edit Collection";
$errors = [];

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// ----------------------------------------------------
// 1. FETCH CURRENT RECORD DETAILS
// ----------------------------------------------------
try {
    $col_stmt = $db->prepare("SELECT * FROM leaf_collection WHERE id = :id LIMIT 1");
    $col_stmt->execute([':id' => $id]);
    $collection = $col_stmt->fetch();
    
    if (!$collection) {
        $_SESSION['error_message'] = "Error: Leaf collection record not found.";
        header("Location: index.php");
        exit();
    }
    
    // Prevent editing of Approved or Paid records to maintain financial integrity
    if ($collection['status'] !== 'Pending') {
        $_SESSION['error_message'] = "Error: Approved or Paid collection records cannot be modified.";
        header("Location: index.php");
        exit();
    }
} catch (PDOException $e) {
    error_log("Failed to fetch collection for editing: " . $e->getMessage());
    $_SESSION['error_message'] = "Database error. Please try again.";
    header("Location: index.php");
    exit();
}

// ----------------------------------------------------
// 2. FETCH DROP-DOWN SELECTORS DATA
// ----------------------------------------------------
try {
    // Active Farmers
    $farmers_stmt = $db->query("SELECT id, farmer_code, full_name, estate_name FROM farmer WHERE status = 'Active' OR id = " . intval($collection['farmer_id']) . " ORDER BY full_name ASC");
    $farmers = $farmers_stmt->fetchAll();
    
    // Active Tea Grades
    $grades_stmt = $db->query("SELECT id, code, grade_name FROM tea_grade ORDER BY code ASC");
    $grades = $grades_stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Failed to fetch dropdown inputs: " . $e->getMessage());
    $farmers = [];
    $grades = [];
}

// ----------------------------------------------------
// 3. PROCESS FORM SUBMISSION (POST)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $errors[] = "Security token mismatch. Action denied.";
    } else {
        // Collect inputs
        $farmer_id            = intval($_POST['farmer_id'] ?? 0);
        $collected_date      = trim($_POST['collected_date'] ?? '');
        $leaf_grade_id       = intval($_POST['leaf_grade_id'] ?? 0);
        $gross_weight        = floatval($_POST['gross_weight'] ?? 0);
        $water_deduction_pct  = floatval($_POST['water_deduction_pct'] ?? 0);
        $leaves_deduction_pct = floatval($_POST['leaves_deduction_pct'] ?? 0);
        $rate_per_kg         = floatval($_POST['rate_per_kg'] ?? 0);
        
        // Server validation
        if (empty($farmer_id)) $errors[] = "Please select a registered farmer.";
        if (empty($collected_date)) $errors[] = "Collection date is required.";
        if (empty($leaf_grade_id)) $errors[] = "Please select the leaf grade.";
        if ($gross_weight <= 0) $errors[] = "Gross weight must be greater than 0 kg.";
        if ($water_deduction_pct < 0 || $water_deduction_pct >= 100) $errors[] = "Water deduction percentage must be between 0% and 99.9%.";
        if ($leaves_deduction_pct < 0 || $leaves_deduction_pct >= 100) $errors[] = "Leaves deduction percentage must be between 0% and 99.9%.";
        if (($water_deduction_pct + $leaves_deduction_pct) >= 100) $errors[] = "Total deductions percentage cannot exceed 100%.";
        if ($rate_per_kg <= 0) $errors[] = "Payment rate must be greater than Rs. 0.00.";

        if (empty($errors)) {
            // Calculate weights and amounts securely on server
            $total_deductions_pct = $water_deduction_pct + $leaves_deduction_pct;
            $net_weight = $gross_weight * (1 - ($total_deductions_pct / 100));
            $net_amount = $net_weight * $rate_per_kg;

            try {
                $query = "UPDATE leaf_collection SET 
                            farmer_id = :farmer_id, 
                            collected_date = :collected_date, 
                            gross_weight = :gross_weight, 
                            water_deduction_pct = :water_deduction_pct, 
                            leaves_deduction_pct = :leaves_deduction_pct, 
                            net_weight = :net_weight, 
                            leaf_grade_id = :leaf_grade_id, 
                            rate_per_kg = :rate_per_kg, 
                            net_amount = :net_amount 
                          WHERE id = :id AND status = 'Pending'"; // Double check status in query
                
                $stmt = $db->prepare($query);
                $stmt->execute([
                    ':farmer_id'            => $farmer_id,
                    ':collected_date'       => $collected_date,
                    ':gross_weight'         => $gross_weight,
                    ':water_deduction_pct'  => $water_deduction_pct,
                    ':leaves_deduction_pct' => $leaves_deduction_pct,
                    ':net_weight'           => $net_weight,
                    ':leaf_grade_id'        => $leaf_grade_id,
                    ':rate_per_kg'          => $rate_per_kg,
                    ':net_amount'           => $net_amount,
                    ':id'                   => $id
                ]);

                // Create activity log
                logActivity($db, 'Collection Updated', 'Updated collection details for ' . $collection['collection_code'] . ' (Net: ' . number_format($net_weight, 2) . 'kg).');

                $_SESSION['success_message'] = "Collection record updated successfully!";
                header("Location: index.php");
                exit();

            } catch (PDOException $e) {
                error_log("Failed to update leaf collection: " . $e->getMessage());
                $errors[] = "Database update error: " . $e->getMessage();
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
                <h3 class="fw-bold mb-1 text-warning">Edit Leaf Collection</h3>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/index.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="index.php">Leaf Collection</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Edit Record</li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="row g-4">
            <!-- Form Card -->
            <div class="col-12 col-lg-8">
                <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px;">
                    <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">Modify Collection Voucher #<?php echo sanitize($collection['collection_code']); ?></h5>
                    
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

                    <form action="" method="POST" id="collectionForm" class="needs-validation" novalidate>
                        <?php echo csrfInput(); ?>
                        
                        <div class="row g-3">
                            <!-- Collection Code (Disabled View) -->
                            <div class="col-md-6">
                                <label class="form-label fw-semibold text-muted">Voucher Code (Unchangeable)</label>
                                <input type="text" class="form-control bg-light fw-bold text-dark" value="<?php echo sanitize($collection['collection_code']); ?>" readonly>
                            </div>
                            
                            <!-- Date -->
                            <div class="col-md-6">
                                <label for="collected_date" class="form-label fw-semibold">Collection Date</label>
                                <input type="date" name="collected_date" id="collected_date" class="form-control" 
                                       value="<?php echo sanitize($collection['collected_date']); ?>" required>
                                <div class="invalid-feedback">Please choose the collection date.</div>
                            </div>
                            
                            <!-- Farmer Select -->
                            <div class="col-md-6">
                                <label for="farmer_id" class="form-label fw-semibold">Farmer Supplier</label>
                                <select name="farmer_id" id="farmer_id" class="form-select" required>
                                    <option value="" disabled>-- Search & Choose Farmer --</option>
                                    <?php foreach ($farmers as $farmer): ?>
                                        <option value="<?php echo $farmer['id']; ?>" 
                                                data-estate="<?php echo sanitize($farmer['estate_name']); ?>"
                                                <?php echo ($collection['farmer_id'] == $farmer['id']) ? 'selected' : ''; ?>>
                                            <?php echo sanitize($farmer['full_name'] . ' (' . $farmer['farmer_code'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback">Please select a farmer.</div>
                            </div>

                            <!-- Estate Name (Read Only Dynamic Value) -->
                            <div class="col-md-6">
                                <label class="form-label fw-semibold text-muted">Estate / Route Location</label>
                                <input type="text" id="estate_display" class="form-control bg-light" placeholder="Select farmer to load location" readonly>
                            </div>

                            <!-- Leaf Grade Select -->
                            <div class="col-md-6">
                                <label for="leaf_grade_id" class="form-label fw-semibold">Leaf Grade</label>
                                <select name="leaf_grade_id" id="leaf_grade_id" class="form-select" required>
                                    <option value="" disabled>-- Select Grade --</option>
                                    <?php foreach ($grades as $grade): ?>
                                        <option value="<?php echo $grade['id']; ?>"
                                                <?php echo ($collection['leaf_grade_id'] == $grade['id']) ? 'selected' : ''; ?>>
                                            <?php echo sanitize($grade['grade_name'] . ' (' . $grade['code'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback">Please select a grade.</div>
                            </div>

                            <!-- Rate per KG -->
                            <div class="col-md-6">
                                <label for="rate_per_kg" class="form-label fw-semibold">Rate per KG (LKR)</label>
                                <div class="input-group">
                                    <span class="input-group-text">Rs.</span>
                                    <input type="number" step="0.01" name="rate_per_kg" id="rate_per_kg" class="form-control calc-trigger" 
                                           value="<?php echo number_format($collection['rate_per_kg'], 2, '.', ''); ?>" required>
                                    <div class="invalid-feedback">Please enter the payout rate.</div>
                                </div>
                            </div>

                            <h6 class="fw-bold text-success mt-4 mb-2 border-bottom pb-2"><i class="fa-solid fa-weight-scale"></i> Scale Weights & Deductions</h6>

                            <!-- Gross Weight -->
                            <div class="col-md-4">
                                <label for="gross_weight" class="form-label fw-semibold">Gross Weight (kg)</label>
                                <div class="input-group">
                                    <input type="number" step="0.01" name="gross_weight" id="gross_weight" class="form-control calc-trigger" 
                                           value="<?php echo number_format($collection['gross_weight'], 2, '.', ''); ?>" placeholder="0.00" required>
                                    <span class="input-group-text">kg</span>
                                    <div class="invalid-feedback">Gross weight is required.</div>
                                </div>
                            </div>

                            <!-- Water Deduction % -->
                            <div class="col-md-4">
                                <label for="water_deduction_pct" class="form-label fw-semibold">Water Deduction (%)</label>
                                <div class="input-group">
                                    <input type="number" step="0.1" name="water_deduction_pct" id="water_deduction_pct" class="form-control calc-trigger" 
                                           value="<?php echo number_format($collection['water_deduction_pct'], 1, '.', ''); ?>" min="0" max="99" required>
                                    <span class="input-group-text">%</span>
                                    <div class="invalid-feedback">Enter 0 or valid percentage.</div>
                                </div>
                            </div>

                            <!-- Leaves Deduction % -->
                            <div class="col-md-4">
                                <label for="leaves_deduction_pct" class="form-label fw-semibold">Leaves Deduction (%)</label>
                                <div class="input-group">
                                    <input type="number" step="0.1" name="leaves_deduction_pct" id="leaves_deduction_pct" class="form-control calc-trigger" 
                                           value="<?php echo number_format($collection['leaves_deduction_pct'], 1, '.', ''); ?>" min="0" max="99" required>
                                    <span class="input-group-text">%</span>
                                    <div class="invalid-feedback">Enter 0 or valid percentage.</div>
                                </div>
                            </div>
                        </div>

                        <!-- Submission Actions -->
                        <div class="mt-4 border-top pt-3 d-flex justify-content-end gap-2">
                            <a href="index.php" class="btn btn-outline-secondary px-4">Cancel</a>
                            <button type="submit" class="btn btn-warning px-4">
                                <i class="fa-solid fa-save me-1"></i> Update Voucher
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Real-time calculation widget card -->
            <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm p-4 bg-success text-white" style="border-radius: 12px; height: 100%;">
                    <h5 class="fw-bold mb-4 border-bottom border-white-20 pb-2"><i class="fa-solid fa-calculator"></i> Live calculations</h5>
                    
                    <div class="mb-4">
                        <small class="text-white-50 d-block uppercase tracking-wider mb-1" style="font-size: 0.75rem;">Supplier Farmer</small>
                        <h6 class="fw-bold text-white fs-6" id="calc_farmer_name">No Farmer Selected</h6>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-6">
                            <small class="text-white-50 d-block mb-1" style="font-size: 0.75rem;">Gross Weight</small>
                            <h5 class="fw-bold text-white my-0" id="calc_gross">0.00 kg</h5>
                        </div>
                        <div class="col-6">
                            <small class="text-white-50 d-block mb-1" style="font-size: 0.75rem;">Total Deductions</small>
                            <h5 class="fw-bold text-warning my-0" id="calc_deductions">0.0 %</h5>
                        </div>
                    </div>

                    <div class="mb-4 p-3 bg-white-10 rounded">
                        <small class="text-white-50 d-block uppercase tracking-wider mb-1" style="font-size: 0.75rem;">Credited Net Weight</small>
                        <h3 class="fw-bold text-white mb-0" id="calc_net">0.00 kg</h3>
                    </div>

                    <div class="mb-4">
                        <small class="text-white-50 d-block mb-1" style="font-size: 0.75rem;">Payment Rate</small>
                        <h5 class="fw-bold text-white mb-0" id="calc_rate">Rs. 0.00</h5>
                    </div>

                    <div class="border-top border-white-20 pt-3">
                        <small class="text-white-50 d-block uppercase tracking-wider mb-1" style="font-size: 0.75rem;">Net Payout Amount</small>
                        <h2 class="fw-bold text-warning my-0" id="calc_payout">Rs. 0.00</h2>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- Incorporate layout footer script dependencies -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

<!-- Custom Farmer script bindings & dynamic calculation -->
<script>
$(document).ready(function() {
    
    // Bootstrap form validation
    const form = document.getElementById('collectionForm');
    form.addEventListener('submit', function(event) {
        if (!form.checkValidity()) {
            event.preventDefault();
            event.stopPropagation();
        }
        form.classList.add('was-validated');
    }, false);

    // 1. Dynamic estate location mapping on farmer change
    $('#farmer_id').on('change', function() {
        const selectedOption = $(this).find('option:selected');
        const estate = selectedOption.data('estate');
        const name = selectedOption.text().trim();
        
        if (estate) {
            $('#estate_display').val(estate);
            $('#calc_farmer_name').text(name);
        } else {
            $('#estate_display').val('');
            $('#calc_farmer_name').text('No Farmer Selected');
        }
    }).trigger('change');

    // 2. Real-time calculations listener
    $('.calc-trigger').on('input change', function() {
        calculateVoucher();
    });
    
    // Initial run
    calculateVoucher();

    function calculateVoucher() {
        const gross = parseFloat($('#gross_weight').val()) || 0;
        const water = parseFloat($('#water_deduction_pct').val()) || 0;
        const leaves = parseFloat($('#leaves_deduction_pct').val()) || 0;
        const rate = parseFloat($('#rate_per_kg').val()) || 0;

        const totalDeductionsPct = water + leaves;
        const netWeight = gross * (1 - (totalDeductionsPct / 100));
        const netAmount = netWeight * rate;

        // Populate calculator widget
        $('#calc_gross').text(gross.toFixed(2) + ' kg');
        $('#calc_deductions').text(totalDeductionsPct.toFixed(1) + ' %');
        $('#calc_net').text(netWeight.toFixed(2) + ' kg');
        $('#calc_rate').text('Rs. ' + rate.toFixed(2));
        $('#calc_payout').text('Rs. ' + netAmount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    }
});
</script>
