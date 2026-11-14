<?php
/**
 * IvoryPOS - Edit Invoice
 * Only invoices with no payments and no credit notes can be edited.
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Get customers for dropdown
$stmt = $db->query("SELECT id, name, email FROM customers WHERE is_deleted = 0 AND is_active = 1 ORDER BY 
    CASE WHEN name = 'Walk-in Customer' THEN 0 ELSE 1 END, name");
$customers = $stmt->fetchAll();

// Get products for dropdown
$stmt = $db->query("SELECT p.*, c.name as category_name 
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
    WHERE p.is_deleted = 0 AND p.is_active = 1 
    ORDER BY p.name");
$products = $stmt->fetchAll();

// Get payment methods
$paymentMethods = getPaymentMethods();

// Find Walk-in Customer ID
$walkInCustomerId = null;
foreach ($customers as $c) {
    if ($c['name'] === 'Walk-in Customer') {
        $walkInCustomerId = $c['id'];
        break;
    }
}

// Load the invoice
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT * FROM invoices WHERE id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$invoice = $stmt->fetch();

if (!$invoice) {
    setFlashMessage('error', 'Invoice not found.');
    redirect(BASE_URL . '/modules/sales/invoices.php');
}

// Eligibility check: no payments, no credit notes, not paid/cancelled
$payStmt = $db->prepare("SELECT COUNT(*) FROM customer_payments WHERE invoice_id = ?");
$payStmt->execute([$id]);
$hasPayments = (int)$payStmt->fetchColumn();

$cnStmt = $db->prepare("SELECT COUNT(*) FROM credit_notes WHERE invoice_id = ? AND is_deleted = 0");
$cnStmt->execute([$id]);
$hasCreditNotes = (int)$cnStmt->fetchColumn();

if ($hasPayments > 0 || $hasCreditNotes > 0 || in_array($invoice['status'], ['paid', 'cancelled'], true)) {
    setFlashMessage('error', 'This invoice cannot be edited because it has payments/credit notes or is paid/cancelled.');
    redirect(BASE_URL . '/modules/sales/invoices.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        // Get customer_id - default to Walk-in Customer if empty
        $customerId = null;
        if (isset($_POST['customer_id']) && $_POST['customer_id'] !== '' && $_POST['customer_id'] !== '0') {
            $customerId = (int)$_POST['customer_id'];
        } else if ($walkInCustomerId) {
            $customerId = $walkInCustomerId;
        }

        if (!$customerId) {
            $error = 'Please select a customer.';
        } else {
            $invoiceDate = $_POST['invoice_date'] ?? date('Y-m-d');
            $dueDate = $_POST['due_date'] ?? null;
            $notes = cleanInput($_POST['notes'] ?? '');
            $discountType = $_POST['discount_type'] ?? 'fixed';
            $discountValue = floatval($_POST['discount_value'] ?? 0);

            // Get items
            $items = [];
            if (isset($_POST['product_id']) && is_array($_POST['product_id'])) {
                foreach ($_POST['product_id'] as $index => $productId) {
                    if ($productId) {
                        $items[] = [
                            'product_id' => $productId,
                            'variant_id' => isset($_POST['variant_id'][$index]) && $_POST['variant_id'][$index] ? (int)$_POST['variant_id'][$index] : null,
                            'item_name' => cleanInput($_POST['item_name'][$index] ?? ''),
                            'description' => cleanInput($_POST['description'][$index] ?? ''),
                            'quantity' => floatval($_POST['quantity'][$index] ?? 1),
                            'unit_price' => floatval($_POST['unit_price'][$index] ?? 0),
                            'tax_rate' => floatval($_POST['tax_rate'][$index] ?? 0),
                            'discount_amount' => floatval($_POST['item_discount'][$index] ?? 0)
                        ];
                    }
                }
            }

            if (empty($items)) {
                $error = 'Please add at least one item to the invoice.';
            } else {
                try {
                    $db->beginTransaction();

                    // Calculate totals
                    $totals = calculateInvoiceTotals($items, $discountType, $discountValue);

                    // 1. Reverse stock from the old items
                    $stmt = $db->prepare("SELECT ii.*, p.type AS product_type 
                        FROM invoice_items ii 
                        LEFT JOIN products p ON ii.product_id = p.id 
                        WHERE ii.invoice_id = ?");
                    $stmt->execute([$id]);
                    $oldItems = $stmt->fetchAll();

                    foreach ($oldItems as $oi) {
                        if (!$oi['product_id'] || $oi['product_type'] === 'service') {
                            continue;
                        }

                        if ($oi['variant_id']) {
                            $upd = $db->prepare("UPDATE product_variants SET quantity = quantity + ? WHERE id = ?");
                            $upd->execute([$oi['quantity'], $oi['variant_id']]);

                            $upd = $db->prepare("UPDATE products SET quantity = (SELECT COALESCE(SUM(quantity), 0) FROM product_variants WHERE product_id = ? AND is_deleted = 0) WHERE id = ?");
                            $upd->execute([$oi['product_id'], $oi['product_id']]);
                        } else {
                            $upd = $db->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                            $upd->execute([$oi['quantity'], $oi['product_id']]);
                        }

                        $upd = $db->prepare("INSERT INTO stock_movements 
                            (product_id, variant_id, movement_type, reference_type, reference_id, quantity, unit_cost, notes, created_by) 
                            VALUES (?, ?, 'adjustment', 'invoice', ?, ?, ?, 'Invoice edit - reversal', ?)");
                        $upd->execute([
                            $oi['product_id'],
                            $oi['variant_id'],
                            $id,
                            $oi['quantity'],
                            $oi['unit_price'],
                            $_SESSION['user_id']
                        ]);
                    }

                    // 2. Remove old items
                    $stmt = $db->prepare("DELETE FROM invoice_items WHERE invoice_id = ?");
                    $stmt->execute([$id]);

                    // 3. Update the invoice header
                    $stmt = $db->prepare("UPDATE invoices SET 
                        customer_id = ?, invoice_date = ?, due_date = ?, subtotal = ?, tax_amount = ?, 
                        discount_type = ?, discount_value = ?, discount_amount = ?, total_amount = ?, 
                        balance_due = ?, notes = ?, updated_at = NOW() 
                        WHERE id = ?");
                    $stmt->execute([
                        $customerId,
                        $invoiceDate,
                        $dueDate,
                        $totals['subtotal'],
                        $totals['tax_amount'],
                        $discountType,
                        $discountValue,
                        $totals['discount_amount'],
                        $totals['total_amount'],
                        $totals['total_amount'],
                        $notes,
                        $id
                    ]);

                    // 4. Insert new items and update stock
                    foreach ($items as $item) {
                        $itemTotal = $item['quantity'] * $item['unit_price'];
                        $itemTax = $itemTotal * ($item['tax_rate'] / 100);
                        $itemTotalWithTax = $itemTotal + $itemTax - $item['discount_amount'];

                        $stmt = $db->prepare("INSERT INTO invoice_items 
                            (invoice_id, product_id, variant_id, item_type, item_name, description, 
                            quantity, unit_price, tax_rate, tax_amount, discount_amount, total_amount) 
                            VALUES (?, ?, ?, 'product', ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([
                            $id,
                            $item['product_id'],
                            $item['variant_id'],
                            $item['item_name'],
                            $item['description'],
                            $item['quantity'],
                            $item['unit_price'],
                            $item['tax_rate'],
                            $itemTax,
                            $item['discount_amount'],
                            $itemTotalWithTax
                        ]);

                        // Update product stock (only for physical products)
                        $stmt = $db->prepare("SELECT type FROM products WHERE id = ?");
                        $stmt->execute([$item['product_id']]);
                        $productType = $stmt->fetchColumn();

                        if ($productType !== 'service') {
                            if ($item['variant_id']) {
                                $stmt = $db->prepare("UPDATE product_variants SET quantity = quantity - ? WHERE id = ?");
                                $stmt->execute([$item['quantity'], $item['variant_id']]);

                                $stmt = $db->prepare("UPDATE products SET quantity = (SELECT COALESCE(SUM(quantity), 0) FROM product_variants WHERE product_id = ? AND is_deleted = 0) WHERE id = ?");
                                $stmt->execute([$item['product_id'], $item['product_id']]);
                            } else {
                                $stmt = $db->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
                                $stmt->execute([$item['quantity'], $item['product_id']]);
                            }

                            $stmt = $db->prepare("INSERT INTO stock_movements 
                                (product_id, variant_id, movement_type, reference_type, reference_id, quantity, unit_cost, notes, created_by) 
                                VALUES (?, ?, 'sale', 'invoice', ?, ?, ?, 'Sale - Invoice (edited)', ?)");
                            $stmt->execute([
                                $item['product_id'],
                                $item['variant_id'],
                                $id,
                                -$item['quantity'],
                                $item['unit_price'],
                                $_SESSION['user_id']
                            ]);
                        }
                    }

                    $db->commit();

                    logActivity('Update', 'Invoice', "Updated invoice " . $invoice['invoice_number']);

                    setFlashMessage('success', "Invoice " . $invoice['invoice_number'] . " updated successfully!");
                    redirect(BASE_URL . '/modules/sales/invoice_view.php?id=' . $id);
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $error = 'Error updating invoice: ' . $e->getMessage();
                }
            }
        }
    }
}

// Get invoice items (for pre-filling the form)
$stmt = $db->prepare("SELECT ii.*, p.sku, pv.variant_value 
    FROM invoice_items ii 
    LEFT JOIN products p ON ii.product_id = p.id 
    LEFT JOIN product_variants pv ON ii.variant_id = pv.id 
    WHERE ii.invoice_id = ?");
$stmt->execute([$id]);
$invoiceItems = $stmt->fetchAll();

// Render a single item row (matches the JavaScript markup so PHP + JS rows are identical)
function renderItemRow($index, $item, $products, $db) {
    $productId = (int)($item['product_id'] ?? 0);
    $variantId = (int)($item['variant_id'] ?? 0);

    $variants = [];
    if ($productId) {
        $vStmt = $db->prepare("SELECT id, variant_value, selling_price FROM product_variants WHERE product_id = ? AND is_deleted = 0 ORDER BY variant_value");
        $vStmt->execute([$productId]);
        $variants = $vStmt->fetchAll();
    }

    $html = '<tr id="itemRow_' . $index . '" class="border-b">';

    // Product
    $html .= '<td class="px-4 py-2">';
    $html .= '<select name="product_id[]" onchange="updateProductDetails(' . $index . ')" class="w-full px-2 py-1 border border-gray-300 rounded product-select" required>';
    $html .= '<option value="">Select Product</option>';
    foreach ($products as $p) {
        $sel = ($p['id'] == $productId) ? ' selected' : '';
        $html .= '<option value="' . $p['id'] . '" data-price="' . $p['selling_price'] . '" data-tax="' . $p['tax_rate'] . '" data-type="' . $p['type'] . '"' . $sel . '>' . htmlspecialchars($p['name']) . ' (' . htmlspecialchars($p['sku']) . ')</option>';
    }
    $html .= '</select>';
    $html .= '<input type="hidden" name="item_name[]" id="itemName_' . $index . '" value="' . htmlspecialchars($item['item_name'] ?? '') . '">';
    $html .= '</td>';

    // Variant
    $html .= '<td class="px-4 py-2">';
    $html .= '<select name="variant_id[]" id="variant_' . $index . '" onchange="updateVariantPrice(' . $index . ')" class="w-full px-2 py-1 border border-gray-300 rounded"' . (empty($variants) ? ' disabled' : '') . '>';
    if (empty($variants)) {
        $html .= '<option value="">No Variant</option>';
    } else {
        $html .= '<option value="">Select Variant</option>';
        foreach ($variants as $v) {
            $vsel = ($v['id'] == $variantId) ? ' selected' : '';
            $html .= '<option value="' . $v['id'] . '" data-price="' . $v['selling_price'] . '"' . $vsel . '>' . htmlspecialchars($v['variant_value']) . '</option>';
        }
    }
    $html .= '</select>';
    $html .= '</td>';

    // Quantity
    $html .= '<td class="px-4 py-2"><input type="number" name="quantity[]" value="' . (float)$item['quantity'] . '" min="1" step="1" onchange="calculateItemTotal(' . $index . ')" class="w-full px-2 py-1 border border-gray-300 rounded text-center"></td>';

    // Unit Price
    $html .= '<td class="px-4 py-2"><input type="number" name="unit_price[]" id="price_' . $index . '" value="' . number_format((float)$item['unit_price'], 2, '.', '') . '" min="0" step="0.01" onchange="calculateItemTotal(' . $index . ')" class="w-full px-2 py-1 border border-gray-300 rounded text-right"></td>';

    // Tax
    $html .= '<td class="px-4 py-2"><input type="number" name="tax_rate[]" id="tax_' . $index . '" value="' . number_format((float)$item['tax_rate'], 2, '.', '') . '" min="0" step="0.01" onchange="calculateItemTotal(' . $index . ')" class="w-full px-2 py-1 border border-gray-300 rounded text-right"></td>';

    // Line total
    $lineTotal = (float)$item['quantity'] * (float)$item['unit_price'] * (1 + ((float)$item['tax_rate'] / 100));
    $html .= '<td class="px-4 py-2 text-right"><span id="total_' . $index . '" class="font-medium">' . number_format($lineTotal, 2) . '</span></td>';

    // Remove
    $html .= '<td class="px-4 py-2 text-center"><button type="button" onclick="removeItemRow(' . $index . ')" class="text-red-500 hover:text-red-700"><i class="fas fa-trash"></i></button></td>';

    $html .= '</tr>';
    return $html;
}

$pageTitle = 'Edit Invoice ' . $invoice['invoice_number'];
$activeMenu = 'sales';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Edit Invoice <?php echo $invoice['invoice_number']; ?></h1>
    <a href="<?php echo BASE_URL; ?>/modules/sales/invoices.php" 
        class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-arrow-left mr-2"></i>Back to Invoices
    </a>
</div>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <i class="fas fa-exclamation-circle mr-2"></i><?php echo $error; ?>
</div>
<?php endif; ?>

<form method="POST" action="" id="invoiceForm" class="space-y-6">
    <?php echo csrfField(); ?>

    <!-- Invoice Header -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <!-- Customer -->
            <div>
                <label class="block text-gray-700 font-medium mb-2">Customer *</label>
                <select name="customer_id" id="customerSelect" required
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <?php foreach ($customers as $customer): ?>
                    <option value="<?php echo $customer['id']; ?>" <?php echo ($invoice['customer_id'] == $customer['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($customer['name']); ?>
                        <?php if ($customer['email']): ?> (<?php echo htmlspecialchars($customer['email']); ?>)<?php endif; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <p class="text-xs text-gray-500 mt-1">Select a customer or use "Walk-in Customer"</p>
            </div>

            <!-- Invoice Date -->
            <div>
                <label class="block text-gray-700 font-medium mb-2">Invoice Date *</label>
                <input type="date" name="invoice_date" required 
                    value="<?php echo htmlspecialchars($invoice['invoice_date']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>

            <!-- Due Date -->
            <div>
                <label class="block text-gray-700 font-medium mb-2">Due Date</label>
                <input type="date" name="due_date" 
                    value="<?php echo $invoice['due_date'] ? htmlspecialchars($invoice['due_date']) : ''; ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
        </div>
    </div>

    <!-- Items Section -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold text-gray-800">Invoice Items</h3>
            <button type="button" onclick="addItemRow()" 
                class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg text-sm">
                <i class="fas fa-plus mr-2"></i>Add Item
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full" id="itemsTable">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Variant</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase w-24">Qty</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase w-32">Price</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase w-20">Tax %</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase w-32">Total</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase w-16"></th>
                    </tr>
                </thead>
                <tbody id="itemsBody">
                    <?php
                    $idx = 0;
                    foreach ($invoiceItems as $item) {
                        $idx++;
                        echo renderItemRow($idx, $item, $products, $db);
                    }
                    ?>
                </tbody>
            </table>
        </div>

        <div id="noItemsMessage" class="text-center py-8 text-gray-500" <?php echo $idx > 0 ? 'style="display:none"' : ''; ?>>
            <i class="fas fa-shopping-cart text-4xl mb-4"></i>
            <p>No items added. Click "Add Item" to start.</p>
        </div>
    </div>

    <!-- Totals Section -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Notes -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <label class="block text-gray-700 font-medium mb-2">Notes</label>
            <textarea name="notes" rows="4" 
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                placeholder="Enter any notes or terms..."><?php echo htmlspecialchars($invoice['notes'] ?? ''); ?></textarea>
        </div>

        <!-- Summary -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 mb-4">Summary</h3>

            <div class="space-y-3">
                <div class="flex justify-between">
                    <span class="text-gray-600">Subtotal:</span>
                    <span class="font-medium" id="subtotal"><?php echo formatCurrency($invoice['subtotal'], $currencySymbol); ?></span>
                </div>

                <div class="flex justify-between">
                    <span class="text-gray-600">Tax:</span>
                    <span class="font-medium" id="taxAmount"><?php echo formatCurrency($invoice['tax_amount'], $currencySymbol); ?></span>
                </div>

                <div class="flex items-center justify-between">
                    <span class="text-gray-600">Discount:</span>
                    <div class="flex items-center space-x-2">
                        <select name="discount_type" id="discountType" onchange="calculateTotals()"
                            class="px-2 py-1 border border-gray-300 rounded text-sm">
                            <option value="fixed" <?php echo $invoice['discount_type'] === 'fixed' ? 'selected' : ''; ?>>Fixed</option>
                            <option value="percentage" <?php echo $invoice['discount_type'] === 'percentage' ? 'selected' : ''; ?>>%</option>
                        </select>
                        <input type="number" name="discount_value" id="discountValue" value="<?php echo (float)$invoice['discount_value']; ?>" min="0" step="0.01"
                            onchange="calculateTotals()"
                            class="w-24 px-2 py-1 border border-gray-300 rounded text-right text-sm">
                    </div>
                </div>

                <div class="flex justify-between text-lg font-bold border-t pt-3">
                    <span class="text-gray-800">Total:</span>
                    <span class="text-blue-600" id="totalAmount"><?php echo formatCurrency($invoice['total_amount'], $currencySymbol); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Submit Buttons -->
    <div class="flex justify-end space-x-4">
        <a href="<?php echo BASE_URL; ?>/modules/sales/invoice_view.php?id=<?php echo $invoice['id']; ?>" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
            Cancel
        </a>
        <button type="submit" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
            <i class="fas fa-save mr-2"></i>Update Invoice
        </button>
    </div>
</form>

<!-- Product Data for JavaScript -->
<script>
const products = <?php echo json_encode($products); ?>;
const currencySymbol = '<?php echo $currencySymbol; ?>';
const baseUrl = '<?php echo BASE_URL; ?>';

let itemCount = <?php echo (int)$idx; ?>;

function addItemRow() {
    itemCount++;
    const tbody = document.getElementById('itemsBody');
    const noItemsMsg = document.getElementById('noItemsMessage');

    if (noItemsMsg) {
        noItemsMsg.style.display = 'none';
    }

    const row = document.createElement('tr');
    row.id = `itemRow_${itemCount}`;
    row.className = 'border-b';

    row.innerHTML = `
        <td class="px-4 py-2">
            <select name="product_id[]" onchange="updateProductDetails(${itemCount})" 
                class="w-full px-2 py-1 border border-gray-300 rounded product-select" required>
                <option value="">Select Product</option>
                ${products.map(p => `<option value="${p.id}" data-price="${p.selling_price}" data-tax="${p.tax_rate}" data-type="${p.type}">${p.name} (${p.sku})</option>`).join('')}
            </select>
            <input type="hidden" name="item_name[]" id="itemName_${itemCount}">
        </td>
        <td class="px-4 py-2">
            <select name="variant_id[]" id="variant_${itemCount}" onchange="updateVariantPrice(${itemCount})"
                class="w-full px-2 py-1 border border-gray-300 rounded" disabled>
                <option value="">No Variant</option>
            </select>
        </td>
        <td class="px-4 py-2">
            <input type="number" name="quantity[]" value="1" min="1" step="1" 
                onchange="calculateItemTotal(${itemCount})"
                class="w-full px-2 py-1 border border-gray-300 rounded text-center">
        </td>
        <td class="px-4 py-2">
            <input type="number" name="unit_price[]" id="price_${itemCount}" value="0" min="0" step="0.01"
                onchange="calculateItemTotal(${itemCount})"
                class="w-full px-2 py-1 border border-gray-300 rounded text-right">
        </td>
        <td class="px-4 py-2">
            <input type="number" name="tax_rate[]" id="tax_${itemCount}" value="0" min="0" step="0.01"
                onchange="calculateItemTotal(${itemCount})"
                class="w-full px-2 py-1 border border-gray-300 rounded text-right">
        </td>
        <td class="px-4 py-2 text-right">
            <span id="total_${itemCount}" class="font-medium">${currencySymbol}0.00</span>
        </td>
        <td class="px-4 py-2 text-center">
            <button type="button" onclick="removeItemRow(${itemCount})" 
                class="text-red-500 hover:text-red-700">
                <i class="fas fa-trash"></i>
            </button>
        </td>
    `;

    tbody.appendChild(row);
}

function updateProductDetails(rowId) {
    const select = document.querySelector(`#itemRow_${rowId} .product-select`);
    const option = select.options[select.selectedIndex];
    const productId = select.value;

    if (!productId) return;

    const price = parseFloat(option.dataset.price) || 0;
    const tax = parseFloat(option.dataset.tax) || 0;
    const productName = option.text.split(' (')[0];

    document.getElementById(`itemName_${rowId}`).value = productName;
    document.getElementById(`price_${rowId}`).value = price.toFixed(2);
    document.getElementById(`tax_${rowId}`).value = tax.toFixed(2);

    // Load variants if product has variants
    const product = products.find(p => p.id == productId);
    const variantSelect = document.getElementById(`variant_${rowId}`);

    if (product && product.has_variants == 1) {
        fetch(`${baseUrl}/ajax/get_variants.php?product_id=${productId}`)
            .then(response => response.json())
            .then(data => {
                variantSelect.innerHTML = '<option value="">Select Variant</option>';
                if (data.length > 0) {
                    data.forEach(variant => {
                        variantSelect.innerHTML += `<option value="${variant.id}" data-price="${variant.selling_price}">${variant.variant_value}</option>`;
                    });
                    variantSelect.disabled = false;
                } else {
                    variantSelect.innerHTML = '<option value="">No Variants Available</option>';
                    variantSelect.disabled = true;
                }
            })
            .catch(() => {
                variantSelect.innerHTML = '<option value="">Error loading variants</option>';
                variantSelect.disabled = true;
            });
    } else {
        variantSelect.innerHTML = '<option value="">No Variant</option>';
        variantSelect.disabled = true;
    }

    calculateItemTotal(rowId);
}

function updateVariantPrice(rowId) {
    const variantSelect = document.getElementById(`variant_${rowId}`);
    const option = variantSelect.options[variantSelect.selectedIndex];

    if (variantSelect.value && option && option.dataset.price) {
        const price = parseFloat(option.dataset.price) || 0;
        document.getElementById(`price_${rowId}`).value = price.toFixed(2);
        calculateItemTotal(rowId);
    }
}

function calculateItemTotal(rowId) {
    const quantity = parseFloat(document.querySelector(`#itemRow_${rowId} input[name="quantity[]"]`).value) || 0;
    const price = parseFloat(document.getElementById(`price_${rowId}`).value) || 0;
    const taxRate = parseFloat(document.getElementById(`tax_${rowId}`).value) || 0;

    const subtotal = quantity * price;
    const tax = subtotal * (taxRate / 100);
    const total = subtotal + tax;

    document.getElementById(`total_${rowId}`).textContent = currencySymbol + total.toFixed(2);

    calculateTotals();
}

function calculateTotals() {
    let subtotal = 0;
    let taxAmount = 0;

    document.querySelectorAll('#itemsBody tr').forEach(row => {
        const qty = parseFloat(row.querySelector('input[name="quantity[]"]').value) || 0;
        const price = parseFloat(row.querySelector('input[name="unit_price[]"]').value) || 0;
        const tax = parseFloat(row.querySelector('input[name="tax_rate[]"]').value) || 0;

        const itemSubtotal = qty * price;
        const itemTax = itemSubtotal * (tax / 100);

        subtotal += itemSubtotal;
        taxAmount += itemTax;
    });

    const discountType = document.getElementById('discountType').value;
    const discountValue = parseFloat(document.getElementById('discountValue').value) || 0;

    let discountAmount = discountType === 'percentage' ? (subtotal * discountValue / 100) : discountValue;

    const total = subtotal + taxAmount - discountAmount;

    document.getElementById('subtotal').textContent = currencySymbol + subtotal.toFixed(2);
    document.getElementById('taxAmount').textContent = currencySymbol + taxAmount.toFixed(2);
    document.getElementById('totalAmount').textContent = currencySymbol + Math.max(0, total).toFixed(2);
}

function removeItemRow(rowId) {
    const row = document.getElementById(`itemRow_${rowId}`);
    if (row) {
        row.remove();
    }

    if (document.querySelectorAll('#itemsBody tr').length === 0) {
        document.getElementById('noItemsMessage').style.display = 'block';
    }

    calculateTotals();
}

// Recalculate existing rows on load; add a blank row only if the invoice has no items
document.addEventListener('DOMContentLoaded', function() {
    const existingRows = document.querySelectorAll('#itemsBody tr');
    if (existingRows.length === 0) {
        addItemRow();
    } else {
        existingRows.forEach(row => {
            const rowId = row.id.replace('itemRow_', '');
            calculateItemTotal(rowId);
        });
    }
});

// Form validation
document.getElementById('invoiceForm').addEventListener('submit', function(e) {
    const items = document.querySelectorAll('#itemsBody tr');
    if (items.length === 0) {
        e.preventDefault();
        alert('Please add at least one item to the invoice.');
        return false;
    }
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>