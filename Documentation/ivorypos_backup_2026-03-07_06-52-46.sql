-- IvoryPOS Database Backup
-- Generated: 2026-03-07 06:52:46

-- Table: activity_logs
DROP TABLE IF EXISTS `activity_logs`;
CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `module` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=49 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `activity_logs` VALUES
('1', '1', 'Login', 'Auth', 'User logged in successfully', '127.0.0.1', '2026-03-06 06:21:07'),
('2', '1', 'Create', 'Invoice', 'Created invoice INV-1000', '127.0.0.1', '2026-03-06 06:21:07'),
('3', '1', 'Create', 'Invoice', 'Created invoice INV-1001', '127.0.0.1', '2026-03-06 06:21:07'),
('4', '2', 'Login', 'Auth', 'User logged in successfully', '127.0.0.1', '2026-03-06 06:21:07'),
('5', '2', 'Create', 'Invoice', 'Created invoice INV-1002', '127.0.0.1', '2026-03-06 06:21:07'),
('6', '3', 'Login', 'Auth', 'User logged in successfully', '127.0.0.1', '2026-03-06 06:21:07'),
('7', '3', 'Create', 'Invoice', 'Created invoice INV-1004', '127.0.0.1', '2026-03-06 06:21:07'),
('8', '1', 'Login', 'Auth', 'User logged in successfully', '::1', '2026-03-06 09:21:15'),
('9', '1', 'Create', 'Invoice', 'Created invoice INV-1005', '::1', '2026-03-06 09:32:56'),
('10', '1', 'Update', 'Settings', 'Updated company settings', '::1', '2026-03-06 09:57:00'),
('11', '1', 'Create', 'Credit Note', 'Created credit note CN-1001', '::1', '2026-03-06 11:26:14'),
('12', '1', 'Approve', 'Credit Note', 'Approved credit note CN-1001 for customer Emily Davis', '::1', '2026-03-06 11:56:11'),
('13', '1', 'Create', 'Purchase Order', 'Created purchase order PO-1003', '::1', '2026-03-06 12:10:01'),
('14', '1', 'Create', 'Purchase Order', 'Created purchase order PO-1004', '::1', '2026-03-06 12:10:56'),
('15', '1', 'Create', 'Purchase Order', 'Created purchase order PO-1005', '::1', '2026-03-06 12:22:54'),
('16', '1', 'Receive', 'Purchase Order', 'Received items for PO PO-1005', '::1', '2026-03-06 12:25:07'),
('17', '1', 'Update', 'Settings', 'Updated company settings', '::1', '2026-03-06 12:36:35'),
('18', '1', 'Create', 'Debit Note', 'Created debit note DN-1000', '::1', '2026-03-06 13:34:11'),
('19', '1', 'Create', 'Debit Note', 'Created debit note DN-1001', '::1', '2026-03-06 13:35:48'),
('20', '1', 'Create', 'Purchase Order', 'Created purchase order PO-1006', '::1', '2026-03-06 13:43:47'),
('21', '1', 'Receive', 'Purchase Order', 'Received items for PO PO-1006', '::1', '2026-03-06 13:44:29'),
('22', '1', 'Create', 'Invoice', 'Created invoice INV-1006', '::1', '2026-03-06 13:54:36'),
('23', '1', 'Create', 'Payment', 'Recorded payment: PAY-C-006', '::1', '2026-03-06 13:55:23'),
('24', '1', 'Create', 'Debit Note', 'Created debit note DN-1002', '::1', '2026-03-06 14:16:45'),
('25', '1', 'Payment', 'Bill', 'Recorded payment PAY-V-0003 for bill BILL-1006', '::1', '2026-03-06 16:02:00'),
('26', '1', 'Create', 'Debit Note', 'Created DN-1003 with 1 items from bill', '::1', '2026-03-06 16:03:48'),
('27', '1', 'Update', 'Debit Note', 'Approved debit note DN-1003', '::1', '2026-03-06 16:03:59'),
('28', '1', 'Update', 'Debit Note', 'Applied debit note DN-1003 to bill', '::1', '2026-03-06 16:04:06'),
('29', '1', 'Delete', 'Product', 'Deleted product ID: 9', '::1', '2026-03-06 16:20:12'),
('30', '1', 'Create', 'Product', 'Added product: demo (SKU: demo)', '::1', '2026-03-06 16:21:10'),
('31', '1', 'Delete', 'Product', 'Deleted product ID: 11', '::1', '2026-03-06 16:21:19'),
('32', '1', 'Delete', 'Category', 'Deleted category ID: 2', '::1', '2026-03-06 17:48:19'),
('33', '1', 'Login', 'Auth', 'User logged in successfully', '::1', '2026-03-07 08:26:16'),
('34', '1', 'Create', 'Vendor', 'Added vendor: margret tusiime (VEND-005)', '::1', '2026-03-07 08:59:05'),
('35', '1', 'Delete', 'Expense', 'Deleted expense ID: 3', '::1', '2026-03-07 11:09:02'),
('36', '1', 'Backup', 'Settings', 'Database backup downloaded', '::1', '2026-03-07 12:44:10'),
('37', '1', 'Login', 'Auth', 'User logged in successfully', '::1', '2026-03-07 13:57:49'),
('38', '1', 'Create', 'Invoice', 'Created invoice INV-1007', '::1', '2026-03-07 13:59:54'),
('39', '1', 'Update', 'Settings', 'Updated company settings', '::1', '2026-03-07 14:26:55'),
('40', '1', 'Logout', 'Auth', 'User logged out', '::1', '2026-03-07 14:30:26'),
('41', '1', 'Login', 'Auth', 'User logged in successfully', '::1', '2026-03-07 14:30:37'),
('42', '1', 'Login', 'Auth', 'User logged in successfully', '::1', '2026-03-07 14:35:19'),
('43', '1', 'Logout', 'Auth', 'User logged out', '::1', '2026-03-07 14:35:26'),
('44', '1', 'Login', 'Auth', 'User logged in successfully', '::1', '2026-03-07 14:36:22'),
('45', '1', 'Logout', 'Auth', 'User logged out', '::1', '2026-03-07 14:36:28'),
('46', '1', 'Login', 'Auth', 'User logged in successfully', '::1', '2026-03-07 14:36:43'),
('47', '1', 'Create', 'Invoice', 'Created invoice INV-1008', '::1', '2026-03-07 14:38:37'),
('48', '1', 'Delete', 'Category', 'Deleted category ID: 12', '::1', '2026-03-07 14:44:24');

