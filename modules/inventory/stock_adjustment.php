<?php
/**
 * IvoryPOS - Stock Adjustment for Single Product
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$productId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$productId) {
    setFlashMessage('error', 'Product ID is required.');
    redirect(BASE_URL . '/modules/inventory/products.php');
}

// Get product details
$stmt = $db->prepare("SELECT * FROM products WHERE id = ? AND is_deleted = 0");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    setFlashMessage('error', 'Product not found.');
    redirect(BASE_URL . '/modules/inventory/products.php');
}

// Get recent stock movements for this product
$stmt = $db->prepare("SELECT sm.*, u.username as created_by_name
    FROM stock_movements sm
    LEFT JOIN users u ON sm.created_by = u.id
    WHERE sm.product_id = ?
    ORDER BY sm.created_at DESC
    LIMIT 20");
$stmt->execute([$productId]);
$movements = $stmt->fetchAll();

$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $quantity = intval($_POST['quantity']);
        $reason = cleanInput($_POST['reason'] ?? '');
        $notes = cleanInput($_POST['notes'] ?? '');
        $unitCost = floatval($_POST['unit_cost'] ?? $product['cost_price']);

        if ($quantity === 0) {
            $error = 'Quantity cannot be zero. Use positive to add stock, negative to remove.';
        } else {
            try {
                $db->beginTransaction();

                // Insert stock movement
                $stmt = $db->prepare("INSERT INTO stock_movements 
                    (product_id, movement_type, reference_type, reference_id, quantity, unit_cost, notes, created_by) 
                    VALUES (?, 'adjustment', 'adjustment', ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $productId,
                    $productId,
                    $quantity,
                    $unitCost,
                    $notes ?: 'Stock adjustment: ' . $reason,
                    $_SESSION['user_id']
                ]);

                // Update product quantity
                $newQuantity = $product['quantity'] + $quantity;
                $stmt = $db->prepare("UPDATE products SET quantity = ? WHERE id = ?");
                $stmt->execute([$newQuantity, $productId]);

                // Log activity
                $action = $quantity > 0 ? 'Increase' : 'Decrease';
                logActivity($action, 'Stock', "Stock $action for product {$product['name']} by " . abs($quantity));

                $db->commit();

                setFlashMessage('success', 'Stock adjusted successfully! New quantity: ' . $newQuantity);
                redirect(BASE_URL . '/modules/inventory/stock_adjustment.php?id=' . $productId);

            } catch (Exception $e) {
                $db->rollBack();
                $error = 'Error adjusting stock: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Stock Adjustment - ' . $product['name'];
$activeMenu = 'inventory';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <div>
        <div class="flex items-center gap-2 text-sm text-gray-500 mb-2">
            <a href="<?php echo BASE_URL; ?>/modules/inventory/products.php" class="hover:text-blue-500">Products</a>
            <i class="fas fa-chevron-right text-xs"></i>
            <a href="<?php echo BASE_URL; ?>/modules/inventory/product_view.php?id=<?php echo $productId; ?>" class="hover:text-blue-500"><?php echo $product['name']; ?></a>
            <i class="fas fa-chevron-right text-xs"></i>
            <span>Stock Adjustment</span>
        </div>
        <h1 class="text-2xl font-bold text-gray-800">Stock Adjustment</h1>
        <p class="text-gray-500 text-sm"><?php echo $product['name']; ?> (SKU: <?php echo $product['sku']; ?>)</p>
    </div>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/inventory/product_view.php?id=<?php echo $productId; ?>" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-eye mr-2"></i>View Product
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/inventory/stock_movements.php?product=<?php echo $productId; ?>" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-history mr-2"></i>Full History
        </a>
    </div>
</div>

<?php showFlashMessage(); ?>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <i class="fas fa-exclamation-circle mr-2"></i><?php echo $error; ?>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Adjustment Form -->
    <div class="lg:col-span-2">
        <div class="bg-white rounded-xl shadow-md p-6">
            <h2 class="text-lg font-semibold text-gray-800 mb-4">Adjust Stock</h2>
            
            <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-blue-700">Current Stock</p>
                        <p class="text-3xl font-bold text-blue-800"><?php echo number_format($product['quantity']); ?></p>
                    </div>
                    <div class="text-right">
                        <p class="text-sm text-blue-700">Min Stock Level</p>
                        <p class="text-lg font-bold text-blue-800"><?php echo number_format($product['min_stock_level']); ?></p>
                    </div>
                </div>
                <?php if ($product['quantity'] <= $product['min_stock_level']): ?>
                <div class="mt-3 bg-yellow-100 border border-yellow-300 text-yellow-700 px-3 py-2 rounded text-sm">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    Low stock alert! Current quantity is at or below minimum level.
                </div>
                <?php endif; ?>
            </div>

            <form method="POST" action="" id="adjustmentForm">
                <?php echo csrfField(); ?>
                
                <div class="space-y-4">
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">
                            Adjustment Quantity *
                            <span class="text-sm text-gray-500 font-normal">
                                (Positive = Add, Negative = Remove)
                            </span>
                        </label>
                        <div class="flex items-center space-x-3">
                            <button type="button" onclick="adjustQuantity(-1)" 
                                class="bg-red-100 hover:bg-red-200 text-red-700 px-3 py-2 rounded-lg text-lg font-bold w-10">
                                -
                            </button>
                            <input type="number" name="quantity" id="quantityInput" required 
                                value="1" step="1" 
                                class="flex-1 px-4 py-3 border border-gray-300 rounded-lg text-center text-xl font-bold focus:ring-2 focus:ring-blue-500">
                            <button type="button" onclick="adjustQuantity(1)" 
                                class="bg-green-100 hover:bg-green-200 text-green-700 px-3 py-2 rounded-lg text-lg font-bold w-10">
                                +
                            </button>
                        </div>
                        <p class="text-sm text-gray-500 mt-1">
                            <i class="fas fa-info-circle mr-1"></i>
                            Enter a positive number to add stock, or negative to remove stock.
                        </p>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-gray-700 font-medium mb-2">Unit Cost</label>
                            <input type="number" name="unit_cost" step="0.01" min="0" 
                                value="<?php echo $product['cost_price']; ?>"
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-gray-700 font-medium mb-2">Reason</label>
                            <select name="reason" 
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                                <option value="">Select Reason</option>
                                <option value="Restock">Restock</option>
                                <option value="Return">Customer Return</option>
                                <option value="Damaged">Damaged Goods</option>
                                <option value="Inventory Count">Inventory Count</option>
                                <option value="Expired">Expired</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Notes</label>
                        <textarea name="notes" rows="3" 
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Enter any additional notes..."></textarea>
                    </div>
                </div>

                <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
                    <a href="<?php echo BASE_URL; ?>/modules/inventory/product_view.php?id=<?php echo $productId; ?>" 
                        class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
                        Cancel
                    </a>
                    <button type="submit" 
                        class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
                        <i class="fas fa-save mr-2"></i>Apply Adjustment
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Recent Movements -->
    <div class="space-y-6">
        <!-- Quick Stats -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Quick Stats</h3>
            
            <div class="space-y-3">
                <?php
                $totalIn = 0;
                $totalOut = 0;
                foreach ($movements as $m) {
                    if ($m['quantity'] > 0) {
                        $totalIn += $m['quantity'];
                    } else {
                        $totalOut += abs($m['quantity']);
                    }
                }
                ?>
                <div class="flex justify-between">
                    <span class="text-gray-500">Total Stock In</span>
                    <span class="font-bold text-green-600">+<?php echo number_format($totalIn); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Total Stock Out</span>
                    <span class="font-bold text-red-600">-<?php echo number_format($totalOut); ?></span>
                </div>
                <div class="flex justify-between border-t pt-3">
                    <span class="text-gray-500">Net Change</span>
                    <span class="font-bold <?php echo ($totalIn - $totalOut) >= 0 ? 'text-green-600' : 'text-red-600'; ?>">
                        <?php echo ($totalIn - $totalOut) >= 0 ? '+' : ''; ?><?php echo number_format($totalIn - $totalOut); ?>
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Total Movements</span>
                    <span class="font-bold"><?php echo count($movements); ?></span>
                </div>
            </div>
        </div>

        <!-- Recent Movements List -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <div class="flex justify-between items-center border-b pb-2 mb-4">
                <h3 class="text-lg font-bold text-gray-800">Recent Movements</h3>
                <a href="<?php echo BASE_URL; ?>/modules/inventory/stock_movements.php?product=<?php echo $productId; ?>" 
                    class="text-sm text-blue-500 hover:text-blue-700">
                    View All
                </a>
            </div>
            
            <?php if (!empty($movements)): ?>
            <div class="space-y-3 max-h-80 overflow-y-auto">
                <?php foreach ($movements as $movement): 
                    $qtyClass = $movement['quantity'] > 0 ? 'text-green-600' : 'text-red-600';
                    $qtyPrefix = $movement['quantity'] > 0 ? '+' : '';
                ?>
                <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition">
                    <div>
                        <p class="text-sm font-medium text-gray-800">
                            <?php echo date('M d, Y', strtotime($movement['created_at'])); ?>
                            <span class="text-gray-400 text-xs"><?php echo date('h:i A', strtotime($movement['created_at'])); ?></span>
                        </p>
                        <p class="text-xs text-gray-500"><?php echo $movement['notes'] ?: 'No notes'; ?></p>
                    </div>
                    <div class="text-right">
                        <p class="font-bold <?php echo $qtyClass; ?>">
                            <?php echo $qtyPrefix . number_format($movement['quantity']); ?>
                        </p>
                        <p class="text-xs text-gray-500">by <?php echo $movement['created_by_name'] ?: 'System'; ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <p class="text-gray-500 text-center py-4">No movements recorded yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Quick Adjustment Buttons -->
<div class="mt-6 bg-white rounded-xl shadow-md p-4">
    <p class="text-sm text-gray-500 mb-2">Quick Adjustments:</p>
    <div class="flex flex-wrap gap-2">
        <button onclick="setQuantity(1)" class="bg-green-100 hover:bg-green-200 text-green-700 px-4 py-2 rounded-lg text-sm font-medium">
            +1
        </button>
        <button onclick="setQuantity(5)" class="bg-green-100 hover:bg-green-200 text-green-700 px-4 py-2 rounded-lg text-sm font-medium">
            +5
        </button>
        <button onclick="setQuantity(10)" class="bg-green-100 hover:bg-green-200 text-green-700 px-4 py-2 rounded-lg text-sm font-medium">
            +10
        </button>
        <button onclick="setQuantity(25)" class="bg-green-100 hover:bg-green-200 text-green-700 px-4 py-2 rounded-lg text-sm font-medium">
            +25
        </button>
        <button onclick="setQuantity(50)" class="bg-green-100 hover:bg-green-200 text-green-700 px-4 py-2 rounded-lg text-sm font-medium">
            +50
        </button>
        <span class="text-gray-300 mx-2">|</span>
        <button onclick="setQuantity(-1)" class="bg-red-100 hover:bg-red-200 text-red-700 px-4 py-2 rounded-lg text-sm font-medium">
            -1
        </button>
        <button onclick="setQuantity(-5)" class="bg-red-100 hover:bg-red-200 text-red-700 px-4 py-2 rounded-lg text-sm font-medium">
            -5
        </button>
        <button onclick="setQuantity(-10)" class="bg-red-100 hover:bg-red-200 text-red-700 px-4 py-2 rounded-lg text-sm font-medium">
            -10
        </button>
        <button onclick="setQuantity(-25)" class="bg-red-100 hover:bg-red-200 text-red-700 px-4 py-2 rounded-lg text-sm font-medium">
            -25
        </button>
    </div>
</div>

<script>
function adjustQuantity(amount) {
    const input = document.getElementById('quantityInput');
    const currentValue = parseInt(input.value) || 0;
    const newValue = currentValue + amount;
    if (newValue >= -10000 && newValue <= 10000) {
        input.value = newValue;
    }
}

function setQuantity(value) {
    document.getElementById('quantityInput').value = value;
}

// Form validation
document.getElementById('adjustmentForm').addEventListener('submit', function(e) {
    const quantity = parseInt(document.getElementById('quantityInput').value);
    if (quantity === 0) {
        e.preventDefault();
        alert('Quantity cannot be zero. Please enter a positive or negative number.');
        return false;
    }
    
    const reason = document.querySelector('select[name="reason"]').value;
    if (!reason) {
        if (!confirm('No reason selected. Continue without a reason?')) {
            e.preventDefault();
            return false;
        }
    }
    
    const confirmMsg = quantity > 0 
        ? `Add ${quantity} units to stock?` 
        : `Remove ${Math.abs(quantity)} units from stock?`;
    return confirm(confirmMsg);
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>