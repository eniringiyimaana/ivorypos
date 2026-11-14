<?php
/**
 * IvoryPOS - Edit Debit Note
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$noteId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$noteId) {
    $_SESSION['flash_message'] = 'Invalid debit note ID';
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/debit_notes.php');
    exit;
}

// Get debit note details
$noteStmt = $db->prepare("
    SELECT dn.*, v.name as vendor_name, v.vendor_code, v.tax_number, b.bill_number
    FROM debit_notes dn
    LEFT JOIN vendors v ON dn.vendor_id = v.id
    LEFT JOIN bills b ON dn.bill_id = b.id
    WHERE dn.id = ? AND dn.status = 'draft'
");
$noteStmt->execute([$noteId]);
$note = $noteStmt->fetch();

if (!$note) {
    $_SESSION['flash_message'] = 'Debit note not found or cannot be edited (must be in draft status)';
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/debit_notes.php');
    exit;
}

// Get existing debit note items
$existingItemsStmt = $db->prepare("
    SELECT dni.*, p.sku as product_sku, pv.sku as variant_sku, pv.variant_value
    FROM debit_note_items dni
    LEFT JOIN products p ON dni.product_id = p.id
    LEFT JOIN product_variants pv ON dni.variant_id = pv.id
    WHERE dni.debit_note_id = ?
");
$existingItemsStmt->execute([$noteId]);
$existingItems = $existingItemsStmt->fetchAll();

// Create a map of existing items by bill_item_id for easy lookup
$existingItemsMap = [];
foreach ($existingItems as $item) {
    $existingItemsMap[$item['bill_item_id']] = $item;
}

// Get all bill items for selection (including those already in debit note)
$billItemsStmt = $db->prepare("
    SELECT bi.*, p.sku as product_sku, pv.sku as variant_sku, pv.variant_value, p.name as product_name
    FROM bill_items bi
    LEFT JOIN products p ON bi.product_id = p.id
    LEFT JOIN product_variants pv ON bi.variant_id = pv.id
    WHERE bi.bill_id = ?
");
$billItemsStmt->execute([$note['bill_id']]);
$billItems = $billItemsStmt->fetchAll();

// If no bill items exist, we need to handle this case
// We'll allow editing based on existing debit note items only
$hasBillItems = !empty($billItems);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db->beginTransaction();
        
        $debitDate = $_POST['debit_date'];
        $reason = $_POST['reason'] ?? '';
        $subtotal = 0;
        $taxAmount = 0;
        $totalAmount = 0;
        
        // Delete existing items
        $deleteStmt = $db->prepare("DELETE FROM debit_note_items WHERE debit_note_id = ?");
        $deleteStmt->execute([$noteId]);
        
        // Insert updated items
        if (isset($_POST['items']) && is_array($_POST['items'])) {
            $itemStmt = $db->prepare("
                INSERT INTO debit_note_items (debit_note_id, bill_item_id, product_id, variant_id,
                                              item_name, description, quantity, unit_price, tax_rate,
                                              tax_amount, total_amount)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            foreach ($_POST['items'] as $item) {
                if (!isset($item['selected']) || $item['quantity'] <= 0) continue;
                
                $qty = (float)$item['quantity'];
                $unitPrice = (float)$item['unit_price'];
                $taxRate = (float)$item['tax_rate'];
                $itemTotal = $qty * $unitPrice;
                $itemTax = $itemTotal * ($taxRate / 100);
                $itemTotalWithTax = $itemTotal + $itemTax;
                
                $itemStmt->execute([
                    $noteId,
                    $item['bill_item_id'] ?: null,
                    $item['product_id'] ?: null,
                    $item['variant_id'] ?: null,
                    $item['item_name'],
                    $item['description'] ?? '',
                    $qty,
                    $unitPrice,
                    $taxRate,
                    $itemTax,
                    $itemTotalWithTax
                ]);
                
                $subtotal += $itemTotal;
                $taxAmount += $itemTax;
                $totalAmount += $itemTotalWithTax;
            }
        }
        
        // Update debit note
        $updateStmt = $db->prepare("
            UPDATE debit_notes 
            SET debit_date = ?, reason = ?, subtotal = ?, tax_amount = ?, total_amount = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $updateStmt->execute([$debitDate, $reason, $subtotal, $taxAmount, $totalAmount, $noteId]);
        
        // Log activity
        logActivity('Update', 'Debit Note', "Updated debit note {$note['debit_note_number']}");
        
        $db->commit();
        
        $_SESSION['flash_message'] = 'Debit note updated successfully';
        $_SESSION['flash_type'] = 'success';
        header('Location: ' . BASE_URL . '/modules/purchases/debit_note_view.php?id=' . $noteId);
        exit;
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash_message'] = 'Error updating debit note: ' . $e->getMessage();
        $_SESSION['flash_type'] = 'error';
    }
}

$pageTitle = 'Edit Debit Note - ' . $note['debit_note_number'];
$activeMenu = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="mb-6">
    <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/debit_notes.php" class="hover:text-blue-500">Debit Notes</a>
        <i class="fas fa-chevron-right text-xs"></i>
        <a href="<?php echo BASE_URL; ?>/modules/purchases/debit_note_view.php?id=<?php echo $noteId; ?>" class="hover:text-blue-500">View</a>
        <i class="fas fa-chevron-right text-xs"></i>
        <span>Edit</span>
    </div>
    <h1 class="text-2xl font-bold text-gray-800">Edit Debit Note <?php echo $note['debit_note_number']; ?></h1>
</div>

<?php showFlashMessage(); ?>

<form method="POST" id="debitNoteForm" class="space-y-6">
    <!-- Bill & Vendor Info -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Bill Information</h2>
            <div class="space-y-3">
                <div class="flex justify-between">
                    <span class="text-gray-500">Bill Number</span>
                    <a href="<?php echo BASE_URL; ?>/modules/purchases/bill_view.php?id=<?php echo $note['bill_id']; ?>" 
                        class="text-blue-500 hover:text-blue-700 font-medium">
                        <?php echo $note['bill_number']; ?>
                    </a>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Vendor Information</h2>
            <div class="space-y-3">
                <div>
                    <p class="text-sm text-gray-500">Vendor Name</p>
                    <p class="font-medium text-gray-800"><?php echo htmlspecialchars($note['vendor_name']); ?></p>
                    <p class="text-xs text-gray-400"><?php echo $note['vendor_code']; ?></p>
                </div>
                <?php if ($note['tax_number']): ?>
                <div>
                    <p class="text-sm text-gray-500">Tax Number</p>
                    <p class="text-gray-800"><?php echo $note['tax_number']; ?></p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Debit Note Details -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-4">Debit Note Details</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Debit Note Number</label>
                <input type="text" value="<?php echo $note['debit_note_number']; ?>" readonly
                    class="w-full bg-gray-100 border border-gray-300 rounded-lg px-3 py-2">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Date *</label>
                <input type="date" name="debit_date" required
                    value="<?php echo $note['debit_date']; ?>"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Reason</label>
                <input type="text" name="reason" placeholder="e.g., Damaged goods, Overcharge..."
                    value="<?php echo htmlspecialchars($note['reason'] ?? ''); ?>"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
            </div>
        </div>
    </div>
    
    <!-- Items Selection -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-4">Select Items to Return</h2>
        
        <?php if (!$hasBillItems && empty($existingItems)): ?>
        <div class="text-center py-8 text-gray-500">
            <i class="fas fa-box-open text-4xl mb-2"></i>
            <p>No items found in this bill</p>
            <p class="text-sm mt-2">The original bill has no items to return.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left">
                            <input type="checkbox" id="selectAll" class="rounded">
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Original Qty</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Return Qty</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Unit Price</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Tax %</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php 
                    // If we have bill items, show them
                    if ($hasBillItems): 
                        foreach ($billItems as $index => $item): 
                            $existingItem = $existingItemsMap[$item['id']] ?? null;
                            $isSelected = $existingItem !== null;
                            $returnQty = $isSelected ? $existingItem['quantity'] : 0;
                    ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <input type="checkbox" name="items[<?php echo $index; ?>][selected]" value="1" 
                                class="item-checkbox rounded" data-index="<?php echo $index; ?>"
                                <?php echo $isSelected ? 'checked' : ''; ?>>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-800"><?php echo htmlspecialchars($item['item_name']); ?></div>
                            <div class="text-xs text-gray-400">
                                SKU: <?php echo $item['variant_sku'] ?? $item['product_sku'] ?? 'N/A'; ?>
                                <?php if ($item['variant_value']): ?>
                                    (<?php echo $item['variant_value']; ?>)
                                <?php endif; ?>
                            </div>
                            <input type="hidden" name="items[<?php echo $index; ?>][bill_item_id]" value="<?php echo $item['id']; ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][product_id]" value="<?php echo $item['product_id']; ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][variant_id]" value="<?php echo $item['variant_id']; ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][item_name]" value="<?php echo htmlspecialchars($item['item_name']); ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][description]" value="<?php echo htmlspecialchars($item['description'] ?? ''); ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][unit_price]" value="<?php echo $item['unit_price']; ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][tax_rate]" value="<?php echo $item['tax_rate']; ?>">
                        </td>
                        <td class="px-4 py-3 text-right"><?php echo number_format($item['quantity'], 2); ?></td>
                        <td class="px-4 py-3 text-right">
                            <input type="number" name="items[<?php echo $index; ?>][quantity]" 
                                value="<?php echo $returnQty; ?>" min="0" max="<?php echo $item['quantity']; ?>" step="0.01"
                                class="w-24 border border-gray-300 rounded-lg px-2 py-1 text-right qty-input"
                                data-index="<?php echo $index; ?>">
                        </td>
                        <td class="px-4 py-3 text-right"><?php echo formatCurrency($item['unit_price'], $currencySymbol); ?></td>
                        <td class="px-4 py-3 text-right"><?php echo number_format($item['tax_rate'], 2); ?>%</td>
                        <td class="px-4 py-3 text-right font-medium item-total" id="total_<?php echo $index; ?>">
                            <?php echo formatCurrency($isSelected ? $existingItem['total_amount'] : 0, $currencySymbol); ?>
                        </td>
                    </tr>
                    <?php 
                        endforeach; 
                    else:
                        // No bill items, but we have existing debit note items - show them
                        foreach ($existingItems as $index => $item):
                    ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <input type="checkbox" name="items[<?php echo $index; ?>][selected]" value="1" 
                                class="item-checkbox rounded" data-index="<?php echo $index; ?>"
                                checked>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-800"><?php echo htmlspecialchars($item['item_name']); ?></div>
                            <div class="text-xs text-gray-400">
                                SKU: <?php echo $item['variant_sku'] ?? $item['product_sku'] ?? 'N/A'; ?>
                                <?php if ($item['variant_value']): ?>
                                    (<?php echo $item['variant_value']; ?>)
                                <?php endif; ?>
                            </div>
                            <input type="hidden" name="items[<?php echo $index; ?>][bill_item_id]" value="<?php echo $item['bill_item_id']; ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][product_id]" value="<?php echo $item['product_id']; ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][variant_id]" value="<?php echo $item['variant_id']; ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][item_name]" value="<?php echo htmlspecialchars($item['item_name']); ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][description]" value="<?php echo htmlspecialchars($item['description'] ?? ''); ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][unit_price]" value="<?php echo $item['unit_price']; ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][tax_rate]" value="<?php echo $item['tax_rate']; ?>">
                        </td>
                        <td class="px-4 py-3 text-right">-</td>
                        <td class="px-4 py-3 text-right">
                            <input type="number" name="items[<?php echo $index; ?>][quantity]" 
                                value="<?php echo $item['quantity']; ?>" min="0" step="0.01"
                                class="w-24 border border-gray-300 rounded-lg px-2 py-1 text-right qty-input"
                                data-index="<?php echo $index; ?>">
                        </td>
                        <td class="px-4 py-3 text-right"><?php echo formatCurrency($item['unit_price'], $currencySymbol); ?></td>
                        <td class="px-4 py-3 text-right"><?php echo number_format($item['tax_rate'], 2); ?>%</td>
                        <td class="px-4 py-3 text-right font-medium item-total" id="total_<?php echo $index; ?>">
                            <?php echo formatCurrency($item['total_amount'], $currencySymbol); ?>
                        </td>
                    </tr>
                    <?php 
                        endforeach;
                    endif; 
                    ?>
                </tbody>
                <tfoot class="bg-gray-50 font-medium">
                    <tr>
                        <td colspan="6" class="px-4 py-3 text-right">Subtotal:</td>
                        <td class="px-4 py-3 text-right" id="subtotal"><?php echo formatCurrency($note['subtotal'], $currencySymbol); ?></td>
                    </tr>
                    <tr>
                        <td colspan="6" class="px-4 py-3 text-right">Tax:</td>
                        <td class="px-4 py-3 text-right" id="taxAmount"><?php echo formatCurrency($note['tax_amount'], $currencySymbol); ?></td>
                    </tr>
                    <tr class="text-lg">
                        <td colspan="6" class="px-4 py-3 text-right">Total:</td>
                        <td class="px-4 py-3 text-right text-blue-600" id="grandTotal"><?php echo formatCurrency($note['total_amount'], $currencySymbol); ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Actions -->
    <div class="flex justify-end gap-4">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/debit_note_view.php?id=<?php echo $noteId; ?>" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-2 rounded-lg">
            Cancel
        </a>
        <button type="submit" class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-2 rounded-lg">
            <i class="fas fa-save mr-2"></i>Update Debit Note
        </button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Select all checkbox
    const selectAll = document.getElementById('selectAll');
    const itemCheckboxes = document.querySelectorAll('.item-checkbox');
    
    if (selectAll) {
        selectAll.addEventListener('change', function() {
            itemCheckboxes.forEach(cb => {
                cb.checked = selectAll.checked;
                toggleRow(cb);
            });
            calculateTotals();
        });
    }
    
    // Individual checkboxes
    itemCheckboxes.forEach(cb => {
        cb.addEventListener('change', function() {
            toggleRow(this);
            calculateTotals();
        });
    });
    
    // Quantity inputs
    const qtyInputs = document.querySelectorAll('.qty-input');
    qtyInputs.forEach(input => {
        input.addEventListener('input', function() {
            const index = this.dataset.index;
            const checkbox = document.querySelector(`.item-checkbox[data-index="${index}"]`);
            if (parseFloat(this.value) > 0) {
                checkbox.checked = true;
                toggleRow(checkbox);
            }
            calculateTotals();
        });
    });
    
    function toggleRow(checkbox) {
        const row = checkbox.closest('tr');
        const qtyInput = row.querySelector('.qty-input');
        if (checkbox.checked && parseFloat(qtyInput.value) === 0) {
            qtyInput.value = 1;
        }
    }
    
    function calculateTotals() {
        let subtotal = 0;
        let taxAmount = 0;
        
        itemCheckboxes.forEach(cb => {
            if (cb.checked) {
                const index = cb.dataset.index;
                const row = cb.closest('tr');
                const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
                const unitPrice = parseFloat(row.querySelector('input[name$="[unit_price]"]').value) || 0;
                const taxRate = parseFloat(row.querySelector('input[name$="[tax_rate]"]').value) || 0;
                
                const lineTotal = qty * unitPrice;
                const lineTax = lineTotal * (taxRate / 100);
                const lineTotalWithTax = lineTotal + lineTax;
                
                subtotal += lineTotal;
                taxAmount += lineTax;
                
                document.getElementById('total_' + index).textContent = 
                    '<?php echo $currencySymbol; ?>' + lineTotalWithTax.toFixed(2);
            }
        });
        
        const grandTotal = subtotal + taxAmount;
        
        document.getElementById('subtotal').textContent = '<?php echo $currencySymbol; ?>' + subtotal.toFixed(2);
        document.getElementById('taxAmount').textContent = '<?php echo $currencySymbol; ?>' + taxAmount.toFixed(2);
        document.getElementById('grandTotal').textContent = '<?php echo $currencySymbol; ?>' + grandTotal.toFixed(2);
    }
    
    // Initial calculation
    calculateTotals();
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>