<?php
/**
 * IvoryPOS - AJAX Get Customer Invoices
 */

require_once __DIR__ . '/../includes/functions.php';
requireLogin();

header('Content-Type: application/json');

$customerId = $_GET['customer_id'] ?? 0;

if (!$customerId) {
    echo json_encode([]);
    exit;
}

$db = getDB();
$stmt = $db->prepare("SELECT id, invoice_number, balance_due FROM invoices 
    WHERE customer_id = ? AND balance_due > 0 AND status != 'cancelled' 
    ORDER BY invoice_date DESC");
$stmt->execute([$customerId]);
$invoices = $stmt->fetchAll();

echo json_encode($invoices);
