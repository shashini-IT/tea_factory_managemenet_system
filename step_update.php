<?php
/**
 * Transition Production Step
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

$page_title = "Advance Batch Stage";
$errors = [];

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// ----------------------------------------------------
// 1. FETCH PRODUCTION BATCH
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
        $_SESSION['error_message'] = "Error: Batch is already completed and cannot be updated.";
        header("Location: index.php");
        exit();
    }
    
    if ($batch['status'] === 'Packing') {
        // Redirect to complete.php directly
        header("Location: complete.php?id=" . $id);
        exit();
    }
    
    // Find active step (end_time IS NULL)
    $step_stmt = $db->prepare("SELECT * FROM production_step WHERE production_id = :production_id AND end_time IS NULL LIMIT 1");
    $step_stmt->execute([':production_id' => $id]);
    $active_step = $step_stmt->fetch();
    
    if (!$active_step) {
        $_SESSION['error_message'] = "Error: Active stage step not found for this batch.";
        header("Location: index.php");
        exit();
    }
    
    // Define steps sequence and find the next stage
    $steps_sequence = ['Withering', 'Rolling', 'Fermentation', 'Drying', 'Sorting', 'Packing'];
    $current_index = array_search($active_step['step_name'], $steps_sequence);
    
    if ($current_index === false || $current_index >= count($steps_sequence) - 1) {
        $_SESSION['error_message'] = "Error: Cannot advance from the current stage.";
        header("Location: index.php");
        exit();
    }
    
    $next_step = $steps_sequence[$current_index + 1];
    
} catch (PDOException $e) {
    error_log("Failed to fetch batch/step details: " . $e->getMessage());
    $_SESSION['error_message'] = "Database query failure. Please try again.";
    header("Location: index.php");
    exit();
}

// ----------------------------------------------------
// 2. PROCESS STEP ADVANCEMENT (POST)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $errors[] = "Security token mismatch. Action denied.";
    } else {
        // Collect inputs
        $weight_out        = floatval($_POST['weight_out'] ?? 0);
        $curr_remarks      = trim($_POST['current_remarks'] ?? '');
        $next_operator     = trim($_POST['next_operator'] ?? '');
        $next_remarks      = trim($_POST['next_remarks'] ?? '');
        
        // Server validation
        if ($weight_out <= 0) $errors[] = "Output weight from current step must be greater than 0 kg.";
        if ($weight_out > $active_step['weight_in'] * 1.05) {
            // Allow minor moisture changes, but flag huge weight increases as data entry error
            $errors[] = "Output weight exceeds input weight (" . number_format($active_step['weight_in'], 2) . " kg) by an unrealistic margin. Please check scale details.";
        }
        if (empty($next_operator)) $errors[] = "Please specify the operator name taking over the next step.";
        
        if (empty($errors)) {
            $db->beginTransaction();
            try {
                // A. Close the active step
                $update_step_query = "UPDATE production_step SET 
                                        end_time = NOW(), 
                                        weight_out = :weight_out, 
                                        remarks = :remarks 
                                      WHERE id = :step_id";
                $update_step_stmt = $db->prepare($update_step_query);
                $update_step_stmt->execute([
                    ':weight_out' => $weight_out,
                    ':remarks'    => $curr_remarks,
                    ':step_id'    => $active_step['id']
                ]);
                
                // B. Insert the next step
                $insert_step_query = "INSERT INTO production_step 
                                        (production_id, step_name, start_time, weight_in, operator_name, remarks) 
                                      VALUES 
                                        (:production_id, :step_name, NOW(), :weight_in, :operator_name, :remarks)";
                $insert_step_stmt = $db->prepare($insert_step_query);
                $insert_step_stmt->execute([
                    ':production_id' => $id,
                    ':step_name'     => $next_step,
                    ':weight_in'     => $weight_out,
                    ':operator_name' => $next_operator,
                    ':remarks'       => $next_remarks
                ]);
                
                // C. Update production status
                $update_prod_query = "UPDATE production SET status = :status WHERE id = :id";
                $update_prod_stmt = $db->prepare($update_prod_query);
                $update_prod_stmt->execute([
                    ':status' => $next_step,
                    ':id'     => $id
                ]);
                
                $db->commit();
                
                // Log activity
                logActivity($db, 'Batch Advanced', 'Batch ' . $batch['batch_number'] . ' advanced from ' . $active_step['step_name'] . ' to ' . $next_step . ' (Weight: ' . number_format($weight_out, 2) . 'kg).');
                
                $_SESSION['success_message'] = "Batch " . $batch['batch_number'] . " successfully advanced to " . $next_step . "!";
                header("Location: index.php");
                exit();
                
            } catch (PDOException $e) {
                $db->rollBack();
                error_log("Failed to advance step: " . $e->getMessage());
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
                <h3 class="fw-bold mb-1 text-success">Advance Processing Stage</h3>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/index.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="index.php">Production</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Advance Step</li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="row g-4">
            <!-- Form Card -->
            <div class="col-12 col-lg-8">
                <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px;">
                    <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-4">
                        <h5 class="fw-bold text-dark mb-0">Batch Stage Update</h5>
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

                    <form action="" method="POST" id="stepForm" class="needs-validation" novalidate>
                        <?php echo csrfInput(); ?>
                        
                        <div class="row g-3">
                            
                            <!-- 1. Close current step section -->
                            <div class="col-12 bg-light p-3 rounded mb-3">
                                <h6 class="fw-bold text-success border-bottom pb-1 mb-3"><i class="fa-solid fa-circle-minus"></i> Step 1: Conclude Current Stage [<?php echo sanitize($active_step['step_name']); ?>]</h6>
                                
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold text-muted">Input Weight In</label>
                                        <div class="input-group">
                                            <input type="text" class="form-control bg-white-50" value="<?php echo number_format($active_step['weight_in'], 2); ?>" readonly>
                                            <span class="input-group-text">kg</span>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="weight_out" class="form-label fw-semibold">Measured Weight Out (kg)</label>
                                        <div class="input-group">
                                            <input type="number" step="0.01" name="weight_out" id="weight_out" class="form-control" 
                                                   value="<?php echo number_format($active_step['weight_in'], 2, '.', ''); ?>" required>
                                            <span class="input-group-text">kg</span>
                                            <div class="invalid-feedback">Measured output weight is required.</div>
                                        </div>
                                    </div>
                                    <div class="col-12">
                                        <label for="current_remarks" class="form-label fw-semibold">Stage Ending Remarks</label>
                                        <input type="text" name="current_remarks" id="current_remarks" class="form-control" 
                                               placeholder="E.g., completed within time limits, moisture levels stable..." 
                                               value="<?php echo isset($_POST['current_remarks']) ? sanitize($_POST['current_remarks']) : ''; ?>">
                                    </div>
                                </div>
                            </div>
                            
                            <!-- 2. Start next step section -->
                            <div class="col-12 border p-3 rounded">
                                <h6 class="fw-bold text-primary border-bottom pb-1 mb-3"><i class="fa-solid fa-circle-plus"></i> Step 2: Initialize Next Stage [<?php echo $next_step; ?>]</h6>
                                
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="next_operator" class="form-label fw-semibold">Next Stage Operator Name</label>
                                        <input type="text" name="next_operator" id="next_operator" class="form-control" 
                                               placeholder="Enter operator full name" 
                                               value="<?php echo isset($_POST['next_operator']) ? sanitize($_POST['next_operator']) : ''; ?>" required>
                                        <div class="invalid-feedback">Next operator name is required.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold text-muted">Next Stage Name</label>
                                        <input type="text" class="form-control bg-light fw-bold text-primary" value="<?php echo $next_step; ?>" readonly>
                                    </div>
                                    <div class="col-12">
                                        <label for="next_remarks" class="form-label fw-semibold">Operator Instructions (Optional)</label>
                                        <input type="text" name="next_remarks" id="next_remarks" class="form-control" 
                                               placeholder="Any special handling notes for the next operator..." 
                                               value="<?php echo isset($_POST['next_remarks']) ? sanitize($_POST['next_remarks']) : ''; ?>">
                                    </div>
                                </div>
                            </div>
                            
                        </div>

                        <!-- Submission Actions -->
                        <div class="mt-4 border-top pt-3 d-flex justify-content-end gap-2">
                            <a href="index.php" class="btn btn-outline-secondary px-4">Cancel</a>
                            <button type="submit" class="btn btn-success px-4">
                                <i class="fa-solid fa-angles-right me-1"></i> Advance to <?php echo $next_step; ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Process Step Helper Widget -->
            <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm p-4 bg-success text-white" style="border-radius: 12px; height: 100%;">
                    <h5 class="fw-bold mb-4 border-bottom border-white-20 pb-2"><i class="fa-solid fa-list-check"></i> Manufacturing stages</h5>
                    
                    <ul class="list-unstyled mb-0" style="font-size: 0.85rem; line-height: 1.8;">
                        <?php foreach ($steps_sequence as $s): 
                            $is_current = ($s === $active_step['step_name']);
                            $is_next = ($s === $next_step);
                            $class = 'text-white-50';
                            $icon = 'fa-regular fa-circle';
                            if ($is_current) {
                                $class = 'text-warning fw-bold';
                                $icon = 'fa-regular fa-circle-play fa-bounce me-1';
                            } else if ($is_next) {
                                $class = 'text-white fw-bold';
                                $icon = 'fa-regular fa-circle-right me-1';
                            } else if (array_search($s, $steps_sequence) < $current_index) {
                                $class = 'text-white-50 text-decoration-line-through';
                                $icon = 'fa-solid fa-circle-check text-white-50';
                            }
                        ?>
                            <li class="<?php echo $class; ?> mb-2">
                                <i class="<?php echo $icon; ?> me-2"></i><?php echo $s; ?>
                            </li>
                        <?php endforeach; ?>
                        <li class="text-white-50 mb-2">
                            <i class="fa-solid fa-box-open me-2"></i>Completed & Stocked
                        </li>
                    </ul>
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
    const form = document.getElementById('stepForm');
    form.addEventListener('submit', function(event) {
        if (!form.checkValidity()) {
            event.preventDefault();
            event.stopPropagation();
        }
        form.classList.add('was-validated');
    }, false);
});
</script>
