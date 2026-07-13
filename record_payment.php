<?php
/**
 * Record Sale Invoice Payment Action
 * Tea Factory Management System
 */

// Load security sessions and database connection
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Access restricted to Admin, Factory Manager, and Accountant
requireRoles(['Admin', 'Factory Manager', 'Accountant']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $_SESSION['error_message'] = "Security token validation failed. Action denied.";
        header("Location: index.php");
        exit();
    }
    
    $sale_id             = intval($_POST['sale_id'] ?? 0);
    $payment_amount      = floatval($_POST['payment_amount'] ?? 0);
    $payment_method      = trim($_POST['payment_method'] ?? 'Cash');
    $bank_transaction_id = trim($_POST['bank_transaction_id'] ?? '');
    $remarks             = trim($_POST['remarks'] ?? '');
    
    if ($sale_id <= 0 || $payment_amount <= 0) {
        $_SESSION['error_message'] = "Invalid payment input parameters.";
        header("Location: index.php");
        exit();
    }
    
    $database = new Database();
    $db = $database->getConnection();
    
    try {
        $db->beginTransaction();
        
        // Fetch invoice with Lock
        $stmt_inv = $db->prepare("SELECT * FROM sales WHERE id = :id LIMIT 1 FOR UPDATE");
        $stmt_inv->execute([':id' => $sale_id]);
        $invoice = $stmt_inv->fetch();
        
        if (!$invoice) {
            throw new Exception("Invoice record not found.");
        }
        
        $outstanding = $invoice['net_amount'] - $invoice['paid_amount'];
        
        // Check if payment exceeds balance outstanding
        if (round($payment_amount, 2) > round($outstanding, 2)) {
            throw new Exception("Payment amount (Rs. " . number_format($payment_amount, 2) . ") exceeds the outstanding balance (Rs. " . number_format($outstanding, 2) . ").");
        }
        
        // Generate unique payment transaction code (PMT-xxxxxxx)
        $code_stmt = $db->query("SELECT payment_code FROM payment ORDER BY id DESC LIMIT 1");
        $last_pmt = $code_stmt->fetch();
        if ($last_pmt) {
            $last_code = $last_pmt['payment_code'];
            preg_match('/\d+/', $last_code, $matches);
            $num = !empty($matches) ? intval($matches[0]) : 0;
            $next_pmt_code = "PMT-" . str_pad($num + 1, 7, "0", STR_PAD_LEFT);
        } else {
            $next_pmt_code = "PMT-0000001";
        }
        
        // 1. Insert into payment ledger table
        $pmt_query = "INSERT INTO payment (payment_code, payment_type, reference_id, amount, payment_date, payment_method, bank_transaction_id, remarks) 
                      VALUES (:code, 'other', :ref_id, :amount, CURDATE(), :method, :bank_txn, :remarks)";
        $pmt_stmt = $db->prepare($pmt_query);
        $pmt_stmt->execute([
            ':code'    => $next_pmt_code,
            ':ref_id'  => $sale_id,
            ':amount'  => $payment_amount,
            ':method'  => $payment_method,
            ':bank_txn'=> !empty($bank_transaction_id) ? $bank_transaction_id : null,
            ':remarks' => !empty($remarks) ? $remarks : "Payment received for invoice " . $invoice['invoice_number']
        ]);
        
        // 2. Update invoice paid amount and status
        $new_paid_amount = $invoice['paid_amount'] + $payment_amount;
        $status = 'Partially Paid';
        if (round($new_paid_amount, 2) >= round($invoice['net_amount'], 2)) {
            $status = 'Paid';
        }
        
        $up_query = "UPDATE sales SET paid_amount = :paid_amount, payment_status = :status WHERE id = :id";
        $up_stmt = $db->prepare($up_query);
        $up_stmt->execute([
            ':paid_amount' => $new_paid_amount,
            ':status'      => $status,
            ':id'          => $sale_id
        ]);
        
        // 3. Log Activity
        logActivity($db, 'Invoice Payment Recorded', "Recorded payment {$next_pmt_code} (Rs. " . number_format($payment_amount, 2) . ") for Invoice {$invoice['invoice_number']}. Status is now: {$status}");
        
        $db->commit();
        $_SESSION['success_message'] = "Invoice payment recorded successfully! (Ref: {$next_pmt_code})";
        
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Failed to record invoice payment: " . $e->getMessage());
        $_SESSION['error_message'] = "Failed: " . $e->getMessage();
    }
}

header("Location: index.php");
exit();
?>
