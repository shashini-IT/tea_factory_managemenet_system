<?php
/**
 * Global System Settings
 * Tea Factory Management System
 */

// Load session security and DB connection
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/database.php';

// Restricted to Admins only
requireRoles('Admin');

// Establish Connection
$database = new Database();
$db = $database->getConnection();

$page_title = "System Settings";

// Handle settings form post
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $_SESSION['error_message'] = "Security token mismatch. Action denied.";
    } else {
        // Collect settings inputs
        $configs = [
            'factory_name'             => trim($_POST['factory_name'] ?? ''),
            'factory_address'          => trim($_POST['factory_address'] ?? ''),
            'factory_phone'            => trim($_POST['factory_phone'] ?? ''),
            'factory_email'            => trim($_POST['factory_email'] ?? ''),
            'default_leaf_rate_per_kg' => floatval($_POST['default_leaf_rate_per_kg'] ?? 0),
            'epf_employee_pct'         => floatval($_POST['epf_employee_pct'] ?? 0),
            'epf_employer_pct'         => floatval($_POST['epf_employer_pct'] ?? 0),
            'etf_employer_pct'         => floatval($_POST['etf_employer_pct'] ?? 0),
        ];
        
        $error = false;
        $db->beginTransaction();
        
        try {
            $query = "INSERT INTO settings (setting_key, setting_value) 
                      VALUES (:key, :value) 
                      ON DUPLICATE KEY UPDATE setting_value = :value_update";
            $stmt = $db->prepare($query);
            
            foreach ($configs as $key => $val) {
                $stmt->execute([
                    ':key' => $key,
                    ':value' => (string)$val,
                    ':value_update' => (string)$val
                ]);
            }
            
            $db->commit();
            logActivity($db, 'Settings Updated', 'Global ERP configurations and rates updated by Admin.');
            $_SESSION['success_message'] = "ERP configurations saved successfully.";
        } catch (PDOException $e) {
            $db->rollBack();
            error_log("Failed to save settings: " . $e->getMessage());
            $_SESSION['error_message'] = "Database write failure: " . $e->getMessage();
        }
    }
    header("Location: settings.php");
    exit();
}

