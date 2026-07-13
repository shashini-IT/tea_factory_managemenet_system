<?php
/**
 * Complete Manufacturing Batch & Stock Output Graded Tea
 * Tea Factory Management System
 */

// Load security sessions and database connection
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Enforce role access control
requireRoles(['Admin', 'Factory Manager', 'Production Officer']);

// Instantiate DB connection
$database = new Database();
$db = $database->getConnection();

$page_title = "Finalize Batch Output";
$errors = [];

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// ----------------------------------------------------
// 1. FETCH BATCH AND PACKING STEP DETAILS
// ----------------------------------------------------
try {
    $prod_stmt = $db->prepare("SELECT * FROM production WHERE id = :id LIMIT 1");
    $prod_stmt->execute([':id' => $id]);
    $batch = $prod_stmt->fetch();
    
    if (!$batch) {
        $_SESSION['error_message'] = "Error: Production batch not found.";
        header("Location: index.php");
        exit();
    }
    
    if ($batch['status'] === 'Completed') {
        $_SESSION['error_message'] = "Error: Batch has already been completed.";
        header("Location: index.php");
        exit();
    }
    
    if ($batch['status'] !== 'Packing') {
        $_SESSION['error_message'] = "Error: Batch must be in the 'Packing' stage to be finalized.";
        header("Location: index.php");
        exit();
    }
    
    // Find active step (end_time IS NULL)
    $step_stmt = $db->prepare("SELECT * FROM production_step WHERE production_id = :production_id AND end_time IS NULL LIMIT 1");
    $step_stmt->execute([':production_id' => $id]);
    $active_step = $step_stmt->fetch();
    
    if (!$active_step || $active_step['step_name'] !== 'Packing') {
        $_SESSION['error_message'] = "Error: Packing stage records are missing.";
        header("Location: index.php");
        exit();
    }
    
    // Fetch all tea grades to allot weights
    $grades_stmt = $db->query("SELECT id, code, grade_name FROM tea_grade ORDER BY code ASC");
    $grades = $grades_stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Failed to load batch finalization inputs: " . $e->getMessage());
    $_SESSION['error_message'] = "Database query failure. Please try again.";
    header("Location: index.php");
    exit();
}

