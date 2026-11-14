<?php
/**
 * IvoryPOS - AJAX Get Invoice Items for Credit Note
 */

require_once __DIR__ . '/../includes/functions.php';
requireLogin();

header('Content-Type: application/json');

$db = getDB();
$invoiceId = isset($_GET['invoice_id']) ? (int)$_GET['invoice_id'] : 0;

if (!$invoiceId) {
    echo json_encode(['error' => 'Invoice ID required']);
    exit;
}

// Get invoice details
$stmt = $db->prepare("SELECT i.*, c.name as customer_name, c.id as customer_id 
    FROM invoices i 
    LEFT JOIN customers c ON i.customer_id = c.id 
    WHERE i.id = ? AND i.is_deleted = 0");
$stmt->execute([$invoiceId]);
$invoice = $stmt->fetch();

if (!$invoice) {
    echo json_encode(['error' => 'Invoice not found']);
    exit;
}

// Get invoice items
$stmt = $db->prepare("SELECT ii.*, p.sku 
    FROM invoice_items ii 
    LEFT JOIN products p ON ii.product_id = p.id 
    WHERE ii.invoice_id = ?");
$stmt->execute([$invoiceId]);
$items = $stmt->fetchAll();

echo json_encode([
    'invoice_number' => $invoice['invoice_number'],
    'customer_id' => $invoice['customer_id'],
    'customer_name' => $invoice['customer_name'] ?? 'Walk-in Customer',
    'total_amount' => $invoice['total_amount'],
    'balance_due' => $invoice['balance_due'],
    'items' => $items
]);