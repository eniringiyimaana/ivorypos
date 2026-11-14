<?php
/**
 * IvoryPOS - Edit Product
 */

require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$db = getDB();

$id = $_GET['id'] ?? null;

if (!$id) {
    setFlashMessage('error', 'Product ID is required.');
    redirect(BASE_URL . '/modules/inventory/products.php');
}

// Get product details
$stmt = $db->prepare("SELECT * FROM products WHERE id = ? AND is_deleted = 0");
$stmt->execute([$id]);
$product = $stmt->fetch();

if (!$product) {
    setFlashMessage('error', 'Product not found.');
    redirect(BASE_URL . '/modules/inventory/products.php');
}

// Get categories
$stmt = $db->query("SELECT id, name FROM categories WHERE is_deleted = 0 ORDER BY name");
$categories = $stmt->fetchAll();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $sku = cleanInput($_POST['sku']);
        $barcode = cleanInput($_POST['barcode']);
        $name = cleanInput($_POST['name']);
        $description = cleanInput($_POST['description']);
        $categoryId = $_POST['category_id'] ?: null;
        $type = $_POST['type'];
        $costPrice = floatval($_POST['cost_price']);
        $sellingPrice = floatval($_POST['selling_price']);
        $taxRate = floatval($_POST['tax_rate']);
        $minStockLevel = intval($_POST['min_stock_level']);
        $unit = cleanInput($_POST['unit']);
        $hasVariants = isset($_POST['has_variants']) ? 1 : 0;
        
        // Validate
        if (empty($sku) || empty($name)) {
            $error = 'SKU and Name are required.';
        } elseif ($sellingPrice <= 0) {
            $error = 'Selling price must be greater than 0.';
        } else {
            try {
                // Check if SKU exists for other products
                $checkStmt = $db->prepare("SELECT id FROM products WHERE sku = ? AND id != ? AND is_deleted = 0");
                $checkStmt->execute([$sku, $id]);
                if ($checkStmt->fetch()) {
                    $error = 'SKU already exists. Please use a unique SKU.';
                } else {
                    $stmt = $db->prepare("UPDATE products SET 
                        sku = ?, barcode = ?, name = ?, description = ?, category_id = ?, 
                        type = ?, cost_price = ?, selling_price = ?, tax_rate = ?, 
                        min_stock_level = ?, unit = ?, has_variants = ? 
                        WHERE id = ?");
                    
                    $stmt->execute([
                        $sku, $barcode, $name, $description, $categoryId, 
                        $type, $costPrice, $sellingPrice, $taxRate, 
                        $minStockLevel, $unit, $hasVariants, $id
                    ]);
                    
                    logActivity('Update', 'Product', "Updated product: $name (SKU: $sku)");
                    
                    setFlashMessage('success', 'Product updated successfully!');
                    redirect(BASE_URL . '/modules/inventory/product_view.php?id=' . $id);
                }
            } catch (PDOException $e) {
                $error = 'Error updating product: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Edit Product - ' . $product['name'];
$activeMenu = 'inventory';
include __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="flex justify-between items-center mb-6">
    <h1 class="text-2xl font-bold text-gray-800">Edit Product</h1>
    <div class="flex space-x-2">
        <a href="<?php echo BASE_URL; ?>/modules/inventory/product_view.php?id=<?php echo $product['id']; ?>" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-eye mr-2"></i>View
        </a>
        <a href="<?php echo BASE_URL; ?>/modules/inventory/products.php" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-arrow-left mr-2"></i>Back
        </a>
    </div>
</div>

<?php if ($error): ?>
<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
    <i class="fas fa-exclamation-circle mr-2"></i><?php echo $error; ?>
</div>
<?php endif; ?>

<form method="POST" action="" class="bg-white rounded-xl shadow-md p-6">
    <?php echo csrfField(); ?>
    
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- Basic Information -->
        <div class="space-y-4">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2">Basic Information</h3>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">SKU *</label>
                <input type="text" name="sku" required 
                    value="<?php echo htmlspecialchars($product['sku']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Enter unique SKU">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Barcode</label>
                <input type="text" name="barcode" 
                    value="<?php echo htmlspecialchars($product['barcode']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Scan or enter barcode">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Product Name *</label>
                <input type="text" name="name" required 
                    value="<?php echo htmlspecialchars($product['name']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Enter product name">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Description</label>
                <textarea name="description" rows="3" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="Enter product description"><?php echo htmlspecialchars($product['description']); ?></textarea>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Category</label>
                <select name="category_id" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="">Select Category</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo $cat['id']; ?>" <?php echo $product['category_id'] == $cat['id'] ? 'selected' : ''; ?>>
                        <?php echo $cat['name']; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Product Type</label>
                <select name="type" 
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <option value="product" <?php echo $product['type'] === 'product' ? 'selected' : ''; ?>>Physical Product</option>
                    <option value="service" <?php echo $product['type'] === 'service' ? 'selected' : ''; ?>>Service</option>
                </select>
            </div>
        </div>
        
        <!-- Pricing & Stock -->
        <div class="space-y-4">
            <h3 class="text-lg font-bold text-gray-800 border-b pb-2">Pricing & Stock Settings</h3>
            
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Cost Price</label>
                    <input type="number" name="cost_price" step="0.01" min="0" 
                        value="<?php echo $product['cost_price']; ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Selling Price *</label>
                    <input type="number" name="selling_price" step="0.01" min="0" required
                        value="<?php echo $product['selling_price']; ?>"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                </div>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Tax Rate (%)</label>
                <input type="number" name="tax_rate" step="0.01" min="0" 
                    value="<?php echo $product['tax_rate']; ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                <label class="block text-gray-700 font-medium mb-2">Current Quantity</label>
                <div class="flex items-center justify-between">
                    <span class="text-2xl font-bold text-gray-800"><?php echo $product['quantity']; ?></span>
                    <a href="<?php echo BASE_URL; ?>/modules/inventory/stock_adjustment.php?id=<?php echo $product['id']; ?>" 
                        class="text-sm text-blue-600 hover:text-blue-800">
                        Adjust Stock <i class="fas fa-external-link-alt ml-1"></i>
                    </a>
                </div>
                <p class="text-xs text-gray-500 mt-1">Use stock adjustment to change quantity</p>
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Min Stock Level</label>
                <input type="number" name="min_stock_level" min="0" 
                    value="<?php echo $product['min_stock_level']; ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            
            <div>
                <label class="block text-gray-700 font-medium mb-2">Unit</label>
                <input type="text" name="unit" 
                    value="<?php echo htmlspecialchars($product['unit']); ?>"
                    class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    placeholder="pcs, kg, liter, etc.">
            </div>
            
            <div class="flex items-center bg-gray-50 p-3 rounded-lg">
                <input type="checkbox" name="has_variants" id="has_variants" value="1"
                    <?php echo $product['has_variants'] ? 'checked' : ''; ?>
                    class="w-4 h-4 text-blue-600 rounded focus:ring-blue-500">
                <label for="has_variants" class="ml-2 text-gray-700 flex-1">
                    This product has variants (size, color, etc.)
                </label>
                <?php if ($product['has_variants']): ?>
                <a href="<?php echo BASE_URL; ?>/modules/inventory/product_variants.php?id=<?php echo $product['id']; ?>" 
                    class="text-sm text-blue-600 hover:text-blue-800">
                    Manage <i class="fas fa-arrow-right"></i>
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
        <a href="<?php echo BASE_URL; ?>/modules/inventory/product_view.php?id=<?php echo $product['id']; ?>" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg">
            Cancel
        </a>
        <button type="submit" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
            <i class="fas fa-save mr-2"></i>Update Product
        </button>
    </div>
</form>

<?php include __DIR__ . '/../../includes/footer.php'; ?>