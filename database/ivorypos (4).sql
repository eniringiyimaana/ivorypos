-- XAMPP-Lite 8.5.5
-- https://xampplite.sf.net/
-- ----------------------------------------------------------------
-- Server version: 11.4.10-MariaDB-log
-- Date: Fri, 02 Oct 2026 07:50:25 +0100

-- MySQL compatibility and import directives (DO NOT REMOVE)
/*!40101 SET NAMES utf8 */;
/*!50503 SET NAMES utf8mb4 */;
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;


-- Table `debtors` ================================================
CREATE TABLE `debtors` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `debtor_code` varchar(50) NOT NULL,
  `name` varchar(200) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `city` varchar(50) DEFAULT NULL,
  `state` varchar(50) DEFAULT NULL,
  `zip_code` varchar(20) DEFAULT NULL,
  `country` varchar(50) DEFAULT NULL,
  `total_debt` decimal(15,2) DEFAULT 0.00,
  `paid_amount` decimal(15,2) DEFAULT 0.00,
  `balance_due` decimal(15,2) DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `is_deleted` tinyint(1) DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `debtor_code` (`debtor_code`),
  KEY `created_by` (`created_by`),
  KEY `idx_debtors_name` (`name`),
  KEY `idx_debtors_balance` (`balance_due`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
--
INSERT INTO `debtors` (`id`, `debtor_code`, `name`, `email`, `phone`, `address`, `city`, `state`, `zip_code`, `country`, `total_debt`, `paid_amount`, `balance_due`, `notes`, `is_active`, `is_deleted`, `created_by`, `created_at`, `updated_at`) VALUES
  (15,	'DR-0001',	'MATHIUS',	'',	'',	'',	'Kampala',	'',	'',	'Uganda',	2297000.00,	900000.00,	1397000.00,	'',	1,	0,	1,	'2026-07-27 07:37:30',	'2026-10-02 08:38:34'),
  (16,	'DR-0002',	'NATU FILTERS COMPANY',	'',	'',	'',	'Kampala',	'',	'',	'Uganda',	0.00,	0.00,	0.00,	'',	1,	1,	1,	'2026-07-30 07:46:11',	'2026-10-02 08:05:43'),
  (17,	'DR-0003',	'ISAIAH ENG',	'',	'0701452701',	'',	'',	'',	'',	'',	0.00,	0.00,	0.00,	'',	1,	1,	1,	'2026-10-01 10:51:23',	'2026-10-02 08:04:44'),
  (18,	'DR-0004',	'ISAIAH ENG',	'belindajimpro@gmail.com',	'0701452701',	'Allen Rd',	'Kampala',	'',	'',	'Uganda',	240000.00,	0.00,	240000.00,	'',	1,	0,	1,	'2026-10-02 08:08:19',	'2026-10-02 08:11:26');


-- Table `company_settings` =======================================
CREATE TABLE `company_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_name` varchar(100) NOT NULL,
  `company_logo` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `city` varchar(50) DEFAULT NULL,
  `state` varchar(50) DEFAULT NULL,
  `zip_code` varchar(20) DEFAULT NULL,
  `country` varchar(50) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `website` varchar(100) DEFAULT NULL,
  `tax_number` varchar(50) DEFAULT NULL,
  `registration_number` varchar(50) DEFAULT NULL,
  `default_tax_rate` decimal(5,2) DEFAULT 0.00,
  `currency_symbol` varchar(10) DEFAULT '$',
  `currency_code` varchar(3) DEFAULT 'USD',
  `invoice_prefix` varchar(10) DEFAULT 'INV-',
  `invoice_starting_number` int(11) DEFAULT 1000,
  `receipt_header` text DEFAULT NULL,
  `receipt_footer` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
--
INSERT INTO `company_settings` (`id`, `company_name`, `company_logo`, `address`, `city`, `state`, `zip_code`, `country`, `phone`, `email`, `website`, `tax_number`, `registration_number`, `default_tax_rate`, `currency_symbol`, `currency_code`, `invoice_prefix`, `invoice_starting_number`, `receipt_header`, `receipt_footer`, `created_at`, `updated_at`) VALUES
  (1,	'BELIJIM AUTO PARTS',	'69ac0b7f38c7d_water.png',	'123 Main Street Kampala',	'Kampala',	'KA',	'10001',	'Uganda',	'0758615011',	'belindajimpro@gmail.com',	'',	'',	NULL,	10.00,	'shs',	'UGX',	'INV-',	1000,	'Thank you for shopping with us!',	'Returns accepted within 30 days with receipt.',	'2026-03-06 06:21:07',	'2026-07-21 17:36:08');


-- Table `payment_methods` ========================================
CREATE TABLE `payment_methods` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `code` varchar(20) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `is_deleted` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
--
INSERT INTO `payment_methods` (`id`, `name`, `code`, `is_active`, `is_deleted`, `created_at`, `updated_at`) VALUES
  (1,	'Cash',	'cash',	1,	0,	'2026-03-06 06:21:07',	'2026-03-06 06:21:07'),
  (2,	'Credit Card',	'card',	1,	0,	'2026-03-06 06:21:07',	'2026-03-06 06:21:07'),
  (3,	'Bank Transfer',	'bank',	1,	0,	'2026-03-06 06:21:07',	'2026-03-06 06:21:07'),
  (4,	'Mobile Money',	'mobile_money',	1,	0,	'2026-03-06 06:21:07',	'2026-03-06 06:21:07'),
  (5,	'Check',	'check',	1,	0,	'2026-03-06 06:21:07',	'2026-03-06 06:21:07');


-- Table `expense_categories` =====================================
CREATE TABLE `expense_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `is_deleted` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
--


-- Table `debtor_transactions` ====================================
CREATE TABLE `debtor_transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaction_number` varchar(50) NOT NULL,
  `debtor_id` int(11) NOT NULL,
  `transaction_date` date NOT NULL,
  `sub_total` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `balance_due` decimal(15,2) NOT NULL DEFAULT 0.00,
  `status` enum('pending','partial','paid','overdue') DEFAULT 'pending',
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_deleted` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `transaction_number` (`transaction_number`),
  KEY `debtor_id` (`debtor_id`),
  KEY `status` (`status`),
  KEY `idx_transactions_date` (`transaction_date`),
  KEY `debtor_transactions_ibfk_2` (`created_by`),
  CONSTRAINT `debtor_transactions_ibfk_1` FOREIGN KEY (`debtor_id`) REFERENCES `debtors` (`id`) ON DELETE CASCADE,
  CONSTRAINT `debtor_transactions_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=35 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
--
INSERT INTO `debtor_transactions` (`id`, `transaction_number`, `debtor_id`, `transaction_date`, `sub_total`, `tax_amount`, `total_amount`, `paid_amount`, `balance_due`, `status`, `notes`, `created_by`, `created_at`, `updated_at`, `is_deleted`) VALUES
  (15,	'TR-0001',	15,	'2026-07-27',	50000.00,	0.00,	50000.00,	50000.00,	-50000.00,	'paid',	'ITEMS SOLD ON CREDIT FROM 26/02/2026-23/05/2026',	1,	'2026-07-27 07:50:08',	'2026-10-02 08:15:06',	0),
  (16,	'TR-0002',	15,	'2026-07-27',	20000.00,	0.00,	20000.00,	20000.00,	-20000.00,	'paid',	'',	1,	'2026-07-27 07:50:55',	'2026-10-02 08:15:32',	0),
  (17,	'TR-0003',	15,	'2026-07-27',	150000.00,	0.00,	150000.00,	150000.00,	-150000.00,	'paid',	'',	1,	'2026-07-27 07:53:58',	'2026-10-02 08:15:57',	0),
  (18,	'TR-0004',	15,	'2026-07-27',	130000.00,	0.00,	130000.00,	0.00,	130000.00,	'pending',	'',	1,	'2026-07-27 07:57:26',	'2026-07-27 07:57:26',	0),
  (19,	'TR-0005',	15,	'2026-07-27',	110000.00,	0.00,	110000.00,	0.00,	110000.00,	'pending',	'ITEMS ON CREDIT FROM 26/2/2026-23/5/2026',	1,	'2026-07-27 08:04:29',	'2026-07-27 08:04:29',	0),
  (20,	'TR-0006',	15,	'2026-07-27',	300000.00,	0.00,	300000.00,	0.00,	300000.00,	'pending',	'',	1,	'2026-07-27 08:07:33',	'2026-07-27 08:07:33',	0),
  (21,	'TR-0007',	15,	'2026-07-27',	135000.00,	0.00,	135000.00,	0.00,	135000.00,	'pending',	'',	1,	'2026-07-27 08:10:24',	'2026-07-27 08:10:24',	0),
  (22,	'TR-0008',	15,	'2026-07-27',	182000.00,	0.00,	182000.00,	0.00,	182000.00,	'pending',	'',	1,	'2026-07-27 08:16:41',	'2026-07-27 08:16:41',	0),
  (23,	'TR-0009',	15,	'2026-07-27',	190000.00,	0.00,	190000.00,	0.00,	190000.00,	'pending',	'',	1,	'2026-07-27 08:21:45',	'2026-07-27 08:21:45',	0),
  (24,	'TR-0010',	15,	'2026-07-27',	340000.00,	0.00,	340000.00,	340000.00,	-340000.00,	'paid',	'',	1,	'2026-07-27 08:25:17',	'2026-10-02 08:17:05',	0),
  (25,	'TR-0011',	15,	'2026-07-27',	70000.00,	0.00,	70000.00,	0.00,	70000.00,	'pending',	'',	1,	'2026-07-27 08:26:49',	'2026-07-27 08:26:49',	0),
  (26,	'TR-0012',	15,	'2026-07-27',	340000.00,	0.00,	340000.00,	340000.00,	-340000.00,	'paid',	'OUTSTANDING BALANCE',	1,	'2026-07-27 08:31:02',	'2026-10-02 08:16:14',	0),
  (27,	'TR-0013',	16,	'2026-05-25',	40000.00,	0.00,	40000.00,	0.00,	40000.00,	'pending',	'',	1,	'2026-07-30 07:50:16',	'2026-10-02 08:05:43',	1),
  (28,	'TR-0014',	16,	'2026-07-30',	25000.00,	0.00,	25000.00,	0.00,	25000.00,	'pending',	'',	1,	'2026-07-30 07:51:14',	'2026-10-02 08:05:16',	1),
  (29,	'TR-0015',	16,	'2026-05-28',	600000.00,	0.00,	600000.00,	0.00,	600000.00,	'pending',	'',	1,	'2026-07-30 08:01:35',	'2026-10-02 08:05:30',	1),
  (30,	'TR-0016',	17,	'2026-09-30',	150000.00,	0.00,	150000.00,	0.00,	150000.00,	'pending',	'',	1,	'2026-10-01 10:55:11',	'2026-10-01 17:41:23',	1),
  (31,	'TR-0017',	18,	'2026-09-30',	240000.00,	0.00,	240000.00,	0.00,	240000.00,	'pending',	'',	1,	'2026-10-02 08:11:26',	'2026-10-02 08:11:26',	0),
  (32,	'TR-0018',	15,	'2026-08-24',	80000.00,	0.00,	80000.00,	0.00,	80000.00,	'pending',	'',	1,	'2026-10-02 08:25:01',	'2026-10-02 08:25:01',	0),
  (33,	'TR-0019',	15,	'2026-09-12',	100000.00,	0.00,	100000.00,	0.00,	100000.00,	'pending',	'',	1,	'2026-10-02 08:35:19',	'2026-10-02 08:35:19',	0),
  (34,	'TR-0020',	15,	'2026-09-28',	100000.00,	0.00,	100000.00,	0.00,	100000.00,	'pending',	'',	1,	'2026-10-02 08:38:34',	'2026-10-02 08:38:34',	0);


-- Table `customer_payments` ======================================
CREATE TABLE `customer_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `payment_number` varchar(50) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `invoice_id` int(11) DEFAULT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payment_method_id` int(11) DEFAULT NULL,
  `reference_number` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `payment_number` (`payment_number`),
  KEY `invoice_id` (`invoice_id`),
  KEY `payment_method_id` (`payment_method_id`),
  KEY `created_by` (`created_by`),
  KEY `idx_customer_payments_customer` (`customer_id`),
  CONSTRAINT `customer_payments_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `customer_payments_ibfk_2` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_payments_ibfk_3` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE SET NULL,
  CONSTRAINT `customer_payments_ibfk_4` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
--
INSERT INTO `customer_payments` (`id`, `payment_number`, `customer_id`, `invoice_id`, `payment_date`, `amount`, `payment_method_id`, `reference_number`, `notes`, `created_by`, `created_at`, `updated_at`) VALUES
  (2,	'PAY-C-1001',	3,	4,	'2026-10-01',	400000.00,	1,	'',	'POS Sale - INV-1001',	1,	'2026-10-01 08:08:59',	'2026-10-01 08:08:59'),
  (3,	'PAY-C-1002',	3,	5,	'2026-10-01',	50000.00,	1,	'',	'POS Sale - INV-1002',	1,	'2026-10-01 08:14:35',	'2026-10-01 08:14:35'),
  (4,	'PAY-C-1003',	3,	6,	'2026-10-01',	180000.00,	1,	'',	'POS Sale - INV-1003',	1,	'2026-10-01 08:17:37',	'2026-10-01 08:17:37'),
  (5,	'PAY-C-1004',	3,	8,	'2026-10-02',	50000.00,	3,	'',	'POS Sale - INV-1005',	1,	'2026-10-02 07:52:27',	'2026-10-02 07:52:27');


-- Table `vendor_payments` ========================================
CREATE TABLE `vendor_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `payment_number` varchar(50) NOT NULL,
  `vendor_id` int(11) NOT NULL,
  `bill_id` int(11) DEFAULT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payment_method_id` int(11) DEFAULT NULL,
  `reference_number` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `payment_number` (`payment_number`),
  KEY `bill_id` (`bill_id`),
  KEY `payment_method_id` (`payment_method_id`),
  KEY `created_by` (`created_by`),
  KEY `idx_vendor_payments_vendor` (`vendor_id`),
  CONSTRAINT `vendor_payments_ibfk_1` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`),
  CONSTRAINT `vendor_payments_ibfk_2` FOREIGN KEY (`bill_id`) REFERENCES `bills` (`id`) ON DELETE SET NULL,
  CONSTRAINT `vendor_payments_ibfk_3` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE SET NULL,
  CONSTRAINT `vendor_payments_ibfk_4` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
