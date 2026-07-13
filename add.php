<?php
/**
 * Generate New Sales Invoice
 * Tea Factory Management System
 */

// Load session security and DB connection
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Access restricted to Admin, Factory Manager, and Accountant
requireRoles(['Admin', 'Factory Manager', 'Accountant']);

// Establish Connection
$database = new Database();
$db = $database->getConnection();

$page_title = "Generate Invoice";
$errors = [];

// ----------------------------------------------------
// 1. FETCH CUSTOMERS AND TEA GRADES WITH STOCKS
// ----------------------------------------------------
try {
    $customers_stmt = $db->query("SELECT id, customer_code, company_name FROM customer ORDER BY company_name ASC");
    $customers = $customers_stmt->fetchAll();
    
    $grades_stmt = $db->query("SELECT id, code, grade_name, price_per_kg, current_stock FROM tea_grade ORDER BY code ASC");
    $grades = $grades_stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Failed to fetch invoice setup data: " . $e->getMessage());
    $customers = [];
    $grades = [];
}

// ----------------------------------------------------
// 2. PROCESS POST SUBMISSION (GENERATE INVOICE)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $errors[] = "Security token validation failed. Action denied.";
    } else {
        // Collect primary details
        $customer_id = intval($_POST['customer_id'] ?? 0);
        $sale_date   = trim($_POST['sale_date'] ?? '');
        $discount    = floatval($_POST['discount'] ?? 0);
        
        // Item rows arrays
        $item_grades = $_POST['grade_ids'] ?? [];
        $item_qtys   = $_POST['quantities'] ?? [];
        $item_rates  = $_POST['rates'] ?? [];
        
        // Basic validations
        if (empty($customer_id)) $errors[] = "Please select a customer.";
        if (empty($sale_date)) $errors[] = "Please select invoice date.";
        if ($discount < 0) $errors[] = "Discount amount cannot be negative.";
        if (empty($item_grades)) $errors[] = "You must add at least one line item product.";
        
        // Detailed validation on items
        $validated_items = [];
        $total_raw_amount = 0.00;
        
        foreach ($item_grades as $idx => $grade_id) {
            $grade_id = intval($grade_id);
            $qty = floatval($item_qtys[$idx] ?? 0);
            $rate = floatval($item_rates[$idx] ?? 0);
            
            if ($grade_id <= 0) {
                $errors[] = "Line item " . ($idx + 1) . ": Invalid grade selection.";
                continue;
            }
            if ($qty <= 0) {
                $errors[] = "Line item " . ($idx + 1) . ": Quantity must be greater than 0 kg.";
                continue;
            }
            if ($rate <= 0) {
                $errors[] = "Line item " . ($idx + 1) . ": Price rate must be greater than Rs. 0.00.";
                continue;
            }
            
            // Check available stock from DB securely
            try {
                $stock_check = $db->prepare("SELECT grade_name, current_stock FROM tea_grade WHERE id = :id LIMIT 1");
                $stock_check->execute([':id' => $grade_id]);
                $tg = $stock_check->fetch();
                
                if (!$tg) {
                    $errors[] = "Line item " . ($idx + 1) . ": Selected tea grade does not exist.";
                } else if ($tg['current_stock'] < $qty) {
                    $errors[] = "Line item " . ($idx + 1) . ": Insufficient stock for grade '{$tg['grade_name']}'. Requested: {$qty}kg, Available: {$tg['current_stock']}kg.";
                } else {
                    $validated_items[] = [
                        'grade_id' => $grade_id,
                        'qty' => $qty,
                        'rate' => $rate,
                        'total' => $qty * $rate
                    ];
                    $total_raw_amount += ($qty * $rate);
                }
            } catch (PDOException $ex) {
                $errors[] = "Database check error: " . $ex->getMessage();
            }
        }
        
        // Final math validation
        if ($discount > $total_raw_amount) {
            $errors[] = "Discount cannot be higher than the subtotal amount.";
        }
        
        // 3. DATABASE TRANSATION WRITE
        if (empty($errors)) {
            try {
                $db->beginTransaction();
                
                // AUTO-GENERATE INVOICE CODE
                $inv_stmt = $db->query("SELECT invoice_number FROM sales ORDER BY id DESC LIMIT 1");
                $last_inv = $inv_stmt->fetch();
                if ($last_inv) {
                    $last_code = $last_inv['invoice_number']; // INV-2026-0002
                    preg_match('/(\d+)$/', $last_code, $matches);
                    $num = !empty($matches) ? intval($matches[0]) : 0;
                    $next_num = $num + 1;
                    $next_code = "INV-" . date('Y') . "-" . str_pad($next_num, 4, "0", STR_PAD_LEFT);
                } else {
                    $next_code = "INV-" . date('Y') . "-0001";
                }
                
                $net_amount = $total_raw_amount - $discount;
                
                // Insert primary sale
                $insert_sale = "INSERT INTO sales (invoice_number, customer_id, sale_date, total_amount, discount, net_amount, paid_amount, payment_status) 
                                VALUES (:invoice_number, :customer_id, :sale_date, :total_amount, :discount, :net_amount, 0.00, 'Unpaid')";
                $stmt_sale = $db->prepare($insert_sale);
                $stmt_sale->execute([
                    ':invoice_number' => $next_code,
                    ':customer_id'    => $customer_id,
                    ':sale_date'      => $sale_date,
                    ':total_amount'   => $total_raw_amount,
                    ':discount'       => $discount,
                    ':net_amount'     => $net_amount
                ]);
                
                $sale_id = $db->lastInsertId();
                
                // Insert lines and post stock ledgers
                $insert_details = "INSERT INTO sales_details (sale_id, tea_grade_id, quantity_kg, unit_price, total_price) 
                                   VALUES (:sale_id, :tea_grade_id, :qty, :rate, :total)";
                $stmt_details = $db->prepare($insert_details);
                
                $insert_stock = "INSERT INTO stock (stock_type, tea_grade_id, transaction_type, quantity, reference_id, remarks) 
                                 VALUES ('tea', :tea_grade_id, 'out', :qty, :ref, :remarks)";
                $stmt_stock = $db->prepare($insert_stock);
                
                foreach ($validated_items as $item) {
                    // Line details
                    $stmt_details->execute([
                        ':sale_id'      => $sale_id,
                        ':tea_grade_id' => $item['grade_id'],
                        ':qty'          => $item['qty'],
                        ':rate'         => $item['rate'],
                        ':total'        => $item['total']
                    ]);
                    
                    // Stock transaction (triggers standard tea grade stock deduction)
                    $stmt_stock->execute([
                        ':tea_grade_id' => $item['grade_id'],
                        ':qty'          => $item['qty'],
                        ':ref'          => $next_code,
                        ':remarks'      => "Deducted for sales invoice " . $next_code
                    ]);
                }
                
                // Log action
                logActivity($db, 'Invoice Generated', "Generated sale invoice {$next_code} for customer ID {$customer_id} worth Rs. " . number_format($net_amount, 2));
                
                $db->commit();
                $_SESSION['success_message'] = "Invoice generated successfully! Code: {$next_code}";
                header("Location: index.php");
                exit();
                
            } catch (Exception $e) {
                $db->rollBack();
                error_log("Failed to process invoice transaction: " . $e->getMessage());
                $errors[] = "Failed processing transaction. Errors: " . $e->getMessage();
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
                <h3 class="fw-bold mb-1 text-success">Generate Sales Invoice</h3>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/index.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="index.php">Sales</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Generate</li>
                    </ol>
                </nav>
            </div>
            
            <div class="mt-2 mt-md-0">
                <a href="index.php" class="btn btn-outline-secondary">
                    <i class="fa-solid fa-arrow-left me-1"></i> Back to Directory
                </a>
            </div>
        </div>

        <!-- Server-Side Error Banner -->
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger shadow-sm border-0 d-flex flex-column gap-1 mb-4" role="alert">
                <div class="fw-bold"><i class="fa-solid fa-triangle-exclamation me-2"></i>Errors generating invoice:</div>
                <ul class="mb-0 ps-4">
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo sanitize($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Invoice Form Card -->
        <div class="card border-0 shadow-sm p-4 bg-white mb-5" style="border-radius: 12px;">
            <form action="" method="POST" id="invoiceForm" class="needs-validation" novalidate>
                <?php echo csrfInput(); ?>
                
                <h5 class="fw-bold text-success mb-4 pb-2 border-bottom">
                    <i class="fa-solid fa-file-signature me-2"></i>Invoice Header
                </h5>

                <div class="row g-3 mb-4">
                    <!-- Customer Selection -->
                    <div class="col-12 col-md-6">
                        <label for="customer_id" class="form-label">Wholesale Customer <span class="text-danger">*</span></label>
                        <select name="customer_id" id="customer_id" class="form-select" required>
                            <option value="">-- Select Customer --</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?php echo $c['id']; ?>" <?php echo (isset($customer_id) && $customer_id == $c['id']) ? 'selected' : ''; ?>>
                                    <?php echo sanitize($c['company_name']); ?> (<?php echo sanitize($c['customer_code']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Please select a customer.</div>
                    </div>
                    
                    <!-- Invoice Date -->
                    <div class="col-12 col-md-6">
                        <label for="sale_date" class="form-label">Invoice Date <span class="text-danger">*</span></label>
                        <input type="date" name="sale_date" id="sale_date" class="form-control" value="<?php echo sanitize($sale_date ?? date('Y-m-d')); ?>" required>
                        <div class="invalid-feedback">Please enter invoice date.</div>
                    </div>
                </div>

                <h5 class="fw-bold text-success mb-3 pb-2 border-bottom d-flex justify-content-between align-items-center">
                    <span><i class="fa-solid fa-list-ol me-2"></i>Line Item Graded Tea Products</span>
                    <button type="button" id="addRowBtn" class="btn btn-sm btn-success">
                        <i class="fa-solid fa-plus me-1"></i> Add Line Row
                    </button>
                </h5>

                <!-- Table for items -->
                <div class="table-responsive mb-4">
                    <table class="table table-hover align-middle border" id="invoiceTable">
                        <thead class="table-light">
                            <tr>
                                <th>Tea Grade <span class="text-danger">*</span></th>
                                <th class="text-end" style="width: 150px;">Available Stock</th>
                                <th class="text-end" style="width: 150px;">Quantity (kg) <span class="text-danger">*</span></th>
                                <th class="text-end" style="width: 180px;">Rate Price (LKR)</th>
                                <th class="text-end" style="width: 200px;">Line Total (LKR)</th>
                                <th class="text-center" style="width: 60px;">Action</th>
                            </tr>
                        </thead>
                        <tbody id="lineItemsContainer">
                            <!-- Dynamic Rows will be inserted here -->
                        </tbody>
                    </table>
                </div>

                <!-- Calculations Sidebar/Footer -->
                <div class="row g-3">
                    <div class="col-12 col-md-7"></div>
                    <div class="col-12 col-md-5">
                        <div class="card p-3 bg-light border-0" style="border-radius: 8px;">
                            <div class="d-flex justify-content-between align-items-center mb-2 small text-muted">
                                <span>Subtotal Amount:</span>
                                <span class="fw-medium text-dark" id="calcSubtotal">Rs. 0.00</span>
                            </div>
                            <div class="mb-3">
                                <label for="discount" class="form-label small text-muted mb-1">Discount Amount (LKR):</label>
                                <input type="number" step="0.01" min="0" name="discount" id="discount" class="form-control form-control-sm text-end text-danger fw-bold" value="<?php echo sanitize($discount ?? '0.00'); ?>">
                            </div>
                            <div class="d-flex justify-content-between align-items-center border-top pt-3 fs-5 fw-bold text-success">
                                <span>Net Total Receivable:</span>
                                <span id="calcNet">Rs. 0.00</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Submit Section -->
                <div class="d-flex justify-content-end gap-2 border-top pt-3 mt-4">
                    <a href="index.php" class="btn btn-light px-4">Cancel</a>
                    <button type="submit" class="btn btn-primary-green px-4">
                        <i class="fa-solid fa-receipt me-1"></i> Generate & Post Invoice
                    </button>
                </div>
            </form>
        </div>

    </div>
</div>

<!-- Raw data for JS -->
<script>
const teaGrades = <?php echo json_encode($grades); ?>;
</script>

<script>
document.addEventListener("DOMContentLoaded", function() {
    const container = document.getElementById("lineItemsContainer");
    const addBtn    = document.getElementById("addRowBtn");
    const subtotalText = document.getElementById("calcSubtotal");
    const discountInput = document.getElementById("discount");
    const netText       = document.getElementById("calcNet");
    
    function formatLKR(val) {
        return "Rs. " + val.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function calculateTotals() {
        let subtotal = 0;
        
        // Loop over each row
        const rows = container.querySelectorAll(".item-row");
        rows.forEach(row => {
            const qtyInput = row.querySelector(".qty-input");
            const rateInput = row.querySelector(".rate-input");
            const totalText = row.querySelector(".line-total-text");
            
            const qty = parseFloat(qtyInput.value) || 0;
            const rate = parseFloat(rateInput.value) || 0;
            const lineTotal = qty * rate;
            
            totalText.textContent = formatLKR(lineTotal);
            subtotal += lineTotal;
        });
        
        const discount = parseFloat(discountInput.value) || 0;
        const net = Math.max(0, subtotal - discount);
        
        subtotalText.textContent = formatLKR(subtotal);
        netText.textContent = formatLKR(net);
    }

    function addRow() {
        const row = document.createElement("tr");
        row.className = "item-row";
        
        // Build Select options
        let optionsHTML = '<option value="">-- Choose Grade --</option>';
        teaGrades.forEach(grade => {
            optionsHTML += `<option value="${grade.id}" data-stock="${grade.current_stock}" data-price="${grade.price_per_kg}">${grade.code} - ${grade.grade_name}</option>`;
        });
        
        row.innerHTML = `
            <td>
                <select name="grade_ids[]" class="form-select select-grade" required>
                    ${optionsHTML}
                </select>
                <div class="invalid-feedback">Select tea grade.</div>
            </td>
            <td class="text-end">
                <span class="stock-text fw-bold text-success">0.00 kg</span>
            </td>
            <td>
                <input type="number" step="0.01" min="0.01" name="quantities[]" class="form-control text-end qty-input" placeholder="0.00" required disabled>
                <div class="invalid-feedback">Enter valid quantity.</div>
            </td>
            <td>
                <input type="number" step="0.01" name="rates[]" class="form-control text-end rate-input" placeholder="0.00" required disabled>
            </td>
            <td class="text-end fw-semibold">
                <span class="line-total-text">Rs. 0.00</span>
            </td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger remove-row-btn">
                    <i class="fa-solid fa-trash-can"></i>
                </button>
            </td>
        `;
        
        container.appendChild(row);
        
        // Add row events
        const select = row.querySelector(".select-grade");
        const qtyInput = row.querySelector(".qty-input");
        const rateInput = row.querySelector(".rate-input");
        const stockText = row.querySelector(".stock-text");
        const removeBtn = row.querySelector(".remove-row-btn");
        
        select.addEventListener("change", function() {
            const selectedOpt = select.options[select.selectedIndex];
            if (select.value === "") {
                qtyInput.disabled = true;
                rateInput.disabled = true;
                qtyInput.value = "";
                rateInput.value = "";
                stockText.textContent = "0.00 kg";
            } else {
                qtyInput.disabled = false;
                rateInput.disabled = false;
                
                const stock = parseFloat(selectedOpt.dataset.stock) || 0;
                const price = parseFloat(selectedOpt.dataset.price) || 0;
                
                stockText.textContent = stock.toFixed(2) + " kg";
                qtyInput.max = stock;
                qtyInput.placeholder = "Max " + stock.toFixed(2);
                rateInput.value = price.toFixed(2);
            }
            calculateTotals();
        });
        
        qtyInput.addEventListener("input", function() {
            // Cap quantity if exceeds stock
            const maxVal = parseFloat(qtyInput.max) || 0;
            let val = parseFloat(qtyInput.value) || 0;
            if (val > maxVal) {
                qtyInput.value = maxVal;
            }
            calculateTotals();
        });
        
        rateInput.addEventListener("input", calculateTotals);
        
        removeBtn.addEventListener("click", function() {
            row.remove();
            calculateTotals();
        });
        
        calculateTotals();
    }
    
    // Add initial row
    addRow();
    
    addBtn.addEventListener("click", addRow);
    discountInput.addEventListener("input", calculateTotals);
    
    // Validate form on submit
    const form = document.getElementById("invoiceForm");
    form.addEventListener("submit", function(e) {
        // Ensure at least one line item is fully selected
        const rows = container.querySelectorAll(".item-row");
        if (rows.length === 0) {
            e.preventDefault();
            Swal.fire({
                icon: 'error',
                title: 'No Line Items!',
                text: 'Please add at least one line item product to generate an invoice.',
                confirmButtonColor: '#dc3545'
            });
        }
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
