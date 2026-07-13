<?php
/**
 * Generate Employee Payroll Card
 * Tea Factory Management System
 */

// Load session security and DB connection
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Access restricted to Admin and Accountant
requireRoles(['Admin', 'Accountant']);

// Establish Connection
$database = new Database();
$db = $database->getConnection();

$page_title = "Generate Payroll";
$errors = [];

// ----------------------------------------------------
// 1. FETCH ACTIVE EMPLOYEES & SETTINGS
// ----------------------------------------------------
try {
    $emp_stmt = $db->query("SELECT id, employee_code, full_name, basic_salary, designation FROM employee WHERE status = 'Active' ORDER BY full_name ASC");
    $employees = $emp_stmt->fetchAll();
    
    // Load setting defaults
    $epf_emp_pct = 8.00;
    $epf_co_pct = 12.00;
    $etf_co_pct = 3.00;
    
    $settings_stmt = $db->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('epf_employee_pct', 'epf_employer_pct', 'etf_employer_pct')");
    $settings = $settings_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    if (isset($settings['epf_employee_pct'])) $epf_emp_pct = floatval($settings['epf_employee_pct']);
    if (isset($settings['epf_employer_pct'])) $epf_co_pct = floatval($settings['epf_employer_pct']);
    if (isset($settings['etf_employer_pct'])) $etf_co_pct = floatval($settings['etf_employer_pct']);
    
} catch (PDOException $e) {
    error_log("Failed to fetch dependencies for payroll: " . $e->getMessage());
    $employees = [];
}

