<?php
/**
 * IvoryPOS - AJAX Process Sale
 */

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../includes/functions.php';

// Check if user is logged in
if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Please login first.']);
    exit;
}

// Set JSON header
header('Content-Type: application/json');

try {
    $db = getDB();
    $company = getCompanySettings();
    
    // Debug: Log the request
    error_log("POS Sale Request - POST: " . print_r($_POST, true));
    
    // Validate CSRF
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (empty($csrfToken)) {
        throw new Exception('Security token missing. Please refresh the page.');
    }
    
    if (!validateCSRFToken($csrfToken)) {
        throw new Exception('Invalid security token. Please refresh the page and try again.');
    }
    
    // Get Walk-in Customer ID
    $stmt = $db->prepare("SELECT id FROM customers WHERE name = 'Walk-in Customer' LIMIT 1");
    $stmt->execute();
    $walkInCustomer = $stmt->fetch();
    $walkInCustomerId = $walkInCustomer ? $walkInCustomer['id'] : null;
    
    // If no walk-in customer exists, create one
    if (!$walkInCustomerId) {
        $stmt = $db->prepare("INSERT INTO customers (customer_code, name, is_active, created_at) VALUES (?, 'Walk-in Customer', 1, NOW())");
        $stmt->execute(['WALK-IN-' . time()]);
        $walkInCustomerId = $db->lastInsertId();
    }
    
    // Get customer ID - default to walk-in customer if not provided
    $customerId = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : $walkInCustomerId;
    
    if (!$customerId) {
        throw new Exception('No customer selected and no walk-in customer found.');
    }
    
    $paymentMethodId = !empty($_POST['payment_method_id']) ? (int)$_POST['payment_method_id'] : null;
    $paymentAmount = floatval($_POST['payment_amount'] ?? 0);
    $referenceNumber = cleanInput($_POST['reference_number'] ?? '');
    $notes = cleanInput($_POST['notes'] ?? '');
    $items = json_decode($_POST['items'] ?? '[]', true);
    
    // Validate items
    if (empty($items)) {
        throw new Exception('No items in cart.');
    }
    
    if ($paymentAmount <= 0) {
        throw new Exception('Payment amount must be greater than zero.');
    }
    
    $db->beginTransaction();
    
    // Calculate totals
    $subtotal = 0;
    $taxAmount = 0;
    $totalItems = 0;
    
    foreach ($items as $item) {
        $itemTotal = $item['price'] * $item['quantity'];
        $itemTax = $itemTotal * ($item['tax_rate'] / 100);
        $subtotal += $itemTotal;
        $taxAmount += $itemTax;
        $totalItems += $item['quantity'];
    }
    
    $totalAmount = $subtotal + $taxAmount;
    
    // Check if payment amount is sufficient
    if ($paymentAmount < $totalAmount) {
        throw new Exception('Payment amount is less than the total.');
    }
    
    // Generate invoice number
    $prefix = $company['invoice_prefix'] ?? 'INV-';
    $stmt = $db->query("SELECT MAX(CAST(SUBSTRING(invoice_number, LENGTH('$prefix') + 1) AS UNSIGNED)) as max_num 
        FROM invoices WHERE invoice_number LIKE '$prefix%'");
    $maxNum = $stmt->fetchColumn() ?: 1000;
    $invoiceNumber = $prefix . ($maxNum + 1);
    
    $invoiceDate = date('Y-m-d');
    $dueDate = date('Y-m-d', strtotime('+30 days'));
    
    // Create invoice - now customer_id is always set
    $stmt = $db->prepare("INSERT INTO invoices 
        (invoice_number, customer_id, invoice_date, due_date, subtotal, tax_amount, 
        total_amount, balance_due, status, notes, created_by) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'paid', ?, ?)");
    
    $stmt->execute([
        $invoiceNumber,
        $customerId,
        $invoiceDate,
        $dueDate,
        $subtotal,
        $taxAmount,
        $totalAmount,
        0, // balance_due is 0 since it's fully paid
        $notes,
        $_SESSION['user_id']
    ]);
    
    $invoiceId = $db->lastInsertId();
    
    if (!$invoiceId) {
        throw new Exception('Failed to create invoice.');
    }
    
    // Insert invoice items and update stock
    foreach ($items as $item) {
        $itemTotal = $item['price'] * $item['quantity'];
        $itemTax = $itemTotal * ($item['tax_rate'] / 100);
        $itemTotalWithTax = $itemTotal + $itemTax;
        
        // Insert invoice item
        $stmt = $db->prepare("INSERT INTO invoice_items 
            (invoice_id, product_id, variant_id, item_name, quantity, unit_price, tax_rate, tax_amount, total_amount) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $stmt->execute([
            $invoiceId,
            $item['id'],
            $item['variant_id'] ?? null,
            $item['name'],
            $item['quantity'],
            $item['price'],
            $item['tax_rate'],
            $itemTax,
            $itemTotalWithTax
        ]);
        
        // Update stock
        if (isset($item['variant_id']) && $item['variant_id']) {
            // Update variant stock
            $stmt = $db->prepare("UPDATE product_variants SET quantity = quantity - ? WHERE id = ?");
            $stmt->execute([$item['quantity'], $item['variant_id']]);
            
            // Update main product quantity (sum of variants)
            $stmt = $db->prepare("UPDATE products SET quantity = (SELECT COALESCE(SUM(quantity), 0) FROM product_variants WHERE product_id = ? AND is_deleted = 0) WHERE id = ?");
            $stmt->execute([$item['id'], $item['id']]);
        } else {
            // Update product stock
            $stmt = $db->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
            $stmt->execute([$item['quantity'], $item['id']]);
        }
        
        // Record stock movement
        $stmt = $db->prepare("INSERT INTO stock_movements 
            (product_id, variant_id, movement_type, reference_type, reference_id, quantity, unit_cost, notes, created_by) 
            VALUES (?, ?, 'sale', 'invoice', ?, ?, ?, 'Sale - POS', ?)");
        
        $stmt->execute([
            $item['id'],
            $item['variant_id'] ?? null,
            $invoiceId,
            -$item['quantity'],
            $item['price'],
            $_SESSION['user_id']
        ]);
    }
    
    // Record payment
    $prefix = 'PAY-C-';
    $stmt = $db->query("SELECT MAX(CAST(SUBSTRING(payment_number, LENGTH('$prefix') + 1) AS UNSIGNED)) as max_num 
        FROM customer_payments WHERE payment_number LIKE '$prefix%'");
    $maxNum = $stmt->fetchColumn() ?: 1000;
    $paymentNumber = $prefix . ($maxNum + 1);
    
    $stmt = $db->prepare("INSERT INTO customer_payments 
        (payment_number, customer_id, invoice_id, payment_date, amount, payment_method_id, reference_number, notes, created_by) 
        VALUES (?, ?, ?, CURDATE(), ?, ?, ?, ?, ?)");
    
    $stmt->execute([
        $paymentNumber,
        $customerId,
        $invoiceId,
        $paymentAmount,
        $paymentMethodId,
        $referenceNumber,
        'POS Sale - ' . $invoiceNumber,
        $_SESSION['user_id']
    ]);
    
    // Log activity
    logActivity('Create', 'Invoice', "POS Sale: Created invoice $invoiceNumber with $totalItems items");
    
    $db->commit();
    
    // Return success response
    echo json_encode([
        'success' => true,
        'invoice_id' => $invoiceId,
        'invoice_number' => $invoiceNumber,
        'total' => $totalAmount,
        'payment' => $paymentAmount,
        'change' => $paymentAmount - $totalAmount,
        'items' => $totalItems,
        'message' => 'Sale completed successfully!'
    ]);
    
} catch (Exception $e) {
    // Rollback transaction if started
    if (isset($db) && $db->inTransaction()) {
        try {
            $db->rollBack();
        } catch (Exception $rollbackError) {
            error_log("Rollback error: " . $rollbackError->getMessage());
        }
    }
    
    // Log error
    error_log("POS Sale Error: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());
    
    // Return error response
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}