<?php
/**
 * IvoryPOS - Create Credit Note
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Get invoice ID if creating from invoice
$invoiceId = isset($_GET['invoice_id']) ? (int)$_GET['invoice_id'] : 0;

// If no invoice selected, get list of invoices
if (!$invoiceId) {
    // Get all invoices with balance > 0 for customer selection
    $stmt = $db->query("SELECT i.id, i.invoice_number, i.total_amount, i.balance_due, 
                        i.invoice_date, c.name as customer_name
        FROM invoices i 
        LEFT JOIN customers c ON i.customer_id = c.id 
        WHERE i.is_deleted = 0 AND i.status NOT IN ('cancelled', 'draft')
        ORDER BY i.invoice_date DESC");
    $invoices = $stmt->fetchAll();
} else {
    // Get invoice details
    $stmt = $db->prepare("SELECT i.*, c.name as customer_name, c.email as customer_email 
        FROM invoices i 
        LEFT JOIN customers c ON i.customer_id = c.id 
        WHERE i.id = ? AND i.is_deleted = 0");
    $stmt->execute([$invoiceId]);
    $invoice = $stmt->fetch();
    
    if (!$invoice) {
        setFlashMessage('error', 'Invoice not found.');
        redirect(BASE_URL . '/modules/sales/credit_notes.php');
    }
    
    // Get invoice items
    $stmt = $db->prepare("SELECT ii.*, p.sku 
        FROM invoice_items ii 
        LEFT JOIN products p ON ii.product_id = p.id 
        WHERE ii.invoice_id = ?");
    $stmt->execute([$invoiceId]);
    $invoiceItems = $stmt->fetchAll();
}

// Get all customers for dropdown
$stmt = $db->query("SELECT id, name, email FROM customers WHERE is_deleted = 0 AND is_active = 1 ORDER BY 
    CASE WHEN name = 'Walk-in Customer' THEN 0 ELSE 1 END, name");
$customers = $stmt->fetchAll();

// Find Walk-in Customer ID
$walkInCustomerId = null;
foreach ($customers as $c) {
    if ($c['name'] === 'Walk-in Customer') {
        $walkInCustomerId = $c['id'];
        break;
    }
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        // Get customer_id
        $customerId = null;
        if (isset($_POST['customer_id']) && $_POST['customer_id'] !== '' && $_POST['customer_id'] !== '0') {
            $customerId = (int)$_POST['customer_id'];
        } else if ($walkInCustomerId) {
            $customerId = $walkInCustomerId;
        }
        
        if (!$customerId) {
            $error = 'Please select a customer.';
        } else {
            $creditDate = $_POST['credit_date'];
            $reason = cleanInput($_POST['reason'] ?? '');
            $notes = cleanInput($_POST['notes'] ?? '');
            $refInvoiceId = isset($_POST['invoice_id']) && $_POST['invoice_id'] ? (int)$_POST['invoice_id'] : null;
            
            // Get items
            $items = [];
            if (isset($_POST['item_id']) && is_array($_POST['item_id'])) {
                foreach ($_POST['item_id'] as $index => $itemId) {
                    if ($itemId && floatval($_POST['quantity'][$index]) > 0) {
                        $items[] = [
                            'invoice_item_id' => $itemId,
                            'product_id' => isset($_POST['product_id'][$index]) && $_POST['product_id'][$index] ? (int)$_POST['product_id'][$index] : null,
                            'variant_id' => isset($_POST['variant_id'][$index]) && $_POST['variant_id'][$index] ? (int)$_POST['variant_id'][$index] : null,
                            'item_name' => cleanInput($_POST['item_name'][$index]),
                            'quantity' => floatval($_POST['quantity'][$index]),
                            'unit_price' => floatval($_POST['unit_price'][$index]),
                            'tax_rate' => floatval($_POST['tax_rate'][$index] ?? 0)
                        ];
                    }
                }
            }
            
            if (empty($items)) {
                $error = 'Please add at least one item to the credit note.';
            } else {
                try {
                    $db->beginTransaction();
                    
                    // Calculate totals
                    $subtotal = 0;
                    $taxAmount = 0;
                    
                    foreach ($items as &$item) {
                        $itemTotal = $item['quantity'] * $item['unit_price'];
                        $itemTax = $itemTotal * ($item['tax_rate'] / 100);
                        $item['tax_amount'] = $itemTax;
                        $item['total_amount'] = $itemTotal + $itemTax;
                        $subtotal += $itemTotal;
                        $taxAmount += $itemTax;
                    }
                    
                    $totalAmount = $subtotal + $taxAmount;
                    
                    // Generate credit note number
                    $prefix = $company['credit_note_prefix'] ?? 'CN-';
                    $stmt = $db->query("SELECT MAX(CAST(SUBSTRING(credit_note_number, LENGTH('$prefix') + 1) AS UNSIGNED)) as max_num 
                        FROM credit_notes WHERE credit_note_number LIKE '$prefix%'");
                    $maxNum = $stmt->fetchColumn() ?: 1000;
                    $creditNoteNumber = $prefix . ($maxNum + 1);
                    
                    // Create credit note
                    $stmt = $db->prepare("INSERT INTO credit_notes 
                        (credit_note_number, invoice_id, customer_id, credit_date, subtotal, tax_amount, 
                        total_amount, reason, status, created_by) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?)");
                    
                    $stmt->execute([
                        $creditNoteNumber,
                        $refInvoiceId,
                        $customerId,
                        $creditDate,
                        $subtotal,
                        $taxAmount,
                        $totalAmount,
                        $reason,
                        $_SESSION['user_id']
                    ]);
                    
                    $creditNoteId = $db->lastInsertId();
                    
                    // Insert credit note items and restore stock
                    foreach ($items as $item) {
                        $stmt = $db->prepare("INSERT INTO credit_note_items 
                            (credit_note_id, invoice_item_id, product_id, variant_id, quantity, 
                            unit_price, tax_amount, total_amount) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                        
                        $stmt->execute([
                            $creditNoteId,
                            $item['invoice_item_id'],
                            $item['product_id'],
                            $item['variant_id'],
                            $item['quantity'],
                            $item['unit_price'],
                            $item['tax_amount'],
                            $item['total_amount']
                        ]);
                        
                        // Restore product stock if product exists and is not a service
                        if ($item['product_id']) {
                            $stmt = $db->prepare("SELECT type FROM products WHERE id = ?");
                            $stmt->execute([$item['product_id']]);
                            $productType = $stmt->fetchColumn();
                            
                            if ($productType !== 'service') {
                                if ($item['variant_id']) {
                                    $stmt = $db->prepare("UPDATE product_variants SET quantity = quantity + ? WHERE id = ?");
                                    $stmt->execute([$item['quantity'], $item['variant_id']]);
                                    
                                    // Update main product quantity
                                    $stmt = $db->prepare("UPDATE products SET quantity = (SELECT COALESCE(SUM(quantity), 0) FROM product_variants WHERE product_id = ?) WHERE id = ?");
                                    $stmt->execute([$item['product_id'], $item['product_id']]);
                                } else {
                                    $stmt = $db->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                                    $stmt->execute([$item['quantity'], $item['product_id']]);
                                }
                                
                                // Record stock movement
                                $stmt = $db->prepare("INSERT INTO stock_movements 
                                    (product_id, variant_id, movement_type, reference_type, reference_id, quantity, unit_cost, notes, created_by) 
                                    VALUES (?, ?, 'return_in', 'credit_note', ?, ?, ?, 'Credit Note - Return', ?)");
                                
                                $stmt->execute([
                                    $item['product_id'],
                                    $item['variant_id'],
                                    $creditNoteId,
                                    $item['quantity'],
                                    $item['unit_price'],
                                    $_SESSION['user_id']
                                ]);
                            }
                        }
                    }
                    
                    $db->commit();
                    
                    logActivity('Create', 'Credit Note', "Created credit note $creditNoteNumber");
                    
                    setFlashMessage('success', "Credit note $creditNoteNumber created successfully!");
                    redirect(BASE_URL . '/modules/sales/credit_note_view.php?id=' . $creditNoteId);
                    
                } catch (Exception $e) {
                    $db->rollBack();
                    $error = 'Error creating credit note: ' . $e->getMessage();
                }
            }
        }
    }
}

$pageTitle = 'Create Credit Note';
$activeMenu = 'sales';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Create Credit Note</h1>
    <a href="<?php echo BASE_URL; ?>/modules/sales/credit_notes.php" 
        class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-arrow-left mr-2"></i>Back to Credit Notes
    </a>
</div>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <i class="fas fa-exclamation-circle mr-2"></i><?php echo $error; ?>
</div>
<?php endif; ?>

<?php if (!$invoiceId): ?>
<!-- Invoice Selection -->
<div class="bg-white rounded-xl shadow-md p-6 mb-6">
    <h3 class="text-lg font-bold text-gray-800 mb-4">Select Invoice</h3>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <label class="block text-gray-700 font-medium mb-2">Select Invoice *</label>
            <select id="invoiceSelect" onchange="loadInvoiceItems(this.value)" 
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                <option value="">-- Select an Invoice --</option>
                <?php foreach ($invoices as $inv): ?>
                <option value="<?php echo $inv['id']; ?>">
                    <?php echo $inv['invoice_number']; ?> - 
                    <?php echo htmlspecialchars($inv['customer_name'] ?? 'Walk-in Customer'); ?> - 
                    <?php echo formatCurrency($inv['balance_due'], $currencySymbol); ?> 
                    (<?php echo formatDate($inv['invoice_date']); ?>)
                </option>
                <?php endforeach; ?>
            </select>
            <p class="text-xs text-gray-500 mt-1">Select an invoice to credit items from</p>
        </div>
        <div id="invoiceSummary" class="hidden bg-gray-50 p-4 rounded-lg">
            <p class="text-sm font-medium text-gray-700">Selected Invoice</p>
            <div id="invoiceDetails"></div>
        </div>
    </div>
</div>
<?php endif; ?>

<form method="POST" action="" id="creditNoteForm" class="space-y-6">
    <?php echo csrfField(); ?>
    
    <?php if ($invoiceId): ?>
    <input type="hidden" name="invoice_id" id="selectedInvoiceId" value="<?php echo $invoiceId; ?>">
    <?php else: ?>
    <input type="hidden" name="invoice_id" id="selectedInvoiceId" value="">
    <?php endif; ?>
    
    <!-- Credit Note Header -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <!-- Customer -->
            <div>
                <label class="block text-gray-700 font-medium mb-2">Customer *</label>
                <?php if ($invoiceId): ?>
                    <div class="px-4 py-2 bg-gray-100 rounded-lg">
                        <span class="font-medium"><?php echo htmlspecialchars($invoice['customer_name'] ?? 'Walk-in Customer'); ?></span>
                        <span class="text-gray-500 ml-2">(Invoice: <?php echo $invoice['invoice_number']; ?>)</span>
                    </div>
                    <input type="hidden" name="customer_id" value="<?php echo $invoice['customer_id'] ?? $walkInCustomerId; ?>">
                <?php else: ?>
                    <select name="customer_id" id="customerSelect" required
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        <option value="">Select Customer</option>
                        <?php foreach ($customers as $customer): ?>
                        <option value="<?php echo $customer['id']; ?>" <?php echo ($walkInCustomerId == $customer['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($customer['name']); ?>
                            <?php if ($customer['email']): ?> (<?php echo htmlspecialchars($customer['email']); ?>)<?php endif; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Credit Date *</label>
                <input type="date" name="credit_date" required 
                    value="<?php echo date('Y-m-d'); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Reason</label>
                <select name="reason" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Reason</option>
                    <option value="Return">Product Return</option>
                    <option value="Damage">Damaged Goods</option>
                    <option value="Error">Billing Error</option>
                    <option value="Discount">Goodwill Discount</option>
                    <option value="Other">Other</option>
                </select>
            </div>
        </div>
    </div>
    
    <!-- Items Section -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h3 class="text-lg font-bold text-gray-800 mb-4">Items to Credit</h3>
        
        <div id="itemsContainer">
        <?php if ($invoiceId && !empty($invoiceItems)): ?>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Original Qty</th>
                        <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase w-32">Return Qty</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Unit Price</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Tax %</th>
                        <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($invoiceItems as $index => $item): ?>
                    <tr class="border-b">
                        <td class="px-4 py-3">
                            <input type="hidden" name="item_id[<?php echo $index; ?>]" value="<?php echo $item['id']; ?>">
                            <input type="hidden" name="product_id[<?php echo $index; ?>]" value="<?php echo $item['product_id']; ?>">
                            <input type="hidden" name="variant_id[<?php echo $index; ?>]" value="<?php echo $item['variant_id']; ?>">
                            <input type="hidden" name="item_name[<?php echo $index; ?>]" value="<?php echo $item['item_name']; ?>">
                            <div class="font-medium"><?php echo htmlspecialchars($item['item_name']); ?></div>
                            <?php if ($item['sku']): ?>
                            <div class="text-sm text-gray-500">SKU: <?php echo htmlspecialchars($item['sku']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-center"><?php echo $item['quantity']; ?></td>
                        <td class="px-4 py-3">
                            <input type="number" name="quantity[<?php echo $index; ?>]" 
                                value="0" min="0" max="<?php echo $item['quantity']; ?>" step="1"
                                onchange="calculateItemTotal(<?php echo $index; ?>)"
                                class="w-full px-2 py-1 border border-gray-300 rounded text-center"
                                id="qty_<?php echo $index; ?>">
                        </td>
                        <td class="px-4 py-3 text-right">
                            <input type="hidden" name="unit_price[<?php echo $index; ?>]" value="<?php echo $item['unit_price']; ?>" id="price_<?php echo $index; ?>">
                            <?php echo formatCurrency($item['unit_price'], $currencySymbol); ?>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <input type="hidden" name="tax_rate[<?php echo $index; ?>]" value="<?php echo $item['tax_rate']; ?>" id="tax_<?php echo $index; ?>">
                            <?php echo $item['tax_rate']; ?>%
                        </td>
                        <td class="px-4 py-3 text-right font-medium" id="total_<?php echo $index; ?>">
                            <?php echo formatCurrency(0, $currencySymbol); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div id="noItemsMessage" class="text-center py-8 text-gray-500">
            <i class="fas fa-file-invoice text-4xl mb-4 text-gray-300"></i>
            <p>No items loaded yet.</p>
            <p class="text-sm mt-2">Select an invoice from the dropdown above to load its items.</p>
        </div>
        <?php endif; ?>
        </div>
    </div>
    
    <!-- Notes -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <label class="block text-gray-700 font-medium mb-2">Additional Notes</label>
        <textarea name="notes" rows="3" 
            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
            placeholder="Enter any additional notes..."></textarea>
    </div>
    
    <!-- Totals -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <div class="flex justify-end">
            <div class="w-full md:w-1/3 space-y-3">
                <div class="flex justify-between text-gray-600">
                    <span>Subtotal:</span>
                    <span id="subtotal"><?php echo formatCurrency(0, $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-gray-600">
                    <span>Tax:</span>
                    <span id="taxAmount"><?php echo formatCurrency(0, $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-xl font-bold border-t pt-3">
                    <span>Total Credit:</span>
                    <span id="totalAmount" class="text-blue-600"><?php echo formatCurrency(0, $currencySymbol); ?></span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Submit -->
    <div class="flex justify-end space-x-4">
        <a href="<?php echo BASE_URL; ?>/modules/sales/credit_notes.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
            Cancel
        </a>
        <button type="submit" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
            <i class="fas fa-save mr-2"></i>Create Credit Note
        </button>
    </div>
</form>

<script>
const currencySymbol = '<?php echo $currencySymbol; ?>';
const baseUrl = '<?php echo BASE_URL; ?>';

function loadInvoiceItems(invoiceId) {
    if (!invoiceId) {
        document.getElementById('itemsContainer').innerHTML = `
            <div id="noItemsMessage" class="text-center py-8 text-gray-500">
                <i class="fas fa-file-invoice text-4xl mb-4 text-gray-300"></i>
                <p>No items loaded yet.</p>
                <p class="text-sm mt-2">Select an invoice from the dropdown above to load its items.</p>
            </div>
        `;
        document.getElementById('selectedInvoiceId').value = '';
        document.getElementById('invoiceSummary').classList.add('hidden');
        calculateTotals();
        return;
    }
    
    // Set the hidden invoice ID
    document.getElementById('selectedInvoiceId').value = invoiceId;
    
    // Show loading
    document.getElementById('itemsContainer').innerHTML = `
        <div class="text-center py-8 text-gray-500">
            <i class="fas fa-spinner fa-spin text-2xl mb-4"></i>
            <p>Loading invoice items...</p>
        </div>
    `;
    
    // Fetch invoice items via AJAX
    fetch(`${baseUrl}/ajax/get_invoice_items.php?invoice_id=${invoiceId}`)
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                document.getElementById('itemsContainer').innerHTML = `
                    <div class="text-center py-8 text-red-500">
                        <i class="fas fa-exclamation-circle text-4xl mb-4"></i>
                        <p>${data.error}</p>
                    </div>
                `;
                return;
            }
            
            if (data.items && data.items.length > 0) {
                // Update customer dropdown
                if (data.customer_id) {
                    document.querySelector('select[name="customer_id"]').value = data.customer_id;
                }
                
                // Build items table
                let html = `<div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Item</th>
                                <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Original Qty</th>
                                <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase w-32">Return Qty</th>
                                <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Unit Price</th>
                                <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Tax %</th>
                                <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                            </tr>
                        </thead>
                        <tbody>`;
                
                data.items.forEach((item, index) => {
                    html += `
                        <tr class="border-b">
                            <td class="px-4 py-3">
                                <input type="hidden" name="item_id[${index}]" value="${item.id}">
                                <input type="hidden" name="product_id[${index}]" value="${item.product_id || ''}">
                                <input type="hidden" name="variant_id[${index}]" value="${item.variant_id || ''}">
                                <input type="hidden" name="item_name[${index}]" value="${item.item_name}">
                                <div class="font-medium">${item.item_name}</div>
                                ${item.sku ? `<div class="text-sm text-gray-500">SKU: ${item.sku}</div>` : ''}
                            </td>
                            <td class="px-4 py-3 text-center">${item.quantity}</td>
                            <td class="px-4 py-3">
                                <input type="number" name="quantity[${index}]" 
                                    value="0" min="0" max="${item.quantity}" step="1"
                                    onchange="calculateItemTotal(${index})"
                                    class="w-full px-2 py-1 border border-gray-300 rounded text-center"
                                    id="qty_${index}">
                            </td>
                            <td class="px-4 py-3 text-right">
                                <input type="hidden" name="unit_price[${index}]" value="${item.unit_price}" id="price_${index}">
                                ${currencySymbol}${parseFloat(item.unit_price).toFixed(2)}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <input type="hidden" name="tax_rate[${index}]" value="${item.tax_rate}" id="tax_${index}">
                                ${item.tax_rate}%
                            </td>
                            <td class="px-4 py-3 text-right font-medium" id="total_${index}">
                                ${currencySymbol}0.00
                            </td>
                        </tr>
                    `;
                });
                
                html += `</tbody></table></div>`;
                document.getElementById('itemsContainer').innerHTML = html;
                
                // Update invoice summary
                document.getElementById('invoiceSummary').classList.remove('hidden');
                document.getElementById('invoiceDetails').innerHTML = `
                    <p><strong>Invoice:</strong> ${data.invoice_number}</p>
                    <p><strong>Customer:</strong> ${data.customer_name || 'Walk-in Customer'}</p>
                    <p><strong>Total:</strong> ${currencySymbol}${parseFloat(data.total_amount).toFixed(2)}</p>
                    <p><strong>Balance:</strong> ${currencySymbol}${parseFloat(data.balance_due).toFixed(2)}</p>
                `;
                
                // Auto-calculate totals
                if (data.items.length > 0) {
                    data.items.forEach((item, index) => {
                        calculateItemTotal(index);
                    });
                }
            } else {
                document.getElementById('itemsContainer').innerHTML = `
                    <div class="text-center py-8 text-gray-500">
                        <i class="fas fa-box-open text-4xl mb-4 text-gray-300"></i>
                        <p>No items found in this invoice.</p>
                    </div>
                `;
            }
        })
        .catch(error => {
            document.getElementById('itemsContainer').innerHTML = `
                <div class="text-center py-8 text-red-500">
                    <i class="fas fa-exclamation-circle text-4xl mb-4"></i>
                    <p>Error loading invoice items.</p>
                </div>
            `;
            console.error('Error:', error);
        });
}

function calculateItemTotal(index) {
    const qtyInput = document.getElementById('qty_' + index);
    if (!qtyInput) return;
    
    const qty = parseFloat(qtyInput.value) || 0;
    const price = parseFloat(document.getElementById('price_' + index).value) || 0;
    const taxRate = parseFloat(document.getElementById('tax_' + index).value) || 0;
    
    const subtotal = qty * price;
    const tax = subtotal * (taxRate / 100);
    const total = subtotal + tax;
    
    document.getElementById('total_' + index).textContent = currencySymbol + total.toFixed(2);
    
    calculateTotals();
}

function calculateTotals() {
    let subtotal = 0;
    let taxAmount = 0;
    
    document.querySelectorAll('input[name^="quantity["]').forEach((input, index) => {
        const qty = parseFloat(input.value) || 0;
        const price = parseFloat(document.getElementById('price_' + index).value) || 0;
        const taxRate = parseFloat(document.getElementById('tax_' + index).value) || 0;
        
        const itemSubtotal = qty * price;
        const itemTax = itemSubtotal * (taxRate / 100);
        
        subtotal += itemSubtotal;
        taxAmount += itemTax;
    });
    
    const total = subtotal + taxAmount;
    
    document.getElementById('subtotal').textContent = currencySymbol + subtotal.toFixed(2);
    document.getElementById('taxAmount').textContent = currencySymbol + taxAmount.toFixed(2);
    document.getElementById('totalAmount').textContent = currencySymbol + total.toFixed(2);
}

// Form validation
document.getElementById('creditNoteForm').addEventListener('submit', function(e) {
    const items = document.querySelectorAll('input[name^="quantity["]');
    let hasItems = false;
    
    items.forEach(input => {
        if (parseFloat(input.value) > 0) {
            hasItems = true;
        }
    });
    
    if (!hasItems) {
        e.preventDefault();
        alert('Please add at least one item with quantity greater than 0.');
        return false;
    }
});

// If no invoice ID on load, show empty state
<?php if (!$invoiceId): ?>
document.addEventListener('DOMContentLoaded', function() {
    // Auto-load first invoice if available
    const select = document.getElementById('invoiceSelect');
    if (select && select.options.length > 1) {
        // Optionally auto-select the first invoice
        // select.value = select.options[1].value;
        // loadInvoiceItems(select.value);
    }
});
<?php endif; ?>
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>