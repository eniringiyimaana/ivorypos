<?php
/**
 * IvoryPOS - View Product
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();
$company = getCompanySettings();
$currencySymbol = $company['currency_symbol'] ?? '$';

$id = $_GET['id'] ?? null;

if (!$id) {
    setFlashMessage('error', 'Product ID is required.');
    redirect(BASE_URL . '/modules/inventory/products.php');
}

// Get product details
$stmt = $db->prepare("SELECT p.*, c.name as category_name, u.username as created_by_name
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
    LEFT JOIN users u ON p.created_by = u.id
    WHERE p.id = ? AND p.is_deleted = 0");
$stmt->execute([$id]);
$product = $stmt->fetch();

if (!$product) {
    setFlashMessage('error', 'Product not found.');
    redirect(BASE_URL . '/modules/inventory/products.php');
}

// Get stock movements
$stmt = $db->prepare("SELECT sm.*, u.username as created_by_name
    FROM stock_movements sm
    LEFT JOIN users u ON sm.created_by = u.id
    WHERE sm.product_id = ?
    ORDER BY sm.created_at DESC
    LIMIT 10");
$stmt->execute([$id]);
$stockMovements = $stmt->fetchAll();

// Get variants if product has variants
$variants = [];
if ($product['has_variants']) {
    $stmt = $db->prepare("SELECT * FROM product_variants WHERE product_id = ? AND is_deleted = 0");
    $stmt->execute([$id]);
    $variants = $stmt->fetchAll();
}

// Calculate profit margin
$profitMargin = 0;
if ($product['selling_price'] > 0) {
    $profitMargin = (($product['selling_price'] - $product['cost_price']) / $product['selling_price']) * 100;
}

// Calculate total stock from variants if product has variants
$totalStock = $product['quantity'];
if ($product['has_variants'] && !empty($variants)) {
    $totalStock = array_sum(array_column($variants, 'quantity'));
}

$pageTitle = 'View Product - ' . $product['name'];
$activeMenu = 'inventory';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <div>
        <h1 class="text-2xl font-bold text-gray-800"><?php echo $product['name']; ?></h1>
        <p class="text-gray-500">SKU: <?php echo $product['sku']; ?></p>
    </div>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/inventory/products.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-arrow-left mr-2"></i>Back
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/inventory/product_edit.php?id=<?php echo $product['id']; ?>" 
            class="bg-yellow-500 hover:bg-yellow-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-edit mr-2"></i>Edit
        </a>
    </div>
</div>

<?php showFlashMessage(); ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Product Info -->
    <div class="lg:col-span-2 space-y-6">
        <!-- Basic Info Card -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Product Information</h3>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Product Name</label>
                    <p class="font-medium text-gray-800"><?php echo htmlspecialchars($product['name']); ?></p>
                </div>
                
                <div>
                    <label class="block text-sm text-gray-500 mb-1">SKU</label>
                    <p class="font-medium text-gray-800"><?php echo htmlspecialchars($product['sku']); ?></p>
                </div>
                
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Barcode</label>
                    <p class="font-medium text-gray-800"><?php echo $product['barcode'] ?: '-'; ?></p>
                </div>
                
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Category</label>
                    <p class="font-medium text-gray-800"><?php echo $product['category_name'] ?: 'Uncategorized'; ?></p>
                </div>
                
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Product Type</label>
                    <p class="font-medium text-gray-800 capitalize"><?php echo $product['type']; ?></p>
                </div>
                
                <div>
                    <label class="block text-sm text-gray-500 mb-1">Unit</label>
                    <p class="font-medium text-gray-800"><?php echo htmlspecialchars($product['unit']); ?></p>
                </div>
            </div>
            
            <?php if ($product['description']): ?>
            <div class="mt-4">
                <label class="block text-sm text-gray-500 mb-1">Description</label>
                <p class="text-gray-700 bg-gray-50 p-3 rounded-lg"><?php echo nl2br(htmlspecialchars($product['description'])); ?></p>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Pricing Card -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Pricing Information</h3>
            
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="bg-blue-50 p-4 rounded-lg">
                    <label class="block text-sm text-blue-600 mb-1">Cost Price</label>
                    <p class="text-2xl font-bold text-blue-800"><?php echo formatCurrency($product['cost_price'], $currencySymbol); ?></p>
                </div>
                
                <div class="bg-green-50 p-4 rounded-lg">
                    <label class="block text-sm text-green-600 mb-1">Selling Price</label>
                    <p class="text-2xl font-bold text-green-800"><?php echo formatCurrency($product['selling_price'], $currencySymbol); ?></p>
                </div>
                
                <div class="bg-purple-50 p-4 rounded-lg">
                    <label class="block text-sm text-purple-600 mb-1">Profit Margin</label>
                    <p class="text-2xl font-bold text-purple-800"><?php echo number_format($profitMargin, 2); ?>%</p>
                </div>
            </div>
            
            <div class="mt-4">
                <label class="block text-sm text-gray-500 mb-1">Tax Rate</label>
                <p class="font-medium text-gray-800"><?php echo $product['tax_rate']; ?>%</p>
            </div>
        </div>
        
        <!-- Variants -->
        <?php if ($product['has_variants'] && !empty($variants)): ?>
        <div class="bg-white rounded-xl shadow-md p-6">
            <div class="flex justify-between items-center border-b pb-2 mb-4">
                <h3 class="text-lg font-bold text-gray-800">Product Variants</h3>
                <a href="<?php echo BASE_URL; ?>/modules/inventory/product_variants.php?id=<?php echo $product['id']; ?>" 
                    class="text-blue-500 hover:text-blue-700 text-sm">
                    Manage Variants <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>
            
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Variant</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">SKU</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Price</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Quantity</th>
                            <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($variants as $variant): 
                            $qtyClass = $variant['quantity'] == 0 ? 'text-red-600' : ($variant['quantity'] <= $variant['min_stock_level'] ? 'text-yellow-600' : 'text-green-600');
                        ?>
                        <tr>
                            <td class="px-4 py-3">
                                <div class="font-medium text-gray-800"><?php echo htmlspecialchars($variant['variant_name']); ?></div>
                                <div class="text-xs text-gray-500"><?php echo htmlspecialchars($variant['variant_value']); ?></div>
                            </td>
                            <td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($variant['sku'] ?: '-'); ?></td>
                            <!-- FIX: Use variant selling_price directly -->
                            <td class="px-4 py-3 text-right text-gray-800"><?php echo formatCurrency($variant['selling_price'], $currencySymbol); ?></td>
                            <td class="px-4 py-3 text-right font-medium <?php echo $qtyClass; ?>">
                                <?php echo number_format($variant['quantity']); ?>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <?php if ($variant['is_active']): ?>
                                <span class="px-2 py-1 text-xs rounded-full bg-green-100 text-green-700">Active</span>
                                <?php else: ?>
                                <span class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-700">Inactive</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="bg-gray-50 font-medium">
                        <tr>
                            <td colspan="3" class="px-4 py-3 text-right">Total Stock:</td>
                            <td class="px-4 py-3 text-right font-bold text-blue-600"><?php echo number_format($totalStock); ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        <?php elseif ($product['has_variants']): ?>
        <div class="bg-white rounded-xl shadow-md p-6">
            <div class="flex justify-between items-center border-b pb-2 mb-4">
                <h3 class="text-lg font-bold text-gray-800">Product Variants</h3>
                <a href="<?php echo BASE_URL; ?>/modules/inventory/product_variants.php?id=<?php echo $product['id']; ?>" 
                    class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-1 rounded text-sm">
                    <i class="fas fa-plus mr-1"></i>Add Variants
                </a>
            </div>
            <p class="text-gray-500 text-center py-4">No variants configured yet.</p>
        </div>
        <?php endif; ?>
        
        <!-- Stock Movements -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Recent Stock Movements</h3>
            
            <?php if (!empty($stockMovements)): ?>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Quantity</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Reference</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">By</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($stockMovements as $movement): 
                            $qtyClass = $movement['quantity'] > 0 ? 'text-green-600' : ($movement['quantity'] < 0 ? 'text-red-600' : 'text-gray-600');
                            $qtyPrefix = $movement['quantity'] > 0 ? '+' : '';
                        ?>
                        <tr>
                            <td class="px-4 py-3 text-sm text-gray-600"><?php echo date('Y-m-d H:i', strtotime($movement['created_at'])); ?></td>
                            <td class="px-4 py-3 text-sm">
                                <span class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-700 capitalize">
                                    <?php echo str_replace('_', ' ', $movement['movement_type']); ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right font-medium <?php echo $qtyClass; ?>">
                                <?php echo $qtyPrefix . number_format($movement['quantity']); ?>
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-600"><?php echo $movement['reference_type'] . ' #' . $movement['reference_id']; ?></td>
                            <td class="px-4 py-3 text-sm text-gray-600"><?php echo $movement['created_by_name'] ?? 'System'; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <p class="text-gray-500 text-center py-4">No stock movements recorded.</p>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Sidebar -->
    <div class="space-y-6">
        <!-- Stock Status Card -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Stock Status</h3>
            
            <div class="text-center mb-4">
                <?php
                $stockStatus = 'In Stock';
                $stockColor = 'green';
                if ($totalStock == 0) {
                    $stockStatus = 'Out of Stock';
                    $stockColor = 'red';
                } elseif ($totalStock <= $product['min_stock_level']) {
                    $stockStatus = 'Low Stock';
                    $stockColor = 'yellow';
                }
                ?>
                <div class="inline-flex items-center justify-center w-20 h-20 rounded-full bg-<?php echo $stockColor; ?>-100 mb-2">
                    <i class="fas fa-box text-3xl text-<?php echo $stockColor; ?>-600"></i>
                </div>
                <p class="text-lg font-bold text-<?php echo $stockColor; ?>-600"><?php echo $stockStatus; ?></p>
            </div>
            
            <div class="space-y-3">
                <div class="flex justify-between">
                    <span class="text-gray-500">Current Quantity</span>
                    <span class="font-bold text-gray-800"><?php echo number_format($totalStock); ?> <?php echo $product['unit']; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Minimum Level</span>
                    <span class="font-medium text-gray-800"><?php echo $product['min_stock_level']; ?> <?php echo $product['unit']; ?></span>
                </div>
                <?php if ($product['has_variants'] && !empty($variants)): ?>
                <div class="flex justify-between border-t pt-3 mt-3">
                    <span class="text-gray-500 text-sm">Variants</span>
                    <span class="font-medium text-gray-800"><?php echo count($variants); ?></span>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="mt-4 pt-4 border-t space-y-2">
                <a href="<?php echo BASE_URL; ?>/modules/inventory/stock_adjustment.php?id=<?php echo $product['id']; ?>" 
                    class="block w-full bg-blue-500 hover:bg-blue-600 text-white text-center px-4 py-2 rounded-lg">
                    <i class="fas fa-balance-scale mr-2"></i>Adjust Stock
                </a>
            </div>
        </div>
        
        <!-- Metadata Card -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Metadata</h3>
            
            <div class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-gray-500">Created By</span>
                    <span class="text-gray-800"><?php echo $product['created_by_name'] ?: 'System'; ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Created At</span>
                    <span class="text-gray-800"><?php echo date('Y-m-d H:i', strtotime($product['created_at'])); ?></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500">Last Updated</span>
                    <span class="text-gray-800"><?php echo $product['updated_at'] ? date('Y-m-d H:i', strtotime($product['updated_at'])) : 'Never'; ?></span>
                </div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="bg-white rounded-xl shadow-md p-6">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2 mb-4">Quick Actions</h3>
            
            <div class="space-y-2">
                <a href="<?php echo BASE_URL; ?>/modules/sales/pos.php?product=<?php echo $product['id']; ?>" 
                    class="block w-full bg-green-500 hover:bg-green-600 text-white text-center px-4 py-2 rounded-lg">
                    <i class="fas fa-cash-register mr-2"></i>Sell Product
                </a>
                <a href="<?php echo BASE_URL; ?>/modules/purchases/purchase_order.php?product=<?php echo $product['id']; ?>" 
                    class="block w-full bg-purple-500 hover:bg-purple-600 text-white text-center px-4 py-2 rounded-lg">
                    <i class="fas fa-shopping-cart mr-2"></i>Create PO
                </a>
                <?php if ($product['has_variants']): ?>
                <a href="<?php echo BASE_URL; ?>/modules/inventory/product_variants.php?id=<?php echo $product['id']; ?>" 
                    class="block w-full bg-indigo-500 hover:bg-indigo-600 text-white text-center px-4 py-2 rounded-lg">
                    <i class="fas fa-layer-group mr-2"></i>Manage Variants
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>