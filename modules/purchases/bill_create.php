<?php
/**
 * IvoryPOS - Create Bill
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Check if PO ID is provided (for creating bill from PO)
$poId = isset($_GET['po_id']) ? (int)$_GET['po_id'] : 0;
$preselectedItems = [];
$preselectedVendor = null;

if ($poId) {
    // Get PO details
    $poStmt = $db->prepare("
        SELECT po.*, v.name as vendor_name, v.id as vendor_id
        FROM purchase_orders po
        LEFT JOIN vendors v ON po.vendor_id = v.id
        WHERE po.id = ? AND po.status IN ('received', 'partial')
    ");
    $poStmt->execute([$poId]);
    $po = $poStmt->fetch();
    
    if ($po) {
        // Check if bill already exists for this PO
        $checkStmt = $db->prepare("SELECT id FROM bills WHERE po_id = ?");
        $checkStmt->execute([$poId]);
        if ($checkStmt->fetch()) {
            setFlashMessage('warning', 'A bill already exists for this purchase order.');
            redirect(BASE_URL . '/modules/purchases/po_view.php?id=' . $poId);
        }
        
        // Pre-select the vendor
        $preselectedVendor = $po['vendor_id'];
        
        // Get PO items with received quantities
        $itemsStmt = $db->prepare("
            SELECT poi.*, p.name as product_name, pv.variant_value
            FROM purchase_order_items poi
            LEFT JOIN products p ON poi.product_id = p.id
            LEFT JOIN product_variants pv ON poi.variant_id = pv.id
            WHERE poi.po_id = ? AND poi.received_quantity > 0
        ");
        $itemsStmt->execute([$poId]);
        $poItems = $itemsStmt->fetchAll();
        
        // Prepare items for pre-filling
        foreach ($poItems as $item) {
            $preselectedItems[] = [
                'product_id' => $item['product_id'],
                'variant_id' => $item['variant_id'],
                'item_name' => $item['item_name'],
                'description' => $item['description'] ?? '',
                'quantity' => $item['received_quantity'],
                'unit_price' => $item['unit_price'],
                'tax_rate' => $item['tax_rate']
            ];
        }
    }
}

// Get all active vendors
$vendorsStmt = $db->query("SELECT id, name, vendor_code FROM vendors WHERE is_active = 1 AND is_deleted = 0 ORDER BY name");
$vendors = $vendorsStmt->fetchAll();

// Get all active products
$productsStmt = $db->query("
    SELECT p.id, p.sku, p.name, p.cost_price, p.has_variants 
    FROM products p 
    WHERE p.is_active = 1 AND p.is_deleted = 0 AND p.type = 'product'
    ORDER BY p.name
");
$products = $productsStmt->fetchAll();

// Get product variants
$variantsStmt = $db->query("
    SELECT pv.id, pv.product_id, pv.variant_name, pv.variant_value, pv.sku, pv.cost_price 
    FROM product_variants pv 
    JOIN products p ON pv.product_id = p.id 
    WHERE pv.is_active = 1 AND pv.is_deleted = 0 AND p.is_deleted = 0
    ORDER BY pv.variant_value
");
$variants = $variantsStmt->fetchAll();

// Group variants by product
$productVariants = [];
foreach ($variants as $variant) {
    $productVariants[$variant['product_id']][] = $variant;
}

// Get expense categories for non-stock items
$categoriesStmt = $db->query("SELECT id, name FROM expense_categories WHERE is_active = 1 AND is_deleted = 0 ORDER BY name");
$categories = $categoriesStmt->fetchAll();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db->beginTransaction();

        $vendorId = (int)($_POST['vendor_id'] ?? 0);
        $billDate = $_POST['bill_date'] ?? date('Y-m-d');
        // FIX: Handle empty due date properly
        $dueDate = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
        $billNumber = sanitize($_POST['bill_number'] ?? '');
        $notes = sanitize($_POST['notes'] ?? '');
        $taxRate = (float)($_POST['tax_rate'] ?? $company['default_tax_rate'] ?? 0);
        $poId = isset($_POST['po_id']) ? (int)$_POST['po_id'] : null;
        
        // Validate required fields
        if ($vendorId <= 0) {
            throw new Exception('Please select a vendor');
        }

        // Auto-generate bill number if not provided
        if (empty($billNumber)) {
            $lastNum = $db->query("SELECT MAX(CAST(SUBSTRING(bill_number, 6) AS UNSIGNED)) FROM bills")->fetchColumn();
            $billNumber = 'BILL-' . str_pad(($lastNum ?: 1000) + 1, 4, '0', STR_PAD_LEFT);
        } else {
            // Check for duplicate bill number
            $checkStmt = $db->prepare("SELECT id FROM bills WHERE bill_number = ?");
            $checkStmt->execute([$billNumber]);
            if ($checkStmt->fetch()) {
                throw new Exception('Bill number already exists');
            }
        }

        if (empty($_POST['items']) || !is_array($_POST['items'])) {
            throw new Exception('Please add at least one item');
        }

        // Calculate totals
        $subtotal = 0;
        $taxAmount = 0;
        $discountAmount = (float)($_POST['discount_amount'] ?? 0);

        foreach ($_POST['items'] as $item) {
            if (empty($item['item_name'])) continue;
            
            $quantity = (float)($item['quantity'] ?? 1);
            $unitPrice = (float)($item['unit_price'] ?? 0);
            $lineTotal = $quantity * $unitPrice;
            $subtotal += $lineTotal;
        }

        $taxAmount = $subtotal * ($taxRate / 100);
        $totalAmount = $subtotal + $taxAmount - $discountAmount;

        if ($totalAmount < 0) {
            throw new Exception('Total amount cannot be negative');
        }

        // Insert bill - FIX: due_date is properly handled as NULL if empty
        $billStmt = $db->prepare("
            INSERT INTO bills (
                bill_number, po_id, vendor_id, bill_date, due_date,
                subtotal, tax_amount, discount_amount, total_amount,
                paid_amount, balance_due, status, notes, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 'received', ?, ?)
        ");
        
        $billStmt->execute([
            $billNumber, $poId, $vendorId, $billDate, $dueDate,
            $subtotal, $taxAmount, $discountAmount, $totalAmount,
            $totalAmount, $notes, $_SESSION['user_id']
        ]);
        
        $billId = $db->lastInsertId();

        // Insert bill items
        $itemStmt = $db->prepare("
            INSERT INTO bill_items (
                bill_id, product_id, variant_id, item_name, description,
                quantity, unit_price, tax_rate, tax_amount, total_amount
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($_POST['items'] as $item) {
            if (empty($item['item_name'])) continue;

            $productId = !empty($item['product_id']) ? (int)$item['product_id'] : null;
            $variantId = !empty($item['variant_id']) ? (int)$item['variant_id'] : null;
            $quantity = (float)($item['quantity'] ?? 1);
            $unitPrice = (float)($item['unit_price'] ?? 0);
            $itemTaxRate = (float)($item['tax_rate'] ?? $taxRate);
            $itemName = sanitize($item['item_name']);
            $description = sanitize($item['description'] ?? '');

            $lineSubtotal = $quantity * $unitPrice;
            $itemTaxAmount = $lineSubtotal * ($itemTaxRate / 100);
            $lineTotal = $lineSubtotal + $itemTaxAmount;

            $itemStmt->execute([
                $billId, $productId, $variantId, $itemName, $description,
                $quantity, $unitPrice, $itemTaxRate, $itemTaxAmount, $lineTotal
            ]);

            // Update stock if product selected and received from PO
            if ($productId && $poId) {
                // For PO-generated bills, stock is already updated during receive
                // So we skip stock update here
            } elseif ($productId) {
                // Manual bill entry - update stock
                if ($variantId) {
                    $updateStockStmt = $db->prepare("UPDATE product_variants SET quantity = quantity + ? WHERE id = ?");
                    $updateStockStmt->execute([$quantity, $variantId]);
                    
                    $updateProductStmt = $db->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                    $updateProductStmt->execute([$quantity, $productId]);
                } else {
                    $updateProductStmt = $db->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                    $updateProductStmt->execute([$quantity, $productId]);
                }

                // Record stock movement
                $movementStmt = $db->prepare("
                    INSERT INTO stock_movements (
                        product_id, variant_id, movement_type, reference_type, reference_id,
                        quantity, unit_cost, notes, created_by
                    ) VALUES (?, ?, 'purchase', 'purchase', ?, ?, ?, ?, ?)
                ");
                $movementStmt->execute([
                    $productId, $variantId, $billId, $quantity, $unitPrice,
                    "Direct bill - $billNumber", $_SESSION['user_id']
                ]);
            }
        }

        // Log activity
        logActivity('Create', 'Bill', "Created bill $billNumber" . ($poId ? " from PO $poId" : ""));

        $db->commit();
        
        $_SESSION['flash_message'] = "Bill $billNumber created successfully!" . ($poId ? " Linked to PO " . $poId : "");
        $_SESSION['flash_type'] = 'success';
        
        header("Location: " . BASE_URL . "/modules/purchases/bill_view.php?id=$billId");
        exit;
        
    } catch (Exception $e) {
        $db->rollBack();
        $error = $e->getMessage();
    }
}

$pageTitle = 'Create Bill';
$activeMenu = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="mb-6">
    <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/bills.php" class="hover:text-blue-500">Bills</a>
        <i class="fas fa-chevron-right text-xs"></i>
        <span>Create Bill</span>
    </div>
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Create Bill</h1>
            <?php if ($poId && isset($po)): ?>
            <p class="text-sm text-gray-500">Creating bill from Purchase Order: <?php echo $po['po_number']; ?></p>
            <?php endif; ?>
        </div>
        <a href="<?php echo BASE_URL; ?>/modules/purchases/bills.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-arrow-left mr-2"></i>Back to Bills
        </a>
    </div>
</div>

<?php if (isset($error)): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <?php echo $error; ?>
</div>
<?php endif; ?>

<?php showFlashMessage(); ?>

<form method="POST" id="billForm" class="space-y-6">
    <?php echo csrfField(); ?>
    <?php if ($poId): ?>
    <input type="hidden" name="po_id" value="<?php echo $poId; ?>">
    <?php endif; ?>
    
    <!-- Bill Details -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-4">Bill Details</h2>
        
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Vendor <span class="text-red-500">*</span></label>
                <select name="vendor_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Vendor</option>
                    <?php foreach ($vendors as $vendor): ?>
                    <option value="<?php echo $vendor['id']; ?>" <?php echo ($preselectedVendor == $vendor['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($vendor['name'] . ' (' . $vendor['vendor_code'] . ')'); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Bill Number <span class="text-red-500">*</span></label>
                <input type="text" name="bill_number" placeholder="e.g., BILL-1234"
                    value="<?php echo isset($_POST['bill_number']) ? htmlspecialchars($_POST['bill_number']) : ''; ?>"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                <p class="text-xs text-gray-500 mt-1">Leave blank to auto-generate</p>
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Bill Date <span class="text-red-500">*</span></label>
                <input type="date" name="bill_date" required value="<?php echo date('Y-m-d'); ?>" 
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Due Date</label>
                <input type="date" name="due_date" 
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                <p class="text-xs text-gray-500 mt-1">Leave empty if not applicable</p>
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Discount Amount</label>
                <input type="number" name="discount_amount" step="0.01" min="0" value="0"
                    onchange="calculateTotals()"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
            </div>
        </div>
        
        <div class="mt-4">
            <label class="block text-sm font-medium text-gray-700 mb-1">Notes</label>
            <textarea name="notes" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500"><?php echo isset($po) ? 'Auto-created from PO ' . $po['po_number'] : ''; ?></textarea>
        </div>
    </div>

    <!-- Items Section -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <div class="flex justify-between items-center mb-4">
            <h2 class="text-lg font-semibold text-gray-800">Items</h2>
            <div class="flex gap-2">
                <button type="button" onclick="addProductItem()" class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg text-sm">
                    <i class="fas fa-box mr-2"></i>Add Product
                </button>
                <button type="button" onclick="addExpenseItem()" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg text-sm">
                    <i class="fas fa-file-invoice mr-2"></i>Add Expense
                </button>
            </div>
        </div>
        
        <div class="overflow-x-auto">
            <table class="w-full" id="itemsTable">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Description</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Qty</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Unit Price</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Tax %</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200" id="itemsBody">
                    <!-- Items will be added here dynamically -->
                    <?php if (!empty($preselectedItems)): 
                        foreach ($preselectedItems as $index => $item): ?>
                    <tr id="itemRow_<?php echo $index + 1; ?>" class="border-b">
                        <td class="px-4 py-3">
                            <span class="px-2 py-1 text-xs rounded-full bg-blue-100 text-blue-700">Product</span>
                            <input type="hidden" name="items[<?php echo $index + 1; ?>][type]" value="product">
                        </td>
                        <td class="px-4 py-3">
                            <input type="text" name="items[<?php echo $index + 1; ?>][item_name]" value="<?php echo htmlspecialchars($item['item_name']); ?>" 
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500" readonly>
                            <input type="hidden" name="items[<?php echo $index + 1; ?>][product_id]" value="<?php echo $item['product_id']; ?>">
                            <input type="hidden" name="items[<?php echo $index + 1; ?>][variant_id]" value="<?php echo $item['variant_id']; ?>">
                        </td>
                        <td class="px-4 py-3">
                            <input type="text" name="items[<?php echo $index + 1; ?>][description]" value="<?php echo htmlspecialchars($item['description']); ?>" 
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500" readonly>
                        </td>
                        <td class="px-4 py-3">
                            <input type="number" name="items[<?php echo $index + 1; ?>][quantity]" required min="1" step="0.01" 
                                value="<?php echo $item['quantity']; ?>" 
                                onchange="calculateTotals()" 
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm text-right focus:ring-2 focus:ring-blue-500" <?php echo $poId ? 'readonly' : ''; ?>>
                        </td>
                        <td class="px-4 py-3">
                            <input type="number" name="items[<?php echo $index + 1; ?>][unit_price]" required min="0" step="0.01" 
                                value="<?php echo $item['unit_price']; ?>" 
                                onchange="calculateTotals()" 
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm text-right focus:ring-2 focus:ring-blue-500" <?php echo $poId ? 'readonly' : ''; ?>>
                        </td>
                        <td class="px-4 py-3">
                            <input type="number" name="items[<?php echo $index + 1; ?>][tax_rate]" required min="0" max="100" step="0.01" 
                                value="<?php echo $item['tax_rate']; ?>" 
                                onchange="calculateTotals()" 
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm text-right focus:ring-2 focus:ring-blue-500" <?php echo $poId ? 'readonly' : ''; ?>>
                        </td>
                        <td class="px-4 py-3 text-right font-medium item-total">
                            <?php echo $currencySymbol . number_format($item['quantity'] * $item['unit_price'] * (1 + $item['tax_rate'] / 100), 2); ?>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <?php if (!$poId): ?>
                            <button type="button" onclick="removeItem(<?php echo $index + 1; ?>)" class="text-red-500 hover:text-red-700">
                                <i class="fas fa-trash"></i>
                            </button>
                            <?php else: ?>
                            <span class="text-gray-400">(from PO)</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; 
                    endif; ?>
                </tbody>
            </table>
        </div>
        
        <div id="noItemsMsg" class="text-center py-8 text-gray-500" <?php echo !empty($preselectedItems) ? 'style="display:none"' : ''; ?>>
            <i class="fas fa-file-invoice-dollar text-4xl mb-4 text-gray-300"></i>
            <p>No items added. Click "Add Product" or "Add Expense" to start.</p>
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
                <div class="flex justify-between text-sm">
                    <span class="text-gray-600">Discount:</span>
                    <span class="font-medium text-red-600" id="discountDisplay">-<?php echo $currencySymbol; ?>0.00</span>
                </div>
                <div class="flex justify-between text-lg font-bold border-t pt-3">
                    <span>Total:</span>
                    <span id="totalDisplay"><?php echo $currencySymbol; ?>0.00</span>
                </div>
            </div>
        </div>
        
        <input type="hidden" name="tax_rate" id="taxRateInput" value="<?php echo $company['default_tax_rate'] ?? 0; ?>">
    </div>

    <!-- Actions -->
    <div class="flex justify-end gap-4">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/bills.php" 
            class="px-6 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
            Cancel
        </a>
        <button type="submit" class="px-6 py-2 bg-blue-500 hover:bg-blue-600 text-white rounded-lg">
            <i class="fas fa-save mr-2"></i>Create Bill
        </button>
    </div>
</form>

<script>
// Product data for JavaScript
const products = <?php echo json_encode($products); ?>;
const productVariants = <?php echo json_encode($productVariants); ?>;
const categories = <?php echo json_encode($categories); ?>;
const currencySymbol = '<?php echo $currencySymbol; ?>';
let itemCount = <?php echo max(0, count($preselectedItems)); ?>;

// If items were pre-selected from PO, calculate totals on load
<?php if (!empty($preselectedItems)): ?>
document.addEventListener('DOMContentLoaded', function() {
    calculateTotals();
});
<?php endif; ?>

function addProductItem() {
    addItem('product');
}

function addExpenseItem() {
    addItem('expense');
}

function addItem(type) {
    itemCount++;
    const tbody = document.getElementById('itemsBody');
    const noItemsMsg = document.getElementById('noItemsMsg');
    
    if (noItemsMsg) {
        noItemsMsg.style.display = 'none';
    }
    
    const isProduct = type === 'product';
    
    const row = document.createElement('tr');
    row.id = `itemRow_${itemCount}`;
    row.className = 'border-b';
    row.innerHTML = `
        <td class="px-4 py-3">
            <span class="px-2 py-1 text-xs rounded-full ${isProduct ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-700'}">
                ${isProduct ? 'Product' : 'Expense'}
            </span>
            <input type="hidden" name="items[${itemCount}][type]" value="${type}">
        </td>
        <td class="px-4 py-3">
            ${isProduct ? `
                <select name="items[${itemCount}][product_id]" onchange="updateProductItem(${itemCount})" 
                    class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Product</option>
                    ${products.map(p => `<option value="${p.id}" data-cost="${p.cost_price}" data-name="${p.name}" data-has-variants="${p.has_variants}">${p.name} (${p.sku})</option>`).join('')}
                </select>
                <select name="items[${itemCount}][variant_id]" id="variant_${itemCount}" 
                    class="w-full border border-gray-300 rounded px-3 py-2 text-sm mt-2 focus:ring-2 focus:ring-blue-500 hidden">
                    <option value="">Select Variant</option>
                </select>
                <input type="hidden" name="items[${itemCount}][item_name]" id="name_${itemCount}">
            ` : `
                <input type="text" name="items[${itemCount}][item_name]" required placeholder="Expense description"
                    class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
            `}
        </td>
        <td class="px-4 py-3">
            <input type="text" name="items[${itemCount}][description]" placeholder="Optional details"
                class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
        </td>
        <td class="px-4 py-3">
            <input type="number" name="items[${itemCount}][quantity]" required min="1" step="0.01" value="1" 
                onchange="calculateTotals()" 
                class="w-full border border-gray-300 rounded px-3 py-2 text-sm text-right focus:ring-2 focus:ring-blue-500">
        </td>
        <td class="px-4 py-3">
            <input type="number" name="items[${itemCount}][unit_price]" required min="0" step="0.01" 
                onchange="calculateTotals()" 
                class="w-full border border-gray-300 rounded px-3 py-2 text-sm text-right focus:ring-2 focus:ring-blue-500">
        </td>
        <td class="px-4 py-3">
            <input type="number" name="items[${itemCount}][tax_rate]" required min="0" max="100" step="0.01" 
                value="<?php echo $company['default_tax_rate'] ?? 0; ?>" onchange="calculateTotals()" 
                class="w-full border border-gray-300 rounded px-3 py-2 text-sm text-right focus:ring-2 focus:ring-blue-500">
        </td>
        <td class="px-4 py-3 text-right font-medium item-total">
            ${currencySymbol}0.00
        </td>
        <td class="px-4 py-3 text-center">
            <button type="button" onclick="removeItem(${itemCount})" class="text-red-500 hover:text-red-700">
                <i class="fas fa-trash"></i>
            </button>
        </td>
    `;
    
    tbody.appendChild(row);
}

function updateProductItem(itemId) {
    const productSelect = document.querySelector(`select[name="items[${itemId}][product_id]"]`);
    const variantSelect = document.getElementById(`variant_${itemId}`);
    const nameInput = document.getElementById(`name_${itemId}`);
    const priceInput = document.querySelector(`input[name="items[${itemId}][unit_price]"]`);
    
    const productId = productSelect.value;
    const selectedOption = productSelect.options[productSelect.selectedIndex];
    
    if (selectedOption) {
        nameInput.value = selectedOption.dataset.name;
        
        if (selectedOption.dataset.cost) {
            priceInput.value = selectedOption.dataset.cost;
        }
        
        // Handle variants
        if (selectedOption.dataset.hasVariants === '1' && productVariants[productId]) {
            variantSelect.classList.remove('hidden');
            variantSelect.innerHTML = '<option value="">Select Variant</option>';
            
            productVariants[productId].forEach(v => {
                const option = document.createElement('option');
                option.value = v.id;
                option.textContent = `${v.variant_value}`;
                option.dataset.cost = v.cost_price;
                variantSelect.appendChild(option);
            });
            
            variantSelect.onchange = function() {
                const varOption = variantSelect.options[variantSelect.selectedIndex];
                if (varOption && varOption.dataset.cost) {
                    priceInput.value = varOption.dataset.cost;
                }
                calculateTotals();
            };
        } else {
            variantSelect.classList.add('hidden');
            variantSelect.innerHTML = '<option value="">Select Variant</option>';
        }
    }
    
    calculateTotals();
}

function removeItem(itemId) {
    const row = document.getElementById(`itemRow_${itemId}`);
    if (row) {
        row.remove();
        calculateTotals();
        
        const tbody = document.getElementById('itemsBody');
        if (tbody.children.length === 0) {
            document.getElementById('noItemsMsg').style.display = 'block';
        }
    }
}

function calculateTotals() {
    let subtotal = 0;
    let totalTax = 0;
    
    const rows = document.querySelectorAll('#itemsBody tr');
    
    rows.forEach(row => {
        const qtyInput = row.querySelector('input[name*="[quantity]"]');
        const priceInput = row.querySelector('input[name*="[unit_price]"]');
        const taxInput = row.querySelector('input[name*="[tax_rate]"]');
        const totalCell = row.querySelector('.item-total');
        
        if (qtyInput && priceInput && taxInput) {
            const qty = parseFloat(qtyInput.value) || 0;
            const price = parseFloat(priceInput.value) || 0;
            const taxRate = parseFloat(taxInput.value) || 0;
            
            const lineSubtotal = qty * price;
            const lineTax = lineSubtotal * (taxRate / 100);
            const lineTotal = lineSubtotal + lineTax;
            
            subtotal += lineSubtotal;
            totalTax += lineTax;
            
            if (totalCell) {
                totalCell.textContent = currencySymbol + lineTotal.toFixed(2);
            }
        }
    });
    
    const discount = parseFloat(document.querySelector('input[name="discount_amount"]').value) || 0;
    const total = subtotal + totalTax - discount;
    
    document.getElementById('subtotalDisplay').textContent = currencySymbol + subtotal.toFixed(2);
    document.getElementById('taxDisplay').textContent = currencySymbol + totalTax.toFixed(2);
    document.getElementById('discountDisplay').textContent = '-' + currencySymbol + discount.toFixed(2);
    document.getElementById('totalDisplay').textContent = currencySymbol + total.toFixed(2);
}
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>