<?php
/**
 * IvoryPOS - Products Management
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

// ============================================
// EXPORT PRODUCTS TO EXCEL
// ============================================
if (isset($_GET['action']) && $_GET['action'] === 'export') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="products_export_' . date('Y-m-d') . '.xls"');
    
    echo '<html>';
    echo '<head><meta charset="UTF-8"></head>';
    echo '<body>';
    echo '<table border="1">';
    echo '<tr style="background-color: #4472C4; color: #ffffff;">';
    echo '<th>SKU</th>';
    echo '<th>Name</th>';
    echo '<th>Barcode</th>';
    echo '<th>Description</th>';
    echo '<th>Category</th>';
    echo '<th>Type</th>';
    echo '<th>Cost Price</th>';
    echo '<th>Selling Price</th>';
    echo '<th>Tax Rate %</th>';
    echo '<th>Quantity</th>';
    echo '<th>Min Stock Level</th>';
    echo '<th>Unit</th>';
    echo '<th>Has Variants</th>';
    echo '<th>Status</th>';
    echo '</tr>';
    
    // Get all products
    $stmt = $db->query("
        SELECT p.*, c.name as category_name 
        FROM products p 
        LEFT JOIN categories c ON p.category_id = c.id 
        WHERE p.is_deleted = 0 
        ORDER BY p.name
    ");
    $products = $stmt->fetchAll();
    
    foreach ($products as $product) {
        echo '<tr>';
        echo '<td>' . htmlspecialchars($product['sku']) . '</td>';
        echo '<td>' . htmlspecialchars($product['name']) . '</td>';
        echo '<td>' . htmlspecialchars($product['barcode'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($product['description'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($product['category_name'] ?? '') . '</td>';
        echo '<td>' . htmlspecialchars($product['type']) . '</td>';
        echo '<td>' . number_format($product['cost_price'], 2) . '</td>';
        echo '<td>' . number_format($product['selling_price'], 2) . '</td>';
        echo '<td>' . number_format($product['tax_rate'], 2) . '</td>';
        echo '<td>' . $product['quantity'] . '</td>';
        echo '<td>' . $product['min_stock_level'] . '</td>';
        echo '<td>' . htmlspecialchars($product['unit']) . '</td>';
        echo '<td>' . ($product['has_variants'] ? 'Yes' : 'No') . '</td>';
        echo '<td>' . ($product['is_active'] ? 'Active' : 'Inactive') . '</td>';
        echo '</tr>';
    }
    
    echo '</table>';
    echo '</body>';
    echo '</html>';
    exit;
}

// Handle delete action
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    
    try {
        $stmt = $db->prepare("UPDATE products SET is_deleted = 1 WHERE id = ?");
        $stmt->execute([$id]);
        
        logActivity('Delete', 'Product', "Deleted product ID: $id");
        setFlashMessage('success', 'Product deleted successfully.');
    } catch (Exception $e) {
        setFlashMessage('error', 'Error deleting product: ' . $e->getMessage());
    }
    
    redirect(BASE_URL . '/modules/inventory/products.php');
}

// Pagination and filters
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? '';
$filter = $_GET['filter'] ?? '';

// Build query
$where = ["p.is_deleted = 0"];
$params = [];

if ($search) {
    $where[] = "(p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($category) {
    $where[] = "p.category_id = ?";
    $params[] = $category;
}

if ($filter === 'low_stock') {
    $where[] = "p.quantity <= p.min_stock_level";
}

if ($filter === 'out_of_stock') {
    $where[] = "p.quantity = 0";
}

$whereClause = implode(' AND ', $where);

// Get total count
$countStmt = $db->prepare("SELECT COUNT(*) FROM products p WHERE $whereClause");
$countStmt->execute($params);
$totalItems = $countStmt->fetchColumn();

$pagination = getPagination($totalItems, $page);

// Get products
$sql = "SELECT p.*, c.name as category_name 
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
    WHERE $whereClause 
    ORDER BY p.name 
    LIMIT {$pagination['offset']}, {$pagination['items_per_page']}";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Get categories for filter
$stmt = $db->query("SELECT id, name FROM categories WHERE is_deleted = 0 AND parent_id IS NULL ORDER BY name");
$categories = $stmt->fetchAll();

$pageTitle = 'Products';
$activeMenu = 'inventory';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <h1 class="text-2xl font-bold text-gray-800">Products</h1>
    <div class="flex gap-2 flex-wrap">
        <!-- Export Button -->
        <a href="?action=export" 
            class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-file-export mr-2"></i>Export
        </a>
        <!-- Add Product Button -->
        <a href="<?php echo BASE_URL; ?>/modules/inventory/product_add.php" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-plus mr-2"></i>Add Product
        </a>
    </div>
</div>

<?php showFlashMessage(); ?>

<!-- Filters -->
<div class="bg-white rounded-xl shadow-md p-4 mb-6">
    <form method="GET" class="flex flex-col md:flex-row gap-4">
        <div class="flex-1">
            <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                placeholder="Search by name, SKU, or barcode..."
                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
        </div>
        <div class="w-full md:w-48">
            <select name="category" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                <option value="">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                <option value="<?php echo $cat['id']; ?>" <?php echo $category == $cat['id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($cat['name']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="w-full md:w-48">
            <select name="filter" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                <option value="">All Products</option>
                <option value="low_stock" <?php echo $filter === 'low_stock' ? 'selected' : ''; ?>>Low Stock</option>
                <option value="out_of_stock" <?php echo $filter === 'out_of_stock' ? 'selected' : ''; ?>>Out of Stock</option>
            </select>
        </div>
        <button type="submit" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-search mr-2"></i>Search
        </button>
        <?php if ($search || $category || $filter): ?>
        <a href="<?php echo BASE_URL; ?>/modules/inventory/products.php" 
            class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-times mr-2"></i>Clear
        </a>
        <?php endif; ?>
    </form>
</div>

<!-- Products Grid -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
    <?php foreach ($products as $product): 
        // Calculate actual stock (from variants if available)
        $actualStock = $product['quantity'];
        if ($product['has_variants']) {
            $stmt = $db->prepare("SELECT COALESCE(SUM(quantity), 0) as total FROM product_variants WHERE product_id = ? AND is_deleted = 0");
            $stmt->execute([$product['id']]);
            $variantTotal = $stmt->fetch();
            $actualStock = $variantTotal['total'] ?? 0;
        }
        
        $stockClass = '';
        $stockText = '';
        if ($actualStock == 0) {
            $stockClass = 'bg-red-100 text-red-700';
            $stockText = 'Out of Stock';
        } elseif ($actualStock <= $product['min_stock_level']) {
            $stockClass = 'bg-yellow-100 text-yellow-700';
            $stockText = 'Low Stock';
        } else {
            $stockClass = 'bg-green-100 text-green-700';
            $stockText = 'In Stock';
        }
    ?>
    <div class="bg-white rounded-xl shadow-md overflow-hidden hover:shadow-lg transition">
        <div class="p-4">
            <div class="flex justify-between items-start mb-2">
                <span class="text-xs text-gray-500"><?php echo htmlspecialchars($product['sku']); ?></span>
                <span class="px-2 py-1 text-xs rounded-full <?php echo $stockClass; ?>">
                    <?php echo $stockText; ?> (<?php echo number_format($actualStock); ?>)
                </span>
            </div>
            
            <h3 class="font-bold text-gray-800 mb-1 truncate"><?php echo htmlspecialchars($product['name']); ?></h3>
            <p class="text-sm text-gray-500 mb-3"><?php echo $product['category_name'] ?: 'Uncategorized'; ?></p>
            
            <div class="flex justify-between items-center mb-3">
                <div>
                    <span class="text-xs text-gray-500">Cost</span>
                    <p class="font-medium"><?php echo formatCurrency($product['cost_price'], $currencySymbol); ?></p>
                </div>
                <div class="text-right">
                    <span class="text-xs text-gray-500">Price</span>
                    <p class="font-bold text-blue-600"><?php echo formatCurrency($product['selling_price'], $currencySymbol); ?></p>
                </div>
            </div>
            
            <?php if ($product['has_variants']): ?>
            <span class="inline-block bg-purple-100 text-purple-700 text-xs px-2 py-1 rounded mb-3">
                <i class="fas fa-layer-group mr-1"></i>Has Variants
            </span>
            <?php endif; ?>
            
            <div class="flex space-x-2 pt-3 border-t">
                <a href="<?php echo BASE_URL; ?>/modules/inventory/product_view.php?id=<?php echo $product['id']; ?>" 
                    class="flex-1 bg-blue-100 hover:bg-blue-200 text-blue-700 py-2 rounded text-center text-sm">
                    <i class="fas fa-eye"></i>
                </a>
                <a href="<?php echo BASE_URL; ?>/modules/inventory/product_edit.php?id=<?php echo $product['id']; ?>" 
                    class="flex-1 bg-yellow-100 hover:bg-yellow-200 text-yellow-700 py-2 rounded text-center text-sm">
                    <i class="fas fa-edit"></i>
                </a>
                <a href="<?php echo BASE_URL; ?>/modules/inventory/products.php?action=delete&id=<?php echo $product['id']; ?>" 
                    onclick="return confirmDelete()"
                    class="flex-1 bg-red-100 hover:bg-red-200 text-red-700 py-2 rounded text-center text-sm">
                    <i class="fas fa-trash"></i>
                </a>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php if (empty($products)): ?>
<div class="text-center py-12">
    <i class="fas fa-box-open text-6xl text-gray-300 mb-4"></i>
    <p class="text-gray-500 text-lg">No products found</p>
    <div class="mt-4 flex gap-4 justify-center flex-wrap">
        <a href="<?php echo BASE_URL; ?>/modules/inventory/product_add.php" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-plus mr-2"></i>Add Product
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/inventory/product_add.php?action=download_template" 
            class="bg-yellow-500 hover:bg-yellow-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-download mr-2"></i>Download Template
        </a>
    </div>
</div>
<?php endif; ?>

<!-- Pagination -->
<?php echo renderPagination($pagination, BASE_URL . '/modules/inventory/products.php' . ($search || $category || $filter ? '?search=' . urlencode($search) . '&category=' . $category . '&filter=' . $filter : '')); ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>