// Fetch settings from database
$settings = [];
try {
    $query = "SELECT setting_key, setting_value FROM settings";
    $stmt = $db->query($query);
    $rows = $stmt->fetchAll();
    
    foreach ($rows as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (PDOException $e) {
    error_log("Failed to fetch settings: " . $e->getMessage());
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
                <h3 class="fw-bold mb-1 text-success">ERP System Configurations</h3>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="index.php">Dashboard</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Settings</li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="row g-4">
            
            <!-- System Parameters Form -->
            <div class="col-12 col-lg-8">
                <div class="card border-0 shadow-sm p-4 bg-white" style="border-radius: 12px;">
                    <h5 class="fw-bold text-dark mb-4 border-bottom pb-2">Global Settings Registry</h5>
                    
                    <form action="" method="POST" class="needs-validation" novalidate>
                        <?php echo csrfInput(); ?>
                        
                        <div class="row g-3">
                            <!-- Factory Name -->
                            <div class="col-md-12">
                                <label class="form-label fw-semibold">Factory Name</label>
                                <input type="text" name="factory_name" class="form-control" 
                                       value="<?php echo sanitize($settings['factory_name'] ?? ''); ?>" required>
                                <div class="invalid-feedback">Please enter the factory name.</div>
                            </div>
                            
                            <!-- Factory Address -->
                            <div class="col-md-12">
                                <label class="form-label fw-semibold">Physical Address</label>
                                <textarea name="factory_address" class="form-control" rows="2" required><?php echo sanitize($settings['factory_address'] ?? ''); ?></textarea>
                                <div class="invalid-feedback">Please enter the physical address.</div>
                            </div>

                            <!-- Phone -->
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Contact Phone</label>
                                <input type="text" name="factory_phone" class="form-control" 
                                       value="<?php echo sanitize($settings['factory_phone'] ?? ''); ?>" required>
                                <div class="invalid-feedback">Please enter the contact number.</div>
                            </div>

                            <!-- Email -->
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Official Email</label>
                                <input type="email" name="factory_email" class="form-control" 
                                       value="<?php echo sanitize($settings['factory_email'] ?? ''); ?>" required>
                                <div class="invalid-feedback">Please enter a valid email address.</div>
                            </div>

                            <h6 class="fw-bold text-success mt-4 mb-2 border-bottom pb-2"><i class="fa-solid fa-leaf"></i> Rates and Payout Parameters</h6>

                            <!-- Default Leaf Rate -->
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Default Leaf Rate (per kg)</label>
                                <div class="input-group">
                                    <span class="input-group-text">Rs.</span>
                                    <input type="number" name="default_leaf_rate_per_kg" step="0.01" min="0" class="form-control" 
                                           value="<?php echo sanitize($settings['default_leaf_rate_per_kg'] ?? '0.00'); ?>" required>
                                </div>
                                <div class="invalid-feedback">Please provide leaf rate.</div>
                            </div>

                            <!-- EPF Employee Pct -->
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">EPF Employee Contribution (%)</label>
                                <div class="input-group">
                                    <input type="number" name="epf_employee_pct" step="0.01" min="0" class="form-control" 
                                           value="<?php echo sanitize($settings['epf_employee_pct'] ?? '8.00'); ?>" required>
                                    <span class="input-group-text">%</span>
                                </div>
                                <div class="invalid-feedback">Please enter employee EPF %.</div>
                            </div>

                            <!-- EPF Employer Pct -->
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">EPF Employer Contribution (%)</label>
                                <div class="input-group">
                                    <input type="number" name="epf_employer_pct" step="0.01" min="0" class="form-control" 
                                           value="<?php echo sanitize($settings['epf_employer_pct'] ?? '12.00'); ?>" required>
                                    <span class="input-group-text">%</span>
                                </div>
                                <div class="invalid-feedback">Please enter employer EPF %.</div>
                            </div>

                            <!-- ETF Employer Pct -->
                            <div class="col-md-6">
                                <label class="form-label fw-semibold">ETF Employer Contribution (%)</label>
                                <div class="input-group">
                                    <input type="number" name="etf_employer_pct" step="0.01" min="0" class="form-control" 
                                           value="<?php echo sanitize($settings['etf_employer_pct'] ?? '3.00'); ?>" required>
                                    <span class="input-group-text">%</span>
                                </div>
                                <div class="invalid-feedback">Please enter employer ETF %.</div>
                            </div>
                        </div>

                        <div class="mt-4 pt-3 border-top">
                            <button type="submit" class="btn btn-primary-green px-4 py-2">
                                <i class="fa-solid fa-floppy-disk me-1"></i> Save Configuration
                            </button>
                        </div>
                    </form>

                </div>
            </div>

            <!-- Parameters info card -->
            <div class="col-12 col-lg-4">
                <div class="card border-0 shadow-sm p-4 bg-success-subtle border-start border-5 border-success h-100" style="border-radius: 12px;">
                    <h5 class="fw-bold text-success mb-3"><i class="fa-solid fa-circle-info"></i> Parameter Details</h5>
                    <p class="small text-dark-emphasis mb-3">
                        These settings are central parameters used dynamically across other ERP modules:
                    </p>
                    <ul class="small text-dark-emphasis px-3">
                        <li class="mb-2"><strong>Default Leaf Rate</strong> is loaded automatically in the "Leaf Collection" module when weighings are recorded.</li>
                        <li class="mb-2"><strong>EPF/ETF percentages</strong> are calculated automatically during payroll generation, deduction, andpayslip outputs.</li>
                        <li class="mb-2">Updating metadata automatically modifies system-wide PDF invoice headers, reports branding, and contact displays.</li>
                    </ul>
                </div>
            </div>

        </div>

    </div>
</div>

<!-- Footer Component -->
<?php include __DIR__ . '/../includes/footer.php'; ?>
