<?php
/**
 * IvoryPOS - AJAX Get Product Variants
 */

require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$db = getDB();

$productId = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;

if (!$productId) {
    http_response_code(400);
    echo json_encode(['error' => 'Product ID required']);
    exit;
}

// Get variants
$stmt = $db->prepare("SELECT id, variant_name, variant_value, sku, cost_price, selling_price, quantity 
    FROM product_variants 
    WHERE product_id = ? AND is_deleted = 0 AND is_active = 1");
$stmt->execute([$productId]);
$variants = $stmt->fetchAll();

header('Content-Type: application/json');
echo json_encode($variants);