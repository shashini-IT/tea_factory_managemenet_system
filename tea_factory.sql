-- ==========================================
-- TEA FACTORY MANAGEMENT SYSTEM DATABASE SCRIPT
-- Target Database: MySQL 8.0+
-- File: tea_factory.sql
-- ==========================================

CREATE DATABASE IF NOT EXISTS `tea_factory` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `tea_factory`;

-- Disable foreign key checks to allow clean drop & re-creation
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `activity_log`;
DROP TABLE IF EXISTS `settings`;
DROP TABLE IF EXISTS `payment`;
DROP TABLE IF EXISTS `expense`;
DROP TABLE IF EXISTS `payroll`;
DROP TABLE IF EXISTS `attendance`;
DROP TABLE IF EXISTS `employee`;
DROP TABLE IF EXISTS `sales_details`;
DROP TABLE IF EXISTS `sales`;
DROP TABLE IF EXISTS `customer`;
DROP TABLE IF EXISTS `stock`;
DROP TABLE IF EXISTS `packaging`;
DROP TABLE IF EXISTS `production_step`;
DROP TABLE IF EXISTS `production`;
DROP TABLE IF EXISTS `leaf_collection`;
DROP TABLE IF EXISTS `tea_grade`;
DROP TABLE IF EXISTS `supplier`;
DROP TABLE IF EXISTS `farmer`;
DROP TABLE IF EXISTS `admin`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. ADMIN (System Users for Authentication and Roles)
CREATE TABLE `admin` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `email` VARCHAR(100) NOT NULL UNIQUE,
  `full_name` VARCHAR(100) NOT NULL,
  `role` ENUM('Admin', 'Factory Manager', 'Weighing Clerk', 'Production Officer', 'Store Keeper', 'Accountant') NOT NULL,
  `phone` VARCHAR(20) DEFAULT NULL,
  `status` ENUM('Active', 'Inactive') DEFAULT 'Active',
  `last_login` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_username` (`username`),
  INDEX `idx_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. FARMER
CREATE TABLE `farmer` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `farmer_code` VARCHAR(20) NOT NULL UNIQUE,
  `full_name` VARCHAR(100) NOT NULL,
  `nic` VARCHAR(20) NOT NULL UNIQUE,
  `address` TEXT NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `bank_name` VARCHAR(100) NOT NULL,
  `bank_branch` VARCHAR(100) NOT NULL,
  `bank_account_no` VARCHAR(50) NOT NULL,
  `estate_name` VARCHAR(100) NOT NULL,
  `photo` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('Active', 'Inactive') DEFAULT 'Active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_farmer_code` (`farmer_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. SUPPLIER
CREATE TABLE `supplier` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `supplier_code` VARCHAR(20) NOT NULL UNIQUE,
  `name` VARCHAR(100) NOT NULL,
  `contact_person` VARCHAR(100) DEFAULT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `email` VARCHAR(100) DEFAULT NULL,
  `address` TEXT NOT NULL,
  `status` ENUM('Active', 'Inactive') DEFAULT 'Active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_supplier_code` (`supplier_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. TEA GRADE
CREATE TABLE `tea_grade` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NOT NULL UNIQUE,
  `grade_name` VARCHAR(100) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `price_per_kg` DECIMAL(10,2) NOT NULL,
  `current_stock` DECIMAL(10,2) DEFAULT '0.00',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_grade_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. LEAF COLLECTION