-- Table: bill_items
DROP TABLE IF EXISTS `bill_items`;
CREATE TABLE `bill_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bill_id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `variant_id` int(11) DEFAULT NULL,
  `item_name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `quantity` decimal(10,2) NOT NULL DEFAULT 1.00,
  `unit_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(5,2) DEFAULT 0.00,
  `tax_amount` decimal(15,2) DEFAULT 0.00,
  `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `bill_id` (`bill_id`),
  KEY `product_id` (`product_id`),
  KEY `variant_id` (`variant_id`),
  CONSTRAINT `bill_items_ibfk_1` FOREIGN KEY (`bill_id`) REFERENCES `bills` (`id`) ON DELETE CASCADE,
  CONSTRAINT `bill_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bill_items_ibfk_3` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `bill_items` VALUES
('1', '1', '1', NULL, 'iPhone 15 Pro', NULL, '10.00', '899.00', '10.00', '899.00', '9889.00', '2026-03-06 15:57:22'),
('2', '2', '3', NULL, 'MacBook Pro 14', NULL, '10.00', '1599.00', '10.00', '1599.00', '17589.00', '2026-03-06 15:57:22'),
('3', '3', '5', NULL, 'Men\'s T-Shirt', NULL, '100.00', '12.00', '10.00', '120.00', '1320.00', '2026-03-06 15:57:22'),
('4', '4', '7', NULL, 'Coca-Cola 330ml', 'Refreshing soft drink', '100.00', '700.00', '10.00', '7000.00', '77000.00', '2026-03-06 15:57:22'),
('5', '5', '3', NULL, 'MacBook Pro 14', 'Apple laptop with M3 chip', '20.00', '1000000.00', '10.00', '2000000.00', '22000000.00', '2026-03-06 15:57:22'),
('6', '5', '4', NULL, 'Dell XPS 13', 'Ultra-thin Windows laptop', '5.00', '1000000.00', '10.00', '500000.00', '5500000.00', '2026-03-06 15:57:22'),
('7', '5', '2', '4', 'Samsung Galaxy S24 - Phantom Black', '', '21.00', '500000.00', '10.00', '1050000.00', '11550000.00', '2026-03-06 15:57:22');

-- Table: bills
DROP TABLE IF EXISTS `bills`;
CREATE TABLE `bills` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `bill_number` varchar(50) NOT NULL,
  `po_id` int(11) DEFAULT NULL,
  `vendor_id` int(11) NOT NULL,
  `bill_date` date NOT NULL,
  `due_date` date DEFAULT NULL,
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) DEFAULT 0.00,
  `discount_amount` decimal(15,2) DEFAULT 0.00,
  `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(15,2) DEFAULT 0.00,
  `balance_due` decimal(15,2) DEFAULT 0.00,
  `status` enum('draft','received','partial','paid','overdue','cancelled') DEFAULT 'draft',
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `bill_number` (`bill_number`),
  KEY `po_id` (`po_id`),
  KEY `vendor_id` (`vendor_id`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `bills_ibfk_1` FOREIGN KEY (`po_id`) REFERENCES `purchase_orders` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bills_ibfk_2` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`),
  CONSTRAINT `bills_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `bills` VALUES
