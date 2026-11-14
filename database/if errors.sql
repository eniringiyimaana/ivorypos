-- Check if payment_methods table exists and has data
SELECT * FROM payment_methods;

-- If no payment methods exist, insert default ones
INSERT IGNORE INTO `payment_methods` (`id`, `name`, `code`, `is_active`, `is_deleted`) VALUES
(1, 'Cash', 'cash', 1, 0),
(2, 'Credit Card', 'card', 1, 0),
(3, 'Bank Transfer', 'bank', 1, 0),
(4, 'Mobile Money', 'mobile_money', 1, 0),
(5, 'Check', 'check', 1, 0);