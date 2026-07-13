<?php
/**
 * Process Employee Payroll Payment Action
 * Tea Factory Management System
 */

// Load security sessions and database connection
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Access restricted to Admin and Accountant
requireRoles(['Admin', 'Accountant']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $_SESSION['error_message'] = "Security token validation failed. Action denied.";
        header("Location: index.php");
        exit();
    }
    
    $payroll_id          = intval($_POST['payroll_id'] ?? 0);
    $payment_method      = trim($_POST['payment_method'] ?? 'Cash');
    $bank_transaction_id = trim($_POST['bank_transaction_id'] ?? '');
    $remarks             = trim($_POST['remarks'] ?? '');
    
    if ($payroll_id <= 0) {
        $_SESSION['error_message'] = "Invalid payroll record selected.";
        header("Location: index.php");
        exit();
    }
    
    $database = new Database();
    $db = $database->getConnection();
    
    try {
        // Start transaction for database consistency
        $db->beginTransaction();
        
        // Fetch payroll card details
        $stmt_pay = $db->prepare("SELECT p.*, e.full_name FROM payroll p JOIN employee e ON p.employee_id = e.id WHERE p.id = :id LIMIT 1 FOR UPDATE");
        $stmt_pay->execute([':id' => $payroll_id]);
        $payroll = $stmt_pay->fetch();
        
        if (!$payroll) {
            throw new Exception("Payroll record not found.");
        }
        
        if ($payroll['payment_status'] === 'Paid') {
            throw new Exception("This payroll has already been disbursed and marked as Paid.");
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
        
        // 1. Insert into payment table
        $pmt_query = "INSERT INTO payment (payment_code, payment_type, reference_id, amount, payment_date, payment_method, bank_transaction_id, remarks) 
                      VALUES (:code, 'employee_payroll', :ref_id, :amount, CURDATE(), :method, :bank_txn, :remarks)";
        $pmt_stmt = $db->prepare($pmt_query);
        $pmt_stmt->execute([
            ':code'    => $next_pmt_code,
            ':ref_id'  => $payroll_id,
            ':amount'  => $payroll['net_salary'],
            ':method'  => $payment_method,
            ':bank_txn'=> !empty($bank_transaction_id) ? $bank_transaction_id : null,
            ':remarks' => !empty($remarks) ? $remarks : "Disbursement of salary slip " . $payroll['payroll_code']
        ]);
        
        // 2. Update payroll status
        $up_query = "UPDATE payroll SET payment_status = 'Paid', payment_date = CURDATE() WHERE id = :id";
        $up_stmt = $db->prepare($up_query);
        $up_stmt->execute([':id' => $payroll_id]);
        
        // 3. Log Activity
        logActivity($db, 'Payroll Disbursed', "Posted salary payment {$next_pmt_code} for {$payroll['full_name']} ({$payroll['payroll_code']}) amount: Rs. " . number_format($payroll['net_salary'], 2));
        
        $db->commit();
        $_SESSION['success_message'] = "Salary payout processed successfully! (Ref: {$next_pmt_code})";
        
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Failed to process payroll disbursement: " . $e->getMessage());
        $_SESSION['error_message'] = "Payment failed: " . $e->getMessage();
    }
}

header("Location: index.php");
exit();
?>
