<?php
/**
 * Export Reports Action Controller (CSV & Print views)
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

$type       = $_GET['type'] ?? 'collection';
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date   = $_GET['end_date'] ?? date('Y-m-d');
$format     = $_GET['format'] ?? 'print';

// ----------------------------------------------------
// 1. DATA EXTRACTION
// ----------------------------------------------------
try {
    if ($type === 'collection') {
        $query = "SELECT lc.*, f.full_name, f.farmer_code, tg.code AS grade_code 
                  FROM leaf_collection lc 
                  JOIN farmer f ON lc.farmer_id = f.id 
                  JOIN tea_grade tg ON lc.leaf_grade_id = tg.id 
                  WHERE lc.collected_date BETWEEN :start AND :end 
                  ORDER BY lc.collected_date DESC, lc.id DESC";
        $stmt = $db->prepare($query);
        $stmt->execute([':start' => $start_date, ':end' => $end_date]);
        $data = $stmt->fetchAll();
        
    } elseif ($type === 'production') {
        $query = "SELECT * FROM production 
                  WHERE start_date BETWEEN :start AND :end 
                  ORDER BY start_date DESC, id DESC";
        $stmt = $db->prepare($query);
        $stmt->execute([':start' => $start_date, ':end' => $end_date]);
        $data = $stmt->fetchAll();
        
    } elseif ($type === 'financial') {
        // Sales Revenue
        $rev_stmt = $db->prepare("SELECT COALESCE(SUM(net_amount), 0.00) FROM sales WHERE sale_date BETWEEN :start AND :end");
        $rev_stmt->execute([':start' => $start_date, ':end' => $end_date]);
        $total_revenue = floatval($rev_stmt->fetchColumn());

        // Leaf Purchases cost
        $purchase_stmt = $db->prepare("SELECT COALESCE(SUM(net_amount), 0.00) FROM leaf_collection WHERE collected_date BETWEEN :start AND :end");
        $purchase_stmt->execute([':start' => $start_date, ':end' => $end_date]);
        $total_purchases = floatval($purchase_stmt->fetchColumn());

        // Operating expenses
        $exp_stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0.00) FROM expense WHERE expense_date BETWEEN :start AND :end");
        $exp_stmt->execute([':start' => $start_date, ':end' => $end_date]);
        $total_expenses = floatval($exp_stmt->fetchColumn());

        // Payroll disbursements cost
        $payroll_stmt = $db->prepare("SELECT COALESCE(SUM(net_salary), 0.00) FROM payroll WHERE DATE(created_at) BETWEEN :start AND :end");
        $payroll_stmt->execute([':start' => $start_date, ':end' => $end_date]);
        $total_payroll = floatval($payroll_stmt->fetchColumn());

        $net_profit = $total_revenue - ($total_purchases + $total_expenses + $total_payroll);
    }
} catch (PDOException $e) {
    error_log("Export fetch data error: " . $e->getMessage());
    die("Database Error. Failed to generate report extraction.");
}

// ----------------------------------------------------
// 2. CSV EXPORT FORMAT HANDLING
// ----------------------------------------------------
if ($format === 'csv') {
    $filename = "bio_tea_" . $type . "_report_" . $start_date . "_to_" . $end_date . ".csv";
    
    // Clear buffer output
    ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '";');
    
    $output = fopen('php://output', 'w');
    
    // Write report meta
    fputcsv($output, ["BIO TEA CEYLON PRIVATE LIMITED"]);
    fputcsv($output, [strtoupper($type) . " REPORT"]);
    fputcsv($output, ["Period: " . $start_date . " to " . $end_date]);
    fputcsv($output, []); // blank line
    
    if ($type === 'collection') {
        fputcsv($output, ["Date", "Collection Code", "Farmer Code", "Farmer Name", "Tea Grade Code", "Gross Weight (kg)", "Water Deduction %", "Leaves Deduction %", "Net Weight (kg)", "Payment Rate/kg (LKR)", "Net Amount (LKR)", "Status"]);
        
        $tot_gross = 0; $tot_net = 0; $tot_payout = 0;
        foreach ($data as $row) {
            $tot_gross += $row['gross_weight'];
            $tot_net   += $row['net_weight'];
            $tot_payout += $row['net_amount'];
            
            fputcsv($output, [
                $row['collected_date'],
                $row['collection_code'],
                $row['farmer_code'],
                $row['full_name'],
                $row['grade_code'],
                $row['gross_weight'],
                $row['water_deduction_pct'],
                $row['leaves_deduction_pct'],
                $row['net_weight'],
                $row['rate_per_kg'],
                $row['net_amount'],
                $row['status']
            ]);
        }
        fputcsv($output, ["Totals", "", "", "", "", $tot_gross, "", "", $tot_net, "", $tot_payout, ""]);
        
    } elseif ($type === 'production') {
        fputcsv($output, ["Batch Number", "Start Date", "End Date", "Total Raw Leaf Input (kg)", "Net Graded Output (kg)", "Weight Loss (kg)", "Yield Moisture Loss %", "Status", "Remarks"]);
        
        $tot_raw = 0; $tot_produced = 0; $tot_loss = 0;
        foreach ($data as $row) {
            $tot_raw      += $row['total_raw_leaf_weight'];
            $tot_produced += $row['net_produced_weight'];
            $tot_loss     += $row['weight_loss'];
            $pct_loss = ($row['total_raw_leaf_weight'] > 0) ? ($row['weight_loss'] / $row['total_raw_leaf_weight']) * 100 : 0.00;
            
            fputcsv($output, [
                $row['batch_number'],
                $row['start_date'],
                $row['end_date'] ?: 'In Progress',
                $row['total_raw_leaf_weight'],
                $row['net_produced_weight'],
                $row['weight_loss'],
                number_format($pct_loss, 2),
                $row['status'],
                $row['remarks']
            ]);
        }
        fputcsv($output, ["Totals", "", "", $tot_raw, $tot_produced, $tot_loss, "", "", ""]);
        
    } elseif ($type === 'financial') {
        fputcsv($output, ["Line Item Statement", "Debit / Credit Value (LKR)"]);
        fputcsv($output, ["Operating Income (Sales)", $total_revenue]);
        fputcsv($output, ["Raw Leaf Material Expenses (Farmers)", -$total_purchases]);
        fputcsv($output, ["Staff Payroll Expenses", -$total_payroll]);
        fputcsv($output, ["Factory Overheads & Operating Expenses", -$total_expenses]);
        fputcsv($output, ["Net Profit/Loss Statement", $net_profit]);
    }
    
    fclose($output);
    exit();
}

// ----------------------------------------------------
// 3. HTML PRINT WINDOW FORMAT HANDLING
// ----------------------------------------------------
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Report Print View</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Courier New', Courier, monospace;
            padding: 30px;
            color: #000;
            background-color: #fff;
        }
        .report-header {
            border-bottom: 3px double #000;
            margin-bottom: 25px;
            padding-bottom: 10px;
            text-align: center;
        }
        .table-report th {
            background-color: #f2f2f2 !important;
            color: #000 !important;
            border-bottom: 2px solid #000 !important;
        }
        .table-report td, .table-report th {
            border-color: #000 !important;
        }
        @media print {
            .no-print { display: none; }
            body { padding: 10px; }
        }
    </style>
</head>
<body>

    <div class="container-fluid">
        <!-- Print Trigger Bar -->
        <div class="row mb-3 no-print">
            <div class="col-12 text-end bg-light p-2 border">
                <button onclick="window.print();" class="btn btn-sm btn-dark"><i class="fa-solid fa-print"></i> Execute Print</button>
                <button onclick="window.close();" class="btn btn-sm btn-secondary">Close Tab</button>
            </div>
        </div>

        <!-- Corporate Header -->
        <div class="report-header">
            <h2 class="fw-bold mb-1">BIO TEA CEYLON PRIVATE LIMITED</h2>
            <h5 class="text-uppercase tracking-wide mb-1"><?php echo sanitize($type); ?> statement registry</h5>
            <small class="text-muted">Filtered Range: <?php echo date('d-M-Y', strtotime($start_date)); ?> to <?php echo date('d-M-Y', strtotime($end_date)); ?></small>
        </div>

        <!-- Report Content -->
        <?php if ($type === 'collection'): ?>
            <table class="table table-bordered table-striped table-sm table-report" style="font-size: 0.8rem;">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Ref Code</th>
                        <th>Farmer Name</th>
                        <th>Grade</th>
                        <th class="text-end">Gross Wt</th>
                        <th class="text-end">Water Ded.</th>
                        <th class="text-end">Leaves Ded.</th>
                        <th class="text-end">Net Wt</th>
                        <th class="text-end">Rate/kg</th>
                        <th class="text-end">Net Amount</th>
                        <th class="text-center">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $tot_gross = 0; $tot_net = 0; $tot_payout = 0;
                    foreach ($data as $row): 
                        $tot_gross  += $row['gross_weight'];
                        $tot_net    += $row['net_weight'];
                        $tot_payout += $row['net_amount'];
                    ?>
                        <tr>
                            <td><?php echo sanitize($row['collected_date']); ?></td>
                            <td><code><?php echo sanitize($row['collection_code']); ?></code></td>
                            <td><?php echo sanitize($row['full_name']); ?> (<?php echo sanitize($row['farmer_code']); ?>)</td>
                            <td><?php echo sanitize($row['grade_code']); ?></td>
                            <td class="text-end"><?php echo number_format($row['gross_weight'], 2); ?> kg</td>
                            <td class="text-end"><?php echo number_format($row['water_deduction_pct'], 1); ?>%</td>
                            <td class="text-end"><?php echo number_format($row['leaves_deduction_pct'], 1); ?>%</td>
                            <td class="text-end fw-semibold"><?php echo number_format($row['net_weight'], 2); ?> kg</td>
                            <td class="text-end">Rs. <?php echo number_format($row['rate_per_kg'], 2); ?></td>
                            <td class="text-end fw-bold">Rs. <?php echo number_format($row['net_amount'], 2); ?></td>
                            <td class="text-center"><?php echo sanitize($row['status']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="fw-bold border-top-2">
                        <td colspan="4" class="text-end">Grand Totals:</td>
                        <td class="text-end"><?php echo number_format($tot_gross, 2); ?> kg</td>
                        <td colspan="2"></td>
                        <td class="text-end"><?php echo number_format($tot_net, 2); ?> kg</td>
                        <td></td>
                        <td class="text-end">Rs. <?php echo number_format($tot_payout, 2); ?></td>
                        <td></td>
                    </tr>
                </tbody>
            </table>

        <?php elseif ($type === 'production'): ?>
            <table class="table table-bordered table-striped table-sm table-report" style="font-size: 0.8rem;">
                <thead>
                    <tr>
                        <th>Batch Code</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th class="text-end">Raw Leaf Intake</th>
                        <th class="text-end">Net Graded Out</th>
                        <th class="text-end">Moisture Loss</th>
                        <th class="text-end">Loss %</th>
                        <th class="text-center">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $tot_raw = 0; $tot_produced = 0; $tot_loss = 0;
                    foreach ($data as $row): 
                        $tot_raw      += $row['total_raw_leaf_weight'];
                        $tot_produced += $row['net_produced_weight'];
                        $tot_loss     += $row['weight_loss'];
                        $pct_loss = ($row['total_raw_leaf_weight'] > 0) ? ($row['weight_loss'] / $row['total_raw_leaf_weight']) * 100 : 0.00;
                    ?>
                        <tr>
                            <td><code><?php echo sanitize($row['batch_number']); ?></code></td>
                            <td><?php echo sanitize($row['start_date']); ?></td>
                            <td><?php echo sanitize($row['end_date'] ?: 'Active'); ?></td>
                            <td class="text-end"><?php echo number_format($row['total_raw_leaf_weight'], 2); ?> kg</td>
                            <td class="text-end fw-semibold"><?php echo number_format($row['net_produced_weight'], 2); ?> kg</td>
                            <td class="text-end text-danger"><?php echo number_format($row['weight_loss'], 2); ?> kg</td>
                            <td class="text-end text-danger"><?php echo number_format($pct_loss, 2); ?>%</td>
                            <td class="text-center text-uppercase"><?php echo sanitize($row['status']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="fw-bold border-top-2">
                        <td colspan="3" class="text-end">Grand Totals:</td>
                        <td class="text-end"><?php echo number_format($tot_raw, 2); ?> kg</td>
                        <td class="text-end"><?php echo number_format($tot_produced, 2); ?> kg</td>
                        <td class="text-end"><?php echo number_format($tot_loss, 2); ?> kg</td>
                        <td class="text-end">
                            <?php echo ($tot_raw > 0) ? number_format(($tot_loss / $tot_raw) * 100, 2) : '0.00'; ?>%
                        </td>
                        <td></td>
                    </tr>
                </tbody>
            </table>

        <?php elseif ($type === 'financial'): ?>
            <div class="row">
                <div class="col-12 col-md-10 col-lg-8 mx-auto mt-4">
                    <table class="table table-bordered table-report fs-6">
                        <thead>
                            <tr class="table-light">
                                <th>Financial Statement Ledger</th>
                                <th class="text-end" style="width: 250px;">Amount (LKR)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Operating Sales Revenue</td>
                                <td class="text-end text-success fw-bold">Rs. <?php echo number_format($total_revenue, 2); ?></td>
                            </tr>
                            <tr>
                                <td>Raw Material Costs (Farmers Leaf Purchases)</td>
                                <td class="text-end text-danger">- Rs. <?php echo number_format($total_purchases, 2); ?></td>
                            </tr>
                            <tr>
                                <td>Salary & Payroll Expenses</td>
                                <td class="text-end text-danger">- Rs. <?php echo number_format($total_payroll, 2); ?></td>
                            </tr>
                            <tr>
                                <td>Overheads & General Operating Expenses</td>
                                <td class="text-end text-danger">- Rs. <?php echo number_format($total_expenses, 2); ?></td>
                            </tr>
                            <tr class="table-light fs-5 fw-bold border-top border-dark">
                                <td><?php echo ($net_profit >= 0) ? 'NET PROFIT' : 'NET OPERATING LOSS'; ?></td>
                                <td class="text-end <?php echo ($net_profit >= 0) ? 'text-success' : 'text-danger'; ?>">
                                    Rs. <?php echo number_format(abs($net_profit), 2); ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- Footer stamp info -->
        <div class="row mt-5 pt-4 text-center border-top small text-muted">
            <div class="col-12">
                Generated dynamically by Bio Tea ERP System on <?php echo date('d-M-Y H:i:s'); ?> | Signature: ___________________
            </div>
        </div>
    </div>

    <script>
        window.addEventListener("load", function() {
            window.print();
        });
    </script>
</body>
</html>
