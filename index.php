<?php
/**
 * Sales Operations Directory
 * Tea Factory Management System
 */

// Load security sessions and database connection
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Enforce login and role check
requireRoles(['Admin', 'Factory Manager', 'Accountant']);

// Instantiate DB connection
$database = new Database();
$db = $database->getConnection();

$page_title = "Invoices & Sales";

// Fetch Invoices
try {
    $sales_stmt = $db->query("
        SELECT s.*, c.company_name, c.contact_person, c.phone, c.address 
        FROM sales s 
        JOIN customer c ON s.customer_id = c.id 
        ORDER BY s.id DESC
    ");
    $invoices = $sales_stmt->fetchAll();

    // Fetch Details grouped by sale_id
    $details_stmt = $db->query("
        SELECT sd.*, tg.grade_name, tg.code AS grade_code 
        FROM sales_details sd
        JOIN tea_grade tg ON sd.tea_grade_id = tg.id
    ");
    $details_raw = $details_stmt->fetchAll();
    
    $invoice_details = [];
    foreach ($details_raw as $d) {
        $invoice_details[$d['sale_id']][] = [
            'grade_code' => $d['grade_code'],
            'grade_name' => $d['grade_name'],
            'qty'        => floatval($d['quantity_kg']),
            'price'      => floatval($d['unit_price']),
            'total'      => floatval($d['total_price'])
        ];
    }
} catch (PDOException $e) {
    error_log("Failed to fetch invoices: " . $e->getMessage());
    $invoices = [];
    $invoice_details = [];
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
                <h3 class="fw-bold mb-1 text-success">Sales Operations</h3>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="/TEA FACTORY MANAGEMENT SYSTEM FOR BIO TEA/dashboard/index.php">Dashboard</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Sales</li>
                    </ol>
                </nav>
            </div>
            
            <div class="mt-2 mt-md-0">
                <a href="add.php" class="btn btn-primary-green">
                    <i class="fa-solid fa-file-invoice me-1"></i> Generate New Invoice
                </a>
            </div>
        </div>

        <!-- Invoices List Card -->
        <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px;">
            <div class="table-responsive">
                <table id="salesTable" class="table table-hover align-middle small" style="width:100%;">
                    <thead class="table-success">
                        <tr>
                            <th>Invoice #</th>
                            <th>Customer (Company)</th>
                            <th>Sale Date</th>
                            <th class="text-end">Total Amount</th>
                            <th class="text-end">Discount</th>
                            <th class="text-end">Net Amount</th>
                            <th class="text-end">Paid Amount</th>
                            <th class="text-end">Balance Due</th>
                            <th class="text-center">Payment Status</th>
                            <th class="text-center" style="width: 150px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($invoices)): ?>
                            <tr>
                                <td colspan="10" class="text-center py-4 text-muted">
                                    <i class="fa-solid fa-folder-open fa-2x mb-2 d-block text-secondary"></i>
                                    No sales invoices recorded yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($invoices as $inv): 
                                $balance = $inv['net_amount'] - $inv['paid_amount'];
                            ?>
                                <tr>
                                    <td><code class="text-dark fw-bold"><?php echo sanitize($inv['invoice_number']); ?></code></td>
                                    <td>
                                        <strong><?php echo sanitize($inv['company_name']); ?></strong><br>
                                        <small class="text-muted"><?php echo sanitize($inv['contact_person']); ?></small>
                                    </td>
                                    <td><?php echo sanitize($inv['sale_date']); ?></td>
                                    <td class="text-end">Rs. <?php echo number_format($inv['total_amount'], 2); ?></td>
                                    <td class="text-end text-danger">- Rs. <?php echo number_format($inv['discount'], 2); ?></td>
                                    <td class="text-end fw-semibold">Rs. <?php echo number_format($inv['net_amount'], 2); ?></td>
                                    <td class="text-end text-success fw-medium">Rs. <?php echo number_format($inv['paid_amount'], 2); ?></td>
                                    <td class="text-end fw-bold <?php echo ($balance > 0) ? 'text-danger' : 'text-dark'; ?>">
                                        Rs. <?php echo number_format($balance, 2); ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge <?php 
                                            if ($inv['payment_status'] === 'Paid') echo 'bg-success';
                                            elseif ($inv['payment_status'] === 'Partially Paid') echo 'bg-info text-dark';
                                            else echo 'bg-warning';
                                        ?>">
                                            <?php echo sanitize($inv['payment_status']); ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-1">
                                            <!-- View Details Modal Trigger -->
                                            <button type="button" class="btn btn-sm btn-outline-info view-btn" 
                                                    data-bs-toggle="modal" data-bs-target="#invoiceDetailModal" 
                                                    data-id="<?php echo $inv['id']; ?>"
                                                    data-inv="<?php echo sanitize($inv['invoice_number']); ?>"
                                                    data-customer="<?php echo sanitize($inv['company_name']); ?>"
                                                    data-contact="<?php echo sanitize($inv['contact_person']); ?>"
                                                    data-phone="<?php echo sanitize($inv['phone']); ?>"
                                                    data-address="<?php echo sanitize($inv['address']); ?>"
                                                    data-date="<?php echo sanitize($inv['sale_date']); ?>"
                                                    data-total="<?php echo number_format($inv['total_amount'], 2); ?>"
                                                    data-disc="<?php echo number_format($inv['discount'], 2); ?>"
                                                    data-net="<?php echo number_format($inv['net_amount'], 2); ?>"
                                                    data-paid="<?php echo number_format($inv['paid_amount'], 2); ?>"
                                                    data-bal="<?php echo number_format($balance, 2); ?>"
                                                    data-status="<?php echo sanitize($inv['payment_status']); ?>">
                                                <i class="fa-solid fa-eye"></i>
                                            </button>
                                            
                                            <!-- Record Payment -->
                                            <?php if ($inv['payment_status'] !== 'Paid'): ?>
                                                <button type="button" class="btn btn-sm btn-success pay-btn"
                                                        data-bs-toggle="modal" data-bs-target="#paymentModal"
                                                        data-id="<?php echo $inv['id']; ?>"
                                                        data-inv="<?php echo sanitize($inv['invoice_number']); ?>"
                                                        data-bal="<?php echo $balance; ?>"
                                                        data-bal-formatted="<?php echo number_format($balance, 2); ?>">
                                                    <i class="fa-solid fa-cash-register"></i> Pay
                                                </button>
                                            <?php endif; ?>

                                            <!-- Cancel/Delete Form -->
                                            <form action="delete.php" method="POST" class="d-inline cancel-form">
                                                <?php echo csrfInput(); ?>
                                                <input type="hidden" name="sale_id" value="<?php echo $inv['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger confirm-cancel-btn">
                                                    <i class="fa-solid fa-rectangle-xmark"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<!-- INVOICE DETAILS MODAL -->
<div class="modal fade" id="invoiceDetailModal" tabindex="-1" aria-labelledby="invoiceDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 12px;">
            <div class="modal-header bg-success text-white py-3" style="border-top-left-radius: 12px; border-top-right-radius: 12px;">
                <h5 class="modal-title fw-bold" id="invoiceDetailModalLabel">
                    <i class="fa-solid fa-file-invoice-dollar me-2"></i>Invoice Details
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex justify-content-between mb-4 pb-2 border-bottom">
                    <div>
                        <h4 class="fw-bold mb-0 text-success" id="detail-inv-code">INV-0000</h4>
                        <small class="text-muted">Sale Date: <span id="detail-date">-</span></small>
                    </div>
                    <div class="text-end">
                        <span class="badge fs-6 py-2 px-3" id="detail-status">Unpaid</span>
                    </div>
                </div>
                
                <div class="row g-3 mb-4">
                    <div class="col-12 col-md-6">
                        <h6 class="fw-bold text-muted small uppercase mb-1">Bill To:</h6>
                        <h5 class="fw-bold mb-0" id="detail-customer">-</h5>
                        <p class="text-muted small mb-0" id="detail-address">-</p>
                    </div>
                    <div class="col-12 col-md-6 text-md-end">
                        <h6 class="fw-bold text-muted small uppercase mb-1">Contact Person:</h6>
                        <h6 class="fw-semibold mb-0" id="detail-contact">-</h6>
                        <span class="text-muted small" id="detail-phone">-</span>
                    </div>
                </div>

                <h6 class="fw-bold text-success mb-2">Itemized Breakdown:</h6>
                <div class="table-responsive mb-4">
                    <table class="table table-bordered table-sm align-middle" style="font-size: 0.85rem;">
                        <thead class="table-light">
                            <tr>
                                <th>Grade Code</th>
                                <th>Grade Description</th>
                                <th class="text-end" style="width: 100px;">Quantity (kg)</th>
                                <th class="text-end" style="width: 120px;">Unit Price</th>
                                <th class="text-end" style="width: 140px;">Line Total</th>
                            </tr>
                        </thead>
                        <tbody id="detail-line-items">
                            <!-- Dynamic rows -->
                        </tbody>
                    </table>
                </div>

                <div class="row">
                    <div class="col-7"></div>
                    <div class="col-5">
                        <div class="d-flex justify-content-between py-1 small">
                            <span class="text-muted">Subtotal:</span>
                            <span id="detail-subtotal" class="fw-medium text-dark">Rs. 0.00</span>
                        </div>
                        <div class="d-flex justify-content-between py-1 small">
                            <span class="text-muted">Discount Applied:</span>
                            <span id="detail-discount" class="text-danger fw-medium">- Rs. 0.00</span>
                        </div>
                        <div class="d-flex justify-content-between py-2 border-top border-bottom my-1 fs-5 fw-bold text-dark">
                            <span>Net Total:</span>
                            <span id="detail-net">Rs. 0.00</span>
                        </div>
                        <div class="d-flex justify-content-between py-1 small">
                            <span class="text-muted">Paid to Date:</span>
                            <span id="detail-paid" class="text-success fw-medium">Rs. 0.00</span>
                        </div>
                        <div class="d-flex justify-content-between py-1 small">
                            <span class="text-muted">Balance Due:</span>
                            <span id="detail-balance" class="text-danger fw-bold">Rs. 0.00</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light py-2" style="border-bottom-left-radius: 12px; border-bottom-right-radius: 12px;">
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- RECORD PAYMENT MODAL -->
<div class="modal fade" id="paymentModal" tabindex="-1" aria-labelledby="paymentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 12px;">
            <div class="modal-header bg-success text-white py-3" style="border-top-left-radius: 12px; border-top-right-radius: 12px;">
                <h5 class="modal-title fw-bold" id="paymentModalLabel">
                    <i class="fa-solid fa-cash-register me-2"></i>Record Invoice Payment
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="record_payment.php" method="POST" class="needs-validation" novalidate>
                <?php echo csrfInput(); ?>
                <input type="hidden" name="sale_id" id="pay-sale-id">
                
                <div class="modal-body p-4">
                    <div class="alert alert-info border-0 d-flex align-items-center gap-2">
                        <i class="fa-solid fa-circle-info"></i>
                        <div>
                            Invoice: <strong id="pay-inv-code">-</strong><br>
                            Outstanding Balance: <strong id="pay-bal-desc">-</strong>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="payment_amount" class="form-label">Payment Received (LKR) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">Rs.</span>
                            <input type="number" step="0.01" min="0.01" name="payment_amount" id="payment_amount" class="form-control text-end fw-bold text-success" required>
                            <div class="invalid-feedback">Please enter a valid positive payment amount.</div>
                        </div>
                    </div>
                    
                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <label for="payment_method" class="form-label">Payment Method <span class="text-danger">*</span></label>
                            <select name="payment_method" id="payment_method" class="form-select form-select-sm" required>
                                <option value="Cash">Cash</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="Cheque">Cheque</option>
                            </select>
                        </div>
                        
                        <div class="col-12 col-sm-6">
                            <label for="bank_transaction_id" class="form-label">Transaction / Cheque #</label>
                            <input type="text" name="bank_transaction_id" id="bank_transaction_id" class="form-control form-control-sm" placeholder="Ref ID">
                        </div>

                        <div class="col-12">
                            <label for="remarks" class="form-label">Remarks</label>
                            <textarea name="remarks" id="remarks" class="form-control form-control-sm" rows="2" placeholder="e.g. Export Batch 1 Payout"></textarea>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer bg-light py-2" style="border-bottom-left-radius: 12px; border-bottom-right-radius: 12px;">
                    <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success btn-sm px-4">
                        <i class="fa-solid fa-check me-1"></i> Post Payment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// JSON representation of invoice lines
const invoiceDetails = <?php echo json_encode($invoice_details); ?>;

document.addEventListener("DOMContentLoaded", function() {
    // Populate Detail Modal
    const viewButtons = document.querySelectorAll(".view-btn");
    viewButtons.forEach(btn => {
        btn.addEventListener("click", function() {
            const saleId = this.dataset.id;
            document.getElementById("detail-inv-code").textContent = this.dataset.inv;
            document.getElementById("detail-date").textContent = this.dataset.date;
            document.getElementById("detail-customer").textContent = this.dataset.customer;
            document.getElementById("detail-address").textContent = this.dataset.address;
            document.getElementById("detail-contact").textContent = this.dataset.contact;
            document.getElementById("detail-phone").textContent = this.dataset.phone;
            document.getElementById("detail-subtotal").textContent = "Rs. " + this.dataset.total;
            document.getElementById("detail-discount").textContent = "- Rs. " + this.dataset.disc;
            document.getElementById("detail-net").textContent = "Rs. " + this.dataset.net;
            document.getElementById("detail-paid").textContent = "Rs. " + this.dataset.paid;
            document.getElementById("detail-balance").textContent = "Rs. " + this.dataset.bal;
            
            const status = this.dataset.status;
            const statusBadge = document.getElementById("detail-status");
            statusBadge.textContent = status;
            statusBadge.className = "badge fs-6 py-2 px-3";
            if (status === 'Paid') statusBadge.classList.add('bg-success');
            else if (status === 'Partially Paid') statusBadge.classList.add('bg-info', 'text-dark');
            else statusBadge.classList.add('bg-warning');

            // Render details lines
            const linesContainer = document.getElementById("detail-line-items");
            linesContainer.innerHTML = "";
            
            const lines = invoiceDetails[saleId] || [];
            if (lines.length === 0) {
                linesContainer.innerHTML = '<tr><td colspan="5" class="text-center py-2 text-muted">No items in this invoice.</td></tr>';
            } else {
                lines.forEach(line => {
                    const row = document.createElement("tr");
                    row.innerHTML = `
                        <td><code>${line.grade_code}</code></td>
                        <td><strong>${line.grade_name}</strong></td>
                        <td class="text-end">${line.qty.toFixed(2)} kg</td>
                        <td class="text-end">Rs. ${line.price.toFixed(2)}</td>
                        <td class="text-end fw-semibold">Rs. ${line.total.toFixed(2)}</td>
                    `;
                    linesContainer.appendChild(row);
                });
            }
        });
    });

    // Populate Payment Modal
    const payButtons = document.querySelectorAll(".pay-btn");
    payButtons.forEach(btn => {
        btn.addEventListener("click", function() {
            document.getElementById("pay-sale-id").value = this.dataset.id;
            document.getElementById("pay-inv-code").textContent = this.dataset.inv;
            document.getElementById("pay-bal-desc").textContent = "Rs. " + this.dataset.balFormatted;
            
            const amtInput = document.getElementById("payment_amount");
            amtInput.max = this.dataset.bal;
            amtInput.value = parseFloat(this.dataset.bal).toFixed(2);
        });
    });

    // Confirm cancel invoice
    const cancelForms = document.querySelectorAll('.cancel-form');
    cancelForms.forEach(form => {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            Swal.fire({
                title: 'Cancel & Delete Invoice?',
                text: "This action will delete the invoice and RESTORE the sold graded tea stocks!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Yes, cancel invoice!'
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        });
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