--


-- Table `expenses` ===============================================
CREATE TABLE `expenses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `expense_number` varchar(50) NOT NULL,
  `category_id` int(11) NOT NULL,
  `expense_date` date NOT NULL,
  `amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `description` text DEFAULT NULL,
  `vendor_id` int(11) DEFAULT NULL,
  `payment_method_id` int(11) DEFAULT NULL,
  `reference_number` varchar(100) DEFAULT NULL,
  `receipt_image` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `expense_number` (`expense_number`),
  KEY `category_id` (`category_id`),
  KEY `vendor_id` (`vendor_id`),
  KEY `payment_method_id` (`payment_method_id`),
  KEY `created_by` (`created_by`),
  KEY `idx_expenses_date` (`expense_date`),
  CONSTRAINT `expenses_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `expense_categories` (`id`),
  CONSTRAINT `expenses_ibfk_2` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL,
  CONSTRAINT `expenses_ibfk_3` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE SET NULL,
  CONSTRAINT `expenses_ibfk_4` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
--


-- Table `debtor_payments` ========================================
CREATE TABLE `debtor_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `payment_number` varchar(50) NOT NULL,
  `debtor_id` int(11) NOT NULL,
  `transaction_id` int(11) DEFAULT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `payment_method_id` int(11) DEFAULT NULL,
  `reference_number` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `payment_number` (`payment_number`),
  KEY `debtor_id` (`debtor_id`),
  KEY `payment_method_id` (`payment_method_id`),
  KEY `created_by` (`created_by`),
  KEY `idx_debtor_payments_date` (`payment_date`),
  KEY `transaction_id` (`transaction_id`),
  CONSTRAINT `debtor_payments_ibfk_1` FOREIGN KEY (`debtor_id`) REFERENCES `debtors` (`id`) ON DELETE CASCADE,
  CONSTRAINT `debtor_payments_ibfk_2` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE SET NULL,
  CONSTRAINT `debtor_payments_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `debtor_payments_ibfk_4` FOREIGN KEY (`transaction_id`) REFERENCES `debtor_transactions` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
--
INSERT INTO `debtor_payments` (`id`, `payment_number`, `debtor_id`, `transaction_id`, `payment_date`, `amount`, `payment_method_id`, `reference_number`, `notes`, `created_by`, `created_at`, `updated_at`) VALUES
  (6,	'DEBT-PAY-1001',	15,	15,	'2026-10-02',	50000.00,	1,	'',	'',	1,	'2026-10-02 08:15:06',	'2026-10-02 08:15:06'),
  (7,	'DEBT-PAY-1002',	15,	16,	'2026-10-02',	20000.00,	1,	'',	'',	1,	'2026-10-02 08:15:32',	'2026-10-02 08:15:32'),
  (8,	'DEBT-PAY-1003',	15,	17,	'2026-10-02',	150000.00,	1,	'',	'',	1,	'2026-10-02 08:15:57',	'2026-10-02 08:15:57'),
  (9,	'DEBT-PAY-1004',	15,	26,	'2026-10-02',	340000.00,	1,	'',	'',	1,	'2026-10-02 08:16:14',	'2026-10-02 08:16:14'),
  (10,	'DEBT-PAY-1005',	15,	24,	'2026-10-02',	340000.00,	1,	'',	'',	1,	'2026-10-02 08:17:05',	'2026-10-02 08:17:05');


-- Table `debtor_transaction_items` ===============================
CREATE TABLE `debtor_transaction_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaction_id` int(11) NOT NULL,
  `item_code` varchar(100) DEFAULT NULL,
  `item_name` varchar(255) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `unit_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `transaction_id` (`transaction_id`),
  CONSTRAINT `debtor_transaction_items_ibfk_1` FOREIGN KEY (`transaction_id`) REFERENCES `debtor_transactions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=81 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
--
INSERT INTO `debtor_transaction_items` (`id`, `transaction_id`, `item_code`, `item_name`, `quantity`, `unit_price`, `total_price`, `notes`, `created_at`) VALUES
  (22,	15,	'26510337',	'AIRCLEANER',	1,	50000.00,	50000.00,	'',	'2026-07-27 07:50:08'),
  (23,	16,	'2654403',	'FILTER',	1,	20000.00,	20000.00,	'',	'2026-07-27 07:50:55'),
  (24,	17,	'26561117',	'FUEL FILTER',	1,	15000.00,	15000.00,	'',	'2026-07-27 07:53:58'),
  (25,	17,	'265617050',	'OIL FILTER',	1,	15000.00,	15000.00,	'',	'2026-07-27 07:53:58'),
  (26,	17,	'26510337',	'AIRCLEANER',	1,	50000.00,	50000.00,	'',	'2026-07-27 07:53:58'),
  (27,	17,	'26510380',	'AIRCLEANER',	1,	70000.00,	70000.00,	'',	'2026-07-27 07:53:58'),
  (28,	18,	'2654407',	'FILTER',	1,	40000.00,	40000.00,	'',	'2026-07-27 07:57:26'),
  (29,	18,	'2654403',	'FILTER',	1,	20000.00,	20000.00,	'',	'2026-07-27 07:57:26'),
  (30,	18,	'2654403',	'FILTER',	1,	20000.00,	20000.00,	'',	'2026-07-27 07:57:26'),
  (31,	18,	'26510337',	'AIRCLEANER',	1,	50000.00,	50000.00,	'',	'2026-07-27 07:57:26'),
  (32,	19,	'2654403',	'FILTER',	1,	20000.00,	20000.00,	'',	'2026-07-27 08:04:29'),
  (33,	19,	'26560163',	'FILTER',	1,	30000.00,	30000.00,	'',	'2026-07-27 08:04:29'),
  (34,	19,	'265617050',	'OIL FILTER',	1,	15000.00,	15000.00,	'',	'2026-07-27 08:04:29'),
  (35,	19,	'26561117',	'FUEL FITER',	1,	15000.00,	15000.00,	'',	'2026-07-27 08:04:29'),
  (36,	19,	'26510205',	'AIRCLEANER',	1,	30000.00,	30000.00,	'',	'2026-07-27 08:04:29'),
  (37,	20,	'2654403',	'FILTER',	1,	20000.00,	20000.00,	'',	'2026-07-27 08:07:33'),
  (38,	20,	'4461492',	'FILTER',	1,	30000.00,	30000.00,	'',	'2026-07-27 08:07:33'),
  (39,	20,	'26550001',	'WATER FILTER',	1,	50000.00,	50000.00,	'',	'2026-07-27 08:07:33'),
  (40,	20,	'6I-2502/3',	'AIRCLEANER',	1,	200000.00,	200000.00,	'',	'2026-07-27 08:07:33'),
  (41,	21,	'26510337',	'AIRCLEANER',	1,	50000.00,	50000.00,	'',	'2026-07-27 08:10:24'),
  (42,	21,	'4461492',	'FILTER',	1,	30000.00,	30000.00,	'',	'2026-07-27 08:10:24'),
  (43,	21,	'2654403',	'FILTER',	1,	20000.00,	20000.00,	'',	'2026-07-27 08:10:24'),
  (44,	21,	'2654403',	'FILTER',	1,	20000.00,	20000.00,	'',	'2026-07-27 08:10:24'),
  (45,	21,	'26561117',	'FUEL FILTER',	1,	15000.00,	15000.00,	'',	'2026-07-27 08:10:24'),
  (46,	22,	'135326206',	'AIRCLEANER',	1,	50000.00,	50000.00,	'',	'2026-07-27 08:16:41'),
  (47,	22,	'2654403',	'FILTER',	1,	2000.00,	2000.00,	'',	'2026-07-27 08:16:41'),
  (48,	22,	'4461492',	'FILTER',	1,	30000.00,	30000.00,	'',	'2026-07-27 08:16:41'),
  (49,	22,	'26510337',	'AIRCLEANER',	1,	50000.00,	50000.00,	'',	'2026-07-27 08:16:41'),
  (50,	22,	'PRIME PUMP',	'PUMP',	1,	50000.00,	50000.00,	'',	'2026-07-27 08:16:41'),
  (51,	23,	'2654403',	'FILTER',	1,	20000.00,	20000.00,	'',	'2026-07-27 08:21:45'),
  (52,	23,	'4461492',	'FILTER',	1,	30000.00,	30000.00,	'',	'2026-07-27 08:21:45'),
  (53,	23,	'OIL PRESSURE SWITCH',	'SWITCH',	1,	50000.00,	50000.00,	'',	'2026-07-27 08:21:45'),
  (54,	23,	'RADIATOR CAP',	'RADIATOR PART',	1,	30000.00,	30000.00,	'',	'2026-07-27 08:21:45'),
  (55,	23,	'462-7133',	'FILTER',	1,	60000.00,	60000.00,	'',	'2026-07-27 08:21:45'),
  (56,	24,	'26561118',	'FILTER',	2,	80000.00,	160000.00,	'',	'2026-07-27 08:25:17'),
  (57,	24,	'2654403',	'FILTER',	1,	20000.00,	20000.00,	'',	'2026-07-27 08:25:17'),
  (58,	24,	'4461492',	'FILTER',	1,	30000.00,	30000.00,	'',	'2026-07-27 08:25:17'),
  (59,	24,	'26510380',	'AIRCLEANER',	1,	70000.00,	70000.00,	'',	'2026-07-27 08:25:17'),
  (60,	24,	'462-7133',	'FILTER',	1,	60000.00,	60000.00,	'',	'2026-07-27 08:25:17'),
  (61,	25,	'26510342',	'AIRCLEANER',	1,	70000.00,	70000.00,	'',	'2026-07-27 08:26:49'),
  (62,	26,	'OUTSTANDING BALANCE',	'FILTERS',	1,	340000.00,	340000.00,	'',	'2026-07-27 08:31:02'),
  (63,	27,	'26560137',	'FILTER',	1,	40000.00,	40000.00,	'',	'2026-07-30 07:50:16'),
  (64,	28,	'26510362',	'AIRCLEANER',	1,	25000.00,	25000.00,	'',	'2026-07-30 07:51:14'),
  (65,	29,	'26560137',	'FILTER',	1,	40000.00,	40000.00,	'',	'2026-07-30 08:01:35'),
  (66,	29,	'FS 36260',	'FILTER',	2,	180000.00,	360000.00,	'',	'2026-07-30 08:01:35'),
  (67,	29,	'26540244',	'FILTER',	2,	100000.00,	200000.00,	'',	'2026-07-30 08:01:35'),
  (68,	30,	'',	'26510380',	1,	50000.00,	50000.00,	'',	'2026-10-01 10:55:11'),
  (69,	30,	'',	'2654403',	5,	20000.00,	100000.00,	'',	'2026-10-01 10:55:11'),
  (70,	31,	'',	'26510380',	2,	70000.00,	140000.00,	'',	'2026-10-02 08:11:26'),
  (71,	31,	'',	'2654403',	5,	20000.00,	100000.00,	'',	'2026-10-02 08:11:26'),
  (72,	32,	'',	'135326206',	1,	50000.00,	50000.00,	'',	'2026-10-02 08:25:01'),
  (73,	32,	'',	'26561117',	1,	15000.00,	15000.00,	'',	'2026-10-02 08:25:01'),
  (74,	32,	'',	'140517050',	1,	15000.00,	15000.00,	'',	'2026-10-02 08:25:01'),
  (75,	33,	'',	'4461492',	1,	30000.00,	30000.00,	'',	'2026-10-02 08:35:19'),
  (76,	33,	'',	'26510337',	1,	50000.00,	50000.00,	'',	'2026-10-02 08:35:19'),
  (77,	33,	'',	'2654403',	1,	20000.00,	20000.00,	'',	'2026-10-02 08:35:19'),
  (78,	34,	'',	'A/C337',	1,	50000.00,	50000.00,	'',	'2026-10-02 08:38:34'),
  (79,	34,	'',	'26560201',	1,	30000.00,	30000.00,	'',	'2026-10-02 08:38:34'),
  (80,	34,	'',	'2654403',	1,	20000.00,	20000.00,	'',	'2026-10-02 08:38:34');



/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40103 SET TIME_ZONE=IFNULL(@OLD_TIME_ZONE, 'system') */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=IFNULL(@OLD_SQL_NOTES, 1) */;

-- Dump completed on: Fri, 02 Oct 2026 07:50:25 +0100
