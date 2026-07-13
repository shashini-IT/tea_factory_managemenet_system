<?php
/**
 * Cancel and Delete Sales Invoice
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
    
    $sale_id = intval($_POST['sale_id'] ?? 0);
    
    if ($sale_id <= 0) {
        $_SESSION['error_message'] = "Invalid invoice selected.";
        header("Location: index.php");
        exit();
    }
    
    $database = new Database();
    $db = $database->getConnection();
    
    try {
        $db->beginTransaction();
        
        // 1. Fetch sale invoice details
        $stmt_inv = $db->prepare("SELECT invoice_number, net_amount FROM sales WHERE id = :id LIMIT 1 FOR UPDATE");
        $stmt_inv->execute([':id' => $sale_id]);
        $invoice = $stmt_inv->fetch();
        
        if (!$invoice) {
            throw new Exception("Invoice record not found.");
        }
        
        // 2. Fetch all item lines to restore stocks
        $stmt_lines = $db->prepare("SELECT tea_grade_id, quantity_kg FROM sales_details WHERE sale_id = :id");
        $stmt_lines->execute([':id' => $sale_id]);
        $lines = $stmt_lines->fetchAll();
        
        // 3. Post compensating IN stock transactions (triggers stock quantity update)
        $ins_stock = $db->prepare("INSERT INTO stock (stock_type, tea_grade_id, transaction_type, quantity, reference_id, remarks) 
                                   VALUES ('tea', :tea_grade_id, 'in', :qty, :ref, :remarks)");
        
        foreach ($lines as $line) {
            $ins_stock->execute([
                ':tea_grade_id' => $line['tea_grade_id'],
                ':qty'          => $line['quantity_kg'],
                ':ref'          => $invoice['invoice_number'],
                ':remarks'      => "Restored stock due to cancellation of invoice " . $invoice['invoice_number']
            ]);
        }
        
        // 4. Delete payments recorded for this invoice
        $del_pmts = $db->prepare("DELETE FROM payment WHERE payment_type = 'other' AND reference_id = :ref_id");
        $del_pmts->execute([':ref_id' => $sale_id]);
        
        // 5. Delete sales record (cascades to sales_details)
        $del_sale = $db->prepare("DELETE FROM sales WHERE id = :id");
        $del_sale->execute([':id' => $sale_id]);
        
        // 6. Log Activity
        logActivity($db, 'Invoice Cancelled', "Cancelled and removed Invoice {$invoice['invoice_number']} (net: Rs. " . number_format($invoice['net_amount'], 2) . ") and restored graded tea stocks.");
        
        $db->commit();
        $_SESSION['success_message'] = "Invoice {$invoice['invoice_number']} was successfully cancelled and deleted, and graded tea stocks were restored!";
        
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Failed to delete sales invoice: " . $e->getMessage());
        $_SESSION['error_message'] = "Invoice deletion failed: " . $e->getMessage();
    }
}

header("Location: index.php");
exit();
?>
