<?php
/**
 * Approve Leaf Collection Record
 * Tea Factory Management System
 */

// Load security sessions and database connection
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Enforce role access control - ONLY Admin and Factory Manager can approve
requireRoles(['Admin', 'Factory Manager']);

// Handle only POST requests for approval to protect against CSRF and scripting attacks
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $_SESSION['error_message'] = "Error: CSRF security token mismatch. Request denied.";
    } else {
        $collection_id = isset($_POST['collection_id']) ? intval($_POST['collection_id']) : 0;
        
        if ($collection_id <= 0) {
            $_SESSION['error_message'] = "Error: Invalid collection ID.";
        } else {
            // Establish Connection
            $database = new Database();
            $db = $database->getConnection();
            
            try {
                // Fetch record details to log accurately and verify status
                $query = "SELECT collection_code, status FROM leaf_collection WHERE id = :id LIMIT 1";
                $stmt = $db->prepare($query);
                $stmt->execute([':id' => $collection_id]);
                $record = $stmt->fetch();
                
                if (!$record) {
                    $_SESSION['error_message'] = "Error: Leaf collection record not found.";
                } else if ($record['status'] !== 'Pending') {
                    // Prevent re-approving or approving paid records
                    $_SESSION['error_message'] = "Error: Only 'Pending' records can be approved. Current status is " . $record['status'] . ".";
                } else {
                    // Update status to Approved
                    $update_query = "UPDATE leaf_collection SET status = 'Approved' WHERE id = :id AND status = 'Pending'";
                    $update_stmt = $db->prepare($update_query);
                    $update_stmt->execute([':id' => $collection_id]);
                    
                    // Log the approval activity
                    logActivity($db, 'Collection Approved', 'Approved leaf collection record: ' . $record['collection_code']);
                    
                    $_SESSION['success_message'] = "Collection record approved successfully. It is now locked and ready for payout.";
                }
            } catch (PDOException $e) {
                error_log("Failed to approve leaf collection: " . $e->getMessage());
                $_SESSION['error_message'] = "Database error. Failed to approve collection.";
            }
        }
    }
} else {
    $_SESSION['error_message'] = "Error: Invalid request method.";
}

// Redirect back to main directory index
header("Location: index.php");
exit();
