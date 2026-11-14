<?php
/**
 * IvoryPOS - Receive Purchase Order
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$poId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$poId) {
    $_SESSION['flash_message'] = 'Invalid purchase order ID';
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/purchase_orders.php');
    exit;
}

// Get PO details
$poStmt = $db->prepare("
    SELECT po.*, v.name as vendor_name, v.vendor_code
    FROM purchase_orders po
    LEFT JOIN vendors v ON po.vendor_id = v.id
    WHERE po.id = ?
");
$poStmt->execute([$poId]);
$po = $poStmt->fetch();

if (!$po) {
    $_SESSION['flash_message'] = 'Purchase order not found';
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/purchase_orders.php');
    exit;
}

// Cannot receive if already fully received or cancelled
if ($po['status'] === 'received') {
    $_SESSION['flash_message'] = 'This purchase order has already been fully received';
    $_SESSION['flash_type'] = 'warning';
    header('Location: ' . BASE_URL . '/modules/purchases/po_view.php?id=' . $poId);
    exit;
}

if ($po['status'] === 'cancelled') {
    $_SESSION['flash_message'] = 'Cannot receive a cancelled purchase order';
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/po_view.php?id=' . $poId);
    exit;
}

// Get PO items with received quantities
$itemsStmt = $db->prepare("
    SELECT poi.*, p.sku as product_sku, p.name as product_name, 
           pv.sku as variant_sku, pv.variant_value,
           p.quantity as current_stock
    FROM purchase_order_items poi
    LEFT JOIN products p ON poi.product_id = p.id
    LEFT JOIN product_variants pv ON poi.variant_id = pv.id
    WHERE poi.po_id = ?
");
$itemsStmt->execute([$poId]);
$items = $itemsStmt->fetchAll();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db->beginTransaction();

        $receiveDate = $_POST['receive_date'] ?? date('Y-m-d');
        $billNumber = $_POST['bill_number'] ?? null;
        $dueDate = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
        $notes = sanitize($_POST['notes'] ?? '');

        $totalReceived = 0;
        $totalItems = 0;
        $allReceived = true;
        $billItemsData = [];

        // Process each item
        foreach ($_POST['items'] as $itemId => $itemData) {
            $receiveQty = (float)($itemData['receive_qty'] ?? 0);
            $unitCost = (float)($itemData['unit_cost'] ?? 0);
            
            if ($receiveQty <= 0) continue;

            $totalItems++;
            $totalReceived += $receiveQty;

            // Get item details
            $itemDetailStmt = $db->prepare("
                SELECT poi.*, p.id as product_id, pv.id as variant_id
                FROM purchase_order_items poi
                LEFT JOIN products p ON poi.product_id = p.id
                LEFT JOIN product_variants pv ON poi.variant_id = pv.id
                WHERE poi.id = ? AND poi.po_id = ?
            ");
            $itemDetailStmt->execute([$itemId, $poId]);
            $itemDetail = $itemDetailStmt->fetch();

            if (!$itemDetail) continue;

            $newReceivedQty = ($itemDetail['received_quantity'] ?? 0) + $receiveQty;
            
            // Check if fully received
            if ($newReceivedQty < $itemDetail['quantity']) {
                $allReceived = false;
            }

            // Update received quantity
            $updateItemStmt = $db->prepare("
                UPDATE purchase_order_items 
                SET received_quantity = ? 
                WHERE id = ?
            ");
            $updateItemStmt->execute([$newReceivedQty, $itemId]);

            // Update product stock
            if ($itemDetail['variant_id']) {
                $updateStockStmt = $db->prepare("
                    UPDATE product_variants 
                    SET quantity = quantity + ? 
                    WHERE id = ?
                ");
                $updateStockStmt->execute([$receiveQty, $itemDetail['variant_id']]);
                
                $updateProductStmt = $db->prepare("
                    UPDATE products 
                    SET quantity = quantity + ? 
                    WHERE id = ?
                ");
                $updateProductStmt->execute([$receiveQty, $itemDetail['product_id']]);
            } else {
                $updateProductStmt = $db->prepare("
                    UPDATE products 
                    SET quantity = quantity + ? 
                    WHERE id = ?
                ");
                $updateProductStmt->execute([$receiveQty, $itemDetail['product_id']]);
            }

            // Record stock movement
            $movementStmt = $db->prepare("
                INSERT INTO stock_movements (
                    product_id, variant_id, movement_type, reference_type, reference_id,
                    quantity, unit_cost, notes, created_by
                ) VALUES (?, ?, 'purchase', 'purchase', ?, ?, ?, ?, ?)
            ");
            $movementStmt->execute([
                $itemDetail['product_id'],
                $itemDetail['variant_id'],
                $poId,
                $receiveQty,
                $unitCost,
                "Received against PO {$po['po_number']}",
                $_SESSION['user_id']
            ]);

            // Store bill item data
            $billItemsData[] = [
                'product_id' => $itemDetail['product_id'],
                'variant_id' => $itemDetail['variant_id'],
                'item_name' => $itemDetail['item_name'],
                'description' => $itemDetail['description'] ?? '',
                'quantity' => $receiveQty,
                'unit_price' => $unitCost,
                'tax_rate' => $itemDetail['tax_rate'],
                'tax_amount' => $receiveQty * $unitCost * ($itemDetail['tax_rate'] / 100),
                'total_amount' => $receiveQty * $unitCost * (1 + $itemDetail['tax_rate'] / 100)
            ];
        }

        if ($totalItems === 0) {
            throw new Exception('Please enter at least one item to receive');
        }

        // Update PO status
        $newStatus = $allReceived ? 'received' : 'partial';
        $updatePoStmt = $db->prepare("UPDATE purchase_orders SET status = ? WHERE id = ?");
        $updatePoStmt->execute([$newStatus, $poId]);

        // Create bill automatically
        $billId = null;
        
        // Auto-generate bill number
        $lastNum = $db->query("SELECT MAX(CAST(SUBSTRING(bill_number, 6) AS UNSIGNED)) FROM bills")->fetchColumn();
        $billNumber = 'BILL-' . str_pad(($lastNum ?: 1000) + 1, 4, '0', STR_PAD_LEFT);
        
        // Calculate bill totals
        $billSubtotal = 0;
        $billTax = 0;
        $billTotal = 0;
        
        foreach ($billItemsData as $item) {
            $billSubtotal += $item['quantity'] * $item['unit_price'];
            $billTax += $item['tax_amount'];
            $billTotal += $item['total_amount'];
        }
        
        // Create the bill
        $billStmt = $db->prepare("
            INSERT INTO bills (
                bill_number, po_id, vendor_id, bill_date, due_date,
                subtotal, tax_amount, discount_amount, total_amount,
                paid_amount, balance_due, status, notes, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, 0, ?, 'received', ?, ?)
        ");
        
        $billStmt->execute([
            $billNumber,
            $poId,
            $po['vendor_id'],
            $receiveDate,
            $dueDate,
            $billSubtotal,
            $billTax,
            $billTotal,
            $billTotal, // balance_due = total_amount initially
            $notes ?: "Auto-created from PO {$po['po_number']}",
            $_SESSION['user_id']
        ]);
        
        $billId = $db->lastInsertId();
        
        // Insert bill items
        if ($billId) {
            $billItemStmt = $db->prepare("
                INSERT INTO bill_items (
                    bill_id, product_id, variant_id, item_name, description,
                    quantity, unit_price, tax_rate, tax_amount, total_amount
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            foreach ($billItemsData as $item) {
                $billItemStmt->execute([
                    $billId,
                    $item['product_id'],
                    $item['variant_id'],
                    $item['item_name'],
                    $item['description'],
                    $item['quantity'],
                    $item['unit_price'],
                    $item['tax_rate'],
                    $item['tax_amount'],
                    $item['total_amount']
                ]);
            }
        }

        // Log activity
        logActivity('Receive', 'Purchase Order', "Received $totalReceived items for PO {$po['po_number']}. Bill $billNumber created.");

        $db->commit();
        
        $_SESSION['flash_message'] = "Successfully received $totalReceived items for purchase order {$po['po_number']}. Bill $billNumber created!";
        $_SESSION['flash_type'] = 'success';
        
        header('Location: ' . BASE_URL . '/modules/purchases/po_view.php?id=' . $poId);
        exit;
        
    } catch (Exception $e) {
        $db->rollBack();
        $error = $e->getMessage();
    }
}

$pageTitle = 'Receive Purchase Order - ' . $po['po_number'];
$activeMenu = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="mb-6">
    <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/purchase_orders.php" class="hover:text-blue-500">Purchase Orders</a>
        <i class="fas fa-chevron-right text-xs"></i>
        <a href="<?php echo BASE_URL; ?>/modules/purchases/po_view.php?id=<?php echo $poId; ?>" class="hover:text-blue-500">View PO</a>
        <i class="fas fa-chevron-right text-xs"></i>
        <span>Receive</span>
    </div>
    <h1 class="text-2xl font-bold text-gray-800">Receive Purchase Order <?php echo $po['po_number']; ?></h1>
    <p class="text-gray-500">Vendor: <?php echo htmlspecialchars($po['vendor_name']); ?></p>
</div>

<?php if (isset($error)): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <?php echo $error; ?>
</div>
<?php endif; ?>

<form method="POST" id="receiveForm" class="space-y-6">
    <!-- Receive Details -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-4">Receipt Details</h2>
        
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Receive Date <span class="text-red-500">*</span></label>
                <input type="date" name="receive_date" required value="<?php echo date('Y-m-d'); ?>" 
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Bill/Invoice Number</label>
                <input type="text" name="bill_number" placeholder="Optional" 
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                <p class="text-xs text-gray-500 mt-1">Leave blank to auto-generate</p>
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Due Date</label>
                <input type="date" name="due_date" 
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                <p class="text-xs text-gray-500 mt-1">Leave empty if not applicable</p>
            </div>
        </div>
        
        <div class="mt-4">
            <label class="block text-sm font-medium text-gray-700 mb-1">Notes</label>
            <textarea name="notes" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500"></textarea>
        </div>
    </div>

    <!-- Items to Receive -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-4">Items to Receive</h2>
        
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Ordered</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Previously Received</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Receive Now</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Unit Cost</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Tax %</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php foreach ($items as $item): 
                        $remaining = $item['quantity'] - ($item['received_quantity'] ?? 0);
                        if ($remaining <= 0) continue;
                    ?>
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-800"><?php echo htmlspecialchars($item['item_name']); ?></div>
                            <div class="text-xs text-gray-500">SKU: <?php echo $item['variant_sku'] ?? $item['product_sku']; ?></div>
                            <input type="hidden" name="items[<?php echo $item['id']; ?>][product_id]" value="<?php echo $item['product_id']; ?>">
                        </td>
                        <td class="px-4 py-3 text-right"><?php echo number_format($item['quantity'], 2); ?></td>
                        <td class="px-4 py-3 text-right text-green-600"><?php echo number_format($item['received_quantity'] ?? 0, 2); ?></td>
                        <td class="px-4 py-3">
                            <input type="number" name="items[<?php echo $item['id']; ?>][receive_qty]" 
                                max="<?php echo $remaining; ?>" step="0.01" 
                                value="<?php echo $remaining; ?>"
                                onchange="validateQty(this, <?php echo $remaining; ?>); calculateTotals()"
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm text-right focus:ring-2 focus:ring-blue-500">
                            <p class="text-xs text-gray-500 mt-1">Max: <?php echo $remaining; ?></p>
                        </td>
                        <td class="px-4 py-3">
                            <input type="number" name="items[<?php echo $item['id']; ?>][unit_cost]" 
                                step="0.01" value="<?php echo $item['unit_price']; ?>"
                                onchange="calculateTotals()"
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm text-right focus:ring-2 focus:ring-blue-500">
                        </td>
                        <td class="px-4 py-3">
                            <input type="number" name="items[<?php echo $item['id']; ?>][tax_rate]" 
                                step="0.01" value="<?php echo $item['tax_rate']; ?>"
                                onchange="calculateTotals()"
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm text-right focus:ring-2 focus:ring-blue-500">
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Totals -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <div class="flex justify-end">
            <div class="w-full md:w-1/3 space-y-3">
                <div class="flex justify-between text-sm">
                    <span class="text-gray-600">Subtotal:</span>
                    <span class="font-medium" id="subtotalDisplay"><?php echo $currencySymbol; ?>0.00</span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-600">Tax:</span>
                    <span class="font-medium" id="taxDisplay"><?php echo $currencySymbol; ?>0.00</span>
                </div>
                <div class="flex justify-between text-lg font-bold border-t pt-3">
                    <span>Total:</span>
                    <span id="totalDisplay"><?php echo $currencySymbol; ?>0.00</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Actions -->
    <div class="flex justify-end gap-4">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/po_view.php?id=<?php echo $poId; ?>" 
            class="px-6 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
            Cancel
        </a>
        <button type="submit" class="px-6 py-2 bg-green-500 hover:bg-green-600 text-white rounded-lg">
            <i class="fas fa-check mr-2"></i>Confirm Receipt
        </button>
    </div>
</form>

<script>
const currencySymbol = '<?php echo $currencySymbol; ?>';

function validateQty(input, max) {
    const val = parseFloat(input.value) || 0;
    if (val > max) {
        input.value = max;
        alert('Cannot receive more than remaining quantity (' + max + ')');
    }
    if (val < 0) {
        input.value = 0;
    }
}

function calculateTotals() {
    let subtotal = 0;
    let totalTax = 0;
    
    const rows = document.querySelectorAll('tbody tr');
    
    rows.forEach(row => {
        const receiveInput = row.querySelector('input[name*="[receive_qty]"]');
        const costInput = row.querySelector('input[name*="[unit_cost]"]');
        const taxInput = row.querySelector('input[name*="[tax_rate]"]');
        
        if (receiveInput && costInput && taxInput) {
            const qty = parseFloat(receiveInput.value) || 0;
            const cost = parseFloat(costInput.value) || 0;
            const taxRate = parseFloat(taxInput.value) || 0;
            
            const lineSubtotal = qty * cost;
            const lineTax = lineSubtotal * (taxRate / 100);
            
            subtotal += lineSubtotal;
            totalTax += lineTax;
        }
    });
    
    const total = subtotal + totalTax;
    
    document.getElementById('subtotalDisplay').textContent = currencySymbol + subtotal.toFixed(2);
    document.getElementById('taxDisplay').textContent = currencySymbol + totalTax.toFixed(2);
    document.getElementById('totalDisplay').textContent = currencySymbol + total.toFixed(2);
}

// Calculate on load
document.addEventListener('DOMContentLoaded', calculateTotals);
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>