('1', 'BILL-1000', '1', '1', '2024-01-20', '2024-02-20', '8990.00', '899.00', '0.00', '9889.00', '9889.00', '0.00', 'paid', NULL, '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('2', 'BILL-1001', '2', '4', '2024-01-22', '2024-02-22', '15990.00', '1599.00', '0.00', '17589.00', '10000.00', '7589.00', 'partial', NULL, '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('3', 'BILL-1002', '3', '2', '2024-01-24', '2024-02-24', '600.00', '60.00', '0.00', '660.00', '0.00', '660.00', 'received', NULL, '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('4', 'BILL-1005', '6', '3', '2026-03-06', '2026-04-05', '70000.00', '7000.00', '0.00', '77000.00', '0.00', '77000.00', 'received', 'Auto-created from PO-1005', '1', '2026-03-06 15:57:22', '2026-03-06 15:57:22'),
('5', 'BILL-1006', '7', '1', '2026-03-06', '2026-04-05', '35500000.00', '3550000.00', '0.00', '39050000.00', '40150000.00', '-1100000.00', 'paid', 'Auto-created from PO-1006', '1', '2026-03-06 15:57:22', '2026-03-06 16:04:06');

-- Table: categories
DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `parent_id` int(11) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `is_deleted` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `parent_id` (`parent_id`),
  CONSTRAINT `categories_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `categories` VALUES
('1', 'Electronics', 'Electronic devices and accessories', NULL, '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('2', 'Clothing', 'Apparel and fashion items', NULL, '1', '1', '2026-03-06 06:21:07', '2026-03-06 17:48:19'),
('3', 'Food & Beverages', 'Food items and drinks', NULL, '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('4', 'Home & Garden', 'Home improvement and garden supplies', NULL, '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('5', 'Services', 'Non-stock service items', NULL, '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('6', 'Smartphones', 'Mobile phones and accessories', '1', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('7', 'Laptops', 'Laptop computers and accessories', '1', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('8', 'Men Clothing', 'Men\'s apparel', '2', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('9', 'Women Clothing', 'Women\'s apparel', '2', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('10', 'Soft Drinks', 'Carbonated and non-carbonated drinks', '3', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('11', 'Snacks', 'Packaged snacks and chips', '3', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('12', 'demo', 'demo', NULL, '1', '1', '2026-03-06 17:48:09', '2026-03-07 14:44:24');

-- Table: company_settings
DROP TABLE IF EXISTS `company_settings`;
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

INSERT INTO `company_settings` VALUES
('1', 'IvoryPOS Store', '69ac0b7f38c7d_water.png', '123 Main Street Kampala', 'Kampala', 'NY', '10001', 'Uganda', '+1 (555) 123-4567', 'info@ivorypos.com', '', '', NULL, '10.00', 'shs', 'UGX', 'INV-', '1000', 'Thank you for shopping with us!', 'Returns accepted within 30 days with receipt.', '2026-03-06 06:21:07', '2026-03-07 14:26:55');

-- Table: credit_note_items
DROP TABLE IF EXISTS `credit_note_items`;
CREATE TABLE `credit_note_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `credit_note_id` int(11) NOT NULL,
  `invoice_item_id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `variant_id` int(11) DEFAULT NULL,
  `quantity` decimal(10,2) NOT NULL DEFAULT 1.00,
  `unit_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) DEFAULT 0.00,
  `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `credit_note_id` (`credit_note_id`),
  KEY `invoice_item_id` (`invoice_item_id`),
  KEY `product_id` (`product_id`),
  KEY `variant_id` (`variant_id`),
  CONSTRAINT `credit_note_items_ibfk_1` FOREIGN KEY (`credit_note_id`) REFERENCES `credit_notes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `credit_note_items_ibfk_2` FOREIGN KEY (`invoice_item_id`) REFERENCES `invoice_items` (`id`),
  CONSTRAINT `credit_note_items_ibfk_3` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `credit_note_items_ibfk_4` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `credit_note_items` VALUES
('1', '1', '6', '7', NULL, '1.00', '1.60', '0.16', '1.76', '2026-03-06 11:26:14');

-- Table: credit_notes
DROP TABLE IF EXISTS `credit_notes`;
CREATE TABLE `credit_notes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `credit_note_number` varchar(50) NOT NULL,
  `invoice_id` int(11) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `credit_date` date NOT NULL,
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) DEFAULT 0.00,
  `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `reason` text DEFAULT NULL,
  `status` enum('draft','approved','applied') DEFAULT 'draft',
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_deleted` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `credit_note_number` (`credit_note_number`),
  KEY `invoice_id` (`invoice_id`),
  KEY `customer_id` (`customer_id`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `credit_notes_ibfk_1` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`),
  CONSTRAINT `credit_notes_ibfk_2` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `credit_notes_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `credit_notes` VALUES
('1', 'CN-1001', '6', '4', '2026-03-06', '1.60', '0.16', '1.76', 'Discount', 'approved', '1', '2026-03-06 11:26:14', '2026-03-06 11:56:11', '0');

-- Table: customer_payments
DROP TABLE IF EXISTS `customer_payments`;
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
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `customer_payments` VALUES
('1', 'PAY-C-001', '1', '1', '2024-01-15', '1208.90', '2', 'TXN123456', 'Full payment', '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('2', 'PAY-C-002', '2', '2', '2024-01-16', '1000.00', '2', 'TXN123457', 'Partial payment', '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('3', 'PAY-C-003', '3', '3', '2024-01-17', '82.47', '1', '', 'Cash payment', '2', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('4', 'PAY-C-004', '5', '5', '2024-01-19', '27.49', '1', '', 'Cash payment', '3', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('5', 'PAY-C-005', '4', '6', '2026-03-06', '3.49', '1', 'Transaction', 'Payment for INV-1005', '1', '2026-03-06 09:32:56', '2026-03-06 09:32:56'),
('6', 'PAY-C-006', '2', '7', '2026-03-06', '1000000.00', '1', 'Transaction', 'Paid', '1', '2026-03-06 13:55:23', '2026-03-06 13:55:23'),
('7', 'PAY-C-007', '1', '8', '2026-03-07', '1100000.00', '1', 'Transaction', 'Payment for INV-1007', '1', '2026-03-07 13:59:54', '2026-03-07 13:59:54'),
('8', 'PAY-C-008', '5', '9', '2026-03-07', '2180000.00', '1', 'Transaction', 'Payment for INV-1008', '1', '2026-03-07 14:38:37', '2026-03-07 14:38:37');

-- Table: customers
DROP TABLE IF EXISTS `customers`;
CREATE TABLE `customers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_code` varchar(20) DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `city` varchar(50) DEFAULT NULL,
  `state` varchar(50) DEFAULT NULL,
  `zip_code` varchar(20) DEFAULT NULL,
  `country` varchar(50) DEFAULT NULL,
  `tax_number` varchar(50) DEFAULT NULL,
  `credit_limit` decimal(15,2) DEFAULT 0.00,
  `balance` decimal(15,2) DEFAULT 0.00,
  `is_active` tinyint(1) DEFAULT 1,
  `is_deleted` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `customer_code` (`customer_code`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `customers_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `customers` VALUES
('1', 'CUST-001', 'John Smith', 'john.smith@email.com', '555-0101', '456 Oak Avenue', 'New York', 'NY', '10002', 'USA', NULL, '1000.00', '0.00', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL),
('2', 'CUST-002', 'Sarah Johnson', 'sarah.j@email.com', '555-0102', '789 Pine Street', 'Los Angeles', 'CA', '90001', 'USA', NULL, '2000.00', '150.00', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL),
('3', 'CUST-003', 'Michael Brown', 'mbrown@email.com', '555-0103', '321 Elm Road', 'Chicago', 'IL', '60601', 'USA', NULL, '500.00', '0.00', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL),
('4', 'CUST-004', 'Emily Davis', 'emily.d@email.com', '555-0104', '654 Maple Lane', 'Houston', 'TX', '77001', 'USA', NULL, '1500.00', '0.00', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL),
('5', 'CUST-005', 'Robert Wilson', 'rwilson@email.com', '555-0105', '987 Cedar Blvd', 'Miami', 'FL', '33101', 'USA', NULL, '800.00', '75.50', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL);

