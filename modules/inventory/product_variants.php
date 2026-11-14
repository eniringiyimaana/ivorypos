<?php
/**
 * IvoryPOS - Product Variants Management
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

// Check if product has variants enabled
if (!$product['has_variants']) {
    setFlashMessage('warning', 'This product does not have variants enabled.');
    redirect(BASE_URL . '/modules/inventory/product_edit.php?id=' . $productId);
}

// ============================================
// DOWNLOAD VARIANTS TEMPLATE
// ============================================
if (isset($_GET['action']) && $_GET['action'] === 'download_template') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="variants_import_template.xls"');
    
    echo '<html>';
    echo '<head><meta charset="UTF-8"></head>';
    echo '<body>';
    echo '<table border="1">';
    echo '<tr style="background-color: #4472C4; color: #ffffff;">';
    // Use exactly the same headers as the import expects
    echo '<th>Variant Name</th>';
    echo '<th>Variant Value</th>';
    echo '<th>SKU</th>';
    echo '<th>Barcode</th>';
    echo '<th>Cost Price</th>';
    echo '<th>Selling Price</th>';
    echo '<th>Quantity</th>';
    echo '<th>Min Stock Level</th>';
    echo '<th>Is Active</th>';
    echo '</tr>';
    // Sample data
    echo '<tr>';
    echo '<td>Color</td>';
    echo '<td>Red</td>';
    echo '<td>PROD-001-RED</td>';
    echo '<td>1234567890125</td>';
    echo '<td>899.00</td>';
    echo '<td>1099.00</td>';
    echo '<td>10</td>';
    echo '<td>5</td>';
    echo '<td>Yes</td>';
    echo '</tr>';
    echo '<tr>';
    echo '<td>Color</td>';
    echo '<td>Blue</td>';
    echo '<td>PROD-001-BLU</td>';
    echo '<td>1234567890126</td>';
    echo '<td>899.00</td>';
    echo '<td>1099.00</td>';
    echo '<td>15</td>';
    echo '<td>5</td>';
    echo '<td>Yes</td>';
    echo '</tr>';
    echo '</table>';
    echo '</body>';
    echo '</html>';
    exit;
}

// ============================================
// IMPORT VARIANTS
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_variants'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', 'Invalid request.');
        redirect(BASE_URL . '/modules/inventory/product_variants.php?id=' . $productId);
    }
    
    if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
        setFlashMessage('error', 'Please select a valid file to upload.');
        redirect(BASE_URL . '/modules/inventory/product_variants.php?id=' . $productId);
    }
    
    $file = $_FILES['import_file'];
    $fileType = pathinfo($file['name'], PATHINFO_EXTENSION);
    $fileType = strtolower($fileType);
    
    try {
        $data = [];
        $content = file_get_contents($file['tmp_name']);
        if ($content === false) {
            throw new Exception('Could not read file.');
        }
        
        // Check if it's HTML (Excel saved as HTML)
        if (strpos($content, '<html') !== false || strpos($content, '<table') !== false) {
            $dom = new DOMDocument();
            @$dom->loadHTML($content);
            $rows = $dom->getElementsByTagName('tr');
            
            foreach ($rows as $row) {
                $cols = $row->getElementsByTagName('td');
                if ($cols->length > 0) {
                    $rowData = [];
                    foreach ($cols as $col) {
                        $rowData[] = trim($col->nodeValue);
                    }
                    if (!empty(array_filter($rowData))) {
                        $data[] = $rowData;
                    }
                } else {
                    $cols = $row->getElementsByTagName('th');
                    if ($cols->length > 0) {
                        $rowData = [];
                        foreach ($cols as $col) {
                            $rowData[] = trim($col->nodeValue);
                        }
                        if (!empty(array_filter($rowData))) {
                            $data[] = $rowData;
                        }
                    }
                }
            }
        } else {
            // Try CSV parsing
            $lines = explode("\n", trim($content));
            foreach ($lines as $line) {
                if (empty(trim($line))) continue;
                
                $delimiter = ',';
                if (strpos($line, "\t") !== false) {
                    $delimiter = "\t";
                } elseif (strpos($line, ';') !== false) {
                    $delimiter = ';';
                }
                
                if (substr($line, 0, 3) === "\xEF\xBB\xBF") {
                    $line = substr($line, 3);
                }
                
                $row = str_getcsv($line, $delimiter);
                if (!empty(array_filter($row))) {
                    $data[] = $row;
                }
            }
        }
        
        if (count($data) < 2) {
            throw new Exception('File must contain at least one data row (header row + data).');
        }
        
        // Get headers from first row
        $headers = array_map('trim', $data[0]);
        
        // Map headers to indices - exact match required
        $headerMap = [];
        $expectedHeaders = [
            'Variant Name', 'Variant Value', 'SKU', 'Barcode', 
            'Cost Price', 'Selling Price', 'Quantity', 'Min Stock Level', 'Is Active'
        ];
        
        // First try exact matches
        foreach ($headers as $index => $header) {
            $cleanHeader = trim($header);
            // Check if this header matches any expected header
            foreach ($expectedHeaders as $expected) {
                if (strcasecmp($cleanHeader, $expected) === 0) {
                    $headerMap[$expected] = $index;
                    break;
                }
            }
        }
        
        // Check required fields
        $requiredFields = ['Variant Name', 'Variant Value', 'Selling Price'];
        $missingFields = [];
        foreach ($requiredFields as $field) {
            if (!isset($headerMap[$field])) {
                $missingFields[] = $field;
            }
        }
        
        if (!empty($missingFields)) {
            throw new Exception("Required column(s) not found: " . implode(', ', $missingFields) . ". Found headers: " . implode(', ', $headers));
        }
        
        $db->beginTransaction();
        
        $imported = 0;
        $errors = [];
        $skipped = 0;
        
        for ($i = 1; $i < count($data); $i++) {
            $row = $data[$i];
            if (empty(array_filter($row))) continue;
            
            $variantName = isset($row[$headerMap['Variant Name']]) ? trim($row[$headerMap['Variant Name']]) : '';
            $variantValue = isset($row[$headerMap['Variant Value']]) ? trim($row[$headerMap['Variant Value']]) : '';
            $sku = isset($row[$headerMap['SKU']]) ? trim($row[$headerMap['SKU']]) : '';
            $barcode = isset($row[$headerMap['Barcode']]) ? trim($row[$headerMap['Barcode']]) : '';
            $costPrice = isset($row[$headerMap['Cost Price']]) ? floatval(str_replace(['$', ','], '', trim($row[$headerMap['Cost Price']]))) : 0;
            $sellingPrice = isset($row[$headerMap['Selling Price']]) ? floatval(str_replace(['$', ','], '', trim($row[$headerMap['Selling Price']]))) : 0;
            $quantity = isset($row[$headerMap['Quantity']]) ? intval(trim($row[$headerMap['Quantity']])) : 0;
            $minStockLevel = isset($row[$headerMap['Min Stock Level']]) ? intval(trim($row[$headerMap['Min Stock Level']])) : 5;
            $isActive = isset($row[$headerMap['Is Active']]) ? (strtolower(trim($row[$headerMap['Is Active']])) === 'yes' || strtolower(trim($row[$headerMap['Is Active']])) === '1' ? 1 : 0) : 1;
            
            // Validation
            if (empty($variantName) || empty($variantValue)) {
                $errors[] = "Row " . ($i + 1) . ": Variant Name and Value are required.";
                continue;
            }
            
            if ($sellingPrice <= 0) {
                $errors[] = "Row " . ($i + 1) . ": Selling price must be greater than 0.";
                continue;
            }
            
            // Check if SKU is unique
            if ($sku) {
                $checkStmt = $db->prepare("SELECT id FROM product_variants WHERE sku = ? AND product_id = ? AND is_deleted = 0");
                $checkStmt->execute([$sku, $productId]);
                if ($checkStmt->fetch()) {
                    $skipped++;
                    continue;
                }
            }
            
            // Insert variant
            $stmt = $db->prepare("INSERT INTO product_variants 
                (product_id, variant_name, variant_value, sku, barcode, cost_price, selling_price, quantity, min_stock_level, is_active) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            
            $stmt->execute([
                $productId, $variantName, $variantValue, $sku, $barcode,
                $costPrice, $sellingPrice, $quantity, $minStockLevel, $isActive
            ]);
            
            $imported++;
        }
        
        // Update main product quantity
        $updateStmt = $db->prepare("UPDATE products SET quantity = (SELECT COALESCE(SUM(quantity), 0) FROM product_variants WHERE product_id = ? AND is_deleted = 0) WHERE id = ?");
        $updateStmt->execute([$productId, $productId]);
        
        $db->commit();
        
        $message = "Successfully imported $imported variants.";
        if ($skipped > 0) {
            $message .= " $skipped variants were skipped (SKU already exists).";
        }
        if (!empty($errors)) {
            $message .= " Errors: " . implode("; ", $errors);
        }
        
        setFlashMessage('success', $message);
    } catch (Exception $e) {
        if (isset($db) && $db->inTransaction()) {
            $db->rollBack();
        }
        setFlashMessage('error', 'Import failed: ' . $e->getMessage());
    }
    redirect(BASE_URL . '/modules/inventory/product_variants.php?id=' . $productId);
}

// Get existing variants
$stmt = $db->prepare("SELECT * FROM product_variants WHERE product_id = ? AND is_deleted = 0 ORDER BY variant_name, variant_value");
$stmt->execute([$productId]);
$variants = $stmt->fetchAll();

// Handle form submission (Add/Edit/Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['import_variants'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('error', 'Invalid request. Please try again.');
        redirect(BASE_URL . '/modules/inventory/product_variants.php?id=' . $productId);
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $variantName = cleanInput($_POST['variant_name']);
        $variantValue = cleanInput($_POST['variant_value']);
        $sku = cleanInput($_POST['sku']);
        $barcode = cleanInput($_POST['barcode'] ?? '');
        $costPrice = floatval($_POST['cost_price']);
        $sellingPrice = floatval($_POST['selling_price']);
        $quantity = intval($_POST['quantity']);
        $minStockLevel = intval($_POST['min_stock_level']);

        if (empty($variantName) || empty($variantValue)) {
            setFlashMessage('error', 'Variant name and value are required.');
        } else {
            try {
                if ($sku) {
                    $checkStmt = $db->prepare("SELECT id FROM product_variants WHERE sku = ? AND product_id != ? AND is_deleted = 0");
                    $checkStmt->execute([$sku, $productId]);
                    if ($checkStmt->fetch()) {
                        throw new Exception('SKU already exists for another variant.');
                    }
                }

                $stmt = $db->prepare("INSERT INTO product_variants 
                    (product_id, variant_name, variant_value, sku, barcode, cost_price, selling_price, quantity, min_stock_level) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                
                $stmt->execute([
                    $productId, $variantName, $variantValue, $sku, $barcode,
                    $costPrice, $sellingPrice, $quantity, $minStockLevel
                ]);

                $updateStmt = $db->prepare("UPDATE products SET quantity = (SELECT COALESCE(SUM(quantity), 0) FROM product_variants WHERE product_id = ? AND is_deleted = 0) WHERE id = ?");
                $updateStmt->execute([$productId, $productId]);

                logActivity('Create', 'Product Variant', "Added variant for product: {$product['name']}");
                setFlashMessage('success', 'Variant added successfully!');

            } catch (Exception $e) {
                setFlashMessage('error', 'Error adding variant: ' . $e->getMessage());
            }
        }
        redirect(BASE_URL . '/modules/inventory/product_variants.php?id=' . $productId);

    } elseif ($action === 'edit') {
        $variantId = (int)$_POST['variant_id'];
        $variantName = cleanInput($_POST['variant_name']);
        $variantValue = cleanInput($_POST['variant_value']);
        $sku = cleanInput($_POST['sku']);
        $barcode = cleanInput($_POST['barcode'] ?? '');
        $costPrice = floatval($_POST['cost_price']);
        $sellingPrice = floatval($_POST['selling_price']);
        $quantity = intval($_POST['quantity']);
        $minStockLevel = intval($_POST['min_stock_level']);
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if (empty($variantName) || empty($variantValue)) {
            setFlashMessage('error', 'Variant name and value are required.');
        } else {
            try {
                if ($sku) {
                    $checkStmt = $db->prepare("SELECT id FROM product_variants WHERE sku = ? AND id != ? AND is_deleted = 0");
                    $checkStmt->execute([$sku, $variantId]);
                    if ($checkStmt->fetch()) {
                        throw new Exception('SKU already exists for another variant.');
                    }
                }

                $stmt = $db->prepare("UPDATE product_variants SET 
                    variant_name = ?, variant_value = ?, sku = ?, barcode = ?, cost_price = ?, 
                    selling_price = ?, quantity = ?, min_stock_level = ?, is_active = ? 
                    WHERE id = ? AND product_id = ?");
                
                $stmt->execute([
                    $variantName, $variantValue, $sku, $barcode, $costPrice, 
                    $sellingPrice, $quantity, $minStockLevel, $isActive, 
                    $variantId, $productId
                ]);

                $updateStmt = $db->prepare("UPDATE products SET quantity = (SELECT COALESCE(SUM(quantity), 0) FROM product_variants WHERE product_id = ? AND is_deleted = 0) WHERE id = ?");
                $updateStmt->execute([$productId, $productId]);

                logActivity('Update', 'Product Variant', "Updated variant for product: {$product['name']}");
                setFlashMessage('success', 'Variant updated successfully!');

            } catch (Exception $e) {
                setFlashMessage('error', 'Error updating variant: ' . $e->getMessage());
            }
        }
        redirect(BASE_URL . '/modules/inventory/product_variants.php?id=' . $productId);

    } elseif ($action === 'delete') {
        $variantId = (int)$_POST['variant_id'];

        try {
            $stmt = $db->prepare("UPDATE product_variants SET is_deleted = 1 WHERE id = ? AND product_id = ?");
            $stmt->execute([$variantId, $productId]);

            $updateStmt = $db->prepare("UPDATE products SET quantity = (SELECT COALESCE(SUM(quantity), 0) FROM product_variants WHERE product_id = ? AND is_deleted = 0) WHERE id = ?");
            $updateStmt->execute([$productId, $productId]);

            logActivity('Delete', 'Product Variant', "Deleted variant for product: {$product['name']}");
            setFlashMessage('success', 'Variant deleted successfully!');

        } catch (Exception $e) {
            setFlashMessage('error', 'Error deleting variant: ' . $e->getMessage());
        }
        redirect(BASE_URL . '/modules/inventory/product_variants.php?id=' . $productId);
    }
}

$pageTitle = 'Variants - ' . $product['name'];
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
            <span>Variants</span>
        </div>
        <h1 class="text-2xl font-bold text-gray-800">Product Variants</h1>
        <p class="text-gray-500 text-sm"><?php echo $product['name']; ?> (SKU: <?php echo $product['sku']; ?>)</p>
    </div>
    <div class="flex space-x-2 flex-wrap gap-2">
        <a href="?id=<?php echo $productId; ?>&action=download_template" 
            class="bg-yellow-500 hover:bg-yellow-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-download mr-2"></i>Download Template
        </a>
        <button onclick="document.getElementById('importModal').classList.remove('hidden')" 
            class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-file-import mr-2"></i>Import
        </button>
        <a href="<?php echo BASE_URL; ?>/modules/inventory/product_view.php?id=<?php echo $productId; ?>" 
            class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-eye mr-2"></i>View Product
        </a>
        <button onclick="document.getElementById('variantModal').classList.remove('hidden')" 
            class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
            <i class="fas fa-plus mr-2"></i>Add Variant
        </button>
    </div>
</div>

<?php showFlashMessage(); ?>

<!-- Variants Count -->
<div class="bg-blue-50 border border-blue-200 rounded-xl p-4 mb-6">
    <div class="flex items-center">
        <i class="fas fa-layer-group text-blue-500 text-xl mr-3"></i>
        <div>
            <p class="text-sm text-blue-700">Total Variants</p>
            <p class="text-2xl font-bold text-blue-800"><?php echo count($variants); ?></p>
        </div>
        <div class="ml-8">
            <p class="text-sm text-blue-700">Total Stock</p>
            <p class="text-2xl font-bold text-blue-800">
                <?php 
                $totalStock = array_sum(array_column($variants, 'quantity'));
                echo number_format($totalStock);
                ?>
            </p>
        </div>
    </div>
</div>

<!-- Variants Table -->
<div class="bg-white rounded-xl shadow-md overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Variant</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">SKU</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Barcode</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Cost</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Selling Price</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Quantity</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                    <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php foreach ($variants as $variant): 
                    $stockClass = '';
                    if ($variant['quantity'] == 0) {
                        $stockClass = 'text-red-600';
                    } elseif ($variant['quantity'] <= $variant['min_stock_level']) {
                        $stockClass = 'text-yellow-600';
                    } else {
                        $stockClass = 'text-green-600';
                    }
                ?>
                <tr class="hover:bg-gray-50">
                    <td class="px-6 py-4">
                        <div>
                            <div class="font-medium text-gray-800"><?php echo htmlspecialchars($variant['variant_name']); ?></div>
                            <div class="text-sm text-gray-500"><?php echo htmlspecialchars($variant['variant_value']); ?></div>
                        </div>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo htmlspecialchars($variant['sku'] ?: '-'); ?>
                    </td>
                    <td class="px-6 py-4 text-gray-600">
                        <?php echo htmlspecialchars($variant['barcode'] ?: '-'); ?>
                    </td>
                    <td class="px-6 py-4 text-right text-gray-600">
                        <?php echo formatCurrency($variant['cost_price'], $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-right font-medium text-blue-600">
                        <?php echo formatCurrency($variant['selling_price'], $currencySymbol); ?>
                    </td>
                    <td class="px-6 py-4 text-right font-medium <?php echo $stockClass; ?>">
                        <?php echo number_format($variant['quantity']); ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <?php if ($variant['is_active']): ?>
                        <span class="px-2 py-1 text-xs rounded-full bg-green-100 text-green-700">Active</span>
                        <?php else: ?>
                        <span class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-700">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex items-center justify-center space-x-2">
                            <button onclick="editVariant(<?php echo htmlspecialchars(json_encode($variant)); ?>)" 
                                class="text-yellow-500 hover:text-yellow-700" title="Edit">
                                <i class="fas fa-edit"></i>
                            </button>
                            <form method="POST" class="inline" onsubmit="return confirm('Delete this variant?');">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="variant_id" value="<?php echo $variant['id']; ?>">
                                <button type="submit" class="text-red-500 hover:text-red-700" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($variants)): ?>
                <tr>
                    <td colspan="8" class="px-6 py-8 text-center text-gray-500">
                        <i class="fas fa-layer-group text-4xl mb-4 text-gray-300"></i>
                        <p>No variants added for this product yet.</p>
                        <button onclick="document.getElementById('variantModal').classList.remove('hidden')" 
                            class="mt-2 text-blue-500 hover:text-blue-700">
                            Add your first variant
                        </button>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Variant Modal -->
<div id="variantModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
    <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-lg max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-gray-800" id="modalTitle">Add Variant</h3>
            <button onclick="closeModal()" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-xl"></i>
            </button>
        </div>
        
        <form method="POST" action="" id="variantForm">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" id="formAction" value="add">
            <input type="hidden" name="variant_id" id="variantId" value="">
            
            <div class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Variant Name *</label>
                        <input type="text" name="variant_name" id="variantName" required 
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="e.g., Color, Size">
                    </div>
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Variant Value *</label>
                        <input type="text" name="variant_value" id="variantValue" required 
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="e.g., Red, Large">
                    </div>
                </div>
                
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">SKU</label>
                        <input type="text" name="sku" id="variantSku" 
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Unique SKU">
                    </div>
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Barcode</label>
                        <input type="text" name="barcode" id="variantBarcode" 
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                            placeholder="Barcode">
                    </div>
                </div>
                
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Cost Price</label>
                        <input type="number" name="cost_price" id="variantCost" step="0.01" min="0" value="0"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Selling Price *</label>
                        <input type="number" name="selling_price" id="variantPrice" step="0.01" min="0" required value="0"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Quantity</label>
                        <input type="number" name="quantity" id="variantQty" min="0" value="0"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-gray-700 font-medium mb-2">Min Stock Level</label>
                        <input type="number" name="min_stock_level" id="variantMinStock" min="0" value="5"
                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
                
                <div class="flex items-center" id="activeCheckbox">
                    <input type="checkbox" name="is_active" id="variantActive" value="1" checked
                        class="w-4 h-4 text-blue-600 rounded focus:ring-blue-500">
                    <label for="variantActive" class="ml-2 text-gray-700">
                        Variant is active
                    </label>
                </div>
            </div>
            
            <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
                <button type="button" onclick="closeModal()" 
                    class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-2 rounded-lg">
                    Cancel
                </button>
                <button type="submit" 
                    class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-2 rounded-lg font-medium">
                    <i class="fas fa-save mr-2"></i><span id="submitBtnText">Save Variant</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Import Modal -->
<div id="importModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
    <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-lg">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-xl font-bold text-gray-800">Import Variants</h3>
            <button onclick="document.getElementById('importModal').classList.add('hidden')" 
                class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-xl"></i>
            </button>
        </div>
        
        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-4">
            <p class="text-sm text-blue-700">
                <i class="fas fa-info-circle mr-2"></i>
                Download the template first, fill in your data, then upload the file.
                <br><br>
                <strong>Column headers must match exactly:</strong><br>
                Variant Name, Variant Value, SKU, Barcode, Cost Price, Selling Price, Quantity, Min Stock Level, Is Active
                <br><br>
                <strong>Required columns:</strong> Variant Name, Variant Value, Selling Price
            </p>
        </div>
        
        <form method="POST" action="" enctype="multipart/form-data">
            <?php echo csrfField(); ?>
            <input type="hidden" name="import_variants" value="1">
            
            <div class="space-y-4">
                <div>
                    <label class="block text-gray-700 font-medium mb-2">Select File *</label>
                    <input type="file" name="import_file" required accept=".csv,.xls,.xlsx"
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                    <p class="text-xs text-gray-500 mt-1">Supported formats: Excel (.xls, .xlsx) or CSV</p>
                </div>
            </div>
            
            <div class="flex justify-end space-x-4 mt-6 pt-6 border-t">
                <button type="button" onclick="document.getElementById('importModal').classList.add('hidden')" 
                    class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-2 rounded-lg">
                    Cancel
                </button>
                <button type="submit" 
                    class="bg-green-500 hover:bg-green-600 text-white px-6 py-2 rounded-lg font-medium">
                    <i class="fas fa-upload mr-2"></i>Upload & Import
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function closeModal() {
    document.getElementById('variantModal').classList.add('hidden');
    document.getElementById('variantForm').reset();
    document.getElementById('formAction').value = 'add';
    document.getElementById('variantId').value = '';
    document.getElementById('modalTitle').textContent = 'Add Variant';
    document.getElementById('submitBtnText').textContent = 'Save Variant';
    document.getElementById('activeCheckbox').style.display = 'flex';
}

function editVariant(variant) {
    document.getElementById('formAction').value = 'edit';
    document.getElementById('variantId').value = variant.id;
    document.getElementById('variantName').value = variant.variant_name;
    document.getElementById('variantValue').value = variant.variant_value;
    document.getElementById('variantSku').value = variant.sku || '';
    document.getElementById('variantBarcode').value = variant.barcode || '';
    document.getElementById('variantCost').value = variant.cost_price;
    document.getElementById('variantPrice').value = variant.selling_price;
    document.getElementById('variantQty').value = variant.quantity;
    document.getElementById('variantMinStock').value = variant.min_stock_level || 5;
    document.getElementById('variantActive').checked = variant.is_active == 1;
    
    document.getElementById('modalTitle').textContent = 'Edit Variant';
    document.getElementById('submitBtnText').textContent = 'Update Variant';
    document.getElementById('activeCheckbox').style.display = 'flex';
    
    document.getElementById('variantModal').classList.remove('hidden');
}

// Close modals on outside click
document.addEventListener('click', function(event) {
    const modals = ['variantModal', 'importModal'];
    modals.forEach(modalId => {
        const modal = document.getElementById(modalId);
        if (modal && !modal.classList.contains('hidden')) {
            const content = modal.querySelector('.bg-white');
            if (content && !content.contains(event.target) && event.target === modal) {
                modal.classList.add('hidden');
            }
        }
    });
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>