// ----------------------------------------------------
// 2. PROCESS BATCH COMPLETION (POST)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $errors[] = "Security token mismatch. Action denied.";
    } else {
        // Collect inputs
        $packing_weight_out = floatval($_POST['packing_weight_out'] ?? 0);
        $curr_remarks       = trim($_POST['current_remarks'] ?? '');
        $batch_remarks      = trim($_POST['batch_remarks'] ?? '');
        
        $grade_weights = $_POST['grade_weights'] ?? []; // Array keyed by grade_id
        
        // Server validation
        if ($packing_weight_out <= 0) {
            $errors[] = "Measured output weight from Packing must be greater than 0 kg.";
        }
        
        // Sum the allotted weights of the tea grades
        $total_graded_weight = 0;
        foreach ($grade_weights as $gid => $weight) {
            $w = floatval($weight);
            if ($w < 0) {
                $errors[] = "Grade weights cannot be negative numbers.";
                break;
            }
            $total_graded_weight += $w;
        }
        
        if (empty($errors)) {
            if ($total_graded_weight <= 0) {
                $errors[] = "Please allocate at least one graded tea weight greater than 0 kg.";
            }
            
            // Allow small tolerances but sum of grades must not exceed the packing output
            if ($total_graded_weight > $packing_weight_out * 1.02) {
                $errors[] = "Total graded tea weights (" . number_format($total_graded_weight, 2) . " kg) exceeds the packing output (" . number_format($packing_weight_out, 2) . " kg) by an unrealistic margin.";
            }
            
            if ($total_graded_weight > $batch['total_raw_leaf_weight']) {
                $errors[] = "Yield output cannot exceed total raw leaf input weight (" . number_format($batch['total_raw_leaf_weight'], 2) . " kg).";
            }
        }
        
        if (empty($errors)) {
            $db->beginTransaction();
            try {
                // A. Close the active final Packing step
                $update_step_query = "UPDATE production_step SET 
                                        end_time = NOW(), 
                                        weight_out = :weight_out, 
                                        remarks = :remarks 
                                      WHERE id = :step_id";
                $update_step_stmt = $db->prepare($update_step_query);
                $update_step_stmt->execute([
                    ':weight_out' => $packing_weight_out,
                    ':remarks'    => $curr_remarks,
                    ':step_id'    => $active_step['id']
                ]);
                
                // B. Update production batch record
                $weight_loss = $batch['total_raw_leaf_weight'] - $total_graded_weight;
                $update_prod_query = "UPDATE production SET 
                                        status = 'Completed', 
                                        end_date = CURDATE(), 
                                        net_produced_weight = :net_produced_weight, 
                                        weight_loss = :weight_loss, 
                                        remarks = :remarks 
                                      WHERE id = :id";
                $update_prod_stmt = $db->prepare($update_prod_query);
                $update_prod_stmt->execute([
                    ':net_produced_weight' => $total_graded_weight,
                    ':weight_loss'         => $weight_loss,
                    ':remarks'             => $batch_remarks,
                    ':id'                  => $id
                ]);
                
                // C. Insert transactions into Stock Ledger (Updates tea_grade current_stock automatically via Trigger)
                $stock_query = "INSERT INTO stock (stock_type, tea_grade_id, transaction_type, quantity, batch_number, reference_id, remarks) 
                                VALUES ('tea', :tea_grade_id, 'in', :quantity, :batch_number, :reference_id, :remarks)";
                $stock_stmt = $db->prepare($stock_query);
                
                foreach ($grade_weights as $gid => $weight) {
                    $w = floatval($weight);
                    if ($w > 0) {
                        $stock_stmt->execute([
                            ':tea_grade_id' => intval($gid),
                            ':quantity'     => $w,
                            ':batch_number' => $batch['batch_number'],
                            ':reference_id' => $batch['batch_number'],
                            ':remarks'      => "Graded output from completed production batch: " . $batch['batch_number']
                        ]);
                    }
                }
                
                $db->commit();
                
                // Log activity
                logActivity($db, 'Batch Completed', 'Completed batch ' . $batch['batch_number'] . '. Graded Output: ' . number_format($total_graded_weight, 2) . 'kg (Loss: ' . number_format($weight_loss, 2) . 'kg).');
                
                $_SESSION['success_message'] = "Production batch " . $batch['batch_number'] . " successfully finalized and stock updated!";
                header("Location: index.php");
                exit();
                
            } catch (PDOException $e) {
                $db->rollBack();
                error_log("Failed to finalize production batch: " . $e->getMessage());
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
                <h3 class="fw-bold mb-1 text-success">Finalize Manufacturing Batch</h3>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/index.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="index.php">Production</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Complete Batch</li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="row g-4">
            <!-- Form Card -->
            <div class="col-12 col-lg-8">
                <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px;">
                    <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-4">
                        <h5 class="fw-bold text-dark mb-0">Packing Step Conclude & Graded Stock Allotment</h5>
                        <code class="text-success fw-bold fs-6"><?php echo sanitize($batch['batch_number']); ?></code>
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

                    <form action="" method="POST" id="finalizeForm" class="needs-validation" novalidate>
                        <?php echo csrfInput(); ?>
                        
                        <!-- Step 1: Conclude Packing -->
                        <div class="bg-light p-3 rounded mb-4">
                            <h6 class="fw-bold text-success border-bottom pb-1 mb-3"><i class="fa-solid fa-circle-minus"></i> Step 1: Conclude Packing Stage</h6>
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold text-muted">Intake Weight into Packing</label>
                                    <div class="input-group">
                                        <input type="text" class="form-control bg-white-50" value="<?php echo number_format($active_step['weight_in'], 2); ?>" readonly>
                                        <span class="input-group-text">kg</span>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label for="packing_weight_out" class="form-label fw-semibold">Measured Output Weight (kg)</label>
                                    <div class="input-group">
                                        <input type="number" step="0.01" name="packing_weight_out" id="packing_weight_out" class="form-control check-val-trigger" 
                                               value="<?php echo number_format($active_step['weight_in'], 2, '.', ''); ?>" required>
                                        <span class="input-group-text">kg</span>
                                        <div class="invalid-feedback">Measured packing output weight is required.</div>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <label for="current_remarks" class="form-label fw-semibold">Packing Remarks</label>
                                    <input type="text" name="current_remarks" id="current_remarks" class="form-control" 
                                           placeholder="E.g., packaged in commercial sacks, quality certified..." 
                                           value="<?php echo isset($_POST['current_remarks']) ? sanitize($_POST['current_remarks']) : ''; ?>">
                                </div>
                            </div>
                        </div>
                        
                        <!-- Step 2: Allocate Tea Grades -->
                        <div class="border p-3 rounded mb-4">
                            <h6 class="fw-bold text-primary border-bottom pb-1 mb-3"><i class="fa-solid fa-boxes-stacked"></i> Step 2: Allocate Graded Tea Output Weights</h6>
                            <p class="text-muted small">Input the net weight of finished tea obtained for each grade. The sum of these grades represents the batch's net produced yield.</p>
                            
                            <div class="row g-3">
                                <?php foreach ($grades as $grade): ?>
                                    <div class="col-md-6">
                                        <label for="grade_<?php echo $grade['id']; ?>" class="form-label fw-semibold">
                                            <?php echo sanitize($grade['grade_name'] . ' [' . $grade['code'] . ']'); ?>
                                        </label>
                                        <div class="input-group">
                                            <input type="number" step="0.01" name="grade_weights[<?php echo $grade['id']; ?>]" 
                                                   id="grade_<?php echo $grade['id']; ?>" class="form-control grade-weight check-val-trigger" 
                                                   placeholder="0.00" value="<?php echo isset($grade_weights[$grade['id']]) ? floatval($grade_weights[$grade['id']]) : '0.00'; ?>">
                                            <span class="input-group-text">kg</span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Final Batch remarks -->
                        <div class="mb-3">
                            <label for="batch_remarks" class="form-label fw-semibold">Overall Batch Completion Notes</label>
                            <textarea name="batch_remarks" id="batch_remarks" class="form-control" rows="2" placeholder="Overall review of batch yield, weather, processing conditions, etc..."><?php echo isset($_POST['batch_remarks']) ? sanitize($_POST['batch_remarks']) : ''; ?></textarea>
                        </div>

                        <!-- Submission Actions -->
                        <div class="mt-4 border-top pt-3 d-flex justify-content-end gap-2">
                            <a href="index.php" class="btn btn-outline-secondary px-4">Cancel</a>
                            <button type="submit" class="btn btn-success px-4">
                                <i class="fa-solid fa-square-check me-1"></i> Finalize & Update Stock
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Real-time calculation widget card -->
            <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm p-4 bg-success text-white" style="border-radius: 12px; height: 100%;">
                    <h5 class="fw-bold mb-4 border-bottom border-white-20 pb-2"><i class="fa-solid fa-chart-pie"></i> Yield & Loss Summary</h5>
                    
                    <div class="mb-3">
                        <small class="text-white-50 d-block mb-1" style="font-size: 0.75rem;">Initial Raw Leaf Intake</small>
                        <h5 class="fw-bold text-white my-0"><?php echo number_format($batch['total_raw_leaf_weight'], 2); ?> kg</h5>
                    </div>

                    <div class="mb-3">
                        <small class="text-white-50 d-block mb-1" style="font-size: 0.75rem;">Packing Stage Output</small>
                        <h5 class="fw-bold text-white my-0" id="disp_packing_out">0.00 kg</h5>
                    </div>

                    <div class="mb-3 p-3 bg-white-10 rounded">
                        <small class="text-white-50 d-block uppercase tracking-wider mb-1" style="font-size: 0.75rem;">Total Graded Tea Yield</small>
                        <h3 class="fw-bold text-white mb-0" id="disp_yield">0.00 kg</h3>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-6">
                            <small class="text-white-50 d-block mb-1" style="font-size: 0.75rem;">Process Loss</small>
                            <h5 class="fw-bold text-warning my-0" id="disp_loss">0.00 kg</h5>
                        </div>
                        <div class="col-6">
                            <small class="text-white-50 d-block mb-1" style="font-size: 0.75rem;">Loss Percentage</small>
                            <h5 class="fw-bold text-warning my-0" id="disp_loss_pct">0.0 %</h5>
                        </div>
                    </div>

                    <div id="validation_alert" class="alert alert-danger py-2 small d-none" role="alert">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i> Graded sum exceeds packing output!
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- Incorporate layout footer script dependencies -->
<?php include __DIR__ . '/../includes/footer.php'; ?>

<!-- Real-time yield & loss calculator scripting -->
<script>
$(document).ready(function() {
    
    // Bootstrap form validation
    const form = document.getElementById('finalizeForm');
    form.addEventListener('submit', function(event) {
        if (!form.checkValidity()) {
            event.preventDefault();
            event.stopPropagation();
        }
        form.classList.add('was-validated');
    }, false);

    // Baseline variables
    const rawIntake = <?php echo floatval($batch['total_raw_leaf_weight']); ?>;

    // Trigger calculations
    $('.check-val-trigger').on('input change', function() {
        calculateYield();
    });
    
    calculateYield();

    function calculateYield() {
        const packingOut = parseFloat($('#packing_weight_out').val()) || 0;
        
        let totalGradesWeight = 0;
        $('.grade-weight').each(function() {
            totalGradesWeight += parseFloat($(this).val()) || 0;
        });

        const loss = rawIntake - totalGradesWeight;
        const lossPct = rawIntake > 0 ? (loss / rawIntake) * 100 : 0;

        // UI Displays
        $('#disp_packing_out').text(packingOut.toFixed(2) + ' kg');
        $('#disp_yield').text(totalGradesWeight.toFixed(2) + ' kg');
        $('#disp_loss').text(loss.toFixed(2) + ' kg');
        $('#disp_loss_pct').text(lossPct.toFixed(1) + ' %');

        // Validation Check Display
        if (totalGradesWeight > packingOut) {
            $('#validation_alert').removeClass('d-none');
        } else {
            $('#validation_alert').addClass('d-none');
        }
    }
});
</script>
