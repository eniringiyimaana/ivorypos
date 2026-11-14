<?php
/**
 * IvoryPOS - Quick Purchase Order
 * Creates a PO with a pre-selected product
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$productId = isset($_GET['product']) ? (int)$_GET['product'] : 0;

if (!$productId) {
    setFlashMessage('error', 'Product ID is required.');
    redirect(BASE_URL . '/modules/purchases/purchase_orders.php');
}

// Get product details
$stmt = $db->prepare("SELECT * FROM products WHERE id = ? AND is_deleted = 0");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    setFlashMessage('error', 'Product not found.');
    redirect(BASE_URL . '/modules/purchases/purchase_orders.php');
}

// Get all active vendors
$stmt = $db->query("SELECT id, name, vendor_code FROM vendors WHERE is_active = 1 AND is_deleted = 0 ORDER BY name");
$vendors = $stmt->fetchAll();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $vendorId = (int)($_POST['vendor_id'] ?? 0);
        $quantity = (float)($_POST['quantity'] ?? 1);
        $unitPrice = (float)($_POST['unit_price'] ?? $product['cost_price']);
        $taxRate = (float)($_POST['tax_rate'] ?? $product['tax_rate']);
        $poDate = $_POST['po_date'] ?? date('Y-m-d');
        $expectedDate = $_POST['expected_date'] ?? null;
        $notes = cleanInput($_POST['notes'] ?? '');
        
        if ($vendorId <= 0) {
            $error = 'Please select a vendor.';
        } elseif ($quantity <= 0) {
            $error = 'Quantity must be greater than zero.';
        } elseif ($unitPrice <= 0) {
            $error = 'Unit price must be greater than zero.';
        } else {
            try {
                $db->beginTransaction();
                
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
                $subtotal = $quantity * $unitPrice;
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
                
                // Get product name
                $itemName = $product['name'];
                $description = $product['description'] ?? '';
                
                // Insert PO item
                $itemStmt = $db->prepare("
                    INSERT INTO purchase_order_items (
                        po_id, product_id, variant_id, item_name, description,
                        quantity, unit_price, tax_rate, tax_amount, total_amount
                    ) VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?)
                ");
                
                $itemStmt->execute([
                    $poId, $productId, $itemName, $description,
                    $quantity, $unitPrice, $taxRate, $taxAmount, $quantity * $unitPrice + $taxAmount
                ]);
                
                logActivity('Create', 'Purchase Order', "Created quick PO $poNumber for product {$product['name']}");
                
                $db->commit();
                
                setFlashMessage('success', "Purchase order $poNumber created successfully!");
                redirect(BASE_URL . '/modules/purchases/po_view.php?id=' . $poId);
                
            } catch (Exception $e) {
                $db->rollBack();
                $error = 'Error creating purchase order: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Quick PO - ' . $product['name'];
$activeMenu = 'purchases';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <div>
        <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
            <a href="<?php echo BASE_URL; ?>/modules/purchases/purchase_orders.php" class="hover:text-blue-500">Purchase Orders</a>
            <i class="fas fa-chevron-right text-xs"></i>
            <span>Quick PO</span>
        </div>
        <h1 class="text-2xl font-bold text-gray-800">Quick Purchase Order</h1>
        <p class="text-gray-500 text-sm">Ordering: <?php echo $product['name']; ?> (SKU: <?php echo $product['sku']; ?>)</p>
    </div>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/inventory/product_view.php?id=<?php echo $productId; ?>" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-arrow-left mr-2"></i>Back to Product
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/purchases/po_create.php" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-plus mr-2"></i>Full PO
        </a>
    </div>
</div>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <i class="fas fa-exclamation-circle mr-2"></i><?php echo $error; ?>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- PO Form -->
    <div class="lg:col-span-2">
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Purchase Order Details</h2>
            
            <form method="POST" action="" id="poForm">
                <?php echo csrfField(); ?>
                
                <div class="space-y-4">
                    <!-- Product Info Preview -->
                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-sm text-blue-700">Product</p>
                                <p class="font-bold text-blue-800"><?php echo $product['name']; ?></p>
                                <p class="text-sm text-blue-600">SKU: <?php echo $product['sku']; ?></p>
                            </div>
                            <div class="text-right">
                                <p class="text-sm text-blue-700">Current Stock</p>
                                <p class="text-2xl font-bold text-blue-800"><?php echo number_format($product['quantity']); ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Vendor *</label>
                        <select name="vendor_id" required
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <option value="">Select Vendor</option>
                            <?php foreach ($vendors as $vendor): ?>
                            <option value="<?php echo $vendor['id']; ?>">
                                <?php echo htmlspecialchars($vendor['name'] . ' (' . $vendor['vendor_code'] . ')'); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-gray-700 font-medium mb-2">PO Date *</label>
                            <input type="date" name="po_date" required value="<?php echo date('Y-m-d'); ?>"
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-gray-700 font-medium mb-2">Expected Date</label>
                            <input type="date" name="expected_date" 
                                value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>"
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-gray-700 font-medium mb-2">Quantity *</label>
                            <input type="number" name="quantity" required min="1" step="1" value="1"
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                                onchange="calculateTotals()" id="quantityInput">
                            <p class="text-xs text-gray-500 mt-1">Current stock: <?php echo number_format($product['quantity']); ?></p>
                        </div>
                        <div>
                            <label class="block text-gray-700 font-medium mb-2">Unit Price *</label>
                            <div class="relative">
                                <span class="absolute left-3 top-2 text-gray-500"><?php echo $currencySymbol; ?></span>
                                <input type="number" name="unit_price" required min="0.01" step="0.01" 
                                    value="<?php echo $product['cost_price'] ?: 0; ?>"
                                    class="w-full pl-8 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                                    onchange="calculateTotals()" id="unitPriceInput">
                            </div>
                            <p class="text-xs text-gray-500 mt-1">Current cost: <?php echo formatCurrency($product['cost_price'], $currencySymbol); ?></p>
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Tax Rate (%)</label>
                        <input type="number" name="tax_rate" step="0.01" min="0" 
                            value="<?php echo $product['tax_rate'] ?: 0; ?>"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            onchange="calculateTotals()" id="taxRateInput">
                    </div>
                    
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Notes</label>
                        <textarea name="notes" rows="2" 
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Optional notes for this purchase order"></textarea>
                    </div>
                </div>
                
                <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
                    <a href="<?php echo BASE_URL; ?>/modules/inventory/product_view.php?id=<?php echo $productId; ?>" 
                        class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
                        Cancel
                    </a>
                    <button type="submit" 
                        class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
                        <i class="fas fa-save mr-2"></i>Create PO
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Summary Sidebar -->
    <div class="space-y-6">
        <!-- Order Summary -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Order Summary</h3>
            
            <div class="space-y-3">
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Product</span>
                    <span class="font-medium text-gray-800 truncate max-w-[140px]"><?php echo $product['name']; ?></span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Quantity</span>
                    <span class="font-medium text-gray-800" id="summaryQty">1</span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Unit Price</span>
                    <span class="font-medium text-gray-800" id="summaryPrice"><?php echo formatCurrency($product['cost_price'] ?: 0, $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Subtotal</span>
                    <span class="font-medium text-gray-800" id="summarySubtotal"><?php echo formatCurrency(0, $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Tax</span>
                    <span class="font-medium text-gray-800" id="summaryTax"><?php echo formatCurrency(0, $currencySymbol); ?></span>
                </div>
                <div class="flex justify-between text-lg font-bold border-t pt-3">
                    <span class="text-gray-800">Total</span>
                    <span class="text-blue-600" id="summaryTotal"><?php echo formatCurrency(0, $currencySymbol); ?></span>
                </div>
            </div>
        </div>
        
        <!-- Quick Tips -->
        <div class="bg-yellow-50 border border-yellow-200 rounded-xl p-4">
            <h4 class="font-bold text-yellow-800 mb-2">
                <i class="fas fa-lightbulb mr-2"></i>Quick Tips
            </h4>
            <ul class="text-sm text-yellow-700 space-y-1">
                <li>• This creates a draft PO you can edit later</li>
                <li>• The PO will be sent to the selected vendor</li>
                <li>• Use "Full PO" for multiple products</li>
                <li>• Expected date helps track deliveries</li>
            </ul>
        </div>
        
        <!-- Recent Orders for this Product -->
        <?php
        $recentStmt = $db->prepare("
            SELECT po.*, v.name as vendor_name 
            FROM purchase_orders po
            JOIN purchase_order_items poi ON po.id = poi.po_id
            LEFT JOIN vendors v ON po.vendor_id = v.id
            WHERE poi.product_id = ? 
            ORDER BY po.created_at DESC 
            LIMIT 5
        ");
        $recentStmt->execute([$productId]);
        $recentOrders = $recentStmt->fetchAll();
        ?>
        
        <?php if (!empty($recentOrders)): ?>
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Recent Orders</h3>
            <div class="space-y-2">
                <?php foreach ($recentOrders as $order): ?>
                <div class="flex justify-between items-center text-sm p-2 bg-gray-50 rounded">
                    <div>
                        <a href="<?php echo BASE_URL; ?>/modules/purchases/po_view.php?id=<?php echo $order['id']; ?>" 
                            class="text-blue-500 hover:text-blue-700 font-medium">
                            <?php echo $order['po_number']; ?>
                        </a>
                        <p class="text-xs text-gray-500"><?php echo $order['vendor_name']; ?></p>
                    </div>
                    <div class="text-right">
                        <p class="font-medium"><?php echo formatCurrency($order['total_amount'], $currencySymbol); ?></p>
                        <span class="text-xs px-2 py-0.5 rounded-full 
                            <?php echo $order['status'] === 'received' ? 'bg-green-100 text-green-700' : 
                                ($order['status'] === 'draft' ? 'bg-gray-100 text-gray-700' : 
                                'bg-yellow-100 text-yellow-700'); ?>">
                            <?php echo ucfirst($order['status']); ?>
                        </span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
const currencySymbol = '<?php echo $currencySymbol; ?>';

function calculateTotals() {
    const qty = parseFloat(document.getElementById('quantityInput').value) || 0;
    const unitPrice = parseFloat(document.getElementById('unitPriceInput').value) || 0;
    const taxRate = parseFloat(document.getElementById('taxRateInput').value) || 0;
    
    const subtotal = qty * unitPrice;
    const tax = subtotal * (taxRate / 100);
    const total = subtotal + tax;
    
    document.getElementById('summaryQty').textContent = qty;
    document.getElementById('summaryPrice').textContent = currencySymbol + unitPrice.toFixed(2);
    document.getElementById('summarySubtotal').textContent = currencySymbol + subtotal.toFixed(2);
    document.getElementById('summaryTax').textContent = currencySymbol + tax.toFixed(2);
    document.getElementById('summaryTotal').textContent = currencySymbol + total.toFixed(2);
}

// Calculate on load
document.addEventListener('DOMContentLoaded', calculateTotals);
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>