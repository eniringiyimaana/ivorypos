<?php
/**
 * IvoryPOS - Create Purchase Order
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Get all active vendors
$vendorsStmt = $db->query("SELECT id, name, vendor_code FROM vendors WHERE is_active = 1 AND is_deleted = 0 ORDER BY name");
$vendors = $vendorsStmt->fetchAll();

// Get all active products with variants
$productsStmt = $db->query("
    SELECT p.id, p.sku, p.name, p.cost_price, p.selling_price, p.has_variants, c.name as category_name 
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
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

// Check for pre-selected vendor from session
$preselectedVendor = $_SESSION['preselected_vendor'] ?? null;
if ($preselectedVendor) {
    unset($_SESSION['preselected_vendor']); // Clear after reading
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db->beginTransaction();

        $vendorId = (int)($_POST['vendor_id'] ?? 0);
        $poDate = $_POST['po_date'] ?? date('Y-m-d');
        $expectedDate = $_POST['expected_date'] ?? null;
        $notes = sanitize($_POST['notes'] ?? '');
        $taxRate = (float)($_POST['tax_rate'] ?? $company['default_tax_rate'] ?? 0);
        
        // Validate required fields
        if ($vendorId <= 0) {
            throw new Exception('Please select a vendor');
        }

        if (empty($_POST['items']) || !is_array($_POST['items'])) {
            throw new Exception('Please add at least one item');
        }

        // Generate PO number
        $lastPoStmt = $db->query("SELECT po_number FROM purchase_orders ORDER BY id DESC LIMIT 1");
        $lastPo = $lastPoStmt->fetch();
        $nextNumber = 1000;
        if ($lastPo) {
            $lastNumber = (int)substr($lastPo['po_number'], 3);
            $nextNumber = $lastNumber + 1;
        }
        $poNumber = 'PO-' . $nextNumber;

        // Calculate totals
        $subtotal = 0;
        $taxAmount = 0;
        $totalAmount = 0;

        foreach ($_POST['items'] as $item) {
            if (empty($item['product_id'])) continue;
            
            $quantity = (float)($item['quantity'] ?? 1);
            $unitPrice = (float)($item['unit_price'] ?? 0);
            $lineTotal = $quantity * $unitPrice;
            $subtotal += $lineTotal;
        }

        $taxAmount = $subtotal * ($taxRate / 100);
        $totalAmount = $subtotal + $taxAmount;

        // Insert purchase order
        $poStmt = $db->prepare("
            INSERT INTO purchase_orders (
                po_number, vendor_id, po_date, expected_date, 
                subtotal, tax_amount, total_amount, status, notes, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 'draft', ?, ?)
        ");
        
        $poStmt->execute([
            $poNumber, $vendorId, $poDate, $expectedDate,
            $subtotal, $taxAmount, $totalAmount, $notes, $_SESSION['user_id']
        ]);
        
        $poId = $db->lastInsertId();

        // Insert PO items
        $itemStmt = $db->prepare("
            INSERT INTO purchase_order_items (
                po_id, product_id, variant_id, item_name, description,
                quantity, unit_price, tax_rate, tax_amount, total_amount
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($_POST['items'] as $item) {
            if (empty($item['product_id'])) continue;

            $productId = (int)$item['product_id'];
            $variantId = !empty($item['variant_id']) ? (int)$item['variant_id'] : null;
            $quantity = (float)($item['quantity'] ?? 1);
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
                $quantity, $unitPrice, $itemTaxRate, $itemTaxAmount, $lineTotal
            ]);
        }

        // Log activity
        logActivity('Create', 'Purchase Order', "Created purchase order $poNumber");

        $db->commit();
        
        $_SESSION['flash_message'] = "Purchase order $poNumber created successfully!";
        $_SESSION['flash_type'] = 'success';
        
        header("Location: " . BASE_URL . "/modules/purchases/po_view.php?id=$poId");
        exit;
        
    } catch (Exception $e) {
        $db->rollBack();
        $error = $e->getMessage();
    }
}

$pageTitle = 'Create Purchase Order';
$activeMenu = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="mb-6">
    <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/purchase_orders.php" class="hover:text-blue-500">Purchase Orders</a>
        <i class="fas fa-chevron-right text-xs"></i>
        <span>Create PO</span>
    </div>
    <h1 class="text-2xl font-bold text-gray-800">Create Purchase Order</h1>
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
                <select name="vendor_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    <option value="">Select Vendor</option>
                    <?php foreach ($vendors as $vendor): ?>
                    <option value="<?php echo $vendor['id']; ?>" <?php echo ($preselectedVendor == $vendor['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($vendor['name'] . ' (' . $vendor['vendor_code'] . ')'); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">PO Date <span class="text-red-500">*</span></label>
                <input type="date" name="po_date" required value="<?php echo date('Y-m-d'); ?>" 
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            </div>
            
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Expected Date</label>
                <input type="date" name="expected_date" 
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
            </div>
        </div>
        
        <div class="mt-4">
            <label class="block text-sm font-medium text-gray-700 mb-1">Notes</label>
            <textarea name="notes" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-blue-500 focus:border-blue-500"></textarea>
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
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Unit Price</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Tax %</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                        <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200" id="itemsBody">
                    <!-- Items will be added here dynamically -->
                </tbody>
            </table>
        </div>
        
        <div id="noItemsMsg" class="text-center py-8 text-gray-500">
            <i class="fas fa-shopping-cart text-4xl mb-4 text-gray-300"></i>
            <p>No items added. Click "Add Item" to start.</p>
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
        
        <input type="hidden" name="tax_rate" id="taxRateInput" value="<?php echo $company['default_tax_rate'] ?? 0; ?>">
    </div>

    <!-- Actions -->
    <div class="flex justify-end gap-4">
        <a href="<?php echo BASE_URL; ?>/modules/purchases/purchase_orders.php" 
            class="px-6 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
            Cancel
        </a>
        <button type="submit" class="px-6 py-2 bg-blue-500 hover:bg-blue-600 text-white rounded-lg">
            Create Purchase Order
        </button>
    </div>
</form>

<script>
// Product data for JavaScript
const products = <?php echo json_encode($products); ?>;
const productVariants = <?php echo json_encode($productVariants); ?>;
const currencySymbol = '<?php echo $currencySymbol; ?>';
let itemCount = 0;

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
                ${products.map(p => `<option value="${p.id}" data-cost="${p.cost_price}" data-price="${p.selling_price}">${p.name} (${p.sku})</option>`).join('')}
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
    
    const total = subtotal + totalTax;
    
    document.getElementById('subtotalDisplay').textContent = currencySymbol + subtotal.toFixed(2);
    document.getElementById('taxDisplay').textContent = currencySymbol + totalTax.toFixed(2);
    document.getElementById('totalDisplay').textContent = currencySymbol + total.toFixed(2);
}

// Add first item automatically
document.addEventListener('DOMContentLoaded', function() {
    addItem();
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>