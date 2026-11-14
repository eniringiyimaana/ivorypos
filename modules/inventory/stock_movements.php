<?php
/**
 * IvoryPOS - Stock Movements History
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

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
    $where[] = "(p.name LIKE ? OR p.sku LIKE ? OR sm.notes LIKE ?)";
    $params[] = "%$search%";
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

// Get stock movements with product and user details
$sql = "SELECT sm.*, p.name as product_name, p.sku, p.unit, 
    pv.variant_name, pv.variant_value,
    u.username as created_by_name, u.full_name as created_by_fullname
    FROM stock_movements sm
    JOIN products p ON sm.product_id = p.id
    LEFT JOIN product_variants pv ON sm.variant_id = pv.id
    LEFT JOIN users u ON sm.created_by = u.id
    WHERE $whereClause
    ORDER BY sm.created_at DESC
    LIMIT {$pagination['offset']}, {$pagination['items_per_page']}";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$movements = $stmt->fetchAll();

// Get products for filter
$stmt = $db->query("SELECT id, name, sku FROM products WHERE is_deleted = 0 ORDER BY name");
$products = $stmt->fetchAll();

// Get movement type statistics - FIXED: Only select 2 columns for FETCH_KEY_PAIR
$statsSql = "SELECT 
    sm.movement_type,
    SUM(sm.quantity) as total_qty
    FROM stock_movements sm
    JOIN products p ON sm.product_id = p.id
    WHERE $whereClause
    GROUP BY sm.movement_type";
$statsStmt = $db->prepare($statsSql);
$statsStmt->execute($params);
$typeStats = $statsStmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Get movement counts separately
$countSql = "SELECT 
    sm.movement_type,
    COUNT(*) as count
    FROM stock_movements sm
    JOIN products p ON sm.product_id = p.id
    WHERE $whereClause
    GROUP BY sm.movement_type";
$countStmt = $db->prepare($countSql);
$countStmt->execute($params);
$typeCounts = $countStmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Combine stats
$combinedStats = [];
foreach ($typeStats as $type => $qty) {
    $combinedStats[$type] = [
        'total_qty' => $qty,
        'count' => $typeCounts[$type] ?? 0
    ];
}

// Calculate totals
$totalIn = 0;
$totalOut = 0;
foreach ($typeStats as $qty) {
    if ($qty > 0) {
        $totalIn += $qty;
    } else {
        $totalOut += abs($qty);
    }
}

$pageTitle = 'Stock Movements';
$activeMenu = 'inventory';
include __DIR__ . '/../../includes/header.php';

// Helper function for movement type badges
function getMovementTypeBadge($type) {
    $badges = [
        'sale' => ['bg-red-100', 'text-red-700', 'Sale'],
        'purchase' => ['bg-green-100', 'text-green-700', 'Purchase'],
        'adjustment' => ['bg-blue-100', 'text-blue-700', 'Adjustment'],
        'return_in' => ['bg-purple-100', 'text-purple-700', 'Return In'],
        'return_out' => ['bg-orange-100', 'text-orange-700', 'Return Out'],
        'transfer_in' => ['bg-teal-100', 'text-teal-700', 'Transfer In'],
        'transfer_out' => ['bg-yellow-100', 'text-yellow-700', 'Transfer Out']
    ];
    
    $badge = $badges[$type] ?? ['bg-gray-100', 'text-gray-700', ucfirst(str_replace('_', ' ', $type))];
    return "<span class=\"px-2 py-1 text-xs rounded-full {$badge[0]} {$badge[1]}\">{$badge[2]}</span>";
}

// Helper function for reference links
function getReferenceLink($type, $id, $baseUrl) {
    $links = [
        'invoice' => $baseUrl . '/modules/sales/invoice_view.php?id=' . $id,
        'purchase' => $baseUrl . '/modules/purchases/po_view.php?id=' . $id,
        'adjustment' => '#',
        'credit_note' => $baseUrl . '/modules/sales/credit_note_view.php?id=' . $id,
        'debit_note' => $baseUrl . '/modules/purchases/debit_note_view.php?id=' . $id
    ];
    
    return $links[$type] ?? '#';
}
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Stock Movements</h1>
        <p class="text-gray-500">Track all inventory transactions</p>
    </div>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/inventory/stock_adjustments.php" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-sliders-h mr-2"></i>Adjustments
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/inventory/products.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-box mr-2"></i>Products
        </a>
    </div>
</div>

<?php showFlashMessage(); ?>

<!-- Statistics Cards -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-blue-500">
        <div class="flex justify-between items-center">
            <div>
                <p class="text-sm text-gray-500">Total Movements</p>
                <p class="text-2xl font-bold text-gray-800"><?php echo number_format($totalItems); ?></p>
            </div>
            <div class="bg-blue-100 p-3 rounded-full">
                <i class="fas fa-exchange-alt text-blue-600 text-xl"></i>
            </div>
        </div>
    </div>
    
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-green-500">
        <div class="flex justify-between items-center">
            <div>
                <p class="text-sm text-gray-500">Stock In</p>
                <p class="text-2xl font-bold text-green-600">+<?php echo number_format($totalIn); ?></p>
            </div>
            <div class="bg-green-100 p-3 rounded-full">
                <i class="fas fa-arrow-down text-green-600 text-xl"></i>
            </div>
        </div>
    </div>
    
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-red-500">
        <div class="flex justify-between items-center">
            <div>
                <p class="text-sm text-gray-500">Stock Out</p>
                <p class="text-2xl font-bold text-red-600">-<?php echo number_format($totalOut); ?></p>
            </div>
            <div class="bg-red-100 p-3 rounded-full">
                <i class="fas fa-arrow-up text-red-600 text-xl"></i>
            </div>
        </div>
    </div>
    
    <div class="bg-white rounded-xl shadow-md p-4 border-l-4 border-purple-500">
        <div class="flex justify-between items-center">
            <div>
                <p class="text-sm text-gray-500">Net Change</p>
                <p class="text-2xl font-bold text-purple-600"><?php echo ($totalIn - $totalOut) > 0 ? '+' : ''; ?><?php echo number_format($totalIn - $totalOut); ?></p>
            </div>
            <div class="bg-purple-100 p-3 rounded-full">
                <i class="fas fa-balance-scale text-purple-600 text-xl"></i>
            </div>
        </div>
    </div>
</div>

<!-- Movement Type Breakdown -->
<?php if (!empty($combinedStats)): ?>
<div class="bg-white rounded-xl shadow-md p-4 mb-6">
    <h3 class="text-sm font-bold text-gray-700 mb-3">Movement Breakdown</h3>
    <div class="flex flex-wrap gap-2">
        <?php foreach ($combinedStats as $type => $data): ?>
        <div class="flex items-center bg-gray-50 px-3 py-2 rounded-lg">
            <?php echo getMovementTypeBadge($type); ?>
            <span class="ml-2 text-sm text-gray-600">
                <?php echo number_format($data['count']); ?> 
                (<?php echo ($data['total_qty'] > 0 ? '+' : '') . number_format($data['total_qty']); ?>)
            </span>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Filters -->
<div class="bg-white rounded-xl shadow-md p-4 mb-6">
    <form method="GET" class="flex flex-col md:flex-row gap-4">
        <div class="flex-1">
            <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                placeholder="Search by product, SKU, or notes..."
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
        </div>
        <div class="w-full md:w-48">
            <select name="product" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                <option value="">All Products</option>
                <?php foreach ($products as $prod): ?>
                <option value="<?php echo $prod['id']; ?>" <?php echo $productFilter == $prod['id'] ? 'selected' : ''; ?>>
                    <?php echo $prod['name']; ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="w-full md:w-40">
            <select name="type" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                <option value="">All Types</option>
                <option value="purchase" <?php echo $typeFilter === 'purchase' ? 'selected' : ''; ?>>Purchase</option>
                <option value="sale" <?php echo $typeFilter === 'sale' ? 'selected' : ''; ?>>Sale</option>
                <option value="adjustment" <?php echo $typeFilter === 'adjustment' ? 'selected' : ''; ?>>Adjustment</option>
                <option value="return_in" <?php echo $typeFilter === 'return_in' ? 'selected' : ''; ?>>Return In</option>
                <option value="return_out" <?php echo $typeFilter === 'return_out' ? 'selected' : ''; ?>>Return Out</option>
                <option value="transfer_in" <?php echo $typeFilter === 'transfer_in' ? 'selected' : ''; ?>>Transfer In</option>
                <option value="transfer_out" <?php echo $typeFilter === 'transfer_out' ? 'selected' : ''; ?>>Transfer Out</option>
            </select>
        </div>
        <div class="w-full md:w-40">
            <input type="date" name="date_from" value="<?php echo $dateFrom; ?>" 
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
        </div>
        <div class="w-full md:w-40">
            <input type="date" name="date_to" value="<?php echo $dateTo; ?>" 
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
        </div>
        <button type="submit" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-search mr-2"></i>Filter
        </button>
        <?php if ($search || $productFilter || $typeFilter || $dateFrom || $dateTo): ?>
        <a href="<?php echo BASE_URL; ?>/modules/inventory/stock_movements.php" 
            class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-times mr-2"></i>Clear
        </a>
        <?php endif; ?>
    </form>
</div>

<!-- Stock Movements Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date & Time</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Quantity</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Unit Cost</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Reference</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Notes</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">By</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($movements as $movement): 
                    $qtyClass = $movement['quantity'] > 0 ? 'text-green-600' : ($movement['quantity'] < 0 ? 'text-red-600' : 'text-gray-600');
                    $qtyPrefix = $movement['quantity'] > 0 ? '+' : '';
                    $refLink = getReferenceLink($movement['reference_type'], $movement['reference_id'], BASE_URL);
                ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                        <div><?php echo date('Y-m-d', strtotime($movement['created_at'])); ?></div>
                        <div class="text-xs text-gray-400"><?php echo date('H:i:s', strtotime($movement['created_at'])); ?></div>
                    </td>
                    <td class="px-6 py-4">
                        <div class="flex items-center">
                            <div class="h-8 w-8 rounded bg-gray-200 flex items-center justify-center mr-3">
                                <i class="fas fa-box text-gray-500 text-sm"></i>
                            </div>
                            <div>
                                <div class="text-sm font-medium text-gray-800"><?php echo $movement['product_name']; ?></div>
                                <div class="text-xs text-gray-500">SKU: <?php echo $movement['sku']; ?></div>
                                <?php if ($movement['variant_name']): ?>
                                <div class="text-xs text-purple-600">
                                    <?php echo $movement['variant_name']; ?>: <?php echo $movement['variant_value']; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </td>
                    <td class="px-6 py-4">
                        <?php echo getMovementTypeBadge($movement['movement_type']); ?>
                    </td>
                    <td class="px-6 py-4 text-right font-bold <?php echo $qtyClass; ?>">
                        <?php echo $qtyPrefix . number_format($movement['quantity']); ?> <?php echo $movement['unit']; ?>
                    </td>
                    <td class="px-6 py-4 text-right text-sm text-gray-600">
                        <?php echo $movement['unit_cost'] ? formatCurrency($movement['unit_cost'], $currencySymbol) : '-'; ?>
                    </td>
                    <td class="px-6 py-4">
                        <?php if ($movement['reference_type'] !== 'adjustment'): ?>
                        <a href="<?php echo $refLink; ?>" class="text-blue-600 hover:text-blue-800 text-sm underline">
                            <?php echo ucfirst(str_replace('_', ' ', $movement['reference_type'])); ?> #<?php echo $movement['reference_id']; ?>
                        </a>
                        <?php else: ?>
                        <span class="text-sm text-gray-500">Manual Adjustment</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 text-sm text-gray-600 max-w-xs">
                        <div class="truncate" title="<?php echo htmlspecialchars($movement['notes']); ?>">
                            <?php echo $movement['notes'] ?: '-'; ?>
                        </div>
                    </td>
                    <td class="px-6 py-4 text-sm text-gray-600">
                        <div class="flex items-center">
                            <div class="h-6 w-6 rounded-full bg-gray-300 flex items-center justify-center mr-2 text-xs text-gray-600">
                                <?php echo strtoupper(substr($movement['created_by_name'] ?? 'S', 0, 1)); ?>
                            </div>
                            <span><?php echo $movement['created_by_name'] ?: 'System'; ?></span>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($movements)): ?>
                <tr>
                    <td colspan="8" class="px-6 py-12 text-center text-gray-500">
                        <i class="fas fa-exchange-alt text-4xl mb-4 text-gray-300"></i>
                        <p>No stock movements found</p>
                        <?php if ($search || $productFilter || $typeFilter): ?>
                        <a href="<?php echo BASE_URL; ?>/modules/inventory/stock_movements.php" 
                            class="inline-block mt-2 text-blue-500 hover:text-blue-700">
                            Clear filters
                        </a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Pagination -->
<?php echo renderPagination($pagination, BASE_URL . '/modules/inventory/stock_movements.php' . ($search || $productFilter || $typeFilter || $dateFrom || $dateTo ? '?search=' . urlencode($search) . '&product=' . $productFilter . '&type=' . $typeFilter . '&date_from=' . $dateFrom . '&date_to=' . $dateTo : '')); ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>