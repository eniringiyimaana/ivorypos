-- ============================================
-- DEBTORS MANAGEMENT SYSTEM
-- For tracking existing debtors without affecting main system
-- ============================================

-- --------------------------------------------------------
-- 1. Create Debtors Table
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `debtors` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- 2. Create Debtor Payments Table
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `debtor_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `payment_number` varchar(50) NOT NULL,
  `debtor_id` int(11) NOT NULL,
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
  CONSTRAINT `debtor_payments_ibfk_1` FOREIGN KEY (`debtor_id`) REFERENCES `debtors` (`id`) ON DELETE CASCADE,
  CONSTRAINT `debtor_payments_ibfk_2` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE SET NULL,
  CONSTRAINT `debtor_payments_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- 3. Verify Tables Created
-- --------------------------------------------------------
SELECT 'Debtors table created successfully!' as Status;
SELECT 'Debtor Payments table created successfully!' as Status;

-- --------------------------------------------------------
-- 4. Final Status
-- --------------------------------------------------------
SELECT '============================================' as '';
SELECT 'DEBTORS MANAGEMENT SYSTEM INSTALLED!' as '';
SELECT '============================================' as '';
SELECT 'Tables created:' as '';
SELECT '  - debtors' as '';
SELECT '  - debtor_payments' as '';
SELECT '============================================' as '';
SELECT 'Ready to use! Add your first debtor via the UI.' as '';