CREATE TABLE `leaf_collection` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `collection_code` VARCHAR(20) NOT NULL UNIQUE,
  `farmer_id` INT NOT NULL,
  `collected_date` DATE NOT NULL,
  `gross_weight` DECIMAL(10,2) NOT NULL,
  `water_deduction_pct` DECIMAL(5,2) DEFAULT '0.00',
  `leaves_deduction_pct` DECIMAL(5,2) DEFAULT '0.00',
  `net_weight` DECIMAL(10,2) NOT NULL,
  `leaf_grade_id` INT NOT NULL,
  `rate_per_kg` DECIMAL(10,2) NOT NULL,
  `net_amount` DECIMAL(12,2) NOT NULL,
  `weighing_clerk_id` INT NOT NULL,
  `status` ENUM('Pending', 'Approved', 'Paid') DEFAULT 'Pending',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_collected_date` (`collected_date`),
  FOREIGN KEY (`farmer_id`) REFERENCES `farmer` (`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`leaf_grade_id`) REFERENCES `tea_grade` (`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`weighing_clerk_id`) REFERENCES `admin` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. PRODUCTION (Batches)
CREATE TABLE `production` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `batch_number` VARCHAR(50) NOT NULL UNIQUE,
  `start_date` DATE NOT NULL,
  `end_date` DATE DEFAULT NULL,
  `total_raw_leaf_weight` DECIMAL(10,2) NOT NULL,
  `net_produced_weight` DECIMAL(10,2) DEFAULT '0.00',
  `weight_loss` DECIMAL(10,2) DEFAULT '0.00',
  `status` ENUM('Withering', 'Rolling', 'Fermentation', 'Drying', 'Sorting', 'Packing', 'Completed') DEFAULT 'Withering',
  `remarks` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_batch_number` (`batch_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. PRODUCTION STEP (Audit / Phase logs for tracking batch status)
CREATE TABLE `production_step` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `production_id` INT NOT NULL,
  `step_name` ENUM('Withering', 'Rolling', 'Fermentation', 'Drying', 'Sorting', 'Packing') NOT NULL,
  `start_time` DATETIME NOT NULL,
  `end_time` DATETIME DEFAULT NULL,
  `weight_in` DECIMAL(10,2) DEFAULT NULL,
  `weight_out` DECIMAL(10,2) DEFAULT NULL,
  `operator_name` VARCHAR(100) DEFAULT NULL,
  `remarks` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`production_id`) REFERENCES `production` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. PACKAGING
CREATE TABLE `packaging` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NOT NULL UNIQUE,
  `packaging_name` VARCHAR(100) NOT NULL,
  `quantity_in_stock` INT DEFAULT 0,
  `unit_type` VARCHAR(20) NOT NULL, -- e.g., Chests, Kraft Bags, Pkts
  `min_stock_level` INT NOT NULL DEFAULT 10,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_pkg_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. STOCK (Ledger for Tea Grades and Packaging material)
CREATE TABLE `stock` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `stock_type` ENUM('tea', 'packaging') NOT NULL,
  `tea_grade_id` INT DEFAULT NULL,
  `packaging_id` INT DEFAULT NULL,
  `transaction_type` ENUM('in', 'out') NOT NULL,
  `quantity` DECIMAL(10,2) NOT NULL,
  `batch_number` VARCHAR(50) DEFAULT NULL,
  `reference_id` VARCHAR(50) DEFAULT NULL, -- Sales invoice # or Production Batch # or Purchase order
  `remarks` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`tea_grade_id`) REFERENCES `tea_grade` (`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`packaging_id`) REFERENCES `packaging` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. CUSTOMER
CREATE TABLE `customer` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `customer_code` VARCHAR(20) NOT NULL UNIQUE,
  `company_name` VARCHAR(100) NOT NULL,
  `contact_person` VARCHAR(100) NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `email` VARCHAR(100) DEFAULT NULL,
  `address` TEXT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_customer_code` (`customer_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. SALES (Invoices)
CREATE TABLE `sales` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `invoice_number` VARCHAR(20) NOT NULL UNIQUE,
  `customer_id` INT NOT NULL,
  `sale_date` DATE NOT NULL,
  `total_amount` DECIMAL(12,2) NOT NULL,
  `discount` DECIMAL(10,2) DEFAULT '0.00',
  `net_amount` DECIMAL(12,2) NOT NULL,
  `paid_amount` DECIMAL(12,2) DEFAULT '0.00',
  `payment_status` ENUM('Unpaid', 'Partially Paid', 'Paid') DEFAULT 'Unpaid',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_invoice_number` (`invoice_number`),
  INDEX `idx_sale_date` (`sale_date`),
  FOREIGN KEY (`customer_id`) REFERENCES `customer` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. SALES DETAILS
CREATE TABLE `sales_details` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `sale_id` INT NOT NULL,
  `tea_grade_id` INT NOT NULL,
  `quantity_kg` DECIMAL(10,2) NOT NULL,
  `unit_price` DECIMAL(10,2) NOT NULL,
  `total_price` DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`tea_grade_id`) REFERENCES `tea_grade` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. EMPLOYEE
CREATE TABLE `employee` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `employee_code` VARCHAR(20) NOT NULL UNIQUE,
  `full_name` VARCHAR(100) NOT NULL,
  `nic` VARCHAR(20) NOT NULL UNIQUE,
  `designation` VARCHAR(50) NOT NULL,
  `department` VARCHAR(50) NOT NULL,
  `email` VARCHAR(100) DEFAULT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `address` TEXT NOT NULL,
  `hire_date` DATE NOT NULL,
  `basic_salary` DECIMAL(10,2) NOT NULL,
  `status` ENUM('Active', 'Resigned', 'Suspended') DEFAULT 'Active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_employee_code` (`employee_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. ATTENDANCE
CREATE TABLE `attendance` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `employee_id` INT NOT NULL,
  `date` DATE NOT NULL,
  `clock_in` TIME DEFAULT NULL,
  `clock_out` TIME DEFAULT NULL,
  `status` ENUM('Present', 'Absent', 'Leave', 'Half Day') DEFAULT 'Present',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_emp_date` (`employee_id`, `date`),
  FOREIGN KEY (`employee_id`) REFERENCES `employee` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. PAYROLL
CREATE TABLE `payroll` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `payroll_code` VARCHAR(20) NOT NULL UNIQUE,
  `employee_id` INT NOT NULL,
  `month_year` VARCHAR(7) NOT NULL, -- Format: YYYY-MM
  `basic_salary` DECIMAL(10,2) NOT NULL,
  `ot_hours` DECIMAL(5,2) DEFAULT '0.00',
  `ot_rate` DECIMAL(10,2) DEFAULT '0.00',
  `ot_amount` DECIMAL(10,2) DEFAULT '0.00',
  `allowance` DECIMAL(10,2) DEFAULT '0.00',
  `epf_employee` DECIMAL(10,2) NOT NULL, -- Employee 8%
  `epf_employer` DECIMAL(10,2) NOT NULL, -- Employer 12%
  `etf_employer` DECIMAL(10,2) NOT NULL, -- Employer 3%
  `deductions` DECIMAL(10,2) DEFAULT '0.00',
  `net_salary` DECIMAL(10,2) NOT NULL,
  `payment_status` ENUM('Pending', 'Paid') DEFAULT 'Pending',
  `payment_date` DATE DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_emp_payroll_month` (`employee_id`, `month_year`),
  FOREIGN KEY (`employee_id`) REFERENCES `employee` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. PAYMENT (Universal payouts)
CREATE TABLE `payment` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `payment_code` VARCHAR(20) NOT NULL UNIQUE,
  `payment_type` ENUM('farmer', 'employee_payroll', 'supplier', 'other') NOT NULL,
  `reference_id` INT NOT NULL, -- reference to payment type table ID (e.g. payroll id, or custom reference)
  `amount` DECIMAL(12,2) NOT NULL,
  `payment_date` DATE NOT NULL,
  `payment_method` ENUM('Cash', 'Cheque', 'Bank Transfer') NOT NULL,
  `bank_transaction_id` VARCHAR(100) DEFAULT NULL,
  `remarks` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_payment_date` (`payment_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. EXPENSE
CREATE TABLE `expense` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `expense_code` VARCHAR(20) NOT NULL UNIQUE,
  `title` VARCHAR(100) NOT NULL,
  `category` ENUM('Utility', 'Maintenance', 'Fuel', 'Fertilizer Distribution', 'Stationery', 'Other') NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `expense_date` DATE NOT NULL,
  `description` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_expense_date` (`expense_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. ACTIVITY LOG
CREATE TABLE `activity_log` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT DEFAULT NULL,
  `action` VARCHAR(100) NOT NULL,
  `details` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `admin` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. SETTINGS
CREATE TABLE `settings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `setting_key` VARCHAR(50) NOT NULL UNIQUE,
  `setting_value` TEXT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ==========================================
-- TRIGGERS TO UPDATE RUNNING BALANCES
-- ==========================================

DELIMITER $$

-- Trigger for STOCK changes: Updates tea_grade current_stock and packaging quantity_in_stock
DROP TRIGGER IF EXISTS `after_stock_insert_tea`$$
CREATE TRIGGER `after_stock_insert_tea`
AFTER INSERT ON `stock`
FOR EACH ROW
BEGIN
  IF NEW.stock_type = 'tea' AND NEW.tea_grade_id IS NOT NULL THEN
    IF NEW.transaction_type = 'in' THEN
      UPDATE `tea_grade` 
      SET `current_stock` = `current_stock` + NEW.quantity 
      WHERE `id` = NEW.tea_grade_id;
    ELSEIF NEW.transaction_type = 'out' THEN
      UPDATE `tea_grade` 
      SET `current_stock` = `current_stock` - NEW.quantity 
      WHERE `id` = NEW.tea_grade_id;
    END IF;
  END IF;
  
  -- If it's packaging stock
  IF NEW.stock_type = 'packaging' AND NEW.packaging_id IS NOT NULL THEN
    IF NEW.transaction_type = 'in' THEN
      UPDATE `packaging` 
      SET `quantity_in_stock` = `quantity_in_stock` + CAST(NEW.quantity AS SIGNED) 
      WHERE `id` = NEW.packaging_id;
    ELSEIF NEW.transaction_type = 'out' THEN
      UPDATE `packaging` 
      SET `quantity_in_stock` = `quantity_in_stock` - CAST(NEW.quantity AS SIGNED) 
      WHERE `id` = NEW.packaging_id;
    END IF;
  END IF;
END$$

DELIMITER ;


-- ==========================================
-- INSERT INITIAL SEED DATA
-- ==========================================

-- 1. Settings Setup
INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('factory_name', 'Bio Tea Ceylon Private Limited'),
('factory_address', '102, Estate Road, Ella, Sri Lanka'),
('factory_phone', '+94 57 222 3456'),
('factory_email', 'info@bioteaceylon.lk'),
('default_leaf_rate_per_kg', '280.00'),
('epf_employee_pct', '8.00'),
('epf_employer_pct', '12.00'),
('etf_employer_pct', '3.00'),
('currency', 'LKR');

-- 2. System Roles (Hashed Passwords)
-- Admin123!, Manager123!, Clerk123!, Prod123!, Store123!, Acc123!
INSERT INTO `admin` (`username`, `password`, `email`, `full_name`, `role`, `phone`, `status`) VALUES
('admin', '$2y$10$u7JD6ycom5ABQRkhuGNLB.oawzF1uGat2HQBe1AF7KM4NYPTu3ynm', 'admin@bioteaceylon.lk', 'Saman Kumara', 'Admin', '+94771234567', 'Active'),
('manager', '$2y$10$iSV0gFeTilL89FZ8bu.aIeLeZKURy37UrzkICrVC6.NTf5WGENxPa', 'manager@bioteaceylon.lk', 'Ruwan Silva', 'Factory Manager', '+94772345678', 'Active'),
('clerk', '$2y$10$rJirkFP5JadYBUTT6UGDi.2LrX4mEfWJyKkZFsP/BoF4AJZcoPPFm', 'clerk@bioteaceylon.lk', 'Nimal Perera', 'Weighing Clerk', '+94773456789', 'Active'),
('production', '$2y$10$zH47.bh0BU4niYBl6p/Yy.EQX5/2o9EB9XWgMwTskcId.rFh7aUo6', 'production@bioteaceylon.lk', 'Kasun Jayasinghe', 'Production Officer', '+94774567890', 'Active'),
('store', '$2y$10$pMsJjZMM0xi9WUMIxrKOhOE6pmkgZzvFg/y1YypgJXB9fhHPIToPW', 'store@bioteaceylon.lk', 'Pathum Fonseka', 'Store Keeper', '+94775678901', 'Active'),
('accountant', '$2y$10$JIhN56e05a0JLqGspgBCoOYdqVFN2I7qhDWZAoV2qJC5IvgxjRqHu', 'finance@bioteaceylon.lk', 'Dilhani Senanayake', 'Accountant', '+94776789012', 'Active');

-- 3. Tea Grades
INSERT INTO `tea_grade` (`code`, `grade_name`, `description`, `price_per_kg`, `current_stock`) VALUES
('BOP', 'Broken Orange Pekoe', 'Fine leaf grade with strong flavor, very popular for export markets.', 1250.00, 0.00),
('BOPF', 'Broken Orange Pekoe Fannings', 'Smaller particles, brews quickly, strong cup properties.', 1100.00, 0.00),
('OP', 'Orange Pekoe', 'Long, wiry leaves without tips. Light liquor with delicate taste.', 1400.00, 0.00),
('PEKOE', 'Pekoe', 'Curled leaves, mellow character with medium strength.', 1300.00, 0.00),
('DUST1', 'Dust 1', 'Fine granular texture, yields thick and strong liquor.', 950.00, 0.00);

-- 4. Farmers
INSERT INTO `farmer` (`farmer_code`, `full_name`, `nic`, `address`, `phone`, 'email',`bank_name`, `bank_branch`, `bank_account_no`, `estate_name`, `status`) VALUES
('FMR0001', 'K. M. Gunawardena', '651234567V', '45, Ella Road, Bandarawela', '+94711122334', 'Bank of Ceylon', 'Bandarawela', '0007654321', 'Green Hills Estate', 'Active'),
('FMR0002', 'M. N. Selvakumar', '720987654V', '12, Tea View Viewpoint, Ella', '+94712233445', 'Commercial Bank', 'Ella', '8012345678', 'Ella Mist Estate', 'Active'),
('FMR0003', 'R. M. Pathirana', '814567890V', '88, Ravana Falls Lane, Ella', '+94713344556', 'People\'s Bank', 'Demodara', '1200005432', 'Ravana Heights Estate', 'Active'),
('FMR0004', 'L. K. Wickramasinghe', '907654321V', '23A, Passara Road, Badulla', '+94714455667', 'National Savings Bank', 'Badulla', '1004561239', 'Valley View Gardens', 'Active');

-- 5. Suppliers (e.g. fertilizer, packaging bags)
INSERT INTO `supplier` (`supplier_code`, `name`, `contact_person`, `phone`, `email`, `address`, `status`) VALUES
('SPL0001', 'Lanka Agro Fertilizers', 'Mr. Priyantha', '+94112345678', 'sales@lankaagro.lk', '25, Colombo Road, Gampaha', 'Active'),
('SPL0002', 'Packwell Industries', 'Mr. Naushad', '+94112987654', 'info@packwell.lk', '140, Negombo Road, Ja-Ela', 'Active');

-- 6. Packaging Stock Initializers
INSERT INTO `packaging` (`code`, `packaging_name`, `quantity_in_stock`, `unit_type`, `min_stock_level`) VALUES
('PKG-CHEST', 'Wooden Tea Export Chest (50kg)', 120, 'Chests', 20),
('PKG-KRAFT-10', 'Large Kraft Paper Sack (10kg)', 350, 'Sacks', 50),
('PKG-PACK-1KG', 'Retail Bio-Tea Packet (1kg)', 800, 'Packets', 100),
('PKG-PACK-500G', 'Retail Bio-Tea Packet (500g)', 1500, 'Packets', 150);

-- 7. Employees
INSERT INTO `employee` (`employee_code`, `full_name`, `nic`, `designation`, `department`, `email`, `phone`, `address`, `hire_date`, `basic_salary`, `status`) VALUES
('EMP0001', 'Sunil Shantha', '853456789V', 'Weighing Clerk Helper', 'Collection', 'sunil@bioteaceylon.lk', '+94751122334', '12/C, Ella Town', '2024-01-15', 45000.00, 'Active'),
('EMP0002', 'Jayantha Perera', '891122334V', 'Factory Assistant', 'Production', 'jayantha@bioteaceylon.lk', '+94752233445', 'Demodara Road, Ella', '2024-02-10', 40000.00, 'Active'),
('EMP0003', 'Anura Bandara', '920044556V', 'Boiler Operator', 'Production', 'anura@bioteaceylon.lk', '+94753344556', 'Passara Junction, Badulla', '2023-11-01', 55000.00, 'Active');

-- 8. Customers (Wholesale / Exporters)
INSERT INTO `customer` (`customer_code`, `company_name`, `contact_person`, `phone`, `email`, `address`) VALUES
('CST0001', 'Ceylon Tea Exporters PLC', 'Mr. Ranil De Silva', '+94114455667', 'exports@ceylontea.lk', '50, Vauxhall Street, Colombo 02'),
('CST0002', 'Nippon Organic Blends', 'Yuto Sato', '+8135551234', 'sato@nipponorganic.jp', '3-2-1 Chiyoda-ku, Tokyo, Japan');

-- 9. Setup Initial Stock Transactions (Inward Tea & Packaging to populate values)
-- (This triggers current_stock updates in tea_grade and packaging)
INSERT INTO `stock` (`stock_type`, `tea_grade_id`, `packaging_id`, `transaction_type`, `quantity`, `batch_number`, `reference_id`, `remarks`) VALUES
('tea', 1, NULL, 'in', 500.00, 'BAT-2026-001', 'REF-INIT', 'Initial graded tea stock setup'),
('tea', 2, NULL, 'in', 800.00, 'BAT-2026-001', 'REF-INIT', 'Initial fannings tea stock setup'),
('tea', 3, NULL, 'in', 350.00, 'BAT-2026-002', 'REF-INIT', 'Initial OP tea stock setup'),
('tea', 4, NULL, 'in', 420.00, 'BAT-2026-002', 'REF-INIT', 'Initial Pekoe tea stock setup'),
('tea', 5, NULL, 'in', 210.00, 'BAT-2026-003', 'REF-INIT', 'Initial Dust tea stock setup');

-- 10. Sample leaf collection (past collections)
INSERT INTO `leaf_collection` (`collection_code`, `farmer_id`, `collected_date`, `gross_weight`, `water_deduction_pct`, `leaves_deduction_pct`, `net_weight`, `leaf_grade_id`, `rate_per_kg`, `net_amount`, `weighing_clerk_id`, `status`) VALUES
('COL-0000001', 1, '2026-07-01', 150.00, 2.00, 1.00, 145.50, 1, 280.00, 40740.00, 3, 'Approved'),
('COL-0000002', 2, '2026-07-01', 220.00, 1.50, 1.00, 214.50, 1, 280.00, 60060.00, 3, 'Approved'),
('COL-0000003', 3, '2026-07-02', 90.00, 3.00, 2.00, 85.50, 2, 280.00, 23940.00, 3, 'Pending'),
('COL-0000004', 4, '2026-07-02', 310.00, 1.00, 1.00, 303.80, 3, 280.00, 85064.00, 3, 'Approved'),
('COL-0000005', 1, '2026-07-03', 180.00, 2.00, 1.50, 173.70, 1, 280.00, 48636.00, 3, 'Pending');

-- 11. Production batch logs
INSERT INTO `production` (`batch_number`, `start_date`, `end_date`, `total_raw_leaf_weight`, `net_produced_weight`, `weight_loss`, `status`, `remarks`) VALUES
('BAT-2026-001', '2026-07-01', '2026-07-02', 360.00, 315.00, 45.00, 'Completed', 'Very high quality organic leaves processing'),
('BAT-2026-002', '2026-07-02', '2026-07-03', 303.80, 268.00, 35.80, 'Completed', 'Processed as OP grade'),
('BAT-2026-003', '2026-07-03', NULL, 500.00, 0.00, 0.00, 'Drying', 'Currently in dryer unit');

-- 12. Production Steps log for Batch 3
INSERT INTO `production_step` (`production_id`, `step_name`, `start_time`, `end_time`, `weight_in`, `weight_out`, `operator_name`, `remarks`) VALUES
(3, 'Withering', '2026-07-03 08:00:00', '2026-07-03 16:00:00', 500.00, 480.00, 'EMP0002', 'Withering completed in 8 hours'),
(3, 'Rolling', '2026-07-03 16:30:00', '2026-07-03 17:30:00', 480.00, 478.00, 'EMP0002', 'Standard roller speed'),
(3, 'Fermentation', '2026-07-03 18:00:00', '2026-07-03 20:30:00', 478.00, 478.00, 'EMP0003', 'Controlled humidity'),
(3, 'Drying', '2026-07-03 21:00:00', NULL, 478.00, NULL, 'EMP0003', 'In progress');

-- 13. Sales and details
INSERT INTO `sales` (`invoice_number`, `customer_id`, `sale_date`, `total_amount`, `discount`, `net_amount`, `paid_amount`, `payment_status`) VALUES
('INV-2026-0001', 1, '2026-07-02', 150000.00, 5000.00, 145000.00, 145000.00, 'Paid'),
('INV-2026-0002', 2, '2026-07-03', 450000.00, 0.00, 450000.00, 200000.00, 'Partially Paid');

INSERT INTO `sales_details` (`sale_id`, `tea_grade_id`, `quantity_kg`, `unit_price`, `total_price`) VALUES
(1, 1, 100.00, 1250.00, 125000.00),
(1, 2, 25.00, 1000.00, 25000.00),
(2, 3, 300.00, 1400.00, 420000.00),
(2, 5, 31.57, 950.00, 30000.00);

-- Subtract the sold tea from graded stock (through transaction ledger)
INSERT INTO `stock` (`stock_type`, `tea_grade_id`, `packaging_id`, `transaction_type`, `quantity`, `reference_id`, `remarks`) VALUES
('tea', 1, NULL, 'out', 100.00, 'INV-2026-0001', 'Sale to Ceylon Tea Exporters'),
('tea', 2, NULL, 'out', 25.00, 'INV-2026-0001', 'Sale to Ceylon Tea Exporters'),
('tea', 3, NULL, 'out', 300.00, 'INV-2026-0002', 'Sale to Nippon Organic Blends'),
('tea', 5, NULL, 'out', 31.57, 'INV-2026-0002', 'Sale to Nippon Organic Blends');

-- 14. Attendance records
INSERT INTO `attendance` (`employee_id`, `date`, `clock_in`, `clock_out`, `status`) VALUES
(1, '2026-07-01', '08:00:00', '17:00:00', 'Present'),
(2, '2026-07-01', '08:02:00', '17:05:00', 'Present'),
(3, '2026-07-01', '07:45:00', '17:30:00', 'Present'),
(1, '2026-07-02', '08:05:00', '17:00:00', 'Present'),
(2, '2026-07-02', '08:00:00', '17:10:00', 'Present'),
(3, '2026-07-02', '07:50:00', '17:00:00', 'Present'),
(1, '2026-07-03', '08:01:00', '17:03:00', 'Present'),
(2, '2026-07-03', '08:15:00', '12:00:00', 'Half Day'),
(3, '2026-07-03', '07:55:00', '17:05:00', 'Present');

-- 15. Expenses
INSERT INTO `expense` (`expense_code`, `title`, `category`, `amount`, `expense_date`, `description`) VALUES
('EXP-2026-0001', 'Boiler Maintenance July', 'Maintenance', 18500.00, '2026-07-01', 'Routine safety test and parts replacement for Boiler #01'),
('EXP-2026-0002', 'CEB Electricity Bill June', 'Utility', 74200.00, '2026-07-02', 'Monthly electricity charges for the processing plant');

-- 16. Activity logs initial
INSERT INTO `activity_log` (`user_id`, `action`, `details`, `ip_address`) VALUES
(1, 'Database Seeded', 'Completed initial setup and seed of all database tables and settings.', '127.0.0.1');

-- Enable foreign keys back
SET FOREIGN_KEY_CHECKS = 1;
