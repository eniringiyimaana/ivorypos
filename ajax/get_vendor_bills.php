<?php
/**
 * AJAX - Get Vendor Bills
 */

require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$db = getDB();
$vendorId = $_GET['vendor_id'] ?? 0;

$stmt = $db->prepare("SELECT id, bill_number, balance_due 
    FROM bills 
    WHERE vendor_id = ? AND status IN ('received', 'partial', 'overdue') 
    ORDER BY bill_date DESC");
$stmt->execute([$vendorId]);
$bills = $stmt->fetchAll();

header('Content-Type: application/json');
echo json_encode($bills);