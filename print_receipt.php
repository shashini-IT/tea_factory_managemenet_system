<?php
/**
 * Leaf Collection Receipt Print View
 * Tea Factory Management System
 */

// Load security sessions and database connection
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Enforce login and role check
requireRoles(['Admin', 'Factory Manager', 'Weighing Clerk']);

$database = new Database();
$db = $database->getConnection();

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

try {
    // 1. Fetch Factory Settings
    $settings_stmt = $db->query("SELECT setting_key, setting_value FROM settings");
    $settings_rows = $settings_stmt->fetchAll();
    $settings = [];
    foreach ($settings_rows as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    
    // 2. Fetch Leaf Collection Details
    $query = "SELECT lc.*, 
                     f.full_name AS farmer_name, f.farmer_code, f.estate_name, f.phone AS farmer_phone,
                     tg.grade_name AS grade_name, tg.code AS grade_code,
                     u.full_name AS clerk_name
              FROM leaf_collection lc
              LEFT JOIN farmer f ON lc.farmer_id = f.id
              LEFT JOIN tea_grade tg ON lc.leaf_grade_id = tg.id
              LEFT JOIN admin u ON lc.weighing_clerk_id = u.id
              WHERE lc.id = :id LIMIT 1";
              
    $stmt = $db->prepare($query);
    $stmt->execute([':id' => $id]);
    $col = $stmt->fetch();
    
    if (!$col) {
        die("Error: Collection record not found.");
    }
} catch (PDOException $e) {
    error_log("Failed to fetch printing details: " . $e->getMessage());
    die("Database error occurred while rendering receipt.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt - <?php echo sanitize($col['collection_code']); ?></title>
    <style>
        body {
            font-family: 'Courier New', Courier, monospace;
            color: #000;
            background-color: #fff;
            margin: 20px;
            font-size: 12px;
            line-height: 1.4;
        }
        .receipt-header {
            text-align: center;
            border-bottom: 2px dashed #000;
            padding-bottom: 10px;
            margin-bottom: 15px;
        }
        .receipt-header h2 {
            margin: 0 0 5px 0;
            font-size: 16px;
            text-transform: uppercase;
        }
        .receipt-header p {
            margin: 2px 0;
            font-size: 11px;
        }
        .details-table, .totals-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }
        .details-table td {
            padding: 4px 0;
        }
        .details-table td:nth-child(even) {
            font-weight: bold;
        }
        .totals-table th, .totals-table td {
            padding: 6px 4px;
            text-align: left;
        }
        .totals-table thead th {
            border-bottom: 1px solid #000;
            text-transform: uppercase;
            font-size: 11px;
        }
        .totals-table tbody td {
            border-bottom: 1px dashed #ccc;
        }
        .text-right {
            text-align: right !important;
        }
        .amount-row td {
            font-size: 14px;
            font-weight: bold;
            border-top: 1px solid #000;
            border-bottom: 2px double #000;
            padding: 8px 4px;
        }
        .signatures {
            margin-top: 50px;
            display: flex;
            justify-content: space-between;
        }
        .sig-block {
            text-align: center;
            width: 45%;
        }
        .sig-line {
            border-top: 1px solid #000;
            margin-top: 35px;
            margin-bottom: 5px;
        }
        .footer-note {
            text-align: center;
            margin-top: 40px;
            font-size: 10px;
            border-top: 1px dashed #000;
            padding-top: 10px;
        }
        .no-print-btn {
            background-color: #198754;
            color: #fff;
            border: none;
            padding: 8px 16px;
            font-family: inherit;
            font-weight: bold;
            cursor: pointer;
            border-radius: 4px;
            margin-bottom: 20px;
        }
        @media print {
            .no-print-btn {
                display: none;
            }
            body {
                margin: 0;
            }
        }
    </style>
</head>
<body>

    <button class="no-print-btn" onclick="window.print()">Print Receipt</button>

    <div class="receipt-header">
        <h2><?php echo sanitize($settings['factory_name'] ?? 'Bio Tea Ceylon'); ?></h2>
        <p><?php echo sanitize($settings['factory_address'] ?? 'Ella, Sri Lanka'); ?></p>
        <p>TEL: <?php echo sanitize($settings['factory_phone'] ?? 'N/A'); ?> | EMAIL: <?php echo sanitize($settings['factory_email'] ?? 'N/A'); ?></p>
    </div>

    <table class="details-table">
        <tr>
            <td style="width: 30%;">Voucher No:</td>
            <td style="width: 70%;"><?php echo sanitize($col['collection_code']); ?></td>
        </tr>
        <tr>
            <td>Date & Time:</td>
            <td><?php echo date('Y-m-d H:i', strtotime($col['created_at'])); ?></td>
        </tr>
        <tr>
            <td>Farmer Code:</td>
            <td><?php echo sanitize($col['farmer_code']); ?></td>
        </tr>
        <tr>
            <td>Farmer Name:</td>
            <td><?php echo sanitize($col['farmer_name']); ?></td>
        </tr>
        <tr>
            <td>Estate/Route:</td>
            <td><?php echo sanitize($col['estate_name']); ?></td>
        </tr>
        <tr>
            <td>Tea Grade:</td>
            <td><?php echo sanitize($col['grade_name'] . ' [' . $col['grade_code'] . ']'); ?></td>
        </tr>
        <tr>
            <td>Status:</td>
            <td><?php echo sanitize($col['status']); ?></td>
        </tr>
    </table>

    <table class="totals-table">
        <thead>
            <tr>
                <th>Description</th>
                <th class="text-right">Value</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Gross Weight Recd.</td>
                <td class="text-right"><?php echo number_format($col['gross_weight'], 2); ?> kg</td>
            </tr>
            <tr>
                <td>Water Deduction (<?php echo number_format($col['water_deduction_pct'], 1); ?>%)</td>
                <td class="text-right">- <?php echo number_format(($col['gross_weight'] * $col['water_deduction_pct'] / 100), 2); ?> kg</td>
            </tr>
            <tr>
                <td>Leaves Deduction (<?php echo number_format($col['leaves_deduction_pct'], 1); ?>%)</td>
                <td class="text-right">- <?php echo number_format(($col['gross_weight'] * $col['leaves_deduction_pct'] / 100), 2); ?> kg</td>
            </tr>
            <tr>
                <td><strong>Net Weight Credited</strong></td>
                <td class="text-right"><strong><?php echo number_format($col['net_weight'], 2); ?> kg</strong></td>
            </tr>
            <tr>
                <td>Payment Rate / kg</td>
                <td class="text-right">Rs. <?php echo number_format($col['rate_per_kg'], 2); ?></td>
            </tr>
            <tr class="amount-row">
                <td>NET AMOUNT PAYOUT</td>
                <td class="text-right">Rs. <?php echo number_format($col['net_amount'], 2); ?></td>
            </tr>
        </tbody>
    </table>

    <div class="signatures">
        <div class="sig-block">
            <div class="sig-line"></div>
            <span>Weighing Clerk</span><br>
            <small style="font-size: 9px;"><?php echo sanitize($col['clerk_name']); ?></small>
        </div>
        <div class="sig-block">
            <div class="sig-line"></div>
            <span>Farmer Signature</span>
        </div>
    </div>

    <div class="footer-note">
        <p>Thank you for supplying organic Bio Tea Ceylon!</p>
        <p>System Generated Voucher. Subject to final review.</p>
    </div>

    <script>
        // Auto trigger print when loaded
        window.addEventListener('DOMContentLoaded', () => {
            // Give layout a brief moment to render, then open print dialog
            setTimeout(() => {
                window.print();
            }, 500);
        });
    </script>

</body>
</html>
