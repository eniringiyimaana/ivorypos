<?php
/**
 * IvoryPOS - Edit Purchase Order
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
$poStmt = $db->prepare("SELECT * FROM purchase_orders WHERE id = ?");
$poStmt->execute([$poId]);
$po = $poStmt->fetch();

if (!$po) {
    $_SESSION['flash_message'] = 'Purchase order not found';
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/purchase_orders.php');
    exit;
}

// Can only edit draft or sent POs
if ($po['status'] !== 'draft' && $po['status'] !== 'sent') {
    $_SESSION['flash_message'] = 'Cannot edit purchase order with status: ' . $po['status'];
    $_SESSION['flash_type'] = 'error';
    header('Location: ' . BASE_URL . '/modules/purchases/po_view.php?id=' . $poId);
    exit;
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

// Get current PO items
$itemsStmt = $db->prepare("
    SELECT poi.*, p.id as product_id, pv.id as variant_id, p.sku as product_sku, pv.sku as variant_sku,
           p.name as product_name, pv.variant_value
    FROM purchase_order_items poi
    LEFT JOIN products p ON poi.product_id = p.id
    LEFT JOIN product_variants pv ON poi.variant_id = pv.id
    WHERE poi.po_id = ?
");
$itemsStmt->execute([$poId]);
$poItems = $itemsStmt->fetchAll();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db->beginTransaction();

        $vendorId = (int)($_POST['vendor_id'] ?? 0);
        $poDate = $_POST['po_date'] ?? date('Y-m-d');
        $expectedDate = $_POST['expected_date'] ?? null;
        $notes = sanitize($_POST['notes'] ?? '');
        $taxRate = (float)($_POST['tax_rate'] ?? 0);
        
        if ($vendorId <= 0) {
            throw new Exception('Please select a vendor');
        }

        if (empty($_POST['items']) || !is_array($_POST['items'])) {
            throw new Exception('Please add at least one item');
        }

        // Calculate totals
        $subtotal = 0;
        $taxAmount = 0;

        foreach ($_POST['items'] as $item) {
            if (empty($item['product_id'])) continue;
            
            $quantity = (float)($item['quantity'] ?? 1);
            $unitPrice = (float)($item['unit_price'] ?? 0);
            $lineTotal = $quantity * $unitPrice;
            $subtotal += $lineTotal;
        }

        $taxAmount = $subtotal * ($taxRate / 100);
        $totalAmount = $subtotal + $taxAmount;

        // Update purchase order
        $updatePoStmt = $db->prepare("
            UPDATE purchase_orders SET
                vendor_id = ?, po_date = ?, expected_date = ?,
                subtotal = ?, tax_amount = ?, total_amount = ?, notes = ?
            WHERE id = ?
        ");
        
        $updatePoStmt->execute([
            $vendorId, $poDate, $expectedDate,
            $subtotal, $taxAmount, $totalAmount, $notes, $poId
        ]);

        // Delete existing items
        $deleteItemsStmt = $db->prepare("DELETE FROM purchase_order_items WHERE po_id = ?");
        $deleteItemsStmt->execute([$poId]);

        // Insert updated items
        $itemStmt = $db->prepare("
            INSERT INTO purchase_order_items (
                po_id, product_id, variant_id, item_name, description,
                quantity, received_quantity, unit_price, tax_rate, tax_amount, total_amount
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($_POST['items'] as $item) {
            if (empty($item['product_id'])) continue;

            $productId = (int)$item['product_id'];
            $variantId = !empty($item['variant_id']) ? (int)$item['variant_id'] : null;
            $quantity = (float)($item['quantity'] ?? 1);
            $receivedQty = (float)($item['received_quantity'] ?? 0);
            $unitPrice = (float)($item['unit_price'] ?? 0);
            $itemTaxRate = (float)($item['tax_rate'] ?? $taxRate);
            
            // Get product/variant details
            $itemName = '';
            $description = '';
            
            if ($variantId) {
                $varStmt = $db->prepare("SELECT pv.variant_value, p.name 
                    FROM product_variants pv 
                    JOIN products p ON pv.product_id = p.id 
                    WHERE pv.id = ?");
                $varStmt->execute([$variantId]);
                $varData = $varStmt->fetch();
                if ($varData) {
                    $itemName = $varData['name'] . ' - ' . $varData['variant_value'];
                }
            } else {
                $prodStmt = $db->prepare("SELECT name, description FROM products WHERE id = ?");
                $prodStmt->execute([$productId]);
                $prodData = $prodStmt->fetch();
                if ($prodData) {
                    $itemName = $prodData['name'];
                    $description = $prodData['description'];
                }
            }

            $lineSubtotal = $quantity * $unitPrice;
            $itemTaxAmount = $lineSubtotal * ($itemTaxRate / 100);
            $lineTotal = $lineSubtotal + $itemTaxAmount;

            $itemStmt->execute([
                $poId, $productId, $variantId, $itemName, $description,
                $quantity, $receivedQty, $unitPrice, $itemTaxRate, $itemTaxAmount, $lineTotal
            ]);
        }

        // Log activity
        logActivity('Update', 'Purchase Order', "Updated purchase order {$po['po_number']}");

        $db->commit();
        
        $_SESSION['flash_message'] = "Purchase order {$po['po_number']} updated successfully!";
        $_SESSION['flash_type'] = 'success';
        
        header('Location: ' . BASE_URL . '/modules/purchases/po_view.php?id=' . $poId);
        exit;
        
    } catch (Exception $e) {
        $db->rollBack();
        $error = $e->getMessage();
    }
}

$pageTitle = 'Edit Purchase Order - ' . $po['po_number'];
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
        <span>Edit</span>
    </div>
    <h1 class="text-2xl font-bold text-gray-800">Edit Purchase Order <?php echo $po['po_number']; ?></h1>
</div>

<?php if (isset($error)): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <?php echo $error; ?>
</div>
<?php endif; ?>

<form method="POST" id="poForm" class="space-y-6">
    <!-- PO Details -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-4">Purchase Order Details</h2>
        
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Vendor <span class="text-red-500">*</span></label>
                <select name="vendor_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Vendor</option>
                    <?php foreach ($vendors as $vendor): ?>
                    <option value="<?php echo $vendor['id']; ?>" <?php echo $vendor['id'] == $po['vendor_id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($vendor['name'] . ' (' . $vendor['vendor_code'] . ')'); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">PO Date <span class="text-red-500">*</span></label>
                <input type="date" name="po_date" required value="<?php echo $po['po_date']; ?>" 
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Expected Date</label>
                <input type="date" name="expected_date" value="<?php echo $po['expected_date']; ?>" 
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500">
            </div>
        </div>
        
        <div class="mt-4">
            <label class="block text-sm font-medium text-gray-700 mb-1">Notes</label>
            <textarea name="notes" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500"><?php echo htmlspecialchars($po['notes']); ?></textarea>
        </div>
    </div>

    <!-- Items Section -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <div class="flex justify-between items-center mb-4">
            <h2 class="text-lg font-semibold text-gray-800">Items</h2>
            <button type="button" onclick="addItem()" class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg text-sm">
                <i class="fas fa-plus mr-2"></i>Add Item
            </button>
        </div>
        
        <div class="overflow-x-auto">
            <table class="w-full" id="itemsTable">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Variant</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Qty</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Received</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Unit Price</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Tax %</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200" id="itemsBody">
                    <?php foreach ($poItems as $index => $item): 
                        $itemNum = $index + 1;
                    ?>
                    <tr id="itemRow_<?php echo $itemNum; ?>">
                        <td class="px-4 py-3">
                            <select name="items[<?php echo $itemNum; ?>][product_id]" required onchange="updateVariants(<?php echo $itemNum; ?>)" 
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
                                <option value="">Select Product</option>
                                <?php foreach ($products as $product): ?>
                                <option value="<?php echo $product['id']; ?>" 
                                    data-cost="<?php echo $product['cost_price']; ?>"
                                    <?php echo $product['id'] == $item['product_id'] ? 'selected' : ''; ?>>
                                    <?php echo $product['name']; ?> (<?php echo $product['sku']; ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td class="px-4 py-3">
                            <select name="items[<?php echo $itemNum; ?>][variant_id]" id="variant_<?php echo $itemNum; ?>" 
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500"
                                <?php echo empty($item['variant_id']) ? 'disabled' : ''; ?>>
                                <option value="">No Variant</option>
                                <?php 
                                if ($item['variant_id'] && isset($productVariants[$item['product_id']])) {
                                    foreach ($productVariants[$item['product_id']] as $variant) {
                                        $selected = $variant['id'] == $item['variant_id'] ? 'selected' : '';
                                        echo '<option value="' . $variant['id'] . '" data-cost="' . $variant['cost_price'] . '" ' . $selected . '>';
                                        echo $variant['variant_name'] . ': ' . $variant['variant_value'];
                                        echo '</option>';
                                    }
                                }
                                ?>
                            </select>
                        </td>
                        <td class="px-4 py-3">
                            <input type="number" name="items[<?php echo $itemNum; ?>][quantity]" required min="1" step="0.01" 
                                value="<?php echo $item['quantity']; ?>" onchange="calculateTotals()" 
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm text-right focus:ring-2 focus:ring-blue-500">
                        </td>
                        <td class="px-4 py-3">
                            <input type="number" name="items[<?php echo $itemNum; ?>][received_quantity]" min="0" step="0.01" 
                                value="<?php echo $item['received_quantity']; ?>" readonly
                                class="w-full border border-gray-200 bg-gray-50 rounded px-3 py-2 text-sm text-right text-gray-500">
                        </td>
                        <td class="px-4 py-3">
                            <input type="number" name="items[<?php echo $itemNum; ?>][unit_price]" required min="0" step="0.01" 
                                value="<?php echo $item['unit_price']; ?>" onchange="calculateTotals()" 
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm text-right focus:ring-2 focus:ring-blue-500">
                        </td>
                        <td class="px-4 py-3">
                            <input type="number" name="items[<?php echo $itemNum; ?>][tax_rate]" required min="0" max="100" step="0.01" 
                                value="<?php echo $item['tax_rate']; ?>" onchange="calculateTotals()" 
                                class="w-full border border-gray-300 rounded px-3 py-2 text-sm text-right focus:ring-2 focus:ring-blue-500">
                        </td>
                        <td class="px-4 py-3 text-right font-medium item-total">
                            <?php echo $currencySymbol . number_format($item['total_amount'], 2); ?>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <button type="button" onclick="removeItem(<?php echo $itemNum; ?>)" class="text-red-500 hover:text-red-700">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <?php if (empty($poItems)): ?>
        <div id="noItemsMsg" class="text-center py-8 text-gray-500">
            <i class="fas fa-shopping-cart text-4xl mb-4 text-gray-300"></i>
            <p>No items added. Click "Add Item" to start.</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- Totals -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <div class="flex justify-end">
            <div class="w-full md:w-1/3 space-y-3">
                <div class="flex justify-between text-sm">
                    <span class="text-gray-600">Subtotal:</span>
                    <span class="font-medium" id="subtotalDisplay"><?php echo formatCurrency($po['subtotal'], $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-600">Tax:</span>
                    <span class="font-medium" id="taxDisplay"><?php echo formatCurrency($po['tax_amount'], $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-lg font-bold border-t pt-3">
                    <span>Total:</span>
                    <span id="totalDisplay"><?php echo formatCurrency($po['total_amount'], $currencySymbol); ?></span>
                </div>
            </div>
        </div>
        
        <input type="hidden" name="tax_rate" id="taxRateInput" value="<?php echo ($po['tax_amount'] / $po['subtotal'] * 100) ?? 0; ?>">
    </div>

    <!-- Actions -->
    <div class="flex justify-end gap-4">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/po_view.php?id=<?php echo $poId; ?>" 
            class="px-6 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
            Cancel
        </a>
        <button type="submit" class="px-6 py-2 bg-blue-500 hover:bg-blue-600 text-white rounded-lg">
            <i class="fas fa-save mr-2"></i>Update Purchase Order
        </button>
    </div>
</form>

<script>
// Product data for JavaScript
const products = <?php echo json_encode($products); ?>;
const productVariants = <?php echo json_encode($productVariants); ?>;
const currencySymbol = '<?php echo $currencySymbol; ?>';
let itemCount = <?php echo count($poItems); ?>;

function addItem() {
    itemCount++;
    const tbody = document.getElementById('itemsBody');
    const noItemsMsg = document.getElementById('noItemsMsg');
    
    if (noItemsMsg) {
        noItemsMsg.style.display = 'none';
    }
    
    const row = document.createElement('tr');
    row.id = `itemRow_${itemCount}`;
    row.innerHTML = `
        <td class="px-4 py-3">
            <select name="items[${itemCount}][product_id]" required onchange="updateVariants(${itemCount})" 
                class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500">
                <option value="">Select Product</option>
                ${products.map(p => `<option value="${p.id}" data-cost="${p.cost_price}">${p.name} (${p.sku})</option>`).join('')}
            </select>
        </td>
        <td class="px-4 py-3">
            <select name="items[${itemCount}][variant_id]" id="variant_${itemCount}" 
                class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500" disabled>
                <option value="">No Variant</option>
            </select>
        </td>
        <td class="px-4 py-3">
            <input type="number" name="items[${itemCount}][quantity]" required min="1" step="0.01" value="1" 
                onchange="calculateTotals()" 
                class="w-full border border-gray-300 rounded px-3 py-2 text-sm text-right focus:ring-2 focus:ring-blue-500">
        </td>
        <td class="px-4 py-3">
            <input type="number" name="items[${itemCount}][received_quantity]" min="0" step="0.01" value="0" readonly
                class="w-full border border-gray-200 bg-gray-50 rounded px-3 py-2 text-sm text-right text-gray-500">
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

function updateVariants(itemId) {
    const productSelect = document.querySelector(`select[name="items[${itemId}][product_id]"]`);
    const variantSelect = document.getElementById(`variant_${itemId}`);
    const unitPriceInput = document.querySelector(`input[name="items[${itemId}][unit_price]"]`);
    
    const productId = productSelect.value;
    const selectedOption = productSelect.options[productSelect.selectedIndex];
    
    // Update unit price with cost price
    if (selectedOption && selectedOption.dataset.cost) {
        unitPriceInput.value = selectedOption.dataset.cost;
    }
    
    // Update variants
    variantSelect.innerHTML = '<option value="">No Variant</option>';
    
    if (productId && productVariants[productId]) {
        variantSelect.disabled = false;
        productVariants[productId].forEach(v => {
            const option = document.createElement('option');
            option.value = v.id;
            option.textContent = `${v.variant_name}: ${v.variant_value}`;
            option.dataset.cost = v.cost_price;
            variantSelect.appendChild(option);
        });
        
        variantSelect.onchange = function() {
            const varOption = variantSelect.options[variantSelect.selectedIndex];
            if (varOption && varOption.dataset.cost) {
                unitPriceInput.value = varOption.dataset.cost;
            }
            calculateTotals();
        };
    } else {
        variantSelect.disabled = true;
    }
    
    calculateTotals();
}

function removeItem(itemId) {
    const row = document.getElementById(`itemRow_${itemId}`);
    if (row) {
        row.remove();
        calculateTotals();
        
        // Show no items message if table is empty
        const tbody = document.getElementById('itemsBody');
        if (tbody.children.length === 0) {
            const noItemsMsg = document.getElementById('noItemsMsg');
            if (noItemsMsg) noItemsMsg.style.display = 'block';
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
    
    const total = subtotal + totalTax;
    
    document.getElementById('subtotalDisplay').textContent = currencySymbol + subtotal.toFixed(2);
    document.getElementById('taxDisplay').textContent = currencySymbol + totalTax.toFixed(2);
    document.getElementById('totalDisplay').textContent = currencySymbol + total.toFixed(2);
}

// Calculate on load
document.addEventListener('DOMContentLoaded', calculateTotals);
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>