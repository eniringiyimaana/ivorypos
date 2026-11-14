<?php
/**
 * IvoryPOS - Approve Credit Note
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$id = $_GET['id'] ?? 0;

if (!$id) {
    setFlashMessage('error', 'Credit note not found.');
    redirect(BASE_URL . '/modules/sales/credit_notes.php');
}

// Check if user has permission to approve credit notes
// Only owner and manager can approve
if (!hasRole(['owner', 'manager'])) {
    setFlashMessage('error', 'You do not have permission to approve credit notes.');
    redirect(BASE_URL . '/modules/sales/credit_note_view.php?id=' . $id);
}

try {
    // Start transaction
    $db->beginTransaction();
    
    // Get credit note details with lock
    $stmt = $db->prepare("SELECT cn.*, c.name as customer_name, i.invoice_number
        FROM credit_notes cn 
        LEFT JOIN customers c ON cn.customer_id = c.id 
        LEFT JOIN invoices i ON cn.invoice_id = i.id
        WHERE cn.id = ? AND cn.is_deleted = 0");
    $stmt->execute([$id]);
    $creditNote = $stmt->fetch();
    
    if (!$creditNote) {
        throw new Exception('Credit note not found.');
    }
    
    // Check if already approved or applied
    if ($creditNote['status'] !== 'draft') {
        throw new Exception('Credit note can only be approved when in draft status. Current status: ' . ucfirst($creditNote['status']));
    }
    
    // Get credit note items with product details
    $stmt = $db->prepare("SELECT cni.*, p.sku, p.name as product_name, p.type as product_type
        FROM credit_note_items cni 
        LEFT JOIN products p ON cni.product_id = p.id 
        WHERE cni.credit_note_id = ?");
    $stmt->execute([$id]);
    $items = $stmt->fetchAll();
    
    // Update credit note status to approved
    $stmt = $db->prepare("UPDATE credit_notes 
        SET status = 'approved', 
            updated_at = NOW() 
        WHERE id = ?");
    $stmt->execute([$id]);
    
    // Return items to inventory (only for physical products, not services)
    foreach ($items as $item) {
        if ($item['product_id'] && $item['product_type'] === 'product') {
            // Add stock back to product quantity
            $stmt = $db->prepare("UPDATE products 
                SET quantity = quantity + ?,
                    updated_at = NOW()
                WHERE id = ?");
            $stmt->execute([$item['quantity'], $item['product_id']]);
            
            // Log stock movement
            $stmt = $db->prepare("INSERT INTO stock_movements 
                (product_id, variant_id, movement_type, reference_type, reference_id, quantity, unit_cost, notes, created_by, created_at) 
                VALUES (?, ?, 'return_in', 'credit_note', ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([
                $item['product_id'],
                $item['variant_id'],
                $id,
                $item['quantity'],
                $item['unit_price'],
                'Credit note approval: ' . $creditNote['credit_note_number'] . ' - Return to inventory',
                $_SESSION['user_id']
            ]);
        }
    }
    
    // Log activity
    logActivity('Approve', 'Credit Note', 'Approved credit note ' . $creditNote['credit_note_number'] . ' for customer ' . $creditNote['customer_name']);
    
    // Commit transaction
    $db->commit();
    
    setFlashMessage('success', 'Credit note ' . $creditNote['credit_note_number'] . ' has been approved successfully. Inventory has been updated.');
    
} catch (Exception $e) {
    // Rollback on error
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    setFlashMessage('error', 'Error approving credit note: ' . $e->getMessage());
}

// Redirect back to credit note view
redirect(BASE_URL . '/modules/sales/credit_note_view.php?id=' . $id);