
<?php
/**
 * IvoryPOS - Create Debit Note (Supports Bills & Purchase Orders)
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Get next debit note number
$lastStmt = $db->query("SELECT debit_note_number FROM debit_notes ORDER BY id DESC LIMIT 1");
$lastNote = $lastStmt->fetch();
$nextNum = $lastNote ? intval(substr($lastNote['debit_note_number'], 3)) + 1 : 1000;
$nextNoteNumber = 'DN-' . $nextNum;

// Get source type - FIX: Check if keys exist before using them
$sourceType = 'bill'; // default
if (isset($_GET['source'])) {
    $sourceType = $_GET['source'];
} elseif (isset($_GET['po_id']) && !empty($_GET['po_id'])) {
    $sourceType = 'po';
}

// Get bills
$billsStmt = $db->query("
    SELECT b.id, b.bill_number as doc_number, b.vendor_id, v.name as vendor_name, 
           b.total_amount, 'bill' as type
    FROM bills b
    LEFT JOIN vendors v ON b.vendor_id = v.id
    WHERE b.status IN ('received', 'partial', 'paid')
    ORDER BY b.bill_date DESC
");
$bills = $billsStmt->fetchAll();

// Get purchase orders
$posStmt = $db->query("
    SELECT po.id, po.po_number as doc_number, po.vendor_id, v.name as vendor_name, 
           po.total_amount, 'po' as type
    FROM purchase_orders po
    LEFT JOIN vendors v ON po.vendor_id = v.id
    WHERE po.status IN ('received', 'partial')
    ORDER BY po.po_date DESC
");
$pos = $posStmt->fetchAll();

// Get selected source - FIX: Properly check which ID is set
$selectedSource = null;
$sourceItems = [];
$sourceId = 0;

if (isset($_GET['bill_id']) && !empty($_GET['bill_id'])) {
    $sourceId = (int)$_GET['bill_id'];
    $sourceType = 'bill';
} elseif (isset($_GET['po_id']) && !empty($_GET['po_id'])) {
    $sourceId = (int)$_GET['po_id'];
    $sourceType = 'po';
}

if ($sourceId > 0) {
    if ($sourceType === 'po') {
        // PO selected
        $stmt = $db->prepare("
            SELECT po.*, v.name as vendor_name, v.vendor_code, v.tax_number, 'po' as source_type
            FROM purchase_orders po
            LEFT JOIN vendors v ON po.vendor_id = v.id
            WHERE po.id = ?
        ");
        $stmt->execute([$sourceId]);
        $selectedSource = $stmt->fetch();
        
        if ($selectedSource) {
            $itemsStmt = $db->prepare("
                SELECT poi.id as item_id, poi.product_id, poi.variant_id, 
                       poi.item_name, poi.description, poi.quantity, poi.unit_price, 
                       poi.tax_rate, p.sku as product_sku, pv.sku as variant_sku, 
                       pv.variant_value, 'po_item' as item_type
                FROM purchase_order_items poi
                LEFT JOIN products p ON poi.product_id = p.id
                LEFT JOIN product_variants pv ON poi.variant_id = pv.id
                WHERE poi.po_id = ?
            ");
            $itemsStmt->execute([$sourceId]);
            $sourceItems = $itemsStmt->fetchAll();
        }
    } else {
        // Bill selected
        $stmt = $db->prepare("
            SELECT b.*, v.name as vendor_name, v.vendor_code, v.tax_number, 'bill' as source_type
            FROM bills b
            LEFT JOIN vendors v ON b.vendor_id = v.id
            WHERE b.id = ?
        ");
        $stmt->execute([$sourceId]);
        $selectedSource = $stmt->fetch();
        
        if ($selectedSource) {
            $itemsStmt = $db->prepare("
                SELECT bi.id as item_id, bi.product_id, bi.variant_id,
                       bi.item_name, bi.description, bi.quantity, bi.unit_price,
                       bi.tax_rate, p.sku as product_sku, pv.sku as variant_sku,
                       pv.variant_value, 'bill_item' as item_type
                FROM bill_items bi
                LEFT JOIN products p ON bi.product_id = p.id
                LEFT JOIN product_variants pv ON bi.variant_id = pv.id
                WHERE bi.bill_id = ?
            ");
            $itemsStmt->execute([$sourceId]);
            $sourceItems = $itemsStmt->fetchAll();
        }
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db->beginTransaction();
        
        $sourceType = $_POST['source_type'];
        $sourceId = (int)$_POST['source_id'];
        $debitDate = $_POST['debit_date'];
        $reason = $_POST['reason'] ?? '';
        $subtotal = 0;
        $taxAmount = 0;
        $totalAmount = 0;
        
        // Get vendor_id
        if ($sourceType === 'po') {
            $vendorStmt = $db->prepare("SELECT vendor_id FROM purchase_orders WHERE id = ?");
        } else {
            $vendorStmt = $db->prepare("SELECT vendor_id FROM bills WHERE id = ?");
        }
        $vendorStmt->execute([$sourceId]);
        $vendorId = $vendorStmt->fetchColumn();
        
        if (!$vendorId) {
            throw new Exception('Invalid source selected');
        }
        
        // Create debit note
        $noteStmt = $db->prepare("
            INSERT INTO debit_notes (debit_note_number, bill_id, vendor_id, debit_date, 
                                     subtotal, tax_amount, total_amount, reason, status, created_by)
            VALUES (?, ?, ?, ?, 0, 0, 0, ?, 'draft', ?)
        ");
        $noteStmt->execute([$nextNoteNumber, $sourceId, $vendorId, $debitDate, $reason, $_SESSION['user_id']]);
        $noteId = $db->lastInsertId();
        
        // Process items
        $itemCount = 0;
        if (isset($_POST['items']) && is_array($_POST['items'])) {
            $itemStmt = $db->prepare("
                INSERT INTO debit_note_items (debit_note_id, bill_item_id, product_id, variant_id,
                                              item_name, description, quantity, unit_price, tax_rate,
                                              tax_amount, total_amount)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            foreach ($_POST['items'] as $item) {
                if (!isset($item['selected']) || $item['selected'] != '1') continue;
                
                $qty = (float)($item['quantity'] ?? 0);
                if ($qty <= 0) continue;
                
                $unitPrice = (float)($item['unit_price'] ?? 0);
                $taxRate = (float)($item['tax_rate'] ?? 0);
                $itemTotal = $qty * $unitPrice;
                $itemTax = $itemTotal * ($taxRate / 100);
                
                $itemStmt->execute([
                    $noteId,
                    !empty($item['source_item_id']) ? (int)$item['source_item_id'] : null,
                    !empty($item['product_id']) ? (int)$item['product_id'] : null,
                    !empty($item['variant_id']) ? (int)$item['variant_id'] : null,
                    $item['item_name'] ?? 'Unknown',
                    $item['description'] ?? '',
                    $qty,
                    $unitPrice,
                    $taxRate,
                    $itemTax,
                    $itemTotal + $itemTax
                ]);
                
                $itemCount++;
                $subtotal += $itemTotal;
                $taxAmount += $itemTax;
                $totalAmount += $itemTotal + $itemTax;
            }
        }
        
        if ($itemCount === 0) {
            throw new Exception('Please select at least one item to return');
        }
        
        // Update totals
        $updateStmt = $db->prepare("
            UPDATE debit_notes 
            SET subtotal = ?, tax_amount = ?, total_amount = ?
            WHERE id = ?
        ");
        $updateStmt->execute([$subtotal, $taxAmount, $totalAmount, $noteId]);
        
        logActivity('Create', 'Debit Note', "Created $nextNoteNumber with $itemCount items from $sourceType");
        
        $db->commit();
        
        $_SESSION['flash_message'] = "Debit note $nextNoteNumber created successfully!";
        $_SESSION['flash_type'] = 'success';
        header('Location: ' . BASE_URL . '/modules/purchases/debit_note_view.php?id=' . $noteId);
        exit;
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['flash_message'] = 'Error: ' . $e->getMessage();
        $_SESSION['flash_type'] = 'error';
    }
}

$pageTitle = 'Create Debit Note';
$activeMenu = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="mb-6">
    <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/debit_notes.php" class="hover:text-blue-500">Debit Notes</a>
        <i class="fas fa-chevron-right text-xs"></i>
        <span>Create</span>
    </div>
    <h1 class="text-2xl font-bold text-gray-800">Create Debit Note</h1>
</div>

<?php showFlashMessage(); ?>

<form method="POST" id="debitNoteForm" class="space-y-6">
    <?php if (!$selectedSource): ?>
    
    <!-- Source Selection -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-4">Select Source Document</h2>
        
        <!-- Tabs -->
        <div class="flex gap-4 mb-4 border-b">
            <button type="button" onclick="showTab('bills')" id="tab-bills" class="px-4 py-2 border-b-2 border-blue-500 text-blue-600 font-medium">
                <i class="fas fa-file-invoice mr-2"></i>Bills (<?php echo count($bills); ?>)
            </button>
            <button type="button" onclick="showTab('pos')" id="tab-pos" class="px-4 py-2 border-b-2 border-transparent text-gray-500 hover:text-gray-700">
                <i class="fas fa-shopping-cart mr-2"></i>Purchase Orders (<?php echo count($pos); ?>)
            </button>
        </div>
        
        <!-- Bills List -->
        <div id="content-bills" class="source-content">
            <label class="block text-sm font-medium text-gray-700 mb-1">Select Bill *</label>
            <select class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500"
                    onchange="if(this.value) window.location.href='?bill_id='+this.value">
                <option value="">Choose a bill...</option>
                <?php foreach ($bills as $bill): ?>
                <option value="<?php echo $bill['id']; ?>">
                    <?php echo $bill['doc_number']; ?> - <?php echo htmlspecialchars($bill['vendor_name']); ?> 
                    (<?php echo formatCurrency($bill['total_amount'], $currencySymbol); ?>)
                </option>
                <?php endforeach; ?>
            </select>
            <?php if (empty($bills)): ?>
            <p class="text-sm text-gray-500 mt-2">No bills available. <a href="javascript:showTab('pos')" class="text-blue-500">Use Purchase Order instead</a></p>
            <?php endif; ?>
        </div>
        
        <!-- PO List -->
        <div id="content-pos" class="source-content hidden">
            <label class="block text-sm font-medium text-gray-700 mb-1">Select Purchase Order *</label>
            <select class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500"
                    onchange="if(this.value) window.location.href='?po_id='+this.value">
                <option value="">Choose a purchase order...</option>
                <?php foreach ($pos as $po): ?>
                <option value="<?php echo $po['id']; ?>">
                    <?php echo $po['doc_number']; ?> - <?php echo htmlspecialchars($po['vendor_name']); ?> 
                    (<?php echo formatCurrency($po['total_amount'], $currencySymbol); ?>)
                </option>
                <?php endforeach; ?>
            </select>
            <?php if (empty($pos)): ?>
            <p class="text-sm text-gray-500 mt-2">No purchase orders available.</p>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
    function showTab(tab) {
        document.querySelectorAll('.source-content').forEach(el => el.classList.add('hidden'));
        document.getElementById('content-' + tab).classList.remove('hidden');
        
        document.querySelectorAll('[id^="tab-"]').forEach(el => {
            el.classList.remove('border-blue-500', 'text-blue-600');
            el.classList.add('border-transparent', 'text-gray-500');
        });
        document.getElementById('tab-' + tab).classList.add('border-blue-500', 'text-blue-600');
        document.getElementById('tab-' + tab).classList.remove('border-transparent', 'text-gray-500');
    }
    </script>
    
    <?php else: ?>
    
    <!-- Hidden fields -->
    <input type="hidden" name="source_type" value="<?php echo $selectedSource['source_type']; ?>">
    <input type="hidden" name="source_id" value="<?php echo $selectedSource['id']; ?>">
    
    <!-- Source Info -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">
                <?php echo $selectedSource['source_type'] === 'po' ? 'Purchase Order' : 'Bill'; ?> Information
            </h2>
            <div class="space-y-3">
                <div class="flex justify-between">
                    <span class="text-gray-500">Document Number</span>
                    <span class="font-medium text-blue-600">
                        <?php echo $selectedSource['source_type'] === 'po' ? $selectedSource['po_number'] : $selectedSource['bill_number']; ?>
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Date</span>
                    <span class="font-medium"><?php echo formatDate($selectedSource[$selectedSource['source_type'] === 'po' ? 'po_date' : 'bill_date']); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Total Amount</span>
                    <span class="font-medium"><?php echo formatCurrency($selectedSource['total_amount'], $currencySymbol); ?></span>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Vendor Information</h2>
            <div class="space-y-3">
                <div>
                    <p class="text-sm text-gray-500">Vendor Name</p>
                    <p class="font-medium text-gray-800"><?php echo htmlspecialchars($selectedSource['vendor_name']); ?></p>
                    <p class="text-xs text-gray-400"><?php echo $selectedSource['vendor_code']; ?></p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Debit Note Details -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-4">Debit Note Details</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">DN Number</label>
                <input type="text" value="<?php echo $nextNoteNumber; ?>" readonly
                    class="w-full bg-gray-100 border border-gray-300 rounded-lg px-3 py-2">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Date *</label>
                <input type="date" name="debit_date" required value="<?php echo date('Y-m-d'); ?>"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Reason</label>
                <input type="text" name="reason" placeholder="e.g., Damaged goods..."
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
            </div>
        </div>
    </div>
    
    <!-- Items -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-4">Select Items to Return</h2>
        
        <?php if (empty($sourceItems)): ?>
        <div class="text-center py-8 text-gray-500">
            <i class="fas fa-box-open text-4xl mb-2"></i>
            <p>No items found in this document</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left"><input type="checkbox" id="selectAll" class="rounded"></th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Qty</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Return Qty</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Price</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <?php foreach ($sourceItems as $index => $item): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <input type="checkbox" name="items[<?php echo $index; ?>][selected]" value="1" 
                                class="item-checkbox rounded" data-index="<?php echo $index; ?>">
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-800"><?php echo htmlspecialchars($item['item_name']); ?></div>
                            <div class="text-xs text-gray-400">SKU: <?php echo $item['variant_sku'] ?? $item['product_sku'] ?? 'N/A'; ?></div>
                            <input type="hidden" name="items[<?php echo $index; ?>][source_item_id]" value="<?php echo $item['item_id']; ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][product_id]" value="<?php echo $item['product_id']; ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][variant_id]" value="<?php echo $item['variant_id']; ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][item_name]" value="<?php echo htmlspecialchars($item['item_name']); ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][description]" value="<?php echo htmlspecialchars($item['description'] ?? ''); ?>">
                            <input type="hidden" name="items[<?php echo $index; ?>][unit_price]" value="<?php echo $item['unit_price']; ?>" class="unit-price">
                            <input type="hidden" name="items[<?php echo $index; ?>][tax_rate]" value="<?php echo $item['tax_rate']; ?>" class="tax-rate">
                        </td>
                        <td class="px-4 py-3 text-right text-gray-600"><?php echo number_format($item['quantity'], 2); ?></td>
                        <td class="px-4 py-3 text-right">
                            <input type="number" name="items[<?php echo $index; ?>][quantity]" 
                                value="0" min="0" max="<?php echo $item['quantity']; ?>" step="0.01"
                                class="w-24 border border-gray-300 rounded px-2 py-1 text-right qty-input"
                                data-index="<?php echo $index; ?>">
                        </td>
                        <td class="px-4 py-3 text-right"><?php echo formatCurrency($item['unit_price'], $currencySymbol); ?></td>
                        <td class="px-4 py-3 text-right font-medium item-total" id="total_<?php echo $index; ?>">
                            <?php echo formatCurrency(0, $currencySymbol); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="bg-gray-50 font-medium">
                    <tr>
                        <td colspan="5" class="px-4 py-3 text-right">Subtotal:</td>
                        <td class="px-4 py-3 text-right" id="subtotal"><?php echo formatCurrency(0, $currencySymbol); ?></td>
                    </tr>
                    <tr>
                        <td colspan="5" class="px-4 py-3 text-right">Tax:</td>
                        <td class="px-4 py-3 text-right" id="taxAmount"><?php echo formatCurrency(0, $currencySymbol); ?></td>
                    </tr>
                    <tr class="text-lg font-bold">
                        <td colspan="5" class="px-4 py-3 text-right">Total:</td>
                        <td class="px-4 py-3 text-right text-blue-600" id="grandTotal"><?php echo formatCurrency(0, $currencySymbol); ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>
    </div>
    
    <div class="flex justify-end gap-4">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/debit_note_create.php" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-2 rounded-lg">Back</a>
        <?php if (!empty($sourceItems)): ?>
        <button type="submit" class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-2 rounded-lg" id="submitBtn">
            <i class="fas fa-save mr-2"></i>Create Debit Note
        </button>
        <?php endif; ?>
    </div>
    
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const currencySymbol = '<?php echo $currencySymbol; ?>';
        const selectAll = document.getElementById('selectAll');
        const checkboxes = document.querySelectorAll('.item-checkbox');
        const qtyInputs = document.querySelectorAll('.qty-input');
        
        if (selectAll) {
            selectAll.addEventListener('change', function() {
                checkboxes.forEach(cb => {
                    cb.checked = selectAll.checked;
                    const row = cb.closest('tr');
                    const qty = row.querySelector('.qty-input');
                    if (selectAll.checked && parseFloat(qty.value) === 0) qty.value = 1;
                    if (!selectAll.checked) qty.value = 0;
                });
                calculateTotals();
            });
        }
        
        checkboxes.forEach(cb => {
            cb.addEventListener('change', function() {
                const row = this.closest('tr');
                const qty = row.querySelector('.qty-input');
                if (this.checked && parseFloat(qty.value) === 0) qty.value = 1;
                if (!this.checked) qty.value = 0;
                calculateTotals();
            });
        });
        
        qtyInputs.forEach(input => {
            input.addEventListener('input', function() {
                const row = this.closest('tr');
                const cb = row.querySelector('.item-checkbox');
                cb.checked = parseFloat(this.value) > 0;
                calculateTotals();
            });
        });
        
        function calculateTotals() {
            let subtotal = 0, tax = 0, hasItems = false;
            
            checkboxes.forEach(cb => {
                if (cb.checked) {
                    const row = cb.closest('tr');
                    const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
                    const price = parseFloat(row.querySelector('.unit-price').value) || 0;
                    const taxRate = parseFloat(row.querySelector('.tax-rate').value) || 0;
                    
                    const lineTotal = qty * price;
                    const lineTax = lineTotal * (taxRate / 100);
                    
                    subtotal += lineTotal;
                    tax += lineTax;
                    hasItems = true;
                    
                    row.querySelector('.item-total').textContent = currencySymbol + (lineTotal + lineTax).toFixed(2);
                } else {
                    const row = cb.closest('tr');
                    row.querySelector('.item-total').textContent = currencySymbol + '0.00';
                }
            });
            
            document.getElementById('subtotal').textContent = currencySymbol + subtotal.toFixed(2);
            document.getElementById('taxAmount').textContent = currencySymbol + tax.toFixed(2);
            document.getElementById('grandTotal').textContent = currencySymbol + (subtotal + tax).toFixed(2);
            
            const btn = document.getElementById('submitBtn');
            if (btn) {
                btn.disabled = !hasItems;
                btn.style.opacity = hasItems ? '1' : '0.5';
            }
        }
        
        document.getElementById('debitNoteForm').addEventListener('submit', function(e) {
            let hasItems = false;
            checkboxes.forEach(cb => { if (cb.checked) hasItems = true; });
            if (!hasItems) {
                e.preventDefault();
                alert('Please select at least one item');
            }
        });
        
        calculateTotals();
    });
    </script>
    
    <?php endif; ?>
</form>

<?php include __DIR__ . '/../../includes/footer.php'; ?>'''