// ----------------------------------------------------
// 2. PROCESS POST FORM SUBMISSION
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $errors[] = "Security token validation failed. Action denied.";
    } else {
        // Collect inputs
        $employee_id = intval($_POST['employee_id'] ?? 0);
        $month_year  = trim($_POST['month_year'] ?? '');
        $ot_hours    = floatval($_POST['ot_hours'] ?? 0);
        $ot_rate     = floatval($_POST['ot_rate'] ?? 250.00);
        $allowance   = floatval($_POST['allowance'] ?? 0);
        $deductions  = floatval($_POST['deductions'] ?? 0);
        
        // Basic Server Validation
        if (empty($employee_id)) $errors[] = "Please select an employee.";
        if (empty($month_year)) $errors[] = "Please select the payroll month/year.";
        if ($ot_hours < 0) $errors[] = "Overtime hours cannot be negative.";
        if ($ot_rate < 0) $errors[] = "Overtime rate cannot be negative.";
        if ($allowance < 0) $errors[] = "Allowance cannot be negative.";
        if ($deductions < 0) $errors[] = "Deductions cannot be negative.";

        if (empty($errors)) {
            try {
                // Fetch employee basic salary to ensure server-side calculation integrity
                $fetch_stmt = $db->prepare("SELECT basic_salary, full_name, employee_code FROM employee WHERE id = :id LIMIT 1");
                $fetch_stmt->execute([':id' => $employee_id]);
                $emp = $fetch_stmt->fetch();
                
                if ($emp) {
                    $basic_salary = floatval($emp['basic_salary']);
                    
                    // Verify if payroll already generated for this employee & month
                    $dup_stmt = $db->prepare("SELECT COUNT(*) FROM payroll WHERE employee_id = :emp_id AND month_year = :month_year");
                    $dup_stmt->execute([':emp_id' => $employee_id, ':month_year' => $month_year]);
                    if ($dup_stmt->fetchColumn() > 0) {
                        $errors[] = "Payroll has already been generated for {$emp['full_name']} in {$month_year}.";
                    } else {
                        // AUTO-GENERATE PAYROLL CODE
                        $code_stmt = $db->query("SELECT payroll_code FROM payroll ORDER BY id DESC LIMIT 1");
                        $last_pay = $code_stmt->fetch();
                        if ($last_pay) {
                            $last_code = $last_pay['payroll_code'];
                            preg_match('/\d+/', $last_code, $matches);
                            $num = !empty($matches) ? intval($matches[0]) : 0;
                            $next_code = "PAY-" . str_pad($num + 1, 5, "0", STR_PAD_LEFT);
                        } else {
                            $next_code = "PAY-00001";
                        }
                        
                        // Perform calculations
                        $ot_amount    = $ot_hours * $ot_rate;
                        $epf_employee = $basic_salary * ($epf_emp_pct / 100);
                        $epf_employer = $basic_salary * ($epf_co_pct / 100);
                        $etf_employer = $basic_salary * ($etf_co_pct / 100);
                        $net_salary   = $basic_salary + $ot_amount + $allowance - $epf_employee - $deductions;
                        
                        // Insert Record
                        $insert_query = "INSERT INTO payroll 
                                            (payroll_code, employee_id, month_year, basic_salary, ot_hours, ot_rate, ot_amount, allowance, epf_employee, epf_employer, etf_employer, deductions, net_salary, payment_status) 
                                         VALUES 
                                            (:code, :employee_id, :month_year, :basic_salary, :ot_hours, :ot_rate, :ot_amount, :allowance, :epf_employee, :epf_employer, :etf_employer, :deductions, :net_salary, 'Pending')";
                        
                        $stmt = $db->prepare($insert_query);
                        $stmt->execute([
                            ':code'          => $next_code,
                            ':employee_id'   => $employee_id,
                            ':month_year'    => $month_year,
                            ':basic_salary'  => $basic_salary,
                            ':ot_hours'      => $ot_hours,
                            ':ot_rate'       => $ot_rate,
                            ':ot_amount'     => $ot_amount,
                            ':allowance'     => $allowance,
                            ':epf_employee'  => $epf_employee,
                            ':epf_employer'  => $epf_employer,
                            ':etf_employer'  => $etf_employer,
                            ':deductions'    => $deductions,
                            ':net_salary'    => $net_salary
                        ]);
                        
                        // Log activity
                        logActivity($db, 'Payroll Generated', "Generated payroll {$next_code} for {$emp['full_name']} for {$month_year}");
                        
                        $_SESSION['success_message'] = "Payroll generated successfully for {$emp['full_name']}! (Slip #: {$next_code})";
                        header("Location: index.php?month=" . urlencode($month_year));
                        exit();
                    }
                } else {
                    $errors[] = "Selected employee profile does not exist.";
                }
            } catch (PDOException $e) {
                error_log("Database write error during payroll generation: " . $e->getMessage());
                $errors[] = "Failed to save payroll record: Database Conflict.";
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
                <h3 class="fw-bold mb-1 text-success">Generate Employee Payroll</h3>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/index.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="index.php">Payroll</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Generate</li>
                    </ol>
                </nav>
            </div>
            
            <div class="mt-2 mt-md-0">
                <a href="index.php" class="btn btn-outline-secondary">
                    <i class="fa-solid fa-arrow-left me-1"></i> Back to Payroll Directory
                </a>
            </div>
        </div>

        <div class="row">
            <div class="col-12 col-lg-10 col-xl-9 mx-auto">
                
                <!-- Errors banner -->
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger shadow-sm border-0 d-flex flex-column gap-1 mb-4" role="alert">
                        <div class="fw-bold"><i class="fa-solid fa-triangle-exclamation me-2"></i>Errors generating payroll:</div>
                        <ul class="mb-0 ps-4">
                            <?php foreach ($errors as $error): ?>
                                <li><?php echo sanitize($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <div class="row g-4 mb-5">
                    <!-- Left: Form Input -->
                    <div class="col-12 col-md-7">
                        <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px;">
                            <form action="" method="POST" id="payrollForm" class="needs-validation" novalidate>
                                <?php echo csrfInput(); ?>
                                
                                <h5 class="fw-bold text-success mb-4 pb-2 border-bottom">
                                    <i class="fa-solid fa-calculator me-2"></i>Compute Month Earnings
                                </h5>
                                
                                <div class="row g-3">
                                    <!-- Select Employee -->
                                    <div class="col-12">
                                        <label for="employee_id" class="form-label">Employee Name <span class="text-danger">*</span></label>
                                        <select name="employee_id" id="employee_id" class="form-select" required>
                                            <option value="">-- Select Active Employee --</option>
                                            <?php foreach ($employees as $e): ?>
                                                <option value="<?php echo $e['id']; ?>" 
                                                        data-salary="<?php echo floatval($e['basic_salary']); ?>"
                                                        data-code="<?php echo sanitize($e['employee_code']); ?>"
                                                        data-designation="<?php echo sanitize($e['designation']); ?>">
                                                    <?php echo sanitize($e['full_name']); ?> (<?php echo sanitize($e['employee_code']); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="invalid-feedback">Please select an employee.</div>
                                    </div>
                                    
                                    <!-- Month / Year Selector -->
                                    <div class="col-12 col-sm-6">
                                        <label for="month_year" class="form-label">Payroll Month <span class="text-danger">*</span></label>
                                        <input type="month" name="month_year" id="month_year" class="form-control" value="<?php echo date('Y-m'); ?>" max="<?php echo date('Y-m'); ?>" required>
                                        <div class="invalid-feedback">Please select month.</div>
                                    </div>
                                    
                                    <!-- Basic Salary Display (Read-Only) -->
                                    <div class="col-12 col-sm-6">
                                        <label class="form-label text-muted small">Employee Basic Salary</label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light text-muted">Rs.</span>
                                            <input type="text" id="display_basic_salary" class="form-control bg-light fw-bold text-dark text-end" value="0.00" readonly>
                                        </div>
                                    </div>
                                    
                                    <!-- Overtime Hours -->
                                    <div class="col-12 col-sm-6">
                                        <label for="ot_hours" class="form-label">OT Hours</label>
                                        <input type="number" step="0.5" min="0" name="ot_hours" id="ot_hours" class="form-control text-end" value="0.00">
                                    </div>
                                    
                                    <!-- Overtime Rate -->
                                    <div class="col-12 col-sm-6">
                                        <label for="ot_rate" class="form-label">OT Hourly Rate (LKR)</label>
                                        <input type="number" step="1" min="0" name="ot_rate" id="ot_rate" class="form-control text-end" value="250">
                                    </div>

                                    <!-- Allowances -->
                                    <div class="col-12 col-sm-6">
                                        <label for="allowance" class="form-label">Additional Allowance (LKR)</label>
                                        <input type="number" step="0.01" min="0" name="allowance" id="allowance" class="form-control text-end" value="0.00">
                                    </div>

                                    <!-- Deductions -->
                                    <div class="col-12 col-sm-6">
                                        <label for="deductions" class="form-label">Deductions (LKR)</label>
                                        <input type="number" step="0.01" min="0" name="deductions" id="deductions" class="form-control text-end" value="0.00">
                                    </div>
                                </div>
                                
                                <div class="d-flex justify-content-end gap-2 border-top pt-3 mt-4">
                                    <a href="index.php" class="btn btn-light px-3">Cancel</a>
                                    <button type="submit" class="btn btn-primary-green px-4">
                                        <i class="fa-solid fa-file-invoice-dollar me-1"></i> Save and Generate
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Right: Live Computation Summary Card -->
                    <div class="col-12 col-md-5">
                        <div class="card border-0 shadow-sm bg-success text-white p-4" style="border-radius: 12px; height: 100%;">
                            <h5 class="fw-bold mb-4 border-bottom border-white-20 pb-2">
                                <i class="fa-solid fa-chart-pie me-2"></i>Live Computation
                            </h5>
                            
                            <div class="d-flex flex-column gap-3 fs-6">
                                <div class="d-flex justify-content-between">
                                    <span>Basic Salary:</span>
                                    <span id="summary_basic" class="fw-bold">Rs. 0.00</span>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <span>OT Total Earning:</span>
                                    <span id="summary_ot" class="fw-bold">Rs. 0.00</span>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <span>Allowance:</span>
                                    <span id="summary_allowance" class="fw-bold">Rs. 0.00</span>
                                </div>
                                <div class="d-flex justify-content-between text-warning">
                                    <span>EPF Employee (<?php echo $epf_emp_pct; ?>%):</span>
                                    <span id="summary_epf_employee" class="fw-bold">- Rs. 0.00</span>
                                </div>
                                <div class="d-flex justify-content-between text-warning">
                                    <span>Other Deductions:</span>
                                    <span id="summary_deductions" class="fw-bold">- Rs. 0.00</span>
                                </div>
                                
                                <hr class="border-white-20">
                                
                                <div class="d-flex justify-content-between text-white fs-4 fw-bold">
                                    <span>Net Take Home:</span>
                                    <span id="summary_net">Rs. 0.00</span>
                                </div>
                                
                                <hr class="border-white-20">
                                
                                <div class="d-flex justify-content-between text-white-50 small">
                                    <span>EPF Employer (<?php echo $epf_co_pct; ?>%):</span>
                                    <span id="summary_epf_employer">Rs. 0.00</span>
                                </div>
                                <div class="d-flex justify-content-between text-white-50 small">
                                    <span>ETF Employer (<?php echo $etf_co_pct; ?>%):</span>
                                    <span id="summary_etf_employer">Rs. 0.00</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    const employeeSelect = document.getElementById("employee_id");
    const displayBasic   = document.getElementById("display_basic_salary");
    
    // Inputs
    const otHoursInput   = document.getElementById("ot_hours");
    const otRateInput    = document.getElementById("ot_rate");
    const allowanceInput = document.getElementById("allowance");
    const deductionsInput = document.getElementById("deductions");
    
    // Summary Displays
    const summaryBasic       = document.getElementById("summary_basic");
    const summaryOt          = document.getElementById("summary_ot");
    const summaryAllowance   = document.getElementById("summary_allowance");
    const summaryEpfEmp      = document.getElementById("summary_epf_employee");
    const summaryDeductions  = document.getElementById("summary_deductions");
    const summaryNet         = document.getElementById("summary_net");
    const summaryEpfCo       = document.getElementById("summary_epf_employer");
    const summaryEtfCo       = document.getElementById("summary_etf_employer");
    
    const epfEmpPct = <?php echo $epf_emp_pct; ?>;
    const epfCoPct  = <?php echo $epf_co_pct; ?>;
    const etfCoPct  = <?php echo $etf_co_pct; ?>;

    function formatLKR(val) {
        return "Rs. " + val.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function calculatePayroll() {
        const selectedOpt = employeeSelect.options[employeeSelect.selectedIndex];
        let basic = 0;
        if (selectedOpt && selectedOpt.dataset.salary) {
            basic = parseFloat(selectedOpt.dataset.salary);
        }
        
        const otHrs  = parseFloat(otHoursInput.value) || 0;
        const otRate = parseFloat(otRateInput.value) || 0;
        const allow  = parseFloat(allowanceInput.value) || 0;
        const ded    = parseFloat(deductionsInput.value) || 0;
        
        // Calculations
        const otAmt    = otHrs * otRate;
        const epfEmp   = basic * (epfEmpPct / 100);
        const epfCo    = basic * (epfCoPct / 100);
        const etfCo    = basic * (etfCoPct / 100);
        const netTake  = basic + otAmt + allow - epfEmp - ded;
        
        // Render UI
        displayBasic.value = basic.toFixed(2);
        summaryBasic.textContent = formatLKR(basic);
        summaryOt.textContent = formatLKR(otAmt);
        summaryAllowance.textContent = formatLKR(allow);
        summaryEpfEmp.textContent = "- " + formatLKR(epfEmp);
        summaryDeductions.textContent = "- " + formatLKR(ded);
        summaryNet.textContent = formatLKR(netTake);
        summaryEpfCo.textContent = formatLKR(epfCo);
        summaryEtfCo.textContent = formatLKR(etfCo);
    }
    
    // Bind listeners
    employeeSelect.addEventListener("change", calculatePayroll);
    otHoursInput.addEventListener("input", calculatePayroll);
    otRateInput.addEventListener("input", calculatePayroll);
    allowanceInput.addEventListener("input", calculatePayroll);
    deductionsInput.addEventListener("input", calculatePayroll);
    
    // Initial run
    calculatePayroll();
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