-- Table: debit_note_items
DROP TABLE IF EXISTS `debit_note_items`;
CREATE TABLE `debit_note_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `debit_note_id` int(11) NOT NULL,
  `bill_item_id` int(11) DEFAULT NULL,
  `product_id` int(11) DEFAULT NULL,
  `variant_id` int(11) DEFAULT NULL,
  `item_name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `quantity` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `unit_price` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `total_amount` decimal(15,4) NOT NULL DEFAULT 0.0000,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `debit_note_id` (`debit_note_id`),
  KEY `bill_item_id` (`bill_item_id`),
  KEY `product_id` (`product_id`),
  KEY `variant_id` (`variant_id`),
  CONSTRAINT `fk_debit_note_items_bill_item` FOREIGN KEY (`bill_item_id`) REFERENCES `bill_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_debit_note_items_debit_note` FOREIGN KEY (`debit_note_id`) REFERENCES `debit_notes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_debit_note_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_debit_note_items_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `debit_note_items` VALUES
('1', '4', '6', '4', NULL, 'Dell XPS 13', 'Ultra-thin Windows laptop', '1.0000', '1000000.0000', '10.00', '100000.0000', '1100000.0000', '2026-03-06 16:03:48', '2026-03-06 16:03:48');

-- Table: debit_notes
DROP TABLE IF EXISTS `debit_notes`;
CREATE TABLE `debit_notes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `debit_note_number` varchar(50) NOT NULL,
  `bill_id` int(11) NOT NULL,
  `vendor_id` int(11) NOT NULL,
  `debit_date` date NOT NULL,
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) DEFAULT 0.00,
  `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `reason` text DEFAULT NULL,
  `status` enum('draft','approved','applied') DEFAULT 'draft',
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `debit_note_number` (`debit_note_number`),
  KEY `bill_id` (`bill_id`),
  KEY `vendor_id` (`vendor_id`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `debit_notes_ibfk_1` FOREIGN KEY (`bill_id`) REFERENCES `bills` (`id`),
  CONSTRAINT `debit_notes_ibfk_2` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`),
  CONSTRAINT `debit_notes_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `debit_notes` VALUES
('1', 'DN-1000', '1', '1', '2026-03-06', '0.00', '0.00', '0.00', 'damaged goods', 'draft', '1', '2026-03-06 13:34:11', '2026-03-06 13:34:11'),
('2', 'DN-1001', '3', '2', '2026-03-06', '0.00', '0.00', '0.00', 'damaged goods', 'draft', '1', '2026-03-06 13:35:48', '2026-03-06 13:35:48'),
('3', 'DN-1002', '1', '1', '2026-03-06', '0.00', '0.00', '0.00', 'damaged goods', 'draft', '1', '2026-03-06 14:16:45', '2026-03-06 14:16:45'),
('4', 'DN-1003', '5', '1', '2026-03-06', '1000000.00', '100000.00', '1100000.00', 'damaged goods', 'applied', '1', '2026-03-06 16:03:48', '2026-03-06 16:04:06');

-- Table: expense_categories
DROP TABLE IF EXISTS `expense_categories`;
CREATE TABLE `expense_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `is_deleted` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `expense_categories` VALUES
('1', 'Rent', 'Store and office rent', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('2', 'Utilities', 'Electricity, water, internet', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('3', 'Salaries', 'Employee salaries and wages', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('4', 'Marketing', 'Advertising and promotions', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('5', 'Maintenance', 'Equipment and facility maintenance', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('6', 'Supplies', 'Office and store supplies', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('7', 'Transportation', 'Shipping and delivery costs', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('8', 'Insurance', 'Business insurance premiums', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07');

-- Table: expenses
DROP TABLE IF EXISTS `expenses`;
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
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `expenses` VALUES
('1', 'EXP-001', '1', '2024-01-01', '2500.00', 'Monthly store rent - January', NULL, '4', NULL, NULL, '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('2', 'EXP-002', '2', '2024-01-05', '450.00', 'Electricity and utilities', NULL, '4', NULL, NULL, '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('4', 'EXP-004', '4', '2024-01-10', '800.00', 'Social media advertising', NULL, '2', NULL, NULL, '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('5', 'EXP-005', '6', '2024-01-08', '150.00', 'Office supplies', NULL, '1', NULL, NULL, '2', '2026-03-06 06:21:07', '2026-03-06 06:21:07');

-- Table: invoice_items
DROP TABLE IF EXISTS `invoice_items`;
CREATE TABLE `invoice_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `variant_id` int(11) DEFAULT NULL,
  `item_type` enum('product','service') DEFAULT 'product',
  `item_name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `quantity` decimal(10,2) NOT NULL DEFAULT 1.00,
  `unit_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(5,2) DEFAULT 0.00,
  `tax_amount` decimal(15,2) DEFAULT 0.00,
  `discount_amount` decimal(15,2) DEFAULT 0.00,
  `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  KEY `variant_id` (`variant_id`),
  KEY `idx_invoice_items_invoice` (`invoice_id`),
  CONSTRAINT `invoice_items_ibfk_1` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `invoice_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoice_items_ibfk_3` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `invoice_items` VALUES
('1', '1', '1', '1', 'product', 'iPhone 15 Pro - Natural Titanium', NULL, '1.00', '1099.00', '10.00', '109.90', '0.00', '1208.90', '2026-03-06 06:21:07'),
('2', '2', '3', NULL, 'product', 'MacBook Pro 14', NULL, '1.00', '1999.00', '10.00', '199.90', '0.00', '2198.90', '2026-03-06 06:21:07'),
('3', '3', '5', '7', 'product', 'Men\'s T-Shirt - Large', NULL, '3.00', '24.99', '10.00', '7.50', '0.00', '82.47', '2026-03-06 06:21:07'),
('4', '4', '4', NULL, 'product', 'Dell XPS 13', NULL, '1.00', '1299.00', '10.00', '129.90', '0.00', '1428.90', '2026-03-06 06:21:07'),
('5', '5', '5', '6', 'product', 'Men\'s T-Shirt - Medium', NULL, '1.00', '24.99', '10.00', '2.50', '0.00', '27.49', '2026-03-06 06:21:07'),
('6', '6', '7', NULL, 'product', 'Coca-Cola 330ml', '', '2.00', '1.60', '10.04', '0.32', '0.00', '3.52', '2026-03-06 09:32:56'),
('7', '7', '2', '4', 'product', 'Samsung Galaxy S24', '', '1.00', '900000.00', '10.00', '90000.00', '0.00', '990000.00', '2026-03-06 13:54:36'),
('8', '8', '1', '1', 'product', 'iPhone 15 Pro', '', '1.00', '1000000.00', '10.00', '100000.00', '0.00', '1100000.00', '2026-03-07 13:59:54'),
('9', '9', '3', NULL, 'product', 'MacBook Pro 14', '', '1.00', '2000000.00', '10.00', '200000.00', '0.00', '2200000.00', '2026-03-07 14:38:37');

-- Table: invoices
DROP TABLE IF EXISTS `invoices`;
CREATE TABLE `invoices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_number` varchar(50) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `invoice_date` date NOT NULL,
  `due_date` date DEFAULT NULL,
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) DEFAULT 0.00,
  `discount_type` enum('fixed','percentage') DEFAULT 'fixed',
  `discount_value` decimal(15,2) DEFAULT 0.00,
  `discount_amount` decimal(15,2) DEFAULT 0.00,
  `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(15,2) DEFAULT 0.00,
  `balance_due` decimal(15,2) DEFAULT 0.00,
  `status` enum('draft','sent','paid','partial','unpaid','overdue','cancelled') DEFAULT 'draft',
  `payment_status` enum('pending','partial','paid') DEFAULT 'pending',
  `notes` text DEFAULT NULL,
  `terms` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_deleted` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoice_number` (`invoice_number`),
  KEY `created_by` (`created_by`),
  KEY `idx_invoices_customer` (`customer_id`),
  KEY `idx_invoices_date` (`invoice_date`),
  KEY `idx_invoices_status` (`status`),
  CONSTRAINT `invoices_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `invoices_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `invoices` VALUES
('1', 'INV-1000', '1', '2024-01-15', '2024-01-30', '1099.00', '109.90', 'fixed', '0.00', '0.00', '1208.90', '1208.90', '0.00', 'paid', 'paid', 'iPhone purchase', NULL, '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07', '0'),
('2', 'INV-1001', '2', '2024-01-16', '2024-01-31', '1999.00', '199.90', 'fixed', '0.00', '100.00', '2098.90', '1000.00', '1098.90', 'partial', 'partial', 'MacBook Pro - partial payment', NULL, '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07', '0'),
('3', 'INV-1002', '3', '2024-01-17', '2024-02-01', '74.97', '7.50', 'fixed', '0.00', '0.00', '82.47', '82.47', '0.00', 'paid', 'paid', 'Multiple items', NULL, '2', '2026-03-06 06:21:07', '2026-03-06 06:21:07', '0'),
('4', 'INV-1003', '4', '2024-01-18', '2024-02-02', '1299.00', '129.90', 'fixed', '0.00', '0.00', '1428.90', '0.00', '1428.90', 'unpaid', 'pending', 'Dell laptop - payment pending', NULL, '2', '2026-03-06 06:21:07', '2026-03-06 06:21:07', '0'),
('5', 'INV-1004', '5', '2024-01-19', '2024-02-03', '24.99', '2.50', 'fixed', '0.00', '0.00', '27.49', '27.49', '0.00', 'paid', 'paid', 'T-shirt purchase', NULL, '3', '2026-03-06 06:21:07', '2026-03-06 06:21:07', '0'),
('6', 'INV-1005', '4', '2026-03-06', '2026-04-05', '3.20', '0.32', 'percentage', '1.00', '0.03', '3.49', '3.49', '0.00', 'paid', 'paid', 'Purchase', NULL, '1', '2026-03-06 09:32:56', '2026-03-06 09:32:56', '0'),
('7', 'INV-1006', '2', '2026-03-06', '2026-04-05', '900000.00', '90000.00', 'fixed', '0.00', '0.00', '990000.00', '1000000.00', '0.00', 'paid', 'paid', 'Sold at shs 900,000', NULL, '1', '2026-03-06 13:54:36', '2026-03-06 13:55:23', '0'),
('8', 'INV-1007', '1', '2026-03-07', '2026-04-06', '1000000.00', '100000.00', 'fixed', '0.00', '0.00', '1100000.00', '1100000.00', '0.00', 'paid', 'paid', 'New purchase', NULL, '1', '2026-03-07 13:59:54', '2026-03-07 13:59:54', '0'),
('9', 'INV-1008', '5', '2026-03-07', '2026-04-06', '2000000.00', '200000.00', 'percentage', '1.00', '20000.00', '2180000.00', '2180000.00', '0.00', 'paid', 'paid', 'Purchased', NULL, '1', '2026-03-07 14:38:37', '2026-03-07 14:38:37', '0');

-- Table: payment_methods
DROP TABLE IF EXISTS `payment_methods`;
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

INSERT INTO `payment_methods` VALUES
('1', 'Cash', 'cash', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('2', 'Credit Card', 'card', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('3', 'Bank Transfer', 'bank', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('4', 'Mobile Money', 'mobile_money', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('5', 'Check', 'check', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07');

-- Table: product_variants
DROP TABLE IF EXISTS `product_variants`;
CREATE TABLE `product_variants` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `variant_name` varchar(100) NOT NULL,
  `variant_value` varchar(100) NOT NULL,
  `sku` varchar(50) DEFAULT NULL,
  `barcode` varchar(50) DEFAULT NULL,
  `cost_price` decimal(15,2) DEFAULT 0.00,
  `selling_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `quantity` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `is_deleted` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `product_variants_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `product_variants` VALUES
('1', '1', 'Color', 'Natural Titanium', 'PROD-001-NT', '1234567891001', '899.00', '1099.00', '7', '1', '0', '2026-03-06 06:21:07', '2026-03-07 13:59:54'),
('2', '1', 'Color', 'Blue Titanium', 'PROD-001-BT', '1234567891002', '899.00', '1099.00', '7', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('3', '1', 'Color', 'Black Titanium', 'PROD-001-BKT', '1234567891003', '899.00', '1099.00', '10', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('4', '2', 'Color', 'Phantom Black', 'PROD-002-PB', '1234567891004', '799.00', '999.00', '32', '1', '0', '2026-03-06 06:21:07', '2026-03-06 13:54:36'),
('5', '2', 'Color', 'Cream', 'PROD-002-CR', '1234567891005', '799.00', '999.00', '8', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('6', '5', 'Size', 'Small', 'PROD-005-S', '1234567891006', '12.00', '24.99', '30', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('7', '5', 'Size', 'Medium', 'PROD-005-M', '1234567891007', '12.00', '24.99', '40', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('8', '5', 'Size', 'Large', 'PROD-005-L', '1234567891008', '12.00', '24.99', '30', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('9', '6', 'Size', 'Small', 'PROD-006-S', '1234567891009', '15.00', '34.99', '25', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('10', '6', 'Size', 'Medium', 'PROD-006-M', '1234567891010', '15.00', '34.99', '30', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('11', '6', 'Size', 'Large', 'PROD-006-L', '1234567891011', '15.00', '34.99', '25', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07');

-- Table: products
DROP TABLE IF EXISTS `products`;
CREATE TABLE `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sku` varchar(50) NOT NULL,
  `barcode` varchar(50) DEFAULT NULL,
  `name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `category_id` int(11) DEFAULT NULL,
  `type` enum('product','service') DEFAULT 'product',
  `cost_price` decimal(15,2) DEFAULT 0.00,
  `selling_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(5,2) DEFAULT 0.00,
  `quantity` int(11) DEFAULT 0,
  `min_stock_level` int(11) DEFAULT 5,
  `unit` varchar(20) DEFAULT 'pcs',
  `has_variants` tinyint(1) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `is_deleted` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sku` (`sku`),
  KEY `created_by` (`created_by`),
  KEY `idx_products_sku` (`sku`),
  KEY `idx_products_barcode` (`barcode`),
  KEY `idx_products_category` (`category_id`),
  CONSTRAINT `products_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `products_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `products` VALUES
('1', 'PROD-001', '1234567890123', 'iPhone 15 Pro', 'Latest Apple iPhone with advanced features', '1', 'product', '899.00', '1099.00', '10.00', '24', '5', 'pcs', '1', '1', '0', '2026-03-06 06:21:07', '2026-03-07 13:59:54', NULL),
('2', 'PROD-002', '1234567890124', 'Samsung Galaxy S24', 'Premium Android smartphone', '1', 'product', '799.00', '999.00', '10.00', '40', '5', 'pcs', '1', '1', '0', '2026-03-06 06:21:07', '2026-03-06 13:54:36', NULL),
('3', 'PROD-003', '1234567890125', 'MacBook Pro 14', 'Apple laptop with M3 chip', '1', 'product', '1599.00', '1999.00', '10.00', '34', '3', 'pcs', '0', '1', '0', '2026-03-06 06:21:07', '2026-03-07 14:38:37', NULL),
('4', 'PROD-004', '1234567890126', 'Dell XPS 13', 'Ultra-thin Windows laptop', '1', 'product', '999.00', '1299.00', '10.00', '16', '3', 'pcs', '0', '1', '0', '2026-03-06 06:21:07', '2026-03-06 16:04:06', NULL),
('5', 'PROD-005', '1234567890127', 'Men\'s T-Shirt', 'Cotton casual t-shirt', '2', 'product', '12.00', '24.99', '10.00', '100', '20', 'pcs', '1', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL),
('6', 'PROD-006', '1234567890128', 'Women\'s Blouse', 'Elegant women\'s blouse', '2', 'product', '15.00', '34.99', '10.00', '80', '15', 'pcs', '1', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL),
('7', 'PROD-007', '1234567890129', 'Coca-Cola 330ml', 'Refreshing soft drink', '3', 'product', '0.50', '1.50', '10.00', '300', '50', 'pcs', '0', '1', '0', '2026-03-06 06:21:07', '2026-03-06 12:25:07', NULL),
('8', 'PROD-008', '1234567890130', 'Potato Chips', 'Crispy potato chips', '3', 'product', '1.00', '2.99', '10.00', '150', '30', 'pcs', '0', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL),
('9', 'SERV-001', '', 'Repair Service', 'Device repair and maintenance', '5', 'service', '0.00', '50.00', '10.00', '0', '0', 'service', '0', '1', '1', '2026-03-06 06:21:07', '2026-03-06 16:20:12', NULL),
('10', 'SERV-002', '', 'Installation Service', 'Product installation service', '5', 'service', '0.00', '75.00', '10.00', '0', '0', 'service', '0', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL),
('11', 'demo', 'demo', 'demo', 'demo', '2', 'product', '1000.00', '2000.00', '10.00', '20', '5', 'pcs', '0', '1', '1', '2026-03-06 16:21:10', '2026-03-06 16:21:19', '1');

-- Table: purchase_order_items
DROP TABLE IF EXISTS `purchase_order_items`;
CREATE TABLE `purchase_order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `po_id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `variant_id` int(11) DEFAULT NULL,
  `item_name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `quantity` decimal(10,2) NOT NULL DEFAULT 1.00,
  `received_quantity` decimal(10,2) DEFAULT 0.00,
  `unit_price` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(5,2) DEFAULT 0.00,
  `tax_amount` decimal(15,2) DEFAULT 0.00,
  `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `po_id` (`po_id`),
  KEY `product_id` (`product_id`),
  KEY `variant_id` (`variant_id`),
  CONSTRAINT `purchase_order_items_ibfk_1` FOREIGN KEY (`po_id`) REFERENCES `purchase_orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `purchase_order_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL,
  CONSTRAINT `purchase_order_items_ibfk_3` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `purchase_order_items` VALUES
('1', '1', '1', NULL, 'iPhone 15 Pro', NULL, '10.00', '10.00', '899.00', '10.00', '899.00', '9889.00', '2026-03-06 06:21:07'),
('2', '2', '3', NULL, 'MacBook Pro 14', NULL, '10.00', '10.00', '1599.00', '10.00', '1599.00', '17589.00', '2026-03-06 06:21:07'),
('3', '3', '5', NULL, 'Men\'s T-Shirt', NULL, '100.00', '50.00', '12.00', '10.00', '120.00', '1320.00', '2026-03-06 06:21:07'),
('4', '4', '7', NULL, 'Coca-Cola 330ml', 'Refreshing soft drink', '100.00', '0.00', '800.00', '10.00', '8000.00', '88000.00', '2026-03-06 12:10:01'),
('5', '5', '7', NULL, 'Coca-Cola 330ml', 'Refreshing soft drink', '100.00', '0.00', '800.00', '10.00', '8000.00', '88000.00', '2026-03-06 12:10:56'),
('6', '6', '7', NULL, 'Coca-Cola 330ml', 'Refreshing soft drink', '100.00', '100.00', '700.00', '10.00', '7000.00', '77000.00', '2026-03-06 12:22:54'),
('7', '7', '3', NULL, 'MacBook Pro 14', 'Apple laptop with M3 chip', '20.00', '20.00', '1000000.00', '10.00', '2000000.00', '22000000.00', '2026-03-06 13:43:47'),
('8', '7', '4', NULL, 'Dell XPS 13', 'Ultra-thin Windows laptop', '5.00', '5.00', '1000000.00', '10.00', '500000.00', '5500000.00', '2026-03-06 13:43:47'),
('9', '7', '2', '4', 'Samsung Galaxy S24 - Phantom Black', '', '21.00', '21.00', '500000.00', '10.00', '1050000.00', '11550000.00', '2026-03-06 13:43:47');

-- Table: purchase_orders
DROP TABLE IF EXISTS `purchase_orders`;
CREATE TABLE `purchase_orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `po_number` varchar(50) NOT NULL,
  `vendor_id` int(11) NOT NULL,
  `po_date` date NOT NULL,
  `expected_date` date DEFAULT NULL,
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) DEFAULT 0.00,
  `discount_amount` decimal(15,2) DEFAULT 0.00,
  `total_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `status` enum('draft','sent','partial','received','cancelled') DEFAULT 'draft',
  `is_deleted` tinyint(1) NOT NULL DEFAULT 0,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `po_number` (`po_number`),
  KEY `vendor_id` (`vendor_id`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `purchase_orders_ibfk_1` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`),
  CONSTRAINT `purchase_orders_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `purchase_orders` VALUES
('1', 'PO-1000', '1', '2024-01-10', '2024-01-20', '8990.00', '899.00', '0.00', '9889.00', 'received', '0', 'iPhone stock order', '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('2', 'PO-1001', '4', '2024-01-12', '2024-01-22', '15990.00', '1599.00', '0.00', '17589.00', 'received', '0', 'MacBook order', '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('3', 'PO-1002', '2', '2024-01-14', '2024-01-24', '1200.00', '120.00', '0.00', '1320.00', 'partial', '0', 'Clothing order', '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('4', 'PO-1003', '3', '2026-03-06', '0000-00-00', '80000.00', '8000.00', '0.00', '88000.00', 'draft', '0', 'Making a purchse', '1', '2026-03-06 12:10:01', '2026-03-06 12:10:01'),
('5', 'PO-1004', '3', '2026-03-06', '0000-00-00', '80000.00', '8000.00', '0.00', '88000.00', 'draft', '0', 'Making a purchse', '1', '2026-03-06 12:10:56', '2026-03-06 12:10:56'),
('6', 'PO-1005', '3', '2026-03-06', '2026-03-08', '70000.00', '7000.00', '0.00', '77000.00', 'received', '0', 'Making a purchase', '1', '2026-03-06 12:22:54', '2026-03-06 12:25:07'),
('7', 'PO-1006', '1', '2026-03-06', '2026-03-06', '35500000.00', '3550000.00', '0.00', '39050000.00', 'received', '0', 'Phones and laptops', '1', '2026-03-06 13:43:47', '2026-03-06 13:44:29');

-- Table: stock_movements
DROP TABLE IF EXISTS `stock_movements`;
CREATE TABLE `stock_movements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `variant_id` int(11) DEFAULT NULL,
  `movement_type` enum('sale','purchase','adjustment','return_in','return_out','transfer_in','transfer_out') NOT NULL,
  `reference_type` enum('invoice','purchase','adjustment','credit_note','debit_note') NOT NULL,
  `reference_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `unit_cost` decimal(15,2) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `is_deleted` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `variant_id` (`variant_id`),
  KEY `created_by` (`created_by`),
  KEY `idx_stock_movements_product` (`product_id`),
  KEY `idx_stock_movements_date` (`created_at`),
  CONSTRAINT `stock_movements_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `stock_movements_ibfk_2` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE SET NULL,
  CONSTRAINT `stock_movements_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=29 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `stock_movements` VALUES
('1', '1', '1', 'purchase', 'purchase', '1', '3', '899.00', 'Initial stock', '1', '2026-03-06 06:21:07', '0'),
('2', '1', '2', 'purchase', 'purchase', '1', '3', '899.00', 'Initial stock', '1', '2026-03-06 06:21:07', '0'),
('3', '1', '3', 'purchase', 'purchase', '1', '4', '899.00', 'Initial stock', '1', '2026-03-06 06:21:07', '0'),
('4', '2', '4', 'purchase', 'purchase', '1', '5', '799.00', 'Initial stock', '1', '2026-03-06 06:21:07', '0'),
('5', '2', '5', 'purchase', 'purchase', '1', '5', '799.00', 'Initial stock', '1', '2026-03-06 06:21:07', '0'),
('6', '3', NULL, 'purchase', 'purchase', '2', '10', '1599.00', 'Initial stock', '1', '2026-03-06 06:21:07', '0'),
('7', '4', NULL, 'purchase', 'purchase', '2', '5', '999.00', 'Initial stock', '1', '2026-03-06 06:21:07', '0'),
('8', '5', '6', 'purchase', 'purchase', '3', '20', '12.00', 'Initial stock', '1', '2026-03-06 06:21:07', '0'),
('9', '5', '7', 'purchase', 'purchase', '3', '25', '12.00', 'Initial stock', '1', '2026-03-06 06:21:07', '0'),
('10', '5', '8', 'purchase', 'purchase', '3', '20', '12.00', 'Initial stock', '1', '2026-03-06 06:21:07', '0'),
('11', '6', '9', 'purchase', 'purchase', '3', '15', '15.00', 'Initial stock', '1', '2026-03-06 06:21:07', '0'),
('12', '6', '10', 'purchase', 'purchase', '3', '20', '15.00', 'Initial stock', '1', '2026-03-06 06:21:07', '0'),
('13', '6', '11', 'purchase', 'purchase', '3', '15', '15.00', 'Initial stock', '1', '2026-03-06 06:21:07', '0'),
('14', '1', '1', 'sale', 'invoice', '1', '-1', '899.00', 'Sale - INV-1000', '1', '2026-03-06 06:21:07', '0'),
('15', '5', '7', 'sale', 'invoice', '3', '-3', '12.00', 'Sale - INV-1002', '2', '2026-03-06 06:21:07', '0'),
('16', '5', '6', 'sale', 'invoice', '5', '-1', '12.00', 'Sale - INV-1004', '3', '2026-03-06 06:21:07', '0'),
('17', '7', NULL, 'sale', 'invoice', '6', '-2', '1.60', 'Sale - Invoice', '1', '2026-03-06 09:32:56', '0'),
('18', '7', NULL, 'return_in', 'credit_note', '1', '1', '1.60', 'Credit Note - Return', '1', '2026-03-06 11:26:14', '0'),
('19', '7', NULL, 'return_in', 'credit_note', '1', '1', '1.60', 'Credit note approval: CN-1001 - Return to inventory', '1', '2026-03-06 11:56:11', '0'),
('20', '7', NULL, 'purchase', 'purchase', '6', '100', '700.00', 'Received against PO PO-1005', '1', '2026-03-06 12:25:07', '0'),
('21', '3', NULL, 'purchase', 'purchase', '7', '20', '1000000.00', 'Received against PO PO-1006', '1', '2026-03-06 13:44:29', '0'),
('22', '4', NULL, 'purchase', 'purchase', '7', '5', '1000000.00', 'Received against PO PO-1006', '1', '2026-03-06 13:44:29', '0'),
('23', '2', '4', 'purchase', 'purchase', '7', '21', '500000.00', 'Received against PO PO-1006', '1', '2026-03-06 13:44:29', '0'),
('24', '2', '4', 'sale', 'invoice', '7', '-1', '900000.00', 'Sale - Invoice', '1', '2026-03-06 13:54:36', '0'),
('25', '4', NULL, '', 'debit_note', '4', '-1', '1000000.00', 'Debit Note Return - DN-1003', '1', '2026-03-06 16:04:06', '0'),
('26', '11', NULL, 'adjustment', 'adjustment', '11', '20', '1000.00', 'Initial stock', '1', '2026-03-06 16:21:10', '0'),
('27', '1', '1', 'sale', 'invoice', '8', '-1', '1000000.00', 'Sale - Invoice', '1', '2026-03-07 13:59:54', '0'),
('28', '3', NULL, 'sale', 'invoice', '9', '-1', '2000000.00', 'Sale - Invoice', '1', '2026-03-07 14:38:37', '0');

-- Table: users
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `role` enum('owner','manager','cashier') NOT NULL DEFAULT 'cashier',
  `avatar` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `is_deleted` tinyint(1) DEFAULT 0,
  `last_login` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `users_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `users` VALUES
('1', 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Administrator', 'admin@ivorypos.com', '1234567890', 'owner', NULL, '1', '0', '2026-03-07 14:36:43', '2026-03-06 06:21:07', '2026-03-07 14:36:43', NULL),
('2', 'manager', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Store Manager', 'manager@ivorypos.com', '1234567891', 'manager', NULL, '1', '0', NULL, '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL),
('3', 'cashier', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Cashier Staff', 'cashier@ivorypos.com', '1234567892', 'cashier', NULL, '1', '0', NULL, '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL);

-- Table: vendor_payments
DROP TABLE IF EXISTS `vendor_payments`;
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
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `vendor_payments` VALUES
('1', 'PAY-V-001', '1', '1', '2024-01-21', '9889.00', '3', 'WIRE-001', 'Full payment', '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('2', 'PAY-V-002', '4', '2', '2024-01-23', '10000.00', '3', 'WIRE-002', 'Partial payment', '1', '2026-03-06 06:21:07', '2026-03-06 06:21:07'),
('3', 'PAY-V-0003', '1', '5', '2026-03-06', '39050000.00', '1', 'Transaction', 'Received', '1', '2026-03-06 16:02:00', '2026-03-06 16:02:00');

-- Table: vendors
DROP TABLE IF EXISTS `vendors`;
CREATE TABLE `vendors` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vendor_code` varchar(20) DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `city` varchar(50) DEFAULT NULL,
  `state` varchar(50) DEFAULT NULL,
  `zip_code` varchar(20) DEFAULT NULL,
  `country` varchar(50) DEFAULT NULL,
  `tax_number` varchar(50) DEFAULT NULL,
  `balance` decimal(15,2) DEFAULT 0.00,
  `is_active` tinyint(1) DEFAULT 1,
  `is_deleted` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `vendor_code` (`vendor_code`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `vendors_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `vendors` VALUES
('1', 'VEND-001', 'Tech Distributors Inc', 'orders@techdist.com', '555-1001', '100 Industrial Way', 'San Jose', 'CA', '95101', 'USA', NULL, '-40150000.00', '1', '0', '2026-03-06 06:21:07', '2026-03-06 16:04:06', NULL),
('2', 'VEND-002', 'Fashion Wholesale Co', 'sales@fashionwholesale.com', '555-1002', '200 Fashion District', 'New York', 'NY', '10018', 'USA', NULL, '0.00', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL),
('3', 'VEND-003', 'Global Foods Supply', 'contact@globalfoods.com', '555-1003', '300 Food Market Drive', 'Chicago', 'IL', '60607', 'USA', NULL, '0.00', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL),
('4', 'VEND-004', 'Electronics Direct', 'support@elecdirect.com', '555-1004', '400 Tech Parkway', 'Austin', 'TX', '78701', 'USA', NULL, '0.00', '1', '0', '2026-03-06 06:21:07', '2026-03-06 06:21:07', NULL),
('5', 'VEND-005', 'margret tusiime', 'tusiime.margret2000@gmail.com', '+1 (555) 123-4567', 'Kawaala', 'Kampala', '', '', 'Uganda', '76543', '0.00', '1', '0', '2026-03-07 08:59:05', '2026-03-07 08:59:05', '1');

