<?php
/**
 * IvoryPOS - Stock Adjustments
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// Handle delete action (soft delete)
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    
    try {
        // Get movement details before deleting for logging
        $stmt = $db->prepare("SELECT * FROM stock_movements WHERE id = ?");
        $stmt->execute([$id]);
        $movement = $stmt->fetch();
        
        if ($movement) {
            $stmt = $db->prepare("UPDATE stock_movements SET is_deleted = 1 WHERE id = ?");
            $stmt->execute([$id]);
            
            // Reverse the stock change
            $reverseQty = $movement['quantity'] * -1;
            $stmt = $db->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
            $stmt->execute([$reverseQty, $movement['product_id']]);
            
            logActivity('Delete', 'Stock Movement', "Deleted stock movement ID: $id");
            setFlashMessage('success', 'Stock adjustment deleted successfully.');
        }
    } catch (Exception $e) {
        setFlashMessage('error', 'Error deleting adjustment: ' . $e->getMessage());
    }
    
    redirect(BASE_URL . '/modules/inventory/stock_adjustments.php');
}

// Handle add adjustment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_adjustment'])) {
    if (validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $productId = (int)$_POST['product_id'];
        $quantity = (int)$_POST['quantity'];
        $unitCost = floatval($_POST['unit_cost'] ?? 0);
        $notes = cleanInput($_POST['notes'] ?? '');
        
        if (!$productId || $quantity === 0) {
            setFlashMessage('error', 'Product and quantity are required. Quantity cannot be zero.');
        } else {
            try {
                $db->beginTransaction();
                
                // Get current product quantity
                $stmt = $db->prepare("SELECT quantity FROM products WHERE id = ?");
                $stmt->execute([$productId]);
                $currentQty = $stmt->fetchColumn();
                
                // Insert stock movement
                $stmt = $db->prepare("INSERT INTO stock_movements 
                    (product_id, movement_type, reference_type, reference_id, quantity, unit_cost, notes, created_by) 
                    VALUES (?, 'adjustment', 'adjustment', ?, ?, ?, ?, ?)");
                $stmt->execute([$productId, $productId, $quantity, $unitCost, $notes, $_SESSION['user_id']]);
                
                // Update product quantity
                $stmt = $db->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
                $stmt->execute([$quantity, $productId]);
                
                // Log activity
                $action = $quantity > 0 ? 'Increase' : 'Decrease';
                logActivity($action, 'Stock', "Stock $action for product ID: $productId by " . abs($quantity));
                
                $db->commit();
                setFlashMessage('success', 'Stock adjustment recorded successfully!');
                
            } catch (Exception $e) {
                $db->rollBack();
                setFlashMessage('error', 'Error recording adjustment: ' . $e->getMessage());
            }
        }
        
        redirect(BASE_URL . '/modules/inventory/stock_adjustments.php');
    }
}

// Pagination and filters
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$search = $_GET['search'] ?? '';
$productFilter = $_GET['product'] ?? '';
$typeFilter = $_GET['type'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

// Build query
$where = ["sm.is_deleted = 0"];
$params = [];

if ($search) {
    $where[] = "(p.name LIKE ? OR p.sku LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($productFilter) {
    $where[] = "sm.product_id = ?";
    $params[] = $productFilter;
}

if ($typeFilter) {
    $where[] = "sm.movement_type = ?";
    $params[] = $typeFilter;
}

if ($dateFrom) {
    $where[] = "DATE(sm.created_at) >= ?";
    $params[] = $dateFrom;
}

if ($dateTo) {
    $where[] = "DATE(sm.created_at) <= ?";
    $params[] = $dateTo;
}

$whereClause = implode(' AND ', $where);

// Get total count
$countStmt = $db->prepare("SELECT COUNT(*) FROM stock_movements sm 
    JOIN products p ON sm.product_id = p.id 
    WHERE $whereClause");
$countStmt->execute($params);
$totalItems = $countStmt->fetchColumn();

$pagination = getPagination($totalItems, $page);

// Get stock movements
$sql = "SELECT sm.*, p.name as product_name, p.sku, p.unit, u.username as created_by_name
    FROM stock_movements sm
    JOIN products p ON sm.product_id = p.id
    LEFT JOIN users u ON sm.created_by = u.id
    WHERE $whereClause
    ORDER BY sm.created_at DESC
    LIMIT {$pagination['offset']}, {$pagination['items_per_page']}";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$movements = $stmt->fetchAll();

// Get products for filter and dropdown
$stmt = $db->query("SELECT id, name, sku FROM products WHERE is_deleted = 0 ORDER BY name");
$products = $stmt->fetchAll();

// Get summary statistics
$statsSql = "SELECT 
    SUM(CASE WHEN sm.quantity > 0 THEN sm.quantity ELSE 0 END) as total_in,
    SUM(CASE WHEN sm.quantity < 0 THEN sm.quantity ELSE 0 END) as total_out,
    COUNT(*) as total_adjustments
    FROM stock_movements sm
    JOIN products p ON sm.product_id = p.id
    WHERE $whereClause";
$statsStmt = $db->prepare($statsSql);
$statsStmt->execute($params);
$stats = $statsStmt->fetch();

$pageTitle = 'Stock Adjustments';
$activeMenu = 'inventory';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">Stock Adjustments</h1>
    <button onclick="document.getElementById('adjustmentModal').classList.remove('hidden')" 
        class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
        <i class="fas fa-plus mr-2"></i>New Adjustment
    </button>
</div>

<?php showFlashMessage(); ?>

<!-- Statistics Cards -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-blue-500">
        <div class="flex justify-between items-center">
            <div>
                <p class="text-sm text-gray-500">Total Adjustments</p>
                <p class="text-2xl font-bold text-gray-800"><?php echo number_format($stats['total_adjustments'] ?? 0); ?></p>
            </div>
            <div class="bg-blue-100 p-3 rounded-full">
                <i class="fas fa-exchange-alt text-blue-600 text-xl"></i>
            </div>
        </div>
    </div>
    
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-green-500">
        <div class="flex justify-between items-center">
            <div>
                <p class="text-sm text-gray-500">Total Stock In</p>
                <p class="text-2xl font-bold text-green-600">+<?php echo number_format($stats['total_in'] ?? 0); ?></p>
            </div>
            <div class="bg-green-100 p-3 rounded-full">
                <i class="fas fa-arrow-down text-green-600 text-xl"></i>
            </div>
        </div>
    </div>
    
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-red-500">
        <div class="flex justify-between items-center">
            <div>
                <p class="text-sm text-gray-500">Total Stock Out</p>
                <p class="text-2xl font-bold text-red-600"><?php echo number_format($stats['total_out'] ?? 0); ?></p>
            </div>
            <div class="bg-red-100 p-3 rounded-full">
                <i class="fas fa-arrow-up text-red-600 text-xl"></i>
            </div>
        </div>
    </div>
</div>

<!-- Filters -->
<div class="bg-white rounded-xl shadow-md p-4 mb-6">
    <form method="GET" class="flex flex-col md:flex-row gap-4">
        <div class="flex-1">
            <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                placeholder="Search by product name or SKU..."
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
        </div>
        <div class="w-full md:w-48">
            <select name="product" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                <option value="">All Products</option>
                <?php foreach ($products as $prod): ?>
                <option value="<?php echo $prod['id']; ?>" <?php echo $productFilter == $prod['id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($prod['name']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="w-full md:w-40">
            <select name="type" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                <option value="">All Types</option>
                <option value="adjustment" <?php echo $typeFilter === 'adjustment' ? 'selected' : ''; ?>>Adjustment</option>
                <option value="purchase" <?php echo $typeFilter === 'purchase' ? 'selected' : ''; ?>>Purchase</option>
                <option value="sale" <?php echo $typeFilter === 'sale' ? 'selected' : ''; ?>>Sale</option>
                <option value="return" <?php echo $typeFilter === 'return' ? 'selected' : ''; ?>>Return</option>
            </select>
        </div>
        <div class="w-full md:w-40">
            <input type="date" name="date_from" value="<?php echo $dateFrom; ?>" 
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                placeholder="From">
        </div>
        <div class="w-full md:w-40">
            <input type="date" name="date_to" value="<?php echo $dateTo; ?>" 
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                placeholder="To">
        </div>
        <button type="submit" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-search mr-2"></i>Filter
        </button>
        <?php if ($search || $productFilter || $typeFilter || $dateFrom || $dateTo): ?>
        <a href="<?php echo BASE_URL; ?>/modules/inventory/stock_adjustments.php" 
            class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-times mr-2"></i>Clear
        </a>
        <?php endif; ?>
    </form>
</div>

<!-- Adjustments Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Quantity</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Unit Cost</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Notes</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">By</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($movements as $movement): 
                    $qtyClass = $movement['quantity'] > 0 ? 'text-green-600' : ($movement['quantity'] < 0 ? 'text-red-600' : 'text-gray-600');
                    $qtyPrefix = $movement['quantity'] > 0 ? '+' : '';
                ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                        <?php echo date('Y-m-d H:i', strtotime($movement['created_at'])); ?>
                    </td>
                    <td class="px-6 py-4">
                        <div class="text-sm font-medium text-gray-800"><?php echo htmlspecialchars($movement['product_name']); ?></div>
                        <div class="text-xs text-gray-500">SKU: <?php echo htmlspecialchars($movement['sku']); ?></div>
                    </td>
                    <td class="px-6 py-4">
                        <span class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-700 capitalize">
                            <?php echo str_replace('_', ' ', $movement['movement_type']); ?>
                        </span>
                    </td>
                    <td class="px-6 py-4 text-right font-medium <?php echo $qtyClass; ?>">
                        <?php echo $qtyPrefix . number_format($movement['quantity']); ?> <?php echo $movement['unit'] ?? ''; ?>
                    </td>
                    <td class="px-6 py-4 text-right text-sm text-gray-600">
                        <?php echo $movement['unit_cost'] > 0 ? formatCurrency($movement['unit_cost'], $currencySymbol) : '-'; ?>
                    </td>
                    <td class="px-6 py-4 text-sm text-gray-600 max-w-xs truncate">
                        <?php echo htmlspecialchars($movement['notes'] ?: '-'); ?>
                    </td>
                    <td class="px-6 py-4 text-sm text-gray-600">
                        <?php echo htmlspecialchars($movement['created_by_name'] ?? 'System'); ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <?php if ($movement['movement_type'] === 'adjustment'): ?>
                        <a href="<?php echo BASE_URL; ?>/modules/inventory/stock_adjustments.php?action=delete&id=<?php echo $movement['id']; ?>" 
                            onclick="return confirm('Are you sure you want to delete this adjustment? This will reverse the stock change.')"
                            class="text-red-500 hover:text-red-700" title="Delete">
                            <i class="fas fa-trash"></i>
                        </a>
                        <?php else: ?>
                        <span class="text-gray-400" title="Cannot delete system movements">
                            <i class="fas fa-lock"></i>
                        </span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($movements)): ?>
                <tr>
                    <td colspan="8" class="px-6 py-8 text-center text-gray-500">
                        <i class="fas fa-exchange-alt text-4xl mb-4"></i>
                        <p>No stock adjustments found</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php 
$queryParams = '';
if ($search || $productFilter || $typeFilter || $dateFrom || $dateTo) {
    $queryParams = '?search=' . urlencode($search) . '&product=' . $productFilter . '&type=' . $typeFilter . '&date_from=' . $dateFrom . '&date_to=' . $dateTo;
}
echo renderPagination($pagination, BASE_URL . '/modules/inventory/stock_adjustments.php' . $queryParams); 
?>

<!-- Adjustment Modal -->
<div id="adjustmentModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
    <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-lg">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-gray-800">New Stock Adjustment</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-xl"></i>
            </button>
        </div>
        
        <form method="POST" action="">
            <?php echo csrfField(); ?>
            <input type="hidden" name="add_adjustment" value="1">
            
            <div class="space-y-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Product *</label>
                    <select name="product_id" required
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        <option value="">Select Product</option>
                        <?php foreach ($products as $prod): ?>
                        <option value="<?php echo $prod['id']; ?>">
                            <?php echo htmlspecialchars($prod['name']); ?> (SKU: <?php echo htmlspecialchars($prod['sku']); ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Adjustment Quantity *</label>
                    <div class="flex items-center space-x-2">
                        <input type="number" name="quantity" required 
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Use positive for stock in, negative for stock out">
                    </div>
                    <p class="text-xs text-gray-500 mt-1">
                        <i class="fas fa-info-circle mr-1"></i>
                        Positive = Add stock, Negative = Remove stock
                    </p>
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Unit Cost</label>
                    <input type="number" name="unit_cost" step="0.01" min="0" value="0"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                        placeholder="Cost per unit (optional)">
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Reason/Notes</label>
                    <textarea name="notes" rows="2" 
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                        placeholder="Enter reason for adjustment..."></textarea>
                </div>
            </div>
            
            <div class="flex justify-end space-x-4 mt-6">
                <button type="button" onclick="closeModal()" 
                    class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
                    Cancel
                </button>
                <button type="submit" 
                    class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
                    Save Adjustment
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function closeModal() {
    document.getElementById('adjustmentModal').classList.add('hidden');
    document.querySelector('#adjustmentModal form').reset();
}

// Close modal on outside click
document.getElementById('adjustmentModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeModal();
    }
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>